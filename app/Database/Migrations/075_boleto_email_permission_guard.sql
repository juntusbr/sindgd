-- Guarda idempotente: permissão de envio de boletos por e-mail.
-- A funcionalidade já é usada em produção, mas esta migration evita depender
-- exclusivamente do seeder em ambientes novos ou restaurados por migrations.

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES ('tenant.boletos.email', 'Enviar boletos por e-mail', 'tenant', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id
FROM permissions
WHERE slug = 'tenant.boletos.email'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id
FROM permissions
WHERE slug = 'tenant.boletos.email'
ON DUPLICATE KEY UPDATE role = VALUES(role);
