import { reactive } from 'vue';

export const runtimeConfigState = reactive<{ public: Record<string, unknown> }>({ public: {} });

export const seoMetaCalls: Record<string, unknown>[] = [];

export function useRuntimeConfig() {
    return runtimeConfigState;
}

export function useSeoMeta(meta: Record<string, unknown>): void {
    seoMetaCalls.push(meta);
}
