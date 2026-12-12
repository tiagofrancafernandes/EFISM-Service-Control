<script setup lang="ts">
import type { Attachment } from '../../types/api';
import type { MappedApiError } from '../../utils/apiError';
import { formatFileSize } from '../../utils/format';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    attachments: Attachment[];
    canUpload: boolean;
    canRemove: boolean;
    isUploading: boolean;
    error: MappedApiError | null;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'upload', files: File[]): void;
    (e: 'download', id: number): void;
    (e: 'remove', id: number): void;
}>();

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;

    emit('upload', Array.from(input.files ?? []));

    input.value = '';
}
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('attachments.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $t('attachments.heading') }}</h2>

        <p v-if="attachments.length === 0" class="text-sm text-slate-500">{{ $t('attachments.empty') }}</p>

        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            <li
                v-for="attachment in attachments"
                :key="attachment.id"
                data-test="attachment"
                class="flex items-center gap-2 py-2"
            >
                <iconify-icon
                    icon="tabler:file"
                    class="h-4 w-4 shrink-0 text-slate-400"
                    aria-hidden="true"
                ></iconify-icon>
                <button
                    type="button"
                    class="min-w-0 flex-1 truncate text-left text-sm text-blue-700 hover:underline dark:text-blue-300"
                    @click="emit('download', attachment.id)"
                >
                    {{ attachment.original_name }}
                </button>
                <span class="shrink-0 text-xs text-slate-400">{{ formatFileSize(attachment.size) }}</span>
                <button
                    v-if="canRemove"
                    type="button"
                    data-test="attachment-remove"
                    class="shrink-0 rounded p-1 text-slate-400 hover:text-red-600"
                    :aria-label="$t('attachments.remove', { name: attachment.original_name })"
                    @click="emit('remove', attachment.id)"
                >
                    <iconify-icon icon="tabler:trash" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                </button>
            </li>
        </ul>

        <ErrorNotice :error="error" />

        <label
            v-if="canUpload"
            class="inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
        >
            <iconify-icon
                :icon="isUploading ? 'tabler:loader-2' : 'tabler:upload'"
                :class="['h-4 w-4', { 'animate-spin': isUploading }]"
                aria-hidden="true"
            ></iconify-icon>
            {{ $t('attachments.upload') }}
            <input
                type="file"
                multiple
                class="sr-only"
                data-test="attachment-input"
                :disabled="isUploading"
                @change="onFiles"
            />
        </label>
    </section>
</template>
