# Tarefa: Web App: Fila e Detalhe do Chamado (Agente)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulos 2 e 3
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 007-01, 004-02, 005-01

---

## Contexto
Telas do atendente/administrador para operar a fila.

## Escopo de Trabalho
- [ ] Lista de chamados com filtros (status, fila, prioridade, responsável, tags, protocolo) e paginação
- [ ] Detalhe com linha do tempo unificada, resposta pública/nota interna, anexos, tags e registro de atendimento
- [ ] Componente `SlaBadge` (tempo restante, alerta, estourado, pausado) em `@saas/ui`
- [ ] Botão "Converter em OS" e atribuição de responsável
- [ ] Telas de administração: SLA (templates, padrão), departamentos, clientes, usuários
- [ ] Testes Vitest de composables e `SlaBadge`

## Critérios de Aceite
- Agente conclui o fluxo abrir → responder → tag → converter em OS somente pela interface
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
