<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { FieldServiceOrder } from '../../types/api';
import type { MappedApiError } from '../../utils/apiError';
import { formatDateTime } from '../../utils/format';
import ErrorNotice from '../ErrorNotice.vue';
import OrderStatusBadge from '../technician/OrderStatusBadge.vue';

interface Props {
    orders: FieldServiceOrder[];
    isLoading: boolean;
    error: MappedApiError | null;
}

defineProps<Props>();

const { locale } = useI18n();
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('serviceOrders.panel.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
            {{ $t('serviceOrders.panel.heading') }}
        </h2>

        <ErrorNotice :error="error" />

        <div v-if="isLoading" role="status" class="space-y-2" data-test="orders-loading">
            <span class="sr-only">{{ $t('common.loading') }}</span>
            <div class="h-10 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>
        </div>

        <p v-else-if="!error && orders.length === 0" data-test="orders-empty" class="text-sm text-slate-500">
            {{ $t('serviceOrders.panel.empty') }}
        </p>

        <ul v-else class="space-y-2">
            <li v-for="order in orders" :key="order.id" data-test="ticket-order">
                <NuxtLink
                    :to="`/agent/service-orders/${order.id}`"
                    class="block rounded-lg border border-slate-200 p-3 hover:border-blue-300 dark:border-slate-700 dark:hover:border-blue-700"
                >
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs font-semibold text-slate-600 dark:text-slate-300">
                            {{ order.code }}
                        </span>
                        <OrderStatusBadge :status="order.status" />
                    </span>
                    <span class="mt-1 block text-xs text-slate-500">
                        {{ order.technician?.name ?? $t('serviceOrders.list.unassigned') }}
                        <template v-if="order.scheduled_for">
                            · {{ formatDateTime(order.scheduled_for, locale) }}
                        </template>
                    </span>
                </NuxtLink>
            </li>
        </ul>
    </section>
</template>
