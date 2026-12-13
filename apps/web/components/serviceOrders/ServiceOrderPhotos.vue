<script setup lang="ts">
import { computed } from 'vue';
import type { ServicePhoto, ServicePhotoKind } from '../../types/api';
import { formatFileSize } from '../../utils/format';

interface Props {
    photos: ServicePhoto[];
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'open', photoId: number): void;
}>();

const KINDS: ServicePhotoKind[] = ['before', 'after'];

const groups = computed(() =>
    KINDS.map((kind) => ({ kind, items: props.photos.filter((photo) => photo.kind === kind) }))
);
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('serviceOrders.photos.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
            {{ $t('serviceOrders.photos.heading') }}
        </h2>

        <p v-if="photos.length === 0" data-test="photos-empty" class="text-sm text-slate-500">
            {{ $t('serviceOrders.photos.empty') }}
        </p>

        <div
            v-for="group in groups"
            v-show="group.items.length > 0"
            :key="group.kind"
            :data-test="`photos-${group.kind}`"
        >
            <h3 class="mb-1 text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t(`technician.photos.${group.kind}`) }} ({{ group.items.length }})
            </h3>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                <li v-for="photo in group.items" :key="photo.id" class="flex items-center gap-2 py-2">
                    <iconify-icon
                        icon="tabler:photo"
                        class="h-5 w-5 shrink-0 text-slate-400"
                        aria-hidden="true"
                    ></iconify-icon>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm text-slate-800 dark:text-slate-100">
                            {{ photo.original_name }}
                        </span>
                        <span class="text-xs text-slate-500">{{ formatFileSize(photo.size) }}</span>
                    </span>
                    <button
                        type="button"
                        data-test="photo-open"
                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-sm font-medium text-blue-700 hover:bg-blue-50 dark:text-blue-300 dark:hover:bg-blue-950/40"
                        :aria-label="$t('serviceOrders.photos.open', { name: photo.original_name })"
                        @click="emit('open', photo.id)"
                    >
                        <iconify-icon icon="tabler:external-link" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        {{ $t('serviceOrders.photos.view') }}
                    </button>
                </li>
            </ul>
        </div>
    </section>
</template>
