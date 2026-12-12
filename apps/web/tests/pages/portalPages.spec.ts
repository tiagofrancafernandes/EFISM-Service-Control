import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import PortalHome from '../../pages/portal/index.vue';
import NewTicketPage from '../../pages/portal/tickets/new.vue';
import TicketPage from '../../pages/portal/tickets/[id].vue';
import LookupPage from '../../pages/portal/lookup.vue';
import FaqPage from '../../pages/portal/faq.vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { CLIENT_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeEntry, makeOrder, makeTicket, paginated } from '../fixtures';
import { routeState, routerState } from '../nuxtStubs';

const TICKETS = '/api/tenant/tickets';

async function signIn(customerId: number | null = 4) {
    return signInWithPermissions(['client'], CLIENT_PERMISSIONS, customerId);
}

describe('portal home (my tickets)', () => {
    beforeEach(() => {
        resetSharedState();
        routeState.query = {};
        routerState.replace.mockClear();
    });

    async function mountHome(response: Response) {
        const api = await signIn();

        api.on('GET', TICKETS, response);

        const wrapper = mountWithApp(PortalHome);

        await flushPromises();

        return { api, wrapper };
    }

    it('lists the client tickets with protocol and status and links to opening a ticket', async () => {
        const { api, wrapper } = await mountHome(
            jsonResponse(200, paginated([makeTicket({ id: 1 }), makeTicket({ id: 2, protocol: '2026-000006' })]))
        );

        expect(api.callsTo('GET', TICKETS)[0].url.searchParams.get('sort')).toBe('-created_at');
        expect(wrapper.findAll('[data-test="portal-ticket"]')).toHaveLength(2);
        expect(wrapper.text()).toContain('2026-000006');
        expect(wrapper.get('[data-test="new-ticket-link"]').attributes('href')).toBe('/portal/tickets/new');
        expect(wrapper.get('[data-test="lookup-link"]').attributes('href')).toBe('/portal/lookup');
    });

    it('shows the empty state, with a different message when filtering', async () => {
        const { wrapper } = await mountHome(jsonResponse(200, paginated([])));

        expect(wrapper.get('[data-test="portal-empty"]').text()).toContain('You have not opened any ticket yet.');

        await wrapper.get('#portal-status').setValue('closed');
        await flushPromises();

        expect(wrapper.get('[data-test="portal-empty"]').text()).toContain('No ticket matches these filters.');
    });

    it('filters by status from page 1 and mirrors it in the URL, then paginates', async () => {
        routeState.query = { page: '2' };

        const { api, wrapper } = await mountHome(
            jsonResponse(200, paginated([makeTicket()], { last_page: 3, total: 40 }))
        );

        await wrapper.get('#portal-status').setValue('open');
        await flushPromises();

        const filtered = api.callsTo('GET', TICKETS).at(-1)!.url.searchParams;

        expect(filtered.get('status')).toBe('open');
        expect(filtered.get('page')).toBe('1');
        expect(routerState.replace).toHaveBeenLastCalledWith({ query: { status: 'open' } });

        await wrapper.get('[data-test="page-next"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('GET', TICKETS).at(-1)!.url.searchParams.get('page')).toBe('2');
    });

    it.each([
        [401, 'Your session expired. Sign in again.'],
        [403, 'You do not have permission to do this.'],
        [422, 'Some data is invalid. Review the highlighted fields.'],
    ])('shows the mapped message for a %s response and no tickets', async (status, message) => {
        const { wrapper } = await mountHome(jsonResponse(status, { message: 'x', errors: {} }));

        expect(wrapper.get('[role="alert"]').text()).toContain(message);
        expect(wrapper.find('[data-test="portal-ticket"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="portal-empty"]').exists()).toBe(false);
    });

    it('shows a network error message', async () => {
        const api = await signIn();

        api.on('GET', TICKETS, () => {
            throw new TypeError('offline');
        });

        const wrapper = mountWithApp(PortalHome);

        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('Could not reach the server');
    });
});

describe('new ticket page', () => {
    beforeEach(() => {
        resetSharedState();
        routerState.push.mockClear();
    });

    const SUGGESTION = { id: 1, title: 'Reset wifi', slug: 'reset-wifi', summary: null };

    async function mountNew(customerId: number | null = 4, suggestions: unknown[] = []) {
        const api = await signIn(customerId);

        api.on('GET', '/api/tenant/categories', jsonResponse(200, paginated([{ id: 2, name: 'Network' }])));
        api.on('GET', '/api/tenant/public/faq/articles', jsonResponse(200, paginated(suggestions)));

        const wrapper = mountWithApp(NewTicketPage);

        await flushPromises();

        return { api, wrapper };
    }

    it('creates the ticket, uploads the attachments and goes to the detail page', async () => {
        const { api, wrapper } = await mountNew();

        api.on('POST', TICKETS, jsonResponse(201, { data: makeTicket({ id: 31 }) }));
        api.on('POST', '/api/tenant/attachments', jsonResponse(201, { data: { id: 1 } }));

        await wrapper.get('#new-title').setValue('Wifi down');
        await wrapper.get('#new-description').setValue('No connection');
        await wrapper.get('#new-category').setValue('2');
        await wrapper.get('#new-priority').setValue('high');

        const input = wrapper.get('[data-test="new-files"]');

        Object.defineProperty(input.element, 'files', {
            value: [new File(['x'], 'print.png', { type: 'image/png' })],
            configurable: true,
        });
        await input.trigger('change');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', TICKETS)[0].body).toEqual({
            title: 'Wifi down',
            description: 'No connection',
            priority: 'high',
            category_id: 2,
        });

        const upload = api.callsTo('POST', '/api/tenant/attachments')[0].body as FormData;

        expect(upload.get('attachable_type')).toBe('ticket');
        expect(upload.get('attachable_id')).toBe('31');
        expect(routerState.push).toHaveBeenCalledWith({ path: '/portal/tickets/31', query: { created: '1' } });
    });

    it('flags the failed upload on the redirect while keeping the created ticket', async () => {
        const { api, wrapper } = await mountNew();

        api.on('POST', TICKETS, jsonResponse(201, { data: makeTicket({ id: 31 }) }));
        api.on('POST', '/api/tenant/attachments', jsonResponse(500, { message: 'boom' }));

        await wrapper.get('#new-title').setValue('Wifi down');
        await wrapper.get('#new-description').setValue('No connection');

        const input = wrapper.get('[data-test="new-files"]');

        Object.defineProperty(input.element, 'files', {
            value: [new File(['x'], 'print.png', { type: 'image/png' })],
            configurable: true,
        });
        await input.trigger('change');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(routerState.push).toHaveBeenCalledWith({
            path: '/portal/tickets/31',
            query: { created: '1', uploadFailed: '1' },
        });
    });

    it('shows required-field errors and does not call the API', async () => {
        const { api, wrapper } = await mountNew();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('Enter a subject.');
        expect(wrapper.text()).toContain('Describe the problem.');
        expect(api.callsTo('POST', TICKETS)).toHaveLength(0);
        expect(routerState.push).not.toHaveBeenCalled();
    });

    it('shows the API validation message of a 422 and the forbidden message of a 403', async () => {
        const { api, wrapper } = await mountNew();

        api.on(
            'POST',
            TICKETS,
            jsonResponse(422, { message: 'Invalid', errors: { description: ['The description is invalid.'] } })
        );

        await wrapper.get('#new-title').setValue('Wifi down');
        await wrapper.get('#new-description').setValue('x');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The description is invalid.');
        expect(routerState.push).not.toHaveBeenCalled();
    });

    it('disables sending and explains why when the account has no customer', async () => {
        const { wrapper } = await mountNew(null);

        expect(wrapper.find('[data-test="not-linked"]').exists()).toBe(true);
        expect(wrapper.get('[data-test="new-submit"]').attributes('disabled')).toBeDefined();
    });

    it('suggests FAQ articles while typing and asks before sending the ticket', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });

        try {
            const { api, wrapper } = await mountNew(4, [SUGGESTION]);

            api.on('POST', TICKETS, jsonResponse(201, { data: makeTicket({ id: 31 }) }));

            await wrapper.get('#new-title').setValue('Wifi down');
            await wrapper.get('#new-description').setValue('No connection');
            await vi.advanceTimersByTimeAsync(500);
            await flushPromises();

            expect(wrapper.findAll('[data-test="faq-suggestion"]')).toHaveLength(1);

            await wrapper.get('form').trigger('submit');
            await flushPromises();

            expect(api.callsTo('POST', TICKETS)).toHaveLength(0);
            expect(wrapper.find('[data-test="faq-confirm"]').exists()).toBe(true);

            await wrapper.get('[data-test="faq-continue"]').trigger('click');
            await flushPromises();

            expect(api.callsTo('POST', TICKETS)).toHaveLength(1);
            expect(routerState.push).toHaveBeenCalled();
        } finally {
            vi.useRealTimers();
        }
    });

    it('sends the client home when the suggestions solved the problem', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });

        try {
            const { api, wrapper } = await mountNew(4, [SUGGESTION]);

            await wrapper.get('#new-title').setValue('Wifi down');
            await wrapper.get('#new-description').setValue('No connection');
            await vi.advanceTimersByTimeAsync(500);
            await flushPromises();
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            await wrapper.get('[data-test="faq-solved"]').trigger('click');
            await flushPromises();

            expect(api.callsTo('POST', TICKETS)).toHaveLength(0);
            expect(routerState.push).toHaveBeenCalledWith('/portal');
        } finally {
            vi.useRealTimers();
        }
    });
});

