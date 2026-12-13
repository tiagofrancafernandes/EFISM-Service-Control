<script setup lang="ts">
interface Props {
    label: string;
    value: number | null;
    icon: string;
    to: string;
    isLoading?: boolean;
    tone?: 'neutral' | 'warning' | 'danger';
}

withDefaults(defineProps<Props>(), {
    isLoading: false,
    tone: 'neutral',
});
</script>

<template>
    <NuxtLink
        :to="to"
        data-test="stat-card"
        class="app-card flex items-center gap-3 p-4 hover:border-blue-300 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none dark:hover:border-blue-700"
    >
        <span
            :class="[
                'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg',
                {
                    'bg-blue-50 text-blue-700 dark:bg-blue-950/50 dark:text-blue-300': tone === 'neutral',
                    'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300': tone === 'warning',
                    'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300': tone === 'danger',
                },
            ]"
        >
            <iconify-icon :icon="icon" class="h-5 w-5" aria-hidden="true"></iconify-icon>
        </span>
        <span class="min-w-0">
            <span
                v-if="isLoading"
                data-test="stat-skeleton"
                class="block h-7 w-10 animate-pulse rounded bg-slate-200 dark:bg-slate-700"
            ></span>
            <span
                v-else
                data-test="stat-value"
                class="block text-2xl font-bold text-slate-900 tabular-nums dark:text-slate-100"
            >
                {{ value === null ? '—' : value }}
            </span>
            <span class="block text-xs leading-tight text-slate-600 dark:text-slate-300">{{ label }}</span>
        </span>
    </NuxtLink>
</template>
