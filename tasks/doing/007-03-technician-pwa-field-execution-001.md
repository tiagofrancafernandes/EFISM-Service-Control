# Tarefa: PWA do Técnico: Execução de OS

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Módulo 4
**Status:** ⏳ Na fila (tarefa criada a partir do plano; iniciar na ordem de execução)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `007` | **Sequência:** `03` | **Versão:** `001`
**Depende de:** 006-02, 007-01

---

## Contexto
Tela otimizada para celular, com assinatura em canvas touch. Já existem `apps/mobile` e login mobile (`/api/mobile/login`) em andamento e não commitados.

## Decisão pendente
Definir se a execução de OS vive em `apps/mobile` (já com auth mobile) ou como rota PWA em `apps/web`. Registrar a escolha e remover o app não utilizado do escopo.

## Escopo de Trabalho
- [ ] Lista "Minhas OS" e detalhe da OS
- [ ] Checklist, relato, captura de fotos (câmera) antes/depois
- [ ] Componente de assinatura em canvas (touch/mouse) com limpar/refazer, exportando PNG
- [ ] Concluir e baixar/compartilhar PDF
- [ ] Manifest + service worker básicos (instalável; modo offline completo fica na V1.2)
- [ ] Testes Vitest do componente de assinatura e do fluxo de conclusão

## Critérios de Aceite
- Fluxo completo utilizável em viewport de 360px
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
