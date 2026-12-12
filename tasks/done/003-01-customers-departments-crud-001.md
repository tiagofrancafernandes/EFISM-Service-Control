# Tarefa: CRUD de Clientes e Departamentos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 1
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12
**Concluído em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `003` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-02

---

## Contexto
`customers` (empresas/clientes atendidos) e `departments` (filas: TI, Manutenção, Financeiro) são base de todo chamado e OS.

## Escopo de Trabalho
- [x] Pivô `department_user` e escopo do `agent` por departamento nas policies (herdado da 002-02); registrar `Gate::policy()` de `CustomerPolicy`/`DepartmentPolicy`
- [x] Migrations tenant: `customers` (nome, documento, contatos, endereço), `departments` (nome, slug, ativo, e-mail), pivot `department_user`
- [x] Models, Form Requests, Resources e controllers; listagem paginada com busca
- [x] Vínculo usuário `client` ↔ `customer`
- [x] Departamento padrão para abertura automática de chamados (`is_default`)
- [x] Rotas em `/api/tenant/customers` e `/api/tenant/departments` + `.http`
- [x] Testes happy/sad (validação, duplicidade de documento, permissão, isolamento entre tenants)

## Critérios de Aceite
- Exclusão bloqueada (422/409) quando há chamados vinculados
- Apenas `admin` altera departamentos; `agent` apenas lê
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- Tabelas no schema do tenant: `customers`, `departments` (índice único parcial garante um único `is_default`), pivô `department_user` e `users.customer_id` (nullable, `nullOnDelete`).
- `document` é normalizado para apenas dígitos (CPF 11 / CNPJ 14) e é único por tenant; vários clientes sem documento são permitidos.
- Rotas: `apiResource` `/api/tenant/customers` e `/api/tenant/departments`, mais `PUT /api/tenant/departments/{department}/users` (substitui a equipe). Listagens paginadas (`per_page` até 100) com `search` e `is_active`.
- Escopo por departamento: `TenantPolicy::inDepartmentScope()` (admin sem escopo; demais só departamentos do pivô; registros sem departamento não têm escopo) aplicado em `TicketPolicy` (view/update/assign/convert). `DepartmentPolicy::view` e a listagem limitam agent/technician aos próprios departamentos.
- Vínculo `client` ↔ `customer` via `customer_id` em `/api/tenant/users` (somente role `client`); `department_ids` (somente staff). Trocar de role remove vínculos inválidos. `GET` de usuário expõe `customer_id` e `department_ids`.
- Departamento padrão: `DepartmentService::defaultDepartment()`; deve estar ativo, não pode ser desmarcado diretamente (escolher outro padrão) nem excluído.
- Exclusão bloqueada (422) com chamados vinculados: como a tabela `tickets` só nasce na 004-01, a checagem usa `Schema::hasTable/hasColumn('tickets')` e é coberta por teste que cria uma tabela `tickets` temporária. A 004-01 deve manter `customer_id`/`department_id` em `tickets`.
- `Gate::policy()` registrado em `AppServiceProvider` para `Customer` e `Department`. `Ticket`/`ServiceOrder`/`SlaPolicy` seguem para suas tarefas.
- Nenhum departamento padrão é semeado na criação do tenant (evita surpresas em listagens); pode ser criado pelo admin.

## Resultado Final
- Models, migrations, factories, services (`CustomerService`, `DepartmentService`), Form Requests, Resources e controllers entregues; demos em `customers-demo.http` e `departments-demo.http`.
- Testes: `CustomerManagementTest`, `DepartmentManagementTest`, `DepartmentScopingPolicyTest` (happy/sad: 401/403/404/422, duplicidade de documento, isolamento entre tenants, assinatura expirada, exclusão bloqueada). Suíte completa e pint passando.
- `pnpm test`/`pnpm build`/`pnpm format` sem alteração de front-end.
