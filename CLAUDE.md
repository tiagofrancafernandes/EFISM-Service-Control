# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

Multi-tenant SaaS boilerplate: a pnpm + Turborepo monorepo with a Laravel 13 API (`apps/api`) and three Nuxt apps (`apps/site`, `apps/web`, `apps/admin`) sharing `packages/ui` and `packages/config`. `backend/` is a symlink to `apps/api` (the `.http` demo path in the docs uses `backend/dev-contents/...`).

Authoritative rules live in [AGENTS.md](AGENTS.md) (also mirrored in [GEMINI.md](GEMINI.md)), [UNIVERSAL-CODE-STYLE-RULES.md](UNIVERSAL-CODE-STYLE-RULES.md) and [tasks/README.md](tasks/README.md). Read them before non-trivial work. `project-definition.md`, referenced by AGENTS.md, does not currently exist in the repo. For shared UI components (`@saas/ui`), see [docs/ui-components.md](docs/ui-components.md).

## Commands

Run from the repo root unless noted. Requires PHP >= 8.3, PostgreSQL >= 15, Redis >= 7, Node >= 20, pnpm 11.

```bash
pnpm install && (cd apps/api && composer install)
cp apps/api/.env.example apps/api/.env && (cd apps/api && php artisan key:generate && php artisan migrate)

pnpm dev            # all Nuxt apps via turbo (site :3000, web :3001, admin :3002)
pnpm dev:api        # php artisan serve (:8000)
pnpm build          # turbo build of the Nuxt apps
pnpm lint           # turbo lint (prettier --check in packages)

pnpm test           # test:php + test:ui
pnpm test:php       # cd apps/api && php artisan test
pnpm test:ui        # vitest in packages/ui
pnpm lint:php       # pint --test
pnpm format:php     # pint (fix)
pnpm format         # prettier --write . && pint
```

Single tests:

```bash
cd apps/api && php artisan test --filter=TenantSubscriptionMiddlewareTest
cd apps/api && php artisan test tests/Unit/SubscriptionAccessTest.php
pnpm --filter=@saas/ui exec vitest run <path-or-name>
```

Tests run against the PostgreSQL configured in `apps/api/.env` (SQLite is not used) and `RefreshDatabase` **wipes it**: point `DB_DATABASE` at a dedicated `*_test` database. `phpunit.xml` sets `TENANCY_PROVISION_SCHEMA=false`, so `Tenant::create()` only inserts the row. Tests that need real tenant schemas use `Tests\Concerns\InteractsWithTenantSchemas` (no wrapping transaction; it drops tenant schemas and truncates central tables on teardown) and `createTenant()`; run code in a tenant with `$tenant->run(fn () => ...)`.

`pnpm pm2:*` scripts manage all apps via `ecosystem.config.cjs`, which uses the Nitro `.output` build if present and falls back to `npm run dev`.

## API architecture (apps/api)

- **Route groups** are registered in `bootstrap/app.php` (not `RouteServiceProvider`), each with its own prefix and middleware:
  - `routes/public.php` → `/api/public` (no auth)
  - `routes/tenant.php` → `/api/tenant` + `tenant.identify` (`IdentifyTenant`); inside it, `tenant.subscription` (`EnforceSubscriptionAccess`) guards business routes, while `auth/*` stays reachable for read-only tenants
  - `routes/admin.php` → `/api/admin` (Sanctum)
  - `routes/infra.php` → mounted under both `/api/infra` and `/infra` (scheduler/queue/artisan webhook-style endpoints backed by `Services/Domain/Infra*Service`)
  - `routes/api.php` → default `/api` (Sanctum user + preferences)
