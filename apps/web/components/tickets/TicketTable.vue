<script setup lang="ts">
import { SlaBadge } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import type { Ticket } from '../../types/api';
import { formatDateTime } from '../../utils/format';
import TicketPriorityBadge from './TicketPriorityBadge.vue';
import TicketStatusBadge from './TicketStatusBadge.vue';

interface Props {
    tickets: Ticket[];
}

defineProps<Props>();

const { locale } = useI18n();
</script>

<template>
    <div class="app-card overflow-hidden">
        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-sm">
                <caption class="sr-only">
                    {{ $t('tickets.list.caption') }}
                </caption>
                <thead class="app-table-head">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.protocol') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.title') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.status') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.priority') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.assignee') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.sla') }}</th>
                        <th scope="col" class="px-4 py-3">{{ $t('tickets.list.created') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr
                        v-for="ticket in tickets"
                        :key="ticket.id"
                        data-test="ticket-row"
                        class="hover:bg-slate-50 dark:hover:bg-slate-800/50"
                    >
                        <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">
                            <NuxtLink
                                :to="`/agent/tickets/${ticket.id}`"
                                class="font-semibold text-blue-700 hover:underline dark:text-blue-300"
                            >
                                {{ ticket.protocol }}
                            </NuxtLink>
                        </td>
                        <td class="max-w-xs px-4 py-3">
                            <p class="truncate font-medium text-slate-900 dark:text-slate-100">{{ ticket.title }}</p>
                            <p class="truncate text-xs text-slate-500">
                                {{ ticket.customer?.name }}
                                <span v-if="ticket.department">· {{ ticket.department.name }}</span>
                            </p>
                        </td>
                        <td class="px-4 py-3"><TicketStatusBadge :status="ticket.status" /></td>
                        <td class="px-4 py-3"><TicketPriorityBadge :priority="ticket.priority" /></td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                            <span v-if="ticket.assignee">{{ ticket.assignee.name }}</span>
                            <span v-else class="text-slate-400">{{ $t('tickets.list.unassigned') }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <SlaBadge :state="ticket.sla_state" :remaining-minutes="ticket.sla_remaining_minutes" />
                        </td>
                        <td class="px-4 py-3 text-xs whitespace-nowrap text-slate-500">
                            {{ formatDateTime(ticket.created_at, locale) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ul class="divide-y divide-slate-100 md:hidden dark:divide-slate-800">
            <li v-for="ticket in tickets" :key="ticket.id" data-test="ticket-card" class="space-y-2 p-4">
                <div class="flex items-center justify-between gap-2">
                    <NuxtLink
                        :to="`/agent/tickets/${ticket.id}`"
                        class="font-mono text-xs font-semibold text-blue-700 hover:underline dark:text-blue-300"
                    >
                        {{ ticket.protocol }}
                    </NuxtLink>
                    <TicketStatusBadge :status="ticket.status" />
                </div>
                <p class="font-medium text-slate-900 dark:text-slate-100">{{ ticket.title }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <TicketPriorityBadge :priority="ticket.priority" />
                    <SlaBadge :state="ticket.sla_state" :remaining-minutes="ticket.sla_remaining_minutes" />
                </div>
                <p class="text-xs text-slate-500">
                    {{ ticket.assignee?.name ?? $t('tickets.list.unassigned') }} ·
                    {{ formatDateTime(ticket.created_at, locale) }}
                </p>
            </li>
        </ul>
    </div>
</template>
