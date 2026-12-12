import { computed, ref } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import type { Ticket, TicketStatus } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { resolveTicketCapabilities } from '../utils/ticketCapabilities';

export interface TicketDetailApi {
    get(id: number): Promise<Ticket>;
    changeStatus(id: number, status: TicketStatus): Promise<Ticket>;
    assign(id: number, assigneeId: number | null): Promise<Ticket>;
    updateTags(id: number, tags: string[]): Promise<Ticket>;
    convertToServiceOrder(id: number, justification?: string): Promise<{ data: { id: number } }>;
}

/**
 * One ticket plus the actions that change it. Every action returns whether it succeeded and exposes a mapped error;
 * a 409/422 (stale state machine, invalid assignee) also reloads the ticket so the controls reflect the truth.
 */
export function useTicketDetail(api: TicketDetailApi, ticketId: number) {
    const { user } = useAuthSession();
    const subscription = useSubscription();

    const ticket = ref<Ticket | null>(null);
    const isLoading = ref(false);
    const isBusy = ref(false);
    const loadError = ref<MappedApiError | null>(null);
    const actionError = ref<MappedApiError | null>(null);
    const createdServiceOrderId = ref<number | null>(null);

    const capabilities = computed(() =>
        resolveTicketCapabilities(user.value?.permissions ?? [], ticket.value, subscription.isReadOnly.value)
    );

    async function load(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            ticket.value = await api.get(ticketId);
        } catch (caught) {
            loadError.value = mapApiError(caught);
            ticket.value = null;
        } finally {
            isLoading.value = false;
        }
    }

    async function run(action: () => Promise<Ticket | null>): Promise<boolean> {
        isBusy.value = true;
        actionError.value = null;

        try {
            const updated = await action();

            if (updated !== null) {
                ticket.value = updated;
            }

            return true;
        } catch (caught) {
            const mapped = mapApiError(caught);

            actionError.value = mapped;

            if (mapped.kind === 'conflict' || mapped.kind === 'validation') {
                await load();
            }

            return false;
        } finally {
            isBusy.value = false;
        }
    }

    function changeStatus(status: TicketStatus): Promise<boolean> {
        if (!capabilities.value.canChangeStatus || !ticket.value?.allowed_transitions.includes(status)) {
            return Promise.resolve(false);
        }

        return run(() => api.changeStatus(ticketId, status));
    }

    function assign(assigneeId: number | null): Promise<boolean> {
        if (!capabilities.value.canAssign) {
            return Promise.resolve(false);
        }

        return run(() => api.assign(ticketId, assigneeId));
    }

    function setTags(tags: string[]): Promise<boolean> {
        if (!capabilities.value.canEditTags) {
            return Promise.resolve(false);
        }

        return run(() => api.updateTags(ticketId, tags));
    }

    function convertToServiceOrder(justification?: string): Promise<boolean> {
        if (!capabilities.value.canConvertToServiceOrder) {
            return Promise.resolve(false);
        }

        return run(async () => {
            const response = await api.convertToServiceOrder(ticketId, justification);

            createdServiceOrderId.value = response.data.id;

            return api.get(ticketId);
        });
    }

    return {
        ticket,
        isLoading,
        isBusy,
        loadError,
        actionError,
        createdServiceOrderId,
        capabilities,
        load,
        changeStatus,
        assign,
        setTags,
        convertToServiceOrder,
    };
}
