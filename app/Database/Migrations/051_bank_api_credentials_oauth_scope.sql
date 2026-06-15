-- Migration 051: escopo OAuth2 configurável por credencial bancária.
-- Sicoob e Banco do Brasil podem exigir scopes diferentes por ambiente/produto.

ALTER TABLE bank_api_credentials
    ADD COLUMN IF NOT EXISTS oauth_scope VARCHAR(255) NULL
        COMMENT 'Escopos OAuth2 enviados no client_credentials. NULL usa padrão do provider'
        AFTER token_type;
