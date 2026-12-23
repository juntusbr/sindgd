<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankingApiException;
use App\Banking\BankProviderRegistry;
use App\Banking\StatementProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\BankReconciliationService;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class ArrecadacaoController extends Controller
{
    private const BANK_STATEMENT_LIMIT = 100;

    #[OA\Get(
        path: '/api/arrecadacao/stats',
        operationId: 'arrecadacaoStats',
        summary: 'Cards de resumo de arrecadação',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Cards retornados com filtros e listas de apoio.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function stats(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->whereClause($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                    SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                    SUM(CASE WHEN boletos.status = 'partial' THEN 1 ELSE 0 END) AS boletos_parciais,
                    SUM(CASE WHEN boletos.status = 'open' THEN 1 ELSE 0 END) AS boletos_abertos,
                    SUM(CASE WHEN boletos.status = 'cancelled' THEN 1 ELSE 0 END) AS boletos_cancelados,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                    COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') AND COALESCE(boletos.amount_paid, 0) > 0 THEN boletos.company_id END) AS contribuintes_pagantes,
                    COUNT(DISTINCT CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN boletos.company_id END) AS contribuintes_inadimplentes,
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                    SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE()
                        THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_vencido
                 FROM boletos
                 INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 {$where}"
            );
            $statement->execute($params);
            $cards = $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
            $forecast = (float) ($cards['valor_previsto'] ?? 0.0);
            $overdue = (float) ($cards['valor_vencido'] ?? 0.0);
            $received = (float) ($cards['valor_recebido'] ?? 0.0);
            $cards['taxa_inadimplencia'] = $forecast > 0.0 ? round(($overdue / $forecast) * 100, 2) : 0.0;
            $cards['taxa_recebimento'] = $forecast > 0.0 ? round(($received / $forecast) * 100, 2) : 0.0;

            $this->respond(true, [
                'cards' => $cards,
                'filters' => $filters,
                'years' => $this->availableYears($tenantId),
                'contribution_types' => $this->contributionTypes($tenantId),
                'companies' => $this->companies($tenantId),
                'accountants' => $this->accountants($tenantId),
                'cities' => $this->cities($tenantId),
                // Usado pela aba Balanço para decidir se os campos REPIS
                // (Protocoladas/Expedidos/Indeferidos) vêm automaticamente
                // da integração com o sistema de Certificados (via
                // /api/repis/sindg-balance) ou continuam manuais.
                'sindg_certificates_active' => $this->sindgCertificatesActive($tenantId),
            ], 'Resumo de arrecadação carregado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar resumo de arrecadação', $exception);
            $this->respond(false, [], 'Não foi possível carregar o resumo de arrecadação.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/by-type',
        operationId: 'arrecadacaoByType',
        summary: 'Arrecadacao agrupada por tipo de contribuicao',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Linhas por tipo retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function byType(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            [$where, $params] = $this->whereClause($tenantId, $this->filters());
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    contribution_types.id,
                    contribution_types.description,
                    COUNT(*) AS boletos_total,
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                    SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                    SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                    SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto,
                    SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE()
                        THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_vencido
                 FROM boletos
                 INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 {$where}
                 GROUP BY contribution_types.id, contribution_types.description
                 ORDER BY contribution_types.description ASC"
            );
            $statement->execute($params);

            $this->respond(true, array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Arrecadação por tipo carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar arrecadação por tipo', $exception);
            $this->respond(false, [], 'Não foi possível carregar a arrecadação por tipo.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/by-accountant',
        operationId: 'arrecadacaoByAccountant',
        summary: 'Arrecadacao agrupada por escritorio de contabilidade',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Linhas por escritorio retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function byAccountant(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);

            $this->respond(true, $this->byAccountantRows($tenantId, $this->filters()), 'Arrecadação por escritório carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar arrecadação por escritório', $exception);
            $this->respond(false, [], 'Não foi possível carregar a arrecadação por escritório.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/by-city',
        operationId: 'arrecadacaoByCity',
        summary: 'Arrecadacao agrupada por cidade',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Linhas por cidade retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function byCity(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);

            $this->respond(true, $this->byCityRows($tenantId, $this->filters()), 'Arrecadação por cidade carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar arrecadação por cidade', $exception);
            $this->respond(false, [], 'Não foi possível carregar a arrecadação por cidade.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/overdue',
        operationId: 'arrecadacaoOverdue',
        summary: 'Lista de contribuintes inadimplentes (ate 300 linhas)',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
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
            $filters = $this->filters();
            [$where, $params] = $this->whereClause($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    companies.id AS company_id,
                    companies.razao_social,
                    companies.cnpj,
                    COUNT(*) AS boletos_vencidos,
                    MIN(boletos.due_date) AS vencimento_mais_antigo,
                    GROUP_CONCAT(DISTINCT contribution_types.description ORDER BY contribution_types.description SEPARATOR ', ') AS tipos,
                    SUM(GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0)) AS valor_vencido
                 FROM boletos
                 INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 {$where}
                    AND boletos.status IN ('open', 'partial')
                    AND boletos.due_date < CURDATE()
                 GROUP BY companies.id, companies.razao_social, companies.cnpj
                 ORDER BY valor_vencido DESC, vencimento_mais_antigo ASC
                 LIMIT 300"
            );
            $statement->execute($params);

            $this->respond(true, array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Inadimplência carregada.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar inadimplência', $exception);
            $this->respond(false, [], 'Não foi possível carregar a inadimplência.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/batches',
        operationId: 'arrecadacaoBatches',
        summary: 'Lotes de geracao de boletos (ate 200 linhas)',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lotes retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function batches(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $where = 'WHERE billing_batches.tenant_id = :tenant_id';
            $params = ['tenant_id' => $tenantId];

            if ($filters['exercise_year'] > 0) {
                $where .= ' AND billing_batches.exercise_year = :exercise_year';
                $params['exercise_year'] = $filters['exercise_year'];
            }

            if ($filters['contribution_type_id'] > 0) {
                $where .= ' AND billing_batches.contribution_type_id = :contribution_type_id';
                $params['contribution_type_id'] = $filters['contribution_type_id'];
            }

            if ($filters['due_from'] !== '') {
                $where .= ' AND billing_batches.due_date >= :due_from';
                $params['due_from'] = $filters['due_from'];
            }

            if ($filters['due_to'] !== '') {
                $where .= ' AND billing_batches.due_date <= :due_to';
                $params['due_to'] = $filters['due_to'];
            }

            [$existsSql, $existsParams] = $this->batchBoletoExistsClause($filters);
            if ($existsSql !== '') {
                $where .= $existsSql;
                $params = array_merge($params, $existsParams);
            }

            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    billing_batches.id,
                    billing_batches.exercise_year,
                    billing_batches.due_date,
                    billing_batches.status,
                    billing_batches.total_boletos,
                    billing_batches.total_amount,
                    billing_batches.created_at,
                    contribution_types.description AS contribution_type_description,
                    users.name AS created_by_name
                 FROM billing_batches
                 INNER JOIN contribution_types ON contribution_types.id = billing_batches.contribution_type_id
                    AND contribution_types.tenant_id = billing_batches.tenant_id
                 LEFT JOIN users ON users.id = billing_batches.created_by
                 {$where}
                 ORDER BY billing_batches.id DESC
                 LIMIT 200"
            );
            $statement->execute($params);

            $this->respond(true, array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Lotes carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar lotes de arrecadação', $exception);
            $this->respond(false, [], 'Não foi possível carregar os lotes.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/payments',
        operationId: 'arrecadacaoPayments',
        summary: 'Pagamentos registrados (boletos pagos/parciais, ate 200 linhas)',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pagamentos retornados.',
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
            [$where, $params] = $this->whereClause($tenantId, $this->filters());
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    boletos.id,
                    boletos.protocol,
                    boletos.exercise_year,
                    boletos.due_date,
                    boletos.amount_original,
                    boletos.amount_paid,
                    boletos.paid_at,
                    boletos.payment_source,
                    boletos.status,
                    companies.razao_social,
                    companies.cnpj,
                    contribution_types.description AS contribution_type_description
                 FROM boletos
                 INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 {$where}
                    AND boletos.status IN ('paid', 'partial')
                    AND boletos.paid_at IS NOT NULL
                 ORDER BY boletos.paid_at DESC, boletos.id DESC
                 LIMIT 200"
            );
            $statement->execute($params);

            $this->respond(true, array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Pagamentos carregados.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar pagamentos de arrecadação', $exception);
            $this->respond(false, [], 'Não foi possível carregar os pagamentos.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/export',
        operationId: 'arrecadacaoExport',
        summary: 'Exportar arrecadacao em CSV (ate 5000 linhas)',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'due_from',             in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'due_to',               in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_from',            in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'paid_to',              in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'company_id',           in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',              in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV de arrecadacao.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function export(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            [$where, $params] = $this->whereClause($tenantId, $filters);
            $statement = Database::getInstance()->getConnection()->prepare(
                "SELECT
                    boletos.protocol,
                    companies.razao_social,
                    companies.cnpj,
                    contribution_types.description AS tipo_descricao,
                    boletos.exercise_year,
                    boletos.due_date,
                    boletos.amount_original,
                    boletos.amount_paid,
                    boletos.paid_at,
                    boletos.payment_source,
                    boletos.status
                 FROM boletos
                 INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 {$where}
                 ORDER BY boletos.due_date DESC, boletos.id DESC
                 LIMIT 5000"
            );
            $statement->execute($params);

            Logger::write('Exportação de arrecadação solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
            ]);
            $this->auditLog('ARRECADACAO_EXPORT', 'arrecadacao', null, [], [
                'filters' => $filters,
            ], $tenantId);

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="arrecadacao_' . date('Ymd_His') . '.csv"');

            $output = fopen('php://output', 'w');

            if ($output === false) {
                return;
            }

            fputcsv($output, [
                'Protocolo',
                'Contribuinte',
                'CNPJ',
                'Tipo de Contribuição',
                'Exercício',
                'Vencimento',
                'Valor Original',
                'Valor Pago',
                'Data Pagamento',
                'Origem Pagamento',
                'Status',
            ], ';');

            while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
                fputcsv($output, [
                    $row['protocol'],
                    $row['razao_social'],
                    DataMasker::maskDocument((string) ($row['cnpj'] ?? '')),
                    $row['tipo_descricao'],
                    $row['exercise_year'],
                    $row['due_date'],
                    number_format((float) $row['amount_original'], 2, ',', ''),
                    number_format((float) ($row['amount_paid'] ?? 0), 2, ',', ''),
                    $row['paid_at'],
                    $row['payment_source'],
                    $row['status'],
                ], ';');
            }
        } catch (Throwable $exception) {
            $this->logError('Erro ao exportar arrecadação', $exception);
            $this->respond(false, [], 'Não foi possível exportar a arrecadação.', 500);
        }
    }

    public function printDashboard(): void
    {
        $user = $this->requireAccess(false);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->filters();
            $section = $this->printSection();
            $data = [
                'section' => $section,
                'title' => $this->printSectionTitle($section),
                'tenant' => $this->tenantPrintProfile($tenantId, $user),
                'filters' => $this->printFilterSummary($tenantId, $filters),
                'cards' => $this->statsCardsData($tenantId, $filters),
                'by_type' => [],
                'by_accountant' => [],
                'by_city' => [],
                'overdue' => [],
                'batches' => [],
                'payments' => [],
                'generated_at' => date('d/m/Y H:i'),
            ];

            if ($section === 'full' || $section === 'tipo') {
                $data['by_type'] = $this->byTypeRows($tenantId, $filters);
            }

            if ($section === 'full' || $section === 'escritorio') {
                $data['by_accountant'] = $this->byAccountantRows($tenantId, $filters);
            }

            if ($section === 'full' || $section === 'cidade') {
                $data['by_city'] = $this->byCityRows($tenantId, $filters);
            }

            if ($section === 'full' || $section === 'inadimplencia') {
                $data['overdue'] = $this->overdueRows($tenantId, $filters);
            }

            if ($section === 'full' || $section === 'lotes') {
                $data['batches'] = $this->batchRows($tenantId, $filters);
            }

            if ($section === 'full' || $section === 'pagamentos') {
                $data['payments'] = $this->paymentRows($tenantId, $filters);
            }

            Logger::write('Painel de arrecadação imprimível aberto', 'INFO', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'section' => $section,
            ]);

            $this->renderPrintHtml($data);
        } catch (Throwable $exception) {
            $this->logError('Erro ao imprimir painel de arrecadação', $exception);
            $this->printError('Não foi possível gerar a impressão da arrecadação.', 500);
        }
    }

    public function collectionBalance(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $yearA    = max(1900, (int) ($_GET['year_a'] ?? 0));
            $yearB    = max(1900, (int) ($_GET['year_b'] ?? 0));
            $typeId   = isset($_GET['contribution_type_id']) && $_GET['contribution_type_id'] !== ''
                ? (int) $_GET['contribution_type_id'] : null;

            [$summary, $monthly] = $this->collectionBalanceData($tenantId, $yearA, $yearB, $typeId);

            $this->respond(true, [
                'year_a'  => $yearA,
                'year_b'  => $yearB,
                'summary' => $summary,
                'monthly' => $monthly,
            ], 'Balanço de arrecadação carregado.');
        } catch (Throwable $exception) {
            $this->logError('Erro ao carregar balanço de arrecadação', $exception);
            $this->respond(false, [], 'Não foi possível carregar o balanço de arrecadação.');
        }
    }

    /**
     * Se a integração deste tenant com o sistema de Certificados
     * (Direção 2 — Balanço REPIS) está ativa — mesmo dado que
     * ConfiguracoesController::sindgCertificatesStatus() já expõe na
     * tela de Configurações. Usado pela aba Balanço de Arrecadação para
     * decidir se os campos REPIS vêm automaticamente ou continuam
     * manuais.
     */
    private function sindgCertificatesActive(int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT status FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchColumn() === 'active';
    }

    public function printBalance(): void
    {
        $user = $this->requireAccess(false);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $yearA    = max(1900, (int) ($_GET['year_a'] ?? 0));
            $yearB    = max(1900, (int) ($_GET['year_b'] ?? 0));
            $typeId   = isset($_GET['contribution_type_id']) && $_GET['contribution_type_id'] !== ''
                ? (int) $_GET['contribution_type_id'] : null;

            [$summary, $monthly] = $this->collectionBalanceData($tenantId, $yearA, $yearB, $typeId);

            $data = [
                'title'         => 'Balanço de Arrecadação',
                'tenant'        => $this->tenantPrintProfile($tenantId, $user),
                'year_a'        => $yearA,
                'year_b'        => $yearB,
                'summary'       => $summary,
                'monthly'       => $monthly,
                'repis_protoc'  => max(0, (int) ($_GET['repis_protoc'] ?? 0)),
                'repis_exped'   => max(0, (int) ($_GET['repis_exped'] ?? 0)),
                'repis_indefer' => max(0, (int) ($_GET['repis_indefer'] ?? 0)),
                'repis_contribuintes' => max(0, (int) ($_GET['repis_contribuintes'] ?? 0)),
                'generated_at'  => date('d/m/Y H:i'),
            ];

            Logger::write('Balanço de arrecadação imprimível aberto', 'INFO', [
                'tenant_id' => $tenantId,
                'year_a'    => $yearA,
                'year_b'    => $yearB,
            ]);

            header('Content-Type: text/html; charset=utf-8');
            require dirname(__DIR__, 2) . '/views/arrecadacao/templates/print_balance.php';
        } catch (Throwable $exception) {
            $this->logError('Erro ao imprimir balanço de arrecadação', $exception);
            $this->printError('Não foi possível gerar a impressão do balanço de arrecadação.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/bank-statements/accounts',
        operationId: 'arrecadacaoBankStatementAccounts',
        summary: 'Contas bancarias com credencial de extrato configurada',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Contas e flag de permissao retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankStatementAccounts(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                ba.id,
                ba.number AS account_number,
                ba.digit AS account_digit,
                ba.account_type,
                b.code_febraban AS bank_code_febraban,
                b.name AS bank_name,
                br.code AS branch_code,
                br.digit AS branch_digit,
                bac.provider,
                bac.environment,
                bac.status AS credential_status
             FROM bank_accounts ba
             INNER JOIN bank_branches br ON br.id = ba.branch_id
                AND br.tenant_id = ba.tenant_id
             INNER JOIN banks b ON b.id = br.bank_id
                AND b.tenant_id = ba.tenant_id
             INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
             WHERE ba.tenant_id = :tenant_id
               AND ba.status = 1
               AND ba.account_type <> 'unused'
               AND b.code_febraban IN (:bb_febraban, :sicoob_febraban)
               AND bac.status IN ('configured', 'testing', 'active')
             ORDER BY b.name, br.code, ba.number"
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'bb_febraban' => BankProviderRegistry::FEBRABAN_BB,
            'sicoob_febraban' => BankProviderRegistry::FEBRABAN_SICOOB,
        ]);

        $this->respond(true, [
            'accounts' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'can_query' => $this->hasPermission(Permissions::TENANT_ARRECADACAO_BANK_STATEMENT, $user),
        ], 'Contas de extrato carregadas.');
    }

    #[OA\Get(
        path: '/api/arrecadacao/bank-statements',
        operationId: 'arrecadacaoBankStatements',
        summary: 'Historico de consultas de extrato bancario',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Consultas de extrato retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankStatements(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $accountId = $this->intQuery('bank_account_id');
        $params = ['tenant_id' => $tenantId];
        $where = 'WHERE bsq.tenant_id = :tenant_id';
        if ($accountId > 0) {
            $where .= ' AND bsq.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $accountId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                bsq.id, bsq.bank_account_id, bsq.provider, bsq.date_from, bsq.date_to,
                bsq.status, bsq.saldo_atual, bsq.saldo_anterior, bsq.saldo_bloqueado,
                bsq.total_credit, bsq.total_debit, bsq.entry_count, bsq.error_message,
                bsq.created_at, users.name AS created_by_name,
                banks.name AS bank_name, banks.code_febraban, br.code AS branch_code,
                ba.number AS account_number, ba.digit AS account_digit
             FROM bank_statement_queries bsq
             INNER JOIN bank_accounts ba ON ba.id = bsq.bank_account_id
                AND ba.tenant_id = bsq.tenant_id
             INNER JOIN bank_branches br ON br.id = ba.branch_id
                AND br.tenant_id = ba.tenant_id
             INNER JOIN banks ON banks.id = br.bank_id
                AND banks.tenant_id = br.tenant_id
             LEFT JOIN users ON users.id = bsq.created_by
             {$where}
             ORDER BY bsq.id DESC
             LIMIT " . self::BANK_STATEMENT_LIMIT
        );
        $statement->execute($params);

        $this->respond(true, array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Histórico de extratos carregado.');
    }

    #[OA\Get(
        path: '/api/arrecadacao/bank-statements/entries',
        operationId: 'arrecadacaoBankStatementEntries',
        summary: 'Lancamentos de uma consulta de extrato bancario',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'query_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lancamentos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Consulta nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankStatementEntries(): void
    {
        $user = $this->requireAccess(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $queryId = $this->intQuery('query_id');
        if ($queryId <= 0 || !$this->statementQueryBelongsToTenant($queryId, $tenantId)) {
            $this->respond(false, [], 'Consulta de extrato não encontrada.', 404);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, transaction_id, posted_at, movement_at, description, document_number,
                    direction, raw_type, amount, counterparty_document_masked, complement
             FROM bank_statement_entries
             WHERE tenant_id = :tenant_id AND statement_query_id = :query_id
             ORDER BY COALESCE(posted_at, movement_at) DESC, id DESC
             LIMIT 1000'
        );
        $statement->execute(['tenant_id' => $tenantId, 'query_id' => $queryId]);

        $this->respond(true, array_map([$this, 'sanitizeStatementEntry'], $statement->fetchAll(PDO::FETCH_ASSOC)), 'Lançamentos de extrato carregados.');
    }

    #[OA\Post(
        path: '/api/arrecadacao/bank-statements/query',
        operationId: 'arrecadacaoBankStatementQuery',
        summary: 'Consultar extrato bancario via API do banco (max 31 dias)',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id', 'date_from', 'date_to'],
                properties: [
                    new OA\Property(property: 'bank_account_id', type: 'integer'),
                    new OA\Property(property: 'date_from',       type: 'string', format: 'date'),
                    new OA\Property(property: 'date_to',         type: 'string', format: 'date'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Extrato consultado e persistido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta bancaria nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Periodo invalido ou fora do limite.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Erro na API bancaria.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankStatementQuery(): void
    {
        $user = $this->requireStatementPermission(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $dateFrom = $this->dateValue((string) ($payload['date_from'] ?? ''));
        $dateTo = $this->dateValue((string) ($payload['date_to'] ?? ''));

        if ($bankAccountId <= 0 || $dateFrom === '' || $dateTo === '') {
            $this->respond(false, [], 'Conta e período são obrigatórios.', 422);
            return;
        }

        $account = $this->fetchStatementAccount($bankAccountId, $tenantId);
        if ($account === null) {
            $this->respond(false, [], 'Conta com API de extrato não encontrada.', 404);
            return;
        }

        $validationError = $this->validateStatementPeriod($account, $dateFrom, $dateTo);
        if ($validationError !== '') {
            $this->respond(false, [], $validationError, 422);
            return;
        }

        try {
            $provider = StatementProviderFactory::for($account);
            $result = $provider->fetchStatement($account, $dateFrom, $dateTo);
            $queryId = $this->persistStatementResult($tenantId, $bankAccountId, $provider->layout(), $dateFrom, $dateTo, $result, (int) ($user['id'] ?? 0));

            $this->auditLog('BANK_STATEMENT_QUERY', 'bank_statement_queries', $queryId, [], [
                'bank_account_id' => $bankAccountId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'entries' => count($result['entries'] ?? []),
            ], $tenantId);
            Logger::write('Extrato bancário consultado', 'INFO', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'query_id' => $queryId,
                'entries' => count($result['entries'] ?? []),
            ]);

            $this->respond(true, [
                'query' => $this->fetchStatementQuery($queryId, $tenantId),
                'entries' => $this->entriesForQuery($queryId, $tenantId),
            ], 'Extrato bancário consultado e salvo.');
        } catch (BankingApiException $exception) {
            $queryId = $this->persistStatementError($tenantId, $bankAccountId, (string) ($account['provider'] ?? ''), $dateFrom, $dateTo, $exception->getTechnicalMessage(), (int) ($user['id'] ?? 0));
            Logger::write('Erro bancário ao consultar extrato', 'WARN', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'query_id' => $queryId,
                'provider' => $exception->getProvider(),
                'operation' => $exception->getOperation(),
                'category' => $exception->getCategory(),
                'bank_code' => $exception->getBankCode(),
                'http_status' => $exception->getHttpStatus(),
            ]);
            $this->respond(false, [
                'query_id' => $queryId,
                'bank_error' => $exception->toUserPayload(),
            ], $exception->getMessage(), 502);
        } catch (Throwable $exception) {
            $queryId = $this->persistStatementError($tenantId, $bankAccountId, (string) ($account['provider'] ?? ''), $dateFrom, $dateTo, $exception->getMessage(), (int) ($user['id'] ?? 0));
            $this->logError('Erro ao consultar extrato bancário', $exception);
            $this->respond(false, ['query_id' => $queryId], 'Não foi possível consultar o extrato bancário.', 500);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/bank-statements/export',
        operationId: 'arrecadacaoBankStatementExport',
        summary: 'Exportar lancamentos de extrato bancario em CSV',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'query_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV do extrato.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Consulta nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankStatementExport(): void
    {
        $user = $this->requireStatementPermission(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $queryId = $this->intQuery('query_id');
        if ($queryId <= 0 || !$this->statementQueryBelongsToTenant($queryId, $tenantId)) {
            $this->respond(false, [], 'Consulta de extrato não encontrada.', 404);
            return;
        }

        $this->auditLog('BANK_STATEMENT_EXPORT', 'bank_statement_queries', $queryId, [], [], $tenantId);
        Logger::write('Exportação de extrato bancário solicitada', 'INFO', ['tenant_id' => $tenantId, 'query_id' => $queryId]);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="extrato_bancario_' . $queryId . '_' . date('Ymd_His') . '.csv"');
        $output = fopen('php://output', 'w');
        if ($output === false) {
            return;
        }

        fputcsv($output, ['Data', 'Movimento', 'Tipo', 'Descrição', 'Documento', 'Valor', 'Complemento'], ';');
        foreach ($this->entriesForQuery($queryId, $tenantId) as $row) {
            fputcsv($output, [
                $row['posted_at'],
                $row['movement_at'],
                $row['direction'],
                $row['description'],
                $row['document_number'],
                number_format((float) ($row['amount'] ?? 0), 2, ',', ''),
                $row['complement'],
            ], ';');
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/reconciliation/runs',
        operationId: 'arrecadacaoReconciliationRuns',
        summary: 'Historico de runs de conciliacao bancaria',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Runs retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconciliationRuns(): void
    {
        $user = $this->requireAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $accountId = $this->intQuery('bank_account_id');
        $params = ['tenant_id' => $tenantId];
        $where = 'WHERE brr.tenant_id = :tenant_id';
        if ($accountId > 0) {
            $where .= ' AND brr.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $accountId;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT brr.*, banks.name AS bank_name, banks.code_febraban, br.code AS branch_code,
                    ba.number AS account_number, ba.digit AS account_digit, users.name AS created_by_name
             FROM bank_reconciliation_runs brr
             INNER JOIN bank_accounts ba ON ba.id = brr.bank_account_id AND ba.tenant_id = brr.tenant_id
             INNER JOIN bank_branches br ON br.id = ba.branch_id AND br.tenant_id = ba.tenant_id
             INNER JOIN banks ON banks.id = br.bank_id AND banks.tenant_id = br.tenant_id
             LEFT JOIN users ON users.id = brr.created_by
             {$where}
             ORDER BY brr.id DESC
             LIMIT 100"
        );
        $stmt->execute($params);

        $this->respond(true, array_map([$this, 'numericRow'], $stmt->fetchAll(PDO::FETCH_ASSOC)), 'Histórico de conciliações carregado.');
    }

    #[OA\Post(
        path: '/api/arrecadacao/reconciliation/run',
        operationId: 'arrecadacaoReconciliationRun',
        summary: 'Executar nova conciliacao bancaria para uma conta e periodo',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id', 'date_from', 'date_to'],
                properties: [
                    new OA\Property(property: 'bank_account_id', type: 'integer'),
                    new OA\Property(property: 'date_from',       type: 'string', format: 'date'),
                    new OA\Property(property: 'date_to',         type: 'string', format: 'date'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Conciliacao executada com sucesso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Periodo invalido ou conta inexistente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconciliationRun(): void
    {
        $user = $this->requireReconcilePermission(true);
        if ($user === null) {
            return;
        }

        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $dateFrom = $this->dateValue((string) ($payload['date_from'] ?? ''));
        $dateTo = $this->dateValue((string) ($payload['date_to'] ?? ''));

        if ($bankAccountId <= 0 || $dateFrom === '' || $dateTo === '') {
            $this->respond(false, [], 'Conta e período são obrigatórios.', 422);
            return;
        }

        try {
            $run = (new BankReconciliationService())->run($tenantId, $bankAccountId, $dateFrom, $dateTo, (int) ($user['id'] ?? 0));
            $this->auditLog('RECONCILIATION_RUN', 'bank_reconciliation_runs', (int) ($run['id'] ?? 0), [], $run, $tenantId);
            $this->respond(true, $run, 'Conciliação executada com sucesso.', 201);
        } catch (Throwable $exception) {
            $this->logError('Erro ao executar conciliação bancária', $exception);
            $this->respond(false, [], $exception instanceof \InvalidArgumentException ? $exception->getMessage() : 'Não foi possível executar a conciliação.', 422);
        }
    }

    #[OA\Get(
        path: '/api/arrecadacao/reconciliation/items',
        operationId: 'arrecadacaoReconciliationItems',
        summary: 'Itens de um run de conciliacao bancaria',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'run_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Itens retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Run nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconciliationItems(): void
    {
        $user = $this->requireAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $runId = $this->intQuery('run_id');
        if ($runId <= 0 || !$this->reconciliationRunBelongsToTenant($runId, $tenantId)) {
            $this->respond(false, [], 'Conciliação não encontrada.', 404);
            return;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT bri.*, bse.posted_at, bse.movement_at, bse.description, bse.document_number,
                    bse.direction, bse.amount, bse.complement, boletos.protocol, boletos.nosso_numero,
                    companies.razao_social
             FROM bank_reconciliation_items bri
             INNER JOIN bank_statement_entries bse ON bse.id = bri.bank_statement_entry_id
                AND bse.tenant_id = bri.tenant_id
             LEFT JOIN boletos ON boletos.id = bri.boleto_id AND boletos.tenant_id = bri.tenant_id
             LEFT JOIN companies ON companies.id = boletos.company_id AND companies.tenant_id = boletos.tenant_id
             WHERE bri.tenant_id = :tenant_id AND bri.reconciliation_run_id = :run_id
             ORDER BY FIELD(bri.status, "possible_match", "unmatched", "direct_deposit", "refund", "fee", "matched", "ignored"), bri.id DESC
             LIMIT 1000'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'run_id' => $runId]);

        $this->respond(true, array_map([$this, 'sanitizeReconciliationItem'], $stmt->fetchAll(PDO::FETCH_ASSOC)), 'Itens de conciliação carregados.');
    }

    #[OA\Get(
        path: '/api/arrecadacao/reconciliation/candidates',
        operationId: 'arrecadacaoReconciliationCandidates',
        summary: 'Candidatos de boleto para conciliar com um lancamento de extrato',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'item_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Candidatos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconciliationCandidates(): void
    {
        $user = $this->requireAccess(true);
        if ($user === null) {
            return;
        }

        $itemId = $this->intQuery('item_id');
        $items = (new BankReconciliationService())->candidates($this->tenantId($user), $itemId);
        $this->respond(true, array_map([$this, 'numericRow'], $items), 'Candidatos carregados.');
    }

    #[OA\Post(
        path: '/api/arrecadacao/reconciliation/resolve',
        operationId: 'arrecadacaoReconciliationResolve',
        summary: 'Resolver manualmente um item de conciliacao bancaria',
        tags: ['Arrecadacao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'item_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action',    type: 'string', enum: ['apply_payment', 'ignore']),
                    new OA\Property(property: 'boleto_id', type: 'integer', description: 'Obrigatorio quando action=apply_payment'),
                    new OA\Property(property: 'reason',    type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Item resolvido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Acao invalida ou boleto nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconciliationResolve(): void
    {
        $user = $this->requireReconcilePermission(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $itemId = $this->intQuery('item_id');
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $action = (string) ($payload['action'] ?? '');
        $boletoId = isset($payload['boleto_id']) && (int) $payload['boleto_id'] > 0 ? (int) $payload['boleto_id'] : null;
        $reason = $this->privacySafeText($payload['reason'] ?? '', 255);

        try {
            $item = (new BankReconciliationService())->resolve($tenantId, $itemId, $action, $boletoId, $reason, (int) ($user['id'] ?? 0));
            $this->auditLog($action === 'apply_payment' ? 'RECONCILIATION_MANUAL_MATCH' : 'RECONCILIATION_RESOLVE', 'bank_reconciliation_items', $itemId, [], $item, $tenantId);
            Logger::write('Item de conciliação resolvido', 'INFO', ['tenant_id' => $tenantId, 'item_id' => $itemId, 'action' => $action]);
            $this->respond(true, $item, 'Item de conciliação resolvido.');
        } catch (Throwable $exception) {
            $this->respond(false, [], $exception instanceof \InvalidArgumentException ? $exception->getMessage() : 'Não foi possível resolver o item.', 422);
        }
    }

    private function requireAccess(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('arrecadacao', $json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_ARRECADACAO, $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_ARRECADACAO_VIEW, $json);
    }

    private function requireStatementPermission(bool $json = false): ?array
    {
        $user = $this->requireAccess($json);
        if ($user === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_ARRECADACAO_BANK_STATEMENT, $json);
    }

    private function requireReconcilePermission(bool $json = false): ?array
    {
        $user = $this->requireAccess($json);
        if ($user === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_ARRECADACAO_RECONCILE, $json);
    }

    private function filters(): array
    {
        return [
            'exercise_year' => $this->intQuery('exercise_year'),
            'contribution_type_id' => $this->intQuery('contribution_type_id'),
            'status' => $this->statusQuery(),
            'due_from' => $this->dateQuery('due_from'),
            'due_to' => $this->dateQuery('due_to'),
            'paid_from' => $this->dateQuery('paid_from'),
            'paid_to' => $this->dateQuery('paid_to'),
            'company_id' => $this->intQuery('company_id'),
            'accountant_id' => $this->intQuery('accountant_id'),
            'city_id' => $this->intQuery('city_id'),
        ];
    }

    /**
     * @return array{0:string,1:array<string,int|string>}
     */
    private function whereClause(int $tenantId, array $filters): array
    {
        $where = 'WHERE boletos.tenant_id = :tenant_id AND boletos.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $where .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['status'] !== '') {
            $where .= ' AND boletos.status = :status';
            $params['status'] = $filters['status'];
        }

        if ($filters['due_from'] !== '') {
            $where .= ' AND boletos.due_date >= :due_from';
            $params['due_from'] = $filters['due_from'];
        }

        if ($filters['due_to'] !== '') {
            $where .= ' AND boletos.due_date <= :due_to';
            $params['due_to'] = $filters['due_to'];
        }

        if ($filters['paid_from'] !== '') {
            $where .= ' AND boletos.paid_at >= :paid_from';
            $params['paid_from'] = $filters['paid_from'];
        }

        if ($filters['paid_to'] !== '') {
            $where .= ' AND boletos.paid_at <= :paid_to';
            $params['paid_to'] = $filters['paid_to'];
        }

        if ($filters['company_id'] > 0) {
            $where .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        if ($filters['accountant_id'] > 0) {
            $where .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = $filters['accountant_id'];
        }

        if ($filters['city_id'] > 0) {
            $where .= ' AND companies.city_id = :city_id';
            $params['city_id'] = $filters['city_id'];
        }

        return [$where, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string,1:array<string,int|string>}
     */
    private function batchBoletoExistsClause(array $filters): array
    {
        $clauses = [];
        $params = [];

        if (($filters['status'] ?? '') !== '') {
            $clauses[] = 'batch_boletos.status = :batch_status';
            $params['batch_status'] = (string) $filters['status'];
        }
        if (($filters['paid_from'] ?? '') !== '') {
            $clauses[] = 'batch_boletos.paid_at >= :batch_paid_from';
            $params['batch_paid_from'] = (string) $filters['paid_from'];
        }
        if (($filters['paid_to'] ?? '') !== '') {
            $clauses[] = 'batch_boletos.paid_at <= :batch_paid_to';
            $params['batch_paid_to'] = (string) $filters['paid_to'];
        }
        if ((int) ($filters['company_id'] ?? 0) > 0) {
            $clauses[] = 'batch_boletos.company_id = :batch_company_id';
            $params['batch_company_id'] = (int) $filters['company_id'];
        }
        if ((int) ($filters['accountant_id'] ?? 0) > 0) {
            $clauses[] = 'batch_companies.id_contador = :batch_accountant_id';
            $params['batch_accountant_id'] = (int) $filters['accountant_id'];
        }
        if ((int) ($filters['city_id'] ?? 0) > 0) {
            $clauses[] = 'batch_companies.city_id = :batch_city_id';
            $params['batch_city_id'] = (int) $filters['city_id'];
        }

        if ($clauses === []) {
            return ['', []];
        }

        return [
            ' AND EXISTS (
                SELECT 1
                FROM boletos batch_boletos
                INNER JOIN companies batch_companies ON batch_companies.id = batch_boletos.company_id
                    AND batch_companies.tenant_id = batch_boletos.tenant_id
                WHERE batch_boletos.billing_batch_id = billing_batches.id
                    AND batch_boletos.tenant_id = billing_batches.tenant_id
                    AND batch_boletos.deleted_at IS NULL
                    AND ' . implode(' AND ', $clauses) . '
            )',
            $params,
        ];
    }

    private function intQuery(string $key): int
    {
        return max(0, (int) ($_GET[$key] ?? 0));
    }

    private function dateQuery(string $key): string
    {
        $value = trim((string) ($_GET[$key] ?? ''));

        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }

    private function statusQuery(): string
    {
        $status = trim((string) ($_GET['status'] ?? ''));

        return in_array($status, ['open', 'paid', 'partial', 'cancelled', 'voided'], true) ? $status : '';
    }

    private function dateValue(string $value): string
    {
        $value = trim($value);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
    }

    /** @return array<string, mixed>|null */
    private function fetchStatementAccount(int $bankAccountId, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                ba.id,
                ba.tenant_id,
                ba.number AS account_number,
                ba.digit AS account_digit,
                ba.account_type,
                ba.agreement_code,
                ba.wallet_code,
                ba.wallet_variation,
                br.code AS branch_code,
                br.digit AS branch_digit,
                banks.code_febraban AS bank_code_febraban,
                banks.name AS bank_name,
                bac.provider,
                bac.environment,
                bac.status AS credential_status
             FROM bank_accounts ba
             INNER JOIN bank_branches br ON br.id = ba.branch_id
                AND br.tenant_id = ba.tenant_id
             INNER JOIN banks ON banks.id = br.bank_id
                AND banks.tenant_id = ba.tenant_id
             INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
             WHERE ba.id = :id
               AND ba.tenant_id = :tenant_id
               AND ba.status = 1
               AND ba.account_type <> 'unused'
               AND banks.code_febraban IN (:bb_febraban, :sicoob_febraban)
               AND bac.status IN ('configured', 'testing', 'active')
             LIMIT 1"
        );
        $statement->execute([
            'id' => $bankAccountId,
            'tenant_id' => $tenantId,
            'bb_febraban' => BankProviderRegistry::FEBRABAN_BB,
            'sicoob_febraban' => BankProviderRegistry::FEBRABAN_SICOOB,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /** @param array<string, mixed> $account */
    private function validateStatementPeriod(array $account, string $dateFrom, string $dateTo): string
    {
        $from = strtotime($dateFrom);
        $to = strtotime($dateTo);
        if ($from === false || $to === false || $from > $to) {
            return 'Período inválido.';
        }

        $days = (int) floor(($to - $from) / 86400) + 1;
        if ($days > 31) {
            return 'Extrato bancário aceita no máximo 31 dias por consulta.';
        }

        if (BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) === BankProviderRegistry::FEBRABAN_SICOOB
            && date('Ym', $from) !== date('Ym', $to)) {
            return 'Extrato Sicoob deve ficar dentro do mesmo mês.';
        }

        return '';
    }

    /**
     * @param array{
     *     balances?: array<string, float|null>,
     *     entries?: array<int, array<string, mixed>>
     * } $result
     */
    private function persistStatementResult(int $tenantId, int $bankAccountId, string $provider, string $dateFrom, string $dateTo, array $result, int $userId): int
    {
        $pdo = Database::getInstance()->getConnection();
        $balances = $result['balances'] ?? [];
        $entries = $result['entries'] ?? [];
        $totalCredit = (float) ($balances['total_credit'] ?? $this->sumEntries($entries, 'credit'));
        $totalDebit = (float) ($balances['total_debit'] ?? $this->sumEntries($entries, 'debit'));

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO bank_statement_queries
                    (tenant_id, bank_account_id, provider, date_from, date_to, status,
                     saldo_atual, saldo_anterior, saldo_bloqueado, total_credit, total_debit,
                     entry_count, created_by)
                 VALUES
                    (:tenant_id, :bank_account_id, :provider, :date_from, :date_to, "success",
                     :saldo_atual, :saldo_anterior, :saldo_bloqueado, :total_credit, :total_debit,
                     :entry_count, :created_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'provider' => $provider,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'saldo_atual' => $balances['saldo_atual'] ?? null,
                'saldo_anterior' => $balances['saldo_anterior'] ?? null,
                'saldo_bloqueado' => $balances['saldo_bloqueado'] ?? null,
                'total_credit' => round($totalCredit, 2),
                'total_debit' => round($totalDebit, 2),
                'entry_count' => count($entries),
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            $queryId = (int) $pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT IGNORE INTO bank_statement_entries
                    (tenant_id, statement_query_id, bank_account_id, provider, transaction_id,
                     posted_at, movement_at, description, document_number, direction, raw_type,
                     amount, counterparty_document_masked, complement, payload_normalized)
                 VALUES
                    (:tenant_id, :query_id, :bank_account_id, :provider, :transaction_id,
                     :posted_at, :movement_at, :description, :document_number, :direction, :raw_type,
                     :amount, :counterparty_document, :complement, :payload)'
            );

            foreach ($entries as $entry) {
                $payloadSource = is_array($entry['payload'] ?? null) ? $entry['payload'] : $entry;
                $payload = json_encode(DataMasker::maskArray($payloadSource, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $insert->execute([
                    'tenant_id' => $tenantId,
                    'query_id' => $queryId,
                    'bank_account_id' => $bankAccountId,
                    'provider' => $provider,
                    'transaction_id' => $this->nullableString($entry['transaction_id'] ?? null),
                    'posted_at' => $entry['posted_at'] ?? null,
                    'movement_at' => $entry['movement_at'] ?? null,
                    'description' => $this->limitString($entry['description'] ?? null, 255),
                    'document_number' => $this->limitString($this->maskDocumentInText($entry['document_number'] ?? null), 80),
                    'direction' => in_array(($entry['direction'] ?? ''), ['credit', 'debit', 'unknown'], true) ? $entry['direction'] : 'unknown',
                    'raw_type' => $this->limitString($entry['raw_type'] ?? null, 80),
                    'amount' => round((float) ($entry['amount'] ?? 0), 2),
                    'counterparty_document' => DataMasker::maskDocument((string) ($entry['counterparty_document'] ?? '')),
                    'complement' => $this->limitString($this->maskDocumentInText($entry['complement'] ?? null), 255),
                    'payload' => $payload !== false ? $payload : null,
                ]);
            }

            $pdo->commit();
            return $queryId;
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    private function persistStatementError(int $tenantId, int $bankAccountId, string $provider, string $dateFrom, string $dateTo, string $error, int $userId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'INSERT INTO bank_statement_queries
                (tenant_id, bank_account_id, provider, date_from, date_to, status, error_message, created_by)
             VALUES
                (:tenant_id, :bank_account_id, :provider, :date_from, :date_to, "error", :error, :created_by)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'provider' => $provider,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
                'error' => substr(DataMasker::maskText($error), 0, 65535),
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        return (int) Database::getInstance()->getConnection()->lastInsertId();
    }

    /** @return array<string, mixed> */
    private function fetchStatementQuery(int $queryId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM bank_statement_queries WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $queryId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $this->numericRow($row) : [];
    }

    /** @return array<int, array<string, mixed>> */
    private function entriesForQuery(int $queryId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, transaction_id, posted_at, movement_at, description, document_number,
                    direction, raw_type, amount, counterparty_document_masked, complement
             FROM bank_statement_entries
             WHERE tenant_id = :tenant_id AND statement_query_id = :query_id
             ORDER BY COALESCE(posted_at, movement_at) DESC, id DESC
             LIMIT 10000'
        );
        $statement->execute(['tenant_id' => $tenantId, 'query_id' => $queryId]);

        return array_map([$this, 'sanitizeStatementEntry'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function statementQueryBelongsToTenant(int $queryId, int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM bank_statement_queries WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['id' => $queryId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function reconciliationRunBelongsToTenant(int $runId, int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM bank_reconciliation_runs WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['id' => $runId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function sumEntries(array $entries, string $direction): float
    {
        $total = 0.0;
        foreach ($entries as $entry) {
            if (($entry['direction'] ?? '') === $direction) {
                $total += (float) ($entry['amount'] ?? 0);
            }
        }

        return round($total, 2);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }

    private function limitString(mixed $value, int $limit): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? mb_substr($value, 0, $limit) : null;
    }

    /** @param array<string, mixed> $row */
    private function sanitizeStatementEntry(array $row): array
    {
        $row = $this->numericRow($row);
        $row['transaction_id'] = $this->maskDocumentInText($row['transaction_id'] ?? null);
        $row['document_number'] = $this->maskDocumentInText($row['document_number'] ?? null);
        $row['counterparty_document_masked'] = DataMasker::maskDocument((string) ($row['counterparty_document_masked'] ?? ''));
        $row['complement'] = $this->maskDocumentInText($row['complement'] ?? null);

        return $row;
    }

    /** @param array<string, mixed> $row */
    private function sanitizeReconciliationItem(array $row): array
    {
        $row = $this->numericRow($row);
        $row['transaction_id'] = $this->maskDocumentInText($row['transaction_id'] ?? null);
        $row['document_number'] = $this->maskDocumentInText($row['document_number'] ?? null);
        $row['complement'] = $this->maskDocumentInText($row['complement'] ?? null);

        return $row;
    }

    private function maskDocumentInText(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? DataMasker::maskText($value) : null;
    }

    private function privacySafeText(mixed $value, int $maxLength): string
    {
        $text = mb_substr(trim((string) $value), 0, $maxLength);

        return $text !== '' ? DataMasker::maskText($text) : '';
    }

    private function availableYears(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT exercise_year
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND deleted_at IS NULL
             ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));

        return $years !== [] ? $years : [(int) date('Y')];
    }

    private function contributionTypes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, description
             FROM contribution_types
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function companies(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, razao_social, cnpj, id_contador AS accountant_id, city_id
             FROM companies
             WHERE tenant_id = :tenant_id
                AND deleted_at IS NULL
             ORDER BY razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function accountants(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, document
             FROM accountants
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND deleted_at IS NULL
             ORDER BY name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function cities(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, uf
             FROM cities
             WHERE tenant_id = :tenant_id
                AND status = 1
             ORDER BY name ASC, uf ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function statsCardsData(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status = 'partial' THEN 1 ELSE 0 END) AS boletos_parciais,
                SUM(CASE WHEN boletos.status = 'open' THEN 1 ELSE 0 END) AS boletos_abertos,
                SUM(CASE WHEN boletos.status = 'cancelled' THEN 1 ELSE 0 END) AS boletos_cancelados,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') AND COALESCE(boletos.amount_paid, 0) > 0 THEN boletos.company_id END) AS contribuintes_pagantes,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN boletos.company_id END) AS contribuintes_inadimplentes,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE()
                    THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_vencido
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             {$where}"
        );
        $statement->execute($params);
        $cards = $this->numericRow($statement->fetch(PDO::FETCH_ASSOC) ?: []);
        $forecast = (float) ($cards['valor_previsto'] ?? 0.0);
        $overdue = (float) ($cards['valor_vencido'] ?? 0.0);
        $received = (float) ($cards['valor_recebido'] ?? 0.0);
        $cards['taxa_inadimplencia'] = $forecast > 0.0 ? round(($overdue / $forecast) * 100, 2) : 0.0;
        $cards['taxa_recebimento'] = $forecast > 0.0 ? round(($received / $forecast) * 100, 2) : 0.0;

        return $cards;
    }

    private function byTypeRows(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                contribution_types.description,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             {$where}
             GROUP BY contribution_types.id, contribution_types.description
             ORDER BY contribution_types.description ASC"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function byAccountantRows(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                COALESCE(accountants.name, 'Sem escritório') AS label,
                COUNT(DISTINCT companies.id) AS contribuintes,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') AND COALESCE(boletos.amount_paid, 0) > 0 THEN boletos.company_id END) AS contribuintes_pagantes,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN boletos.company_id END) AS contribuintes_inadimplentes,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             {$where}
             GROUP BY accountants.id, accountants.name
             ORDER BY valor_em_aberto DESC, label ASC"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function byCityRows(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                COALESCE(cities.name, CONCAT('Cidade #', companies.city_id), 'Sem cidade') AS label,
                COALESCE(cities.uf, '') AS uf,
                COUNT(DISTINCT companies.id) AS contribuintes,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN boletos.status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('paid', 'partial') AND COALESCE(boletos.amount_paid, 0) > 0 THEN boletos.company_id END) AS contribuintes_pagantes,
                COUNT(DISTINCT CASE WHEN boletos.status IN ('open', 'partial') AND boletos.due_date < CURDATE() THEN boletos.company_id END) AS contribuintes_inadimplentes,
                SUM(CASE WHEN boletos.status NOT IN ('cancelled', 'voided') THEN boletos.amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN boletos.status IN ('paid', 'partial') THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END) AS valor_recebido,
                SUM(CASE WHEN boletos.status IN ('open', 'partial') THEN GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0) ELSE 0 END) AS valor_em_aberto
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             {$where}
             GROUP BY cities.id, cities.name, cities.uf, companies.city_id
             ORDER BY valor_em_aberto DESC, label ASC"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function overdueRows(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                companies.razao_social,
                companies.cnpj,
                COUNT(*) AS boletos_vencidos,
                MIN(boletos.due_date) AS vencimento_mais_antigo,
                GROUP_CONCAT(DISTINCT contribution_types.description ORDER BY contribution_types.description SEPARATOR ', ') AS tipos,
                SUM(GREATEST(boletos.amount_original - COALESCE(boletos.amount_paid, 0), 0)) AS valor_vencido
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             {$where}
                AND boletos.status IN ('open', 'partial')
                AND boletos.due_date < CURDATE()
             GROUP BY companies.id, companies.razao_social, companies.cnpj
             ORDER BY valor_vencido DESC, vencimento_mais_antigo ASC
             LIMIT 20"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function batchRows(int $tenantId, array $filters): array
    {
        $where = 'WHERE billing_batches.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($filters['exercise_year'] > 0) {
            $where .= ' AND billing_batches.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $where .= ' AND billing_batches.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['due_from'] !== '') {
            $where .= ' AND billing_batches.due_date >= :due_from';
            $params['due_from'] = $filters['due_from'];
        }

        if ($filters['due_to'] !== '') {
            $where .= ' AND billing_batches.due_date <= :due_to';
            $params['due_to'] = $filters['due_to'];
        }

        [$existsSql, $existsParams] = $this->batchBoletoExistsClause($filters);
        if ($existsSql !== '') {
            $where .= $existsSql;
            $params = array_merge($params, $existsParams);
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                billing_batches.id,
                billing_batches.exercise_year,
                billing_batches.due_date,
                billing_batches.status,
                billing_batches.total_boletos,
                billing_batches.total_amount,
                contribution_types.description AS contribution_type_description
             FROM billing_batches
             INNER JOIN contribution_types ON contribution_types.id = billing_batches.contribution_type_id
                AND contribution_types.tenant_id = billing_batches.tenant_id
             {$where}
             ORDER BY billing_batches.id DESC
             LIMIT 20"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function paymentRows(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                boletos.protocol,
                boletos.amount_paid,
                boletos.paid_at,
                boletos.payment_source,
                boletos.status,
                companies.razao_social,
                companies.cnpj,
                contribution_types.description AS contribution_type_description
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             {$where}
                AND boletos.status IN ('paid', 'partial')
                AND boletos.paid_at IS NOT NULL
             ORDER BY boletos.paid_at DESC, boletos.id DESC
             LIMIT 20"
        );
        $statement->execute($params);

        return array_map([$this, 'numericRow'], $statement->fetchAll(PDO::FETCH_ASSOC));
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
            'city' => trim((string) ($tenant['city'] ?? '') . (!empty($tenant['state']) ? '/' . $tenant['state'] : '')),
            'logo' => (string) ($tenant['logo'] ?? ''),
        ];
    }

    private function printFilterSummary(int $tenantId, array $filters): array
    {
        $summary = [];
        if ($filters['exercise_year'] > 0) {
            $summary[] = ['Exercício', (string) $filters['exercise_year']];
        }
        if ($filters['contribution_type_id'] > 0) {
            $statement = Database::getInstance()->getConnection()->prepare(
                'SELECT description FROM contribution_types WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
            );
            $statement->execute(['id' => $filters['contribution_type_id'], 'tenant_id' => $tenantId]);
            $summary[] = ['Tipo', (string) ($statement->fetchColumn() ?: $filters['contribution_type_id'])];
        }
        if ($filters['status'] !== '') {
            $summary[] = ['Status', $this->statusText($filters['status'])];
        }
        if ($filters['accountant_id'] > 0) {
            $summary[] = ['Escritório', $this->singleValue($tenantId, 'accountants', 'name', (int) $filters['accountant_id'])];
        }
        if ($filters['company_id'] > 0) {
            $summary[] = ['Contribuinte', $this->singleValue($tenantId, 'companies', 'razao_social', (int) $filters['company_id'])];
        }
        if ($filters['city_id'] > 0) {
            $summary[] = ['Cidade/Base', $this->singleValue($tenantId, 'cities', 'name', (int) $filters['city_id'])];
        }
        foreach (['due_from' => 'Vencimento de', 'due_to' => 'Vencimento até', 'paid_from' => 'Pagamento de', 'paid_to' => 'Pagamento até'] as $key => $label) {
            if ($filters[$key] !== '') {
                $summary[] = [$label, $this->datePt((string) $filters[$key])];
            }
        }

        return $summary;
    }

    private function singleValue(int $tenantId, string $table, string $column, int $id): string
    {
        $allowed = [
            'accountants' => ['name'],
            'companies' => ['razao_social'],
            'cities' => ['name'],
        ];

        if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
            return (string) $id;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$column} FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: $id);
    }

    private function printSection(): string
    {
        $section = strtolower(trim((string) ($_GET['section'] ?? 'full')));
        $allowed = ['full', 'tipo', 'escritorio', 'cidade', 'inadimplencia', 'lotes', 'pagamentos'];

        return in_array($section, $allowed, true) ? $section : 'full';
    }

    private function printSectionTitle(string $section): string
    {
        return match ($section) {
            'tipo' => 'Arrecadação por Tipo de Contribuição',
            'escritorio' => 'Arrecadação por Escritório',
            'cidade' => 'Arrecadação por Cidade/Base',
            'inadimplencia' => 'Inadimplência — Arrecadação',
            'lotes' => 'Lotes de Arrecadação',
            'pagamentos' => 'Contribuições Pagas',
            default => 'Painel Operacional de Arrecadação',
        };
    }

    private function renderPrintHtml(array $data): void
    {
        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__, 2) . '/views/arrecadacao/templates/print.php';
    }

    private function printError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Erro</title><body style="font-family:Arial,sans-serif;padding:24px"><h1>Não foi possível imprimir</h1><p>'
            . $this->e($message)
            . '</p></body>';
    }

    private function printMoney(mixed $value): string
    {
        return 'R$ ' . number_format((float) ($value ?? 0), 2, ',', '.');
    }

    private function datePt(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return '-';
        }

        return date('d/m/Y', strtotime(substr($value, 0, 10))) ?: '-';
    }

    private function statusText(string $status): string
    {
        return match ($status) {
            'open' => 'Em aberto',
            'paid' => 'Pago',
            'partial' => 'Parcial',
            'cancelled' => 'Cancelado',
            'voided' => 'Desconsiderado',
            default => $status,
        };
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function numericRow(array $row): array
    {
        foreach ($row as $key => $value) {
            $isNumericKey = preg_match('/^(boletos_|contribuintes_|total_|valor_|amount_|amount$|taxa_|saldo_|entry_count$|bank_account_id$|id$|company_id$|exercise_year$)/', (string) $key) === 1;

            if ($value === null) {
                $row[$key] = $isNumericKey ? 0.0 : null;
                continue;
            }

            if ($isNumericKey) {
                $row[$key] = is_numeric($value) ? (float) $value : $value;
            }
        }

        return $row;
    }

    private function logError(string $message, Throwable $exception): void
    {
        Logger::write($message, 'ERROR', [
            'error' => $exception->getMessage(),
            'route' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        ]);
    }

    /**
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    private function collectionBalanceData(int $tenantId, int $yearA, int $yearB, ?int $typeId): array
    {
        $where  = 'WHERE boletos.tenant_id = :tenant_id
                       AND boletos.deleted_at IS NULL
                       AND boletos.paid_at IS NOT NULL
                       AND boletos.exercise_year IN (:year_a, :year_b)';
        $params = [
            'tenant_id' => $tenantId,
            'year_a'    => $yearA,
            'year_b'    => $yearB,
        ];

        if ($typeId !== null) {
            $where .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $typeId;
        }

        $db = Database::getInstance()->getConnection();

        $stmt = $db->prepare(
            "SELECT
                boletos.exercise_year,
                COUNT(DISTINCT CASE WHEN boletos.paid_at <= boletos.due_date THEN boletos.company_id END) AS empresas_no_prazo,
                SUM(CASE WHEN boletos.paid_at <= boletos.due_date THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END)  AS valor_no_prazo,
                COUNT(DISTINCT CASE WHEN boletos.paid_at > boletos.due_date THEN boletos.company_id END)  AS empresas_recuperados,
                SUM(CASE WHEN boletos.paid_at > boletos.due_date THEN COALESCE(boletos.amount_paid, 0) ELSE 0 END)   AS valor_recuperados
             FROM boletos
             {$where}
             GROUP BY boletos.exercise_year
             ORDER BY boletos.exercise_year ASC"
        );
        $stmt->execute($params);
        $summary = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt2 = $db->prepare(
            "SELECT
                boletos.exercise_year,
                DATE_FORMAT(boletos.paid_at, '%Y-%m') AS month_label,
                COUNT(DISTINCT boletos.company_id)    AS empresas,
                SUM(COALESCE(boletos.amount_paid, 0)) AS valor
             FROM boletos
             {$where}
                 AND boletos.paid_at > boletos.due_date
             GROUP BY boletos.exercise_year, DATE_FORMAT(boletos.paid_at, '%Y-%m')
             ORDER BY boletos.exercise_year ASC, month_label ASC"
        );
        $stmt2->execute($params);
        $monthly = $stmt2->fetchAll(PDO::FETCH_ASSOC);

        return [$summary, $monthly];
    }
}
