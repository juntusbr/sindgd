-- Migration 049: adiciona app_key_enc (BB gw-dev-app-key) e token_type (oauth2 | static)
-- token_type = 'static': sandbox que entrega Bearer pronto (ex.: Sicoob sandbox)
-- token_type = 'oauth2': fluxo normal client_credentials (padrão)

ALTER TABLE bank_api_credentials
    ADD COLUMN app_key_enc TEXT NULL
        COMMENT 'BB gw-dev-app-key criptografado; quando NULL usa client_id_enc'
        AFTER client_secret_enc,
    ADD COLUMN token_type ENUM('oauth2', 'static') NOT NULL DEFAULT 'oauth2'
        COMMENT 'oauth2 = fluxo client_credentials; static = Bearer pré-emitido pelo sandbox'
        AFTER token_expires_at;
