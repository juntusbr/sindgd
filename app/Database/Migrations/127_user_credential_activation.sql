ALTER TABLE users
    ADD COLUMN credential_activated_at DATETIME NULL DEFAULT NULL AFTER credential_version;

-- Compatibilidade: identidades anteriores à migration continuam utilizáveis.
UPDATE users
SET credential_activated_at = created_at
WHERE credential_activated_at IS NULL;

-- Convites reais ainda não consumidos permanecem no ciclo de onboarding,
-- inclusive quando o link já expirou.
UPDATE users
INNER JOIN user_password_reset_tokens AS tokens ON tokens.user_id = users.id
SET users.credential_activated_at = NULL
WHERE tokens.used_at IS NULL
  AND tokens.purpose IN ('user_invitation', 'tenant_admin_invitation', 'super_admin_invitation');

-- Novos INSERTs legados/diretos continuam representando contas já ativadas; os serviços de
-- convite gravam NULL explicitamente. O DEFAULT é aplicado somente depois do backfill para que
-- bancos existentes preservem created_at, em vez do instante de execução da migration.
ALTER TABLE users
    MODIFY COLUMN credential_activated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER credential_version;
