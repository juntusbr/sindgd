<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Support\ContributionAliquot;
use InvalidArgumentException;
use PDO;

final class CsvExportRepository
{
    public const CERTIFICATES_COMPANY_COLUMNS = [
        'ATIVO', 'CODIGO', 'NOME', 'CGC', 'TELEFONE', 'CIDADE_NOME', 'ENDERECO',
        'NUMERO', 'COMPLEMENTO', 'BAIRRO', 'CEP', 'UF', 'EMAIL1', 'EMAIL2', 'EMAIL3',
        'ESCRITORIO', 'ESCRIT_NOME', 'TPEMPRESA', 'TPEMPRESA_DESCRICAO',
    ];

    public const CERTIFICATES_ACCOUNTANT_COLUMNS = [
        'codigo', 'nome', 'fantasia', 'email', 'email2', 'email3', 'endereco',
        'bairro', 'cep', 'cidade', 'cidade_nome', 'uf', 'fone', 'fax', 'responsavel',
    ];

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function companiesBasic(int $tenantId, array $filters = []): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.nome_fantasia, companies.cnpj,
                    companies.phone, companies.email_1, companies.external_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code, regimes.name AS regime_name,
                    company_sizes.acronym AS size_acronym,
                    accountants.name AS accountant_name,
                    companies.status
               FROM companies
          LEFT JOIN cities
                 ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
          LEFT JOIN activities
                 ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
          LEFT JOIN regimes
                 ON regimes.id = companies.regime_id
                AND regimes.tenant_id = companies.tenant_id
          LEFT JOIN company_sizes
                 ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
          LEFT JOIN accountants
                 ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
              {$where}
           ORDER BY companies.razao_social ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            ['Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Status'],
            array_map(static fn (array $row): array => [
                $row['external_code'],
                $row['razao_social'],
                $row['nome_fantasia'],
                $row['cnpj'],
                $row['phone'],
                $row['email_1'],
                $row['city_name'],
                $row['city_uf'],
                $row['cnae_code'],
                $row['regime_name'],
                $row['size_acronym'],
                $row['accountant_name'],
                (int) $row['status'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function accountantsBasic(int $tenantId, array $filters = []): array
    {
        $where = 'WHERE accountants.tenant_id = :tenant_id AND accountants.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND accountants.status = :status';
            $params['status'] = (int) $status;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT accountants.external_code, accountants.name, accountants.trade_name, accountants.document,
                    accountants.crc_number, accountants.crc_status, accountants.responsible_name,
                    accountants.city, accountants.uf, accountants.status,
                    accountants.email, accountants.email_2, accountants.email_3, accountants.phone, accountants.fax
               FROM accountants
              {$where}
           ORDER BY accountants.name ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            ['Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax'],
            array_map(static fn (array $row): array => [
                $row['external_code'],
                $row['name'],
                $row['trade_name'],
                $row['document'],
                $row['crc_number'],
                $row['crc_status'],
                $row['responsible_name'],
                $row['city'],
                $row['uf'],
                (int) $row['status'],
                $row['email'],
                $row['email_2'],
                $row['email_3'],
                $row['phone'],
                $row['fax'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function companiesComplete(int $tenantId, array $filters = []): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.*, cities.name AS city_name, cities.uf AS city_uf, activities.cnae_code,
                    regimes.name AS regime_name, company_sizes.acronym AS size_acronym,
                    accountants.name AS accountant_name, accountants.external_code AS accountant_external_code,
                    GROUP_CONCAT(DISTINCT contribution_types.description ORDER BY contribution_types.description SEPARATOR ' | ') AS contribution_types
               FROM companies
          LEFT JOIN cities
                 ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
          LEFT JOIN activities
                 ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
          LEFT JOIN regimes
                 ON regimes.id = companies.regime_id
                AND regimes.tenant_id = companies.tenant_id
          LEFT JOIN company_sizes
                 ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
          LEFT JOIN accountants
                 ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
          LEFT JOIN company_contribution_types
                 ON company_contribution_types.company_id = companies.id
                AND company_contribution_types.tenant_id = companies.tenant_id
                AND company_contribution_types.status = 1
          LEFT JOIN contribution_types
                 ON contribution_types.id = company_contribution_types.contribution_type_id
                AND contribution_types.tenant_id = companies.tenant_id
              {$where}
           GROUP BY companies.id
           ORDER BY companies.razao_social ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            ['Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone', 'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Escritório Nome', 'Data Cadastro', 'Capital Social', 'REPIS', 'Mala Direta', 'Certificado Bloqueado', 'Tipos de Contribuição', 'Observações', 'Status'],
            array_map(static fn (array $row): array => [
                $row['external_code'],
                $row['razao_social'],
                $row['nome_fantasia'],
                $row['cnpj'],
                $row['ie'],
                $row['nire'],
                $row['phone'],
                $row['email_1'],
                $row['email_2'],
                $row['email_3'],
                $row['zip_code'],
                $row['address'],
                $row['number'],
                $row['district'],
                $row['complement'],
                $row['city_name'],
                $row['city_uf'],
                $row['cnae_code'],
                $row['regime_name'],
                $row['size_acronym'],
                $row['accountant_external_code'],
                $row['accountant_name'],
                $row['registered_at'],
                $row['capital_social'],
                (int) $row['status_repis'],
                (int) $row['direct_mail_enabled'],
                (int) $row['certificate_blocked'],
                $row['contribution_types'],
                $row['notes'],
                (int) $row['status'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function accountantsComplete(int $tenantId, array $filters = []): array
    {
        $where  = 'WHERE accountants.tenant_id = :tenant_id AND accountants.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND accountants.status = :status';
            $params['status'] = (int) $status;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT accountants.*, primary_contact.name AS contact_name, primary_contact.role AS contact_role
               FROM accountants
          LEFT JOIN accountant_contacts primary_contact
                 ON primary_contact.accountant_id = accountants.id
                AND primary_contact.tenant_id = accountants.tenant_id
                AND primary_contact.is_primary = 1
              {$where}
           ORDER BY accountants.name ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            ['Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Responsável RH', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax', 'Contato Principal', 'Cargo Contato', 'Observações'],
            array_map(static fn (array $row): array => [
                $row['external_code'],
                $row['name'],
                $row['trade_name'],
                $row['document'],
                $row['crc_number'],
                $row['crc_status'],
                $row['responsible_name'],
                $row['responsavel_rh'],
                $row['zip_code'],
                $row['address'],
                $row['number'],
                $row['district'],
                $row['complement'],
                $row['city'],
                $row['uf'],
                (int) $row['status'],
                $row['email'],
                $row['email_2'],
                $row['email_3'],
                $row['phone'],
                $row['fax'],
                $row['contact_name'],
                $row['contact_role'],
                $row['notes'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function companiesLegacy(int $tenantId, array $filters = []): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.id, companies.external_code, companies.status, companies.razao_social, companies.cnpj, companies.phone,
                    cities.name AS city_name, cities.uf AS city_uf,
                    companies.address, companies.number, companies.complement, companies.district, companies.zip_code,
                    companies.email_1, companies.email_2, companies.email_3,
                    accountants.id AS accountant_id, accountants.external_code AS accountant_external_code, accountants.name AS accountant_name,
                    regimes.id AS regime_id, regimes.name AS regime_name
               FROM companies
          LEFT JOIN cities
                 ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
          LEFT JOIN accountants
                 ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
          LEFT JOIN regimes
                 ON regimes.id = companies.regime_id
                AND regimes.tenant_id = companies.tenant_id
              {$where}
           ORDER BY companies.razao_social ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            self::CERTIFICATES_COMPANY_COLUMNS,
            array_map(static fn (array $row): array => [
                (int) $row['status'] === 1 ? 'S' : 'N',
                $row['external_code'] ?: $row['id'],
                $row['razao_social'],
                $row['cnpj'],
                $row['phone'],
                $row['city_name'],
                $row['address'],
                $row['number'],
                $row['complement'],
                $row['district'],
                $row['zip_code'],
                $row['city_uf'],
                $row['email_1'],
                $row['email_2'],
                $row['email_3'],
                $row['accountant_external_code'] ?: $row['accountant_id'],
                $row['accountant_name'],
                $row['regime_id'],
                $row['regime_name'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function accountantsLegacy(int $tenantId, array $filters = []): array
    {
        $where  = 'WHERE tenant_id = :tenant_id AND deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = (int) $status;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, external_code, name, trade_name, email, email_2, email_3, address,
                    district, zip_code, city, uf, phone, fax, responsible_name
               FROM accountants
              {$where}
           ORDER BY name ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            self::CERTIFICATES_ACCOUNTANT_COLUMNS,
            array_map(static fn (array $row): array => [
                $row['external_code'] ?: $row['id'],
                $row['name'],
                $row['trade_name'],
                $row['email'],
                $row['email_2'],
                $row['email_3'],
                $row['address'],
                $row['district'],
                $row['zip_code'],
                '',
                $row['city'],
                $row['uf'],
                $row['phone'],
                $row['fax'],
                $row['responsible_name'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function contributionLinks(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.cnpj, companies.razao_social, contribution_types.description, company_contribution_types.status
               FROM company_contribution_types
         INNER JOIN companies
                 ON companies.id = company_contribution_types.company_id
                AND companies.tenant_id = company_contribution_types.tenant_id
         INNER JOIN contribution_types
                 ON contribution_types.id = company_contribution_types.contribution_type_id
                AND contribution_types.tenant_id = company_contribution_types.tenant_id
              WHERE company_contribution_types.tenant_id = :tenant_id
           ORDER BY companies.razao_social ASC, contribution_types.description ASC
              LIMIT 10000"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return [
            ['CNPJ', 'Contribuinte', 'Tipo de Contribuição', 'Status'],
            array_map(static fn (array $row): array => [
                $row['cnpj'],
                $row['razao_social'],
                $row['description'],
                (int) $row['status'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function contributionTypes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT description, periodicity, calculation_strategy, bank_account_id, include_bank_fee, fine_percent,
                    monthly_interest_percent, instruction_1, instruction_2, instruction_3, instruction_4,
                    is_required_for_certificate, status
               FROM contribution_types
              WHERE tenant_id = :tenant_id
           ORDER BY description ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return [
            ['Tipo de Contribuição', 'Periodicidade', 'Cálculo', 'Conta Bancária ID', 'Incluir Tarifa', 'Multa %', 'Juros % Mensal', 'Instrução 1', 'Instrução 2', 'Instrução 3', 'Instrução 4', 'Obrigatório Certificado', 'Status'],
            array_map(static fn (array $row): array => [
                $row['description'],
                $row['periodicity'],
                $row['calculation_strategy'],
                $row['bank_account_id'],
                (int) $row['include_bank_fee'],
                $row['fine_percent'],
                $row['monthly_interest_percent'],
                $row['instruction_1'],
                $row['instruction_2'],
                $row['instruction_3'],
                $row['instruction_4'],
                (int) $row['is_required_for_certificate'],
                (int) $row['status'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function contributionRates(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT contribution_types.description AS type_description, contribution_rates.exercise_year, contribution_rates.version,
                    company_sizes.acronym AS size_acronym, contribution_rates.range_start, contribution_rates.range_end,
                    contribution_rates.aliquot, contribution_rates.add_amount, contribution_rates.min_amount, contribution_rates.max_amount,
                    contribution_rates.decision_date, contribution_rates.standard_due_date, contribution_rates.row_description, contribution_rates.status
               FROM contribution_rates
         INNER JOIN contribution_types
                 ON contribution_types.id = contribution_rates.contribution_type_id
                AND contribution_types.tenant_id = contribution_rates.tenant_id
          LEFT JOIN company_sizes
                 ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
              WHERE contribution_rates.tenant_id = :tenant_id
           ORDER BY contribution_types.description ASC, contribution_rates.exercise_year DESC, contribution_rates.version DESC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return [
            ['Tipo de Contribuição', 'Exercício', 'Versão', 'Porte', 'Faixa Inicial', 'Faixa Final', 'Alíquota %', 'Parcela Adicional', 'Valor Mínimo', 'Valor Máximo', 'Data Decisão', 'Vencimento Padrão', 'Descrição Impressa', 'Status'],
            array_map(static fn (array $row): array => [
                $row['type_description'],
                (int) $row['exercise_year'],
                (int) $row['version'],
                $row['size_acronym'],
                $row['range_start'],
                $row['range_end'],
                ContributionAliquot::fractionToPercentPoints((float) $row['aliquot']),
                $row['add_amount'],
                $row['min_amount'],
                $row['max_amount'],
                $row['decision_date'],
                $row['standard_due_date'],
                $row['row_description'],
                (int) $row['status'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    public function masterData(int $tenantId, string $type, string $status = ''): array
    {
        $config = match ($type) {
            'cidades' => [
                'table' => 'cities',
                'order' => 'name',
                'headers' => ['Cidade', 'UF', 'IBGE', 'Status'],
                'row' => static fn (array $row): array => [$row['name'], $row['uf'], $row['code_ibge'], (int) $row['status']],
            ],
            'cnaes' => [
                'table' => 'activities',
                'order' => 'cnae_code',
                'headers' => ['CNAE', 'Descrição', 'Status'],
                'row' => static fn (array $row): array => [$row['cnae_code'], $row['description'], (int) $row['status']],
            ],
            'regimes' => [
                'table' => 'regimes',
                'order' => 'name',
                'headers' => ['Regime', 'Código', 'Status'],
                'row' => static fn (array $row): array => [$row['name'] ?? '', $row['code'] ?? '', (int) ($row['status'] ?? 0)],
            ],
            'portes' => [
                'table' => 'company_sizes',
                'order' => 'name',
                'headers' => ['Porte', 'Sigla', 'Status'],
                'row' => static fn (array $row): array => [$row['name'], $row['acronym'], (int) $row['status']],
            ],
            default => throw new InvalidArgumentException("Tipo de cadastro base inválido para exportação: {$type}"),
        };

        return $this->exportCadastro(
            $tenantId,
            (string) $config['table'],
            (string) $config['order'],
            $config['headers'],
            $config['row'],
            $status
        );
    }

    /**
     * @param list<string> $headers
     * @param callable(array<string,mixed>): list<mixed> $rowFn
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportCadastro(int $tenantId, string $table, string $orderBy, array $headers, callable $rowFn, string $status): array
    {
        $where  = 'WHERE tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = (int) $status;
        }

        $tableEscaped = preg_replace('/[^a-z_]/', '', $table);
        $orderEscaped = preg_replace('/[^a-z_]/', '', $orderBy);

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT *
               FROM `{$tableEscaped}`
              {$where}
              ORDER BY `{$orderEscaped}` ASC
              LIMIT 10000"
        );
        $statement->execute($params);

        return [
            $headers,
            array_map($rowFn, $statement->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /** @return array{0: string, 1: array<string, int>} */
    private function companyWhere(int $tenantId, array $filters): array
    {
        $where = 'WHERE companies.tenant_id = :tenant_id AND companies.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND companies.status = :status';
            $params['status'] = (int) $status;
        }

        foreach ([
            'city_id' => 'companies.city_id',
            'regime_id' => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
            'accountant_id' => 'companies.id_contador',
            'activity_id' => 'companies.main_activity_id',
        ] as $param => $column) {
            $value = (int) ($filters[$param] ?? 0);
            if ($value > 0) {
                $where .= " AND {$column} = :{$param}";
                $params[$param] = $value;
            }
        }

        $adimplencia = (string) ($filters['adimplencia'] ?? '');
        if ($adimplencia === 'em_dia') {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM boletos b WHERE b.company_id = companies.id AND b.tenant_id = companies.tenant_id AND b.deleted_at IS NULL AND b.status = "open" AND b.due_date < CURDATE())';
        } elseif ($adimplencia === 'inadimplente') {
            $where .= ' AND EXISTS (SELECT 1 FROM boletos b WHERE b.company_id = companies.id AND b.tenant_id = companies.tenant_id AND b.deleted_at IS NULL AND b.status = "open" AND b.due_date < CURDATE())';
        }

        return [$where, $params];
    }
}
