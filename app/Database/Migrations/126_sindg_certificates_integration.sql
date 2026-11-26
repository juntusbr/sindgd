-- Lado consumidor da Direção 2 da integração com o sistema de certificados
-- (SindG consulta, no sistema de certificados de cada tenant, o histórico
-- de certificados emitidos). Ver docs/integrations/certificados-plano.md,
-- seção 3(c), e docs/integrations/certificados-historico.md para o
-- desenho completo e o estado de implementação.
--
-- Diferente de sindg_integration_credential no sistema de certificados
-- (single-tenant, uma linha), aqui é multi-tenant: cada tenant tem sua
-- própria instalação do sistema de certificados, com seu próprio token e
-- URL base — por isso tenant_id direto em cada tabela, análogo ao padrão
-- já usado para credenciais bancárias (bank_api_credentials), mas indexado
-- por tenant_id em vez de passar por uma tabela de "contas" intermediária.

CREATE TABLE IF NOT EXISTS sindg_certificates_credentials (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    base_url VARCHAR(255) NOT NULL COMMENT 'URL base da instalacao do sistema de certificados deste tenant',
    token_enc TEXT NOT NULL COMMENT 'Token emitido pelo sistema de certificados, cifrado via CredentialService (reversivel - precisa ser reapresentado a cada chamada)',
    status ENUM('configured', 'testing', 'active', 'error') NOT NULL DEFAULT 'configured',
    last_error TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sindg_certificates_credentials_tenant (tenant_id),
    CONSTRAINT fk_sindg_certificates_credentials_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sindg_certificates_sync_cursor (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    cursor_updated_at DATETIME NULL COMMENT 'updated_at do ultimo registro processado com sucesso (formato bruto devolvido pelo sistema de certificados)',
    cursor_last_id INT UNSIGNED NULL COMMENT 'id do ultimo registro processado, desempate do cursor',
    last_run_at DATETIME NULL,
    last_run_status VARCHAR(20) NULL COMMENT 'ok | erro | desabilitado',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sindg_certificates_sync_cursor_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Espelho local do historico de certificados (nunca consulta sincrona por
-- linha ao sistema de certificados - risco 8 do plano). external_code casa
-- com companies.external_code do proprio tenant.
CREATE TABLE IF NOT EXISTS sindg_certificates_history_mirror (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    external_code VARCHAR(50) NULL,
    protocolo VARCHAR(60) NULL,
    tipo_processo VARCHAR(100) NOT NULL,
    tipo_processo_label VARCHAR(150) NULL,
    status VARCHAR(50) NOT NULL,
    data_aprovacao DATETIME NULL,
    codigo_verificacao VARCHAR(60) NULL,
    revogado TINYINT(1) NOT NULL DEFAULT 0,
    data_revogacao DATETIME NULL,
    remote_updated_at DATETIME NULL COMMENT 'updated_at devolvido pelo sistema de certificados - so para auditoria, o cursor real vive em sindg_certificates_sync_cursor',
    synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sindg_certificates_history_mirror (tenant_id, codigo_verificacao),
    KEY idx_sindg_certificates_history_mirror_company (tenant_id, external_code),
    CONSTRAINT fk_sindg_certificates_history_mirror_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
