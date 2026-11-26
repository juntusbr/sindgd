SET @drop_users_tenant_fk = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'users'
          AND constraint_name = 'fk_users_tenant'
    ),
    'ALTER TABLE users DROP FOREIGN KEY fk_users_tenant',
    'SELECT 1'
);
PREPARE drop_users_tenant_fk_stmt FROM @drop_users_tenant_fk;
EXECUTE drop_users_tenant_fk_stmt;
DEALLOCATE PREPARE drop_users_tenant_fk_stmt;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS credential_version BIGINT UNSIGNED NOT NULL DEFAULT 1 AFTER status;

SET @add_identity_check = IF(
    NOT EXISTS(
        SELECT 1
        FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'users'
          AND constraint_name = 'chk_users_identity_tenant_scope'
    ),
    'ALTER TABLE users ADD CONSTRAINT chk_users_identity_tenant_scope CHECK ((role = ''super_admin'' AND tenant_id IS NULL) OR (role <> ''super_admin'' AND tenant_id IS NOT NULL))',
    'SELECT 1'
);
PREPARE add_identity_check_stmt FROM @add_identity_check;
EXECUTE add_identity_check_stmt;
DEALLOCATE PREPARE add_identity_check_stmt;

SET @add_users_tenant_fk = IF(
    NOT EXISTS(
        SELECT 1
        FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'users'
          AND constraint_name = 'fk_users_tenant'
    ),
    'ALTER TABLE users ADD CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE RESTRICT ON DELETE RESTRICT',
    'SELECT 1'
);
PREPARE add_users_tenant_fk_stmt FROM @add_users_tenant_fk;
EXECUTE add_users_tenant_fk_stmt;
DEALLOCATE PREPARE add_users_tenant_fk_stmt;

ALTER TABLE user_password_reset_tokens
    ADD COLUMN IF NOT EXISTS purpose VARCHAR(40) NOT NULL DEFAULT 'password_recovery' AFTER token_hash,
    ADD COLUMN IF NOT EXISTS issued_by INT UNSIGNED NULL AFTER purpose;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES (
    'shz.users.reset_password',
    'Redefinir credenciais de usuários via suporte SHZ',
    'shz',
    0
)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    scope = VALUES(scope),
    is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id
FROM permissions
WHERE slug = 'shz.users.reset_password'
ON DUPLICATE KEY UPDATE role = VALUES(role);
