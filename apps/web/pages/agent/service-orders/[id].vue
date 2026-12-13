<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import ServiceOrderActionsPanel from '../../../components/serviceOrders/ServiceOrderActionsPanel.vue';
import ServiceOrderPhotos from '../../../components/serviceOrders/ServiceOrderPhotos.vue';
import OrderStatusBadge from '../../../components/technician/OrderStatusBadge.vue';
import { useServiceOrderManagement, type ScheduleForm } from '../../../composables/useServiceOrderManagement';
import { useServiceOrdersApi } from '../../../composables/useServiceOrdersApi';
import { useTechnicianLookup } from '../../../composables/useTechnicianLookup';
import { useDirectoryApi } from '../../../composables/useTicketsApi';
import { formatDateTime } from '../../../utils/format';

definePageMeta({ layout: 'agent' });

const route = useRoute();
const { locale } = useI18n();

const orderId = Number(route.params.id);
const isInvalidId = !Number.isInteger(orderId) || orderId < 1;

const management = useServiceOrderManagement(useServiceOrdersApi(), orderId);
const lookup = useTechnicianLookup(useDirectoryApi());

const order = management.order;
const actionsPanel = ref<InstanceType<typeof ServiceOrderActionsPanel> | null>(null);
const errorKey = computed(() => {
    if (isInvalidId) {
        return 'errors.notFound';
    }

    return management.loadError.value?.messageKey ?? 'errors.unknown';
});

async function onSchedule(form: ScheduleForm): Promise<void> {
    if (await management.schedule(form)) {
        actionsPanel.value?.closeAll();
    }
}

async function onCancel(reason: string): Promise<void> {
    if (await management.cancel(reason)) {
        actionsPanel.value?.closeAll();
    }
}

async function openPhoto(photoId: number): Promise<void> {
    const url = await management.resolvePhotoUrl(photoId);

    if (url !== null) {
        window.open(url, '_blank', 'noopener');
    }
}

onMounted(async () => {
    if (isInvalidId) {
        return;
    }

    await management.load();

    if (management.order.value === null) {
        return;
    }

    await Promise.all([management.loadPhotos(), lookup.load()]);
});
</script>

