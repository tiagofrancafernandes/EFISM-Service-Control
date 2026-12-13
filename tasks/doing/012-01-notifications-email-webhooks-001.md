# Tarefa: Notificações por E-mail e Webhooks

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Roadmap V1.1
**Status:** ⏳ Na fila (iniciar após a 010-01)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `012` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 010-01

---

## Contexto
Hoje o sistema não avisa ninguém quando algo acontece. Cliente, agente e técnico precisam de alertas de eventos do chamado/OS, e integrações externas (WhatsApp via provedor, automações) precisam de webhooks por tenant.

## Escopo de Trabalho
- [ ] Eventos de domínio: chamado aberto, resposta pública, atribuição, mudança de status, SLA em risco/estourado (reaproveitar `SlaCalculatorService`), OS agendada, OS concluída
- [ ] Notificações Laravel por e-mail em fila (`ShouldQueue`), com templates pt-BR/en e respeito a `user_preferences` (opt-out por tipo)
- [ ] Tabela tenant `webhook_endpoints` (url, secret, eventos assinados, ativo) + `webhook_deliveries` (payload, status, tentativas, resposta)
- [ ] Entrega de webhook assinada com HMAC-SHA256 (`X-Signature`), retry com backoff e desativação após falhas consecutivas
- [ ] CRUD de endpoints (`/api/tenant/webhooks`, permissão `webhooks.manage`, só admin) e listagem de entregas
- [ ] Tela de admin em `apps/web` para endpoints e entregas
- [ ] Testes: eventos disparam a notificação certa, nota interna nunca notifica o cliente, assinatura HMAC válida, retry, isolamento entre tenants, 401/403/422

## Critérios de Aceite
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path cobrindo toda regra e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php` e `pnpm build` passando
- [ ] `*-demo.http` em `apps/api/dev-contents/demo-requests/` para toda rota criada
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução._

## Progresso
- Tarefa criada a partir do Roadmap V1.1; aguardando início.

## Resultado Final
_Preenchido ao concluir._
