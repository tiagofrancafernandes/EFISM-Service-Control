<script setup lang="ts">
import { BaseButton } from '@saas/ui';
import { MAX_REPLY_FILES, type ComposerMode } from '../../composables/useTicketTimeline';
import { formatFileSize } from '../../utils/format';
import type { MappedApiError } from '../../utils/apiError';
import AppField from '../AppField.vue';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    modes: ComposerMode[];
    mode: ComposerMode;
    content: string;
    files: File[];
    contentError: string | null;
    error: MappedApiError | null;
    isSending: boolean;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:mode', value: ComposerMode): void;
    (e: 'update:content', value: string): void;
    (e: 'addFiles', files: File[]): void;
    (e: 'removeFile', index: number): void;
    (e: 'send'): void;
}>();

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;

    emit('addFiles', Array.from(input.files ?? []));

    input.value = '';
}
</script>

<template>
    <form
        v-if="modes.length > 0"
        data-test="composer"
        :class="[
            'space-y-3 rounded-xl border p-4',
            {
                'border-amber-300 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/20': mode === 'internal',
                'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900': mode === 'public',
            },
        ]"
        @submit.prevent="emit('send')"
    >
        <div v-if="modes.length > 1" role="tablist" :aria-label="$t('composer.modeLabel')" class="flex gap-1">
            <button
                v-for="option in modes"
                :key="option"
                type="button"
                role="tab"
                :data-test="`mode-${option}`"
                :aria-selected="mode === option"
                :class="[
                    'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium',
                    {
                        'bg-blue-600 text-white': mode === option && option === 'public',
                        'bg-amber-500 text-white': mode === option && option === 'internal',
                        'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800':
                            mode !== option,
                    },
                ]"
                @click="emit('update:mode', option)"
            >
                <iconify-icon
                    :icon="option === 'public' ? 'tabler:message-2' : 'tabler:lock'"
                    class="h-4 w-4"
                    aria-hidden="true"
                ></iconify-icon>
                {{ $t(`composer.mode.${option}`) }}
            </button>
        </div>

        <p v-if="mode === 'internal'" class="flex items-center gap-1 text-xs text-amber-800 dark:text-amber-300">
            <iconify-icon icon="tabler:eye-off" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('composer.internalHint') }}
        </p>

        <AppField id="composer-content" :label="$t(`composer.contentLabel.${mode}`)" :error="contentError" required>
            <template #default="{ invalid, describedBy }">
                <textarea
                    id="composer-content"
                    :value="content"
                    rows="4"
                    class="app-input"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                    :placeholder="$t(`composer.placeholder.${mode}`)"
                    @input="emit('update:content', ($event.target as HTMLTextAreaElement).value)"
                ></textarea>
            </template>
        </AppField>

        <div v-if="mode === 'public'" class="space-y-2">
            <label
                class="inline-flex cursor-pointer items-center gap-1.5 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
            >
                <iconify-icon icon="tabler:paperclip" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                {{ $t('composer.attach', { max: MAX_REPLY_FILES }) }}
                <input
                    type="file"
                    multiple
                    class="sr-only"
                    data-test="composer-files"
                    :disabled="files.length >= MAX_REPLY_FILES"
                    @change="onFiles"
                />
            </label>
            <ul v-if="files.length > 0" class="flex flex-wrap gap-2">
                <li
                    v-for="(file, index) in files"
                    :key="`${file.name}-${index}`"
                    class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800"
                >
                    {{ file.name }} ({{ formatFileSize(file.size) }})
                    <button
                        type="button"
                        :aria-label="$t('composer.removeFile', { name: file.name })"
                        @click="emit('removeFile', index)"
                    >
                        <iconify-icon icon="tabler:x" class="h-3 w-3" aria-hidden="true"></iconify-icon>
                    </button>
                </li>
            </ul>
        </div>

        <ErrorNotice :error="error" />

        <div class="flex justify-end">
            <BaseButton type="submit" :loading="isSending" icon="tabler:send" data-test="composer-send">
                {{ $t(`composer.send.${mode}`) }}
            </BaseButton>
        </div>
    </form>

    <p
        v-else
        data-test="composer-unavailable"
        class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300"
    >
        {{ $t('composer.unavailable') }}
    </p>
</template>
