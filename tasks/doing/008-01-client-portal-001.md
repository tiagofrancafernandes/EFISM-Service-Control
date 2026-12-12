# Tarefa: Portal do Cliente

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 5
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `008` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-02, 007-01

---

## Contexto
Autoatendimento isolado para o perfil `client`: ver apenas seus chamados/OS, acompanhar o andamento e responder.

## Escopo de Trabalho
- [ ] Abertura de chamado com sugestão de FAQ antes do envio
- [ ] Lista e detalhe dos próprios chamados/OS, com consulta por protocolo
- [ ] Barra de progresso (Recebido → Em Análise → Técnico em Deslocamento → Concluído) mapeada a partir de status do chamado e da OS
- [ ] Resposta na linha do tempo pública (sem notas internas) e anexos
- [ ] Backend: endpoints `/api/tenant/portal/*` com policies de escopo por cliente
- [ ] Testes: cliente acessando chamado alheio (403/404), nota interna nunca exposta

## Critérios de Aceite
- Nenhum dado de outro cliente ou do atendimento interno visível ao `client`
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
