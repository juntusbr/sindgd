ALTER TABLE tenants
    ADD COLUMN IF NOT EXISTS codigo_sindical VARCHAR(40) NULL AFTER cnpj,
    ADD COLUMN IF NOT EXISTS contribution_email VARCHAR(180) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS logo_boleto VARCHAR(255) NULL AFTER logo_report;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES ('tenant.settings.manage', 'Editar perfil institucional do sindicato', 'tenant', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT IGNORE INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id
FROM permissions
WHERE slug = 'tenant.settings.manage';
