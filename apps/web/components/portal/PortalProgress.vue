<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { PortalProgress } from '../../utils/portalProgress';
import { formatDateTime } from '../../utils/format';

interface Props {
    progress: PortalProgress;
}

defineProps<Props>();

const { locale } = useI18n();

const STEP_ICONS: Record<string, string> = {
    received: 'tabler:inbox',
    analysis: 'tabler:search',
    technician: 'tabler:truck',
    completed: 'tabler:circle-check',
};
</script>

<template>
    <section class="app-card space-y-3 p-4" :aria-label="$t('portal.progress.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $t('portal.progress.heading') }}</h2>

        <ol class="grid gap-3 sm:grid-cols-4" data-test="progress">
            <li
                v-for="step in progress.steps"
                :key="step.key"
                :data-step="step.key"
                :data-state="step.state"
                :aria-current="step.state === 'current' ? 'step' : undefined"
                class="flex items-center gap-3 sm:flex-col sm:text-center"
            >
                <span
                    :class="[
                        'flex h-10 w-10 shrink-0 items-center justify-center rounded-full border-2',
                        {
                            'border-emerald-500 bg-emerald-500 text-white': step.state === 'done',
                            'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300':
                                step.state === 'current',
                            'border-slate-300 text-slate-400 dark:border-slate-700': step.state === 'upcoming',
                        },
                    ]"
                >
                    <iconify-icon :icon="STEP_ICONS[step.key]" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                </span>
                <span
                    :class="[
                        'text-sm',
                        {
                            'font-semibold text-slate-900 dark:text-slate-100': step.state !== 'upcoming',
                            'text-slate-400': step.state === 'upcoming',
                        },
                    ]"
                >
                    {{ $t(`portal.progress.step.${step.key}`) }}
                    <span class="sr-only">({{ $t(`portal.progress.state.${step.state}`) }})</span>
                </span>
            </li>
        </ol>

        <p
            v-if="progress.waitingForClient"
            data-test="waiting-client"
            class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"
        >
            <iconify-icon icon="tabler:message-exclamation" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.progress.waitingClient') }}
        </p>

        <p
            v-if="progress.scheduledFor"
            data-test="scheduled-visit"
            class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"
        >
            <iconify-icon icon="tabler:calendar-event" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.progress.scheduled', { date: formatDateTime(progress.scheduledFor, locale) }) }}
        </p>
    </section>
</template>
