import { describe, expect, it, vi } from 'vitest';
import { createFaqApi, mapFaqError } from '../app/composables/useFaqApi';
import { FaqApiError } from '../app/utils/faqTypes';
import { HttpError } from '@saas/ui';
import { categoriesPayload, installFakeFetch, makeArticle } from './helpers';

function makeApi(tenantId: string | null = null) {
    return createFaqApi({ apiBase: 'http://api.test/api/', tenantId });
}

describe('createFaqApi', () => {
    it('lists the categories from the public endpoint without credentials', async () => {
        const { calls } = installFakeFetch({
            '/tenant/public/faq/categories': { status: 200, body: categoriesPayload },
        });

        const categories = await makeApi().listCategories();

        expect(categories).toHaveLength(2);
        expect(calls[0].url).toBe('http://api.test/api/tenant/public/faq/categories');
        expect(calls[0].headers.Authorization).toBeUndefined();
    });

    it('sends the X-Tenant-ID header only when a tenant is configured', async () => {
        const { calls } = installFakeFetch({ '/categories': { status: 200, body: categoriesPayload } });

        await makeApi('demo_tenant').listCategories();
        await makeApi(null).listCategories();

        expect(calls[0].headers['X-Tenant-ID']).toBe('demo_tenant');
        expect(calls[1].headers['X-Tenant-ID']).toBeUndefined();
    });

    it('lists articles with the search, category and pagination filters', async () => {
        const { calls } = installFakeFetch({
            '/articles': { status: 200, body: { data: [makeArticle()], meta: { total: 1, current_page: 1 } } },
        });

        const page = await makeApi().listArticles({ search: ' senha ', categoryId: 3, tag: 'acesso', perPage: 5 });
        const url = new URL(calls[0].url);

        expect(page.data).toHaveLength(1);
        expect(page.meta?.total).toBe(1);
        expect(url.searchParams.get('search')).toBe('senha');
        expect(url.searchParams.get('category_id')).toBe('3');
        expect(url.searchParams.get('tag')).toBe('acesso');
        expect(url.searchParams.get('per_page')).toBe('5');
    });

    it('omits empty filters from the query string', async () => {
        const { calls } = installFakeFetch({ '/articles': { status: 200, body: { data: [] } } });

        await makeApi().listArticles({ search: '   ', tag: '' });

        expect(new URL(calls[0].url).search).toBe('');
    });

    it('returns an empty list when the API has no articles', async () => {
        installFakeFetch({ '/articles': { status: 200, body: { data: [] } } });

        const page = await makeApi().listArticles();

        expect(page.data).toEqual([]);
    });

    it('returns an empty list when the payload is malformed', async () => {
        installFakeFetch({ '/categories': { status: 200, body: { unexpected: true } } });

        await expect(makeApi().listCategories()).resolves.toEqual([]);
    });

    it('loads one article by slug and encodes the slug', async () => {
        const { calls } = installFakeFetch({
            '/articles/how-to-reset-your-password': { status: 200, body: { data: makeArticle() } },
        });

        const article = await makeApi().getArticle('how-to-reset-your-password');

        expect(article.title).toBe('How to reset your password');
        expect(calls[0].url).toContain('/articles/how-to-reset-your-password');
    });

    it('maps a 404 on an article to a notFound error', async () => {
        installFakeFetch({ '/articles/missing': { status: 404, body: { message: 'Article not found.' } } });

        await expect(makeApi().getArticle('missing')).rejects.toMatchObject({ kind: 'notFound', status: 404 });
    });

    it('maps TENANT_NOT_FOUND to a tenantNotFound error', async () => {
        installFakeFetch({
            '/categories': { status: 404, body: { message: 'Tenant not found.', error: 'TENANT_NOT_FOUND' } },
        });

        await expect(makeApi().listCategories()).rejects.toMatchObject({ kind: 'tenantNotFound' });
    });

    it('maps a 422 to a validation error with the field errors', async () => {
        installFakeFetch({
            '/articles': { status: 422, body: { message: 'Invalid.', errors: { search: ['Too long.'] } } },
        });

        const error = await makeApi()
            .listArticles({ search: 'x' })
            .catch((caught: unknown) => caught as FaqApiError);

        expect(error.kind).toBe('validation');
        expect(error.fieldErrors.search).toEqual(['Too long.']);
    });

    it('maps a 500 to a server error', async () => {
        installFakeFetch({ '/articles': { status: 500, body: { message: 'Server error.' } } });

        await expect(makeApi().listArticles()).rejects.toMatchObject({ kind: 'server', status: 500 });
    });

    it('maps a network failure to a network error', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => {
                throw new TypeError('Failed to fetch');
            })
        );

        await expect(makeApi().listCategories()).rejects.toMatchObject({ kind: 'network', status: 0 });
    });
});

describe('mapFaqError', () => {
    it('keeps an existing FaqApiError untouched', () => {
        const original = new FaqApiError('server', 503, 'down');

        expect(mapFaqError(original)).toBe(original);
    });

    it('maps an unknown HTTP status to a server error', () => {
        expect(mapFaqError(new HttpError(429, 'Too many', null, null)).kind).toBe('server');
    });
});
