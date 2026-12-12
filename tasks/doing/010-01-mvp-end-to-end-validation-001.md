# Tarefa: Validação Ponta a Ponta do MVP

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Critérios de Aceite
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `010` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** todas as anteriores

---

## Contexto
Prova automatizada e documentada do fluxo completo do MVP.

## Escopo de Trabalho
- [ ] Teste de feature E2E: cliente consulta FAQ → abre chamado (protocolo + SLA) → agente responde, tagueia e converte em OS → técnico executa, assina e encerra (PDF) → chamado e OS finalizados com histórico completo
- [ ] Teste de isolamento completo com dois tenants rodando o fluxo em paralelo
- [ ] Revisar seeders de demonstração (tenant, perfis, SLA padrão, departamentos)
- [ ] Atualizar README, AGENTS.md/CLAUDE.md e este plano mestre (status ✅)
- [ ] Varredura final: `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format`, `pnpm build`

## Critérios de Aceite
- Todos os itens da seção "Critérios de Aceite & Definition of Done" do plano mestre atendidos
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
