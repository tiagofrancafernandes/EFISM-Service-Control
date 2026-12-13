<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { FieldServiceOrder } from '../../types/api';
import { formatDateTime } from '../../utils/format';
import OrderStatusBadge from './OrderStatusBadge.vue';

interface Props {
    order: FieldServiceOrder;
}

defineProps<Props>();

const { locale } = useI18n();
</script>

<template>
    <NuxtLink
        :to="`/technician/orders/${order.id}`"
        data-test="order-card"
        class="app-card block min-h-16 space-y-2 p-4 active:bg-slate-50 dark:active:bg-slate-800"
    >
        <div class="flex items-center justify-between gap-2">
            <span class="font-mono text-xs font-semibold text-slate-500">{{ order.code }}</span>
            <OrderStatusBadge :status="order.status" />
        </div>
        <p class="text-base font-semibold break-words text-slate-900 dark:text-slate-100">{{ order.title }}</p>
        <p v-if="order.customer" class="flex items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300">
            <iconify-icon icon="tabler:building-store" class="h-4 w-4 shrink-0" aria-hidden="true"></iconify-icon>
            <span class="truncate">{{ order.customer.name }}</span>
        </p>
        <p v-if="order.address" class="flex items-start gap-1.5 text-sm text-slate-600 dark:text-slate-300">
            <iconify-icon icon="tabler:map-pin" class="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true"></iconify-icon>
            <span class="break-words">{{ order.address }}</span>
        </p>
        <p class="flex items-center gap-1.5 text-sm font-medium text-slate-700 dark:text-slate-200">
            <iconify-icon icon="tabler:calendar-time" class="h-4 w-4 shrink-0" aria-hidden="true"></iconify-icon>
            <span v-if="order.scheduled_for" data-test="order-schedule">
                {{ formatDateTime(order.scheduled_for, locale) }}
            </span>
            <span v-else data-test="order-schedule">{{ $t('technician.list.unscheduled') }}</span>
        </p>
    </NuxtLink>
</template>
