<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { SlaBadge } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import PortalProgress from '../../../components/portal/PortalProgress.vue';
import TicketAttachmentsPanel from '../../../components/tickets/TicketAttachmentsPanel.vue';
import TicketPriorityBadge from '../../../components/tickets/TicketPriorityBadge.vue';
import TicketStatusBadge from '../../../components/tickets/TicketStatusBadge.vue';
import TicketTimeline from '../../../components/tickets/TicketTimeline.vue';
import TimelineComposer from '../../../components/tickets/TimelineComposer.vue';
import { usePortalApi } from '../../../composables/usePortalApi';
import { usePortalTicket } from '../../../composables/usePortalTicket';
import { useTicketAttachments } from '../../../composables/useTicketExtras';
import { useTicketTimeline } from '../../../composables/useTicketTimeline';
import { formatDateTime } from '../../../utils/format';
import { filterClientEntries } from '../../../utils/portalTimeline';

definePageMeta({ layout: 'client' });

const route = useRoute();
const { locale } = useI18n();

const ticketId = Number(route.params.id);
const api = usePortalApi();

const detail = usePortalTicket(api, ticketId);
const timeline = useTicketTimeline(api, ticketId, () => detail.load());
const attachments = useTicketAttachments(api, ticketId);

const ticket = detail.ticket;
const isInvalidId = !Number.isInteger(ticketId) || ticketId < 1;
const wasCreated = route.query.created === '1';
const uploadFailed = route.query.uploadFailed === '1';
const entries = computed(() => filterClientEntries(timeline.entries.value));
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

onMounted(async () => {
    if (isInvalidId) {
        return;
    }

    await detail.load();

    if (detail.ticket.value === null) {
        return;
    }

    await Promise.all([timeline.load(), attachments.load()]);
});
</script>

<template>
    <section class="space-y-4">
        <NuxtLink
            to="/portal"
            class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.detail.back') }}
        </NuxtLink>

        <div v-if="isInvalidId || detail.loadError.value" data-test="ticket-error" class="app-card p-8 text-center">
            <iconify-icon icon="tabler:ticket-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="mt-2 font-medium text-slate-700 dark:text-slate-200">{{ $t(errorKey) }}</p>
        </div>

        <p v-else-if="detail.isLoading.value && !ticket" role="status" class="py-8 text-center text-sm text-slate-500">
            {{ $t('common.loading') }}
        </p>

        <template v-else-if="ticket">
            <p
                v-if="wasCreated"
                role="status"
                data-test="created-notice"
                class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                {{ $t('portal.detail.created', { protocol: ticket.protocol }) }}
            </p>

            <p
                v-if="uploadFailed"
                role="alert"
                data-test="upload-failed-notice"
                class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
            >
                {{ $t('portal.detail.uploadFailed') }}
            </p>

            <header class="app-card space-y-3 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-500">{{ ticket.protocol }}</span>
                    <TicketStatusBadge :status="ticket.status" />
                    <TicketPriorityBadge :priority="ticket.priority" />
                    <SlaBadge
                        v-if="!detail.isClosed.value && ticket.status !== 'resolved'"
                        :state="ticket.sla_state"
                        :remaining-minutes="ticket.sla_remaining_minutes"
                    />
                </div>
                <h1 class="text-xl font-bold break-words text-slate-900 dark:text-slate-100">{{ ticket.title }}</h1>
                <p class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">{{ ticket.description }}</p>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('portal.detail.opened') }}</dt>
                        <dd class="font-medium">{{ formatDateTime(ticket.created_at, locale) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('portal.detail.firstResponseDue') }}</dt>
                        <dd class="font-medium" data-test="first-response-due">
                            <template v-if="ticket.first_responded_at">
                                {{
                                    $t('portal.detail.answered', {
                                        date: formatDateTime(ticket.first_responded_at, locale),
                                    })
                                }}
                            </template>
                            <template v-else>
                                {{ formatDateTime(ticket.sla_first_response_due_at, locale) || '—' }}
                            </template>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">{{ $t('portal.detail.resolutionDue') }}</dt>
                        <dd class="font-medium" data-test="resolution-due">
                            <template v-if="ticket.resolved_at">
                                {{
                                    $t('portal.detail.resolvedAt', { date: formatDateTime(ticket.resolved_at, locale) })
                                }}
                            </template>
                            <template v-else>
                                {{ formatDateTime(ticket.sla_resolution_due_at, locale) || '—' }}
                            </template>
                        </dd>
                    </div>
                </dl>
            </header>

            <PortalProgress v-if="detail.progress.value" :progress="detail.progress.value" />

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    <section class="app-card p-4" :aria-label="$t('timeline.heading')">
                        <h2 class="mb-3 text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ $t('timeline.heading') }}
                        </h2>
                        <ErrorNotice :error="timeline.loadError.value" />
                        <TicketTimeline
                            :entries="entries"
                            :is-loading="timeline.isLoading.value"
                            :has-more="timeline.hasMore.value"
                            @load-more="timeline.loadMore"
                            @download="openAttachment"
                        />
                    </section>

                    <p
                        v-if="detail.isClosed.value"
                        data-test="closed-notice"
                        class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                    >
                        {{ $t('portal.detail.closed') }}
                    </p>

                    <TimelineComposer
                        v-else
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
                    <TicketAttachmentsPanel
                        :attachments="attachments.attachments.value"
                        :can-upload="attachments.canUpload.value && !detail.isClosed.value"
                        :can-remove="attachments.canRemove.value"
                        :is-uploading="attachments.isUploading.value"
                        :error="attachments.error.value"
                        @upload="attachments.upload"
                        @download="openAttachment"
                        @remove="attachments.remove"
                    />
                </aside>
            </div>
        </template>
    </section>
</template>
