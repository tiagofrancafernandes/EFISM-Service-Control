import { computed, ref } from 'vue';
import { useAuthSession } from '@saas/ui';
import type { FieldServiceOrder, Paginated } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';

export interface TicketServiceOrdersApi {
    forTicket(ticketId: number): Promise<Paginated<FieldServiceOrder>>;
}

/**
 * Orders created from one ticket, for the side panel of the ticket detail. Only sessions allowed to see every order
 * ask for them; a failure degrades to an inline error instead of breaking the ticket screen.
 */
export function useTicketServiceOrders(api: TicketServiceOrdersApi, ticketId: number) {
    const { user } = useAuthSession();

    const orders = ref<FieldServiceOrder[]>([]);
    const isLoading = ref(false);
    const error = ref<MappedApiError | null>(null);

    const canView = computed(() => (user.value?.permissions ?? []).includes('service-orders.view-any'));

    async function load(): Promise<void> {
        if (!canView.value) {
            return;
        }

        isLoading.value = true;
        error.value = null;

        try {
            orders.value = (await api.forTicket(ticketId)).data;
        } catch (caught) {
            error.value = mapApiError(caught);
            orders.value = [];
        } finally {
            isLoading.value = false;
        }
    }

    return { orders, isLoading, error, canView, load };
}
