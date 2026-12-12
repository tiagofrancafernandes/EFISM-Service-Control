<script setup lang="ts">
import { BaseButton } from '@saas/ui';
import { useI18n } from 'vue-i18n';
import { SERVICE_CHANNELS, type ServiceRecord } from '../../types/api';
import type { ServiceRecordErrors, ServiceRecordForm } from '../../composables/useTicketExtras';
import type { MappedApiError } from '../../utils/apiError';
import { formatDateTime, formatMinutes } from '../../utils/format';
import AppField from '../AppField.vue';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    records: ServiceRecord[];
    totalMinutes: number;
    form: ServiceRecordForm;
    errors: ServiceRecordErrors;
    canCreate: boolean;
    isSaving: boolean;
    error: MappedApiError | null;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:form', value: ServiceRecordForm): void;
    (e: 'save'): void;
}>();

const { locale } = useI18n();
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('serviceRecords.heading')">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $t('serviceRecords.heading') }}</h2>
            <span v-if="totalMinutes > 0" data-test="records-total" class="text-xs text-slate-500">
                {{ $t('serviceRecords.total', { time: formatMinutes(totalMinutes) }) }}
            </span>
        </div>

        <p v-if="records.length === 0" class="text-sm text-slate-500">{{ $t('serviceRecords.empty') }}</p>

        <ul class="space-y-2">
            <li
                v-for="record in records"
                :key="record.id"
                data-test="service-record"
                class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800/60"
            >
                <p class="flex flex-wrap items-center gap-x-2 text-xs text-slate-500">
                    <span class="font-semibold text-slate-700 dark:text-slate-200">
                        {{ $t(`serviceRecords.channel.${record.channel}`) }}
                    </span>
                    <span>{{ formatMinutes(record.minutes_spent) }}</span>
                    <span>{{ record.author?.name }}</span>
                    <time :datetime="record.created_at ?? undefined">
                        {{ formatDateTime(record.created_at, locale) }}
                    </time>
                </p>
                <p class="mt-1 whitespace-pre-wrap text-slate-700 dark:text-slate-200">{{ record.summary }}</p>
            </li>
        </ul>

        <form
            v-if="canCreate"
            class="space-y-3 border-t border-slate-100 pt-3 dark:border-slate-800"
            @submit.prevent="emit('save')"
        >
            <div class="grid gap-3 sm:grid-cols-2">
                <AppField
                    id="record-channel"
                    :label="$t('serviceRecords.channelLabel')"
                    :error="errors.channel"
                    required
                >
                    <template #default="{ invalid }">
                        <select
                            id="record-channel"
                            class="app-input"
                            :value="form.channel"
                            :aria-invalid="invalid"
                            @change="
                                emit('update:form', {
                                    ...form,
                                    channel: ($event.target as HTMLSelectElement).value as ServiceRecordForm['channel'],
                                })
                            "
                        >
                            <option value="" disabled>{{ $t('serviceRecords.selectChannel') }}</option>
                            <option v-for="channel in SERVICE_CHANNELS" :key="channel" :value="channel">
                                {{ $t(`serviceRecords.channel.${channel}`) }}
                            </option>
                        </select>
                    </template>
                </AppField>

                <AppField
                    id="record-minutes"
                    :label="$t('serviceRecords.minutesLabel')"
                    :error="errors.minutes"
                    required
                >
                    <template #default="{ invalid }">
                        <input
                            id="record-minutes"
                            type="number"
                            min="1"
                            max="1440"
                            inputmode="numeric"
                            class="app-input"
                            :value="form.minutes"
                            :aria-invalid="invalid"
                            @input="
                                emit('update:form', { ...form, minutes: ($event.target as HTMLInputElement).value })
                            "
                        />
                    </template>
                </AppField>
            </div>

            <AppField id="record-summary" :label="$t('serviceRecords.summaryLabel')" :error="errors.summary" required>
                <template #default="{ invalid }">
                    <textarea
                        id="record-summary"
                        rows="3"
                        class="app-input"
                        :value="form.summary"
                        :aria-invalid="invalid"
                        @input="emit('update:form', { ...form, summary: ($event.target as HTMLTextAreaElement).value })"
                    ></textarea>
                </template>
            </AppField>

            <ErrorNotice :error="error" />

            <div class="flex justify-end">
                <BaseButton
                    type="submit"
                    variant="secondary"
                    icon="tabler:plus"
                    :loading="isSaving"
                    data-test="record-save"
                >
                    {{ $t('serviceRecords.save') }}
                </BaseButton>
            </div>
        </form>
    </section>
</template>
