<script setup lang="ts">
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import ArticleRow from '../components/ArticleRow.vue';
import CategoryList from '../components/CategoryList.vue';
import ErrorState from '../components/ErrorState.vue';
import SearchBox from '../components/SearchBox.vue';
import StateBlock from '../components/StateBlock.vue';
import TicketCta from '../components/TicketCta.vue';
import { useFaqApi } from '../composables/useFaqApi';
import { useFaqSearch } from '../composables/useFaqSearch';
import { useFaqSeo } from '../composables/useFaqSeo';
import { useRemote } from '../composables/useRemote';

const { t } = useI18n();
const api = useFaqApi();

useFaqSeo({
    title: () => t('seo.title'),
    description: () => t('seo.description'),
});

const search = useFaqSearch(api);
const categories = useRemote(() => api.listCategories());
const latest = useRemote(() => api.listArticles({ perPage: 6 }));

onMounted(() => {
    void categories.load();
    void latest.load();
});
</script>

<template>
    <div>
        <section class="bg-ink-grid text-white" data-test="hero">
            <div class="mx-auto max-w-5xl px-5 pt-12 pb-14 sm:pt-16 sm:pb-20">
                <h1 class="max-w-xl text-3xl font-bold tracking-tight sm:text-4xl">{{ $t('home.title') }}</h1>
                <p class="mt-3 max-w-xl text-base text-slate-200">{{ $t('home.subtitle') }}</p>
                <div class="mt-8 max-w-2xl">
                    <SearchBox v-model="search.query.value" />
                </div>
            </div>
        </section>

        <div class="mx-auto max-w-5xl px-5 py-10 sm:py-12">
            <section v-if="search.isSearching.value" :aria-label="$t('a11y.searchResults')" data-test="search-results">
                <h2 class="text-xl font-semibold">
                    {{ $t('search.results', { query: search.debouncedQuery.value }) }}
                </h2>

                <div class="mt-5" aria-live="polite">
                    <StateBlock v-if="search.status.value === 'loading'" variant="loading" />

                    <ErrorState
                        v-else-if="search.status.value === 'error' && search.error.value"
                        :error="search.error.value"
                        @retry="search.retry"
                    />

                    <StateBlock
                        v-else-if="search.status.value === 'success' && search.results.value.length === 0"
                        variant="empty"
                        :title="$t('search.noResultsTitle', { query: search.debouncedQuery.value })"
                        :hint="$t('search.noResultsHint')"
                    />

                    <template v-else-if="search.status.value === 'success'">
                        <p class="mb-3 text-sm text-slate-700" data-test="search-count">
                            {{ $t('search.count', { count: search.total.value }, search.total.value) }}
                        </p>
                        <ul class="space-y-3">
                            <ArticleRow v-for="article in search.results.value" :key="article.id" :article="article" />
                        </ul>
                    </template>
                </div>
            </section>

            <div v-else class="grid gap-10 lg:grid-cols-[18rem_1fr]">
                <section aria-labelledby="categories-title" data-test="categories-section">
                    <h2 id="categories-title" class="mb-4 text-lg font-semibold">{{ $t('home.browseCategories') }}</h2>

                    <StateBlock v-if="categories.status.value === 'loading'" variant="loading" />

                    <ErrorState
                        v-else-if="categories.status.value === 'error' && categories.error.value"
                        :error="categories.error.value"
                        @retry="categories.load"
                    />

                    <StateBlock
                        v-else-if="categories.status.value === 'success' && !categories.data.value?.length"
                        variant="empty"
                        :title="$t('state.emptyTitle')"
                        :hint="$t('state.emptyHint')"
                    />

                    <CategoryList
                        v-else-if="categories.status.value === 'success' && categories.data.value"
                        :categories="categories.data.value"
                    />
                </section>

                <section aria-labelledby="latest-title" data-test="latest-section">
                    <h2 id="latest-title" class="mb-4 text-lg font-semibold">{{ $t('home.latest') }}</h2>

                    <StateBlock v-if="latest.status.value === 'loading'" variant="loading" />

                    <ErrorState
                        v-else-if="latest.status.value === 'error' && latest.error.value"
                        :error="latest.error.value"
                        @retry="latest.load"
                    />

                    <StateBlock
                        v-else-if="latest.status.value === 'success' && !latest.data.value?.data.length"
                        variant="empty"
                        :title="$t('state.emptyTitle')"
                        :hint="$t('state.emptyHint')"
                    />

                    <ul v-else-if="latest.status.value === 'success' && latest.data.value" class="space-y-3">
                        <ArticleRow v-for="article in latest.data.value.data" :key="article.id" :article="article" />
                    </ul>
                </section>
            </div>

            <div class="mt-12">
                <TicketCta />
            </div>
        </div>
    </div>
</template>
