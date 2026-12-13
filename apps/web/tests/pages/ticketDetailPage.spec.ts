import { beforeEach, describe, expect, it } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { useSubscription } from '@saas/ui';
import TicketPage from '../../pages/agent/tickets/[id].vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import {
    ADMIN_PERMISSIONS,
    AGENT_PERMISSIONS,
    CLIENT_PERMISSIONS,
    SERVICE_ORDER_AGENT_PERMISSIONS,
    signInWithPermissions,
    type RecordedCall,
} from '../apiMock';
import { makeEntry, makeFieldOrder, makeTicket, paginated } from '../fixtures';
import { routeState } from '../nuxtStubs';

const BASE = '/api/tenant/tickets/5';

interface Options {
    roles?: string[];
    permissions?: string[];
    ticket?: Response;
    timeline?: Response;
    extra?: (mock: Awaited<ReturnType<typeof signInWithPermissions>>) => void;
}

type PageWrapper = Awaited<ReturnType<typeof mountPage>>['wrapper'];

function submitFormWith(wrapper: PageWrapper, selector: string) {
    const form = wrapper.findAll('form').find((candidate) => candidate.find(selector).exists());

    return form!.trigger('submit');
}

async function mountPage(options: Options = {}) {
    const api = await signInWithPermissions(options.roles ?? ['agent'], options.permissions ?? AGENT_PERMISSIONS);

    api.on('GET', BASE, options.ticket ?? jsonResponse(200, { data: makeTicket() }));
    api.on(
        'GET',
        `${BASE}/timeline`,
        options.timeline ??
            jsonResponse(
                200,
                paginated([
                    makeEntry({ id: 1, content: 'Public hello' }),
                    makeEntry({ id: 2, type: 'internal_note', is_internal: true, content: 'Secret staff note' }),
                ])
            )
    );
    api.on('GET', '/api/tenant/attachments', jsonResponse(200, paginated([])));
    api.on('GET', `${BASE}/service-records`, jsonResponse(200, { ...paginated([]), total_minutes: 0 }));
    api.on('GET', '/api/tenant/departments', jsonResponse(200, paginated([])));
    api.on('GET', '/api/tenant/users', jsonResponse(200, { data: [] }));

    options.extra?.(api);

    const wrapper = mountWithApp(TicketPage);

    await flushPromises();

    return { api, wrapper };
}

