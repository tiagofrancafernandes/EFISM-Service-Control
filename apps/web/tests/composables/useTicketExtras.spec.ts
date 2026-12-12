import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, useSubscription } from '@saas/ui';
import { useServiceRecords, useTicketAttachments, validateServiceRecord } from '../../composables/useTicketExtras';
import { resetSharedState } from '../helpers';
import {
    ADMIN_PERMISSIONS,
    AGENT_PERMISSIONS,
    CLIENT_PERMISSIONS,
    TECHNICIAN_PERMISSIONS,
    signInWithPermissions,
} from '../apiMock';

describe('validateServiceRecord', () => {
    const valid = { channel: 'phone', minutes: '25', summary: 'Reset the router' } as const;

    it('accepts a valid record, including the minute boundaries 1 and 1440', () => {
        expect(validateServiceRecord(valid)).toEqual({});
        expect(validateServiceRecord({ ...valid, minutes: '1' })).toEqual({});
        expect(validateServiceRecord({ ...valid, minutes: '1440' })).toEqual({});
    });

    it('rejects out-of-range, fractional and empty minutes', () => {
        for (const minutes of ['0', '1441', '2.5', '', 'abc']) {
            expect(validateServiceRecord({ ...valid, minutes }).minutes).toBe('validation.minutesRange');
        }
    });

    it('requires channel and summary', () => {
        expect(validateServiceRecord({ channel: '', minutes: '5', summary: '  ' })).toEqual({
            channel: 'validation.channelRequired',
            summary: 'validation.summaryRequired',
        });
    });
});

describe('useTicketAttachments', () => {
    beforeEach(() => {
        resetSharedState();
    });

    function makeApi() {
        return {
            attachments: vi.fn().mockResolvedValue({ data: [{ id: 1, original_name: 'a.png' }] }),
            uploadAttachment: vi.fn().mockResolvedValue({}),
            removeAttachment: vi.fn().mockResolvedValue({}),
            attachmentUrl: vi.fn().mockResolvedValue('https://files.test/a.png'),
        };
    }

    it('lists, uploads sequentially and reloads', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const attachments = useTicketAttachments(api, 4);
        const files = [new File(['a'], 'a.png'), new File(['b'], 'b.png')];

        await attachments.load();

        expect(attachments.attachments.value).toHaveLength(1);
        expect(await attachments.upload(files)).toBe(true);
        expect(api.uploadAttachment).toHaveBeenCalledTimes(2);
        expect(api.attachments).toHaveBeenCalledTimes(2);
    });

    it('maps an upload rejection (422 invalid file type)', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.uploadAttachment.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, { errors: { file: ['The file must be a valid type.'] } })
        );

        const attachments = useTicketAttachments(api, 4);

        expect(await attachments.upload([new File(['a'], 'a.exe')])).toBe(false);
        expect(attachments.error.value?.serverMessage).toBe('The file must be a valid type.');
        expect(attachments.isUploading.value).toBe(false);
    });

    it('lets a client upload but not remove (no attachments.manage); technicians likewise', async () => {
        await signInWithPermissions(['client'], CLIENT_PERMISSIONS);

        const attachments = useTicketAttachments(makeApi(), 4);

        expect(attachments.canUpload.value).toBe(true);
        expect(attachments.canRemove.value).toBe(false);
        expect(await attachments.remove(1)).toBe(false);
    });

    it('removes an attachment for an admin and drops it from the list', async () => {
        await signInWithPermissions(['admin'], ADMIN_PERMISSIONS);

        const api = makeApi();
        const attachments = useTicketAttachments(api, 4);

        await attachments.load();

        expect(await attachments.remove(1)).toBe(true);
        expect(attachments.attachments.value).toEqual([]);
    });

    it('does not upload in a read-only subscription or an empty selection', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const attachments = useTicketAttachments(api, 4);

        expect(await attachments.upload([])).toBe(false);

        useSubscription().setReadOnly(true);

        expect(await attachments.upload([new File(['a'], 'a.png')])).toBe(false);
        expect(api.uploadAttachment).not.toHaveBeenCalled();
    });

    it('resolves the temporary download URL and maps a 404 (file gone)', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const attachments = useTicketAttachments(api, 4);

        expect(await attachments.resolveUrl(1)).toBe('https://files.test/a.png');

        api.attachmentUrl.mockRejectedValueOnce(new HttpError(404, 'Gone', null, null));

        expect(await attachments.resolveUrl(1)).toBeNull();
        expect(attachments.error.value?.kind).toBe('notFound');
    });
});

describe('useServiceRecords', () => {
    beforeEach(() => {
        resetSharedState();
    });

    function makeApi() {
        return {
            serviceRecords: vi.fn().mockResolvedValue({ data: [{ id: 1, minutes_spent: 25 }], total_minutes: 25 }),
            addServiceRecord: vi.fn().mockResolvedValue({}),
        };
    }

    it('hides service records from users without the view permission (technician, client)', async () => {
        await signInWithPermissions(['technician'], TECHNICIAN_PERMISSIONS);

        const api = makeApi();
        const records = useServiceRecords(api, 4);

        await records.load();

        expect(records.canView.value).toBe(false);
        expect(api.serviceRecords).not.toHaveBeenCalled();
    });

    it('loads the records and the total for an agent', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const records = useServiceRecords(makeApi(), 4);

        await records.load();

        expect(records.records.value).toHaveLength(1);
        expect(records.totalMinutes.value).toBe(25);
    });

    it('registers a service with a numeric payload, resets the form and notifies', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const onChanged = vi.fn();
        const records = useServiceRecords(api, 4, onChanged);

        records.form.value = { channel: 'phone', minutes: '25', summary: ' Reset the router ' };

        expect(await records.save()).toBe(true);
        expect(api.addServiceRecord).toHaveBeenCalledWith(4, {
            channel: 'phone',
            minutes_spent: 25,
            summary: 'Reset the router',
        });
        expect(records.form.value).toEqual({ channel: '', minutes: '', summary: '' });
        expect(onChanged).toHaveBeenCalled();
    });

    it('shows validation errors without calling the API', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const records = useServiceRecords(api, 4);

        expect(await records.save()).toBe(false);
        expect(Object.keys(records.errors.value).sort()).toEqual(['channel', 'minutes', 'summary']);
        expect(api.addServiceRecord).not.toHaveBeenCalled();
    });

    it('maps API field errors back to the form on 422 and keeps the typed values', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.addServiceRecord.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, { errors: { minutes_spent: ['Too many minutes.'] } })
        );

        const records = useServiceRecords(api, 4);

        records.form.value = { channel: 'chat', minutes: '30', summary: 'Chat session' };

        expect(await records.save()).toBe(false);
        expect(records.errors.value.minutes).toBe('Too many minutes.');
        expect(records.form.value.summary).toBe('Chat session');
    });

    it('does not allow creating records in a read-only subscription', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);
        useSubscription().setReadOnly(true);

        const api = makeApi();
        const records = useServiceRecords(api, 4);

        records.form.value = { channel: 'chat', minutes: '30', summary: 'x' };

        expect(await records.save()).toBe(false);
        expect(api.addServiceRecord).not.toHaveBeenCalled();
    });
});
