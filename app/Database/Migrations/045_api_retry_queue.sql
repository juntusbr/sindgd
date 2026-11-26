-- Phase 15J: Fila de retentativa para falhas 5xx/timeout no registro de boletos via API
-- Escalonamento: 5min -> 15min -> 60min; após max_attempts = exhausted

CREATE TABLE IF NOT EXISTS api_retry_queue (
    id               INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED     NOT NULL,
    boleto_id        INT UNSIGNED     NOT NULL,
    bank_account_id  INT UNSIGNED     NOT NULL,
    operation        ENUM('register', 'cancel') NOT NULL,
    attempt_count    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts     TINYINT UNSIGNED NOT NULL DEFAULT 3,
    next_attempt_at  DATETIME         NOT NULL,
    last_error       TEXT             NULL,
    status           ENUM('pending', 'processing', 'completed', 'exhausted') NOT NULL DEFAULT 'pending',
    created_at       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_api_retry_queue PRIMARY KEY (id),
    INDEX idx_api_retry_pending  (status, next_attempt_at),
    INDEX idx_api_retry_boleto   (boleto_id),
    INDEX idx_api_retry_tenant   (tenant_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
