# 2026-05-15 — Painel SHZ de gerenciamento de providers bancários

## Objetivo

Permitir que o SHZ Admin gerencie os providers de integração bancária
(BB API, Sicoob API, Caixa SIGCB) sem necessidade de deploy: habilitar/desabilitar
providers globalmente e manter os links dos portais de desenvolvedor atualizados.

## Comportamento

### Painel SHZ (`/admin/shz/provider-settings/`)
- Tabela com os 3 providers, status, URL do portal e label do link.
- Ação rápida por linha para habilitar/desabilitar o provider sem abrir o modal.
- Modal de edição por linha: toggle enabled, portal_url, portal_label, docs_url.
- Alterações refletem imediatamente para todos os tenants (sem cache).

### Modal de integração bancária do tenant (`/app/configuracoes/`)
- O select de provider exibe apenas os providers **habilitados** e **compatíveis**. Providers desabilitados pela SHZ, como `caixa_sigcb` enquanto não houver liberação formal, não aparecem como opção configurável para o tenant; quando a conta selecionada depende de um provider desabilitado, a UI mostra bloqueio operacional e impede salvar.
- Abaixo do select aparece o link do portal: `"Não tem acesso? Portal BB Developer · Documentação"`.
- O link é dinâmico: atualizado sem deploy quando o SHZ Admin editar.
- Se o provider for desabilitado pelo SHZ Admin, o banco correspondente entra
  no fluxo `noApi` (alerta no topo + botão Salvar desabilitado).

## Arquivos

| Arquivo | Ação |
|---------|------|
| `app/Database/Migrations/057_provider_settings.sql` | **CRIADO** — tabela + seed (BB, Sicoob, Caixa) |
| `app/Controllers/ShzAdminController.php` | Adicionados `providerSettingsPage()`, `providerSettingsList()`, `providerSettingsUpdate()` |
| `app/Controllers/ConfiguracoesController.php` | `index()` passa `$providerSettings` à view |
| `views/pages/shz_provider_settings.php` | **CRIADA** — view SHZ com tabela e modal de edição |
| `views/pages/configuracoes.php` | `PROVIDER_SETTINGS` embedded, link portal em `syncVisibility()`, filtro FEBRABAN respeita `enabled` |
| `views/layouts/main.php` | Item "Integrações Bancárias" adicionado ao sidebar SHZ |
| `public/admin/shz/provider-settings/index.php` | Diretório físico (Apache AllowOverride None) |
| `public/admin/shz/api/provider-settings/index.php` | Diretório físico para API |
| `public/index.php` | 3 novas rotas registradas |

## Rotas

| Método | Rota | Permissão |
|--------|------|-----------|
| `GET` | `/admin/shz/provider-settings/` | `PANEL_SHZ_ACCESS` |
| `GET` | `/admin/shz/api/provider-settings/` | `PANEL_SHZ_ACCESS` |
| `POST` | `/admin/shz/api/provider-settings/` | `PANEL_SHZ_ACCESS` |

## Schema

```sql
provider_settings (
    provider      ENUM('sicoob_api','bb_api','caixa_sigcb')  PK,
    enabled       TINYINT(1)   DEFAULT 1,
    portal_url    VARCHAR(500) NULL,
    portal_label  VARCHAR(100) NULL,
    docs_url      VARCHAR(500) NULL,
    updated_at    TIMESTAMP
)
```

Seed inicial:
- `bb_api` → habilitado, portal `https://developers.bb.com.br/`
- `sicoob_api` → habilitado, portal `https://developers.sicoob.com.br/`
- `caixa_sigcb` → **desabilitado** (WebService SIGCB SOAP/XML ainda não em produção)

## Decisões técnicas

- `provider_settings` não é por tenant: é configuração de plataforma, igual para todos.
- `enabled = false` faz o provider cair no fluxo `noApi` do modal (alerta + botão desabilitado).
- Os dados são embedded via PHP no render da página (`json_encode`) — sem AJAX extra na abertura.
- O filtro FEBRABAN continua estático no JS; o `enabled` do provider é verificado dinamicamente
  via `PROVIDER_SETTINGS[rawProvider]?.enabled`.
