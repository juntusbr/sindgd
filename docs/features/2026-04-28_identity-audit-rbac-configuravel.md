# 2026-04-28 - Auditoria de identidade e RBAC configurável

## Objetivo
- Reforçar o isolamento entre usuários SHZ e usuários de sindicato.
- Remover a lista gerenciável de permissões do controller.
- Proteger seeds contra reset acidental de senhas conhecidas.

## Entregas
- Migration `009_identity_privilege_guards.sql`.
- Constraint de integridade para `users.tenant_id` conforme role.
- Metadados `permissions.scope` e `permissions.is_assignable`.
- Gestão de permissões baseada no banco.
- Rejeição de permissões desconhecidas, não atribuíveis ou de escopo SHZ por ator tenant.
- Seeder não atualiza senhas existentes sem `SINDG_SEED_RESET_PASSWORDS=true`.
- Relatório em `docs/architecture/identity_audit_report.md`.

## Segurança
- `super_admin` permanece global (`tenant_id = NULL`).
- Usuários tenant permanecem vinculados ao próprio sindicato.
- `audit_logs` diferencia ator, alvo e suporte por impersonate.
