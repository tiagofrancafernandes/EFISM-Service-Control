import type { FieldServiceOrder } from '../types/api';

export interface ServiceOrderCapabilities {
    canSchedule: boolean;
    canCancel: boolean;
    /** Only sessions holding `users.manage` can list technicians to pick another one. */
    canPickTechnician: boolean;
    canDownloadPdf: boolean;
    canViewPhotos: boolean;
}

/**
 * What the current session may do on a service order. Mirrors ServiceOrderPolicy and the service guards (assignment
 * only while pending/scheduled, cancellation until completed); the API stays the source of truth.
 */
export function resolveServiceOrderCapabilities(
    permissions: string[],
    order: Pick<FieldServiceOrder, 'status' | 'report_available'> | null,
    isReadOnly: boolean
): ServiceOrderCapabilities {
    const has = (permission: string): boolean => permissions.includes(permission);
    const status = order?.status ?? null;
    const isEditable = order !== null && !isReadOnly;
    const isOpenForPlanning = status === 'pending' || status === 'scheduled';
    const isOpenForCancel = status === 'pending' || status === 'scheduled' || status === 'in_progress';

    return {
        canSchedule: isEditable && isOpenForPlanning && has('service-orders.assign'),
        canCancel: isEditable && isOpenForCancel && has('service-orders.cancel'),
        canPickTechnician: has('users.manage'),
        canDownloadPdf: order !== null && order.report_available,
        canViewPhotos: has('attachments.view'),
    };
}
