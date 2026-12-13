import { vi } from 'vitest';
import { jsonResponse, API_BASE_URL, configureSession, makeUser } from './helpers';
import { useAuthSession } from '@saas/ui';

export type RecordedCall = { method: string; url: URL; body: unknown };
type Handler = (call: RecordedCall) => Response | Promise<Response>;

/**
 * Minimal fetch router for composable and page tests: register handlers per method + path, inspect recorded calls.
 */
export function createApiMock() {
    const handlers: Array<{ method: string; path: string; handler: Handler }> = [];
    const calls: RecordedCall[] = [];

    const fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
        const url = new URL(String(input));
        const method = (init?.method ?? 'GET').toUpperCase();
        const rawBody = init?.body;
        const body = typeof rawBody === 'string' ? JSON.parse(rawBody) : (rawBody ?? null);
        const call = { method, url, body };

        calls.push(call);

        const match = handlers.find((entry) => entry.method === method && entry.path === url.pathname);

        if (!match) {
            return jsonResponse(404, { message: `No mock for ${method} ${url.pathname}` });
        }

        return match.handler(call);
    });

    function on(method: string, path: string, response: Response | Handler): void {
        handlers.push({
            method: method.toUpperCase(),
            path,
            handler: typeof response === 'function' ? response : () => response.clone(),
        });
    }

    function callsTo(method: string, path: string): RecordedCall[] {
        return calls.filter((call) => call.method === method.toUpperCase() && call.url.pathname === path);
    }

    return { fetchMock: fetchMock as unknown as typeof fetch, on, calls, callsTo };
}

export const AGENT_PERMISSIONS = [
    'tickets.view-any',
    'tickets.create',
    'tickets.update',
    'tickets.assign',
    'tickets.reply-public',
    'tickets.reply-internal',
    'tickets.convert-to-os',
    'customers.view-any',
    'departments.view-any',
    'tags.view-any',
    'tags.create',
    'attachments.view',
    'attachments.upload',
    'service-records.view',
    'service-records.create',
    'sla.view',
];

export const ADMIN_PERMISSIONS = [
    ...AGENT_PERMISSIONS,
    'tickets.delete',
    'customers.manage',
    'departments.manage',
    'sla.manage',
    'users.manage',
    'attachments.manage',
];

export const CLIENT_PERMISSIONS = [
    'tickets.view-own',
    'tickets.create',
    'tickets.reply-public',
    'attachments.view',
    'attachments.upload',
];

export const TECHNICIAN_PERMISSIONS = ['tickets.reply-internal', 'attachments.view', 'attachments.upload'];

/**
 * Signs a user in through the mocked API (so the shared auth session and HTTP client are real) with explicit
 * permissions, and returns the mock to register the remaining routes.
 */
export async function signInWithPermissions(roles: string[], permissions: string[], customerId: number | null = null) {
    const api = createApiMock();

    api.on('POST', '/api/tenant/auth/login', () => {
        return jsonResponse(200, {
            token: 'tok-123',
            token_type: 'Bearer',
            tenant: { id: 'demo', name: 'Demo', status: 'active' },
            user: { ...makeUser(roles), permissions, customer_id: customerId },
        });
    });

    configureSession(api.fetchMock);

    await useAuthSession().login({ email: 'jane@mail.com', password: 'secret' });

    return api;
}

export { API_BASE_URL };

export const SERVICE_ORDER_AGENT_PERMISSIONS = [
    ...AGENT_PERMISSIONS,
    'service-orders.view-any',
    'service-orders.create',
    'service-orders.assign',
    'service-orders.cancel',
];

export const SERVICE_ORDER_ADMIN_PERMISSIONS = [...ADMIN_PERMISSIONS, ...SERVICE_ORDER_AGENT_PERMISSIONS];
