<script setup lang="ts">
import { onMounted } from 'vue';
import PaginationBar from '../../../components/PaginationBar.vue';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import TicketFilters from '../../../components/tickets/TicketFilters.vue';
import TicketTable from '../../../components/tickets/TicketTable.vue';
import { useDirectoryLookups } from '../../../composables/useDirectoryLookups';
import { useTicketList } from '../../../composables/useTicketList';
import { useDirectoryApi, useTicketsApi } from '../../../composables/useTicketsApi';
import {
    hasActiveFilters,
    ticketStateFromRoute,
    ticketStateToRoute,
    type TicketFilters as Filters,
} from '../../../utils/ticketQuery';

definePageMeta({ layout: 'agent' });

const route = useRoute();
const router = useRouter();

const ticketsApi = useTicketsApi();
const directoryApi = useDirectoryApi();
const initial = ticketStateFromRoute(route.query);

const { tickets, meta, filters, page, isLoading, hasLoaded, error, load, applyFilters, resetFilters, goToPage } =
    useTicketList(ticketsApi, initial);
const { departments, staff, load: loadLookups } = useDirectoryLookups(directoryApi);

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

onMounted(async () => {
    await Promise.all([load(), loadLookups()]);
});
</script>

<template>
    <section class="space-y-4">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('tickets.list.heading') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t('tickets.list.subtitle') }}</p>
        </header>

        <TicketFilters
            :filters="filters"
            :departments="departments"
            :assignees="staff"
            @change="onFiltersChange"
            @reset="onReset"
        />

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
            data-test="tickets-empty"
            class="app-card flex flex-col items-center gap-2 px-4 py-12 text-center"
        >
            <iconify-icon icon="tabler:ticket-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="font-medium text-slate-700 dark:text-slate-200">
                {{ hasActiveFilters(filters) ? $t('tickets.list.emptyFiltered') : $t('tickets.list.empty') }}
            </p>
        </div>

        <TicketTable v-else-if="tickets.length > 0" :tickets="tickets" />

        <PaginationBar :meta="meta" @change="onPageChange" />
    </section>
</template>
