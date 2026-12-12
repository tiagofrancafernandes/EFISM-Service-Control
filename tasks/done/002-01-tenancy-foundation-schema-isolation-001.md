# Tarefa: Fundação Multi-Tenant (schema por tenant)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 1
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12
**Concluído em:** 2026-12-12
**Responsável:** Tiago França (executado com Claude Code)
**Prioridade:** `002` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** —

---

## Contexto
Hoje as rotas `/api/tenant` não inicializam o tenant, não existe `database/migrations/tenant/` e usuários/tokens ficam no banco central. Como todo dado de chamados, protocolos e atendimentos é sensível e por cliente, o isolamento por schema PostgreSQL (`stancl/tenancy`) precisa estar provado **antes** de qualquer tabela de negócio.

## ⚠️ Decisões a tomar no início (registrar em Notas Técnicas)
1. **Onde vivem os usuários?** Recomendado: usuários, roles e tokens Sanctum **dentro do schema do tenant** (um e-mail pode existir em tenants diferentes); central guarda só `tenants`, `domains`, `plans` e super-admins.
2. **Identificação do tenant:** domínio/subdomínio (`InitializeTenancyByDomainOrSubdomain`) para web; header `X-Tenant-ID` / `tenant_identifier` para mobile e API pública.
3. **Base de conhecimento atual** usa coluna `tenant_id` em tabela central (trabalho em andamento) — alinhar com a decisão acima (ver tarefa 009-01).

## Escopo de Trabalho
- [x] Criar `database/migrations/tenant/` e mover para lá as migrations de tenant (users, permissions, tokens, tags)
- [x] Aplicar middleware de inicialização de tenancy (+ `PreventAccessFromCentralDomains`) ao grupo `/api/tenant` em `bootstrap/app.php`, antes de `tenant.subscription`
- [x] Fluxo de criação de tenant: schema + migrate + seed inicial (admin do tenant) via `TenantCreated`
- [x] Login Sanctum resolvendo o tenant (web por domínio, mobile por `tenant_identifier`)
- [x] Rotas centrais (`/api/admin`, `/api/public`, infra) continuam no contexto central
- [x] Filas/cache/storage tenant-aware (bootstrappers já listados em `config/tenancy.php`)
- [x] Factory/trait de teste para criar e inicializar tenants

## Critérios de Aceite
- Dois tenants criados em teste: dados e usuários de um **nunca** aparecem no outro (teste de isolamento)
- Requisição sem tenant válido em `/api/tenant/*` retorna 404/403
- Tenant suspenso/expirado continua respeitando `EnforceSubscriptionAccess`
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Resultado Final

**Descoberta:** o `TenancyServiceProvider` não estava registrado em `bootstrap/providers.php`, então nenhum evento do `stancl/tenancy` rodava (tenancy inerte). Além disso, o `mapRoutes()` dele montaria `routes/tenant.php` na raiz, sem prefixo nem `tenant.subscription`; foi removido.

**Decisões tomadas**
- Usuários, roles/permissões e tokens Sanctum vivem no **schema do tenant**; o central mantém `tenants`, `domains`, `plans` e super-admins (migrations centrais intactas).
- Identificação por domínio registrado ou header `X-Tenant-ID` (`IdentifyTenant`); 404 `TENANT_NOT_FOUND` sem tenant; tenancy encerrada em `terminate` apenas quando o middleware a iniciou.
- `auth/*` fica fora de `tenant.subscription`: tenant expirado ainda faz login e continua somente leitura.
- `/api/mobile/login` (trabalho em andamento) passou a entrar no schema do tenant e delega a `TenantAuthService`; `me`/`logout` mobile exigem `X-Tenant-ID`.
- `TENANCY_PROVISION_SCHEMA` (config `tenancy.provision_schema`) liga/desliga a criação de schema; `phpunit.xml` o desliga por padrão e `InteractsWithTenantSchemas` o liga nos testes que precisam de schema real.
- `central_connection` agora cai em `pgsql` (antes `central`, que não existe) quando `DB_CONNECTION` não está definido.

**Pendências / próximos passos**
- `/api/user` e `/api/user/preferences` continuam centrais (só super-admin); preferências de usuários de tenant ficam para a 002-02/007-01.
- `TenantDatabaseSeeder` cria apenas `tenant-admin`/`tenant-user`; os 4 perfis reais entram na 002-02.
- Tabelas da base de conhecimento seguem centrais com `tenant_id` (tarefa 009-01); tabelas de tags (migration não commitada) devem ir para `migrations/tenant` (003-02).

**Validação:** `phpunit` 135 testes / 399 asserções OK (2 execuções consecutivas, sem schemas órfãos), `pint` OK, `pnpm test:ui` 33 OK, `pnpm build` 5/5 OK.
