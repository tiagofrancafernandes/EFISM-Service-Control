<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { SlaBadge, useAuthSession } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import ServiceRecordsPanel from '../../../components/tickets/ServiceRecordsPanel.vue';
import TicketActionsPanel from '../../../components/tickets/TicketActionsPanel.vue';
import TicketAttachmentsPanel from '../../../components/tickets/TicketAttachmentsPanel.vue';
import TicketPriorityBadge from '../../../components/tickets/TicketPriorityBadge.vue';
import TicketStatusBadge from '../../../components/tickets/TicketStatusBadge.vue';
import TicketTagsEditor from '../../../components/tickets/TicketTagsEditor.vue';
import TicketServiceOrdersPanel from '../../../components/tickets/TicketServiceOrdersPanel.vue';
import TicketTimeline from '../../../components/tickets/TicketTimeline.vue';
import TimelineComposer from '../../../components/tickets/TimelineComposer.vue';
import { useDirectoryLookups } from '../../../composables/useDirectoryLookups';
import { useTicketDetail } from '../../../composables/useTicketDetail';
import { useTicketServiceOrders } from '../../../composables/useTicketServiceOrders';
import { useServiceRecords, useTicketAttachments } from '../../../composables/useTicketExtras';
import { useTicketTimeline } from '../../../composables/useTicketTimeline';
import { useServiceOrdersApi } from '../../../composables/useServiceOrdersApi';
import { useDirectoryApi, useTicketsApi } from '../../../composables/useTicketsApi';
import { formatDateTime } from '../../../utils/format';

definePageMeta({ layout: 'agent' });

const route = useRoute();
const { locale } = useI18n();
const { user } = useAuthSession();

const ticketId = Number(route.params.id);
const api = useTicketsApi();

const detail = useTicketDetail(api, ticketId);
const timeline = useTicketTimeline(api, ticketId, () => detail.load());
const attachments = useTicketAttachments(api, ticketId);
const records = useServiceRecords(api, ticketId, () => detail.load());
const lookups = useDirectoryLookups(useDirectoryApi());
const serviceOrders = useTicketServiceOrders(useServiceOrdersApi(), ticketId);

const ticket = detail.ticket;
const isInvalidId = !Number.isInteger(ticketId) || ticketId < 1;
const currentUserId = computed(() => user.value?.id ?? null);
const errorKey = computed(() => {
    if (isInvalidId) {
        return 'errors.notFound';
    }

    return detail.loadError.value?.messageKey ?? 'errors.unknown';
});

async function openAttachment(id: number): Promise<void> {
    const url = await attachments.resolveUrl(id);

    if (url !== null) {
        window.open(url, '_blank', 'noopener');
    }
}

async function onConvert(justification: string | undefined): Promise<void> {
    const converted = await detail.convertToServiceOrder(justification);

    if (converted) {
        await Promise.all([timeline.load(), serviceOrders.load()]);
    }
}

async function onAction(action: () => Promise<boolean>): Promise<void> {
    const done = await action();

    if (done) {
        await timeline.load();
    }
}

onMounted(async () => {
    if (isInvalidId) {
        return;
    }

    await detail.load();

    if (detail.ticket.value === null) {
        return;
    }

    await Promise.all([timeline.load(), attachments.load(), records.load(), lookups.load(), serviceOrders.load()]);
});
</script>

