-- Migration 061: Modelos configuráveis de etiquetas da Mala Direta.

CREATE TABLE IF NOT EXISTS mailing_label_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    template_type ENUM('adhesive', 'envelope', 'malote') NOT NULL DEFAULT 'adhesive',
    paper_size VARCHAR(20) NOT NULL DEFAULT 'A4',
    orientation ENUM('portrait', 'landscape') NOT NULL DEFAULT 'portrait',
    columns_count TINYINT UNSIGNED NOT NULL DEFAULT 2,
    rows_count TINYINT UNSIGNED NOT NULL DEFAULT 5,
    margin_top_mm DECIMAL(6,2) NOT NULL DEFAULT 12.00,
    margin_right_mm DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    margin_bottom_mm DECIMAL(6,2) NOT NULL DEFAULT 12.00,
    margin_left_mm DECIMAL(6,2) NOT NULL DEFAULT 10.00,
    label_width_mm DECIMAL(6,2) NOT NULL DEFAULT 92.00,
    label_height_mm DECIMAL(6,2) NOT NULL DEFAULT 52.00,
    gap_x_mm DECIMAL(6,2) NOT NULL DEFAULT 4.00,
    gap_y_mm DECIMAL(6,2) NOT NULL DEFAULT 2.00,
    font_size_pt DECIMAL(5,2) NOT NULL DEFAULT 9.00,
    show_sender TINYINT(1) NOT NULL DEFAULT 0,
    show_document TINYINT(1) NOT NULL DEFAULT 0,
    show_contact TINYINT(1) NOT NULL DEFAULT 0,
    show_contribution_info TINYINT(1) NOT NULL DEFAULT 0,
    uppercase_name TINYINT(1) NOT NULL DEFAULT 1,
    extra_text VARCHAR(255) NULL,
    layout_json JSON NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mailing_label_templates_tenant (tenant_id, status),
    INDEX idx_mailing_label_templates_default (tenant_id, is_default),
    CONSTRAINT fk_mailing_label_templates_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);
