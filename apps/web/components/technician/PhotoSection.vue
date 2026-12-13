<script setup lang="ts">
import { computed } from 'vue';
import type { ServicePhoto, ServicePhotoKind } from '../../types/api';
import type { UploadAttempt } from '../../composables/usePhotoUploads';
import { MAX_PHOTOS_PER_KIND } from '../../utils/fieldOrders';
import { formatFileSize } from '../../utils/format';

interface Props {
    kind: ServicePhotoKind;
    photos: ServicePhoto[];
    attempts: UploadAttempt[];
    canEdit: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'add', files: File[]): void;
    (e: 'retry', key: number): void;
    (e: 'discard', key: number): void;
    (e: 'remove', id: number): void;
    (e: 'view', id: number): void;
}>();

const ownAttempts = computed(() => props.attempts.filter((attempt) => attempt.kind === props.kind));
const isFull = computed(() => props.photos.length >= MAX_PHOTOS_PER_KIND);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    input.value = '';

    if (files.length > 0) {
        emit('add', files);
    }
}
</script>

<template>
    <section class="app-card space-y-3 p-4" :data-test="`photos-${kind}`">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                {{ $t(`technician.photos.${kind}`) }}
            </h3>
            <span class="text-sm text-slate-500">{{ photos.length }}/{{ MAX_PHOTOS_PER_KIND }}</span>
        </div>

        <p v-if="photos.length === 0 && ownAttempts.length === 0" class="text-sm text-slate-500">
            {{ $t('technician.photos.empty') }}
        </p>

        <ul class="space-y-2">
            <li
                v-for="photo in photos"
                :key="photo.id"
                data-test="photo"
                class="flex items-center gap-2 rounded-lg border border-slate-200 p-2 dark:border-slate-700"
            >
                <iconify-icon
                    icon="tabler:photo"
                    class="h-6 w-6 shrink-0 text-slate-400"
                    aria-hidden="true"
                ></iconify-icon>
                <button
                    type="button"
                    data-test="photo-view"
                    class="min-h-12 min-w-0 flex-1 truncate text-left text-sm text-blue-700 dark:text-blue-300"
                    @click="emit('view', photo.id)"
                >
                    {{ photo.original_name }}
                    <span class="text-xs text-slate-400">{{ formatFileSize(photo.size) }}</span>
                </button>
                <button
                    v-if="canEdit"
                    type="button"
                    data-test="photo-remove"
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:text-red-600"
                    :aria-label="$t('technician.photos.remove', { name: photo.original_name })"
                    @click="emit('remove', photo.id)"
                >
                    <iconify-icon icon="tabler:trash" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                </button>
            </li>

            <li
                v-for="attempt in ownAttempts"
                :key="attempt.key"
                data-test="photo-attempt"
                :class="[
                    'flex items-center gap-2 rounded-lg border p-2',
                    {
                        'border-slate-200 dark:border-slate-700': attempt.state === 'uploading',
                        'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/30': attempt.state === 'failed',
                    },
                ]"
            >
                <iconify-icon
                    :icon="attempt.state === 'uploading' ? 'tabler:loader-2' : 'tabler:alert-triangle'"
                    :class="[
                        'h-6 w-6 shrink-0',
                        {
                            'animate-spin text-slate-400': attempt.state === 'uploading',
                            'text-red-600': attempt.state === 'failed',
                        },
                    ]"
                    aria-hidden="true"
                ></iconify-icon>
                <div class="min-w-0 flex-1 text-sm">
                    <p class="truncate">{{ attempt.file.name }}</p>
                    <p v-if="attempt.state === 'uploading'" class="text-xs text-slate-500">
                        {{ $t('technician.photos.uploading') }}
                    </p>
                    <p v-if="attempt.errorKey" data-test="attempt-error" class="text-xs text-red-700">
                        {{ $t(attempt.errorKey) }}
                    </p>
                    <p v-if="attempt.error" data-test="attempt-error" class="text-xs text-red-700">
                        {{ $t(attempt.error.messageKey) }}
                        <template v-if="attempt.error.serverMessage">{{ attempt.error.serverMessage }}</template>
                    </p>
                </div>
                <button
                    v-if="attempt.state === 'failed' && attempt.error !== null"
                    type="button"
                    data-test="attempt-retry"
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg text-blue-700"
                    :aria-label="$t('technician.photos.retry', { name: attempt.file.name })"
                    @click="emit('retry', attempt.key)"
                >
                    <iconify-icon icon="tabler:refresh" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                </button>
                <button
                    v-if="attempt.state === 'failed'"
                    type="button"
                    data-test="attempt-discard"
                    class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg text-slate-500"
                    :aria-label="$t('technician.photos.discard', { name: attempt.file.name })"
                    @click="emit('discard', attempt.key)"
                >
                    <iconify-icon icon="tabler:x" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                </button>
            </li>
        </ul>

        <div v-if="canEdit && !isFull" class="grid grid-cols-2 gap-2">
            <label
                class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 text-sm font-medium text-white"
            >
                <iconify-icon icon="tabler:camera" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                {{ $t('technician.photos.camera') }}
                <input
                    type="file"
                    data-test="photo-camera"
                    class="sr-only"
                    accept="image/*"
                    capture="environment"
                    @change="onFiles"
                />
            </label>
            <label
                class="flex min-h-12 cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 dark:border-slate-700 dark:text-slate-200"
            >
                <iconify-icon icon="tabler:photo-up" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                {{ $t('technician.photos.gallery') }}
                <input
                    type="file"
                    data-test="photo-gallery"
                    class="sr-only"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    @change="onFiles"
                />
            </label>
        </div>
    </section>
</template>
