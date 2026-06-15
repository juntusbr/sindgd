ALTER TABLE accountants
    ADD COLUMN IF NOT EXISTS document VARCHAR(20) NULL AFTER tenant_id,
    ADD COLUMN IF NOT EXISTS trade_name VARCHAR(180) NULL AFTER name,
    ADD COLUMN IF NOT EXISTS crc_number VARCHAR(40) NULL AFTER crc,
    ADD COLUMN IF NOT EXISTS crc_status ENUM('active', 'inactive', 'unknown') NOT NULL DEFAULT 'unknown' AFTER crc_number,
    ADD COLUMN IF NOT EXISTS responsible_name VARCHAR(150) NULL AFTER crc_status,
    ADD COLUMN IF NOT EXISTS zip_code VARCHAR(12) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS address VARCHAR(180) NULL AFTER zip_code,
    ADD COLUMN IF NOT EXISTS number VARCHAR(20) NULL AFTER address,
    ADD COLUMN IF NOT EXISTS complement VARCHAR(80) NULL AFTER number,
    ADD COLUMN IF NOT EXISTS district VARCHAR(100) NULL AFTER complement,
    ADD COLUMN IF NOT EXISTS city VARCHAR(100) NULL AFTER district,
    ADD COLUMN IF NOT EXISTS uf CHAR(2) NULL AFTER city,
    ADD COLUMN IF NOT EXISTS status TINYINT(1) NOT NULL DEFAULT 1 AFTER uf,
    ADD COLUMN IF NOT EXISTS notes TEXT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
    ADD INDEX IF NOT EXISTS idx_accountants_status (tenant_id, status),
    ADD INDEX IF NOT EXISTS idx_accountants_document (tenant_id, document),
    ADD INDEX IF NOT EXISTS idx_accountants_crc_number (tenant_id, crc_number);

UPDATE accountants
SET crc_number = COALESCE(NULLIF(crc_number, ''), crc)
WHERE crc_number IS NULL OR crc_number = '';

CREATE TABLE IF NOT EXISTS accountant_contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    accountant_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NULL,
    email VARCHAR(180) NULL,
    phone VARCHAR(30) NULL,
    role VARCHAR(80) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_accountant_contacts_tenant (tenant_id),
    INDEX idx_accountant_contacts_accountant (accountant_id),
    INDEX idx_accountant_contacts_email (tenant_id, email),
    CONSTRAINT fk_accountant_contacts_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_accountant_contacts_accountant
        FOREIGN KEY (accountant_id) REFERENCES accountants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO accountant_contacts (tenant_id, accountant_id, name, email, phone, role, is_primary, status)
SELECT tenant_id, id, responsible_name, email, phone, 'Principal', 1, 1
FROM accountants
WHERE email IS NOT NULL
  AND email <> ''
  AND NOT EXISTS (
      SELECT 1
      FROM accountant_contacts
      WHERE accountant_contacts.accountant_id = accountants.id
        AND accountant_contacts.tenant_id = accountants.tenant_id
        AND accountant_contacts.email = accountants.email
  );

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.feature.escritorios', 'Acessar módulo escritórios', 'tenant', 1),
    ('tenant.escritorios.view', 'Visualizar escritórios de contabilidade', 'tenant', 1),
    ('tenant.escritorios.manage', 'Gerenciar escritórios de contabilidade', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.feature.escritorios', 'tenant.escritorios.view', 'tenant.escritorios.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.escritorios', 'tenant.escritorios.view', 'tenant.escritorios.manage')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'operador_sindicato', id FROM permissions
WHERE slug IN ('tenant.feature.escritorios', 'tenant.escritorios.view')
ON DUPLICATE KEY UPDATE role = VALUES(role);

DELETE rp
FROM role_permissions rp
INNER JOIN permissions p ON p.id = rp.permission_id
WHERE p.slug = 'tenant.feature.accountants';

DELETE FROM permissions
WHERE slug = 'tenant.feature.accountants';

UPDATE tenants
SET features = REPLACE(features, '"accountants"', '"escritorios"')
WHERE features LIKE '%"accountants"%';

UPDATE tenants
SET features = JSON_ARRAY_APPEND(features, '$', 'escritorios')
WHERE JSON_VALID(features)
  AND JSON_CONTAINS(features, JSON_QUOTE('escritorios')) = 0;
