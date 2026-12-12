import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { FaqApi } from './useFaqApi';
import { useRemote } from './useRemote';
import type { FaqArticlePage } from '../utils/faqTypes';

export const SEARCH_DEBOUNCE_MS = 350;
export const SEARCH_MIN_LENGTH = 2;

export function useFaqSearch(api: FaqApi, delay: number = SEARCH_DEBOUNCE_MS) {
    const query = ref('');
    const debouncedQuery = ref('');
    const remote = useRemote<FaqArticlePage>(() => api.listArticles({ search: debouncedQuery.value, perPage: 20 }));
    let timer: ReturnType<typeof setTimeout> | null = null;

    function clearTimer(): void {
        if (timer === null) {
            return;
        }

        clearTimeout(timer);
        timer = null;
    }

    function applyQuery(value: string): void {
        const trimmed = value.trim();

        debouncedQuery.value = trimmed.length >= SEARCH_MIN_LENGTH ? trimmed : '';
    }

    watch(query, (value) => {
        clearTimer();

        if (value.trim() === '') {
            applyQuery('');

            return;
        }

        timer = setTimeout(() => {
            timer = null;
            applyQuery(value);
        }, delay);
    });

    watch(debouncedQuery, (value) => {
        if (value === '') {
            return;
        }

        void remote.load();
    });

    function clear(): void {
        clearTimer();
        query.value = '';
        applyQuery('');
    }

    onBeforeUnmount(clearTimer);

    return {
        query,
        debouncedQuery,
        isSearching: computed(() => debouncedQuery.value !== ''),
        results: computed(() => remote.data.value?.data ?? []),
        total: computed(() => remote.data.value?.meta?.total ?? remote.data.value?.data.length ?? 0),
        status: remote.status,
        error: remote.error,
        retry: remote.load,
        clear,
    };
}
