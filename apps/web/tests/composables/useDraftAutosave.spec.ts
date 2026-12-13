import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { useDraftAutosave, type DraftStorage } from '../../composables/useDraftAutosave';

function memoryStorage(): DraftStorage & { data: Map<string, string> } {
    const data = new Map<string, string>();

    return {
        data,
        getItem: (key) => data.get(key) ?? null,
        setItem: (key, value) => void data.set(key, value),
        removeItem: (key) => void data.delete(key),
    };
}

describe('useDraftAutosave', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    function setup(saveDraft = vi.fn().mockResolvedValue({})) {
        const storage = memoryStorage();
        const draft = useDraftAutosave({ saveDraft }, 3, { debounceMs: 1000, storage });

        return { saveDraft, storage, draft };
    }

    it('debounces edits into one request with the merged payload and clears the local copy', async () => {
        const { saveDraft, storage, draft } = setup();

        draft.schedule({ technical_report: 'a' });
        draft.schedule({ technical_report: 'ab' });
        draft.schedule({ checklist: [{ id: null, label: 'x', checked: true, required: false, note: null }] });

        expect(draft.status.value).toBe('dirty');
        expect(JSON.parse(storage.data.get('field-draft:3')!).technical_report).toBe('ab');
        expect(saveDraft).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(1000);

        expect(saveDraft).toHaveBeenCalledTimes(1);
        expect(saveDraft.mock.calls[0][1]).toMatchObject({ technical_report: 'ab', checklist: [{ label: 'x' }] });
        expect(draft.status.value).toBe('saved');
        expect(storage.data.has('field-draft:3')).toBe(false);
    });

    it('flushes immediately on demand and does nothing without pending edits', async () => {
        const { saveDraft, draft } = setup();

        await draft.flush();

        expect(saveDraft).not.toHaveBeenCalled();

        draft.schedule({ technical_report: 'now' });
        await draft.flush();

        expect(saveDraft).toHaveBeenCalledTimes(1);
    });

    it('keeps the draft pending and local when offline, then retries when the browser is back online', async () => {
        const saveDraft = vi.fn().mockRejectedValueOnce(new TypeError('Failed to fetch')).mockResolvedValue({});
        const { storage, draft } = setup(saveDraft);

        draft.schedule({ technical_report: 'offline text' });
        await vi.advanceTimersByTimeAsync(1000);

        expect(draft.status.value).toBe('offline');
        expect(draft.error.value?.kind).toBe('network');
        expect(storage.data.has('field-draft:3')).toBe(true);

        window.dispatchEvent(new Event('online'));
        await vi.advanceTimersByTimeAsync(0);

        expect(saveDraft).toHaveBeenCalledTimes(2);
        expect(saveDraft.mock.calls[1][1]).toEqual({ technical_report: 'offline text' });
        expect(draft.status.value).toBe('saved');
        expect(storage.data.has('field-draft:3')).toBe(false);

        draft.dispose();
    });

    it.each([
        [403, 'SUBSCRIPTION_READ_ONLY', 'readOnly'],
        [409, null, 'conflict'],
        [422, null, 'validation'],
        [404, null, 'notFound'],
    ])('reports API failure %i as an error and keeps the text', async (status, code, kind) => {
        const saveDraft = vi.fn().mockRejectedValue(new HttpError(status, 'nope', code, {}));
        const { storage, draft } = setup(saveDraft);

        draft.schedule({ technical_report: 'keep me' });
        await draft.flush();

        expect(draft.status.value).toBe('error');
        expect(draft.error.value?.kind).toBe(kind);
        expect(storage.data.get('field-draft:3')).toContain('keep me');

        draft.dispose();
    });

    it('does not lose an edit typed while a save is in flight', async () => {
        let release: () => void = () => undefined;
        const saveDraft = vi
            .fn()
            .mockImplementationOnce(() => new Promise<void>((resolve) => (release = resolve)))
            .mockResolvedValue({});
        const { draft } = setup(saveDraft);

        draft.schedule({ technical_report: 'first' });

        const flushing = draft.flush();

        draft.schedule({ technical_report: 'second' });
        release();
        await flushing;

        expect(draft.status.value).toBe('dirty');

        await vi.advanceTimersByTimeAsync(1000);

        expect(saveDraft).toHaveBeenCalledTimes(2);
        expect(saveDraft.mock.calls[1][1]).toEqual({ technical_report: 'second' });
        expect(draft.status.value).toBe('saved');
    });

    it('merges a failed payload back so no key is lost when a newer edit arrived meanwhile', async () => {
        let fail: (reason: unknown) => void = () => undefined;
        const saveDraft = vi
            .fn()
            .mockImplementationOnce(() => new Promise<void>((_, reject) => (fail = reject)))
            .mockResolvedValue({});
        const { draft } = setup(saveDraft);

        draft.schedule({ technical_report: 'report' });

        const flushing = draft.flush();

        draft.schedule({ checklist: [] });
        fail(new TypeError('Failed to fetch'));
        await flushing;
        await draft.flush();

        expect(saveDraft.mock.calls[1][1]).toEqual({ technical_report: 'report', checklist: [] });
    });

    it('reads, restores and discards the copy kept on the device', () => {
        const { storage, draft } = setup();

        expect(draft.readLocal()).toBeNull();

        storage.data.set('field-draft:3', JSON.stringify({ technical_report: 'from device' }));

        expect(draft.readLocal()).toEqual({ technical_report: 'from device' });

        storage.data.set('field-draft:3', '{broken');

        expect(draft.readLocal()).toBeNull();
        expect(storage.data.has('field-draft:3')).toBe(false);

        draft.schedule({ technical_report: 'x' });
        draft.discard();

        expect(draft.status.value).toBe('idle');
        expect(storage.data.has('field-draft:3')).toBe(false);
    });

    it('survives a storage that throws (quota/private mode)', async () => {
        const saveDraft = vi.fn().mockResolvedValue({});
        const storage: DraftStorage = {
            getItem: () => null,
            setItem: () => {
                throw new DOMException('full', 'QuotaExceededError');
            },
            removeItem: () => undefined,
        };
        const draft = useDraftAutosave({ saveDraft }, 3, { debounceMs: 10, storage });

        draft.schedule({ technical_report: 'x' });
        await draft.flush();

        expect(saveDraft).toHaveBeenCalledTimes(1);
        expect(draft.status.value).toBe('saved');
    });
});
