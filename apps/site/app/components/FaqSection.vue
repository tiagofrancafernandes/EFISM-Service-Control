<script setup lang="ts">
import { ref } from 'vue';

const faqIds = ['what', 'sla', 'field', 'tenants', 'portal'];
const openId = ref<string | null>(null);

function toggle(id: string): void {
    if (openId.value === id) {
        openId.value = null;

        return;
    }

    openId.value = id;
}
</script>

<template>
    <section id="faq" class="bg-slate-50 py-20 lg:py-28" aria-labelledby="faq-title" data-test="section-faq">
        <div class="mx-auto max-w-3xl px-5 lg:px-8">
            <h2 id="faq-title" class="text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('faq.title') }}</h2>

            <div class="mt-10 divide-y divide-slate-200 border-y border-slate-200">
                <div v-for="id in faqIds" :key="id">
                    <h3>
                        <button
                            type="button"
                            class="focus-ring flex w-full items-center justify-between gap-4 py-5 text-left text-base font-semibold"
                            :aria-expanded="openId === id"
                            :aria-controls="`faq-panel-${id}`"
                            :id="`faq-trigger-${id}`"
                            :data-test="`faq-trigger-${id}`"
                            @click="toggle(id)"
                        >
                            <span>{{ $t(`faq.items.${id}.question`) }}</span>
                            <iconify-icon
                                icon="tabler:chevron-down"
                                :class="[
                                    'h-5 w-5 text-xl shrink-0 text-slate-500 transition-transform',
                                    {
                                        'rotate-180': openId === id,
                                    },
                                ]"
                            ></iconify-icon>
                        </button>
                    </h3>

                    <div
                        v-if="openId === id"
                        :id="`faq-panel-${id}`"
                        role="region"
                        :aria-labelledby="`faq-trigger-${id}`"
                        class="pb-5 leading-relaxed text-slate-600"
                        :data-test="`faq-panel-${id}`"
                    >
                        {{ $t(`faq.items.${id}.answer`) }}
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
