CREATE TABLE IF NOT EXISTS repis_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    default_exercise_year SMALLINT UNSIGNED NOT NULL COMMENT 'Exercício padrão usado na tela REPIS',
    policy JSON NULL COMMENT 'Reservado para políticas operacionais futuras do gatekeeper',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_repis_settings_tenant (tenant_id),
    CONSTRAINT fk_repis_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repis_allowed_company_sizes (
    tenant_id INT UNSIGNED NOT NULL,
    company_size_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, company_size_id),
    CONSTRAINT fk_repis_allowed_sizes_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_repis_allowed_sizes_size FOREIGN KEY (company_size_id) REFERENCES company_sizes(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS repis_authorizations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NOT NULL,
    exercise_year SMALLINT UNSIGNED NOT NULL,
    status ENUM('eligible', 'ineligible') NOT NULL DEFAULT 'ineligible',
    authorization_hash CHAR(64) NOT NULL COMMENT 'Hash interno do snapshot de validação; sem endpoint público nesta fase',
    checked_values JSON NULL COMMENT 'Snapshot dos dados considerados na validação',
    pending_items JSON NULL COMMENT 'Pendências que deixam o contribuinte inapto',
    manual_override TINYINT(1) NOT NULL DEFAULT 0,
    override_reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    overridden_by INT UNSIGNED NULL,
    validated_at TIMESTAMP NULL,
    overridden_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_repis_authorization_company_year (tenant_id, company_id, exercise_year),
    UNIQUE KEY uq_repis_authorization_hash (authorization_hash),
    INDEX idx_repis_authorizations_tenant_status (tenant_id, status),
    CONSTRAINT fk_repis_authorizations_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_repis_authorizations_company FOREIGN KEY (company_id) REFERENCES companies(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_repis_authorizations_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_repis_authorizations_overridden_by FOREIGN KEY (overridden_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO repis_settings (tenant_id, default_exercise_year)
SELECT tenants.id, YEAR(CURRENT_DATE)
FROM tenants
ON DUPLICATE KEY UPDATE default_exercise_year = default_exercise_year;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.repis.view', 'Visualizar REPIS Gatekeeper', 'tenant', 1),
    ('tenant.repis.validate', 'Validar elegibilidade REPIS', 'tenant', 1),
    ('tenant.repis.override', 'Aplicar override manual REPIS', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.repis.view', 'tenant.repis.validate', 'tenant.repis.override')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.repis.view', 'tenant.repis.validate', 'tenant.repis.override')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug = 'tenant.repis.view'
ON DUPLICATE KEY UPDATE role = VALUES(role);
