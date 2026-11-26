DELETE rp
FROM role_permissions rp
INNER JOIN permissions p ON p.id = rp.permission_id
WHERE p.slug IN ('tenant.companies.view', 'tenant.companies.manage');

DELETE FROM permissions
WHERE slug IN ('tenant.companies.view', 'tenant.companies.manage');
