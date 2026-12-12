<script setup lang="ts">
import LinkButton from './LinkButton.vue';
import { useAppLinks } from '../composables/useAppLinks';

const links = useAppLinks();
</script>

<template>
    <section class="bg-ink-grid text-white" aria-labelledby="cta-title" data-test="section-cta">
        <div
            class="mx-auto flex max-w-7xl flex-col items-start gap-8 px-5 py-16 sm:py-20 lg:flex-row lg:items-center lg:justify-between lg:px-8"
        >
            <div class="max-w-2xl">
                <h2 id="cta-title" class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('cta.title') }}</h2>
                <p class="mt-3 text-lg text-slate-300">{{ $t('cta.description') }}</p>
            </div>

            <div class="flex flex-wrap gap-3">
                <LinkButton
                    :href="links.register"
                    data-test="cta-primary"
                    variant="primary"
                    icon="tabler:arrow-right"
                    icon-position="right"
                >
                    {{ $t('cta.primary') }}
                </LinkButton>
                <LinkButton :href="links.faq" data-test="cta-secondary" variant="outlineLight">
                    {{ $t('cta.secondary') }}
                </LinkButton>
            </div>
        </div>
    </section>
</template>
