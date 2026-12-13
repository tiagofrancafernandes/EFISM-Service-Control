<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppModal from '../../../components/AppModal.vue';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import ChecklistEditor from '../../../components/technician/ChecklistEditor.vue';
import OrderStatusBadge from '../../../components/technician/OrderStatusBadge.vue';
import PhotoSection from '../../../components/technician/PhotoSection.vue';
import SignaturePad from '../../../components/technician/SignaturePad.vue';
import { useServiceOrderExecution } from '../../../composables/useServiceOrderExecution';
import { useTechnicianApi } from '../../../composables/useTechnicianApi';
import { mapsUrl } from '../../../utils/fieldOrders';
import { formatDateTime } from '../../../utils/format';

definePageMeta({ layout: 'technician' });

const route = useRoute();
const { locale, t, te } = useI18n();

const orderId = Number(route.params.id);
const isInvalidId = !Number.isInteger(orderId) || orderId < 1;
const execution = useServiceOrderExecution(useTechnicianApi(), orderId);

const order = execution.order;
const signatureDataUrl = ref<string | null>(null);
const isConfirming = ref(false);
const justCompleted = ref(false);
const supportsShare = typeof navigator !== 'undefined' && typeof navigator.canShare === 'function';

const loadErrorKey = computed(() => {
    if (isInvalidId) {
        return 'errors.notFound';
    }

    return execution.loadError.value?.messageKey ?? 'errors.unknown';
});
const mapLink = computed(() => mapsUrl(order.value?.address ?? null));
const draftMessageKey = computed(() => {
    const status = execution.draft.status.value;

    if (status === 'idle') {
        return null;
    }

    return `technician.report.draft.${status}`;
});

function translateError(message: string | undefined): string | null {
    if (message === undefined) {
        return null;
    }

    return te(message) ? t(message) : message;
}

const reportError = computed(() => translateError(execution.fieldErrors.value.technical_report));
const checklistError = computed(() => translateError(execution.checklistError.value ?? undefined));
const signatureError = computed(() => translateError(execution.fieldErrors.value.signature));
const signerError = computed(() => translateError(execution.fieldErrors.value.signer_name));

function onReportInput(event: Event): void {
    execution.setTechnicalReport((event.target as HTMLTextAreaElement).value);
}

function onSignatureChange(dataUrl: string | null): void {
    signatureDataUrl.value = dataUrl;
}

async function onStart(): Promise<void> {
    await execution.start();
}

async function onAddPhotos(kind: 'before' | 'after', files: File[]): Promise<void> {
    await execution.photos.add(kind, files);
}

async function onViewPhoto(photoId: number): Promise<void> {
    const url = await execution.photos.resolveUrl(photoId);

    if (url !== null) {
        window.open(url, '_blank', 'noopener');
    }
}

function askToComplete(): void {
    isConfirming.value = true;
}

async function onComplete(): Promise<void> {
    isConfirming.value = false;

    const result = await execution.complete(signatureDataUrl.value);

    if (result !== 'completed') {
        return;
    }

    justCompleted.value = true;
    signatureDataUrl.value = null;

    window.scrollTo?.({ top: 0 });
}

function flushDraft(): void {
    void execution.draft.flush();
}

function onVisibilityChange(): void {
    if (document.visibilityState === 'hidden') {
        flushDraft();
    }
}

onMounted(async () => {
    document.addEventListener('visibilitychange', onVisibilityChange);

    if (!isInvalidId) {
        await execution.load();
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVisibilityChange);
    flushDraft();
});
</script>

