import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { AUTH_STORAGE_KEY, createBrowserAuthStorage } from '@saas/ui';
import AccountActions from '../components/AccountActions.vue';
import { navigateToMock } from './nuxtStubs';
import { configureSession, jsonResponse, loginResponse, mountWithApp, resetSharedState } from './helpers';

async function clickLogout(wrapper: ReturnType<typeof mountWithApp>): Promise<void> {
    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Sign out');

    await button?.trigger('click');
    await flushPromises();
}

describe('logout flow', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        window.localStorage.clear();
        resetSharedState();
    });

    it('revokes the token, clears the persisted session and redirects to login', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(loginResponse(['agent']))
            .mockResolvedValueOnce(jsonResponse(200, { message: 'ok' }));
        const storage = createBrowserAuthStorage(window.localStorage);
        const { session } = configureSession(fetchImpl as unknown as typeof fetch, storage);
        await session.login({ email: 'jane@mail.com', password: 'secret', tenantId: 'demo' });
        const wrapper = mountWithApp(AccountActions);

        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).not.toBeNull();

        await clickLogout(wrapper);

        const [url, init] = fetchImpl.mock.calls[1];

        expect(String(url)).toBe('http://api.test/api/tenant/auth/logout');
        expect(init.headers.Authorization).toBe('Bearer tok-123');
        expect(session.isAuthenticated.value).toBe(false);
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();
        expect(navigateToMock).toHaveBeenCalledWith('/login');
    });

    it('still clears the local session when the API call fails', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(loginResponse(['client']))
            .mockRejectedValueOnce(new TypeError('offline'));
        const storage = createBrowserAuthStorage(window.localStorage);
        const { session } = configureSession(fetchImpl as unknown as typeof fetch, storage);
        await session.login({ email: 'jane@mail.com', password: 'secret' });
        const wrapper = mountWithApp(AccountActions);

        await clickLogout(wrapper);

        expect(session.isAuthenticated.value).toBe(false);
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();
        expect(navigateToMock).toHaveBeenCalledWith('/login');
    });
});
