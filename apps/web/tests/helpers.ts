import { vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import { defineComponent, h, type Component } from 'vue';
import {
    configureAuthSession,
    createMemoryAuthStorage,
    useAuthSession,
    useSubscription,
    type AuthStorage,
    type AuthUser,
    type UserRole,
} from '@saas/ui';
import en from '../i18n/locales/en.json';

export const API_BASE_URL = 'http://api.test';

export const tenantPayload = { id: 'demo', name: 'Demo', status: 'active' };

export function makeUser(roles: string[], name = 'Jane Doe'): AuthUser {
    return { id: 1, name, email: 'jane@mail.com', customer_id: null, department_ids: [], roles, permissions: [] };
}

export function jsonResponse(status: number, body: unknown, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), { status, headers });
}

export function loginResponse(roles: string[]): Response {
    return jsonResponse(200, { token: 'tok-123', token_type: 'Bearer', tenant: tenantPayload, user: makeUser(roles) });
}

export function meResponse(roles: string[]): Response {
    return jsonResponse(200, { tenant: tenantPayload, user: makeUser(roles) });
}

export function configureSession(fetchImpl: typeof fetch, storage: AuthStorage = createMemoryAuthStorage()) {
    const onSessionExpired = vi.fn();

    configureAuthSession({ apiBaseUrl: API_BASE_URL, storage, fetchImpl, onSessionExpired });

    return { storage, onSessionExpired, session: useAuthSession() };
}

/**
 * Starts an authenticated session for the given roles and returns the shared session API.
 */
export async function signInAs(roles: string[], fetchImpl?: typeof fetch) {
    const fetchMock = fetchImpl ?? (vi.fn().mockResolvedValue(loginResponse(roles)) as unknown as typeof fetch);
    const context = configureSession(fetchMock);

    await context.session.login({ email: 'jane@mail.com', password: 'secret' });

    return context;
}

export function resetSharedState(): void {
    useSubscription().setReadOnly(false);
    useSubscription().setWarning('');
    configureSession(vi.fn() as unknown as typeof fetch);
}

export function createTestI18n() {
    return createI18n({ legacy: false, locale: 'en', fallbackLocale: 'en', messages: { en } });
}

/** Renders NuxtLink as a plain anchor so the menu targets can be asserted. */
export const NuxtLinkStub = defineComponent({
    props: { to: { type: String, required: true } },
    setup(props, { slots }) {
        return () => h('a', { href: props.to, 'data-test': 'nav-link' }, slots.default?.());
    },
});

export function mountWithApp(
    component: Component,
    options: { props?: Record<string, unknown>; components?: Record<string, Component> } = {}
) {
    return mount(component, {
        props: options.props,
        global: {
            plugins: [createTestI18n()],
            components: { NuxtLink: NuxtLinkStub, ...options.components },
        },
    });
}

export type { UserRole };
