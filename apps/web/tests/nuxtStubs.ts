import { vi } from 'vitest';

export const navigateToMock = vi.fn();

export const runtimeConfigState = {
    public: { sanctum: { baseUrl: 'http://api.test' } },
};

export const routerState = {
    currentRoute: { value: { path: '/' } },
};
