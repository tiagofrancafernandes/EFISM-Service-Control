import type { LayoutName, MenuItem, RouteDecision, UserRole } from './types';

export const LOGIN_PATH = '/login';

const ROLE_PRIORITY: UserRole[] = ['admin', 'agent', 'technician', 'client'];

const ROLE_LAYOUTS: Record<UserRole, LayoutName> = {
    admin: 'agent',
    agent: 'agent',
    technician: 'technician',
    client: 'client',
};

const ROLE_HOMES: Record<UserRole, string> = {
    admin: '/agent',
    agent: '/agent',
    technician: '/technician',
    client: '/portal',
};

/**
 * Route areas and the roles allowed to enter them. The first matching prefix wins.
 */
const AREA_ROLES: Array<{ prefix: string; roles: UserRole[] }> = [
    { prefix: '/agent/admin', roles: ['admin'] },
    { prefix: '/agent', roles: ['admin', 'agent'] },
    { prefix: '/technician', roles: ['technician'] },
    { prefix: '/portal', roles: ['client'] },
];

const MENU_ITEMS: MenuItem[] = [
    {
        key: 'agent.dashboard',
        labelKey: 'menu.dashboard',
        icon: 'tabler:layout-dashboard',
        to: '/agent',
        roles: ['admin', 'agent'],
    },
    {
        key: 'agent.tickets',
        labelKey: 'menu.tickets',
        icon: 'tabler:ticket',
        to: '/agent/tickets',
        roles: ['admin', 'agent'],
    },
    {
        key: 'agent.orders',
        labelKey: 'menu.serviceOrders',
        icon: 'tabler:tool',
        to: '/agent/service-orders',
        roles: ['admin', 'agent'],
    },
    {
        key: 'agent.customers',
        labelKey: 'menu.customers',
        icon: 'tabler:users',
        to: '/agent/customers',
        roles: ['admin', 'agent'],
    },
    { key: 'admin.users', labelKey: 'menu.users', icon: 'tabler:user-cog', to: '/agent/admin/users', roles: ['admin'] },
    {
        key: 'admin.departments',
        labelKey: 'menu.departments',
        icon: 'tabler:building',
        to: '/agent/admin/departments',
        roles: ['admin'],
    },
    { key: 'admin.sla', labelKey: 'menu.sla', icon: 'tabler:clock-check', to: '/agent/admin/sla', roles: ['admin'] },
    {
        key: 'admin.settings',
        labelKey: 'menu.settings',
        icon: 'tabler:settings',
        to: '/agent/admin/settings',
        roles: ['admin'],
    },
    {
        key: 'technician.orders',
        labelKey: 'menu.myServiceOrders',
        icon: 'tabler:clipboard-list',
        to: '/technician',
        roles: ['technician'],
    },
    { key: 'client.tickets', labelKey: 'menu.myTickets', icon: 'tabler:ticket', to: '/portal', roles: ['client'] },
    {
        key: 'client.newTicket',
        labelKey: 'menu.newTicket',
        icon: 'tabler:plus',
        to: '/portal/tickets/new',
        roles: ['client'],
    },
    {
        key: 'client.lookup',
        labelKey: 'menu.lookup',
        icon: 'tabler:search',
        to: '/portal/lookup',
        roles: ['client'],
    },
    { key: 'client.faq', labelKey: 'menu.faq', icon: 'tabler:help-circle', to: '/portal/faq', roles: ['client'] },
];

export function isUserRole(value: string): value is UserRole {
    return (ROLE_PRIORITY as string[]).includes(value);
}

/**
 * Picks the most privileged known role from the roles returned by the API.
 */
export function resolvePrimaryRole(roles: string[]): UserRole | null {
    for (const role of ROLE_PRIORITY) {
        if (roles.includes(role)) {
            return role;
        }
    }

    return null;
}

export function getLayoutForRole(role: UserRole): LayoutName {
    return ROLE_LAYOUTS[role];
}

export function getHomePathForRole(role: UserRole): string {
    return ROLE_HOMES[role];
}

export function getMenuItemsForRole(role: UserRole | null): MenuItem[] {
    if (role === null) {
        return [];
    }

    return MENU_ITEMS.filter((item) => item.roles.includes(role));
}

function matchesPrefix(path: string, prefix: string): boolean {
    return path === prefix || path.startsWith(`${prefix}/`);
}

export function canAccessPath(path: string, role: UserRole): boolean {
    const area = AREA_ROLES.find((entry) => matchesPrefix(path, entry.prefix));

    if (!area) {
        return false;
    }

    return area.roles.includes(role);
}

export interface RouteGuardInput {
    path: string;
    isAuthenticated: boolean;
    role: UserRole | null;
}

/**
 * Pure route guard: decides whether the current session may enter the path.
 */
export function resolveRouteAccess(input: RouteGuardInput): RouteDecision {
    const isLoginPath = input.path === LOGIN_PATH;

    if (!input.isAuthenticated) {
        if (isLoginPath) {
            return { allowed: true };
        }

        return { allowed: false, reason: 'unauthenticated', redirect: LOGIN_PATH };
    }

    if (input.role === null) {
        if (isLoginPath) {
            return { allowed: true };
        }

        return { allowed: false, reason: 'no-role', redirect: LOGIN_PATH };
    }

    const home = getHomePathForRole(input.role);

    if (isLoginPath || input.path === '/') {
        return { allowed: false, reason: 'forbidden', redirect: home };
    }

    if (!canAccessPath(input.path, input.role)) {
        return { allowed: false, reason: 'forbidden', redirect: home };
    }

    return { allowed: true };
}
