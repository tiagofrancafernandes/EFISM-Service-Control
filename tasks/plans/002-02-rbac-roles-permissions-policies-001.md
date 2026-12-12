# Tarefa: RBAC por Tenant: perfis e permissões

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 1
**Status:** 🔵 Planning
**Prioridade:** `002` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 002-01

---

## Contexto
Quatro perfis operam o sistema: `admin`, `agent`, `technician`, `client`. As permissões vivem no schema do tenant e todo endpoint precisa de policy.

## Escopo de Trabalho
- [ ] `RolesAndPermissionsSeeder` executado na criação do tenant (idempotente)
- [ ] Matriz de permissões (ex.: `tickets.view-any`, `tickets.reply-internal`, `service-orders.execute`, `sla.manage`, `faq.manage`) documentada em Notas Técnicas
- [ ] Enum `UserRole` (backed enum) e helpers de checagem
- [ ] Policies: `TicketPolicy`, `ServiceOrderPolicy`, `CustomerPolicy`, `DepartmentPolicy`, `SlaPolicyPolicy`
- [ ] `client` enxerga apenas os próprios chamados/OS; `technician` apenas OS atribuídas; `agent` o que é do(s) seu(s) departamento(s)
- [ ] CRUD de usuários do tenant (admin) com atribuição de perfil e de departamentos
- [ ] Testes: cada perfil x cada ação (permitido e negado)

## Critérios de Aceite
- Matriz de acesso coberta por testes parametrizados (happy + sad)
- Usuário de um tenant nunca recebe permissão de outro
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits
