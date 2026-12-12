import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryAuthStorage, useSubscription } from '@saas/ui';
import middleware from '../middleware/auth.global';
import { navigateToMock } from './nuxtStubs';
import { configureSession, jsonResponse, meResponse, resetSharedState, signInAs } from './helpers';

type Middleware = (to: { path: string }, from: { path: string }) => Promise<unknown>;

const run = middleware as unknown as Middleware;

function visit(path: string): Promise<unknown> {
    return run({ path }, { path: '/' });
}

describe('auth.global route middleware', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        resetSharedState();
    });

    it('redirects an unauthenticated visitor to the login page', async () => {
        await visit('/agent');

        expect(navigateToMock).toHaveBeenCalledWith('/login');
    });

    it('lets an unauthenticated visitor open the login page without redirect loop', async () => {
        await visit('/login');

        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it.each([
        ['agent', '/agent'],
        ['admin', '/agent/admin/users'],
        ['technician', '/technician'],
        ['client', '/portal'],
    ])('allows the %s role to enter %s', async (role, path) => {
        await signInAs([role]);

        await visit(path);

        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it.each([
        ['agent', '/technician', '/agent'],
        ['agent', '/portal', '/agent'],
        ['agent', '/agent/admin/users', '/agent'],
        ['technician', '/agent', '/technician'],
        ['technician', '/portal', '/technician'],
        ['client', '/agent', '/portal'],
        ['client', '/technician', '/portal'],
    ])('redirects the %s role from %s to its own home %s', async (role, path, home) => {
        await signInAs([role]);

        await visit(path);

        expect(navigateToMock).toHaveBeenCalledWith(home);
    });

    it('sends an authenticated user away from the login page and the root to its home', async () => {
        await signInAs(['technician']);

        await visit('/login');
        await visit('/');

        expect(navigateToMock).toHaveBeenNthCalledWith(1, '/technician');
        expect(navigateToMock).toHaveBeenNthCalledWith(2, '/technician');
    });

    it('restores the user from the persisted token before deciding access', async () => {
        const storage = createMemoryAuthStorage();
        storage.write({ token: 'persisted', tenantId: null });
        const fetchImpl = vi.fn().mockResolvedValue(meResponse(['client']));
        configureSession(fetchImpl as unknown as typeof fetch, storage);

        await visit('/portal');

        expect(fetchImpl).toHaveBeenCalledTimes(1);
        expect(String(fetchImpl.mock.calls[0][0])).toBe('http://api.test/api/tenant/auth/me');
        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it('drops the session and redirects to login when the persisted tenant no longer exists', async () => {
        const storage = createMemoryAuthStorage();
        storage.write({ token: 'persisted', tenantId: 'gone' });
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(404, { error: 'TENANT_NOT_FOUND' }));
        configureSession(fetchImpl as unknown as typeof fetch, storage);

        await visit('/agent');

        expect(storage.read()).toBeNull();
        expect(navigateToMock).toHaveBeenCalledWith('/login');
    });

    it('logs out and redirects when the authenticated user has no known role', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(
                jsonResponse(200, {
                    token: 'tok',
                    token_type: 'Bearer',
                    tenant: { id: 'demo', name: 'Demo', status: 'active' },
                    user: {
                        id: 1,
                        name: 'X',
                        email: 'x@mail.com',
                        customer_id: null,
                        department_ids: [],
                        roles: ['ghost'],
                        permissions: [],
                    },
                })
            )
            .mockResolvedValue(jsonResponse(204, null));
        const { storage, session } = configureSession(fetchImpl as unknown as typeof fetch);
        await session.login({ email: 'x@mail.com', password: 'secret' });

        await visit('/agent');

        expect(session.isAuthenticated.value).toBe(false);
        expect(storage.read()).toBeNull();
        expect(navigateToMock).toHaveBeenCalledWith('/login');
    });

    it('keeps navigation working while the subscription is read-only', async () => {
        await signInAs(['agent']);
        useSubscription().setReadOnly(true);

        await visit('/agent');

        expect(navigateToMock).not.toHaveBeenCalled();
    });

    it('still blocks forbidden areas while the subscription is read-only', async () => {
        await signInAs(['agent']);
        useSubscription().setReadOnly(true);

        await visit('/portal');

        expect(navigateToMock).toHaveBeenCalledWith('/agent');
    });
});
