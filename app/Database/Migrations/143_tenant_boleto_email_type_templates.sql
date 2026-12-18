CREATE TABLE IF NOT EXISTS tenant_boleto_email_type_templates (
    tenant_id            INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL,
    default_subject      VARCHAR(255) NOT NULL,
    intro_text           TEXT         NULL,
    button_label         VARCHAR(100) NOT NULL,
    signature_text       TEXT         NULL,
    updated_by           INT UNSIGNED NULL,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, contribution_type_id),
    CONSTRAINT fk_boleto_email_type_tpl_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_boleto_email_type_tpl_type
        FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
