-- Migration 032: Fundação de retorno bancário Sicoob CNAB 240.
-- Baixa automática segura e divergências registradas para conciliação futura.

CREATE TABLE IF NOT EXISTS cnab_return_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    bank_account_id INT UNSIGNED NOT NULL,
    layout VARCHAR(40) NOT NULL DEFAULT 'sicoob_cnab240',
    filename VARCHAR(180) NOT NULL,
    storage_path VARCHAR(255) NOT NULL COMMENT 'Caminho relativo dentro de storage/',
    file_hash CHAR(64) NOT NULL COMMENT 'SHA-256 do arquivo importado',
    status ENUM('processed') NOT NULL DEFAULT 'processed',
    total_items INT UNSIGNED NOT NULL DEFAULT 0,
    total_applied INT UNSIGNED NOT NULL DEFAULT 0,
    total_partial INT UNSIGNED NOT NULL DEFAULT 0,
    total_divergent INT UNSIGNED NOT NULL DEFAULT 0,
    total_ignored INT UNSIGNED NOT NULL DEFAULT 0,
    total_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cnab_return_hash (tenant_id, bank_account_id, file_hash),
    INDEX idx_cnab_return_tenant (tenant_id),
    INDEX idx_cnab_return_account (bank_account_id),
    CONSTRAINT fk_cnab_return_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_return_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_cnab_return_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cnab_return_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    return_file_id INT UNSIGNED NOT NULL,
    boleto_id INT UNSIGNED NULL,
    nosso_numero VARCHAR(80) NOT NULL,
    protocol VARCHAR(80) NULL,
    paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    paid_at DATE NULL,
    occurrence_code VARCHAR(10) NULL,
    occurrence_description VARCHAR(180) NULL,
    status ENUM('applied', 'partial', 'divergent', 'ignored') NOT NULL,
    message VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cnab_return_items_file (return_file_id),
    INDEX idx_cnab_return_items_boleto (boleto_id),
    INDEX idx_cnab_return_items_status (tenant_id, status),
    CONSTRAINT fk_cnab_return_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_return_items_file FOREIGN KEY (return_file_id) REFERENCES cnab_return_files(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_cnab_return_items_boleto FOREIGN KEY (boleto_id) REFERENCES boletos(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.boletos.return', 'Importar retornos CNAB de boletos', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug = 'tenant.boletos.return'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.boletos.return'
ON DUPLICATE KEY UPDATE role = VALUES(role);
