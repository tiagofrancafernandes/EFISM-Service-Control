# Tarefa: Homepage institucional (apps/site)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — vitrine do produto
**Status:** ✅ Concluído
**Prioridade:** `011` | **Sequência:** `01` | **Versão:** `001`
**Iniciado em:** 2026-12-12 15:50 | **Concluído em:** 2026-12-12 16:20
**Responsável:** Tiago França
**Depende de:** nenhuma (pode rodar em paralelo ao back-end; os links usam variáveis de ambiente)

---

## Contexto
`apps/site` é a **homepage do EFISM Service Control**: a primeira impressão do produto. Hoje é só um esqueleto (`app.vue` com hero genérico). A página deve ter **UI moderna**, apresentar os **recursos da aplicação** (chamados com protocolo, linha do tempo, SLA, ordens de serviço em campo, PDF com assinatura, portal do cliente, FAQ, multi-tenant) e **levar o visitante às aplicações do ecossistema** (web/painel, portal do cliente, FAQ, admin, app do técnico/mobile).

Referência de pilares: **Enterprise, Field & IT** (ver plano mestre). Fluxo-vitrine: FAQ → chamado → fila + SLA → atendimento → OS em campo → PDF → histórico imutável.

## Escopo de Trabalho
- [x] Estrutura de páginas/componentes em `apps/site` (`app/pages/index.vue` + componentes de seção em `app/components/`), mantendo `app.vue` enxuto com `NuxtLayout`/`NuxtPage`
- [x] **Header** fixo com logo, âncoras (Recursos, Como funciona, Planos, FAQ), `LanguageSwitcher` e CTAs ("Entrar", "Começar agora"); menu responsivo (mobile)
- [x] **Hero**: proposta de valor, CTA primário/secundário e mock visual do produto (card de chamado com badge de SLA, linha do tempo e OS) feito em HTML/Tailwind (sem imagens pesadas)
- [x] **Faixa de pilares** Enterprise · Field · IT
- [x] **Seção de recursos** (grid de cards com ícones Iconify): Chamados e protocolo, Linha do tempo unificada, Motor de SLA por tenant, Ordens de Serviço e conversão 1 clique, Execução em campo (PWA, checklist, fotos, assinatura), PDF da OS, Portal do cliente, FAQ/Base de conhecimento, Multi-tenant e perfis (admin/agent/technician/client)
- [x] **Como funciona**: passo a passo ilustrado (abrir → fila/SLA → atendimento → OS em campo → encerramento com PDF)
- [x] **Seção "Acesse as aplicações"**: cards com link para cada app (Painel `apps/web`, Portal do cliente, FAQ `apps/faq`, App do técnico `apps/mobile`, Admin `apps/admin`), cada um com ícone, descrição e botão
- [x] **Planos** (Starter / Professional / Enterprise, alinhados a `SubscriptionPlan`) com CTA; valores como placeholder configurável
- [x] **FAQ curto** (acordeão acessível) e **CTA final**
- [x] **Footer** com links, idioma e ano
- [x] URLs das aplicações via `runtimeConfig.public` (`NUXT_PUBLIC_WEB_URL`, `..._FAQ_URL`, `..._ADMIN_URL`, `..._MOBILE_URL`, `..._API_URL`) com defaults de desenvolvimento (portas 1802–1805) e documentadas em `.env.example`/README do app
- [x] i18n completo (`pt-BR` e `en`) em `i18n/locales/*.json`; nenhum texto fixo nos componentes
- [x] SEO e acessibilidade: `useSeoMeta` (title/description/OG), landmarks semânticos, contraste AA, foco visível, `prefers-reduced-motion`, navegação por teclado
- [x] Modo claro/escuro: `@saas/ui` não expõe tema, então a página é de tema único (hero/seções escuras + claras); animação única de entrada no hero (sem fade on scroll, por decisão de design) respeitando `prefers-reduced-motion`
- [x] Reaproveita `LanguageSwitcher` de `@saas/ui`; `BaseButton` é um `<button>` e aninhá-lo em `<a>` quebra a acessibilidade, então foi criado o `LinkButton` local (nada novo em `packages/ui`, conforme restrição de paralelismo)

