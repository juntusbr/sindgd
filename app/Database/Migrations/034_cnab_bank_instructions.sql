-- Migration 034: Instruções bancárias CNAB de baixa/cancelamento.
-- Gera arquivos de instrução e aguarda confirmação por retorno bancário antes de cancelar boleto localmente.

ALTER TABLE boletos
    MODIFY payment_source ENUM('manual', 'bank_return', 'bank_instruction') NULL;

CREATE TABLE IF NOT EXISTS cnab_instruction_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    bank_account_id INT UNSIGNED NOT NULL,
    layout VARCHAR(40) NOT NULL DEFAULT 'sicoob_cnab240',
    batch_number INT UNSIGNED NOT NULL,
    filename VARCHAR(180) NOT NULL,
    storage_path VARCHAR(255) NOT NULL COMMENT 'Caminho relativo dentro de storage/',
    file_hash CHAR(64) NOT NULL,
    status ENUM('generated') NOT NULL DEFAULT 'generated',
    total_items INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cnab_instruction_hash (tenant_id, bank_account_id, file_hash),
    INDEX idx_cnab_instruction_tenant (tenant_id),
    INDEX idx_cnab_instruction_account (bank_account_id),
    CONSTRAINT fk_cnab_instruction_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_instruction_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cnab_instruction_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_instruction_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    instruction_file_id INT UNSIGNED NOT NULL,
    boleto_id INT UNSIGNED NOT NULL,
    instruction ENUM('cancel') NOT NULL DEFAULT 'cancel',
    nosso_numero VARCHAR(80) NOT NULL,
    amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    due_date DATE NOT NULL,
    status ENUM('sent', 'confirmed', 'rejected') NOT NULL DEFAULT 'sent',
    message VARCHAR(255) NULL,
    confirmed_return_item_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_cnab_instruction_lookup (tenant_id, boleto_id, instruction, status),
    INDEX idx_cnab_instruction_items_file (instruction_file_id),
    INDEX idx_cnab_instruction_items_boleto (boleto_id),
    INDEX idx_cnab_instruction_items_status (tenant_id, status),
    CONSTRAINT fk_cnab_instruction_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_instruction_items_file FOREIGN KEY (instruction_file_id) REFERENCES cnab_instruction_files(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_instruction_items_boleto FOREIGN KEY (boleto_id) REFERENCES boletos(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cnab_instruction_items_return_item FOREIGN KEY (confirmed_return_item_id) REFERENCES cnab_return_items(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.boletos.instructions', 'Gerar instruções bancárias CNAB de boletos', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug = 'tenant.boletos.instructions'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.boletos.instructions'
ON DUPLICATE KEY UPDATE role = VALUES(role);
