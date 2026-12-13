# 📋 Plano Mestre: EFISM Service Control — V1.0 (MVP) & Roadmap

**Status:** 🟡 Em Andamento (épico — tarefas listadas abaixo)
**Prioridade:** `001`
**Sequência:** `01`
**Versão:** `001`
**Objetivo:** Estruturar e implementar o núcleo operacional (MVP V1.0) do **EFISM Service Control**, um SaaS multi-tenant de suporte, atendimento, Ordens de Serviço (OS), SLA, tickets e ITSM, unificando os pilares **Enterprise, Field & IT** em um núcleo único de registro.

---

## 🧾 Tarefas derivadas (acompanhamento)

Cada item é um arquivo de tarefa em `tasks/doing/` (ou `done/` quando concluído); marque o checkbox ao concluir.

- [x] 002-01 tenancy-foundation-schema-isolation (`done/`)
- [x] 002-02 rbac-roles-permissions-policies (`done/`)
- [x] 003-01 customers-departments-crud (`done/`)
- [x] 003-02 categories-tags-attachments
- [x] 004-01 tickets-core-protocol
- [x] 004-02 ticket-timeline-service-records
- [x] 005-01 sla-engine-policies
- [x] 006-01 service-orders-ticket-conversion
- [x] 006-02 service-order-field-execution-pdf
- [x] 007-01 web-auth-role-based-shell
- [x] 007-02 web-agent-ticket-screens
- [x] 007-03 technician-pwa-field-execution
- [x] 007-04 web-tests-pages-middleware
- [x] 008-01 client-portal
- [x] 009-01 faq-knowledge-base-consolidation
- [ ] 010-01 mvp-end-to-end-validation
- [x] 011-01 site-homepage-institucional (`apps/site`, independente do back-end)

---

## 🎯 Contexto e Visão de Produto

O **EFISM Service Control** resolve o ciclo de vida ponta a ponta do atendimento:
1. O cliente/solicitante consulta o **FAQ** e, se não resolver, abre um **Chamado (Ticket)** no Portal.
2. O chamado entra na fila do setor/departamento com o **Motor de SLA** rodando.
3. Um agente/atendente interage na **Linha do Tempo Unificada**, aplica **Tags/Categorias** e, quando necessário atendimento presencial, converte o chamado em uma **Ordem de Serviço (OS)**.
4. O técnico de campo executa a **OS** via navegador/PWA no celular (relato técnico, checklist, fotos, assinatura digital em canvas touch) e encerra o serviço gerando **PDF**.
5. Tanto a OS quanto o chamado original são finalizados e registrados de forma imutável na auditoria.

---

## 🏛️ Diretrizes Arquiteturais Obrigatórias

Todas as entregas deste plano devem seguir estritamente `AGENTS.md` e `UNIVERSAL-CODE-STYLE-RULES.md`:
- **Back-end (`apps/api` - PHP 8.3+ / Laravel 13):**
  - `declare(strict_types=1);` obrigatório no topo de todo arquivo PHP.
  - Domain Services como `final class` com métodos estáticos e guard `if (!class_exists(...))`.
  - **Proibido `else`** (usar early returns / guard clauses) e máximo 1 nível de aninhamento de `if`.
  - Usar `static::` em vez de `self::`.
  - **Proibido `ENUM` nativo do PostgreSQL**: usar `VARCHAR(50)` indexado + PHP 8.1+ Backed Enums no `$casts` do Eloquent.
  - Multi-tenancy com `stancl/tenancy` (`PostgreSQLSchemaManager`) e controle de acesso via `spatie/laravel-permission`.
  - Para toda rota criada/alterada, gerar arquivo `.http` em `backend/dev-contents/demo-requests/` com sufixo `-demo.http`.
- **Front-end (`apps/web` & `apps/site` - Nuxt v4 / Vue 3 / Tailwind CSS):**
  - Exclusivamente `iconify-icon` (ex: `tabler:`, `fa7-solid:`, `mdi:`) estilizado com classes Tailwind.
  - Indentação de 4 espaços (Prettier).
  - Uso de `useSubscription()` de `@saas/ui` para respeitar estados read-only (403) e avisos de carência.
- **Testes Automatizados (Obrigatório):**
  - Cobertura de **Happy Path** e **Sad Path** para todas as regras de negócio, políticas de acesso e endpoints.

---

## 📦 Escopo da Versão 1.0 (MVP) — O Núcleo Operacional

