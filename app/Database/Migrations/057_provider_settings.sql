CREATE TABLE IF NOT EXISTS provider_settings (
    provider      ENUM('sicoob_api','bb_api','caixa_sigcb') NOT NULL,
    enabled       TINYINT(1)   NOT NULL DEFAULT 1,
    portal_url    VARCHAR(500) NULL DEFAULT NULL,
    portal_label  VARCHAR(100) NULL DEFAULT NULL,
    docs_url      VARCHAR(500) NULL DEFAULT NULL,
    updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO provider_settings (provider, enabled, portal_url, portal_label, docs_url) VALUES
    ('bb_api',     1, 'https://developers.bb.com.br/', 'Portal BB Developer', 'https://developers.bb.com.br/docs'),
    ('sicoob_api', 1, 'https://developers.sicoob.com.br/', 'Portal Sicoob Developers', NULL),
    ('caixa_sigcb',  0, NULL, 'Caixa WebService SIGCB', NULL)
ON DUPLICATE KEY UPDATE provider = provider;
