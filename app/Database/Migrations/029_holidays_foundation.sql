CREATE TABLE IF NOT EXISTS holidays (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NULL COMMENT 'NULL para feriados nacionais globais',
    city_id INT UNSIGNED NULL COMMENT 'Cidade interna do tenant para feriados municipais',
    name VARCHAR(150) NOT NULL,
    holiday_date DATE NOT NULL,
    scope ENUM('national', 'municipal') NOT NULL,
    source VARCHAR(60) NOT NULL DEFAULT 'manual',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_holidays_date_scope (holiday_date, scope),
    INDEX idx_holidays_tenant_city_date (tenant_id, city_id, holiday_date),
    CONSTRAINT fk_holidays_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_holidays_city FOREIGN KEY (city_id) REFERENCES cities(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
