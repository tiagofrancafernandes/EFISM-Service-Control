import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useHttpClient, useSubscription } from '@saas/ui';
import { createTechnicianApi } from '../../composables/useTechnicianApi';
import { useServiceOrderExecution } from '../../composables/useServiceOrderExecution';
import type { DraftStorage } from '../../composables/useDraftAutosave';
import { jsonResponse, resetSharedState } from '../helpers';
import { TECHNICIAN_PERMISSIONS, signInWithPermissions } from '../apiMock';
import { makeFieldOrder, makePhoto } from '../fixtures';

const ORDER = '/api/tenant/service-orders/3';
const SIGNATURE = 'data:image/png;base64,AAAA';

const checklist = [
    { id: 'a', label: 'Power off', checked: true, required: true, note: null },
    { id: 'b', label: 'Swap router', checked: false, required: true, note: null },
];

function memoryStorage(): DraftStorage & { data: Map<string, string> } {
    const data = new Map<string, string>();

    return {
        data,
        getItem: (key) => data.get(key) ?? null,
        setItem: (key, value) => void data.set(key, value),
        removeItem: (key) => void data.delete(key),
    };
}

async function setup(order = makeFieldOrder({ status: 'in_progress', checklist }), storage = memoryStorage()) {
    const api = await signInWithPermissions(['technician'], TECHNICIAN_PERMISSIONS);
    const server = { order };

    api.on('GET', ORDER, () => jsonResponse(200, { data: server.order }));
    api.on('GET', `${ORDER}/photos`, jsonResponse(200, { data: [makePhoto()] }));

    const execution = useServiceOrderExecution(createTechnicianApi(useHttpClient()), 3, { debounceMs: 50, storage });

    return { api, execution, storage, server };
}

