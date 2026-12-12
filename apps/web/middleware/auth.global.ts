import { resolveRouteAccess, useAuthSession } from '@saas/ui';

export default defineNuxtRouteMiddleware(async (to) => {
    const session = useAuthSession();

    if (session.isAuthenticated.value) {
        await session.restoreSession();
    }

    const decision = resolveRouteAccess({
        path: to.path,
        isAuthenticated: session.isAuthenticated.value,
        role: session.role.value,
    });

    if (decision.allowed) {
        return;
    }

    if (decision.reason === 'no-role') {
        await session.logout();
    }

    if (to.path === decision.redirect) {
        return;
    }

    return navigateTo(decision.redirect);
});
