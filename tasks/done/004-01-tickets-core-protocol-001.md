# Tarefa: Chamados: Núcleo e Protocolo

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 às 15:31
**Concluído em:** 2026-12-12 às 16:10
**Responsável:** Tiago França
**Prioridade:** `004` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 003-01, 003-02

---

## Contexto
Núcleo do sistema. Cada chamado recebe um **protocolo** único e sequencial por tenant (rastreável pelo cliente) além do `code` (`TKT-0001`).

## Escopo de Trabalho
- [x] Enums: `TicketStatus` (`open`, `in_progress`, `waiting_client`, `waiting_part`, `resolved`, `closed`) e `TicketPriority` (`low`, `medium`, `high`, `critical`); colunas `VARCHAR(50)` indexadas, sem ENUM nativo
- [x] Migration `tickets` conforme plano mestre + `protocol` (único por tenant, ex.: `2026-000123`) + índices para filtros
- [x] `TicketProtocolService`: geração atômica e sem lacunas/duplicidade sob concorrência (sequence/lock no schema do tenant)
- [x] `TicketService::open()`: atribui departamento (informado ou padrão), calcula protocolo/code, dispara evento para SLA e timeline
- [x] Transições de status validadas por máquina de estados (`TicketStatusTransitionService`)
- [x] Atribuição/reatribuição de responsável com regra de departamento
- [x] Endpoints: abrir, listar (filtros por status, fila, prioridade, responsável, tag, busca por protocolo), detalhar, alterar status/responsável
- [x] Consulta pública por protocolo para o solicitante (apenas dados não sensíveis, exige token/e-mail)
- [x] Testes: protocolo concorrente, transição inválida (422), `client` abrindo para outro cliente (403), isolamento entre tenants

## Critérios de Aceite
- Protocolos nunca repetem dentro do tenant; tenants diferentes podem ter o mesmo número
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Enums/colunas:** `TicketStatus` e `TicketPriority` (`app/Enums`), guardados em `VARCHAR(50)` indexado e convertidos via `$casts` em `Ticket`. A matriz de transições vive no próprio enum (`allowedTransitions()`), fonte única da máquina de estados.
- **Migrations tenant:** `000100_create_ticket_sequences_table` e `000110_create_tickets_table` (schema do tenant). `tickets`: `protocol` (único, 30), `code` (único), `public_token` (único, 40 chars aleatórios), colunas do plano mestre (`department_id`, `category_id`, `customer_id` obrigatório, `requester_id`, `assignee_id`, campos SLA, `first_responded_at`, `resolved_at`, `closed_at`), FKs `restrictOnDelete` para departamento/categoria/cliente e `nullOnDelete` para usuários, índices em status, priority, created_at e compostos (`department_id,status`, `assignee_id,status`). Os campos de SLA existem mas são preenchidos pela 005-01; `first_responded_at` pela 004-02.
- **Protocolo (`TicketProtocolService`):** formato `AAAA-NNNNNN` (reinicia a cada ano UTC) e `code` `TKT-NNNN` (contador contínuo, cresce além de 4 dígitos). Contadores na tabela `ticket_sequences` (uma linha por escopo: `code`, `protocol:2026`), incrementados por `INSERT ... ON CONFLICT DO UPDATE ... RETURNING` atômico: a linha fica bloqueada até o fim da transação, serializando aberturas concorrentes; se a abertura falha (rollback), o número volta (sem lacunas). Sem `SEQUENCE` nativa justamente para ter rollback sem lacunas e reinício anual. Cada schema de tenant tem sua própria tabela, logo tenants diferentes repetem números. Teste de concorrência usa uma segunda conexão e prova o bloqueio da linha (lock_timeout) sem precisar de processos paralelos.
- **Abertura (`TicketService::open`):** transação única (protocolo + code + ticket + tags + atribuição) e evento `TicketOpened` após o commit (consumido por timeline/SLA nas 004-02/005-01); `TicketAssigned` e `TicketStatusChanged` também são eventos simples em `app/Events`. Departamento: informado (ativo) ou o padrão do tenant (`DepartmentService::defaultDepartment()`), ou nenhum (ticket sem fila fica visível a todos os agentes, como a policy já definia). Regras por papel: `client` abre sempre para o próprio cliente e como ele mesmo (outro cliente/solicitante, `assignee_id` ou `tags` => 403; usuário `client` sem `customer_id` => 403); staff precisa informar `customer_id` (422) e, se não for admin, só abre/move para departamentos dos quais é membro (403). `requester_id` deve ser um usuário do cliente do chamado (422). Atribuir na abertura exige `tickets.assign`.
- **Máquina de estados (`TicketStatusTransitionService`):** open -> in_progress/waiting_client/waiting_part/resolved/closed; in_progress -> waiting_*/resolved/closed; waiting_* -> in_progress/resolved/closed; resolved -> in_progress (reabertura)/closed; closed é terminal. Mesmo status ou transição inválida => 422 em `status`. `resolved_at`/`closed_at` são mantidos aqui; reabrir limpa `resolved_at`. `sla_paused_at` NÃO é tocado: a pausa/retomada do SLA fica com a 005-01 via evento `TicketStatusChanged` (`TicketStatus::isWaiting()` já disponível).
- **Atribuição (`TicketAssignmentService`):** o responsável precisa de `tickets.update` e, se o chamado tem departamento, ser admin (`departments.manage`) ou membro dele (422 `assignee_id`); chamado fechado não pode ser reatribuído; reatribuir ao mesmo usuário é no-op sem evento; `null` desatribui. Trocar o departamento do chamado desatribui automaticamente quem deixou de pertencer à nova fila.
- **Listagem:** visibilidade espelha a policy (admin tudo; agente seus departamentos + sem departamento; cliente só `requester_id` próprio; técnico 403). Filtros: `status`, `priority`, `department_id` (fila) aceitam valor único, lista CSV ou array; `assignee_id`, `mine`, `unassigned`, `customer_id`, `category_id`, `requester_id`, `tag` (sem diferenciar maiúsculas), `search` (protocolo/code/título, `ilike` com escape), `created_from/to`, `sort` (created_at, updated_at, priority, status; `-` para desc; valor desconhecido cai no padrão), `per_page` (máx. 100).
- **Consulta pública:** `POST /api/tenant/public/tickets/lookup` (tenant identificado por domínio/`X-Tenant-ID`, sem auth, `throttle:30,1`, fora de `tenant.subscription` para continuar funcionando com assinatura expirada). Exige protocolo + (`token` secreto devolvido na abertura OU `email` do solicitante/cliente do chamado, sem diferenciar caixa; token comparado com `hash_equals`). Protocolo desconhecido e prova errada retornam o mesmo 404 `TICKET_NOT_FOUND` (impede enumeração). Resposta (`PublicTicketResource`) só traz protocolo, code, título, status, prioridade, categoria e datas, sem descrição, pessoas, cliente, SLA ou token.
- **Carry-over:** `CustomerService/DepartmentService/CategoryService::hasLinkedTickets` agora consultam o model `Ticket` direto (sem `Schema::hasTable`); os três testes que criavam a tabela `tickets` temporária usam `Ticket::factory()`. `TicketPolicy` tipada com `Ticket` e registrada com `Gate::policy()`; testes de policy atualizados. `ticket` registrado em `config/attachments.php` (morph alias + `HasAttachments`, que apaga os arquivos ao excluir o chamado) e `Ticket` usa `HasTags` (tags no schema do tenant via `taggables`, alias morph `ticket`).
- **Permissões:** nenhuma permissão nova (as `tickets.*` já existiam na 002-02), então tenants existentes não precisam reexecutar o `TenantRolesAndPermissionsSeeder` por causa desta tarefa; precisam apenas rodar as novas migrations de tenant (`tenants:migrate`).
- **Rotas** (`/api/tenant`, `auth:sanctum` + `tenant.subscription`): `apiResource tickets`, `POST tickets/{ticket}/status`, `PUT tickets/{ticket}/assignee`; pública: `POST public/tickets/lookup`. Demo: `tickets-demo.http`.
- **Fora de escopo (próximas tarefas):** mensagens públicas/notas internas e registros automáticos na timeline (004-02), cálculo/pausa de SLA (005-01), conversão em OS (006-01). Front-end não alterado: `pnpm test`/`pnpm build`/`pnpm format` não se aplicam.

