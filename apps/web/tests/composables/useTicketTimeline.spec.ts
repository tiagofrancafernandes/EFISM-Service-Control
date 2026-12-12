import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, useSubscription } from '@saas/ui';
import { MAX_REPLY_FILES, useTicketTimeline } from '../../composables/useTicketTimeline';
import { resetSharedState } from '../helpers';
import { AGENT_PERMISSIONS, CLIENT_PERMISSIONS, TECHNICIAN_PERMISSIONS, signInWithPermissions } from '../apiMock';

function makeApi() {
    return {
        timeline: vi.fn().mockResolvedValue({
            data: [{ id: 1, type: 'public_reply', is_internal: false, content: 'hi' }],
            meta: { current_page: 1, last_page: 2, per_page: 50, total: 60, from: 1, to: 50 },
        }),
        reply: vi.fn().mockResolvedValue({ data: {} }),
        note: vi.fn().mockResolvedValue({ data: {} }),
    };
}

describe('useTicketTimeline', () => {
    beforeEach(() => {
        resetSharedState();
    });

    it('loads entries and pagination info, then appends the next page', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        await timeline.load();

        expect(api.timeline).toHaveBeenCalledWith(9, 1, 50);
        expect(timeline.hasMore.value).toBe(true);

        api.timeline.mockResolvedValueOnce({
            data: [{ id: 2 }],
            meta: { current_page: 2, last_page: 2, per_page: 50, total: 60, from: 51, to: 51 },
        });
        await timeline.loadMore();

        expect(timeline.entries.value.map((entry) => entry.id)).toEqual([1, 2]);
        expect(timeline.hasMore.value).toBe(false);
    });

    it('offers both public reply and internal note to an agent', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        expect(useTicketTimeline(makeApi(), 9).availableModes.value).toEqual(['public', 'internal']);
    });

    it('never offers the internal note to a client', async () => {
        await signInWithPermissions(['client'], CLIENT_PERMISSIONS);

        const timeline = useTicketTimeline(makeApi(), 9);

        expect(timeline.availableModes.value).toEqual(['public']);

        timeline.setMode('internal');

        expect(timeline.mode.value).toBe('public');
    });

    it('offers only the internal note to a technician', async () => {
        await signInWithPermissions(['technician'], TECHNICIAN_PERMISSIONS);

        expect(useTicketTimeline(makeApi(), 9).availableModes.value).toEqual(['internal']);
    });

    it('offers no composer in a read-only subscription', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);
        useSubscription().setReadOnly(true);

        expect(useTicketTimeline(makeApi(), 9).availableModes.value).toEqual([]);
    });

    it('sends a public reply with files, clears the composer and refreshes timeline and ticket', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const onChanged = vi.fn();
        const timeline = useTicketTimeline(api, 9, onChanged);
        const file = new File(['x'], 'shot.png', { type: 'image/png' });

        timeline.content.value = '  We are on it  ';
        timeline.addFiles([file]);

        expect(await timeline.send()).toBe(true);
        expect(api.reply).toHaveBeenCalledWith(9, 'We are on it', [file]);
        expect(api.note).not.toHaveBeenCalled();
        expect(timeline.content.value).toBe('');
        expect(timeline.files.value).toEqual([]);
        expect(api.timeline).toHaveBeenCalled();
        expect(onChanged).toHaveBeenCalledTimes(1);
    });

    it('sends an internal note through the note endpoint only', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        timeline.setMode('internal');
        timeline.content.value = 'Escalate to field service';

        expect(await timeline.send()).toBe(true);
        expect(api.note).toHaveBeenCalledWith(9, 'Escalate to field service');
        expect(api.reply).not.toHaveBeenCalled();
    });

    it('rejects an empty or whitespace-only message without calling the API', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        timeline.content.value = '   ';

        expect(await timeline.send()).toBe(false);
        expect(timeline.contentError.value).toBe('validation.contentRequired');
        expect(api.reply).not.toHaveBeenCalled();
    });

    it('rejects a message above the 10000 character boundary', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        timeline.content.value = 'a'.repeat(10001);
        expect(await timeline.send()).toBe(false);
        expect(timeline.contentError.value).toBe('validation.contentTooLong');

        timeline.content.value = 'a'.repeat(10000);
        expect(await timeline.send()).toBe(true);
    });

    it('does not send in a mode the user cannot use', async () => {
        await signInWithPermissions(['client'], CLIENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        timeline.mode.value = 'internal';
        timeline.content.value = 'sneaky note';

        expect(await timeline.send()).toBe(false);
        expect(api.note).not.toHaveBeenCalled();
    });

    it('keeps the typed text and shows the error when the API rejects the reply (422, 403, network)', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();
        const timeline = useTicketTimeline(api, 9);

        timeline.content.value = 'Hello';

        api.reply.mockRejectedValueOnce(
            new HttpError(422, 'Invalid', null, { errors: { content: ['The content field is invalid.'] } })
        );
        expect(await timeline.send()).toBe(false);
        expect(timeline.sendError.value?.kind).toBe('validation');
        expect(timeline.contentError.value).toBe('The content field is invalid.');

        api.reply.mockRejectedValueOnce(new HttpError(403, 'Forbidden', null, null));
        expect(await timeline.send()).toBe(false);
        expect(timeline.sendError.value?.kind).toBe('forbidden');

        api.reply.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        expect(await timeline.send()).toBe(false);
        expect(timeline.sendError.value?.kind).toBe('network');

        expect(timeline.content.value).toBe('Hello');
        expect(timeline.isSending.value).toBe(false);
    });

    it('limits attachments to the API maximum and allows removing one', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const timeline = useTicketTimeline(makeApi(), 9);
        const files = Array.from({ length: 7 }, (_, index) => new File(['x'], `f${index}.png`));

        timeline.addFiles(files);

        expect(timeline.files.value).toHaveLength(MAX_REPLY_FILES);

        timeline.removeFile(0);

        expect(timeline.files.value).toHaveLength(MAX_REPLY_FILES - 1);
        expect(timeline.files.value[0].name).toBe('f1.png');
    });

    it('maps a timeline load failure', async () => {
        await signInWithPermissions(['agent'], AGENT_PERMISSIONS);

        const api = makeApi();

        api.timeline.mockRejectedValueOnce(new HttpError(404, 'Not found', null, null));

        const timeline = useTicketTimeline(api, 9);

        await timeline.load();

        expect(timeline.loadError.value?.kind).toBe('notFound');
    });
});
