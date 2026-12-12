# Tarefa: Ordens de Serviço e Conversão do Chamado

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 (retomada após limite de uso)
**Responsável:** Tiago França
**Prioridade:** `006` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-02

---

## Contexto
Chamado que exige atendimento presencial vira OS com 1 clique, herdando cliente, endereço, descrição e histórico.

## Escopo de Trabalho
- [x] Enum `ServiceOrderStatus` (`pending`, `scheduled`, `in_progress`, `completed`, `cancelled`)
- [x] Migration `service_orders` conforme plano mestre (+ `protocol` herdado do chamado)
- [x] `ServiceOrderConversionService::fromTicket()` transacional; impede segunda OS ativa para o mesmo chamado sem justificativa
- [x] Registro `os_converted` na timeline do chamado
- [x] Agendamento e atribuição de técnico (somente perfil `technician`)
- [x] Endpoints: converter, listar (técnico vê só as dele), detalhar, agendar, cancelar
- [x] Encerramento da OS atualiza o chamado de acordo com regra definida (ex.: `resolved`) e registra na timeline
- [x] Testes: conversão duplicada, técnico inexistente/de outro tenant, OS de outro técnico (403)

## Critérios de Aceite
- [x] Conversão atômica: falha em qualquer etapa não deixa OS órfã nem timeline parcial
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Modelo:** tabela `service_orders` (tenant schema, `status` VARCHAR(50) + enum `ServiceOrderStatus`). Além do plano mestre guarda `protocol` (herdado do chamado, não único), `department_id` e `requester_id` herdados (escopo de agente e visão do cliente), `ticket_history` (JSONB, snapshot da timeline na conversão, máx. 100 entradas), `conversion_justification`, `scheduled_for`, `cancelled_at`/`cancellation_reason`. `checklist`, `technical_report` e `client_signature_path` já existem para a 006-02.
- **Código `OS-0001`:** sequencial por tenant, sem lacunas, reutilizando o contador `ticket_sequences` (escopo `service_order_code`, `INSERT ... ON CONFLICT` com lock de linha dentro da transação). `TicketProtocolService::nextNumber` passou a ser público para isso.
- **Atomicidade:** `ServiceOrderConversionService::fromTicket()` roda em uma única transação com `lockForUpdate` no chamado (serializa conversões concorrentes e a checagem de duplicidade); OS, número do código e entrada `os_converted` entram juntos ou nada entra (testado forçando falha no insert da timeline e logo após o insert da OS).
- **Segunda OS ativa:** OS ativa = `pending`/`scheduled`/`in_progress`. Uma segunda OS para o mesmo chamado só é aceita com `justification` não vazia (ex.: visita de retorno ou equipamento adicional enquanto a primeira segue aberta); a justificativa fica na OS e na entrada da timeline. OS `completed`/`cancelled` não bloqueiam. Chamados `resolved`/`closed` não podem ser convertidos (422).
- **Quem pode ser técnico:** apenas usuário do tenant com a role `technician` (`hasRole`); como `users` vive no schema do tenant, um técnico de outro tenant ou um id inexistente caem no mesmo 422 em `technician_id`. Não há vínculo técnico↔departamento (técnico não pertence a departamentos).
- **Regra do chamado ao encerrar a OS:** ao concluir a última OS ativa do chamado, um chamado `open`/`in_progress`/`waiting_*` vai para `resolved` (ator = técnico, gera `status_change` pela máquina de estados existente) e a timeline recebe `os_completed`; se ainda houver outra OS ativa o chamado não muda; chamados já `resolved`/`closed` nunca são alterados. Iniciar a OS move chamado `open`/`waiting_*` para `in_progress`. Cancelar a OS não altera o chamado, só registra `os_cancelled` (novos tipos internos da timeline: `os_completed`, `os_cancelled`).
- **Permissões:** nenhuma permissão nova (as `service-orders.*` já existiam), portanto o seeder não mudou e os tenants existentes não precisam rodar de novo, mas precisam de `tenants:migrate` (nova tabela). Conversão exige `tickets.convert-to-os` (+ escopo de departamento do chamado) e `service-orders.create`; agendar = `service-orders.assign`; iniciar/concluir = `service-orders.execute` e ser o técnico atribuído (nem admin executa OS de outro); cancelar = `service-orders.cancel`. Visão: admin tudo, agente por departamento (OS sem departamento visível a todos), técnico só as atribuídas, cliente só as próprias (sem `ticket_history` nem campos internos). `ServiceOrderPolicy` adaptada ao model e registrada via `Gate::policy()`.
- **Fora do escopo (006-02):** relato técnico detalhado, checklist, fotos antes/depois, assinatura e PDF. `service_order` já está registrado em `config/attachments.php`; `complete` aceita `technical_report` opcional.
- **Endpoints:** `POST tickets/{ticket}/service-orders`, `GET service-orders`, `GET service-orders/{id}`, `PUT service-orders/{id}/schedule`, `POST service-orders/{id}/start|complete|cancel`; demo em `dev-contents/demo-requests/service-orders-demo.http`.

## Progresso
- Enum, migration, model/factory, serviços (código, conversão, ciclo de vida), policy, requests, resource, controller, rotas e demo `.http` implementados.
- `ServiceOrderTest` (110 testes) cobre conversão, atomicidade, duplicidade/justificativa, técnico inválido, agendamento, cancelamento, conclusão/atualização do chamado, visibilidade por perfil, 401/403/404/422, assinatura expirada e isolamento entre tenants.
- Suíte completa e Pint executados antes de concluir (ver Resultado Final). `pnpm test`/`format`/`build` não executados (apenas API; front-end em paralelo).

## Resultado Final
Back-end da OS entregue: conversão atômica chamado → OS (herda cliente, endereço, descrição e histórico), códigos `OS-NNNN` sem lacunas, atribuição/agendamento de técnico, iniciar/concluir/cancelar, atualização do chamado e da timeline, policy por perfil/departamento e demo `.http`.

Validação: `ServiceOrderTest` (110 testes) + `TenantRbacPolicyTest` adaptado (91) e `TicketTimelineTest` verdes; Pint passa. Suíte completa: 973 testes, 9 erros na primeira execução; os 7 de `TenantRbacPolicyTest` (policy agora tipada em `ServiceOrder`) foram corrigidos e re-executados com sucesso. Os 2 restantes (`DatabaseSeederTest`, `DomainOccupiedByOtherTenantException` em `demo.localhost`) vêm do trabalho não commitado do usuário (`DemoTenantSeeder`/`DatabaseSeeder`), fora deste escopo.

Pendente (não marcado): `pnpm test`, `pnpm format` e `pnpm build` não foram executados (entrega só de API, front em paralelo). Tenants existentes precisam de `tenants:migrate`.