## Progresso
- Tarefa criada a partir do plano; aguardando início.
- 2026-12-12 15:31 - Iniciado
- 2026-12-12 - Enums, migrations, models, services (protocolo, abertura, transições, atribuição, consulta pública), policy, rotas e demo implementados
- 2026-12-12 - Testes (feature + unit) escritos e passando; suíte completa executada

## Resultado Final
- Entregues: enums `TicketStatus`/`TicketPriority`, migrations tenant (`ticket_sequences`, `tickets`), model/factory `Ticket`, `TicketProtocolService`, `TicketService`, `TicketStatusTransitionService`, `TicketAssignmentService`, `TicketLookupService`, eventos (`TicketOpened`, `TicketStatusChanged`, `TicketAssigned`), `TicketPolicy` tipada e registrada, Form Request, Resources (completo e público), controllers, rotas e `tickets-demo.http`.
- Testes novos: `TicketManagementTest` (abertura, validação, filtros, paginação/ordenação, escopo por papel/departamento, isolamento entre tenants, assinatura expirada), `TicketWorkflowTest` (status e atribuição), `PublicTicketLookupTest` (token/e-mail válidos e inválidos, sem vazamento, throttle, tenants), `TicketAttachmentTest`, `TicketProtocolServiceTest` (sequencial, anual, rollback sem lacunas, tenants independentes, bloqueio de linha concorrente) e `TicketStatusTransitionTest` (matriz 6x6 completa). Testes de customer/department/category/policy migrados para tickets reais.
- Suíte completa (`php artisan test` equivalente via phpunit): 564 testes passando; Pint passando. Front-end não alterado (`pnpm test`/`pnpm build`/`pnpm format` não se aplicam).
- Commit: `e7b2da7` (feat(api): add tickets core with protocol, status machine and public lookup).
- Operação: tenants já existentes precisam rodar as novas migrations de tenant (`ticket_sequences`, `tickets`); nenhuma permissão nova.
- Próximas tarefas dependentes: 004-02 (timeline e mensagens, `first_responded_at`), 005-01 (SLA, usa `TicketStatusChanged`/`TicketOpened`), 006-01 (conversão em OS).
