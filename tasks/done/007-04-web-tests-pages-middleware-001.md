# Task: Web Tests - Pages, Layouts, Middleware and Auth Plugin

**Priority:** 007
**Sequence:** 04
**Title:** Web tests for pages, layouts, route middleware and auth plugin
**Version:** 001
**Status:** ✅ Concluído
**Epic:** 001-01 efism-service-control-mvp (follow-up of 007-01)

---

## 🎯 Context & Business Objective

Task 007-01 delivered token auth, role-based layouts, the Nuxt route middleware and pages in `apps/web`, with the guard/session/HTTP logic tested in `packages/ui`. `apps/web` itself had no test setup, leaving its Vue pages, layouts, middleware and plugin untested.

## 📋 Checklist

- [x] Vitest setup for `apps/web` (happy-dom, `@vitejs/plugin-vue`, `@vue/test-utils`, `vue-i18n`; same approach as `apps/site`, no extra Nuxt test dependency).
- [x] `test` script in `apps/web/package.json` and `test:web` in the root `package.json`, included in `pnpm test`.
- [x] Route middleware: unauthenticated -> login, wrong role -> own home, allowed role passes, login/root redirect, session restoration, tenant gone, unknown role, read-only subscription.
- [x] Login page: render, success per role, required-field errors, 422, 404, 500/network errors, loading state.
- [x] Layouts and menus: items per role (agent, admin, technician, client) without other profiles' items, orientations, account actions, subscription banners.
- [x] Logout flow: token revoked, storage cleared, redirect; API failure still clears the session.
- [x] Token persistence and restoration on boot (auth plugin): hydration, corrupted payload, 401 redirect, no loop on the login page.
- [x] Prettier applied to the new files.
- [ ] `pnpm --filter @saas/web build` green: blocked by unrelated, uncommitted work in `packages/ui` (imports `@iconify/vue`, not installed).

## 🏁 Resultado Final

49 Vitest tests in `apps/web/tests` (5 spec files) pass. `@saas/ui` is aliased to `tests/uiEntry.ts`, which re-exports only the package sources used by the web app, so the tests do not depend on unrelated components being added to the `packages/ui` index. The Nuxt auto-imports used by the sources are stubbed as globals in `tests/setup.ts`.
