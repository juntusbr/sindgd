-- Migration 067: catálogo global SHZ de logos bancárias por FEBRABAN.

CREATE TABLE IF NOT EXISTS bank_logo_catalog (
    febraban_code CHAR(3) NOT NULL,
    bank_name VARCHAR(150) NOT NULL,
    logo_path VARCHAR(255) NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (febraban_code),
    INDEX idx_bank_logo_catalog_status (status, bank_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO bank_logo_catalog
    (febraban_code, bank_name, logo_path, status)
VALUES
    ('001', 'Banco do Brasil', '/assets/img/banks/bb.svg', 1),
    ('104', 'Caixa Econômica Federal', NULL, 1),
    ('756', 'Sicoob', '/assets/img/banks/sicoob.svg', 1)
ON DUPLICATE KEY UPDATE
    bank_name = VALUES(bank_name),
    logo_path = COALESCE(bank_logo_catalog.logo_path, VALUES(logo_path)),
    status = VALUES(status);
