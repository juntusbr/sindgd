# 2026-04-27 - Ajuste login premium e links sidebar

## Objetivo
Corrigir poluicao visual do login e normalizar navegacao da sidebar com rotas limpas e funcionais.

## Ajustes aplicados
- Login simplificado:
  - Fundo escuro `#0f172a`.
  - Card pequeno e centralizado.
  - Branding discreto `SindG-SHZ`.
  - Copy reduzida para foco em entrada rapida.
  - Placeholder de e-mail em formato curto.
  - Botao principal em `#F97316`.
- Login AJAX mantido sem reload de pagina e toast para erro.

## Navegacao
- Sidebar tenant agora aponta para rotas dedicadas:
  - `/app/dashboard/`
  - `/app/users/`
  - `/app/contribuintes/`
  - `/app/repis/`
- Sidebar SHZ agora possui rota dedicada para tenants:
  - `/admin/shz/tenants/`
- Links ativos da sidebar refletem rota atual.
- Helper de URL no layout usa `BASE_URL` quando definido por `APP_BASE_URL`.

## Rotas criadas
- `GET /app/users`
- `GET /app/contribuintes`
- `GET /admin/shz/tenants`

## Compatibilidade Apache
- Mantidos shims fisicos em `public/` para:
  - `public/app/users/index.php`
  - `public/app/contribuintes/index.php`
  - `public/admin/shz/tenants/index.php`
