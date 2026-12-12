import { computed, ref } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import type { Paginated, TimelineEntry } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';

export const MAX_REPLY_FILES = 5;
export const MAX_MESSAGE_LENGTH = 10000;

export type ComposerMode = 'public' | 'internal';

export interface TimelineApi {
    timeline(id: number, page: number, perPage: number): Promise<Paginated<TimelineEntry>>;
    reply(id: number, content: string, files: File[]): Promise<unknown>;
    note(id: number, content: string): Promise<unknown>;
}

/**
 * Unified timeline plus the reply / internal note composer. The internal mode only exists for users holding
 * `tickets.reply-internal`; clients never get it and the API never returns internal entries to them.
 */
export function useTicketTimeline(api: TimelineApi, ticketId: number, onChanged?: () => Promise<void> | void) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const entries = ref<TimelineEntry[]>([]);
    const page = ref(1);
    const lastPage = ref(1);
    const isLoading = ref(false);
    const isSending = ref(false);
    const loadError = ref<MappedApiError | null>(null);
    const sendError = ref<MappedApiError | null>(null);
    const mode = ref<ComposerMode>('public');
    const content = ref('');
    const files = ref<File[]>([]);
    const contentError = ref<string | null>(null);

    const permissions = computed(() => user.value?.permissions ?? []);
    const canReplyPublic = computed(
        () => !subscription.isReadOnly.value && permissions.value.includes('tickets.reply-public')
    );
    const canReplyInternal = computed(
        () => !subscription.isReadOnly.value && permissions.value.includes('tickets.reply-internal')
    );
    const availableModes = computed<ComposerMode[]>(() => {
        const modes: ComposerMode[] = [];

        if (canReplyPublic.value) {
            modes.push('public');
        }

        if (canReplyInternal.value) {
            modes.push('internal');
        }

        return modes;
    });
    const hasMore = computed(() => page.value < lastPage.value);

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            const response = await api.timeline(ticketId, 1, 50);

            entries.value = response.data;
            page.value = response.meta.current_page;
            lastPage.value = response.meta.last_page;
        } catch (caught) {
            loadError.value = mapApiError(caught);
        } finally {
            isLoading.value = false;
        }
    }

    async function loadMore(): Promise<void> {
        if (!hasMore.value || isLoading.value) {
            return;
        }

        isLoading.value = true;

        try {
            const response = await api.timeline(ticketId, page.value + 1, 50);

            entries.value = [...entries.value, ...response.data];
            page.value = response.meta.current_page;
            lastPage.value = response.meta.last_page;
        } catch (caught) {
            loadError.value = mapApiError(caught);
        } finally {
            isLoading.value = false;
        }
    }

    function setMode(next: ComposerMode): void {
        if (availableModes.value.includes(next)) {
            mode.value = next;
        }
    }

    function addFiles(selected: File[]): void {
        files.value = [...files.value, ...selected].slice(0, MAX_REPLY_FILES);
    }

    function removeFile(index: number): void {
        files.value = files.value.filter((_, position) => position !== index);
    }

    function validate(): boolean {
        const trimmed = content.value.trim();

        contentError.value = null;

        if (trimmed.length === 0) {
            contentError.value = 'validation.contentRequired';

            return false;
        }

        if (trimmed.length > MAX_MESSAGE_LENGTH) {
            contentError.value = 'validation.contentTooLong';

            return false;
        }

        return true;
    }

    async function send(): Promise<boolean> {
        sendError.value = null;

        if (!availableModes.value.includes(mode.value)) {
            return false;
        }

        if (!validate()) {
            return false;
        }

        isSending.value = true;

        try {
            if (mode.value === 'internal') {
                await api.note(ticketId, content.value.trim());
            }

            if (mode.value === 'public') {
                await api.reply(ticketId, content.value.trim(), files.value);
            }

            content.value = '';
            files.value = [];

            await load();
            await onChanged?.();

            return true;
        } catch (caught) {
            const mapped = mapApiError(caught);

            sendError.value = mapped;

            if (mapped.fieldErrors.content !== undefined) {
                contentError.value = mapped.fieldErrors.content;
            }

            return false;
        } finally {
            isSending.value = false;
        }
    }

    return {
        entries,
        isLoading,
        isSending,
        loadError,
        sendError,
        mode,
        content,
        files,
        contentError,
        availableModes,
        hasMore,
        load,
        loadMore,
        setMode,
        addFiles,
        removeFile,
        send,
    };
}
