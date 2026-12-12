<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { TICKET_PRIORITIES, TICKET_STATUSES, type Department, type TenantUser } from '../../types/api';
import { hasActiveFilters, type TicketFilters } from '../../utils/ticketQuery';

interface Props {
    filters: TicketFilters;
    departments: Department[];
    assignees?: TenantUser[];
}

const props = withDefaults(defineProps<Props>(), {
    assignees: () => [],
});

const emit = defineEmits<{
    (e: 'change', patch: Partial<TicketFilters>): void;
    (e: 'reset'): void;
}>();

const SEARCH_DEBOUNCE_MS = 350;

const searchDraft = ref(props.filters.search);
const tagDraft = ref('');

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters.search,
    (value) => {
        searchDraft.value = value;
    }
);

function onSearchInput(): void {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        searchTimer = null;
        emit('change', { search: searchDraft.value });
    }, SEARCH_DEBOUNCE_MS);
}

function addTag(): void {
    const tag = tagDraft.value.trim().replace(/,+$/, '');

    tagDraft.value = '';

    if (tag === '' || props.filters.tags.includes(tag)) {
        return;
    }

    emit('change', { tags: [...props.filters.tags, tag] });
}

function removeTag(tag: string): void {
    emit('change', { tags: props.filters.tags.filter((item) => item !== tag) });
}

function onSelect(field: 'status' | 'priority' | 'departmentId' | 'assignee', event: Event): void {
    emit('change', { [field]: (event.target as HTMLSelectElement).value });
}

onBeforeUnmount(() => {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
});
</script>

<template>
    <form
        class="app-card grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4"
        role="search"
        :aria-label="$t('tickets.filters.label')"
        @submit.prevent
    >
        <div class="sm:col-span-2">
            <label for="filter-search" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.search') }}
            </label>
            <div class="relative mt-1">
                <iconify-icon
                    icon="tabler:search"
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    aria-hidden="true"
                ></iconify-icon>
                <input
                    id="filter-search"
                    v-model="searchDraft"
                    type="search"
                    class="app-input pl-9"
                    :placeholder="$t('tickets.filters.searchPlaceholder')"
                    @input="onSearchInput"
                />
            </div>
        </div>

        <div>
            <label for="filter-status" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.status') }}
            </label>
            <select
                id="filter-status"
                class="app-input mt-1"
                :value="filters.status"
                @change="onSelect('status', $event)"
            >
                <option value="">{{ $t('tickets.filters.all') }}</option>
                <option v-for="status in TICKET_STATUSES" :key="status" :value="status">
                    {{ $t(`ticket.status.${status}`) }}
                </option>
            </select>
        </div>

        <div>
            <label for="filter-priority" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.priority') }}
            </label>
            <select
                id="filter-priority"
                class="app-input mt-1"
                :value="filters.priority"
                @change="onSelect('priority', $event)"
            >
                <option value="">{{ $t('tickets.filters.all') }}</option>
                <option v-for="priority in TICKET_PRIORITIES" :key="priority" :value="priority">
                    {{ $t(`ticket.priority.${priority}`) }}
                </option>
            </select>
        </div>

        <div>
            <label for="filter-department" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.department') }}
            </label>
            <select
                id="filter-department"
                class="app-input mt-1"
                :value="filters.departmentId"
                @change="onSelect('departmentId', $event)"
            >
                <option value="">{{ $t('tickets.filters.all') }}</option>
                <option v-for="department in departments" :key="department.id" :value="String(department.id)">
                    {{ department.name }}
                </option>
            </select>
        </div>

        <div>
            <label for="filter-assignee" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.assignee') }}
            </label>
            <select
                id="filter-assignee"
                class="app-input mt-1"
                :value="filters.assignee"
                @change="onSelect('assignee', $event)"
            >
                <option value="">{{ $t('tickets.filters.all') }}</option>
                <option value="mine">{{ $t('tickets.filters.mine') }}</option>
                <option value="unassigned">{{ $t('tickets.filters.unassigned') }}</option>
                <option v-for="assignee in assignees" :key="assignee.id" :value="String(assignee.id)">
                    {{ assignee.name }}
                </option>
            </select>
        </div>

        <div class="sm:col-span-2">
            <label for="filter-tags" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('tickets.filters.tags') }}
            </label>
            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                <span
                    v-for="tag in filters.tags"
                    :key="tag"
                    class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-950 dark:text-blue-300"
                >
                    {{ tag }}
                    <button
                        type="button"
                        :aria-label="$t('tickets.filters.removeTag', { tag })"
                        class="rounded-full hover:text-blue-900"
                        @click="removeTag(tag)"
                    >
                        <iconify-icon icon="tabler:x" class="h-3 w-3" aria-hidden="true"></iconify-icon>
                    </button>
                </span>
                <input
                    id="filter-tags"
                    v-model="tagDraft"
                    type="text"
                    class="app-input min-w-32 flex-1"
                    :placeholder="$t('tickets.filters.tagsPlaceholder')"
                    @keydown.enter.prevent="addTag"
                    @keydown.,.prevent="addTag"
                    @blur="addTag"
                />
            </div>
        </div>

        <div class="flex items-end justify-end sm:col-span-2 lg:col-span-4">
            <button
                v-if="hasActiveFilters(filters)"
                type="button"
                data-test="filters-reset"
                class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                @click="emit('reset')"
            >
                <iconify-icon icon="tabler:filter-off" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                {{ $t('tickets.filters.clear') }}
            </button>
        </div>
    </form>
</template>
