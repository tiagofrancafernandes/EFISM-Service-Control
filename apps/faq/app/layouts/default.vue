<script setup lang="ts">
import FaqHeader from '../components/FaqHeader.vue';
import FaqFooter from '../components/FaqFooter.vue';
</script>

<template>
    <div class="flex min-h-screen flex-col bg-white text-slate-900">
        <a
            href="#main"
            class="focus-ring sr-only z-[60] rounded-md bg-white px-4 py-2 text-sm font-semibold text-slate-900 focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            {{ $t('a11y.skipToContent') }}
        </a>

        <FaqHeader />

        <main id="main" class="flex-1">
            <slot />
        </main>

        <FaqFooter />
    </div>
</template>
