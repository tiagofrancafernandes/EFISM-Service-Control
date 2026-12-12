<script setup lang="ts">
import { onMounted } from 'vue';
import { UserPreferencesModal, useUserPreferences } from '@saas/ui';

const { loadFromStorage } = useUserPreferences();

onMounted(() => {
    loadFromStorage();
});
</script>

<template>
    <div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
        <UserPreferencesModal />
        <NuxtLayout>
            <NuxtPage />
        </NuxtLayout>
    </div>
</template>
