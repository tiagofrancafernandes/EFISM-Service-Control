export interface ServiceWorkerHost {
    serviceWorker?: Pick<ServiceWorkerContainer, 'register'>;
}

/**
 * Registers `/sw.js` once the page has loaded. Skipped in development (the worker would cache hot-reload assets)
 * and on browsers without service worker support. Registration problems never break the app.
 */
export async function registerServiceWorker(host: ServiceWorkerHost, isDev: boolean): Promise<boolean> {
    if (isDev || host.serviceWorker === undefined) {
        return false;
    }

    try {
        await host.serviceWorker.register('/sw.js', { scope: '/' });
    } catch {
        return false;
    }

    return true;
}
