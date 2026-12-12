import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import { defineComponent, h, type Component } from 'vue';
import { vi } from 'vitest';
import en from '../i18n/locales/en.json';
import ptBR from '../i18n/locales/pt-BR.json';
import { routeState, runtimeConfigState } from './stubs/imports';

export interface FakeResponse {
    status: number;
    body: unknown;
}

export interface FakeFetchCall {
    url: string;
    headers: Record<string, string>;
}

export const NuxtLinkStub = defineComponent({
    name: 'NuxtLink',
    props: { to: { type: String, required: true } },
    setup(props, { slots, attrs }) {
        return () => h('a', { ...attrs, href: props.to }, slots.default?.());
    },
});

export function createTestI18n(locale = 'en') {
    return createI18n({
        legacy: false,
        locale,
        fallbackLocale: 'en',
        messages: { en, 'pt-BR': ptBR },
    });
}

export function setPublicConfig(config: Record<string, unknown>): void {
    runtimeConfigState.public = { ...config };
}

export function setRouteParams(params: Record<string, string>): void {
    routeState.params = { ...params };
}

export function jsonResponse(status: number, body: unknown): Response {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

/**
 * Installs a global fetch that answers by URL path (longest matching key wins) and records every call.
 */
export function installFakeFetch(routes: Record<string, FakeResponse | (() => FakeResponse)>) {
    const calls: FakeFetchCall[] = [];

    const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = String(input);
        const path = url.split('?')[0];
        const key = Object.keys(routes)
            .filter((candidate) => path.endsWith(candidate))
            .sort((a, b) => b.length - a.length)[0];

        calls.push({ url, headers: { ...((init?.headers as Record<string, string>) ?? {}) } });

        if (key === undefined) {
            return jsonResponse(404, { message: 'Not found.' });
        }

        const route = routes[key];
        const resolved = typeof route === 'function' ? route() : route;

        return jsonResponse(resolved.status, resolved.body);
    });

    vi.stubGlobal('fetch', fetchMock);

    return { calls, fetchMock };
}

export async function mountPage(component: Component, locale = 'en'): Promise<VueWrapper> {
    const wrapper = mount(component, {
        global: {
            plugins: [createTestI18n(locale)],
            components: { NuxtLink: NuxtLinkStub },
        },
    });

    await flushPromises();

    return wrapper;
}

export const categoriesPayload = {
    data: [
        { id: 1, name: 'Access', articles_count: 2 },
        { id: 2, name: 'Billing', articles_count: 1 },
    ],
};

export function makeArticle(overrides: Record<string, unknown> = {}) {
    return {
        id: 10,
        title: 'How to reset your password',
        slug: 'how-to-reset-your-password',
        summary: 'Step by step access recovery',
        content: 'Open the login screen and choose **Forgot password**.',
        category_id: 1,
        category: { id: 1, name: 'Access' },
        tags: ['password'],
        published_at: '2026-12-01T10:00:00+00:00',
        updated_at: '2026-12-02T10:00:00+00:00',
        views_count: 3,
        ...overrides,
    };
}
