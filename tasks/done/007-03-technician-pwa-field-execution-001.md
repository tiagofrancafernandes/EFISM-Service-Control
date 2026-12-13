# Tarefa: PWA do Técnico: Execução de OS

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** ✅ Concluído
**Iniciado em:** 2026-12-12 21:00
**Concluído em:** 2026-12-12 21:30
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `03` | **Versão:** `001`
**Depende de:** 006-02, 007-01

---

## Contexto
Tela otimizada para celular, com assinatura em canvas touch. Já existem `apps/mobile` e login mobile (`/api/mobile/login`) em andamento e não commitados.

## Decisão
Definida: a execução de OS vive como PWA em `apps/web` (`pages/technician/*`), reaproveitando shell, auth e HTTP client da 007-01. Ver Notas Técnicas.

## Escopo de Trabalho
- [x] Lista "Minhas OS" e detalhe da OS
- [x] Checklist, relato, captura de fotos (câmera) antes/depois
- [x] Componente de assinatura em canvas (touch/mouse) com limpar/refazer, exportando PNG
- [x] Concluir e baixar/compartilhar PDF
- [x] Manifest + service worker básicos (instalável; modo offline completo fica na V1.2)
- [x] Testes Vitest do componente de assinatura e do fluxo de conclusão

## Critérios de Aceite
- Fluxo completo utilizável em viewport de 360px
- [x] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md` (strict_types, sem `else`, `static::`, services `final` com guard `class_exists`)
- [x] Testes Happy Path e Sad Path (401/403/422/404) cobrindo toda regra de negócio e endpoint
- [x] `pnpm test:php`, `pnpm test`, `pnpm lint:php`, `pnpm format` e `pnpm build` passando
- [x] Arquivos `*-demo.http` criados/atualizados em `backend/dev-contents/demo-requests/` para toda rota criada/alterada (n/a: nenhuma rota criada; os `*-demo.http` de 006-01/006-02 já cobrem os endpoints consumidos)
- [x] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
- **Onde vive:** `apps/web` (`/technician` e `/technician/orders/[id]`, layout `technician` da 007-01). `apps/mobile` não foi usado nem alterado: o login mobile (`/api/mobile/login`, `X-Tenant-ID`) não é necessário porque o `useHttpClient` do web já autentica o técnico em `/api/tenant/auth/login`. Remover/arquivar `apps/mobile` fica como decisão do dono do produto (não removido aqui por haver trabalho dele nesse app).
- **API consumida (006-01/006-02, sem alterações):** `GET service-orders?status=pending,scheduled,in_progress` (o servidor já limita ao técnico), `GET service-orders/{id}`, `POST start`, `PUT draft`, `GET/POST/DELETE photos` (multipart `kind` + `file`), `GET attachments/{id}/url`, `PUT signature` (PNG data URI), `POST complete`, `GET pdf`.
- **PDF binário:** o `createHttpClient` convertia toda resposta em texto. Foi adicionado `responseType: 'blob'` (packages/ui) para não corromper o PDF; erros continuam sendo JSON. Download por link temporário (`URL.createObjectURL`) e, se `navigator.canShare` aceitar arquivos, botão Compartilhar (fallback para download).
- **Rascunho/autosave:** `useDraftAutosave` envia `PUT draft` após 1,5 s de pausa (ou no blur/ao ocultar a aba/ao sair da tela), espelha cada alteração em `localStorage` (`field-draft:{id}`) e, offline, mantém pendente e reenvia no evento `online`. Última edição vence; edição feita durante um envio não se perde. Ao reabrir a OS, o rascunho local não enviado prevalece sobre a cópia do servidor e é reenviado.
- **Fotos:** envio sequencial (redes ruins); falha de um arquivo não bloqueia os demais, o arquivo falho fica na tela com Tentar novamente/Descartar. Validação no cliente espelha a API (JPEG/PNG/WebP, 10 MB, 10 por tipo). Câmera via `<input capture="environment">` e galeria separada.
- **Assinatura:** `SignaturePad` guarda traços e redesenha (pointer events, `touch-action: none`, DPR limitado a 2, PNG com fundo branco); Desfazer/Refazer/Limpar. Concluir salva a assinatura (`PUT signature`, nome do assinante obrigatório) e então chama `complete`.
- **Conclusão:** pré-validação local com as mesmas regras da API (relato, itens obrigatórios, assinatura, nome) exibindo todas as lacunas; erros 422 por campo (`technical_report`, `checklist*`, `signature`), 409 (recarrega a OS mantendo o texto digitado), 403 `SUBSCRIPTION_READ_ONLY` (mensagem + estado global de somente leitura, formulário preservado), 404/403/401 mapeados por `mapApiError` (401 segue o interceptor global).
- **PWA:** sem dependências novas (não foi usado `@vite-pwa/nuxt`). `public/manifest.webmanifest`, ícones PNG 192/512/maskable/apple-touch, `public/sw.js` (shell em network-first com fallback ao `/` em cache, assets `/_nuxt/` e `/icons/` cache-first, nunca intercepta `/api`, outra origem ou não-GET) e `plugins/pwa.client.ts` (registro só em produção). Como o app é SPA (`ssr: false`), o mesmo shell atende todas as rotas.
- **Offline:** conforme a tarefa, modo offline completo fica para a V1.2. Entregue o essencial: shell disponível, banner offline, rascunho local com reenvio. Fotos sem rede ficam na lista como falhas reenviáveis (a fila persistente em IndexedDB não foi feita).
- **Layout:** `technician.vue` ganhou o banner offline e safe-area no rodapé fixo.

## Progresso
- Decisão registrada, API conferida no código e nos relatórios 006-01/006-02.
- Entregue: cliente HTTP com blob, PWA (manifest, ícones, SW, plugin), composables e utilitários, componentes, páginas, i18n pt-BR/en e testes.
- Validação: `pnpm --filter @saas/web test` (449 passando), `pnpm --filter @saas/ui test` (102), `nuxt build` do web ok, prettier aplicado.

## Resultado Final
PWA do técnico entregue em `apps/web`: lista "Minhas OS" (em andamento/hoje/próximas), detalhe da OS, iniciar atendimento, checklist, relato com autosave e cópia local, fotos antes/depois (câmera/arquivo, falha parcial tratada), assinatura em canvas (PNG), conclusão com tratamento de 401/403/404/409/422 e somente leitura, e PDF para baixar/compartilhar. Instalável (manifest + service worker do shell), mobile-first (360px), i18n pt-BR/en, com testes Vitest de composables, componentes, páginas, service worker e manifest (happy e sad paths).
