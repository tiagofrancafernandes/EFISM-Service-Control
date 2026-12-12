# Tarefa: CRUD de Clientes e Departamentos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 1
**Status:** 🔵 Planning
**Prioridade:** `003` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-02

---

## Contexto
`customers` (empresas/clientes atendidos) e `departments` (filas: TI, Manutenção, Financeiro) são base de todo chamado e OS.

## Escopo de Trabalho
- [ ] Pivô `department_user` e escopo do `agent` por departamento nas policies (herdado da 002-02); registrar `Gate::policy()` de `CustomerPolicy`/`DepartmentPolicy`
- [ ] Migrations tenant: `customers` (nome, documento, contatos, endereço), `departments` (nome, slug, ativo, e-mail), pivot `department_user`
- [ ] Models, Form Requests, Resources e controllers; listagem paginada com busca
- [ ] Vínculo usuário `client` ↔ `customer`
- [ ] Departamento padrão para abertura automática de chamados (`is_default`)
- [ ] Rotas em `/api/tenant/customers` e `/api/tenant/departments` + `.http`
- [ ] Testes happy/sad (validação, duplicidade de documento, permissão, isolamento entre tenants)

## Critérios de Aceite
- Exclusão bloqueada (422/409) quando há chamados vinculados
- Apenas `admin` altera departamentos; `agent` apenas lê
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits
