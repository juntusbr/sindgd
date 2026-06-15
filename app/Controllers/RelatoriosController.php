<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class RelatoriosController extends Controller
{
    private const LIMIT_LIST = 500;
    private const LIMIT_EXPORT = 10000;

    #[OA\Get(
        path: '/api/relatorios/form-data',
        operationId: 'relatoriosFormData',
        summary: 'Filtros e metadados para os relatorios',
        tags: ['Relatorios'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'years, contribution_types, cities, activities, regimes, company_sizes, accountants.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function formData(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);

            $this->respond(true, [
                'years' => $this->years($tenantId),
                'contribution_types' => $this->options('contribution_types', 'description', $tenantId),
                'cities' => $this->cityOptions($tenantId),
                'activities' => $this->activityOptions($tenantId),
                'regimes' => $this->options('regimes', 'name', $tenantId),
                'company_sizes' => $this->sizeOptions($tenantId),
                'accountants' => $this->options('accountants', 'name', $tenantId),
                'can_export' => $this->hasPermission(Permissions::TENANT_RELATORIOS_EXPORT, $user),
            ], 'Filtros de relatórios carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar filtros de relatórios', $exception);
            $this->respond(false, [], 'Não foi possível carregar os filtros.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/financial',
        operationId: 'relatoriosFinancial',
        summary: 'Relatorio financeiro de boletos (ate 500 linhas)',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activity_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id',            in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id',      in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'payment_mode',         in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['analytic', 'synthetic'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Relatorio financeiro retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function financial(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->financialWhere($tenantId, $filters);

            $pdo = Database::getInstance()->getConnection();
            $cards = $this->financialCards($pdo, $where, $params);
            $statement = $pdo->prepare(
                $this->financialSelect() . "
                 {$this->financialFrom()}
                 {$where}
                 ORDER BY boletos.due_date DESC, boletos.id DESC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, [
                'cards' => $cards,
                'rows' => $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user),
            ], 'Extrato financeiro carregado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar extrato financeiro', $exception);
            $this->respond(false, [], 'Não foi possível carregar o extrato financeiro.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/payments',
        operationId: 'relatoriosPayments',
        summary: 'Relatorio de pagamentos registrados',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'payment_mode',         in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['analytic', 'synthetic'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Relatorio de pagamentos retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function payments(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $mode = $this->paymentMode();
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare($this->paymentsSql($where, $mode, self::LIMIT_LIST));
            $statement->execute($params);

            $this->respond(true, [
                'mode' => $mode,
                'rows' => $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user),
            ], 'Contribuições pagas carregadas.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de contribuições pagas', $exception);
            $this->respond(false, [], 'Não foi possível carregar as contribuições pagas.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/open',
        operationId: 'relatoriosOpen',
        summary: 'Relatorio de boletos em aberto',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'open_mode',            in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['analytic', 'synthetic'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Relatorio de abertos retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function open(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $mode = $this->openMode();
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare($this->openSql($where, $mode, self::LIMIT_LIST));
            $statement->execute($params);

            $this->respond(true, [
                'mode' => $mode,
                'rows' => $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user),
            ], 'Contribuições em aberto carregadas.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de contribuições em aberto', $exception);
            $this->respond(false, [], 'Não foi possível carregar as contribuições em aberto.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/overdue',
        operationId: 'relatoriosOverdue',
        summary: 'Relatorio de inadimplencia',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Inadimplentes retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function overdue(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            [$where, $params] = $this->financialWhere($tenantId, $this->filters());
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    companies.id AS company_id,
                    companies.razao_social,
                    companies.cnpj,
                    COUNT(*) AS boletos_vencidos,
                    MIN(boletos.due_date) AS vencimento_mais_antigo,
                    GROUP_CONCAT(DISTINCT contribution_types.description ORDER BY contribution_types.description SEPARATOR ', ') AS tipos,
                    SUM({$this->balanceExpression()}) AS valor_vencido
                 {$this->financialFrom()}
                 {$where}
                    AND boletos.status IN ('open', 'partial')
                    AND boletos.due_date < CURDATE()
                 GROUP BY companies.id, companies.razao_social, companies.cnpj
                 ORDER BY valor_vencido DESC, vencimento_mais_antigo ASC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user), 'Inadimplência carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de inadimplência', $exception);
            $this->respond(false, [], 'Não foi possível carregar a inadimplência.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/by-dimension',
        operationId: 'relatoriosByDimension',
        summary: 'Relatorio agrupado por dimensao (tipo, cidade, escritorio, regime, porte, atividade)',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'dimension',            in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['type', 'city', 'accountant', 'regime', 'size', 'activity'])),
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Relatorio agrupado retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function byDimension(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $dimension = $this->dimension();
            [$where, $params] = $this->financialWhere($tenantId, $this->filters());
            if ($dimension === 'type') {
                $statement = Database::getInstance()->getConnection()->prepare(
                    "SELECT
                        COALESCE(contribution_types.description, 'Sem tipo') AS label,
                        boletos.exercise_year,
                        COUNT(DISTINCT companies.id) AS contribuintes_total,
                        SUM(CASE WHEN boletos.status <> 'cancelled' THEN boletos.amount_original ELSE 0 END) AS valor_liquido,
                        SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido
                     {$this->financialFrom()}
                     {$where}
                     GROUP BY contribution_types.id, contribution_types.description, boletos.exercise_year
                     ORDER BY boletos.exercise_year DESC, label ASC
                     LIMIT " . self::LIMIT_LIST
                );
            } else {
                $label = $this->dimensionLabel($dimension);
                $statement = Database::getInstance()->getConnection()->prepare(
                    "SELECT
                        {$label} AS label,
                        COUNT(*) AS boletos_total,
                        SUM(CASE WHEN boletos.status <> 'cancelled' THEN 1 ELSE 0 END) AS boletos_emitidos,
                        SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                        SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                        SUM(CASE WHEN boletos.status <> 'cancelled' THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                        SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                        SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END) AS valor_em_aberto,
                        SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN {$this->balanceExpression()} ELSE 0 END) AS valor_vencido
                     {$this->financialFrom()}
                     {$where}
                     GROUP BY label
                     ORDER BY valor_previsto DESC, label ASC
                     LIMIT " . self::LIMIT_LIST
                );
            }
            $statement->execute($params);

            $this->respond(true, [
                'dimension' => $dimension,
                'rows' => array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)),
            ], 'Consolidação carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar consolidação por dimensão', $exception);
            $this->respond(false, [], 'Não foi possível carregar a consolidação.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/contribuintes',
        operationId: 'relatoriosContribuintes',
        summary: 'Relatorio cadastral de contribuintes',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'activity_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id',            in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id',      in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'registration_status',  in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status_repis',         in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'direct_mail_enabled',  in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'registered_from',      in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'registered_to',        in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_order',        in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Contribuintes retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function contribuintes(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->companyWhere($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    companies.id,
                    companies.razao_social,
                    companies.nome_fantasia,
                    companies.cnpj,
                    companies.phone,
                    companies.email_1,
                    companies.registered_at,
                    companies.cancelled_at,
                    companies.direct_mail_enabled,
                    companies.status_repis,
                    companies.status,
                    cities.name AS city_name,
                    cities.uf AS city_uf,
                    activities.cnae_code,
                    activities.description AS activity_description,
                    regimes.name AS regime_name,
                    company_sizes.acronym AS company_size_acronym,
                    accountants.name AS accountant_name
                 FROM companies
                 LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
                 LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
                 LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
                 LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
                 LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
                 {$where}
                 ORDER BY {$this->companyOrder($filters)}
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user), 'Contribuintes carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de contribuintes', $exception);
            $this->respond(false, [], 'Não foi possível carregar os contribuintes.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/escritorios',
        operationId: 'relatoriosEscritorios',
        summary: 'Relatorio de escritorios de contabilidade',
        tags: ['Relatorios'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Escritorios retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function escritorios(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $where = 'WHERE accountants.tenant_id = :tenant_id';
            $params = ['tenant_id' => $tenantId];

            if ($filters['registration_status'] !== '') {
                $where .= ' AND accountants.status = :accountant_status';
                $params['accountant_status'] = $filters['registration_status'];
            }

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    accountants.id,
                    accountants.name,
                    accountants.trade_name,
                    accountants.document,
                    accountants.crc_number,
                    accountants.crc_status,
                    accountants.responsible_name,
                    accountants.responsavel_rh,
                    accountants.city,
                    accountants.uf,
                    accountants.status,
                    primary_contact.email AS primary_email,
                    primary_contact.phone AS primary_phone,
                    COUNT(companies.id) AS total_contribuintes,
                    SUM(CASE WHEN companies.status = 1 THEN 1 ELSE 0 END) AS contribuintes_ativos,
                    SUM(CASE WHEN companies.status_repis = 1 THEN 1 ELSE 0 END) AS contribuintes_repis
                 FROM accountants
                 LEFT JOIN accountant_contacts primary_contact ON primary_contact.accountant_id = accountants.id
                    AND primary_contact.tenant_id = accountants.tenant_id
                    AND primary_contact.is_primary = 1
                 LEFT JOIN companies ON companies.id_contador = accountants.id
                    AND companies.tenant_id = accountants.tenant_id
                 {$where}
                 GROUP BY accountants.id, primary_contact.email, primary_contact.phone
                 ORDER BY accountants.name ASC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user), 'Escritórios carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de escritórios', $exception);
            $this->respond(false, [], 'Não foi possível carregar os escritórios.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/master-data',
        operationId: 'relatoriosMasterData',
        summary: 'Relatorio de dados cadastrais (cidades, atividades, regimes, portes)',
        tags: ['Relatorios'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Dados cadastrais retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterData(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $pdo = Database::getInstance()->getConnection();

            $this->respond(true, [
                'cities' => $this->countByStatus($pdo, 'cities', $tenantId),
                'activities' => $this->countByStatus($pdo, 'activities', $tenantId),
                'regimes' => $this->countByStatus($pdo, 'regimes', $tenantId),
                'company_sizes' => $this->countByStatus($pdo, 'company_sizes', $tenantId),
                'contribution_types' => $this->countByStatus($pdo, 'contribution_types', $tenantId),
                'bank_accounts' => $this->countByStatus($pdo, 'bank_accounts', $tenantId),
            ], 'Resumo de cadastros base carregado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar resumo de cadastros base', $exception);
            $this->respond(false, [], 'Não foi possível carregar o resumo de cadastros base.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/repis-protocols',
        operationId: 'relatoriosRepisProtocols',
        summary: 'Relatorio de protocolos REPIS emitidos',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',       in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status_repis',  in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Protocolos REPIS retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function repisProtocols(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->companyFilterConditions($tenantId, $filters, 'repis_authorizations');

            if ($filters['exercise_year'] > 0) {
                $where .= ' AND repis_authorizations.exercise_year = :exercise_year';
                $params['exercise_year'] = $filters['exercise_year'];
            }

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    repis_authorizations.id,
                    repis_authorizations.exercise_year,
                    repis_authorizations.status,
                    repis_authorizations.authorization_hash,
                    repis_authorizations.validated_at,
                    repis_authorizations.manual_override,
                    repis_authorizations.overridden_at,
                    companies.razao_social,
                    companies.cnpj,
                    cities.name AS city_name,
                    cities.uf AS city_uf,
                    activities.cnae_code,
                    accountants.name AS accountant_name
                 FROM repis_authorizations
                 INNER JOIN companies ON companies.id = repis_authorizations.company_id
                    AND companies.tenant_id = repis_authorizations.tenant_id
                 LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
                 LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
                 LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
                 {$where}
                 ORDER BY repis_authorizations.validated_at DESC, repis_authorizations.id DESC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user), 'Protocolos REPIS carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar protocolos REPIS', $exception);
            $this->respond(false, [], 'Não foi possível carregar os protocolos REPIS.', 500);
        }
    }

    #[OA\Get(
        path: '/api/relatorios/export',
        operationId: 'relatoriosExport',
        summary: 'Exportar relatorio em CSV',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'report', in: 'query', required: true,
                schema: new OA\Schema(type: 'string', enum: ['financial', 'payments', 'open', 'overdue', 'contribuintes', 'escritorios', 'master_data', 'repis_protocols'])),
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV do relatorio.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function export(): void
    {
        $user = $this->requireExportAccess(true);

        if ($user === null) {
            return;
        }

        $report = (string) ($_GET['report'] ?? 'financial');
        $tenantId = $this->tenantId($user);
        $filters = $this->filters();

        try {
            [$headers, $rows] = $this->reportDataset($report, $tenantId, $filters);

            $rowCount = count($rows);
            $this->auditLog('REPORT_EXPORT', 'reports', null, [], [
                'report' => $report,
                'filters' => $filters,
                'row_count' => $rowCount,
            ], $tenantId);
            Logger::write('Exportação de relatório solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'report' => $report,
                'filters' => $filters,
                'row_count' => $rowCount,
            ]);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="relatorio_' . preg_replace('/[^a-z0-9_]+/i', '_', $report) . '_' . date('Ymd_His') . '.csv"');

            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, $headers, ';');

            foreach ($rows as $row) {
                fputcsv($output, array_map(static fn (mixed $value): mixed => is_float($value) ? number_format($value, 2, ',', '') : $value, $row), ';');
            }
        } catch (Throwable $exception) {
            $this->logError('Erro ao exportar relatório', $exception);
            $this->respond(false, [], 'Não foi possível exportar o relatório.', 500);
        }
    }

    public function printReport(): void
    {
        $user = $this->requireExportAccess(false);

        if ($user === null) {
            return;
        }

        $report = (string) ($_GET['report'] ?? 'financial');
        $tenantId = $this->tenantId($user);
        $filters = $this->filters();

        try {
            [$headers, $rows] = $this->reportDataset($report, $tenantId, $filters);
            $data = [
                'title' => $this->reportTitle($report, $filters),
                'tenant' => $this->tenantPrintProfile($tenantId, $user),
                'filters' => $this->printFilterSummary($tenantId, $filters),
                'headers' => $headers,
                'rows' => $rows,
                'summary_matrix' => $this->reportSummaryMatrix($report, $headers, $rows),
                'row_count' => count($rows),
                'generated_at' => date('d/m/Y H:i'),
            ];

            $this->auditLog('REPORT_PRINT', 'reports', null, [], [
                'report' => $report,
                'filters' => $filters,
                'row_count' => count($rows),
            ], $tenantId);
            Logger::write('Relatório imprimível aberto', 'INFO', [
                'tenant_id' => $tenantId,
                'report' => $report,
                'filters' => $filters,
                'row_count' => count($rows),
            ]);

            $this->renderPrintHtml($data);
        } catch (Throwable $exception) {
            $this->logError('Erro ao imprimir relatório', $exception);
            $this->printReportError('Não foi possível gerar o relatório imprimível.', 500);
        }
    }

    private function requireAccess(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('relatorios', $json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_RELATORIOS, $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_RELATORIOS_VIEW, $json);
    }

    private function requireExportAccess(bool $json = false): ?array
    {
        $user = $this->requireAccess($json);

        if ($user === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_RELATORIOS_EXPORT, $json);
    }

    /**
     * @return array{0:array<int,string>,1:array<int,array<int,mixed>>}
     */
    private function reportDataset(string $report, int $tenantId, array $filters): array
    {
        return match ($report) {
            'payments' => $this->exportPayments($tenantId, $filters),
            'open' => $this->exportOpen($tenantId, $filters),
            'overdue' => $this->exportOverdue($tenantId, $filters),
            'by_dimension' => $this->exportByDimension($tenantId, $filters),
            'contribuintes' => $this->exportContribuintes($tenantId, $filters),
            'escritorios' => $this->exportEscritorios($tenantId, $filters),
            'master_data' => $this->exportMasterData($tenantId),
            'repis_protocols' => $this->exportRepisProtocols($tenantId, $filters),
            default => $this->exportFinancial($tenantId, $filters),
        };
    }

    private function filters(): array
    {
        return [
            'exercise_year' => $this->intQuery('exercise_year'),
            'contribution_type_id' => $this->intQuery('contribution_type_id'),
            'status' => $this->stringQuery('status'),
            'due_from' => $this->dateQuery('due_from'),
            'due_to' => $this->dateQuery('due_to'),
            'paid_from' => $this->dateQuery('paid_from'),
            'paid_to' => $this->dateQuery('paid_to'),
            'city_id' => $this->intQuery('city_id'),
            'activity_id' => $this->intQuery('activity_id'),
            'regime_id' => $this->intQuery('regime_id'),
            'company_size_id' => $this->intQuery('company_size_id'),
            'accountant_id' => $this->intQuery('accountant_id'),
            'company_id' => $this->intQuery('company_id'),
            'registration_status' => $this->stringQuery('registration_status'),
            'status_repis' => $this->stringQuery('status_repis'),
            'direct_mail_enabled' => $this->stringQuery('direct_mail_enabled'),
            'registered_from' => $this->dateQuery('registered_from'),
            'registered_to' => $this->dateQuery('registered_to'),
            'company_order' => $this->stringQuery('company_order'),
            'payment_mode' => $this->stringQuery('payment_mode'),
            'open_mode' => $this->stringQuery('open_mode'),
        ];
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function financialWhere(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->companyFilterConditions($tenantId, $filters, 'boletos');

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $where .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if (in_array($filters['status'], ['open', 'paid', 'partial', 'cancelled'], true)) {
            $where .= ' AND boletos.status = :status';
            $params['status'] = $filters['status'];
        }

        foreach (['due_from' => 'boletos.due_date >= :due_from', 'due_to' => 'boletos.due_date <= :due_to', 'paid_from' => 'boletos.paid_at >= :paid_from', 'paid_to' => 'boletos.paid_at <= :paid_to'] as $key => $condition) {
            if ($filters[$key] !== '') {
                $where .= ' AND ' . $condition;
                $params[$key] = $filters[$key];
            }
        }

        return [$where, $params];
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function companyWhere(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->companyFilterConditions($tenantId, $filters, 'companies');

        if (in_array($filters['registration_status'], ['0', '1'], true)) {
            $where .= ' AND companies.status = :registration_status';
            $params['registration_status'] = (int) $filters['registration_status'];
        }

        if ($filters['company_order'] === 'cancelled' && $filters['registration_status'] === '') {
            $where .= ' AND companies.status = 0';
        }

        if (in_array($filters['status_repis'], ['0', '1'], true)) {
            $where .= ' AND companies.status_repis = :status_repis';
            $params['status_repis'] = (int) $filters['status_repis'];
        }

        if (in_array($filters['direct_mail_enabled'], ['0', '1'], true)) {
            $where .= ' AND companies.direct_mail_enabled = :direct_mail_enabled';
            $params['direct_mail_enabled'] = (int) $filters['direct_mail_enabled'];
        }

        foreach (['registered_from' => 'companies.registered_at >= :registered_from', 'registered_to' => 'companies.registered_at <= :registered_to'] as $key => $condition) {
            if ($filters[$key] !== '') {
                $where .= ' AND ' . $condition;
                $params[$key] = $filters[$key];
            }
        }

        return [$where, $params];
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function companyFilterConditions(int $tenantId, array $filters, string $tenantTable): array
    {
        $where = "WHERE {$tenantTable}.tenant_id = :tenant_id";
        $params = ['tenant_id' => $tenantId];

        foreach ([
            'city_id' => 'companies.city_id',
            'activity_id' => 'companies.main_activity_id',
            'regime_id' => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
            'accountant_id' => 'companies.id_contador',
            'company_id' => 'companies.id',
        ] as $key => $column) {
            if ($filters[$key] > 0) {
                $where .= " AND {$column} = :{$key}";
                $params[$key] = $filters[$key];
            }
        }

        return [$where, $params];
    }

    private function financialSelect(): string
    {
        return "SELECT
                    boletos.id,
                    boletos.protocol,
                    boletos.nosso_numero,
                    boletos.exercise_year,
                    boletos.due_date,
                    boletos.amount_original,
                    boletos.amount_paid,
                    boletos.total_due_amount,
                    CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END AS balance_amount,
                    boletos.paid_at,
                    boletos.payment_source,
                    boletos.status,
                    companies.razao_social,
                    companies.cnpj,
                    cities.name AS city_name,
                    activities.cnae_code,
                    activities.description AS activity_description,
                    regimes.name AS regime_name,
                    company_sizes.acronym AS company_size_acronym,
                    accountants.name AS accountant_name,
                    contribution_types.description AS contribution_type_description";
    }

    private function financialFrom(): string
    {
        return "FROM boletos
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
                LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
                LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
                LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id";
    }

    private function balanceExpression(): string
    {
        return 'GREATEST(COALESCE(NULLIF(boletos.total_due_amount, 0), boletos.amount_original) - COALESCE(boletos.amount_paid, 0), 0)';
    }

    private function financialCards(PDO $pdo, string $where, array $params): array
    {
        $statement = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN boletos.status <> 'cancelled' THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status = 'partial' THEN 1 ELSE 0 END) AS boletos_parciais,
                SUM(CASE WHEN boletos.status = 'open' THEN 1 ELSE 0 END) AS boletos_abertos,
                SUM(CASE WHEN boletos.status = 'cancelled' THEN 1 ELSE 0 END) AS boletos_cancelados,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                SUM(CASE WHEN boletos.status <> 'cancelled' THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END) AS valor_em_aberto,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN {$this->balanceExpression()} ELSE 0 END) AS valor_vencido
             {$this->financialFrom()}
             {$where}"
        );
        $statement->execute($params);
        $cards = $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
        $forecast = (float) ($cards['valor_previsto'] ?? 0.0);
        $overdue = (float) ($cards['valor_vencido'] ?? 0.0);
        $cards['taxa_inadimplencia'] = $forecast > 0.0 ? round(($overdue / $forecast) * 100, 2) : 0.0;

        return $cards;
    }

    private function dimension(): string
    {
        $dimension = (string) ($_GET['dimension'] ?? 'type');

        return in_array($dimension, ['type', 'city', 'activity', 'accountant', 'size', 'regime', 'city_activity', 'city_accountant'], true) ? $dimension : 'type';
    }

    private function dimensionLabel(string $dimension): string
    {
        return match ($dimension) {
            'city' => "COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade')",
            'activity' => "COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE')",
            'accountant' => "COALESCE(accountants.name, 'Sem escritório')",
            'size' => "COALESCE(company_sizes.acronym, 'Sem porte')",
            'regime' => "COALESCE(regimes.name, 'Sem regime')",
            'city_activity' => "CONCAT(COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade'), ' / ', COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE'))",
            'city_accountant' => "CONCAT(COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade'), ' / ', COALESCE(accountants.name, 'Sem escritório'))",
            default => "COALESCE(contribution_types.description, 'Sem tipo')",
        };
    }

    private function companyOrder(array $filters): string
    {
        return match ($filters['company_order']) {
            'code' => 'companies.id ASC',
            'activity' => 'activities.cnae_code ASC, companies.razao_social ASC',
            'accountant' => 'accountants.name ASC, companies.razao_social ASC',
            'city' => 'cities.name ASC, companies.razao_social ASC',
            'city_activity' => 'cities.name ASC, activities.cnae_code ASC, companies.razao_social ASC',
            'city_accountant' => 'cities.name ASC, accountants.name ASC, companies.razao_social ASC',
            'cancelled' => 'companies.cancelled_at DESC, companies.razao_social ASC',
            'registered_at' => 'companies.registered_at DESC, companies.razao_social ASC',
            default => 'companies.razao_social ASC',
        };
    }

    private function paymentMode(): string
    {
        $mode = (string) ($_GET['payment_mode'] ?? 'analytic');

        return in_array($mode, ['analytic', 'general', 'day', 'city', 'activity', 'accountant'], true) ? $mode : 'analytic';
    }

    private function openMode(): string
    {
        $mode = (string) ($_GET['open_mode'] ?? 'analytic');

        return in_array($mode, ['analytic', 'general', 'day'], true) ? $mode : 'analytic';
    }

    private function paymentsSql(string $where, string $mode, int $limit): string
    {
        $baseWhere = "{$where}
            AND boletos.status IN ('paid', 'partial')
            AND boletos.paid_at IS NOT NULL";

        if ($mode === 'general') {
            return "SELECT contribution_types.description AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY contribution_types.id, contribution_types.description
                 ORDER BY valor_recebido DESC
                 LIMIT {$limit}";
        }

        if ($mode === 'day') {
            return "SELECT DATE(boletos.paid_at) AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY DATE(boletos.paid_at)
                 ORDER BY label DESC
                 LIMIT {$limit}";
        }

        if ($mode === 'city') {
            return "SELECT COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY valor_recebido DESC, label ASC
                 LIMIT {$limit}";
        }

        if ($mode === 'activity') {
            return "SELECT COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY valor_recebido DESC, label ASC
                 LIMIT {$limit}";
        }

        if ($mode === 'accountant') {
            return "SELECT COALESCE(accountants.name, 'Sem escritório') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY valor_recebido DESC, label ASC
                 LIMIT {$limit}";
        }

        return $this->financialSelect() . "
             {$this->financialFrom()}
             {$baseWhere}
             ORDER BY boletos.paid_at DESC, boletos.id DESC
             LIMIT {$limit}";
    }

    private function openSql(string $where, string $mode, int $limit): string
    {
        $baseWhere = "{$where}
            AND boletos.status IN ('open', 'partial')";

        if ($mode === 'general') {
            return "SELECT contribution_types.description AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM({$this->balanceExpression()}) AS valor_em_aberto,
                    SUM(CASE WHEN boletos.due_date < CURDATE() THEN {$this->balanceExpression()} ELSE 0 END) AS valor_vencido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY contribution_types.id, contribution_types.description
                 ORDER BY valor_em_aberto DESC
                 LIMIT {$limit}";
        }

        if ($mode === 'day') {
            return "SELECT boletos.due_date AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM({$this->balanceExpression()}) AS valor_em_aberto,
                    SUM(CASE WHEN boletos.due_date < CURDATE() THEN {$this->balanceExpression()} ELSE 0 END) AS valor_vencido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY boletos.due_date
                 ORDER BY label ASC
                 LIMIT {$limit}";
        }

        return $this->financialSelect() . "
             {$this->financialFrom()}
             {$baseWhere}
             ORDER BY boletos.due_date ASC, boletos.id ASC
             LIMIT {$limit}";
    }

    private function countByStatus(PDO $pdo, string $table, int $tenantId): array
    {
        $statement = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS inactive
             FROM {$table}
             WHERE tenant_id = :tenant_id"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    private function exportFinancial(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare($this->financialSelect() . " {$this->financialFrom()} {$where} ORDER BY boletos.due_date DESC, boletos.id DESC LIMIT " . self::LIMIT_EXPORT);
        $statement->execute($params);

        return [[
            'Protocolo', 'Nosso Número', 'Contribuinte', 'CNPJ', 'Tipo', 'Exercício', 'Vencimento', 'Valor Original', 'Total Devido', 'Valor Pago', 'Saldo', 'Pagamento', 'Origem', 'Status',
        ], array_map([$this, 'financialCsvRow'], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportPayments(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $mode = in_array($filters['payment_mode'], ['analytic', 'general', 'day', 'city', 'activity', 'accountant'], true) ? $filters['payment_mode'] : 'analytic';
        $statement = Database::getInstance()->getConnection()->prepare($this->paymentsSql($where, $mode, self::LIMIT_EXPORT));
        $statement->execute($params);

        if ($mode !== 'analytic') {
            return [[
                'Agrupamento', 'Boletos', 'Contribuintes', 'Valor Recebido',
            ], array_map(static fn (array $row): array => [
                $row['label'], (int) $row['boletos_total'], (int) $row['contribuintes_total'], (float) $row['valor_recebido'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC))];
        }

        return [[
            'Protocolo', 'Contribuinte', 'CNPJ', 'Tipo', 'Pagamento', 'Valor Pago', 'Origem', 'Status',
        ], array_map(static fn (array $row): array => [
            $row['protocol'], $row['razao_social'], $row['cnpj'], $row['contribution_type_description'], $row['paid_at'], (float) ($row['amount_paid'] ?? 0), $row['payment_source'], $row['status'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportOpen(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $mode = in_array($filters['open_mode'], ['analytic', 'general', 'day'], true) ? $filters['open_mode'] : 'analytic';
        $statement = Database::getInstance()->getConnection()->prepare($this->openSql($where, $mode, self::LIMIT_EXPORT));
        $statement->execute($params);

        if ($mode !== 'analytic') {
            return [[
                'Agrupamento', 'Boletos', 'Contribuintes', 'Valor Em Aberto', 'Valor Vencido',
            ], array_map(static fn (array $row): array => [
                $row['label'], (int) $row['boletos_total'], (int) $row['contribuintes_total'], (float) $row['valor_em_aberto'], (float) $row['valor_vencido'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC))];
        }

        return [[
            'Protocolo', 'Nosso Número', 'Contribuinte', 'CNPJ', 'Tipo', 'Exercício', 'Vencimento', 'Valor Original', 'Total Devido', 'Valor Pago', 'Saldo', 'Status',
        ], array_map(static fn (array $row): array => [
            $row['protocol'], $row['nosso_numero'], $row['razao_social'], $row['cnpj'], $row['contribution_type_description'], (int) $row['exercise_year'], $row['due_date'], (float) $row['amount_original'], (float) ($row['total_due_amount'] ?: $row['amount_original']), (float) ($row['amount_paid'] ?? 0), (float) $row['balance_amount'], $row['status'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportOverdue(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.cnpj, COUNT(*) AS boletos_vencidos, MIN(boletos.due_date) AS vencimento_mais_antigo, SUM({$this->balanceExpression()}) AS valor_vencido
             {$this->financialFrom()}
             {$where}
                AND boletos.status IN ('open', 'partial')
                AND boletos.due_date < CURDATE()
             GROUP BY companies.id, companies.razao_social, companies.cnpj
             ORDER BY valor_vencido DESC
             LIMIT " . self::LIMIT_EXPORT
        );
        $statement->execute($params);

        return [['Contribuinte', 'CNPJ', 'Boletos Vencidos', 'Vencimento Mais Antigo', 'Valor Vencido'], array_map(static fn (array $row): array => [
            $row['razao_social'], $row['cnpj'], (int) $row['boletos_vencidos'], $row['vencimento_mais_antigo'], (float) $row['valor_vencido'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportByDimension(int $tenantId, array $filters): array
    {
        $dimension = $this->dimension();
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        if ($dimension === 'type') {
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT COALESCE(contribution_types.description, 'Sem tipo') AS label,
                    boletos.exercise_year,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(CASE WHEN boletos.status <> 'cancelled' THEN boletos.amount_original ELSE 0 END) AS valor_liquido,
                    SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido
                 {$this->financialFrom()}
                 {$where}
                 GROUP BY contribution_types.id, contribution_types.description, boletos.exercise_year
                 ORDER BY boletos.exercise_year DESC, label ASC
                 LIMIT " . self::LIMIT_EXPORT
            );
            $statement->execute($params);

            return [['Descrição', 'Ano', 'Nro Emp.', 'Líquido', 'Recebido'], array_map(static fn (array $row): array => [
                $row['label'], (int) $row['exercise_year'], (int) $row['contribuintes_total'], (float) $row['valor_liquido'], (float) $row['valor_recebido'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC))];
        }

        $label = $this->dimensionLabel($dimension);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$label} AS label,
                SUM(CASE WHEN boletos.status <> 'cancelled' THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END) AS valor_em_aberto,
                COUNT(*) AS boletos_total
             {$this->financialFrom()}
             {$where}
             GROUP BY label
             ORDER BY valor_previsto DESC
             LIMIT " . self::LIMIT_EXPORT
        );
        $statement->execute($params);

        return [['Dimensão', 'Previsto', 'Recebido', 'Em Aberto', 'Boletos'], array_map(static fn (array $row): array => [
            $row['label'], (float) $row['valor_previsto'], (float) $row['valor_recebido'], (float) $row['valor_em_aberto'], (int) $row['boletos_total'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportContribuintes(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.nome_fantasia, companies.cnpj, companies.phone, companies.email_1, cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code, regimes.name AS regime_name, company_sizes.acronym AS company_size_acronym, accountants.name AS accountant_name,
                    companies.registered_at, companies.status_repis, companies.direct_mail_enabled, companies.status
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
                 ORDER BY {$this->companyOrder($filters)}
                 LIMIT " . self::LIMIT_EXPORT
        );
        $statement->execute($params);

        return [['Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Cadastro', 'REPIS', 'Mala Direta', 'Status'], array_map(static fn (array $row): array => [
            $row['razao_social'], $row['nome_fantasia'], $row['cnpj'], $row['phone'], $row['email_1'], $row['city_name'], $row['city_uf'], $row['cnae_code'], $row['regime_name'], $row['company_size_acronym'], $row['accountant_name'], $row['registered_at'], (int) $row['status_repis'], (int) $row['direct_mail_enabled'], (int) $row['status'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportEscritorios(int $tenantId, array $filters): array
    {
        $where = 'WHERE accountants.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if (in_array($filters['registration_status'], ['0', '1'], true)) {
            $where .= ' AND accountants.status = :status';
            $params['status'] = (int) $filters['registration_status'];
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT accountants.name, accountants.trade_name, accountants.document, accountants.crc_number, accountants.crc_status, accountants.responsible_name,
                    accountants.city, accountants.uf, accountants.status, primary_contact.email, primary_contact.phone, COUNT(companies.id) AS total_contribuintes
             FROM accountants
             LEFT JOIN accountant_contacts primary_contact ON primary_contact.accountant_id = accountants.id AND primary_contact.tenant_id = accountants.tenant_id AND primary_contact.is_primary = 1
             LEFT JOIN companies ON companies.id_contador = accountants.id AND companies.tenant_id = accountants.tenant_id
             {$where}
             GROUP BY accountants.id, primary_contact.email, primary_contact.phone
             ORDER BY accountants.name ASC
             LIMIT " . self::LIMIT_EXPORT
        );
        $statement->execute($params);

        return [['Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Cidade', 'UF', 'Status', 'Email Principal', 'Telefone Principal', 'Contribuintes'], array_map(static fn (array $row): array => [
            $row['name'], $row['trade_name'], $row['document'], $row['crc_number'], $row['crc_status'], $row['responsible_name'], $row['city'], $row['uf'], (int) $row['status'], $row['email'], $row['phone'], (int) $row['total_contribuintes'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportMasterData(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $rows = [];
        foreach ([
            'Cidades' => 'cities',
            'CNAEs' => 'activities',
            'Regimes' => 'regimes',
            'Portes' => 'company_sizes',
            'Tipos de Contribuição' => 'contribution_types',
            'Contas Bancárias' => 'bank_accounts',
        ] as $label => $table) {
            $count = $this->countByStatus($pdo, $table, $tenantId);
            $rows[] = [$label, (int) ($count['total'] ?? 0), (int) ($count['active'] ?? 0), (int) ($count['inactive'] ?? 0)];
        }

        return [['Cadastro', 'Total', 'Ativos', 'Inativos'], $rows];
    }

    private function exportRepisProtocols(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->companyFilterConditions($tenantId, $filters, 'repis_authorizations');

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND repis_authorizations.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT repis_authorizations.exercise_year, repis_authorizations.status,
                    repis_authorizations.authorization_hash, repis_authorizations.validated_at,
                    repis_authorizations.manual_override, repis_authorizations.overridden_at,
                    companies.razao_social, companies.cnpj,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code, accountants.name AS accountant_name
             FROM repis_authorizations
             INNER JOIN companies ON companies.id = repis_authorizations.company_id
                AND companies.tenant_id = repis_authorizations.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
             ORDER BY repis_authorizations.validated_at DESC, repis_authorizations.id DESC
             LIMIT " . self::LIMIT_EXPORT
        );
        $statement->execute($params);

        return [['Exercício', 'Contribuinte', 'CNPJ', 'Cidade', 'UF', 'CNAE', 'Escritório', 'Status', 'Protocolo/Hash', 'Validado em', 'Override', 'Override em'], array_map(static fn (array $row): array => [
            (int) $row['exercise_year'], $row['razao_social'], $row['cnpj'], $row['city_name'], $row['city_uf'], $row['cnae_code'], $row['accountant_name'], $row['status'], $row['authorization_hash'], $row['validated_at'], (int) $row['manual_override'], $row['overridden_at'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function financialCsvRow(array $row): array
    {
        return [
            $row['protocol'],
            $row['nosso_numero'],
            $row['razao_social'],
            $row['cnpj'],
            $row['contribution_type_description'],
            (int) $row['exercise_year'],
            $row['due_date'],
            (float) $row['amount_original'],
            (float) ($row['total_due_amount'] ?: $row['amount_original']),
            (float) ($row['amount_paid'] ?? 0),
            (float) $row['balance_amount'],
            $row['paid_at'],
            $row['payment_source'],
            $row['status'],
        ];
    }

    private function years(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $current = (int) date('Y');

        return array_values(array_unique([$current, ...$years]));
    }

    private function options(string $table, string $labelColumn, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, {$labelColumn} AS label FROM {$table} WHERE tenant_id = :tenant_id ORDER BY {$labelColumn} ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function cityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(name, '/', uf) AS label FROM cities WHERE tenant_id = :tenant_id ORDER BY name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(cnae_code, ' - ', description) AS label FROM activities WHERE tenant_id = :tenant_id ORDER BY cnae_code ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function sizeOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(acronym, ' - ', name) AS label FROM company_sizes WHERE tenant_id = :tenant_id ORDER BY acronym ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function intQuery(string $key): int
    {
        return max(0, (int) ($_GET[$key] ?? 0));
    }

    private function stringQuery(string $key): string
    {
        return trim((string) ($_GET[$key] ?? ''));
    }

    private function dateQuery(string $key): string
    {
        $value = trim((string) ($_GET[$key] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    private function numericRow(array $row): array
    {
        foreach ($row as $key => $value) {
            if ($value === null) {
                $row[$key] = is_string($key) && str_starts_with($key, 'valor_') ? 0.0 : $value;
                continue;
            }

            if (is_string($key) && (str_starts_with($key, 'valor_') || str_ends_with($key, '_amount') || in_array($key, ['amount_original', 'amount_paid', 'total_due_amount', 'balance_amount'], true))) {
                $row[$key] = (float) $value;
                continue;
            }

            if (is_string($key) && (str_starts_with($key, 'boletos_') || str_starts_with($key, 'total_') || str_starts_with($key, 'contribuintes_') || in_array($key, ['active', 'inactive'], true))) {
                $row[$key] = (int) $value;
            }
        }

        return $row;
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function reportRowsForView(array $rows, array $user): array
    {
        $canExport = $this->hasPermission(Permissions::TENANT_RELATORIOS_EXPORT, $user);

        return array_map(
            fn (array $row): array => $this->sanitizeReportRow($this->numericRow($row), $canExport),
            $rows
        );
    }

    /** @param array<string, mixed> $row */
    private function sanitizeReportRow(array $row, bool $canSeeFullData): array
    {
        if ($canSeeFullData) {
            return $row;
        }

        foreach ($row as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if ($value === null || $value === '') {
                continue;
            }

            if (in_array($normalizedKey, ['cnpj', 'cpf', 'document', 'documento'], true) || str_contains($normalizedKey, 'document')) {
                $row[$key] = DataMasker::maskDocument((string) $value);
                continue;
            }

            if (str_contains($normalizedKey, 'email')) {
                $row[$key] = DataMasker::maskEmail((string) $value);
                continue;
            }

            if (str_contains($normalizedKey, 'phone') || str_contains($normalizedKey, 'telefone')) {
                $row[$key] = DataMasker::maskPhone((string) $value);
            }
        }

        return $row;
    }

    private function reportTitle(string $report, array $filters): string
    {
        return match ($report) {
            'payments' => 'Relatório de Contribuições Pagas' . $this->modeSuffix($filters['payment_mode'] ?? ''),
            'open' => 'Relatório de Contribuições em Aberto' . $this->modeSuffix($filters['open_mode'] ?? ''),
            'overdue' => 'Relatório de Inadimplência',
            'by_dimension' => 'Resumo por ' . $this->dimensionTitle((string) ($filters['dimension'] ?? ($_GET['dimension'] ?? 'type'))),
            'contribuintes' => 'Listagem de Contribuintes',
            'escritorios' => 'Listagem de Escritórios',
            'master_data' => 'Resumo de Cadastros Base',
            'repis_protocols' => 'Listagem de Protocolos REPIS',
            default => 'Extrato Financeiro',
        };
    }

    private function modeSuffix(string $mode): string
    {
        $label = match ($mode) {
            'general' => 'Geral',
            'day' => 'Dia a Dia',
            'city' => 'Por Município',
            'activity' => 'Por Ramo de Atividade',
            'accountant' => 'Por Escritório',
            default => 'Analítico',
        };

        return ' - ' . $label;
    }

    private function dimensionTitle(string $dimension): string
    {
        return match ($dimension) {
            'city' => 'Município',
            'activity' => 'Atividade',
            'accountant' => 'Escritório',
            'size' => 'Porte',
            'regime' => 'Regime',
            'city_activity' => 'Município / Atividade',
            'city_accountant' => 'Município / Escritório',
            default => 'Tipo de Arrecadação',
        };
    }

    private function tenantPrintProfile(int $tenantId, array $user): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, cnpj, city, state, COALESCE(logo_report, logo_boleto, logo) AS logo
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'name' => (string) ($tenant['name'] ?? ($user['tenant_name'] ?? 'Sindicato')),
            'cnpj' => (string) ($tenant['cnpj'] ?? ''),
            'city' => trim((string) ($tenant['city'] ?? '') . '/' . (string) ($tenant['state'] ?? ''), '/'),
            'logo' => (string) ($tenant['logo'] ?? ''),
        ];
    }

    private function printFilterSummary(int $tenantId, array $filters): array
    {
        $summary = [];
        $add = static function (string $label, mixed $value) use (&$summary): void {
            $value = trim((string) $value);
            if ($value !== '') {
                $summary[] = [$label, $value];
            }
        };

        if ($filters['exercise_year'] > 0) {
            $add('Exercício', $filters['exercise_year']);
        }
        $add('Tipo', $this->lookupOptionLabel('contribution_types', 'description', (int) $filters['contribution_type_id'], $tenantId));
        $add('Status boleto', $this->statusText($filters['status']));
        $add('Cidade', $this->lookupCityLabel((int) $filters['city_id'], $tenantId));
        $add('CNAE', $this->lookupActivityLabel((int) $filters['activity_id'], $tenantId));
        $add('Regime', $this->lookupOptionLabel('regimes', 'name', (int) $filters['regime_id'], $tenantId));
        $add('Porte', $this->lookupSizeLabel((int) $filters['company_size_id'], $tenantId));
        $add('Escritório', $this->lookupOptionLabel('accountants', 'name', (int) $filters['accountant_id'], $tenantId));
        $add('Vencimento de', $this->datePt((string) $filters['due_from']));
        $add('Vencimento até', $this->datePt((string) $filters['due_to']));
        $add('Pagamento de', $this->datePt((string) $filters['paid_from']));
        $add('Pagamento até', $this->datePt((string) $filters['paid_to']));
        $add('Cadastro de', $this->datePt((string) $filters['registered_from']));
        $add('Cadastro até', $this->datePt((string) $filters['registered_to']));

        return $summary;
    }

    private function lookupOptionLabel(string $table, string $column, int $id, int $tenantId): string
    {
        if ($id <= 0) {
            return '';
        }

        $allowed = [
            'contribution_types' => 'description',
            'regimes' => 'name',
            'accountants' => 'name',
        ];

        if (($allowed[$table] ?? '') !== $column) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$column} FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function lookupCityLabel(int $id, int $tenantId): string
    {
        if ($id <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT CONCAT(name, '/', uf) FROM cities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function lookupActivityLabel(int $id, int $tenantId): string
    {
        if ($id <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT CONCAT(cnae_code, ' - ', description) FROM activities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function lookupSizeLabel(int $id, int $tenantId): string
    {
        if ($id <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT CONCAT(acronym, ' - ', name) FROM company_sizes WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function statusText(string $status): string
    {
        return match ($status) {
            'open' => 'Em aberto',
            'paid' => 'Pago',
            'partial' => 'Parcial',
            'cancelled' => 'Cancelado',
            default => '',
        };
    }

    private function renderPrintHtml(array $data): void
    {
        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__, 2) . '/views/relatorios/templates/print.php';
    }

    private function printReportError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Erro</title><body style="font-family:Arial,sans-serif;padding:24px"><h1>Não foi possível gerar o relatório</h1><p>'
            . $this->e($message)
            . '</p></body>';
    }

    private function printValue(string $header, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if ($this->isMoneyHeader($header) && is_numeric($value)) {
            return 'R$ ' . number_format((float) $value, 2, ',', '.');
        }

        if ($this->isDateHeader($header)) {
            return $this->datePt((string) $value) ?: (string) $value;
        }

        return (string) $value;
    }

    private function reportSummaryMatrix(string $report, array $headers, array $rows): array
    {
        if ($report !== 'financial') {
            return [];
        }

        $typeIndex = array_search('Tipo', $headers, true);
        $statusIndex = array_search('Status', $headers, true);
        $originalIndex = array_search('Valor Original', $headers, true);

        if ($typeIndex === false || $statusIndex === false || $originalIndex === false) {
            return [];
        }

        $types = [];
        foreach ($rows as $row) {
            $type = trim((string) ($row[$typeIndex] ?? 'Sem tipo'));
            $type = $type !== '' ? $type : 'Sem tipo';
            if (!isset($types[$type])) {
                $types[$type] = [
                    'total' => 0,
                    'paid_count' => 0,
                    'original_amount' => 0.0,
                    'open_count' => 0,
                ];
            }

            $status = (string) ($row[$statusIndex] ?? '');
            if ($status === 'cancelled') {
                continue;
            }

            $types[$type]['total']++;
            $types[$type]['original_amount'] += (float) ($row[$originalIndex] ?? 0);

            if ($status === 'paid') {
                $types[$type]['paid_count']++;
            }

            if (in_array($status, ['open', 'partial'], true)) {
                $types[$type]['open_count']++;
            }
        }

        if ($types === []) {
            return [];
        }

        $columns = array_keys($types);

        return [
            'columns' => array_map(
                static fn (string $label, int $index): string => ($index + 1) . '-' . $label,
                $columns,
                array_keys($columns)
            ),
            'rows' => [
                [
                    'label' => 'Total de Contribuições:',
                    'values' => array_map(static fn (array $type): string => (string) $type['total'], $types),
                ],
                [
                    'label' => 'Número de Contribuições Pagas:',
                    'values' => array_map(static fn (array $type): string => (string) $type['paid_count'], $types),
                ],
                [
                    'label' => 'Valor Total das Contribuições:',
                    'values' => array_map(fn (array $type): string => $this->moneyPt((float) $type['original_amount']), $types),
                ],
                [
                    'label' => 'Número de Contribuições em Aberto:',
                    'values' => array_map(static fn (array $type): string => (string) $type['open_count'], $types),
                ],
            ],
        ];
    }

    private function moneyPt(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function isMoneyHeader(string $header): bool
    {
        return preg_match('/valor|previsto|recebido|aberto|vencido|saldo|pago|devido/i', $header) === 1;
    }

    private function isDateHeader(string $header): bool
    {
        return preg_match('/data|vencimento|pagamento|cadastro|validado|override/i', $header) === 1;
    }

    private function datePt(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return '';
        }

        return date('d/m/Y', strtotime(substr($value, 0, 10))) ?: '';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function logError(string $message, Throwable $exception): void
    {
        Logger::write($message, 'ERROR', [
            'error' => $exception->getMessage(),
            'route' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        ]);
    }
}
