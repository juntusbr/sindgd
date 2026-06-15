CREATE TABLE IF NOT EXISTS tenant_boleto_email_settings (
    tenant_id       INT UNSIGNED  NOT NULL,
    default_subject VARCHAR(255)  NOT NULL DEFAULT 'Boleto de Contribuição — Vcto {vencimento}',
    intro_text      TEXT          NULL,
    button_label    VARCHAR(100)  NOT NULL DEFAULT 'Visualizar / Imprimir Boleto',
    signature_text  TEXT          NULL,
    updated_by      INT UNSIGNED  NULL,
    updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
