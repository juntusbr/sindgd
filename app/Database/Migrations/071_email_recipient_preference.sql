-- Boletos: preferência de destinatário por tenant
ALTER TABLE tenant_boleto_email_settings
    ADD COLUMN email_recipient ENUM('company','accountant') NOT NULL DEFAULT 'company'
    AFTER signature_text;

-- Mala Direta: nova tabela de configurações (padrão tenant_*_settings)
CREATE TABLE IF NOT EXISTS tenant_mailing_settings (
    tenant_id        INT UNSIGNED NOT NULL,
    email_recipient  ENUM('company','accountant') NOT NULL DEFAULT 'company',
    updated_by       INT UNSIGNED NULL,
    updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
