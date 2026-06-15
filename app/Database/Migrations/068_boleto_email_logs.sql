CREATE TABLE IF NOT EXISTS boleto_email_logs (
    id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    tenant_id     INT UNSIGNED     NOT NULL,
    boleto_id     BIGINT UNSIGNED  NOT NULL,
    user_id       INT UNSIGNED     NOT NULL DEFAULT 0,
    recipient_email_masked VARCHAR(255) NOT NULL DEFAULT '',
    recipient_name        VARCHAR(255) NOT NULL DEFAULT '',
    subject               VARCHAR(255) NOT NULL DEFAULT '',
    status        ENUM('sent', 'failed') NOT NULL DEFAULT 'sent',
    error_message TEXT             NULL,
    message_id    VARCHAR(255)     NULL,
    created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_tenant_boleto (tenant_id, boleto_id),
    INDEX idx_tenant_created (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
