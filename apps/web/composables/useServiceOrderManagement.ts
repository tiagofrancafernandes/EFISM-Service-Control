import { computed, ref } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import type { FieldServiceOrder, ServicePhoto } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { resolveServiceOrderCapabilities } from '../utils/serviceOrderCapabilities';
import { deliverPdf } from '../utils/pdfDelivery';
import type { SchedulePayload } from './useServiceOrdersApi';

export interface ServiceOrderManagementApi {
    get(id: number): Promise<FieldServiceOrder>;
    schedule(id: number, payload: SchedulePayload): Promise<FieldServiceOrder>;
    cancel(id: number, reason: string): Promise<FieldServiceOrder>;
    photos(id: number): Promise<ServicePhoto[]>;
    photoUrl(photoId: number): Promise<string>;
    pdf(id: number): Promise<Blob>;
}

export interface ScheduleForm {
    technicianId: string;
    /** `datetime-local` value (`YYYY-MM-DDTHH:mm`) or an empty string to only assign the technician. */
    scheduledFor: string;
}

const MAX_REASON_LENGTH = 2000;

/**
 * Agent side view of one service order: loading, scheduling/assigning, cancelling, photos and the PDF. Every action
 * returns whether it succeeded and exposes a mapped error; a 409/422 reloads the order so the controls reflect the
 * truth (for example when someone else already cancelled it).
 */
export function useServiceOrderManagement(
    api: ServiceOrderManagementApi,
    orderId: number,
    now: () => Date = () => new Date()
) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const order = ref<FieldServiceOrder | null>(null);
    const photos = ref<ServicePhoto[]>([]);
    const isLoading = ref(false);
    const isBusy = ref(false);
    const isPdfBusy = ref(false);
    const loadError = ref<MappedApiError | null>(null);
    const actionError = ref<MappedApiError | null>(null);
    const fieldErrors = ref<Record<string, string>>({});

    const capabilities = computed(() =>
        resolveServiceOrderCapabilities(user.value?.permissions ?? [], order.value, subscription.isReadOnly.value)
    );

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            order.value = await api.get(orderId);
        } catch (caught) {
            loadError.value = mapApiError(caught);
            order.value = null;
        } finally {
            isLoading.value = false;
        }
    }

    /** Photos are secondary: a failure leaves the list empty instead of breaking the whole screen. */
    async function loadPhotos(): Promise<void> {
        if (!capabilities.value.canViewPhotos) {
            return;
        }

        try {
            photos.value = await api.photos(orderId);
        } catch {
            photos.value = [];
        }
    }

    async function resolvePhotoUrl(photoId: number): Promise<string | null> {
        try {
            return await api.photoUrl(photoId);
        } catch (caught) {
            actionError.value = mapApiError(caught);

            return null;
        }
    }

    async function run(action: () => Promise<FieldServiceOrder>): Promise<boolean> {
        isBusy.value = true;
        actionError.value = null;
        fieldErrors.value = {};

        try {
            order.value = await action();

            return true;
        } catch (caught) {
            const mapped = mapApiError(caught);

            actionError.value = mapped;
            fieldErrors.value = mapped.fieldErrors;

            if (mapped.kind === 'conflict' || mapped.kind === 'validation') {
                await load();
            }

            return false;
        } finally {
            isBusy.value = false;
        }
    }

    /**
     * Validates the form with the same rules as the API and returns the payload, or null (with `fieldErrors` filled).
     */
    function buildSchedulePayload(form: ScheduleForm): SchedulePayload | null {
        const errors: Record<string, string> = {};
        const technicianId = Number.parseInt(form.technicianId, 10);
        let scheduledFor: string | null = null;

        if (!Number.isInteger(technicianId) || technicianId < 1) {
            errors.technician_id = 'serviceOrders.validation.technicianRequired';
        }

        if (form.scheduledFor !== '') {
            const moment = new Date(form.scheduledFor);

            if (Number.isNaN(moment.getTime())) {
                errors.scheduled_for = 'serviceOrders.validation.dateInvalid';
            } else if (moment.getTime() <= now().getTime()) {
                errors.scheduled_for = 'serviceOrders.validation.datePast';
            } else {
                scheduledFor = moment.toISOString();
            }
        }

        fieldErrors.value = errors;

        if (Object.keys(errors).length > 0) {
            return null;
        }

        return { technician_id: technicianId, scheduled_for: scheduledFor };
    }

    async function schedule(form: ScheduleForm): Promise<boolean> {
        if (!capabilities.value.canSchedule) {
            return false;
        }

        const payload = buildSchedulePayload(form);

        if (payload === null) {
            return false;
        }

        return run(() => api.schedule(orderId, payload));
    }

    async function cancel(reason: string): Promise<boolean> {
        if (!capabilities.value.canCancel) {
            return false;
        }

        const text = reason.trim();

        if (text === '') {
            fieldErrors.value = { reason: 'serviceOrders.validation.reasonRequired' };

            return false;
        }

        if (text.length > MAX_REASON_LENGTH) {
            fieldErrors.value = { reason: 'serviceOrders.validation.reasonTooLong' };

            return false;
        }

        return run(() => api.cancel(orderId, text));
    }

    async function downloadPdf(): Promise<boolean> {
        if (order.value === null || !capabilities.value.canDownloadPdf) {
            return false;
        }

        isPdfBusy.value = true;
        actionError.value = null;

        try {
            deliverPdf(await api.pdf(orderId), `${order.value.code}.pdf`);

            return true;
        } catch (caught) {
            actionError.value = mapApiError(caught);

            return false;
        } finally {
            isPdfBusy.value = false;
        }
    }

    function clearErrors(): void {
        actionError.value = null;
        fieldErrors.value = {};
    }

    return {
        order,
        photos,
        isLoading,
        isBusy,
        isPdfBusy,
        loadError,
        actionError,
        fieldErrors,
        capabilities,
        load,
        loadPhotos,
        resolvePhotoUrl,
        schedule,
        cancel,
        downloadPdf,
        clearErrors,
    };
}
