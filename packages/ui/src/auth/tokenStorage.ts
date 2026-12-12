import type { AuthStorage, StoredSession } from './types';

export const AUTH_STORAGE_KEY = 'efism_auth_session';

interface StorageLike {
    getItem(key: string): string | null;
    setItem(key: string, value: string): void;
    removeItem(key: string): void;
}

function isStoredSession(value: unknown): value is StoredSession {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const candidate = value as Record<string, unknown>;

    if (typeof candidate.token !== 'string' || candidate.token.length === 0) {
        return false;
    }

    return candidate.tenantId === null || typeof candidate.tenantId === 'string';
}

export function createMemoryAuthStorage(): AuthStorage {
    let session: StoredSession | null = null;

    return {
        read: () => session,
        write: (value) => {
            session = value;
        },
        clear: () => {
            session = null;
        },
    };
}

/**
 * Persists the session in a Storage-like object (localStorage). Corrupted data is discarded.
 */
export function createBrowserAuthStorage(storage: StorageLike, key: string = AUTH_STORAGE_KEY): AuthStorage {
    return {
        read(): StoredSession | null {
            const raw = storage.getItem(key);

            if (raw === null) {
                return null;
            }

            try {
                const parsed: unknown = JSON.parse(raw);

                if (isStoredSession(parsed)) {
                    return parsed;
                }
            } catch {
                // Corrupted payload: fall through and discard it.
            }

            storage.removeItem(key);

            return null;
        },
        write(session: StoredSession): void {
            storage.setItem(key, JSON.stringify(session));
        },
        clear(): void {
            storage.removeItem(key);
        },
    };
}
