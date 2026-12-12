<script setup lang="ts">
import { onMounted } from 'vue';
import ErrorNotice from '../../components/ErrorNotice.vue';
import PaginationBar from '../../components/PaginationBar.vue';
import PortalTicketFilters from '../../components/portal/PortalTicketFilters.vue';
import PortalTicketList from '../../components/portal/PortalTicketList.vue';
import { usePortalApi } from '../../composables/usePortalApi';
import { useTicketList } from '../../composables/useTicketList';
import {
    hasActiveFilters,
    ticketStateFromRoute,
    ticketStateToRoute,
    type TicketFilters as Filters,
} from '../../utils/ticketQuery';

definePageMeta({ layout: 'client' });

const route = useRoute();
const router = useRouter();

const api = usePortalApi();
const initial = ticketStateFromRoute(route.query);

const { tickets, meta, filters, page, isLoading, hasLoaded, error, load, applyFilters, resetFilters, goToPage } =
    useTicketList(api, initial);

async function syncUrl(): Promise<void> {
    await router.replace({ query: ticketStateToRoute(filters.value, page.value) });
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

onMounted(load);
</script>

<template>
    <section class="space-y-4">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('home.client.title') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t('home.client.subtitle') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <NuxtLink
                    to="/portal/lookup"
                    data-test="lookup-link"
                    class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    <iconify-icon icon="tabler:search" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                    {{ $t('portal.list.lookup') }}
                </NuxtLink>
                <NuxtLink
                    to="/portal/tickets/new"
                    data-test="new-ticket-link"
                    class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
                >
                    <iconify-icon icon="tabler:plus" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                    {{ $t('portal.list.new') }}
                </NuxtLink>
            </div>
        </header>

        <PortalTicketFilters :filters="filters" @change="onFiltersChange" @reset="onReset" />

        <ErrorNotice :error="error" />

        <p v-if="isLoading" role="status" class="py-8 text-center text-sm text-slate-500">
            <iconify-icon
                icon="tabler:loader-2"
                class="mr-1 inline h-4 w-4 animate-spin"
                aria-hidden="true"
            ></iconify-icon>
            {{ $t('common.loading') }}
        </p>

        <div
            v-else-if="hasLoaded && !error && tickets.length === 0"
            data-test="portal-empty"
            class="app-card flex flex-col items-center gap-2 px-4 py-12 text-center"
        >
            <iconify-icon icon="tabler:ticket-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="font-medium text-slate-700 dark:text-slate-200">
                <template v-if="hasActiveFilters(filters)">{{ $t('portal.list.emptyFiltered') }}</template>
                <template v-else>{{ $t('portal.list.empty') }}</template>
            </p>
        </div>

        <PortalTicketList v-else-if="tickets.length > 0" :tickets="tickets" />

        <PaginationBar :meta="meta" @change="onPageChange" />
    </section>
</template>
