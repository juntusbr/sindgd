-- Migration 031: Fundação de remessas CNAB 240 Sicoob.
-- Retorno bancário e conciliação automática ficam para fases posteriores.

CREATE TABLE IF NOT EXISTS cnab_remittance_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    bank_account_id INT UNSIGNED NOT NULL,
    layout VARCHAR(40) NOT NULL DEFAULT 'sicoob_cnab240',
    batch_number INT UNSIGNED NOT NULL COMMENT 'Número sequencial do arquivo/remessa por conta',
    filename VARCHAR(180) NOT NULL,
    storage_path VARCHAR(255) NOT NULL COMMENT 'Caminho relativo dentro de storage/',
    file_hash CHAR(64) NOT NULL COMMENT 'SHA-256 do arquivo gerado',
    status ENUM('generated') NOT NULL DEFAULT 'generated',
    total_boletos INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cnab_remittance_account_batch (tenant_id, bank_account_id, batch_number),
    INDEX idx_cnab_remittance_tenant (tenant_id),
    INDEX idx_cnab_remittance_account (bank_account_id),
    CONSTRAINT fk_cnab_remittance_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_remittance_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cnab_remittance_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_remittance_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    remittance_file_id INT UNSIGNED NOT NULL,
    boleto_id INT UNSIGNED NOT NULL,
    nosso_numero VARCHAR(80) NOT NULL,
    amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    due_date DATE NOT NULL,
    status ENUM('registered') NOT NULL DEFAULT 'registered',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cnab_remittance_boleto (tenant_id, boleto_id),
    INDEX idx_cnab_remittance_items_file (remittance_file_id),
    CONSTRAINT fk_cnab_remittance_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_remittance_items_file FOREIGN KEY (remittance_file_id) REFERENCES cnab_remittance_files(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_remittance_items_boleto FOREIGN KEY (boleto_id) REFERENCES boletos(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.boletos.remittance', 'Gerar e baixar remessas CNAB de boletos', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug = 'tenant.boletos.remittance'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.boletos.remittance'
ON DUPLICATE KEY UPDATE role = VALUES(role);
