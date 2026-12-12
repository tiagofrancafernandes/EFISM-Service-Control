<script setup lang="ts">
import { ref, watch } from 'vue';

const isMenuOpen = ref(false);
const route = useRoute();

// Close the drawer after navigating on small screens.
watch(
    () => route.fullPath,
    () => {
        isMenuOpen.value = false;
    }
);
</script>

<template>
    <div>
        <SubscriptionBanners />
        <header
            class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3 md:hidden dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="flex items-center gap-2 font-bold text-slate-800 dark:text-slate-100">
                <iconify-icon icon="tabler:headset" class="h-6 w-6 text-blue-600"></iconify-icon>
                <span>{{ $t('app.title') }}</span>
            </div>
            <button
                type="button"
                data-test="menu-toggle"
                class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                :aria-expanded="isMenuOpen"
                aria-controls="agent-sidebar"
                :aria-label="$t('menu.toggle')"
                @click="isMenuOpen = !isMenuOpen"
            >
                <iconify-icon icon="tabler:menu-2" class="h-6 w-6"></iconify-icon>
            </button>
        </header>
        <div class="flex min-h-screen">
            <div
                v-if="isMenuOpen"
                class="fixed inset-0 z-30 bg-slate-900/40 md:hidden"
                aria-hidden="true"
                @click="isMenuOpen = false"
            ></div>
            <aside
                id="agent-sidebar"
                :class="[
                    'fixed inset-y-0 left-0 z-40 flex w-64 shrink-0 flex-col justify-between overflow-y-auto border-r border-slate-200 bg-white p-6 transition-transform md:static md:translate-x-0 dark:border-slate-800 dark:bg-slate-900',
                    {
                        'translate-x-0': isMenuOpen,
                        '-translate-x-full': !isMenuOpen,
                    },
                ]"
            >
                <div>
                    <div class="hidden items-center gap-2 text-lg font-bold text-slate-800 md:flex dark:text-slate-100">
                        <iconify-icon icon="tabler:headset" class="h-6 w-6 text-blue-600"></iconify-icon>
                        <span>{{ $t('app.title') }}</span>
                    </div>
                    <div class="md:mt-8">
                        <AppMenu />
                    </div>
                </div>
                <div class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <AccountActions />
                </div>
            </aside>
            <main class="min-w-0 flex-1 p-4 md:p-8">
                <slot />
            </main>
        </div>
    </div>
</template>
