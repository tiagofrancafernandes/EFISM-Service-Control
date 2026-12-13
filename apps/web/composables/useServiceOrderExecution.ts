import { computed, ref } from 'vue';
import type { ChecklistItem, DraftPayload, FieldServiceOrder } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { normalizeChecklist, pendingRequiredItems } from '../utils/fieldOrders';
import { canSharePdf, deliverPdf, sharePdf } from '../utils/pdfDelivery';
import { useDraftAutosave, type DraftApi, type DraftOptions } from './useDraftAutosave';
import { usePhotoUploads, type PhotoApi } from './usePhotoUploads';

export interface ExecutionApi extends DraftApi, PhotoApi {
    get(id: number): Promise<FieldServiceOrder>;
    start(id: number): Promise<FieldServiceOrder>;
    saveSignature(id: number, signature: string, signerName: string): Promise<FieldServiceOrder>;
    complete(id: number, payload: DraftPayload): Promise<FieldServiceOrder>;
    pdf(id: number): Promise<Blob>;
}

export type CompletionResult = 'completed' | 'blocked' | 'failed';

const SIGNATURE_FIELDS = ['signature', 'signer_name'];

/**
 * Whole field execution of one order: loading, start, autosaved report/checklist, photos, signature, completion
 * and the PDF. Errors are mapped once (401/403/404/409/422, read-only subscription, network) so screens only render.
 */