<template>
    <section class="space-y-4">
        <NuxtLink
            to="/agent/service-orders"
            class="inline-flex items-center gap-1 text-sm text-slate-600 hover:text-slate-900 dark:text-slate-300 dark:hover:text-slate-100"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('serviceOrders.detail.back') }}
        </NuxtLink>

        <div v-if="isInvalidId || management.loadError.value" data-test="order-error" class="app-card p-8 text-center">
            <iconify-icon icon="tabler:tool-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="mt-2 font-medium text-slate-700 dark:text-slate-200">{{ $t(errorKey) }}</p>
        </div>

        <div v-else-if="management.isLoading.value && !order" role="status" class="space-y-3">
            <span class="sr-only">{{ $t('common.loading') }}</span>
            <div class="h-32 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800"></div>
            <div class="h-48 animate-pulse rounded-xl bg-slate-200 dark:bg-slate-800"></div>
        </div>

        <template v-else-if="order">
            <header class="app-card space-y-3 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-600 dark:text-slate-300">
                        {{ order.code }}
                    </span>
                    <OrderStatusBadge :status="order.status" />
                    <NuxtLink
                        v-if="order.ticket"
                        :to="`/agent/tickets/${order.ticket.id}`"
                        data-test="ticket-link"
                        class="inline-flex items-center gap-1 text-xs font-medium text-blue-700 hover:underline dark:text-blue-300"
                    >
                        <iconify-icon icon="tabler:ticket" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        {{ order.ticket.protocol }}
                    </NuxtLink>
                </div>
                <h1 class="text-xl font-bold break-words text-slate-900 dark:text-slate-100">{{ order.title }}</h1>
                <p v-if="order.description" class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">
                    {{ order.description }}
                </p>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.customer') }}
                        </dt>
                        <dd class="font-medium">{{ order.customer?.name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.technician') }}
                        </dt>
                        <dd class="font-medium" data-test="technician">
                            {{ order.technician?.name ?? $t('serviceOrders.list.unassigned') }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.scheduled') }}
                        </dt>
                        <dd class="font-medium" data-test="scheduled">
                            {{
                                order.scheduled_for
                                    ? formatDateTime(order.scheduled_for, locale)
                                    : $t('serviceOrders.list.unscheduled')
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.department') }}
                        </dt>
                        <dd class="font-medium">{{ order.department?.name ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.address') }}
                        </dt>
                        <dd class="font-medium">{{ order.address ?? '—' }}</dd>
                    </div>
                    <div v-if="order.started_at">
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.started') }}
                        </dt>
                        <dd class="font-medium">{{ formatDateTime(order.started_at, locale) }}</dd>
                    </div>
                    <div v-if="order.completed_at">
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.completed') }}
                        </dt>
                        <dd class="font-medium">{{ formatDateTime(order.completed_at, locale) }}</dd>
                    </div>
                    <div v-if="order.cancelled_at">
                        <dt class="text-xs text-slate-600 dark:text-slate-400">
                            {{ $t('serviceOrders.detail.cancelled') }}
                        </dt>
                        <dd class="font-medium">{{ formatDateTime(order.cancelled_at, locale) }}</dd>
                    </div>
                </dl>
                <p
                    v-if="order.cancellation_reason"
                    data-test="cancellation-reason"
                    class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-300"
                >
                    <span class="font-semibold">{{ $t('serviceOrders.detail.cancellationReason') }}:</span>
                    {{ order.cancellation_reason }}
                </p>
                <p
                    v-if="order.conversion_justification"
                    class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                    <span class="font-semibold">{{ $t('serviceOrders.detail.justification') }}:</span>
                    {{ order.conversion_justification }}
                </p>
            </header>

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    <section
                        v-if="order.technical_report"
                        class="app-card space-y-2 p-4"
                        :aria-label="$t('serviceOrders.detail.report')"
                    >
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ $t('serviceOrders.detail.report') }}
                        </h2>
                        <p data-test="report" class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">
                            {{ order.technical_report }}
                        </p>
                    </section>

                    <section
                        v-if="order.checklist && order.checklist.length > 0"
                        class="app-card space-y-2 p-4"
                        :aria-label="$t('serviceOrders.detail.checklist')"
                    >
                        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ $t('serviceOrders.detail.checklist') }}
                        </h2>
                        <ul class="space-y-1.5">
                            <li
                                v-for="(item, index) in order.checklist"
                                :key="item.id ?? index"
                                data-test="checklist-item"
                                class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300"
                            >
                                <iconify-icon
                                    :icon="item.checked ? 'tabler:square-check' : 'tabler:square'"
                                    :class="[
                                        'mt-0.5 h-5 w-5 shrink-0',
                                        {
                                            'text-emerald-600': item.checked,
                                            'text-slate-400': !item.checked,
                                        },
                                    ]"
                                    aria-hidden="true"
                                ></iconify-icon>
                                <span>
                                    {{ item.label }}
                                    <span class="sr-only">
                                        {{
                                            item.checked
                                                ? $t('serviceOrders.detail.done')
                                                : $t('serviceOrders.detail.notDone')
                                        }}
                                    </span>
                                    <span v-if="item.required" class="text-xs text-slate-500">
                                        ({{ $t('serviceOrders.detail.required') }})
                                    </span>
                                </span>
                            </li>
                        </ul>
                    </section>

                    <section
                        v-if="order.has_signature"
                        data-test="signature"
                        class="app-card flex items-center gap-2 p-4 text-sm text-slate-700 dark:text-slate-300"
                    >
                        <iconify-icon
                            icon="tabler:signature"
                            class="h-5 w-5 text-emerald-600"
                            aria-hidden="true"
                        ></iconify-icon>
                        <span>
                            {{
                                order.client_signed_at
                                    ? $t('serviceOrders.detail.signedBy', {
                                          name: order.client_signer_name ?? '—',
                                          date: formatDateTime(order.client_signed_at, locale),
                                      })
                                    : $t('serviceOrders.detail.signedByName', { name: order.client_signer_name ?? '—' })
                            }}
                        </span>
                    </section>

                    <p
                        v-if="!order.technical_report && !order.checklist?.length && !order.has_signature"
                        data-test="no-execution"
                        class="app-card p-4 text-sm text-slate-500"
                    >
                        {{ $t('serviceOrders.detail.noExecution') }}
                    </p>
                </div>

                <aside class="space-y-4">
                    <ServiceOrderActionsPanel
                        ref="actionsPanel"
                        :capabilities="management.capabilities.value"
                        :technicians="lookup.technicians.value"
                        :current-technician-id="order.technician_id"
                        :current-technician-name="order.technician?.name ?? null"
                        :current-scheduled-for="order.scheduled_for"
                        :is-busy="management.isBusy.value"
                        :is-pdf-busy="management.isPdfBusy.value"
                        :error="management.actionError.value"
                        :field-errors="management.fieldErrors.value"
                        @schedule="onSchedule"
                        @cancel="onCancel"
                        @download="management.downloadPdf"
                        @dismiss="management.clearErrors"
                    />
                    <ServiceOrderPhotos
                        v-if="management.capabilities.value.canViewPhotos"
                        :photos="management.photos.value"
                        @open="openPhoto"
                    />
                </aside>
            </div>
        </template>
    </section>
</template>
