# Tarefa: Motor de SLA por Tenant

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 3
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 17:25
**Concluído em:** 2026-12-12 18:08
**Responsável:** Tiago França
**Prioridade:** `005` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-01

---

## Contexto
Cada tenant cria suas políticas de SLA, escolhe uma padrão e pode importar templates (Urgente 2h/4–8h, Médio 4h/D+1, Normal 8h/D+2). Cálculo em **horas úteis**.

## Decisão pendente
Calendário completo de feriados é V2.0. Para o MVP definir **horário comercial por tenant** (ex.: seg–sex, 08:00–18:00, fuso do tenant) em configuração simples; feriados ficam fora.

## Escopo de Trabalho
- [x] Migration `sla_policies` (name, criteria, priority, first_response_minutes, resolution_minutes, is_default, is_active) + configuração de horário comercial do tenant
- [x] Template catalog em código (`SlaTemplateCatalog`) e endpoint para importar/adaptar
- [x] Garantir uma única `is_default` por tenant
- [x] `SlaCalculatorService`: soma de minutos úteis a partir de uma data (testado em virada de dia, fim de semana, fora do expediente)
- [x] Enquadramento na abertura do chamado (política escolhida ou padrão) preenchendo `sla_first_response_due_at` / `sla_resolution_due_at`
- [x] Pausa em `waiting_client`/`waiting_part` (`sla_paused_at`) e retomada somando o tempo pausado (em minutos úteis)
- [x] Command agendado `sla:check-breaches` registrando estouro na timeline
- [x] Resource expõe `sla_state` (`ok`, `warning`, `breached`, `paused`) e tempo restante
- [x] Testes: cálculo em limites de horário, pausas múltiplas, troca de prioridade, política padrão ausente (sad)

