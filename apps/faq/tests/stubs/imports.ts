import { reactive } from 'vue';

export const runtimeConfigState = reactive<{ public: Record<string, unknown> }>({ public: {} });

export const routeState = reactive<{ params: Record<string, string>; query: Record<string, string> }>({
    params: {},
    query: {},
});

export const seoMetaCalls: Record<string, unknown>[] = [];

export function useRuntimeConfig() {
    return runtimeConfigState;
}

export function useRoute() {
    return routeState;
}

export function useSeoMeta(meta: Record<string, unknown>): void {
    seoMetaCalls.push(meta);
}