### Módulo 1: Autenticação, Multi-Tenancy & RBAC Básico
- [x] Configurar/validar perfis essenciais via `spatie/laravel-permission`:
  - `admin` (Administrador: configura filas, SLAs, usuários e visualiza tudo)
  - `agent` (Atendente: gerencia chamados, responde timeline, converte em OS)
  - `technician` (Técnico de Campo: visualiza e executa OS atribuídas)
  - `client` (Solicitante/Cliente: acessa apenas o Portal com seus próprios chamados/OS)
- [ ] CRUD de **Empresas/Clientes** (`customers`) e **Departamentos/Filas** (`departments`, ex: TI, Manutenção, Financeiro).
- [ ] Autenticação `apps/web` <-> `apps/api` via Laravel Sanctum.

### Módulo 2: Núcleo de Chamados (Tickets), Linha do Tempo & Tags
- [ ] **Migrations & Models:**
  - `tickets`: `id`, `code` (ex: `TKT-0001`), `title`, `description`, `status` (`VARCHAR(50)` -> `TicketStatus` Enum: `open`, `in_progress`, `waiting_client`, `waiting_part`, `resolved`, `closed`), `priority` (`TicketPriority` Enum: `low`, `medium`, `high`, `critical`), `department_id`, `category_id`, `customer_id`, `requester_id`, `assignee_id`, `sla_first_response_due_at`, `sla_resolution_due_at`, `sla_paused_at`, `first_responded_at`, `resolved_at`, `closed_at`.
  - `ticket_timelines`: registro cronológico imutável (`type`: `public_reply`, `internal_note`, `status_change`, `assignment`, `attachment`, `os_converted`), `content`, `metadata` (JSONB), `author_id`, `created_at`.
  - `categories` (Categoria > Subcategoria > Item via `parent_id`).
  - `tags` e `taggables` (etiquetas livres: `#urgente`, `#recorrente`, `#garantia`).
  - `attachments`: polimórfico para prints, áudios, PDFs e fotos de OS.
- [ ] **Regras de Negócio & Endpoints:**
  - Abertura de ticket com atribuição automática à fila/departamento.
  - Adição de mensagens públicas (visíveis ao solicitante) e notas internas (apenas equipe).
  - Logs automáticos na timeline a cada mudança de status, responsável ou conversão em OS.
  - Filtros rápidos por status, fila, prioridade, responsável e tags.

### Módulo 3: Motor de SLA Inteligente & Customizável por Tenant (Essencial V1.0)
- [ ] **Regras de SLA Customizadas por Tenant (`sla_policies`):**
  - Cada tenant pode criar, editar e gerenciar suas próprias regras de SLA (nome, critério objetivo, tempo de 1ª resposta em minutos/horas úteis, meta de entrega/solução, prioridade associada).
  - Suporte a **regra padrão (`is_default`)**: o tenant define qual regra/tipo de SLA será aplicada automaticamente quando nenhum SLA específico for selecionado na abertura do chamado.
  - **Modelos Pré-definidos (Templates de SLA):** Na criação/configuração, o tenant pode escolher a partir de uma lista de modelos prontos para importar ou adaptar, incluindo o modelo padrão abaixo:

| Prioridade | Critério Objetivo | 1ª Resposta | Meta de Entrega / Solução |
| :--- | :--- | :--- | :--- |
| **Urgente** | Sistema fora do ar ou falha grave na operação principal sem alternativa de contorno (ex.: erro impeditivo no fluxo central ou risco de perda de dados). | Até 2 horas úteis | 4 a 8 horas úteis (atuação contínua até mitigação/restabelecimento) |
| **Médio** | Funcionalidade relevante com falha, mas existe alternativa operacional temporária para a equipe continuar trabalhando. | Até 4 horas úteis | Até D+1 (1 dia útil) |
| **Normal** | Ajustes cosméticos, pequenas melhorias (franquia), dúvidas de uso ou falhas visuais sem impacto na operação. | Até 8 horas úteis | Até D+2 (2 dias úteis) |

- [ ] **Enquadramento, Cálculo & Pausa Automática:**
  - Ao abrir o ticket, enquadrar na regra de SLA selecionada (ou na regra `is_default` do tenant) e calcular `sla_first_response_due_at` e `sla_resolution_due_at`.
  - Ao mudar status para `waiting_client` ou `waiting_part`, registrar `sla_paused_at` e pausar o relógio.
  - Ao retomar atendimento, somar o tempo pausado aos prazos de SLA.
