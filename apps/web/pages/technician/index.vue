<script setup lang="ts">
import { onMounted } from 'vue';
import ErrorNotice from '../../components/ErrorNotice.vue';
import OrderCard from '../../components/technician/OrderCard.vue';
import { useMyServiceOrders, type OrderTab } from '../../composables/useMyServiceOrders';
import { useTechnicianApi } from '../../composables/useTechnicianApi';

definePageMeta({ layout: 'technician' });

const orders = useMyServiceOrders(useTechnicianApi());

const tabs: Array<{ key: OrderTab; labelKey: string }> = [
    { key: 'inProgress', labelKey: 'technician.list.tabs.inProgress' },
    { key: 'today', labelKey: 'technician.list.tabs.today' },
    { key: 'upcoming', labelKey: 'technician.list.tabs.upcoming' },
];

onMounted(() => orders.load());
</script>

<template>
    <section class="space-y-4">
        <header class="flex items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('technician.list.title') }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t('technician.list.subtitle') }}</p>
            </div>
            <button
                type="button"
                data-test="orders-refresh"
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300"
                :aria-label="$t('technician.list.refresh')"
                :disabled="orders.isLoading.value"
                @click="orders.load()"
            >
                <iconify-icon
                    icon="tabler:refresh"
                    :class="['h-5 w-5', { 'animate-spin': orders.isLoading.value }]"
                    aria-hidden="true"
                ></iconify-icon>
            </button>
        </header>

        <div
            role="tablist"
            :aria-label="$t('technician.list.title')"
            class="grid grid-cols-3 gap-1 rounded-xl bg-slate-200 p-1 dark:bg-slate-800"
        >
            <button
                v-for="tab in tabs"
                :id="`tab-${tab.key}`"
                :key="tab.key"
                type="button"
                role="tab"
                :data-test="`tab-${tab.key}`"
                :aria-selected="orders.activeTab.value === tab.key"
                :class="[
                    'min-h-12 rounded-lg px-2 text-sm font-semibold',
                    {
                        'bg-white text-blue-700 shadow-sm dark:bg-slate-900 dark:text-blue-300':
                            orders.activeTab.value === tab.key,
                        'text-slate-600 dark:text-slate-300': orders.activeTab.value !== tab.key,
                    },
                ]"
                @click="orders.selectTab(tab.key)"
            >
                {{ $t(tab.labelKey) }}
                <span data-test="tab-count" class="ml-1 text-xs opacity-80">{{ orders.counts.value[tab.key] }}</span>
            </button>
        </div>

        <ErrorNotice :error="orders.loadError.value" />

        <p
            v-if="orders.isLoading.value && orders.orders.value.length === 0"
            role="status"
            class="py-8 text-center text-sm text-slate-500"
        >
            {{ $t('common.loading') }}
        </p>

        <div
            v-else-if="orders.visibleOrders.value.length === 0 && !orders.loadError.value"
            data-test="orders-empty"
            class="app-card p-8 text-center"
        >
            <iconify-icon
                icon="tabler:clipboard-check"
                class="h-10 w-10 text-slate-300"
                aria-hidden="true"
            ></iconify-icon>
            <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                {{ $t(`technician.list.empty.${orders.activeTab.value}`) }}
            </p>
        </div>

        <ul role="tabpanel" class="space-y-3">
            <li v-for="order in orders.visibleOrders.value" :key="order.id">
                <OrderCard :order="order" />
            </li>
        </ul>
    </section>
</template>
