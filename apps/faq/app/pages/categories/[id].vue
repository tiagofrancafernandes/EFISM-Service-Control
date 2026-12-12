<script setup lang="ts">
import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from '#imports';
import ArticleRow from '../../components/ArticleRow.vue';
import CategoryList from '../../components/CategoryList.vue';
import ErrorState from '../../components/ErrorState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TicketCta from '../../components/TicketCta.vue';
import { useFaqApi } from '../../composables/useFaqApi';
import { useFaqSeo } from '../../composables/useFaqSeo';
import { useRemote } from '../../composables/useRemote';

const { t } = useI18n();
const route = useRoute();
const api = useFaqApi();

const categoryId = computed(() => Number(route.params.id));
const categories = useRemote(() => api.listCategories());
const articles = useRemote(() => api.listArticles({ categoryId: categoryId.value, perPage: 50 }));

const currentCategory = computed(() => {
    return categories.data.value?.find((category) => category.id === categoryId.value) ?? null;
});

const categoryName = computed(() => currentCategory.value?.name ?? t('category.unknown'));

useFaqSeo({
    title: () => t('seo.categoryTitle', { category: categoryName.value }),
    description: () => t('seo.categoryDescription', { category: categoryName.value }),
});

onMounted(() => {
    void categories.load();
    void articles.load();
});

watch(categoryId, () => {
    void articles.load();
});
</script>

<template>
    <div class="mx-auto max-w-5xl px-5 py-8 sm:py-10">
        <nav :aria-label="$t('a11y.breadcrumb')" class="mb-6 text-sm">
            <NuxtLink to="/" class="focus-ring inline-flex items-center gap-1.5 text-blue-800 hover:underline">
                <iconify-icon icon="tabler:arrow-left" class="h-4 w-4 text-base"></iconify-icon>
                {{ $t('category.back') }}
            </NuxtLink>
        </nav>

        <div class="grid gap-10 lg:grid-cols-[18rem_1fr]">
            <aside v-if="categories.data.value?.length" class="order-2 lg:order-1">
                <CategoryList :categories="categories.data.value" :active-id="categoryId" />
            </aside>

            <section class="order-1 lg:order-2" aria-labelledby="category-title">
                <h1
                    id="category-title"
                    class="text-2xl font-bold tracking-tight sm:text-3xl"
                    data-test="category-title"
                >
                    {{ categoryName }}
                </h1>

                <div class="mt-6">
                    <StateBlock v-if="articles.status.value === 'loading'" variant="loading" />

                    <ErrorState
                        v-else-if="articles.status.value === 'error' && articles.error.value"
                        :error="articles.error.value"
                        @retry="articles.load"
                    />

                    <StateBlock
                        v-else-if="articles.status.value === 'success' && !articles.data.value?.data.length"
                        variant="empty"
                        :title="$t('category.empty')"
                        :hint="$t('category.emptyHint')"
                    />

                    <ul v-else-if="articles.status.value === 'success' && articles.data.value" class="space-y-3">
                        <ArticleRow v-for="article in articles.data.value.data" :key="article.id" :article="article" />
                    </ul>
                </div>
            </section>
        </div>

        <div class="mt-12">
            <TicketCta />
        </div>
    </div>
</template>
