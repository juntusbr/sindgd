ALTER TABLE companies
    ADD COLUMN IF NOT EXISTS city_id INT UNSIGNED NULL AFTER status_repis,
    ADD COLUMN IF NOT EXISTS regime_id INT UNSIGNED NULL AFTER city_id,
    ADD COLUMN IF NOT EXISTS company_size_id INT UNSIGNED NULL AFTER regime_id,
    ADD COLUMN IF NOT EXISTS main_activity_id INT UNSIGNED NULL AFTER company_size_id,
    ADD COLUMN IF NOT EXISTS capital_social DECIMAL(14,2) NULL AFTER main_activity_id,
    ADD COLUMN IF NOT EXISTS quality_flags JSON NULL AFTER capital_social,
    ADD COLUMN IF NOT EXISTS certificate_blocked TINYINT(1) NOT NULL DEFAULT 0 AFTER quality_flags,
    ADD COLUMN IF NOT EXISTS status TINYINT(1) NOT NULL DEFAULT 1 AFTER certificate_blocked,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
    ADD INDEX IF NOT EXISTS idx_companies_city (city_id),
    ADD INDEX IF NOT EXISTS idx_companies_regime (regime_id),
    ADD INDEX IF NOT EXISTS idx_companies_company_size (company_size_id),
    ADD INDEX IF NOT EXISTS idx_companies_main_activity (main_activity_id),
    ADD INDEX IF NOT EXISTS idx_companies_status (tenant_id, status);

DROP INDEX IF EXISTS cnpj ON companies;
CREATE UNIQUE INDEX IF NOT EXISTS uq_companies_tenant_cnpj ON companies (tenant_id, cnpj);

ALTER TABLE companies
    ADD CONSTRAINT fk_companies_city
        FOREIGN KEY (city_id) REFERENCES cities(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT fk_companies_regime
        FOREIGN KEY (regime_id) REFERENCES regimes(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT fk_companies_company_size
        FOREIGN KEY (company_size_id) REFERENCES company_sizes(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT fk_companies_main_activity
        FOREIGN KEY (main_activity_id) REFERENCES activities(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS company_activities (
    company_id INT UNSIGNED NOT NULL,
    activity_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, activity_id),
    INDEX idx_company_activities_tenant (tenant_id),
    INDEX idx_company_activities_activity (activity_id),
    CONSTRAINT fk_company_activities_company
        FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_company_activities_activity
        FOREIGN KEY (activity_id) REFERENCES activities(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_company_activities_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS company_contribution_types (
    company_id INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, contribution_type_id),
    INDEX idx_company_contribution_types_tenant (tenant_id),
    INDEX idx_company_contribution_types_type (contribution_type_id),
    CONSTRAINT fk_company_contribution_types_company
        FOREIGN KEY (company_id) REFERENCES companies(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_company_contribution_types_type
        FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_company_contribution_types_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE companies
SET quality_flags = JSON_OBJECT(
        'legacy_pending_review', TRUE,
        'missing_city_id', city_id IS NULL,
        'missing_regime_id', regime_id IS NULL,
        'missing_company_size_id', company_size_id IS NULL,
        'missing_main_activity_id', main_activity_id IS NULL,
        'missing_capital_social', capital_social IS NULL
    ),
    certificate_blocked = 1
WHERE city_id IS NULL
   OR regime_id IS NULL
   OR company_size_id IS NULL
   OR main_activity_id IS NULL
   OR capital_social IS NULL;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.contribuintes.view', 'Visualizar cadastro de contribuintes', 'tenant', 1),
    ('tenant.contribuintes.manage', 'Gerenciar cadastro de contribuintes', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.contribuintes.view', 'tenant.contribuintes.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.contribuintes.view', 'tenant.contribuintes.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug = 'tenant.contribuintes.view'
ON DUPLICATE KEY UPDATE role = VALUES(role);
