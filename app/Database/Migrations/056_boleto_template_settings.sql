CREATE TABLE IF NOT EXISTS tenant_boleto_settings (
    tenant_id INT UNSIGNED NOT NULL,
    primary_color VARCHAR(20) NOT NULL DEFAULT '#F97316',
    header_note TEXT NULL,
    footer_text TEXT NULL,
    show_logo TINYINT(1) NOT NULL DEFAULT 1,
    show_union_code TINYINT(1) NOT NULL DEFAULT 1,
    show_contribution_email TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_tenant_boleto_settings_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contribution_type_boleto_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL,
    intro_text TEXT NULL,
    late_payment_text TEXT NULL,
    after_table_text TEXT NULL,
    show_rates_table TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ct_boleto_settings_type (tenant_id, contribution_type_id),
    CONSTRAINT fk_ct_boleto_settings_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ct_boleto_settings_type
        FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
