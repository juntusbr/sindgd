-- Fase 15 (completamento): campo de ambiente (produção/sandbox) nas credenciais API bancárias
ALTER TABLE bank_api_credentials
    ADD COLUMN environment ENUM('sandbox', 'production') NOT NULL DEFAULT 'production'
    AFTER provider;
