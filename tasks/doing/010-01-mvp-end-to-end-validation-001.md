# Tarefa: Validação Ponta a Ponta do MVP

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Critérios de Aceite
**Status:** 🟡 Em Andamento (bloqueada por 2 pendências fora do escopo; ver Resultado Final)
**Iniciado em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `010` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** todas as anteriores

---

## Contexto
Prova automatizada e documentada do fluxo completo do MVP.

## Escopo de Trabalho
- [x] Teste de feature E2E: cliente consulta FAQ → abre chamado (protocolo + SLA) → agente responde, tagueia e converte em OS → técnico executa, assina e encerra (PDF) → chamado e OS finalizados com histórico completo
- [x] Teste de isolamento completo com dois tenants rodando o fluxo em paralelo
- [x] Revisar seeders de demonstração (tenant, perfis, SLA padrão, departamentos)
- [x] Atualizar README e AGENTS.md/CLAUDE.md
- [ ] Marcar o plano mestre como ✅ (pendente: critérios 6 não atendidos, ver abaixo)
- [ ] Varredura final verde (pendente: `pnpm test:php` com 2 erros e `prettier --check` com 4 arquivos; ver abaixo)

## Critérios de Aceite
- Todos os itens da seção "Critérios de Aceite & Definition of Done" do plano mestre atendidos
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- `MvpEndToEndFlowTest` descreve o fluxo como um `Generator` que cede após cada passo; o teste de isolamento intercala (round robin) dois tenants, então os dados dos dois são criados alternadamente. Valida protocolos independentes (mesmo `YYYY-000001` nos dois), contagens por schema, caminhos de storage `tenants/{id}/`, tokens Sanctum de um tenant anônimos no outro (401), lookup público e FAQ sem vazamento.
- Chamado é finalizado em duas etapas: a conclusão da OS leva o chamado a `resolved` e o agente o fecha (`closed`).
- Sad paths 401/403/422/404 do fluxo cobertos em `testFlowGuardsRejectUnauthorizedActorsSadPath`; consultas 401 sem token precisam rodar antes de requisições autenticadas no mesmo teste (cache do guard do test client).
- Seeders (apenas revisão; arquivos do usuário não foram alterados): sugestões no relatório (conflito do domínio `demo.localhost` entre `TenantSeeder` e `DemoTenantSeeder`, `ticket_sequences` não avançada, sem usuário `client`, etc.).

## Progresso
- Tarefa criada a partir do plano.
- 2026-12-12: `MvpEndToEndFlowTest` (3 testes, 297 asserções): fluxo completo, isolamento com dois tenants em paralelo e sad paths. README, CLAUDE.md e AGENTS.md atualizados.
- 2026-12-12: varredura final executada (resultado abaixo).

## Resultado Final
Parcial; a tarefa **não** foi movida para `done/` e o plano mestre **não** foi marcado como ✅.

Varredura final:
- PHPUnit completo: 1084 testes, 4221 asserções, 2 erros (`DatabaseSeederTest`: `DomainOccupiedByOtherTenantException`, `demo.localhost` ocupado) causados pelo `DemoTenantSeeder` ainda não commitado do usuário (trabalho em andamento fora desta tarefa).
- `pnpm lint:php`: passou. `pnpm test:ui`: 102 passando. `@saas/web`: 449 passando. `@saas/faq`: 55 passando. `pnpm build`: 5/5 tarefas ok.
- `prettier --check .`: 4 arquivos pré-existentes fora do formato (`packages/ui/src/components/{UiCard,UiInput,UiSelect,UiTypeaheadSelect}.vue`); `pnpm format` não foi executado para não reformatar arquivos do usuário.

Pendente para concluir o critério 6 do plano mestre: (1) resolver o conflito de domínio entre `TenantSeeder` (`demo_tenant`/`demo.localhost`) e `DemoTenantSeeder` (`demo`/`demo.localhost`) para `pnpm test:php` ficar 100% verde; (2) formatar os 4 componentes de `packages/ui` com Prettier.
