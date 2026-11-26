-- Phase 15J: Observabilidade — log de cada chamada à API bancária
-- Payload sanitizado via CredentialService::maskSensitive() antes de inserir

CREATE TABLE IF NOT EXISTS bank_api_logs (
    id               INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED      NOT NULL,
    bank_account_id  INT UNSIGNED      NOT NULL,
    provider         VARCHAR(20)       NOT NULL,
    operation        VARCHAR(50)       NOT NULL,
    boleto_id        INT UNSIGNED      NULL,
    request_payload  MEDIUMTEXT        NULL,
    response_payload MEDIUMTEXT        NULL,
    http_status      SMALLINT UNSIGNED NULL,
    duration_ms      INT UNSIGNED      NULL,
    success          TINYINT(1)        NOT NULL DEFAULT 0,
    error_message    TEXT              NULL,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_bank_api_logs PRIMARY KEY (id),
    INDEX idx_bank_api_logs_tenant  (tenant_id, created_at),
    INDEX idx_bank_api_logs_boleto  (boleto_id),
    INDEX idx_bank_api_logs_account (bank_account_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