- [ ] **Indicador Visual:** Badge colorido no front-end mostrando tempo restante, alerta de proximidade ou SLA estourado.

### Módulo 4: Gestão de Ordens de Serviço (OS) & Field Service Básico
- [ ] **Migrations & Models:**
  - `service_orders`: `id`, `code` (ex: `OS-0001`), `ticket_id` (FK), `customer_id`, `technician_id`, `status` (`ServiceOrderStatus` Enum: `pending`, `scheduled`, `in_progress`, `completed`, `cancelled`), `address`, `technical_report`, `checklist` (JSONB), `client_signature_path`, `started_at`, `completed_at`.
- [ ] **Conversão Direta (Ticket -> OS):**
  - Ação com 1 clique dentro do chamado para gerar OS herdando cliente, endereço, descrição e histórico.
  - Registro automático na timeline do ticket.
- [ ] **Execução em Campo (Web Responsiva / PWA):**
  - Tela otimizada para celular: técnico visualiza OS, preenche relato técnico, marca checklist, anexa fotos (antes/depois) e coleta assinatura digital em canvas touch.
- [ ] **Geração de PDF da OS:**
  - Pacote `barryvdh/laravel-dompdf` gerando comprovante com dados do cliente, serviço executado, checklist e assinatura digital.

### Módulo 5: Portal do Cliente / Usuário (Autoatendimento)
- [ ] Área isolada por layout e middleware no `apps/web` para o perfil `client`.
- [ ] Visualização exclusiva dos próprios chamados e OS.
- [ ] Barra de progresso simples por etapa (Recebido → Em Análise → Técnico em Deslocamento → Concluído).
- [ ] Abertura de novas solicitações e resposta direta na linha do tempo pública.

### Módulo 6: FAQ Estático (Base de Conhecimento V1)
- [ ] **Tabela `faq_articles`:** `id`, `title`, `slug`, `content`, `category_id`, `is_published`, `author_id`.
- [ ] CRUD administrativo de artigos organizados por categoria.
- [ ] Campo de busca simples acessível tanto no Portal do Cliente quanto para agentes/técnicos.

---

## 🗺️ Roadmap Pós-MVP (Backlog Estruturado)

| Versão | Módulo | Funcionalidades Postergadas |
| :--- | :--- | :--- |
| **V1.1** | Produtividade & Alertas | Notificações por e-mail/WhatsApp (webhooks), mesclagem de chamados duplicados, pesquisa de satisfação (CSAT) pós-atendimento e exportação de relatórios em CSV/Excel. |
| **V1.2** | Field Avançado | Mapa e roteirização de técnicos, check-in/check-out com validação de GPS, controle de estoque de peças utilizadas na OS e modo offline completo no celular. |
| **V1.3** | ITSM & Ativos | Cadastro de Ativos/Equipamentos (CMDB) com histórico de manutenção por número de série, gestão de contratos e faturamento de horas/peças. |
| **V2.0** | Automação & IA | Sugestão automática de artigos do FAQ enquanto o cliente digita o chamado, calendário de dias úteis/feriados no cálculo do SLA e regras de escalonamento automático. |

---

## ✅ Critérios de Aceite & Definition of Done (MVP V1.0)

O MVP V1.0 será considerado pronto quando o fluxo completo abaixo funcionar ponta a ponta sem sair do sistema:
1. Um usuário entra no Portal, consulta o FAQ e, se não resolver, abre um chamado.
2. O chamado cai na fila do setor com o cronômetro de SLA rodando.
3. Um agente responde na linha do tempo, adiciona uma tag e converte o chamado em uma Ordem de Serviço.
4. O técnico abre a OS no navegador do celular, preenche o checklist, anexa foto do serviço feito, colhe a assinatura do cliente e encerra (gerando PDF).
5. Tanto a OS quanto o chamado original são finalizados e registrados no histórico.
6. **Validação Técnica Obrigatória:**
   - `pnpm test:php` — 100% dos testes (Happy Path & Sad Path) passando.
   - `pnpm test` — 100% da suíte do monorepo passando.
   - `pnpm lint:php` (Laravel Pint) sem erros.
   - `pnpm format` (Prettier) e `pnpm build` sem erros.
   - Arquivos `.http` de demonstração atualizados em `backend/dev-contents/demo-requests/`.
