<script setup lang="ts">
const steps = [
    { id: 'open', icon: 'tabler:ticket' },
    { id: 'queue', icon: 'tabler:list-details' },
    { id: 'handle', icon: 'tabler:headset' },
    { id: 'field', icon: 'tabler:route' },
    { id: 'close', icon: 'tabler:file-type-pdf' },
];
</script>

<template>
    <section
        id="how-it-works"
        class="bg-ink py-20 text-white lg:py-28"
        aria-labelledby="how-title"
        data-test="section-how"
    >
        <div class="mx-auto max-w-7xl px-5 lg:px-8">
            <div class="max-w-2xl">
                <h2 id="how-title" class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('how.title') }}</h2>
                <p class="mt-4 text-lg text-slate-300">{{ $t('how.subtitle') }}</p>
            </div>

            <ol class="mt-12 grid gap-8 md:grid-cols-5 md:gap-5">
                <li
                    v-for="(step, index) in steps"
                    :key="step.id"
                    class="relative md:border-t md:border-white/20 md:pt-6"
                    :data-test="`step-${step.id}`"
                >
                    <span class="bg-signal absolute -top-1 left-0 hidden h-2 w-2 rounded-full md:block"></span>
                    <div class="flex items-center gap-3 md:block">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white/10 text-signal"
                            role="img"
                            :aria-label="$t('how.stepLabel', { number: index + 1 })"
                        >
                            <iconify-icon :icon="step.icon" class="h-5 w-5 text-xl"></iconify-icon>
                        </span>
                        <h3 class="text-base font-semibold md:mt-4">{{ $t(`how.steps.${step.id}.title`) }}</h3>
                    </div>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">
                        {{ $t(`how.steps.${step.id}.description`) }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
