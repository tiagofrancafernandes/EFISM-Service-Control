import { ref } from 'vue';
import type { FieldServiceOrder, Paginated, PaginationMeta } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import {
    buildServiceOrderQuery,
    emptyServiceOrderFilters,
    SERVICE_ORDER_PER_PAGE,
    type ServiceOrderFilters,
} from '../utils/serviceOrderQuery';
import type { QueryValue } from '../utils/ticketQuery';

export interface ServiceOrderListApi {
    list(query: Record<string, QueryValue>): Promise<Paginated<FieldServiceOrder>>;
}

/**
 * Service order queue state for agents: filters, pagination and loading. Changing a filter goes back to the first
 * page and only the latest response is applied.
 */
export function useServiceOrderList(
    api: ServiceOrderListApi,
    initial?: { filters?: ServiceOrderFilters; page?: number }
) {
    const orders = ref<FieldServiceOrder[]>([]);
    const meta = ref<PaginationMeta | null>(null);
    const filters = ref<ServiceOrderFilters>(initial?.filters ?? emptyServiceOrderFilters());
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
            const response = await api.list(buildServiceOrderQuery(filters.value, page.value, SERVICE_ORDER_PER_PAGE));

            if (requestId !== latestRequest) {
                return;
            }

            orders.value = response.data;
            meta.value = response.meta;
        } catch (caught) {
            if (requestId !== latestRequest) {
                return;
            }

            error.value = mapApiError(caught);
            orders.value = [];
            meta.value = null;
        } finally {
            if (requestId === latestRequest) {
                isLoading.value = false;
                hasLoaded.value = true;
            }
        }
    }

    async function applyFilters(patch: Partial<ServiceOrderFilters>): Promise<void> {
        filters.value = { ...filters.value, ...patch };
        page.value = 1;

        await load();
    }

    async function resetFilters(): Promise<void> {
        filters.value = emptyServiceOrderFilters();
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

    return { orders, meta, filters, page, isLoading, hasLoaded, error, load, applyFilters, resetFilters, goToPage };
}