<template>
    <section class="space-y-4">
        <NuxtLink
            to="/agent/tickets"
            class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('tickets.detail.back') }}
        </NuxtLink>

        <div v-if="isInvalidId || detail.loadError.value" data-test="ticket-error" class="app-card p-8 text-center">
            <iconify-icon icon="tabler:ticket-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="mt-2 font-medium text-slate-700 dark:text-slate-200">
                {{ $t(errorKey) }}
            </p>
        </div>

        <p v-else-if="detail.isLoading.value && !ticket" role="status" class="py-8 text-center text-sm text-slate-500">
            {{ $t('common.loading') }}
        </p>

        <template v-else-if="ticket">
            <header class="app-card space-y-3 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-500">{{ ticket.protocol }}</span>
                    <TicketStatusBadge :status="ticket.status" />
                    <TicketPriorityBadge :priority="ticket.priority" />
                    <SlaBadge :state="ticket.sla_state" :remaining-minutes="ticket.sla_remaining_minutes" />
                </div>
                <h1 class="text-xl font-bold break-words text-slate-900 dark:text-slate-100">{{ ticket.title }}</h1>
                <p class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">{{ ticket.description }}</p>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('tickets.detail.customer') }}</dt>
                        <dd class="font-medium">{{ ticket.customer?.name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('tickets.detail.requester') }}</dt>
                        <dd class="font-medium">{{ ticket.requester?.name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('tickets.detail.department') }}</dt>
                        <dd class="font-medium">{{ ticket.department?.name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('tickets.detail.created') }}</dt>
                        <dd class="font-medium">{{ formatDateTime(ticket.created_at, locale) }}</dd>
                    </div>
                </dl>
            </header>

            <p
                v-if="detail.createdServiceOrderId.value !== null"
                role="status"
                data-test="converted-notice"
                class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                {{ $t('actions.converted', { id: detail.createdServiceOrderId.value }) }}
                <NuxtLink
                    :to="`/agent/service-orders/${detail.createdServiceOrderId.value}`"
                    class="ml-1 font-semibold underline"
                >
                    {{ $t('actions.viewOrder') }}
                </NuxtLink>
            </p>

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    <section class="app-card p-4" :aria-label="$t('timeline.heading')">
                        <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ $t('timeline.heading') }}
                        </h2>
                        <ErrorNotice :error="timeline.loadError.value" />
                        <TicketTimeline
                            :entries="timeline.entries.value"
                            :is-loading="timeline.isLoading.value"
                            :has-more="timeline.hasMore.value"
                            @load-more="timeline.loadMore"
                            @download="openAttachment"
                        />
                    </section>

                    <TimelineComposer
                        :modes="timeline.availableModes.value"
                        :mode="timeline.mode.value"
                        :content="timeline.content.value"
                        :files="timeline.files.value"
                        :content-error="timeline.contentError.value"
                        :error="timeline.sendError.value"
                        :is-sending="timeline.isSending.value"
                        @update:mode="timeline.setMode"
                        @update:content="timeline.content.value = $event"
                        @add-files="timeline.addFiles"
                        @remove-file="timeline.removeFile"
                        @send="timeline.send"
                    />
                </div>

                <aside class="space-y-4">
                    <TicketActionsPanel
                        :ticket="ticket"
                        :capabilities="detail.capabilities.value"
                        :staff="lookups.staff.value"
                        :current-user-id="currentUserId"
                        :is-busy="detail.isBusy.value"
                        :error="detail.actionError.value"
                        @change-status="onAction(() => detail.changeStatus($event))"
                        @assign="onAction(() => detail.assign($event))"
                        @convert="onConvert"
                    />
                    <TicketServiceOrdersPanel
                        v-if="serviceOrders.canView.value"
                        :orders="serviceOrders.orders.value"
                        :is-loading="serviceOrders.isLoading.value"
                        :error="serviceOrders.error.value"
                    />
                    <TicketTagsEditor
                        :tags="ticket.tags ?? []"
                        :can-edit="detail.capabilities.value.canEditTags"
                        :is-busy="detail.isBusy.value"
                        @update="detail.setTags"
                    />
                    <TicketAttachmentsPanel
                        :attachments="attachments.attachments.value"
                        :can-upload="attachments.canUpload.value"
                        :can-remove="attachments.canRemove.value"
                        :is-uploading="attachments.isUploading.value"
                        :error="attachments.error.value"
                        @upload="attachments.upload"
                        @download="openAttachment"
                        @remove="attachments.remove"
                    />
                    <ServiceRecordsPanel
                        v-if="records.canView.value"
                        v-model:form="records.form.value"
                        :records="records.records.value"
                        :total-minutes="records.totalMinutes.value"
                        :errors="records.errors.value"
                        :can-create="records.canCreate.value"
                        :is-saving="records.isSaving.value"
                        :error="records.error.value"
                        @save="records.save"
                    />
                </aside>
            </div>
        </template>
    </section>
</template>
