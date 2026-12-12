<script setup lang="ts">
import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from '#imports';
import ArticleBody from '../../components/ArticleBody.vue';
import ErrorState from '../../components/ErrorState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TicketCta from '../../components/TicketCta.vue';
import { useFaqApi } from '../../composables/useFaqApi';
import { useFaqSeo } from '../../composables/useFaqSeo';
import { useRemote } from '../../composables/useRemote';

const { t, locale } = useI18n();
const route = useRoute();
const api = useFaqApi();

const slug = computed(() => String(route.params.slug));
const article = useRemote(() => api.getArticle(slug.value));

const isNotFound = computed(() => article.error.value?.kind === 'notFound');

const formattedDate = computed(() => {
    const raw = article.data.value?.updated_at ?? article.data.value?.published_at;

    if (!raw) {
        return '';
    }

    return new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(raw));
});

useFaqSeo({
    title: () => {
        if (isNotFound.value) {
            return t('seo.notFoundTitle');
        }

        return article.data.value ? `${article.data.value.title} | ${t('app.title')}` : t('app.title');
    },
    description: () => {
        return article.data.value?.summary || t('seo.articleFallbackDescription');
    },
    type: 'article',
});

onMounted(() => {
    void article.load();
});

watch(slug, () => {
    void article.load();
});
</script>

<template>
    <div class="mx-auto max-w-3xl px-5 py-8 sm:py-10">
        <nav :aria-label="$t('a11y.breadcrumb')" class="mb-6 text-sm">
            <NuxtLink to="/" class="focus-ring inline-flex items-center gap-1.5 text-blue-800 hover:underline">
                <iconify-icon icon="tabler:arrow-left" class="h-4 w-4 text-base"></iconify-icon>
                {{ $t('article.backToList') }}
            </NuxtLink>
        </nav>

        <StateBlock v-if="article.status.value === 'loading' || article.status.value === 'idle'" variant="loading" />

        <StateBlock
            v-else-if="isNotFound"
            variant="empty"
            :title="$t('article.notFoundTitle')"
            :hint="$t('article.notFoundHint')"
        />

        <ErrorState v-else-if="article.error.value" :error="article.error.value" @retry="article.load" />

        <article v-else-if="article.data.value" data-test="article">
            <header class="border-b border-slate-200 pb-6">
                <NuxtLink
                    v-if="article.data.value.category"
                    :to="`/categories/${article.data.value.category.id}`"
                    class="focus-ring text-sm font-medium text-blue-800 hover:underline"
                    data-test="article-category-link"
                >
                    {{ article.data.value.category.name }}
                </NuxtLink>
                <h1 class="mt-2 text-3xl font-bold tracking-tight" data-test="article-title">
                    {{ article.data.value.title }}
                </h1>
                <p v-if="article.data.value.summary" class="mt-3 text-lg text-slate-700">
                    {{ article.data.value.summary }}
                </p>
                <p v-if="formattedDate" class="mt-4 text-sm text-slate-600">
                    {{ $t('article.updatedAt', { date: formattedDate }) }}
                </p>
            </header>

            <div class="py-8">
                <ArticleBody :content="article.data.value.content" />
            </div>

            <footer v-if="article.data.value.tags?.length" class="border-t border-slate-200 pt-5">
                <h2 class="sr-only">{{ $t('article.tags') }}</h2>
                <ul class="flex flex-wrap gap-2">
                    <li
                        v-for="tag in article.data.value.tags"
                        :key="tag"
                        class="rounded-md bg-slate-100 px-2.5 py-1 text-xs text-slate-700"
                        data-test="article-tag"
                    >
                        #{{ tag }}
                    </li>
                </ul>
            </footer>
        </article>

        <div class="mt-12">
            <TicketCta />
        </div>
    </div>
</template>
