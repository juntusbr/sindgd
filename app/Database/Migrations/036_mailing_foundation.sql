-- Migration 036: Fundação de Mala Direta e Etiquetas.
-- A primeira entrega é leitura/exportação sobre contribuintes opt-in.

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.feature.mailing', 'Acessar módulo mala direta', 'tenant', 1),
    ('tenant.mailing.view', 'Visualizar mala direta e destinatários', 'tenant', 1),
    ('tenant.mailing.export', 'Exportar mala direta e imprimir etiquetas', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.feature.mailing', 'tenant.mailing.view', 'tenant.mailing.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.mailing', 'tenant.mailing.view', 'tenant.mailing.export')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.mailing', 'tenant.mailing.view')
ON DUPLICATE KEY UPDATE role = VALUES(role);
