<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import ErrorNotice from '../../components/ErrorNotice.vue';
import PaginationBar from '../../components/PaginationBar.vue';
import { usePortalApi } from '../../composables/usePortalApi';
import { usePortalFaq } from '../../composables/usePortalFaq';
import type { FaqArticle } from '../../types/api';
import { mapApiError, type MappedApiError } from '../../utils/apiError';

definePageMeta({ layout: 'client' });

const route = useRoute();
const { t } = useI18n();

const api = usePortalApi();
const faq = usePortalFaq(api);

const openArticle = ref<FaqArticle | null>(null);
const articleError = ref<MappedApiError | null>(null);

async function open(slug: string): Promise<void> {
    articleError.value = null;

    try {
        openArticle.value = await api.faqArticle(slug);
    } catch (caught) {
        openArticle.value = null;
        articleError.value = mapApiError(caught);
    }
}

function close(): void {
    openArticle.value = null;
}

onMounted(async () => {
    await Promise.all([faq.load(), faq.loadCategories()]);

    const slug = route.query.article;

    if (typeof slug === 'string' && slug !== '') {
        await open(slug);
    }
});
</script>

<template>
    <section class="space-y-4">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('portal.faq.title') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $t('portal.faq.subtitle') }}</p>
        </header>

        <form class="app-card grid gap-3 p-4 sm:grid-cols-3" role="search" @submit.prevent>
            <div class="space-y-1 sm:col-span-2">
                <label for="faq-search" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                    {{ $t('portal.faq.search') }}
                </label>
                <input
                    id="faq-search"
                    type="search"
                    class="app-input"
                    :value="faq.search.value"
                    :placeholder="$t('portal.faq.searchPlaceholder')"
                    @change="faq.apply({ search: ($event.target as HTMLInputElement).value })"
                />
            </div>
            <div v-if="faq.categories.value.length > 0" class="space-y-1">
                <label for="faq-category" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
                    {{ $t('portal.faq.category') }}
                </label>
                <select
                    id="faq-category"
                    class="app-input"
                    :value="faq.categoryId.value"
                    @change="faq.apply({ categoryId: ($event.target as HTMLSelectElement).value })"
                >
                    <option value="">{{ $t('portal.filters.all') }}</option>
                    <option v-for="category in faq.categories.value" :key="category.id" :value="category.id">
                        {{ category.name }} ({{ category.articles_count }})
                    </option>
                </select>
            </div>
        </form>

        <ErrorNotice :error="faq.error.value" />
        <ErrorNotice :error="articleError" />

        <article v-if="openArticle" data-test="faq-article" class="app-card space-y-3 p-4 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-lg font-bold break-words text-slate-900 dark:text-slate-100">
                    {{ openArticle.title }}
                </h2>
                <button
                    type="button"
                    data-test="faq-close"
                    class="rounded p-1 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                    :aria-label="t('common.close')"
                    @click="close"
                >
                    <iconify-icon icon="tabler:x" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                </button>
            </div>
            <p class="text-sm whitespace-pre-wrap text-slate-700 dark:text-slate-300">{{ openArticle.content }}</p>
            <NuxtLink
                to="/portal/tickets/new"
                class="inline-flex items-center gap-1 text-sm font-medium text-blue-700 hover:underline dark:text-blue-300"
            >
                {{ $t('portal.faq.stillNeedHelp') }}
            </NuxtLink>
        </article>

        <p v-if="faq.isLoading.value" role="status" class="py-8 text-center text-sm text-slate-500">
            {{ $t('common.loading') }}
        </p>

        <div
            v-else-if="faq.hasLoaded.value && !faq.error.value && faq.articles.value.length === 0"
            data-test="faq-empty"
            class="app-card flex flex-col items-center gap-2 px-4 py-12 text-center"
        >
            <iconify-icon icon="tabler:help-off" class="h-10 w-10 text-slate-300" aria-hidden="true"></iconify-icon>
            <p class="font-medium text-slate-700 dark:text-slate-200">{{ $t('portal.faq.empty') }}</p>
        </div>

        <ul v-else class="grid gap-3">
            <li v-for="article in faq.articles.value" :key="article.id" data-test="faq-item">
                <button
                    type="button"
                    class="app-card block w-full space-y-1 p-4 text-left transition hover:border-blue-300 hover:shadow-md"
                    @click="open(article.slug)"
                >
                    <span class="block font-semibold text-slate-900 dark:text-slate-100">{{ article.title }}</span>
                    <span v-if="article.summary" class="block text-sm text-slate-500">{{ article.summary }}</span>
                    <span v-if="article.category" class="block text-xs text-blue-700 dark:text-blue-300">
                        {{ article.category.name }}
                    </span>
                </button>
            </li>
        </ul>

        <PaginationBar :meta="faq.meta.value" @change="faq.goToPage" />
    </section>
</template>
