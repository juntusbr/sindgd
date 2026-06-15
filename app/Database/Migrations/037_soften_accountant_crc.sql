SET @drop_accountants_crc_unique = (
    SELECT IF(
        EXISTS (
            SELECT 1
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'accountants'
              AND index_name = 'uq_accountants_tenant_crc'
        ),
        'ALTER TABLE accountants DROP INDEX uq_accountants_tenant_crc',
        'SELECT 1'
    )
);
PREPARE stmt FROM @drop_accountants_crc_unique;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE accountants
    MODIFY crc VARCHAR(30) NULL,
    MODIFY crc_number VARCHAR(40) NULL;

UPDATE accountants
SET crc = NULL
WHERE crc IS NOT NULL AND TRIM(crc) = '';

UPDATE accountants
SET crc_number = NULL
WHERE crc_number IS NOT NULL AND TRIM(crc_number) = '';

SET @add_accountants_crc_number_index = (
    SELECT IF(
        EXISTS (
            SELECT 1
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'accountants'
              AND index_name = 'idx_accountants_crc_number'
        ),
        'SELECT 1',
        'CREATE INDEX idx_accountants_crc_number ON accountants (tenant_id, crc_number)'
    )
);
PREPARE stmt FROM @add_accountants_crc_number_index;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
