# Tarefa: Execução de OS em Campo e PDF

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12
**Responsável:** Tiago França
**Prioridade:** `006` | **Sequência:** `02` | **Versão:** `001`
**Depende de:** 006-01, 003-02

---

## Contexto
O técnico executa a OS pelo celular: início, checklist, relato, fotos antes/depois, assinatura do cliente e encerramento com PDF.

## Escopo de Trabalho
- [x] Endpoints: iniciar, salvar rascunho (relato/checklist), anexar fotos (tipo `before`/`after`), coletar assinatura (PNG base64 → storage), concluir
- [x] Validação do checklist (JSON schema simples) e obrigatoriedade de assinatura para concluir
- [x] Instalar `barryvdh/laravel-dompdf` e `ServiceOrderPdfService` (cliente, serviço, checklist, fotos, assinatura, protocolo)
- [x] PDF armazenado no disk do tenant; endpoint de download autorizado
- [x] Timeline do chamado registra início e conclusão
- [x] Testes: concluir sem assinatura (422), OS já concluída (409), PDF gerado e vinculado, acesso de outro técnico (403)

## Critérios de Aceite
- [x] PDF contém todos os campos exigidos no plano mestre e é reproduzível a partir dos dados
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando (somente `test:php` e `lint:php` executados: entrega só de API)
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Dependência:** `barryvdh/laravel-dompdf` ^3.1 (dompdf 3.1.6; doc consultada via Context7). `isRemoteEnabled` desligado; todas as imagens entram como data URI.
- **Migration tenant `000410`:** `attachments.kind` (VARCHAR(30) nullable, indexado; `before`/`after` via enum `ServiceOrderPhotoKind`) e em `service_orders`: `client_signer_name`, `client_signed_at`, `report_pdf_path`, `report_pdf_generated_at`. Tenants existentes precisam de `tenants:migrate`.
- **Fotos:** reaproveitam `AttachmentService::store()` (novo parâmetro `kind`) e a tabela polimórfica; JPEG/PNG/WebP, máx. 10 por tipo (`config/attachments.php > service_order`). Só o técnico atribuído (`execute`) envia/remove, apenas com a OS `in_progress`. Listagem (`GET .../photos`) segue `AttachmentPolicy::viewAny`; download individual pelos endpoints genéricos de `attachments`.
- **Assinatura:** PNG em base64 (puro ou `data:image/png;base64,`), validado (assinatura mágica do PNG, `getimagesizefromstring`, até 512 KB e 4000 px) e gravada em `tenants/{id}/attachments/service-orders/{OS}/signature-{uuid}.png`; reenviar substitui e apaga o arquivo anterior.
- **Checklist (schema simples):** lista (máx. 50) de `{id?, label, checked, required?, note?}`; chaves desconhecidas são rejeitadas e o servidor normaliza o JSON gravado. Rascunho (`PUT .../draft`) altera só as chaves enviadas (`null` limpa).
- **Concluir:** exige relato técnico, assinatura e todos os itens `required` marcados (422 com as chaves `technical_report`, `signature`, `checklist` juntas); `technical_report`/`checklist` enviados no próprio `complete` são salvos antes (mesma transação, nada persiste se falhar). OS `completed` responde **409** em start/draft/foto/assinatura/complete; demais status inválidos seguem 422 (`status`). O PDF é gerado dentro da transação; se algo falhar depois, o arquivo é removido e a OS continua `in_progress`.
- **PDF:** view `resources/views/pdf/service-order.blade.php` (protocolo, OS, chamado, cliente, endereço, serviço, técnico, datas, checklist, relato, fotos antes/depois reduzidas para JPEG ≤1000 px via GD, assinatura e quem assinou); textos em `lang/{en,pt_BR}/service_order_pdf.php` (idioma da aplicação); datas em UTC. Guardado em `tenants/{id}/attachments/service-orders/{OS}/{OS}.pdf` no disk de anexos (S3/MinIO em produção); se o arquivo sumir do storage o download o regenera a partir dos dados.
- **Download:** `GET service-orders/{id}/pdf` autorizado por `view` (técnico dono, admin/agente do escopo, cliente solicitante); 404 enquanto a OS não foi concluída.
- **Timeline:** novo tipo interno `os_started` (início da visita) ao lado do `os_completed`.
- **Fora do escopo:** telas do PWA (007-03). Uploads genéricos em `attachments` para `service_order` continuam permitidos pela policy existente, mas não entram no PDF (só anexos com `kind`).

## Progresso
- Dompdf, migration, enum, serviços de execução e PDF, requests, controller, rotas, recursos, textos e demos implementados.
- `ServiceOrderFieldExecutionTest` (108 testes) e ajustes em `ServiceOrderTest`/`TicketTimelineTest`.

## Resultado Final
Execução em campo da OS entregue no back-end: início, rascunho (relato/checklist), fotos antes/depois, assinatura do cliente e conclusão com regras de obrigatoriedade, PDF gerado, armazenado no tenant e baixável por endpoint autorizado, com `os_started`/`os_completed` na timeline do chamado.

Validação: `pnpm test:php` completo = 1081 testes, 3920 asserções; 1 falha minha (`TicketTimelineTest::testStaffSeesEveryEntryTypeHappyPath`, lista de tipos sem `os_started`) corrigida e `TicketTimelineTest` reexecutado (77 OK); `ServiceOrderFieldExecutionTest` 108 OK; os 2 erros restantes são `DatabaseSeederTest` (`demo.localhost` ocupado pelo `DemoTenantSeeder` não commitado do usuário). Pint passa. `pnpm test`, `pnpm format` e `pnpm build` não executados (somente API).
