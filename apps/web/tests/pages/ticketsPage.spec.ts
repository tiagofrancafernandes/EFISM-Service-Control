import { beforeEach, describe, expect, it } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import TicketsPage from '../../pages/agent/tickets/index.vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { AGENT_PERMISSIONS, ADMIN_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeTicket, paginated } from '../fixtures';
import { routeState, routerState } from '../nuxtStubs';

const LIST = '/api/tenant/tickets';

async function mountPage(
    roles = ['agent'],
    permissions = AGENT_PERMISSIONS,
    tickets = [makeTicket()],
    listOverride?: Response
) {
    const api = await signInWithPermissions(roles, permissions);

    api.on('GET', LIST, listOverride ?? jsonResponse(200, paginated(tickets, { last_page: 3, total: 40 })));
    api.on('GET', '/api/tenant/departments', jsonResponse(200, paginated([{ id: 1, name: 'Support' }])));
    api.on(
        'GET',
        '/api/tenant/users',
        jsonResponse(200, { data: [{ id: 4, name: 'Bob', roles: ['agent'], permissions: [] }] })
    );

    const wrapper = mountWithApp(TicketsPage);

    await flushPromises();

    return { api, wrapper };
}

describe('tickets list page', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.query = {};
        routerState.replace.mockClear();
    });

    it('loads the queue with default sorting and renders rows with protocol and SLA state', async () => {
        const { api, wrapper } = await mountPage();
        const [call] = api.callsTo('GET', LIST);

        expect(call.url.searchParams.get('sort')).toBe('-created_at');
        expect(call.url.searchParams.get('page')).toBe('1');
        expect(wrapper.findAll('[data-test="ticket-row"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('2026-000005');
        expect(wrapper.get('[data-sla-state]').text()).toContain('On track');
    });

    it('restores filters and page from the URL on first load', async () => {
        routeState.query = { status: 'open', priority: 'high', page: '2', tags: '#vip', assignee: 'mine' };

        const { api } = await mountPage();
        const params = api.callsTo('GET', LIST)[0].url.searchParams;

        expect(params.get('status')).toBe('open');
        expect(params.get('priority')).toBe('high');
        expect(params.get('page')).toBe('2');
        expect(params.get('tag')).toBe('#vip');
        expect(params.get('mine')).toBe('1');
    });

    it('requests page 1 with the new status when a filter changes and mirrors it in the URL', async () => {
        routeState.query = { page: '2' };

        const { api, wrapper } = await mountPage();

        await wrapper.get('#filter-status').setValue('in_progress');
        await flushPromises();

        const last = api.callsTo('GET', LIST).at(-1)!;

        expect(last.url.searchParams.get('status')).toBe('in_progress');
        expect(last.url.searchParams.get('page')).toBe('1');
        expect(routerState.replace).toHaveBeenLastCalledWith({ query: { status: 'in_progress' } });
    });

    it('requests the next page from the pagination bar', async () => {
        const { api, wrapper } = await mountPage();

        await wrapper.get('[data-test="page-next"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('GET', LIST).at(-1)!.url.searchParams.get('page')).toBe('2');
        expect(routerState.replace).toHaveBeenLastCalledWith({ query: { page: '2' } });
    });

    it('lets an admin filter by any staff member and sends assignee_id', async () => {
        const { api, wrapper } = await mountPage(['admin'], ADMIN_PERMISSIONS);

        await wrapper.get('#filter-assignee').setValue('4');
        await flushPromises();

        expect(api.callsTo('GET', LIST).at(-1)!.url.searchParams.get('assignee_id')).toBe('4');
    });

    it('does not request the user directory for an agent (admin only on the API)', async () => {
        const { api } = await mountPage();

        expect(api.callsTo('GET', '/api/tenant/users')).toHaveLength(0);
        expect(api.callsTo('GET', '/api/tenant/departments')).toHaveLength(1);
    });

    it('shows an empty state, with a different message when filters are active', async () => {
        const { wrapper } = await mountPage(['agent'], AGENT_PERMISSIONS, []);

        expect(wrapper.get('[data-test="tickets-empty"]').text()).toContain('There are no tickets yet.');

        await wrapper.get('#filter-status').setValue('closed');
        await flushPromises();

        expect(wrapper.get('[data-test="tickets-empty"]').text()).toContain('No ticket matches these filters.');
    });

    it('shows a permission error when the API answers 403', async () => {
        const { wrapper } = await mountPage(
            ['agent'],
            AGENT_PERMISSIONS,
            [],
            jsonResponse(403, { message: 'This action is unauthorized.' })
        );

        expect(wrapper.get('[role="alert"]').text()).toContain('You do not have permission');
        expect(wrapper.find('[data-test="tickets-empty"]').exists()).toBe(false);
    });

    it('shows a validation error when the API answers 422', async () => {
        const { wrapper } = await mountPage(
            ['agent'],
            AGENT_PERMISSIONS,
            [],
            jsonResponse(422, { message: 'Invalid', errors: { status: ['The selected status is invalid.'] } })
        );

        expect(wrapper.get('[role="alert"]').text()).toContain('The selected status is invalid.');
    });
});
