import { getCurrentInstance, onBeforeUnmount, ref } from 'vue';
import type { DraftPayload } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import { isNetworkFailure } from '../utils/fieldOrders';

export type DraftStatus = 'idle' | 'dirty' | 'saving' | 'saved' | 'offline' | 'error';

export interface DraftStorage {
    getItem(key: string): string | null;
    setItem(key: string, value: string): void;
    removeItem(key: string): void;
}

export interface DraftApi {
    saveDraft(id: number, payload: DraftPayload): Promise<unknown>;
}

export interface DraftOptions {
    debounceMs?: number;
    storage?: DraftStorage | null;
}

const DEFAULT_DEBOUNCE_MS = 1500;

function storageKey(orderId: number): string {
    return `field-draft:${orderId}`;
}

function resolveStorage(option: DraftStorage | null | undefined): DraftStorage | null {
    if (option !== undefined) {
        return option;
    }

    if (typeof localStorage === 'undefined') {
        return null;
    }

    return localStorage;
}

/**
 * Autosave of the technical report and checklist. Every change is mirrored to local storage right away and sent to
 * `PUT draft` after a quiet period. If the network is down the draft stays pending (and in local storage) and is
 * retried when the browser comes back online; the last value always wins.
 */
export function useDraftAutosave(api: DraftApi, orderId: number, options: DraftOptions = {}) {
    const status = ref<DraftStatus>('idle');
    const error = ref<MappedApiError | null>(null);
    const debounceMs = options.debounceMs ?? DEFAULT_DEBOUNCE_MS;
    const storage = resolveStorage(options.storage);

    let pending: DraftPayload | null = null;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let inFlight: Promise<void> | null = null;

    function clearTimer(): void {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    function persistLocally(payload: DraftPayload): void {
        try {
            storage?.setItem(storageKey(orderId), JSON.stringify(payload));
        } catch {
            // A full or blocked storage must never break typing; the in-memory pending copy still exists.
        }
    }

    function clearLocal(): void {
        storage?.removeItem(storageKey(orderId));
    }

    /** The draft kept on this device (unsent edits), or null. */
    function readLocal(): DraftPayload | null {
        const raw = storage?.getItem(storageKey(orderId)) ?? null;

        if (raw === null) {
            return null;
        }

        try {
            return JSON.parse(raw) as DraftPayload;
        } catch {
            clearLocal();

            return null;
        }
    }

    async function send(): Promise<void> {
        const payload = pending;

        if (payload === null) {
            return;
        }

        pending = null;
        status.value = 'saving';
        error.value = null;

        try {
            await api.saveDraft(orderId, payload);
        } catch (caught) {
            // A newer edit may already be queued; only restore the failed one when nothing newer exists.
            pending = { ...payload, ...(pending ?? {}) };
            status.value = isNetworkFailure(caught) ? 'offline' : 'error';
            error.value = mapApiError(caught);

            return;
        }

        if (pending !== null) {
            status.value = 'dirty';

            return;
        }

        clearLocal();
        status.value = 'saved';
    }

    /** Sends the pending draft now (also used on blur, online and before leaving). */
    function flush(): Promise<void> {
        clearTimer();

        if (inFlight !== null) {
            return inFlight;
        }

        inFlight = send().finally(() => {
            inFlight = null;
        });

        return inFlight;
    }

    function schedule(payload: DraftPayload): void {
        pending = { ...(pending ?? {}), ...payload };
        status.value = 'dirty';

        persistLocally(pending);
        clearTimer();

        timer = setTimeout(() => {
            void flush();
        }, debounceMs);
    }

    /** Drops unsent edits (after the order was completed with them). */
    function discard(): void {
        clearTimer();
        pending = null;
        clearLocal();
        status.value = 'idle';
        error.value = null;
    }

    /** Marks edits restored from local storage as pending, so they reach the server. */
    function resume(payload: DraftPayload): void {
        schedule(payload);
    }

    function onOnline(): void {
        if (pending !== null) {
            void flush();
        }
    }

    if (typeof window !== 'undefined') {
        window.addEventListener('online', onOnline);
    }

    function dispose(): void {
        clearTimer();

        if (typeof window !== 'undefined') {
            window.removeEventListener('online', onOnline);
        }
    }

    if (getCurrentInstance() !== null) {
        onBeforeUnmount(dispose);
    }

    return { status, error, schedule, flush, discard, resume, readLocal, dispose };
}
