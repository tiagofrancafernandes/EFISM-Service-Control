interface MobileUser {
    id: number;
    name: string;
    email: string;
    roles: string[];
    permissions: string[];
}

interface MobileTenant {
    id: string;
    name: string;
    status: string;
}

interface MobileLoginResponse {
    token: string;
    token_type: string;
    tenant: MobileTenant;
    user: MobileUser;
}

export const useMobileAuth = () => {
    const config = useRuntimeConfig();
    const token = useState<string | null>('mobile_token', () => null);
    const tenant = useState<MobileTenant | null>('mobile_tenant', () => null);
    const user = useState<MobileUser | null>('mobile_user', () => null);

    const isAuthenticated = computed(() => Boolean(token.value && user.value));
    const permissions = computed(() => user.value?.permissions ?? []);

    const hasPermission = (permission: string): boolean => {
        if (user.value?.roles.includes('admin')) {
            return true;
        }
        return permissions.value.includes(permission);
    };

    const login = async (tenantIdentifier: string, email: string, password: string): Promise<void> => {
        const response = await $fetch<MobileLoginResponse>(`${config.public.apiBase}/mobile/login`, {
            method: 'POST',
            body: {
                tenant_identifier: tenantIdentifier,
                email,
                password,
                device_name: 'efism-mobile-web',
            },
        });

        token.value = response.token;
        tenant.value = response.tenant;
        user.value = response.user;
    };

    const logout = async (): Promise<void> => {
        if (token.value) {
            await $fetch(`${config.public.apiBase}/mobile/logout`, {
                method: 'POST',
                headers: {
                    Authorization: `Bearer ${token.value}`,
                },
            }).catch(() => {});
        }
        token.value = null;
        tenant.value = null;
        user.value = null;
    };

    return {
        token,
        tenant,
        user,
        permissions,
        isAuthenticated,
        hasPermission,
        login,
        logout,
    };
};