<template>
    <section class="space-y-4">
        <NuxtLink
            to="/technician"
            class="inline-flex min-h-12 items-center gap-1 text-sm font-medium text-slate-600 dark:text-slate-300"
        >
            <iconify-icon icon="tabler:arrow-left" class="h-5 w-5" aria-hidden="true"></iconify-icon>
            {{ $t('technician.detail.back') }}
        </NuxtLink>

        <div v-if="isInvalidId || execution.loadError.value" data-test="order-error" class="app-card p-8 text-center">
            <iconify-icon
                icon="tabler:clipboard-off"
                class="h-10 w-10 text-slate-300"
                aria-hidden="true"
            ></iconify-icon>
            <p class="mt-2 font-medium text-slate-700 dark:text-slate-200">{{ $t(loadErrorKey) }}</p>
        </div>

        <p
            v-else-if="execution.isLoading.value && !order"
            role="status"
            class="py-8 text-center text-sm text-slate-500"
        >
            {{ $t('common.loading') }}
        </p>

        <template v-else-if="order">
            <header class="app-card space-y-3 p-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono text-xs font-semibold text-slate-500">{{ order.code }}</span>
                    <OrderStatusBadge :status="order.status" />
                </div>
                <h1 class="text-xl font-bold break-words text-slate-900 dark:text-slate-100">{{ order.title }}</h1>
                <p v-if="order.description" class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">
                    {{ order.description }}
                </p>

                <dl class="space-y-2 text-sm">
                    <div v-if="order.customer" class="flex items-start gap-2">
                        <iconify-icon
                            icon="tabler:building-store"
                            class="mt-0.5 h-5 w-5 shrink-0 text-slate-400"
                            aria-hidden="true"
                        ></iconify-icon>
                        <div>
                            <dt class="sr-only">{{ $t('technician.detail.customer') }}</dt>
                            <dd data-test="order-customer" class="font-medium">{{ order.customer.name }}</dd>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <iconify-icon
                            icon="tabler:map-pin"
                            class="mt-0.5 h-5 w-5 shrink-0 text-slate-400"
                            aria-hidden="true"
                        ></iconify-icon>
                        <div>
                            <dt class="sr-only">{{ $t('technician.detail.address') }}</dt>
                            <dd data-test="order-address" class="break-words">
                                {{ order.address || $t('technician.detail.noAddress') }}
                            </dd>
                            <a
                                v-if="mapLink"
                                :href="mapLink"
                                target="_blank"
                                rel="noopener"
                                data-test="order-map"
                                class="inline-flex min-h-12 items-center gap-1 font-medium text-blue-700 dark:text-blue-300"
                            >
                                <iconify-icon icon="tabler:route" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                                {{ $t('technician.detail.openMap') }}
                            </a>
                        </div>
                    </div>
                    <div class="flex items-start gap-2">
                        <iconify-icon
                            icon="tabler:calendar-time"
                            class="mt-0.5 h-5 w-5 shrink-0 text-slate-400"
                            aria-hidden="true"
                        ></iconify-icon>
                        <div>
                            <dt class="sr-only">{{ $t('technician.detail.scheduledFor') }}</dt>
                            <dd data-test="order-schedule">
                                {{ formatDateTime(order.scheduled_for, locale) || $t('technician.list.unscheduled') }}
                            </dd>
                        </div>
                    </div>
                    <div v-if="order.ticket" class="flex items-start gap-2">
                        <iconify-icon
                            icon="tabler:ticket"
                            class="mt-0.5 h-5 w-5 shrink-0 text-slate-400"
                            aria-hidden="true"
                        ></iconify-icon>
                        <div>
                            <dt class="sr-only">{{ $t('technician.detail.ticket') }}</dt>
                            <dd data-test="order-ticket">
                                <span class="font-mono text-xs text-slate-500">{{ order.ticket.protocol }}</span>
                                <span class="block break-words">{{ order.ticket.title }}</span>
                            </dd>
                        </div>
                    </div>
                </dl>
            </header>

            <p
                v-if="justCompleted"
                role="status"
                data-test="completed-notice"
                class="rounded-lg bg-emerald-50 px-3 py-3 text-sm font-medium text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
            >
                {{ $t('technician.complete.success', { code: order.code }) }}
            </p>

            <ErrorNotice :error="execution.actionError.value" />

            <p
                v-if="order.status === 'cancelled'"
                data-test="cancelled-notice"
                class="rounded-lg bg-red-50 px-3 py-3 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-300"
            >
                {{ $t('technician.detail.cancelled') }}
            </p>

            <button
                v-if="execution.canStart.value"
                type="button"
                data-test="start-order"
                class="flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-base font-semibold text-white disabled:opacity-60"
                :disabled="execution.isBusy.value"
                @click="onStart"
            >
                <iconify-icon icon="tabler:player-play" class="h-6 w-6" aria-hidden="true"></iconify-icon>
                {{ $t('technician.detail.start') }}
            </button>

            <template v-if="execution.isEditable.value">
                <p
                    v-if="execution.restoredFromDevice.value"
                    role="status"
                    data-test="restored-notice"
                    class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
                >
                    {{ $t('technician.report.restored') }}
                </p>

                <ChecklistEditor
                    :items="execution.checklist.value"
                    :error="checklistError"
                    @update="execution.setChecklist"
                />

                <section class="app-card space-y-2 p-4" :aria-label="$t('technician.report.heading')">
                    <label
                        for="technical-report"
                        class="block text-base font-semibold text-slate-900 dark:text-slate-100"
                    >
                        {{ $t('technician.report.heading') }}
                    </label>
                    <textarea
                        id="technical-report"
                        data-test="report-input"
                        rows="6"
                        maxlength="20000"
                        class="app-input min-h-40 text-base"
                        :value="execution.technicalReport.value"
                        :placeholder="$t('technician.report.placeholder')"
                        :aria-invalid="reportError !== null"
                        @input="onReportInput"
                        @blur="flushDraft"
                    ></textarea>
                    <p v-if="reportError" role="alert" data-test="report-error" class="text-sm text-red-600">
                        {{ reportError }}
                    </p>
                    <p
                        v-if="draftMessageKey"
                        role="status"
                        data-test="draft-status"
                        :class="[
                            'text-xs',
                            {
                                'text-slate-500': ['dirty', 'saving', 'saved'].includes(execution.draft.status.value),
                                'text-amber-700': execution.draft.status.value === 'offline',
                                'text-red-600': execution.draft.status.value === 'error',
                            },
                        ]"
                    >
                        {{ $t(draftMessageKey) }}
                    </p>
                    <ErrorNotice v-if="execution.draft.status.value === 'error'" :error="execution.draft.error.value" />
                </section>

                <section class="space-y-3" :aria-label="$t('technician.photos.heading')">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                        {{ $t('technician.photos.heading') }}
                    </h2>
                    <ErrorNotice :error="execution.photos.removeError.value" />
                    <PhotoSection
                        v-for="kind in ['before', 'after'] as const"
                        :key="kind"
                        :kind="kind"
                        :photos="kind === 'before' ? execution.photos.before.value : execution.photos.after.value"
                        :attempts="execution.photos.attempts.value"
                        :can-edit="true"
                        @add="onAddPhotos(kind, $event)"
                        @retry="execution.photos.retry"
                        @discard="execution.photos.discard"
                        @remove="execution.photos.remove"
                        @view="onViewPhoto"
                    />
                </section>

                <section class="app-card space-y-3 p-4" :aria-label="$t('technician.signature.heading')">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                        {{ $t('technician.signature.heading') }}
                    </h2>
                    <p
                        v-if="order.has_signature"
                        data-test="signature-saved"
                        class="text-sm text-emerald-700 dark:text-emerald-300"
                    >
                        {{ $t('technician.signature.saved', { name: order.client_signer_name ?? '' }) }}
                    </p>
                    <div class="space-y-1">
                        <label for="signer-name" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                            {{ $t('technician.signature.signerName') }}
                        </label>
                        <input
                            id="signer-name"
                            v-model="execution.signerName.value"
                            type="text"
                            data-test="signer-name"
                            class="app-input min-h-12 text-base"
                            maxlength="150"
                            autocomplete="off"
                            :aria-invalid="signerError !== null"
                        />
                        <p v-if="signerError" role="alert" data-test="signer-error" class="text-sm text-red-600">
                            {{ signerError }}
                        </p>
                    </div>
                    <SignaturePad :invalid="signatureError !== null" @change="onSignatureChange" />
                    <p v-if="signatureError" role="alert" data-test="signature-error" class="text-sm text-red-600">
                        {{ signatureError }}
                    </p>
                </section>

                <button
                    type="button"
                    data-test="complete-order"
                    class="flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 text-base font-semibold text-white disabled:opacity-60"
                    :disabled="execution.isBusy.value || execution.photos.hasPendingUploads.value"
                    @click="askToComplete"
                >
                    <iconify-icon
                        :icon="execution.isBusy.value ? 'tabler:loader-2' : 'tabler:circle-check'"
                        :class="['h-6 w-6', { 'animate-spin': execution.isBusy.value }]"
                        aria-hidden="true"
                    ></iconify-icon>
                    {{ $t('technician.complete.action') }}
                </button>
            </template>

            <section
                v-if="execution.isCompleted.value"
                class="app-card space-y-3 p-4"
                :aria-label="$t('technician.pdf.heading')"
            >
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">
                    {{ $t('technician.pdf.heading') }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ $t('technician.pdf.completedAt', { date: formatDateTime(order.completed_at, locale) }) }}
                </p>
                <div class="grid gap-2">
                    <button
                        type="button"
                        data-test="pdf-download"
                        class="flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-base font-semibold text-white disabled:opacity-60"
                        :disabled="execution.isPdfBusy.value"
                        @click="execution.downloadPdf()"
                    >
                        <iconify-icon
                            :icon="execution.isPdfBusy.value ? 'tabler:loader-2' : 'tabler:file-download'"
                            :class="['h-6 w-6', { 'animate-spin': execution.isPdfBusy.value }]"
                            aria-hidden="true"
                        ></iconify-icon>
                        {{ $t('technician.pdf.download') }}
                    </button>
                    <button
                        v-if="supportsShare"
                        type="button"
                        data-test="pdf-share"
                        class="flex min-h-14 w-full items-center justify-center gap-2 rounded-xl border border-slate-300 px-4 text-base font-semibold text-slate-700 disabled:opacity-60 dark:border-slate-700 dark:text-slate-200"
                        :disabled="execution.isPdfBusy.value"
                        @click="execution.sharePdfReport(order.code)"
                    >
                        <iconify-icon icon="tabler:share" class="h-6 w-6" aria-hidden="true"></iconify-icon>
                        {{ $t('technician.pdf.share') }}
                    </button>
                </div>
            </section>
        </template>

        <AppModal :open="isConfirming" :title="$t('technician.complete.confirmTitle')" @close="isConfirming = false">
            <p class="text-sm text-slate-700 dark:text-slate-200">{{ $t('technician.complete.confirmMessage') }}</p>
            <div class="mt-4 grid grid-cols-2 gap-2">
                <button
                    type="button"
                    data-test="complete-cancel"
                    class="min-h-12 rounded-lg border border-slate-300 px-3 text-sm font-medium dark:border-slate-700"
                    @click="isConfirming = false"
                >
                    {{ $t('common.cancel') }}
                </button>
                <button
                    type="button"
                    data-test="complete-confirm"
                    class="min-h-12 rounded-lg bg-emerald-600 px-3 text-sm font-semibold text-white"
                    @click="onComplete"
                >
                    {{ $t('technician.complete.confirm') }}
                </button>
            </div>
        </AppModal>
    </section>
</template>
