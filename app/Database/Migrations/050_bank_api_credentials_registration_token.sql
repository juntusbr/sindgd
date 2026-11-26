-- Migration 050: adiciona registration_token_enc (BB Registration Access Token)
-- Usado para geração/renovação de novas credenciais OAuth sem interação manual

ALTER TABLE bank_api_credentials
    ADD COLUMN registration_token_enc TEXT NULL
        COMMENT 'BB Registration Access Token criptografado; usado para renovar credenciais OAuth'
        AFTER app_key_enc;
