<script setup lang="ts">
import type { FaqArticle } from '../../types/api';

interface Props {
    articles: FaqArticle[];
    /** True after the client tried to send: asks whether the suggestions solved the problem. */
    isConfirming: boolean;
    isSubmitting: boolean;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'solved'): void;
    (e: 'continue'): void;
}>();
</script>

<template>
    <section
        v-if="articles.length > 0"
        data-test="faq-suggestions"
        :aria-label="$t('portal.suggestions.heading')"
        :class="[
            'space-y-3 rounded-xl border p-4',
            {
                'border-blue-200 bg-blue-50/60 dark:border-blue-900 dark:bg-blue-950/20': !isConfirming,
                'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/20': isConfirming,
            },
        ]"
    >
        <h2 class="flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100">
            <iconify-icon icon="tabler:bulb" class="h-4 w-4" aria-hidden="true"></iconify-icon>
            {{ $t('portal.suggestions.heading') }}
        </h2>

        <ul class="space-y-2">
            <li v-for="article in articles" :key="article.id" data-test="faq-suggestion">
                <NuxtLink
                    :to="`/portal/faq?article=${article.slug}`"
                    target="_blank"
                    class="block rounded-lg bg-white px-3 py-2 text-sm shadow-sm hover:bg-slate-50 dark:bg-slate-900 dark:hover:bg-slate-800"
                >
                    <span class="font-medium text-blue-700 dark:text-blue-300">{{ article.title }}</span>
                    <span v-if="article.summary" class="mt-0.5 block text-xs text-slate-500">
                        {{ article.summary }}
                    </span>
                </NuxtLink>
            </li>
        </ul>

        <div v-if="isConfirming" class="space-y-2" role="alert" data-test="faq-confirm">
            <p class="text-sm font-medium text-amber-900 dark:text-amber-200">
                {{ $t('portal.suggestions.question') }}
            </p>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    data-test="faq-solved"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900"
                    @click="emit('solved')"
                >
                    {{ $t('portal.suggestions.solved') }}
                </button>
                <button
                    type="button"
                    data-test="faq-continue"
                    :disabled="isSubmitting"
                    class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-60"
                    @click="emit('continue')"
                >
                    {{ $t('portal.suggestions.continue') }}
                </button>
            </div>
        </div>
    </section>
</template>
