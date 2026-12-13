import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { useTicketServiceOrders } from '../../composables/useTicketServiceOrders';
import { useTechnicianLookup } from '../../composables/useTechnicianLookup';
import { resetSharedState } from '../helpers';
import {
    AGENT_PERMISSIONS,
    SERVICE_ORDER_ADMIN_PERMISSIONS,
    SERVICE_ORDER_AGENT_PERMISSIONS,
    signInWithPermissions,
} from '../apiMock';
import { makeFieldOrder, paginated } from '../fixtures';
import type { TenantUser } from '../../types/api';

describe('useTicketServiceOrders', () => {
    beforeEach(() => resetSharedState());

    it('loads the orders of the ticket for sessions that can see every order', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const forTicket = vi.fn().mockResolvedValue(paginated([makeFieldOrder()]));
        const state = useTicketServiceOrders({ forTicket }, 5);

        await state.load();

        expect(forTicket).toHaveBeenCalledWith(5);
        expect(state.canView.value).toBe(true);
        expect(state.orders.value).toHaveLength(1);
    });

    it('does not call the API without service-orders.view-any', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const forTicket = vi.fn();
        const state = useTicketServiceOrders({ forTicket }, 5);

        await state.load();

        expect(state.canView.value).toBe(false);
        expect(forTicket).not.toHaveBeenCalled();
    });

    it('degrades to an inline error on failure', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const forTicket = vi.fn().mockRejectedValue(new HttpError(500, 'boom', null, null));
        const state = useTicketServiceOrders({ forTicket }, 5);

        await state.load();

        expect(state.error.value?.kind).toBe('unknown');
        expect(state.orders.value).toEqual([]);
        expect(state.isLoading.value).toBe(false);
    });
});

describe('useTechnicianLookup', () => {
    beforeEach(() => resetSharedState());

    const technician = { id: 7, name: 'Tom', roles: ['technician'] } as TenantUser;
    const agent = { id: 8, name: 'Ana', roles: ['agent'] } as TenantUser;

    it('lists only technicians for users.manage sessions', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const users = vi.fn().mockResolvedValue({ data: [technician, agent] });
        const lookup = useTechnicianLookup({ users });

        await lookup.load();

        expect(users).toHaveBeenCalledWith('technician');
        expect(lookup.technicians.value).toEqual([technician]);
    });

    it('does not ask the API without users.manage', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const users = vi.fn();
        const lookup = useTechnicianLookup({ users });

        await lookup.load();

        expect(users).not.toHaveBeenCalled();
        expect(lookup.technicians.value).toEqual([]);
    });

    it('degrades to an empty list when the directory fails', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const lookup = useTechnicianLookup({ users: vi.fn().mockRejectedValue(new HttpError(403, 'No', null, null)) });

        await lookup.load();

        expect(lookup.technicians.value).toEqual([]);
    });
});
