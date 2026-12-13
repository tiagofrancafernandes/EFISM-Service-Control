# Tarefa: Fechamento de lacunas do front-end (apps/web) e QA visual

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — pos-MVP
**Status:** ✅ Concluído
**Concluído em:** 2026-12-12 22:40
**Iniciado em:** 2026-12-12 22:00
**Responsável:** Tiago França
**Prioridade:** `013` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 007-02, 007-03, 008-01, 006-01, 006-02

---

## Contexto
O MVP tem login, shell por papel, telas do agente, portal e PWA do tecnico, mas a API de OS (006-01/006-02) so tem tela para o tecnico, o item de menu "Ordens de servico" aponta para uma rota inexistente e /agent e so um titulo. Nunca houve verificacao visual real.

## Escopo de Trabalho
- [x] Auditoria de lacunas API x web (registrada no scratchpad da sessao)
- [x] Telas de OS do agente/admin: lista, detalhe, agendar/atribuir tecnico, cancelar, baixar PDF, fotos (somente leitura)
- [x] Painel de OS vinculadas no detalhe do chamado
- [x] Dashboard do agente (chamados por status, nao atribuidos, SLA em risco, OS do dia)
- [x] Menu do portal: Novo chamado e Consultar protocolo
- [x] Verificacao visual em 360/768/1280 px (agente, portal, tecnico, login) e correcoes
- [x] Polimento: estados vazios, skeletons (OS e dashboard), erros, foco/teclado (menu), dark mode (parcial: skeleton do chamado e da fila de chamados ficou como texto)
- [x] Testes Vitest (feliz e triste) de tudo que for novo/alterado

## Critérios de Aceite
- [x] Sem alteracoes em apps/api; endpoint ausente vira concern
- [x] i18n pt-BR/en, icones iconify, classes condicionais em sintaxe de objeto
- [x] `pnpm --filter @saas/web test`, `pnpm --filter @saas/ui test`, build do web e prettier passando
- [x] Commits atomicos em Conventional Commits

## Notas Técnicas
- Sem endpoint de dashboard: indicadores calculados com `meta.total` de consultas `per_page=1`.

- Telas novas: `/agent/service-orders` (filtros, URL sync, paginação, skeleton, vazio, erro) e `/agent/service-orders/[id]` (agendar/atribuir, cancelar com motivo, PDF, fotos somente leitura, relato/checklist/assinatura). Painel de OS no detalhe do chamado.
- Dashboard `/agent`: contadores por `meta.total` (`per_page=1`), SLA em risco por amostra de 100 chamados ativos (a API não filtra por `sla_state`), OS do dia por `scheduled_from/to`.
- Agente sem `users.manage` não lista técnicos (`GET users` é restrito): o modal só mantém o técnico atual. Concern: falta um diretório de técnicos para quem tem `service-orders.assign`.
- Menu do portal: Novo chamado e Consultar protocolo (o do agente já apontava para `/agent/service-orders`, que dava 404).
- QA visual: Chrome headless + mock da API (fora do banco dev) em 360/768/1280 px. Corrigidos: overflow horizontal do dashboard e do menu do portal no 360px, labels truncadas dos cards, rodapé da sidebar quebrando "Sign out". Dark mode conferido no dashboard.
- Pendências: `login.vue` (arquivo do usuário) tem tabela de demo com textos fixos em PT ("Papel / Setor", "Preencher", "Ação") fora do i18n; gestão de FAQ, categorias e tags no admin ficam para V1.1.

## Resultado Final
Agentes e admins gerenciam OS de ponta a ponta no front-end (lista, detalhe, agendar/atribuir, cancelar, PDF) e têm um painel inicial com indicadores; o portal ganhou os itens de menu faltantes e correções de layout para 360px. `pnpm --filter @saas/web test` 538 passando, `@saas/ui` 104, build do web ok.
