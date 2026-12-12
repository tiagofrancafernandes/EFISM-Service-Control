<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { TimelineEntry } from '../../types/api';
import { formatDateTime, formatFileSize } from '../../utils/format';
import { describeTimelineEntry } from '../../utils/timeline';

interface Props {
    entries: TimelineEntry[];
    isLoading?: boolean;
    hasMore?: boolean;
}

withDefaults(defineProps<Props>(), {
    isLoading: false,
    hasMore: false,
});

const emit = defineEmits<{
    (e: 'loadMore'): void;
    (e: 'download', attachmentId: number): void;
}>();

const { locale, t, te } = useI18n();

function headline(entry: TimelineEntry): string {
    const view = describeTimelineEntry(entry);

    if (!te(view.labelKey)) {
        return entry.type;
    }

    const params: Record<string, string> = { ...view.labelParams };

    if (entry.type === 'status_change') {
        params.from = t(`ticket.status.${view.labelParams.from}`);
        params.to = t(`ticket.status.${view.labelParams.to}`);
    }

    return t(view.labelKey, params);
}
</script>

<template>
    <div>
        <p v-if="!isLoading && entries.length === 0" class="py-6 text-center text-sm text-slate-500">
            {{ $t('timeline.empty') }}
        </p>

        <ol class="space-y-3" :aria-label="$t('timeline.label')">
            <li
                v-for="entry in entries"
                :key="entry.id"
                data-test="timeline-entry"
                :data-type="entry.type"
                class="flex gap-3"
            >
                <span
                    :class="[
                        'mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full',
                        {
                            'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300': entry.is_internal,
                            'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300': !entry.is_internal,
                        },
                    ]"
                >
                    <iconify-icon
                        :icon="describeTimelineEntry(entry).icon"
                        class="h-4 w-4"
                        aria-hidden="true"
                    ></iconify-icon>
                </span>

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline gap-x-2 text-xs text-slate-500">
                        <span
                            v-if="describeTimelineEntry(entry).isMessage"
                            class="font-semibold text-slate-800 dark:text-slate-100"
                        >
                            {{ entry.author?.name ?? $t('timeline.system') }}
                        </span>
                        <span v-else>{{ headline(entry) }}</span>
                        <span
                            v-if="entry.is_internal"
                            data-test="internal-badge"
                            class="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800 dark:bg-amber-950 dark:text-amber-300"
                        >
                            {{ $t('timeline.internal') }}
                        </span>
                        <time :datetime="entry.created_at ?? undefined">
                            {{ formatDateTime(entry.created_at, locale) }}
                        </time>
                    </div>

                    <div
                        v-if="describeTimelineEntry(entry).isMessage"
                        :class="[
                            'mt-1 rounded-lg px-3 py-2 text-sm whitespace-pre-wrap break-words',
                            {
                                'border border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100':
                                    entry.is_internal,
                                'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100': !entry.is_internal,
                            },
                        ]"
                    >
                        {{ entry.content }}
                    </div>

                    <p
                        v-if="!describeTimelineEntry(entry).isMessage && entry.content"
                        class="mt-1 text-sm whitespace-pre-wrap text-slate-600 dark:text-slate-300"
                    >
                        {{ entry.content }}
                    </p>

                    <ul v-if="entry.attachments && entry.attachments.length > 0" class="mt-2 flex flex-wrap gap-2">
                        <li v-for="attachment in entry.attachments" :key="attachment.id">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                                @click="emit('download', attachment.id)"
                            >
                                <iconify-icon
                                    icon="tabler:paperclip"
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                ></iconify-icon>
                                {{ attachment.original_name }}
                                <span class="text-slate-400">({{ formatFileSize(attachment.size) }})</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </li>
        </ol>

        <div class="mt-3 text-center">
            <button
                v-if="hasMore"
                type="button"
                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                :disabled="isLoading"
                @click="emit('loadMore')"
            >
                {{ $t('timeline.loadMore') }}
            </button>
        </div>
    </div>
</template>
