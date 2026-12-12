import { ref } from 'vue';
import type { SlaTemplate } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import type { AdminApi } from './useAdminApi';

/**
 * Template catalog (Urgent / Medium / Normal) and its import into real policies, optionally as the tenant default.
 */
export function useSlaTemplates(api: AdminApi, onImported: () => Promise<void> | void) {
    const templates = ref<SlaTemplate[]>([]);
    const selected = ref<string[]>([]);
    const defaultKey = ref('');
    const isLoading = ref(false);
    const isImporting = ref(false);
    const error = ref<MappedApiError | null>(null);

    async function load(): Promise<void> {
        isLoading.value = true;
        error.value = null;

        try {
            templates.value = (await api.sla.templates()).data;
        } catch (caught) {
            error.value = mapApiError(caught);
        } finally {
            isLoading.value = false;
        }
    }

    function toggle(key: string): void {
        if (selected.value.includes(key)) {
            selected.value = selected.value.filter((item) => item !== key);

            if (defaultKey.value === key) {
                defaultKey.value = '';
            }

            return;
        }

        selected.value = [...selected.value, key];
    }

    function setDefault(key: string): void {
        if (selected.value.includes(key)) {
            defaultKey.value = defaultKey.value === key ? '' : key;
        }
    }

    async function importSelected(): Promise<boolean> {
        if (selected.value.length === 0) {
            error.value = null;

            return false;
        }

        isImporting.value = true;
        error.value = null;

        try {
            await api.sla.importTemplates(
                selected.value.map((key) => ({
                    key,
                    is_default: key === defaultKey.value,
                }))
            );

            selected.value = [];
            defaultKey.value = '';

            await onImported();

            return true;
        } catch (caught) {
            error.value = mapApiError(caught);

            return false;
        } finally {
            isImporting.value = false;
        }
    }

    return { templates, selected, defaultKey, isLoading, isImporting, error, load, toggle, setDefault, importSelected };
}
