<script setup lang="ts">
import { BaseButton, LanguageSwitcher, useAuthSession } from '@saas/ui';

definePageMeta({ layout: 'auth' });

const { homePath } = useAuthSession();
const { values, errors, isSubmitting, submit } = useLoginForm();

async function handleSubmit(): Promise<void> {
    const isLoggedIn = await submit();

    if (!isLoggedIn) {
        return;
    }

    await navigateTo(homePath.value);
}
</script>

<template>
    <div class="w-full max-w-md space-y-6">
        <div class="text-center">
            <iconify-icon icon="tabler:headset" class="h-10 w-10 text-blue-600"></iconify-icon>
            <h1 class="mt-2 text-2xl font-bold">{{ $t('auth.title') }}</h1>
            <p class="text-sm text-slate-500">{{ $t('auth.subtitle') }}</p>
        </div>

        <form
            class="space-y-4 rounded-lg border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900"
            novalidate
            @submit.prevent="handleSubmit"
        >
            <p
                v-if="errors.form"
                role="alert"
                class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"
            >
                {{ $t(errors.form) }}
            </p>

            <div>
                <label for="tenantId" class="block text-sm font-medium">{{ $t('auth.tenant') }}</label>
                <input
                    id="tenantId"
                    v-model="values.tenantId"
                    type="text"
                    autocomplete="organization"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                />
                <p class="mt-1 text-xs text-slate-500">{{ $t('auth.tenantHint') }}</p>
                <p v-if="errors.tenantId" role="alert" class="mt-1 text-xs text-red-600">{{ $t(errors.tenantId) }}</p>
            </div>

            <div>
                <label for="email" class="block text-sm font-medium">{{ $t('auth.email') }}</label>
                <input
                    id="email"
                    v-model="values.email"
                    type="email"
                    autocomplete="username"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                />
                <p v-if="errors.email" role="alert" class="mt-1 text-xs text-red-600">{{ $t(errors.email) }}</p>
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">{{ $t('auth.password') }}</label>
                <input
                    id="password"
                    v-model="values.password"
                    type="password"
                    autocomplete="current-password"
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                />
                <p v-if="errors.password" role="alert" class="mt-1 text-xs text-red-600">{{ $t(errors.password) }}</p>
            </div>

            <BaseButton type="submit" variant="primary" icon="tabler:login" :loading="isSubmitting" class="w-full">
                {{ $t('auth.submit') }}
            </BaseButton>
        </form>

        <LanguageSwitcher />
    </div>
</template>