- **Multi-tenancy**: `stancl/tenancy` with one PostgreSQL schema per tenant (`config/tenancy.php`, `Providers/TenancyServiceProvider.php`, registered in `bootstrap/providers.php`). Creating a `Tenant` synchronously runs `CreateDatabase` → `MigrateDatabase` (`database/migrations/tenant/`) → `SeedDatabase` (`TenantDatabaseSeeder`); `TENANCY_PROVISION_SCHEMA=false` disables it. **Central** schema: `tenants`, `domains`, `plans` and super-admin users. **Tenant** schema: users, roles/permissions and Sanctum tokens (so the same e-mail may exist in several tenants and tokens only validate in their own tenant). `IdentifyTenant` resolves the tenant by request host (registered domain) or the `X-Tenant-ID` header, returns 404 `TENANT_NOT_FOUND` otherwise, and ends tenancy on terminate. Roles (`UserRole`: admin, agent, technician, client) and permissions (`TenantPermission`) are seeded per tenant by `TenantRolesAndPermissionsSeeder`; policies live in `app/Policies`. Tenant login: `POST /api/tenant/auth/login` (`TenantAuthService`); `/api/mobile/login` takes `tenant_identifier` and later mobile calls need `X-Tenant-ID`. Tenant-schema business tables (migrations in `database/migrations/tenant/`): `ticket_sequences`, `tickets`, `ticket_timelines` (append-only, `is_internal` flag), `service_records` (append-only), `service_orders`, `sla_policies`, `sla_settings`, `categories`, `tags`, `attachments`, `faq_articles`, `faq_article_views`, `customers`, `departments`. After pulling new tenant migrations or permissions, run `php artisan tenants:migrate` for existing tenants (and re-run `TenantRolesAndPermissionsSeeder` when permissions change). The FAQ now lives in the tenant schema (the old central `/api/knowledge-base/*` routes were removed).
- **MVP domain routes** (all under `/api/tenant`, tenant header/host required): public and unauthenticated `public/faq/{categories,articles,articles/{slug}}` and `public/tickets/lookup` (reachable even with an expired subscription); `tickets` (+ `status`, `assignee`, `timeline`, `replies`, `notes`, `service-records`), `tickets/{id}/service-orders` (conversion), `service-orders/{id}/{start,draft,photos,signature,complete,pdf,cancel}`, admin `faq/articles`, `sla-policies`, `sla/*`. Ticket open assigns protocol `YYYY-NNNNNN` and enrolls the SLA; completing an order resolves its ticket and generates the PDF. `tests/Feature/MvpEndToEndFlowTest.php` exercises the full flow (FAQ, ticket, reply/tag/conversion, field execution, PDF, closing) and runs it in two tenants in parallel to prove isolation.
- **Subscriptions**: access is driven only by `paid_until` / `trial_ends_at` on `Tenant` (`config/subscription.php`: trial days, grace period days, default gateway). `EnforceSubscriptionAccess` returns 403 on write methods when expired and adds the `X-Subscription-Warning` header during grace. `SubscriptionAccessService` holds the rules; `SubscriptionCycleSyncService` + the `subscriptions:check-cycles` command (scheduled daily in `routes/console.php`) sync state.
- **Payments**: `Contracts/PaymentGatewayInterface` with `Stripe`/`Asaas` adapters in `Services/Payment/Adapters`, selected by `PaymentManager::resolve()`; data moves through typed DTOs in `app/DTOs`.
- **Enums**: status columns are `VARCHAR(50)`/`SMALLINT` (never native PG ENUM), cast to backed enums in `app/Enums` via model `$casts`.

## Code conventions that differ from Laravel defaults

- Every PHP file starts with `declare(strict_types=1);`; full parameter/return types.
- Domain services are `final class` with static methods wrapped in `if (!class_exists(X::class)) { ... }` (see `PaymentManager`, `Services/Domain/*`).
- No `else`, max one level of `if` nesting, explicit braces, early returns, blank lines between logical blocks. Use `static::` not `self::`. No `@` suppression.
- Use `$request->input('email')`, not `$request->email`.
- Code, comments and docs in English; 4-space indentation (Pint for PHP, Prettier for the rest).
- Any new/changed route needs a `*-demo.http` file in `apps/api/dev-contents/demo-requests/`.
- Every business rule, service, policy and endpoint needs tests covering happy and sad paths (401/403, validation, expired trial/subscription, etc.).

## Frontend

`apps/web` is the tenant app with role-based areas: `/agent/*` (agents/admin), `/technician/*` (field execution PWA: installable via `public/manifest.webmanifest` and a basic `public/sw.js`, signature canvas, photo upload) and `/portal/*` (client portal with FAQ, ticket lookup and progress). `apps/faq` and `apps/mobile` are separate workspaces (`pnpm --filter @saas/faq test`, `pnpm --filter @saas/web test`).

Nuxt apps use Vue 3 Composition API + TypeScript + Tailwind v4. Icons only via `iconify-icon` (`collection:name`). Subscription read-only/grace state is handled by `useSubscription()` from `@saas/ui` plus a global HTTP interceptor reacting to 403 and `X-Subscription-Warning`. For conditional Vue classes use object syntax, never ternaries.

## Task workflow

Work is tracked in `tasks/` (`plans/` → `doing/` → `done/`, plus `paused/`, `drafts/`); only one task may be in `doing/` (besides the MVP epic `001-01`, which stays there with its task checklist). Plan files are named `NNN-sequence-title-MMM.md`. Before moving a task to `done/`, `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` and `pnpm build` must pass, then commit with Conventional Commits. Commit messages must not mention Claude.
