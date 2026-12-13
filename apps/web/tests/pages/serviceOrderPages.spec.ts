import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { useSubscription } from '@saas/ui';
import ServiceOrdersPage from '../../pages/agent/service-orders/index.vue';
import ServiceOrderPage from '../../pages/agent/service-orders/[id].vue';
import * as pdfDelivery from '../../utils/pdfDelivery';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { SERVICE_ORDER_ADMIN_PERMISSIONS, SERVICE_ORDER_AGENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeFieldOrder, makePhoto, paginated } from '../fixtures';
import { routeState, routerState } from '../nuxtStubs';

const LIST = '/api/tenant/service-orders';
const ONE = `${LIST}/3`;

async function mountList(permissions = SERVICE_ORDER_AGENT_PERMISSIONS, orders = [makeFieldOrder()], list?: Response) {
    const api = await signInWithPermissions(['agent'], permissions);

    api.on('GET', LIST, list ?? jsonResponse(200, paginated(orders, { last_page: 2, total: 20 })));
    api.on(
        'GET',
        '/api/tenant/users',
        jsonResponse(200, { data: [{ id: 7, name: 'Tom Tech', roles: ['technician'] }] })
    );

    const wrapper = mountWithApp(ServiceOrdersPage);

    await flushPromises();

    return { api, wrapper };
}

describe('service orders list page', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.query = {};
        routerState.replace.mockClear();
    });

    it('renders the queue with links to the detail', async () => {
        const { api, wrapper } = await mountList();

        expect(api.callsTo('GET', LIST)[0].url.searchParams.get('per_page')).toBe('15');
        expect(wrapper.findAll('[data-test="order-row"]')).toHaveLength(1);
        expect(wrapper.html()).toContain('/agent/service-orders/3');
    });

    it('restores filters from the URL and mirrors changes back', async () => {
        routeState.query = { status: 'pending', page: '2' };

        const { api, wrapper } = await mountList();
        const first = api.callsTo('GET', LIST)[0].url.searchParams;

        expect(first.get('status')).toBe('pending');
        expect(first.get('page')).toBe('2');

        await wrapper.get('#so-filter-status').setValue('scheduled');
        await flushPromises();

        expect(api.callsTo('GET', LIST).at(-1)!.url.searchParams.get('page')).toBe('1');
        expect(routerState.replace).toHaveBeenLastCalledWith({ query: { status: 'scheduled' } });
    });

    it('requests the next page', async () => {
        const { api, wrapper } = await mountList();

        await wrapper.get('[data-test="page-next"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('GET', LIST).at(-1)!.url.searchParams.get('page')).toBe('2');
    });

    it('shows the technician filter only to sessions that can list technicians', async () => {
        const agent = await mountList();

        expect(agent.wrapper.find('#so-filter-technician').exists()).toBe(false);
        expect(agent.api.callsTo('GET', '/api/tenant/users')).toHaveLength(0);

        const admin = await mountList(SERVICE_ORDER_ADMIN_PERMISSIONS);

        expect(admin.wrapper.find('#so-filter-technician').exists()).toBe(true);
    });

    it('shows the empty state, the filtered empty state and the error state', async () => {
        const empty = await mountList(SERVICE_ORDER_AGENT_PERMISSIONS, [], jsonResponse(200, paginated([])));

        expect(empty.wrapper.get('[data-test="orders-empty"]').text()).toContain('No service orders yet');

        routeState.query = { status: 'cancelled' };

        const filtered = await mountList(SERVICE_ORDER_AGENT_PERMISSIONS, [], jsonResponse(200, paginated([])));

        expect(filtered.wrapper.get('[data-test="orders-empty"]').text()).toContain('matches these filters');

        routeState.query = {};

        const failed = await mountList(
            SERVICE_ORDER_AGENT_PERMISSIONS,
            [],
            jsonResponse(403, { message: 'This action is unauthorized.' })
        );

        expect(failed.wrapper.find('[role="alert"]').exists()).toBe(true);
        expect(failed.wrapper.find('[data-test="orders-empty"]').exists()).toBe(false);
    });
});

