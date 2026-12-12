/**
 * Test-only entry for `@saas/ui`: re-exports exactly what apps/web consumes, straight from the package sources.
 * Keeps these tests independent from unrelated components being added to the package index.
 */
export { default as BaseButton } from '../../../packages/ui/src/components/BaseButton.vue';
export { default as SlaBadge } from '../../../packages/ui/src/components/SlaBadge.vue';
export { default as LanguageSwitcher } from '../../../packages/ui/src/components/LanguageSwitcher.vue';
export { default as UserPreferencesModal } from '../../../packages/ui/src/components/UserPreferencesModal.vue';
export { useSubscription } from '../../../packages/ui/src/composables/useSubscription';
export { useUserPreferences } from '../../../packages/ui/src/composables/useUserPreferences';
export {
    useAuthSession,
    configureAuthSession,
    useHttpClient,
} from '../../../packages/ui/src/composables/useAuthSession';
export { createHttpClient, HttpError } from '../../../packages/ui/src/http/createHttpClient';
export {
    createBrowserAuthStorage,
    createMemoryAuthStorage,
    AUTH_STORAGE_KEY,
} from '../../../packages/ui/src/auth/tokenStorage';
export {
    LOGIN_PATH,
    canAccessPath,
    getHomePathForRole,
    getLayoutForRole,
    getMenuItemsForRole,
    isUserRole,
    resolvePrimaryRole,
    resolveRouteAccess,
} from '../../../packages/ui/src/auth/roles';
export type * from '../../../packages/ui/src/auth/types';
