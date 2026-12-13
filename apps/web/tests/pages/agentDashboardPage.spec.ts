import { beforeEach, describe, expect, it } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import DashboardPage from '../../pages/agent/index.vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { AGENT_PERMISSIONS, SERVICE_ORDER_AGENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeFieldOrder, makeTicket, paginated } from '../fixtures';

const LIST = '/api/tenant/service-orders';

describe('agent dashboard page', () => {
    beforeEach(() => resetSharedState());

    async function mountDashboard(permissions = SERVICE_ORDER_AGENT_PERMISSIONS, failTickets = false) {
        const api = await signInWithPermissions(['agent'], permissions);

        api.on('GET', '/api/tenant/tickets', (call) => {
            if (failTickets) {
                return jsonResponse(500, { message: 'boom' });
            }

            if (call.url.searchParams.get('per_page') === '100') {
                return jsonResponse(
                    200,
                    paginated([
                        makeTicket({ id: 1, sla_state: 'breached', title: 'Server down' }),
                        makeTicket({ id: 2 }),
                    ])
                );
            }

            return jsonResponse(200, paginated([], { total: 4 }));
        });
        api.on('GET', LIST, (call) =>
            call.url.searchParams.get('scheduled_from')
                ? jsonResponse(200, paginated([makeFieldOrder({ title: 'Visit ACME' })]))
                : jsonResponse(200, paginated([], { total: 6 }))
        );

        const wrapper = mountWithApp(DashboardPage);

        await flushPromises();

        return { api, wrapper };
    }

    it('shows counters, SLA at risk and the orders of the day', async () => {
        const { wrapper } = await mountDashboard();
        const values = wrapper.findAll('[data-test="stat-value"]').map((node) => node.text());

        expect(values).toHaveLength(9);
        expect(values.slice(0, 6)).toEqual(['4', '4', '4', '4', '4', '4']);
        expect(wrapper.findAll('[data-test="sla-item"]')).toHaveLength(1);
        expect(wrapper.get('[data-test="sla-item"]').text()).toContain('Server down');
        expect(wrapper.get('[data-test="today-item"]').text()).toContain('Visit ACME');
        expect(wrapper.html()).toContain('/agent/tickets?assignee=unassigned');
    });

    it('hides the service order blocks without service-orders.view-any', async () => {
        const { api, wrapper } = await mountDashboard(AGENT_PERMISSIONS);

        expect(wrapper.findAll('[data-test="stat-card"]')).toHaveLength(6);
        expect(wrapper.find('[data-test="today-empty"]').exists()).toBe(false);
        expect(api.callsTo('GET', LIST)).toHaveLength(0);
    });

    it('offers a retry when every request fails', async () => {
        const { api, wrapper } = await mountDashboard(AGENT_PERMISSIONS, true);

        expect(wrapper.get('[data-test="dashboard-error"]').exists()).toBe(true);
        expect(wrapper.get('[data-test="stat-value"]').text()).toBe('—');

        const before = api.callsTo('GET', '/api/tenant/tickets').length;

        await wrapper.get('[data-test="dashboard-retry"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('GET', '/api/tenant/tickets').length).toBeGreaterThan(before);
    });

    it('shows empty states when nothing is at risk or scheduled', async () => {
        const api = await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        api.on('GET', '/api/tenant/tickets', jsonResponse(200, paginated([])));
        api.on('GET', LIST, jsonResponse(200, paginated([])));

        const wrapper = mountWithApp(DashboardPage);

        await flushPromises();

        expect(wrapper.find('[data-test="sla-empty"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="today-empty"]').exists()).toBe(true);
    });
});
