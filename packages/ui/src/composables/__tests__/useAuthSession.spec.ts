import { describe, it, expect, vi, beforeEach } from 'vitest';
import { configureAuthSession, useAuthSession } from '../useAuthSession';
import { useSubscription } from '../useSubscription';
import { createMemoryAuthStorage } from '../../auth/tokenStorage';
import type { AuthUser } from '../../auth/types';

function makeUser(roles: string[], permissions: string[] = []): AuthUser {
    return { id: 1, name: 'Jane', email: 'jane@mail.com', customer_id: null, department_ids: [], roles, permissions };
}

function jsonResponse(status: number, body: unknown, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), { status, headers });
}

const tenant = { id: 'demo', name: 'Demo', status: 'active' };

describe('useAuthSession', () => {
    const onSessionExpired = vi.fn();

    function setup(fetchImpl: typeof fetch, storage = createMemoryAuthStorage()) {
        configureAuthSession({ apiBaseUrl: 'http://api.test', storage, fetchImpl, onSessionExpired });

        return { storage, session: useAuthSession() };
    }

    beforeEach(() => {
        vi.clearAllMocks();
        useSubscription().setReadOnly(false);
        useSubscription().dismissWarning();
    });

    it('happy path logs in, persists token and exposes role, layout and menu', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(
                jsonResponse(200, { token: 'tok', token_type: 'Bearer', tenant, user: makeUser(['technician']) })
            );
        const { storage, session } = setup(fetchImpl);

        await session.login({ email: 'jane@mail.com', password: 'secret', tenantId: ' demo ' });

        expect(session.isAuthenticated.value).toBe(true);
        expect(session.role.value).toBe('technician');
        expect(session.layout.value).toBe('technician');
        expect(session.homePath.value).toBe('/technician');
        expect(session.menuItems.value.every((item) => item.roles.includes('technician'))).toBe(true);
        expect(storage.read()).toEqual({ token: 'tok', tenantId: 'demo' });

        const [url, init] = fetchImpl.mock.calls[0];

        expect(url).toBe('http://api.test/api/tenant/auth/login');
        expect(init.headers['X-Tenant-ID']).toBe('demo');
        expect(init.headers.Authorization).toBeUndefined();
        expect(JSON.parse(init.body)).toEqual({ email: 'jane@mail.com', password: 'secret', device_name: 'web' });
    });

    it('sad path login with wrong credentials (422) leaves the session empty', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(422, { message: 'Bad', errors: { email: ['bad'] } }));
        const { storage, session } = setup(fetchImpl);

        await expect(session.login({ email: 'a@b.c', password: 'x', tenantId: 'demo' })).rejects.toMatchObject({
            status: 422,
        });

        expect(session.isAuthenticated.value).toBe(false);
        expect(session.tenantId.value).toBeNull();
        expect(storage.read()).toBeNull();
        expect(onSessionExpired).not.toHaveBeenCalled();
    });

    it('sad path login with unknown tenant (404)', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(404, { error: 'TENANT_NOT_FOUND', message: 'No' }));
        const { session } = setup(fetchImpl);

        await expect(session.login({ email: 'a@b.c', password: 'x' })).rejects.toMatchObject({
            status: 404,
            code: 'TENANT_NOT_FOUND',
        });
        expect(session.isAuthenticated.value).toBe(false);
    });

    it('restores the session from a persisted token using /me', async () => {
        const storage = createMemoryAuthStorage();

        storage.write({ token: 'persisted', tenantId: 'demo' });

        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { tenant, user: makeUser(['client']) }));
        const { session } = setup(fetchImpl, storage);

        expect(session.isAuthenticated.value).toBe(true);
        expect(session.user.value).toBeNull();
        expect(await session.restoreSession()).toBe(true);
        expect(session.role.value).toBe('client');
        expect(fetchImpl.mock.calls[0][1].headers.Authorization).toBe('Bearer persisted');
        expect(fetchImpl.mock.calls[0][1].headers['X-Tenant-ID']).toBe('demo');

        await session.restoreSession();

        expect(fetchImpl).toHaveBeenCalledTimes(1);
    });

    it('sad path restore returns false without token and clears everything on 401', async () => {
        const empty = setup(vi.fn());

        expect(await empty.session.restoreSession()).toBe(false);

        const storage = createMemoryAuthStorage();

        storage.write({ token: 'expired', tenantId: null });

        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));
        const { session } = setup(fetchImpl, storage);

        expect(await session.restoreSession()).toBe(false);
        expect(session.isAuthenticated.value).toBe(false);
        expect(storage.read()).toBeNull();
        expect(onSessionExpired).toHaveBeenCalledTimes(1);
    });

    it('sad path restore clears the session when the tenant no longer exists (404)', async () => {
        const storage = createMemoryAuthStorage();

        storage.write({ token: 't', tenantId: 'gone' });

        const { session } = setup(vi.fn().mockResolvedValue(jsonResponse(404, { error: 'TENANT_NOT_FOUND' })), storage);

        expect(await session.restoreSession()).toBe(false);
        expect(storage.read()).toBeNull();
    });

    it('restore rethrows unexpected errors and resets the restoring flag', async () => {
        const storage = createMemoryAuthStorage();

        storage.write({ token: 't', tenantId: null });

        const { session } = setup(vi.fn().mockResolvedValue(jsonResponse(500, { message: 'boom' })), storage);

        await expect(session.restoreSession()).rejects.toMatchObject({ status: 500 });
        expect(session.isRestoring.value).toBe(false);
        expect(session.isAuthenticated.value).toBe(true);
    });

    it('logout revokes the token and clears persisted data', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(
                jsonResponse(200, { token: 'tok', token_type: 'Bearer', tenant, user: makeUser(['agent']) })
            )
            .mockResolvedValueOnce(jsonResponse(200, { message: 'Logged out.' }));
        const { storage, session } = setup(fetchImpl);

        await session.login({ email: 'a@b.c', password: 'x', tenantId: 'demo' });
        await session.logout();

        expect(fetchImpl.mock.calls[1][0]).toBe('http://api.test/api/tenant/auth/logout');
        expect(fetchImpl.mock.calls[1][1].method).toBe('POST');
        expect(session.isAuthenticated.value).toBe(false);
        expect(session.user.value).toBeNull();
        expect(session.role.value).toBeNull();
        expect(session.menuItems.value).toEqual([]);
        expect(storage.read()).toBeNull();
    });

    it('sad path logout still clears the local session when the API fails', async () => {
        const storage = createMemoryAuthStorage();

        storage.write({ token: 't', tenantId: null });

        const { session } = setup(vi.fn().mockRejectedValue(new Error('network')), storage);

        await session.logout();

        expect(session.isAuthenticated.value).toBe(false);
        expect(storage.read()).toBeNull();
    });

    it('401 on any authenticated call drops the session and notifies', async () => {
        const storage = createMemoryAuthStorage();

        storage.write({ token: 't', tenantId: null });

        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));
        const client = configureAuthSession({ apiBaseUrl: 'http://api.test', storage, fetchImpl, onSessionExpired });

        await expect(client.get('/api/tenant/tickets')).rejects.toMatchObject({ status: 401 });
        expect(useAuthSession().isAuthenticated.value).toBe(false);
        expect(storage.read()).toBeNull();
        expect(onSessionExpired).toHaveBeenCalledTimes(1);
    });

    it('integrates with useSubscription: read-only on 403 and grace warning header', async () => {
        const subscription = useSubscription();
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(jsonResponse(200, [], { 'X-Subscription-Warning': 'Grace period' }))
            .mockResolvedValueOnce(jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'ro' }));
        const client = configureAuthSession({
            apiBaseUrl: 'http://api.test',
            storage: createMemoryAuthStorage(),
            fetchImpl,
        });

        await client.get('/api/tenant/tickets');

        expect(subscription.showWarningBanner.value).toBe(true);
        expect(subscription.warningMessage.value).toBe('Grace period');

        await expect(client.post('/api/tenant/tickets', {})).rejects.toMatchObject({ status: 403 });
        expect(subscription.isReadOnly.value).toBe(true);
    });

    it('hasPermission reflects the user permissions and role resolution handles unknown roles', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(
                jsonResponse(200, {
                    token: 't',
                    token_type: 'Bearer',
                    tenant,
                    user: makeUser(['weird'], ['tickets.view-any']),
                })
            );
        const { session } = setup(fetchImpl);

        await session.login({ email: 'a@b.c', password: 'x' });

        expect(session.hasPermission('tickets.view-any')).toBe(true);
        expect(session.hasPermission('users.manage')).toBe(false);
        expect(session.role.value).toBeNull();
        expect(session.layout.value).toBeNull();
        expect(session.homePath.value).toBe('/login');
    });

    it('throws a clear error when used before configuration', async () => {
        vi.resetModules();

        const fresh = await import('../useAuthSession');

        await expect(fresh.useAuthSession().logout()).rejects.toThrow('not configured');
    });
});
