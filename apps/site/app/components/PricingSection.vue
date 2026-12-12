<script setup lang="ts">
import LinkButton from './LinkButton.vue';
import { useAppLinks } from '../composables/useAppLinks';
import { usePlanPrices, type PlanId } from '../composables/usePlanPrices';

const links = useAppLinks();
const prices = usePlanPrices();

const plans: { id: PlanId; featured: boolean; buttonVariant: 'primary' | 'secondary' }[] = [
    { id: 'starter', featured: false, buttonVariant: 'primary' },
    { id: 'professional', featured: true, buttonVariant: 'secondary' },
    { id: 'enterprise', featured: false, buttonVariant: 'primary' },
];

const featureIndexes = [1, 2, 3, 4];
</script>

<template>
    <section id="pricing" class="py-20 lg:py-28" aria-labelledby="pricing-title" data-test="section-pricing">
        <div class="mx-auto max-w-7xl px-5 lg:px-8">
            <div class="max-w-2xl">
                <h2 id="pricing-title" class="text-3xl font-bold tracking-tight sm:text-4xl">
                    {{ $t('pricing.title') }}
                </h2>
                <p class="mt-4 text-lg text-slate-600">{{ $t('pricing.subtitle') }}</p>
            </div>

            <div class="mt-12 grid gap-6 lg:grid-cols-3">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    :class="[
                        'flex flex-col rounded-2xl border p-7',
                        {
                            'bg-ink border-transparent text-white shadow-xl': plan.featured,
                            'border-slate-200 bg-white': !plan.featured,
                        },
                    ]"
                    :data-test="`plan-${plan.id}`"
                >
                    <h3 class="text-lg font-semibold">{{ $t(`pricing.plans.${plan.id}.name`) }}</h3>
                    <p
                        :class="[
                            'mt-1 text-sm',
                            {
                                'text-slate-300': plan.featured,
                                'text-slate-600': !plan.featured,
                            },
                        ]"
                    >
                        {{ $t(`pricing.plans.${plan.id}.description`) }}
                    </p>

                    <p class="mt-6 text-3xl font-bold tracking-tight" :data-test="`plan-price-${plan.id}`">
                        {{ prices[plan.id] || $t('pricing.onRequest') }}
                    </p>

                    <ul class="mt-6 flex-1 space-y-3 text-sm">
                        <li v-for="index in featureIndexes" :key="index" class="flex items-start gap-2.5">
                            <iconify-icon
                                icon="tabler:check"
                                :class="[
                                    'mt-0.5 h-4 w-4 text-base shrink-0',
                                    {
                                        'text-signal': plan.featured,
                                        'text-blue-700': !plan.featured,
                                    },
                                ]"
                            ></iconify-icon>
                            <span>{{ $t(`pricing.plans.${plan.id}.features.f${index}`) }}</span>
                        </li>
                    </ul>

                    <LinkButton
                        :href="links.register"
                        class="mt-8"
                        :data-test="`plan-cta-${plan.id}`"
                        :variant="plan.buttonVariant"
                        block
                    >
                        {{ $t('pricing.cta') }}
                    </LinkButton>
                </article>
            </div>

            <p class="mt-6 text-sm text-slate-500">{{ $t('pricing.note') }}</p>
        </div>
    </section>
</template>
