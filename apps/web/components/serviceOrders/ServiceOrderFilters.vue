<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { SERVICE_ORDER_STATUSES, type TenantUser } from '../../types/api';
import { hasActiveServiceOrderFilters, type ServiceOrderFilters } from '../../utils/serviceOrderQuery';

interface Props {
    filters: ServiceOrderFilters;
    technicians?: TenantUser[];
}

const props = withDefaults(defineProps<Props>(), {
    technicians: () => [],
});

const emit = defineEmits<{
    (e: 'change', patch: Partial<ServiceOrderFilters>): void;
    (e: 'reset'): void;
}>();

const SEARCH_DEBOUNCE_MS = 350;

const searchDraft = ref(props.filters.search);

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

function onSelect(field: 'status' | 'technicianId', event: Event): void {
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
        :aria-label="$t('serviceOrders.filters.label')"
        @submit.prevent
    >
        <div class="sm:col-span-2">
            <label for="so-filter-search" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('serviceOrders.filters.search') }}
            </label>
            <div class="relative mt-1">
                <iconify-icon
                    icon="tabler:search"
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    aria-hidden="true"
                ></iconify-icon>
                <input
                    id="so-filter-search"
                    v-model="searchDraft"
                    type="search"
                    class="app-input pl-9"
                    :placeholder="$t('serviceOrders.filters.searchPlaceholder')"
                    @input="onSearchInput"
                />
            </div>
        </div>

        <div>
            <label for="so-filter-status" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('serviceOrders.filters.status') }}
            </label>
            <select
                id="so-filter-status"
                class="app-input mt-1"
                :value="filters.status"
                @change="onSelect('status', $event)"
            >
                <option value="">{{ $t('serviceOrders.filters.all') }}</option>
                <option v-for="status in SERVICE_ORDER_STATUSES" :key="status" :value="status">
                    {{ $t(`technician.status.${status}`) }}
                </option>
            </select>
        </div>

        <div v-if="technicians.length > 0">
            <label for="so-filter-technician" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('serviceOrders.filters.technician') }}
            </label>
            <select
                id="so-filter-technician"
                class="app-input mt-1"
                :value="filters.technicianId"
                @change="onSelect('technicianId', $event)"
            >
                <option value="">{{ $t('serviceOrders.filters.all') }}</option>
                <option v-for="technician in technicians" :key="technician.id" :value="String(technician.id)">
                    {{ technician.name }}
                </option>
            </select>
        </div>

        <div class="flex items-end justify-end sm:col-span-2 lg:col-span-4">
            <button
                v-if="hasActiveServiceOrderFilters(filters)"
                type="button"
                data-test="filters-reset"
                class="inline-flex items-center gap-1 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                @click="emit('reset')"
            >
                <iconify-icon icon="tabler:filter-off" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                {{ $t('serviceOrders.filters.clear') }}
            </button>
        </div>
    </form>
</template>
