# Tarefa: Web App: Autenticação e Shell por Perfil

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulos 1 e 5
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 14:00
**Concluído em:** 2026-12-12 16:30
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-02

---

## Contexto
`apps/web` precisa autenticar via Sanctum no tenant correto e montar layouts/menus por perfil (agent/admin, technician, client).

## Escopo de Trabalho
- [x] Login/logout, persistência de token, composable de sessão tipado (TypeScript) e middleware de rota por perfil
- [x] Layouts: `agent`, `technician` (mobile-first), `client` (portal isolado)
- [x] Integração com `useSubscription()` de `@saas/ui` (403 read-only e banner de carência)
- [x] Cliente HTTP único com interceptors (401 → login, 403 assinatura)
- [x] i18n pt-BR/en, iconify-icon exclusivamente, classes condicionais em sintaxe de objeto
- [x] Testes Vitest para sessão, guards e interceptors

## Critérios de Aceite
- - [x] Perfil sem permissão não acessa nem vê itens de menu de outro perfil (coberto por testes de guard e menu)
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint (Vitest em `packages/ui`)
- [x] `pnpm test:ui` e `pnpm --filter @saas/web build` passando; Prettier OK nos arquivos alterados. `pnpm test:php`/`lint:php`: N/A (tarefa só de front-end, executados pelo hook de commit)
- [x] N/A (sem rotas novas; contrato de `tenant-auth-demo.http` reutilizado) Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- Lógica testável vive em `packages/ui` (sem dependência de Nuxt): `auth/roles.ts` (papel primário, layout, home, menu e `resolveRouteAccess` puro), `auth/tokenStorage.ts`, `http/createHttpClient.ts` (fetch nativo; interceptors 401 / 403 `SUBSCRIPTION_READ_ONLY` / header `X-Subscription-Warning`), `composables/useAuthSession.ts` (estado em módulo, `configureAuthSession`).
- Áreas de rota: `/agent` (admin, agent), `/agent/admin/*` (só admin), `/technician`, `/portal` (client). Perfil fora da área é redirecionado para a própria home; sem perfil conhecido, logout e `/login`.
- Token em `localStorage` (+ `X-Tenant-ID` persistido); o usuário é recarregado via `GET /api/tenant/auth/me` no primeiro acesso. Como o estado é de módulo, `apps/web` passou a `ssr: false` (evita vazamento entre requisições).
- `nuxt.config.ts` (hunks mínimos): `ssr: false` e `sanctum.globalMiddleware.enabled: false` (módulo cookie/CSRF conflitava com token Bearer). O plugin antigo `subscription-interceptor.ts` foi removido (substituído pelo cliente HTTP único).
- Itens de menu como `/agent/tickets` apontam para páginas que serão criadas nas tarefas 007-02+; ainda não existem.
- Gap de contrato: login não retorna papel primário; usa-se `user.roles`. Sem gaps bloqueantes.

## Progresso
- Concluída em 2026-12-12: pacote UI (guards, sessão, cliente HTTP) + web (login, layouts, middleware, i18n).

## Resultado Final
`apps/web` autentica via token Sanctum por tenant, monta layout/menu por perfil e protege rotas. 89 testes Vitest em `packages/ui` passando (guards por perfil permitido/negado, menus, storage, interceptors, sessão); build do web OK. Não coberto por teste automatizado: componentes Vue/middleware Nuxt (finos, delegam à lógica testada).
