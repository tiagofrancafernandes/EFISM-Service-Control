import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createHttpClient, HttpError } from '../createHttpClient';

function jsonResponse(status: number, body: unknown, headers: Record<string, string> = {}): Response {
    return new Response(JSON.stringify(body), { status, headers });
}

describe('createHttpClient interceptors', () => {
    const onUnauthorized = vi.fn();
    const onSubscriptionReadOnly = vi.fn();
    const onSubscriptionWarning = vi.fn();
    let token: string | null;
    let tenantId: string | null;

    function build(fetchImpl: typeof fetch) {
        return createHttpClient({
            baseUrl: 'http://api.test/',
            fetchImpl,
            getToken: () => token,
            getTenantId: () => tenantId,
            onUnauthorized,
            onSubscriptionReadOnly,
            onSubscriptionWarning,
        });
    }

    beforeEach(() => {
        vi.clearAllMocks();
        token = 'secret';
        tenantId = 'demo';
    });

    it('happy path sends bearer token, tenant header and JSON body', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, { ok: true }));

        const result = await build(fetchImpl).post('/api/x', { a: 1 });

        expect(result).toEqual({ ok: true });

        const [url, init] = fetchImpl.mock.calls[0];

        expect(url).toBe('http://api.test/api/x');
        expect(init.headers.Authorization).toBe('Bearer secret');
        expect(init.headers['X-Tenant-ID']).toBe('demo');
        expect(init.body).toBe('{"a":1}');
        expect(onUnauthorized).not.toHaveBeenCalled();
    });

    it('builds query strings and omits auth when not authenticated', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, []));

        await build(fetchImpl).get('api/y', { query: { page: 2, q: undefined }, authenticated: false });

        const [url, init] = fetchImpl.mock.calls[0];

        expect(url).toBe('http://api.test/api/y?page=2');
        expect(init.headers.Authorization).toBeUndefined();
    });

    it('omits the tenant header when there is no tenant', async () => {
        tenantId = null;
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, {}));

        await build(fetchImpl).get('/api/z');

        expect(fetchImpl.mock.calls[0][1].headers['X-Tenant-ID']).toBeUndefined();
    });

    it('sad path 401 triggers the unauthorized handler and throws HttpError', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

        await expect(build(fetchImpl).get('/api/tenant/auth/me')).rejects.toMatchObject({
            status: 401,
            message: 'Unauthenticated.',
        });
        expect(onUnauthorized).toHaveBeenCalledTimes(1);
    });

    it('401 on an unauthenticated request (login) does not trigger the handler', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Nope' }));

        await expect(build(fetchImpl).post('/login', {}, { authenticated: false })).rejects.toBeInstanceOf(HttpError);
        expect(onUnauthorized).not.toHaveBeenCalled();
    });

    it('sad path 403 SUBSCRIPTION_READ_ONLY flags read-only mode', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(jsonResponse(403, { error: 'SUBSCRIPTION_READ_ONLY', message: 'Read-only' }));

        await expect(build(fetchImpl).post('/api/tenant/tickets', {})).rejects.toMatchObject({
            status: 403,
            code: 'SUBSCRIPTION_READ_ONLY',
        });
        expect(onSubscriptionReadOnly).toHaveBeenCalledTimes(1);
        expect(onUnauthorized).not.toHaveBeenCalled();
    });

    it('sad path other 403 (permission) does not flag read-only', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(403, { message: 'Forbidden' }));

        await expect(build(fetchImpl).get('/api/x')).rejects.toMatchObject({ status: 403 });
        expect(onSubscriptionReadOnly).not.toHaveBeenCalled();
    });

    it('grace period header triggers the warning handler on success', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(jsonResponse(200, { ok: 1 }, { 'X-Subscription-Warning': 'Grace period active' }));

        await build(fetchImpl).get('/api/x');

        expect(onSubscriptionWarning).toHaveBeenCalledWith('Grace period active');
    });

    it('does not warn without the header and exposes validation errors (422)', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(jsonResponse(422, { message: 'Invalid', errors: { email: ['x'] } }));

        await expect(build(fetchImpl).get('/api/x')).rejects.toMatchObject({
            status: 422,
            data: { errors: { email: ['x'] } },
        });
        expect(onSubscriptionWarning).not.toHaveBeenCalled();
    });

    it('handles empty and non-JSON bodies', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValueOnce(new Response(null, { status: 204 }))
            .mockResolvedValueOnce(new Response('boom', { status: 500 }));
        const client = build(fetchImpl);

        expect(await client.delete('/api/x')).toBeNull();
        await expect(client.get('/api/x')).rejects.toMatchObject({ status: 500, data: 'boom' });
    });

    it('sends FormData untouched, without forcing a JSON content type', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(201, { data: { id: 1 } }));
        const form = new FormData();

        form.append('content', 'hello');

        await build(fetchImpl).post('/api/upload', form);

        const [, init] = fetchImpl.mock.calls[0];

        expect(init.body).toBe(form);
        expect(init.headers['Content-Type']).toBeUndefined();
    });

    it('serialises array query values as comma lists and skips empty arrays', async () => {
        const fetchImpl = vi.fn().mockResolvedValue(jsonResponse(200, {}));

        await build(fetchImpl).get('/api/list', { query: { status: ['open', 'in_progress'], tag: [], page: 2 } });

        expect(fetchImpl.mock.calls[0][0]).toBe('http://api.test/api/list?status=open%2Cin_progress&page=2');
    });

    it('returns the raw body as a Blob when responseType is blob', async () => {
        const fetchImpl = vi
            .fn()
            .mockResolvedValue(
                new Response('%PDF-1.4', { status: 200, headers: { 'Content-Type': 'application/pdf' } })
            );

        const result = await build(fetchImpl).get<Blob>('/api/report', { responseType: 'blob' });

        expect(result).toBeInstanceOf(Blob);
        expect(await result.text()).toBe('%PDF-1.4');
    });

    it('still parses error bodies as JSON in blob mode (404 and 401)', async () => {
        const notFound = vi.fn().mockResolvedValue(jsonResponse(404, { message: 'Not available yet.' }));

        await expect(build(notFound).get('/api/report', { responseType: 'blob' })).rejects.toMatchObject({
            status: 404,
            message: 'Not available yet.',
        });

        const unauthorized = vi.fn().mockResolvedValue(jsonResponse(401, { message: 'Unauthenticated.' }));

        await expect(build(unauthorized).get('/api/report', { responseType: 'blob' })).rejects.toBeInstanceOf(
            HttpError
        );
        expect(onUnauthorized).toHaveBeenCalledTimes(1);
    });
});
