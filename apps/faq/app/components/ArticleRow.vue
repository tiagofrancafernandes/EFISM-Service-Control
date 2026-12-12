<script setup lang="ts">
import type { FaqArticle } from '../utils/faqTypes';

interface Props {
    article: FaqArticle;
}

defineProps<Props>();
</script>

<template>
    <li>
        <NuxtLink
            :to="`/articles/${article.slug}`"
            class="focus-ring group block rounded-lg border border-slate-200 p-5 transition hover:border-blue-400 hover:bg-slate-50"
            data-test="article-link"
        >
            <span v-if="article.category" class="text-xs font-medium text-blue-800" data-test="article-category">
                {{ article.category.name }}
            </span>
            <span class="mt-1 block text-lg font-semibold text-slate-900 group-hover:text-blue-800">
                {{ article.title }}
            </span>
            <span v-if="article.summary" class="mt-1.5 line-clamp-2 block text-sm text-slate-700">
                {{ article.summary }}
            </span>
        </NuxtLink>
    </li>
</template>
