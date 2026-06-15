INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.audit.view', 'Visualizar auditoria do sindicato', 'tenant', 1),
    ('tenant.audit.export', 'Exportar auditoria do sindicato', 'tenant', 1),
    ('platform.audit.view', 'Visualizar auditoria global SHZ', 'shz', 0),
    ('platform.audit.export', 'Exportar auditoria global SHZ', 'shz', 0)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', permissions.id
FROM permissions
WHERE permissions.slug IN ('tenant.audit.view', 'tenant.audit.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', permissions.id
FROM permissions
WHERE permissions.slug = 'tenant.audit.view'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', permissions.id
FROM permissions
WHERE permissions.slug IN ('tenant.audit.view', 'tenant.audit.export', 'platform.audit.view', 'platform.audit.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);
