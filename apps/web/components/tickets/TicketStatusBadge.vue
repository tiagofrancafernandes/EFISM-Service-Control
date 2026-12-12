<script setup lang="ts">
interface Props {
    status: string;
}

defineProps<Props>();
</script>

<template>
    <span
        :class="[
            'inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium',
            {
                'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300': status === 'open',
                'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300': status === 'in_progress',
                'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300':
                    status === 'waiting_client' || status === 'waiting_part',
                'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300': status === 'resolved',
                'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300': status === 'closed',
            },
        ]"
    >
        {{ $t(`ticket.status.${status}`) }}
    </span>
</template>
