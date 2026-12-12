import type { Ticket } from '../types/api';

export interface TicketCapabilities {
    canChangeStatus: boolean;
    canAssign: boolean;
    canEditTags: boolean;
    canReplyPublic: boolean;
    canReplyInternal: boolean;
    canUpload: boolean;
    canViewServiceRecords: boolean;
    canCreateServiceRecord: boolean;
    canConvertToServiceOrder: boolean;
    /** Staff can pick any assignee from the user directory (needs `users.manage`). */
    canPickAnyAssignee: boolean;
}

/**
 * What the current session may do on a ticket. Mirrors the API policies so controls the API would answer with 403
 * are hidden up front; the API remains the source of truth. A read-only subscription disables every write.
 */
export function resolveTicketCapabilities(
    permissions: string[],
    ticket: Pick<Ticket, 'status'> | null,
    isReadOnly: boolean
): TicketCapabilities {
    const has = (permission: string): boolean => permissions.includes(permission);
    const isEditable = ticket !== null && ticket.status !== 'closed' && !isReadOnly;
    const isConvertible = isEditable && ticket.status !== 'resolved';
    const canWrite = ticket !== null && !isReadOnly;

    return {
        canChangeStatus: isEditable && has('tickets.update'),
        canAssign: isEditable && has('tickets.assign'),
        canEditTags: isEditable && has('tickets.update'),
        canReplyPublic: canWrite && has('tickets.reply-public'),
        canReplyInternal: canWrite && has('tickets.reply-internal'),
        canUpload: canWrite && has('attachments.upload'),
        canViewServiceRecords: has('service-records.view'),
        canCreateServiceRecord: canWrite && has('service-records.create'),
        canConvertToServiceOrder: isConvertible && has('tickets.convert-to-os'),
        canPickAnyAssignee: has('users.manage'),
    };
}
