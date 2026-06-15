INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.contribuintes.view', 'Visualizar cadastro de contribuintes', 'tenant', 1),
    ('tenant.contribuintes.manage', 'Gerenciar cadastro de contribuintes', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

UPDATE permissions
SET name = CASE
        WHEN slug = 'tenant.feature.empresas' THEN 'Acessar feature contribuintes'
        ELSE name
    END,
    scope = 'tenant',
    is_assignable = 1
WHERE slug = 'tenant.feature.empresas';

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.contribuintes.view', 'tenant.contribuintes.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.contribuintes.view', 'tenant.contribuintes.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug = 'tenant.contribuintes.view'
ON DUPLICATE KEY UPDATE role = VALUES(role);
