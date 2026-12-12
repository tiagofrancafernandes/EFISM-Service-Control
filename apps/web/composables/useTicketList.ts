import { ref } from 'vue';
import type { Paginated, PaginationMeta, Ticket } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import {
    buildTicketQuery,
    DEFAULT_PER_PAGE,
    emptyTicketFilters,
    type QueryValue,
    type TicketFilters,
} from '../utils/ticketQuery';

export interface TicketListApi {
    list(query: Record<string, QueryValue>): Promise<Paginated<Ticket>>;
}

/**
 * Ticket queue state: filters, pagination and loading. Changing a filter always goes back to the first page, and
 * only the latest response is applied (a slow earlier request never overwrites a newer one).
 */
export function useTicketList(api: TicketListApi, initial?: { filters?: TicketFilters; page?: number }) {
    const tickets = ref<Ticket[]>([]);
    const meta = ref<PaginationMeta | null>(null);
    const filters = ref<TicketFilters>(initial?.filters ?? emptyTicketFilters());
    const page = ref(initial?.page ?? 1);
    const isLoading = ref(false);
    const hasLoaded = ref(false);
    const error = ref<MappedApiError | null>(null);

    let latestRequest = 0;

    async function load(): Promise<void> {
        const requestId = ++latestRequest;

        isLoading.value = true;
        error.value = null;

        try {
            const response = await api.list(buildTicketQuery(filters.value, page.value, DEFAULT_PER_PAGE));

            if (requestId !== latestRequest) {
                return;
            }

            tickets.value = response.data;
            meta.value = response.meta;
        } catch (caught) {
            if (requestId !== latestRequest) {
                return;
            }

            error.value = mapApiError(caught);
            tickets.value = [];
            meta.value = null;
        } finally {
            if (requestId === latestRequest) {
                isLoading.value = false;
                hasLoaded.value = true;
            }
        }
    }

    async function applyFilters(patch: Partial<TicketFilters>): Promise<void> {
        filters.value = { ...filters.value, ...patch };
        page.value = 1;

        await load();
    }

    async function resetFilters(): Promise<void> {
        filters.value = emptyTicketFilters();
        page.value = 1;

        await load();
    }

    async function goToPage(target: number): Promise<void> {
        const lastPage = meta.value?.last_page ?? 1;

        if (target < 1 || target > lastPage || target === page.value) {
            return;
        }

        page.value = target;

        await load();
    }

    return { tickets, meta, filters, page, isLoading, hasLoaded, error, load, applyFilters, resetFilters, goToPage };
}
