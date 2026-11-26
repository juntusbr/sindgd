# 2026-04-28 - Desacoplamento SHZ e auditoria real

## Objetivo
- Desacoplar identidades SHZ globais do escopo operacional de tenant.
- Registrar ações sensíveis com auditoria baseada em ator.
- Formalizar licenças ilimitadas e vitalícias.

## Entregas
- `super_admin` passa a usar `users.tenant_id = NULL`.
- Login usa `LEFT JOIN tenants`, permitindo acesso SHZ mesmo sem tenant ativo.
- Criada migration `008_shz_identity_audit_logs.sql`.
- Criado `App\Services\AuditService` para registrar `audit_logs`.
- Fluxos tenant bloqueiam criação, promoção, listagem e gestão de `super_admin`.
- Ações de suporte via impersonate registram `impersonated_by`.
- `tenant_limits.max_users = NULL` representa usuários ilimitados.
- `tenant_limits.subscription_expires_at = NULL` representa licença vitalícia/cortesia.

## Rotas impactadas
- `/admin/shz/users/`: gestão exclusiva de usuários SHZ globais.
- `/app/users/`: gestão exclusiva de usuários do sindicato.
- `/admin/shz/sindicato/detalhes/?id={id}`: aba usuários exclui `super_admin`; aba auditoria lê `audit_logs`.
- `/admin/shz/impersonate/` e `/admin/shz/stop-impersonate/`: registram início e fim do modo suporte.

## Segurança
- Senhas e hashes não são gravados nos snapshots de auditoria.
- Ações reais de usuários do sindicato mantêm `impersonated_by = NULL`.
- Ações de `super_admin` em suporte preenchem `impersonated_by` com o ID do ator SHZ.
