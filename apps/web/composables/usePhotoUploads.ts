import { computed, ref } from 'vue';
import type { ServicePhoto, ServicePhotoKind } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { validatePhotoFile } from '../utils/fieldOrders';

export interface PhotoApi {
    photos(id: number): Promise<ServicePhoto[]>;
    uploadPhoto(id: number, kind: ServicePhotoKind, file: File): Promise<ServicePhoto>;
    removePhoto(id: number, photoId: number): Promise<unknown>;
    photoUrl(photoId: number): Promise<string>;
}

export interface UploadAttempt {
    key: number;
    kind: ServicePhotoKind;
    file: File;
    state: 'uploading' | 'failed';
    /** i18n key of a client side rejection, or the mapped API error. */
    errorKey: string | null;
    error: MappedApiError | null;
}

export interface UploadSummary {
    uploaded: number;
    failed: number;
}

/**
 * Before/after photos of an order. Files are sent one by one (flaky mobile networks): a failure keeps the file in
 * `attempts` with its error so it can be retried or discarded, and never blocks the remaining files.
 */
export function usePhotoUploads(api: PhotoApi, orderId: number) {
    const photos = ref<ServicePhoto[]>([]);
    const attempts = ref<UploadAttempt[]>([]);
    const loadError = ref<MappedApiError | null>(null);
    const removeError = ref<MappedApiError | null>(null);

    let nextKey = 1;

    const byKind = (kind: ServicePhotoKind) => computed(() => photos.value.filter((photo) => photo.kind === kind));
    const before = byKind('before');
    const after = byKind('after');
    const hasPendingUploads = computed(() => attempts.value.some((attempt) => attempt.state === 'uploading'));

    function countOf(kind: ServicePhotoKind): number {
        return photos.value.filter((photo) => photo.kind === kind).length;
    }

    async function load(): Promise<void> {
        loadError.value = null;

        try {
            photos.value = await api.photos(orderId);
        } catch (caught) {
            loadError.value = mapApiError(caught);
        }
    }

    function removeAttempt(key: number): void {
        attempts.value = attempts.value.filter((attempt) => attempt.key !== key);
    }

    async function run(attempt: UploadAttempt): Promise<boolean> {
        attempt.state = 'uploading';
        attempt.errorKey = null;
        attempt.error = null;

        try {
            const photo = await api.uploadPhoto(orderId, attempt.kind, attempt.file);

            photos.value = [...photos.value, photo];
            removeAttempt(attempt.key);

            return true;
        } catch (caught) {
            attempt.state = 'failed';
            attempt.error = mapApiError(caught);

            return false;
        }
    }

    function register(kind: ServicePhotoKind, file: File): UploadAttempt {
        const attempt: UploadAttempt = {
            key: nextKey++,
            kind,
            file,
            state: 'uploading',
            errorKey: null,
            error: null,
        };

        attempts.value = [...attempts.value, attempt];

        // Return the reactive proxy: mutations of the raw object would not update the screen.
        return attempts.value[attempts.value.length - 1];
    }

    async function add(kind: ServicePhotoKind, files: File[]): Promise<UploadSummary> {
        const summary: UploadSummary = { uploaded: 0, failed: 0 };
        let accepted = countOf(kind) + attempts.value.filter((entry) => entry.kind === kind).length;

        for (const file of files) {
            const rejection = validatePhotoFile(file, accepted);

            if (rejection !== null) {
                const rejected = register(kind, file);

                rejected.state = 'failed';
                rejected.errorKey = rejection;
                summary.failed++;

                continue;
            }

            accepted++;

            const stored = register(kind, file);

            if (await run(stored)) {
                summary.uploaded++;

                continue;
            }

            summary.failed++;
        }

        return summary;
    }

    async function retry(key: number): Promise<boolean> {
        const attempt = attempts.value.find((entry) => entry.key === key);

        if (attempt === undefined) {
            return false;
        }

        return run(attempt);
    }

    async function remove(photoId: number): Promise<boolean> {
        removeError.value = null;

        try {
            await api.removePhoto(orderId, photoId);
        } catch (caught) {
            removeError.value = mapApiError(caught);

            return false;
        }

        photos.value = photos.value.filter((photo) => photo.id !== photoId);

        return true;
    }

    async function resolveUrl(photoId: number): Promise<string | null> {
        try {
            return await api.photoUrl(photoId);
        } catch {
            return null;
        }
    }

    return {
        photos,
        before,
        after,
        attempts,
        hasPendingUploads,
        loadError,
        removeError,
        load,
        add,
        retry,
        discard: removeAttempt,
        remove,
        resolveUrl,
    };
}
