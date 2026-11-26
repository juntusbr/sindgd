SET @fk_name := (
    SELECT CONSTRAINT_NAME
    FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'accountant_id'
      AND REFERENCED_TABLE_NAME = 'accountants'
    LIMIT 1
);

SET @drop_fk_sql := IF(
    @fk_name IS NULL,
    'SELECT 1',
    CONCAT('ALTER TABLE users DROP FOREIGN KEY ', @fk_name)
);
PREPARE drop_fk_stmt FROM @drop_fk_sql;
EXECUTE drop_fk_stmt;
DEALLOCATE PREPARE drop_fk_stmt;

SET @index_name := (
    SELECT INDEX_NAME
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'accountant_id'
      AND INDEX_NAME = 'idx_users_accountant_id'
    LIMIT 1
);

SET @drop_index_sql := IF(
    @index_name IS NULL,
    'SELECT 1',
    'ALTER TABLE users DROP INDEX idx_users_accountant_id'
);
PREPARE drop_index_stmt FROM @drop_index_sql;
EXECUTE drop_index_stmt;
DEALLOCATE PREPARE drop_index_stmt;

ALTER TABLE users DROP COLUMN IF EXISTS accountant_id;
