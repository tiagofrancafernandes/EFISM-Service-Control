<script setup lang="ts">
import { useFaqLinks } from '../composables/useFaqLinks';

const links = useFaqLinks();
</script>

<template>
    <section
        v-if="links.portal"
        class="bg-ink flex flex-col gap-4 rounded-xl p-6 text-white sm:flex-row sm:items-center sm:justify-between"
        aria-labelledby="ticket-cta-title"
        data-test="ticket-cta"
    >
        <div>
            <h2 id="ticket-cta-title" class="text-lg font-semibold">{{ $t('cta.title') }}</h2>
            <p class="mt-1 text-sm text-slate-200">{{ $t('cta.description') }}</p>
        </div>
        <a
            :href="links.portal"
            class="focus-ring-light bg-signal inline-flex items-center justify-center gap-2 rounded-lg px-5 py-3 text-sm font-semibold text-slate-900 transition hover:brightness-95"
            data-test="ticket-cta-link"
        >
            <iconify-icon icon="tabler:ticket" class="h-4 w-4 text-base"></iconify-icon>
            {{ $t('cta.button') }}
        </a>
    </section>
</template>
