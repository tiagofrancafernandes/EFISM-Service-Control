import { ref, type Ref } from 'vue';
import { mapFaqError } from './useFaqApi';
import type { FaqApiError } from '../utils/faqTypes';

export type RemoteStatus = 'idle' | 'loading' | 'success' | 'error';

export interface Remote<T> {
    data: Ref<T | null>;
    status: Ref<RemoteStatus>;
    error: Ref<FaqApiError | null>;
    load: () => Promise<void>;
}

/**
 * Minimal async state holder. Only the latest call may write the state, so slow stale responses are discarded.
 */
export function useRemote<T>(loader: () => Promise<T>): Remote<T> {
    const data = ref<T | null>(null) as Ref<T | null>;
    const status = ref<RemoteStatus>('idle');
    const error = ref<FaqApiError | null>(null);
    let ticket = 0;

    async function load(): Promise<void> {
        ticket += 1;
        const current = ticket;

        status.value = 'loading';
        error.value = null;

        try {
            const result = await loader();

            if (current !== ticket) {
                return;
            }

            data.value = result;
            status.value = 'success';
        } catch (caught) {
            if (current !== ticket) {
                return;
            }

            data.value = null;
            error.value = mapFaqError(caught);
            status.value = 'error';
        }
    }

    return { data, status, error, load };
}
