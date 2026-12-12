<script setup lang="ts">
import LanguageSwitcher from '@saas/ui/components/LanguageSwitcher.vue';
import { useFaqLinks } from '../composables/useFaqLinks';

const links = useFaqLinks();
</script>

<template>
    <header class="bg-ink border-b border-white/10 text-white">
        <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-5">
            <NuxtLink to="/" class="focus-ring-light flex items-center gap-2.5 font-semibold tracking-tight">
                <span class="bg-signal flex h-8 w-8 items-center justify-center rounded-md text-slate-900">
                    <iconify-icon icon="tabler:lifebuoy" class="h-5 w-5 text-xl"></iconify-icon>
                </span>
                <span data-test="brand">{{ $t('app.title') }}</span>
            </NuxtLink>

            <nav class="flex items-center gap-3" :aria-label="$t('a11y.mainNav')">
                <LanguageSwitcher />
                <a
                    v-if="links.portal"
                    :href="links.portal"
                    class="focus-ring-light hidden items-center gap-1.5 rounded-lg border border-white/25 px-3.5 py-2 text-sm font-medium transition hover:bg-white/10 sm:inline-flex"
                    data-test="header-portal"
                >
                    <iconify-icon icon="tabler:ticket" class="h-4 w-4 text-base"></iconify-icon>
                    {{ $t('nav.openTicket') }}
                </a>
            </nav>
        </div>
    </header>
</template>
