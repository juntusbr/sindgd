ALTER TABLE accountants
    ADD COLUMN tenant_id INT UNSIGNED NULL AFTER id,
    ADD INDEX idx_accountants_tenant_id (tenant_id),
    ADD UNIQUE KEY uq_accountants_tenant_crc (tenant_id, crc),
    ADD CONSTRAINT fk_accountants_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;
