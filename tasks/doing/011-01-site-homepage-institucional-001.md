# Tarefa: Homepage institucional (apps/site)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — vitrine do produto
**Status:** ⏳ Na fila (tarefa criada; iniciar na ordem de execução)
**Prioridade:** `011` | **Sequência:** `01` | **Versão:** `001`
**Iniciado em:** —
**Responsável:** Tiago França
**Depende de:** nenhuma (pode rodar em paralelo ao back-end; os links usam variáveis de ambiente)

---

## Contexto
`apps/site` é a **homepage do EFISM Service Control**: a primeira impressão do produto. Hoje é só um esqueleto (`app.vue` com hero genérico). A página deve ter **UI moderna**, apresentar os **recursos da aplicação** (chamados com protocolo, linha do tempo, SLA, ordens de serviço em campo, PDF com assinatura, portal do cliente, FAQ, multi-tenant) e **levar o visitante às aplicações do ecossistema** (web/painel, portal do cliente, FAQ, admin, app do técnico/mobile).

Referência de pilares: **Enterprise, Field & IT** (ver plano mestre). Fluxo-vitrine: FAQ → chamado → fila + SLA → atendimento → OS em campo → PDF → histórico imutável.

## Escopo de Trabalho
- [ ] Estrutura de páginas/componentes em `apps/site` (`app/pages/index.vue` + componentes de seção em `app/components/`), mantendo `app.vue` enxuto com `NuxtLayout`/`NuxtPage`
- [ ] **Header** fixo com logo, âncoras (Recursos, Como funciona, Planos, FAQ), `LanguageSwitcher` e CTAs ("Entrar", "Começar agora"); menu responsivo (mobile)
- [ ] **Hero**: proposta de valor, CTA primário/secundário e mock visual do produto (card de chamado com badge de SLA, linha do tempo e OS) feito em HTML/Tailwind (sem imagens pesadas)
- [ ] **Faixa de pilares** Enterprise · Field · IT
- [ ] **Seção de recursos** (grid de cards com ícones Iconify): Chamados e protocolo, Linha do tempo unificada, Motor de SLA por tenant, Ordens de Serviço e conversão 1 clique, Execução em campo (PWA, checklist, fotos, assinatura), PDF da OS, Portal do cliente, FAQ/Base de conhecimento, Multi-tenant e perfis (admin/agent/technician/client)
- [ ] **Como funciona**: passo a passo ilustrado (abrir → fila/SLA → atendimento → OS em campo → encerramento com PDF)
- [ ] **Seção "Acesse as aplicações"**: cards com link para cada app (Painel `apps/web`, Portal do cliente, FAQ `apps/faq`, App do técnico `apps/mobile`, Admin `apps/admin`), cada um com ícone, descrição e botão
- [ ] **Planos** (Starter / Professional / Enterprise, alinhados a `SubscriptionPlan`) com CTA; valores como placeholder configurável
- [ ] **FAQ curto** (acordeão acessível) e **CTA final**
- [ ] **Footer** com links, idioma e ano
- [ ] URLs das aplicações via `runtimeConfig.public` (`NUXT_PUBLIC_WEB_URL`, `..._FAQ_URL`, `..._ADMIN_URL`, `..._MOBILE_URL`, `..._API_URL`) com defaults de desenvolvimento (portas 1802–1805) e documentadas em `.env.example`/README do app
- [ ] i18n completo (`pt-BR` e `en`) em `i18n/locales/*.json`; nenhum texto fixo nos componentes
- [ ] SEO e acessibilidade: `useSeoMeta` (title/description/OG), landmarks semânticos, contraste AA, foco visível, `prefers-reduced-motion`, navegação por teclado
- [ ] Modo claro/escuro coerente com o tema do monorepo (se `@saas/ui` já expõe) e animações sutis (fade/slide on scroll) sem dependências extras
- [ ] Reaproveitar `BaseButton` e demais componentes de `@saas/ui`; criar em `packages/ui` apenas o que for realmente reutilizável (ex.: `FeatureCard`) com teste

## Critérios de Aceite
- Página única, rápida e responsiva (mobile-first, testada em ~360px, 768px e 1280px+)
- Todos os links de aplicações funcionam e vêm de config, nunca hardcoded nos componentes
- Idiomas `pt-BR` e `en` completos e alternáveis
- Lighthouse (Performance/Acessibilidade/SEO) ≥ 90 em build de produção
- [ ] Ícones apenas via `iconify-icon` (`tabler:`, `fa7-solid:`...); classes condicionais Vue com **sintaxe de objeto**, nunca ternário; indentação de 4 espaços
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md`
- [ ] **Testes (obrigatório)**: Vitest + `@vue/test-utils` (ou o runner já usado em `packages/ui`) cobrindo: renderização de cada seção; links das apps gerados a partir do `runtimeConfig` (caminho feliz) e fallback quando a variável está ausente (caminho triste); troca de idioma; menu mobile abre/fecha; acordeão do FAQ; `useSeoMeta` definido
- [ ] `pnpm test`, `pnpm format` e `pnpm build` passando (inclui `nuxt build` de `apps/site`)
- [ ] README do `apps/site` atualizado (variáveis, portas, como rodar)
- [ ] Commit(s) atômicos em Conventional Commits (`feat(site): ...`)

## Notas Técnicas
- `apps/site` usa Nuxt 3, `@nuxtjs/i18n`, `@nuxtjs/tailwindcss`, `@saas/ui`, `iconify-icon`. Porta de dev: **1801** (web 1803, admin 1802, mobile 1804, faq 1805, API 1800).
- Skills de UI disponíveis para execução: `frontend-design`/`tailwind-ui`. Estética corporativa moderna: espaçamento generoso, tipografia forte, gradientes sutis, cards com sombra suave.
- Sem back-end: não há rota de API nova (nenhum `*-demo.http` necessário). Formulário de contato/lead fica fora do escopo (backlog).

## Progresso
- Tarefa criada; aguardando início.

## Resultado Final
_Preenchido ao concluir._
