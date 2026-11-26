CREATE TABLE IF NOT EXISTS billing_batches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL COMMENT 'Tipo de contribuição usado no lote',
    exercise_year SMALLINT UNSIGNED NOT NULL COMMENT 'Exercício financeiro dos boletos gerados',
    due_date DATE NOT NULL COMMENT 'Vencimento padrão aplicado aos boletos do lote',
    status ENUM('generated', 'cancelled') NOT NULL DEFAULT 'generated',
    total_boletos INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_by INT UNSIGNED NULL COMMENT 'Usuário que gerou o lote',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_billing_batches_tenant (tenant_id),
    INDEX idx_billing_batches_type_year (tenant_id, contribution_type_id, exercise_year),
    CONSTRAINT fk_billing_batches_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_billing_batches_type FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_billing_batches_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS boletos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    billing_batch_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NOT NULL COMMENT 'Contribuinte do boleto',
    contribution_type_id INT UNSIGNED NOT NULL,
    contribution_rate_id INT UNSIGNED NULL COMMENT 'Tabela de valores usada para calcular o boleto',
    bank_account_id INT UNSIGNED NOT NULL COMMENT 'Conta de arrecadação herdada do tipo de contribuição',
    exercise_year SMALLINT UNSIGNED NOT NULL,
    protocol VARCHAR(80) NOT NULL COMMENT 'Protocolo interno único para rastreabilidade e futura validação REPIS',
    nosso_numero VARCHAR(80) NULL COMMENT 'Reservado para integração bancária futura',
    due_date DATE NOT NULL,
    amount_original DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(14,2) NULL,
    paid_at DATE NULL,
    payment_source ENUM('manual', 'bank_return') NULL,
    payment_notes VARCHAR(255) NULL COMMENT 'Justificativa da baixa manual ou observação de retorno',
    status ENUM('open', 'paid', 'partial', 'cancelled') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_boletos_tenant_protocol (tenant_id, protocol),
    UNIQUE KEY uq_boletos_generation_guard (tenant_id, company_id, contribution_type_id, exercise_year, contribution_rate_id),
    INDEX idx_boletos_tenant_status (tenant_id, status),
    INDEX idx_boletos_company (company_id),
    INDEX idx_boletos_type_year (tenant_id, contribution_type_id, exercise_year),
    INDEX idx_boletos_due_date (due_date),
    CONSTRAINT fk_boletos_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_boletos_batch FOREIGN KEY (billing_batch_id) REFERENCES billing_batches(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_boletos_company FOREIGN KEY (company_id) REFERENCES companies(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_boletos_type FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_boletos_rate FOREIGN KEY (contribution_rate_id) REFERENCES contribution_rates(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_boletos_bank_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.boletos.view', 'Visualizar boletos e adimplência', 'tenant', 1),
    ('tenant.boletos.manage', 'Gerar e cancelar boletos', 'tenant', 1),
    ('tenant.boletos.payment', 'Registrar baixa manual de boletos', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.boletos.view', 'tenant.boletos.manage', 'tenant.boletos.payment')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.boletos.view', 'tenant.boletos.manage', 'tenant.boletos.payment')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug = 'tenant.boletos.view'
ON DUPLICATE KEY UPDATE role = VALUES(role);
