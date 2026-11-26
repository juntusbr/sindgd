# Feature: Hotfix de Segregação de Usuários e Shims SHZ

Data: 2026-04-27

## Contexto
- Após a separação SHZ x Tenant, o ambiente com Apache sem rewrite pleno (`AllowOverride None`) apresentou `404` em rotas novas SHZ.
- Também foi identificado vazamento de `super_admin` na listagem de usuários do tenant.

## Entregas
- Adicionada rota/tela dedicada de usuários de plataforma:
  - `GET /admin/shz/users/`
  - API própria em `/admin/shz/api/users/...`
- Criados shims físicos em `public/admin/shz/...` para evitar 404 nesse ambiente.
- No painel tenant (`/app/users/`):
  - exclusão de `super_admin` na listagem;
  - bloqueio explícito de operações sobre `super_admin` (editar/status/bloquear/resetar senha).
- Criação de sindicato implementada no Hub SHZ:
  - botão `+ Novo Sindicato` em `/admin/shz/sindicatos/`;
  - `POST /admin/shz/api/sindicatos/` criando tenant, admin inicial e limites.

## Resultado
- Separação de escopo operacional aplicada:
  - SHZ gerencia plataforma e tenants;
  - tenant gerencia somente usuários do próprio sindicato.
