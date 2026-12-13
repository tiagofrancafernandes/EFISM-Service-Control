<script setup lang="ts">
import { LanguageSwitcher, useAuthSession, useUserPreferences } from '@saas/ui';

const { user, role, logout } = useAuthSession();
const { openModal } = useUserPreferences();

async function handleLogout(): Promise<void> {
    await logout();
    await navigateTo('/login');
}
</script>

<template>
    <div class="space-y-3">
        <div v-if="user" class="flex items-center gap-3">
            <iconify-icon icon="tabler:user-circle" class="h-8 w-8 text-slate-400"></iconify-icon>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ user.name }}</p>
                <p v-if="role" class="truncate text-xs text-slate-500">{{ $t(`roles.${role}`) }}</p>
            </div>
        </div>
        <LanguageSwitcher />
        <div class="flex flex-wrap gap-1">
            <button
                type="button"
                class="flex flex-auto items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-medium whitespace-nowrap text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800"
                @click="openModal"
            >
                <iconify-icon icon="tabler:settings" class="h-5 w-5"></iconify-icon>
                <span>{{ $t('nav.settings') }}</span>
            </button>
            <button
                type="button"
                class="flex flex-auto items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-medium whitespace-nowrap text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                @click="handleLogout"
            >
                <iconify-icon icon="tabler:logout" class="h-5 w-5"></iconify-icon>
                <span>{{ $t('auth.logout') }}</span>
            </button>
        </div>
    </div>
</template>
