# Feature: Identity Hub de Usuários (SHZ + Tenant)

Data: 2026-04-27

## Entregas principais
- Refino da tela `Usuários` com:
  - badges por perfil;
  - status com switch;
  - dropdown de ações (Editar, Redefinir Senha, Bloquear);
  - busca rápida + filtro por perfil sem reload.
- Modal unificado de cadastro/edição com inteligência de role:
  - `admin_sindicato` cria apenas `operador_sindicato`;
  - `super_admin` pode criar qualquer role disponível no sistema.
- Indicador de consumo de licenças por tenant no modal:
  - mostra `X de Y` usuários ativos;
  - bloqueia botão de salvar quando o limite é atingido.

## Segurança e backend
- Novas permissões RBAC:
  - `users.update`
  - `users.status.toggle`
  - `users.reset_password`
  - `users.block`
  - `shz.user.permissions.manage`
- Novos endpoints REST para o módulo de usuários:
  - `PUT /api/users/{id}/`
  - `PATCH /api/users/{id}/status/`
  - `POST /api/users/{id}/reset-password/`
  - `POST /api/users/{id}/block/`
  - `GET /api/users/usage/`
- Reset de senha gera senha temporária forte e exibe apenas uma vez em modal.

## Hub SHZ (detalhes do sindicato)
- Aba `Usuários` ganhou ações por usuário:
  - resetar senha;
  - editar permissões por checkboxes.
- Novos endpoints SHZ:
  - `GET /admin/shz/api/sindicato/usuario/permissoes/?id={tenant_id}&user_id={user_id}`
  - `POST /admin/shz/api/sindicato/usuario/permissoes/?id={tenant_id}&user_id={user_id}`

## Banco de dados
- Migration `007_user_permission_overrides.sql`:
  - tabela `user_permission_overrides` para override por usuário;
  - inclusão/seed idempotente de novas permissões e vínculos por role.

## Observações
- O fallback de limites permanece:
  - sem registro em `tenant_limits`, cadastro não bloqueia.
- Permissões efetivas no login:
  - base da role + overrides por usuário.