describe('ticket detail page', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.params = { id: '5' };
    });

    it('renders the ticket header, SLA badge, timeline and both composer modes for an agent', async () => {
        const { wrapper } = await mountPage();

        expect(wrapper.text()).toContain('Printer is down');
        expect(wrapper.text()).toContain('2026-000005');
        expect(wrapper.get('[data-sla-state="ok"]').text()).toContain('2h left');
        expect(wrapper.findAll('[data-test="timeline-entry"]')).toHaveLength(2);
        expect(wrapper.text()).toContain('Secret staff note');
        expect(wrapper.find('[data-test="mode-public"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="mode-internal"]').exists()).toBe(true);
    });

    it('never shows the internal note composer or internal entries to a client', async () => {
        const { wrapper } = await mountPage({
            roles: ['client'],
            permissions: CLIENT_PERMISSIONS,
            timeline: jsonResponse(200, paginated([makeEntry({ id: 1, content: 'Public hello' })])),
        });

        expect(wrapper.find('[data-test="mode-internal"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="internal-badge"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Secret staff note');
        expect(wrapper.find('[data-test="status-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="convert"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Service records');
    });

    it('sends a public reply as multipart form data and refreshes the timeline and the ticket', async () => {
        const { api, wrapper } = await mountPage();

        api.on('POST', `${BASE}/replies`, jsonResponse(201, { data: makeEntry({ id: 3 }) }));

        await wrapper.get('#composer-content').setValue('Fixed on site');
        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        const [post] = api.callsTo('POST', `${BASE}/replies`) as RecordedCall[];

        expect(post.body).toBeInstanceOf(FormData);
        expect((post.body as FormData).get('content')).toBe('Fixed on site');
        expect(api.callsTo('GET', `${BASE}/timeline`).length).toBeGreaterThanOrEqual(2);
        expect(api.callsTo('GET', BASE).length).toBeGreaterThanOrEqual(2);
        expect((wrapper.get('#composer-content').element as HTMLTextAreaElement).value).toBe('');
    });

    it('posts an internal note as JSON to the notes endpoint', async () => {
        const { api, wrapper } = await mountPage();

        api.on('POST', `${BASE}/notes`, jsonResponse(201, { data: makeEntry({ id: 4, type: 'internal_note' }) }));

        await wrapper.get('[data-test="mode-internal"]').trigger('click');
        await wrapper.get('#composer-content').setValue('Call the vendor');
        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/notes`)[0].body).toEqual({ content: 'Call the vendor' });
        expect(api.callsTo('POST', `${BASE}/replies`)).toHaveLength(0);
    });

    it('keeps the text and shows the API validation message when the reply fails with 422', async () => {
        const { api, wrapper } = await mountPage();

        api.on(
            'POST',
            `${BASE}/replies`,
            jsonResponse(422, {
                message: 'Invalid',
                errors: { content: ['The content field must not exceed the limit.'] },
            })
        );

        await wrapper.get('#composer-content').setValue('Too long maybe');
        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The content field must not exceed the limit.');
        expect((wrapper.get('#composer-content').element as HTMLTextAreaElement).value).toBe('Too long maybe');
    });

    it('blocks an empty reply on the client side', async () => {
        const { api, wrapper } = await mountPage();

        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('Write a message before sending.');
        expect(api.callsTo('POST', `${BASE}/replies`)).toHaveLength(0);
    });

    it('changes the status through the state machine select and reloads the timeline', async () => {
        const { api, wrapper } = await mountPage();

        api.on(
            'POST',
            `${BASE}/status`,
            jsonResponse(200, { data: makeTicket({ status: 'in_progress', allowed_transitions: ['resolved'] }) })
        );

        await wrapper.get('#next-status').setValue('in_progress');
        await wrapper.get('[data-test="status-apply"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/status`)[0].body).toEqual({ status: 'in_progress' });
        expect(wrapper.text()).toContain('In progress');
    });

    it('shows the 422 of an invalid transition and refreshes the allowed transitions', async () => {
        const { api, wrapper } = await mountPage();

        api.on(
            'POST',
            `${BASE}/status`,
            jsonResponse(422, { message: 'Invalid', errors: { status: ['Cannot move from resolved to open.'] } })
        );

        await wrapper.get('#next-status').setValue('resolved');
        await wrapper.get('[data-test="status-apply"]').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Cannot move from resolved to open.');
        expect(api.callsTo('GET', BASE).length).toBeGreaterThanOrEqual(2);
    });

    it('assigns the ticket to the current agent', async () => {
        const { api, wrapper } = await mountPage();

        api.on(
            'PUT',
            `${BASE}/assignee`,
            jsonResponse(200, { data: makeTicket({ assignee_id: 1, assignee: { id: 1, name: 'Jane Doe' } }) })
        );

        await wrapper.get('[data-test="assign-me"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('PUT', `${BASE}/assignee`)[0].body).toEqual({ assignee_id: 1 });
    });

    it('converts to a service order after confirmation and announces the created order', async () => {
        const { api, wrapper } = await mountPage();

        api.on('POST', `${BASE}/service-orders`, jsonResponse(201, { data: { id: 31 } }));

        await wrapper.get('[data-test="convert"]').trigger('click');
        await wrapper.get('[data-test="convert-confirm"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/service-orders`)).toHaveLength(1);
        expect(wrapper.get('[data-test="converted-notice"]').text()).toContain('#31');
    });

    it('sends the justification when a second active order is needed and shows the API refusal otherwise', async () => {
        const { api, wrapper } = await mountPage();

        api.on(
            'POST',
            `${BASE}/service-orders`,
            jsonResponse(422, {
                message: 'Invalid',
                errors: { justification: ['An active service order already exists.'] },
            })
        );

        await wrapper.get('[data-test="convert"]').trigger('click');
        await wrapper.get('#convert-justification').setValue('  Follow-up visit  ');
        await wrapper.get('[data-test="convert-confirm"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/service-orders`)[0].body).toEqual({ justification: 'Follow-up visit' });
        expect(wrapper.text()).toContain('An active service order already exists.');
        expect(wrapper.find('[data-test="converted-notice"]').exists()).toBe(false);
    });

    it('hides the conversion for resolved tickets (the API refuses them)', async () => {
        const { wrapper } = await mountPage({
            ticket: jsonResponse(200, {
                data: makeTicket({ status: 'resolved', allowed_transitions: ['in_progress', 'closed'] }),
            }),
        });

        expect(wrapper.find('[data-test="convert"]').exists()).toBe(false);
    });

    it('adds and removes tags with PUT on the ticket', async () => {
        const { api, wrapper } = await mountPage();

        api.on('PUT', BASE, jsonResponse(200, { data: makeTicket({ tags: ['#urgent', '#warranty'] }) }));

        await wrapper.get('#new-tag').setValue('#warranty');
        await submitFormWith(wrapper, '#new-tag');
        await flushPromises();

        expect(api.callsTo('PUT', BASE)[0].body).toEqual({ tags: ['#urgent', '#warranty'] });
        expect(wrapper.findAll('[data-test="tag"]')).toHaveLength(2);
    });

    it('registers a service and validates the form first', async () => {
        const { api, wrapper } = await mountPage();

        api.on('POST', `${BASE}/service-records`, jsonResponse(201, { data: {} }));

        await submitFormWith(wrapper, '#record-summary');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/service-records`)).toHaveLength(0);
        expect(wrapper.text()).toContain('Select the service channel.');

        await wrapper.get('#record-channel').setValue('phone');
        await wrapper.get('#record-minutes').setValue('25');
        await wrapper.get('#record-summary').setValue('Walked the customer through it');
        await submitFormWith(wrapper, '#record-summary');
        await flushPromises();

        expect(api.callsTo('POST', `${BASE}/service-records`)[0].body).toEqual({
            channel: 'phone',
            minutes_spent: 25,
            summary: 'Walked the customer through it',
        });
    });

    it('hides write controls on a closed ticket but still shows the conversation', async () => {
        const { wrapper } = await mountPage({
            roles: ['admin'],
            permissions: ADMIN_PERMISSIONS,
            ticket: jsonResponse(200, { data: makeTicket({ status: 'closed', allowed_transitions: [] }) }),
        });

        expect(wrapper.find('[data-test="status-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="assign-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="convert"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-test="timeline-entry"]')).toHaveLength(2);
    });

    it('removes the composer and write actions in a read-only subscription', async () => {
        useSubscription().setReadOnly(true);

        const { wrapper } = await mountPage();

        expect(wrapper.find('[data-test="composer"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="composer-unavailable"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="status-control"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="record-save"]').exists()).toBe(false);
    });

    it.each([
        [404, 'We could not find what you were looking for.'],
        [403, 'You do not have permission to do this.'],
    ])('shows a friendly page when the ticket request answers %i', async (status, message) => {
        const { wrapper } = await mountPage({ ticket: jsonResponse(status, { message: 'x' }) });

        expect(wrapper.get('[data-test="ticket-error"]').text()).toContain(message);
        expect(wrapper.find('[data-test="timeline-entry"]').exists()).toBe(false);
    });

    it('treats a non numeric id as not found without calling the API', async () => {
        routeState.params = { id: 'abc' };

        const { api, wrapper } = await mountPage();

        expect(wrapper.get('[data-test="ticket-error"]').exists()).toBe(true);
        expect(api.callsTo('GET', BASE)).toHaveLength(0);
    });
});

describe('ticket detail page: service orders panel', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.params = { id: '5' };
    });

    it('lists the orders of the ticket with a link to each one', async () => {
        const { api, wrapper } = await mountPage({
            permissions: SERVICE_ORDER_AGENT_PERMISSIONS,
            extra: (mock) =>
                mock.on('GET', '/api/tenant/service-orders', jsonResponse(200, paginated([makeFieldOrder()]))),
        });

        const call = api.callsTo('GET', '/api/tenant/service-orders')[0];

        expect(call.url.searchParams.get('ticket_id')).toBe('5');
        expect(wrapper.findAll('[data-test="ticket-order"]')).toHaveLength(1);
        expect(wrapper.html()).toContain('/agent/service-orders/3');
    });

    it('shows the empty state when the ticket has no order', async () => {
        const { wrapper } = await mountPage({
            permissions: SERVICE_ORDER_AGENT_PERMISSIONS,
            extra: (mock) => mock.on('GET', '/api/tenant/service-orders', jsonResponse(200, paginated([]))),
        });

        expect(wrapper.find('[data-test="orders-empty"]').exists()).toBe(true);
    });

    it('does not render the panel nor call the API without service-orders.view-any', async () => {
        const { api, wrapper } = await mountPage();

        expect(api.callsTo('GET', '/api/tenant/service-orders')).toHaveLength(0);
        expect(wrapper.find('[data-test="orders-empty"]').exists()).toBe(false);
    });

    it('links the order created by the conversion', async () => {
        const { api, wrapper } = await mountPage({
            permissions: SERVICE_ORDER_AGENT_PERMISSIONS,
            extra: (mock) => mock.on('GET', '/api/tenant/service-orders', jsonResponse(200, paginated([]))),
        });

        api.on('POST', `${BASE}/service-orders`, jsonResponse(201, { data: { id: 77 } }));

        await wrapper.get('[data-test="convert"]').trigger('click');
        await wrapper.get('[data-test="convert-confirm"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="converted-notice"]').html()).toContain('/agent/service-orders/77');
    });
});
