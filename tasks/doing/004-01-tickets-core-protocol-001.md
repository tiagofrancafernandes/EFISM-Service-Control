# Tarefa: Chamados: Núcleo e Protocolo

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `004` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 003-01, 003-02

---

## Contexto
Núcleo do sistema. Cada chamado recebe um **protocolo** único e sequencial por tenant (rastreável pelo cliente) além do `code` (`TKT-0001`).

## Escopo de Trabalho
- [ ] Enums: `TicketStatus` (`open`, `in_progress`, `waiting_client`, `waiting_part`, `resolved`, `closed`) e `TicketPriority` (`low`, `medium`, `high`, `critical`); colunas `VARCHAR(50)` indexadas, sem ENUM nativo
- [ ] Migration `tickets` conforme plano mestre + `protocol` (único por tenant, ex.: `2026-000123`) + índices para filtros
- [ ] `TicketProtocolService`: geração atômica e sem lacunas/duplicidade sob concorrência (sequence/lock no schema do tenant)
- [ ] `TicketService::open()`: atribui departamento (informado ou padrão), calcula protocolo/code, dispara evento para SLA e timeline
- [ ] Transições de status validadas por máquina de estados (`TicketStatusTransitionService`)
- [ ] Atribuição/reatribuição de responsável com regra de departamento
- [ ] Endpoints: abrir, listar (filtros por status, fila, prioridade, responsável, tag, busca por protocolo), detalhar, alterar status/responsável
- [ ] Consulta pública por protocolo para o solicitante (apenas dados não sensíveis, exige token/e-mail)
- [ ] Testes: protocolo concorrente, transição inválida (422), `client` abrindo para outro cliente (403), isolamento entre tenants

## Critérios de Aceite
- Protocolos nunca repetem dentro do tenant; tenants diferentes podem ter o mesmo número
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
