# Tarefa: Categorias, Tags e Anexos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12
**Concluído em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `003` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 002-01

---

## Contexto
Classificação (Categoria > Subcategoria > Item), etiquetas livres e anexos polimórficos (prints, áudios, PDFs, fotos de OS). O pacote `spatie/laravel-tags` já foi adicionado ao `composer.json` e a migration `create_tag_tables` existe (não commitada) — revisar e mover para o schema do tenant.

## Escopo de Trabalho
- [x] Migration `categories` com `parent_id` (até 3 níveis) e validação de profundidade
- [x] Adotar `spatie/laravel-tags` para `tags`/`taggables` (trait `HasTags` em Ticket/FAQ) — ou remover o pacote se optar por tabelas próprias (registrar decisão)
- [x] Migration/model `attachments` polimórfico (path, disk, mime, size, uploaded_by)
- [x] Upload via disk S3 já configurado (task done 008), com limite de tamanho/mime e URLs temporárias assinadas
- [x] Endpoints: CRUD de categorias, listar/criar tags, upload/download/remoção de anexos
- [x] Testes: profundidade máxima, mime inválido, arquivo grande (422), download de anexo de outro tenant (404/403)

## Critérios de Aceite
- - [x] Anexos do tenant A inacessíveis ao tenant B (inclusive por URL)
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Decisão `spatie/laravel-tags`:** mantido. O pacote já é usado por `KnowledgeBaseArticle` (HasTags, schema central até a 009-01), então remover quebraria a base de conhecimento. Foi criada a migration `database/migrations/tenant/2026_01_01_000080_create_tag_tables.php` (tabelas `tags`/`taggables` no schema de cada tenant). A migration central `create_tag_tables` permanece só para o KB e deve ser removida na 009-01 quando o KB migrar para o tenant. `Ticket`/FAQ usarão `HasTags` nas suas tarefas (004-01/009-01). Nomes de tag são únicos sem diferenciar maiúsculas/minúsculas no locale atual (422 caso contrário).
- **Categorias:** tabela `categories` (`parent_id` auto-relacionado com `restrictOnDelete`, coluna `level` 1..3, `is_active`). Profundidade máxima 3 (`CategoryService::MAX_DEPTH`); `level` é sempre calculado pelo servidor (ignora o valor do cliente). Mover uma categoria recalcula o nível dos descendentes em transação; é bloqueado ser pai de si mesma, mover para um descendente ou estourar a profundidade (422 em `parent_id`). Nomes únicos entre irmãos (índice único composto + índice parcial para raízes). Exclusão bloqueada (422) com subcategorias ou chamados vinculados (checagem via `Schema::hasTable/hasColumn('tickets','category_id')`; a 004-01 deve manter `tickets.category_id`).
- **Anexos:** tabela `attachments` no schema do tenant (morph `attachable_*`, `disk`, `path`, `original_name`, `mime_type`, `size`, `uploaded_by` nullOnDelete). Config em `config/attachments.php`: disco (`ATTACHMENTS_DISK`, padrão = `FILESYSTEM_DISK`, S3/MinIO), limite 10 MB (`ATTACHMENTS_MAX_SIZE_KB`), allowlist de MIME checada pelo conteúdo (imagens jpeg/png/gif/webp, PDF, áudios mp3/mp4/m4a/wav/ogg/webm; SVG/HTML/ZIP/executáveis rejeitados), TTL da URL assinada (15 min) e o mapa `attachables` (alias => model). Hoje só `customer`; as tarefas 004-01/004-02/006-01 devem registrar `ticket`, `ticket_message` e `service_order` e usar a trait `HasAttachments` (remove arquivos ao excluir o registro). Aliases são registrados via `Relation::morphMap` (a API nunca expõe nomes de classe).
- **Isolamento:** a tabela só existe no schema do tenant (id de outro tenant => 404) e os arquivos ficam em `tenants/{tenant_id}/attachments/Y/m/{uuid}.ext`. O bucket S3 é único, então o acesso é sempre mediado pela API: `GET /attachments/{id}/download` faz streaming após autorizar e `GET /attachments/{id}/url` devolve URL pré-assinada temporária (nunca há URL pública). Excluir um tenant remove o schema, mas não os objetos no bucket (limpeza de storage por tenant fica como melhoria futura).
- **Autorização de anexos:** `AttachmentPolicy` exige a permissão (`attachments.view|upload|manage`) E que a policy do registro pai permita `view` (ex.: hoje só admin/agent enxergam clientes, logo só eles anexam a `customer`). Excluir: `attachments.manage` (admin) ou o próprio uploader que ainda enxerga o pai. Anexos órfãos (pai removido) não são visíveis a ninguém.
- **Rotas** (`/api/tenant`, todas com `auth:sanctum` e `tenant.subscription`): `apiResource categories`; `tags` (index/store/destroy); `attachments` (index/store/show/destroy) + `attachments/{id}/download` e `attachments/{id}/url`. Demos: `categories-demo.http`, `tags-demo.http`, `attachments-demo.http`.
- **Matriz de permissões adicionada** (`TenantPermission`/`UserRole`; seeder idempotente, tenants já existentes precisam reexecutar `TenantRolesAndPermissionsSeeder`):

| Permissão | admin | agent | technician | client |
|---|---|---|---|---|
| categories.view-any | sim | sim | sim | sim |
| categories.manage | sim | não | não | não |
| tags.view-any | sim | sim | sim | não |
| tags.create | sim | sim | não | não |
| tags.manage (excluir) | sim | não | não | não |
| attachments.view | sim | sim | sim | sim |
| attachments.upload | sim | sim | sim | sim |
| attachments.manage | sim | não | não | não |

- `Gate::policy()` registrado para `Category`, `Spatie\Tags\Tag` e `Attachment` no `AppServiceProvider`.
- Front-end não alterado: `pnpm test`/`pnpm build`/`pnpm format` não se aplicam a esta tarefa.

## Resultado Final
- Entregues: migrations tenant (`categories`, `tags`/`taggables`, `attachments`), models/factories, `CategoryService`, `TagService`, `AttachmentService`, policies, Form Requests, Resources, controllers, rotas e demos `.http`.
- Testes: `CategoryManagementTest`, `TagManagementTest`, `AttachmentManagementTest` (401/403/404/422, profundidade máxima, mime inválido, arquivo grande, isolamento entre tenants, assinatura expirada, limpeza de storage), `CategoryServiceTest`, `AttachmentPolicyTest` e matriz estendida em `TenantRbacPolicyTest`. Suíte completa: 375 testes passando; Pint passando.
- `pnpm test`/`pnpm build`/`pnpm format` sem alteração de front-end.
