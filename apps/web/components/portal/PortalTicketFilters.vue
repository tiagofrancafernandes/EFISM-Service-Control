<script setup lang="ts">
import { onScopeDispose, ref, watch } from 'vue';
import { TICKET_PRIORITIES, TICKET_STATUSES } from '../../types/api';
import type { TicketFilters } from '../../utils/ticketQuery';
import { hasActiveFilters } from '../../utils/ticketQuery';

interface Props {
    filters: TicketFilters;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'change', patch: Partial<TicketFilters>): void;
    (e: 'reset'): void;
}>();

const SEARCH_DELAY_MS = 350;

const search = ref(props.filters.search);

let timer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters.search,
    (value) => {
        search.value = value;
    }
);

function onSearch(value: string): void {
    search.value = value;

    if (timer !== null) {
        clearTimeout(timer);
    }

    timer = setTimeout(() => emit('change', { search: value }), SEARCH_DELAY_MS);
}

onScopeDispose(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});

function onSelect(key: 'status' | 'priority', event: Event): void {
    emit('change', { [key]: (event.target as HTMLSelectElement).value });
}
</script>

<template>
    <form class="app-card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent>
        <div class="space-y-1 sm:col-span-2 lg:col-span-2">
            <label for="portal-search" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ $t('portal.filters.search') }}
            </label>
            <input
                id="portal-search"
                type="search"
                class="app-input"
                :value="search"
                :placeholder="$t('portal.filters.searchPlaceholder')"
                @input="onSearch(($event.target as HTMLInputElement).value)"
            />
        </div>

        <div class="space-y-1">
            <label for="portal-status" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ $t('common.status') }}
            </label>
            <select id="portal-status" class="app-input" :value="filters.status" @change="onSelect('status', $event)">
                <option value="">{{ $t('portal.filters.all') }}</option>
                <option v-for="status in TICKET_STATUSES" :key="status" :value="status">
                    {{ $t(`ticket.status.${status}`) }}
                </option>
            </select>
        </div>

        <div class="space-y-1">
            <label for="portal-priority" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                {{ $t('portal.filters.priority') }}
            </label>
            <select
                id="portal-priority"
                class="app-input"
                :value="filters.priority"
                @change="onSelect('priority', $event)"
            >
                <option value="">{{ $t('portal.filters.all') }}</option>
                <option v-for="priority in TICKET_PRIORITIES" :key="priority" :value="priority">
                    {{ $t(`ticket.priority.${priority}`) }}
                </option>
            </select>
        </div>

        <div v-if="hasActiveFilters(filters)" class="sm:col-span-2 lg:col-span-4">
            <button
                type="button"
                data-test="portal-reset"
                class="inline-flex items-center gap-1 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
                @click="emit('reset')"
            >
                <iconify-icon icon="tabler:filter-off" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                {{ $t('portal.filters.clear') }}
            </button>
        </div>
    </form>
</template>
