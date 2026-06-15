CREATE TABLE IF NOT EXISTS contribution_types (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    code VARCHAR(20) NOT NULL COMMENT 'Código operacional do tipo de contribuição, ex: SIND, ASSIST, REPIS',
    description VARCHAR(180) NOT NULL COMMENT 'Descrição exibida nos cálculos, guias e certificados',
    bank_account_id INT UNSIGNED NOT NULL COMMENT 'Conta bancária do tenant usada para arrecadação deste tipo',
    periodicity ENUM('monthly', 'annual', 'single') NOT NULL DEFAULT 'annual' COMMENT 'Periodicidade operacional: monthly, annual ou single',
    is_required_for_certificate TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Quando ativo, a adimplência deste tipo será exigida para certificados',
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_contribution_types_tenant_code (tenant_id, code),
    INDEX idx_contribution_types_tenant (tenant_id),
    INDEX idx_contribution_types_bank_account (bank_account_id),
    CONSTRAINT fk_contribution_types_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_contribution_types_bank_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contribution_type_regimes (
    contribution_type_id INT UNSIGNED NOT NULL,
    regime_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contribution_type_id, regime_id),
    INDEX idx_ctr_tenant (tenant_id),
    INDEX idx_ctr_regime (regime_id),
    CONSTRAINT fk_ctr_contribution_type FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ctr_regime FOREIGN KEY (regime_id) REFERENCES regimes(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_ctr_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contribution_type_company_sizes (
    contribution_type_id INT UNSIGNED NOT NULL,
    company_size_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (contribution_type_id, company_size_id),
    INDEX idx_ctcs_tenant (tenant_id),
    INDEX idx_ctcs_company_size (company_size_id),
    CONSTRAINT fk_ctcs_contribution_type FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_ctcs_company_size FOREIGN KEY (company_size_id) REFERENCES company_sizes(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_ctcs_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contribution_rates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL,
    exercise_year SMALLINT UNSIGNED NOT NULL COMMENT 'Exercício financeiro da tabela de valores',
    range_start DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Capital social inicial da faixa',
    range_end DECIMAL(14,2) NULL COMMENT 'Capital social final da faixa; NULL indica sem teto',
    aliquot DECIMAL(10,6) NOT NULL DEFAULT 0.000000 COMMENT 'Alíquota aplicada ao capital social',
    add_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Parcela adicional da fórmula de cálculo',
    min_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'Valor mínimo de cobrança',
    max_amount DECIMAL(14,2) NULL COMMENT 'Valor máximo de cobrança; NULL indica sem limite',
    version INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Versão da tabela para preservar histórico jurídico',
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_contribution_rates_tenant (tenant_id),
    INDEX idx_contribution_rates_type_year_version (contribution_type_id, exercise_year, version),
    CONSTRAINT fk_contribution_rates_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_contribution_rates_type FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
