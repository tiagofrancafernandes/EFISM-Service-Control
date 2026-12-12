import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AUTH_STORAGE_KEY, LOGIN_PATH, useAuthSession } from '@saas/ui';
import authPlugin from '../plugins/auth';
import { navigateToMock, routerState } from './nuxtStubs';
import { jsonResponse, resetSharedState } from './helpers';

const originalFetch = globalThis.fetch;
const runPlugin = authPlugin as unknown as () => void;

describe('auth plugin (token persistence and restoration on boot)', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        window.localStorage.clear();
        routerState.currentRoute.value.path = '/agent';
        resetSharedState();
    });

    afterEach(() => {
        vi.stubGlobal('fetch', originalFetch);
    });

    it('starts unauthenticated when nothing is persisted', () => {
        runPlugin();

        const session = useAuthSession();

        expect(session.isAuthenticated.value).toBe(false);
        expect(session.token.value).toBeNull();
    });

    it('hydrates the token and tenant from localStorage and restores the user on demand', async () => {
        window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify({ token: 'persisted', tenantId: 'demo' }));
        const fetchMock = vi.fn().mockResolvedValue(
            jsonResponse(200, {
                tenant: { id: 'demo', name: 'Demo', status: 'active' },
                user: {
                    id: 1,
                    name: 'Jane',
                    email: 'j@mail.com',
                    customer_id: null,
                    department_ids: [],
                    roles: ['agent'],
                    permissions: [],
                },
            })
        );
        vi.stubGlobal('fetch', fetchMock);

        runPlugin();

        const session = useAuthSession();

        expect(session.isAuthenticated.value).toBe(true);
        expect(session.tenantId.value).toBe('demo');
        expect(session.user.value).toBeNull();

        await expect(session.restoreSession()).resolves.toBe(true);

        const [url, init] = fetchMock.mock.calls[0];

        expect(String(url)).toBe('http://api.test/api/tenant/auth/me');
        expect(init.headers.Authorization).toBe('Bearer persisted');
        expect(init.headers['X-Tenant-ID']).toBe('demo');
        expect(session.role.value).toBe('agent');
    });

    it('discards a corrupted persisted payload', () => {
        window.localStorage.setItem(AUTH_STORAGE_KEY, '{not json');

        runPlugin();

        expect(useAuthSession().isAuthenticated.value).toBe(false);
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();
    });

    it('redirects to login and clears storage when the API answers 401', async () => {
        window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify({ token: 'expired', tenantId: null }));
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' })));
        runPlugin();

        await useAuthSession().restoreSession();

        expect(useAuthSession().isAuthenticated.value).toBe(false);
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();
        expect(navigateToMock).toHaveBeenCalledWith(LOGIN_PATH);
    });

    it('does not navigate again when the expired session happens on the login page', async () => {
        window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify({ token: 'expired', tenantId: null }));
        routerState.currentRoute.value.path = LOGIN_PATH;
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' })));
        runPlugin();

        await useAuthSession().restoreSession();

        expect(navigateToMock).not.toHaveBeenCalled();
    });
});
