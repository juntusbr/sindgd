-- Migration 102: atualiza catálogo de permissões atribuíveis no SHZ Master.
-- Mantém permissões sensíveis fora dos defaults, mas permite que a SHZ delegue
-- capacidades operacionais pontuais pelo modal de permissões do usuário.

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('users.create.admin_sindicato', 'Criar usuários Admin Sindicato', 'shared', 1),
    ('tenant.arrecadacao.bank_statement', 'Consultar extrato bancário da arrecadação', 'tenant', 1),
    ('tenant.arrecadacao.reconcile', 'Executar e resolver conciliação bancária', 'tenant', 1),
    ('tenant.feature.relatorios', 'Acessar central de relatórios', 'tenant', 1),
    ('tenant.feature.mailing', 'Acessar módulo mala direta', 'tenant', 1),
    ('tenant.settings.manage', 'Editar perfil institucional do sindicato', 'tenant', 1),
    ('tenant.master_data.view', 'Visualizar cadastros base', 'tenant', 1),
    ('tenant.master_data.manage', 'Gerenciar cadastros base', 'tenant', 1),
    ('tenant.boletos.remittance', 'Gerar e baixar remessas CNAB/SITCS', 'tenant', 1),
    ('tenant.boletos.return', 'Importar retornos CNAB/SITCS', 'tenant', 1),
    ('tenant.boletos.reconcile', 'Conciliar divergências de retorno bancário', 'tenant', 1),
    ('tenant.boletos.instructions', 'Gerar instruções bancárias', 'tenant', 1),
    ('tenant.relatorios.view', 'Visualizar relatórios financeiros e cadastrais', 'tenant', 1),
    ('tenant.relatorios.export', 'Exportar relatórios financeiros e cadastrais', 'tenant', 1),
    ('tenant.mailing.view', 'Visualizar mala direta e destinatários', 'tenant', 1),
    ('tenant.mailing.export', 'Exportar mala direta e imprimir etiquetas', 'tenant', 1),
    ('tenant.mailing.email', 'Gerenciar campanhas de e-mail da mala direta', 'tenant', 1),
    ('tenant.configuracoes.api_banking', 'Configurar integrações bancárias via API', 'tenant', 1),
    ('tenant.csv.import', 'Importar e exportar CSV operacional', 'tenant', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id
FROM permissions
WHERE slug IN (
    'tenant.arrecadacao.bank_statement',
    'tenant.arrecadacao.reconcile',
    'tenant.feature.relatorios',
    'tenant.feature.mailing',
    'tenant.settings.manage',
    'tenant.master_data.view',
    'tenant.master_data.manage',
    'tenant.boletos.remittance',
    'tenant.boletos.return',
    'tenant.boletos.reconcile',
    'tenant.boletos.instructions',
    'tenant.relatorios.view',
    'tenant.relatorios.export',
    'tenant.mailing.view',
    'tenant.mailing.export',
    'tenant.mailing.email',
    'tenant.configuracoes.api_banking',
    'tenant.csv.import'
)
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id
FROM permissions
WHERE slug IN (
    'tenant.master_data.view',
    'tenant.feature.relatorios',
    'tenant.relatorios.view',
    'tenant.feature.mailing',
    'tenant.mailing.view'
)
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id
FROM permissions
WHERE slug IN (
    'users.create.admin_sindicato',
    'tenant.arrecadacao.bank_statement',
    'tenant.arrecadacao.reconcile',
    'tenant.feature.relatorios',
    'tenant.feature.mailing',
    'tenant.settings.manage',
    'tenant.master_data.view',
    'tenant.master_data.manage',
    'tenant.boletos.remittance',
    'tenant.boletos.return',
    'tenant.boletos.reconcile',
    'tenant.boletos.instructions',
    'tenant.relatorios.view',
    'tenant.relatorios.export',
    'tenant.mailing.view',
    'tenant.mailing.export',
    'tenant.mailing.email',
    'tenant.configuracoes.api_banking',
    'tenant.csv.import'
)
ON DUPLICATE KEY UPDATE role = VALUES(role);