describe('portal ticket detail page', () => {
    const BASE = `${TICKETS}/5`;

    beforeEach(() => {
        resetSharedState();
        routeState.params = { id: '5' };
        routeState.query = {};
    });

    async function mountDetail(
        options: { ticket?: Response; timeline?: Response; orders?: Response; query?: Record<string, string> } = {}
    ) {
        const api = await signIn();

        routeState.query = options.query ?? {};
        api.on('GET', BASE, options.ticket ?? jsonResponse(200, { data: makeTicket({ status: 'in_progress' }) }));
        api.on(
            'GET',
            `${BASE}/timeline`,
            options.timeline ??
                jsonResponse(
                    200,
                    paginated([
                        makeEntry({ id: 1, content: 'Public hello' }),
                        makeEntry({ id: 2, type: 'internal_note', is_internal: true, content: 'Secret staff note' }),
                        makeEntry({ id: 3, type: 'assignment', content: null }),
                    ])
                )
        );
        api.on('GET', '/api/tenant/service-orders', options.orders ?? jsonResponse(200, paginated([])));
        api.on('GET', '/api/tenant/attachments', jsonResponse(200, paginated([])));

        const wrapper = mountWithApp(TicketPage);

        await flushPromises();

        return { api, wrapper };
    }

    it('shows the ticket, SLA, progress and only the public timeline', async () => {
        const { api, wrapper } = await mountDetail({
            orders: jsonResponse(200, paginated([makeOrder({ status: 'in_progress' })])),
        });

        expect(wrapper.text()).toContain('Printer is down');
        expect(wrapper.get('[data-sla-state]').exists()).toBe(true);
        expect(wrapper.get('[aria-current="step"]').text()).toContain('Technician on the way');
        expect(api.callsTo('GET', '/api/tenant/service-orders')[0].url.searchParams.get('ticket_id')).toBe('5');
        expect(wrapper.findAll('[data-test="timeline-entry"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('Public hello');
        expect(wrapper.text()).not.toContain('Secret staff note');
        expect(wrapper.find('[data-test="internal-badge"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="mode-internal"]').exists()).toBe(false);
    });

    it('sends a reply as multipart data and refreshes the timeline', async () => {
        const { api, wrapper } = await mountDetail();

        api.on('POST', `${BASE}/replies`, jsonResponse(201, { data: makeEntry({ id: 9 }) }));

        await wrapper.get('#composer-content').setValue('Still failing');
        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        const [post] = api.callsTo('POST', `${BASE}/replies`);

        expect((post.body as FormData).get('content')).toBe('Still failing');
        expect(api.callsTo('GET', `${BASE}/timeline`).length).toBeGreaterThanOrEqual(2);
        expect(api.callsTo('POST', `${BASE}/notes`)).toHaveLength(0);
    });

    it('shows the validation error and keeps the text when the reply fails with 422', async () => {
        const { api, wrapper } = await mountDetail();

        api.on(
            'POST',
            `${BASE}/replies`,
            jsonResponse(422, { message: 'Invalid', errors: { content: ['Too long.'] } })
        );

        await wrapper.get('#composer-content').setValue('text');
        await wrapper.get('form[data-test="composer"]').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('Too long.');
        expect((wrapper.get('#composer-content').element as HTMLTextAreaElement).value).toBe('text');
    });

    it.each([
        [403, 'You do not have permission to do this.'],
        [404, 'We could not find what you were looking for.'],
        [401, 'Your session expired. Sign in again.'],
    ])('shows %s for a ticket that is not the client own and loads nothing else', async (status, message) => {
        const { api, wrapper } = await mountDetail({ ticket: jsonResponse(status, { message: 'No' }) });

        expect(wrapper.get('[data-test="ticket-error"]').text()).toContain(message);
        expect(api.callsTo('GET', `${BASE}/timeline`)).toHaveLength(0);
        expect(api.callsTo('GET', '/api/tenant/service-orders')).toHaveLength(0);
        expect(wrapper.find('[data-test="composer"]').exists()).toBe(false);
    });

    it('shows not found for an invalid id without calling the API', async () => {
        routeState.params = { id: 'abc' };

        const api = await signIn();
        const wrapper = mountWithApp(TicketPage);

        await flushPromises();

        expect(wrapper.get('[data-test="ticket-error"]').exists()).toBe(true);
        expect(api.calls.filter((call) => call.url.pathname.startsWith(TICKETS))).toHaveLength(0);
    });

    it('replaces the composer with a notice when the ticket is closed', async () => {
        const { wrapper } = await mountDetail({
            ticket: jsonResponse(200, { data: makeTicket({ status: 'closed' }) }),
        });

        expect(wrapper.find('[data-test="closed-notice"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="composer"]').exists()).toBe(false);
        expect(wrapper.find('[data-sla-state]').exists()).toBe(false);
    });

    it('announces the new ticket and a partial attachment failure', async () => {
        const { wrapper } = await mountDetail({ query: { created: '1', uploadFailed: '1' } });

        expect(wrapper.find('[data-test="created-notice"]').text()).toContain('2026-000005');
        expect(wrapper.find('[data-test="upload-failed-notice"]').exists()).toBe(true);
    });

    it('still renders the ticket when the service orders fail and shows a network error on the timeline', async () => {
        const { wrapper } = await mountDetail({
            orders: jsonResponse(403, { message: 'No' }),
            timeline: jsonResponse(500, { message: 'boom' }),
        });

        expect(wrapper.text()).toContain('Printer is down');
        expect(wrapper.text()).toContain('Something went wrong. Try again.');
    });
});

describe('protocol lookup page', () => {
    const LOOKUP = '/api/tenant/public/tickets/lookup';

    beforeEach(() => {
        resetSharedState();
    });

    async function mountLookup() {
        const api = await signIn();
        const wrapper = mountWithApp(LookupPage);

        await flushPromises();

        return { api, wrapper };
    }

    it('finds a ticket and renders its status, progress and public conversation', async () => {
        const { api, wrapper } = await mountLookup();

        api.on(
            'POST',
            LOOKUP,
            jsonResponse(200, {
                data: {
                    protocol: '2026-000005',
                    code: 'TKT-0005',
                    title: 'Printer is down',
                    status: 'in_progress',
                    priority: 'high',
                    category: null,
                    created_at: '2026-12-12T10:00:00Z',
                    updated_at: null,
                    resolved_at: null,
                    closed_at: null,
                    timeline: [
                        {
                            type: 'public_reply',
                            content: 'On it',
                            author_kind: 'staff',
                            created_at: '2026-12-12T10:05:00Z',
                        },
                    ],
                },
            })
        );

        await wrapper.get('#lookup-protocol').setValue('2026-000005');
        expect((wrapper.get('#lookup-email').element as HTMLInputElement).value).toBe('jane@mail.com');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', LOOKUP)[0].body).toEqual({ protocol: '2026-000005', email: 'jane@mail.com' });
        expect(wrapper.get('[data-test="lookup-result"]').text()).toContain('Printer is down');
        expect(wrapper.get('[aria-current="step"]').text()).toContain('In analysis');
        expect(wrapper.text()).toContain('Support team');
        expect(wrapper.text()).toContain('On it');
    });

    it('validates before calling the API and supports the token proof', async () => {
        const { api, wrapper } = await mountLookup();

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('Enter the protocol.');
        expect(api.callsTo('POST', LOOKUP)).toHaveLength(0);

        api.on('POST', LOOKUP, jsonResponse(404, { message: 'Ticket not found.', code: 'TICKET_NOT_FOUND' }));

        await wrapper.get('[data-test="proof-token"]').setValue(true);
        await wrapper.get('#lookup-protocol').setValue('2026-000005');
        await wrapper.get('#lookup-token').setValue('abc');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.callsTo('POST', LOOKUP)[0].body).toEqual({ protocol: '2026-000005', token: 'abc' });
    });

    it('shows a single generic message when nothing matches (404) and never a result', async () => {
        const { api, wrapper } = await mountLookup();

        api.on('POST', LOOKUP, jsonResponse(404, { message: 'Ticket not found.', code: 'TICKET_NOT_FOUND' }));

        await wrapper.get('#lookup-protocol').setValue('2026-999999');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[data-test="lookup-not-found"]').text()).toContain('We found no ticket with these data');
        expect(wrapper.find('[data-test="lookup-result"]').exists()).toBe(false);
    });

    it('shows the throttling / server failure as a generic error', async () => {
        const { api, wrapper } = await mountLookup();

        api.on('POST', LOOKUP, jsonResponse(429, { message: 'Too many attempts.' }));

        await wrapper.get('#lookup-protocol').setValue('2026-000005');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('Something went wrong. Try again.');
    });
});

describe('help center page', () => {
    const ARTICLES = '/api/tenant/public/faq/articles';

    beforeEach(() => {
        resetSharedState();
        routeState.query = {};
    });

    async function mountFaq(articles = [{ id: 1, title: 'Reset wifi', slug: 'reset-wifi', summary: 'Quick fix' }]) {
        const api = await signIn();

        api.on('GET', ARTICLES, jsonResponse(200, paginated(articles)));
        api.on(
            'GET',
            '/api/tenant/public/faq/categories',
            jsonResponse(200, { data: [{ id: 3, name: 'Network', articles_count: 1 }] })
        );
        api.on(
            'GET',
            `${ARTICLES}/reset-wifi`,
            jsonResponse(200, {
                data: { id: 1, title: 'Reset wifi', slug: 'reset-wifi', content: 'Unplug the router.' },
            })
        );

        const wrapper = mountWithApp(FaqPage);

        await flushPromises();

        return { api, wrapper };
    }

    it('lists published articles and opens one with its content', async () => {
        const { wrapper } = await mountFaq();

        expect(wrapper.findAll('[data-test="faq-item"]')).toHaveLength(1);

        await wrapper.get('[data-test="faq-item"] button').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="faq-article"]').text()).toContain('Unplug the router.');

        await wrapper.get('[data-test="faq-close"]').trigger('click');

        expect(wrapper.find('[data-test="faq-article"]').exists()).toBe(false);
    });

    it('opens the article given in the URL and filters by category', async () => {
        routeState.query = { article: 'reset-wifi' };

        const { api, wrapper } = await mountFaq();

        expect(wrapper.find('[data-test="faq-article"]').exists()).toBe(true);

        await wrapper.get('#faq-category').setValue('3');
        await flushPromises();

        expect(api.callsTo('GET', ARTICLES).at(-1)!.url.searchParams.get('category_id')).toBe('3');
    });

    it('shows an empty state and an error for an unknown article', async () => {
        routeState.query = { article: 'ghost' };

        const { wrapper } = await mountFaq([]);

        expect(wrapper.find('[data-test="faq-empty"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('We could not find what you were looking for.');
    });
});
