<script setup lang="ts">
const features = [
    { id: 'tickets', icon: 'tabler:ticket' },
    { id: 'timeline', icon: 'tabler:timeline-event' },
    { id: 'sla', icon: 'tabler:clock-hour-4' },
    { id: 'serviceOrders', icon: 'tabler:clipboard-check' },
    { id: 'field', icon: 'tabler:device-mobile' },
    { id: 'pdf', icon: 'tabler:file-type-pdf' },
    { id: 'portal', icon: 'tabler:user-circle' },
    { id: 'knowledge', icon: 'tabler:help-circle' },
    { id: 'tenants', icon: 'tabler:building-community' },
];
</script>

<template>
    <section id="features" class="py-20 lg:py-28" aria-labelledby="features-title" data-test="section-features">
        <div class="mx-auto max-w-7xl px-5 lg:px-8">
            <div class="max-w-2xl">
                <h2 id="features-title" class="text-3xl font-bold tracking-tight sm:text-4xl">
                    {{ $t('features.title') }}
                </h2>
                <p class="mt-4 text-lg text-slate-600">{{ $t('features.subtitle') }}</p>
            </div>

            <ul class="mt-12 grid gap-x-8 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                <li
                    v-for="feature in features"
                    :key="feature.id"
                    class="border-t-2 border-slate-900 pt-5"
                    :data-test="`feature-${feature.id}`"
                >
                    <iconify-icon :icon="feature.icon" class="h-7 w-7 text-3xl text-blue-700"></iconify-icon>
                    <h3 class="mt-3 text-lg font-semibold">{{ $t(`features.items.${feature.id}.title`) }}</h3>
                    <p class="mt-2 leading-relaxed text-slate-600">
                        {{ $t(`features.items.${feature.id}.description`) }}
                    </p>
                </li>
            </ul>
        </div>
    </section>
</template>
