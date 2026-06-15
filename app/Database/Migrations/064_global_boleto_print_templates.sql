-- Migration 064: catálogo global de templates de impressão de boleto.

CREATE TABLE IF NOT EXISTS boleto_print_templates (
    template_key VARCHAR(60) NOT NULL,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    view_path VARCHAR(180) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (template_key),
    INDEX idx_boleto_print_templates_status (status, is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @column_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tenant_boleto_settings'
      AND COLUMN_NAME = 'template_key'
);

SET @sql := IF(
    @column_exists = 0,
    'ALTER TABLE tenant_boleto_settings ADD COLUMN template_key VARCHAR(60) NOT NULL DEFAULT ''legacy_a4'' AFTER tenant_id',
    'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO boleto_print_templates
    (template_key, name, description, view_path, is_default, status)
VALUES
    (
        'legacy_a4',
        'Boleto A4 com carta institucional',
        'Modelo global SHZ inspirado no legado: carta do sindicato, tabela de valores, comprovante de entrega e ficha de compensação.',
        'views/boletos/templates/legacy_a4.php',
        1,
        1
    )
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    view_path = VALUES(view_path),
    is_default = VALUES(is_default),
    status = VALUES(status);
