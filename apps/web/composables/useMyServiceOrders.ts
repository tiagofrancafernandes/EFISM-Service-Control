import { computed, ref } from 'vue';
import type { FieldServiceOrder, Paginated } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { groupOrders } from '../utils/fieldOrders';

export type OrderTab = 'inProgress' | 'today' | 'upcoming';

export interface MyOrdersApi {
    list(): Promise<Paginated<FieldServiceOrder>>;
}

/**
 * "My service orders" of the technician, grouped as running / due today / upcoming. When something is already
 * running the screen opens on it, otherwise on today's orders.
 */
export function useMyServiceOrders(api: MyOrdersApi, now: () => Date = () => new Date()) {
    const orders = ref<FieldServiceOrder[]>([]);
    const isLoading = ref(false);
    const loadError = ref<MappedApiError | null>(null);
    const activeTab = ref<OrderTab>('today');

    const groups = computed(() => groupOrders(orders.value, now()));
    const visibleOrders = computed(() => groups.value[activeTab.value]);
    const counts = computed(() => ({
        inProgress: groups.value.inProgress.length,
        today: groups.value.today.length,
        upcoming: groups.value.upcoming.length,
    }));

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            orders.value = (await api.list()).data;
        } catch (caught) {
            loadError.value = mapApiError(caught);
            isLoading.value = false;

            return;
        }

        if (counts.value.inProgress > 0) {
            activeTab.value = 'inProgress';
        }

        isLoading.value = false;
    }

    function selectTab(tab: OrderTab): void {
        activeTab.value = tab;
    }

    return { orders, groups, counts, visibleOrders, activeTab, isLoading, loadError, load, selectTab };
}
