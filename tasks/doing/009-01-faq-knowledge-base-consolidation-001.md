# Tarefa: FAQ / Base de Conhecimento (consolidação)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 6
**Status:** 🟡 Em Andamento
**Iniciado em:** 2026-12-12 21:00
**Responsável:** Tiago França
**Prioridade:** `009` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-01, 003-02

---

## Contexto
Existe trabalho **não commitado**: `KnowledgeBaseController`, `KnowledgeBaseService`, models `KnowledgeBaseGroup/Article`, migration com coluna `tenant_id` central, `apps/faq` e demos `.http`. O plano mestre prevê `faq_articles`. Esta tarefa consolida os dois sem retrabalho.

## Escopo de Trabalho
- [x] Revisar o que já foi feito e decidir: manter nomes `knowledge_base_*` ou migrar para `faq_articles` (decisão: `faq_articles` no schema do tenant; `knowledge_base_*` removido, ver Notas Técnicas)
- [x] Alinhar ao isolamento por schema (sem `tenant_id` nem `?tenant_id=`; tenant resolvido por `IdentifyTenant`: domínio ou `X-Tenant-ID`)
- [x] CRUD administrativo completo (criar, atualizar, publicar/despublicar, excluir, vincular `category_id` e `author_id`)
- [x] Busca simples (título/resumo/conteúdo/categoria/tag) para portal do cliente, agentes e técnicos
- [x] Contador de visualizações sem inflar por bot/recarga (regra simples e testada)
- [ ] Definir destino de `apps/faq` (app público ou parte do portal) e de `apps/mobile` — front-end pending (fora do escopo desta execução back-end)
- [x] Testes happy/sad dos endpoints, incluindo artigo não publicado (404 para público) e isolamento entre tenants

## Critérios de Aceite
- Artigos de um tenant nunca aparecem em outro; rascunhos nunca saem pela rota pública
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] (back-end ok: suíte PHP 717 testes passando, Pint ok; `pnpm test` / `pnpm format` / `pnpm build` ficam para a etapa de front-end) `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **`tenant_id` x schema por tenant:** os dados do FAQ foram movidos para o **schema do tenant** (migration `database/migrations/tenant/2026_01_01_000300_create_faq_articles_table.php`). Não há mais coluna `tenant_id`, nem `?tenant_id=`/`X-Tenant-ID` lido manualmente pelo controller: o isolamento vem do `IdentifyTenant` (domínio registrado ou `X-Tenant-ID`), logo um tenant nunca enxerga artigos de outro (testado).
- **Nomes:** adotado `faq_articles` (plano mestre, Módulo 6). `knowledge_base_groups` foi **substituído pelas categorias** do tenant (003-02, `categories`, `category_id` com `nullOnDelete`: excluir a categoria deixa o artigo sem categoria). Tags reutilizam `spatie/laravel-tags` do schema do tenant (mesmas tags dos chamados). Controller/Service/Models `KnowledgeBase*` removidos; `FaqArticle` + `FaqArticleService` + `FaqArticlePolicy` + `FaqArticleRequest/Resource`.
- **Rotas** (`routes/tenant.php`, prefixo `/api/tenant`): `GET public/faq/{categories,articles,articles/{slug}}` (sem login, `throttle:60,1`, **fora** de `tenant.subscription`, portanto continuam acessíveis com assinatura expirada pois são leitura); autenticadas e dentro de `tenant.subscription`: `GET faq/articles`, `GET faq/articles/{slug}`, `POST faq/articles`, `PUT|DELETE faq/articles/{id}`, `POST faq/articles/{id}/publish|unpublish`. As rotas centrais antigas `/api/knowledge-base/*` foram removidas de `routes/api.php`.
- **Permissões:** `faq.view` (admin, agent, technician, client) lê somente artigos publicados; `faq.manage` (admin) escreve e vê rascunhos (`?is_published=0|1`). Rascunho para quem não gerencia retorna 404 (não revela existência). O filtro `is_published` é ignorado para leitores. As permissões já existiam no `TenantPermission`/`UserRole`: não houve alteração no seeder (tenants existentes não precisam rodar o seeder novamente por causa desta tarefa).
- **Slug:** único por tenant (índice único no schema); gerado do título com sufixo incremental (`-2`, `-3`) quando não informado; informado deve ser kebab-case minúsculo.
- **Publicação:** `published_at` definido ao publicar, limpo ao despublicar, preservado ao salvar um artigo já publicado.
- **Busca:** `ilike` em título, resumo, conteúdo, nome da categoria e nome da tag, com escape de `%`/`_`; filtros `category_id` e `tag`; paginação (`per_page` 1..100).
- **Contador de visualizações:** só artigos publicados; ignora user-agent vazio/bots (`bot|crawl|spider|curl|wget|python-requests|headless|preview|...`); no máximo 1 contagem por visitante (hash sha1 de IP + user-agent, sem guardar IP) por artigo a cada 30 min, guardado na tabela `faq_article_views` do schema do tenant com `insertOrIgnore` + update condicional (atômico). Não foi usado `Cache` porque o `CacheTenancyBootstrapper` usa tags (incompatível com o driver `database` padrão) e o store `array` dos testes é recriado por request.
- **Migração de dados central:** `2026_12_13_000100_move_knowledge_base_to_tenant_schemas.php` (central) copia linhas de `knowledge_base_*` para o schema do respectivo tenant (grupo vira categoria raiz de mesmo nome; autor casado por e-mail; tags copiadas; slugs já existentes ignorados). Se sobrar linha sem tenant conhecido/sem schema, as tabelas são **renomeadas para `legacy_knowledge_base_*`** em vez de dropadas; senão são removidas. `down()` é intencionalmente vazio. Tenants já existentes precisam rodar as migrations de tenant (`php artisan tenants:migrate`) para receber `faq_articles`/`faq_article_views`; a migration central roda antes só copia para schemas que já tenham as tabelas, portanto **rodar `tenants:migrate` antes de `migrate`** em ambientes com dados legados.
- **Tabelas centrais de tags** (`tags`/`taggables`, migration `2026_12_12_172239`) foram mantidas (usadas só como origem na migração de dados); remoção fica como limpeza futura.
- **Front-end:** destino de `apps/faq` e `apps/mobile` permanece pendente (front-end pending); a API pública `/api/tenant/public/faq/*` está pronta para o app FAQ consumir.

## Progresso
- 2026-12-12: levantamento do código existente (KnowledgeBase central, sem políticas/RBAC), decisão de mover para o schema do tenant.
- 2026-12-12: implementados migration de tenant, model, factory, service, policy, request, resource, controllers, rotas, migration de dados central e demos `.http`.
- 2026-12-12: `KnowledgeBaseTest` migrado e expandido (49 testes) cobrindo CRUD, papéis, publicação, busca, filtros, 401/403/404/422, assinatura expirada, isolamento entre tenants, contador de visualizações e migração de dados legados.

## Resultado Final
Back-end concluído: FAQ/Base de Conhecimento consolidado no schema do tenant (`faq_articles`, `faq_article_views`), com leitura pública por tenant, leitura autenticada por papel (apenas publicados para agent/technician/client), CRUD administrativo (`faq.manage`) com publicar/despublicar, busca, filtros por categoria/tag, contador de visualizações anti-bot/recarga e migração segura dos dados centrais antigos. Suíte PHP completa: 717 testes passando. **Pendente (front-end):** definir o destino de `apps/faq` e `apps/mobile` e consumir `/api/tenant/public/faq/*`; por isso a tarefa permanece em `doing` com status 🟡.
