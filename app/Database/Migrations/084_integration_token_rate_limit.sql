ALTER TABLE tenant_integration_tokens
    ADD COLUMN IF NOT EXISTS rate_limit_max_requests INT UNSIGNED NULL AFTER scope;
