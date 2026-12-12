import { vi } from 'vitest';
import { reactive } from 'vue';

export const navigateToMock = vi.fn();

export const runtimeConfigState = {
    public: { sanctum: { baseUrl: 'http://api.test' } },
};

export const routerState = {
    currentRoute: { value: { path: '/' } },
    replace: vi.fn(),
    push: vi.fn(),
};

export const routeState = reactive({
    path: '/agent',
    fullPath: '/agent',
    params: {} as Record<string, string>,
    query: {} as Record<string, string>,
});