async function mountDetail(options: { permissions?: string[]; order?: Response; id?: string } = {}) {
    routeState.params = { id: options.id ?? '3' };

    const api = await signInWithPermissions(['agent'], options.permissions ?? [...SERVICE_ORDER_ADMIN_PERMISSIONS]);

    api.on(
        'GET',
        ONE,
        options.order ?? jsonResponse(200, { data: makeFieldOrder({ status: 'pending', scheduled_for: null }) })
    );
    api.on('GET', `${ONE}/photos`, jsonResponse(200, { data: [makePhoto()] }));
    api.on(
        'GET',
        '/api/tenant/users',
        jsonResponse(200, { data: [{ id: 7, name: 'Tom Tech', roles: ['technician'] }] })
    );
    api.on(
        'GET',
        '/api/tenant/attachments/40/url',
        jsonResponse(200, { data: { url: 'https://files.test/router.jpg' } })
    );

    const wrapper = mountWithApp(ServiceOrderPage);

    await flushPromises();

    return { api, wrapper };
}

describe('service order detail page', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.query = {};
        vi.spyOn(window, 'open').mockImplementation(() => null);
        vi.spyOn(pdfDelivery, 'deliverPdf').mockImplementation(() => undefined);
    });

    it('renders the order, the ticket link and the photos', async () => {
        const { wrapper } = await mountDetail();

        expect(wrapper.text()).toContain('Replace the router');
        expect(wrapper.get('[data-test="ticket-link"]').attributes('href')).toBe('/agent/tickets/5');
        expect(wrapper.get('[data-test="technician"]').text()).toBe('Tom Tech');
        expect(wrapper.get('[data-test="photos-before"]').text()).toContain('router.jpg');
        expect(wrapper.get('[data-test="no-execution"]').exists()).toBe(true);
    });

    it('shows the report, checklist and signature of a completed order with the PDF action', async () => {
        const { wrapper } = await mountDetail({
            order: jsonResponse(200, {
                data: makeFieldOrder({
                    status: 'completed',
                    technical_report: 'Replaced the router.',
                    checklist: [{ id: 'a', label: 'Power test', checked: true, required: true, note: null }],
                    has_signature: true,
                    client_signer_name: 'Rita',
                    client_signed_at: '2026-12-12T16:00:00Z',
                    report_available: true,
                }),
            }),
        });

        expect(wrapper.get('[data-test="report"]').text()).toBe('Replaced the router.');
        expect(wrapper.findAll('[data-test="checklist-item"]')).toHaveLength(1);
        expect(wrapper.get('[data-test="signature"]').text()).toContain('Rita');
        expect(wrapper.find('[data-test="schedule-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="cancel-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="pdf-download"]').exists()).toBe(true);
    });

    it('shows the signer without a date when the signature timestamp is missing', async () => {
        const { wrapper } = await mountDetail({
            order: jsonResponse(200, {
                data: makeFieldOrder({
                    status: 'completed',
                    has_signature: true,
                    client_signer_name: 'Rita',
                    client_signed_at: null,
                }),
            }),
        });

        expect(wrapper.get('[data-test="signature"]').text()).toBe('Signed by Rita');
    });

    it('schedules the order and refreshes the view', async () => {
        const { api, wrapper } = await mountDetail();

        api.on('PUT', `${ONE}/schedule`, (call) =>
            jsonResponse(200, {
                data: makeFieldOrder({
                    status: 'scheduled',
                    scheduled_for: (call.body as { scheduled_for: string }).scheduled_for,
                }),
            })
        );

        await wrapper.get('[data-test="schedule-open"]').trigger('click');
        await wrapper.get('#schedule-technician').setValue('7');
        await wrapper.get('#schedule-date').setValue('2099-01-02T10:30');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        const [call] = api.callsTo('PUT', `${ONE}/schedule`);

        expect(call.body).toEqual({ technician_id: 7, scheduled_for: new Date('2099-01-02T10:30').toISOString() });
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="scheduled"]').text()).not.toBe('Not scheduled');
    });

    it('keeps the dialog open and shows the API validation message when scheduling fails', async () => {
        const { api, wrapper } = await mountDetail();

        api.on(
            'PUT',
            `${ONE}/schedule`,
            jsonResponse(422, {
                message: 'Invalid',
                errors: { technician_id: ['The selected user is not a technician.'] },
            })
        );

        await wrapper.get('[data-test="schedule-open"]').trigger('click');
        await wrapper.get('#schedule-technician').setValue('7');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
        expect(wrapper.get('#schedule-technician-error').text()).toBe('The selected user is not a technician.');
    });

    it('cancels with a reason and shows it afterwards', async () => {
        const { api, wrapper } = await mountDetail();

        api.on('POST', `${ONE}/cancel`, (call) =>
            jsonResponse(200, {
                data: makeFieldOrder({
                    status: 'cancelled',
                    cancellation_reason: (call.body as { reason: string }).reason,
                }),
            })
        );

        await wrapper.get('[data-test="cancel-open"]').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', `${ONE}/cancel`)).toHaveLength(0);
        expect(wrapper.get('#cancel-reason-error').exists()).toBe(true);

        await wrapper.get('#cancel-reason').setValue('Customer gave up');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', `${ONE}/cancel`)[0].body).toEqual({ reason: 'Customer gave up' });
        expect(wrapper.get('[data-test="cancellation-reason"]').text()).toContain('Customer gave up');
        expect(wrapper.find('[data-test="cancel-open"]').exists()).toBe(false);
    });

    it('downloads the PDF through the API', async () => {
        const { api, wrapper } = await mountDetail({
            order: jsonResponse(200, { data: makeFieldOrder({ status: 'completed', report_available: true }) }),
        });

        api.on(
            'GET',
            `${ONE}/pdf`,
            new Response('%PDF-1.4', { status: 200, headers: { 'content-type': 'application/pdf' } })
        );

        await wrapper.get('[data-test="pdf-download"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('GET', `${ONE}/pdf`)).toHaveLength(1);
        expect(pdfDelivery.deliverPdf).toHaveBeenCalledWith(expect.any(Blob), 'OS-0003.pdf');
    });

    it('opens a photo through its temporary URL', async () => {
        const { wrapper } = await mountDetail();

        await wrapper.get('[data-test="photo-open"]').trigger('click');
        await flushPromises();

        expect(window.open).toHaveBeenCalledWith('https://files.test/router.jpg', '_blank', 'noopener');
    });

    it('hides write actions on a read-only subscription', async () => {
        useSubscription().setReadOnly(true);

        const { wrapper } = await mountDetail();

        expect(wrapper.find('[data-test="schedule-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="cancel-open"]').exists()).toBe(false);
    });

    it('does not offer actions to a session without assign/cancel permissions', async () => {
        const { wrapper } = await mountDetail({ permissions: ['service-orders.view-any'] });

        expect(wrapper.find('[data-test="schedule-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="cancel-open"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="no-actions"]').exists()).toBe(true);
    });

    it.each([
        [404, 'not found'],
        [403, 'permission'],
    ])('shows an error state on %s', async (status) => {
        const { wrapper } = await mountDetail({ order: jsonResponse(status, { message: 'x' }) });

        expect(wrapper.find('[data-test="order-error"]').exists()).toBe(true);
        expect(wrapper.find('h1').exists()).toBe(false);
    });

    it('rejects an invalid id without calling the API', async () => {
        const { api, wrapper } = await mountDetail({ id: 'abc' });

        expect(wrapper.find('[data-test="order-error"]').exists()).toBe(true);
        expect(api.calls.filter((call) => call.url.pathname.startsWith(LIST))).toHaveLength(0);
    });
});