## Critérios de Aceite
- Cálculo determinístico e coberto por testes com datas fixas (UTC no armazenamento, fuso do tenant na regra)
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php` (861 testes) e `pnpm lint:php` passando; `pnpm test`, `pnpm format` e `pnpm build` não foram executados (tarefa só de API; os apps Nuxt/`packages/ui` têm edições não commitadas do usuário)
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas

**Dados (schema do tenant, `database/migrations/tenant/`)**
- `sla_policies`: `name` (único), `criteria`, `priority` (VARCHAR 50 → `TicketPriority`, nullable), `first_response_minutes`, `resolution_minutes`, `is_default`, `is_active`. Um **índice único parcial** (`WHERE is_default = true`) faz o banco recusar um segundo padrão; a regra "exatamente um por tenant" é garantida por `SlaPolicyService` (primeira política ativa vira padrão; o padrão só é trocado, nunca removido, desativado ou desmarcado).
- `sla_settings`: linha única com o horário comercial do tenant (`timezone`, `working_days` ISO 1–7 em JSONB, `start_time`, `end_time`, `warning_threshold_percent`). Sem linha, valem os padrões do app: seg–sex, 08:00–18:00, `America/Sao_Paulo`, alerta aos 80%. Feriados ficam fora (V2.0). Alterar o horário não recalcula chamados já enquadrados.
- `tickets`: `sla_policy_id` (FK `nullOnDelete`), `sla_paused_minutes` (minutos úteis acumulados em pausa), `sla_first_response_breached_at` / `sla_resolution_breached_at` (marcam o estouro já registrado). Os campos `sla_first_response_due_at`, `sla_resolution_due_at` e `sla_paused_at` já existiam.

**Fuso e armazenamento**: todo instante é salvo em UTC; `SlaCalculatorService` converte para o fuso do tenant só para decidir a janela útil e devolve UTC. É função pura (sem `now()` interno): mesma entrada, mesma saída. Um prazo que cai exatamente no fim do expediente fica ali (18:00), sem virar o dia; um instante exatamente no fim do expediente já é "fora do horário". Início fora do expediente começa na próxima abertura. Sem DST especial além do que o Carbon resolve.

**Enquadramento**: `TicketOpened` → `EnrollTicketInSla`. Ordem: política escolhida (`sla_policy_id`, só staff, ativa) → política ativa da prioridade do chamado → política padrão. Sem política utilizável o chamado abre normalmente **sem SLA** (`sla_state = none`); nunca bloqueia a abertura (caminho triste testado). A troca de prioridade (`TicketService::update`) reenquadra (prioridade → padrão) e recalcula os prazos a partir de `created_at` + minutos da política + minutos já pausados; chamado resolvido/fechado mantém seus prazos; sem política utilizável mantém a atual. Uma escolha explícita na abertura vale até a prioridade mudar.

**Pausa**: entrar em `waiting_client`/`waiting_part` grava `sla_paused_at` (relógio parado, `sla_state = paused`, tempo restante congelado). Sair de qualquer espera (inclusive direto para `resolved`/`closed`) soma os **minutos úteis** pausados (`businessMinutesBetween`) a `sla_paused_minutes` e empurra os prazos pendentes; pausas múltiplas acumulam; pausa fora do expediente não custa nada. Prazo de 1ª resposta já atendida (`first_responded_at`) não é mais deslocado. Chamado sem SLA ignora a pausa.

**Estado** (`SlaStateService`, derivado, nada é persistido): `none` / `paused` / `breached` / `warning` / `ok`. `breached` tem prioridade: 1ª resposta vencida sem resposta (ou respondida depois do prazo) ou resolução vencida (resolvido depois do prazo também conta). `warning` quando o restante é ≤ (100 − limite)% da meta (limite padrão 80%, inclusivo). `TicketResource` expõe `sla_policy_id`, `sla_state`, `sla_remaining_minutes` (resolução) e `sla_first_response_remaining_minutes` (minutos úteis, negativos se atrasado; `null` quando a meta deixou de contar).

**Estouro**: `sla:check-breaches` (a cada 5 min, `withoutOverlapping`, `--tenant` opcional; ignora tenants `suspended`/`canceled`; falha de um tenant não interrompe os demais, exit 1) registra `sla_breach` (interno, sem autor, metadata `kind` + `due_at`) na timeline. Idempotência: `UPDATE ... WHERE sla_*_breached_at IS NULL` na mesma transação da entrada; prazo empurrado para o futuro (pausa/prioridade) libera a marca, então um novo estouro é registrado de novo. Chamados pausados, resolvidos ou fechados são ignorados (resolvido depois do prazo aparece como `breached` no estado, mas sem entrada na timeline).

**Templates**: `SlaTemplateCatalog` (Urgente → `critical` 2h/8h; Médio → `medium` 4h/D+1; Normal → `low` 8h/D+2). Metas em dias úteis são convertidas com o tamanho do dia útil do tenant (D+1 = 1 dia útil dele). Importação adapta nome/metas/padrão; nome repetido ou meta inválida → 422 e nada é criado.

**API** (`/api/tenant`, `sla.view` = admin+agent, `sla.manage` = admin; técnico/cliente 403): `sla-policies` (CRUD) + `POST sla-policies/{id}/default`, `GET sla/templates`, `POST sla/templates/import`, `GET|PUT sla/business-hours`. `FormRequest::authorize()` consulta a policy para que 403 venha antes de 422. `SlaPolicyPolicy` agora recebe `SlaPolicy` e está registrada via `Gate::policy()`. Nenhuma permissão nova (`sla.view`/`sla.manage` já existiam), então o seeder não muda; **tenants existentes precisam rodar `tenants:migrate`** para criar as tabelas/colunas de SLA.

**Fora do escopo / pendente**: badge no front-end (007-02), feriados, recálculo de chamados em andamento ao mudar o horário comercial, troca da política de um chamado existente sem mudar a prioridade.

## Progresso
- 2026-12-12: migrations, models, enum `SlaState`, `SlaBusinessHours`/`SlaSnapshot`, serviços (`SlaCalculatorService`, `SlaSettingsService`, `SlaTemplateCatalog`, `SlaPolicyService`, `SlaEnrollmentService`, `SlaStateService`, `SlaBreachService`), listeners, controllers/requests/resources, rotas, comando agendado e `sla-demo.http` implementados.
- Testes: `SlaCalculatorServiceTest` (unit, datas fixas), `SlaPolicyManagementTest` (API por papel, 401/403/404/422, assinatura expirada, isolamento entre tenants), `SlaEngineTest` (enquadramento, pausas, prioridade, estados/limiares, comando de estouro idempotente). Ajustados `TenantRbacPolicyTest` e `TicketTimelineTest` ao novo tipo/policy.

## Resultado Final
- Motor de SLA por tenant entregue na API: políticas (CRUD, uma única `is_default`, templates Urgente/Médio/Normal importáveis e adaptáveis), horário comercial por tenant (seg–sex 08:00–18:00 `America/Sao_Paulo` por padrão, sem feriados), `SlaCalculatorService` determinístico em minutos úteis (UTC no armazenamento, fuso do tenant na regra), enquadramento na abertura (escolhida → prioridade → padrão; sem política = sem SLA), pausa/retomada em `waiting_client`/`waiting_part` somando minutos úteis, reenquadramento na troca de prioridade, `sla_state`/tempo restante no `TicketResource` e comando `sla:check-breaches` (a cada 5 min, idempotente) registrando `sla_breach` na timeline.
- Testes: 861 testes no total passando (`SlaCalculatorServiceTest` 43, `SlaPolicyManagementTest` 55, `SlaEngineTest` 46 casos novos, mais ajustes em `TenantRbacPolicyTest`/`TicketTimelineTest`); Pint passando.
- Pendente/fora do escopo: badge no front (007-02); tenants existentes precisam de `tenants:migrate`; feriados (V2.0).
