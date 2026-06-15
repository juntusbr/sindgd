-- Migration 063: motor de e-mail para Mala Direta.

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES ('tenant.mailing.email', 'Gerenciar campanhas de e-mail da Mala Direta', 'tenant', 1)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT IGNORE INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id
FROM permissions
WHERE slug = 'tenant.mailing.email';

CREATE TABLE IF NOT EXISTS mailing_email_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    subject VARCHAR(180) NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    body_text MEDIUMTEXT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mailing_email_templates_tenant (tenant_id, status),
    INDEX idx_mailing_email_templates_default (tenant_id, is_default),
    CONSTRAINT fk_mailing_email_templates_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_email_templates_created_by
        FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mailing_email_templates_updated_by
        FOREIGN KEY (updated_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_email_campaigns (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NULL,
    name VARCHAR(150) NOT NULL,
    subject VARCHAR(180) NOT NULL,
    filters_json JSON NULL,
    status ENUM('draft', 'queued', 'processing', 'sent', 'partial', 'failed', 'cancelled') NOT NULL DEFAULT 'queued',
    queued_count INT UNSIGNED NOT NULL DEFAULT 0,
    sent_count INT UNSIGNED NOT NULL DEFAULT 0,
    failed_count INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    processed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mailing_email_campaigns_tenant (tenant_id, status, created_at),
    CONSTRAINT fk_mailing_email_campaigns_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_email_campaigns_template
        FOREIGN KEY (template_id) REFERENCES mailing_email_templates(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mailing_email_campaigns_created_by
        FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_opt_outs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NULL,
    email_hash CHAR(64) NOT NULL,
    email_masked VARCHAR(180) NOT NULL,
    reason VARCHAR(255) NULL,
    source ENUM('recipient', 'operator', 'bounce') NOT NULL DEFAULT 'recipient',
    opted_out_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_mailing_opt_out_email (tenant_id, email_hash),
    INDEX idx_mailing_opt_outs_company (tenant_id, company_id),
    CONSTRAINT fk_mailing_opt_outs_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_opt_outs_company
        FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_email_queue (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    campaign_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NULL,
    recipient_email VARCHAR(180) NOT NULL,
    recipient_name VARCHAR(180) NOT NULL,
    subject VARCHAR(180) NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    body_text MEDIUMTEXT NULL,
    opt_out_token CHAR(64) NOT NULL,
    status ENUM('queued', 'sending', 'sent', 'failed', 'skipped', 'opted_out') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(255) NULL,
    message_id VARCHAR(120) NULL,
    next_attempt_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_mailing_email_queue_status (status, next_attempt_at, id),
    INDEX idx_mailing_email_queue_campaign (tenant_id, campaign_id, status),
    INDEX idx_mailing_email_queue_company (tenant_id, company_id),
    UNIQUE KEY uq_mailing_email_queue_campaign_company_email (campaign_id, company_id, recipient_email),
    CONSTRAINT fk_mailing_email_queue_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_email_queue_campaign
        FOREIGN KEY (campaign_id) REFERENCES mailing_email_campaigns(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_email_queue_company
        FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_email_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    campaign_id INT UNSIGNED NULL,
    queue_id INT UNSIGNED NULL,
    company_id INT UNSIGNED NULL,
    event ENUM('queued', 'sent', 'failed', 'skipped', 'opted_out', 'test') NOT NULL,
    status VARCHAR(40) NOT NULL,
    recipient_email_masked VARCHAR(180) NULL,
    message VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mailing_email_logs_tenant (tenant_id, created_at),
    INDEX idx_mailing_email_logs_campaign (tenant_id, campaign_id),
    CONSTRAINT fk_mailing_email_logs_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_mailing_email_logs_campaign
        FOREIGN KEY (campaign_id) REFERENCES mailing_email_campaigns(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mailing_email_logs_queue
        FOREIGN KEY (queue_id) REFERENCES mailing_email_queue(id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_mailing_email_logs_company
        FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
