<template>
    <div>
        <SubscriptionBanners />
        <div class="flex min-h-screen">
            <aside
                class="flex w-64 flex-col justify-between border-r border-slate-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900"
            >
                <div>
                    <div class="flex items-center gap-2 text-lg font-bold text-slate-800 dark:text-slate-100">
                        <iconify-icon icon="tabler:headset" class="h-6 w-6 text-blue-600"></iconify-icon>
                        <span>{{ $t('app.title') }}</span>
                    </div>
                    <div class="mt-8">
                        <AppMenu />
                    </div>
                </div>
                <div class="border-t border-slate-200 pt-4 dark:border-slate-800">
                    <AccountActions />
                </div>
            </aside>
            <main class="flex-1 p-8">
                <slot />
            </main>
        </div>
    </div>
</template>
