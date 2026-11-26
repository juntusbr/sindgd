-- Outbox dedicada a mensagens de autenticação. O payload contém o bearer
-- criptografado com APP_ENCRYPTION_KEY e é apagado após envio/expiração.
CREATE TABLE IF NOT EXISTS auth_email_outbox (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    message_key       CHAR(64) NOT NULL,
    kind              VARCHAR(40) NOT NULL,
    user_id           INT UNSIGNED NOT NULL,
    reset_token_id    INT UNSIGNED NULL,
    subject_hash      CHAR(64) NOT NULL,
    correlation_id    CHAR(32) NOT NULL,
    payload_enc       MEDIUMTEXT NULL,
    status            VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    available_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    claimed_at        DATETIME NULL,
    sent_at           DATETIME NULL,
    last_error_code   VARCHAR(80) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_auth_email_outbox_message_key (message_key),
    INDEX idx_auth_email_outbox_pending (status, available_at, id),
    INDEX idx_auth_email_outbox_user_kind (user_id, kind, created_at),
    INDEX idx_auth_email_outbox_token (reset_token_id),
    CONSTRAINT fk_auth_email_outbox_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_auth_email_outbox_token
        FOREIGN KEY (reset_token_id) REFERENCES user_password_reset_tokens(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Uma linha de lock por dimensão serializa contagem e inclusão de eventos em
-- todos os nós que compartilham o banco. Os eventos permitem janela realmente
-- deslizante, em vez de um contador que zera na borda de uma janela fixa.
CREATE TABLE IF NOT EXISTS security_rate_limit_locks (
    bucket_hash CHAR(64) PRIMARY KEY,
    action      VARCHAR(80) NOT NULL,
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_rate_limit_events (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket_hash CHAR(64) NOT NULL,
    action      VARCHAR(80) NOT NULL,
    created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX idx_security_rate_events_bucket_time (bucket_hash, created_at),
    INDEX idx_security_rate_events_action_time (action, created_at),
    CONSTRAINT fk_security_rate_events_bucket
        FOREIGN KEY (bucket_hash) REFERENCES security_rate_limit_locks(bucket_hash) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auditoria própria para rotas anônimas: nenhum e-mail ou IP em claro.
CREATE TABLE IF NOT EXISTS anonymous_security_events (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action            VARCHAR(80) NOT NULL,
    correlation_id    CHAR(32) NOT NULL,
    subject_hash      CHAR(64) NOT NULL,
    client_ip_hash    CHAR(64) NOT NULL,
    result            VARCHAR(40) NOT NULL,
    reason            VARCHAR(80) NOT NULL,
    related_user_id   INT UNSIGNED NULL,
    queue_id          BIGINT UNSIGNED NULL,
    metadata          JSON NULL,
    created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX idx_anonymous_security_action_time (action, created_at),
    INDEX idx_anonymous_security_subject_time (subject_hash, created_at),
    INDEX idx_anonymous_security_ip_time (client_ip_hash, created_at),
    INDEX idx_anonymous_security_correlation (correlation_id),
    CONSTRAINT fk_anonymous_security_user
        FOREIGN KEY (related_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_anonymous_security_queue
        FOREIGN KEY (queue_id) REFERENCES auth_email_outbox(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
