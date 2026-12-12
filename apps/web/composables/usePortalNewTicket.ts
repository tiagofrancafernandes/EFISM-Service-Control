import { computed, onScopeDispose, ref, watch } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import type { Category, FaqArticle, Paginated, Ticket, TicketPriority } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { findFileIssue } from '../utils/portalAttachments';
import { MAX_REPLY_FILES } from './useTicketTimeline';
import type { NewTicketPayload } from './usePortalApi';
import type { QueryValue } from '../utils/ticketQuery';

export const MAX_TITLE_LENGTH = 255;
export const MAX_DESCRIPTION_LENGTH = 20000;
export const MIN_SUGGESTION_LENGTH = 3;
export const SUGGESTION_DELAY_MS = 400;

export interface NewTicketApi {
    createTicket(payload: NewTicketPayload): Promise<Ticket>;
    uploadAttachment(id: number, file: File): Promise<unknown>;
    categories(): Promise<Paginated<Category>>;
    faqArticles(query: Record<string, QueryValue>): Promise<Paginated<FaqArticle>>;
}

export interface NewTicketForm {
    title: string;
    description: string;
    categoryId: string;
    priority: TicketPriority;
}

export type NewTicketErrors = Partial<Record<keyof NewTicketForm | 'files', string>>;

export interface NewTicketResult {
    ticket: Ticket;
    /** Names of the files that could not be attached after the ticket was created. */
    failedFiles: string[];
}

export function validateNewTicket(form: NewTicketForm, files: File[]): NewTicketErrors {
    const errors: NewTicketErrors = {};
    const title = form.title.trim();
    const description = form.description.trim();

    if (title.length === 0) {
        errors.title = 'portal.validation.titleRequired';
    }

    if (title.length > MAX_TITLE_LENGTH) {
        errors.title = 'portal.validation.titleTooLong';
    }

    if (description.length === 0) {
        errors.description = 'portal.validation.descriptionRequired';
    }

    if (description.length > MAX_DESCRIPTION_LENGTH) {
        errors.description = 'portal.validation.descriptionTooLong';
    }

    const fileIssue = findFileIssue(files);

    if (fileIssue !== null) {
        errors.files = fileIssue;
    }

    return errors;
}

/**
 * Ticket opening for the client: live FAQ suggestions while typing the title, a confirmation step when suggestions
 * exist, creation and then one upload per attached file. A failed upload never loses the ticket: it is reported.
 */
export function useNewTicket(api: NewTicketApi) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const form = ref<NewTicketForm>({ title: '', description: '', categoryId: '', priority: 'medium' });
    const files = ref<File[]>([]);
    const categories = ref<Category[]>([]);
    const suggestions = ref<FaqArticle[]>([]);
    const isReviewingSuggestions = ref(false);
    const isSubmitting = ref(false);
    const errors = ref<NewTicketErrors>({});
    const submitError = ref<MappedApiError | null>(null);

    const permissions = computed(() => user.value?.permissions ?? []);
    const canCreate = computed(() => !subscription.isReadOnly.value && permissions.value.includes('tickets.create'));
    const isLinkedToCustomer = computed(
        () => user.value?.customer_id !== null && user.value?.customer_id !== undefined
    );

    let latestSuggestion = 0;
    let suggestionTimer: ReturnType<typeof setTimeout> | null = null;
    let suggestionsAcknowledged = false;

    async function loadCategories(): Promise<void> {
        try {
            categories.value = (await api.categories()).data;
        } catch {
            // Optional field: the form keeps working without categories.
            categories.value = [];
        }
    }

    async function fetchSuggestions(term: string): Promise<void> {
        const requestId = ++latestSuggestion;

        try {
            const response = await api.faqArticles({ search: term, per_page: 4 });

            if (requestId === latestSuggestion) {
                suggestions.value = response.data;
            }
        } catch {
            // Suggestions are a help, never a blocker.
            if (requestId === latestSuggestion) {
                suggestions.value = [];
            }
        }
    }

    function clearTimer(): void {
        if (suggestionTimer !== null) {
            clearTimeout(suggestionTimer);
            suggestionTimer = null;
        }
    }

    watch(
        () => form.value.title,
        (title) => {
            const term = title.trim();

            clearTimer();
            suggestionsAcknowledged = false;
            isReviewingSuggestions.value = false;

            if (term.length < MIN_SUGGESTION_LENGTH) {
                latestSuggestion++;
                suggestions.value = [];

                return;
            }

            suggestionTimer = setTimeout(() => void fetchSuggestions(term), SUGGESTION_DELAY_MS);
        }
    );

    onScopeDispose(clearTimer);

    function addFiles(selected: File[]): void {
        files.value = [...files.value, ...selected].slice(0, MAX_REPLY_FILES);
        errors.value = { ...errors.value, files: findFileIssue(files.value) ?? undefined };
    }

    function removeFile(index: number): void {
        files.value = files.value.filter((_, position) => position !== index);
        errors.value = { ...errors.value, files: findFileIssue(files.value) ?? undefined };
    }

    function dismissSuggestions(): void {
        isReviewingSuggestions.value = false;
    }

    async function create(): Promise<NewTicketResult | null> {
        isSubmitting.value = true;

        try {
            const payload: NewTicketPayload = {
                title: form.value.title.trim(),
                description: form.value.description.trim(),
                priority: form.value.priority,
            };

            if (form.value.categoryId !== '') {
                payload.category_id = Number(form.value.categoryId);
            }

            const ticket = await api.createTicket(payload);
            const failedFiles: string[] = [];

            for (const file of files.value) {
                try {
                    await api.uploadAttachment(ticket.id, file);
                } catch {
                    failedFiles.push(file.name);
                }
            }

            return { ticket, failedFiles };
        } catch (caught) {
            const mapped = mapApiError(caught);

            submitError.value = mapped;
            errors.value = {
                title: mapped.fieldErrors.title,
                description: mapped.fieldErrors.description,
                categoryId: mapped.fieldErrors.category_id,
                priority: mapped.fieldErrors.priority,
            };

            return null;
        } finally {
            isSubmitting.value = false;
        }
    }

    /**
     * First call with FAQ suggestions on screen only asks the client to confirm; `confirmSubmit` skips that step.
     */
    async function submit(): Promise<NewTicketResult | null> {
        submitError.value = null;

        if (!canCreate.value) {
            return null;
        }

        errors.value = validateNewTicket(form.value, files.value);

        if (Object.values(errors.value).some((message) => message !== undefined)) {
            return null;
        }

        if (suggestions.value.length > 0 && !suggestionsAcknowledged) {
            isReviewingSuggestions.value = true;

            return null;
        }

        return create();
    }

    function confirmSubmit(): Promise<NewTicketResult | null> {
        suggestionsAcknowledged = true;
        isReviewingSuggestions.value = false;

        return submit();
    }

    return {
        form,
        files,
        categories,
        suggestions,
        isReviewingSuggestions,
        isSubmitting,
        errors,
        submitError,
        canCreate,
        isLinkedToCustomer,
        loadCategories,
        addFiles,
        removeFile,
        dismissSuggestions,
        submit,
        confirmSubmit,
    };
}
