/*
 * Minimal service worker: makes the app installable and keeps the app shell available when the connection drops.
 * It never touches the API (other origin / /api paths) and never caches non-GET requests; offline work on orders is
 * handled by the app itself (local drafts). Bump VERSION to invalidate the caches.
 */
const VERSION = 'v1';
const SHELL_CACHE = `efism-shell-${VERSION}`;
const ASSET_CACHE = `efism-assets-${VERSION}`;
const SHELL_URLS = ['/', '/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png'];
const ASSET_PREFIXES = ['/_nuxt/', '/icons/'];

function isCacheable(response) {
    return response !== undefined && response !== null && response.ok;
}

async function precacheShell() {
    const cache = await caches.open(SHELL_CACHE);

    // One missing file must not abort the installation.
    await Promise.allSettled(SHELL_URLS.map((url) => cache.add(url)));
}

async function dropOldCaches() {
    const keys = await caches.keys();
    const current = [SHELL_CACHE, ASSET_CACHE];

    await Promise.all(keys.filter((key) => !current.includes(key)).map((key) => caches.delete(key)));
}

/** The app is a SPA (ssr: false), so every route is served by the same shell document stored under "/". */
async function networkFirstNavigation(request) {
    const cache = await caches.open(SHELL_CACHE);

    try {
        const response = await fetch(request);

        if (isCacheable(response)) {
            await cache.put('/', response.clone());
        }

        return response;
    } catch (error) {
        const shell = await cache.match('/');

        if (shell !== undefined) {
            return shell;
        }

        throw error;
    }
}

async function cacheFirstAsset(request) {
    const cache = await caches.open(ASSET_CACHE);
    const cached = await cache.match(request);

    if (cached !== undefined) {
        return cached;
    }

    const response = await fetch(request);

    if (isCacheable(response)) {
        await cache.put(request, response.clone());
    }

    return response;
}

function isAsset(pathname) {
    return ASSET_PREFIXES.some((prefix) => pathname.startsWith(prefix));
}

self.addEventListener('install', (event) => {
    event.waitUntil(precacheShell().then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(dropOldCaches().then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin || url.pathname.startsWith('/api/')) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(networkFirstNavigation(request));

        return;
    }

    if (isAsset(url.pathname)) {
        event.respondWith(cacheFirstAsset(request));
    }
});
