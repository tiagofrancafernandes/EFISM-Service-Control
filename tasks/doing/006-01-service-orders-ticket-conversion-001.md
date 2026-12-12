# Tarefa: Ordens de Serviço e Conversão do Chamado

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `006` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-02

---

## Contexto
Chamado que exige atendimento presencial vira OS com 1 clique, herdando cliente, endereço, descrição e histórico.

## Escopo de Trabalho
- [ ] Enum `ServiceOrderStatus` (`pending`, `scheduled`, `in_progress`, `completed`, `cancelled`)
- [ ] Migration `service_orders` conforme plano mestre (+ `protocol` herdado do chamado)
- [ ] `ServiceOrderConversionService::fromTicket()` transacional; impede segunda OS ativa para o mesmo chamado sem justificativa
- [ ] Registro `os_converted` na timeline do chamado
- [ ] Agendamento e atribuição de técnico (somente perfil `technician`)
- [ ] Endpoints: converter, listar (técnico vê só as dele), detalhar, agendar, cancelar
- [ ] Encerramento da OS atualiza o chamado de acordo com regra definida (ex.: `resolved`) e registra na timeline
- [ ] Testes: conversão duplicada, técnico inexistente/de outro tenant, OS de outro técnico (403)

## Critérios de Aceite
- Conversão atômica: falha em qualquer etapa não deixa OS órfã nem timeline parcial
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
