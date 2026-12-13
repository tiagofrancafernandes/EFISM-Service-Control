<script setup lang="ts">
import { ref } from 'vue';
import { BaseButton } from '@saas/ui';
import type { TenantUser } from '../../types/api';
import type { MappedApiError } from '../../utils/apiError';
import type { ServiceOrderCapabilities } from '../../utils/serviceOrderCapabilities';
import type { ScheduleForm } from '../../composables/useServiceOrderManagement';
import AppField from '../AppField.vue';
import AppModal from '../AppModal.vue';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    capabilities: ServiceOrderCapabilities;
    technicians: TenantUser[];
    currentTechnicianId: number | null;
    currentTechnicianName: string | null;
    currentScheduledFor: string | null;
    isBusy: boolean;
    isPdfBusy: boolean;
    error: MappedApiError | null;
    fieldErrors: Record<string, string>;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'schedule', form: ScheduleForm): void;
    (e: 'cancel', reason: string): void;
    (e: 'download'): void;
    (e: 'dismiss'): void;
}>();

const isScheduleOpen = ref(false);
const isCancelOpen = ref(false);
const reason = ref('');
const form = ref<ScheduleForm>({ technicianId: '', scheduledFor: '' });

/** `datetime-local` wants local time without a timezone. */
function toLocalInput(value: string | null): string {
    if (value === null) {
        return '';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const offsetMs = date.getTimezoneOffset() * 60_000;

    return new Date(date.getTime() - offsetMs).toISOString().slice(0, 16);
}

function openSchedule(): void {
    emit('dismiss');

    form.value = {
        technicianId: props.currentTechnicianId === null ? '' : String(props.currentTechnicianId),
        scheduledFor: toLocalInput(props.currentScheduledFor),
    };
    isScheduleOpen.value = true;
}

function openCancel(): void {
    emit('dismiss');

    reason.value = '';
    isCancelOpen.value = true;
}

function submitSchedule(): void {
    emit('schedule', { ...form.value });
}

function submitCancel(): void {
    emit('cancel', reason.value);
}

/** Closes the dialogs the parent reported as done (the parent clears errors on success). */
function closeAll(): void {
    isScheduleOpen.value = false;
    isCancelOpen.value = false;
}

defineExpose({ closeAll });
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('serviceOrders.actions.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">
            {{ $t('serviceOrders.actions.heading') }}
        </h2>

        <ErrorNotice v-if="!isScheduleOpen && !isCancelOpen" :error="error" />

        <div class="flex flex-col gap-2">
            <BaseButton
                v-if="capabilities.canSchedule"
                data-test="schedule-open"
                variant="outline"
                icon="tabler:calendar-event"
                :disabled="isBusy"
                @click="openSchedule"
            >
                {{ $t('serviceOrders.actions.schedule') }}
            </BaseButton>
            <BaseButton
                v-if="capabilities.canDownloadPdf"
                data-test="pdf-download"
                variant="outline"
                icon="tabler:file-type-pdf"
                :loading="isPdfBusy"
                @click="emit('download')"
            >
                {{ $t('serviceOrders.actions.pdf') }}
            </BaseButton>
            <BaseButton
                v-if="capabilities.canCancel"
                data-test="cancel-open"
                variant="danger"
                icon="tabler:ban"
                :disabled="isBusy"
                @click="openCancel"
            >
                {{ $t('serviceOrders.actions.cancel') }}
            </BaseButton>
            <p
                v-if="!capabilities.canSchedule && !capabilities.canCancel && !capabilities.canDownloadPdf"
                data-test="no-actions"
                class="text-sm text-slate-500"
            >
                {{ $t('serviceOrders.actions.none') }}
            </p>
        </div>

        <AppModal :open="isScheduleOpen" :title="$t('serviceOrders.schedule.title')" @close="isScheduleOpen = false">
            <form class="space-y-3" novalidate @submit.prevent="submitSchedule">
                <ErrorNotice :error="error" />

                <AppField
                    id="schedule-technician"
                    :label="$t('serviceOrders.schedule.technician')"
                    :error="fieldErrors.technician_id"
                    required
                >
                    <template #default="{ invalid, describedBy }">
                        <select
                            v-if="capabilities.canPickTechnician"
                            id="schedule-technician"
                            v-model="form.technicianId"
                            class="app-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        >
                            <option value="" disabled>{{ $t('common.select') }}</option>
                            <option
                                v-for="technician in technicians"
                                :key="technician.id"
                                :value="String(technician.id)"
                            >
                                {{ technician.name }}
                            </option>
                        </select>
                        <p v-else id="schedule-technician" class="text-sm text-slate-700 dark:text-slate-200">
                            {{ currentTechnicianName }}
                            <span v-if="currentTechnicianId === null" class="text-amber-700 dark:text-amber-400">
                                {{ $t('serviceOrders.schedule.needAdmin') }}
                            </span>
                            <span v-else class="text-slate-500">{{ $t('serviceOrders.schedule.keepTechnician') }}</span>
                        </p>
                    </template>
                </AppField>

                <AppField
                    id="schedule-date"
                    :label="$t('serviceOrders.schedule.date')"
                    :hint="$t('serviceOrders.schedule.dateHint')"
                    :error="fieldErrors.scheduled_for"
                >
                    <template #default="{ invalid, describedBy }">
                        <input
                            id="schedule-date"
                            v-model="form.scheduledFor"
                            type="datetime-local"
                            class="app-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </template>
                </AppField>

                <div class="flex justify-end gap-2 pt-1">
                    <BaseButton variant="outline" @click="isScheduleOpen = false">
                        {{ $t('common.cancel') }}
                    </BaseButton>
                    <BaseButton type="submit" data-test="schedule-confirm" :loading="isBusy">
                        {{ $t('serviceOrders.schedule.confirm') }}
                    </BaseButton>
                </div>
            </form>
        </AppModal>

        <AppModal :open="isCancelOpen" :title="$t('serviceOrders.cancel.title')" @close="isCancelOpen = false">
            <form class="space-y-3" novalidate @submit.prevent="submitCancel">
                <p class="text-sm text-slate-700 dark:text-slate-200">{{ $t('serviceOrders.cancel.body') }}</p>
                <ErrorNotice :error="error" />

                <AppField
                    id="cancel-reason"
                    :label="$t('serviceOrders.cancel.reason')"
                    :error="fieldErrors.reason"
                    required
                >
                    <template #default="{ invalid, describedBy }">
                        <textarea
                            id="cancel-reason"
                            v-model="reason"
                            rows="3"
                            maxlength="2000"
                            class="app-input"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        ></textarea>
                    </template>
                </AppField>

                <div class="flex justify-end gap-2 pt-1">
                    <BaseButton variant="outline" @click="isCancelOpen = false">
                        {{ $t('serviceOrders.cancel.keep') }}
                    </BaseButton>
                    <BaseButton type="submit" variant="danger" data-test="cancel-confirm" :loading="isBusy">
                        {{ $t('serviceOrders.cancel.confirm') }}
                    </BaseButton>
                </div>
            </form>
        </AppModal>
    </section>
</template>
