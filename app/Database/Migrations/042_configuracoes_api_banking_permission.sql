-- Migration 042: Permissão para seção Configurações > Integrações Bancárias

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES (
    'tenant.configuracoes.api_banking',
    'Configurar integrações bancárias via API',
    'tenant',
    1
)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

-- Mapear ao admin_sindicato (único role que acessa configurações de API)
INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.configuracoes.api_banking'
ON DUPLICATE KEY UPDATE role = VALUES(role);
