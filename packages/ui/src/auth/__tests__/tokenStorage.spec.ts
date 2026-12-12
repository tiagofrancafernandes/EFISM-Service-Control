import { describe, it, expect } from 'vitest';
import { AUTH_STORAGE_KEY, createBrowserAuthStorage, createMemoryAuthStorage } from '../tokenStorage';

describe('token storage', () => {
    it('happy path persists and reads the session from localStorage', () => {
        const storage = createBrowserAuthStorage(window.localStorage);

        storage.write({ token: 'abc', tenantId: 'demo' });

        expect(storage.read()).toEqual({ token: 'abc', tenantId: 'demo' });
        expect(JSON.parse(window.localStorage.getItem(AUTH_STORAGE_KEY) as string)).toEqual({
            token: 'abc',
            tenantId: 'demo',
        });

        storage.clear();

        expect(storage.read()).toBeNull();
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();
    });

    it('sad path discards corrupted payloads', () => {
        const storage = createBrowserAuthStorage(window.localStorage);

        window.localStorage.setItem(AUTH_STORAGE_KEY, '{not json');
        expect(storage.read()).toBeNull();
        expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull();

        window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify({ token: '', tenantId: null }));
        expect(storage.read()).toBeNull();

        window.localStorage.setItem(AUTH_STORAGE_KEY, JSON.stringify({ token: 'x', tenantId: 5 }));
        expect(storage.read()).toBeNull();
    });

    it('memory storage keeps and clears the session', () => {
        const storage = createMemoryAuthStorage();

        expect(storage.read()).toBeNull();
        storage.write({ token: 't', tenantId: null });
        expect(storage.read()).toEqual({ token: 't', tenantId: null });
        storage.clear();
        expect(storage.read()).toBeNull();
    });
});
