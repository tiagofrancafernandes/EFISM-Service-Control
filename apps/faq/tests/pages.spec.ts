import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import IndexPage from '../app/pages/index.vue';
import CategoryPage from '../app/pages/categories/[id].vue';
import ArticlePage from '../app/pages/articles/[slug].vue';
import { seoMetaCalls } from './stubs/imports';
import {
    categoriesPayload,
    installFakeFetch,
    makeArticle,
    mountPage,
    setPublicConfig,
    setRouteParams,
} from './helpers';

function resolve(value: unknown): unknown {
    if (typeof value === 'function') {
        return (value as () => unknown)();
    }

    return value;
}

beforeEach(() => {
    seoMetaCalls.length = 0;
    setPublicConfig({ apiBase: 'http://api.test/api', webUrl: 'https://app.example.com', tenantId: 'demo' });
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('home page', () => {
    it('lists categories and the latest articles', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [makeArticle(), makeArticle({ id: 11, slug: 'other' })] } },
        });

        const wrapper = await mountPage(IndexPage);

        expect(wrapper.findAll('[data-test="category-link"]')).toHaveLength(2);
        expect(wrapper.findAll('[data-test="article-link"]')).toHaveLength(2);
        expect(wrapper.findAll('h1')).toHaveLength(1);
        expect(wrapper.get('[data-test="ticket-cta-link"]').attributes('href')).toBe('https://app.example.com/portal');
    });

    it('shows the loading state while the requests are pending', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => new Promise(() => undefined))
        );

        const wrapper = await mountPage(IndexPage);

        expect(wrapper.findAll('[data-test="state-loading"]').length).toBeGreaterThan(0);
    });

    it('shows the empty state when nothing is published', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: { data: [] } },
            '/articles': { status: 200, body: { data: [] } },
        });

        const wrapper = await mountPage(IndexPage);

        expect(wrapper.findAll('[data-test="state-empty"]')).toHaveLength(2);
    });

    it('shows a retryable error state and recovers on retry', async () => {
        let failing = true;

        installFakeFetch({
            '/categories': () =>
                failing ? { status: 500, body: { message: 'boom' } } : { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [makeArticle()] } },
        });

        const wrapper = await mountPage(IndexPage);

        expect(wrapper.get('[data-test="state-error"]').attributes('role')).toBe('alert');

        failing = false;
        await wrapper.get('[data-test="state-retry"]').trigger('click');
        await flushPromises();

        expect(wrapper.findAll('[data-test="category-link"]')).toHaveLength(2);
    });

    it('explains a missing tenant without a retry button', async () => {
        installFakeFetch({
            '/categories': { status: 404, body: { message: 'x', error: 'TENANT_NOT_FOUND' } },
            '/articles': { status: 404, body: { message: 'x', error: 'TENANT_NOT_FOUND' } },
        });

        const wrapper = await mountPage(IndexPage);

        expect(wrapper.text()).toContain('Help center not found');
        expect(wrapper.find('[data-test="state-retry"]').exists()).toBe(false);
    });

    it('registers the seo meta tags in both languages', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: { data: [] } },
            '/articles': { status: 200, body: { data: [] } },
        });

        await mountPage(IndexPage);
        await mountPage(IndexPage, 'pt-BR');

        expect(resolve(seoMetaCalls[0].title)).toContain('Help center');
        expect(resolve(seoMetaCalls[1].title)).toContain('Central de ajuda');
        expect(resolve(seoMetaCalls[1].ogLocale)).toBe('pt_BR');
    });

    it('renders the texts in Portuguese', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: { data: [] } },
            '/articles': { status: 200, body: { data: [] } },
        });

        const wrapper = await mountPage(IndexPage, 'pt-BR');

        expect(wrapper.get('h1').text()).toBe('Como podemos ajudar?');
    });
});

describe('search', () => {
    beforeEach(() => {
        vi.useFakeTimers({ shouldAdvanceTime: true });
    });

    it('debounces typing into a single request', async () => {
        const { calls } = installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [makeArticle()], meta: { total: 1 } } },
        });

        const wrapper = await mountPage(IndexPage);
        const before = calls.length;
        const input = wrapper.get('[data-test="search-input"]');

        await input.setValue('se');
        await input.setValue('sen');
        await input.setValue('senha');
        await vi.advanceTimersByTimeAsync(200);

        expect(calls.length).toBe(before);

        await vi.advanceTimersByTimeAsync(400);
        await flushPromises();

        const searchCalls = calls.slice(before);

        expect(searchCalls).toHaveLength(1);
        expect(new URL(searchCalls[0].url).searchParams.get('search')).toBe('senha');
        expect(wrapper.get('[data-test="search-count"]').text()).toBe('1 article found');
        expect(wrapper.findAll('[data-test="article-link"]')).toHaveLength(1);
    });

    it('does not search for a single character', async () => {
        const { calls } = installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [] } },
        });

        const wrapper = await mountPage(IndexPage);
        const before = calls.length;

        await wrapper.get('[data-test="search-input"]').setValue('a');
        await vi.advanceTimersByTimeAsync(800);

        expect(calls.length).toBe(before);
        expect(wrapper.find('[data-test="search-results"]').exists()).toBe(false);
    });

    it('shows the no results state', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [] } },
        });

        const wrapper = await mountPage(IndexPage);

        await wrapper.get('[data-test="search-input"]').setValue('zzzz');
        await vi.advanceTimersByTimeAsync(500);
        await flushPromises();

        expect(wrapper.get('[data-test="state-empty"]').text()).toContain('No articles match "zzzz"');
    });

    it('shows a validation error from the API', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 422, body: { message: 'Invalid', errors: { search: ['bad'] } } },
        });

        const wrapper = await mountPage(IndexPage);

        await wrapper.get('[data-test="search-input"]').setValue('zzzz');
        await vi.advanceTimersByTimeAsync(500);
        await flushPromises();

        expect(wrapper.get('[data-test="state-error"]').text()).toContain('The search is not valid');
    });

    it('clears the search and returns to the categories', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [makeArticle()] } },
        });

        const wrapper = await mountPage(IndexPage);

        await wrapper.get('[data-test="search-input"]').setValue('senha');
        await vi.advanceTimersByTimeAsync(500);
        await flushPromises();

        expect(wrapper.find('[data-test="search-results"]').exists()).toBe(true);

        await wrapper.get('[data-test="search-clear"]').trigger('click');
        await flushPromises();

        expect(wrapper.find('[data-test="search-results"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="categories-section"]').exists()).toBe(true);
    });
});

