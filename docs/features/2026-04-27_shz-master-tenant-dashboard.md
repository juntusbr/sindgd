# 2026-04-27 - SHZ Master e SindG Tenant

## Objetivo
Separar o painel de controle da SHZ do painel operacional do sindicato, com temas visuais distintos, controle de acesso por role e módulos ativos por tenant.

## Entregas
- `super_admin` acessa `/admin/shz/` em dark mode.
- `admin_sindicato` acessa `/app/dashboard/` em light mode.
- O login redireciona diretamente para `/admin/shz/` ou `/app/dashboard/`.
- Login redesenhado com branding `SindG-SHZ - Plataforma de Gestão Sindical`.
- `tenants.features` armazena os módulos ativos em JSON.
- Sidebar do tenant exibe módulos conforme features da sessão.
- Rota `/app/repis/` valida role e feature por `requireFeature('repis')`.

## Rotas
- `GET /login/`
- `POST /auth/login/`
- `GET /admin/shz/`
- `GET /admin/shz/api/stats/`
- `GET /app/dashboard/`
- `GET /api/dashboard/stats/`
- `GET /app/repis/`

## Segurança
- `requireRole()` bloqueia rotas por perfil.
- `requireFeature()` exige `admin_sindicato` e feature ativa na sessão.
- Ter a feature no tenant não basta sem role administrativa permitida.

## UI
- SHZ Master usa `data-bs-theme="dark"` e `.theme-shz-dark`.
- Tenant usa `data-bs-theme="light"` e `.theme-sindg-light`.
- O atributo de tema é renderizado antes dos assets para evitar flash visual.

## Dados
- Migration `003_add_tenant_features_and_roles.sql`.
- Seeder atualiza o tenant `Sincomercio Araraquara` com `["empresas","arrecadacao","cct","repis"]`.
- Usuario admin do sindicato passa a usar `admin_sindicato`.

## Nota Apache
Enquanto `AllowOverride All` não estiver ativo no VirtualHost, os diretórios físicos em `public/` mantêm as rotas com barra final navegáveis.
