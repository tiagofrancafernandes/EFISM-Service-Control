import { describe, expect, it, vi } from 'vitest';
import { HttpError } from '@saas/ui';
import { usePhotoUploads, type PhotoApi } from '../../composables/usePhotoUploads';
import { makePhoto } from '../fixtures';

function image(name: string, type = 'image/jpeg', size = 1000): File {
    return new File([new Uint8Array(size)], name, { type });
}

function makeApi(overrides: Partial<PhotoApi> = {}): PhotoApi {
    let nextId = 100;

    return {
        photos: vi.fn().mockResolvedValue([makePhoto()]),
        uploadPhoto: vi.fn(async (_id: number, kind, file: File) =>
            makePhoto({ id: nextId++, kind, original_name: file.name })
        ),
        removePhoto: vi.fn().mockResolvedValue({}),
        photoUrl: vi.fn().mockResolvedValue('https://files.test/x.jpg'),
        ...overrides,
    };
}

describe('usePhotoUploads', () => {
    it('loads the photos and splits them by kind', async () => {
        const api = makeApi({
            photos: vi.fn().mockResolvedValue([makePhoto({ id: 1 }), makePhoto({ id: 2, kind: 'after' })]),
        });
        const uploads = usePhotoUploads(api, 3);

        await uploads.load();

        expect(uploads.before.value.map((photo) => photo.id)).toEqual([1]);
        expect(uploads.after.value.map((photo) => photo.id)).toEqual([2]);
    });

    it('reports a load failure without throwing', async () => {
        const api = makeApi({ photos: vi.fn().mockRejectedValue(new HttpError(403, 'no', null, {})) });
        const uploads = usePhotoUploads(api, 3);

        await uploads.load();

        expect(uploads.loadError.value?.kind).toBe('forbidden');
    });

    it('uploads several files in order and adds them to the list', async () => {
        const api = makeApi({ photos: vi.fn().mockResolvedValue([]) });
        const uploads = usePhotoUploads(api, 3);

        const summary = await uploads.add('after', [image('a.jpg'), image('b.png', 'image/png')]);

        expect(summary).toEqual({ uploaded: 2, failed: 0 });
        expect(uploads.after.value.map((photo) => photo.original_name)).toEqual(['a.jpg', 'b.png']);
        expect(uploads.attempts.value).toEqual([]);
        expect(api.uploadPhoto).toHaveBeenNthCalledWith(1, 3, 'after', expect.any(File));
    });

    it('keeps going after a partial failure and lets the failed file be retried', async () => {
        const uploadPhoto = vi
            .fn()
            .mockResolvedValueOnce(makePhoto({ id: 1, original_name: 'ok.jpg' }))
            .mockRejectedValueOnce(new TypeError('Failed to fetch'))
            .mockResolvedValueOnce(makePhoto({ id: 3, original_name: 'third.jpg' }))
            .mockResolvedValueOnce(makePhoto({ id: 2, original_name: 'second.jpg' }));
        const uploads = usePhotoUploads(makeApi({ uploadPhoto }), 3);

        const summary = await uploads.add('before', [image('ok.jpg'), image('second.jpg'), image('third.jpg')]);

        expect(summary).toEqual({ uploaded: 2, failed: 1 });
        expect(uploads.attempts.value).toHaveLength(1);
        expect(uploads.attempts.value[0]).toMatchObject({ state: 'failed', error: { kind: 'network' } });

        const retried = await uploads.retry(uploads.attempts.value[0].key);

        expect(retried).toBe(true);
        expect(uploads.attempts.value).toEqual([]);
        expect(uploads.before.value.map((photo) => photo.original_name)).toEqual(['ok.jpg', 'third.jpg', 'second.jpg']);
    });

    it.each([
        [422, 'validation'],
        [403, 'forbidden'],
        [409, 'conflict'],
        [404, 'notFound'],
    ])('maps an upload failure with status %i', async (status, kind) => {
        const uploadPhoto = vi.fn().mockRejectedValue(new HttpError(status, 'x', null, {}));
        const uploads = usePhotoUploads(makeApi({ uploadPhoto }), 3);

        await uploads.add('before', [image('a.jpg')]);

        expect(uploads.attempts.value[0].error?.kind).toBe(kind);
    });

    it('rejects invalid files on the client without calling the API and allows discarding them', async () => {
        const api = makeApi();
        const uploads = usePhotoUploads(api, 3);

        const summary = await uploads.add('before', [
            image('doc.pdf', 'application/pdf'),
            image('big.png', 'image/png', 11 * 1024 * 1024),
        ]);

        expect(summary).toEqual({ uploaded: 0, failed: 2 });
        expect(api.uploadPhoto).not.toHaveBeenCalled();
        expect(uploads.attempts.value.map((attempt) => attempt.errorKey)).toEqual([
            'technician.photos.errors.type',
            'technician.photos.errors.size',
        ]);

        uploads.discard(uploads.attempts.value[0].key);

        expect(uploads.attempts.value).toHaveLength(1);
        expect(await uploads.retry(999)).toBe(false);
    });

    it('stops at 10 photos per kind', async () => {
        const existing = Array.from({ length: 9 }, (_, index) => makePhoto({ id: index + 1 }));
        const api = makeApi({ photos: vi.fn().mockResolvedValue(existing) });
        const uploads = usePhotoUploads(api, 3);

        await uploads.load();

        const summary = await uploads.add('before', [image('a.jpg'), image('b.jpg')]);

        expect(summary).toEqual({ uploaded: 1, failed: 1 });
        expect(uploads.attempts.value[0].errorKey).toBe('technician.photos.errors.limit');
    });

    it('removes a photo, or reports why it could not', async () => {
        const removePhoto = vi
            .fn()
            .mockResolvedValueOnce({})
            .mockRejectedValueOnce(new HttpError(404, 'gone', null, {}));
        const uploads = usePhotoUploads(makeApi({ removePhoto }), 3);

        await uploads.load();

        expect(await uploads.remove(40)).toBe(true);
        expect(uploads.photos.value).toEqual([]);

        expect(await uploads.remove(41)).toBe(false);
        expect(uploads.removeError.value?.kind).toBe('notFound');
    });

    it('resolves a temporary URL, or null when it fails', async () => {
        const photoUrl = vi
            .fn()
            .mockResolvedValueOnce('https://files.test/a.jpg')
            .mockRejectedValueOnce(new HttpError(404, 'x', null, {}));
        const uploads = usePhotoUploads(makeApi({ photoUrl }), 3);

        expect(await uploads.resolveUrl(1)).toBe('https://files.test/a.jpg');
        expect(await uploads.resolveUrl(1)).toBeNull();
    });
});
