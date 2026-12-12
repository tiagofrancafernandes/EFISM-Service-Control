<script setup lang="ts">
definePageMeta({ layout: 'agent' });

const sections = [
    { to: '/agent/admin/users', icon: 'tabler:user-cog', key: 'users' },
    { to: '/agent/admin/departments', icon: 'tabler:building', key: 'departments' },
    { to: '/agent/admin/sla', icon: 'tabler:clock-check', key: 'sla' },
    { to: '/agent/customers', icon: 'tabler:users', key: 'customers' },
];
</script>

<template>
    <section class="space-y-4">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('settings.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t('settings.subtitle') }}</p>
        </header>
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="section in sections" :key="section.key">
                <NuxtLink
                    :to="section.to"
                    class="app-card flex items-start gap-3 p-4 hover:border-blue-300 dark:hover:border-blue-700"
                >
                    <iconify-icon :icon="section.icon" class="h-6 w-6 text-blue-600" aria-hidden="true"></iconify-icon>
                    <span>
                        <span class="block font-semibold text-slate-900 dark:text-slate-100">
                            {{ $t(`settings.sections.${section.key}.title`) }}
                        </span>
                        <span class="block text-sm text-slate-500">
                            {{ $t(`settings.sections.${section.key}.description`) }}
                        </span>
                    </span>
                </NuxtLink>
            </li>
        </ul>
    </section>
</template>
