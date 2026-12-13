import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { useSubscription } from '@saas/ui';
import MyOrdersPage from '../../pages/technician/index.vue';
import OrderPage from '../../pages/technician/orders/[id].vue';
import { jsonResponse, mountWithApp, resetSharedState } from '../helpers';
import { TECHNICIAN_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeFieldOrder, makePhoto, paginated } from '../fixtures';
import { routeState } from '../nuxtStubs';

const ORDERS = '/api/tenant/service-orders';
const ORDER = `${ORDERS}/3`;
const PNG = 'data:image/png;base64,iVBORw0KGgo=';
const originalOpen = window.open;
const originalNavigator = globalThis.navigator;

const checklist = [
    { id: 'a', label: 'Power off', checked: true, required: true, note: null },
    { id: 'b', label: 'Swap router', checked: false, required: true, note: null },
];

async function signIn() {
    return signInWithPermissions(['technician'], TECHNICIAN_PERMISSIONS);
}

describe('technician home (my service orders)', () => {
    beforeEach(() => resetSharedState());

    async function mountList(response: Response) {
        const api = await signIn();

        api.on('GET', ORDERS, response);

        const wrapper = mountWithApp(MyOrdersPage);

        await flushPromises();

        return { api, wrapper };
    }

    const today = new Date(new Date().setHours(23, 0, 0, 0)).toISOString();
    const nextWeek = new Date(Date.now() + 7 * 24 * 60 * 60 * 1000).toISOString();

    it('asks only for the active statuses and shows today first, with the counts on the tabs', async () => {
        const { api, wrapper } = await mountList(
            jsonResponse(
                200,
                paginated([
                    makeFieldOrder({ id: 1, title: 'Today job', scheduled_for: today }),
                    makeFieldOrder({ id: 2, title: 'Next week job', scheduled_for: nextWeek }),
                ])
            )
        );

        const query = api.callsTo('GET', ORDERS)[0].url.searchParams;

        expect(query.get('status')).toBe('pending,scheduled,in_progress');
        expect(wrapper.findAll('[data-test="order-card"]')).toHaveLength(1);
        expect(wrapper.text()).toContain('Today job');
        expect(wrapper.text()).not.toContain('Next week job');
        expect(wrapper.findAll('[data-test="tab-count"]').map((count) => count.text())).toEqual(['0', '1', '1']);

        await wrapper.get('[data-test="tab-upcoming"]').trigger('click');

        expect(wrapper.text()).toContain('Next week job');
    });

    it('opens on the in-progress tab when an order is running', async () => {
        const { wrapper } = await mountList(
            jsonResponse(200, paginated([makeFieldOrder({ id: 9, status: 'in_progress', title: 'Running job' })]))
        );

        expect(wrapper.get('[data-test="tab-inProgress"]').attributes('aria-selected')).toBe('true');
        expect(wrapper.text()).toContain('Running job');
        expect(wrapper.get('[data-test="order-card"]').attributes('href')).toBe('/technician/orders/9');
    });

    it('shows an empty state per tab', async () => {
        const { wrapper } = await mountList(jsonResponse(200, paginated([])));

        expect(wrapper.get('[data-test="orders-empty"]').text()).toBe('Nothing scheduled for today.');

        await wrapper.get('[data-test="tab-inProgress"]').trigger('click');

        expect(wrapper.get('[data-test="orders-empty"]').text()).toBe('You have no order in progress.');
    });

    it.each([
        [401, 'Your session expired. Sign in again.'],
        [403, 'You do not have permission to do this.'],
        [403, 'The workspace is read-only. Renew the subscription to make changes.', 'SUBSCRIPTION_READ_ONLY'],
    ])('shows the %i failure of the list', async (status, message, code) => {
        const { wrapper } = await mountList(jsonResponse(status, { error: code, message: 'x' }));

        expect(wrapper.get('[role="alert"]').text()).toContain(message);
        expect(wrapper.find('[data-test="orders-empty"]').exists()).toBe(false);
    });

    it('reloads on demand and survives a network failure', async () => {
        const api = await signIn();
        let calls = 0;

        api.on('GET', ORDERS, () => {
            calls++;

            if (calls === 1) {
                throw new TypeError('Failed to fetch');
            }

            return jsonResponse(200, paginated([makeFieldOrder({ id: 1, scheduled_for: today })]));
        });

        const wrapper = mountWithApp(MyOrdersPage);

        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('Could not reach the server');

        await wrapper.get('[data-test="orders-refresh"]').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-test="order-card"]')).toHaveLength(1);
    });
});

