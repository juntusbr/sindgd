-- Phase 15I: webhook_queue para idempotência garantida de eventos bancários
-- UNIQUE (provider, bank_transaction_id) impede dupla aplicação mesmo se o banco reenviar o evento

CREATE TABLE IF NOT EXISTS webhook_queue (
    id                  INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    provider            ENUM('sicoob', 'bb', 'caixa') NOT NULL,
    bank_transaction_id VARCHAR(100)    NOT NULL,
    tenant_id           INT UNSIGNED    NOT NULL,
    raw_payload         MEDIUMTEXT      NOT NULL,
    status              ENUM('pending', 'processed', 'failed', 'ignored') NOT NULL DEFAULT 'pending',
    processed_at        DATETIME        NULL,
    error_message       TEXT            NULL,
    created_at          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_webhook_queue PRIMARY KEY (id),
    CONSTRAINT uq_webhook_queue_provider_txn UNIQUE (provider, bank_transaction_id),
    INDEX idx_webhook_queue_tenant_status (tenant_id, status),
    INDEX idx_webhook_queue_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
