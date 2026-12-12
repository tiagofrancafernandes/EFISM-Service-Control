export type UserRole = 'admin' | 'agent' | 'technician' | 'client';

export type LayoutName = 'agent' | 'technician' | 'client';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    customer_id: number | null;
    department_ids: number[];
    roles: string[];
    permissions: string[];
}

export interface AuthTenant {
    id: string | null;
    name: string | null;
    status: string | null;
}

export interface LoginCredentials {
    email: string;
    password: string;
    tenantId?: string;
    deviceName?: string;
}

export interface LoginResponse {
    token: string;
    token_type: string;
    tenant: AuthTenant;
    user: AuthUser;
}

export interface MeResponse {
    tenant: AuthTenant;
    user: AuthUser;
}

export interface StoredSession {
    token: string;
    tenantId: string | null;
}

export interface AuthStorage {
    read(): StoredSession | null;
    write(session: StoredSession): void;
    clear(): void;
}

export interface MenuItem {
    key: string;
    labelKey: string;
    icon: string;
    to: string;
    roles: UserRole[];
}

export type RouteDecision =
    { allowed: true } | { allowed: false; reason: 'unauthenticated' | 'forbidden' | 'no-role'; redirect: string };
