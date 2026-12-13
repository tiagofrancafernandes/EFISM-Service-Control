<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { SlaBadge, useAuthSession } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import StatCard from '../../components/dashboard/StatCard.vue';
import OrderStatusBadge from '../../components/technician/OrderStatusBadge.vue';
import TicketPriorityBadge from '../../components/tickets/TicketPriorityBadge.vue';
import { DASHBOARD_STATUSES, useAgentDashboard } from '../../composables/useAgentDashboard';
import { useServiceOrdersApi } from '../../composables/useServiceOrdersApi';
import { useTicketsApi } from '../../composables/useTicketsApi';
import { formatDateTime } from '../../utils/format';

definePageMeta({ layout: 'agent' });

const { locale } = useI18n();
const { user } = useAuthSession();
const ticketsApi = useTicketsApi();
const ordersApi = useServiceOrdersApi();

const canSeeOrders = computed(() => (user.value?.permissions ?? []).includes('service-orders.view-any'));

const dashboard = useAgentDashboard(
    { tickets: ticketsApi.list, orders: ordersApi.list },
    { canSeeOrders: canSeeOrders.value }
);

const { counters, atRisk, todayOrders, isSlaSampled, isLoading, hasLoaded, hasFailed } = dashboard;

onMounted(() => dashboard.load());
</script>

<template>
    <section class="space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('home.agent.title') }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $t('home.agent.subtitle') }}</p>
        </header>

        <p
            v-if="hasFailed"
            role="alert"
            data-test="dashboard-error"
            class="flex items-start gap-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
        >
            <iconify-icon icon="tabler:alert-circle" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></iconify-icon>
            <span>{{ $t('dashboard.error') }}</span>
            <button
                type="button"
                data-test="dashboard-retry"
                class="ml-auto font-semibold underline"
                @click="dashboard.load()"
            >
                {{ $t('dashboard.retry') }}
            </button>
        </p>

        <section :aria-label="$t('dashboard.tickets.heading')" class="space-y-3">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                {{ $t('dashboard.tickets.heading') }}
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <StatCard
                    v-for="status in DASHBOARD_STATUSES"
                    :key="status"
                    :label="$t(`ticket.status.${status}`)"
                    :value="counters.byStatus[status]"
                    :is-loading="isLoading && !hasLoaded"
                    :to="`/agent/tickets?status=${status}`"
                    icon="tabler:ticket"
                />
                <StatCard
                    :label="$t('dashboard.tickets.unassigned')"
                    :value="counters.unassigned"
                    :is-loading="isLoading && !hasLoaded"
                    to="/agent/tickets?assignee=unassigned"
                    icon="tabler:user-question"
                    tone="warning"
                />
                <StatCard
                    :label="$t('dashboard.tickets.mine')"
                    :value="counters.mine"
                    :is-loading="isLoading && !hasLoaded"
                    to="/agent/tickets?assignee=mine"
                    icon="tabler:user-check"
                />
            </div>
        </section>

        <section v-if="canSeeOrders" :aria-label="$t('dashboard.orders.heading')" class="space-y-3">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                {{ $t('dashboard.orders.heading') }}
            </h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <StatCard
                    :label="$t('dashboard.orders.today')"
                    :value="counters.ordersToday"
                    :is-loading="isLoading && !hasLoaded"
                    to="/agent/service-orders?status=scheduled"
                    icon="tabler:calendar-event"
                />
                <StatCard
                    :label="$t('dashboard.orders.inProgress')"
                    :value="counters.ordersInProgress"
                    :is-loading="isLoading && !hasLoaded"
                    to="/agent/service-orders?status=in_progress"
                    icon="tabler:tool"
                />
                <StatCard
                    :label="$t('dashboard.orders.toSchedule')"
                    :value="counters.ordersToSchedule"
                    :is-loading="isLoading && !hasLoaded"
                    to="/agent/service-orders?status=pending"
                    icon="tabler:calendar-question"
                    tone="warning"
                />
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="app-card min-w-0 space-y-3 p-4" :aria-label="$t('dashboard.sla.heading')">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ $t('dashboard.sla.heading') }}
                </h2>
                <p v-if="isLoading && !hasLoaded" role="status" class="text-sm text-slate-500">
                    {{ $t('common.loading') }}
                </p>
                <p v-else-if="atRisk.length === 0" data-test="sla-empty" class="text-sm text-slate-500">
                    {{ $t('dashboard.sla.empty') }}
                </p>
                <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="ticket in atRisk.slice(0, 8)" :key="ticket.id" data-test="sla-item" class="py-2">
                        <NuxtLink :to="`/agent/tickets/${ticket.id}`" class="block space-y-1 hover:underline">
                            <span class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-300">
                                    {{ ticket.protocol }}
                                </span>
                                <SlaBadge :state="ticket.sla_state" :remaining-minutes="ticket.sla_remaining_minutes" />
                            </span>
                            <span class="block truncate text-sm text-slate-800 dark:text-slate-100">
                                {{ ticket.title }}
                            </span>
                        </NuxtLink>
                        <TicketPriorityBadge :priority="ticket.priority" class="mt-1" />
                    </li>
                </ul>
                <p v-if="isSlaSampled" data-test="sla-sampled" class="text-xs text-slate-500">
                    {{ $t('dashboard.sla.sampled') }}
                </p>
            </section>

            <section
                v-if="canSeeOrders"
                class="app-card min-w-0 space-y-3 p-4"
                :aria-label="$t('dashboard.today.heading')"
            >
                <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {{ $t('dashboard.today.heading') }}
                </h2>
                <p v-if="isLoading && !hasLoaded" role="status" class="text-sm text-slate-500">
                    {{ $t('common.loading') }}
                </p>
                <p v-else-if="todayOrders.length === 0" data-test="today-empty" class="text-sm text-slate-500">
                    {{ $t('dashboard.today.empty') }}
                </p>
                <ul v-else class="divide-y divide-slate-100 dark:divide-slate-800">
                    <li v-for="order in todayOrders.slice(0, 8)" :key="order.id" data-test="today-item" class="py-2">
                        <NuxtLink :to="`/agent/service-orders/${order.id}`" class="block space-y-1 hover:underline">
                            <span class="flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold text-blue-700 dark:text-blue-300">
                                    {{ order.code }}
                                </span>
                                <OrderStatusBadge :status="order.status" />
                            </span>
                            <span class="block truncate text-sm text-slate-800 dark:text-slate-100">
                                {{ order.title }}
                            </span>
                            <span class="block text-xs text-slate-600 dark:text-slate-300">
                                {{ formatDateTime(order.scheduled_for, locale) }} ·
                                {{ order.technician?.name ?? $t('serviceOrders.list.unassigned') }}
                            </span>
                        </NuxtLink>
                    </li>
                </ul>
            </section>
        </div>
    </section>
</template>
