# 2026-05-14 - Sidebar accordion e view Institucional

## Objetivo

Refatorar a sidebar do tenant panel de lista plana (seções estáticas com `nav-section-title`) para
grupos colapsáveis accordion nativos do Tabler + Bootstrap 5, e unificar "Perfil do Sindicato"
e "Equipe do Sindicato" em uma única rota `/app/institucional/` com sistema de abas.

## Arquivos alterados

- `views/layouts/main.php` — seção `$showTenantMenu` substituída por grupos accordion; em 2026-05-15, o menu SHZ também foi alinhado ao mesmo padrão visual
- `public/index.php` — nova rota `GET /app/institucional`
- `app/Controllers/TenantModuleController.php` — novo método `institucional()`

## Arquivos criados

- `views/pages/institucional/index.php` — view unificada com abas (Perfil + Equipe)
- `docs/features/2026-05-14_sidebar-accordion-institucional.md` — este documento

## Nova estrutura da sidebar (tenant panel)

| Grupo | Ícone | Itens |
|-------|-------|-------|
| Dashboard | `home` | Link direto `/app/dashboard/` |
| Operacional | `briefcase` | Contribuintes, REPIS, CCT e Tabelas de Valores |
| Financeiro | `currency-dollar` | Boletos, Arrecadação, Relatórios |
| Ferramentas | `tool` | Escritórios, Mala Direta, Cadastros Base, Importação CSV, Calculadora Sindical |
| Configurações | `settings` | Institucional, Contas Bancárias, Logs e Auditoria |

IDs de collapse: `#sidebar-operacional`, `#sidebar-financeiro`, `#sidebar-ferramentas`, `#sidebar-configuracoes`.

## Nova estrutura da sidebar (SHZ Master)

| Grupo | Ícone | Itens |
|-------|-------|-------|
| Visão Master | `home` | Link direto `/admin/shz/` |
| Gestão SHZ | `briefcase` | Sindicatos, Usuários SHZ |
| Plataforma | `settings` | Integrações Bancárias, Servidor, Licenças e Trials |

IDs de collapse: `#sidebar-shz-gestao`, `#sidebar-shz-plataforma`.

## Rotas

| Método | URL | Handler |
|--------|-----|---------|
| `GET` | `/app/institucional` | `TenantModuleController::institucional()` |
| `GET` | `/app/settings` | mantido — backward compat |
| `GET` | `/app/users` | mantido — backward compat |

## Decisões técnicas

### Gate de rota por permissão inclusiva (RBAC)
O método `institucional()` exige `USERS_VIEW` (permissão que Admin Sindicato e Operador Sindicato
possuem). Dentro da view, cada aba verifica sua própria permissão:

- Aba "Perfil do Sindicato" → visível se `TENANT_SETTINGS_VIEW` (Admin, não Operador)
- Aba "Equipe do Sindicato" → visível se `USERS_VIEW` (Admin e Operador)

Operador Sindicato acessa `/app/institucional/` e vê apenas a aba Equipe, preservando o acesso
que tinha via `/app/users/`.

### CCT movido de Financeiro → Operacional
O doc `2026-05-05_help-cct-sidebar-auditoria-ui.md` registrava CCT no grupo Financeiro. Esta
entrega move CCT para Operacional, alinhando com a natureza operacional das tabelas de valores.

### Sidebar visível para Configurações com lógica OR
O grupo Configurações só aparece se o usuário tiver pelo menos uma das permissões:
`TENANT_SETTINGS_VIEW || USERS_VIEW || TENANT_CONFIGURACOES_API_BANKING || TENANT_FEATURE_AUDIT`

### Lazy loading da aba Equipe
O JS de usuários só dispara `fetch` quando a aba Equipe é ativada (evento `shown.bs.tab`).
Se a aba Equipe for a primeira ativa (usuário sem `TENANT_SETTINGS_VIEW`), o fetch ocorre
no carregamento da página.

### Modais fora do card
Os modais de criação/edição de usuário estão fora do `<div class="card">` para evitar
conflito de `z-index`/`overflow: hidden` do componente card do Tabler.

## Pendências

- `/app/settings` e `/app/users` podem receber redirect para `/app/institucional/` em versão futura
  quando não houver mais links externos apontando para as rotas individuais.