describe('useServiceOrderExecution', () => {
    beforeEach(() => resetSharedState());
    afterEach(() => vi.useRealTimers());

    it('loads the order, fills the form and loads the photos', async () => {
        const { execution } = await setup(
            makeFieldOrder({ status: 'in_progress', technical_report: 'Half done', checklist })
        );

        await execution.load();

        expect(execution.order.value?.code).toBe('OS-0003');
        expect(execution.technicalReport.value).toBe('Half done');
        expect(execution.checklist.value).toHaveLength(2);
        expect(execution.photos.before.value).toHaveLength(1);
        expect(execution.isEditable.value).toBe(true);
        expect(execution.missingRequired.value.map((item) => item.label)).toEqual(['Swap router']);
    });

    it.each([
        [404, 'notFound'],
        [403, 'forbidden'],
    ])('exposes a %i on load as %s', async (status, kind) => {
        const api = await signInWithPermissions(['technician'], TECHNICIAN_PERMISSIONS);

        api.on('GET', ORDER, jsonResponse(status, { message: 'x' }));

        const execution = useServiceOrderExecution(createTechnicianApi(useHttpClient()), 3);

        await execution.load();

        expect(execution.order.value).toBeNull();
        expect(execution.loadError.value?.kind).toBe(kind);
    });

    it('starts a scheduled order', async () => {
        const { api, execution } = await setup(makeFieldOrder({ status: 'scheduled' }));

        api.on('POST', `${ORDER}/start`, jsonResponse(200, { data: makeFieldOrder({ status: 'in_progress' }) }));

        await execution.load();

        expect(execution.canStart.value).toBe(true);
        expect(await execution.start()).toBe(true);
        expect(execution.status.value).toBe('in_progress');
        expect(execution.isEditable.value).toBe(true);
    });

    it('reloads on a 409 when starting an order that was cancelled meanwhile', async () => {
        const { api, execution, server } = await setup(makeFieldOrder({ status: 'scheduled' }));

        await execution.load();

        server.order = makeFieldOrder({ status: 'cancelled' });
        api.on('POST', `${ORDER}/start`, jsonResponse(409, { message: 'cancelled' }));

        expect(await execution.start()).toBe(false);
        expect(execution.actionError.value?.kind).toBe('conflict');
        expect(execution.status.value).toBe('cancelled');
        expect(execution.canStart.value).toBe(false);
    });

    it('flags a read-only workspace (403 SUBSCRIPTION_READ_ONLY) when starting', async () => {
        const { api, execution } = await setup(makeFieldOrder({ status: 'scheduled' }));

        api.on('POST', `${ORDER}/start`, jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'read only' }));

        await execution.load();

        expect(await execution.start()).toBe(false);
        expect(execution.actionError.value?.kind).toBe('readOnly');
        expect(useSubscription().isReadOnly.value).toBe(true);
    });

    it('autosaves the report and checklist through PUT draft', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });

        const { api, execution, storage } = await setup();

        api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder({ status: 'in_progress' }) }));

        await execution.load();

        execution.setTechnicalReport('Router replaced');
        execution.setChecklist(checklist.map((item) => ({ ...item, checked: true })));

        expect(storage.data.has('field-draft:3')).toBe(true);

        await vi.advanceTimersByTimeAsync(60);
        await vi.waitFor(() => expect(api.callsTo('PUT', `${ORDER}/draft`)).toHaveLength(1));

        const body = api.callsTo('PUT', `${ORDER}/draft`)[0].body as Record<string, unknown>;

        expect(body.technical_report).toBe('Router replaced');
        expect(body.checklist).toHaveLength(2);
    });

    it('restores unsent edits from the device over the server copy and sends them', async () => {
        const storage = memoryStorage();

        storage.data.set('field-draft:3', JSON.stringify({ technical_report: 'typed offline' }));

        const { api, execution } = await setup(
            makeFieldOrder({ status: 'in_progress', technical_report: 'old server text', checklist }),
            storage
        );

        api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder({ status: 'in_progress' }) }));

        await execution.load();

        expect(execution.technicalReport.value).toBe('typed offline');
        expect(execution.restoredFromDevice.value).toBe(true);

        await execution.draft.flush();

        expect(api.callsTo('PUT', `${ORDER}/draft`)[0].body).toEqual({ technical_report: 'typed offline' });
    });

    describe('completion', () => {
        async function ready() {
            const context = await setup(
                makeFieldOrder({
                    status: 'in_progress',
                    checklist: checklist.map((item) => ({ ...item, checked: true })),
                })
            );

            await context.execution.load();

            context.execution.setTechnicalReport('All good');
            context.execution.signerName.value = ' Carol Client ';

            return context;
        }

        it('saves the signature then completes, sending the report and checklist', async () => {
            const { api, execution } = await ready();

            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on(
                'PUT',
                `${ORDER}/signature`,
                jsonResponse(200, { data: makeFieldOrder({ has_signature: true, status: 'in_progress' }) })
            );
            api.on(
                'POST',
                `${ORDER}/complete`,
                jsonResponse(200, { data: makeFieldOrder({ status: 'completed', has_signature: true }) })
            );

            expect(await execution.complete(SIGNATURE)).toBe('completed');

            expect(api.callsTo('PUT', `${ORDER}/signature`)[0].body).toEqual({
                signature: SIGNATURE,
                signer_name: 'Carol Client',
            });
            expect(api.callsTo('POST', `${ORDER}/complete`)[0].body).toMatchObject({ technical_report: 'All good' });
            expect(execution.isCompleted.value).toBe(true);
            expect(execution.draft.status.value).toBe('idle');
        });

        it('completes with an already saved signature and no new drawing', async () => {
            const { api, execution } = await ready();

            execution.order.value = makeFieldOrder({ status: 'in_progress', has_signature: true });

            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on('POST', `${ORDER}/complete`, jsonResponse(200, { data: makeFieldOrder({ status: 'completed' }) }));

            expect(await execution.complete(null)).toBe('completed');
            expect(api.callsTo('PUT', `${ORDER}/signature`)).toHaveLength(0);
        });

        it('blocks on the client when the report, required items, signature or signer are missing', async () => {
            const { api, execution } = await setup(makeFieldOrder({ status: 'in_progress', checklist }));

            await execution.load();

            expect(await execution.complete(null)).toBe('blocked');
            expect(Object.keys(execution.fieldErrors.value).sort()).toEqual([
                'checklist',
                'signature',
                'technical_report',
            ]);
            expect(execution.checklistError.value).toBe('technician.complete.errors.checklist');

            expect(await execution.complete(SIGNATURE)).toBe('blocked');
            expect(execution.fieldErrors.value.signer_name).toBe('technician.signature.errors.nameRequired');
            expect(api.callsTo('POST', `${ORDER}/complete`)).toHaveLength(0);
        });

        it('maps server validation errors (422) to their fields', async () => {
            const { api, execution } = await ready();

            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: makeFieldOrder({ has_signature: true }) }));
            api.on(
                'POST',
                `${ORDER}/complete`,
                jsonResponse(422, {
                    message: 'invalid',
                    errors: {
                        technical_report: ['The technical report is required.'],
                        'checklist.1.label': ['Bad label.'],
                    },
                })
            );

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.actionError.value?.kind).toBe('validation');
            expect(execution.fieldErrors.value.technical_report).toBe('The technical report is required.');
            expect(execution.checklistError.value).toBe('Bad label.');
            expect(execution.isCompleted.value).toBe(false);
        });

        it('reports an invalid signature image from the API (422) and does not complete', async () => {
            const { api, execution } = await ready();

            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on(
                'PUT',
                `${ORDER}/signature`,
                jsonResponse(422, { message: 'x', errors: { signature: ['Too large.'] } })
            );

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.fieldErrors.value.signature).toBe('Too large.');
            expect(api.callsTo('POST', `${ORDER}/complete`)).toHaveLength(0);
        });

        it('on 409 (already completed elsewhere) reloads the order but keeps the typed text', async () => {
            const { api, execution, server } = await ready();

            server.order = makeFieldOrder({ status: 'completed', technical_report: 'other' });
            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: makeFieldOrder({ has_signature: true }) }));
            api.on('POST', `${ORDER}/complete`, jsonResponse(409, { message: 'completed' }));

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.actionError.value?.kind).toBe('conflict');
            expect(execution.status.value).toBe('completed');
        });

        it('keeps the work on screen when the workspace is read-only (403) and when the session expires (401)', async () => {
            const { api, execution } = await ready();

            api.on('PUT', `${ORDER}/draft`, jsonResponse(200, { data: makeFieldOrder() }));
            api.on('PUT', `${ORDER}/signature`, jsonResponse(200, { data: makeFieldOrder({ has_signature: true }) }));
            let attempts = 0;

            api.on('POST', `${ORDER}/complete`, () => {
                attempts++;

                if (attempts === 1) {
                    return jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'ro' });
                }

                return jsonResponse(401, { message: 'Unauthenticated.' });
            });

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.actionError.value?.kind).toBe('readOnly');
            expect(execution.technicalReport.value).toBe('All good');

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.actionError.value?.kind).toBe('unauthorized');
            expect(execution.technicalReport.value).toBe('All good');
        });

        it('fails cleanly when the network is down (offline)', async () => {
            const { api, execution } = await ready();

            api.on('PUT', `${ORDER}/draft`, () => {
                throw new TypeError('Failed to fetch');
            });
            api.on('PUT', `${ORDER}/signature`, () => {
                throw new TypeError('Failed to fetch');
            });

            expect(await execution.complete(SIGNATURE)).toBe('failed');
            expect(execution.actionError.value?.kind).toBe('network');
            expect(execution.draft.status.value).toBe('offline');
            expect(execution.isBusy.value).toBe(false);
        });
    });

    describe('PDF', () => {
        function stubDelivery() {
            const clicks: string[] = [];

            Object.assign(URL, { createObjectURL: () => 'blob:pdf', revokeObjectURL: () => undefined });
            vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
                clicks.push(this.download);
            });

            return clicks;
        }

        afterEach(() => {
            vi.unstubAllGlobals();
            vi.restoreAllMocks();
        });

        it('downloads the report of a completed order', async () => {
            const clicks = stubDelivery();
            const { api, execution } = await setup(makeFieldOrder({ status: 'completed', report_available: true }));

            api.on(
                'GET',
                `${ORDER}/pdf`,
                new Response('%PDF-1.4', { status: 200, headers: { 'Content-Type': 'application/pdf' } })
            );

            await execution.load();

            expect(await execution.downloadPdf()).toBe(true);
            expect(clicks).toEqual(['OS-0003.pdf']);
        });

        it('reports a 404 while the report is not available', async () => {
            const clicks = stubDelivery();
            const { api, execution } = await setup(makeFieldOrder({ status: 'completed' }));

            api.on('GET', `${ORDER}/pdf`, jsonResponse(404, { message: 'not available yet' }));

            await execution.load();

            expect(await execution.downloadPdf()).toBe(false);
            expect(execution.actionError.value?.kind).toBe('notFound');
            expect(clicks).toEqual([]);
            expect(execution.isPdfBusy.value).toBe(false);
        });

        it('shares through the native sheet when supported, otherwise falls back to download', async () => {
            const clicks = stubDelivery();
            const { api, execution } = await setup(makeFieldOrder({ status: 'completed' }));

            api.on('GET', `${ORDER}/pdf`, new Response('%PDF-1.4', { status: 200 }));

            await execution.load();

            const share = vi.fn().mockResolvedValue(undefined);

            vi.stubGlobal('navigator', { canShare: () => true, share });

            expect(await execution.sharePdfReport('OS-0003')).toBe(true);
            expect(share).toHaveBeenCalled();

            vi.stubGlobal('navigator', {});

            expect(await execution.sharePdfReport('OS-0003')).toBe(true);
            expect(clicks).toEqual(['OS-0003.pdf']);
        });
    });
});
