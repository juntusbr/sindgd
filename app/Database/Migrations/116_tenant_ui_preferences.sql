CREATE TABLE IF NOT EXISTS tenant_ui_preferences (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    reports_show_indicators TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tenant_ui_preferences_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

INSERT INTO tenant_ui_preferences (tenant_id, reports_show_indicators)
SELECT id, 0
FROM tenants
WHERE id = 13
ON DUPLICATE KEY UPDATE reports_show_indicators = VALUES(reports_show_indicators);
