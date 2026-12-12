# Tarefa: RBAC por Tenant: perfis e permissões

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 1
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12
**Concluído em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `002` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 002-01

---

## Contexto
Quatro perfis operam o sistema: `admin`, `agent`, `technician`, `client`. As permissões vivem no schema do tenant e todo endpoint precisa de policy.

## Escopo de Trabalho
- [x] `RolesAndPermissionsSeeder` executado na criação do tenant (idempotente)
- [x] Matriz de permissões (ex.: `tickets.view-any`, `tickets.reply-internal`, `service-orders.execute`, `sla.manage`, `faq.manage`) documentada em Notas Técnicas
- [x] Enum `UserRole` (backed enum) e helpers de checagem
- [x] Policies: `TicketPolicy`, `ServiceOrderPolicy`, `CustomerPolicy`, `DepartmentPolicy`, `SlaPolicyPolicy`
- [x] `client` enxerga apenas os próprios chamados/OS; `technician` apenas OS atribuídas (escopo do `agent` por departamento movido para 003-01)
- [x] CRUD de usuários do tenant (admin) com atribuição de perfil (atribuição de departamentos movida para 003-01, que cria `departments`)
- [x] Testes: cada perfil x cada ação (permitido e negado)

## Critérios de Aceite
- Matriz de acesso coberta por testes parametrizados (happy + sad)
- Usuário de um tenant nunca recebe permissão de outro
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm lint:php` passando (suíte completa: 213 testes; `pnpm test`/`build` sem alteração de front)
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas — Matriz de permissões
Fonte da verdade: `App\Enums\UserRole::permissions()` e `App\Enums\TenantPermission`; semeada por `TenantRolesAndPermissionsSeeder` (idempotente, chamado por `TenantDatabaseSeeder`).

| Permissão | admin | agent | technician | client |
| :--- | :-: | :-: | :-: | :-: |
| tickets.view-any / update / assign / convert-to-os | ✔ | ✔ | | |
| tickets.view-own | ✔ | | | ✔ |
| tickets.create / reply-public | ✔ | ✔ | | ✔ |
| tickets.reply-internal | ✔ | ✔ | ✔ | |
| tickets.delete | ✔ | | | |
| service-orders.view-any / create / assign / cancel | ✔ | ✔ | | |
| service-orders.view-assigned / execute | ✔ | | ✔ | |
| service-orders.view-own | ✔ | | | ✔ |
| customers.view-any | ✔ | ✔ | | |
| departments.view-any | ✔ | ✔ | ✔ | |
| sla.view | ✔ | ✔ | | |
| customers/departments/sla/faq `.manage`, users.manage | ✔ | | | |
| faq.view | ✔ | ✔ | ✔ | ✔ |

## Resultado Final
- Enums `UserRole`/`TenantPermission`, seeder de perfis, 5 policies de recurso (`TicketPolicy`, `ServiceOrderPolicy`, `CustomerPolicy`, `DepartmentPolicy`, `SlaPolicyPolicy`) + `UserPolicy`, todas sobre `TenantPolicy`. As policies de recurso recebem `Model` genérico e serão registradas com `Gate::policy()` quando os models nascerem (003-01, 004-01, 005-01, 006-01).
- CRUD `/api/tenant/users` (`TenantUserService`, `TenantUserController`): não permite excluir a si mesmo nem remover o último admin.
- Os perfis `tenant-admin`/`tenant-user` foram substituídos pelos 4 perfis reais.
- Testes: 213 OK (605 assertions), pint OK.
- Pendente para 003-01: pivô usuário↔departamento e escopo do `agent` por departamento.
