# Calendário Global Lateral

## Contexto

O SindG não possui hoje nenhum recurso de agenda ou calendário para os usuários operacionais. Feriados existem na tabela `holidays` e são usados pelo `CalendarService` para cálculo de vencimentos, mas não são visíveis diretamente na interface durante o trabalho diário. Operadores precisam alternar para a aba Feriados em Cadastros Base para consultá-los.

## Problema Atual

- Sem visibilidade rápida de feriados durante a operação (geração de boletos, consulta de prazos)
- Sem espaço para notas de dia do usuário (lembretes operacionais atrelados a datas)
- Sem registro de eventos internos da equipe do sindicato

## Proposta de Evolução

Painel lateral retrátil (offcanvas direito) acessível de qualquer página do sistema via ícone no header. O painel contém:

1. **Mini calendário mensal** — navegável, com marcadores visuais nos dias que possuem feriados, notas ou eventos
2. **Filtros de visualização** — controla o que é sobreposto no calendário: Nacionais | Municipais (seletor de cidade) | Pessoais | Equipe
3. **Painel de dia** — ao clicar em uma data, exibe abaixo do calendário:
   - Lista de feriados e eventos do dia
   - Textarea de nota pessoal do usuário (autosave com debounce)
   - Botão para adicionar evento

## Decisões Técnicas

| Decisão | Escolha | Motivo |
|---|---|---|
| Render do calendário | **Pikaday** (~5KB, sem deps) | Leve, inline (`bound: false`), callbacks `onDraw` e `onSelect`, sem overhead |
| Container UI | **Bootstrap 5 offcanvas** direito | Já disponível via Tabler beta20, nenhuma dependência nova |
| Notas | Uma por usuário por data, UPSERT | Simplicidade — não há histórico de versões de nota |
| Eventos | Flag `visibility: personal \| team` | Pessoal ou visível para toda a equipe do tenant |
| Feriados no calendário | Endpoint dedicado por mês | CalendarService precisará de `getHolidaysForRange()` público |
| Assets da lib | Vendor local (`public/assets/vendor/pikaday/`) | Sem CDN externo, consistente com o padrão do projeto |

## Modelo de Dados

### `user_calendar_notes`
```sql
id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY
user_id     INT UNSIGNED NOT NULL  -- FK users(id)
note_date   DATE NOT NULL
content     TEXT NOT NULL
updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP

UNIQUE KEY uq_user_note_date (user_id, note_date)
```

### `user_calendar_events`
```sql
id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY
user_id      INT UNSIGNED NOT NULL   -- FK users(id), criador
tenant_id    INT UNSIGNED NOT NULL   -- FK tenants(id), para eventos de equipe
event_date   DATE NOT NULL
title        VARCHAR(200) NOT NULL
description  TEXT NULL
visibility   ENUM('personal', 'team') NOT NULL DEFAULT 'personal'
created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP

KEY idx_user_event_date (user_id, event_date)
KEY idx_tenant_event_date_vis (tenant_id, event_date, visibility)
```

## Endpoints Novos

| Método | Rota | Descrição |
|---|---|---|
| GET | `/api/calendar/?year=X&month=X&city_id=X` | Feriados + notas + eventos do mês (pessoais e equipe) |
| POST | `/api/calendar/notes/` | Upsert nota do dia `{ note_date, content }` |
| POST | `/api/calendar/events/` | Criar evento `{ event_date, title, description, visibility }` |
| PUT | `/api/calendar/events/?id=X` | Editar evento |
| DELETE | `/api/calendar/events/?id=X` | Excluir evento |

O endpoint GET retorna um objeto único com keys `holidays`, `notes`, `events` para o mês, minimizando round-trips ao mudar de mês.

## Arquivos a Criar / Alterar

| Arquivo | Operação |
|---|---|
| `views/layouts/main.php` | Offcanvas HTML + botão toggle no header |
| `public/assets/vendor/pikaday/pikaday.js` | Novo (Pikaday v1.x) |
| `public/assets/vendor/pikaday/pikaday.css` | Novo |
| `public/assets/js/sidebar-calendar.js` | Novo — IIFE, init Pikaday inline, filtros, fetch, `onDraw` markers |
| `public/assets/css/style.css` | Estilos do offcanvas, marcadores de dia, painel de notas |
| `app/Controllers/CalendarController.php` | Novo — GET mensal, POST notes, CRUD events |
| `app/Services/CalendarService.php` | Adicionar `getHolidaysForRange(from, to, cityId, tenantId): array` |
| `app/Database/Migrations/0XX_calendar_notes_events.sql` | Nova migration (2 tabelas) |

## Fases de Entrega

### Fase 1 — Estrutura e Feriados (MVP visual)
- Offcanvas direito com toggle no header
- Pikaday inline com navegação mês/ano
- Feriados nacionais + municipais (por cidade) marcados nos dias via `onDraw`
- Filtros: Nacional | Municipal (seletor de cidade)
- Sem notas nem eventos ainda
- Requer: `CalendarController::monthData()` + `CalendarService::getHolidaysForRange()`

### Fase 2 — Notas por Dia
- Migration `user_calendar_notes`
- Painel de nota abaixo do calendário ao clicar num dia
- Textarea com autosave debounced (800ms)
- Dias com nota recebem marcador visual distinto
- Filtro: Notas Pessoais

### Fase 3 — Eventos
- Migration `user_calendar_events`
- Modal leve: título, data, descrição opcional, visibilidade (Pessoal / Equipe)
- Eventos de equipe visíveis para todos os usuários do tenant
- Marcadores distintos por tipo (feriado / nota / evento pessoal / evento equipe)
- Filtros: Pessoais | Equipe
- CRUD completo

## Fora do Escopo (v1)
- Notificações push de eventos
- Eventos recorrentes
- Eventos com hora (só data por enquanto)
- Arrastar e soltar para rescheduling

## Critério de Aceite

- Offcanvas abre/fecha de qualquer página sem afetar o layout do conteúdo
- Feriados corretos aparecem nos dias do mês (nacional + municipal filtrado por cidade)
- Nota salva silenciosamente ao parar de digitar; reaparece ao voltar para o mesmo dia
- Evento de equipe criado por um usuário é visível para outro do mesmo tenant
- Evento pessoal não aparece para outros usuários
- Marcadores distintos permitem identificar o tipo de registro sem clicar no dia
