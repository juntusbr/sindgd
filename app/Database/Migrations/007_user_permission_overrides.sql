CREATE TABLE IF NOT EXISTS user_permission_overrides (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    is_allowed TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_permission_overrides_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_user_permission_overrides_permission
        FOREIGN KEY (permission_id) REFERENCES permissions(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    UNIQUE KEY uq_user_permission_override (user_id, permission_id),
    INDEX idx_user_permission_overrides_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name) VALUES
    ('users.update', 'Editar usuários'),
    ('users.status.toggle', 'Alternar status de usuários'),
    ('users.reset_password', 'Resetar senha de usuários'),
    ('users.block', 'Bloquear usuários'),
    ('shz.user.permissions.manage', 'Gerenciar permissões de usuários no Hub SHZ')
ON DUPLICATE KEY UPDATE
    name = VALUES(name);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', permissions.id
FROM permissions
WHERE permissions.slug IN (
    'users.update',
    'users.status.toggle',
    'users.reset_password',
    'users.block',
    'shz.user.permissions.manage'
)
ON DUPLICATE KEY UPDATE
    role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', permissions.id
FROM permissions
WHERE permissions.slug IN (
    'users.update',
    'users.status.toggle',
    'users.reset_password',
    'users.block'
)
ON DUPLICATE KEY UPDATE
    role = VALUES(role);
