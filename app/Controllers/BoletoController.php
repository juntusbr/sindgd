<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankingApiException;
use App\Banking\BankProviderRegistry;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\CalculationService;
use App\Services\CalendarService;
use App\Services\SmtpMailerService;
use DateTimeImmutable;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class BoletoController extends Controller
{
    private const DEFAULT_EMAIL_BATCH_LIMIT = 300;

    private const STATUSES = ['open', 'paid', 'partial', 'cancelled'];

    #[OA\Get(
        path: '/api/boletos',
        operationId: 'boletosList',
        summary: 'Listar boletos do tenant',
        description: 'Retorna até 300 boletos, ordenados por id DESC. Aplique filtros para resultados precisos.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'status',              in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled'])),
            new OA\Parameter(name: 'exercise_year',       in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', example: 2024)),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',          in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',       in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lista retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/BoletoSummary')),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function list(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

                $tenantId = $this->tenantId($user);
        $filters = $this->listFilters();
        $sql = 'SELECT boletos.id, boletos.protocol, boletos.nosso_numero, boletos.exercise_year,
                    boletos.due_date, boletos.amount_original, boletos.amount_paid,
                    boletos.fine_amount, boletos.interest_amount, boletos.total_due_amount,
                    boletos.days_late, boletos.charges_calculated_at,
                    boletos.paid_at, boletos.payment_source, boletos.payment_notes,
                    boletos.bank_registration_method, boletos.bank_account_id,
                    boletos.pix_txid, boletos.pix_qr_code, boletos.pix_copy_paste,
                    boletos.pix_location_id, boletos.pix_status, boletos.pix_paid_at,
                    boletos.pix_end_to_end_id,
                    boletos.status, boletos.created_at,
                    companies.razao_social, companies.cnpj, companies.email_1, companies.email_2, companies.email_3,
                    COALESCE(
                        (SELECT ac.email FROM accountant_contacts ac
                         WHERE ac.accountant_id = companies.id_contador
                           AND ac.tenant_id = companies.tenant_id
                           AND ac.status = 1
                         ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                        accountants.email
                    ) AS accountant_email,
                    accountants.email AS accountant_general_email,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ",")
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                       AND ac.email IS NOT NULL
                       AND ac.email <> "") AS accountant_contact_emails,
                    contribution_types.description AS contribution_type_description,
                    contribution_types.is_required_for_certificate,
                    contribution_rates.version AS rate_version,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                LEFT JOIN contribution_rates ON contribution_rates.id = boletos.contribution_rate_id
                    AND contribution_rates.tenant_id = boletos.tenant_id
                INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                    AND bank_accounts.tenant_id = boletos.tenant_id
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = boletos.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($filters['status'] !== '') {
            $sql .= ' AND boletos.status = :status';
            $params['status'] = $filters['status'];
        }

        if ($filters['exercise_year'] > 0) {
            $sql .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $sql .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['company_id'] > 0) {
            $sql .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        if ($filters['accountant_id'] > 0) {
            $sql .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = $filters['accountant_id'];
        }

        $sql .= ' ORDER BY boletos.id DESC LIMIT 300';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Boletos carregados.');
    }

    #[OA\Get(
        path: '/api/boletos/form-data',
        operationId: 'boletosFormData',
        summary: 'Metadata de formulário de boletos',
        description: 'Retorna listas de contribuintes, escritórios, tipos de contribuição, anos com boletos e status disponíveis.',
        tags: ['Boletos'],
        security: [['session' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Metadata retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'companies',               type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'accountants',             type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'contribution_types',      type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'contribution_type_years', type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'years',                   type: 'array', items: new OA\Items(type: 'integer')),
                                new OA\Property(property: 'statuses',                type: 'array', items: new OA\Items(type: 'object')),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function formData(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $this->respond(true, [
            'companies' => $this->activeCompanies($tenantId),
            'accountants' => $this->activeAccountants($tenantId),
            'contribution_types' => $this->activeContributionTypes($tenantId),
            'contribution_type_years' => $this->contributionTypeYears($tenantId),
            'years' => range((int) date('Y') - 2, (int) date('Y') + 2),
            'statuses' => [
                ['value' => 'open', 'label' => 'Em aberto'],
                ['value' => 'paid', 'label' => 'Pago'],
                ['value' => 'partial', 'label' => 'Parcial'],
                ['value' => 'cancelled', 'label' => 'Cancelado'],
            ],
        ], 'Dados do formulário carregados.');
    }

    #[OA\Get(
        path: '/api/boletos/generation-diagnostics',
        operationId: 'boletosGenerationDiagnostics',
        summary: 'Diagnóstico de geração de boletos por tipo e exercício',
        description: 'Para cada contribuinte associado ao tipo de contribuição, informa se já existe boleto gerado, se há valor CCT calculável, ou qual o impedimento.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: true,
                schema: new OA\Schema(type: 'integer', example: 2024)),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Diagnóstico retornado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'summary', type: 'object',
                                    properties: [
                                        new OA\Property(property: 'associated',              type: 'integer'),
                                        new OA\Property(property: 'generated',               type: 'integer'),
                                        new OA\Property(property: 'missing',                 type: 'integer'),
                                        new OA\Property(property: 'no_rate',                 type: 'integer'),
                                        new OA\Property(property: 'total_value_pending',     type: 'number', format: 'float'),
                                        new OA\Property(property: 'coverage_percent',        type: 'number', format: 'float'),
                                    ]
                                ),
                                new OA\Property(property: 'rows', type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'type', type: 'object'),
                                new OA\Property(property: 'exercise_year', type: 'integer'),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Parâmetros obrigatórios ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function generationDiagnostics(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $typeId = (int) ($_GET['contribution_type_id'] ?? 0);
        $exerciseYear = (int) ($_GET['exercise_year'] ?? 0);
        $accountantId = (int) ($_GET['accountant_id'] ?? 0);

        if ($typeId <= 0 || !$this->validYear($exerciseYear)) {
            $this->respond(false, [], 'Informe tipo de contribuição e exercício para diagnosticar a geração.', 422);
            return;
        }

        $type = $this->fetchContributionType($typeId, $tenantId);

        if ($type === null) {
            $this->respond(false, [], 'Tipo de contribuição ativo não encontrado.', 422);
            return;
        }

        try {
            $pdo = Database::getInstance()->getConnection();
            $companies = $this->companiesForGenerationDiagnostics($tenantId, $typeId, $accountantId);
            $existingByCompany = $this->existingBoletosByCompany($tenantId, $typeId, $exerciseYear, array_map(
                static fn (array $company): int => (int) $company['id'],
                $companies
            ));
            $calculator = new CalculationService();
            $rows = [];
            $summary = [
                'associated' => count($companies),
                'generated' => 0,
                'missing' => 0,
                'no_rate' => 0,
                'total_value_pending' => 0.0,
            ];

            foreach ($companies as $company) {
                $companyId = (int) $company['id'];
                $existing = $existingByCompany[$companyId] ?? null;
                $calculation = null;
                $amount = null;
                $rateVersion = null;
                $status = 'missing';
                $reason = 'Contribuinte associado e com valor CCT aplicável, mas sem boleto gerado.';

                if ($existing !== null) {
                    $status = 'generated';
                    $reason = 'Boleto já existe para este tipo e exercício.';
                    $summary['generated']++;
                } else {
                    $calculation = $calculator->calculate($companyId, $typeId, $exerciseYear, $pdo, $tenantId);

                    if ($calculation === null) {
                        $status = 'no_rate';
                        $reason = $this->generationDiagnosticNoRateReason($type, $company);
                        $summary['no_rate']++;
                    } else {
                        $amount = (float) $calculation['amount'];
                        $rateVersion = (int) ($calculation['rate']['version'] ?? 0);
                        $summary['missing']++;
                        $summary['total_value_pending'] += $amount;
                    }
                }

                $rows[] = [
                    'company_id' => $companyId,
                    'razao_social' => (string) ($company['razao_social'] ?? ''),
                    'cnpj' => DataMasker::maskDocument((string) ($company['cnpj'] ?? '')),
                    'accountant_name' => (string) ($company['accountant_name'] ?? ''),
                    'city_name' => (string) ($company['city_name'] ?? ''),
                    'city_uf' => (string) ($company['city_uf'] ?? ''),
                    'company_size' => trim((string) ($company['company_size_acronym'] ?? '') . ' ' . (string) ($company['company_size_name'] ?? '')),
                    'status' => $status,
                    'reason' => $reason,
                    'amount' => $amount,
                    'rate_version' => $rateVersion,
                    'existing_count' => (int) ($existing['count'] ?? 0),
                    'existing_protocols' => (string) ($existing['protocols'] ?? ''),
                    'existing_statuses' => (string) ($existing['statuses'] ?? ''),
                ];
            }

            $summary['total_value_pending'] = round((float) $summary['total_value_pending'], 2);
            $summary['eligible_without_boleto'] = $summary['missing'];
            $summary['coverage_percent'] = $summary['associated'] > 0
                ? round(((int) $summary['generated'] / (int) $summary['associated']) * 100, 2)
                : 0.0;

            $this->respond(true, [
                'summary' => $summary,
                'rows' => $rows,
                'type' => [
                    'id' => (int) $type['id'],
                    'description' => (string) $type['description'],
                    'calculation_strategy' => (string) ($type['calculation_strategy'] ?? ''),
                ],
                'exercise_year' => $exerciseYear,
                'accountant_id' => $accountantId,
            ], 'Diagnóstico de geração carregado.');
        } catch (Throwable $exception) {
            Logger::write('Erro ao diagnosticar geração de boletos', 'ERROR', [
                'tenant_id' => $tenantId,
                'contribution_type_id' => $typeId,
                'exercise_year' => $exerciseYear,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível carregar o diagnóstico de geração.', 500);
        }
    }

    #[OA\Post(
        path: '/api/boletos/generate',
        operationId: 'boletosGenerate',
        summary: 'Gerar lote de boletos',
        description: 'Gera boletos para contribuintes ativos associados ao tipo de contribuição informado. Se a conta bancária suportar API, registra os boletos online imediatamente.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['contribution_type_id', 'exercise_year', 'due_date'],
                properties: [
                    new OA\Property(property: 'contribution_type_id', type: 'integer', example: 1,
                        description: 'Tipo de contribuição ativo com tabela CCT cadastrada.'),
                    new OA\Property(property: 'exercise_year', type: 'integer', example: 2024),
                    new OA\Property(property: 'due_date', type: 'string', format: 'date', example: '2024-03-31',
                        description: 'Vencimento desejado — ajustado automaticamente para dia útil.'),
                    new OA\Property(property: 'company_ids', type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'IDs dos contribuintes. Vazio = todos os associados ao tipo.'),
                    new OA\Property(property: 'accountant_id', type: 'integer', nullable: true,
                        description: 'Filtrar por escritório contábil.'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Lote gerado (com ou sem registros API).',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'batch_id',       type: 'integer'),
                                new OA\Property(property: 'generated',      type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'skipped',        type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'api_registered', type: 'integer'),
                                new OA\Property(property: 'api_attempted',  type: 'integer'),
                                new OA\Property(property: 'api_errors',     type: 'array', items: new OA\Items(type: 'object')),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Parâmetros inválidos ou nenhum contribuinte elegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function generate(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $contributionTypeId = (int) ($payload['contribution_type_id'] ?? 0);
        $exerciseYear = (int) ($payload['exercise_year'] ?? date('Y'));
        $dueDate = trim((string) ($payload['due_date'] ?? ''));
        $companyIds = $this->normalizeIntList($payload['company_ids'] ?? []);
        $accountantId = (int) ($payload['accountant_id'] ?? 0);

        if (!$this->validYear($exerciseYear) || !$this->validDate($dueDate)) {
            $this->respond(false, [], 'Exercício e vencimento são obrigatórios.', 422);
            return;
        }

        $type = $this->fetchContributionType($contributionTypeId, $tenantId);

        if ($type === null) {
            $this->respond(false, [], 'Tipo de contribuição ativo não encontrado.', 422);
            return;
        }

        if (!$this->hasActiveRateForTypeYear($tenantId, $contributionTypeId, $exerciseYear)) {
            $this->respond(false, [], 'Cadastre uma tabela CCT ativa para este tipo e exercício antes de gerar boletos.', 422);
            return;
        }

        $companies = $this->companiesForGeneration($tenantId, $contributionTypeId, $companyIds, $accountantId);

        if ($companies === []) {
            $this->respond(false, [], 'Nenhum contribuinte ativo e aplicável encontrado para geração.', 422);
            return;
        }

        $calendar = new CalendarService();
        $batchCityId = $this->singleCityId($companies);
        $batchDueDate = $this->effectiveDueDate($calendar, $dueDate, $batchCityId, $tenantId);
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        $generated = [];
        $skipped = [];
        $batchId = 0;
        $total = 0.00;

        try {
            $batchStatement = $pdo->prepare(
                'INSERT INTO billing_batches
                    (tenant_id, contribution_type_id, exercise_year, due_date, created_by)
                 VALUES
                    (:tenant_id, :contribution_type_id, :exercise_year, :due_date, :created_by)'
            );
            $batchStatement->execute([
                'tenant_id' => $tenantId,
                'contribution_type_id' => $contributionTypeId,
                'exercise_year' => $exerciseYear,
                'due_date' => $batchDueDate,
                'created_by' => (int) ($user['id'] ?? 0) ?: null,
            ]);
            $batchId = (int) $pdo->lastInsertId();

            $insert = $pdo->prepare(
                'INSERT INTO boletos
                    (tenant_id, billing_batch_id, company_id, contribution_type_id,
                     contribution_rate_id, bank_account_id, exercise_year, protocol,
                     due_date, amount_original, fine_amount, interest_amount, total_due_amount,
                     days_late, status)
                 VALUES
                    (:tenant_id, :billing_batch_id, :company_id, :contribution_type_id,
                     :contribution_rate_id, :bank_account_id, :exercise_year, :protocol,
                     :due_date, :amount_original, 0.00, 0.00, :total_due_amount, 0, "open")'
            );

            $calculator = new CalculationService();

            foreach ($companies as $company) {
                $companyDueDate = $this->effectiveDueDate(
                    $calendar,
                    $dueDate,
                    isset($company['city_id']) ? (int) $company['city_id'] : null,
                    $tenantId
                );
                $result = $calculator->calculate((int) $company['id'], $contributionTypeId, $exerciseYear, $pdo, $tenantId);

                if ($result === null) {
                    $skipped[] = [
                        'company_id' => (int) $company['id'],
                        'reason' => 'Sem tabela de valores ativa para este contribuinte.',
                    ];
                    continue;
                }

                $rate = $result['rate'];
                $amount = $result['amount'];

                if ($this->hasExistingBoleto($tenantId, (int) $company['id'], $contributionTypeId, $exerciseYear, (int) $rate['id'])) {
                    $skipped[] = [
                        'company_id' => (int) $company['id'],
                        'reason' => 'Boleto já gerado para este tipo, exercício e versão.',
                    ];
                    continue;
                }
                $protocol = $this->newProtocol($tenantId, $exerciseYear);
                $insert->execute([
                    'tenant_id' => $tenantId,
                    'billing_batch_id' => $batchId,
                    'company_id' => (int) $company['id'],
                    'contribution_type_id' => $contributionTypeId,
                    'contribution_rate_id' => (int) $rate['id'],
                    'bank_account_id' => (int) $type['bank_account_id'],
                    'exercise_year' => $exerciseYear,
                    'protocol' => $protocol,
                    'due_date' => $companyDueDate,
                    'amount_original' => $amount,
                    'total_due_amount' => $amount,
                ]);

                $boletoId = (int) $pdo->lastInsertId();
                $generated[] = [
                    'id' => $boletoId,
                    'company_id' => (int) $company['id'],
                    'protocol' => $protocol,
                    'amount_original' => $amount,
                    'due_date' => $companyDueDate,
                    'razao_social' => (string) ($company['razao_social'] ?? ''),
                    'cnpj' => (string) ($company['cnpj'] ?? ''),
                    'address' => (string) ($company['address'] ?? ''),
                    'number' => (string) ($company['number'] ?? ''),
                    'district' => (string) ($company['district'] ?? ''),
                    'zip_code' => (string) ($company['zip_code'] ?? ''),
                    'city_name' => (string) ($company['city_name'] ?? ''),
                    'city_uf' => (string) ($company['city_uf'] ?? ''),
                    'email_1' => (string) ($company['email_1'] ?? ''),
                ];
                $total += $amount;
            }

            if ($generated === []) {
                $pdo->rollBack();
                $this->respond(false, ['skipped' => $skipped], 'Nenhum boleto foi gerado.', 422);
                return;
            }

            $pdo->prepare(
                'UPDATE billing_batches
                 SET total_boletos = :total_boletos, total_amount = :total_amount
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'total_boletos' => count($generated),
                'total_amount' => round($total, 2),
                'id' => $batchId,
                'tenant_id' => $tenantId,
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao gerar boletos', 'ERROR', [
                'tenant_id' => $tenantId,
                'contribution_type_id' => $contributionTypeId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível gerar boletos. Verifique duplicidades e regras de valores.', 422);
            return;
        }

        // Registro API pós-commit: para contas com API ativa, registrar boletos imediatamente.
        // Falhas aqui não rollback a geração — boletos ficam sem nosso_numero para retry.
        $apiRegistered = 0;
        $apiAttempted = 0;
        $apiErrors = [];

        try {
            $bankAccount = $this->fetchCnabAccount((int) $type['bank_account_id'], $tenantId);

            if ($bankAccount !== null) {
                $provider = ProviderFactory::for($bankAccount);

                if ($provider->supportsApiRegistration()) {
                    $chargeRules = $this->fetchChargeRules($contributionTypeId, $tenantId);
                    $nextBoletoNumber = (int) $bankAccount['next_boleto_number'];
                    $updateBoleto = $pdo->prepare(
                        'UPDATE boletos
                         SET nosso_numero = :nosso_numero,
                             bank_registration_method = "api",
                             linha_digitavel = :linha_digitavel,
                             codigo_barras = :codigo_barras,
                             pix_txid = :pix_txid,
                             pix_qr_code = :pix_qr_code,
                             pix_copy_paste = :pix_copy_paste,
                             pix_location_id = :pix_location_id,
                             pix_status = :pix_status
                         WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
                    );

                    foreach ($generated as $index => &$genBoleto) {
                        $nossoNumero = $this->newNossoNumero($nextBoletoNumber + $index);
                        $genBoleto['nosso_numero'] = $nossoNumero;
                        $apiAttempted++;

                        try {
                            $result = $provider->registerBoleto($bankAccount, $genBoleto + $chargeRules);
                            $updateBoleto->execute([
                                'nosso_numero'    => $result['nosso_numero'] ?: $nossoNumero,
                                'linha_digitavel' => $result['linha_digitavel'] ?? '',
                                'codigo_barras'   => $result['codigo_barras'] ?? '',
                                'pix_txid'        => $result['pix_txid'] ?? null,
                                'pix_qr_code'     => $result['pix_qr_code'] ?? null,
                                'pix_copy_paste'  => $result['pix_copy_paste'] ?? null,
                                'pix_location_id' => $result['pix_location_id'] ?? null,
                                'pix_status'      => $result['pix_status'] ?? 'none',
                                'id'              => (int) $genBoleto['id'],
                                'tenant_id'       => $tenantId,
                            ]);
                            if (!empty($result['pix_error'])) {
                                $apiErrors[] = [
                                    'boleto_id' => (int) $genBoleto['id'],
                                    'http_status' => null,
                                    'retryable' => false,
                                    'message' => (string) ($result['pix_error']['message'] ?? 'Boleto registrado, mas o Pix não foi gerado.'),
                                    'bank_error' => $result['pix_error']['bank_error'] ?? null,
                                ];
                            }
                            $apiRegistered++;
                        } catch (BankingApiException $apiEx) {
                            $apiErrors[] = [
                                'boleto_id' => (int) $genBoleto['id'],
                                'http_status' => $apiEx->getHttpStatus(),
                                'retryable' => $apiEx->isRetryable(),
                                'message' => $apiEx->getMessage(),
                                'bank_error' => $apiEx->toUserPayload(),
                            ];
                            Logger::write('Falha ao registrar boleto via API bancária', 'ERROR', [
                                'tenant_id'    => $tenantId,
                                'boleto_id'    => (int) $genBoleto['id'],
                                'nosso_numero' => $nossoNumero,
                                'http_status'  => $apiEx->getHttpStatus(),
                                'retryable'    => $apiEx->isRetryable(),
                                'category'     => $apiEx->getCategory(),
                                'bank_code'    => $apiEx->getBankCode(),
                                'error'        => $apiEx->getTechnicalMessage(),
                            ]);
                            if ($apiEx->isRetryable()) {
                                $this->enqueueApiRetry($tenantId, (int) $genBoleto['id'], (int) $bankAccount['id'], 'register');
                            }
                        } catch (Throwable $apiEx) {
                            $apiErrors[] = [
                                'boleto_id' => (int) $genBoleto['id'],
                                'http_status' => null,
                                'retryable' => false,
                                'message' => $apiEx->getMessage(),
                            ];
                            Logger::write('Falha ao registrar boleto via API bancária', 'ERROR', [
                                'tenant_id'    => $tenantId,
                                'boleto_id'    => (int) $genBoleto['id'],
                                'nosso_numero' => $nossoNumero,
                                'error'        => $apiEx->getMessage(),
                            ]);
                        }
                    }
                    unset($genBoleto);

                    if ($apiAttempted > 0) {
                        $pdo->prepare(
                            'UPDATE bank_accounts
                             SET next_boleto_number = next_boleto_number + :items
                             WHERE id = :id AND tenant_id = :tenant_id'
                        )->execute([
                            'items'     => $apiAttempted,
                            'id'        => (int) $bankAccount['id'],
                            'tenant_id' => $tenantId,
                        ]);
                    }
                }
            }
        } catch (Throwable $apiSetupEx) {
            $apiErrors[] = [
                'boleto_id' => null,
                'http_status' => null,
                'retryable' => false,
                'message' => $apiSetupEx->getMessage(),
            ];
            Logger::write('Erro ao inicializar provider API pós-geração', 'ERROR', [
                'tenant_id' => $tenantId,
                'error'     => $apiSetupEx->getMessage(),
            ]);
        }

        $new = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
            'accountant_id' => $accountantId,
            'requested_due_date' => $dueDate,
            'due_date' => $batchDueDate,
            'total_boletos' => count($generated),
            'total_amount' => round($total, 2),
            'skipped' => $skipped,
        ];
        $this->auditLog('GENERATE', 'billing_batches', $batchId, [], $new, $tenantId);
        Logger::write('Lote de boletos gerado', 'INFO', ['id' => $batchId] + $new);

        $this->respond(true, [
            'batch_id' => $batchId,
            'generated' => $generated,
            'skipped' => $skipped,
            'api_registered' => $apiRegistered,
            'api_attempted' => $apiAttempted,
            'api_errors' => $apiErrors,
        ], 'Boletos gerados com sucesso.', 201);
    }

    #[OA\Patch(
        path: '/api/boletos/payment',
        operationId: 'boletosPayment',
        summary: 'Registrar baixa manual de boleto',
        description: 'Calcula multa e juros com base na data de pagamento e registra a baixa. Status muda para `paid` ou `partial`.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['paid_at', 'amount_paid', 'payment_notes'],
                properties: [
                    new OA\Property(property: 'paid_at',       type: 'string', format: 'date', example: '2024-04-15'),
                    new OA\Property(property: 'amount_paid',   type: 'number', format: 'float', example: 5250.00),
                    new OA\Property(property: 'payment_notes', type: 'string', example: 'Pago via TED — comprovante 12345.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Baixa registrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Boleto cancelado não aceita baixa.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Data, valor ou justificativa ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function payment(array $params): void
    {
        $user = $this->requirePayment(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $boleto = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if ((string) $boleto['status'] === 'cancelled') {
            $this->respond(false, [], 'Boleto cancelado não pode receber baixa.', 409);
            return;
        }

        $payload = $this->jsonPayload();
        $paidAt = trim((string) ($payload['paid_at'] ?? ''));
        $amountPaid = $this->decimalValue($payload['amount_paid'] ?? null);
        $notes = $this->privacySafeText($payload['payment_notes'] ?? $payload['justification'] ?? '', 255);

        if (!$this->validDate($paidAt) || $amountPaid <= 0 || $notes === '') {
            $this->respond(false, [], 'Data, valor pago e justificativa são obrigatórios para baixa manual.', 422);
            return;
        }

        $typeRules = $this->fetchChargeRules((int) $boleto['contribution_type_id'], $tenantId);
        $charges = (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($paidAt),
            (float) $typeRules['fine_percent'],
            (float) $typeRules['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );
        $status = $amountPaid >= (float) $charges['total_amount'] ? 'paid' : 'partial';
        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET amount_paid = :amount_paid, paid_at = :paid_at, payment_source = "manual",
                 payment_notes = :payment_notes, status = :status,
                 fine_amount = :fine_amount, interest_amount = :interest_amount,
                 total_due_amount = :total_due_amount, days_late = :days_late,
                 charges_calculated_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'amount_paid' => $amountPaid,
            'paid_at' => $paidAt,
            'payment_notes' => mb_substr($notes, 0, 255),
            'status' => $status,
            'fine_amount' => $charges['fine_amount'],
            'interest_amount' => $charges['interest_amount'],
            'total_due_amount' => $charges['total_amount'],
            'days_late' => $charges['days_late'],
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = [
            'amount_paid' => $amountPaid,
            'paid_at' => $paidAt,
            'payment_source' => 'manual',
            'payment_notes' => mb_substr($notes, 0, 255),
            'status' => $status,
            'fine_amount' => $charges['fine_amount'],
            'interest_amount' => $charges['interest_amount'],
            'total_due_amount' => $charges['total_amount'],
            'days_late' => $charges['days_late'],
            'charges_calculated_at' => date('Y-m-d H:i:s'),
        ];
        $this->auditLog('PAYMENT_MANUAL', 'boletos', $id, $boleto, $new, $tenantId);
        Logger::write('Baixa manual de boleto registrada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        if ((float) $charges['fine_amount'] > 0.0 || (float) $charges['interest_amount'] > 0.0) {
            Logger::write('Baixa manual aplicou encargos de mora', 'INFO', [
                'id' => $id,
                'tenant_id' => $tenantId,
                'contribution_type_id' => (int) $boleto['contribution_type_id'],
                'fine_percent' => (float) $typeRules['fine_percent'],
                'monthly_interest_percent' => (float) $typeRules['monthly_interest_percent'],
            ] + $charges);
        }

        $this->respond(true, [], 'Baixa manual registrada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/boletos/status',
        operationId: 'boletosStatus',
        summary: 'Alterar status de boleto (open / cancelled)',
        description: 'Permite reabrir boleto cancelado (`open`) ou cancelar boleto em aberto. Boletos com baixa (paid/partial) não podem ser alterados aqui. Boleto já remetido ao banco exige instrução bancária para cancelamento.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['open', 'cancelled'], example: 'cancelled'),
                    new OA\Property(property: 'notes',  type: 'string', nullable: true,
                        description: 'Justificativa — obrigatória ao cancelar.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Boleto com baixa ou já remetido ao banco.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Status inválido ou justificativa ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function status(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $boleto = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if (in_array((string) $boleto['status'], ['paid', 'partial'], true)) {
            $this->respond(false, [], 'Boleto com baixa não pode ter status alterado por este endpoint.', 409);
            return;
        }

        $payload = $this->jsonPayload();
        $status = (string) ($payload['status'] ?? '');
        $notes = $this->privacySafeText($payload['notes'] ?? $payload['justification'] ?? '', 255);

        if (!in_array($status, ['open', 'cancelled'], true)) {
            $this->respond(false, [], 'Status permitido: open ou cancelled.', 422);
            return;
        }

        if ($status === 'cancelled' && $notes === '') {
            $this->respond(false, [], 'Justificativa é obrigatória para cancelamento.', 422);
            return;
        }

        if ($status === 'cancelled' && $this->isBoletoRemitted($id, $tenantId)) {
            $this->respond(false, [], 'Boleto já remetido ao banco. Gere uma instrução bancária de baixa/cancelamento.', 409);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET status = :status, payment_notes = :payment_notes
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'status' => $status,
            'payment_notes' => $notes !== '' ? mb_substr($notes, 0, 255) : $boleto['payment_notes'],
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = ['status' => $status, 'notes' => $notes];
        $this->auditLog('STATUS_CHANGE', 'boletos', $id, ['status' => $boleto['status']], $new, $tenantId);
        Logger::write('Status de boleto alterado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Status atualizado.');
    }

    #[OA\Get(
        path: '/api/boletos/remittances',
        operationId: 'boletosRemittancesList',
        summary: 'Listar arquivos de remessa CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista de remessas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function remittances(): void
    {
        $user = $this->requireRemittance(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);
        $sql = 'SELECT cnab_remittance_files.id, cnab_remittance_files.bank_account_id,
                    cnab_remittance_files.layout, cnab_remittance_files.batch_number,
                    cnab_remittance_files.filename, cnab_remittance_files.status,
                    cnab_remittance_files.total_boletos, cnab_remittance_files.total_amount,
                    cnab_remittance_files.created_at, users.name AS created_by_name,
                    bank_accounts.number AS bank_account_number, bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
                FROM cnab_remittance_files
                INNER JOIN bank_accounts ON bank_accounts.id = cnab_remittance_files.bank_account_id
                    AND bank_accounts.tenant_id = cnab_remittance_files.tenant_id
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = cnab_remittance_files.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = cnab_remittance_files.tenant_id
                LEFT JOIN users ON users.id = cnab_remittance_files.created_by
                WHERE cnab_remittance_files.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($bankAccountId > 0) {
            $sql .= ' AND cnab_remittance_files.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $bankAccountId;
        }

        $sql .= ' ORDER BY cnab_remittance_files.id DESC LIMIT 100';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Remessas carregadas.');
    }

    #[OA\Get(
        path: '/api/boletos/remittances/eligible',
        operationId: 'boletosRemittanceEligible',
        summary: 'Boletos elegíveis para remessa CNAB',
        description: 'Retorna a conta bancária e a lista de boletos em aberto sem nosso_numero que podem ser incluídos na próxima remessa.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Conta e boletos elegíveis.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Conta bancária não informada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function remittanceEligible(): void
    {
        $user = $this->requireRemittance(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        $account = $this->fetchCnabAccount($bankAccountId, $tenantId);

        if ($account === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        if (!$this->canRegisterBoletosWithAccount($account)) {
            $this->respond(false, [], 'Conta sem registro bancário habilitado não pode gerar remessa CNAB.', 422);
            return;
        }

        try {
            ProviderFactory::forCnab($account)->validateRemittanceAccount($account);
        } catch (InvalidArgumentException $exception) {
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        }

        $this->respond(true, [
            'account' => $account,
            'boletos' => $this->eligibleRemittanceBoletos($tenantId, $bankAccountId),
        ], 'Boletos elegíveis carregados.');
    }

    #[OA\Post(
        path: '/api/boletos/remittances/generate',
        operationId: 'boletosRemittanceGenerate',
        summary: 'Gerar arquivo de remessa CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id'],
                properties: [
                    new OA\Property(property: 'bank_account_id', type: 'integer'),
                    new OA\Property(property: 'boleto_ids', type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'IDs dos boletos. Vazio = todos os elegíveis da conta.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Arquivo de remessa gerado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta bancária não encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos ou nenhum boleto elegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function generateRemittance(): void
    {
        $user = $this->requireRemittance(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $boletoIds = $this->normalizeIntList($payload['boleto_ids'] ?? []);

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $writtenPath = null;

        try {
            $pdo->beginTransaction();
            $account = $this->fetchCnabAccount($bankAccountId, $tenantId, true);

            if ($account === null) {
                $pdo->rollBack();
                $this->respond(false, [], 'Conta bancária não encontrada.', 404);
                return;
            }

            if (!$this->canRegisterBoletosWithAccount($account)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Conta sem registro bancário habilitado não pode gerar remessa CNAB.', 422);
                return;
            }

            $provider = ProviderFactory::forCnab($account);
            $provider->validateRemittanceAccount($account);
            $boletos = $this->eligibleRemittanceBoletos($tenantId, $bankAccountId, $boletoIds, true);

            if ($boletos === []) {
                $pdo->rollBack();
                $this->respond(false, [], 'Nenhum boleto elegível para remessa.', 422);
                return;
            }

            $batchNumber = (int) $account['next_batch_number'];
            $nextBoletoNumber = (int) $account['next_boleto_number'];
            $total = 0.0;

            foreach ($boletos as $index => $boleto) {
                $boletos[$index]['nosso_numero'] = $this->newNossoNumero($nextBoletoNumber + $index);
                $total += (float) $boleto['amount_original'];
            }

            $generatedAt = date('Y-m-d H:i:s');
            $content = $provider->buildRemittance($account, $boletos, $batchNumber, $generatedAt);
            $layoutSlug = preg_replace('/[^A-Za-z0-9_]+/', '_', $provider->layout()) ?: 'cnab240';
            $filename = sprintf('sindg_remessa_%s_%d_%06d_%s.rem', strtolower($layoutSlug), $tenantId, $batchNumber, date('Ymd_His'));
            $relativePath = sprintf('storage/cnab/remessas/%d/%s/%s', $tenantId, date('Y'), $filename);
            $absolutePath = BASE_PATH . '/' . $relativePath;
            $this->writeRemittanceFile($absolutePath, $content);
            $writtenPath = $absolutePath;
            $hash = hash('sha256', $content);

            $insertFile = $pdo->prepare(
                'INSERT INTO cnab_remittance_files
                    (tenant_id, bank_account_id, layout, batch_number, filename, storage_path,
                     file_hash, total_boletos, total_amount, created_by)
                 VALUES
                    (:tenant_id, :bank_account_id, :layout, :batch_number, :filename, :storage_path,
                     :file_hash, :total_boletos, :total_amount, :created_by)'
            );
            $insertFile->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'layout' => $provider->layout(),
                'batch_number' => $batchNumber,
                'filename' => $filename,
                'storage_path' => $relativePath,
                'file_hash' => $hash,
                'total_boletos' => count($boletos),
                'total_amount' => round($total, 2),
                'created_by' => (int) ($user['id'] ?? 0) ?: null,
            ]);
            $remittanceId = (int) $pdo->lastInsertId();
            $insertItem = $pdo->prepare(
                'INSERT INTO cnab_remittance_items
                    (tenant_id, remittance_file_id, boleto_id, nosso_numero, amount, due_date)
                 VALUES
                    (:tenant_id, :remittance_file_id, :boleto_id, :nosso_numero, :amount, :due_date)'
            );
            $updateBoleto = $pdo->prepare(
                'UPDATE boletos
                 SET nosso_numero = :nosso_numero
                 WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
            );

            foreach ($boletos as $boleto) {
                $insertItem->execute([
                    'tenant_id' => $tenantId,
                    'remittance_file_id' => $remittanceId,
                    'boleto_id' => (int) $boleto['id'],
                    'nosso_numero' => (string) $boleto['nosso_numero'],
                    'amount' => (float) $boleto['amount_original'],
                    'due_date' => (string) $boleto['due_date'],
                ]);
                $updateBoleto->execute([
                    'nosso_numero' => (string) $boleto['nosso_numero'],
                    'id' => (int) $boleto['id'],
                    'tenant_id' => $tenantId,
                ]);
            }

            $pdo->prepare(
                'UPDATE bank_accounts
                 SET next_batch_number = next_batch_number + 1,
                     next_boleto_number = next_boleto_number + :items
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'items' => count($boletos),
                'id' => $bankAccountId,
                'tenant_id' => $tenantId,
            ]);

            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Validação de remessa CNAB falhou', 'WARN', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Erro ao gerar remessa CNAB', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível gerar a remessa CNAB.', 422);
            return;
        }

        $new = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'layout' => $provider->layout(),
            'batch_number' => $batchNumber,
            'total_boletos' => count($boletos),
            'total_amount' => round($total, 2),
            'filename' => $filename,
            'file_hash' => $hash,
        ];
        $this->auditLog('CNAB_REMITTANCE_GENERATE', 'cnab_remittance_files', $remittanceId, [], $new, $tenantId);
        Logger::write('Remessa CNAB gerada', 'INFO', ['id' => $remittanceId] + $new);

        $this->respond(true, ['id' => $remittanceId] + $new, 'Remessa CNAB gerada com sucesso.', 201);
    }

    #[OA\Get(
        path: '/api/boletos/remittances/download',
        operationId: 'boletosRemittanceDownload',
        summary: 'Download do arquivo de remessa CNAB',
        description: 'Retorna o arquivo CNAB como download (`text/plain`).',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CNAB.',
                content: new OA\MediaType(mediaType: 'text/plain')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Arquivo não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function downloadRemittance(): void
    {
        $user = $this->requireRemittance(false);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);
        $remittance = $this->fetchRemittance($id, $tenantId);

        if ($remittance === null) {
            http_response_code(404);
            echo 'Remessa não encontrada.';
            return;
        }

        $path = BASE_PATH . '/' . (string) $remittance['storage_path'];

        if (!is_file($path)) {
            http_response_code(404);
            echo 'Arquivo de remessa não encontrado.';
            return;
        }

        $this->auditLog('CNAB_REMITTANCE_DOWNLOAD', 'cnab_remittance_files', $id, [], [
            'filename' => (string) $remittance['filename'],
        ], $tenantId);
        Logger::write('Download de remessa CNAB', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'filename' => (string) $remittance['filename'],
        ]);

        header('Content-Type: text/plain; charset=us-ascii');
        header('Content-Disposition: attachment; filename="' . basename((string) $remittance['filename']) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    #[OA\Get(
        path: '/api/boletos/remittances/items',
        operationId: 'boletosRemittanceItems',
        summary: 'Itens de uma remessa CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'remittance_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Itens da remessa.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Remessa não encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function remittanceItems(): void
    {
        $user = $this->requireRemittance(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId(['id' => $_GET['remittance_id'] ?? $_GET['id'] ?? 0]);
        $remittance = $this->fetchRemittance($id, $tenantId);

        if ($remittance === null) {
            $this->respond(false, [], 'Remessa não encontrada.', 404);
            return;
        }

        $this->respond(true, [
            'remittance' => $remittance,
            'items' => $this->fetchRemittanceItems($id, $tenantId),
        ], 'Itens da remessa carregados.');
    }

    #[OA\Get(
        path: '/api/boletos/remittances/export',
        operationId: 'boletosRemittanceExport',
        summary: 'Exportar itens da remessa como CSV',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID da remessa.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV da remessa.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Remessa não encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function exportRemittanceItems(): void
    {
        $user = $this->requireRemittance(false);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);
        $remittance = $this->fetchRemittance($id, $tenantId);

        if ($remittance === null) {
            http_response_code(404);
            echo 'Remessa não encontrada.';
            return;
        }

        $items = $this->fetchRemittanceItems($id, $tenantId);
        $filename = sprintf('relacao_remessa_%s_lote_%s.csv', date('Ymd_His'), (string) ($remittance['batch_number'] ?? $id));

        $this->auditLog('CNAB_REMITTANCE_ITEMS_EXPORT', 'cnab_remittance_files', $id, [], [
            'filename' => $filename,
            'total' => count($items),
        ], $tenantId);
        Logger::write('Exportação da relação de itens de remessa CNAB', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'total' => count($items),
        ]);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo "\xEF\xBB\xBF";

        $output = fopen('php://output', 'w');
        if ($output === false) {
            return;
        }

        fputcsv($output, [
            'Lote',
            'Arquivo',
            'Exercício',
            'Nosso Número',
            'Protocolo',
            'Código do Contribuinte',
            'Contribuinte',
            'Nome Fantasia',
            'CNPJ',
            'Tipo de Contribuição',
            'Data de Emissão',
            'Vencimento',
            'Valor',
            'Status do Boleto',
            'Status do Item',
        ], ';');

        foreach ($items as $item) {
            fputcsv($output, [
                (string) ($remittance['batch_number'] ?? ''),
                (string) ($remittance['filename'] ?? ''),
                (string) ($item['exercise_year'] ?? ''),
                (string) ($item['nosso_numero'] ?? ''),
                (string) ($item['protocol'] ?? ''),
                (string) ($item['company_id'] ?? ''),
                (string) ($item['razao_social'] ?? ''),
                (string) ($item['nome_fantasia'] ?? ''),
                (string) ($item['cnpj'] ?? ''),
                (string) ($item['contribution_type_description'] ?? ''),
                (string) ($item['emitted_at'] ?? ''),
                (string) ($item['due_date'] ?? ''),
                number_format((float) ($item['amount'] ?? 0), 2, ',', '.'),
                (string) ($item['boleto_status'] ?? ''),
                (string) ($item['item_status'] ?? ''),
            ], ';');
        }

        fclose($output);
    }

    #[OA\Get(
        path: '/api/boletos/instructions',
        operationId: 'boletosInstructionsList',
        summary: 'Listar arquivos de instrução CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista de instruções.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function instructions(): void
    {
        $user = $this->requireInstructions(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);
        $sql = 'SELECT cnab_instruction_files.id, cnab_instruction_files.bank_account_id,
                    cnab_instruction_files.layout, cnab_instruction_files.batch_number,
                    cnab_instruction_files.filename, cnab_instruction_files.status,
                    cnab_instruction_files.total_items, cnab_instruction_files.total_amount,
                    cnab_instruction_files.created_at, users.name AS created_by_name,
                    bank_accounts.number AS bank_account_number, bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
                FROM cnab_instruction_files
                INNER JOIN bank_accounts ON bank_accounts.id = cnab_instruction_files.bank_account_id
                    AND bank_accounts.tenant_id = cnab_instruction_files.tenant_id
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = cnab_instruction_files.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = cnab_instruction_files.tenant_id
                LEFT JOIN users ON users.id = cnab_instruction_files.created_by
                WHERE cnab_instruction_files.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($bankAccountId > 0) {
            $sql .= ' AND cnab_instruction_files.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $bankAccountId;
        }

        $sql .= ' ORDER BY cnab_instruction_files.id DESC LIMIT 100';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Instruções carregadas.');
    }

    #[OA\Get(
        path: '/api/boletos/instructions/eligible',
        operationId: 'boletosInstructionEligible',
        summary: 'Boletos elegíveis para instrução CNAB (cancelamento)',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Conta e boletos elegíveis.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Conta bancária não informada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function instructionEligible(): void
    {
        $user = $this->requireInstructions(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        $account = $this->fetchCnabAccount($bankAccountId, $tenantId);

        if ($account === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        $provider = ProviderFactory::for($account);
        $boletos = $provider->supportsApiRegistration()
            ? $this->eligibleApiCancellationBoletos($tenantId, $bankAccountId)
            : $this->eligibleInstructionBoletos($tenantId, $bankAccountId);

        $this->respond(true, [
            'account' => $account,
            'boletos' => $boletos,
        ], 'Boletos elegíveis para instrução carregados.');
    }

    #[OA\Post(
        path: '/api/boletos/instructions/generate',
        operationId: 'boletosInstructionGenerate',
        summary: 'Gerar arquivo de instrução CNAB (cancelamento)',
        description: 'Para contas com registro API, cancela os boletos diretamente na API bancária e dispensa o arquivo CNAB.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id', 'reason'],
                properties: [
                    new OA\Property(property: 'bank_account_id', type: 'integer'),
                    new OA\Property(property: 'instruction',     type: 'string', enum: ['cancel'], example: 'cancel'),
                    new OA\Property(property: 'reason',          type: 'string', example: 'Cancelamento a pedido do contribuinte.'),
                    new OA\Property(property: 'boleto_ids',      type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'IDs dos boletos. Vazio = todos os elegíveis.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Instrução gerada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta bancária não encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function generateInstruction(): void
    {
        $user = $this->requireInstructions(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $instruction = (string) ($payload['instruction'] ?? 'cancel');
        $reason = $this->privacySafeText($payload['reason'] ?? '', 255);
        $boletoIds = $this->normalizeIntList($payload['boleto_ids'] ?? []);

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        if ($instruction !== 'cancel') {
            $this->respond(false, [], 'Instrução permitida nesta fase: cancel.', 422);
            return;
        }

        if ($reason === '') {
            $this->respond(false, [], 'Justificativa é obrigatória para instrução bancária.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $writtenPath = null;

        try {
            $pdo->beginTransaction();
            $account = $this->fetchCnabAccount($bankAccountId, $tenantId, true);

            if ($account === null) {
                $pdo->rollBack();
                $this->respond(false, [], 'Conta bancária não encontrada.', 404);
                return;
            }

            $provider = ProviderFactory::for($account);
            $provider->validateInstructionAccount($account);

            if ($provider->supportsApiRegistration()) {
                $pdo->rollBack();
                $boletos = $this->eligibleApiCancellationBoletos($tenantId, $bankAccountId, $boletoIds);

                if ($boletos === []) {
                    $this->respond(false, [], 'Nenhum boleto elegível para cancelamento via API.', 422);
                    return;
                }

                $updateBoleto = $pdo->prepare(
                    'UPDATE boletos SET status = "cancelled"
                     WHERE id = :id AND tenant_id = :tenant_id AND status IN ("open", "partial")'
                );
                $cancelled = 0;
                $failedCount = 0;
                $firstBankError = null;

                foreach ($boletos as $boleto) {
                    try {
                        $provider->cancelBoleto($account, (string) $boleto['nosso_numero']);
                        $updateBoleto->execute(['id' => (int) $boleto['id'], 'tenant_id' => $tenantId]);
                        $cancelled++;
                    } catch (Throwable $cancelEx) {
                        $failedCount++;
                        if ($firstBankError === null && $cancelEx instanceof BankingApiException) {
                            $firstBankError = $cancelEx->toUserPayload();
                        }
                        Logger::write('Falha ao cancelar boleto via API bancária', 'ERROR', [
                            'tenant_id'    => $tenantId,
                            'boleto_id'    => (int) $boleto['id'],
                            'nosso_numero' => (string) $boleto['nosso_numero'],
                            'error'        => $cancelEx instanceof BankingApiException ? $cancelEx->getTechnicalMessage() : $cancelEx->getMessage(),
                            'category'     => $cancelEx instanceof BankingApiException ? $cancelEx->getCategory() : null,
                            'bank_code'    => $cancelEx instanceof BankingApiException ? $cancelEx->getBankCode() : null,
                        ]);
                    }
                }

                if ($cancelled === 0) {
                    $this->respond(false, ['bank_error' => $firstBankError], 'Nenhum boleto foi cancelado pela API bancária.', 502);
                    return;
                }

                $msg = $failedCount === 0
                    ? "{$cancelled} boleto(s) cancelado(s) via API bancária."
                    : "{$cancelled} boleto(s) cancelado(s); {$failedCount} falha(s) — verifique os logs.";

                $this->auditLog('API_CANCEL_BOLETOS', 'boletos', null, [], [
                    'cancelled'      => $cancelled,
                    'failed'         => $failedCount,
                    'bank_account_id'=> $bankAccountId,
                    'reason'         => mb_substr($reason, 0, 255),
                ], $tenantId);
                Logger::write('Cancelamento via API bancária', 'INFO', [
                    'tenant_id'      => $tenantId,
                    'bank_account_id'=> $bankAccountId,
                    'cancelled'      => $cancelled,
                    'failed'         => $failedCount,
                ]);

                $this->respond(true, ['cancelled' => $cancelled, 'failed' => $failedCount, 'bank_error' => $firstBankError], $msg, 200);
                return;
            }

            // CNAB path
            $boletos = $this->eligibleInstructionBoletos($tenantId, $bankAccountId, $boletoIds, true);

            if ($boletos === []) {
                $pdo->rollBack();
                $this->respond(false, [], 'Nenhum boleto elegível para instrução bancária.', 422);
                return;
            }

            $batchNumber = (int) $account['next_batch_number'];
            $total = array_reduce($boletos, static fn (float $carry, array $boleto): float => $carry + (float) $boleto['amount_original'], 0.0);
            $generatedAt = date('Y-m-d H:i:s');
            $content = $provider->buildInstruction($account, $boletos, $batchNumber, $generatedAt);
            $filename = sprintf('sindg_instrucao_sicoob_%d_%06d_%s.rem', $tenantId, $batchNumber, date('Ymd_His'));
            $relativePath = sprintf('storage/cnab/instrucoes/%d/%s/%s', $tenantId, date('Y'), $filename);
            $absolutePath = BASE_PATH . '/' . $relativePath;
            $this->writeRemittanceFile($absolutePath, $content);
            $writtenPath = $absolutePath;
            $hash = hash('sha256', $content);

            $insertFile = $pdo->prepare(
                'INSERT INTO cnab_instruction_files
                    (tenant_id, bank_account_id, layout, batch_number, filename, storage_path,
                     file_hash, total_items, total_amount, created_by)
                 VALUES
                    (:tenant_id, :bank_account_id, :layout, :batch_number, :filename, :storage_path,
                     :file_hash, :total_items, :total_amount, :created_by)'
            );
            $insertFile->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'layout' => $provider->layout(),
                'batch_number' => $batchNumber,
                'filename' => $filename,
                'storage_path' => $relativePath,
                'file_hash' => $hash,
                'total_items' => count($boletos),
                'total_amount' => round($total, 2),
                'created_by' => (int) ($user['id'] ?? 0) ?: null,
            ]);
            $instructionFileId = (int) $pdo->lastInsertId();
            $insertItem = $pdo->prepare(
                'INSERT INTO cnab_instruction_items
                    (tenant_id, instruction_file_id, boleto_id, instruction, nosso_numero,
                     amount, due_date, message)
                 VALUES
                    (:tenant_id, :instruction_file_id, :boleto_id, :instruction, :nosso_numero,
                     :amount, :due_date, :message)'
            );

            foreach ($boletos as $boleto) {
                $insertItem->execute([
                    'tenant_id' => $tenantId,
                    'instruction_file_id' => $instructionFileId,
                    'boleto_id' => (int) $boleto['id'],
                    'instruction' => $instruction,
                    'nosso_numero' => (string) $boleto['nosso_numero'],
                    'amount' => (float) $boleto['amount_original'],
                    'due_date' => (string) $boleto['due_date'],
                    'message' => mb_substr($reason, 0, 255),
                ]);
            }

            $pdo->prepare(
                'UPDATE bank_accounts
                 SET next_batch_number = next_batch_number + 1
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);

            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Validação de instrução CNAB falhou', 'WARN', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Erro ao gerar instrução CNAB', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível gerar a instrução CNAB.', 422);
            return;
        }

        $new = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'layout' => $provider->layout(),
            'batch_number' => $batchNumber,
            'instruction' => $instruction,
            'total_items' => count($boletos),
            'total_amount' => round($total, 2),
            'filename' => $filename,
            'file_hash' => $hash,
        ];
        $this->auditLog('CNAB_INSTRUCTION_GENERATE', 'cnab_instruction_files', $instructionFileId, [], $new, $tenantId);
        Logger::write('Instrução CNAB gerada', 'INFO', ['id' => $instructionFileId] + $new);

        $this->respond(true, ['id' => $instructionFileId] + $new, 'Instrução CNAB gerada com sucesso.', 201);
    }

    #[OA\Get(
        path: '/api/boletos/instructions/download',
        operationId: 'boletosInstructionDownload',
        summary: 'Download do arquivo de instrução CNAB',
        description: 'Retorna o arquivo CNAB de instrução como download (`text/plain`).',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CNAB.',
                content: new OA\MediaType(mediaType: 'text/plain')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Arquivo não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function downloadInstruction(): void
    {
        $user = $this->requireInstructions(false);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);
        $instruction = $this->fetchInstructionFile($id, $tenantId);

        if ($instruction === null) {
            http_response_code(404);
            echo 'Instrução não encontrada.';
            return;
        }

        $path = BASE_PATH . '/' . (string) $instruction['storage_path'];

        if (!is_file($path)) {
            http_response_code(404);
            echo 'Arquivo de instrução não encontrado.';
            return;
        }

        $this->auditLog('CNAB_INSTRUCTION_DOWNLOAD', 'cnab_instruction_files', $id, [], [
            'filename' => (string) $instruction['filename'],
        ], $tenantId);
        Logger::write('Download de instrução CNAB', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'filename' => (string) $instruction['filename'],
        ]);

        header('Content-Type: text/plain; charset=us-ascii');
        header('Content-Disposition: attachment; filename="' . basename((string) $instruction['filename']) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    #[OA\Get(
        path: '/api/boletos/returns',
        operationId: 'boletosReturnsList',
        summary: 'Listar arquivos de retorno CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista de retornos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function returns(): void
    {
        $user = $this->requireReturn(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);
        $sql = 'SELECT cnab_return_files.id, cnab_return_files.bank_account_id,
                    cnab_return_files.layout, cnab_return_files.filename,
                    cnab_return_files.status, cnab_return_files.total_items,
                    cnab_return_files.total_applied, cnab_return_files.total_partial,
                    cnab_return_files.total_divergent, cnab_return_files.total_ignored,
                    cnab_return_files.total_amount, cnab_return_files.created_at,
                    users.name AS created_by_name,
                    bank_accounts.number AS bank_account_number, bank_accounts.digit AS bank_account_digit,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
                FROM cnab_return_files
                INNER JOIN bank_accounts ON bank_accounts.id = cnab_return_files.bank_account_id
                    AND bank_accounts.tenant_id = cnab_return_files.tenant_id
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = cnab_return_files.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = cnab_return_files.tenant_id
                LEFT JOIN users ON users.id = cnab_return_files.created_by
                WHERE cnab_return_files.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($bankAccountId > 0) {
            $sql .= ' AND cnab_return_files.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $bankAccountId;
        }

        $sql .= ' ORDER BY cnab_return_files.id DESC LIMIT 100';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Retornos carregados.');
    }

    #[OA\Get(
        path: '/api/boletos/returns/items',
        operationId: 'boletosReturnItems',
        summary: 'Itens de um arquivo de retorno CNAB',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'return_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Itens do retorno.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Retorno não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function returnItems(): void
    {
        $user = $this->requireReturn(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $returnFileId = (int) ($_GET['return_file_id'] ?? 0);

        if ($returnFileId <= 0 || $this->fetchReturnFile($returnFileId, $tenantId) === null) {
            $this->respond(false, [], 'Arquivo de retorno não encontrado.', 404);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnab_return_items.id, cnab_return_items.return_file_id,
                    cnab_return_items.boleto_id, cnab_return_items.nosso_numero,
                    cnab_return_items.protocol, cnab_return_items.paid_amount,
                    cnab_return_items.paid_at, cnab_return_items.occurrence_code,
                    cnab_return_items.occurrence_description, cnab_return_items.status,
                    cnab_return_items.message, cnab_return_items.resolution_status,
                    cnab_return_items.resolution_action, cnab_return_items.resolution_reason,
                    cnab_return_items.resolved_at, cnab_return_items.created_at,
                    boletos.status AS boleto_status,
                    companies.razao_social, companies.cnpj
             FROM cnab_return_items
             LEFT JOIN boletos ON boletos.id = cnab_return_items.boleto_id
                AND boletos.tenant_id = cnab_return_items.tenant_id
             LEFT JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             WHERE cnab_return_items.tenant_id = :tenant_id
                AND cnab_return_items.return_file_id = :return_file_id
             ORDER BY cnab_return_items.id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId, 'return_file_id' => $returnFileId]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Itens do retorno carregados.');
    }

    #[OA\Get(
        path: '/api/boletos/returns/divergences',
        operationId: 'boletosReturnDivergences',
        summary: 'Itens do retorno com divergência (pendentes de conciliação)',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'return_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Itens com divergência.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Retorno não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function returnDivergences(): void
    {
        $user = $this->requireReconcile(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnab_return_items.id, cnab_return_items.return_file_id,
                    cnab_return_items.boleto_id, cnab_return_items.nosso_numero,
                    cnab_return_items.protocol, cnab_return_items.paid_amount,
                    cnab_return_items.paid_at, cnab_return_items.occurrence_code,
                    cnab_return_items.occurrence_description, cnab_return_items.status,
                    cnab_return_items.message, cnab_return_items.resolution_status,
                    cnab_return_items.created_at,
                    cnab_return_files.filename, cnab_return_files.bank_account_id,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name
             FROM cnab_return_items
             INNER JOIN cnab_return_files ON cnab_return_files.id = cnab_return_items.return_file_id
                AND cnab_return_files.tenant_id = cnab_return_items.tenant_id
             INNER JOIN bank_accounts ON bank_accounts.id = cnab_return_files.bank_account_id
                AND bank_accounts.tenant_id = cnab_return_items.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = cnab_return_items.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = cnab_return_items.tenant_id
             WHERE cnab_return_items.tenant_id = :tenant_id
                AND cnab_return_items.status = "divergent"
                AND cnab_return_items.resolution_status = "pending"
             ORDER BY cnab_return_items.id DESC
             LIMIT 200'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Divergências carregadas.');
    }

    #[OA\Get(
        path: '/api/boletos/returns/candidates',
        operationId: 'boletosReturnCandidates',
        summary: 'Boletos candidatos para conciliação de um item de retorno',
        description: 'Retorna boletos em aberto/parcial ordenados por similaridade com o item do retorno (protocolo, nosso_numero, valor).',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'item_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Item e candidatos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Item de retorno não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function returnCandidates(): void
    {
        $user = $this->requireReconcile(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $returnItemId = (int) ($_GET['return_item_id'] ?? 0);
        $item = $this->fetchReturnItemForReconciliation($returnItemId, $tenantId);

        if ($item === null) {
            $this->respond(false, [], 'Item de retorno não encontrado para conciliação.', 404);
            return;
        }

        if (!$this->isPendingDivergence($item)) {
            $this->respond(false, [], 'Item de retorno já resolvido ou não divergente.', 409);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.id, boletos.protocol, boletos.nosso_numero,
                    boletos.due_date, boletos.amount_original, boletos.amount_paid,
                    boletos.total_due_amount, boletos.status,
                    companies.razao_social, companies.cnpj,
                    contribution_types.description AS contribution_type_description
             FROM boletos
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
                AND boletos.bank_account_id = :bank_account_id
                AND boletos.status IN ("open", "partial")
             ORDER BY
                CASE
                    WHEN boletos.protocol = :protocol THEN 0
                    WHEN boletos.nosso_numero = :nosso_numero OR LPAD(boletos.nosso_numero, 20, "0") = :nosso_numero_padded THEN 1
                    WHEN ABS(COALESCE(NULLIF(boletos.total_due_amount, 0), boletos.amount_original) - :paid_amount) < 0.01 THEN 2
                    ELSE 3
                END,
                ABS(COALESCE(NULLIF(boletos.total_due_amount, 0), boletos.amount_original) - :paid_amount_order) ASC,
                boletos.due_date ASC
             LIMIT 30'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'bank_account_id' => (int) $item['bank_account_id'],
            'protocol' => (string) ($item['protocol'] ?? ''),
            'nosso_numero' => (string) ($item['nosso_numero'] ?? ''),
            'nosso_numero_padded' => (string) ($item['nosso_numero'] ?? ''),
            'paid_amount' => (float) ($item['paid_amount'] ?? 0),
            'paid_amount_order' => (float) ($item['paid_amount'] ?? 0),
        ]);
        $candidates = array_map(fn (array $row): array => $this->candidateWithScore($row, $item), $statement->fetchAll(PDO::FETCH_ASSOC));

        $this->respond(true, ['item' => $item, 'candidates' => $candidates], 'Candidatos carregados.');
    }

    #[OA\Post(
        path: '/api/boletos/returns/reconcile',
        operationId: 'boletosReturnReconcile',
        summary: 'Conciliar item de retorno CNAB',
        description: 'Aplica baixa no boleto (`apply_payment`) ou ignora o item (`ignore`).',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'item_id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action', 'reason'],
                properties: [
                    new OA\Property(property: 'action',    type: 'string', enum: ['apply_payment', 'ignore']),
                    new OA\Property(property: 'reason',    type: 'string', example: 'Pagamento confirmado no extrato.'),
                    new OA\Property(property: 'boleto_id', type: 'integer', nullable: true,
                        description: 'Obrigatório quando action=apply_payment.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Conciliação realizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Item de retorno não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ação inválida ou justificativa ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function reconcileReturnItem(): void
    {
        $user = $this->requireReconcile(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $itemId = (int) ($_GET['item_id'] ?? 0);
        $payload = $this->jsonPayload();
        $action = trim((string) ($payload['action'] ?? ''));
        $reason = $this->privacySafeText($payload['reason'] ?? '', 255);
        $boletoId = (int) ($payload['boleto_id'] ?? 0);

        if (!in_array($action, ['apply_payment', 'ignore'], true)) {
            $this->respond(false, [], 'Ação de conciliação inválida.', 422);
            return;
        }

        if (mb_strlen($reason) < 8) {
            $this->respond(false, [], 'Justificativa de conciliação é obrigatória.', 422);
            return;
        }

        if ($action === 'apply_payment' && $boletoId <= 0) {
            $this->respond(false, [], 'Boleto é obrigatório para aplicar baixa.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $item = $this->fetchReturnItemForReconciliation($itemId, $tenantId, true);

            if ($item === null) {
                $pdo->rollBack();
                $this->respond(false, [], 'Item de retorno não encontrado para conciliação.', 404);
                return;
            }

            if (!$this->isPendingDivergence($item)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Item de retorno já resolvido ou não divergente.', 409);
                return;
            }

            if ($action === 'ignore') {
                $this->markReturnItemIgnored($item, $reason, (int) ($user['id'] ?? 0), $pdo);
                $pdo->commit();
                $this->auditLog('CNAB_RETURN_RECONCILE_IGNORE', 'cnab_return_items', (int) $item['id'], [], [
                    'return_file_id' => (int) $item['return_file_id'],
                    'reason' => $reason,
                ], $tenantId);
                Logger::write('Divergência CNAB ignorada na conciliação', 'INFO', [
                    'return_item_id' => (int) $item['id'],
                    'return_file_id' => (int) $item['return_file_id'],
                    'tenant_id' => $tenantId,
                ]);
                $this->respond(true, ['id' => (int) $item['id'], 'status' => 'ignored'], 'Divergência ignorada com sucesso.');
                return;
            }

            $boleto = $this->fetchBoletoForReconciliation($boletoId, $tenantId, true);

            if ($boleto === null) {
                $pdo->rollBack();
                $this->respond(false, [], 'Boleto não encontrado.', 404);
                return;
            }

            if ((int) $boleto['bank_account_id'] !== (int) $item['bank_account_id']) {
                $pdo->rollBack();
                $this->respond(false, [], 'Boleto pertence a outra conta bancária.', 409);
                return;
            }

            if (in_array((string) $boleto['status'], ['paid', 'cancelled'], true)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Boleto pago ou cancelado não pode receber baixa por conciliação.', 409);
                return;
            }

            $paidAmount = round((float) ($item['paid_amount'] ?? 0), 2);
            $paidAt = (string) ($item['paid_at'] ?? '');

            if ($paidAmount <= 0 || !$this->validDate($paidAt)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Item de retorno não possui valor/data válidos para baixa.', 422);
                return;
            }

            $result = $this->applyBankPayment($boleto, $paidAmount, $paidAt, (int) $item['return_file_id'], $tenantId, $pdo);
            $this->markReturnItemApplied($item, $boleto, $result, $reason, (int) ($user['id'] ?? 0), $pdo);
            $pdo->commit();

            $this->auditLog('CNAB_RETURN_RECONCILE_APPLY', 'boletos', (int) $boleto['id'], [], [
                'return_item_id' => (int) $item['id'],
                'return_file_id' => (int) $item['return_file_id'],
                'paid_amount' => $paidAmount,
                'paid_at' => $paidAt,
                'result' => $result,
                'reason' => $reason,
            ], $tenantId);
            Logger::write('Baixa por conciliação CNAB aplicada', 'INFO', [
                'return_item_id' => (int) $item['id'],
                'boleto_id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
                'result' => $result,
                'paid_amount' => $paidAmount,
            ]);

            $this->respond(true, ['id' => (int) $item['id'], 'boleto_id' => (int) $boleto['id'], 'status' => $result], 'Divergência conciliada com baixa aplicada.');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::write('Erro ao conciliar divergência CNAB', 'ERROR', [
                'tenant_id' => $tenantId,
                'return_item_id' => $itemId,
                'action' => $action,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível conciliar a divergência.', 422);
        }
    }

    #[OA\Post(
        path: '/api/boletos/returns/upload',
        operationId: 'boletosReturnUpload',
        summary: 'Upload e processamento de arquivo de retorno CNAB',
        description: 'Envia o arquivo de retorno `.ret` (multipart/form-data). Analisa o arquivo, reconcilia pagamentos automáticos e armazena os itens com divergência para conciliação manual.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['bank_account_id', 'return_file'],
                    properties: [
                        new OA\Property(property: 'bank_account_id', type: 'integer'),
                        new OA\Property(property: 'return_file',     type: 'string', format: 'binary',
                            description: 'Arquivo de retorno CNAB (.ret).'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Arquivo processado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Arquivo já processado anteriormente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Arquivo inválido ou conta não informada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function uploadReturn(): void
    {
        $user = $this->requireReturn(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_POST['bank_account_id'] ?? 0);

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        if (empty($_FILES['return_file']) || !is_array($_FILES['return_file'])) {
            $this->respond(false, [], 'Arquivo de retorno é obrigatório.', 422);
            return;
        }

        $upload = $_FILES['return_file'];

        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            $this->respond(false, [], 'Não foi possível receber o arquivo de retorno.', 422);
            return;
        }

        $originalName = basename((string) ($upload['name'] ?? 'retorno.ret'));
        $content = file_get_contents((string) $upload['tmp_name']);

        if ($content === false) {
            $this->respond(false, [], 'Não foi possível ler o arquivo de retorno.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $writtenPath = null;

        try {
            $account = $this->fetchCnabAccount($bankAccountId, $tenantId);

            if ($account === null) {
                $this->respond(false, [], 'Conta bancária não encontrada.', 404);
                return;
            }

            $provider = ProviderFactory::forCnab($account);
            $parsed = $provider->parseReturn($content);
            $hash = $parsed['hash'];

            if ($this->returnHashExists($tenantId, $bankAccountId, $hash)) {
                $this->respond(false, [], 'Este arquivo de retorno já foi processado.', 409);
                return;
            }

            $layoutSlug = preg_replace('/[^A-Za-z0-9_]+/', '_', $provider->layout()) ?: 'cnab240';
            $filename = sprintf('sindg_retorno_%s_%d_%s_%s', strtolower($layoutSlug), $tenantId, date('Ymd_His'), preg_replace('/[^A-Za-z0-9_.-]/', '_', $originalName));
            $relativePath = sprintf('storage/cnab/retornos/%d/%s/%s', $tenantId, date('Y'), $filename);
            $absolutePath = BASE_PATH . '/' . $relativePath;
            $this->writeRemittanceFile($absolutePath, $content);
            $writtenPath = $absolutePath;

            $pdo->beginTransaction();
            $insertFile = $pdo->prepare(
                'INSERT INTO cnab_return_files
                    (tenant_id, bank_account_id, layout, filename, storage_path, file_hash, created_by)
                 VALUES
                    (:tenant_id, :bank_account_id, :layout, :filename, :storage_path, :file_hash, :created_by)'
            );
            $insertFile->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'layout' => $provider->layout(),
                'filename' => $filename,
                'storage_path' => $relativePath,
                'file_hash' => $hash,
                'created_by' => (int) ($user['id'] ?? 0) ?: null,
            ]);
            $returnFileId = (int) $pdo->lastInsertId();
            $summary = $this->processReturnItems($parsed['items'], $returnFileId, $tenantId, $bankAccountId, $pdo);
            $pdo->prepare(
                'UPDATE cnab_return_files
                 SET total_items = :total_items, total_applied = :total_applied,
                     total_partial = :total_partial, total_divergent = :total_divergent,
                     total_ignored = :total_ignored, total_amount = :total_amount
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'total_items' => $summary['total_items'],
                'total_applied' => $summary['total_applied'],
                'total_partial' => $summary['total_partial'],
                'total_divergent' => $summary['total_divergent'],
                'total_ignored' => $summary['total_ignored'],
                'total_amount' => $summary['total_amount'],
                'id' => $returnFileId,
                'tenant_id' => $tenantId,
            ]);
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Validação de retorno CNAB falhou', 'WARN', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Erro ao importar retorno CNAB', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível importar o retorno CNAB.', 422);
            return;
        }

        $new = ['id' => $returnFileId, 'tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId, 'filename' => $filename, 'file_hash' => $hash] + $summary;
        $this->auditLog('CNAB_RETURN_IMPORT', 'cnab_return_files', $returnFileId, [], $new, $tenantId);
        Logger::write('Retorno CNAB importado', 'INFO', $new);

        $this->respond(true, $new, 'Retorno CNAB importado com sucesso.', 201);
    }

    #[OA\Get(
        path: '/api/boletos/second-copy',
        operationId: 'boletosSecondCopy',
        summary: 'Calcular segunda via de boleto',
        description: 'Calcula multa e juros para a data de referência informada e retorna os dados para impressão da segunda via.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',             in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
            new OA\Parameter(name: 'reference_date', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', format: 'date'),
                description: 'Data de referência para cálculo de encargos (padrão: hoje).'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Dados da segunda via retornados.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'boleto',  type: 'object'),
                                new OA\Property(property: 'charges', type: 'object',
                                    properties: [
                                        new OA\Property(property: 'fine_amount',     type: 'number', format: 'float'),
                                        new OA\Property(property: 'interest_amount', type: 'number', format: 'float'),
                                        new OA\Property(property: 'total_amount',    type: 'number', format: 'float'),
                                        new OA\Property(property: 'days_late',       type: 'integer'),
                                    ]
                                ),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'ID ou data de referência inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function secondCopy(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);
        $referenceDate = $this->referenceDate();

        if ($id === 0 || $referenceDate === null) {
            $this->respond(false, [], 'ID e data de referência válidos são obrigatórios.', 422);
            return;
        }

        $data = $this->secondCopyData($id, $tenantId, $referenceDate);

        if ($data === null) {
            return;
        }

        $this->auditLog('SECOND_COPY_PREVIEW', 'boletos', $id, [], $data['charges'], $tenantId);
        Logger::write('Preview de segunda via gerado', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'reference_date' => $referenceDate,
            'total_amount' => $data['charges']['total_amount'],
            'days_late' => $data['charges']['days_late'],
        ]);

        $this->respond(true, $data, 'Segunda via calculada com sucesso.');
    }

    #[OA\Post(
        path: '/api/boletos/email',
        operationId: 'boletosEmailSend',
        summary: 'Enviar boleto por e-mail',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['boleto_id', 'to_email', 'subject'],
                properties: [
                    new OA\Property(property: 'boleto_id', type: 'integer'),
                    new OA\Property(property: 'to_email',  type: 'string',
                        description: 'E-mail(s) separados por vírgula ou ponto e vírgula.'),
                    new OA\Property(property: 'to_name',   type: 'string', nullable: true),
                    new OA\Property(property: 'subject',   type: 'string', example: 'Boleto de Contribuição Sindical 2024'),
                    new OA\Property(property: 'message',   type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'E-mail enviado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Parâmetros inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Falha de entrega SMTP.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sendEmail(): void
    {
        $user = $this->requireEmail(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $id = (int) ($payload['boleto_id'] ?? 0);
        $toEmail = trim((string) ($payload['to_email'] ?? ''));
        $toName = trim((string) ($payload['to_name'] ?? ''));
        $subject = trim((string) ($payload['subject'] ?? ''));
        $message = trim((string) ($payload['message'] ?? ''));

        $toEmails = $this->parseEmailList($toEmail);

        if ($id <= 0 || $toEmails === [] || $subject === '') {
            $this->respond(false, [], 'Boleto, e-mail e assunto são obrigatórios.', 422);
            return;
        }

        foreach ($toEmails as $email) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->respond(false, [], 'E-mail do destinatário inválido: ' . $email, 422);
                return;
            }
        }

        if (count($toEmails) > 5) {
            $this->respond(false, [], 'Informe no máximo 5 destinatários para o envio individual.', 422);
            return;
        }

        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) && count($toEmails) === 1) {
            $this->respond(false, [], 'E-mail do destinatário inválido.', 422);
            return;
        }

        $boleto = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        $smtp = $this->smtpSettings($tenantId);
        if ($smtp === []) {
            $this->respond(false, [], 'SMTP não configurado. Acesse Configurações → E-mail SMTP para configurar.', 422);
            return;
        }
        if ((int) ($smtp['enabled'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP configurado mas não liberado. Acesse Configurações → E-mail e SMTP e marque "Liberar esta conta para enviar e-mail".', 422);
            return;
        }

        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $token = $this->generatePublicToken($tenantId, $id);
        $secondCopyUrl = $baseUrl . '/boleto/?token=' . $token;

        $emailSettings = $this->boletoEmailSettings($tenantId);
        $sindicato     = trim((string) ($smtp['from_name'] ?? ''));
        $vars          = $this->buildEmailVars($boleto, $toName, $secondCopyUrl, $sindicato);
        $introText     = $message !== '' ? $message : (string) ($emailSettings['intro_text'] ?? '');
        $introText     = $this->renderEmailVars($introText, $vars);
        $buttonLabel   = $this->renderEmailVars((string) ($emailSettings['button_label'] ?? 'Visualizar / Imprimir Boleto'), $vars);
        $signatureText = $this->renderEmailVars((string) ($emailSettings['signature_text'] ?? ''), $vars);

        $html = $this->buildEmailHtml($vars, $introText, $buttonLabel, $signatureText);

        $pdo = Database::getInstance()->getConnection();
        $sent = 0;
        $failed = 0;
        $lastError = null;

        foreach ($toEmails as $email) {
            $emailMasked = DataMasker::maskEmail($email) ?? '';
            $errorMessage = null;
            $messageId = null;
            $status = 'sent';

            try {
                $messageId = (new SmtpMailerService($smtp))->send($email, $toName ?: $email, $subject, $html);
                $sent++;
            } catch (Throwable $e) {
                $status = 'failed';
                $technicalError = $e->getMessage();
                $errorMessage = SmtpMailerService::friendlyError($e);
                $lastError = $errorMessage;
                $failed++;
                Logger::write('Falha ao enviar boleto por e-mail', 'ERROR', [
                    'boleto_id' => $id,
                    'tenant_id' => $tenantId,
                    'error' => $technicalError,
                    'friendly_error' => $errorMessage,
                ]);
            }

            $pdo->prepare(
                'INSERT INTO boleto_email_logs
                    (tenant_id, boleto_id, user_id, recipient_email_masked, recipient_name, subject, status, error_message, message_id)
                 VALUES
                    (:tenant_id, :boleto_id, :user_id, :recipient_email_masked, :recipient_name, :subject, :status, :error_message, :message_id)'
            )->execute([
                'tenant_id' => $tenantId,
                'boleto_id' => $id,
                'user_id' => (int) ($user['id'] ?? 0),
                'recipient_email_masked' => $emailMasked,
                'recipient_name' => mb_substr($toName, 0, 255),
                'subject' => mb_substr($subject, 0, 255),
                'status' => $status,
                'error_message' => $errorMessage,
                'message_id' => $messageId,
            ]);
        }

        $this->auditLog('BOLETO_EMAIL_SENT', 'boletos', $id, [], [
            'recipients' => count($toEmails),
            'sent' => $sent,
            'failed' => $failed,
        ], $tenantId);

        if ($sent === 0) {
            $this->respond(false, [
                'smtp_error' => [
                    'retryable' => true,
                    'next_action' => 'Confirme a porta/criptografia, teste o SMTP em Configurações e verifique com o provedor se o servidor do SindG está liberado para saída SMTP.',
                ],
            ], 'Não foi possível enviar o e-mail. ' . ($lastError ?? 'Verifique a configuração SMTP.'), 502);
            return;
        }

        Logger::write('Boleto enviado por e-mail', 'INFO', [
            'boleto_id' => $id,
            'tenant_id' => $tenantId,
            'sent' => $sent,
            'failed' => $failed,
        ]);

        $message = $failed > 0
            ? "Boleto enviado para {$sent} destinatário(s), com {$failed} falha(s)."
            : "Boleto enviado por e-mail para {$sent} destinatário(s).";
        $this->respond($failed === 0, ['sent' => $sent, 'failed' => $failed], $message);
    }

    #[OA\Get(
        path: '/api/boletos/email/batch',
        operationId: 'boletosEmailBatchCount',
        summary: 'Contar boletos elegíveis para envio em lote',
        description: 'Aceita os mesmos filtros de listagem (status, exercise_year, contribution_type_id, etc.) e retorna a prévia do lote antes do envio.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'status',              in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'exercise_year',       in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',          in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',       in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'consolidate_by_accountant', in: 'query', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Prévia do lote.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function countEmailBatch(): void
    {
        $user = $this->requireEmail(true);
        if ($user === null) {
            return;
        }

        $tenantId   = $this->tenantId($user);
        $filters    = $this->listFilters();
        $settings   = $this->boletoEmailSettings($tenantId);
        $batchLimit = $this->boletoEmailBatchLimit($tenantId);
        $consolidateByAccountant = (string) ($_GET['consolidate_by_accountant'] ?? '') === '1'
            && ($settings['email_recipient'] ?? 'company') === 'accountant';
        $candidates = $this->emailBatchCandidates($tenantId, $filters, $settings, false, $batchLimit);
        $preview    = $this->buildEmailBatchPreview($candidates, $settings, $batchLimit, $consolidateByAccountant);

        $this->respond(true, [
            'preference' => (string) ($settings['email_recipient'] ?? 'company'),
            'batch_limit' => $batchLimit,
            'consolidate_by_accountant' => $consolidateByAccountant ? 1 : 0,
            'can_consolidate_by_accountant' => ($settings['email_recipient'] ?? 'company') === 'accountant' ? 1 : 0,
            'settings'   => [
                'company_email_policy'    => (string) ($settings['company_email_policy'] ?? 'email_1'),
                'accountant_email_policy' => (string) ($settings['accountant_email_policy'] ?? 'primary'),
                'include_company_copy'    => (int) ($settings['include_company_copy'] ?? 0),
            ],
            ...$preview,
        ], '');
    }

    #[OA\Get(
        path: '/api/boletos/email/history',
        operationId: 'boletosEmailHistory',
        summary: 'Histórico de envios de e-mail de boletos',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'boleto_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer'), description: 'Filtrar por boleto específico.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Histórico retornado (últimos 100 registros).',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailHistory(): void
    {
        $user = $this->requireEmail(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $boletoId = isset($_GET['boleto_id']) ? (int) $_GET['boleto_id'] : 0;

        $where = 'bel.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];
        if ($boletoId > 0) {
            $where .= ' AND bel.boleto_id = :boleto_id';
            $params['boleto_id'] = $boletoId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT bel.id, bel.boleto_id, bel.recipient_email_masked, bel.recipient_name,
                    bel.subject, bel.status, bel.error_message, bel.message_id, bel.created_at,
                    boletos.protocol, companies.razao_social
             FROM boleto_email_logs bel
             INNER JOIN boletos ON boletos.id = bel.boleto_id
                AND boletos.tenant_id = bel.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             WHERE {$where}
             ORDER BY bel.created_at DESC
             LIMIT 100"
        );
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Histórico de e-mails carregado.');
    }

    #[OA\Post(
        path: '/api/boletos/email/batch',
        operationId: 'boletosEmailBatchSend',
        summary: 'Enviar boletos em lote por e-mail',
        description: 'Aplica os mesmos filtros de listagem para selecionar boletos em aberto/parcial com e-mail cadastrado. Limite de 300 envios por lote.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['subject'],
                properties: [
                    new OA\Property(property: 'subject',                    type: 'string'),
                    new OA\Property(property: 'message',                    type: 'string', nullable: true),
                    new OA\Property(property: 'consolidate_by_accountant',  type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'status',                     type: 'string'),
                    new OA\Property(property: 'exercise_year',              type: 'integer'),
                    new OA\Property(property: 'contribution_type_id',       type: 'integer'),
                    new OA\Property(property: 'company_id',                 type: 'integer'),
                    new OA\Property(property: 'accountant_id',              type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Lote enviado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'SMTP não configurado ou nenhum boleto elegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Falha de entrega SMTP.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sendEmailBatch(): void
    {
        $user = $this->requireEmail(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $subject = trim((string) ($payload['subject'] ?? ''));
        $message = trim((string) ($payload['message'] ?? ''));
        $consolidateByAccountantRequested = !empty($payload['consolidate_by_accountant']);

        if ($subject === '') {
            $this->respond(false, [], 'Assunto é obrigatório.', 422);
            return;
        }

        $smtp = $this->smtpSettings($tenantId);
        if ($smtp === []) {
            $this->respond(false, [], 'SMTP não configurado. Acesse Configurações → E-mail SMTP para configurar.', 422);
            return;
        }
        if ((int) ($smtp['enabled'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP configurado mas não liberado. Acesse Configurações → E-mail e SMTP e marque "Liberar esta conta para enviar e-mail".', 422);
            return;
        }

        $emailSettings = $this->boletoEmailSettings($tenantId);
        $consolidateByAccountant = $consolidateByAccountantRequested
            && ($emailSettings['email_recipient'] ?? 'company') === 'accountant';
        $filters       = $this->listFilters();
        $batchLimit    = $this->boletoEmailBatchLimit($tenantId);
        $boletos       = $this->emailBatchCandidates($tenantId, $filters, $emailSettings, true, $batchLimit);

        if ($boletos === []) {
            $this->respond(false, [], 'Nenhum boleto em aberto/parcial com e-mail cadastrado para os filtros selecionados.', 422);
            return;
        }

        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $pdo     = Database::getInstance()->getConnection();
        $sindicato     = trim((string) ($smtp['from_name'] ?? ''));
        $insert = $pdo->prepare(
            'INSERT INTO boleto_email_logs
                (tenant_id, boleto_id, user_id, recipient_email_masked, recipient_name, subject, status, error_message, message_id)
             VALUES
                (:tenant_id, :boleto_id, :user_id, :recipient_email_masked, :recipient_name, :subject, :status, :error_message, :message_id)'
        );

        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $emailsSent = 0;
        $lastError = null;

        if ($consolidateByAccountant) {
            $result = $this->sendConsolidatedBoletoEmailBatch(
                $tenantId,
                (int) ($user['id'] ?? 0),
                $boletos,
                $emailSettings,
                $smtp,
                $subject,
                $message,
                $sindicato,
                $baseUrl,
                $insert
            );
            $sent = $result['sent'];
            $failed = $result['failed'];
            $skipped = $result['skipped'];
            $emailsSent = $result['emails_sent'];
            $lastError = $result['last_error'];
        } else {
            foreach ($boletos as $boleto) {
                $recipients = $this->resolveBoletoEmailRecipients($boleto, $emailSettings);
                if ($recipients === []) {
                    $skipped++;
                    continue;
                }

                $toName        = (string) ($boleto['razao_social'] ?? '');
                $id            = (int) $boleto['id'];
                $token         = $this->generatePublicToken($tenantId, $id);
                $secondCopyUrl = $baseUrl . '/boleto/?token=' . $token;
                $vars            = $this->buildEmailVars($boleto, $toName, $secondCopyUrl, $sindicato);
                $introText       = $message !== '' ? $message : (string) ($emailSettings['intro_text'] ?? '');
                $introText       = $this->renderEmailVars($introText, $vars);
                $buttonLabel     = $this->renderEmailVars((string) ($emailSettings['button_label'] ?? 'Visualizar / Imprimir Boleto'), $vars);
                $signatureText   = $this->renderEmailVars((string) ($emailSettings['signature_text'] ?? ''), $vars);
                $subjectRendered = $this->renderEmailVars($subject, $vars);

                $html = $this->buildEmailHtml($vars, $introText, $buttonLabel, $signatureText);

                foreach ($recipients as $recipient) {
                    $toEmail = (string) $recipient['email'];
                    $emailMasked = DataMasker::maskEmail($toEmail) ?? '';
                    $status = 'sent';
                    $errorMessage = null;
                    $messageId = null;

                    try {
                        $messageId = (new SmtpMailerService($smtp))->send($toEmail, $toName ?: $toEmail, $subjectRendered, $html);
                        $sent++;
                        $emailsSent++;
                    } catch (Throwable $e) {
                        $status = 'failed';
                        $technicalError = $e->getMessage();
                        $errorMessage = SmtpMailerService::friendlyError($e);
                        $lastError = $errorMessage;
                        $failed++;
                        Logger::write('Falha ao enviar boleto por e-mail (lote)', 'ERROR', [
                            'boleto_id' => $id,
                            'tenant_id' => $tenantId,
                            'error' => $technicalError,
                            'friendly_error' => $errorMessage,
                        ]);
                    }

                    $insert->execute([
                        'tenant_id' => $tenantId,
                        'boleto_id' => $id,
                        'user_id' => (int) ($user['id'] ?? 0),
                        'recipient_email_masked' => $emailMasked,
                        'recipient_name' => mb_substr($toName, 0, 255),
                        'subject' => mb_substr($subjectRendered, 0, 255),
                        'status' => $status,
                        'error_message' => $errorMessage,
                        'message_id' => $messageId,
                    ]);
                }
            }
        }

        $this->auditLog('BOLETO_EMAIL_BATCH', 'boletos', null, [], [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'filters' => $filters,
            'batch_limit' => $batchLimit,
            'consolidate_by_accountant' => $consolidateByAccountant,
            'emails_sent' => $emailsSent,
        ], $tenantId);

        Logger::write('Disparo em lote de boletos por e-mail', 'INFO', [
            'tenant_id' => $tenantId,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
        ]);

        $summary = $consolidateByAccountant
            ? "Boletos enviados: {$sent} | E-mails disparados: {$emailsSent}"
            : "Enviados: {$sent}";
        if ($failed > 0) {
            $summary .= " | Falhas: {$failed}";
        }
        if ($skipped > 0) {
            $summary .= " | Sem e-mail: {$skipped}";
        }
        if (count($boletos) >= $batchLimit) {
            $summary .= ' | Limite por envio: ' . $batchLimit . ' boletos. Refine os filtros para continuar ou ajuste o limite em E-mail e SMTP.';
        }

        if ($sent === 0 && $failed > 0) {
            $summary .= '. ' . ($lastError ?? 'Verifique a configuração SMTP.');
        }

        $this->respond($failed === 0, [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
            'batch_limit' => $batchLimit,
            'limit_reached' => count($boletos) >= $batchLimit,
            'consolidate_by_accountant' => $consolidateByAccountant,
        ], $summary, $sent === 0 && $failed > 0 ? 502 : 200);
    }

    public function secondCopyPrint(): void
    {
        $user = $this->requireView(false);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);
        $referenceDate = $this->referenceDate();

        if ($id === 0 || $referenceDate === null) {
            $this->printSecondCopyError('ID e data de referência válidos são obrigatórios.', 422);
            return;
        }

        $data = $this->secondCopyData($id, $tenantId, $referenceDate, false);

        if ($data === null) {
            return;
        }

        $this->auditLog('SECOND_COPY_PRINT', 'boletos', $id, [], $data['charges'], $tenantId);
        Logger::write('Segunda via imprimível aberta', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'reference_date' => $referenceDate,
            'total_amount' => $data['charges']['total_amount'],
            'days_late' => $data['charges']['days_late'],
        ]);

        $this->renderSecondCopyHtml($data, $user);
    }

    public function toolsBatchPrint(): void
    {
        $user = $this->requireView(false);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->toolFilters($_GET);
            $items = $this->toolBoletoItems($tenantId, $filters, true);
            $referenceDate = $this->referenceDate() ?? date('Y-m-d');

            if ($items === []) {
                $this->printBatchError('Nenhum boleto em aberto/parcial foi encontrado para os filtros atuais.', 200);
                return;
            }

            $style = '';
            $sheets = [];

            foreach ($items as $item) {
                $data = $this->secondCopyData((int) $item['id'], $tenantId, $referenceDate, false);

                if ($data === null) {
                    continue;
                }

                $html = $this->renderSecondCopyTemplate($data, $user);

                if ($style === '') {
                    $style = $this->extractSecondCopyStyle($html);
                }

                $sheet = $this->extractSecondCopySheet($html);

                if ($sheet !== '') {
                    $sheets[] = $sheet;
                }
            }

            if ($sheets === []) {
                $this->printBatchError('Nenhum boleto imprimível foi encontrado para os filtros atuais.', 200);
                return;
            }

            $this->auditLog('BOLETO_BATCH_PRINT', 'boletos', null, [], [
                'filters' => $filters,
                'total' => count($sheets),
            ], $tenantId);
            Logger::write('Impressão em lote de boletos aberta', 'INFO', [
                'tenant_id' => $tenantId,
                'total' => count($sheets),
                'filters' => $filters,
            ]);

            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>Impressão em lote de boletos</title>'
                . '<style>' . $style . "\n"
                . '.batch-summary{background:#fff;border-bottom:1px solid #d1d5db;color:#111827;font:13px Arial,sans-serif;padding:8px 16px}.batch-summary strong{font-weight:800}'
                . '.sheet{break-after:page;page-break-after:always}.sheet:last-of-type{break-after:auto;page-break-after:auto}'
                . '@media print{.batch-summary{display:none}.sheet{margin:0;break-after:page;page-break-after:always}.sheet:last-of-type{break-after:auto;page-break-after:auto}}'
                . '</style></head><body>'
                . '<div class="toolbar"><button class="btn" type="button" onclick="history.back()">Voltar</button><button class="btn btn-primary" type="button" onclick="window.print()">Imprimir lote</button></div>'
                . '<div class="batch-summary"><strong>' . count($sheets) . '</strong> boleto(s) preparado(s) para impressão. Cada boleto será impresso em uma página.</div>'
                . implode('', $sheets)
                . '</body></html>';
        } catch (\Throwable $exception) {
            Logger::write('Erro ao abrir impressão em lote de boletos', 'ERROR', [
                'tenant_id' => isset($user) ? $this->tenantId($user) : null,
                'message' => $exception->getMessage(),
            ]);
            $this->printBatchError('Não foi possível preparar a impressão em lote. Tente novamente ou revise os filtros.', 500);
        }
    }

    #[OA\Get(
        path: '/api/boletos/tools/print-list',
        operationId: 'boletosPrintList',
        summary: 'Lista de boletos para impressão em lote',
        description: 'Retorna IDs e URLs de segunda via para impressão, aplicando filtros por exercício, tipo, status e escritório.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status',               in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'accountant_id',        in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista de boletos imprimíveis (máx 100).',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function toolsPrintList(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->toolFilters($_GET);
            $items = $this->toolBoletoItems($tenantId, $filters, true);
            $referenceDate = date('Y-m-d');

            $urls = array_map(static fn (array $item): array => [
                'id' => (int) $item['id'],
                'protocol' => (string) $item['protocol'],
                'razao_social' => (string) $item['razao_social'],
                'url' => '/app/boletos/segunda-via/?id=' . (int) $item['id'] . '&reference_date=' . $referenceDate,
            ], $items);

            $this->auditLog('BOLETO_BATCH_PRINT_LIST', 'boletos', null, [], [
                'filters' => $filters,
                'total' => count($urls),
            ], $tenantId);
            Logger::write('Lista de impressão em lote de boletos gerada', 'INFO', [
                'tenant_id' => $tenantId,
                'total' => count($urls),
                'filters' => $filters,
            ]);

            $this->respond(true, [
                'items' => $urls,
                'total' => count($urls),
                'limit' => 100,
            ], count($urls) > 0 ? 'Lista de impressão gerada.' : 'Nenhum boleto imprimível encontrado.');
        } catch (\Throwable $exception) {
            Logger::write('Erro ao preparar impressão em lote de boletos', 'ERROR', [
                'tenant_id' => $this->tenantId($user),
                'message' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível preparar a impressão em lote. Tente novamente ou revise os filtros.', 500);
        }
    }

    #[OA\Post(
        path: '/api/boletos/tools/cancel-batch',
        operationId: 'boletosCancelBatch',
        summary: 'Cancelamento em lote de boletos em aberto',
        description: 'Cancela boletos em aberto que não estejam remetidos/registrados via API. Exige exercise_year e contribution_type_id para evitar cancelamentos acidentais.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['exercise_year', 'contribution_type_id', 'reason'],
                properties: [
                    new OA\Property(property: 'exercise_year',        type: 'integer', example: 2024),
                    new OA\Property(property: 'contribution_type_id', type: 'integer'),
                    new OA\Property(property: 'reason',               type: 'string',  example: 'Cancelamento de lote para reemissão corrigida.'),
                    new OA\Property(property: 'accountant_id',        type: 'integer', nullable: true),
                    new OA\Property(property: 'company_id',           type: 'integer', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Cancelamento em lote realizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Parâmetros obrigatórios ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function toolsCancelBatch(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $filters = $this->toolFilters($payload);
        $reason = $this->privacySafeText($payload['reason'] ?? '', 255);

        if ($filters['exercise_year'] <= 0 || $filters['contribution_type_id'] <= 0) {
            $this->respond(false, [], 'Informe exercício e tipo de contribuição para cancelamento em lote.', 422);
            return;
        }

        if ($reason === '') {
            $this->respond(false, [], 'Justificativa é obrigatória para cancelamento em lote.', 422);
            return;
        }

        $cancelFilters = $filters;
        $cancelFilters['status'] = 'open';
        $items = $this->toolBoletoItems($tenantId, $cancelFilters, false);
        $pdo = Database::getInstance()->getConnection();
        $cancelled = 0;
        $skipped = [];

        $pdo->beginTransaction();

        try {
            $update = $pdo->prepare(
                'UPDATE boletos
                 SET status = "cancelled", payment_notes = :notes
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
            );

            foreach ($items as $item) {
                $id = (int) $item['id'];

                if ((float) ($item['amount_paid'] ?? 0) > 0.0) {
                    $skipped[] = ['id' => $id, 'reason' => 'Boleto com valor pago não foi cancelado.'];
                    continue;
                }

                if ($this->isBoletoRemitted($id, $tenantId) || (string) ($item['bank_registration_method'] ?? '') === 'api') {
                    $skipped[] = ['id' => $id, 'reason' => 'Boleto registrado/remetido exige instrução bancária.'];
                    continue;
                }

                $update->execute([
                    'notes' => $reason,
                    'id' => $id,
                    'tenant_id' => $tenantId,
                ]);

                if ($update->rowCount() > 0) {
                    $cancelled++;
                    $this->auditLog('STATUS_CHANGE_BATCH_CANCEL', 'boletos', $id, ['status' => $item['status']], [
                        'status' => 'cancelled',
                        'reason' => $reason,
                        'filters' => $filters,
                    ], $tenantId);
                }
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao cancelar boletos em lote', 'ERROR', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível cancelar boletos em lote.', 500);
            return;
        }

        Logger::write('Cancelamento em lote de boletos concluído', 'INFO', [
            'tenant_id' => $tenantId,
            'cancelled' => $cancelled,
            'skipped' => count($skipped),
            'filters' => $filters,
        ]);

        $this->respond(true, [
            'cancelled' => $cancelled,
            'skipped' => $skipped,
        ], "{$cancelled} boleto(s) cancelado(s). " . (count($skipped) > 0 ? count($skipped) . ' ignorado(s).' : ''));
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('boletos', $json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_BOLETOS, $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_VIEW, $json);
    }

    private function requireManage(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_MANAGE, $json);
    }

    private function requirePayment(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_PAYMENT, $json);
    }

    private function requireRemittance(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_REMITTANCE, $json);
    }

    private function requireReturn(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_RETURN, $json);
    }

    private function requireReconcile(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_RECONCILE, $json);
    }

    private function requireInstructions(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_INSTRUCTIONS, $json);
    }

    private function requireEmail(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_BOLETOS_EMAIL, $json);
    }

    private function listFilters(): array
    {
        $status = (string) ($_GET['status'] ?? '');
        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'exercise_year' => (int) ($_GET['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($_GET['contribution_type_id'] ?? 0),
            'company_id' => (int) ($_GET['company_id'] ?? 0),
            'accountant_id' => (int) ($_GET['accountant_id'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $source
     * @return array<string, mixed>
     */
    private function toolFilters(array $source): array
    {
        $status = (string) ($source['status'] ?? '');
        $order = (string) ($source['print_order'] ?? $source['order'] ?? 'city_accountant_company');

        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'exercise_year' => (int) ($source['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($source['contribution_type_id'] ?? 0),
            'company_id' => (int) ($source['company_id'] ?? 0),
            'accountant_id' => (int) ($source['accountant_id'] ?? 0),
            'print_order' => in_array($order, [
                'city_accountant_company',
                'city_company',
                'accountant_company',
                'company',
            ], true) ? $order : 'city_accountant_company',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    private function toolBoletoItems(int $tenantId, array $filters, bool $forPrint): array
    {
        $sql = 'SELECT boletos.id, boletos.protocol, boletos.status, boletos.amount_paid,
                    boletos.bank_registration_method, boletos.exercise_year,
                    companies.razao_social, companies.cnpj,
                    cities.name AS city_name, cities.uf AS city_uf,
                    accountants.name AS accountant_name,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($forPrint && ($filters['status'] ?? '') !== '' && !in_array((string) $filters['status'], ['open', 'partial'], true)) {
            return [];
        }

        if (($filters['status'] ?? '') !== '') {
            $sql .= ' AND boletos.status = :status';
            $params['status'] = (string) $filters['status'];
        } elseif ($forPrint) {
            $sql .= ' AND boletos.status IN ("open", "partial")';
        } else {
            $sql .= ' AND boletos.status = "open"';
        }

        if ((int) ($filters['exercise_year'] ?? 0) > 0) {
            $sql .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = (int) $filters['exercise_year'];
        }

        if ((int) ($filters['contribution_type_id'] ?? 0) > 0) {
            $sql .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = (int) $filters['contribution_type_id'];
        }

        if ((int) ($filters['company_id'] ?? 0) > 0) {
            $sql .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = (int) $filters['company_id'];
        }

        if ((int) ($filters['accountant_id'] ?? 0) > 0) {
            $sql .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = (int) $filters['accountant_id'];
        }

        $orderBy = match ((string) ($filters['print_order'] ?? 'city_accountant_company')) {
            'city_company' => 'cities.name ASC, companies.razao_social ASC',
            'accountant_company' => 'accountants.name ASC, companies.razao_social ASC',
            'company' => 'companies.razao_social ASC',
            default => 'cities.name ASC, accountants.name ASC, companies.razao_social ASC',
        };

        $sql .= ' ORDER BY ' . $orderBy . ', boletos.id ASC LIMIT 100';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function jsonPayload(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    }

    private function resolveId(array $params): int
    {
        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);
        return $id > 0 ? $id : 0;
    }

    private function fetchBoleto(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.*,
                    companies.razao_social,
                    companies.cnpj,
                    companies.city_id,
                    companies.address,
                    companies.number,
                    companies.district,
                    companies.zip_code,
                    companies.email_1,
                    cities.name AS city_name,
                    cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description
             FROM boletos
             LEFT JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchCnabAccount(int $id, int $tenantId, bool $lock = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = 'SELECT bank_accounts.id, bank_accounts.tenant_id,
                    bank_accounts.number AS account_number,
                    bank_accounts.digit AS account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_accounts.wallet_variation, bank_accounts.next_batch_number,
                    bank_accounts.next_boleto_number, bank_accounts.status,
                    bank_accounts.account_type, bank_accounts.boleto_registration_enabled,
                    bank_accounts.bolepix_enabled, bank_accounts.pix_key, bank_accounts.pix_key_type,
                    bank_accounts.pix_expiration_seconds,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
                    tenants.name AS tenant_name, tenants.cnpj AS tenant_document
                FROM bank_accounts
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = bank_accounts.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = bank_accounts.tenant_id
                INNER JOIN tenants ON tenants.id = bank_accounts.tenant_id
                WHERE bank_accounts.id = :id
                    AND bank_accounts.tenant_id = :tenant_id
                    AND bank_accounts.status = 1
                    AND bank_branches.status = 1
                    AND banks.status = 1
                LIMIT 1';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function canRegisterBoletosWithAccount(array $account): bool
    {
        return ($account['account_type'] ?? '') !== 'unused'
            && (int) ($account['boleto_registration_enabled'] ?? 1) === 1;
    }

    private function fetchRemittance(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM cnab_remittance_files
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRemittanceItems(int $remittanceId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnab_remittance_items.id,
                    cnab_remittance_items.remittance_file_id,
                    cnab_remittance_items.boleto_id,
                    cnab_remittance_items.nosso_numero,
                    cnab_remittance_items.amount,
                    cnab_remittance_items.due_date,
                    cnab_remittance_items.status AS item_status,
                    boletos.protocol,
                    boletos.exercise_year,
                    boletos.created_at AS emitted_at,
                    boletos.status AS boleto_status,
                    boletos.paid_at,
                    boletos.amount_paid,
                    companies.id AS company_id,
                    companies.razao_social,
                    companies.nome_fantasia,
                    companies.cnpj,
                    contribution_types.description AS contribution_type_description
             FROM cnab_remittance_items
             INNER JOIN boletos ON boletos.id = cnab_remittance_items.boleto_id
                AND boletos.tenant_id = cnab_remittance_items.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             WHERE cnab_remittance_items.tenant_id = :tenant_id
                AND cnab_remittance_items.remittance_file_id = :remittance_id
             ORDER BY boletos.exercise_year DESC, companies.razao_social ASC, boletos.id ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'remittance_id' => $remittanceId,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchReturnFile(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM cnab_return_files
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchInstructionFile(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM cnab_instruction_files
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function returnHashExists(int $tenantId, int $bankAccountId, string $hash): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM cnab_return_files
             WHERE tenant_id = :tenant_id
                AND bank_account_id = :bank_account_id
                AND file_hash = :file_hash'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'file_hash' => $hash,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function fetchReturnItemForReconciliation(int $id, int $tenantId, bool $lock = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = 'SELECT cnab_return_items.*,
                    cnab_return_files.bank_account_id,
                    cnab_return_files.filename
                FROM cnab_return_items
                INNER JOIN cnab_return_files ON cnab_return_files.id = cnab_return_items.return_file_id
                    AND cnab_return_files.tenant_id = cnab_return_items.tenant_id
                WHERE cnab_return_items.id = :id
                    AND cnab_return_items.tenant_id = :tenant_id
                LIMIT 1';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchBoletoForReconciliation(int $id, int $tenantId, bool $lock = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = 'SELECT boletos.*, companies.city_id
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                WHERE boletos.id = :id
                    AND boletos.tenant_id = :tenant_id
                LIMIT 1';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function isPendingDivergence(array $item): bool
    {
        return (string) ($item['status'] ?? '') === 'divergent'
            && (string) ($item['resolution_status'] ?? '') === 'pending';
    }

    private function isBoletoRemitted(int $id, int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM cnab_remittance_items
             WHERE boleto_id = :boleto_id AND tenant_id = :tenant_id'
        );
        $statement->execute(['boleto_id' => $id, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function fetchSecondCopyBoleto(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.*,
                    companies.razao_social, companies.nome_fantasia, companies.cnpj,
                    companies.address, companies.number, companies.district, companies.complement,
                    companies.zip_code, companies.city_id,
                    accountants.id AS accountant_id,
                    accountants.name AS accountant_name,
                    cities.name AS city_name, cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description,
                    contribution_types.fine_percent, contribution_types.monthly_interest_percent,
                    contribution_types.instruction_1, contribution_types.instruction_2,
                    contribution_types.instruction_3, contribution_types.instruction_4,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_accounts.wallet_variation, bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
                    tenants.name AS tenant_name, tenants.cnpj AS tenant_document,
                    tenants.address AS tenant_address, tenants.address_number AS tenant_address_number,
                    tenants.address_complement AS tenant_address_complement,
                    tenants.district AS tenant_district, tenants.city AS tenant_city,
                    tenants.state AS tenant_state, tenants.zip_code AS tenant_zip_code,
                    tenants.phone AS tenant_phone, tenants.fax AS tenant_fax,
                    tenants.site AS tenant_site,
                    tenants.codigo_sindical AS tenant_union_code,
                    tenants.email AS tenant_email,
                    tenants.contribution_email AS tenant_contribution_email,
                    COALESCE(tenants.logo_boleto, tenants.logo_report, tenants.logo) AS tenant_logo,
                    CASE
                        WHEN boleto_print_templates.template_key IS NOT NULL THEN tenant_boleto_settings.template_key
                        ELSE "legacy_a4"
                    END AS boleto_template_key,
                    tenant_boleto_settings.primary_color AS boleto_primary_color,
                    tenant_boleto_settings.header_note AS boleto_header_note,
                    tenant_boleto_settings.footer_text AS boleto_footer_text,
                    COALESCE(tenant_boleto_settings.show_logo, 1) AS boleto_show_logo,
                    COALESCE(tenant_boleto_settings.show_union_code, 1) AS boleto_show_union_code,
                    COALESCE(tenant_boleto_settings.show_contribution_email, 1) AS boleto_show_contribution_email,
                    contribution_type_boleto_settings.intro_text AS boleto_intro_text,
                    contribution_type_boleto_settings.late_payment_text AS boleto_late_payment_text,
                    contribution_type_boleto_settings.after_table_text AS boleto_after_table_text,
                    COALESCE(
                        contribution_type_boleto_settings.bank_instruction_table_text,
                        "SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO"
                    ) AS boleto_bank_instruction_table_text,
                    COALESCE(contribution_type_boleto_settings.show_rates_table, 1) AS boleto_show_rates_table
             FROM boletos
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             INNER JOIN tenants ON tenants.id = boletos.tenant_id
             LEFT JOIN tenant_boleto_settings ON tenant_boleto_settings.tenant_id = boletos.tenant_id
             LEFT JOIN boleto_print_templates
                ON boleto_print_templates.template_key = tenant_boleto_settings.template_key
               AND boleto_print_templates.status = 1
             LEFT JOIN contribution_type_boleto_settings
                ON contribution_type_boleto_settings.contribution_type_id = boletos.contribution_type_id
               AND contribution_type_boleto_settings.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                AND bank_accounts.tenant_id = boletos.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = boletos.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = boletos.tenant_id
             WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function secondCopyData(int $id, int $tenantId, string $referenceDate, bool $json = true): ?array
    {
        $boleto = $this->fetchSecondCopyBoleto($id, $tenantId);

        if ($boleto === null) {
            if ($json) {
                $this->respond(false, [], 'Boleto não encontrado.', 404);
            } else {
                $this->printSecondCopyError('Boleto não encontrado.', 404);
            }
            return null;
        }

        if (!in_array((string) $boleto['status'], ['open', 'partial'], true)) {
            if ($json) {
                $this->respond(false, [], 'Segunda via disponível apenas para boletos em aberto ou parciais.', 409);
            } else {
                $this->printSecondCopyError('Segunda via disponível apenas para boletos em aberto ou parciais.', 409);
            }
            return null;
        }

        $charges = (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($referenceDate),
            (float) $boleto['fine_percent'],
            (float) $boleto['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );
        $amountPaid = (float) ($boleto['amount_paid'] ?? 0);

        return [
            'boleto' => $boleto,
            'reference_date' => $referenceDate,
            'charges' => $charges,
            'amount_paid' => round($amountPaid, 2),
            'balance_due' => round(max(0.0, (float) $charges['total_amount'] - $amountPaid), 2),
            'is_updated_copy' => (int) $charges['days_late'] > 0,
            'rates_table' => $this->fetchBoletoRatesTable(
                (int) $boleto['tenant_id'],
                (int) $boleto['contribution_type_id'],
                (int) $boleto['exercise_year']
            ),
        ];
    }

    private function referenceDate(): ?string
    {
        $referenceDate = trim((string) ($_GET['reference_date'] ?? date('Y-m-d')));

        return $this->validDate($referenceDate) ? $referenceDate : null;
    }

    private function fetchContributionType(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM contribution_types
             WHERE id = :id AND tenant_id = :tenant_id AND status = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchChargeRules(int $typeId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT fine_percent, monthly_interest_percent
             FROM contribution_types
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return ['fine_percent' => 0.0, 'monthly_interest_percent' => 0.0];
        }

        return [
            'fine_percent' => (float) ($row['fine_percent'] ?? 0),
            'monthly_interest_percent' => (float) ($row['monthly_interest_percent'] ?? 0),
        ];
    }

    private function activeCompanies(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnpj, razao_social, capital_social, id_contador AS accountant_id
             FROM companies
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND certificate_blocked = 0
                AND capital_social IS NOT NULL
             ORDER BY razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activeAccountants(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, document, email
             FROM accountants
             WHERE tenant_id = :tenant_id
                AND status = 1
             ORDER BY name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function contributionTypeYears(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_type_id, exercise_year
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND status = 1
             GROUP BY contribution_type_id, exercise_year
             ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $years = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $typeId = (string) (int) $row['contribution_type_id'];
            $years[$typeId] ??= [];
            $years[$typeId][] = (int) $row['exercise_year'];
        }

        return $years;
    }

    private function activeContributionTypes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id, contribution_types.description,
                    contribution_types.periodicity, contribution_types.calculation_strategy,
                    contribution_types.is_required_for_certificate, contribution_types.bank_account_id,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_accounts.wallet_variation,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name,
                    banks.code_febraban AS cnab_support_code,
                    CASE WHEN bac.id IS NOT NULL AND bac.status IN ("configured","testing","active") THEN 1 ELSE 0 END AS has_api_credentials
             FROM contribution_types
             INNER JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
                AND bank_accounts.tenant_id = contribution_types.tenant_id
                AND bank_accounts.status = 1
                AND bank_accounts.account_type <> "unused"
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = contribution_types.tenant_id
                AND bank_branches.status = 1
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = contribution_types.tenant_id
                AND banks.status = 1
             LEFT JOIN bank_api_credentials bac ON bac.bank_account_id = bank_accounts.id
             WHERE contribution_types.tenant_id = :tenant_id
                AND contribution_types.status = 1
             ORDER BY contribution_types.description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map(static function (array $row): array {
            $row['cnab_supported'] = BankProviderRegistry::supportsCnab((string) ($row['cnab_support_code'] ?? '')) ? 1 : 0;
            unset($row['cnab_support_code']);

            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function processReturnItems(array $items, int $returnFileId, int $tenantId, int $bankAccountId, PDO $pdo): array
    {
        $summary = [
            'total_items' => 0,
            'total_applied' => 0,
            'total_partial' => 0,
            'total_divergent' => 0,
            'total_ignored' => 0,
            'total_amount' => 0.0,
        ];

        foreach ($items as $item) {
            $summary['total_items']++;
            $summary['total_amount'] += (float) ($item['paid_amount'] ?? 0);
            $result = $this->applyReturnItem($item, $returnFileId, $tenantId, $bankAccountId, $pdo);
            $summary['total_' . $result]++;
        }

        $summary['total_amount'] = round((float) $summary['total_amount'], 2);

        return $summary;
    }

    private function applyReturnItem(array $item, int $returnFileId, int $tenantId, int $bankAccountId, PDO $pdo): string
    {
        $nossoNumero = (string) ($item['nosso_numero'] ?? '');
        $protocol = trim((string) ($item['protocol'] ?? ''));
        $paidAmount = round((float) ($item['paid_amount'] ?? 0), 2);
        $paidAt = trim((string) ($item['paid_at'] ?? ''));
        $boleto = $this->findBoletoForReturn($tenantId, $nossoNumero, $protocol);
        $occurrenceCode = (string) ($item['occurrence_code'] ?? '');
        $status = 'divergent';
        $message = '';
        $instructionResult = null;

        if ($nossoNumero === '') {
            $message = 'Nosso número ausente no retorno.';
        } elseif ($boleto === null) {
            $message = 'Boleto não localizado pelo nosso número/protocolo.';
        } elseif ((int) $boleto['bank_account_id'] !== $bankAccountId) {
            $message = 'Boleto localizado pertence a outra conta bancária.';
        } elseif (($pendingInstruction = $this->fetchPendingInstructionForBoleto((int) $boleto['id'], $tenantId)) !== null) {
            $status = 'ignored';
            $instructionResult = in_array($occurrenceCode, ['09', '10'], true) ? 'confirmed' : 'rejected';
            $message = $instructionResult === 'confirmed'
                ? 'Instrução bancária confirmada pelo retorno.'
                : 'Instrução bancária rejeitada/sem confirmação pelo retorno.';
        } elseif ($paidAmount <= 0 || !$this->validDate($paidAt)) {
            $message = 'Valor pago ou data de pagamento inválidos.';
        } elseif ((string) $boleto['status'] === 'cancelled') {
            $message = 'Boleto cancelado não recebe baixa automática.';
        } elseif ((string) $boleto['status'] === 'paid') {
            $status = 'ignored';
            $message = 'Boleto já estava quitado.';
        } else {
            $status = $this->applyBankPayment($boleto, $paidAmount, $paidAt, $returnFileId, $tenantId, $pdo);
            $message = $status === 'applied' ? 'Baixa bancária aplicada.' : 'Pagamento bancário parcial aplicado.';
        }

        $returnItemId = $this->insertReturnItem($returnFileId, $tenantId, $boleto, $item, $status, $message, $pdo);

        if ($instructionResult !== null && isset($pendingInstruction)) {
            $this->resolvePendingInstructionByReturn($pendingInstruction, $boleto, $returnItemId, $instructionResult, $tenantId, $pdo);
        }

        if ($status === 'applied' || $status === 'partial') {
            $this->auditLog('CNAB_RETURN_PAYMENT_APPLIED', 'boletos', (int) $boleto['id'], [], [
                'return_file_id' => $returnFileId,
                'paid_amount' => $paidAmount,
                'paid_at' => $paidAt,
                'status' => $status,
            ], $tenantId);
            Logger::write('Baixa por retorno CNAB aplicada', 'INFO', [
                'return_file_id' => $returnFileId,
                'boleto_id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
                'status' => $status,
                'paid_amount' => $paidAmount,
            ]);
        } elseif ($status === 'divergent') {
            $this->auditLog('CNAB_RETURN_DIVERGENCE', 'cnab_return_files', $returnFileId, [], [
                'nosso_numero' => $nossoNumero,
                'protocol' => $protocol,
                'message' => $message,
            ], $tenantId);
            Logger::write('Divergência em retorno CNAB', 'WARN', [
                'return_file_id' => $returnFileId,
                'tenant_id' => $tenantId,
                'nosso_numero' => $nossoNumero,
                'message' => $message,
            ]);
        } elseif ($instructionResult === 'confirmed') {
            $this->auditLog('CNAB_INSTRUCTION_CONFIRMED', 'boletos', (int) $boleto['id'], [], [
                'return_file_id' => $returnFileId,
                'return_item_id' => $returnItemId,
                'instruction_item_id' => (int) $pendingInstruction['id'],
                'occurrence_code' => $occurrenceCode,
            ], $tenantId);
            Logger::write('Instrução CNAB confirmada por retorno', 'INFO', [
                'return_file_id' => $returnFileId,
                'return_item_id' => $returnItemId,
                'boleto_id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
            ]);
        } elseif ($instructionResult === 'rejected') {
            $this->auditLog('CNAB_INSTRUCTION_REJECTED', 'cnab_instruction_items', (int) $pendingInstruction['id'], [], [
                'return_file_id' => $returnFileId,
                'return_item_id' => $returnItemId,
                'occurrence_code' => $occurrenceCode,
            ], $tenantId);
            Logger::write('Instrução CNAB rejeitada por retorno', 'WARN', [
                'return_file_id' => $returnFileId,
                'return_item_id' => $returnItemId,
                'instruction_item_id' => (int) $pendingInstruction['id'],
                'tenant_id' => $tenantId,
            ]);
        }

        return $status;
    }

    private function applyBankPayment(array $boleto, float $paidAmount, string $paidAt, int $returnFileId, int $tenantId, PDO $pdo): string
    {
        $typeRules = $this->fetchChargeRules((int) $boleto['contribution_type_id'], $tenantId);
        $charges = (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($paidAt),
            (float) $typeRules['fine_percent'],
            (float) $typeRules['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );
        $existingPaid = (float) ($boleto['amount_paid'] ?? 0);
        $totalPaid = round($existingPaid + $paidAmount, 2);
        $newStatus = $totalPaid >= (float) $charges['total_amount'] ? 'paid' : 'partial';

        $pdo->prepare(
            'UPDATE boletos
             SET amount_paid = :amount_paid, paid_at = :paid_at, payment_source = "bank_return",
                 payment_notes = :payment_notes, status = :status,
                 fine_amount = :fine_amount, interest_amount = :interest_amount,
                 total_due_amount = :total_due_amount, days_late = :days_late,
                 charges_calculated_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'amount_paid' => $totalPaid,
            'paid_at' => $paidAt,
            'payment_notes' => mb_substr('Retorno CNAB #' . $returnFileId, 0, 255),
            'status' => $newStatus,
            'fine_amount' => $charges['fine_amount'],
            'interest_amount' => $charges['interest_amount'],
            'total_due_amount' => $charges['total_amount'],
            'days_late' => $charges['days_late'],
            'id' => (int) $boleto['id'],
            'tenant_id' => $tenantId,
        ]);

        return $newStatus === 'paid' ? 'applied' : 'partial';
    }

    private function candidateWithScore(array $boleto, array $item): array
    {
        $score = 0;
        $reasons = [];
        $protocol = trim((string) ($item['protocol'] ?? ''));
        $nossoNumero = trim((string) ($item['nosso_numero'] ?? ''));
        $boletoNossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
        $paidAmount = round((float) ($item['paid_amount'] ?? 0), 2);
        $expectedAmount = round((float) (($boleto['total_due_amount'] ?? 0) ?: ($boleto['amount_original'] ?? 0)), 2);

        if ($protocol !== '' && $protocol === (string) ($boleto['protocol'] ?? '')) {
            $score += 40;
            $reasons[] = 'protocolo igual';
        }

        if ($nossoNumero !== '' && ($nossoNumero === $boletoNossoNumero || $nossoNumero === str_pad($boletoNossoNumero, 20, '0', STR_PAD_LEFT))) {
            $score += 35;
            $reasons[] = 'nosso número igual';
        }

        if (abs($expectedAmount - $paidAmount) < 0.01) {
            $score += 20;
            $reasons[] = 'valor igual';
        }

        if ((string) ($boleto['due_date'] ?? '') === (string) ($item['paid_at'] ?? '')) {
            $score += 5;
            $reasons[] = 'data próxima';
        }

        $boleto['match_score'] = $score;
        $boleto['match_reasons'] = implode(', ', $reasons) ?: 'candidato da mesma conta';

        return $boleto;
    }

    private function markReturnItemIgnored(array $item, string $reason, int $userId, PDO $pdo): void
    {
        $pdo->prepare(
            'UPDATE cnab_return_items
             SET status = "ignored", resolution_status = "ignored",
                 resolution_action = "ignore", resolution_reason = :reason,
                 resolved_by = :resolved_by, resolved_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'reason' => mb_substr($reason, 0, 255),
            'resolved_by' => $userId > 0 ? $userId : null,
            'id' => (int) $item['id'],
            'tenant_id' => (int) $item['tenant_id'],
        ]);
        $this->moveReturnItemCounter((int) $item['return_file_id'], (int) $item['tenant_id'], 'divergent', 'ignored', $pdo);
    }

    private function markReturnItemApplied(array $item, array $boleto, string $status, string $reason, int $userId, PDO $pdo): void
    {
        $message = $status === 'applied'
            ? 'Baixa aplicada por conciliação CNAB.'
            : 'Pagamento parcial aplicado por conciliação CNAB.';
        $pdo->prepare(
            'UPDATE cnab_return_items
             SET boleto_id = :boleto_id, status = :status, message = :message,
                 resolution_status = "resolved", resolved_boleto_id = :resolved_boleto_id,
                 resolution_action = "apply_payment", resolution_reason = :reason,
                 resolved_by = :resolved_by, resolved_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'boleto_id' => (int) $boleto['id'],
            'status' => $status,
            'message' => $message,
            'resolved_boleto_id' => (int) $boleto['id'],
            'reason' => mb_substr($reason, 0, 255),
            'resolved_by' => $userId > 0 ? $userId : null,
            'id' => (int) $item['id'],
            'tenant_id' => (int) $item['tenant_id'],
        ]);
        $this->moveReturnItemCounter((int) $item['return_file_id'], (int) $item['tenant_id'], 'divergent', $status, $pdo);
    }

    private function moveReturnItemCounter(int $returnFileId, int $tenantId, string $from, string $to, PDO $pdo): void
    {
        $allowed = ['applied', 'partial', 'divergent', 'ignored'];

        if (!in_array($from, $allowed, true) || !in_array($to, $allowed, true) || $from === $to) {
            return;
        }

        $fromColumn = 'total_' . $from;
        $toColumn = 'total_' . $to;
        $pdo->prepare(
            'UPDATE cnab_return_files
             SET ' . $fromColumn . ' = GREATEST(' . $fromColumn . ' - 1, 0),
                 ' . $toColumn . ' = ' . $toColumn . ' + 1
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['id' => $returnFileId, 'tenant_id' => $tenantId]);
    }

    private function fetchPendingInstructionForBoleto(int $boletoId, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnab_instruction_items.*
             FROM cnab_instruction_items
             WHERE boleto_id = :boleto_id
                AND tenant_id = :tenant_id
                AND instruction = "cancel"
                AND status = "sent"
             ORDER BY id DESC
             LIMIT 1'
        );
        $statement->execute(['boleto_id' => $boletoId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function resolvePendingInstructionByReturn(array $instruction, array $boleto, int $returnItemId, string $result, int $tenantId, PDO $pdo): void
    {
        if ($result === 'confirmed') {
            $pdo->prepare(
                'UPDATE cnab_instruction_items
                 SET status = "confirmed", message = :message, confirmed_return_item_id = :return_item_id
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'message' => 'Confirmada por retorno bancário.',
                'return_item_id' => $returnItemId,
                'id' => (int) $instruction['id'],
                'tenant_id' => $tenantId,
            ]);
            $pdo->prepare(
                'UPDATE boletos
                 SET status = "cancelled", payment_source = "bank_instruction",
                     payment_notes = :payment_notes
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'payment_notes' => mb_substr('Cancelamento confirmado por retorno CNAB item #' . $returnItemId, 0, 255),
                'id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
            ]);
            return;
        }

        $pdo->prepare(
            'UPDATE cnab_instruction_items
             SET status = "rejected", message = :message, confirmed_return_item_id = :return_item_id
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'message' => 'Retorno bancário não confirmou a baixa/cancelamento.',
            'return_item_id' => $returnItemId,
            'id' => (int) $instruction['id'],
            'tenant_id' => $tenantId,
        ]);
    }

    private function insertReturnItem(int $returnFileId, int $tenantId, ?array $boleto, array $item, string $status, string $message, PDO $pdo): int
    {
        $resolutionStatus = match ($status) {
            'divergent' => 'pending',
            'ignored' => 'ignored',
            default => 'resolved',
        };
        $pdo->prepare(
            'INSERT INTO cnab_return_items
                (tenant_id, return_file_id, boleto_id, nosso_numero, protocol,
                 paid_amount, paid_at, occurrence_code, occurrence_description, status, message,
                 resolution_status)
             VALUES
                (:tenant_id, :return_file_id, :boleto_id, :nosso_numero, :protocol,
                 :paid_amount, :paid_at, :occurrence_code, :occurrence_description, :status, :message,
                 :resolution_status)'
        )->execute([
            'tenant_id' => $tenantId,
            'return_file_id' => $returnFileId,
            'boleto_id' => $boleto !== null ? (int) $boleto['id'] : null,
            'nosso_numero' => (string) ($item['nosso_numero'] ?? ''),
            'protocol' => trim((string) ($item['protocol'] ?? '')) !== '' ? trim((string) $item['protocol']) : null,
            'paid_amount' => round((float) ($item['paid_amount'] ?? 0), 2),
            'paid_at' => $this->validDate((string) ($item['paid_at'] ?? '')) ? (string) $item['paid_at'] : null,
            'occurrence_code' => (string) ($item['occurrence_code'] ?? ''),
            'occurrence_description' => (string) ($item['occurrence_description'] ?? ''),
            'status' => $status,
            'message' => mb_substr($message, 0, 255),
            'resolution_status' => $resolutionStatus,
        ]);

        return (int) $pdo->lastInsertId();
    }

    private function findBoletoForReturn(int $tenantId, string $nossoNumero, string $protocol = ''): ?array
    {
        if ($nossoNumero !== '') {
            $boleto = $this->findSingleBoletoForReturn($tenantId, '(boletos.nosso_numero = :nosso_numero OR LPAD(boletos.nosso_numero, 20, "0") = :nosso_numero_padded)', [
                'tenant_id' => $tenantId,
                'nosso_numero' => $nossoNumero,
                'nosso_numero_padded' => $nossoNumero,
            ]);

            if ($boleto !== null) {
                return $boleto;
            }
        }

        if ($protocol === '') {
            return null;
        }

        return $this->findSingleBoletoForReturn($tenantId, 'boletos.protocol = :protocol', [
            'tenant_id' => $tenantId,
            'protocol' => $protocol,
        ]);
    }

    private function findSingleBoletoForReturn(int $tenantId, string $where, array $params): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.*, companies.city_id
             FROM boletos
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
                AND ' . $where . '
             LIMIT 2'
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return count($rows) === 1 ? $rows[0] : null;
    }

    private function eligibleRemittanceBoletos(int $tenantId, int $bankAccountId, array $boletoIds = [], bool $lock = false): array
    {
        $params = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
        ];
        $idClause = '';

        if ($boletoIds !== []) {
            $placeholders = [];
            foreach ($boletoIds as $index => $boletoId) {
                $key = 'boleto_id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $boletoId;
            }
            $idClause = ' AND boletos.id IN (' . implode(',', $placeholders) . ')';
        }

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.created_at, boletos.nosso_numero,
                    companies.razao_social, companies.cnpj, companies.address, companies.number,
                    companies.complement, companies.district, companies.zip_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                LEFT JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.status = "open"
                    AND boletos.nosso_numero IS NULL
                    AND cnab_remittance_items.id IS NULL'
                . $idClause .
                ' ORDER BY boletos.due_date ASC, boletos.id ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function eligibleApiCancellationBoletos(int $tenantId, int $bankAccountId, array $boletoIds = []): array
    {
        $params = ['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId];
        $idClause = '';

        if ($boletoIds !== []) {
            $placeholders = [];
            foreach ($boletoIds as $index => $boletoId) {
                $key = 'boleto_id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $boletoId;
            }
            $idClause = ' AND boletos.id IN (' . implode(',', $placeholders) . ')';
        }

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.created_at, boletos.nosso_numero, boletos.status,
                    companies.razao_social, companies.cnpj, companies.address, companies.number,
                    companies.complement, companies.district, companies.zip_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND boletos.bank_registration_method = "api"'
                . $idClause .
                ' ORDER BY boletos.due_date ASC, boletos.id ASC';

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function eligibleInstructionBoletos(int $tenantId, int $bankAccountId, array $boletoIds = [], bool $lock = false): array
    {
        $params = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
        ];
        $idClause = '';

        if ($boletoIds !== []) {
            $placeholders = [];
            foreach ($boletoIds as $index => $boletoId) {
                $key = 'boleto_id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $boletoId;
            }
            $idClause = ' AND boletos.id IN (' . implode(',', $placeholders) . ')';
        }

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.created_at, boletos.nosso_numero, boletos.status,
                    companies.razao_social, companies.cnpj, companies.address, companies.number,
                    companies.complement, companies.district, companies.zip_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                INNER JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                LEFT JOIN cnab_instruction_items ON cnab_instruction_items.boleto_id = boletos.id
                    AND cnab_instruction_items.tenant_id = boletos.tenant_id
                    AND cnab_instruction_items.instruction = "cancel"
                    AND cnab_instruction_items.status = "sent"
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND cnab_instruction_items.id IS NULL'
                . $idClause .
                ' GROUP BY boletos.id
                  ORDER BY boletos.due_date ASC, boletos.id ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function companiesForGeneration(int $tenantId, int $contributionTypeId, array $companyIds, int $accountantId = 0): array
    {
        $params = [];
        $companyClause = '';
        $accountantClause = '';

        if ($companyIds !== []) {
            $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
            $companyClause = " AND companies.id IN ({$placeholders})";
            array_push($params, ...$companyIds);
        }

        if ($accountantId > 0) {
            $accountantClause = ' AND companies.id_contador = ?';
            $params[] = $accountantId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.id, companies.razao_social, companies.cnpj,
                    companies.capital_social, companies.company_size_id, companies.city_id,
                    companies.address, companies.number, companies.zip_code, companies.district,
                    companies.email_1,
                    cities.name AS city_name, cities.uf AS city_uf
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             INNER JOIN company_contribution_types ON company_contribution_types.company_id = companies.id
                AND company_contribution_types.tenant_id = companies.tenant_id
                AND company_contribution_types.contribution_type_id = ?
                AND company_contribution_types.status = 1
             WHERE companies.tenant_id = ?
                AND companies.status = 1
                AND companies.certificate_blocked = 0
                {$companyClause}
                {$accountantClause}
             ORDER BY companies.id ASC"
        );

        $statement->execute([$contributionTypeId, $tenantId, ...$params]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function companiesForGenerationDiagnostics(int $tenantId, int $contributionTypeId, int $accountantId = 0): array
    {
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
        ];
        $accountantClause = '';

        if ($accountantId > 0) {
            $accountantClause = ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = $accountantId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.id, companies.razao_social, companies.cnpj,
                    companies.capital_social, companies.company_size_id,
                    companies.id_contador, companies.city_id,
                    accountants.name AS accountant_name,
                    cities.name AS city_name, cities.uf AS city_uf,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name
             FROM companies
             INNER JOIN company_contribution_types ON company_contribution_types.company_id = companies.id
                AND company_contribution_types.tenant_id = companies.tenant_id
                AND company_contribution_types.contribution_type_id = :contribution_type_id
                AND company_contribution_types.status = 1
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             WHERE companies.tenant_id = :tenant_id
                AND companies.status = 1
                AND companies.certificate_blocked = 0
                {$accountantClause}
             ORDER BY accountants.name ASC, companies.razao_social ASC, companies.id ASC"
        );
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int, int> $companyIds
     * @return array<int, array{count:int,protocols:string,statuses:string}>
     */
    private function existingBoletosByCompany(int $tenantId, int $typeId, int $exerciseYear, array $companyIds): array
    {
        $companyIds = array_values(array_unique(array_filter($companyIds, static fn (int $id): bool => $id > 0)));

        if ($companyIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ];

        foreach ($companyIds as $index => $companyId) {
            $key = 'company_id_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $companyId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT company_id,
                    COUNT(*) AS boleto_count,
                    GROUP_CONCAT(protocol ORDER BY id ASC SEPARATOR ", ") AS protocols,
                    GROUP_CONCAT(DISTINCT status ORDER BY status ASC SEPARATOR ", ") AS statuses
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND company_id IN (' . implode(',', $placeholders) . ')
             GROUP BY company_id'
        );
        $statement->execute($params);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[(int) $row['company_id']] = [
                'count' => (int) $row['boleto_count'],
                'protocols' => (string) ($row['protocols'] ?? ''),
                'statuses' => (string) ($row['statuses'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $company
     */
    private function generationDiagnosticNoRateReason(array $type, array $company): string
    {
        if (($type['calculation_strategy'] ?? '') === 'fixed_by_size') {
            if ((int) ($company['company_size_id'] ?? 0) <= 0) {
                return 'Contribuinte sem porte cadastrado.';
            }

            return 'Sem linha CCT ativa para o porte deste contribuinte no exercício.';
        }

        if ($company['capital_social'] === null || (float) $company['capital_social'] <= 0.0) {
            return 'Contribuinte sem capital social válido para cálculo progressivo.';
        }

        return 'Sem faixa CCT ativa para o capital social deste contribuinte no exercício.';
    }

    private function hasActiveRateForTypeYear(int $tenantId, int $typeId, int $exerciseYear): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND status = 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function hasExistingBoleto(int $tenantId, int $companyId, int $typeId, int $year, int $rateId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND company_id = :company_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND contribution_rate_id = :contribution_rate_id'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
            'contribution_rate_id' => $rateId,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function newProtocol(int $tenantId, int $exerciseYear): string
    {
        return sprintf('BOL-%d-%d-%s', $tenantId, $exerciseYear, strtoupper(bin2hex(random_bytes(4))));
    }

    private function newNossoNumero(int $sequence): string
    {
        return str_pad((string) $sequence, 10, '0', STR_PAD_LEFT);
    }

    private function writeRemittanceFile(string $absolutePath, string $content): void
    {
        $directory = dirname($absolutePath);

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new InvalidArgumentException('Não foi possível criar o diretório de remessas.');
        }

        if (!is_writable($directory)) {
            @chmod($directory, 0775);
        }

        if (file_put_contents($absolutePath, $content, LOCK_EX) === false) {
            throw new InvalidArgumentException('Não foi possível gravar o arquivo de remessa.');
        }
    }

    private function deleteWrittenFile(?string $path): void
    {
        if ($path !== null && is_file($path)) {
            @unlink($path);
        }
    }

    private function validYear(int $year): bool
    {
        return $year >= 2000 && $year <= 2100;
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }

    private function normalizeIntList(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : explode(',', $value);
        }

        if (!is_array($value)) {
            return [];
        }

        $ids = array_map(static fn (mixed $item): int => (int) $item, $value);
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }

    private function effectiveDueDate(CalendarService $calendar, string $date, ?int $cityId, int $tenantId): string
    {
        return $calendar->getEffectiveDueDate(new DateTimeImmutable($date), $cityId, $tenantId)->format('Y-m-d');
    }

    private function renderSecondCopyHtml(array $data, array $user): void
    {
        header('Content-Type: text/html; charset=utf-8');
        require $this->secondCopyTemplatePath($data);
    }

    private function renderSecondCopyTemplate(array $data, array $user): string
    {
        ob_start();
        require $this->secondCopyTemplatePath($data);

        return (string) ob_get_clean();
    }

    private function secondCopyTemplatePath(array $data): string
    {
        $templateKey = preg_replace('/[^a-z0-9_\-]/i', '', (string) ($data['boleto']['boleto_template_key'] ?? 'legacy_a4'));
        $templateKey = $templateKey !== '' ? $templateKey : 'legacy_a4';
        $path = dirname(__DIR__, 2) . '/views/boletos/templates/' . $templateKey . '.php';

        if (!is_file($path)) {
            Logger::write('Template de boleto não encontrado; usando fallback legacy_a4', 'WARN', [
                'template_key' => $templateKey,
                'boleto_id' => (int) ($data['boleto']['id'] ?? 0),
            ]);

            return dirname(__DIR__, 2) . '/views/boletos/templates/legacy_a4.php';
        }

        return $path;
    }

    private function extractSecondCopyStyle(string $html): string
    {
        if (preg_match('/<style>(.*?)<\/style>/is', $html, $matches) === 1) {
            return (string) $matches[1];
        }

        return 'body{margin:0;background:#e5e7eb;color:#000;font-family:Arial,Helvetica,sans-serif}.toolbar{background:#fff;border-bottom:1px solid #d1d5db;display:flex;gap:8px;justify-content:flex-end;padding:12px 16px}.btn{background:#fff;border:1px solid #cbd5e1;border-radius:6px;cursor:pointer;font-size:14px;padding:8px 12px}.btn-primary{background:#F97316;border-color:#F97316;color:#fff}.sheet{background:#fff;margin:18px auto;padding:22px 36px 18px;width:794px}@page{size:A4;margin:0}@media print{body{background:#fff}.toolbar{display:none}.sheet{margin:0;width:100%}}';
    }

    private function extractSecondCopySheet(string $html): string
    {
        if (preg_match('/<main class="sheet">.*?<\/main>/is', $html, $matches) === 1) {
            return (string) $matches[0];
        }

        return '';
    }

    private function printSecondCopyError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Erro</title><body style="font-family:Arial,sans-serif;padding:24px"><h1>Não foi possível gerar a segunda via</h1><p>'
            . $this->e($message)
            . '</p></body>';
    }

    private function printBatchError(string $message, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Impressão em lote</title><body style="font-family:Arial,sans-serif;padding:24px">'
            . '<h1>Impressão em lote</h1><p>'
            . $this->e($message)
            . '</p><button type="button" onclick="history.back()" style="background:#F97316;border:0;border-radius:6px;color:#fff;cursor:pointer;padding:9px 12px">Voltar</button></body>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function moneyPt(float $value): string
    {
        return 'R$ ' . number_format($value, 2, ',', '.');
    }

    private function datePt(string $date): string
    {
        return $date !== '' ? implode('/', array_reverse(explode('-', $date))) : '-';
    }

    private function validHexColor(string $color): ?string
    {
        $color = trim($color);

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : null;
    }

    /**
     * @param array<string, mixed> $boleto
     * @param array<string, mixed> $data
     */
    private function interpolateBoletoText(string $text, array $boleto, array $data): string
    {
        $replacements = [
            '{contribution_type}' => (string) ($boleto['contribution_type_description'] ?? ''),
            '{exercise_year}' => (string) ($boleto['exercise_year'] ?? ''),
            '{due_date}' => $this->datePt((string) ($boleto['due_date'] ?? '')),
            '{reference_date}' => $this->datePt((string) ($data['reference_date'] ?? '')),
            '{company_name}' => (string) ($boleto['razao_social'] ?? ''),
            '{company_document}' => (string) ($boleto['cnpj'] ?? ''),
            '{tenant_name}' => (string) ($boleto['tenant_name'] ?? ''),
            '{tenant_document}' => (string) ($boleto['tenant_document'] ?? ''),
            '{amount_original}' => $this->moneyPt((float) ($boleto['amount_original'] ?? 0)),
            '{balance_due}' => $this->moneyPt((float) ($data['balance_due'] ?? 0)),
        ];

        return strtr($text, $replacements);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchBoletoRatesTable(int $tenantId, int $contributionTypeId, int $exerciseYear): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_rates.row_description,
                    contribution_rates.range_start,
                    contribution_rates.range_end,
                    contribution_rates.min_amount,
                    contribution_rates.max_amount,
                    contribution_rates.add_amount,
                    contribution_rates.standard_due_date,
                    contribution_rates.version,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name
             FROM contribution_rates
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :contribution_type_id
                AND contribution_rates.exercise_year = :exercise_year
                AND contribution_rates.status = 1
                AND contribution_rates.version = (
                    SELECT MAX(version)
                    FROM contribution_rates latest
                    WHERE latest.tenant_id = contribution_rates.tenant_id
                        AND latest.contribution_type_id = contribution_rates.contribution_type_id
                        AND latest.exercise_year = contribution_rates.exercise_year
                        AND latest.status = 1
                )
             ORDER BY COALESCE(company_sizes.acronym, company_sizes.name, contribution_rates.row_description, \'\') ASC,
                      contribution_rates.range_start ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function tenantAddressLine(array $boleto): string
    {
        $street = trim(implode(', ', array_filter([
            (string) ($boleto['tenant_address'] ?? ''),
            (string) ($boleto['tenant_address_number'] ?? ''),
        ])));
        $complement = trim((string) ($boleto['tenant_address_complement'] ?? ''));
        $zip = trim((string) ($boleto['tenant_zip_code'] ?? ''));
        $city = trim(implode(' - ', array_filter([
            (string) ($boleto['tenant_city'] ?? ''),
            (string) ($boleto['tenant_state'] ?? ''),
        ])));

        return trim(implode('  ', array_filter([
            $street . ($complement !== '' ? ' - ' . $complement : ''),
            $zip !== '' ? 'Cep ' . $zip : '',
            $city,
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function companyAddressLine(array $boleto): string
    {
        return trim(implode(', ', array_filter([
            (string) ($boleto['address'] ?? ''),
            (string) ($boleto['number'] ?? ''),
            (string) ($boleto['complement'] ?? ''),
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function companyCityLine(array $boleto): string
    {
        return trim(implode('    ', array_filter([
            (string) ($boleto['zip_code'] ?? ''),
            (string) ($boleto['district'] ?? ''),
            (string) ($boleto['city_name'] ?? ''),
            (string) ($boleto['city_uf'] ?? ''),
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function beneficiaryCode(array $boleto): string
    {
        $branch = trim((string) ($boleto['branch_code'] ?? ''));
        $agreement = trim((string) ($boleto['agreement_code'] ?? ''));

        return trim($branch . ($agreement !== '' ? '/' . $agreement : ''));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function documentNumber(array $boleto): string
    {
        $protocol = trim((string) ($boleto['protocol'] ?? ''));

        return $protocol !== '' ? $protocol : (string) ($boleto['id'] ?? '');
    }

    private function barcodeHtml(string $codigoBarras): string
    {
        $digits = preg_replace('/\D+/', '', $codigoBarras) ?? '';

        if ($digits === '' || strlen($digits) % 2 !== 0) {
            return '';
        }

        $patterns = [
            '0' => 'nnwwn',
            '1' => 'wnnnw',
            '2' => 'nwnnw',
            '3' => 'wwnnn',
            '4' => 'nnwnw',
            '5' => 'wnwnn',
            '6' => 'nwwnn',
            '7' => 'nnnww',
            '8' => 'wnnwn',
            '9' => 'nwnwn',
        ];
        $html = '<span class="barcode-bar n"></span><span class="barcode-space n"></span><span class="barcode-bar n"></span><span class="barcode-space n"></span>';

        for ($index = 0, $length = strlen($digits); $index < $length; $index += 2) {
            $bars = $patterns[$digits[$index]];
            $spaces = $patterns[$digits[$index + 1]];

            for ($slot = 0; $slot < 5; $slot++) {
                $html .= '<span class="barcode-bar ' . $bars[$slot] . '"></span>';
                $html .= '<span class="barcode-space ' . $spaces[$slot] . '"></span>';
            }
        }

        return $html . '<span class="barcode-bar w"></span><span class="barcode-space n"></span><span class="barcode-bar n"></span>';
    }

    private function privacySafeText(mixed $value, int $maxLength): string
    {
        $text = mb_substr(trim((string) $value), 0, $maxLength);

        return $text !== '' ? DataMasker::maskText($text) : '';
    }

    private function bankCodeLabel(string $code): string
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        if ($code === '') {
            return '';
        }

        $digit = BankProviderRegistry::boletoCheckDigit($code);

        return $digit !== '' ? $code . '-' . $digit : $code;
    }

    private function bankLine(array $boleto): string
    {
        $accountDigit = trim((string) ($boleto['bank_account_digit'] ?? ''));
        $branchDigit = trim((string) ($boleto['branch_digit'] ?? ''));

        return sprintf(
            '%s %s / Ag. %s%s / Conta %s%s',
            (string) ($boleto['bank_code_febraban'] ?? ''),
            (string) ($boleto['bank_name'] ?? ''),
            (string) ($boleto['branch_code'] ?? ''),
            $branchDigit !== '' ? '-' . $branchDigit : '',
            (string) ($boleto['bank_account_number'] ?? ''),
            $accountDigit !== '' ? '-' . $accountDigit : ''
        );
    }

    /**
     * @param array<int, array<string, mixed>> $companies
     */
    private function singleCityId(array $companies): ?int
    {
        $cityIds = [];

        foreach ($companies as $company) {
            $cityId = (int) ($company['city_id'] ?? 0);

            if ($cityId > 0) {
                $cityIds[$cityId] = true;
            }
        }

        return count($cityIds) === 1 ? (int) array_key_first($cityIds) : null;
    }

    private function decimalValue(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.00;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }

        return round((float) $value, 2);
    }

    // -------------------------------------------------------------------------
    // API Retry Queue (Fase 15J)
    // -------------------------------------------------------------------------

    private function enqueueApiRetry(int $tenantId, int $boletoId, int $bankAccountId, string $operation): void
    {
        // 5 min para a primeira tentativa de retry
        $nextAttempt = date('Y-m-d H:i:s', time() + 300);
        try {
            Database::getInstance()->getConnection()->prepare(
                'INSERT INTO api_retry_queue (tenant_id, boleto_id, bank_account_id, operation, next_attempt_at)
                 VALUES (:tenant_id, :boleto_id, :bank_account_id, :operation, :next_attempt_at)'
            )->execute([
                'tenant_id'       => $tenantId,
                'boleto_id'       => $boletoId,
                'bank_account_id' => $bankAccountId,
                'operation'       => $operation,
                'next_attempt_at' => $nextAttempt,
            ]);
        } catch (Throwable $e) {
            Logger::write('Falha ao enfileirar retry de API', 'ERROR', ['boleto_id' => $boletoId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * POST /api/boletos/retry-queue/process
     * Processa itens pendentes na fila de retentativa para o tenant.
     * Pode ser chamado manualmente ou via cron.
     */
    #[OA\Post(
        path: '/api/boletos/retry-queue/process',
        operationId: 'boletosRetryQueueProcess',
        summary: 'Processar fila de retentativa de registro API',
        description: 'Tenta registrar novamente boletos que falharam no registro API inicial. Processa até 50 itens pendentes com vencimento de próxima tentativa já atingido.',
        tags: ['Boletos'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Fila processada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function processApiRetryQueue(): void
    {
        $user = $this->requireRemittance(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo      = Database::getInstance()->getConnection();

        // Delays em segundos: tentativa 1 = 5min, 2 = 15min, 3 = 60min
        $retryDelays = [300, 900, 3600];

        $stmt = $pdo->prepare(
            'SELECT * FROM api_retry_queue
             WHERE tenant_id = :tenant_id
               AND status = "pending"
               AND next_attempt_at <= NOW()
             ORDER BY next_attempt_at ASC
             LIMIT 50'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $processed = 0;
        $retried   = 0;
        $exhausted = 0;

        foreach ($items as $item) {
            $queueId      = (int) $item['id'];
            $boletoId     = (int) $item['boleto_id'];
            $bankAccountId = (int) $item['bank_account_id'];
            $attemptCount = (int) $item['attempt_count'] + 1;
            $maxAttempts  = (int) $item['max_attempts'];

            // Lock the item
            $pdo->prepare('UPDATE api_retry_queue SET status = "processing" WHERE id = :id AND status = "pending"')
                ->execute(['id' => $queueId]);

            try {
                $boleto  = $this->fetchBoleto($boletoId, $tenantId);
                $account = $this->fetchCnabAccount($bankAccountId, $tenantId);

                if ($boleto === null || $account === null) {
                    $pdo->prepare('UPDATE api_retry_queue SET status = "completed", updated_at = NOW() WHERE id = :id')
                        ->execute(['id' => $queueId]);
                    $processed++;
                    continue;
                }

                if (!in_array($boleto['status'], ['open', 'partial'], true)) {
                    $pdo->prepare('UPDATE api_retry_queue SET status = "completed", updated_at = NOW() WHERE id = :id')
                        ->execute(['id' => $queueId]);
                    $processed++;
                    continue;
                }

                $provider     = ProviderFactory::for($account);
                $chargeRules  = $this->fetchChargeRules((int) $boleto['contribution_type_id'], $tenantId);
                $nossoNumero  = $this->newNossoNumero((int) $account['next_boleto_number']);
                $boleto['nosso_numero'] = $nossoNumero;

                $result = $provider->registerBoleto($account, $boleto + $chargeRules);

                $pdo->prepare(
                    'UPDATE boletos
                     SET nosso_numero = :nosso_numero, bank_registration_method = "api",
                         linha_digitavel = :linha_digitavel, codigo_barras = :codigo_barras,
                         pix_txid = :pix_txid, pix_qr_code = :pix_qr_code,
                         pix_copy_paste = :pix_copy_paste, pix_location_id = :pix_location_id,
                         pix_status = :pix_status
                     WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
                )->execute([
                    'nosso_numero'    => $result['nosso_numero'] ?: $nossoNumero,
                    'linha_digitavel' => $result['linha_digitavel'] ?? '',
                    'codigo_barras'   => $result['codigo_barras'] ?? '',
                    'pix_txid'        => $result['pix_txid'] ?? null,
                    'pix_qr_code'     => $result['pix_qr_code'] ?? null,
                    'pix_copy_paste'  => $result['pix_copy_paste'] ?? null,
                    'pix_location_id' => $result['pix_location_id'] ?? null,
                    'pix_status'      => $result['pix_status'] ?? 'none',
                    'id'              => $boletoId,
                    'tenant_id'       => $tenantId,
                ]);

                $pdo->prepare('UPDATE bank_accounts SET next_boleto_number = next_boleto_number + 1 WHERE id = :id AND tenant_id = :tenant_id')
                    ->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);

                $pdo->prepare('UPDATE api_retry_queue SET status = "completed", attempt_count = :count, updated_at = NOW() WHERE id = :id')
                    ->execute(['id' => $queueId, 'count' => $attemptCount]);

                $processed++;
            } catch (BankingApiException $apiEx) {
                if ($apiEx->isRetryable() && $attemptCount < $maxAttempts) {
                    $delay = $retryDelays[$attemptCount] ?? 3600;
                    $next  = date('Y-m-d H:i:s', time() + $delay);
                    $pdo->prepare(
                        'UPDATE api_retry_queue SET status = "pending", attempt_count = :count, next_attempt_at = :next, last_error = :error, updated_at = NOW() WHERE id = :id'
                    )->execute(['id' => $queueId, 'count' => $attemptCount, 'next' => $next, 'error' => substr($apiEx->getTechnicalMessage(), 0, 65535)]);
                    $retried++;
                } else {
                    $pdo->prepare(
                        'UPDATE api_retry_queue SET status = "exhausted", attempt_count = :count, last_error = :error, updated_at = NOW() WHERE id = :id'
                    )->execute(['id' => $queueId, 'count' => $attemptCount, 'error' => substr($apiEx->getTechnicalMessage(), 0, 65535)]);
                    $exhausted++;
                }
            } catch (Throwable $e) {
                $pdo->prepare(
                    'UPDATE api_retry_queue SET status = "pending", attempt_count = :count, last_error = :error, updated_at = NOW() WHERE id = :id'
                )->execute(['id' => $queueId, 'count' => $attemptCount, 'error' => substr($e->getMessage(), 0, 65535)]);
                $retried++;
            }
        }

        $this->respond(true, compact('processed', 'retried', 'exhausted'), "Fila processada: {$processed} concluídos, {$retried} reagendados, {$exhausted} esgotados.");
    }

    /**
     * GET /api/boletos/retry-queue/pending
     * Lista itens pendentes na fila de retentativa do tenant.
     */
    #[OA\Get(
        path: '/api/boletos/retry-queue/pending',
        operationId: 'boletosRetryQueuePending',
        summary: 'Listar itens pendentes na fila de retentativa de API',
        tags: ['Boletos'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Itens pendentes na fila.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function retryQueuePending(): void
    {
        $user = $this->requireRemittance(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT arq.id, arq.boleto_id, arq.operation, arq.attempt_count, arq.max_attempts,
                    arq.next_attempt_at, arq.last_error, arq.status, arq.created_at,
                    b.protocol, b.amount_original
             FROM api_retry_queue arq
             LEFT JOIN boletos b ON b.id = arq.boleto_id AND b.tenant_id = arq.tenant_id
             WHERE arq.tenant_id = :tenant_id
               AND arq.status IN ("pending", "processing", "exhausted")
             ORDER BY arq.created_at DESC
             LIMIT 100'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        $this->respond(true, $stmt->fetchAll(PDO::FETCH_ASSOC), 'Fila carregada.');
    }

    /**
     * POST /api/boletos/sync-bank-status
     * Consulta o banco e atualiza o status local do boleto com base na resposta.
     * Body: {"boleto_id": N}
     */
    #[OA\Post(
        path: '/api/boletos/sync-bank-status',
        operationId: 'boletosSyncBankStatus',
        summary: 'Sincronizar status de boleto via API bancária',
        description: 'Consulta a situação do boleto na API do banco e atualiza o status local se pago.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['boleto_id'],
                properties: [
                    new OA\Property(property: 'boleto_id', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status sincronizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Boleto não registrado via API.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Erro na API bancária.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function syncBankStatus(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $body     = json_decode((string) file_get_contents('php://input'), true);
        $boletoId = (int) ($body['boleto_id'] ?? 0);

        if ($boletoId <= 0) {
            $this->respond(false, [], 'boleto_id inválido.', 422);
            return;
        }

        $boleto = $this->fetchBoleto($boletoId, $tenantId);

        if ($boleto === null) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if ((string) ($boleto['bank_registration_method'] ?? '') !== 'api') {
            $this->respond(false, [], 'Boleto não registrado via API.', 422);
            return;
        }

        $nossoNumero = (string) ($boleto['nosso_numero'] ?? '');
        if ($nossoNumero === '') {
            $this->respond(false, [], 'Boleto sem nosso_numero — registro API pode ter falhado.', 422);
            return;
        }

        $account = $this->fetchCnabAccount((int) $boleto['bank_account_id'], $tenantId);

        if ($account === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        try {
            $provider   = ProviderFactory::for($account);
            $bankStatus = $provider->queryBoletoStatus($account, $nossoNumero);
            $normalized = $provider->parseBoletoStatus($bankStatus);

            if ($normalized === 'unknown') {
                $this->respond(true, ['bank_status' => $bankStatus, 'local_status' => $boleto['status'], 'changed' => false], 'Status desconhecido — sem alteração.');
                return;
            }

            $currentStatus = (string) ($boleto['status'] ?? '');
            $changed = false;

            if ($normalized === 'paid' && in_array($currentStatus, ['open', 'partial'], true)) {
                Database::getInstance()->getConnection()->prepare(
                    'UPDATE boletos SET status = "paid", amount_paid = amount_original, paid_at = CURDATE(), payment_source = "bank_api"
                     WHERE id = :id AND tenant_id = :tenant_id AND status IN ("open","partial")'
                )->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
                $changed = true;
            } elseif ($normalized === 'cancelled' && $currentStatus === 'open') {
                Database::getInstance()->getConnection()->prepare(
                    'UPDATE boletos SET status = "cancelled"
                     WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
                )->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
                $changed = true;
            }

            $this->respond(true, [
                'bank_status'   => $bankStatus,
                'local_status'  => $normalized,
                'changed'       => $changed,
            ], $changed ? 'Status atualizado com base na consulta ao banco.' : 'Status já estava atualizado.');
        } catch (BankingApiException $e) {
            Logger::write('syncBankStatus: erro bancário', 'WARN', [
                'boleto_id' => $boletoId,
                'provider' => $e->getProvider(),
                'operation' => $e->getOperation(),
                'category' => $e->getCategory(),
                'bank_code' => $e->getBankCode(),
                'http_status' => $e->getHttpStatus(),
            ]);
            $this->respond(false, ['bank_error' => $e->toUserPayload()], $e->getMessage(), 502);
        } catch (Throwable $e) {
            Logger::write('syncBankStatus: erro inesperado', 'ERROR', ['boleto_id' => $boletoId, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro interno ao consultar banco.', 500);
        }
    }

    #[OA\Patch(
        path: '/api/boletos/due-date',
        operationId: 'boletosUpdateDueDate',
        summary: 'Alterar vencimento de boleto via API bancária',
        description: 'Apenas para boletos registrados via API (`bank_registration_method = api`) e em aberto. Envia a instrução ao banco e atualiza o banco de dados.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['new_due_date'],
                properties: [
                    new OA\Property(property: 'new_due_date', type: 'string', format: 'date', example: '2024-05-15',
                        description: 'Nova data de vencimento — deve ser hoje ou futura.'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Vencimento alterado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [new OA\Property(property: 'new_due_date', type: 'string', format: 'date')],
                            type: 'object'),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto ou conta bancária não encontrados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Boleto não está em aberto.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Boleto não registrado via API ou data inválida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Erro retornado pela API bancária.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function updateDueDate(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }

        $id       = $this->resolveId([]);
        $tenantId = $this->tenantId($user);
        $boleto   = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if ((string) ($boleto['bank_registration_method'] ?? '') !== 'api') {
            $this->respond(false, [], 'Somente boletos registrados via API suportam alteração de vencimento online.', 422);
            return;
        }

        if ((string) ($boleto['status'] ?? '') !== 'open') {
            $this->respond(false, [], 'Somente boletos em aberto podem ter o vencimento alterado.', 409);
            return;
        }

        $nossoNumero = (string) ($boleto['nosso_numero'] ?? '');
        if ($nossoNumero === '') {
            $this->respond(false, [], 'Boleto sem nosso_numero — registro API pode ter falhado.', 422);
            return;
        }

        $payload    = $this->jsonPayload();
        $newDueDate = trim((string) ($payload['new_due_date'] ?? ''));
        if (!$this->validDate($newDueDate) || $newDueDate < date('Y-m-d')) {
            $this->respond(false, [], 'Nova data de vencimento inválida ou no passado.', 422);
            return;
        }

        $account = $this->fetchCnabAccount((int) $boleto['bank_account_id'], $tenantId);
        if ($account === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        try {
            $provider = ProviderFactory::for($account);
            $provider->alterarVencimento($account, $nossoNumero, $newDueDate);

            Database::getInstance()->getConnection()->prepare(
                'UPDATE boletos SET due_date = :due_date
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
            )->execute(['due_date' => $newDueDate, 'id' => $id, 'tenant_id' => $tenantId]);

            $this->auditLog('API_UPDATE_DUE_DATE', 'boletos', $id,
                ['due_date' => $boleto['due_date']],
                ['due_date' => $newDueDate, 'nosso_numero' => $nossoNumero],
                $tenantId
            );

            $this->respond(true, ['new_due_date' => $newDueDate], 'Vencimento atualizado com sucesso via API bancária.');
        } catch (BankingApiException $e) {
            Logger::write('updateDueDate: erro bancário', 'WARN', [
                'boleto_id' => $id,
                'provider' => $e->getProvider(),
                'operation' => $e->getOperation(),
                'category' => $e->getCategory(),
                'bank_code' => $e->getBankCode(),
                'http_status' => $e->getHttpStatus(),
            ]);
            $this->respond(false, ['bank_error' => $e->toUserPayload()], $e->getMessage(), 502);
        } catch (Throwable $e) {
            Logger::write('updateDueDate: erro inesperado', 'ERROR', ['boleto_id' => $id, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro interno ao alterar vencimento.', 500);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     * @return array{sent:int,failed:int,skipped:int,emails_sent:int,last_error:?string}
     */
    private function sendConsolidatedBoletoEmailBatch(
        int $tenantId,
        int $userId,
        array $boletos,
        array $emailSettings,
        array $smtp,
        string $subject,
        string $message,
        string $sindicato,
        string $baseUrl,
        \PDOStatement $insert
    ): array {
        $groups = [];
        $skipped = 0;

        foreach ($boletos as $boleto) {
            $recipients = $this->resolveBoletoEmailRecipients($boleto, $emailSettings);
            if ($recipients === []) {
                $skipped++;
                continue;
            }

            foreach ($recipients as $recipient) {
                $toEmail = (string) $recipient['email'];
                $sourceGroup = (string) ($recipient['source_group'] ?? 'company');
                $key = $sourceGroup === 'accountant'
                    ? 'accountant|' . mb_strtolower($toEmail)
                    : 'single|' . (int) $boleto['id'] . '|' . mb_strtolower($toEmail);

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'email' => $toEmail,
                        'source_group' => $sourceGroup,
                        'name' => $sourceGroup === 'accountant'
                            ? (string) (($boleto['accountant_name'] ?? '') ?: 'Escritório')
                            : (string) ($boleto['razao_social'] ?? $toEmail),
                        'boletos' => [],
                    ];
                }
                $groups[$key]['boletos'][] = $boleto;
            }
        }

        $sent = 0;
        $failed = 0;
        $emailsSent = 0;
        $lastError = null;

        foreach ($groups as $group) {
            $items = [];
            foreach ($group['boletos'] as $boleto) {
                $id = (int) $boleto['id'];
                $token = $this->generatePublicToken($tenantId, $id);
                $url = $baseUrl . '/boleto/?token=' . $token;
                $vars = $this->buildEmailVars($boleto, (string) ($boleto['razao_social'] ?? ''), $url, $sindicato);
                $items[] = ['boleto' => $boleto, 'vars' => $vars, 'url' => $url];
            }

            if ($items === []) {
                continue;
            }

            $first = $items[0];
            $toName = (string) $group['name'];
            $subjectVars = $first['vars'];
            $subjectVars['contribuinte'] = $toName;
            $subjectRendered = $this->renderEmailVars($subject, $subjectVars);
            $introText = $message !== '' ? $message : (string) ($emailSettings['intro_text'] ?? '');
            $introText = $this->renderEmailVars($introText, $subjectVars);
            $buttonLabel = $this->renderEmailVars((string) ($emailSettings['button_label'] ?? 'Visualizar / Imprimir Boleto'), $subjectVars);
            $signatureText = $this->renderEmailVars((string) ($emailSettings['signature_text'] ?? ''), $subjectVars);

            $html = $group['source_group'] === 'accountant'
                ? $this->buildConsolidatedBoletoEmailHtml($toName, $introText, $buttonLabel, $signatureText, $items)
                : $this->buildEmailHtml($first['vars'], $introText, $buttonLabel, $signatureText);

            $status = 'sent';
            $errorMessage = null;
            $messageId = null;

            try {
                $messageId = (new SmtpMailerService($smtp))->send((string) $group['email'], $toName, $subjectRendered, $html);
                $emailsSent++;
                $sent += count($items);
            } catch (Throwable $e) {
                $status = 'failed';
                $technicalError = $e->getMessage();
                $errorMessage = SmtpMailerService::friendlyError($e);
                $lastError = $errorMessage;
                $failed += count($items);
                Logger::write('Falha ao enviar boleto por e-mail (lote consolidado)', 'ERROR', [
                    'tenant_id' => $tenantId,
                    'boleto_ids' => array_map(static fn (array $item): int => (int) $item['boleto']['id'], $items),
                    'error' => $technicalError,
                    'friendly_error' => $errorMessage,
                ]);
            }

            foreach ($items as $item) {
                $boleto = $item['boleto'];
                $insert->execute([
                    'tenant_id' => $tenantId,
                    'boleto_id' => (int) $boleto['id'],
                    'user_id' => $userId,
                    'recipient_email_masked' => DataMasker::maskEmail((string) $group['email']) ?? '',
                    'recipient_name' => mb_substr($toName, 0, 255),
                    'subject' => mb_substr($subjectRendered, 0, 255),
                    'status' => $status,
                    'error_message' => $errorMessage,
                    'message_id' => $messageId,
                ]);
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
            'last_error' => $lastError,
        ];
    }

    private function emailBatchCandidates(int $tenantId, array $filters, array $settings, bool $onlySendable = true, ?int $limit = null): array
    {
        $limit = max(1, min(2000, $limit ?? self::DEFAULT_EMAIL_BATCH_LIMIT));
        $sql = "SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.exercise_year, boletos.contribution_type_id,
                    companies.id AS company_id,
                    accountants.id AS accountant_id,
                    accountants.name AS accountant_name,
                    companies.razao_social, companies.email_1, companies.email_2, companies.email_3, companies.cnpj,
                    accountants.email AS accountant_general_email,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ',')
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                       AND ac.email IS NOT NULL
                       AND ac.email <> '') AS accountant_contact_emails,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                LEFT JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                  AND boletos.status IN ('open', 'partial')";
        $params = ['tenant_id' => $tenantId];

        if ($filters['exercise_year'] > 0) {
            $sql .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $sql .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['company_id'] > 0) {
            $sql .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        if (($filters['accountant_id'] ?? 0) > 0) {
            $sql .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = (int) $filters['accountant_id'];
        }

        $sql .= ' ORDER BY boletos.id ASC LIMIT ' . $limit;
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!$onlySendable) {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => $this->resolveBoletoEmailRecipients($row, $settings) !== []
        ));
    }

    private function buildEmailBatchPreview(array $rows, array $settings, int $limit = self::DEFAULT_EMAIL_BATCH_LIMIT, bool $consolidateByAccountant = false): array
    {
        $sendable = [];
        $ignored = [];
        $usingAccountant = 0;
        $usingCompany = 0;
        $usingCompanyCopy = 0;
        $recipientKeys = [];

        foreach ($rows as $row) {
            $recipients = $this->resolveBoletoEmailRecipients($row, $settings);
            if ($recipients === []) {
                $ignored[] = [
                    'boleto_id' => (int) $row['id'],
                    'company_id' => (int) ($row['company_id'] ?? 0),
                    'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                    'protocol' => (string) ($row['protocol'] ?? ''),
                    'contribuinte' => (string) ($row['razao_social'] ?? ''),
                    'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')) ?? '',
                    'reason' => $this->emailSkipReason($row, $settings),
                ];
                continue;
            }

            foreach ($recipients as $recipient) {
                $sourceGroup = (string) ($recipient['source_group'] ?? '');
                $email = mb_strtolower(trim((string) ($recipient['email'] ?? '')));
                $recipientKey = $consolidateByAccountant && $sourceGroup === 'accountant'
                    ? 'accountant|' . $email
                    : 'single|' . (int) $row['id'] . '|' . $email;
                if (isset($recipientKeys[$recipientKey])) {
                    continue;
                }
                $recipientKeys[$recipientKey] = true;

                if ($sourceGroup === 'accountant') {
                    $usingAccountant++;
                } elseif ($sourceGroup === 'company_copy') {
                    $usingCompanyCopy++;
                } else {
                    $usingCompany++;
                }
            }

            $sendable[] = [
                'boleto_id' => (int) $row['id'],
                'company_id' => (int) ($row['company_id'] ?? 0),
                'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                'protocol' => (string) ($row['protocol'] ?? ''),
                'contribuinte' => (string) ($row['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')) ?? '',
                'recipients' => array_map(static fn (array $r): array => [
                    'email' => DataMasker::maskEmail((string) $r['email']) ?? '',
                    'source' => (string) $r['source'],
                ], $recipients),
            ];
        }

        return [
            'total_open_partial' => count($rows),
            'will_send' => count($sendable),
            'recipient_count' => $usingAccountant + $usingCompany + $usingCompanyCopy,
            'using_accountant' => $usingAccountant,
            'using_company' => $usingCompany,
            'using_company_copy' => $usingCompanyCopy,
            'consolidate_by_accountant' => $consolidateByAccountant ? 1 : 0,
            'ignored_count' => count($ignored),
            'without_any_email' => count($ignored),
            'capped_at' => $limit,
            'sendable_preview' => array_slice($sendable, 0, 30),
            'ignored_preview' => array_slice($ignored, 0, 30),
        ];
    }

    private function resolveBoletoEmailRecipients(array $row, array $settings): array
    {
        $recipients = [];
        $preference = (string) ($settings['email_recipient'] ?? 'company');

        if ($preference === 'accountant') {
            foreach ($this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary')) as $email) {
                $recipients[] = ['email' => $email, 'source' => 'Escritório', 'source_group' => 'accountant'];
            }
            if ((int) ($settings['include_company_copy'] ?? 0) === 1) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $recipients[] = ['email' => $email, 'source' => 'Cópia contribuinte', 'source_group' => 'company_copy'];
                }
            }
            if ($recipients === []) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $recipients[] = ['email' => $email, 'source' => 'Contribuinte (fallback)', 'source_group' => 'company'];
                }
            }
        } else {
            foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                $recipients[] = ['email' => $email, 'source' => 'Contribuinte', 'source_group' => 'company'];
            }
        }

        $seen = [];
        return array_values(array_filter($recipients, static function (array $recipient) use (&$seen): bool {
            $email = mb_strtolower(trim((string) $recipient['email']));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
                return false;
            }
            $seen[$email] = true;
            return true;
        }));
    }

    private function companyEmails(array $row, string $policy): array
    {
        $fields = $policy === 'all' ? ['email_1', 'email_2', 'email_3'] : [$policy];
        return $this->validEmailsFromFields($row, $fields);
    }

    private function accountantEmails(array $row, string $policy): array
    {
        $contacts = array_filter(array_map('trim', explode(',', (string) ($row['accountant_contact_emails'] ?? ''))));
        $general = trim((string) ($row['accountant_general_email'] ?? $row['accountant_email'] ?? ''));
        if ($policy === 'general') {
            return $this->uniqueValidEmails([$general]);
        }
        if ($policy === 'all') {
            return $this->uniqueValidEmails([...$contacts, $general]);
        }
        return $this->uniqueValidEmails([$contacts[0] ?? $general]);
    }

    private function validEmailsFromFields(array $row, array $fields): array
    {
        $emails = [];
        foreach ($fields as $field) {
            $emails[] = (string) ($row[$field] ?? '');
        }
        return $this->uniqueValidEmails($emails);
    }

    private function uniqueValidEmails(array $emails): array
    {
        $result = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = $email;
            }
        }
        return array_values($result);
    }

    private function parseEmailList(string $value): array
    {
        return $this->uniqueValidEmails(preg_split('/[;,]+/', $value) ?: []);
    }

    private function emailSkipReason(array $row, array $settings): string
    {
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            $accountant = $this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary'));
            $company = $this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1'));
            if ($accountant === [] && $company === []) {
                return 'Sem e-mail válido no escritório e no contribuinte.';
            }
            return 'E-mails encontrados são inválidos ou duplicados.';
        }

        return 'Sem e-mail válido no contribuinte conforme a política selecionada.';
    }

    private function smtpSettings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function boletoEmailBatchLimit(int $tenantId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boleto_email_batch_limit
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $limit = (int) ($statement->fetchColumn() ?: self::DEFAULT_EMAIL_BATCH_LIMIT);

        return max(1, min(2000, $limit));
    }

    private function boletoEmailSettings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT default_subject, intro_text, button_label, signature_text, email_recipient,
                    company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_boleto_email_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : [
            'default_subject' => 'Boleto de Contribuição — Vcto {vencimento}',
            'intro_text'      => null,
            'button_label'    => 'Visualizar / Imprimir Boleto',
            'signature_text'  => null,
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];
    }

    private function renderEmailVars(string $text, array $vars): string
    {
        $keys   = array_map(static fn (string $k): string => '{' . $k . '}', array_keys($vars));
        $values = array_values($vars);

        return str_replace($keys, $values, $text);
    }

    private function buildEmailVars(array $boleto, string $toName, string $secondCopyUrl, string $sindicato): array
    {
        $dueDateFormatted = '';
        if (!empty($boleto['due_date'])) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $boleto['due_date']);
            $dueDateFormatted = $dt !== false ? $dt->format('d/m/Y') : $boleto['due_date'];
        }
        $amountFormatted = number_format((float) ($boleto['amount_original'] ?? 0), 2, ',', '.');

        return [
            'contribuinte'      => $toName ?: (string) ($boleto['razao_social'] ?? ''),
            'cnpj'              => (string) ($boleto['cnpj'] ?? ''),
            'protocolo'         => (string) ($boleto['protocol'] ?? ''),
            'vencimento'        => $dueDateFormatted,
            'valor'             => 'R$ ' . $amountFormatted,
            'exercicio'         => (string) ($boleto['exercise_year'] ?? ''),
            'tipo_contribuicao' => (string) ($boleto['contribution_type_description'] ?? ''),
            'sindicato'         => $sindicato,
            'link_segunda_via'  => $secondCopyUrl,
        ];
    }

    private function buildEmailHtml(
        array  $vars,
        string $introText,
        string $buttonLabel,
        string $signatureText
    ): string {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $introHtml     = $introText !== ''     ? '<p>' . nl2br($e($introText))     . '</p>' : '';
        $signatureHtml = $signatureText !== '' ? '<p>' . nl2br($e($signatureText)) . '</p>' : '';

        return '<!doctype html><html><head><meta charset="utf-8"></head>'
            . '<body style="font-family:Arial,sans-serif;color:#333;max-width:600px;margin:0 auto;padding:24px">'
            . '<p>Prezado(a) <strong>' . $e($vars['contribuinte']) . '</strong>,</p>'
            . $introHtml
            . '<table style="border-collapse:collapse;width:100%;margin:16px 0">'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Protocolo</td>'
            .     '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['protocolo']) . '</td></tr>'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Vencimento</td>'
            .     '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['vencimento']) . '</td></tr>'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Valor</td>'
            .     '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['valor']) . '</td></tr>'
            . '</table>'
            . '<p><a href="' . $e($vars['link_segunda_via']) . '" style="display:inline-block;padding:10px 20px;background:#F97316;color:#fff;text-decoration:none;border-radius:4px">'
            .     $e($buttonLabel)
            . '</a></p>'
            . $signatureHtml
            . '<p style="color:#888;font-size:12px">Este link é válido para impressão da segunda via com encargos atualizados na data de acesso.</p>'
            . '</body></html>';
    }

    /** @param array<int, array{boleto:array<string,mixed>,vars:array<string,string>,url:string}> $items */
    private function buildConsolidatedBoletoEmailHtml(
        string $toName,
        string $introText,
        string $buttonLabel,
        string $signatureText,
        array $items
    ): string {
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $introHtml = $introText !== '' ? '<p>' . nl2br($e($introText)) . '</p>' : '';
        $signatureHtml = $signatureText !== '' ? '<p>' . nl2br($e($signatureText)) . '</p>' : '';
        $rows = '';

        foreach ($items as $item) {
            $vars = $item['vars'];
            $rows .= '<tr>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['contribuinte'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['cnpj'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['protocolo'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['vencimento'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['valor'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd"><a href="' . $e((string) $item['url']) . '">' . $e($buttonLabel) . '</a></td>'
                . '</tr>';
        }

        return '<!doctype html><html><head><meta charset="utf-8"></head>'
            . '<body style="font-family:Arial,sans-serif;color:#333;max-width:860px;margin:0 auto;padding:24px">'
            . '<p>Prezado(a) <strong>' . $e($toName) . '</strong>,</p>'
            . $introHtml
            . '<p>Segue a relação de boletos disponíveis para os contribuintes vinculados a este escritório.</p>'
            . '<table style="border-collapse:collapse;width:100%;margin:16px 0;font-size:13px">'
            . '<thead><tr>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Contribuinte</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">CNPJ</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Protocolo</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Vencimento</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Valor</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Segunda via</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . $signatureHtml
            . '<p style="color:#888;font-size:12px">Cada link é individual e válido para impressão da segunda via com encargos atualizados na data de acesso.</p>'
            . '</body></html>';
    }

    public function publicSecondCopy(array $params = []): void
    {
        $token = preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['token'] ?? ''));

        if (strlen($token) !== 64) {
            $this->printSecondCopyError('Link inválido ou expirado.', 404);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, tenant_id, boleto_id, access_count
             FROM boleto_public_tokens
             WHERE token = :token AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $this->printSecondCopyError('Link expirado ou inválido. Solicite um novo envio ao sindicato.', 410);
            return;
        }

        $tenantId = (int) $row['tenant_id'];
        $boletoId = (int) $row['boleto_id'];
        $tokenId  = (int) $row['id'];

        $pdo->prepare(
            'UPDATE boleto_public_tokens
             SET access_count = access_count + 1, last_accessed_at = NOW()
             WHERE id = :id'
        )->execute(['id' => $tokenId]);

        $data = $this->secondCopyData($boletoId, $tenantId, date('Y-m-d'), false);

        if ($data === null) {
            return;
        }

        Logger::write('Segunda via pública acessada via token', 'INFO', [
            'boleto_id' => $boletoId,
            'tenant_id' => $tenantId,
            'token_id'  => $tokenId,
        ]);

        $this->renderSecondCopyHtml($data, []);
    }

    private function generatePublicToken(int $tenantId, int $boletoId): string
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT token
             FROM boleto_public_tokens
             WHERE tenant_id = :tenant_id AND boleto_id = :boleto_id AND expires_at > NOW()
             ORDER BY created_at DESC
             LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'boleto_id' => $boletoId]);
        $existing = $stmt->fetchColumn();

        if ($existing !== false) {
            return (string) $existing;
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO boleto_public_tokens (tenant_id, boleto_id, token, expires_at)
             VALUES (:tenant_id, :boleto_id, :token, DATE_ADD(NOW(), INTERVAL 60 DAY))'
        )->execute([
            'tenant_id' => $tenantId,
            'boleto_id' => $boletoId,
            'token'     => $token,
        ]);

        return $token;
    }
}
