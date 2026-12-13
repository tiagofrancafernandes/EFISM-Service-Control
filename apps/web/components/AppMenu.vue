<script setup lang="ts">
import { useAuthSession } from '@saas/ui';

interface Props {
    orientation?: 'vertical' | 'horizontal' | 'tabs';
}

withDefaults(defineProps<Props>(), {
    orientation: 'vertical',
});

const { menuItems } = useAuthSession();
</script>

<template>
    <nav
        :class="{
            'space-y-1': orientation === 'vertical',
            'flex items-center gap-1': orientation === 'horizontal',
            'min-w-max': orientation === 'horizontal',
            'grid auto-cols-fr grid-flow-col': orientation === 'tabs',
        }"
        :aria-label="$t('menu.label')"
    >
        <NuxtLink
            v-for="item in menuItems"
            :key="item.key"
            :to="item.to"
            exact-active-class="bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300"
            :class="[
                'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium whitespace-nowrap text-slate-600 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800',
                { 'flex-col gap-1 py-3 text-xs': orientation === 'tabs' },
            ]"
        >
            <iconify-icon :icon="item.icon" class="h-5 w-5"></iconify-icon>
            <span>{{ $t(item.labelKey) }}</span>
        </NuxtLink>
    </nav>
</template>
