import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, useSubscription } from '@saas/ui';
import { useTicketDetail } from '../../composables/useTicketDetail';
import type { Ticket } from '../../types/api';
import { resetSharedState } from '../helpers';
import {
    ADMIN_PERMISSIONS,
    AGENT_PERMISSIONS,
    CLIENT_PERMISSIONS,
    TECHNICIAN_PERMISSIONS,
    signInWithPermissions,
} from '../apiMock';

function ticket(partial: Partial<Ticket> = {}): Ticket {
    return {
        id: 5,
        protocol: '2026-000005',
        status: 'open',
        allowed_transitions: ['in_progress', 'resolved'],
        assignee_id: null,
        tags: ['#a'],
        ...partial,
    } as Ticket;
}

function makeApi() {
    return {
        get: vi.fn().mockResolvedValue(ticket()),
        changeStatus: vi.fn().mockResolvedValue(ticket({ status: 'in_progress', allowed_transitions: ['resolved'] })),
        assign: vi.fn().mockResolvedValue(ticket({ assignee_id: 1 })),
        updateTags: vi.fn().mockResolvedValue(ticket({ tags: ['#a', '#b'] })),
        convertToServiceOrder: vi.fn().mockResolvedValue({ data: { id: 77 } }),
    };
}

describe('useTicketDetail', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('loads the ticket and exposes agent capabilities', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(api.get).toHaveBeenCalledWith(5);
        expect(detail.ticket.value?.protocol).toBe('2026-000005');
        expect(detail.capabilities.value.canChangeStatus).toBe(true);
    });

    it('maps a 404 on load', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.get.mockRejectedValueOnce(new HttpError(404, 'Not found', null, null));

        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(detail.loadError.value?.kind).toBe('notFound');
        expect(detail.ticket.value).toBeNull();
    });

    it('maps a 403 on load (ticket outside the agent departments)', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.get.mockRejectedValueOnce(new HttpError(403, 'Forbidden', null, null));

        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(detail.loadError.value?.kind).toBe('forbidden');
    });

    it('changes the status through an allowed transition and updates the ticket', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.changeStatus('in_progress')).toBe(true);
        expect(api.changeStatus).toHaveBeenCalledWith(5, 'in_progress');
        expect(detail.ticket.value?.status).toBe('in_progress');
        expect(detail.ticket.value?.allowed_transitions).toEqual(['resolved']);
    });

    it('never calls the API for a transition the state machine does not allow', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.changeStatus('waiting_part')).toBe(false);
        expect(api.changeStatus).not.toHaveBeenCalled();
    });

    it('reloads the ticket on 422 so the transition list is fresh again', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.changeStatus.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, { errors: { status: ['Invalid transition'] } })
        );

        const detail = useTicketDetail(api, 5);

        await detail.load();
        api.get.mockClear();
        api.get.mockResolvedValueOnce(ticket({ status: 'resolved', allowed_transitions: ['closed'] }));

        expect(await detail.changeStatus('in_progress')).toBe(false);
        expect(detail.actionError.value?.kind).toBe('validation');
        expect(detail.actionError.value?.serverMessage).toBe('Invalid transition');
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(detail.ticket.value?.status).toBe('resolved');
    });

    it('handles a 409 conflict by reloading', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.assign.mockRejectedValueOnce(new HttpError(409, 'Conflict', null, null));

        const detail = useTicketDetail(api, 5);

        await detail.load();
        api.get.mockClear();

        expect(await detail.assign(3)).toBe(false);
        expect(detail.actionError.value?.kind).toBe('conflict');
        expect(api.get).toHaveBeenCalledTimes(1);
    });

    it('surfaces a 403 from the API without hiding the ticket', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.assign.mockRejectedValueOnce(new HttpError(403, 'Forbidden', null, null));

        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.assign(3)).toBe(false);
        expect(detail.actionError.value?.kind).toBe('forbidden');
        expect(detail.ticket.value).not.toBeNull();
    });

    it('assigns and unassigns', async () => {
        await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();
        await detail.assign(1);
        await detail.assign(null);

        expect(api.assign).toHaveBeenNthCalledWith(1, 5, 1);
        expect(api.assign).toHaveBeenNthCalledWith(2, 5, null);
    });

    it('updates tags', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();
        await detail.setTags(['#a', '#b']);

        expect(api.updateTags).toHaveBeenCalledWith(5, ['#a', '#b']);
        expect(detail.ticket.value?.tags).toEqual(['#a', '#b']);
    });

    it('converts to a service order, keeps the new order id and reloads the ticket', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.convertToServiceOrder()).toBe(true);
        expect(api.convertToServiceOrder).toHaveBeenCalledWith(5, undefined);
        expect(detail.createdServiceOrderId.value).toBe(77);
    });

    it('reports a duplicate conversion (422) without losing the ticket', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.convertToServiceOrder.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, { errors: { ticket: ['An active service order already exists.'] } })
        );

        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.convertToServiceOrder()).toBe(false);
        expect(detail.actionError.value?.serverMessage).toBe('An active service order already exists.');
        expect(detail.createdServiceOrderId.value).toBeNull();
    });

    it.each([
        ['client', CLIENT_PERMISSIONS],
        ['technician', TECHNICIAN_PERMISSIONS],
    ])('blocks every staff action for a %s without calling the API', async (role, permissions) => {
        await signInWithPermissions([role], permissions);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.changeStatus('in_progress')).toBe(false);
        expect(await detail.assign(1)).toBe(false);
        expect(await detail.setTags(['x'])).toBe(false);
        expect(await detail.convertToServiceOrder()).toBe(false);
        expect(api.changeStatus).not.toHaveBeenCalled();
        expect(api.assign).not.toHaveBeenCalled();
        expect(api.updateTags).not.toHaveBeenCalled();
        expect(api.convertToServiceOrder).not.toHaveBeenCalled();
    });

    it('blocks writes in a read-only subscription', async () => {
        await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        const api = makeApi();
        const detail = useTicketDetail(api, 5);

        await detail.load();
        useSubscription().setReadOnly(true);

        expect(await detail.changeStatus('in_progress')).toBe(false);
        expect(api.changeStatus).not.toHaveBeenCalled();
    });

    it('blocks edits on a closed ticket', async () => {
        await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        const api = makeApi();

        api.get.mockResolvedValue(ticket({ status: 'closed', allowed_transitions: [] }));

        const detail = useTicketDetail(api, 5);

        await detail.load();

        expect(await detail.assign(1)).toBe(false);
        expect(api.assign).not.toHaveBeenCalled();
    });
});
