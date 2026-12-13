<template>
    <div class="flex min-h-screen flex-col">
        <SubscriptionBanners />
        <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div
                class="mx-auto flex max-w-5xl flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6"
            >
                <div class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100">
                    <iconify-icon icon="tabler:lifebuoy" class="h-6 w-6 text-blue-600"></iconify-icon>
                    <span>{{ $t('app.portalTitle') }}</span>
                </div>
                <div class="-mx-2 overflow-x-auto px-2 sm:mx-0 sm:px-0">
                    <AppMenu orientation="horizontal" />
                </div>
            </div>
        </header>
        <main class="mx-auto w-full max-w-5xl flex-1 p-4 md:p-8">
            <slot />
        </main>
        <footer class="border-t border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="mx-auto max-w-5xl">
                <AccountActions />
            </div>
        </footer>
    </div>
</template>