describe('technician order page (field execution)', () => {
    let toDataURL: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        resetSharedState();
        localStorage.clear();
        routeState.params = { id: '3' };
        toDataURL = vi.fn(() => PNG);

        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
            setTransform: vi.fn(),
            clearRect: vi.fn(),
            fillRect: vi.fn(),
            beginPath: vi.fn(),
            moveTo: vi.fn(),
            lineTo: vi.fn(),
            stroke: vi.fn(),
        } as never);
        vi.spyOn(HTMLCanvasElement.prototype, 'toDataURL').mockImplementation(toDataURL);
    });

    afterEach(() => {
        vi.restoreAllMocks();

        // Only undo this suite's stubs: unstubAllGlobals() would also drop the Nuxt auto-import stubs of setup.ts.
        vi.stubGlobal('open', originalOpen);
        vi.stubGlobal('navigator', originalNavigator);
    });

    async function mountOrder(order = makeFieldOrder({ status: 'in_progress', checklist }), photos = [makePhoto()]) {
        const api = await signIn();
        const server = {
            order,
            draft: (): Response => jsonResponse(200, { data: server.order }),
        };

        api.on('GET', ORDER, () => jsonResponse(200, { data: server.order }));
        api.on('GET', `${ORDER}/photos`, jsonResponse(200, { data: photos }));
        api.on('PUT', `${ORDER}/draft`, () => server.draft());

        const wrapper = mountWithApp(OrderPage);

        await flushPromises();

        return { api, server, wrapper };
    }

    type Wrapper = Awaited<ReturnType<typeof mountOrder>>['wrapper'];

    function sign(wrapper: Wrapper) {
        const canvas = wrapper.get('[data-test="signature-canvas"]').element;

        canvas.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 1, clientX: 5, clientY: 5 }));
        canvas.dispatchEvent(new PointerEvent('pointermove', { pointerId: 1, clientX: 50, clientY: 30 }));
        canvas.dispatchEvent(new PointerEvent('pointerup', { pointerId: 1 }));
    }

    async function fillAndComplete(wrapper: Wrapper) {
        await wrapper.get('[data-test="report-input"]').setValue('Router replaced and tested');
        await wrapper.get('[data-test="signer-name"]').setValue('Carol Client');

        sign(wrapper);

        await wrapper.get('[data-test="complete-order"]').trigger('click');
        await wrapper.get('[data-test="complete-confirm"]').trigger('click');
        await flushPromises();
    }

    function completeAllChecklist(server: { order: ReturnType<typeof makeFieldOrder> }) {
        server.order = { ...server.order, checklist: checklist.map((item) => ({ ...item, checked: true })) };
    }

    it('shows the order, customer, address with a maps link and the ticket', async () => {
        const { wrapper } = await mountOrder(makeFieldOrder({ status: 'scheduled' }));

        expect(wrapper.text()).toContain('OS-0003');
        expect(wrapper.text()).toContain('Replace the router');
        expect(wrapper.get('[data-test="order-customer"]').text()).toBe('ACME');
        expect(wrapper.get('[data-test="order-address"]').text()).toContain('Rua das Flores 100');
        expect(wrapper.get('[data-test="order-map"]').attributes('href')).toContain('google.com/maps');
        expect(wrapper.get('[data-test="order-ticket"]').text()).toContain('Printer is down');
        expect(wrapper.find('[data-test="start-order"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="report-input"]').exists()).toBe(false);
    });

    it('rejects an invalid id without calling the API', async () => {
        routeState.params = { id: 'abc' };

        const api = await signIn();
        const wrapper = mountWithApp(OrderPage);

        await flushPromises();

        expect(wrapper.get('[data-test="order-error"]').text()).toContain('We could not find');
        expect(api.calls.filter((call) => call.url.pathname.includes('service-orders'))).toHaveLength(0);
    });

    it.each([
        [404, 'We could not find what you were looking for.'],
        [403, 'You do not have permission to do this.'],
    ])('shows the %i of an order that is not available to this technician', async (status, message) => {
        const api = await signIn();

        api.on('GET', ORDER, jsonResponse(status, { message: 'x' }));

        const wrapper = mountWithApp(OrderPage);

        await flushPromises();

        expect(wrapper.get('[data-test="order-error"]').text()).toContain(message);
        expect(wrapper.find('[data-test="start-order"]').exists()).toBe(false);
    });

    it('starts the service and reveals the execution sections', async () => {
        const { api, server, wrapper } = await mountOrder(makeFieldOrder({ status: 'scheduled', checklist }));

        server.order = makeFieldOrder({ status: 'scheduled', checklist });
        api.on(
            'POST',
            `${ORDER}/start`,
            jsonResponse(200, { data: makeFieldOrder({ status: 'in_progress', checklist }) })
        );

        await wrapper.get('[data-test="start-order"]').trigger('click');
        await flushPromises();

        expect(api.callsTo('POST', `${ORDER}/start`)).toHaveLength(1);
        expect(wrapper.find('[data-test="start-order"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="report-input"]').exists()).toBe(true);
        expect(wrapper.findAll('[data-test="checklist-item"]')).toHaveLength(2);
        expect(wrapper.find('[data-test="signature-canvas"]').exists()).toBe(true);
    });

    it.each([
        [409, 'This item changed in the meantime'],
        [403, 'You do not have permission to do this.'],
        [422, 'Some data is invalid'],
    ])('shows the %i when starting fails and keeps the order startable', async (status, message) => {
        const { api, wrapper } = await mountOrder(makeFieldOrder({ status: 'scheduled' }));

        api.on('POST', `${ORDER}/start`, jsonResponse(status, { message: 'x', errors: { status: ['Cannot start.'] } }));

        await wrapper.get('[data-test="start-order"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain(message);
    });

    it('explains a read-only workspace when starting', async () => {
        const { api, wrapper } = await mountOrder(makeFieldOrder({ status: 'scheduled' }));

        api.on('POST', `${ORDER}/start`, jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'ro' }));

        await wrapper.get('[data-test="start-order"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('The workspace is read-only');
        expect(useSubscription().isReadOnly.value).toBe(true);
    });

    it('autosaves the technical report to PUT draft on blur and says so', async () => {
        const { api, wrapper } = await mountOrder();

        await wrapper.get('[data-test="report-input"]').setValue('Found a loose cable');
        await wrapper.get('[data-test="report-input"]').trigger('blur');
        await flushPromises();

        expect(api.callsTo('PUT', `${ORDER}/draft`)[0].body).toEqual({ technical_report: 'Found a loose cable' });
        expect(wrapper.get('[data-test="draft-status"]').text()).toBe('Draft saved.');
    });

    it('keeps the draft on the device when offline and tells the technician', async () => {
        const { server, wrapper } = await mountOrder();

        server.draft = () => {
            throw new TypeError('Failed to fetch');
        };

        await wrapper.get('[data-test="report-input"]').setValue('Typed in the basement');
        await wrapper.get('[data-test="report-input"]').trigger('blur');
        await flushPromises();

        expect(wrapper.get('[data-test="draft-status"]').text()).toContain('Offline');
        expect(localStorage.getItem('field-draft:3')).toContain('Typed in the basement');
    });

    it('restores an unsent draft from the device on the next visit', async () => {
        localStorage.setItem('field-draft:3', JSON.stringify({ technical_report: 'from the last visit' }));

        const { api, wrapper } = await mountOrder();

        expect((wrapper.get('[data-test="report-input"]').element as HTMLTextAreaElement).value).toBe(
            'from the last visit'
        );
        expect(wrapper.get('[data-test="restored-notice"]').exists()).toBe(true);

        await wrapper.get('[data-test="report-input"]').trigger('blur');
        await flushPromises();

        expect(api.callsTo('PUT', `${ORDER}/draft`)).toHaveLength(1);
    });

    it('saves checklist changes through the draft', async () => {
        const { api, wrapper } = await mountOrder();

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await wrapper.get('[data-test="report-input"]').trigger('blur');
        await flushPromises();

        const body = api.callsTo('PUT', `${ORDER}/draft`)[0].body as { checklist: Array<{ checked: boolean }> };

        expect(body.checklist.map((item) => item.checked)).toEqual([true, true]);
    });

    it('uploads photos with partial failure: the good one is listed, the failed one can be retried', async () => {
        const { api, wrapper } = await mountOrder(makeFieldOrder({ status: 'in_progress', checklist }), []);
        let uploads = 0;

        api.on('POST', `${ORDER}/photos`, () => {
            uploads++;

            if (uploads === 2) {
                return jsonResponse(500, { message: 'storage down' });
            }

            return jsonResponse(201, {
                data: makePhoto({ id: 50 + uploads, kind: 'after', original_name: `photo${uploads}.jpg` }),
            });
        });

        const input = wrapper.get('[data-test="photos-after"] [data-test="photo-gallery"]');
        const good = new File(['a'], 'good.jpg', { type: 'image/jpeg' });
        const bad = new File(['b'], 'bad.jpg', { type: 'image/jpeg' });

        Object.defineProperty(input.element, 'files', { value: [good, bad], configurable: true });
        await input.trigger('change');
        await flushPromises();

        const after = wrapper.get('[data-test="photos-after"]');

        expect(after.findAll('[data-test="photo"]')).toHaveLength(1);
        expect(after.findAll('[data-test="photo-attempt"]')).toHaveLength(1);
        expect(after.get('[data-test="attempt-error"]').text()).toContain('Something went wrong');
        expect((api.callsTo('POST', `${ORDER}/photos`)[0].body as FormData).get('kind')).toBe('after');

        await after.get('[data-test="attempt-retry"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="photos-after"]').findAll('[data-test="photo"]')).toHaveLength(2);
        expect(wrapper.get('[data-test="photos-after"]').findAll('[data-test="photo-attempt"]')).toHaveLength(0);
    });

    it('opens a photo through its temporary URL and removes one', async () => {
        const { api, wrapper } = await mountOrder();
        const open = vi.fn();

        vi.stubGlobal('open', open);
        api.on(
            'GET',
            '/api/tenant/attachments/40/url',
            jsonResponse(200, { data: { url: 'https://files.test/p.jpg' } })
        );
        api.on('DELETE', `${ORDER}/photos/40`, jsonResponse(200, { message: 'Photo deleted.' }));

        await wrapper.get('[data-test="photo-view"]').trigger('click');
        await flushPromises();

        expect(open).toHaveBeenCalledWith('https://files.test/p.jpg', '_blank', 'noopener');

        await wrapper.get('[data-test="photo-remove"]').trigger('click');
        await flushPromises();

        expect(wrapper.findAll('[data-test="photo"]')).toHaveLength(0);
    });

    it('does not complete without report, signature and required items, listing every gap', async () => {
        const { api, wrapper } = await mountOrder();

        await wrapper.get('[data-test="complete-order"]').trigger('click');
        await wrapper.get('[data-test="complete-confirm"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="report-error"]').text()).toContain('Write the technical report');
        expect(wrapper.get('[data-test="checklist-error"]').text()).toContain('required checklist items');
        expect(wrapper.get('[data-test="signature-error"]').text()).toContain('signature is required');
        expect(api.callsTo('POST', `${ORDER}/complete`)).toHaveLength(0);
    });

    it('asks for the signer name when a signature is drawn without it', async () => {
        const { server, wrapper } = await mountOrder();

        completeAllChecklist(server);

        await wrapper.get('[data-test="report-input"]').setValue('Done');
        sign(wrapper);
        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await wrapper.get('[data-test="complete-order"]').trigger('click');
        await wrapper.get('[data-test="complete-confirm"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test="signer-error"]').text()).toContain('name of the person signing');
    });

    it('completes the order: signature (PNG) then complete, and offers the PDF', async () => {
        const { api, server, wrapper } = await mountOrder();

        api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: { ...server.order, has_signature: true } }));
        api.on(
            'POST',
            `${ORDER}/complete`,
            jsonResponse(200, {
                data: makeFieldOrder({
                    status: 'completed',
                    has_signature: true,
                    completed_at: '2026-12-12T18:00:00Z',
                }),
            })
        );

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await fillAndComplete(wrapper);

        expect(api.callsTo('PUT', `${ORDER}/signature`)[0].body).toEqual({
            signature: PNG,
            signer_name: 'Carol Client',
        });

        const body = api.callsTo('POST', `${ORDER}/complete`)[0].body as Record<string, unknown>;

        expect(body.technical_report).toBe('Router replaced and tested');
        expect(wrapper.get('[data-test="completed-notice"]').text()).toContain('OS-0003 completed');
        expect(wrapper.find('[data-test="report-input"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="pdf-download"]').exists()).toBe(true);
    });

    it('lets the technician back out of the confirmation', async () => {
        const { api, wrapper } = await mountOrder();

        await wrapper.get('[data-test="complete-order"]').trigger('click');
        await wrapper.get('[data-test="complete-cancel"]').trigger('click');

        expect(wrapper.find('[data-test="complete-confirm"]').exists()).toBe(false);
        expect(api.callsTo('POST', `${ORDER}/complete`)).toHaveLength(0);
    });

    it('shows server validation (422) next to the fields and keeps the order in progress', async () => {
        const { api, server, wrapper } = await mountOrder();

        completeAllChecklist(server);
        api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: server.order }));
        api.on(
            'POST',
            `${ORDER}/complete`,
            jsonResponse(422, {
                message: 'invalid',
                errors: {
                    technical_report: ['The technical report is too short.'],
                    signature: ['The signature is blurry.'],
                },
            })
        );

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await fillAndComplete(wrapper);

        expect(wrapper.get('[data-test="report-error"]').text()).toBe('The technical report is too short.');
        expect(wrapper.get('[data-test="signature-error"]').text()).toBe('The signature is blurry.');
        expect(wrapper.find('[data-test="completed-notice"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="report-input"]').exists()).toBe(true);
    });

    it('reloads on a 409 conflict (completed by someone else) and shows the new state', async () => {
        const { api, server, wrapper } = await mountOrder();

        api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: server.order }));
        api.on('POST', `${ORDER}/complete`, () => {
            server.order = makeFieldOrder({ status: 'completed' });

            return jsonResponse(409, { message: 'already completed' });
        });

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await fillAndComplete(wrapper);

        expect(wrapper.get('[role="alert"]').text()).toContain('This item changed in the meantime');
        expect(wrapper.find('[data-test="report-input"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="pdf-download"]').exists()).toBe(true);
    });

    it('keeps the filled form when the workspace is read-only (403) on completion', async () => {
        const { api, server, wrapper } = await mountOrder();

        api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: server.order }));
        api.on('POST', `${ORDER}/complete`, jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'ro' }));

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await fillAndComplete(wrapper);

        expect(wrapper.get('[role="alert"]').text()).toContain('The workspace is read-only');
        expect((wrapper.get('[data-test="report-input"]').element as HTMLTextAreaElement).value).toBe(
            'Router replaced and tested'
        );
    });

    it('shows a network failure on completion without losing the draft', async () => {
        const { api, server, wrapper } = await mountOrder();

        api.on('PUT', `${ORDER}/signature`, () => {
            throw new TypeError('Failed to fetch');
        });
        api.on('POST', `${ORDER}/complete`, jsonResponse(200, { data: server.order }));

        await wrapper.findAll('[data-test="checklist-check"]')[1].setValue(true);
        await fillAndComplete(wrapper);

        expect(wrapper.get('[role="alert"]').text()).toContain('Could not reach the server');
        expect(wrapper.find('[data-test="completed-notice"]').exists()).toBe(false);
        expect(api.callsTo('POST', `${ORDER}/complete`)).toHaveLength(0);
    });

    describe('completed order', () => {
        beforeEach(() => {
            Object.assign(URL, { createObjectURL: () => 'blob:pdf', revokeObjectURL: () => undefined });
        });

        it('downloads the PDF report', async () => {
            const clicks: string[] = [];

            vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
                clicks.push(this.download);
            });

            const { api, wrapper } = await mountOrder(
                makeFieldOrder({ status: 'completed', has_signature: true, completed_at: '2026-12-12T18:00:00Z' })
            );

            api.on('GET', `${ORDER}/pdf`, new Response('%PDF-1.4', { status: 200 }));

            expect(wrapper.find('[data-test="complete-order"]').exists()).toBe(false);
            expect(wrapper.find('[data-test="pdf-share"]').exists()).toBe(false);

            await wrapper.get('[data-test="pdf-download"]').trigger('click');
            await flushPromises();

            expect(clicks).toEqual(['OS-0003.pdf']);
        });

        it('shows the share button only when the device supports sharing files', async () => {
            vi.stubGlobal('navigator', { ...navigator, canShare: () => true, share: vi.fn() });

            const { wrapper } = await mountOrder(makeFieldOrder({ status: 'completed' }));

            expect(wrapper.find('[data-test="pdf-share"]').exists()).toBe(true);
        });

        it('shows the error when the report is not available (404)', async () => {
            const { api, wrapper } = await mountOrder(makeFieldOrder({ status: 'completed' }));

            api.on('GET', `${ORDER}/pdf`, jsonResponse(404, { message: 'not available yet' }));

            await wrapper.get('[data-test="pdf-download"]').trigger('click');
            await flushPromises();

            expect(wrapper.get('[role="alert"]').text()).toContain('We could not find what you were looking for.');
        });
    });

    it('shows a cancelled order as read only', async () => {
        const { wrapper } = await mountOrder(makeFieldOrder({ status: 'cancelled' }));

        expect(wrapper.get('[data-test="cancelled-notice"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="start-order"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="complete-order"]').exists()).toBe(false);
    });
});
