# RBAC and Tenant Limits - SindG-SHZ

## Hierarquia de Controle
- SHZ (`super_admin`): God Mode para gerência global de tenants, usuários e políticas.
- Admin Sindicato (`admin_sindicato`): Manager do tenant com operações administrativas locais.
- Operador Sindicato (`operador_sindicato`): staff operacional do tenant para cadastros, arrecadação e consultas.

## Modelo RBAC
- A autorização usa duas tabelas:
  - `permissions`: catálogo de capacidades (`slug`, `name`).
  - `role_permissions`: vínculo de capacidade por role.
- `permissions.scope` classifica a permissão como `shz`, `tenant` ou `shared`.
- `permissions.is_assignable` controla se a permissão pode ser exibida e salva na interface de permissões.
- Para ajustes finos por usuário, o sistema usa `user_permission_overrides`:
  - `is_allowed = 1`: concede permissão adicional;
  - `is_allowed = 0`: revoga permissão herdada da role.
- No login, a sessão recebe permissões efetivas (role + overrides) em `user.permissions`.
- `super_admin` é identidade global com `tenant_id = NULL`; perfis de sindicato sempre pertencem a um tenant ativo.
- Decisões de acesso em controllers e menus usam `hasPermission()` e `requirePermission()`.
- Features de tenant continuam em `tenants.features` para controle de módulos ligados ao plano.
- O helper `requireFeature()` exige:
  - permissão de administração local do tenant;
  - feature ativa no array `user.features`.

## Limites por Tenant
- A tabela `tenant_limits` define cotas e prazo de assinatura:
  - `max_users`
  - `max_companies`
  - `subscription_expires_at`
- No cadastro de usuário (`UserController->store()`):
  - se o operador não possuir permissão de bypass (`users.limit.bypass`), o sistema valida `max_users`;
  - ao atingir limite, retorna `403` com:
    - `Limite de usuários atingido para seu plano. Contate a SHZ.`
- Fallback explícito:
  - se não existir registro em `tenant_limits` para o tenant, o bloqueio não é aplicado.
- Semântica comercial:
  - `max_users IS NULL`: usuários ilimitados;
  - `subscription_expires_at IS NULL`: licença vitalícia/cortesia sem expiração.

## Fluxo de Decisão de Acesso
1. Usuário autentica.
2. Sessão recebe `role`, `permissions`, `features` e contexto de tenant.
3. Controller aplica `requirePermission()` para a rota.
4. Em módulos condicionais, aplica `requireFeature()`.
5. Requisições sem permissão retornam `403`; sem sessão retornam `401` para APIs.

## Escopo de Login e Entidades Externas
- O Core não autentica perfis externos de contribuinte e contador.
- Contribuintes e escritórios de contabilidade são registros administrativos do backoffice.
- A experiência externa de certificados é atendida por portal dedicado, integrado por API.
- Lógicas de "visão de contador" no painel interno devem permanecer removidas ou marcadas como TODO.

## Governança SHZ vs Tenant
- SHZ controla:
  - concessão de permissões por role;
  - usuários de plataforma (`super_admin`) em rota dedicada `/admin/shz/users/`;
  - limites de plano por tenant (`tenant_limits`);
  - ativação de módulos por tenant (`tenants.features`).
  - impersonate operacional auditado em `audit_logs`.
- Tenant controla:
  - criação de usuários dentro das permissões e limites do plano;
  - operação dos módulos habilitados.
  - gestão somente de usuários do próprio tenant, sem acesso a `super_admin`.

## Auditoria baseada em ator
- `audit_logs.user_id` registra o usuário autenticado que executou a ação.
- `audit_logs.impersonated_by` é preenchido quando um `super_admin` age em modo suporte.
- Ações reais de `admin_sindicato` e `operador_sindicato` mantêm `impersonated_by = NULL`.
- Senhas, hashes e segredos não devem ser persistidos nos snapshots JSON.

## Hardcoded vs Configurável
- `App\Security\Permissions` permanece como catálogo técnico para evitar strings soltas no código.
- A interface de gestão de permissões não usa lista hardcoded no controller; ela lê `permissions` filtrando `is_assignable`.
- Permissões `scope = shz` são reservadas à SHZ e não podem ser atribuídas por atores tenant.
- O relatório detalhado fica em [identity_audit_report.md](identity_audit_report.md).
