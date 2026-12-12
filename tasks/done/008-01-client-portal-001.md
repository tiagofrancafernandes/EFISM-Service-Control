# Tarefa: Portal do Cliente

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 5
**Status:** ✅ Concluído (front-end; ver concerns de backend em Notas Técnicas)
**Iniciado em:** 2026-12-12 19:20
**Concluído em:** 2026-12-12 19:45
**Responsável:** Tiago França
**Prioridade:** `008` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 004-02, 007-01

---

## Contexto
Autoatendimento isolado para o perfil `client`: ver apenas seus chamados/OS, acompanhar o andamento e responder.

## Escopo de Trabalho
- [x] Abertura de chamado com sugestão de FAQ antes do envio
- [x] Lista e detalhe dos próprios chamados/OS, com consulta por protocolo
- [x] Barra de progresso (Recebido → Em Análise → Técnico em Deslocamento → Concluído) mapeada a partir de status do chamado e da OS
- [x] Resposta na linha do tempo pública (sem notas internas) e anexos
- [x] Backend: endpoints `/api/tenant/portal/*` com policies de escopo por cliente (N/A: o escopo por cliente já existe nas rotas `/api/tenant/*`; ver Notas Técnicas)
- [x] Testes: cliente acessando chamado alheio (403/404), nota interna nunca exposta

## Critérios de Aceite
- [x] Nenhum dado de outro cliente ou do atendimento interno visível ao `client` (API escopa por `requester_id`; a UI ainda filtra entradas internas como segunda barreira)
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (itens PHP N/A: tarefa só front-end; sem `else`, early returns, classes condicionais em sintaxe de objeto)
- [x] Testes Happy Path e Sad Path (401/403/422/404, lista vazia, erro de rede) cobrindo composables, componentes e páginas
- [x] `pnpm --filter @saas/web test` (314 testes) e build do web passando; `test:php`/`lint:php` N/A (sem alteração em apps/api)
- [x] `*-demo.http`: N/A (nenhuma rota criada/alterada; a UI usa rotas existentes)
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Sem prefixo `/portal` na API:** o cliente usa as rotas `/api/tenant/*` já escopadas por policy (`tickets.view-own` filtra por `requester_id`; timeline do cliente só devolve `is_internal = false`; `service-orders` com `service-orders.view-own`). Um prefixo dedicado seria duplicação; a UI documenta isso em `usePortalApi.ts`.
- **Barra de progresso** (`utils/portalProgress.ts`): `open` sem OS = Recebido; demais abertos/aguardando ou OS agendada/pendente = Em análise; OS `in_progress` = Técnico em deslocamento; chamado `resolved`/`closed` ou OS concluída sem outra ativa = Concluído. `waiting_client` exibe aviso pedindo a resposta do cliente.
- **Sugestão de FAQ:** busca em `/public/faq/articles` (debounce 400 ms, 3+ caracteres) enquanto digita o assunto; ao enviar com sugestões na tela o cliente confirma "Resolveu? / Abrir chamado". Falha da busca nunca bloqueia o envio.
- **Anexos na abertura:** `POST /tickets` não aceita arquivos; após criar, cada arquivo vai para `POST /attachments` (`attachable_type=ticket`). Falha parcial não perde o chamado: redireciona com aviso.
- **Consulta por protocolo:** `/portal/lookup` usa `POST /public/tickets/lookup` (protocolo + e-mail ou token) sem enviar o bearer. A rota continua exigindo o tenant (host ou `X-Tenant-ID`).
- **Defesa em profundidade:** `filterClientEntries` descarta qualquer entrada interna ou de tipo restrito à equipe, mesmo que a API regrida.
- **Concerns (backend/fora do escopo):** (1) não há tela pública sem login para a consulta por protocolo (middleware global e `login.vue` ficaram intactos); (2) o `TicketResource` entrega ao cliente `public_token`, `assignee`, `department` e `sla_policy_id`, e a API não impede resposta em chamado `closed` (a UI esconde o composer); (3) `GET /categories` só lista categorias ativas se o cliente tiver `categories.view-any` (tem, via seeder); (4) o menu do cliente não ganhou itens "Novo chamado"/"Consultar" (ficam como botões na lista) para não alterar `packages/ui`.

## Progresso
- 2026-12-12: composables, utils e testes (commit `feat(web): add client portal composables...`).
- 2026-12-12: componentes, páginas, i18n e testes de páginas (commit `feat(web): add client portal screens...`).
- Verificação visual no navegador não executada (sem Chrome disponível); layout validado por testes e build.

## Resultado Final
Portal do cliente entregue em `apps/web`: `/portal` (meus chamados com filtros, busca e paginação), `/portal/tickets/new` (abertura com sugestão de FAQ e anexos), `/portal/tickets/[id]` (detalhe, SLA, barra de progresso, timeline pública, resposta e anexos), `/portal/lookup` (consulta por protocolo) e `/portal/faq` (central de ajuda), com i18n pt-BR/en, mobile-first e guardas de role existentes. 314 testes Vitest no web (felizes e tristes: 401/403/404/422, lista vazia, erro de rede, nota interna nunca exibida) e build OK. Nenhuma alteração em `apps/api`.
