-- Migration 033: Conciliação de divergências de retorno bancário CNAB.
-- Permite resolver manualmente itens divergentes com auditoria, sem reprocessar o arquivo inteiro.

ALTER TABLE cnab_return_items
    ADD COLUMN resolution_status ENUM('pending', 'resolved', 'ignored') NOT NULL DEFAULT 'pending' AFTER message,
    ADD COLUMN resolved_boleto_id INT UNSIGNED NULL AFTER resolution_status,
    ADD COLUMN resolution_action VARCHAR(40) NULL AFTER resolved_boleto_id,
    ADD COLUMN resolution_reason VARCHAR(255) NULL AFTER resolution_action,
    ADD COLUMN resolved_by INT UNSIGNED NULL AFTER resolution_reason,
    ADD COLUMN resolved_at TIMESTAMP NULL AFTER resolved_by,
    ADD INDEX idx_cnab_return_items_resolution (tenant_id, status, resolution_status),
    ADD INDEX idx_cnab_return_items_resolved_boleto (resolved_boleto_id),
    ADD CONSTRAINT fk_cnab_return_items_resolved_boleto FOREIGN KEY (resolved_boleto_id) REFERENCES boletos(id) ON UPDATE CASCADE ON DELETE SET NULL,
    ADD CONSTRAINT fk_cnab_return_items_resolved_by FOREIGN KEY (resolved_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL;

UPDATE cnab_return_items
SET resolution_status = CASE
    WHEN status = 'divergent' THEN 'pending'
    WHEN status = 'ignored' THEN 'ignored'
    ELSE 'resolved'
END
WHERE resolution_status = 'pending';

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.boletos.reconcile', 'Conciliar divergências CNAB de boletos', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug = 'tenant.boletos.reconcile'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.boletos.reconcile'
ON DUPLICATE KEY UPDATE role = VALUES(role);
