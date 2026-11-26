-- Migration 035: Central de Relatórios Financeiros e Cadastrais.
-- Relatórios são consultas tenant-scoped; exportações são auditadas.

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.feature.relatorios', 'Acessar central de relatórios', 'tenant', 1),
    ('tenant.relatorios.view', 'Visualizar relatórios financeiros e cadastrais', 'tenant', 1),
    ('tenant.relatorios.export', 'Exportar relatórios em CSV', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.feature.relatorios', 'tenant.relatorios.view', 'tenant.relatorios.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.relatorios', 'tenant.relatorios.view', 'tenant.relatorios.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.relatorios', 'tenant.relatorios.view')
ON DUPLICATE KEY UPDATE role = VALUES(role);
