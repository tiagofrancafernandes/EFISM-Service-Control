# Tarefa: Categorias, Tags e Anexos

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 2
**Status:** 🟡 Em Andamento
**Iniciado em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `003` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 002-01

---

## Contexto
Classificação (Categoria > Subcategoria > Item), etiquetas livres e anexos polimórficos (prints, áudios, PDFs, fotos de OS). O pacote `spatie/laravel-tags` já foi adicionado ao `composer.json` e a migration `create_tag_tables` existe (não commitada) — revisar e mover para o schema do tenant.

## Escopo de Trabalho
- [ ] Migration `categories` com `parent_id` (até 3 níveis) e validação de profundidade
- [ ] Adotar `spatie/laravel-tags` para `tags`/`taggables` (trait `HasTags` em Ticket/FAQ) — ou remover o pacote se optar por tabelas próprias (registrar decisão)
- [ ] Migration/model `attachments` polimórfico (path, disk, mime, size, uploaded_by)
- [ ] Upload via disk S3 já configurado (task done 008), com limite de tamanho/mime e URLs temporárias assinadas
- [ ] Endpoints: CRUD de categorias, listar/criar tags, upload/download/remoção de anexos
- [ ] Testes: profundidade máxima, mime inválido, arquivo grande (422), download de anexo de outro tenant (404/403)

## Critérios de Aceite
- Anexos do tenant A inacessíveis ao tenant B (inclusive por URL)
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits
