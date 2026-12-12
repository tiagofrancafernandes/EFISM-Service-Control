import { vi } from 'vitest';
import { navigateToMock, routeState, routerState, runtimeConfigState } from './nuxtStubs';
import { useLoginForm } from '../composables/useLoginForm';

/**
 * Nuxt auto-imports are not available under plain Vitest, so the ones used by the app sources are provided as globals.
 */
vi.stubGlobal('defineNuxtRouteMiddleware', (handler: unknown) => handler);
vi.stubGlobal('defineNuxtPlugin', (handler: unknown) => handler);
vi.stubGlobal('definePageMeta', () => undefined);
vi.stubGlobal('navigateTo', navigateToMock);
vi.stubGlobal('useRuntimeConfig', () => runtimeConfigState);
vi.stubGlobal('useRouter', () => routerState);
vi.stubGlobal('useLoginForm', useLoginForm);
vi.stubGlobal('useRoute', () => routeState);
