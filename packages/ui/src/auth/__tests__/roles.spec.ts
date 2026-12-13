import { describe, it, expect } from 'vitest';
import {
    canAccessPath,
    getHomePathForRole,
    getLayoutForRole,
    getMenuItemsForRole,
    resolvePrimaryRole,
    resolveRouteAccess,
} from '../roles';
import type { UserRole } from '../types';

const ROLES: UserRole[] = ['admin', 'agent', 'technician', 'client'];

describe('resolvePrimaryRole', () => {
    it('happy path picks the most privileged known role', () => {
        expect(resolvePrimaryRole(['client', 'agent'])).toBe('agent');
        expect(resolvePrimaryRole(['technician', 'admin'])).toBe('admin');
    });

    it('sad path returns null for unknown or empty roles', () => {
        expect(resolvePrimaryRole([])).toBeNull();
        expect(resolvePrimaryRole(['super-admin', 'tenant-user'])).toBeNull();
    });
});

describe('layouts and homes', () => {
    it('maps each role to its layout and home', () => {
        expect(getLayoutForRole('admin')).toBe('agent');
        expect(getLayoutForRole('agent')).toBe('agent');
        expect(getLayoutForRole('technician')).toBe('technician');
        expect(getLayoutForRole('client')).toBe('client');
        expect(getHomePathForRole('client')).toBe('/portal');
        expect(getHomePathForRole('technician')).toBe('/technician');
        expect(getHomePathForRole('agent')).toBe('/agent');
    });
});

describe('getMenuItemsForRole', () => {
    it('happy path returns only items of the role', () => {
        for (const role of ROLES) {
            const items = getMenuItemsForRole(role);

            expect(items.length).toBeGreaterThan(0);
            expect(items.every((item) => item.roles.includes(role))).toBe(true);
        }
    });

    it('sad path never exposes items of another profile', () => {
        const clientPaths = getMenuItemsForRole('client').map((item) => item.to);
        const technicianPaths = getMenuItemsForRole('technician').map((item) => item.to);
        const agentPaths = getMenuItemsForRole('agent').map((item) => item.to);

        expect(clientPaths.every((path) => path.startsWith('/portal'))).toBe(true);
        expect(technicianPaths.every((path) => path.startsWith('/technician'))).toBe(true);
        expect(agentPaths.some((path) => path.startsWith('/portal'))).toBe(false);
        expect(agentPaths.some((path) => path.startsWith('/agent/admin'))).toBe(false);
    });

    it('gives the client portal entries for a new ticket and the protocol lookup', () => {
        const paths = getMenuItemsForRole('client').map((item) => item.to);

        expect(paths).toEqual(['/portal', '/portal/tickets/new', '/portal/lookup', '/portal/faq']);
    });

    it('lists service orders for agents and admins only', () => {
        expect(getMenuItemsForRole('agent').some((item) => item.to === '/agent/service-orders')).toBe(true);
        expect(getMenuItemsForRole('admin').some((item) => item.to === '/agent/service-orders')).toBe(true);
        expect(getMenuItemsForRole('client').some((item) => item.to === '/agent/service-orders')).toBe(false);
        expect(getMenuItemsForRole('technician').some((item) => item.to === '/agent/service-orders')).toBe(false);
    });

    it('only admin sees admin menu items', () => {
        expect(getMenuItemsForRole('admin').some((item) => item.to === '/agent/admin/users')).toBe(true);
        expect(getMenuItemsForRole('agent').some((item) => item.to === '/agent/admin/users')).toBe(false);
    });

    it('sad path returns no items without role', () => {
        expect(getMenuItemsForRole(null)).toEqual([]);
    });

    it('every menu item points to a path the role can access', () => {
        for (const role of ROLES) {
            for (const item of getMenuItemsForRole(role)) {
                expect(canAccessPath(item.to, role)).toBe(true);
            }
        }
    });
});

describe('canAccessPath', () => {
    it.each([
        ['/agent', 'admin', true],
        ['/agent/tickets', 'agent', true],
        ['/agent/admin/users', 'admin', true],
        ['/agent/admin/users', 'agent', false],
        ['/agent', 'technician', false],
        ['/agent', 'client', false],
        ['/technician', 'technician', true],
        ['/technician/orders/1', 'technician', true],
        ['/technician', 'agent', false],
        ['/technician', 'client', false],
        ['/portal', 'client', true],
        ['/portal/faq', 'client', true],
        ['/portal', 'agent', false],
        ['/portal', 'technician', false],
        ['/agentx', 'agent', false],
        ['/unknown', 'admin', false],
    ] as Array<[string, UserRole, boolean]>)('%s for %s -> %s', (path, role, expected) => {
        expect(canAccessPath(path, role)).toBe(expected);
    });
});

describe('resolveRouteAccess', () => {
    it('allows guests on the login page', () => {
        expect(resolveRouteAccess({ path: '/login', isAuthenticated: false, role: null })).toEqual({ allowed: true });
    });

    it('sad path redirects guests to login', () => {
        expect(resolveRouteAccess({ path: '/agent', isAuthenticated: false, role: null })).toEqual({
            allowed: false,
            reason: 'unauthenticated',
            redirect: '/login',
        });
    });

    it('allows a profile inside its own area', () => {
        expect(resolveRouteAccess({ path: '/portal/faq', isAuthenticated: true, role: 'client' })).toEqual({
            allowed: true,
        });
    });

    it('sad path sends a profile back to its own home when entering another area', () => {
        expect(resolveRouteAccess({ path: '/agent', isAuthenticated: true, role: 'client' })).toEqual({
            allowed: false,
            reason: 'forbidden',
            redirect: '/portal',
        });
        expect(resolveRouteAccess({ path: '/portal', isAuthenticated: true, role: 'technician' })).toMatchObject({
            allowed: false,
            redirect: '/technician',
        });
        expect(
            resolveRouteAccess({ path: '/agent/admin/settings', isAuthenticated: true, role: 'agent' })
        ).toMatchObject({
            allowed: false,
            redirect: '/agent',
        });
    });

    it('redirects authenticated users from login and root to their home', () => {
        expect(resolveRouteAccess({ path: '/login', isAuthenticated: true, role: 'technician' })).toMatchObject({
            redirect: '/technician',
        });
        expect(resolveRouteAccess({ path: '/', isAuthenticated: true, role: 'admin' })).toMatchObject({
            redirect: '/agent',
        });
    });

    it('sad path blocks authenticated users without a known role', () => {
        expect(resolveRouteAccess({ path: '/agent', isAuthenticated: true, role: null })).toEqual({
            allowed: false,
            reason: 'no-role',
            redirect: '/login',
        });
        expect(resolveRouteAccess({ path: '/login', isAuthenticated: true, role: null })).toEqual({ allowed: true });
    });
});
