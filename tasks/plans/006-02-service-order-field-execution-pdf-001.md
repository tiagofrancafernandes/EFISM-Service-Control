# Tarefa: Execução de OS em Campo e PDF

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** 🔵 Planning
**Prioridade:** `006` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 006-01, 003-02

---

## Contexto
O técnico executa a OS pelo celular: início, checklist, relato, fotos antes/depois, assinatura do cliente e encerramento com PDF.

## Escopo de Trabalho
- [ ] Endpoints: iniciar, salvar rascunho (relato/checklist), anexar fotos (tipo `before`/`after`), coletar assinatura (PNG base64 → storage), concluir
- [ ] Validação do checklist (JSON schema simples) e obrigatoriedade de assinatura para concluir
- [ ] Instalar `barryvdh/laravel-dompdf` e `ServiceOrderPdfService` (cliente, serviço, checklist, fotos, assinatura, protocolo)
- [ ] PDF armazenado no disk do tenant; endpoint de download autorizado
- [ ] Timeline do chamado registra início e conclusão
- [ ] Testes: concluir sem assinatura (422), OS já concluída (409), PDF gerado e vinculado, acesso de outro técnico (403)

## Critérios de Aceite
- PDF contém todos os campos exigidos no plano mestre e é reproduzível a partir dos dados
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [ ] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [ ] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [ ] Commit(s) atômicos em Conventional Commits
