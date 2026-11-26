ALTER TABLE provider_settings
    MODIFY provider ENUM('sicoob_api', 'bb_api', 'caixa_api', 'caixa_sigcb') NOT NULL;

UPDATE provider_settings
SET provider = 'caixa_sigcb',
    portal_label = COALESCE(portal_label, 'Caixa WebService SIGCB')
WHERE provider = 'caixa_api';

INSERT INTO provider_settings (provider, enabled, portal_url, portal_label, docs_url)
VALUES ('caixa_sigcb', 0, NULL, 'Caixa WebService SIGCB', NULL)
ON DUPLICATE KEY UPDATE
    portal_label = COALESCE(portal_label, VALUES(portal_label));

ALTER TABLE provider_settings
    MODIFY provider ENUM('sicoob_api', 'bb_api', 'caixa_sigcb') NOT NULL;

ALTER TABLE bank_api_credentials
    MODIFY provider ENUM('sicoob_api', 'bb_api', 'caixa_api', 'caixa_sigcb') NOT NULL;

UPDATE bank_api_credentials
SET provider = 'caixa_sigcb'
WHERE provider = 'caixa_api';

ALTER TABLE bank_api_credentials
    MODIFY provider ENUM('sicoob_api', 'bb_api', 'caixa_sigcb') NOT NULL;