export function useServiceOrderExecution(api: ExecutionApi, orderId: number, draftOptions: DraftOptions = {}) {
    const order = ref<FieldServiceOrder | null>(null);
    const isLoading = ref(false);
    const isBusy = ref(false);
    const isPdfBusy = ref(false);
    const loadError = ref<MappedApiError | null>(null);
    const actionError = ref<MappedApiError | null>(null);
    const fieldErrors = ref<Record<string, string>>({});
    const technicalReport = ref('');
    const checklist = ref<ChecklistItem[]>([]);
    const signerName = ref('');
    const restoredFromDevice = ref(false);

    const draft = useDraftAutosave(api, orderId, draftOptions);
    const photos = usePhotoUploads(api, orderId);

    const status = computed(() => order.value?.status ?? null);
    const isEditable = computed(() => order.value?.status === 'in_progress');
    const canStart = computed(() => order.value?.status === 'pending' || order.value?.status === 'scheduled');
    const isCompleted = computed(() => order.value?.status === 'completed');
    const checklistError = computed(() => {
        const key = Object.keys(fieldErrors.value).find(
            (field) => field === 'checklist' || field.startsWith('checklist.')
        );

        return key === undefined ? null : fieldErrors.value[key];
    });
    const missingRequired = computed(() => pendingRequiredItems(checklist.value));

    function hydrate(source: FieldServiceOrder): void {
        order.value = source;
        technicalReport.value = source.technical_report ?? '';
        checklist.value = normalizeChecklist(source.checklist);

        if (signerName.value === '' && source.client_signer_name !== null) {
            signerName.value = source.client_signer_name;
        }
    }

    /** Unsent edits kept on the device win over the server copy: they are newer by construction. */
    function restoreLocalDraft(): void {
        const local = draft.readLocal();

        if (local === null || order.value?.status !== 'in_progress') {
            return;
        }

        if (local.technical_report !== undefined) {
            technicalReport.value = local.technical_report ?? '';
        }

        if (local.checklist !== undefined) {
            checklist.value = normalizeChecklist(local.checklist);
        }

        restoredFromDevice.value = true;
        draft.resume(local);
    }

    function fail(caught: unknown): MappedApiError {
        const mapped = mapApiError(caught);

        actionError.value = mapped;
        fieldErrors.value = mapped.kind === 'validation' ? mapped.fieldErrors : {};

        return mapped;
    }

    function resetFeedback(): void {
        actionError.value = null;
        fieldErrors.value = {};
    }

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            hydrate(await api.get(orderId));
        } catch (caught) {
            loadError.value = mapApiError(caught);
            order.value = null;
            isLoading.value = false;

            return;
        }

        restoreLocalDraft();

        await photos.load();

        isLoading.value = false;
    }

    /** Reloads after a 409, keeping the edits typed on the device. */
    async function reloadAfterConflict(): Promise<void> {
        try {
            const fresh = await api.get(orderId);
            const keepReport = technicalReport.value;
            const keepChecklist = checklist.value;

            hydrate(fresh);

            if (fresh.status === 'in_progress') {
                technicalReport.value = keepReport;
                checklist.value = keepChecklist;
            }
        } catch {
            // The conflict message is already shown; a failed refresh is reported by the next action.
        }
    }

    async function start(): Promise<boolean> {
        resetFeedback();
        isBusy.value = true;

        try {
            hydrate(await api.start(orderId));
            restoreLocalDraft();

            return true;
        } catch (caught) {
            const mapped = fail(caught);

            if (mapped.kind === 'conflict') {
                await reloadAfterConflict();
            }

            return false;
        } finally {
            isBusy.value = false;
        }
    }

    function setTechnicalReport(value: string): void {
        technicalReport.value = value;
        draft.schedule({ technical_report: value });
    }

    function setChecklist(items: ChecklistItem[]): void {
        checklist.value = items;
        draft.schedule({ checklist: items });
    }

    async function saveSignature(dataUrl: string): Promise<boolean> {
        if (signerName.value.trim() === '') {
            fieldErrors.value = { ...fieldErrors.value, signer_name: 'technician.signature.errors.nameRequired' };

            return false;
        }

        try {
            // Only the order metadata is refreshed: the report and checklist on screen may be newer than the server.
            order.value = await api.saveSignature(orderId, dataUrl, signerName.value.trim());
        } catch (caught) {
            const mapped = fail(caught);

            if (mapped.kind === 'conflict') {
                await reloadAfterConflict();
            }

            return false;
        }

        return true;
    }

    /** The same rules the API enforces on completion, so the technician sees every gap at once and offline. */
    function validateBeforeCompletion(signatureDataUrl: string | null): Record<string, string> {
        const errors: Record<string, string> = {};

        if (technicalReport.value.trim() === '') {
            errors.technical_report = 'technician.complete.errors.report';
        }

        if (missingRequired.value.length > 0) {
            errors.checklist = 'technician.complete.errors.checklist';
        }

        if (signatureDataUrl === null && order.value?.has_signature !== true) {
            errors.signature = 'technician.signature.errors.required';
        }

        if (signatureDataUrl !== null && signerName.value.trim() === '') {
            errors.signer_name = 'technician.signature.errors.nameRequired';
        }

        return errors;
    }

    /**
     * `signatureDataUrl` is the drawn PNG (null when the pad is empty, e.g. the signature was already saved).
     * Returns `blocked` for client side rejections, `failed` when the API refused or was unreachable.
     */
    async function complete(signatureDataUrl: string | null): Promise<CompletionResult> {
        resetFeedback();

        const errors = validateBeforeCompletion(signatureDataUrl);

        if (Object.keys(errors).length > 0) {
            fieldErrors.value = errors;

            return 'blocked';
        }

        isBusy.value = true;

        try {
            return await submitCompletion(signatureDataUrl);
        } finally {
            isBusy.value = false;
        }
    }

    async function submitCompletion(signatureDataUrl: string | null): Promise<CompletionResult> {
        await draft.flush();

        if (signatureDataUrl !== null) {
            const isSaved = await saveSignature(signatureDataUrl);

            if (!isSaved) {
                return signatureFailureResult();
            }
        }

        try {
            hydrate(
                await api.complete(orderId, { technical_report: technicalReport.value, checklist: checklist.value })
            );
        } catch (caught) {
            const mapped = fail(caught);

            if (mapped.kind === 'conflict') {
                await reloadAfterConflict();
            }

            return 'failed';
        }

        draft.discard();

        return 'completed';
    }

    function signatureFailureResult(): CompletionResult {
        const blockedByClient = SIGNATURE_FIELDS.some((field) => fieldErrors.value[field] !== undefined);

        if (actionError.value === null && blockedByClient) {
            return 'blocked';
        }

        return 'failed';
    }

    async function fetchPdf(): Promise<Blob | null> {
        actionError.value = null;
        isPdfBusy.value = true;

        try {
            return await api.pdf(orderId);
        } catch (caught) {
            fail(caught);

            return null;
        } finally {
            isPdfBusy.value = false;
        }
    }

    async function downloadPdf(): Promise<boolean> {
        const blob = await fetchPdf();

        if (blob === null || order.value === null) {
            return false;
        }

        deliverPdf(blob, `${order.value.code}.pdf`);

        return true;
    }

    async function sharePdfReport(title: string): Promise<boolean> {
        const blob = await fetchPdf();

        if (blob === null || order.value === null) {
            return false;
        }

        const filename = `${order.value.code}.pdf`;

        if (!canSharePdf(blob, filename)) {
            deliverPdf(blob, filename);

            return true;
        }

        return sharePdf(blob, filename, title);
    }

    return {
        order,
        status,
        isLoading,
        isBusy,
        isPdfBusy,
        loadError,
        actionError,
        fieldErrors,
        checklistError,
        technicalReport,
        checklist,
        signerName,
        restoredFromDevice,
        missingRequired,
        isEditable,
        canStart,
        isCompleted,
        draft,
        photos,
        load,
        start,
        setTechnicalReport,
        setChecklist,
        saveSignature,
        complete,
        downloadPdf,
        sharePdfReport,
    };
}
