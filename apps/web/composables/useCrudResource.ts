import { ref, type Ref } from 'vue';
import type { Paginated, PaginationMeta } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import type { FormErrors } from '../utils/adminValidation';
import type { QueryValue } from '../utils/ticketQuery';

export interface CrudConfig<T extends { id: number }, Form> {
    list(query: Record<string, QueryValue>): Promise<Paginated<T> | { data: T[] }>;
    create(payload: Record<string, unknown>): Promise<unknown>;
    update(id: number, payload: Record<string, unknown>): Promise<unknown>;
    remove?(id: number): Promise<unknown>;
    validate(form: Form, editing: T | null): FormErrors;
    toPayload(form: Form, editing: T | null): Record<string, unknown>;
    emptyForm(): Form;
    toForm(item: T): Form;
    /** Maps API field names (422) to form field names when they differ. */
    fieldMap?: Record<string, string>;
    perPage?: number;
}

/**
 * Generic list + create/edit/delete state for the admin screens. Validation runs before any request; 422 field errors
 * are mapped back to the form, other failures surface as a single mapped error.
 */
export function useCrudResource<T extends { id: number }, Form>(config: CrudConfig<T, Form>) {
    const items = ref([]) as Ref<T[]>;
    const meta = ref<PaginationMeta | null>(null);
    const search = ref('');
    const page = ref(1);
    const isLoading = ref(false);
    const isSaving = ref(false);
    const error = ref<MappedApiError | null>(null);
    const isFormOpen = ref(false);
    const editing = ref(null) as Ref<T | null>;
    const form = ref(config.emptyForm()) as Ref<Form>;
    const formErrors = ref<FormErrors>({});
    const formError = ref<MappedApiError | null>(null);

    async function load(): Promise<void> {
        isLoading.value = true;
        error.value = null;

        try {
            const query: Record<string, QueryValue> = { page: page.value, per_page: config.perPage ?? 15 };

            if (search.value.trim() !== '') {
                query.search = search.value.trim();
            }

            const response = await config.list(query);

            items.value = response.data;
            meta.value = 'meta' in response ? response.meta : null;
        } catch (caught) {
            error.value = mapApiError(caught);
            items.value = [];
        } finally {
            isLoading.value = false;
        }
    }

    async function applySearch(value: string): Promise<void> {
        search.value = value;
        page.value = 1;

        await load();
    }

    async function goToPage(target: number): Promise<void> {
        if (meta.value === null || target < 1 || target > meta.value.last_page || target === page.value) {
            return;
        }

        page.value = target;

        await load();
    }

    function openCreate(): void {
        editing.value = null;
        form.value = config.emptyForm();
        formErrors.value = {};
        formError.value = null;
        isFormOpen.value = true;
    }

    function openEdit(item: T): void {
        editing.value = item;
        form.value = config.toForm(item);
        formErrors.value = {};
        formError.value = null;
        isFormOpen.value = true;
    }

    function closeForm(): void {
        isFormOpen.value = false;
    }

    async function save(): Promise<boolean> {
        formError.value = null;
        formErrors.value = config.validate(form.value, editing.value);

        if (Object.keys(formErrors.value).length > 0) {
            return false;
        }

        isSaving.value = true;

        try {
            const payload = config.toPayload(form.value, editing.value);

            if (editing.value === null) {
                await config.create(payload);
            }

            if (editing.value !== null) {
                await config.update(editing.value.id, payload);
            }

            isFormOpen.value = false;

            await load();

            return true;
        } catch (caught) {
            const mapped = mapApiError(caught);
            const fieldErrors: FormErrors = {};

            for (const [field, message] of Object.entries(mapped.fieldErrors)) {
                fieldErrors[config.fieldMap?.[field] ?? field] = message;
            }

            formError.value = mapped;
            formErrors.value = fieldErrors;

            return false;
        } finally {
            isSaving.value = false;
        }
    }

    async function remove(item: T): Promise<boolean> {
        if (config.remove === undefined) {
            return false;
        }

        error.value = null;

        try {
            await config.remove(item.id);
            await load();

            return true;
        } catch (caught) {
            error.value = mapApiError(caught);

            return false;
        }
    }

    return {
        items,
        meta,
        search,
        page,
        isLoading,
        isSaving,
        error,
        isFormOpen,
        editing,
        form,
        formErrors,
        formError,
        load,
        applySearch,
        goToPage,
        openCreate,
        openEdit,
        closeForm,
        save,
        remove,
    };
}
