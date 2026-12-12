import { computed, ref } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import type { Attachment, ServiceChannel, ServiceRecord } from '../types/api';
import { SERVICE_CHANNELS } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import type { ServiceRecordList, ServiceRecordPayload } from './useTicketsApi';

export const MAX_SERVICE_MINUTES = 1440;

export interface AttachmentsApi {
    attachments(id: number): Promise<{ data: Attachment[] }>;
    uploadAttachment(id: number, file: File): Promise<unknown>;
    removeAttachment(id: number): Promise<unknown>;
    attachmentUrl(id: number): Promise<string>;
}

export interface ServiceRecordsApi {
    serviceRecords(id: number): Promise<ServiceRecordList>;
    addServiceRecord(id: number, payload: ServiceRecordPayload): Promise<unknown>;
}

export function useTicketAttachments(api: AttachmentsApi, ticketId: number) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const attachments = ref<Attachment[]>([]);
    const isLoading = ref(false);
    const isUploading = ref(false);
    const error = ref<MappedApiError | null>(null);

    const canUpload = computed(
        () => !subscription.isReadOnly.value && (user.value?.permissions ?? []).includes('attachments.upload')
    );
    const canRemove = computed(
        () => !subscription.isReadOnly.value && (user.value?.permissions ?? []).includes('attachments.manage')
    );

    async function load(): Promise<void> {
        isLoading.value = true;
        error.value = null;

        try {
            attachments.value = (await api.attachments(ticketId)).data;
        } catch (caught) {
            error.value = mapApiError(caught);
        } finally {
            isLoading.value = false;
        }
    }

    async function upload(files: File[]): Promise<boolean> {
        if (!canUpload.value || files.length === 0) {
            return false;
        }

        isUploading.value = true;
        error.value = null;

        try {
            for (const file of files) {
                await api.uploadAttachment(ticketId, file);
            }

            await load();

            return true;
        } catch (caught) {
            error.value = mapApiError(caught);

            return false;
        } finally {
            isUploading.value = false;
        }
    }

    async function remove(id: number): Promise<boolean> {
        if (!canRemove.value) {
            return false;
        }

        error.value = null;

        try {
            await api.removeAttachment(id);
            attachments.value = attachments.value.filter((attachment) => attachment.id !== id);

            return true;
        } catch (caught) {
            error.value = mapApiError(caught);

            return false;
        }
    }

    async function resolveUrl(id: number): Promise<string | null> {
        error.value = null;

        try {
            return await api.attachmentUrl(id);
        } catch (caught) {
            error.value = mapApiError(caught);

            return null;
        }
    }

    return { attachments, isLoading, isUploading, error, canUpload, canRemove, load, upload, remove, resolveUrl };
}

export interface ServiceRecordForm {
    channel: ServiceChannel | '';
    minutes: string;
    summary: string;
}

export type ServiceRecordErrors = Partial<Record<keyof ServiceRecordForm | 'form', string>>;

export function validateServiceRecord(form: ServiceRecordForm): ServiceRecordErrors {
    const errors: ServiceRecordErrors = {};
    const minutes = Number(form.minutes);

    if (form.channel === '' || !(SERVICE_CHANNELS as readonly string[]).includes(form.channel)) {
        errors.channel = 'validation.channelRequired';
    }

    if (!Number.isInteger(minutes) || minutes < 1 || minutes > MAX_SERVICE_MINUTES) {
        errors.minutes = 'validation.minutesRange';
    }

    if (form.summary.trim().length === 0) {
        errors.summary = 'validation.summaryRequired';
    }

    return errors;
}

export function useServiceRecords(api: ServiceRecordsApi, ticketId: number, onChanged?: () => Promise<void> | void) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const records = ref<ServiceRecord[]>([]);
    const totalMinutes = ref(0);
    const isLoading = ref(false);
    const isSaving = ref(false);
    const error = ref<MappedApiError | null>(null);
    const form = ref<ServiceRecordForm>({ channel: '', minutes: '', summary: '' });
    const errors = ref<ServiceRecordErrors>({});

    const permissions = computed(() => user.value?.permissions ?? []);
    const canView = computed(() => permissions.value.includes('service-records.view'));
    const canCreate = computed(
        () => !subscription.isReadOnly.value && permissions.value.includes('service-records.create')
    );

    async function load(): Promise<void> {
        if (!canView.value) {
            return;
        }

        isLoading.value = true;
        error.value = null;

        try {
            const response = await api.serviceRecords(ticketId);

            records.value = response.data;
            totalMinutes.value = response.total_minutes;
        } catch (caught) {
            error.value = mapApiError(caught);
        } finally {
            isLoading.value = false;
        }
    }

    async function save(): Promise<boolean> {
        if (!canCreate.value) {
            return false;
        }

        errors.value = validateServiceRecord(form.value);

        if (Object.keys(errors.value).length > 0) {
            return false;
        }

        isSaving.value = true;
        error.value = null;

        try {
            await api.addServiceRecord(ticketId, {
                channel: form.value.channel as ServiceChannel,
                minutes_spent: Number(form.value.minutes),
                summary: form.value.summary.trim(),
            });

            form.value = { channel: '', minutes: '', summary: '' };

            await load();
            await onChanged?.();

            return true;
        } catch (caught) {
            const mapped = mapApiError(caught);

            error.value = mapped;
            errors.value = {
                channel: mapped.fieldErrors.channel,
                minutes: mapped.fieldErrors.minutes_spent,
                summary: mapped.fieldErrors.summary,
            };

            return false;
        } finally {
            isSaving.value = false;
        }
    }

    return { records, totalMinutes, isLoading, isSaving, error, form, errors, canView, canCreate, load, save };
}
