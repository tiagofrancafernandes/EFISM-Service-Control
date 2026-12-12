<script setup lang="ts">
import { SlaBadge } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import type { Ticket } from '../../types/api';
import { formatDateTime } from '../../utils/format';
import TicketStatusBadge from '../tickets/TicketStatusBadge.vue';

interface Props {
    tickets: Ticket[];
}

defineProps<Props>();

const { locale } = useI18n();

function isSlaRelevant(ticket: Ticket): boolean {
    return ticket.status !== 'resolved' && ticket.status !== 'closed';
}
</script>

<template>
    <ul class="grid gap-3" :aria-label="$t('portal.list.label')">
        <li v-for="ticket in tickets" :key="ticket.id" data-test="portal-ticket">
            <NuxtLink
                :to="`/portal/tickets/${ticket.id}`"
                class="app-card block space-y-2 p-4 transition hover:border-blue-300 hover:shadow-md focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-500">{{ ticket.protocol }}</span>
                    <TicketStatusBadge :status="ticket.status" />
                </div>
                <p class="font-semibold break-words text-slate-900 dark:text-slate-100">{{ ticket.title }}</p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                    <span class="inline-flex items-center gap-1">
                        <iconify-icon icon="tabler:calendar" class="h-3.5 w-3.5" aria-hidden="true"></iconify-icon>
                        {{ formatDateTime(ticket.created_at, locale) }}
                    </span>
                    <span class="inline-flex items-center gap-1">
                        <iconify-icon icon="tabler:history" class="h-3.5 w-3.5" aria-hidden="true"></iconify-icon>
                        {{ $t('portal.list.updated', { date: formatDateTime(ticket.updated_at, locale) }) }}
                    </span>
                    <SlaBadge
                        v-if="isSlaRelevant(ticket)"
                        :state="ticket.sla_state"
                        :remaining-minutes="ticket.sla_remaining_minutes"
                    />
                </div>
            </NuxtLink>
        </li>
    </ul>
</template>
