import { describe, expect, it } from 'vitest';
import { resolveTicketCapabilities } from '../../utils/ticketCapabilities';
import { ADMIN_PERMISSIONS, AGENT_PERMISSIONS, CLIENT_PERMISSIONS, TECHNICIAN_PERMISSIONS } from '../apiMock';

const open = { status: 'open' } as const;

describe('resolveTicketCapabilities', () => {
    it('lets an agent work the ticket but not pick any user from the directory', () => {
        const capabilities = resolveTicketCapabilities(AGENT_PERMISSIONS, open, false);

        expect(capabilities).toMatchObject({
            canChangeStatus: true,
            canAssign: true,
            canEditTags: true,
            canReplyPublic: true,
            canReplyInternal: true,
            canConvertToServiceOrder: true,
            canCreateServiceRecord: true,
            canPickAnyAssignee: false,
        });
    });

    it('lets an admin pick any assignee', () => {
        expect(resolveTicketCapabilities(ADMIN_PERMISSIONS, open, false).canPickAnyAssignee).toBe(true);
    });

    it('gives a technician only internal notes and uploads', () => {
        const capabilities = resolveTicketCapabilities(TECHNICIAN_PERMISSIONS, open, false);

        expect(capabilities).toMatchObject({
            canReplyInternal: true,
            canReplyPublic: false,
            canChangeStatus: false,
            canAssign: false,
            canConvertToServiceOrder: false,
            canViewServiceRecords: false,
            canUpload: true,
        });
    });

    it('gives a client a public reply only, never an internal note', () => {
        const capabilities = resolveTicketCapabilities(CLIENT_PERMISSIONS, open, false);

        expect(capabilities.canReplyPublic).toBe(true);
        expect(capabilities.canReplyInternal).toBe(false);
        expect(capabilities.canChangeStatus).toBe(false);
        expect(capabilities.canAssign).toBe(false);
        expect(capabilities.canViewServiceRecords).toBe(false);
    });

    it('freezes edits on a closed ticket but keeps read access to service records', () => {
        const capabilities = resolveTicketCapabilities(ADMIN_PERMISSIONS, { status: 'closed' }, false);

        expect(capabilities.canChangeStatus).toBe(false);
        expect(capabilities.canAssign).toBe(false);
        expect(capabilities.canEditTags).toBe(false);
        expect(capabilities.canConvertToServiceOrder).toBe(false);
        expect(capabilities.canViewServiceRecords).toBe(true);
    });

    it('does not offer the conversion for a resolved ticket', () => {
        expect(
            resolveTicketCapabilities(ADMIN_PERMISSIONS, { status: 'resolved' }, false).canConvertToServiceOrder
        ).toBe(false);
        expect(resolveTicketCapabilities(ADMIN_PERMISSIONS, { status: 'resolved' }, false).canChangeStatus).toBe(true);
    });

    it('disables every write in a read-only subscription but keeps reads', () => {
        const capabilities = resolveTicketCapabilities(ADMIN_PERMISSIONS, open, true);

        expect(capabilities.canChangeStatus).toBe(false);
        expect(capabilities.canReplyPublic).toBe(false);
        expect(capabilities.canReplyInternal).toBe(false);
        expect(capabilities.canUpload).toBe(false);
        expect(capabilities.canCreateServiceRecord).toBe(false);
        expect(capabilities.canViewServiceRecords).toBe(true);
    });

    it('grants nothing without a loaded ticket', () => {
        expect(resolveTicketCapabilities(ADMIN_PERMISSIONS, null, false).canChangeStatus).toBe(false);
    });
});
