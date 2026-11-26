CREATE TABLE IF NOT EXISTS security_rate_limits (
    bucket_hash       CHAR(64) PRIMARY KEY,
    action            VARCHAR(80) NOT NULL,
    actor_id          INT UNSIGNED NULL,
    tenant_id         INT UNSIGNED NULL,
    window_started_at DATETIME NOT NULL,
    attempts          INT UNSIGNED NOT NULL DEFAULT 0,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_security_rate_limits_action_window (action, window_started_at),
    INDEX idx_security_rate_limits_actor_window (actor_id, window_started_at),
    INDEX idx_security_rate_limits_tenant_window (tenant_id, window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
