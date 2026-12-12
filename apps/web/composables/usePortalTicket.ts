import { computed, ref } from 'vue';
import type { PortalServiceOrder, Ticket } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { resolvePortalProgress } from '../utils/portalProgress';

export interface PortalTicketApi {
    get(id: number): Promise<Ticket>;
    serviceOrders(ticketId: number): Promise<{ data: PortalServiceOrder[] }>;
}

/**
 * One of the client's tickets plus its service orders and the derived progress. A ticket of someone else answers
 * 403/404 and ends up in `loadError`; the service orders are optional (their failure never hides the ticket).
 */
export function usePortalTicket(api: PortalTicketApi, ticketId: number) {
    const ticket = ref<Ticket | null>(null);
    const orders = ref<PortalServiceOrder[]>([]);
    const isLoading = ref(false);
    const loadError = ref<MappedApiError | null>(null);

    const progress = computed(() => {
        if (ticket.value === null) {
            return null;
        }

        return resolvePortalProgress(ticket.value.status, orders.value);
    });
    const isClosed = computed(() => ticket.value?.status === 'closed');

    async function loadOrders(): Promise<void> {
        try {
            orders.value = (await api.serviceOrders(ticketId)).data;
        } catch {
            orders.value = [];
        }
    }

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            ticket.value = await api.get(ticketId);
        } catch (caught) {
            loadError.value = mapApiError(caught);
            ticket.value = null;
            orders.value = [];
            isLoading.value = false;

            return;
        }

        await loadOrders();

        isLoading.value = false;
    }

    return { ticket, orders, progress, isLoading, loadError, isClosed, load };
}
