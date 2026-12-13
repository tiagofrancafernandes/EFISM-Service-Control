# Tarefa: Mesclagem de Chamados Duplicados

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Roadmap V1.1
**Status:** ⏳ Na fila (iniciar após a 010-01)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `012` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 010-01

---

## Contexto
Clientes abrem o mesmo problema mais de uma vez. O agente precisa mesclar duplicados em um chamado principal sem perder histórico, anexos nem protocolo (o protocolo antigo continua consultável).

## Escopo de Trabalho
- [ ] Migration tenant: `tickets.merged_into_id` (nullable, FK) e status `merged` (VARCHAR, enum backed, nunca PG ENUM)
- [ ] `TicketMergeService::merge()` atômico: move timeline, anexos e tags para o principal, registra entrada `ticket_merged` nos dois chamados, marca o secundário como `merged` e somente leitura
- [ ] Regras: mesmo tenant, principal não mesclado, não mesclar consigo mesmo, bloquear se houver OS ativa no secundário, desfazer fora do escopo
- [ ] Endpoint `POST /api/tenant/tickets/{id}/merge` (permissão `tickets.merge`, admin e agente do escopo) e consulta pública por protocolo antigo apontando ao principal
- [ ] Sugestão de duplicados (mesmo cliente + assunto parecido) em `GET /tickets/{id}/duplicates`
- [ ] UI em `apps/web`: ação "Mesclar" no detalhe do chamado com busca do principal e confirmação
- [ ] Testes: happy path, ciclo/auto-mesclagem, OS ativa, escopo por departamento, 401/403/404/422, isolamento entre tenants

## Critérios de Aceite
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md`
- [ ] Testes Happy Path e Sad Path cobrindo toda regra e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php` e `pnpm build` passando
- [ ] `*-demo.http` criado para toda rota nova
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução. Lembrar: tenants existentes precisam de `tenants:migrate` e de re-executar `TenantRolesAndPermissionsSeeder` para a permissão nova._

## Progresso
- Tarefa criada a partir do Roadmap V1.1; aguardando início.

## Resultado Final
_Preenchido ao concluir._
