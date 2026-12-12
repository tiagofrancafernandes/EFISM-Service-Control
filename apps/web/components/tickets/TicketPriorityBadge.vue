<script setup lang="ts">
interface Props {
    priority: string;
}

defineProps<Props>();
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1 whitespace-nowrap text-xs font-medium',
            {
                'text-slate-500': priority === 'low',
                'text-sky-700 dark:text-sky-300': priority === 'medium',
                'text-amber-700 dark:text-amber-300': priority === 'high',
                'text-red-700 dark:text-red-300': priority === 'critical',
            },
        ]"
    >
        <iconify-icon
            :icon="priority === 'critical' ? 'tabler:flame' : 'tabler:flag-3'"
            class="h-3.5 w-3.5"
            aria-hidden="true"
        ></iconify-icon>
        {{ $t(`ticket.priority.${priority}`) }}
    </span>
</template>
