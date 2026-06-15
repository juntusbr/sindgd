-- Phase 18: Permissão de importação CSV — exclusiva para admin_sindicato
INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES ('tenant.csv.import', 'Importação CSV de contribuintes, escritórios e cadastros base', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions WHERE slug = 'tenant.csv.import'
ON DUPLICATE KEY UPDATE role = VALUES(role);
