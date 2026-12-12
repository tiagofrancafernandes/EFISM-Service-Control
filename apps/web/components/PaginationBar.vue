<script setup lang="ts">
import type { PaginationMeta } from '../types/api';

interface Props {
    meta: PaginationMeta | null;
}

defineProps<Props>();

defineEmits<{
    (e: 'change', page: number): void;
}>();
</script>

<template>
    <nav
        v-if="meta && meta.total > 0"
        class="flex flex-col items-center justify-between gap-2 text-sm text-slate-600 sm:flex-row dark:text-slate-300"
        :aria-label="$t('pagination.label')"
    >
        <p>{{ $t('pagination.summary', { from: meta.from ?? 0, to: meta.to ?? 0, total: meta.total }) }}</p>
        <div class="flex items-center gap-2">
            <button
                type="button"
                data-test="page-prev"
                class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-1.5 font-medium hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:hover:bg-slate-800"
                :disabled="meta.current_page <= 1"
                @click="$emit('change', meta.current_page - 1)"
            >
                <iconify-icon icon="tabler:chevron-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                {{ $t('pagination.previous') }}
            </button>
            <span class="tabular-nums" aria-live="polite">
                {{ $t('pagination.page', { current: meta.current_page, last: meta.last_page }) }}
            </span>
            <button
                type="button"
                data-test="page-next"
                class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-1.5 font-medium hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:hover:bg-slate-800"
                :disabled="meta.current_page >= meta.last_page"
                @click="$emit('change', meta.current_page + 1)"
            >
                {{ $t('pagination.next') }}
                <iconify-icon icon="tabler:chevron-right" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            </button>
        </div>
    </nav>
</template>
