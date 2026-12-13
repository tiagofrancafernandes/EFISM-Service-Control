# Tarefa: Pesquisa de Satisfação (CSAT)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Roadmap V1.1
**Status:** ⏳ Na fila (iniciar após a 012-01, que fornece o envio de e-mail)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `012` | **Sequência:** `03` | **Versão:** `001`
**Depende de:** 010-01, 012-01

---

## Contexto
Após resolver um chamado ou concluir uma OS, o cliente avalia o atendimento (1 a 5 + comentário). A nota alimenta indicadores por agente, técnico e departamento.

## Escopo de Trabalho
- [ ] Tabela tenant `satisfaction_surveys` (ticket_id, service_order_id nullable, rating 1–5, comment, token único, respondida em, expira em)
- [ ] Criação automática da pesquisa quando o chamado vai para `resolved` (uma por chamado) e envio do link por e-mail (reaproveitar 012-01)
- [ ] Resposta pública por token (`POST /api/public/surveys/{token}`), uma única vez, com expiração e throttle
- [ ] Resposta também pelo portal do cliente autenticado (só o solicitante)
- [ ] Agregações: média e contagem por agente, técnico, departamento e período (`GET /api/tenant/reports/csat`, permissão `reports.view`)
- [ ] UI: página pública de avaliação em `apps/web` (mobile-first), card de CSAT no detalhe do chamado e no painel do agente
- [ ] Testes: token inválido/expirado/reutilizado, nota fora de 1–5, cliente alheio 403, nota interna nunca exposta, isolamento entre tenants

## Critérios de Aceite
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md`
- [ ] Testes Happy Path e Sad Path cobrindo toda regra e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php` e `pnpm build` passando
- [ ] `*-demo.http` criado para toda rota nova
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução._

## Progresso
- Tarefa criada a partir do Roadmap V1.1; aguardando início.

## Resultado Final
_Preenchido ao concluir._
