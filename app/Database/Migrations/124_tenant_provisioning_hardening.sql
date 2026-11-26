INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES (
    'shz.tenants.create',
    'Provisionar tenants SHZ',
    'shz',
    0
)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id
FROM permissions
WHERE slug = 'shz.tenants.create'
ON DUPLICATE KEY UPDATE role = VALUES(role);
