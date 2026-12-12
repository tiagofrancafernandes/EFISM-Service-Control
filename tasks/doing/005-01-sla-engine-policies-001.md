# Tarefa: Motor de SLA por Tenant

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 3
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `005` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-01

---

## Contexto
Cada tenant cria suas políticas de SLA, escolhe uma padrão e pode importar templates (Urgente 2h/4–8h, Médio 4h/D+1, Normal 8h/D+2). Cálculo em **horas úteis**.

## Decisão pendente
Calendário completo de feriados é V2.0. Para o MVP definir **horário comercial por tenant** (ex.: seg–sex, 08:00–18:00, fuso do tenant) em configuração simples; feriados ficam fora.

## Escopo de Trabalho
- [ ] Migration `sla_policies` (name, criteria, priority, first_response_minutes, resolution_minutes, is_default, is_active) + configuração de horário comercial do tenant
- [ ] Template catalog em código (`SlaTemplateCatalog`) e endpoint para importar/adaptar
- [ ] Garantir uma única `is_default` por tenant
- [ ] `SlaCalculatorService`: soma de minutos úteis a partir de uma data (testado em virada de dia, fim de semana, fora do expediente)
- [ ] Enquadramento na abertura do chamado (política escolhida ou padrão) preenchendo `sla_first_response_due_at` / `sla_resolution_due_at`
- [ ] Pausa em `waiting_client`/`waiting_part` (`sla_paused_at`) e retomada somando o tempo pausado (em minutos úteis)
- [ ] Command agendado `sla:check-breaches` registrando estouro na timeline
- [ ] Resource expõe `sla_state` (`ok`, `warning`, `breached`, `paused`) e tempo restante
- [ ] Testes: cálculo em limites de horário, pausas múltiplas, troca de prioridade, política padrão ausente (sad)

## Critérios de Aceite
- Cálculo determinístico e coberto por testes com datas fixas (UTC no armazenamento, fuso do tenant na regra)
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
