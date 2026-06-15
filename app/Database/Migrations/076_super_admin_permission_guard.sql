-- Ensure SHZ super admins keep access to every registered permission.
-- This is intentionally broad: Modo Suporte uses the super_admin role while
-- impersonating a tenant, and new tenant permissions must not hide support UI.

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', p.id
FROM permissions p
LEFT JOIN role_permissions rp
    ON rp.permission_id = p.id
   AND rp.role = 'super_admin'
WHERE rp.permission_id IS NULL;
