# Tarefa: Web App: Autenticação e Shell por Perfil

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulos 1 e 5
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-02

---

## Contexto
`apps/web` precisa autenticar via Sanctum no tenant correto e montar layouts/menus por perfil (agent/admin, technician, client).

## Escopo de Trabalho
- [ ] Login/logout, persistência de token, composable de sessão tipado (TypeScript) e middleware de rota por perfil
- [ ] Layouts: `agent`, `technician` (mobile-first), `client` (portal isolado)
- [ ] Integração com `useSubscription()` de `@saas/ui` (403 read-only e banner de carência)
- [ ] Cliente HTTP único com interceptors (401 → login, 403 assinatura)
- [ ] i18n pt-BR/en, iconify-icon exclusivamente, classes condicionais em sintaxe de objeto
- [ ] Testes Vitest para sessão, guards e interceptors

## Critérios de Aceite
- Perfil sem permissão não acessa nem vê itens de menu de outro perfil
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução (decisões, trade-offs, bloqueios)._

## Progresso
- Tarefa criada a partir do plano; aguardando início.

## Resultado Final
_Preenchido ao concluir._
