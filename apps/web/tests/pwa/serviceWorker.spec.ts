import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { registerServiceWorker } from '../../utils/registerServiceWorker';

const ORIGIN = 'https://app.test';
// Vitest runs from apps/web.
const publicDir = (name: string) => resolve(process.cwd(), 'public', name);

type Listener = (event: Record<string, unknown>) => void;

/**
 * Runs public/sw.js against a fake worker scope with in-memory caches, so the strategies are tested for real.
 */
function loadWorker(fetchImpl: (request: Request) => Promise<Response>) {
    const listeners: Record<string, Listener> = {};
    const stores = new Map<string, Map<string, Response>>();

    const keyOf = (request: Request | string) =>
        new URL(typeof request === 'string' ? request : request.url, ORIGIN).pathname;

    const caches = {
        open: async (name: string) => {
            const store = stores.get(name) ?? new Map<string, Response>();

            stores.set(name, store);

            return {
                add: async (url: string) => {
                    const response = await fetchImpl(new Request(new URL(url, ORIGIN)));

                    if (!response.ok) {
                        throw new Error(`bad response for ${url}`);
                    }

                    store.set(keyOf(url), response);
                },
                put: async (request: Request | string, response: Response) => void store.set(keyOf(request), response),
                match: async (request: Request | string) => store.get(keyOf(request))?.clone(),
            };
        },
        keys: async () => [...stores.keys()],
        delete: async (name: string) => stores.delete(name),
    };

    const self = {
        location: { origin: ORIGIN },
        addEventListener: (type: string, listener: Listener) => void (listeners[type] = listener),
        skipWaiting: vi.fn(),
        clients: { claim: vi.fn() },
    };

    new Function('self', 'caches', 'fetch', readFileSync(publicDir('sw.js'), 'utf8'))(self, caches, fetchImpl);

    async function dispatch(type: string, request?: Request): Promise<{ handled: boolean; response?: Response }> {
        let waiting: Promise<unknown> = Promise.resolve();
        let response: Promise<Response> | undefined;

        listeners[type]({
            request,
            waitUntil: (promise: Promise<unknown>) => void (waiting = promise),
            respondWith: (promise: Promise<Response>) => void (response = promise),
        });

        await waiting;

        return { handled: response !== undefined, response: await response };
    }

    return { dispatch, stores, self };
}

function navigation(path: string): Request {
    const request = new Request(`${ORIGIN}${path}`);

    Object.defineProperty(request, 'mode', { value: 'navigate' });

    return request;
}

describe('service worker (public/sw.js)', () => {
    let online: boolean;
    let fetchMock: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        online = true;
        fetchMock = vi.fn(async (request: Request) => {
            if (!online) {
                throw new TypeError('Failed to fetch');
            }

            return new Response(`body:${new URL(request.url).pathname}`, { status: 200 });
        });
    });

    it('precaches the shell on install and activates immediately', async () => {
        const worker = loadWorker(fetchMock);

        await worker.dispatch('install');

        expect([...worker.stores.get('efism-shell-v1')!.keys()]).toEqual(
            expect.arrayContaining(['/', '/manifest.webmanifest', '/icons/icon-192.png'])
        );
        expect(worker.self.skipWaiting).toHaveBeenCalled();
    });

    it('still installs when one shell file fails', async () => {
        fetchMock.mockImplementation(async (request: Request) => {
            if (new URL(request.url).pathname === '/manifest.webmanifest') {
                return new Response('', { status: 404 });
            }

            return new Response('ok', { status: 200 });
        });

        const worker = loadWorker(fetchMock);

        await worker.dispatch('install');

        expect(worker.stores.get('efism-shell-v1')!.has('/')).toBe(true);
        expect(worker.self.skipWaiting).toHaveBeenCalled();
    });

    it('removes caches of older versions on activate', async () => {
        const worker = loadWorker(fetchMock);

        worker.stores.set('efism-shell-v0', new Map());
        await worker.dispatch('install');
        await worker.dispatch('activate');

        expect(worker.stores.has('efism-shell-v0')).toBe(false);
        expect(worker.stores.has('efism-shell-v1')).toBe(true);
        expect(worker.self.clients.claim).toHaveBeenCalled();
    });

    it('serves navigations from the network and falls back to the cached shell when offline', async () => {
        const worker = loadWorker(fetchMock);

        const live = await worker.dispatch('fetch', navigation('/technician/orders/3'));

        expect(await live.response!.text()).toBe('body:/technician/orders/3');

        online = false;

        const offline = await worker.dispatch('fetch', navigation('/technician'));

        expect(await offline.response!.text()).toBe('body:/technician/orders/3');
    });

    it('fails the navigation when offline and nothing was cached yet', async () => {
        online = false;

        const worker = loadWorker(fetchMock);

        await expect(worker.dispatch('fetch', navigation('/technician'))).rejects.toThrow('Failed to fetch');
    });

    it('serves hashed assets cache-first', async () => {
        const worker = loadWorker(fetchMock);
        const request = new Request(`${ORIGIN}/_nuxt/entry.abc.js`);

        await worker.dispatch('fetch', request);

        online = false;

        const cached = await worker.dispatch('fetch', request);

        expect(await cached.response!.text()).toBe('body:/_nuxt/entry.abc.js');
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('does not cache failed asset responses', async () => {
        fetchMock.mockResolvedValue(new Response('nope', { status: 500 }));

        const worker = loadWorker(fetchMock);

        await worker.dispatch('fetch', new Request(`${ORIGIN}/_nuxt/missing.js`));

        expect(worker.stores.get('efism-assets-v1')?.has('/_nuxt/missing.js') ?? false).toBe(false);
    });

    it('never intercepts the API, other origins or non-GET requests', async () => {
        const worker = loadWorker(fetchMock);

        expect((await worker.dispatch('fetch', new Request(`${ORIGIN}/api/tenant/service-orders`))).handled).toBe(
            false
        );
        expect((await worker.dispatch('fetch', new Request('https://api.other.test/_nuxt/x.js'))).handled).toBe(false);
        expect(
            (await worker.dispatch('fetch', new Request(`${ORIGIN}/_nuxt/x.js`, { method: 'POST', body: 'x' }))).handled
        ).toBe(false);
        expect((await worker.dispatch('fetch', new Request(`${ORIGIN}/somewhere.json`))).handled).toBe(false);
    });
});

describe('web app manifest', () => {
    it('is installable: standalone, start url, 192/512 icons and a maskable icon', () => {
        const manifest = JSON.parse(readFileSync(publicDir('manifest.webmanifest'), 'utf8'));
        const sizes = manifest.icons.map((icon: { sizes: string }) => icon.sizes);

        expect(manifest.display).toBe('standalone');
        expect(manifest.start_url).toBe('/technician');
        expect(sizes).toEqual(expect.arrayContaining(['192x192', '512x512']));
        expect(manifest.icons.some((icon: { purpose: string }) => icon.purpose === 'maskable')).toBe(true);

        for (const icon of manifest.icons) {
            expect(() => readFileSync(publicDir(icon.src.replace(/^\//, '')))).not.toThrow();
        }
    });
});

describe('registerServiceWorker', () => {
    it('registers /sw.js with root scope', async () => {
        const register = vi.fn().mockResolvedValue({});

        await expect(registerServiceWorker({ serviceWorker: { register } }, false)).resolves.toBe(true);
        expect(register).toHaveBeenCalledWith('/sw.js', { scope: '/' });
    });

    it('is skipped in development and without browser support', async () => {
        const register = vi.fn();

        await expect(registerServiceWorker({ serviceWorker: { register } }, true)).resolves.toBe(false);
        await expect(registerServiceWorker({}, false)).resolves.toBe(false);
        expect(register).not.toHaveBeenCalled();
    });

    it('swallows registration failures', async () => {
        const register = vi.fn().mockRejectedValue(new Error('blocked'));

        await expect(registerServiceWorker({ serviceWorker: { register } }, false)).resolves.toBe(false);
    });
});
