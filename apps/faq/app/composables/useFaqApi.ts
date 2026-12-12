import { createHttpClient, HttpError } from '@saas/ui';
import { useRuntimeConfig } from '#imports';
import { resolveApiBase, resolveTenantId, type FaqPublicConfig } from '../utils/faqLinks';
import {
    FaqApiError,
    type FaqArticle,
    type FaqArticleFilters,
    type FaqArticlePage,
    type FaqCategory,
} from '../utils/faqTypes';

export interface FaqApiOptions {
    apiBase: string;
    /** When null the header is omitted and the API resolves the tenant from the request host. */
    tenantId: string | null;
    fetchImpl?: typeof fetch;
}

export interface FaqApi {
    listCategories(): Promise<FaqCategory[]>;
    listArticles(filters?: FaqArticleFilters): Promise<FaqArticlePage>;
    getArticle(slug: string): Promise<FaqArticle>;
}

const TENANT_NOT_FOUND_CODE = 'TENANT_NOT_FOUND';
const PUBLIC_PREFIX = '/tenant/public/faq';

function extractFieldErrors(data: unknown): Record<string, string[]> {
    if (typeof data !== 'object' || data === null) {
        return {};
    }

    const errors = (data as Record<string, unknown>).errors;

    if (typeof errors !== 'object' || errors === null) {
        return {};
    }

    return errors as Record<string, string[]>;
}

export function mapFaqError(error: unknown): FaqApiError {
    if (error instanceof FaqApiError) {
        return error;
    }

    if (!(error instanceof HttpError)) {
        return new FaqApiError('network', 0, error instanceof Error ? error.message : 'Network error');
    }

    if (error.status === 404 && error.code === TENANT_NOT_FOUND_CODE) {
        return new FaqApiError('tenantNotFound', 404, error.message);
    }

    if (error.status === 404) {
        return new FaqApiError('notFound', 404, error.message);
    }

    if (error.status === 422) {
        return new FaqApiError('validation', 422, error.message, extractFieldErrors(error.data));
    }

    return new FaqApiError('server', error.status, error.message);
}

function normalizeCollection<T>(payload: unknown): T[] {
    if (typeof payload !== 'object' || payload === null) {
        return [];
    }

    const data = (payload as Record<string, unknown>).data;

    if (!Array.isArray(data)) {
        return [];
    }

    return data as T[];
}

export function createFaqApi(options: FaqApiOptions): FaqApi {
    const client = createHttpClient({
        baseUrl: options.apiBase,
        getToken: () => null,
        getTenantId: () => options.tenantId,
        onUnauthorized: () => undefined,
        onSubscriptionReadOnly: () => undefined,
        onSubscriptionWarning: () => undefined,
        fetchImpl: options.fetchImpl,
    });

    async function get<T>(path: string, query?: Record<string, string | number | undefined>): Promise<T> {
        try {
            return await client.get<T>(`${PUBLIC_PREFIX}${path}`, { authenticated: false, query });
        } catch (error) {
            throw mapFaqError(error);
        }
    }

    return {
        async listCategories() {
            return normalizeCollection<FaqCategory>(await get<unknown>('/categories'));
        },

        async listArticles(filters = {}) {
            const search = filters.search?.trim();
            const tag = filters.tag?.trim();
            const payload = await get<FaqArticlePage | null>('/articles', {
                search: search === '' ? undefined : search,
                category_id: filters.categoryId,
                tag: tag === '' ? undefined : tag,
                per_page: filters.perPage,
                page: filters.page,
            });

            return { data: normalizeCollection<FaqArticle>(payload), meta: payload?.meta };
        },

        async getArticle(slug) {
            const payload = await get<{ data: FaqArticle }>(`/articles/${encodeURIComponent(slug)}`);

            return payload.data;
        },
    };
}

export function useFaqApi(): FaqApi {
    const config = useRuntimeConfig().public as FaqPublicConfig;

    return createFaqApi({ apiBase: resolveApiBase(config), tenantId: resolveTenantId(config) });
}
