import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, useSubscription } from '@saas/ui';
import * as pdfDelivery from '../../utils/pdfDelivery';
import { useServiceOrderManagement } from '../../composables/useServiceOrderManagement';
import { resetSharedState } from '../helpers';
import {
    AGENT_PERMISSIONS,
    SERVICE_ORDER_ADMIN_PERMISSIONS,
    SERVICE_ORDER_AGENT_PERMISSIONS,
    signInWithPermissions,
} from '../apiMock';
import { makeFieldOrder, makePhoto } from '../fixtures';

const NOW = new Date('2026-12-12T12:00:00Z');

function makeApi() {
    return {
        get: vi.fn().mockResolvedValue(makeFieldOrder({ status: 'pending', scheduled_for: null })),
        schedule: vi.fn().mockResolvedValue(makeFieldOrder({ status: 'scheduled' })),
        cancel: vi.fn().mockResolvedValue(makeFieldOrder({ status: 'cancelled' })),
        photos: vi.fn().mockResolvedValue([makePhoto()]),
        photoUrl: vi.fn().mockResolvedValue('https://files.test/p.jpg'),
        pdf: vi.fn().mockResolvedValue(new Blob(['%PDF'])),
    };
}

describe('useServiceOrderManagement', () => {
    beforeEach(() => {
        resetSharedState();
        vi.spyOn(pdfDelivery, 'deliverPdf').mockImplementation(() => undefined);
    });

    it('loads the order and the photos, exposing agent capabilities', async () => {
        await signInWithPermissions(['agent'], [...SERVICE_ORDER_AGENT_PERMISSIONS, 'attachments.view']);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();
        await state.loadPhotos();

        expect(api.get).toHaveBeenCalledWith(3);
        expect(state.order.value?.status).toBe('pending');
        expect(state.photos.value).toHaveLength(1);
        expect(state.capabilities.value.canSchedule).toBe(true);
        expect(state.capabilities.value.canCancel).toBe(true);
    });

    it('maps a 404 on load', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const api = makeApi();

        api.get.mockRejectedValueOnce(new HttpError(404, 'Not found', null, null));

        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(state.order.value).toBeNull();
        expect(state.loadError.value?.kind).toBe('notFound');
    });

    it('does not load photos without attachments.view and tolerates a photo failure', async () => {
        await signInWithPermissions(['agent'], ['service-orders.view-any']);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.loadPhotos();

        expect(api.photos).not.toHaveBeenCalled();

        await signInWithPermissions(['agent'], [...SERVICE_ORDER_AGENT_PERMISSIONS, 'attachments.view']);
        api.photos.mockRejectedValueOnce(new HttpError(500, 'boom', null, null));
        await useServiceOrderManagement(api, 3, () => NOW).loadPhotos();
    });

    it('schedules with an ISO moment converted from the local input', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        const done = await state.schedule({ technicianId: '7', scheduledFor: '2027-01-02T10:30' });

        expect(done).toBe(true);
        expect(api.schedule).toHaveBeenCalledWith(3, {
            technician_id: 7,
            scheduled_for: new Date('2027-01-02T10:30').toISOString(),
        });
        expect(state.order.value?.status).toBe('scheduled');
    });

    it('assigns a technician without a date', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();
        await state.schedule({ technicianId: '7', scheduledFor: '' });

        expect(api.schedule).toHaveBeenCalledWith(3, { technician_id: 7, scheduled_for: null });
    });

    it('validates technician and date on the client without calling the API', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.schedule({ technicianId: '', scheduledFor: '' })).toBe(false);
        expect(state.fieldErrors.value.technician_id).toBe('serviceOrders.validation.technicianRequired');

        expect(await state.schedule({ technicianId: '7', scheduledFor: '2020-01-01T10:00' })).toBe(false);
        expect(state.fieldErrors.value.scheduled_for).toBe('serviceOrders.validation.datePast');

        expect(await state.schedule({ technicianId: '7', scheduledFor: 'nope' })).toBe(false);
        expect(api.schedule).not.toHaveBeenCalled();
    });

    it('refuses to schedule when the session lacks service-orders.assign or the order is already running', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.schedule({ technicianId: '7', scheduledFor: '' })).toBe(false);
        expect(api.schedule).not.toHaveBeenCalled();
    });

    it('maps 422 field errors of the schedule call and reloads the order', async () => {
        await signInWithPermissions(['admin'], SERVICE_ORDER_ADMIN_PERMISSIONS);

        const api = makeApi();

        api.schedule.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, {
                errors: { technician_id: ['The selected user is not a technician.'] },
            })
        );

        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.schedule({ technicianId: '7', scheduledFor: '' })).toBe(false);
        expect(state.actionError.value?.kind).toBe('validation');
        expect(state.fieldErrors.value.technician_id).toBe('The selected user is not a technician.');
        expect(api.get).toHaveBeenCalledTimes(2);
    });

    it('cancels with a trimmed reason and requires one', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.cancel('   ')).toBe(false);
        expect(state.fieldErrors.value.reason).toBe('serviceOrders.validation.reasonRequired');
        expect(await state.cancel('x'.repeat(2001))).toBe(false);
        expect(state.fieldErrors.value.reason).toBe('serviceOrders.validation.reasonTooLong');
        expect(api.cancel).not.toHaveBeenCalled();

        expect(await state.cancel('  Customer gave up ')).toBe(true);
        expect(api.cancel).toHaveBeenCalledWith(3, 'Customer gave up');
        expect(state.order.value?.status).toBe('cancelled');
    });

    it('keeps the state and maps a 409 on cancel by reloading the order', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const api = makeApi();

        api.cancel.mockRejectedValueOnce(new HttpError(409, 'Conflict', null, null));

        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.cancel('Reason')).toBe(false);
        expect(state.actionError.value?.kind).toBe('conflict');
        expect(api.get).toHaveBeenCalledTimes(2);
    });

    it('blocks cancelling when the subscription is read-only', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);
        useSubscription().setReadOnly(true);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.cancel('Reason')).toBe(false);
        expect(api.cancel).not.toHaveBeenCalled();
    });

    it('downloads the PDF only when the report exists and maps a 404', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        await state.load();

        expect(await state.downloadPdf()).toBe(false);
        expect(api.pdf).not.toHaveBeenCalled();

        api.get.mockResolvedValue(makeFieldOrder({ status: 'completed', report_available: true }));
        await state.load();

        expect(await state.downloadPdf()).toBe(true);
        expect(api.pdf).toHaveBeenCalledWith(3);
        expect(pdfDelivery.deliverPdf).toHaveBeenCalledWith(expect.any(Blob), 'OS-0003.pdf');

        api.pdf.mockRejectedValueOnce(new HttpError(404, 'Not yet', null, null));

        expect(await state.downloadPdf()).toBe(false);
        expect(state.actionError.value?.kind).toBe('notFound');
        expect(state.isPdfBusy.value).toBe(false);
    });

    it('resolves a photo URL and maps a failure', async () => {
        await signInWithPermissions(['agent'], SERVICE_ORDER_AGENT_PERMISSIONS);

        const api = makeApi();
        const state = useServiceOrderManagement(api, 3, () => NOW);

        expect(await state.resolvePhotoUrl(40)).toBe('https://files.test/p.jpg');

        api.photoUrl.mockRejectedValueOnce(new HttpError(403, 'No', null, null));

        expect(await state.resolvePhotoUrl(40)).toBeNull();
        expect(state.actionError.value?.kind).toBe('forbidden');

        state.clearErrors();

        expect(state.actionError.value).toBeNull();
    });
});
