<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { FieldServiceOrder } from '../../types/api';
import { formatDateTime } from '../../utils/format';
import OrderStatusBadge from '../technician/OrderStatusBadge.vue';

interface Props {
    orders: FieldServiceOrder[];
}

defineProps<Props>();

const { locale } = useI18n();
</script>

<template>
    <div class="app-card overflow-hidden">
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-sm">
                <caption class="sr-only">
                    {{ $t('serviceOrders.list.caption') }}
                </caption>
                <thead class="app-table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ $t('serviceOrders.list.code') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('serviceOrders.list.title') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('serviceOrders.list.status') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('serviceOrders.list.technician') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('serviceOrders.list.scheduled') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr
                        v-for="order in orders"
                        :key="order.id"
                        data-test="order-row"
                        class="hover:bg-slate-50 dark:hover:bg-slate-800/50"
                    >
                        <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">
                            <NuxtLink
                                :to="`/agent/service-orders/${order.id}`"
                                class="font-semibold text-blue-700 hover:underline dark:text-blue-300"
                            >
                                {{ order.code }}
                            </NuxtLink>
                        </td>
                        <td class="max-w-xs px-4 py-3">
                            <p class="truncate font-medium text-slate-900 dark:text-slate-100">{{ order.title }}</p>
                            <p class="truncate text-xs text-slate-500">{{ order.customer?.name }}</p>
                        </td>
                        <td class="px-4 py-3"><OrderStatusBadge :status="order.status" /></td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                            <span v-if="order.technician">{{ order.technician.name }}</span>
                            <span v-else class="text-slate-500">{{ $t('serviceOrders.list.unassigned') }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs whitespace-nowrap text-slate-600 dark:text-slate-300">
                            <span v-if="order.scheduled_for">{{ formatDateTime(order.scheduled_for, locale) }}</span>
                            <span v-else class="text-slate-500">{{ $t('serviceOrders.list.unscheduled') }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
            <li v-for="order in orders" :key="order.id" data-test="order-card" class="space-y-2 p-4">
                <div class="flex items-center justify-between gap-2">
                    <NuxtLink
                        :to="`/agent/service-orders/${order.id}`"
                        class="font-mono text-xs font-semibold text-blue-700 hover:underline dark:text-blue-300"
                    >
                        {{ order.code }}
                    </NuxtLink>
                    <OrderStatusBadge :status="order.status" />
                </div>
                <p class="font-medium break-words text-slate-900 dark:text-slate-100">{{ order.title }}</p>
                <p class="text-xs text-slate-600 dark:text-slate-300">
                    {{ order.technician?.name ?? $t('serviceOrders.list.unassigned') }} ·
                    <span v-if="order.scheduled_for">{{ formatDateTime(order.scheduled_for, locale) }}</span>
                    <span v-else>{{ $t('serviceOrders.list.unscheduled') }}</span>
                </p>
            </li>
        </ul>
    </div>
</template>
