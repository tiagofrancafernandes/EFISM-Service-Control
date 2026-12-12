import { computed, ref } from 'vue';
import { createHttpClient, HttpError, type HttpClient } from '../http/createHttpClient';
import { createMemoryAuthStorage } from '../auth/tokenStorage';
import { getHomePathForRole, getLayoutForRole, getMenuItemsForRole, resolvePrimaryRole } from '../auth/roles';
import type { AuthStorage, AuthTenant, AuthUser, LoginCredentials, LoginResponse, MeResponse } from '../auth/types';
import { useSubscription } from './useSubscription';

const token = ref<string | null>(null);
const tenantId = ref<string | null>(null);
const user = ref<AuthUser | null>(null);
const tenant = ref<AuthTenant | null>(null);
const isRestoring = ref(false);

let storage: AuthStorage = createMemoryAuthStorage();
let client: HttpClient | null = null;

export interface AuthSessionConfig {
    apiBaseUrl: string;
    storage: AuthStorage;
    /** Called after the session is dropped because of a 401 (e.g. redirect to the login page). */
    onSessionExpired?: () => void;
    fetchImpl?: typeof fetch;
}

function clearSession(): void {
    token.value = null;
    tenantId.value = null;
    user.value = null;
    tenant.value = null;
    storage.clear();
}

function requireClient(): HttpClient {
    if (client === null) {
        throw new Error('Auth session is not configured. Call configureAuthSession() first.');
    }

    return client;
}

/**
 * Wires storage, HTTP client and subscription interceptors. Must be called once on app start.
 * Hydrates token and tenant from storage, but not the user (see restoreSession).
 */
export function configureAuthSession(config: AuthSessionConfig): HttpClient {
    const subscription = useSubscription();

    storage = config.storage;

    const stored = storage.read();
    token.value = stored?.token ?? null;
    tenantId.value = stored?.tenantId ?? null;
    user.value = null;
    tenant.value = null;

    client = createHttpClient({
        baseUrl: config.apiBaseUrl,
        fetchImpl: config.fetchImpl,
        getToken: () => token.value,
        getTenantId: () => tenantId.value,
        onUnauthorized: () => {
            clearSession();
            config.onSessionExpired?.();
        },
        onSubscriptionReadOnly: () => subscription.setReadOnly(true),
        onSubscriptionWarning: (message) => subscription.setWarning(message),
    });

    return client;
}

/**
 * The configured HTTP client (token, tenant header and interceptors already wired). Business composables use it.
 */
export function useHttpClient(): HttpClient {
    return requireClient();
}

export function useAuthSession() {
    const isAuthenticated = computed(() => token.value !== null);
    const role = computed(() => resolvePrimaryRole(user.value?.roles ?? []));
    const layout = computed(() => (role.value === null ? null : getLayoutForRole(role.value)));
    const homePath = computed(() => (role.value === null ? '/login' : getHomePathForRole(role.value)));
    const menuItems = computed(() => getMenuItemsForRole(role.value));

    function applySession(response: MeResponse): void {
        user.value = response.user;
        tenant.value = response.tenant;
    }

    async function login(credentials: LoginCredentials): Promise<void> {
        const http = requireClient();
        const requestedTenant = credentials.tenantId?.trim() ?? '';

        tenantId.value = requestedTenant.length > 0 ? requestedTenant : null;

        try {
            const response = await http.post<LoginResponse>(
                '/api/tenant/auth/login',
                {
                    email: credentials.email,
                    password: credentials.password,
                    device_name: credentials.deviceName ?? 'web',
                },
                { authenticated: false }
            );

            token.value = response.token;
            storage.write({ token: response.token, tenantId: tenantId.value });
            applySession(response);
        } catch (error) {
            tenantId.value = null;

            throw error;
        }
    }

    /**
     * Loads the current user from the API when a token was persisted. Returns false when there is no valid session.
     */
    async function restoreSession(): Promise<boolean> {
        if (token.value === null) {
            return false;
        }

        if (user.value !== null) {
            return true;
        }

        const http = requireClient();
        isRestoring.value = true;

        try {
            applySession(await http.get<MeResponse>('/api/tenant/auth/me'));

            return true;
        } catch (error) {
            if (error instanceof HttpError && error.status === 401) {
                return false;
            }

            if (error instanceof HttpError && error.status === 404) {
                clearSession();

                return false;
            }

            throw error;
        } finally {
            isRestoring.value = false;
        }
    }

    /**
     * Revokes the token on the API (best effort) and always clears the local session.
     */
    async function logout(): Promise<void> {
        const http = requireClient();

        try {
            await http.post('/api/tenant/auth/logout');
        } catch {
            // The token is dropped locally even if the API call fails.
        }

        clearSession();
    }

    function hasPermission(permission: string): boolean {
        return user.value?.permissions.includes(permission) ?? false;
    }

    return {
        token,
        tenantId,
        user,
        tenant,
        isRestoring,
        isAuthenticated,
        role,
        layout,
        homePath,
        menuItems,
        login,
        restoreSession,
        logout,
        hasPermission,
    };
}
