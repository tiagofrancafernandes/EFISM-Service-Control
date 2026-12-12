# Tarefa: Web App: Fila e Detalhe do Chamado (Agente)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulos 2 e 3
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 19:00
**Concluído em:** 2026-12-12 19:45
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 007-01, 004-02, 005-01

---

## Contexto
Telas do atendente/administrador para operar a fila.

## Escopo de Trabalho
- [x] Lista de chamados com filtros (status, fila, prioridade, responsável, tags, protocolo) e paginação
- [x] Detalhe com linha do tempo unificada, resposta pública/nota interna, anexos, tags e registro de atendimento
- [x] Componente `SlaBadge` (tempo restante, alerta, estourado, pausado) em `@saas/ui`
- [x] Botão "Converter em OS" e atribuição de responsável
- [x] Telas de administração: SLA (templates, padrão), departamentos, clientes, usuários
- [x] Testes Vitest de composables e `SlaBadge`

## Critérios de Aceite
- Agente conclui o fluxo abrir → responder → tag → converter em OS somente pela interface
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (itens PHP N/A: tarefa só front-end; sem `else`, early returns, blocos explícitos)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo composables, páginas e regras de visibilidade por papel
- [x] `pnpm test` (web 231 + ui 100) e `pnpm build` passando; `test:php`/`lint:php` N/A (sem alteração em apps/api)
- [x] `*-demo.http`: N/A (nenhuma rota criada/alterada)
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- Camada de dados: `useTicketsApi`/`useAdminApi` (wrappers tipados), `mapApiError` (401/403/404/409/422, read-only, rede), `resolveTicketCapabilities` espelha as policies da API e `useSubscription()`.
- `HttpClient` passou a aceitar `FormData` e query com arrays; `useHttpClient()` exportado de `@saas/ui`.
- Agente sem `users.manage` não lista usuários (API restringe): atribui a si mesmo/remove; admin escolhe da lista. Lacuna de contrato: faltaria endpoint de candidatos a responsável para agentes.
- Conversão em OS usa `POST /tickets/{id}/service-orders` (006-01), com justificativa opcional; oculta para chamados resolvidos/fechados.
- `SlaBadge` testado no web (ui não tem @vue/test-utils; evitado alterar pnpm-lock).
- Verificação visual 360/768/1280 não realizada (Chrome DevTools indisponível); layout agent responsivo (drawer) coberto por teste.

## Progresso
- Implementado e testado; build OK.

## Resultado Final
Fila e detalhe de chamados, SlaBadge, ações de status/responsável/conversão e telas admin (clientes, departamentos, usuários, SLA) entregues em apps/web e packages/ui, com i18n pt-BR/en e testes Vitest.
