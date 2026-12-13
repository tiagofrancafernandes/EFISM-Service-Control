<script setup lang="ts">
import OfflineBanner from '../components/technician/OfflineBanner.vue';
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <SubscriptionBanners />
        <OfflineBanner />
        <header
            class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100">
                <iconify-icon icon="tabler:tool" class="h-6 w-6 text-blue-600"></iconify-icon>
                <span>{{ $t('app.title') }}</span>
            </div>
        </header>
        <main class="flex-1 p-4 pb-40">
            <slot />
        </main>
        <footer
            class="fixed inset-x-0 bottom-0 border-t border-slate-200 bg-white p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] dark:border-slate-800 dark:bg-slate-900"
        >
            <AppMenu orientation="tabs" />
            <div class="mt-2 border-t border-slate-100 pt-2 dark:border-slate-800">
                <AccountActions />
            </div>
        </footer>
    </div>
</template>
