<script setup lang="ts">
import type { FaqCategory } from '../utils/faqTypes';

interface Props {
    categories: FaqCategory[];
    activeId?: number | null;
}

withDefaults(defineProps<Props>(), {
    activeId: null,
});
</script>

<template>
    <nav :aria-label="$t('a11y.categories')">
        <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200">
            <li v-for="category in categories" :key="category.id">
                <NuxtLink
                    :to="`/categories/${category.id}`"
                    :aria-current="activeId === category.id ? 'page' : undefined"
                    :class="[
                        'focus-ring flex items-center justify-between gap-3 px-4 py-3.5 text-sm transition',
                        {
                            'bg-slate-900 font-semibold text-white': activeId === category.id,
                            'text-slate-900 hover:bg-slate-50': activeId !== category.id,
                        },
                    ]"
                    data-test="category-link"
                >
                    <span class="font-medium">{{ category.name }}</span>
                    <span
                        :class="{
                            'text-slate-200': activeId === category.id,
                            'text-slate-600': activeId !== category.id,
                        }"
                    >
                        {{ $t('category.articles', { count: category.articles_count }, category.articles_count) }}
                    </span>
                </NuxtLink>
            </li>
        </ul>
    </nav>
</template>
