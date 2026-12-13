import { describe, expect, it } from 'vitest';
import { resolveServiceOrderCapabilities } from '../../utils/serviceOrderCapabilities';

const ALL = ['service-orders.assign', 'service-orders.cancel', 'users.manage', 'attachments.view'];

function order(status: 'pending' | 'scheduled' | 'in_progress' | 'completed' | 'cancelled', report = false) {
    return { status, report_available: report };
}

describe('resolveServiceOrderCapabilities', () => {
    it.each(['pending', 'scheduled'] as const)('allows scheduling and cancelling a %s order', (status) => {
        const caps = resolveServiceOrderCapabilities(ALL, order(status), false);

        expect(caps.canSchedule).toBe(true);
        expect(caps.canCancel).toBe(true);
    });

    it('allows cancelling but not scheduling a running order', () => {
        const caps = resolveServiceOrderCapabilities(ALL, order('in_progress'), false);

        expect(caps.canSchedule).toBe(false);
        expect(caps.canCancel).toBe(true);
    });

    it.each(['completed', 'cancelled'] as const)('blocks every write on a %s order', (status) => {
        const caps = resolveServiceOrderCapabilities(ALL, order(status), false);

        expect(caps.canSchedule).toBe(false);
        expect(caps.canCancel).toBe(false);
    });

    it('blocks writes on a read-only subscription but keeps the PDF', () => {
        const caps = resolveServiceOrderCapabilities(ALL, order('pending', true), true);

        expect(caps.canSchedule).toBe(false);
        expect(caps.canCancel).toBe(false);
        expect(caps.canDownloadPdf).toBe(true);
    });

    it('hides actions the permissions do not grant', () => {
        const caps = resolveServiceOrderCapabilities([], order('pending'), false);

        expect(caps).toEqual({
            canSchedule: false,
            canCancel: false,
            canPickTechnician: false,
            canDownloadPdf: false,
            canViewPhotos: false,
        });
    });

    it('lets only users.manage pick any technician', () => {
        expect(resolveServiceOrderCapabilities(['users.manage'], order('pending'), false).canPickTechnician).toBe(true);
        expect(
            resolveServiceOrderCapabilities(['service-orders.assign'], order('pending'), false).canPickTechnician
        ).toBe(false);
    });

    it('has no capability without an order', () => {
        const caps = resolveServiceOrderCapabilities(ALL, null, false);

        expect(caps.canSchedule).toBe(false);
        expect(caps.canDownloadPdf).toBe(false);
    });
});
