<script setup lang="ts">
import { onMounted } from 'vue';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import PaginationBar from '../../../components/PaginationBar.vue';
import ServiceOrderFilters from '../../../components/serviceOrders/ServiceOrderFilters.vue';
import ServiceOrderTable from '../../../components/serviceOrders/ServiceOrderTable.vue';
import { useServiceOrderList } from '../../../composables/useServiceOrderList';
import { useServiceOrdersApi } from '../../../composables/useServiceOrdersApi';
import { useTechnicianLookup } from '../../../composables/useTechnicianLookup';
import { useDirectoryApi } from '../../../composables/useTicketsApi';
import {
    hasActiveServiceOrderFilters,
    serviceOrderStateFromRoute,
    serviceOrderStateToRoute,
    type ServiceOrderFilters as Filters,
} from '../../../utils/serviceOrderQuery';

definePageMeta({ layout: 'agent' });

const route = useRoute();
const router = useRouter();

const initial = serviceOrderStateFromRoute(route.query);
const { orders, meta, filters, page, isLoading, hasLoaded, error, load, applyFilters, resetFilters, goToPage } =
    useServiceOrderList(useServiceOrdersApi(), initial);
const lookup = useTechnicianLookup(useDirectoryApi());

async function syncUrl(): Promise<void> {
    await router.replace({ query: serviceOrderStateToRoute(filters.value, page.value) });
}

async function onFiltersChange(patch: Partial<Filters>): Promise<void> {
    await applyFilters(patch);
    await syncUrl();
}

async function onReset(): Promise<void> {
    await resetFilters();
    await syncUrl();
}

async function onPageChange(target: number): Promise<void> {
    await goToPage(target);
    await syncUrl();
}

onMounted(async () => {
    await Promise.all([load(), lookup.load()]);
});
</script>

<template>
    <section class="space-y-4">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">
                {{ $t('serviceOrders.list.heading') }}
            </h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $t('serviceOrders.list.subtitle') }}</p>
        </header>

        <ServiceOrderFilters
            :filters="filters"
            :technicians="lookup.technicians.value"
            @change="onFiltersChange"
            @reset="onReset"
        />

        <ErrorNotice :error="error" />

        <div
            v-if="isLoading && !hasLoaded"
            role="status"
            class="app-card divide-y divide-slate-100 dark:divide-slate-800"
        >
            <span class="sr-only">{{ $t('common.loading') }}</span>
            <div v-for="row in 5" :key="row" class="flex items-center gap-4 p-4" data-test="orders-skeleton">
                <div class="h-4 w-20 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></div>
                <div class="h-4 flex-1 animate-pulse rounded bg-slate-200 dark:bg-slate-700"></div>
                <div class="h-5 w-16 animate-pulse rounded-full bg-slate-200 dark:bg-slate-700"></div>
            </div>
        </div>

        <div
            v-else-if="hasLoaded && !error && orders.length === 0"
            data-test="orders-empty"
            class="app-card flex flex-col items-center gap-2 px-4 py-12 text-center"
        >
            <iconify-icon icon="tabler:tool-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="font-medium text-slate-700 dark:text-slate-200">
                {{
                    hasActiveServiceOrderFilters(filters)
                        ? $t('serviceOrders.list.emptyFiltered')
                        : $t('serviceOrders.list.empty')
                }}
            </p>
            <p v-if="!hasActiveServiceOrderFilters(filters)" class="text-sm text-slate-500">
                {{ $t('serviceOrders.list.emptyHint') }}
            </p>
        </div>

        <ServiceOrderTable v-else-if="orders.length > 0" :orders="orders" :class="{ 'opacity-60': isLoading }" />

        <PaginationBar :meta="meta" @change="onPageChange" />
    </section>
</template>
