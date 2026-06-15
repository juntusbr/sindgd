-- Migration 074: limites operacionais de envio por tenant/provedor SMTP.

SET @schema := DATABASE();

SET @add_mailing_limit := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE tenant_smtp_settings ADD COLUMN mailing_process_limit INT UNSIGNED NOT NULL DEFAULT 20 AFTER auth_required',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'tenant_smtp_settings'
      AND COLUMN_NAME = 'mailing_process_limit'
);
PREPARE stmt FROM @add_mailing_limit;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @add_boleto_limit := (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE tenant_smtp_settings ADD COLUMN boleto_email_batch_limit INT UNSIGNED NOT NULL DEFAULT 300 AFTER mailing_process_limit',
        'DO 0'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema
      AND TABLE_NAME = 'tenant_smtp_settings'
      AND COLUMN_NAME = 'boleto_email_batch_limit'
);
PREPARE stmt FROM @add_boleto_limit;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
