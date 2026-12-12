<script setup lang="ts">
import LinkButton from './LinkButton.vue';
import { useAppLinks } from '../composables/useAppLinks';
import TicketMock from './TicketMock.vue';

const links = useAppLinks();
</script>

<template>
    <section id="top" class="bg-ink-grid text-white" aria-labelledby="hero-title" data-test="section-hero">
        <div
            class="mx-auto grid max-w-7xl items-center gap-12 px-5 py-16 sm:py-20 lg:grid-cols-[1.05fr_0.95fr] lg:px-8 lg:py-28"
        >
            <div>
                <h1
                    id="hero-title"
                    class="hero-rise max-w-2xl text-4xl leading-[1.05] font-extrabold tracking-tight sm:text-5xl lg:text-6xl"
                >
                    {{ $t('hero.title') }}
                </h1>

                <p class="hero-rise hero-rise-2 mt-6 max-w-xl text-lg leading-relaxed text-slate-300">
                    {{ $t('hero.description') }}
                </p>

                <div class="hero-rise hero-rise-3 mt-9 flex flex-wrap gap-3">
                    <LinkButton
                        :href="links.register"
                        data-test="hero-primary"
                        variant="primary"
                        icon="tabler:arrow-right"
                        icon-position="right"
                    >
                        {{ $t('hero.primaryCta') }}
                    </LinkButton>

                    <LinkButton
                        href="#how-it-works"
                        data-test="hero-secondary"
                        variant="outlineLight"
                        icon="tabler:player-play"
                    >
                        {{ $t('hero.secondaryCta') }}
                    </LinkButton>
                </div>
            </div>

            <div class="hero-rise hero-rise-3 mx-auto w-full max-w-md lg:max-w-none lg:pl-6">
                <TicketMock />
            </div>
        </div>
    </section>
</template>
