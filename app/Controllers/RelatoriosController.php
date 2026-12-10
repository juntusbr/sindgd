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
    private const LIMIT_LIST = 10000;
    private const LIMIT_EXPORT = 50000; // Aumentado para suportar extratos anuais grandes
    private const LIMIT_PRINT = 10000;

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
                'default_exercise_year' => $this->defaultExerciseYear($tenantId),
                'contribution_types' => $this->options('contribution_types', 'description', $tenantId),
                'cities' => $this->cityOptions($tenantId),
                'accountant_cities' => $this->accountantCityOptions($tenantId),
                'activities' => $this->activityOptions($tenantId),
                'regimes' => $this->options('regimes', 'name', $tenantId),
                'company_sizes' => $this->sizeOptions($tenantId),
                'accountants' => $this->options('accountants', 'name', $tenantId),
                'companies' => $this->companyOptions($tenantId),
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
            $pdo = Database::getInstance()->getConnection();
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $mode = $this->paymentMode();
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $statement = $pdo->prepare($this->paymentsSql($where, $mode, self::LIMIT_LIST));
            $statement->execute($params);

            $this->respond(true, [
                'mode'   => $mode,
                'rows'   => $this->reportRowsForView($statement->fetchAll(PDO::FETCH_ASSOC), $user),
                'totals' => $this->paymentsTotals($pdo, $where, $params),
                'cards'  => $this->financialCards($pdo, $where, $params),
            ], 'Contribuições pagas carregadas.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar relatório de contribuições pagas', $exception);
            $this->respond(false, [], 'Não foi possível carregar as contribuições pagas.', 500);
        }
    }

    private function paymentsTotals(PDO $pdo, string $where, array $params): array
    {
        $baseWhere = "{$where}
            AND boletos.status IN ('paid', 'partial')
            AND boletos.paid_at IS NOT NULL";

        $statement = $pdo->prepare(
            "SELECT
                COUNT(*)                                                              AS boletos_total,
                COUNT(DISTINCT boletos.company_id)                                   AS contribuintes_total,
                SUM(boletos.amount_original)                                         AS valor_original,
                SUM(COALESCE(boletos.fine_amount, 0) + COALESCE(boletos.interest_amount, 0)) AS juros_mora_total,
                SUM(GREATEST(
                    boletos.amount_original
                    + COALESCE(boletos.fine_amount, 0)
                    + COALESCE(boletos.interest_amount, 0)
                    - COALESCE(NULLIF(boletos.total_due_amount, 0), boletos.amount_original),
                0))                                                                  AS discount_total,
                SUM({$this->netPaidExpression()})                                    AS valor_liquido,
                SUM(COALESCE(boletos.amount_paid, 0))                                AS valor_recebido,
                SUM(COALESCE(boletos.sitcs_net_credit_amount, 0))                    AS sitcs_credito_sindicato_total,
                SUM(COALESCE(boletos.sitcs_distribution_amount, 0))                  AS sitcs_repasse_total,
                COUNT(*)                                                             AS boletos_pagos_total,
                SUM(COALESCE(boletos.bank_fee, 0)) AS custo_tarifa_total
             {$this->financialFrom()}
             {$baseWhere}"
        );
        $statement->execute($params);

        return $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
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
                        COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') THEN companies.id END) AS contribuintes_pagos,
                        SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN {$this->netPaidExpression()} ELSE 0 END) AS valor_liquido,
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
                        SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                        SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                        SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                        SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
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
        path: '/api/relatorios/company-summary',
        operationId: 'relatoriosCompanySummary',
        summary: 'Resumo cadastral de contribuintes por agrupamento',
        tags: ['Relatorios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'dimension',            in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['general', 'city', 'accountant', 'regime', 'size', 'activity', 'city_activity', 'city_accountant', 'registered_month', 'status'])),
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
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resumo cadastral retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySummary(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->companyWhere($tenantId, $filters);
            $dimension = $this->companySummaryDimension();
            $label = $this->companySummaryLabel($dimension);
            $hasEmailSql = $this->companyEmailPresentSql();

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    {$label} AS label,
                    COUNT(*) AS total,
                    SUM(CASE WHEN companies.status = 1 THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN companies.status = 0 THEN 1 ELSE 0 END) AS inactive,
                    SUM(CASE WHEN companies.status_repis = 1 THEN 1 ELSE 0 END) AS repis,
                    SUM(CASE WHEN companies.direct_mail_enabled = 1 THEN 1 ELSE 0 END) AS direct_mail,
                    SUM(CASE WHEN {$hasEmailSql} THEN 1 ELSE 0 END) AS with_email,
                    SUM(CASE WHEN NOT {$hasEmailSql} THEN 1 ELSE 0 END) AS without_email
                 {$this->companyFrom()}
                 {$where}
                 GROUP BY label
                 ORDER BY total DESC, label ASC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $this->respond(true, [
                'dimension' => $dimension,
                'rows' => array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)),
            ], 'Resumo cadastral carregado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar resumo cadastral', $exception);
            $this->respond(false, [], 'Não foi possível carregar o resumo cadastral.', 500);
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
                    companies.cancellation_reason,
                    companies.notes,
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
        parameters: [
            new OA\Parameter(name: 'city_id', in: 'query', required: false, description: 'Cidade/base do contribuinte vinculado ao escritorio.', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_city', in: 'query', required: false, description: 'Cidade/UF textual do escritorio no formato CIDADE-UF.', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'activity_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'regime_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_size_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'registration_status', in: 'query', required: false, description: 'Status cadastral do escritorio.', schema: new OA\Schema(type: 'string', enum: ['0', '1'])),
            new OA\Parameter(name: 'status_repis', in: 'query', required: false, description: 'Filtra contribuintes vinculados por REPIS.', schema: new OA\Schema(type: 'string', enum: ['0', '1'])),
            new OA\Parameter(name: 'direct_mail_enabled', in: 'query', required: false, description: 'Filtra contribuintes vinculados por mala direta.', schema: new OA\Schema(type: 'string', enum: ['0', '1'])),
        ],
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
            [$where, $companyJoin, $params] = $this->accountantReportClauses($tenantId, $filters);

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    accountants.id,
                    accountants.name,
                    accountants.trade_name,
                    accountants.responsible_name,
                    accountants.responsavel_rh,
                    accountants.city,
                    accountants.uf,
                    {$this->accountantCityLabelSql()} AS city_group,
                    accountants.email AS general_email,
                    primary_contact.email AS primary_email,
                    primary_contact.phone AS primary_phone,
                    accountant_emails.contact_emails,
                    COUNT(companies.id) AS total_contribuintes,
                    SUM(CASE WHEN companies.status = 1 THEN 1 ELSE 0 END) AS contribuintes_ativos,
                    SUM(CASE WHEN companies.status_repis = 1 THEN 1 ELSE 0 END) AS contribuintes_repis
                 FROM accountants
                 LEFT JOIN accountant_contacts primary_contact ON primary_contact.accountant_id = accountants.id
                    AND primary_contact.tenant_id = accountants.tenant_id
                    AND primary_contact.is_primary = 1
                 {$this->accountantEmailsJoinSql()}
                 {$companyJoin}
                 {$where}
                 GROUP BY accountants.id, primary_contact.email, primary_contact.phone, accountant_emails.contact_emails
                 ORDER BY
                    CASE WHEN TRIM(COALESCE(accountants.city, '')) = '' THEN 1 ELSE 0 END ASC,
                    accountants.city ASC,
                    accountants.uf ASC,
                    accountants.name ASC
                 LIMIT " . self::LIMIT_LIST
            );
            $statement->execute($params);

            $rows = $this->normalizeAccountantEmailRows($statement->fetchAll(PDO::FETCH_ASSOC));
            $this->respond(true, $this->reportRowsForView($rows, $user), 'Escritórios carregados.');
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
            $where = 'WHERE rp.tenant_id = :tenant_id AND rp.deleted_at IS NULL';
            $params = ['tenant_id' => $tenantId];

            if ($filters['exercise_year'] > 0) {
                $where .= ' AND rp.exercise_year = :exercise_year';
                $params['exercise_year'] = $filters['exercise_year'];
            }

            if ($filters['accountant_id'] > 0) {
                $where .= ' AND companies.id_contador = :accountant_id';
                $params['accountant_id'] = $filters['accountant_id'];
            }

            if ($filters['company_id'] > 0) {
                $where .= ' AND rp.company_id = :company_id';
                $params['company_id'] = $filters['company_id'];
            }

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    rp.id,
                    rp.exercise_year,
                    rp.protocol_number,
                    rp.situation,
                    rp.received_at,
                    rp.issued_at,
                    rp.notes,
                    rp.source,
                    companies.razao_social,
                    companies.cnpj,
                    accountants.name AS accountant_name
                 FROM repis_protocols rp
                 INNER JOIN companies ON companies.id = rp.company_id AND companies.tenant_id = rp.tenant_id
                 LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
                 {$where}
                 ORDER BY rp.received_at DESC, rp.id DESC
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
                schema: new OA\Schema(type: 'string', enum: ['financial', 'payments', 'open', 'overdue', 'by_dimension', 'company_summary', 'contribuintes', 'escritorios', 'master_data', 'repis_protocols'])),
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
        $requestedPageSize = (int) ($_GET['page_size'] ?? 2000);

        try {
            $totalRows = $this->printTotalRows($report, $tenantId, $filters);
            $pagination = $this->printPagination($totalRows, $requestedPageSize, (int) ($_GET['page'] ?? 1));
            ['allow_total_mode' => $allowTotalMode, 'total_mode_adjusted' => $totalModeAdjusted,
                'page_size_ui' => $pageSizeUi, 'page_size' => $pageSize, 'page' => $page,
                'total_blocks' => $totalBlocks, 'offset' => $offset] = $pagination;
            $printSort = $this->printSortRequest($report, $filters);
            $printOrder = $this->printOrderSql($report, $filters, $printSort);
            [$headers, $rows] = $this->reportDataset($report, $tenantId, $filters, $pageSize, $offset, $printOrder);

            $totals = null;
            $summaryTotals = null;
            if ($report === 'payments') {
                $pdo = Database::getInstance()->getConnection();
                [$where, $params] = $this->financialWhere($tenantId, $filters);
                $totals = $this->paymentsTotals($pdo, $where, $params);
                $summaryTotals = $totals;
            } elseif ($report === 'open') {
                $pdo = Database::getInstance()->getConnection();
                [$where, $params] = $this->financialWhere($tenantId, $filters);
                $summaryTotals = $this->financialCards($pdo, $where, $params);
            }

            $summaryMatrix = $this->reportSummaryMatrixGlobal($report, $tenantId, $filters);
            $summaryMetrics = $this->reportSummaryMetricsGlobal($report, $tenantId, $filters, $headers, $rows, $summaryTotals, $totalRows);
            $printLayout = $this->printLayout($report, $filters, $headers, $rows);

            $data = [
                'report' => $report,
                'title' => $this->reportTitle($report, $filters),
                'tenant' => $this->tenantPrintProfile($tenantId, $user),
                'filters' => $this->printFilterSummary($tenantId, $filters, $printSort, $report),
                'headers' => $printLayout['headers'],
                'rows' => $printLayout['rows'],
                'print_profile' => $printLayout['profile'],
                'print_orientation' => $printLayout['orientation'],
                'month_group_keys' => $printLayout['month_group_keys'] ?? [],
                'totals' => $totals,
                'summary_matrix' => $summaryMatrix,
                'summary_metrics' => $summaryMetrics,
                'sort' => $printSort,
                'row_count' => count($rows),
                'page' => $page,
                'page_size' => $pageSize,
                'page_size_ui' => $pageSizeUi,
                'allow_total_mode' => $allowTotalMode,
                'total_mode_adjusted' => $totalModeAdjusted,
                'has_next' => $totalBlocks !== null ? $page < $totalBlocks : count($rows) >= $pageSize,
                'total_rows' => $totalRows,
                'total_blocks' => $totalBlocks,
                'row_start' => count($rows) > 0 ? $offset + 1 : 0,
                'row_end' => $offset + count($rows),
                'generated_at' => date('d/m/Y H:i'),
            ];

            $this->auditLog('REPORT_PRINT', 'reports', null, [], [
                'report' => $report,
                'filters' => $filters,
                'sort' => $printSort,
                'row_count' => count($rows),
                'total_rows' => $totalRows,
                'row_start' => count($rows) > 0 ? $offset + 1 : 0,
                'row_end' => $offset + count($rows),
                'total_mode_adjusted' => $totalModeAdjusted,
            ], $tenantId);
            Logger::write('Relatório imprimível aberto', 'INFO', [
                'tenant_id' => $tenantId,
                'report' => $report,
                'filters' => $filters,
                'sort' => $printSort,
                'row_count' => count($rows),
                'total_rows' => $totalRows,
                'row_start' => count($rows) > 0 ? $offset + 1 : 0,
                'row_end' => $offset + count($rows),
                'total_mode_adjusted' => $totalModeAdjusted,
            ]);

            $this->renderPrintHtml($data);
        } catch (Throwable $exception) {
            $this->logError('Erro ao imprimir relatório', $exception);
            $this->printReportError('Não foi possível gerar o relatório imprimível.', 500);
        }
    }

    /** @return array{allow_total_mode:bool,total_mode_adjusted:bool,page_size_ui:int,page_size:int,page:int,total_blocks:?int,offset:int} */
    private function printPagination(?int $totalRows, int $requestedPageSize, int $requestedPage): array
    {
        $requestedTotalMode = $requestedPageSize === 0;
        $allowTotalMode = $totalRows !== null && $totalRows <= self::LIMIT_PRINT;
        $totalModeAdjusted = $requestedTotalMode && !$allowTotalMode;
        $isTotalMode = $requestedTotalMode && $allowTotalMode;
        $pageSizeUi = $totalModeAdjusted ? 2000 : $requestedPageSize;
        $pageSize = $isTotalMode
            ? max(1, (int) $totalRows)
            : min(self::LIMIT_PRINT, max(100, $pageSizeUi));
        $page = $isTotalMode ? 1 : max(1, $requestedPage);
        $totalBlocks = $totalRows !== null ? max(1, (int) ceil($totalRows / $pageSize)) : null;
        if ($totalBlocks !== null) {
            $page = min($page, $totalBlocks);
        }

        return [
            'allow_total_mode' => $allowTotalMode,
            'total_mode_adjusted' => $totalModeAdjusted,
            'page_size_ui' => $pageSizeUi,
            'page_size' => $pageSize,
            'page' => $page,
            'total_blocks' => $totalBlocks,
            'offset' => $isTotalMode ? 0 : ($page - 1) * $pageSize,
        ];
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
    private function reportDataset(string $report, int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        return match ($report) {
            'payments'        => $this->exportPayments($tenantId, $filters, $limit, $offset, $orderBy),
            'open'            => $this->exportOpen($tenantId, $filters, $limit, $offset, $orderBy),
            'overdue'         => $this->exportOverdue($tenantId, $filters, $limit, $offset, $orderBy),
            'by_dimension'    => $this->exportByDimension($tenantId, $filters, $limit, $offset, $orderBy),
            'company_summary' => $this->exportCompanySummary($tenantId, $filters, $limit, $offset, $orderBy),
            'contribuintes'   => $this->exportContribuintes($tenantId, $filters, $limit, $offset, $orderBy),
            'escritorios'     => $this->exportEscritorios($tenantId, $filters, $limit, $offset, $orderBy),
            'master_data'     => $this->exportMasterData($tenantId),
            'repis_protocols' => $this->exportRepisProtocols($tenantId, $filters, $limit, $offset, $orderBy),
            default           => $this->exportFinancial($tenantId, $filters, $limit, $offset, $orderBy),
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
            'accountant_city' => $this->stringQuery('accountant_city'),
            'activity_id' => array_values(array_filter(array_map('intval', (array) ($_GET['activity_id'] ?? [])))),
            'regime_id' => $this->intQuery('regime_id'),
            'company_size_id' => $this->intQuery('company_size_id'),
            'accountant_id' => $this->intQuery('accountant_id'),
            'company_id' => $this->intQuery('company_id'),
            'registration_status' => $this->stringQuery('registration_status'),
            'status_repis' => $this->stringQuery('status_repis'),
            'direct_mail_enabled' => $this->stringQuery('direct_mail_enabled'),
            'registered_from' => $this->dateQuery('registered_from'),
            'registered_to' => $this->dateQuery('registered_to'),
            'cancelled_from' => $this->dateQuery('cancelled_from'),
            'cancelled_to' => $this->dateQuery('cancelled_to'),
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
        $where .= ' AND boletos.deleted_at IS NULL';

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $where .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if (in_array($filters['status'], ['open', 'paid', 'partial', 'cancelled', 'voided'], true)) {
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
        $where .= ' AND companies.deleted_at IS NULL';

        if ($filters['company_order'] === 'cancelled') {
            $where .= ' AND companies.status = 0';
        } elseif (in_array($filters['registration_status'], ['0', '1'], true)) {
            $where .= ' AND companies.status = :registration_status';
            $params['registration_status'] = (int) $filters['registration_status'];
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

        if ($filters['company_order'] === 'cancelled') {
            foreach (['cancelled_from' => 'companies.cancelled_at >= :cancelled_from', 'cancelled_to' => 'companies.cancelled_at <= :cancelled_to'] as $key => $condition) {
                if ($filters[$key] !== '') {
                    $where .= ' AND ' . $condition;
                    $params[$key] = $filters[$key];
                }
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

        $activityIds = array_values(array_filter((array) ($filters['activity_id'] ?? [])));
        if (!empty($activityIds)) {
            $placeholders = implode(',', array_map(fn($i) => ":activity_id_{$i}", array_keys($activityIds)));
            $where .= " AND companies.main_activity_id IN ({$placeholders})";
            foreach ($activityIds as $i => $id) {
                $params["activity_id_{$i}"] = $id;
            }
        }

        return [$where, $params];
    }

    /**
     * @return array{0:string,1:string,2:array<string,int|string>}
     */
    private function accountantReportClauses(int $tenantId, array $filters): array
    {
        $where = 'WHERE accountants.tenant_id = :tenant_id AND accountants.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        if (in_array($filters['registration_status'], ['0', '1'], true)) {
            $where .= ' AND accountants.status = :accountant_status';
            $params['accountant_status'] = (int) $filters['registration_status'];
        }

        if ($filters['accountant_city'] !== '') {
            $where .= " AND UPPER(CONCAT(TRIM(COALESCE(accountants.city, '')), '-', TRIM(COALESCE(accountants.uf, '')))) = :accountant_city";
            $params['accountant_city'] = $this->normalizeAccountantCityKey($filters['accountant_city']);
        }

        $companyJoinConditions = [
            'companies.id_contador = accountants.id',
            'companies.tenant_id = accountants.tenant_id',
            'companies.deleted_at IS NULL',
        ];
        $companyScoped = false;

        foreach ([
            'city_id' => 'companies.city_id',
            'regime_id' => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
        ] as $key => $column) {
            if ($filters[$key] > 0) {
                $companyJoinConditions[] = "{$column} = :{$key}";
                $params[$key] = $filters[$key];
                $companyScoped = true;
            }
        }

        $activityIds = array_values(array_filter((array) ($filters['activity_id'] ?? [])));
        if (!empty($activityIds)) {
            $placeholders = implode(',', array_map(fn($i) => ":activity_id_{$i}", array_keys($activityIds)));
            $companyJoinConditions[] = "companies.main_activity_id IN ({$placeholders})";
            foreach ($activityIds as $i => $id) {
                $params["activity_id_{$i}"] = $id;
            }
            $companyScoped = true;
        }

        if (in_array($filters['status_repis'], ['0', '1'], true)) {
            $companyJoinConditions[] = 'companies.status_repis = :status_repis';
            $params['status_repis'] = (int) $filters['status_repis'];
            $companyScoped = true;
        }

        if (in_array($filters['direct_mail_enabled'], ['0', '1'], true)) {
            $companyJoinConditions[] = 'companies.direct_mail_enabled = :direct_mail_enabled';
            $params['direct_mail_enabled'] = (int) $filters['direct_mail_enabled'];
            $companyScoped = true;
        }

        if ($companyScoped) {
            $where .= ' AND companies.id IS NOT NULL';
        }

        return [$where, 'LEFT JOIN companies ON ' . implode(' AND ', $companyJoinConditions), $params];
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
                    boletos.sitcs_net_credit_amount,
                    boletos.sitcs_distribution_amount,
                    boletos.fine_amount,
                    boletos.interest_amount,
                    boletos.bank_fee,
                    boletos.total_due_amount,
                    CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END AS balance_amount,
                    boletos.paid_at,
                    boletos.payment_source,
                    boletos.status,
                    companies.external_code,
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

    /** Valor efetivamente pertencente ao sindicato após as deduções registradas na baixa. */
    private function netPaidExpression(string $alias = 'boletos'): string
    {
        return "GREATEST(COALESCE({$alias}.amount_paid, 0)"
            . " - COALESCE({$alias}.bank_fee, 0)"
            . " - COALESCE({$alias}.sitcs_distribution_amount, 0), 0)";
    }

    private function netPaidValue(mixed $amountPaid, mixed $bankFee, mixed $sitcsDistribution): float
    {
        return max(0.0, (float) ($amountPaid ?? 0) - (float) ($bankFee ?? 0) - (float) ($sitcsDistribution ?? 0));
    }

    private function financialCards(PDO $pdo, string $where, array $params): array
    {
        $statement = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status = 'partial' THEN 1 ELSE 0 END) AS boletos_parciais,
                SUM(CASE WHEN boletos.status = 'open' THEN 1 ELSE 0 END) AS boletos_abertos,
                SUM(CASE WHEN boletos.status = 'cancelled' THEN 1 ELSE 0 END) AS boletos_cancelados,
                SUM(CASE WHEN boletos.status = 'voided' THEN 1 ELSE 0 END) AS boletos_desconsiderados,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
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

    private function companySummaryDimension(): string
    {
        $dimension = (string) ($_GET['dimension'] ?? 'general');

        return in_array($dimension, ['general', 'city', 'activity', 'accountant', 'size', 'regime', 'city_activity', 'city_accountant', 'registered_month', 'status'], true)
            ? $dimension
            : 'general';
    }

    private function companySummaryLabel(string $dimension): string
    {
        return match ($dimension) {
            'city' => "COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade')",
            'activity' => "COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE')",
            'accountant' => "COALESCE(accountants.name, 'Sem escritório')",
            'size' => "COALESCE(company_sizes.acronym, 'Sem porte')",
            'regime' => "COALESCE(regimes.name, 'Sem regime')",
            'city_activity' => "CONCAT(COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade'), ' / ', COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE'))",
            'city_accountant' => "CONCAT(COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade'), ' / ', COALESCE(accountants.name, 'Sem escritório'))",
            'registered_month' => "COALESCE(DATE_FORMAT(companies.registered_at, '%Y-%m'), 'Sem data de cadastro')",
            'status' => "CASE WHEN companies.status = 1 THEN 'Ativos' ELSE 'Inativos' END",
            default => "'Geral'",
        };
    }

    private function companyFrom(): string
    {
        return "FROM companies
                LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
                LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
                LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
                LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id";
    }

    private function companyEmailPresentSql(): string
    {
        return '(TRIM(COALESCE(companies.email_1, "")) <> ""
              OR TRIM(COALESCE(companies.email_2, "")) <> ""
              OR TRIM(COALESCE(companies.email_3, "")) <> "")';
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

        return in_array($mode, ['analytic', 'general', 'day', 'month', 'city', 'activity', 'accountant'], true) ? $mode : 'analytic';
    }

    private function openMode(): string
    {
        $mode = (string) ($_GET['open_mode'] ?? 'analytic');

        return in_array($mode, ['analytic', 'general', 'day'], true) ? $mode : 'analytic';
    }

    private function paymentsSql(string $where, string $mode, int $limit, int $offset = 0, string $orderBy = ''): string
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
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_recebido DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        if ($mode === 'day') {
            return "SELECT DATE(boletos.paid_at) AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY DATE(boletos.paid_at)
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'label DESC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        if ($mode === 'city') {
            return "SELECT COALESCE(CONCAT(cities.name, '/', cities.uf), 'Sem cidade') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_recebido DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        if ($mode === 'activity') {
            return "SELECT COALESCE(CONCAT(activities.cnae_code, ' - ', activities.description), 'Sem CNAE') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_recebido DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        if ($mode === 'accountant') {
            return "SELECT COALESCE(accountants.name, 'Sem escritório') AS label,
                    COUNT(*) AS boletos_total,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    SUM(COALESCE(boletos.amount_paid, 0)) AS valor_recebido
                 {$this->financialFrom()}
                 {$baseWhere}
                 GROUP BY label
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_recebido DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        if ($mode === 'month') {
            return $this->financialSelect() . "
                 {$this->financialFrom()}
                 {$baseWhere}
                 ORDER BY " . ($orderBy !== '' ? $orderBy : "DATE_FORMAT(boletos.paid_at, '%Y-%m') ASC, boletos.paid_at ASC, boletos.id ASC") . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        return $this->financialSelect() . "
             {$this->financialFrom()}
             {$baseWhere}
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'boletos.paid_at DESC, boletos.id DESC') . "
             LIMIT {$limit} OFFSET {$offset}";
    }

    private function openSql(string $where, string $mode, int $limit, int $offset = 0, string $orderBy = ''): string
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
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_em_aberto DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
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
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}";
        }

        return $this->financialSelect() . "
             {$this->financialFrom()}
             {$baseWhere}
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'boletos.due_date ASC, boletos.id ASC') . "
             LIMIT {$limit} OFFSET {$offset}";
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

    private function printTotalRows(string $report, int $tenantId, array $filters): ?int
    {
        $pdo = Database::getInstance()->getConnection();

        if ($report === 'financial') {
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $stmt = $pdo->prepare("SELECT COUNT(*) {$this->financialFrom()} {$where}");
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'payments') {
            $mode = in_array($filters['payment_mode'], ['analytic', 'general', 'day', 'month', 'city', 'activity', 'accountant'], true) ? $filters['payment_mode'] : 'analytic';
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $baseWhere = "{$where} AND boletos.status IN ('paid', 'partial') AND boletos.paid_at IS NOT NULL";
            if ($mode === 'analytic') {
                $stmt = $pdo->prepare("SELECT COUNT(*) {$this->financialFrom()} {$baseWhere}");
            } elseif ($mode === 'month') {
                $stmt = $pdo->prepare("SELECT COUNT(*) {$this->financialFrom()} {$baseWhere}");
            } else {
                $groupCol = match ($mode) {
                    'general' => 'contribution_types.id',
                    'day' => 'DATE(boletos.paid_at)',
                    'activity' => 'activities.id',
                    'accountant' => 'accountants.id',
                    default => 'cities.id',
                };
                $stmt = $pdo->prepare("SELECT COUNT(DISTINCT {$groupCol}) {$this->financialFrom()} {$baseWhere}");
            }
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'open') {
            $mode = in_array($filters['open_mode'], ['analytic', 'general', 'day'], true) ? $filters['open_mode'] : 'analytic';
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $baseWhere = "{$where} AND boletos.status IN ('open', 'partial')";
            if ($mode === 'analytic') {
                $stmt = $pdo->prepare("SELECT COUNT(*) {$this->financialFrom()} {$baseWhere}");
            } else {
                $groupCol = $mode === 'day' ? 'boletos.due_date' : 'contribution_types.id';
                $stmt = $pdo->prepare("SELECT COUNT(DISTINCT {$groupCol}) {$this->financialFrom()} {$baseWhere}");
            }
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'overdue') {
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $stmt = $pdo->prepare(
                "SELECT COUNT(DISTINCT companies.id) {$this->financialFrom()}
                 {$where} AND boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE()"
            );
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'contribuintes') {
            [$where, $params] = $this->companyWhere($tenantId, $filters);
            $stmt = $pdo->prepare("SELECT COUNT(*) {$this->companyFrom()} {$where}");
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'by_dimension') {
            $dimension = $this->dimension();
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $label = $dimension === 'type'
                ? "CONCAT(COALESCE(contribution_types.description, 'Sem tipo'), '|', boletos.exercise_year)"
                : $this->dimensionLabel($dimension);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM (SELECT {$label} AS group_key {$this->financialFrom()} {$where} GROUP BY group_key) print_groups");
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'company_summary') {
            [$where, $params] = $this->companyWhere($tenantId, $filters);
            $label = $this->companySummaryLabel($this->companySummaryDimension());
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM (SELECT {$label} AS group_key {$this->companyFrom()} {$where} GROUP BY group_key) print_groups");
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'escritorios') {
            [$where, $companyJoin, $params] = $this->accountantReportClauses($tenantId, $filters);
            $stmt = $pdo->prepare("SELECT COUNT(DISTINCT accountants.id) FROM accountants {$companyJoin} {$where}");
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        if ($report === 'master_data') {
            return 6;
        }

        if ($report === 'repis_protocols') {
            $where = 'WHERE rp.tenant_id = :tenant_id AND rp.deleted_at IS NULL';
            $params = ['tenant_id' => $tenantId];
            if ($filters['exercise_year'] > 0) {
                $where .= ' AND rp.exercise_year = :exercise_year';
                $params['exercise_year'] = $filters['exercise_year'];
            }
            if ($filters['accountant_id'] > 0) {
                $where .= ' AND companies.id_contador = :accountant_id';
                $params['accountant_id'] = $filters['accountant_id'];
            }
            if ($filters['company_id'] > 0) {
                $where .= ' AND rp.company_id = :company_id';
                $params['company_id'] = $filters['company_id'];
            }
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM repis_protocols rp
                 INNER JOIN companies ON companies.id = rp.company_id AND companies.tenant_id = rp.tenant_id
                 {$where}"
            );
            $stmt->execute($params);
            return (int) $stmt->fetchColumn();
        }

        return null;
    }

    private function exportFinancial(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $orderBy = $orderBy !== '' ? $orderBy : 'boletos.due_date DESC, boletos.id DESC';
        $statement = Database::getInstance()->getConnection()->prepare($this->financialSelect() . " {$this->financialFrom()} {$where} ORDER BY {$orderBy} LIMIT {$limit} OFFSET {$offset}");
        $statement->execute($params);

        return [[
            'Protocolo', 'Nosso Número', 'Contribuinte', 'CNPJ', 'Tipo', 'Exercício', 'Vencimento', 'Valor Original', 'Total Devido', 'Valor Pago', 'Saldo', 'Pagamento', 'Origem', 'Status',
        ], array_map([$this, 'financialCsvRow'], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportPayments(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $mode = in_array($filters['payment_mode'], ['analytic', 'general', 'day', 'month', 'city', 'activity', 'accountant'], true) ? $filters['payment_mode'] : 'analytic';
        $statement = Database::getInstance()->getConnection()->prepare($this->paymentsSql($where, $mode, $limit, $offset, $orderBy));
        $statement->execute($params);

        if ($mode !== 'analytic' && $mode !== 'month') {
            return [[
                'Agrupamento', 'Boletos', 'Contribuintes', 'Valor Recebido',
            ], array_map(static fn (array $row): array => [
                $row['label'], (int) $row['boletos_total'], (int) $row['contribuintes_total'], (float) $row['valor_recebido'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC))];
        }

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $hasBankFee = array_reduce(
            $rows,
            static fn (bool $carry, array $row): bool => $carry || (float) ($row['bank_fee'] ?? 0) > 0.0,
            false
        );
        $hasSitcsSplit = array_reduce(
            $rows,
            static fn (bool $carry, array $row): bool => $carry
                || (float) ($row['sitcs_net_credit_amount'] ?? 0) > 0.0
                || (float) ($row['sitcs_distribution_amount'] ?? 0) > 0.0,
            false
        );

        $headers = ['Dt. Pagto', 'Contrib.', 'CNPJ', 'Dt. Vencto', 'Valor', 'Desc.', 'Juros'];
        if ($hasBankFee) {
            $headers[] = 'Tarifa';
        }
        $headers[] = 'Pago pelo Contribuinte';
        if ($hasSitcsSplit) {
            $headers[] = 'Valor do Sindicato';
            $headers[] = 'Repasse SITCS';
        }
        $headers[] = 'Valor Líquido';

        return [$headers, array_map(function (array $row) use ($hasBankFee, $hasSitcsSplit): array {
            $interest = (float) ($row['fine_amount'] ?? 0) + (float) ($row['interest_amount'] ?? 0);
            $totalDue = (float) (($row['total_due_amount'] ?? 0) ?: ($row['amount_original'] ?? 0));
            $discount = max(0.0, (float) ($row['amount_original'] ?? 0) + $interest - $totalDue);
            $fee      = $hasBankFee    ? (float) ($row['bank_fee'] ?? 0)                 : 0.0;
            $repasse  = $hasSitcsSplit ? (float) ($row['sitcs_distribution_amount'] ?? 0) : 0.0;
            $rowTotal = $this->netPaidValue($row['amount_paid'] ?? 0, $fee, $repasse);
            $contributor = trim((string) ($row['external_code'] ?? '') . ' ' . (string) ($row['razao_social'] ?? ''));

            $exportRow = [
                $row['paid_at'],
                $contributor,
                (string) ($row['cnpj'] ?? ''),
                $row['due_date'],
                (float) ($row['amount_original'] ?? 0),
                $discount,
                $interest,
            ];
            if ($hasBankFee) {
                $exportRow[] = (float) ($row['bank_fee'] ?? 0);
            }
            $exportRow[] = (float) ($row['amount_paid'] ?? 0);
            if ($hasSitcsSplit) {
                $exportRow[] = (float) ($row['sitcs_net_credit_amount'] ?? 0);
                $exportRow[] = (float) ($row['sitcs_distribution_amount'] ?? 0);
            }
            $exportRow[] = $rowTotal;

            return $exportRow;
        }, $rows)];
    }

    private function exportOpen(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $mode = in_array($filters['open_mode'], ['analytic', 'general', 'day'], true) ? $filters['open_mode'] : 'analytic';
        $statement = Database::getInstance()->getConnection()->prepare($this->openSql($where, $mode, $limit, $offset, $orderBy));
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

    private function exportOverdue(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.cnpj, COUNT(*) AS boletos_vencidos, MIN(boletos.due_date) AS vencimento_mais_antigo, SUM({$this->balanceExpression()}) AS valor_vencido
             {$this->financialFrom()}
             {$where}
                AND boletos.status IN ('open', 'partial')
                AND boletos.due_date < CURDATE()
             GROUP BY companies.id, companies.razao_social, companies.cnpj
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_vencido DESC, companies.id ASC') . "
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);

        return [['Contribuinte', 'CNPJ', 'Qtd. Boletos', 'Vencimento Mais Antigo', 'Valor Vencido'], array_map(static fn (array $row): array => [
            $row['razao_social'], $row['cnpj'], (int) $row['boletos_vencidos'], $row['vencimento_mais_antigo'], (float) $row['valor_vencido'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportByDimension(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        $dimension = $this->dimension();
        [$where, $params] = $this->financialWhere($tenantId, $filters);
        if ($dimension === 'type') {
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT COALESCE(contribution_types.description, 'Sem tipo') AS label,
                    boletos.exercise_year,
                    COUNT(DISTINCT companies.id) AS contribuintes_total,
                    COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') THEN companies.id END) AS contribuintes_pagos,
                    SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN {$this->netPaidExpression()} ELSE 0 END) AS valor_liquido,
                    SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido
                 {$this->financialFrom()}
                 {$where}
                 GROUP BY contribution_types.id, contribution_types.description, boletos.exercise_year
                 ORDER BY " . ($orderBy !== '' ? $orderBy : 'boletos.exercise_year DESC, label ASC') . "
                 LIMIT {$limit} OFFSET {$offset}"
            );
            $statement->execute($params);

            return [['Descrição', 'Ano', 'Nro Emp.', 'Emp. pagas', 'Vlr. Líquido', 'Vlr. Recebido'], array_map(static fn (array $row): array => [
                $row['label'], (int) $row['exercise_year'], (int) $row['contribuintes_total'], (int) $row['contribuintes_pagos'], (float) $row['valor_liquido'], (float) $row['valor_recebido'],
            ], $statement->fetchAll(PDO::FETCH_ASSOC))];
        }

        $label = $this->dimensionLabel($dimension);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$label} AS label,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN {$this->balanceExpression()} ELSE 0 END) AS valor_em_aberto,
                SUM(CASE WHEN boletos.status <> 'voided' THEN 1 ELSE 0 END) AS boletos_total
             {$this->financialFrom()}
             {$where}
             GROUP BY label
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'valor_previsto DESC, label ASC') . "
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);

        return [['Dimensão', 'Previsto', 'Recebido', 'Em Aberto', 'Boletos'], array_map(static fn (array $row): array => [
            $row['label'], (float) $row['valor_previsto'], (float) $row['valor_recebido'], (float) $row['valor_em_aberto'], (int) $row['boletos_total'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportCompanySummary(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);
        $dimension = $this->companySummaryDimension();
        $label = $this->companySummaryLabel($dimension);
        $hasEmailSql = $this->companyEmailPresentSql();
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                {$label} AS label,
                COUNT(*) AS total,
                SUM(CASE WHEN companies.status = 1 THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN companies.status = 0 THEN 1 ELSE 0 END) AS inactive,
                SUM(CASE WHEN companies.status_repis = 1 THEN 1 ELSE 0 END) AS repis,
                SUM(CASE WHEN companies.direct_mail_enabled = 1 THEN 1 ELSE 0 END) AS direct_mail,
                SUM(CASE WHEN {$hasEmailSql} THEN 1 ELSE 0 END) AS with_email,
                SUM(CASE WHEN NOT {$hasEmailSql} THEN 1 ELSE 0 END) AS without_email
             {$this->companyFrom()}
             {$where}
             GROUP BY label
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'total DESC, label ASC') . "
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);

        return [['Agrupamento', 'Total', 'Ativos', 'Inativos', 'REPIS', 'Mala Direta', 'Com e-mail', 'Sem e-mail'], array_map(static fn (array $row): array => [
            $row['label'], (int) $row['total'], (int) $row['active'], (int) $row['inactive'], (int) $row['repis'], (int) $row['direct_mail'],
            (int) $row['with_email'], (int) $row['without_email'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function exportContribuintes(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $params] = $this->companyWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.cnpj, companies.phone, companies.email_1, cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code, regimes.name AS regime_name, company_sizes.acronym AS company_size_acronym, accountants.name AS accountant_name,
                    companies.registered_at, companies.cancelled_at, companies.cancellation_reason, companies.notes,
                    companies.status_repis, companies.direct_mail_enabled, companies.status,
                    companies.address, companies.number, companies.complement, companies.district, companies.zip_code
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
                 ORDER BY " . ($orderBy !== '' ? $orderBy : $this->companyOrder($filters)) . "
                 LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($filters['company_order'] === 'cancelled') {
            return [['Contribuinte', 'CNPJ', 'Escritório', 'Cancelado em', 'Motivo', 'Observações'], array_map(static fn (array $row): array => [
                $row['razao_social'], $row['cnpj'], $row['accountant_name'], $row['cancelled_at'], $row['cancellation_reason'], $row['notes'],
            ], $rows)];
        }
        $hasAddress = ($filters['direct_mail_enabled'] ?? '') === '1';
        $addressStr = static function (array $row): string {
            $street = trim(($row['address'] ?? '') . (($row['number'] ?? '') !== '' ? ', ' . $row['number'] : ''));
            return implode(' — ', array_filter([$street, $row['complement'], $row['district'], $row['zip_code']]));
        };
        $headers = ['Contribuinte', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Cadastro'];
        if ($hasAddress) {
            $headers[] = 'Endereço';
        }
        return [$headers, array_map(static function (array $row) use ($hasAddress, $addressStr): array {
            $data = [
                $row['razao_social'], $row['cnpj'], $row['phone'], $row['email_1'],
                $row['city_name'], $row['city_uf'], $row['cnae_code'], $row['regime_name'],
                $row['company_size_acronym'], $row['accountant_name'], $row['registered_at'],
            ];
            if ($hasAddress) {
                $data[] = $addressStr($row);
            }
            return $data;
        }, $rows)];
    }

    private function exportEscritorios(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        [$where, $companyJoin, $params] = $this->accountantReportClauses($tenantId, $filters);

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT accountants.name, accountants.trade_name, accountants.responsible_name,
                    {$this->accountantCityLabelSql()} AS city_group,
                    accountants.city, accountants.uf, accountants.email AS general_email, primary_contact.email AS primary_email,
                    primary_contact.phone, accountant_emails.contact_emails, COUNT(companies.id) AS total_contribuintes,
                    SUM(CASE WHEN companies.status_repis = 1 THEN 1 ELSE 0 END) AS contribuintes_repis,
                    accountants.address, accountants.number, accountants.complement, accountants.district, accountants.zip_code
             FROM accountants
             LEFT JOIN accountant_contacts primary_contact ON primary_contact.accountant_id = accountants.id AND primary_contact.tenant_id = accountants.tenant_id AND primary_contact.is_primary = 1
             {$this->accountantEmailsJoinSql()}
             {$companyJoin}
             {$where}
             GROUP BY accountants.id, primary_contact.email, primary_contact.phone, accountant_emails.contact_emails
             ORDER BY " . ($orderBy !== '' ? $orderBy : "
                CASE WHEN TRIM(COALESCE(accountants.city, '')) = '' THEN 1 ELSE 0 END ASC,
                accountants.city ASC,
                accountants.uf ASC,
                accountants.name ASC") . "
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);
        $rows = $this->normalizeAccountantEmailRows($statement->fetchAll(PDO::FETCH_ASSOC));

        $hasAddress = ($filters['direct_mail_enabled'] ?? '') === '1';
        $addressStr = static function (array $row): string {
            $street = trim(($row['address'] ?? '') . (($row['number'] ?? '') !== '' ? ', ' . $row['number'] : ''));
            return implode(' — ', array_filter([$street, $row['complement'], $row['district'], $row['zip_code']]));
        };
        $headers = ['Escritório', 'Fantasia', 'Responsável', 'Cidade', 'UF', 'E-mails', 'Telefone Principal', 'Contribuintes', 'REPIS'];
        if ($hasAddress) {
            $headers[] = 'Endereço';
        }
        return [$headers, array_map(static function (array $row) use ($hasAddress, $addressStr): array {
            $data = [
                $row['name'], $row['trade_name'], $row['responsible_name'],
                $row['city'], $row['uf'], $row['emails'], $row['phone'],
                (int) $row['total_contribuintes'], (int) $row['contribuintes_repis'],
            ];
            if ($hasAddress) {
                $data[] = $addressStr($row);
            }
            return $data;
        }, $rows)];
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

    private function exportRepisProtocols(int $tenantId, array $filters, int $limit = self::LIMIT_EXPORT, int $offset = 0, string $orderBy = ''): array
    {
        $where = 'WHERE rp.tenant_id = :tenant_id AND rp.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND rp.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['accountant_id'] > 0) {
            $where .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = $filters['accountant_id'];
        }

        if ($filters['company_id'] > 0) {
            $where .= ' AND rp.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT rp.exercise_year, rp.protocol_number, rp.situation,
                    rp.received_at, rp.issued_at, rp.notes, rp.source,
                    companies.razao_social, companies.cnpj,
                    accountants.name AS accountant_name
             FROM repis_protocols rp
             INNER JOIN companies ON companies.id = rp.company_id AND companies.tenant_id = rp.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
             ORDER BY " . ($orderBy !== '' ? $orderBy : 'rp.received_at DESC, rp.id DESC') . "
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);

        $situationLabels = ['approved' => 'Aprovado', 'pending' => 'Pendente', 'rejected' => 'Indeferido', 'revoked' => 'Revogado'];

        return [['Exercício', 'Contribuinte', 'CNPJ', 'Escritório', 'Protocolo', 'Situação', 'Recebido em', 'Expedido em', 'Origem', 'Observações'], array_map(static fn (array $row): array => [
            (int) $row['exercise_year'], $row['razao_social'], $row['cnpj'], $row['accountant_name'],
            $row['protocol_number'], $situationLabels[$row['situation']] ?? $row['situation'],
            $row['received_at'], $row['issued_at'],
            $row['source'] === 'legacy' ? 'SCVA' : 'Manual',
            $row['notes'],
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
            'SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id AND deleted_at IS NULL ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $current = (int) date('Y');

        return array_values(array_unique([$current, ...$years]));
    }

    private function defaultExerciseYear(int $tenantId): ?int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT MAX(exercise_year) FROM boletos WHERE tenant_id = :tenant_id AND deleted_at IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $value = $statement->fetchColumn();

        return $value !== false ? (int) $value : null;
    }

    private function options(string $table, string $labelColumn, int $tenantId): array
    {
        $where = 'tenant_id = :tenant_id';
        if ($table === 'accountants') {
            $where .= ' AND status = 1 AND deleted_at IS NULL';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, {$labelColumn} AS label FROM {$table} WHERE {$where} ORDER BY {$labelColumn} ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function companyOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id,
                    CONCAT(razao_social, ' (', cnpj, ')') AS label,
                    CONCAT(razao_social, ' ', cnpj, ' ', REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '')) AS search
             FROM companies
             WHERE tenant_id = :tenant_id AND deleted_at IS NULL
             ORDER BY razao_social ASC"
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

    private function accountantCityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT DISTINCT city, uf
             FROM accountants
             WHERE tenant_id = :tenant_id
               AND deleted_at IS NULL
               AND status = 1
               AND city IS NOT NULL
               AND TRIM(city) <> ''
             ORDER BY city ASC, uf ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $options = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $city = trim((string) ($row['city'] ?? ''));
            $uf = trim((string) ($row['uf'] ?? ''));

            if ($city === '') {
                continue;
            }

            $id = $this->normalizeAccountantCityKey($city . '-' . $uf);
            if ($id === '' || isset($options[$id])) {
                continue;
            }

            $options[$id] = [
                'id' => $id,
                'label' => $uf !== '' ? "{$city}/{$uf}" : $city,
            ];
        }

        return array_values($options);
    }

    private function normalizeAccountantCityKey(string $value): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', $value) ?? ''));
    }

    private function accountantCityLabelSql(): string
    {
        return "CASE
                    WHEN TRIM(COALESCE(accountants.city, '')) = '' THEN 'Sem cidade'
                    WHEN TRIM(COALESCE(accountants.uf, '')) = '' THEN TRIM(accountants.city)
                    ELSE CONCAT(TRIM(accountants.city), '/', TRIM(accountants.uf))
                END";
    }

    private function accountantEmailsJoinSql(): string
    {
        return "LEFT JOIN (
                    SELECT
                        tenant_id,
                        accountant_id,
                        GROUP_CONCAT(NULLIF(TRIM(email), '') ORDER BY is_primary DESC, id ASC SEPARATOR ', ') AS contact_emails
                    FROM accountant_contacts
                    WHERE TRIM(COALESCE(email, '')) <> ''
                      AND status = 1
                    GROUP BY tenant_id, accountant_id
                ) accountant_emails ON accountant_emails.accountant_id = accountants.id
                    AND accountant_emails.tenant_id = accountants.tenant_id";
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeAccountantEmailRows(array $rows): array
    {
        return array_map(function (array $row): array {
            $emails = [];
            foreach (['general_email', 'primary_email', 'contact_emails'] as $field) {
                $parts = preg_split('/[,;\r\n]+/', (string) ($row[$field] ?? '')) ?: [];
                foreach ($parts as $email) {
                    $email = trim($email);
                    if ($email === '') {
                        continue;
                    }
                    $key = mb_strtolower($email, 'UTF-8');
                    $emails[$key] = $email;
                }
                unset($row[$field]);
            }

            $row['emails'] = implode(', ', array_values($emails));

            return $row;
        }, $rows);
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
            "SELECT id, CONCAT(acronym, ' - ', name) AS label
             FROM company_sizes
             WHERE tenant_id = :tenant_id
             ORDER BY display_order ASC, acronym ASC, name ASC"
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

            if (is_string($key) && (str_starts_with($key, 'boletos_') || str_starts_with($key, 'total_') || str_starts_with($key, 'contribuintes_') || in_array($key, ['active', 'inactive', 'total', 'repis', 'direct_mail', 'with_email', 'without_email'], true))) {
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

            if ($normalizedKey === 'emails') {
                $parts = preg_split('/[,;\r\n]+/', (string) $value) ?: [];
                $row[$key] = implode(', ', array_filter(array_map(
                    static fn (string $email): ?string => DataMasker::maskEmail(trim($email)),
                    $parts
                )));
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
            'company_summary' => 'Resumo Cadastral por ' . $this->companySummaryTitle((string) ($_GET['dimension'] ?? 'general')),
            'contribuintes' => 'Listagem de Contribuintes',
            'escritorios' => 'Listagem de Escritórios por Município',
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
            'month' => 'Mês a Mês',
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

    private function companySummaryTitle(string $dimension): string
    {
        return match ($dimension) {
            'city' => 'Município',
            'activity' => 'Atividade',
            'accountant' => 'Escritório',
            'size' => 'Porte',
            'regime' => 'Regime',
            'city_activity' => 'Município / Atividade',
            'city_accountant' => 'Município / Escritório',
            'registered_month' => 'Mês de Cadastro',
            'status' => 'Status Cadastral',
            default => 'Geral',
        };
    }

    private function tenantPrintProfile(int $tenantId, array $user): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, cnpj, address, address_number, address_complement, district, city, state,
                    zip_code, inscricao_estadual, phone, site, COALESCE(logo_report, logo_boleto, logo) AS logo
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        $addressParts = array_filter([
            (string) ($tenant['address'] ?? ''),
            (string) ($tenant['address_number'] ?? ''),
            (string) ($tenant['address_complement'] ?? ''),
            (string) ($tenant['district'] ?? ''),
        ], static fn (string $value): bool => trim($value) !== '');
        $cityLine = trim((string) ($tenant['city'] ?? '') . '/' . (string) ($tenant['state'] ?? ''), '/');

        return [
            'name' => (string) ($tenant['name'] ?? ($user['tenant_name'] ?? 'Sindicato')),
            'cnpj' => (string) ($tenant['cnpj'] ?? ''),
            'address' => implode(', ', $addressParts),
            'city' => $cityLine,
            'zip_code' => (string) ($tenant['zip_code'] ?? ''),
            'inscricao_estadual' => (string) ($tenant['inscricao_estadual'] ?? ''),
            'phone' => (string) ($tenant['phone'] ?? ''),
            'site' => (string) ($tenant['site'] ?? ''),
            'logo' => (string) ($tenant['logo'] ?? ''),
        ];
    }

    private function printFilterSummary(int $tenantId, array $filters, array $sort = [], string $report = ''): array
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
        if (($filters['company_id'] ?? 0) > 0) {
            $add('Contribuinte', $this->lookupCompanyLabel((int) $filters['company_id'], $tenantId));
        }
        $add('Tipo', $this->lookupOptionLabel('contribution_types', 'description', (int) $filters['contribution_type_id'], $tenantId));
        $add('Status boleto', $this->statusText($filters['status']));
        $add('Cidade do contribuinte', $this->lookupCityLabel((int) $filters['city_id'], $tenantId));
        $add('Cidade do escritório', $this->accountantCityLabel((string) $filters['accountant_city']));
        $activityIds = array_values(array_filter((array) ($filters['activity_id'] ?? [])));
        $activityLabels = array_filter(array_map(fn(int $id) => $this->lookupActivityLabel($id, $tenantId), $activityIds));
        if (!empty($activityLabels)) {
            $add('CNAE', implode(', ', $activityLabels));
        }
        $add('Regime', $this->lookupOptionLabel('regimes', 'name', (int) $filters['regime_id'], $tenantId));
        $add('Porte', $this->lookupSizeLabel((int) $filters['company_size_id'], $tenantId));
        $add('Escritório', $this->lookupOptionLabel('accountants', 'name', (int) $filters['accountant_id'], $tenantId));
        $add('Vencimento de', $this->datePt((string) $filters['due_from']));
        $add('Vencimento até', $this->datePt((string) $filters['due_to']));
        $add('Pagamento de', $this->datePt((string) $filters['paid_from']));
        $add('Pagamento até', $this->datePt((string) $filters['paid_to']));
        $add('Cadastro de', $this->datePt((string) $filters['registered_from']));
        $add('Cadastro até', $this->datePt((string) $filters['registered_to']));
        $add('Cancelado de', $this->datePt((string) ($filters['cancelled_from'] ?? '')));
        $add('Cancelado até', $this->datePt((string) ($filters['cancelled_to'] ?? '')));

        $dimension = (string) ($_GET['dimension'] ?? '');
        if ($dimension !== '') {
            $add('Modelo do resumo', $report === 'company_summary' ? $this->companySummaryTitle($dimension) : $this->dimensionTitle($dimension));
        }
        $paymentMode = (string) ($filters['payment_mode'] ?? '');
        if ($paymentMode !== '') {
            $add('Modelo de pagas', trim($this->modeSuffix($paymentMode), ' -'));
        }
        $openMode = (string) ($filters['open_mode'] ?? '');
        if ($openMode !== '') {
            $add('Modelo de em aberto', trim($this->modeSuffix($openMode), ' -'));
        }
        $companyOrderLabels = [
            'alphabetic' => 'Geral por ordem alfabética', 'code' => 'Geral por código',
            'activity' => 'Por atividade', 'accountant' => 'Por escritório', 'city' => 'Por município',
            'city_activity' => 'Município / Atividade', 'city_accountant' => 'Município / Escritório',
            'cancelled' => 'Cancelados', 'registered_at' => 'Data de cadastro',
        ];
        $companyOrder = (string) ($filters['company_order'] ?? '');
        if ($companyOrder !== '') {
            $add('Modelo da listagem', $companyOrderLabels[$companyOrder] ?? $companyOrder);
        }
        $yesNo = static fn (string $value): string => $value === '1' ? 'Sim' : ($value === '0' ? 'Não' : '');
        $registrationStatus = (string) ($filters['registration_status'] ?? '');
        $add('Status cadastro', $registrationStatus === '1' ? 'Ativo' : ($registrationStatus === '0' ? 'Inativo' : ''));
        $add('REPIS', $yesNo((string) ($filters['status_repis'] ?? '')));
        $add('Mala direta', $yesNo((string) ($filters['direct_mail_enabled'] ?? '')));
        if (($sort['source'] ?? 'none') !== 'none' && trim((string) ($sort['column'] ?? '')) !== '') {
            $add('Ordenação', trim((string) $sort['column']) . ' (' . (($sort['direction'] ?? 'asc') === 'desc' ? 'decrescente' : 'crescente') . ')');
        }

        return $summary;
    }

    private function lookupCompanyLabel(int $id, int $tenantId): string
    {
        if ($id <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT razao_social FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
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

    private function accountantCityLabel(string $value): string
    {
        $key = $this->normalizeAccountantCityKey($value);
        if ($key === '') {
            return '';
        }

        $position = strrpos($key, '-');
        if ($position === false) {
            return $key;
        }

        $city = substr($key, 0, $position);
        $uf = substr($key, $position + 1);

        return $uf !== '' ? "{$city}/{$uf}" : $city;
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
            'voided' => 'Desconsiderado',
            default => '',
        };
    }

    private function renderPrintHtml(array $data): void
    {
        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__, 2) . '/views/relatorios/templates/print.php';
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     * @return array<int, array<int, mixed>>
     */
    /** @return array{column:string,index:int|null,direction:string,source:string} */
    private function printSortRequest(string $report, array $filters): array
    {
        if ($report === 'escritorios') {
            return [
                'column' => 'Cidade / Escritório',
                'index' => null,
                'direction' => 'asc',
                'source' => 'default_accountants_city',
            ];
        }

        if ($report === 'contribuintes' && ($filters['company_order'] ?? '') !== 'cancelled') {
            if (in_array($filters['company_order'] ?? '', ['city', 'city_activity', 'city_accountant'], true)) {
                return [
                    'column' => 'Cidade / Contribuinte',
                    'index' => null,
                    'direction' => 'asc',
                    'source' => 'default_contribuintes_city',
                ];
            }
            return ['column' => '', 'index' => null, 'direction' => 'asc', 'source' => 'none'];
        }

        $name = trim((string) ($_GET['sort_col_name'] ?? ''));
        $index = array_key_exists('sort_col_index', $_GET) && is_numeric($_GET['sort_col_index'])
            ? max(0, (int) $_GET['sort_col_index'])
            : null;
        $direction = (string) ($_GET['sort_dir'] ?? '') === 'desc' ? 'desc' : 'asc';

        if ($name !== '' || $index !== null) {
            return [
                'column' => $name,
                'index' => $index,
                'direction' => $direction,
                'source' => 'table',
            ];
        }

        if ($report === 'payments' && (($filters['payment_mode'] ?? 'analytic') === 'analytic')) {
            return [
                'column' => 'Contribuinte',
                'index' => null,
                'direction' => 'asc',
                'source' => 'default_payments_contributor',
            ];
        }

        return [
            'column' => '',
            'index' => null,
            'direction' => 'asc',
            'source' => 'none',
        ];
    }

    /** Resolve a user-visible sort to a fixed SQL expression before LIMIT/OFFSET. */
    private function printOrderSql(string $report, array $filters, array &$sort): string
    {
        if (($sort['source'] ?? '') === 'default_accountants_city') {
            return "CASE WHEN TRIM(COALESCE(accountants.city, '')) = '' THEN 1 ELSE 0 END ASC, accountants.city ASC, accountants.uf ASC, accountants.name ASC";
        }
        if (($sort['source'] ?? '') === 'default_contribuintes_city') {
            return "CASE WHEN TRIM(COALESCE(cities.name, '')) = '' THEN 1 ELSE 0 END ASC, cities.name ASC, cities.uf ASC, companies.razao_social ASC, companies.id ASC";
        }

        $column = trim((string) ($sort['column'] ?? ''));
        if ($column === '' && isset($sort['index']) && is_int($sort['index'])) {
            $screenHeaders = match ($report) {
                'payments' => ($filters['payment_mode'] ?? 'analytic') === 'analytic'
                    ? ['Contribuinte', 'Tipo', 'Pagamento', 'Valor pago', 'Origem', 'Status', 'Nosso Nº / Protocolo']
                    : ['Agrupamento', 'Boletos', 'Contribuintes', 'Valor recebido'],
                'open' => ($filters['open_mode'] ?? 'analytic') === 'analytic'
                    ? ['Contribuinte', 'Tipo', 'Exercício', 'Vencimento', 'Original', 'Pago', 'Saldo', 'Status', 'Protocolo']
                    : ['Agrupamento', 'Boletos', 'Contribuintes', 'Em aberto', 'Vencido'],
                'overdue' => ['Contribuinte', 'Tipos', 'Boletos vencidos', 'Vencimento mais antigo', 'Valor vencido'],
                'by_dimension' => ['Dimensão', 'Emitidos', 'Pagos', 'Vencidos', 'Previsto', 'Recebido', 'Em aberto'],
                'company_summary' => ['Agrupamento', 'Total', 'Ativos', 'Inativos', 'REPIS', 'Mala direta', 'Com e-mail', 'Sem e-mail'],
                'repis_protocols' => ['Contribuinte', 'Exercício', 'Protocolo', 'Recebido em', 'Situação', 'Expedido em', 'Escritório', 'Origem'],
                default => ['Contribuinte', 'Tipo', 'Exercício', 'Vencimento', 'Original', 'Pago', 'Saldo', 'Status', 'Protocolo'],
            };
            $column = (string) ($screenHeaders[$sort['index']] ?? '');
            $sort['column'] = $column;
        }

        $key = $this->normalizeSortLabel($column);
        $mode = $report === 'payments' ? (string) ($filters['payment_mode'] ?? 'analytic') : (string) ($filters['open_mode'] ?? 'analytic');
        $grouped = ($report === 'payments' && !in_array($mode, ['analytic', 'month'], true))
            || ($report === 'open' && $mode !== 'analytic');
        if ($grouped) {
            $map = [
                'agrupamento' => 'label', 'boletos' => 'boletos_total', 'contribuintes' => 'contribuintes_total',
                'valor recebido' => 'valor_recebido', 'em aberto' => 'valor_em_aberto', 'vencido' => 'valor_vencido',
            ];
        } else {
            $map = match ($report) {
                'payments' => [
                    'contribuinte' => 'companies.razao_social', 'tipo' => 'contribution_types.description',
                    'pagamento' => 'boletos.paid_at', 'valor pago' => 'boletos.amount_paid',
                    'valor do sindicato' => 'boletos.sitcs_net_credit_amount', 'repasse sitcs' => 'boletos.sitcs_distribution_amount',
                    'origem' => 'boletos.payment_source', 'status' => 'boletos.status',
                    'nosso n protocolo' => 'COALESCE(boletos.nosso_numero, boletos.protocol)',
                ],
                'open', 'financial' => [
                    'contribuinte' => 'companies.razao_social', 'tipo' => 'contribution_types.description',
                    'exercicio' => 'boletos.exercise_year', 'vencimento' => 'boletos.due_date',
                    'original' => 'boletos.amount_original', 'pago' => 'boletos.amount_paid',
                    'saldo' => $this->balanceExpression(), 'status' => 'boletos.status', 'protocolo' => 'boletos.protocol',
                ],
                'overdue' => [
                    'contribuinte' => 'companies.razao_social', 'boletos vencidos' => 'boletos_vencidos',
                    'vencimento mais antigo' => 'vencimento_mais_antigo', 'valor vencido' => 'valor_vencido',
                ],
                'by_dimension' => [
                    'dimensao' => 'label', 'descricao' => 'label', 'ano' => 'boletos.exercise_year',
                    'nro emp' => 'contribuintes_total', 'emp pagas' => 'contribuintes_pagos',
                    'previsto' => 'valor_previsto', 'recebido' => 'valor_recebido', 'em aberto' => 'valor_em_aberto',
                    'vlr liquido' => 'valor_liquido', 'vlr recebido' => 'valor_recebido', 'boletos' => 'boletos_total',
                ],
                'company_summary' => [
                    'agrupamento' => 'label', 'total' => 'total', 'ativos' => 'active', 'inativos' => 'inactive',
                    'repis' => 'repis', 'mala direta' => 'direct_mail',
                    'com e mail' => 'with_email', 'sem e mail' => 'without_email',
                ],
                'contribuintes' => [
                    'contribuinte' => 'companies.razao_social', 'escritorio' => 'accountants.name',
                    'cancelado em' => 'companies.cancelled_at', 'motivo' => 'companies.cancellation_reason', 'observacoes' => 'companies.notes',
                ],
                'repis_protocols' => [
                    'contribuinte' => 'companies.razao_social', 'exercicio' => 'rp.exercise_year',
                    'protocolo' => 'rp.protocol_number', 'recebido em' => 'rp.received_at', 'situacao' => 'rp.situation',
                    'expedido em' => 'rp.issued_at', 'escritorio' => 'accountants.name', 'origem' => 'rp.source',
                ],
                default => [],
            };
        }

        $expression = $map[$key] ?? '';
        if ($expression === '') {
            $sort['source'] = 'none';
            $sort['column'] = '';
            return '';
        }

        $direction = ($sort['direction'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $secondary = str_contains($expression, 'label') ? 'label ASC' : match ($report) {
            'repis_protocols' => 'rp.id ASC',
            'contribuintes' => 'companies.id ASC',
            'by_dimension', 'company_summary' => 'label ASC',
            'overdue' => 'companies.id ASC',
            default => 'boletos.id ASC',
        };
        return "{$expression} {$direction}, {$secondary}";
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     * @param array{column:string,index:int|null,direction:string,source:string} $sort
     * @return array<int, array<int, mixed>>
     */
    private function applyPrintSort(array $headers, array $rows, array $sort): array
    {
        if ($rows === []) {
            return $rows;
        }

        if (($sort['source'] ?? '') === 'default_contribuintes_city') {
            $cityIdx  = array_search('Cidade', $headers, true);
            $ufIdx    = array_search('UF', $headers, true);
            $nameIdx  = array_search('Contribuinte', $headers, true);
            usort($rows, function (array $a, array $b) use ($cityIdx, $ufIdx, $nameIdx): int {
                $cityA = $cityIdx !== false ? (string) ($a[$cityIdx] ?? '') : '';
                $cityB = $cityIdx !== false ? (string) ($b[$cityIdx] ?? '') : '';
                $ufA   = $ufIdx !== false ? (string) ($a[$ufIdx] ?? '') : '';
                $ufB   = $ufIdx !== false ? (string) ($b[$ufIdx] ?? '') : '';
                $nameA = $nameIdx !== false ? (string) ($a[$nameIdx] ?? '') : '';
                $nameB = $nameIdx !== false ? (string) ($b[$nameIdx] ?? '') : '';
                $emptyCityA = trim($cityA) === '' ? 1 : 0;
                $emptyCityB = trim($cityB) === '' ? 1 : 0;
                if ($emptyCityA !== $emptyCityB) {
                    return $emptyCityA - $emptyCityB;
                }
                $cmp = strcasecmp($cityA, $cityB) ?: strcasecmp($ufA, $ufB);
                return $cmp ?: strcasecmp($nameA, $nameB);
            });
            return $rows;
        }

        $hasIndex = $sort['index'] !== null;
        $hasName = trim($sort['column']) !== '';
        if (!$hasIndex && !$hasName) {
            return $rows;
        }

        $name = $sort['column'];
        $index = -1;

        if ($hasName) {
            $index = $this->printSortIndexByName($headers, $name);
            if ($index < 0) {
                return $rows;
            }
        }

        if (!$hasName && $hasIndex) {
            $candidateIndex = max(0, (int) $sort['index']);
            if (array_key_exists($candidateIndex, $headers)) {
                $index = $candidateIndex;
            }
        }

        if (!array_key_exists($index, $headers)) {
            return $rows;
        }

        $direction = $sort['direction'] === 'desc' ? 'desc' : 'asc';

        $header = (string) ($headers[$index] ?? '');
        usort($rows, function (array $a, array $b) use ($index, $direction, $header): int {
            $cmp = $this->comparePrintSortValues($a[$index] ?? null, $b[$index] ?? null, $header);
            return $direction === 'desc' ? -$cmp : $cmp;
        });

        return $rows;
    }

    /** @param array<int, string> $headers */
    private function printSortIndexByName(array $headers, string $name): int
    {
        $target = $this->normalizeSortLabel($name);
        if ($target === '') {
            return -1;
        }

        $aliases = [
            'contribuinte' => ['contrib', 'contribuinte'],
            'pagamento' => ['dt pagto', 'pagamento'],
            'valor pago' => ['vlr total', 'valor pago', 'valor'],
            'protocolo' => ['boleto', 'protocolo', 'nosso n protocolo', 'nosso no protocolo'],
            'nosso n protocolo' => ['nosso n protocolo', 'nosso no protocolo', 'boleto', 'protocolo'],
            'nosso no protocolo' => ['nosso n protocolo', 'nosso no protocolo', 'boleto', 'protocolo'],
            'status' => ['st', 'status'],
            'vencimento' => ['dt vencto', 'vencimento'],
            'original' => ['valor', 'original'],
        ];
        $candidates = $aliases[$target] ?? [$target];

        foreach ($headers as $index => $header) {
            $headerText = $this->normalizeSortLabel($header);
            foreach ($candidates as $candidate) {
                $candidate = $this->normalizeSortLabel($candidate);
                if ($headerText === $candidate || str_contains($headerText, $candidate) || str_contains($candidate, $headerText)) {
                    return (int) $index;
                }
            }
        }

        return -1;
    }

    private function comparePrintSortValues(mixed $left, mixed $right, string $header = ''): int
    {
        $leftValue = $this->printSortValue($left, $header);
        $rightValue = $this->printSortValue($right, $header);

        if (is_float($leftValue) && is_float($rightValue)) {
            return $leftValue <=> $rightValue;
        }

        return strnatcasecmp((string) $leftValue, (string) $rightValue);
    }

    private function printSortValue(mixed $value, string $header = ''): string|float
    {
        if ($value === null) {
            return '';
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return '';
        }

        $headerKey = $this->normalizeSortLabel($header);
        if (in_array($headerKey, ['contrib', 'contribuinte'], true)) {
            $text = preg_replace('/^\s*\d+\s+(?=\S)/', '', $text) ?? $text;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            return $text;
        }

        $moneyLike = str_replace(['R$', '.', ' '], ['', '', ''], $text);
        $moneyLike = str_replace(',', '.', $moneyLike);
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $moneyLike) === 1) {
            return (float) $moneyLike;
        }

        return $this->normalizeSortLabel($text);
    }

    private function normalizeSortLabel(string $value): string
    {
        $value = trim(mb_strtolower($value, 'UTF-8'));
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim($value);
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

    /**
     * Compacts dense print datasets without changing the CSV contract.
     * @param array<int,string> $headers
     * @param array<int,array<int,mixed>> $rows
     * @return array{headers:array<int,string>,rows:array<int,array<int,mixed>>,profile:string,orientation:string,month_group_keys?:array<int,string>}
     */
    private function printLayout(string $report, array $filters, array $headers, array $rows): array
    {
        $index = static fn (string $name): int|false => array_search($name, $headers, true);
        $value = static fn (array $row, int|false $position): mixed => $position === false ? null : ($row[$position] ?? null);
        $text = static fn (mixed $item): string => trim((string) ($item ?? ''));
        $join = static function (mixed $first, mixed $second, string $secondLabel = '') use ($text): string {
            $firstText = $text($first);
            $secondText = $text($second);
            if ($secondText === '') {
                return $firstText;
            }
            return $firstText . ($firstText !== '' ? "\n" : '') . $secondLabel . $secondText;
        };
        $money = fn (mixed $item): string => 'R$ ' . $this->moneyPt((float) ($item ?? 0));
        $date = fn (mixed $item): string => $this->datePt((string) ($item ?? '')) ?: '-';

        if ($report === 'financial') {
            return [
                'profile' => 'financial-analytic',
                'orientation' => 'landscape',
                'headers' => ['Boleto', 'Contribuinte / CNPJ', 'Tipo / Exercício', 'Datas', 'Original / Devido', 'Pago / Saldo', 'Origem / Status'],
                'rows' => array_map(fn (array $row): array => [
                    $join($value($row, $index('Protocolo')), $value($row, $index('Nosso Número')), 'Nosso nº '),
                    $join($value($row, $index('Contribuinte')), $value($row, $index('CNPJ'))),
                    $join($value($row, $index('Tipo')), $value($row, $index('Exercício')), 'Exercício '),
                    $join('Venc. ' . $date($value($row, $index('Vencimento'))), $value($row, $index('Pagamento')) ? 'Pag. ' . $date($value($row, $index('Pagamento'))) : ''),
                    $join($money($value($row, $index('Valor Original'))), $money($value($row, $index('Total Devido'))), 'Devido '),
                    $join($money($value($row, $index('Valor Pago'))), $money($value($row, $index('Saldo'))), 'Saldo '),
                    $join(
                        $value($row, $index('Origem')),
                        $this->statusText($text($value($row, $index('Status')))) ?: $value($row, $index('Status'))
                    ),
                ], $rows),
            ];
        }

        if ($report === 'open' && $index('Contribuinte') !== false) {
            return [
                'profile' => 'financial-analytic',
                'orientation' => 'landscape',
                'headers' => ['Boleto', 'Contribuinte / CNPJ', 'Tipo / Exercício', 'Vencimento', 'Original / Devido', 'Pago / Saldo', 'Status'],
                'rows' => array_map(fn (array $row): array => [
                    $join($value($row, $index('Protocolo')), $value($row, $index('Nosso Número')), 'Nosso nº '),
                    $join($value($row, $index('Contribuinte')), $value($row, $index('CNPJ'))),
                    $join($value($row, $index('Tipo')), $value($row, $index('Exercício')), 'Exercício '),
                    $date($value($row, $index('Vencimento'))),
                    $join($money($value($row, $index('Valor Original'))), $money($value($row, $index('Total Devido'))), 'Devido '),
                    $join($money($value($row, $index('Valor Pago'))), $money($value($row, $index('Saldo'))), 'Saldo '),
                    $this->statusText($text($value($row, $index('Status')))) ?: $value($row, $index('Status')),
                ], $rows),
            ];
        }

        if ($report === 'payments' && $index('Dt. Pagto') !== false) {
            $isMonth = ($filters['payment_mode'] ?? '') === 'month';
            $layout = [
                'profile' => 'payments-analytic',
                'orientation' => 'landscape',
                'headers' => ['Pagamento / Vencimento', 'Contribuinte / CNPJ', 'Composição', 'Distribuição', 'Pago pelo Contribuinte', 'Valor Líquido'],
                'rows' => array_map(function (array $row) use ($index, $value, $join, $money, $date): array {
                    $distribution = [];
                    if ($index('Valor do Sindicato') !== false) $distribution[] = 'Sindicato ' . $money($value($row, $index('Valor do Sindicato')));
                    if ($index('Tarifa') !== false) $distribution[] = 'Tarifa ' . $money($value($row, $index('Tarifa')));
                    if ($index('Repasse SITCS') !== false) $distribution[] = 'Repasse ' . $money($value($row, $index('Repasse SITCS')));
                    return [
                        $join($date($value($row, $index('Dt. Pagto'))), $date($value($row, $index('Dt. Vencto'))), 'Venc. '),
                        $join($value($row, $index('Contrib.')), $value($row, $index('CNPJ'))),
                        $join($money($value($row, $index('Valor'))), 'Desc. ' . $money($value($row, $index('Desc.'))) . ' · Juros ' . $money($value($row, $index('Juros')))),
                        implode("\n", $distribution) ?: '-',
                        (float) $value($row, $index('Pago pelo Contribuinte')),
                        (float) $value($row, $index('Valor Líquido')),
                    ];
                }, $rows),
            ];
            if ($isMonth) {
                $layout['month_group_keys'] = array_map(
                    static fn (array $row): string => substr((string) ($row[$index('Dt. Pagto')] ?? ''), 0, 7),
                    $rows
                );
            }
            return $layout;
        }

        if ($report === 'contribuintes' && $index('Telefone') !== false) {
            $hasAddress = $index('Endereço') !== false;
            $cityUf = static fn (array $row): string => trim($text($value($row, $index('Cidade'))) . '/' . $text($value($row, $index('UF'))), '/');
            return [
                'profile' => 'contributors',
                'orientation' => 'landscape',
                'headers' => ['Contribuinte / CNPJ', 'Contato', $hasAddress ? 'Localização' : 'Cidade / UF', 'CNAE', 'Regime / Porte', 'Escritório', 'Cadastro'],
                'rows' => array_map(fn (array $row): array => [
                    $join($value($row, $index('Contribuinte')), $value($row, $index('CNPJ'))),
                    $join($value($row, $index('Telefone')), $value($row, $index('Email Principal'))),
                    $hasAddress
                        ? $join($value($row, $index('Endereço')), $cityUf($row))
                        : $cityUf($row),
                    $value($row, $index('CNAE')),
                    $join($value($row, $index('Regime')), $value($row, $index('Porte'))),
                    $value($row, $index('Escritório')),
                    $date($value($row, $index('Cadastro'))),
                ], $rows),
            ];
        }

        if ($report === 'contribuintes') {
            return [
                'profile' => 'contributors-cancelled',
                'orientation' => 'landscape',
                'headers' => ['Contribuinte / CNPJ', 'Escritório', 'Cancelado em', 'Motivo', 'Observações'],
                'rows' => array_map(fn (array $row): array => [
                    $join($value($row, $index('Contribuinte')), $value($row, $index('CNPJ'))),
                    $value($row, $index('Escritório')),
                    $date($value($row, $index('Cancelado em'))),
                    $value($row, $index('Motivo')),
                    $value($row, $index('Observações')),
                ], $rows),
            ];
        }

        if ($report === 'escritorios') {
            $hasAddress = $index('Endereço') !== false;
            $cityUf = static fn (array $row): string => trim($text($value($row, $index('Cidade'))) . '/' . $text($value($row, $index('UF'))), '/');
            return [
                'profile' => 'accountants',
                'orientation' => 'landscape',
                'headers' => ['Escritório / Fantasia', 'Responsável', $hasAddress ? 'Localização' : 'Cidade / UF', 'Contato', 'Contribuintes', 'REPIS'],
                'rows' => array_map(fn (array $row): array => [
                    $join($value($row, $index('Escritório')), $value($row, $index('Fantasia'))),
                    $value($row, $index('Responsável')),
                    $hasAddress
                        ? $join($value($row, $index('Endereço')), $cityUf($row))
                        : $cityUf($row),
                    $join($value($row, $index('Telefone Principal')), $value($row, $index('E-mails'))),
                    $value($row, $index('Contribuintes')),
                    $value($row, $index('REPIS')),
                ], $rows),
            ];
        }

        $orientation = count($headers) <= 6 ? 'portrait' : 'landscape';
        return ['profile' => 'standard', 'orientation' => $orientation, 'headers' => $headers, 'rows' => $rows];
    }

    private function reportSummaryMatrixGlobal(string $report, int $tenantId, array $filters): array
    {
        if ($report !== 'financial') {
            return [];
        }

        [$where, $params] = $this->financialWhere($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT COALESCE(contribution_types.description, 'Sem tipo') AS label,
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS total,
                    SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS original_amount,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN 1 ELSE 0 END) AS open_count
             {$this->financialFrom()} {$where}
             GROUP BY contribution_types.id, contribution_types.description
             ORDER BY contribution_types.description ASC"
        );
        $statement->execute($params);
        $types = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($types === []) {
            return [];
        }

        return [
            'first_header' => 'Tipo de contribuição',
            'columns' => ['Total', 'Pagas', 'Valor total', 'Em aberto'],
            'rows' => array_map(fn (array $type): array => [
                'label' => (string) $type['label'],
                'values' => [
                    (string) (int) $type['total'],
                    (string) (int) $type['paid_count'],
                    $this->moneyPt((float) $type['original_amount']),
                    (string) (int) $type['open_count'],
                ],
            ], $types),
        ];
    }

    private function reportSummaryMetricsGlobal(
        string $report,
        int $tenantId,
        array $filters,
        array $pageHeaders,
        array $pageRows,
        ?array $totals,
        ?int $totalRows
    ): array {
        $pdo = Database::getInstance()->getConnection();
        $money = fn (float $value): string => 'R$ ' . $this->moneyPt($value);

        if ($report === 'payments' && ($filters['payment_mode'] ?? '') === 'month') {
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $statement = $pdo->prepare(
                "SELECT DATE_FORMAT(boletos.paid_at, '%Y-%m') AS month_key,
                        SUM({$this->netPaidExpression()}) AS net_total,
                        COUNT(DISTINCT companies.id) AS company_count,
                        SUM(COALESCE(boletos.sitcs_distribution_amount, 0)) AS repasse_total
                 {$this->financialFrom()} {$where}
                   AND boletos.status IN ('paid', 'partial') AND boletos.paid_at IS NOT NULL
                 GROUP BY month_key ORDER BY month_key ASC"
            );
            $statement->execute($params);
            $monthNames = ['01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril', '05' => 'Maio', '06' => 'Junho',
                '07' => 'Julho', '08' => 'Agosto', '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'];
            $metrics = [];
            $grandNet = 0.0;
            $grandRepasse = 0.0;
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                [$year, $month] = array_pad(explode('-', (string) $row['month_key']), 2, '');
                $net = (float) $row['net_total'];
                $grandNet += $net;
                $grandRepasse += (float) $row['repasse_total'];
                $metrics[] = [
                    'label' => ($monthNames[$month] ?? $month) . '/' . $year,
                    'value' => $money($net),
                    'count' => (string) (int) $row['company_count'],
                ];
            }
            $metrics[] = [
                'label' => 'Total Geral',
                'value' => $money($grandNet),
                'count' => (string) (int) ($totals['contribuintes_total'] ?? 0),
            ];
            if ($grandRepasse > 0) {
                $metrics[] = ['label' => 'Total Repasse SITCS', 'value' => $money($grandRepasse), 'count' => ''];
            }
            return $metrics;
        }

        if (in_array($report, ['payments', 'open'], true)) {
            return $this->reportSummaryMetrics($report, $pageHeaders, $pageRows, $totals, $tenantId, $filters);
        }

        if ($report === 'overdue') {
            [$where, $params] = $this->financialWhere($tenantId, $filters);
            $statement = $pdo->prepare(
                "SELECT COUNT(DISTINCT companies.id) AS companies_total, COUNT(*) AS parcels_total,
                        SUM({$this->balanceExpression()}) AS overdue_total
                 {$this->financialFrom()} {$where}
                   AND boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE()"
            );
            $statement->execute($params);
            $row = $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
            return [
                ['label' => 'Contribuintes Inadimplentes', 'value' => (string) (int) ($row['companies_total'] ?? 0)],
                ['label' => 'Parcelas Vencidas', 'value' => (string) (int) ($row['parcels_total'] ?? 0)],
                ['label' => 'Valor Vencido', 'value' => $money((float) ($row['overdue_total'] ?? 0))],
            ];
        }

        if ($report === 'contribuintes') {
            [$where, $params] = $this->companyWhere($tenantId, $filters);
            $statement = $pdo->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN accountants.id IS NOT NULL THEN 1 ELSE 0 END) AS with_accountant,
                        SUM(CASE WHEN TRIM(COALESCE(companies.email_1, '')) <> '' THEN 1 ELSE 0 END) AS with_email,
                        SUM(CASE WHEN cities.id IS NOT NULL THEN 1 ELSE 0 END) AS with_city
                 {$this->companyFrom()} {$where}"
            );
            $statement->execute($params);
            $row = $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
            return [
                ['label' => 'Contribuintes Listados', 'value' => (string) (int) ($row['total'] ?? 0)],
                ['label' => 'Com Escritório', 'value' => (string) (int) ($row['with_accountant'] ?? 0)],
                ['label' => 'Com E-mail Principal', 'value' => (string) (int) ($row['with_email'] ?? 0)],
                ['label' => 'Com Cidade', 'value' => (string) (int) ($row['with_city'] ?? 0)],
            ];
        }

        if ($report === 'repis_protocols') {
            $limit = max(1, (int) ($totalRows ?? self::LIMIT_EXPORT));
            [$headers, $rows] = $this->reportDataset($report, $tenantId, $filters, $limit, 0);
            return $this->reportSummaryMetrics($report, $headers, $rows, null, $tenantId, $filters);
        }

        if (in_array($report, ['by_dimension', 'company_summary', 'escritorios', 'master_data'], true)) {
            $limit = max(1, (int) ($totalRows ?? self::LIMIT_EXPORT));
            [$headers, $rows] = $this->reportDataset($report, $tenantId, $filters, $limit, 0);
            return $this->reportSummaryMetrics($report, $headers, $rows, null, $tenantId, $filters);
        }

        return [];
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, mixed>> $rows
     * @param array<string, mixed>|null $totals
     * @param array<string, mixed> $filters
     * @return array<int, array{label:string,value:string}>
     */
    private function reportSummaryMetrics(string $report, array $headers, array $rows, ?array $totals, int $tenantId, array $filters): array
    {
        $indexOf = static fn (string $header): int|false => array_search($header, $headers, true);
        $sum = static function (int|false $index) use ($rows): float {
            if ($index === false) {
                return 0.0;
            }

            return array_reduce($rows, static fn (float $carry, array $row): float => $carry + (float) ($row[$index] ?? 0), 0.0);
        };
        $countFilled = static function (int|false $index) use ($rows): int {
            if ($index === false) {
                return 0;
            }

            return count(array_filter($rows, static fn (array $row): bool => trim((string) ($row[$index] ?? '')) !== ''));
        };
        $money = fn (float $value): string => 'R$ ' . $this->moneyPt($value);

        if ($report === 'payments' && ($filters['payment_mode'] ?? '') === 'month' && !empty($rows)) {
            $paidAtIdx  = $indexOf('Dt. Pagto');
            $netPaidIdx = $indexOf('Valor Líquido');
            $repasseIdx = $indexOf('Repasse SITCS');
            $cnpjIdx    = $indexOf('CNPJ');
            if ($paidAtIdx !== false && $netPaidIdx !== false) {
                $groups       = [];
                $totalRepasse = 0.0;
                foreach ($rows as $row) {
                    $ym = substr((string) ($row[$paidAtIdx] ?? ''), 0, 7);
                    if ($ym === '') {
                        continue;
                    }
                    if (!isset($groups[$ym])) {
                        $groups[$ym] = ['net' => 0.0, 'cnpjs' => []];
                    }
                    $groups[$ym]['net'] += max(0.0, (float) ($row[$netPaidIdx] ?? 0));
                    if ($repasseIdx !== false) {
                        $totalRepasse += (float) ($row[$repasseIdx] ?? 0);
                    }
                    if ($cnpjIdx !== false) {
                        $cnpj = trim((string) ($row[$cnpjIdx] ?? ''));
                        if ($cnpj !== '') {
                            $groups[$ym]['cnpjs'][$cnpj] = true;
                        }
                    }
                }
                ksort($groups);
                $monthNames = ['01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril',
                               '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto',
                               '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'];
                $metrics   = [];
                $grandNet  = 0.0;
                $allCnpjs  = [];
                foreach ($groups as $ym => $data) {
                    [$year, $month] = explode('-', $ym);
                    $label     = ($monthNames[$month] ?? $month) . '/' . $year;
                    $count     = count($data['cnpjs']);
                    $metrics[] = [
                        'label' => $label,
                        'value' => $money($data['net']),
                        'count' => $count > 0 ? (string) $count : '',
                    ];
                    $grandNet += $data['net'];
                    $allCnpjs += $data['cnpjs'];
                }
                $totalCount = count($allCnpjs);
                $metrics[]  = [
                    'label' => 'Total Geral',
                    'value' => $money($grandNet),
                    'count' => $totalCount > 0 ? (string) $totalCount : '',
                ];
                if ($repasseIdx !== false && $totalRepasse > 0.0) {
                    $metrics[] = ['label' => 'Total Repasse SITCS', 'value' => $money($totalRepasse), 'count' => ''];
                }
                return $metrics;
            }
        }

        if ($report === 'payments' && $totals !== null) {
            $metrics = [
                ['label' => 'Número de Parcelas', 'value' => (string) ((int) ($totals['boletos_total'] ?? 0))],
                ['label' => 'Valor das Contribuições', 'value' => $money((float) ($totals['valor_original'] ?? 0))],
                ['label' => 'Descontos', 'value' => $money((float) ($totals['discount_total'] ?? 0))],
                ['label' => 'Juros', 'value' => $money((float) ($totals['juros_mora_total'] ?? 0))],
            ];

            $selectedTypeId = (int) ($filters['contribution_type_id'] ?? 0);
            $selectedCategory = $selectedTypeId > 0
                ? $this->contributionTypeCategory($tenantId, $selectedTypeId)
                : null;

            if ($selectedCategory === 'sindical') {
                $metrics[] = ['label' => 'Repasse SITCS', 'value' => $money((float) $totals['sitcs_repasse_total'])];
            } elseif ($selectedTypeId === 0) {
                $metrics[] = ['label' => 'Tarifas', 'value' => $money((float) ($totals['custo_tarifa_total'] ?? 0))];
                $metrics[] = ['label' => 'Repasse SITCS', 'value' => $money((float) ($totals['sitcs_repasse_total'] ?? 0))];
            } else {
                $metrics[] = ['label' => 'Tarifas', 'value' => $money((float) ($totals['custo_tarifa_total'] ?? 0))];
            }

            $metrics[] = ['label' => 'Total Recebido', 'value' => $money((float) ($totals['valor_recebido'] ?? 0))];
            $metrics[] = ['label' => 'Total Líquido', 'value' => $money((float) ($totals['valor_liquido'] ?? 0))];

            return $metrics;
        }

        if ($report === 'open' && $totals !== null) {
            return [
                ['label' => 'Número de Parcelas', 'value' => (string) ((int) ($totals['boletos_abertos'] ?? 0) + (int) ($totals['boletos_parciais'] ?? 0))],
                ['label' => 'Valor em Aberto', 'value' => $money((float) ($totals['valor_em_aberto'] ?? 0))],
                ['label' => 'Valor Vencido', 'value' => $money((float) ($totals['valor_vencido'] ?? 0))],
            ];
        }

        if ($report === 'by_dimension' && $indexOf('Descrição') !== false) {
            return [
                ['label' => 'Agrupamentos', 'value' => (string) count($rows)],
                ['label' => 'Empresas', 'value' => (string) ((int) $sum($indexOf('Nro Emp.')))],
                ['label' => 'Empresas Pagas', 'value' => (string) ((int) $sum($indexOf('Emp. pagas')))],
                ['label' => 'Valor Líquido', 'value' => $money($sum($indexOf('Vlr. Líquido')))],
                ['label' => 'Valor Recebido', 'value' => $money($sum($indexOf('Vlr. Recebido')))],
            ];
        }

        return match ($report) {
            'open' => [
                ['label' => 'Número de Parcelas', 'value' => (string) ((int) $sum($indexOf('Boletos')) ?: count($rows))],
                ['label' => 'Contribuintes', 'value' => (string) ((int) $sum($indexOf('Contribuintes')) ?: $countFilled($indexOf('Contribuinte')))],
                ['label' => 'Valor em Aberto', 'value' => $money($sum($indexOf('Valor Em Aberto')) ?: $sum($indexOf('Saldo')))],
                ['label' => 'Valor Vencido', 'value' => $money($sum($indexOf('Valor Vencido')))],
            ],
            'overdue' => [
                ['label' => 'Contribuintes Inadimplentes', 'value' => (string) count($rows)],
                ['label' => 'Parcelas Vencidas', 'value' => (string) ((int) $sum($indexOf('Qtd. Boletos')))],
                ['label' => 'Valor Vencido', 'value' => $money($sum($indexOf('Valor Vencido')))],
            ],
            'by_dimension' => [
                ['label' => 'Agrupamentos', 'value' => (string) count($rows)],
                ['label' => 'Boletos', 'value' => (string) ((int) $sum($indexOf('Boletos')))],
                ['label' => 'Previsto', 'value' => $money($sum($indexOf('Previsto')))],
                ['label' => 'Recebido', 'value' => $money($sum($indexOf('Recebido')) ?: $sum($indexOf('Vlr. Recebido')))],
            ],
            'company_summary' => [
                ['label' => 'Contribuintes', 'value' => (string) ((int) $sum($indexOf('Total')))],
                ['label' => 'Ativos', 'value' => (string) ((int) $sum($indexOf('Ativos')))],
                ['label' => 'Inativos', 'value' => (string) ((int) $sum($indexOf('Inativos')))],
                ['label' => 'REPIS', 'value' => (string) ((int) $sum($indexOf('REPIS')))],
                ['label' => 'Mala Direta', 'value' => (string) ((int) $sum($indexOf('Mala Direta')))],
                ['label' => 'Com E-mail', 'value' => (string) ((int) $sum($indexOf('Com e-mail')) ?: $sum($indexOf('Com E-mail')))],
                ['label' => 'Sem E-mail', 'value' => (string) ((int) $sum($indexOf('Sem e-mail')) ?: $sum($indexOf('Sem E-mail')))],
            ],
            'contribuintes' => [
                ['label' => 'Contribuintes Listados', 'value' => (string) count($rows)],
                ['label' => 'Com Escritório', 'value' => (string) $countFilled($indexOf('Escritório'))],
                ['label' => 'Com E-mail Principal', 'value' => (string) $countFilled($indexOf('Email Principal'))],
                ['label' => 'Com Cidade', 'value' => (string) $countFilled($indexOf('Cidade'))],
            ],
            'escritorios' => [
                ['label' => 'Escritórios Listados', 'value' => (string) count($rows)],
                ['label' => 'Contribuintes Vinculados', 'value' => (string) ((int) $sum($indexOf('Contribuintes')))],
                ['label' => 'Contribuintes REPIS', 'value' => (string) ((int) $sum($indexOf('REPIS')))],
                ['label' => 'Com E-mail', 'value' => (string) $countFilled($indexOf('E-mails'))],
            ],
            'master_data' => [
                ['label' => 'Registros', 'value' => (string) ((int) $sum($indexOf('Total')))],
                ['label' => 'Ativos', 'value' => (string) ((int) $sum($indexOf('Ativos')))],
                ['label' => 'Inativos', 'value' => (string) ((int) $sum($indexOf('Inativos')))],
                ['label' => 'Categorias', 'value' => (string) count($rows)],
            ],
            'repis_protocols' => [
                ['label' => 'Protocolos', 'value' => (string) count($rows)],
                ['label' => 'Aprovados', 'value' => (string) $this->printValueCount($rows, $indexOf('Situação'), 'Aprovado')],
                ['label' => 'Pendentes', 'value' => (string) $this->printValueCount($rows, $indexOf('Situação'), 'Pendente')],
                ['label' => 'Indeferidos', 'value' => (string) $this->printValueCount($rows, $indexOf('Situação'), 'Indeferido')],
            ],
            default => [],
        };
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function printValueCount(array $rows, int|false $index, string $expected): int
    {
        if ($index === false) {
            return 0;
        }

        return count(array_filter($rows, static fn (array $row): bool => (string) ($row[$index] ?? '') === $expected));
    }

    private function contributionTypeCategory(int $tenantId, int $contributionTypeId): ?string
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT category FROM contribution_types WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $contributionTypeId, 'tenant_id' => $tenantId]);
        $category = $statement->fetchColumn();

        return in_array($category, ['sindical', 'patronal', 'outro'], true) ? (string) $category : null;
    }

    private function moneyPt(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private function isMoneyHeader(string $header): bool
    {
        return preg_match('/valor|previsto|recebido|aberto|vencido|saldo|pago|devido|desc|juros|tarifa|vlr/i', $header) === 1;
    }

    private function isDateHeader(string $header): bool
    {
        return preg_match('/data|dt\.|vencimento|vencto|pagamento|pagto|cadastro|validado|override/i', $header) === 1;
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
