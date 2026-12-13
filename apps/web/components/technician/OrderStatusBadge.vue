<script setup lang="ts">
interface Props {
    status: string;
}

defineProps<Props>();
</script>

<template>
    <span
        :class="[
            'inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
            {
                'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300': status === 'pending',
                'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300': status === 'scheduled',
                'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300': status === 'in_progress',
                'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': status === 'completed',
                'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300': status === 'cancelled',
            },
        ]"
    >
        {{ $t(`technician.status.${status}`) }}
    </span>
</template>
