<script setup lang="ts">
import SiteHeader from '../components/SiteHeader.vue';
import SiteFooter from '../components/SiteFooter.vue';
</script>

<template>
    <div class="min-h-screen bg-white text-slate-900">
        <a
            href="#main"
            class="focus-ring sr-only z-[60] rounded-md bg-white px-4 py-2 text-sm font-semibold text-slate-900 focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            {{ $t('a11y.skipToContent') }}
        </a>

        <SiteHeader />

        <main id="main">
            <slot />
        </main>

        <SiteFooter />
    </div>
</template>
