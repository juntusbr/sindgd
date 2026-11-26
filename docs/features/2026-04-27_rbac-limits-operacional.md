# 2026-04-27 - RBAC, limites e operacional SindG

## Objetivo
Implementar autorização baseada em permissões, limites de tenant e páginas operacionais de Arrecadação/CCT com UX refinada.

## Entregas
- Migration `004_add_rbac_and_tenant_limits.sql` com:
  - `permissions`
  - `role_permissions`
  - `tenant_limits`
- Sessão de autenticação com `user.permissions`.
- Helpers de autorização:
  - `hasPermission()`
  - `requirePermission()`
- Limite de usuários no `UserController->store()` com resposta 403 quando plano é excedido.
- Theme switcher global com persistência em `localStorage`.
- Ajustes de UX:
  - login com inputs consistentes em `focus`, `blur` e `autofill`.
  - dark mode neutro (`#111827` a `#1f2937`).
- Novas rotas/páginas operacionais:
  - `/app/arrecadacao/`
  - `/app/cct/`
  - `/api/arrecadacao/stats/`
  - `/api/contribution-rates/`

Nota posterior: os espelhos `/app/api/*` e o endpoint antigo `/api/cct/` foram removidos. A superfície canônica de API é `/api/*`.

## Notas
- Fallback de limites: sem registro em `tenant_limits`, o cadastro não bloqueia.
- O controle de menus do layout usa permissões e features, sem hardcoded por role no menu.
