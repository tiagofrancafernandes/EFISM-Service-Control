# Tarefa: Exportação de Relatórios (CSV/Excel)

**Plano Relacionado:** [001-01-efism-service-control-mvp-001](001-01-efism-service-control-mvp-001.md) — Roadmap V1.1
**Status:** ⏳ Na fila (iniciar após a 010-01)
**Iniciado em:** —
**Responsável:** Tiago França
**Prioridade:** `012` | **Sequência:** `04` | **Versão:** `001`
**Depende de:** 010-01

---

## Contexto
Gestores precisam extrair chamados, OS e indicadores de SLA para planilhas. Exportações grandes não podem travar a requisição.

## Escopo de Trabalho
- [ ] Endpoints de exportação (`/api/tenant/reports/{tickets|service-orders|sla}/export`) com os mesmos filtros das listagens, formato `csv` e `xlsx`
- [ ] Geração em streaming/fila para volumes grandes, arquivo no disk de anexos do tenant com link de download temporário
- [ ] Respeitar escopo: agente só exporta o que seu departamento enxerga; cliente e técnico sem acesso (permissão `reports.export`)
- [ ] Neutralizar injeção de fórmulas em CSV (células iniciadas por `= + - @`) e cuidar de BOM/UTF-8 e separador pt-BR
- [ ] Dependência para XLSX: escolher a mais enxuta e bem mantida (consultar a doc atual antes de instalar); CSV sem dependência nova
- [ ] UI em `apps/web`: tela de relatórios com filtros e botão de exportar, estado de geração e download
- [ ] Testes: conteúdo e colunas, filtros, escopo por papel, injeção de fórmula, 401/403/422, isolamento entre tenants

## Critérios de Aceite
- [ ] Código segue `UNIVERSAL-CODE-STYLE-RULES.md` e `AGENTS.md`
- [ ] Testes Happy Path e Sad Path cobrindo toda regra e endpoint
- [ ] `pnpm test:php`, `pnpm test`, `pnpm lint:php` e `pnpm build` passando
- [ ] `*-demo.http` criado para toda rota nova
- [ ] Commit(s) atômicos em Conventional Commits

## Notas Técnicas
_Preencher durante a execução._

## Progresso
- Tarefa criada a partir do Roadmap V1.1; aguardando início.

## Resultado Final
_Preenchido ao concluir._
