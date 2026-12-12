# Tarefa: Linha do Tempo e Registro de Atendimentos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `004` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 004-01

---

## Contexto
Registro cronológico **imutável** de tudo que acontece no chamado (resposta pública, nota interna, mudança de status, atribuição, anexo, conversão em OS) e registro de atendimentos (tempo gasto e canal) para auditoria.

## Escopo de Trabalho
- [ ] Migration `ticket_timelines` (type, content, metadata JSONB, author_id, created_at) sem `updated_at`/soft delete; model bloqueia update/delete (exceção de domínio)
- [ ] Enum `TimelineEntryType`
- [ ] `TicketTimelineService` único ponto de escrita; listeners registram mudanças de status/responsável automaticamente
- [ ] Respostas públicas vs notas internas: `client` **nunca** vê `internal_note` (filtro no Resource e na query)
- [ ] `first_responded_at` preenchido na primeira resposta pública de agente
- [ ] `service_records` (atendimentos): canal (telefone, e-mail, presencial, chat), minutos gastos, resumo, autor — vinculado ao chamado
- [ ] Endpoints de timeline, resposta, nota interna e registro de atendimento
- [ ] Testes: imutabilidade, visibilidade por perfil, anexo na timeline, ordem cronológica

## Critérios de Aceite
- Nenhuma rota/serviço consegue editar ou apagar entrada da timeline
- Cliente não vê notas internas em nenhuma resposta da API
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