describe('category page', () => {
    beforeEach(() => {
        setRouteParams({ id: '2' });
    });

    it('filters the articles by the category in the url and highlights it', async () => {
        const { calls } = installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [makeArticle()] } },
        });

        const wrapper = await mountPage(CategoryPage);
        const articleCall = calls.find((call) => call.url.includes('/articles'));

        expect(new URL(articleCall!.url).searchParams.get('category_id')).toBe('2');
        expect(wrapper.get('[data-test="category-title"]').text()).toBe('Billing');
        expect(wrapper.find('[aria-current="page"]').text()).toContain('Billing');
        expect(resolve(seoMetaCalls[0].title)).toBe('Billing | Help center');
    });

    it('links each category to its listing', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 200, body: { data: [] } },
        });

        const wrapper = await mountPage(CategoryPage);
        const hrefs = wrapper.findAll('[data-test="category-link"]').map((link) => link.attributes('href'));

        expect(hrefs).toEqual(['/categories/1', '/categories/2']);
        expect(wrapper.get('[data-test="state-empty"]').text()).toContain('No articles in this category yet');
    });

    it('shows the error state when the listing fails', async () => {
        installFakeFetch({
            '/categories': { status: 200, body: categoriesPayload },
            '/articles': { status: 500, body: { message: 'boom' } },
        });

        const wrapper = await mountPage(CategoryPage);

        expect(wrapper.get('[data-test="state-error"]').text()).toContain('could not load');
    });
});

describe('article page', () => {
    beforeEach(() => {
        setRouteParams({ slug: 'how-to-reset-your-password' });
    });

    it('renders the article with category, tags and seo', async () => {
        installFakeFetch({ '/articles/how-to-reset-your-password': { status: 200, body: { data: makeArticle() } } });

        const wrapper = await mountPage(ArticlePage);

        expect(wrapper.get('[data-test="article-title"]').text()).toBe('How to reset your password');
        expect(wrapper.get('[data-test="article-category-link"]').attributes('href')).toBe('/categories/1');
        expect(wrapper.get('strong').text()).toBe('Forgot password');
        expect(wrapper.findAll('[data-test="article-tag"]')).toHaveLength(1);
        expect(resolve(seoMetaCalls[0].title)).toBe('How to reset your password | Help center');
        expect(resolve(seoMetaCalls[0].description)).toBe('Step by step access recovery');
        expect(seoMetaCalls[0].ogType).toBe('article');
    });

    it('neutralizes an XSS payload coming from the API', async () => {
        installFakeFetch({
            '/articles/how-to-reset-your-password': {
                status: 200,
                body: {
                    data: makeArticle({
                        title: '<img src=x onerror=alert(1)>',
                        summary: '<script>alert(2)</script>',
                        content: '<script>alert(3)</script>\n\n[x](javascript:alert(4))',
                        tags: ['<svg onload=alert(5)>'],
                    }),
                },
            },
        });

        const wrapper = await mountPage(ArticlePage);
        const root = wrapper.element as HTMLElement;

        expect(root.querySelector('script')).toBeNull();
        expect(root.querySelector('img')).toBeNull();
        expect(root.querySelector('svg')).toBeNull();
        expect(root.querySelectorAll('[onerror], [onload]')).toHaveLength(0);
        expect(root.innerHTML).not.toContain('href="javascript');
    });

    it('shows the not found state on 404', async () => {
        installFakeFetch({
            '/articles/how-to-reset-your-password': { status: 404, body: { message: 'Article not found.' } },
        });

        const wrapper = await mountPage(ArticlePage);

        expect(wrapper.get('[data-test="state-empty"]').text()).toContain('Article not found');
        expect(resolve(seoMetaCalls[0].title)).toBe('Article not found | Help center');
    });

    it('shows a retryable error on 500', async () => {
        installFakeFetch({ '/articles/how-to-reset-your-password': { status: 500, body: { message: 'boom' } } });

        const wrapper = await mountPage(ArticlePage);

        expect(wrapper.get('[data-test="state-error"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="state-retry"]').exists()).toBe(true);
    });

    it('formats the update date with the active language', async () => {
        installFakeFetch({ '/articles/how-to-reset-your-password': { status: 200, body: { data: makeArticle() } } });

        const wrapper = await mountPage(ArticlePage, 'pt-BR');

        expect(wrapper.text()).toContain('Atualizado em');
        expect(wrapper.text()).toContain('dez');
    });
});
