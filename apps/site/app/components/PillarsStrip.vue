<script setup lang="ts">
const pillars = [
    { id: 'enterprise', icon: 'tabler:building-skyscraper' },
    { id: 'field', icon: 'tabler:route' },
    { id: 'it', icon: 'tabler:server-cog' },
];
</script>

<template>
    <section class="border-b border-slate-200 bg-slate-50" :aria-label="$t('pillars.aria')" data-test="section-pillars">
        <ul class="mx-auto grid max-w-7xl gap-px px-5 py-8 sm:grid-cols-3 lg:px-8">
            <li v-for="pillar in pillars" :key="pillar.id" class="flex items-start gap-3 py-2 sm:px-4 sm:first:pl-0">
                <iconify-icon :icon="pillar.icon" class="mt-0.5 h-6 w-6 text-2xl shrink-0 text-blue-700"></iconify-icon>
                <div>
                    <p class="font-semibold">{{ $t(`pillars.${pillar.id}.title`) }}</p>
                    <p class="text-sm text-slate-600">{{ $t(`pillars.${pillar.id}.description`) }}</p>
                </div>
            </li>
        </ul>
    </section>
</template>
