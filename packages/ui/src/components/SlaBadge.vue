<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import 'iconify-icon';
import { describeSla, type SlaStateName } from '../sla/formatSla';

interface Props {
    state: SlaStateName;
    remainingMinutes?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
    remainingMinutes: null,
});

const { t } = useI18n();

const display = computed(() => describeSla(props.state, props.remainingMinutes));

const text = computed(() => {
    const label = t(display.value.labelKey);

    if (display.value.time === null) {
        return label;
    }

    if (display.value.isOverdue) {
        return `${label} · ${t('sla.overdueBy', { time: display.value.time })}`;
    }

    return `${label} · ${t('sla.remaining', { time: display.value.time })}`;
});
</script>

<template>
    <span
        role="status"
        :data-sla-state="state"
        :class="[
            'inline-flex items-center gap-1 whitespace-nowrap rounded border px-2 py-0.5 text-xs font-medium',
            {
                'border-gray-200 bg-gray-50 text-gray-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300':
                    display.variant === 'neutral',
                'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-300':
                    display.variant === 'success',
                'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-300':
                    display.variant === 'warning',
                'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-300':
                    display.variant === 'danger',
                'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-300':
                    display.variant === 'info',
            },
        ]"
    >
        <iconify-icon :icon="display.icon" class="h-3.5 w-3.5" aria-hidden="true"></iconify-icon>
        <span>{{ text }}</span>
    </span>
</template>
