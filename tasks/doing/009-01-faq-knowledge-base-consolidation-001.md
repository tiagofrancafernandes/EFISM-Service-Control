# Tarefa: FAQ / Base de Conhecimento (consolidação)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 6
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `009` | **Sequência:** `01` | **Versão:** `001`
**Depende de:** 002-01, 003-02

---

## Contexto
Existe trabalho **não commitado**: `KnowledgeBaseController`, `KnowledgeBaseService`, models `KnowledgeBaseGroup/Article`, migration com coluna `tenant_id` central, `apps/faq` e demos `.http`. O plano mestre prevê `faq_articles`. Esta tarefa consolida os dois sem retrabalho.

## Escopo de Trabalho
- [ ] Revisar o que já foi feito e decidir: manter nomes `knowledge_base_*` (atualizar o plano mestre) ou migrar para `faq_articles`
- [ ] Alinhar ao isolamento por schema (remover dependência de `tenant_id` + `X-Tenant-ID` na leitura pública, usando a inicialização de tenancy) conforme 002-01
- [ ] CRUD administrativo completo (hoje só `store`): atualizar, publicar/despublicar, excluir, vincular `category_id` e `author_id`
- [ ] Busca simples (título/conteúdo) para portal do cliente, agentes e técnicos
- [ ] Contador de visualizações sem inflar por bot/recarga (regra simples e testada)
- [ ] Definir destino de `apps/faq` (app público ou parte do portal) e de `apps/mobile`
- [ ] Testes happy/sad dos endpoints, incluindo artigo não publicado (404 para público) e isolamento entre tenants

## Critérios de Aceite
- Artigos de um tenant nunca aparecem em outro; rascunhos nunca saem pela rota pública
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução (decisões, trade-offs, bloqueios)._

## Progresso
- Tarefa criada a partir do plano; aguardando início.

## Resultado Final
_Preenchido ao concluir._
