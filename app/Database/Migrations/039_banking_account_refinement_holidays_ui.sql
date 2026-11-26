ALTER TABLE bank_accounts
    MODIFY account_type ENUM('checking', 'investment', 'unused') NOT NULL DEFAULT 'checking',
    ADD COLUMN IF NOT EXISTS boleto_registration_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER boleto_fee;

SET @index_exists := (
    SELECT COUNT(*)
    FROM information_schema.statistics
    WHERE table_schema = DATABASE()
        AND table_name = 'bank_accounts'
        AND index_name = 'idx_bank_accounts_type_registration'
);

SET @create_index_sql := IF(
    @index_exists = 0,
    'ALTER TABLE bank_accounts ADD INDEX idx_bank_accounts_type_registration (tenant_id, account_type, boleto_registration_enabled, status)',
    'SELECT 1'
);

PREPARE create_index_stmt FROM @create_index_sql;
EXECUTE create_index_stmt;
DEALLOCATE PREPARE create_index_stmt;
