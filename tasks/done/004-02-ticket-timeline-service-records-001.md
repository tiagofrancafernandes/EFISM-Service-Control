# Tarefa: Linha do Tempo e Registro de Atendimentos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 10:00
**Responsável:** Tiago França
**Prioridade:** `004` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 004-01

---

## Contexto
Registro cronológico **imutável** de tudo que acontece no chamado (resposta pública, nota interna, mudança de status, atribuição, anexo, conversão em OS) e registro de atendimentos (tempo gasto e canal) para auditoria.

## Escopo de Trabalho
- [x] Migration `ticket_timelines` (type, content, metadata JSONB, author_id, created_at) sem `updated_at`/soft delete; model bloqueia update/delete (exceção de domínio)
- [x] Enum `TimelineEntryType`
- [x] `TicketTimelineService` único ponto de escrita; listeners registram mudanças de status/responsável automaticamente
- [x] Respostas públicas vs notas internas: `client` **nunca** vê `internal_note` (filtro no Resource e na query)
- [x] `first_responded_at` preenchido na primeira resposta pública de agente
- [x] `service_records` (atendimentos): canal (telefone, e-mail, presencial, chat), minutos gastos, resumo, autor — vinculado ao chamado
- [x] Endpoints de timeline, resposta, nota interna e registro de atendimento
- [x] Testes: imutabilidade, visibilidade por perfil, anexo na timeline, ordem cronológica

## Critérios de Aceite
- Nenhuma rota/serviço consegue editar ou apagar entrada da timeline
- Cliente não vê notas internas em nenhuma resposta da API
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php` (671 testes), `pnpm lint:php` passando; `pnpm test`, `pnpm format` e `pnpm build` não se aplicam (somente API alterada)
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Escrita única:** `TicketTimelineService` é o único ponto de escrita (`write()` privado + métodos nomeados: `reply`, `addInternalNote`, `recordStatusChange`, `recordAssignment`, `recordAttachment`, `recordOsConverted` (hook para 006-01), `recordServiceRecord`). Entradas automáticas via listeners auto-descobertos em `app/Listeners` (`TicketStatusChanged`, `TicketAssigned`, novo evento `AttachmentUploaded` disparado por `AttachmentService::store`). `TicketOpened` não gera entrada (a data de abertura é o `created_at` do chamado); a atribuição feita na abertura gera uma entrada `assignment`, que fica antes de qualquer resposta (limitação: como `TicketAssigned` dispara dentro da transação de abertura, é a primeira entrada).
- **Imutabilidade:** trait `IsImmutable` (models `TicketTimeline` e `ServiceRecord`): eventos `updating`/`deleting` lançam `ImmutableRecordException` e um `ImmutableBuilder` recusa `update()`/`delete()` em massa; tabelas sem `updated_at`/soft delete; nenhuma rota/policy de edição ou exclusão. Não há trigger no PostgreSQL: o `ON DELETE CASCADE` do ticket (e `SET NULL` do autor) precisa continuar funcionando; `DB::table()` cru ainda poderia alterar linhas (aceito, só código de infraestrutura).
- **Visibilidade:** coluna `is_internal` (derivada do tipo por `TimelineEntryType::isInternal()`: `internal_note`, `assignment`, `os_converted`, `service_record`). Cliente = quem não tem `tickets.view-any`; o filtro `is_internal = false` está na query (`visibleTo`), então lista, filtro `type`, `show` (404 para entrada interna) e anexos nunca vazam. A policy `TicketTimelinePolicy::view` repete a regra para os arquivos (`ticket_timeline` registrado em `config/attachments.php`; upload direto nesse alias é negado, arquivos só vão junto da resposta/nota).
- **Consulta pública:** `POST public/tickets/lookup` agora devolve `timeline` apenas com `public_reply` e `status_change`, sem identidade do autor (`author_kind` staff|requester) e sem metadados internos.
- **first_responded_at:** definido na primeira resposta pública de quem tem `tickets.view-any`, com `UPDATE ... WHERE first_responded_at IS NULL` (seguro contra concorrência); a entrada recebe `metadata.first_response = true`. Notas internas e respostas do cliente não contam.
- **Atendimentos (`service_records`):** canal (`ServiceChannel`: phone, email, in_person, chat; VARCHAR(50)), minutos 1-1440, resumo, autor; append-only; cada registro grava também uma entrada interna `service_record` (mesma transação). Listagem mais nova primeiro com `total_minutes`. Novas permissões `service-records.view|create` (admin e agent); tenants existentes precisam reexecutar `TenantRolesAndPermissionsSeeder` (idempotente, coberto por teste).
- **Regras extras:** chamado `closed` não aceita resposta, nota nem atendimento (422); `resolved` aceita. `TicketPolicy::replyInternal` passou a respeitar o escopo de departamento. Resposta/nota aceitam até 5 arquivos (mesmas regras de `config/attachments.php`) gravados na mesma transação; falha remove os arquivos já gravados. Excluir o chamado remove também os arquivos das entradas.
- **Rotas:** `GET tickets/{ticket}/timeline`, `GET tickets/{ticket}/timeline/{entry}`, `POST tickets/{ticket}/replies`, `POST tickets/{ticket}/notes`, `GET|POST tickets/{ticket}/service-records` (demo: `ticket-timeline-demo.http`).
- **Pendências/limites:** técnico tem `tickets.reply-internal` mas não lê chamados (sem `view-any`), então na prática não acessa a timeline até a tarefa de OS (006-01); resposta do cliente em `waiting_client` não retoma o status automaticamente (decisão de produto não definida). Front-end não alterado.
- **Testes em paralelo:** vários agentes rodavam o PHPUnit no mesmo banco `*_test`, causando falhas espúrias de esquema; a validação final usou um banco dedicado `dev_boilerplate_saas_test_t402`.

## Progresso
- 2026-12-12: migrations, models, enums, serviço, listeners, policies, controllers, rotas, demo `.http` e testes (`TicketTimelineTest`, `ServiceRecordTest`) implementados. Os arquivos de código foram incluídos acidentalmente em commits de outro agente (`8b20fa4`, `48cee4c`); este commit fecha ajustes de testes e a documentação da tarefa.

## Resultado Final
Timeline imutável de chamados e registro de atendimentos entregues na API: tabelas `ticket_timelines` e `service_records` (append-only), `TicketTimelineService` como escrita única com entradas automáticas de status, atribuição e anexos, respostas públicas x notas internas com filtro na query (cliente e consulta pública nunca veem entradas internas), `first_responded_at` na primeira resposta pública de staff, endpoints de timeline/resposta/nota/atendimentos e `ticket-timeline-demo.http`.

Validação: suíte PHP completa 671 testes / 2207 asserções OK (banco dedicado `dev_boilerplate_saas_test_t402`), `pint --test` OK. Testes novos: `TicketTimelineTest` e `ServiceRecordTest` (cada tipo, visibilidade por perfil, imutabilidade, entradas automáticas, anexos, autorização 401/403/404/422, assinatura expirada, isolamento entre tenants, paginação e ordem).

Observação: os arquivos de código desta tarefa foram commitados por engano dentro dos commits `8b20fa4` e `48cee4c` (outro agente usou `git add` amplo); o conteúdo está correto, apenas as mensagens desses commits não o descrevem.
