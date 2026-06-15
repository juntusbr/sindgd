CREATE TABLE IF NOT EXISTS banks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    code_febraban CHAR(3) NOT NULL COMMENT 'Código FEBRABAN do banco, ex: 001, 104, 756',
    name VARCHAR(150) NOT NULL COMMENT 'Nome oficial da instituição financeira',
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_banks_tenant_febraban (tenant_id, code_febraban),
    INDEX idx_banks_tenant (tenant_id),
    CONSTRAINT fk_banks_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_branches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    bank_id INT UNSIGNED NOT NULL,
    code VARCHAR(20) NOT NULL COMMENT 'Número da agência',
    digit VARCHAR(5) NOT NULL DEFAULT '' COMMENT 'Dígito verificador da agência',
    name VARCHAR(150) NOT NULL COMMENT 'Nome ou identificação da unidade bancária',
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_branches_tenant_bank_code_digit (tenant_id, bank_id, code, digit),
    INDEX idx_bank_branches_tenant (tenant_id),
    INDEX idx_bank_branches_bank (bank_id),
    CONSTRAINT fk_bank_branches_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bank_branches_bank FOREIGN KEY (bank_id) REFERENCES banks(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL,
    number VARCHAR(30) NOT NULL COMMENT 'Número da conta corrente ou investimento',
    digit VARCHAR(5) NOT NULL DEFAULT '' COMMENT 'Dígito verificador da conta',
    account_type ENUM('checking', 'investment') NOT NULL DEFAULT 'checking',
    agreement_code VARCHAR(60) NULL COMMENT 'Convênio, código do cedente ou beneficiário bancário',
    purpose VARCHAR(120) NOT NULL COMMENT 'Finalidade da conta: Sindical, Assistencial, REPIS ou Outras',
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_accounts_tenant_branch_number_digit (tenant_id, branch_id, number, digit),
    INDEX idx_bank_accounts_tenant (tenant_id),
    INDEX idx_bank_accounts_branch (branch_id),
    CONSTRAINT fk_bank_accounts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_bank_accounts_branch FOREIGN KEY (branch_id) REFERENCES bank_branches(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