## Critérios de Aceite
- Página única, rápida e responsiva (mobile-first, testada em ~360px, 768px e 1280px+)
- Todos os links de aplicações funcionam e vêm de config, nunca hardcoded nos componentes
- Idiomas `pt-BR` e `en` completos e alternáveis
- [x] Lighthouse (Performance/Acessibilidade/SEO/Boas práticas) ≥ 90 em build de produção, mobile e desktop (ver Notas Técnicas)
- [x] Ícones apenas via `iconify-icon` (`tabler:`, `fa7-solid:`...); classes condicionais Vue com **sintaxe de objeto**, nunca ternário; indentação de 4 espaços
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md`
- [x] **Testes (obrigatório)**: Vitest + `@vue/test-utils` (ou o runner já usado em `packages/ui`) cobrindo: renderização de cada seção; links das apps gerados a partir do `runtimeConfig` (caminho feliz) e fallback quando a variável está ausente (caminho triste); troca de idioma; menu mobile abre/fecha; acordeão do FAQ; `useSeoMeta` definido
- [x] Testes do site (`pnpm --filter @saas/site test`), prettier e `nuxt build` de `apps/site` passando
- [x] README do `apps/site` atualizado (variáveis, portas, como rodar)
- [x] Commit(s) atômicos em Conventional Commits (`feat(site): ...`)

## Notas Técnicas
- `apps/site` usa Nuxt 3, `@nuxtjs/i18n`, `@nuxtjs/tailwindcss`, `@saas/ui`, `iconify-icon`. Porta de dev: **1801** (web 1803, admin 1802, mobile 1804, faq 1805, API 1800).
- Skills de UI disponíveis para execução: `frontend-design`/`tailwind-ui`. Estética corporativa moderna: espaçamento generoso, tipografia forte, gradientes sutis, cards com sombra suave.
- Sem back-end: não há rota de API nova (nenhum `*-demo.http` necessário). Formulário de contato/lead fica fora do escopo (backlog).

- **Lighthouse (build de produção, `nuxt build` + servidor `.output`, Lighthouse CLI, 2026-12-12):**

  | Perfil  | Performance | Acessibilidade | Boas práticas | SEO | FCP / LCP / CLS / TBT        |
  | ------- | ----------- | -------------- | ------------- | --- | ---------------------------- |
  | Mobile  | 99          | 100            | 100           | 100 | 1,7 s / 1,7 s / 0 / 40 ms    |
  | Desktop | 100         | 100            | 100           | 100 | 0,4 s / 0,5 s / 0 / 0 ms     |

- **O que levou a Performance mobile de 87 para 99:** `routeRules: { '/': { prerender: true } }` (HTML estático), `nitro.compressPublicAssets` (gzip/brotli; era a maior economia, ~268 KiB) e `features.inlineStyles`. Fonte do sistema (sem requisição de fonte), hero sem layout shift (CLS 0) e animação apenas por CSS.
- **Correção de hidratação:** `iconify-icon` não era tratado como custom element (o `vue.compilerOptions` do Nuxt não chegava ao compilador), então os ícones não eram renderizados no SSR e a hidratação acusava divergência. Agora `vite.vue.template.compilerOptions.isCustomElement` também é definido.
- **i18n com prerender:** como a página é estática, o idioma inicial é fixo (`defaultLocale: 'pt-BR'`, `detectBrowserLanguage: false`; `lang="pt-BR"`); a troca de idioma é feita pelo `LanguageSwitcher`. Detectar o idioma do navegador antes da hidratação gera divergência com o HTML pré-renderizado.
- Os ícones continuam vindo da API do Iconify em tempo de execução (não bloqueiam a renderização nem geram layout shift). Empacotá-los offline fica como melhoria futura.

## Progresso
- 15:50 Início. Reestruturado `apps/site` para o `srcDir` `app/` do Nuxt 4 (app.vue, plugins, layouts, pages, components, composables, utils).
- Homepage com 8 seções, `SiteHeader` com menu mobile, i18n pt-BR/en completo, `runtimeConfig.public` com fallback e `useSeoMeta`.
- Testes Vitest + @vue/test-utils (42 testes), build de produção e verificação visual em 360, 768 e 1280px (Chrome headless).

## Resultado Final
Homepage institucional entregue em `apps/site` (porta 1801): header fixo com menu mobile e troca de idioma, hero com mock de chamado/SLA/linha do tempo/OS, pilares, 9 recursos, como funciona (5 etapas), 5 aplicações (links vindos de `runtimeConfig.public` com fallback de desenvolvimento 1802-1805), planos com preço configurável, FAQ em acordeão acessível e CTA final. 42 testes passando.

Lighthouse em produção: mobile 99/100/100/100 e desktop 100/100/100/100 (Performance/Acessibilidade/Boas práticas/SEO). Pendências/observações: sem modo escuro; `pnpm-lock.yaml` não foi commitado (contém alterações do usuário misturadas com as novas devDependencies `vitest`, `happy-dom`, `@vue/test-utils`, `vue-i18n`, `@vitejs/plugin-vue`).
