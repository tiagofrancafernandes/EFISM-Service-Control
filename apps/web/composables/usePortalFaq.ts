import { ref } from 'vue';
import type { FaqArticle, FaqCategory, Paginated, PaginationMeta } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import type { QueryValue } from '../utils/ticketQuery';

export const FAQ_PER_PAGE = 10;

export interface FaqApi {
    faqArticles(query: Record<string, QueryValue>): Promise<Paginated<FaqArticle>>;
    faqCategories(): Promise<{ data: FaqCategory[] }>;
}

/**
 * Published help articles: search, category filter and pagination. Only the latest response is applied.
 */
export function usePortalFaq(api: FaqApi) {
    const articles = ref<FaqArticle[]>([]);
    const categories = ref<FaqCategory[]>([]);
    const meta = ref<PaginationMeta | null>(null);
    const search = ref('');
    const categoryId = ref('');
    const page = ref(1);
    const isLoading = ref(false);
    const hasLoaded = ref(false);
    const error = ref<MappedApiError | null>(null);

    let latestRequest = 0;

    async function load(): Promise<void> {
        const requestId = ++latestRequest;
        const query: Record<string, QueryValue> = { page: page.value, per_page: FAQ_PER_PAGE };

        if (search.value.trim() !== '') {
            query.search = search.value.trim();
        }

        if (categoryId.value !== '') {
            query.category_id = Number(categoryId.value);
        }

        isLoading.value = true;
        error.value = null;

        try {
            const response = await api.faqArticles(query);

            if (requestId !== latestRequest) {
                return;
            }

            articles.value = response.data;
            meta.value = response.meta;
        } catch (caught) {
            if (requestId !== latestRequest) {
                return;
            }

            error.value = mapApiError(caught);
            articles.value = [];
            meta.value = null;
        } finally {
            if (requestId === latestRequest) {
                isLoading.value = false;
                hasLoaded.value = true;
            }
        }
    }

    async function loadCategories(): Promise<void> {
        try {
            categories.value = (await api.faqCategories()).data;
        } catch {
            categories.value = [];
        }
    }

    async function apply(patch: { search?: string; categoryId?: string }): Promise<void> {
        search.value = patch.search ?? search.value;
        categoryId.value = patch.categoryId ?? categoryId.value;
        page.value = 1;

        await load();
    }

    async function goToPage(target: number): Promise<void> {
        const lastPage = meta.value?.last_page ?? 1;

        if (target < 1 || target > lastPage || target === page.value) {
            return;
        }

        page.value = target;

        await load();
    }

    return {
        articles,
        categories,
        meta,
        search,
        categoryId,
        page,
        isLoading,
        hasLoaded,
        error,
        load,
        loadCategories,
        apply,
        goToPage,
    };
}
