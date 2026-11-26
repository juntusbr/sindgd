CREATE TABLE IF NOT EXISTS tenants (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    cnpj VARCHAR(18) NOT NULL UNIQUE,
    logo VARCHAR(255) NULL,
    subdominio VARCHAR(80) NOT NULL UNIQUE,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
    MODIFY role ENUM('super_admin', 'admin', 'sindicato', 'contador', 'empresa') NOT NULL DEFAULT 'empresa',
    ADD COLUMN tenant_id INT UNSIGNED NOT NULL AFTER id,
    ADD INDEX idx_users_tenant_id (tenant_id),
    ADD CONSTRAINT fk_users_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

ALTER TABLE companies
    ADD COLUMN tenant_id INT UNSIGNED NOT NULL AFTER id,
    ADD INDEX idx_companies_tenant_id (tenant_id),
    ADD CONSTRAINT fk_companies_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;
