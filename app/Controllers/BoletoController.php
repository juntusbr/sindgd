<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankingApiException;
use App\Banking\BankProviderRegistry;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Repositories\BoletoEmailRepository;
use App\Repositories\BoletoFormDataRepository;
use App\Repositories\BoletoGenerationRepository;
use App\Repositories\BoletoListRepository;
use App\Repositories\BoletoLookupRepository;
use App\Repositories\BoletoPrintBatchRepository;
use App\Repositories\TenantSmtpRepository;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\BoletoDispatchBatchService;
use App\Services\BoletoEmailHistoryReportService;
use App\Services\BoletoEmailRecipientService;
use App\Services\BoletoEmailSendService;
use App\Services\BoletoPublicBundleTokenService;
use App\Services\BoletoSecondCopyDataService;
use App\Services\BoletoSecondCopyViewRenderer;
use App\Services\ApiRetryQueueService;
use App\Services\BankingEligibilityService;
use App\Services\BoletoApiRegistrationJobService;
use App\Services\BoletoBankRegistrationService;
use App\Services\BoletoGenerationEmailScopeService;
use App\Services\BoletoGenerationService;
use App\Services\BoletoPaymentService;
use App\Services\BoletoRemittanceScope;
use App\Services\CalculationService;
use App\Services\CalendarService;
use App\Services\SicoobMovementReconciliationService;
use App\Services\CaixaSitcsBarcodeService;
use App\Services\CnabCaixaSitcs240PreCriticaService;
use App\Services\CompanyBankingReadinessService;
use App\Support\BankHistoryAmountParser;
use DateTimeImmutable;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use PDO;
use RuntimeException;
use Throwable;

final class BoletoController extends Controller
{
    private const DEFAULT_EMAIL_BATCH_LIMIT = 300;
    private const TOOL_PRINT_LIMIT = 100;
    private const TOOL_PRINT_SCAN_LIMIT = 2000;
    private const SITCS_DELETE_BLOCK_LIMIT = 40;

    private const STATUSES = ['open', 'paid', 'partial', 'cancelled', 'voided'];

    #[OA\Get(
        path: '/api/boletos',
        operationId: 'boletosList',
        summary: 'Listar boletos do tenant',
        description: 'Lista boletos paginados, ordenados por id DESC. Aplique filtros para resultados precisos.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'status',              in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['open', 'paid', 'partial', 'cancelled', 'voided'])),
            new OA\Parameter(name: 'exercise_year',       in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', example: 2024)),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'company_id',          in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'accountant_id',       in: 'query', required: false,
                schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id',             in: 'query', required: false,
                description: 'Cidade territorial do contribuinte (lista, envio e impressão em lote).',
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
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(25, min(200, (int) ($_GET['per_page'] ?? 50)));
        $result = (new BoletoListRepository())->paginatedList($tenantId, $filters, $page, $perPage);

        $message = 'Boletos carregados.';
        if (!empty($result['meta']['sigcb_dv_scan_capped'])) {
            $scanned = (int) ($result['meta']['sigcb_dv_scanned'] ?? 0);
            $message .= ' Filtro por DV geral limitado às ' . $scanned . ' guias mais recentes do recorte; refine exercício/tipo/contribuinte se faltar resultado.';
        }

        \App\Core\Router::json([
            'success' => true,
            'data' => $result['rows'],
            'meta' => array_merge(
                ['pagination' => $result['pagination']],
                $result['meta'] ?? []
            ),
            'message' => $message,
        ]);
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
        $formData = new BoletoFormDataRepository();
        $this->respond(true, [
            'companies' => $formData->activeCompanies($tenantId),
            'generation_cities' => $formData->generationCitiesInUse($tenantId),
            'accountants' => $formData->activeAccountants($tenantId),
            'contribution_types' => $formData->activeContributionTypes($tenantId),
            'contribution_type_years' => $formData->contributionTypeYears($tenantId),
            'contribution_type_standard_due_dates' => $formData->contributionTypeStandardDueDates($tenantId),
            'default_filter_years' => $formData->defaultFilterYears($tenantId),
            'filter_years' => $formData->filterYears($tenantId),
            'years' => range((int) date('Y') - 2, (int) date('Y') + 2),
            'billing_batches_guias' => $formData->billingBatchesGuias($tenantId),
            'billing_batches_gestao' => $formData->billingBatchesGestao($tenantId),
            'statuses' => [
                ['value' => 'open', 'label' => 'Em aberto'],
                ['value' => 'paid', 'label' => 'Pago'],
                ['value' => 'partial', 'label' => 'Parcial'],
                ['value' => 'cancelled', 'label' => 'Cancelado'],
                ['value' => 'voided', 'label' => 'Desconsiderado'],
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
            new OA\Parameter(name: 'accountant_ids',       in: 'query', required: false,
                schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'integer')),
                description: 'Filtrar por um ou mais escritórios. Substitui accountant_id quando informado.'),
            new OA\Parameter(name: 'city_ids',             in: 'query', required: false,
                schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'integer')),
                description: 'Filtrar por cidade do cadastro do contribuinte (uma ou mais).'),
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
        $dueDateForValidation = trim((string) ($_GET['due_date'] ?? ''));
        $accountantIds = $this->resolveAccountantIds($_GET);
        $cityIds = $this->resolveCityIds($_GET);
        $statusFilter = (string) ($_GET['status'] ?? '');
        if (!in_array($statusFilter, ['generated', 'api_error', 'banking_invalid', 'missing', 'no_rate'], true)) {
            $statusFilter = '';
        }
        $registrationMode = in_array(($_GET['registration_mode'] ?? ''), ['api', 'cnab'], true)
            ? (string) $_GET['registration_mode'] : 'api';
        $fetchAll = isset($_GET['all']) && (string) $_GET['all'] === '1';
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(10, min(500, (int) ($_GET['per_page'] ?? 50)));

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
            $repo = new BoletoGenerationRepository();
            $emailDelivery = $this->resolveGenerationEmailDelivery($_GET);
            $companies = (new BoletoGenerationEmailScopeService())->filterCompanies(
                $tenantId,
                $this->companiesForGenerationDiagnostics($tenantId, $typeId, $accountantIds, $cityIds),
                $emailDelivery
            );
            $requiresBankingValidation = $registrationMode === 'api'
                && $this->requiresSicoobPayerValidation($tenantId, $type);
            $account = $this->fetchCnabAccount((int) ($type['bank_account_id'] ?? 0), $tenantId);
            $requiresSitcsValidation = $account !== null
                && (int) ($account['caixa_sitcs_enabled'] ?? 0) === 1
                && BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) === BankProviderRegistry::FEBRABAN_CAIXA;
            $effectiveDiagnosticDueDate = $dueDateForValidation !== '' ? $dueDateForValidation : sprintf('%04d-12-31', $exerciseYear);
            $bankingReadiness = new CompanyBankingReadinessService();
            $bankingEligibility = new BankingEligibilityService();
            $existingByCompany = $this->existingBoletosByCompany($tenantId, $typeId, $exerciseYear, array_map(
                static fn (array $company): int => (int) $company['id'],
                $companies
            ));

            $failedBoletoIds = array_values(array_filter(array_map(
                static fn (array $e): int => (int) ($e['api_failed_boleto_id'] ?? 0),
                $existingByCompany
            )));
            $apiErrors = $failedBoletoIds !== [] ? $repo->lastApiErrorsByBoletoIds($failedBoletoIds, $tenantId) : [];

            $calculator = new CalculationService();
            $rows = [];
            $summary = [
                'associated' => count($companies),
                'generated' => 0,
                'api_error' => 0,
                'banking_invalid' => 0,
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
                    $failedId = (int) ($existing['api_failed_boleto_id'] ?? 0);
                    if ($failedId > 0) {
                        $status = 'api_error';
                        $errorMsg = $apiErrors[$failedId] ?? 'Erro desconhecido.';
                        $reason = 'Boleto gerado, mas falhou o registro bancário: ' . $errorMsg;
                        $summary['api_error']++;
                    } else {
                        $status = 'generated';
                        $reason = 'Boleto gerado e registrado com sucesso.';
                        $summary['generated']++;
                    }
                } elseif ($requiresBankingValidation) {
                    $bankingIssues = $bankingReadiness->validateSicoobBoletoPayer($company);
                    if ($bankingIssues !== []) {
                        $status = 'banking_invalid';
                        $reason = 'Cadastro invalido para registro Sicoob: ' . $bankingReadiness->issueText($bankingIssues) . '.';
                        $summary['banking_invalid']++;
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
                } else {
                    $calculation = $calculator->calculate($companyId, $typeId, $exerciseYear, $pdo, $tenantId);

                    if ($calculation === null) {
                        $status = 'no_rate';
                        $reason = $this->generationDiagnosticNoRateReason($type, $company);
                        $summary['no_rate']++;
                    } elseif ($requiresSitcsValidation && $account !== null) {
                        $sitcsIssues = $bankingEligibility->validate(
                            BankingEligibilityService::PROVIDER_CAIXA_SITCS,
                            $company,
                            $account,
                            $exerciseYear,
                            $effectiveDiagnosticDueDate,
                            $calculation
                        );
                        if ($sitcsIssues !== []) {
                            $status = 'banking_invalid';
                            $reason = 'Cadastro inválido para Caixa SITCS: ' . implode('; ', array_map(
                                static fn (array $issue): string => (string) ($issue['label'] ?? $issue['code'] ?? 'Pendência cadastral'),
                                $sitcsIssues
                            )) . '.';
                            $summary['banking_invalid']++;
                        } else {
                            $amount = (float) $calculation['amount'];
                            $rateVersion = (int) ($calculation['rate']['version'] ?? 0);
                            $summary['missing']++;
                            $summary['total_value_pending'] += $amount;
                        }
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
                    'cnpj' => (string) ($company['cnpj'] ?? ''),
                    'accountant_name' => (string) ($company['accountant_name'] ?? ''),
                    'city_name' => (string) ($company['city_name'] ?? ''),
                    'city_uf' => (string) ($company['city_uf'] ?? ''),
                    'company_size' => trim((string) ($company['company_size_acronym'] ?? '') . ' ' . (string) ($company['company_size_name'] ?? '')),
                    'status' => $status,
                    'reason' => $reason,
                    'amount' => $amount,
                    'rate_version' => $rateVersion,
                    'rate_range_start' => ($calculation !== null && ($calculation['rate']['range_start'] ?? null) !== null) ? (float) $calculation['rate']['range_start'] : null,
                    'rate_range_end' => ($calculation !== null && ($calculation['rate']['range_end'] ?? null) !== null) ? (float) $calculation['rate']['range_end'] : null,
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

            // O resumo acima é sempre sobre o total geral, mesmo com filtro de status aplicado —
            // só a lista de linhas exibidas é filtrada e paginada.
            $filteredRows = $statusFilter !== ''
                ? array_values(array_filter($rows, static fn (array $row): bool => $row['status'] === $statusFilter))
                : $rows;
            $total = count($filteredRows);
            $pagedRows = $fetchAll ? $filteredRows : array_slice($filteredRows, ($page - 1) * $perPage, $perPage);

            Router::json([
                'success' => true,
                'data' => [
                    'summary' => $summary,
                    'rows' => $pagedRows,
                    'type' => [
                        'id' => (int) $type['id'],
                        'description' => (string) $type['description'],
                        'calculation_strategy' => (string) ($type['calculation_strategy'] ?? ''),
                        'instruction_1' => (string) ($type['instruction_1'] ?? ''),
                        'instruction_2' => (string) ($type['instruction_2'] ?? ''),
                        'instruction_3' => (string) ($type['instruction_3'] ?? ''),
                        'instruction_4' => (string) ($type['instruction_4'] ?? ''),
                        'fine_percent' => (float) ($type['fine_percent'] ?? 0),
                        'monthly_interest_percent' => (float) ($type['monthly_interest_percent'] ?? 0),
                    ],
                    'exercise_year' => $exerciseYear,
                    'accountant_id' => count($accountantIds) === 1 ? $accountantIds[0] : 0,
                    'accountant_ids' => $accountantIds,
                    'city_ids' => $cityIds,
                ],
                'meta' => [
                    'pagination' => [
                        'page' => $page,
                        'per_page' => $perPage,
                        'total' => $total,
                        'total_pages' => max(1, (int) ceil($total / $perPage)),
                    ],
                ],
                'message' => 'Diagnóstico de geração carregado.',
            ]);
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
        description: 'Gera boletos para contribuintes ativos associados ao tipo de contribuição informado. `registration_mode=api` exige credenciais bancárias ativas antes de criar o lote. `registration_mode=cnab` gera boletos internos para remessa manual/contingência quando houver provider CNAB válido.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['contribution_type_id', 'exercise_year', 'due_date', 'registration_mode'],
                properties: [
                    new OA\Property(property: 'contribution_type_id', type: 'integer', example: 1,
                        description: 'Tipo de contribuição ativo com tabela CCT cadastrada.'),
                    new OA\Property(property: 'exercise_year', type: 'integer', example: 2024),
                    new OA\Property(property: 'due_date', type: 'string', format: 'date', example: '2024-03-31',
                        description: 'Vencimento desejado — ajustado automaticamente para dia útil. Na cobrança parcelada, é a data da primeira parcela.'),
                    new OA\Property(property: 'installment_count', type: 'integer', example: 1, minimum: 1, maximum: 3,
                        description: '1 à vista, 2 ou 3 parcelas de valor igual. Guias SITCS aceitam apenas 1.'),
                    new OA\Property(property: 'due_dates', type: 'array', items: new OA\Items(type: 'string', format: 'date'),
                        description: 'Uma data por parcela, distintas e em ordem crescente. Obrigatório quando installment_count é 2 ou 3.'),
                    new OA\Property(property: 'registration_mode', type: 'string', enum: ['api', 'cnab'], example: 'api',
                        description: 'API registra online e exige credenciais. CNAB gera boletos internos para remessa manual/contingência.'),
                    new OA\Property(property: 'company_ids', type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'IDs dos contribuintes. Vazio = todos os associados ao tipo.'),
                    new OA\Property(property: 'accountant_id', type: 'integer', nullable: true,
                        description: 'Filtrar por um escritório (legado; use accountant_ids para vários).'),
                    new OA\Property(property: 'accountant_ids', type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'Filtrar por um ou mais escritórios contábeis. Vazio = todos.'),
                    new OA\Property(property: 'city_ids', type: 'array', items: new OA\Items(type: 'integer'),
                        description: 'Filtrar por cidade do cadastro do contribuinte. Vazio = todas.'),
                    new OA\Property(property: 'email_delivery', type: 'string', enum: ['with_email', 'without_email'],
                        description: 'Opcional. Limita a geração à mesma elegibilidade de e-mail do envio patronal (Institucional).'),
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
        $accountantIds = $this->resolveAccountantIds($payload);
        $cityIds = $this->resolveCityIds($payload);
        $emailDelivery = $this->resolveGenerationEmailDelivery($payload);
        $accountantId = count($accountantIds) === 1 ? $accountantIds[0] : 0;
        $registrationMode = in_array(($payload['registration_mode'] ?? ''), ['api', 'cnab'], true)
            ? (string) $payload['registration_mode']
            : 'api';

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

        $bankingReadinessError = $this->validateBankingReadinessForGeneration($tenantId, $type, $registrationMode);
        if ($bankingReadinessError !== null) {
            $this->respond(false, [], $bankingReadinessError, 422);
            return;
        }

        $companies = (new BoletoGenerationEmailScopeService())->filterCompanies(
            $tenantId,
            $this->companiesForGeneration($tenantId, $contributionTypeId, $companyIds, $accountantIds, $cityIds),
            $emailDelivery
        );

        if ($companies === []) {
            $this->respond(false, [], $emailDelivery !== ''
                ? $this->generationEmailDeliveryEmptyMessage($emailDelivery)
                : 'Nenhum contribuinte ativo e aplicável encontrado para geração.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $account = $this->fetchCnabAccount((int) ($type['bank_account_id'] ?? 0), $tenantId);
        $eligibility = new BankingEligibilityService();
        $pendingInvalidCompanies = [];
        $isSicoobApiGeneration = $registrationMode === 'api' && $this->requiresSicoobPayerValidation($tenantId, $type);
        $isSitcsGeneration = $registrationMode === 'cnab'
            && $account !== null
            && (int) ($account['caixa_sitcs_enabled'] ?? 0) === 1
            && BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) === BankProviderRegistry::FEBRABAN_CAIXA;

        if ($isSicoobApiGeneration) {
            $companiesToRegister = $this->companiesRequiringBankRegistrationValidation(
                $tenantId,
                $type,
                $contributionTypeId,
                $exerciseYear,
                $companies
            );
            $issuesByCompany = [];
            foreach ($companiesToRegister as $company) {
                $issuesByCompany[(int) $company['id']] = $eligibility->validate(BankingEligibilityService::PROVIDER_SICOOB_API, $company);
            }
            $eligibility->syncQualityFlags($pdo, $tenantId, BankingEligibilityService::PROVIDER_SICOOB_API, $companiesToRegister, $issuesByCompany);
            $invalidCompanies = $this->formatEligibilityInvalidCompanies($eligibility->invalidCompanies($companiesToRegister, $issuesByCompany));
            if ($invalidCompanies !== []) {
                $invalidIds = array_fill_keys(array_column($invalidCompanies, 'company_id'), true);
                $validCount = count(array_filter(
                    $companies,
                    static fn (array $c): bool => !isset($invalidIds[(int) ($c['id'] ?? 0)])
                ));

                if ($validCount <= 0) {
                    $this->respond(false, [
                        'invalid_companies' => $invalidCompanies,
                        'invalid_count' => count($invalidCompanies),
                        'valid_count' => 0,
                    ], sprintf(
                        '%d contribuinte(s) com cadastro inválido para registro Sicoob. Nenhum pode ser gerado agora.',
                        count($invalidCompanies)
                    ), 422);
                    return;
                }

                if (empty($payload['ack_sitcs_exclusions'])) {
                    $this->respond(false, [
                        'invalid_companies' => $invalidCompanies,
                        'invalid_count' => count($invalidCompanies),
                        'valid_count' => $validCount,
                        'requires_confirmation' => true,
                    ], sprintf(
                        '%d contribuinte(s) ficarão fora da geração por cadastro inválido no Sicoob. Você pode gerar somente os %d válido(s).',
                        count($invalidCompanies),
                        $validCount
                    ), 409);
                    return;
                }

                $companies = array_values(array_filter(
                    $companies,
                    static fn (array $company): bool => !isset($invalidIds[(int) ($company['id'] ?? 0)])
                ));
            }
        }

        if ($isSitcsGeneration && $account !== null) {
            $sitcsPrecheck = $this->sitcsGenerationEligibility(
                $tenantId,
                $type,
                $account,
                $contributionTypeId,
                $exerciseYear,
                $dueDate,
                $companies
            );
            $pendingInvalidCompanies = $sitcsPrecheck['invalid_companies'];

            if ($pendingInvalidCompanies !== []) {
                if ((int) $sitcsPrecheck['valid_count'] <= 0) {
                    $this->respond(false, [
                        'invalid_companies' => $pendingInvalidCompanies,
                        'invalid_count' => count($pendingInvalidCompanies),
                        'valid_count' => 0,
                    ], 'Nenhuma guia SITCS pôde ser gerada. Corrija os cadastros indicados antes de tentar novamente.', 422);
                    return;
                }

                if (empty($payload['ack_sitcs_exclusions'])) {
                    $this->respond(false, [
                        'invalid_companies' => $pendingInvalidCompanies,
                        'invalid_count' => count($pendingInvalidCompanies),
                        'valid_count' => (int) $sitcsPrecheck['valid_count'],
                        'requires_confirmation' => true,
                    ], sprintf(
                        '%d contribuinte(s) ficarão fora da geração SITCS por pendências cadastrais. Você pode gerar somente os %d válido(s).',
                        count($pendingInvalidCompanies),
                        (int) $sitcsPrecheck['valid_count']
                    ), 409);
                    return;
                }

                $validIds = array_fill_keys($sitcsPrecheck['valid_company_ids'], true);
                $companies = array_values(array_filter(
                    $companies,
                    static fn (array $company): bool => isset($validIds[(int) ($company['id'] ?? 0)])
                ));
            }
        }

        $schedule = $this->resolveInstallmentSchedule($payload, $dueDate, $isSitcsGeneration);
        if (isset($schedule['error'])) {
            $this->respond(false, [], $schedule['error'], 422);
            return;
        }

        try {
            $localBatch = (new BoletoGenerationService())->generateLocalBatch(
                $tenantId,
                $type,
                $contributionTypeId,
                $exerciseYear,
                $dueDate,
                $companies,
                (int) ($user['id'] ?? 0) ?: null,
                $schedule['dates']
            );
            $batchId = (int) $localBatch['batch_id'];
            $generated = $localBatch['generated'];
            $skipped = $localBatch['skipped'];
            $total = (float) $localBatch['total'];
            $batchDueDate = (string) $localBatch['batch_due_date'];

            if ($generated === []) {
                $this->respond(
                    false,
                    ['skipped' => $skipped],
                    $skipped === []
                        ? 'Nenhum boleto foi gerado.'
                        : 'Nenhum boleto foi gerado. Todos os contribuintes do filtro já possuem boleto vigente para este tipo e exercício (veja a lista de motivos).',
                    422
                );
                return;
            }
        } catch (Throwable $exception) {
            Logger::write('Erro ao gerar boletos', 'ERROR', [
                'tenant_id' => $tenantId,
                'contribution_type_id' => $contributionTypeId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível gerar boletos. Verifique duplicidades e regras de valores.', 422);
            return;
        }

        $apiRegistered = 0;
        $apiAttempted = 0;
        $apiErrors = [];

        $job = null;
        if ($registrationMode === 'api') {
            $job = (new BoletoApiRegistrationJobService())->createJob(
                $tenantId,
                (int) ($user['id'] ?? 0) ?: null,
                $batchId,
                ['id' => $contributionTypeId] + $type,
                $exerciseYear,
                $batchDueDate,
                $accountantId,
                $payload,
                $generated,
                $pendingInvalidCompanies
            );
            $apiAttempted = count($generated);
        }

        $new = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
            'accountant_id' => $accountantId,
            'registration_mode' => $registrationMode,
            'requested_due_date' => $dueDate,
            'due_date' => $batchDueDate,
            'installment_count' => count($schedule['dates']),
            'due_dates' => $schedule['dates'],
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
            'api_async' => $job !== null,
            'job_id' => is_array($job) ? (int) ($job['id'] ?? 0) : null,
            'job' => $job,
            'excluded_companies' => $pendingInvalidCompanies,
        ], $job !== null ? 'Boletos criados. Registro bancário iniciado em segundo plano.' : 'Boletos gerados com sucesso.', 201);
    }

    public function generationJobStatus(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }

        $jobId = (int) ($_GET['id'] ?? 0);
        if ($jobId <= 0) {
            $this->respond(false, [], 'Informe a tarefa de geração.', 422);
            return;
        }

        $status = (new BoletoApiRegistrationJobService())->status($this->tenantId($user), $jobId);
        if ($status === null) {
            $this->respond(false, [], 'Tarefa de geração não encontrada.', 404);
            return;
        }

        $this->respond(true, $status, 'Status da geração carregado.');
    }

    public function processGenerationJob(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $jobId = (int) ($payload['id'] ?? $_GET['id'] ?? 0);
        if ($jobId <= 0) {
            $this->respond(false, [], 'Informe a tarefa de geração.', 422);
            return;
        }

        $limit = max(1, min(50, (int) ($payload['limit'] ?? 10)));
        $result = (new BoletoApiRegistrationJobService())->process($this->tenantId($user), $jobId, $limit);
        if (!($result['success'] ?? false)) {
            $this->respond(false, [], (string) ($result['message'] ?? 'Não foi possível processar a tarefa.'), 422);
            return;
        }

        $this->respond(true, $result['job'] ?? [], 'Processamento consultado.');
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
                    new OA\Property(property: 'settle_as_paid', type: 'boolean', example: false, description: 'Quitação auditada pelo valor informado, usada para legado/acordo quando encargos históricos não devem gerar parcial.'),
                    new OA\Property(property: 'cancel_bank_boleto_after_manual_payment', type: 'boolean', example: true, description: 'Quando verdadeiro, tenta cancelar o boleto registrado por API antes de gravar a baixa manual por pagamento externo.'),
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

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if (in_array((string) $boleto['status'], ['cancelled', 'voided'], true)) {
            $this->respond(false, [], 'Boleto cancelado/desconsiderado não pode receber baixa.', 409);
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

        $calculatedCharges = $this->paymentCharges($boleto, $paidAt, $tenantId);
        $settleAsPaid = filter_var($payload['settle_as_paid'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $cancelBankBoletoAfterManualPayment = filter_var($payload['cancel_bank_boleto_after_manual_payment'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $charges = $calculatedCharges;
        $status = $amountPaid >= (float) $calculatedCharges['total_amount'] ? 'paid' : 'partial';
        $waivedAmount = 0.0;
        $bankCancellation = ['requested' => false, 'cancelled' => false, 'bank_status' => null];

        if ($settleAsPaid) {
            $status = 'paid';
            $waivedAmount = round(max(0.0, (float) $calculatedCharges['total_amount'] - $amountPaid), 2);
            $charges = [
                'base_amount' => round((float) $boleto['amount_original'], 2),
                'fine_amount' => 0.0,
                'interest_amount' => 0.0,
                'total_amount' => round($amountPaid, 2),
                'days_late' => (int) $calculatedCharges['days_late'],
            ];
        }

        if ($cancelBankBoletoAfterManualPayment) {
            if (!$settleAsPaid) {
                $this->respond(false, [], 'Cancelamento bancário após baixa manual só é permitido no modo Sem correções / acordo.', 422);
                return;
            }

            if ((string) ($boleto['status'] ?? '') !== 'open') {
                $this->respond(false, [], 'Só é possível cancelar no banco boleto ainda em aberto.', 409);
                return;
            }

            if ((string) ($boleto['bank_registration_method'] ?? '') !== 'api') {
                $this->respond(false, [], 'Este boleto não está registrado por API bancária.', 422);
                return;
            }

            $nossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
            if ($nossoNumero === '') {
                $this->respond(false, [], 'Boleto registrado via API sem nosso número. Não é possível cancelar no banco com segurança.', 422);
                return;
            }

            $account = $this->fetchCnabAccount((int) ($boleto['bank_account_id'] ?? 0), $tenantId);
            if ($account === null) {
                $this->respond(false, [], 'Conta bancária não encontrada.', 404);
                return;
            }

            try {
                $provider = ProviderFactory::for($account);
                if (!$provider->supportsApiRegistration()) {
                    $this->respond(false, [], 'Provider bancário não suporta cancelamento online para este boleto.', 422);
                    return;
                }

                $bankResponse = $provider->queryBoletoStatus($account, $nossoNumero);
                $bankStatus = $provider->parseBoletoStatus($bankResponse);
                $bankCancellation = ['requested' => true, 'cancelled' => false, 'bank_status' => $bankStatus];

                if ($bankStatus === 'paid') {
                    $this->respond(false, [], 'O banco já informa este boleto como pago. Use Sincronizar Pagamentos antes de registrar baixa manual.', 409);
                    return;
                }

                if ($bankStatus !== 'cancelled') {
                    $provider->cancelBoleto($account, $nossoNumero);
                    $bankCancellation['cancelled'] = true;
                }

                $this->auditLog('API_CANCEL_AFTER_MANUAL_PAYMENT', 'boletos', $id, [
                    'status' => $boleto['status'],
                    'bank_status' => $bankStatus,
                ], [
                    'nosso_numero' => $nossoNumero,
                    'bank_status' => $bankStatus,
                    'cancelled' => $bankCancellation['cancelled'],
                ], $tenantId);

                Logger::write('Boleto API cancelado antes de baixa manual por pagamento externo', 'INFO', [
                    'id' => $id,
                    'tenant_id' => $tenantId,
                    'nosso_numero' => $nossoNumero,
                    'bank_status' => $bankStatus,
                    'cancelled' => $bankCancellation['cancelled'],
                ]);
            } catch (BankingApiException $e) {
                Logger::write('payment: erro bancário ao cancelar boleto antes da baixa manual', 'WARN', [
                    'boleto_id' => $id,
                    'provider' => $e->getProvider(),
                    'operation' => $e->getOperation(),
                    'category' => $e->getCategory(),
                    'bank_code' => $e->getBankCode(),
                    'http_status' => $e->getHttpStatus(),
                ]);
                $this->respond(false, ['bank_error' => $e->toUserPayload()], $e->getMessage(), 502);
                return;
            } catch (Throwable $e) {
                Logger::write('payment: erro inesperado ao cancelar boleto antes da baixa manual', 'ERROR', [
                    'boleto_id' => $id,
                    'tenant_id' => $tenantId,
                    'error' => $e->getMessage(),
                ]);
                $this->respond(false, [], 'Erro interno ao cancelar boleto no banco antes da baixa manual.', 500);
                return;
            }
        }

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
            'settle_as_paid' => $settleAsPaid,
            'cancel_bank_boleto_after_manual_payment' => $cancelBankBoletoAfterManualPayment,
            'bank_cancellation' => $bankCancellation,
            'calculated_total_amount' => $calculatedCharges['total_amount'],
            'waived_amount' => $waivedAmount,
        ];
        $this->auditLog('PAYMENT_MANUAL', 'boletos', $id, $boleto, $new, $tenantId);
        Logger::write('Baixa manual de boleto registrada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        if ($settleAsPaid) {
            Logger::write('Baixa manual quitada pelo valor informado', 'INFO', [
                'id' => $id,
                'tenant_id' => $tenantId,
                'calculated_total_amount' => $calculatedCharges['total_amount'],
                'amount_paid' => $amountPaid,
                'waived_amount' => $waivedAmount,
            ]);
        } elseif ((float) $charges['fine_amount'] > 0.0 || (float) $charges['interest_amount'] > 0.0) {
            $typeRules = $this->fetchChargeRules((int) $boleto['contribution_type_id'], $tenantId);
            Logger::write('Baixa manual aplicou encargos de mora', 'INFO', [
                'id' => $id,
                'tenant_id' => $tenantId,
                'contribution_type_id' => (int) $boleto['contribution_type_id'],
                'fine_percent' => (float) $typeRules['fine_percent'],
                'monthly_interest_percent' => (float) $typeRules['monthly_interest_percent'],
            ] + $charges);
        }

        $message = $cancelBankBoletoAfterManualPayment
            ? 'Baixa manual registrada e boleto cancelado no banco para evitar cobrança duplicada.'
            : 'Baixa manual registrada com sucesso.';
        $this->respond(true, ['bank_cancellation' => $bankCancellation], $message);
    }

    #[OA\Get(
        path: '/api/boletos/payment-preview',
        operationId: 'boletosPaymentPreview',
        summary: 'Prévia de baixa manual',
        description: 'Calcula multa, juros e total devido para a data de pagamento informada, sem alterar o boleto.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
            new OA\Parameter(name: 'paid_at', in: 'query', required: true,
                schema: new OA\Schema(type: 'string', format: 'date'), description: 'Data de pagamento.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Prévia calculada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Boleto cancelado/desconsiderado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Data inválida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentPreview(): void
    {
        $user = $this->requirePayment(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId([]);
        $tenantId = $this->tenantId($user);
        $paidAt = trim((string) ($_GET['paid_at'] ?? ''));

        if ($id === 0 || !$this->validDate($paidAt)) {
            $this->respond(false, [], 'ID e data de pagamento válidos são obrigatórios.', 422);
            return;
        }

        $boleto = $this->fetchBoleto($id, $tenantId);
        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if (in_array((string) $boleto['status'], ['cancelled', 'voided'], true)) {
            $this->respond(false, [], 'Boleto cancelado/desconsiderado não pode receber baixa.', 409);
            return;
        }

        $charges = $this->paymentCharges($boleto, $paidAt, $tenantId);

        $this->respond(true, [
            'charges' => $charges,
            'amount_paid' => round((float) ($boleto['amount_paid'] ?? 0), 2),
            'original_amount' => round((float) ($boleto['amount_original'] ?? 0), 2),
            'suggested_amount' => round((float) $charges['total_amount'], 2),
            'would_be_partial_if_paid_original' => round((float) $boleto['amount_original'], 2) < round((float) $charges['total_amount'], 2),
        ], 'Prévia de baixa calculada.');
    }

    #[OA\Patch(
        path: '/api/boletos/void',
        operationId: 'boletosVoid',
        summary: 'Desconsiderar boleto baixado em duplicidade',
        description: 'Marca boleto pago/parcial como desconsiderado da arrecadação, sem exclusão física. Exige justificativa e registra auditoria.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [
                    new OA\Property(property: 'reason', type: 'string', example: 'Baixa duplicada importada no retorno bancário.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Boleto desconsiderado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Boleto não está pago/parcial ou já foi desconsiderado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Justificativa ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function voidPayment(array $params): void
    {
        $user = $this->requirePaymentOrManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $boleto = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        $currentStatus = (string) ($boleto['status'] ?? '');
        if (!in_array($currentStatus, ['paid', 'partial'], true)) {
            $this->respond(false, [], 'Apenas boletos pagos ou parciais podem ser desconsiderados. Para boleto em aberto, use Cancelar.', 409);
            return;
        }

        if ((string) ($boleto['payment_source'] ?? '') !== 'manual') {
            $this->respond(false, [], 'Apenas baixas manuais podem ser desconsideradas. Pagamentos por API, retorno ou conciliação bancária são fatos bancários e devem permanecer no histórico.', 409);
            return;
        }

        $payload = $this->jsonPayload();
        $reason = $this->privacySafeText($payload['reason'] ?? $payload['notes'] ?? $payload['justification'] ?? '', 500);

        if ($reason === '') {
            $this->respond(false, [], 'Justificativa é obrigatória para desconsiderar boleto baixado.', 422);
            return;
        }

        $voidedBy = ((int) ($user['id'] ?? 0)) > 0 ? (int) $user['id'] : null;

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET status = "voided",
                 voided_at = NOW(),
                 voided_by = :voided_by,
                 void_reason = :void_reason,
                 voided_original_status = :original_status
             WHERE id = :id
               AND tenant_id = :tenant_id
               AND status IN ("paid", "partial")'
        )->execute([
            'voided_by' => $voidedBy,
            'void_reason' => mb_substr($reason, 0, 500),
            'original_status' => $currentStatus,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = [
            'status' => 'voided',
            'voided_at' => date('Y-m-d H:i:s'),
            'voided_by' => $voidedBy,
            'void_reason' => mb_substr($reason, 0, 500),
            'voided_original_status' => $currentStatus,
        ];
        $this->auditLog('BOLETO_PAYMENT_VOIDED', 'boletos', $id, $boleto, $new, $tenantId);
        Logger::write('Boleto baixado desconsiderado da arrecadação', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Boleto desconsiderado da arrecadação. O histórico foi preservado para auditoria.');
    }

    #[OA\Patch(
        path: '/api/boletos/void/restore',
        operationId: 'boletosVoidRestore',
        summary: 'Restaurar boleto desconsiderado',
        description: 'Restaura o status anterior de um boleto desconsiderado por engano, mantendo auditoria.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Boleto restaurado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 409, description: 'Boleto não está desconsiderado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function restoreVoidedPayment(array $params): void
    {
        $user = $this->requirePaymentOrManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $boleto = $this->fetchBoleto($id, $tenantId);

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if ((string) ($boleto['status'] ?? '') !== 'voided') {
            $this->respond(false, [], 'Somente boletos desconsiderados podem ser restaurados.', 409);
            return;
        }

        $originalStatus = (string) ($boleto['voided_original_status'] ?? '');
        if (!in_array($originalStatus, ['paid', 'partial'], true)) {
            $originalStatus = ((float) ($boleto['amount_paid'] ?? 0) >= (float) ($boleto['total_due_amount'] ?: $boleto['amount_original'])) ? 'paid' : 'partial';
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET status = :status,
                 bank_fee = COALESCE(NULLIF(boletos.bank_fee, 0), (SELECT boleto_fee FROM bank_accounts ba WHERE ba.id = boletos.bank_account_id AND ba.tenant_id = boletos.tenant_id LIMIT 1)),
                 voided_at = NULL,
                 voided_by = NULL,
                 void_reason = NULL,
                 voided_original_status = NULL
             WHERE id = :id
               AND tenant_id = :tenant_id
               AND status = "voided"'
        )->execute([
            'status' => $originalStatus,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = ['status' => $originalStatus, 'voided_at' => null, 'void_reason' => null];
        $this->auditLog('BOLETO_PAYMENT_VOID_RESTORED', 'boletos', $id, $boleto, $new, $tenantId);
        Logger::write('Boleto desconsiderado restaurado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Boleto restaurado para a arrecadação.');
    }

    #[OA\Patch(
        path: '/api/boletos/status',
        operationId: 'boletosStatus',
        summary: 'Alterar status de boleto (open / cancelled)',
        description: 'Permite reabrir boleto cancelado (`open`) ou cancelar boleto em aberto. Boletos registrados por API são cancelados primeiro no banco; o status local só é alterado após sucesso bancário. Boletos com baixa (paid/partial) não podem ser alterados aqui. Boleto já remetido por CNAB exige instrução bancária.',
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
            new OA\Response(response: 502, description: 'Erro retornado pela API bancária.',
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

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(false, [], 'Boleto não encontrado.', 404);
            return;
        }

        if (in_array((string) $boleto['status'], ['paid', 'partial', 'voided'], true)) {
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

        $isApiRegisteredBoleto = $this->isApiRegisteredBoleto($boleto);

        if ($status === 'open' && $isApiRegisteredBoleto) {
            $this->respond(false, [], 'Boleto registrado via API não pode ser reaberto apenas no SindG. Gere um novo boleto para evitar divergência com o banco.', 409);
            return;
        }

        if ($status === 'cancelled' && $isApiRegisteredBoleto) {
            $nossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
            if ($nossoNumero === '') {
                $this->respond(false, [], 'Boleto registrado via API sem nosso número. Não é possível cancelar no banco com segurança.', 422);
                return;
            }

            $account = $this->fetchCnabAccount((int) ($boleto['bank_account_id'] ?? 0), $tenantId);
            if ($account === null) {
                $this->respond(false, [], 'Conta bancária não encontrada.', 404);
                return;
            }

            try {
                $provider = ProviderFactory::for($account);
                if (!$provider->supportsApiRegistration()) {
                    $this->respond(false, [], 'Provider bancário não suporta cancelamento online para este boleto.', 422);
                    return;
                }

                $provider->cancelBoleto($account, $nossoNumero);

                Database::getInstance()->getConnection()->prepare(
                    'UPDATE boletos
                     SET status = "cancelled", payment_notes = :payment_notes
                     WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
                )->execute([
                    'payment_notes' => mb_substr($notes, 0, 255),
                    'id' => $id,
                    'tenant_id' => $tenantId,
                ]);

                $new = ['status' => 'cancelled', 'notes' => $notes, 'nosso_numero' => $nossoNumero];
                $this->auditLog('API_CANCEL_BOLETO', 'boletos', $id, ['status' => $boleto['status']], $new, $tenantId);
                Logger::write('Boleto cancelado via API bancária', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

                $this->respond(true, [], 'Boleto cancelado com sucesso via API bancária.');
            } catch (BankingApiException $e) {
                Logger::write('status: erro bancário ao cancelar boleto', 'WARN', [
                    'boleto_id' => $id,
                    'provider' => $e->getProvider(),
                    'operation' => $e->getOperation(),
                    'category' => $e->getCategory(),
                    'bank_code' => $e->getBankCode(),
                    'http_status' => $e->getHttpStatus(),
                ]);
                $this->respond(false, ['bank_error' => $e->toUserPayload()], $e->getMessage(), 502);
            } catch (Throwable $e) {
                Logger::write('status: erro inesperado ao cancelar boleto via API', 'ERROR', [
                    'boleto_id' => $id,
                    'tenant_id' => $tenantId,
                    'error' => $e->getMessage(),
                ]);
                $this->respond(false, [], 'Erro interno ao cancelar boleto no banco.', 500);
            }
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

    #[OA\Post(
        path: '/api/boletos/delete',
        operationId: 'boletosSoftDelete',
        summary: 'Remover boleto da plataforma',
        description: 'Grava deleted_at sem apagar a linha, sem alterar o status e sem chamar o banco. O título pode continuar válido no banco; na plataforma some da lista e a faixa de geração fica livre para novo boleto (histórico preservado).',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do boleto.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Boleto removido da plataforma ou já estava removido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Boleto não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function softDelete(array $params): void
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

        if ($this->boletoRemovedFromPlatform($boleto)) {
            $this->respond(true, [
                'id' => $id,
                'deleted_at' => (string) $boleto['deleted_at'],
            ], 'Boleto já estava removido da plataforma.');
            return;
        }

        $deletedBy = ((int) ($user['id'] ?? 0)) > 0 ? (int) $user['id'] : null;

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET deleted_at = NOW(),
                 deleted_by = :deleted_by
             WHERE id = :id
               AND tenant_id = :tenant_id
               AND deleted_at IS NULL'
        )->execute([
            'deleted_by' => $deletedBy,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = [
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => $deletedBy,
            'status' => (string) ($boleto['status'] ?? ''),
        ];
        $this->auditLog('BOLETO_SOFT_DELETED', 'boletos', $id, [
            'status' => $boleto['status'] ?? null,
            'deleted_at' => null,
        ], $new, $tenantId);
        Logger::write('Boleto removido da plataforma', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, ['id' => $id], 'Boleto removido da plataforma. O título no banco não foi cancelado.');
    }

    #[OA\Post(
        path: '/api/boletos/guias/delete-filtered',
        operationId: 'boletosGuiasDeleteFiltered',
        summary: 'Apagar guias Caixa SITCS do filtro',
        description: 'Prévia ou exclusão física das guias Caixa SITCS do filtro, em todas as páginas. Exige tenant.boletos.manage e tenant.boletos.remittance.',
        tags: ['Boletos'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['mode'],
                properties: [
                    new OA\Property(property: 'mode', type: 'string', enum: ['preview', 'execute']),
                    new OA\Property(property: 'expected_total', type: 'integer', nullable: true),
                    new OA\Property(property: 'status', type: 'string'),
                    new OA\Property(property: 'overdue', type: 'string'),
                    new OA\Property(property: 'exercise_year', type: 'integer'),
                    new OA\Property(property: 'contribution_type_id', type: 'integer'),
                    new OA\Property(property: 'billing_batch_id', type: 'integer'),
                    new OA\Property(property: 'accountant_id', type: 'integer'),
                    new OA\Property(property: 'company_id', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Prévia ou exclusão concluída.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'O total do filtro mudou desde a prévia.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Filtro sem escopo, guias bloqueadas ou total ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function deleteFilteredGuias(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }
        if (!$this->hasPermission(Permissions::TENANT_BOLETOS_REMITTANCE, $user)) {
            $this->forbid(true);
            return;
        }

        $payload = $this->jsonPayload();
        $mode = (string) ($payload['mode'] ?? '');
        if (!in_array($mode, ['preview', 'execute'], true)) {
            $this->respond(false, [], 'Informe a prévia ou a execução da exclusão.', 422);
            return;
        }

        $status = (string) ($payload['status'] ?? '');
        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            $this->respond(false, [], 'Status de filtro inválido.', 422);
            return;
        }

        $filters = $this->guiasDeleteFilters($payload);
        $repository = new BoletoListRepository();
        if (!$repository->sitcsGuiasDeleteScopeValid($filters)) {
            $this->respond(false, [], 'Informe ao menos um filtro de exercício, tipo, lote, escritório ou contribuinte. Status ou vencida, sozinhos, não delimitam a exclusão.', 422);
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();

        if ($mode === 'preview') {
            try {
                $analysis = $this->analyzeSitcsGuiasDelete($pdo, $repository, $tenantId, $filters, false);
            } catch (Throwable $exception) {
                Logger::write('Erro ao consultar guias SITCS do filtro', 'ERROR', [
                    'tenant_id' => $tenantId,
                    'filters' => $filters,
                    'error' => $exception->getMessage(),
                ]);
                $this->respond(false, [], 'Não foi possível consultar as guias do filtro.', 500);
                return;
            }

            $this->respond(true, $this->sitcsGuiasDeletePublicData($analysis), $this->sitcsGuiasDeletePreviewMessage($analysis));
            return;
        }

        $expectedTotal = $this->guiasDeleteExpectedTotal($payload['expected_total'] ?? null);
        if ($expectedTotal === null) {
            $this->respond(false, [], 'A execução exige o total conferido na prévia.', 422);
            return;
        }

        if ($pdo->inTransaction()) {
            $this->respond(false, [], 'Não foi possível apagar as guias do filtro.', 500);
            return;
        }

        $unlinkedPaths = [];
        try {
            $pdo->beginTransaction();
            $analysis = $this->analyzeSitcsGuiasDelete($pdo, $repository, $tenantId, $filters, true);
            if ($analysis['total'] !== $expectedTotal) {
                $pdo->rollBack();
                $this->respond(false, [
                    'total' => $analysis['total'],
                    'expected_total' => $expectedTotal,
                ], 'O total do filtro mudou desde a prévia. Consulte de novo antes de apagar.', 409);
                return;
            }
            if ($analysis['blocked'] || $analysis['total'] === 0) {
                $pdo->rollBack();
                $message = $analysis['total'] === 0
                    ? 'Nenhuma guia Caixa SITCS no filtro. Nada foi apagado.'
                    : 'Há guias bloqueadas no filtro. Nada foi apagado.';
                $this->respond(false, $this->sitcsGuiasDeletePublicData($analysis), $message, 422);
                return;
            }

            $result = $this->hardDeleteSitcsGuias($pdo, $repository, $tenantId, $analysis, $unlinkedPaths);
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::write('Exclusão de guias SITCS recusada', 'WARN', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'error' => $exception->getMessage(),
                'unlinked_before_rollback' => $unlinkedPaths,
            ]);
            $this->respond(false, [], $exception->getMessage() . ' Nada foi apagado.', 422);
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Logger::write('Erro ao apagar guias SITCS do filtro', 'ERROR', [
                'tenant_id' => $tenantId,
                'filters' => $filters,
                'error' => $exception->getMessage(),
                'unlinked_before_rollback' => $unlinkedPaths,
            ]);
            $this->respond(false, [], 'Não foi possível apagar as guias do filtro. Nada foi confirmado.', 500);
            return;
        }

        $deleted = (int) $result['deleted'];
        $auditPayload = [
            'filters' => $filters,
            'quantity' => $deleted,
            'boleto_ids' => $result['boleto_ids'],
            'remittance_ids' => array_map(static fn (array $file): int => (int) $file['id'], $result['remittances_removed']),
            'remittance_filenames' => array_map(static fn (array $file): string => (string) $file['filename'], $result['remittances_removed']),
            'deleted_paths' => $result['deleted_paths'],
            'missing_paths' => $result['missing_paths'],
            'billing_batch_ids' => $result['batch_ids'],
        ];
        $this->auditLog('GUIAS_SITCS_FILTER_HARD_DELETED', 'boletos', null, [], $auditPayload, $tenantId);
        Logger::write('Guias SITCS do filtro apagadas', 'INFO', ['tenant_id' => $tenantId] + $auditPayload);

        $this->respond(true, [
            'deleted' => $deleted,
            'remittances_removed' => $result['remittances_removed'],
        ], $deleted === 1
            ? '1 guia apagada. A remessa local foi desfeita e a faixa foi liberada. Título já transmitido no SITCS não foi cancelado.'
            : $deleted . ' guias apagadas. A remessa local foi desfeita e a faixa foi liberada. Título já transmitido no SITCS não foi cancelado.');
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
                    (SELECT COUNT(*)
                       FROM cnab_remittance_items ri
                      INNER JOIN boletos b
                              ON b.id = ri.boleto_id
                             AND b.tenant_id = ri.tenant_id
                      WHERE ri.remittance_file_id = cnab_remittance_files.id
                        AND ri.tenant_id = cnab_remittance_files.tenant_id
                        AND b.bank_registration_method = "caixa_sitcs"
                        AND (b.nosso_numero IS NULL OR b.nosso_numero = "")) AS sitcs_pending_confirmation_count,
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

        $eligibleYears = $bankAccountId > 0
            ? $this->eligibleRemittanceYears($tenantId, $bankAccountId)
            : [];
        $exerciseYearRaw = trim((string) ($_GET['exercise_year'] ?? ''));
        $exerciseYearFilter = preg_match('/^\d{4}$/', $exerciseYearRaw) === 1 ? (int) $exerciseYearRaw : null;
        $pendingRemittanceCount = $bankAccountId > 0
            ? $this->countEligibleRemittanceBoletos($tenantId, $bankAccountId, $exerciseYearFilter)
            : 0;

        $this->respond(true, [
            'remittances'   => $statement->fetchAll(PDO::FETCH_ASSOC),
            'eligible_years' => $eligibleYears,
            'pending_remittance_count' => $pendingRemittanceCount,
        ], 'Remessas carregadas.');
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
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(10, min(100, (int) ($_GET['per_page'] ?? 50)));
        $exerciseYearRaw = $_GET['exercise_year'] ?? '';
        $exerciseYear = $exerciseYearRaw !== '' ? (int) $exerciseYearRaw : null;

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

        $boletos = $this->eligibleRemittanceBoletos($tenantId, $bankAccountId, [], false, $perPage, ($page - 1) * $perPage, $exerciseYear);
        $invalidBoletos = [];
        if ((int) ($account['caixa_sitcs_enabled'] ?? 0) === 1) {
            $split = $this->splitSitcsRemittanceEligibility($tenantId, $account, $boletos);
            $boletos = $split['valid_boletos'];
            $invalidBoletos = $split['invalid_boletos'];
        }
        $total = $this->countEligibleRemittanceBoletos($tenantId, $bankAccountId, $exerciseYear);

        Router::json([
            'success' => true,
            'data' => [
                'account' => $account,
                'boletos' => $boletos,
                'invalid_boletos' => $invalidBoletos,
                'invalid_count' => count($invalidBoletos),
            ],
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                ],
            ],
            'message' => 'Boletos elegíveis carregados.',
        ]);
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
        $exerciseYearRaw = $payload['exercise_year'] ?? null;
        $exerciseYear = $exerciseYearRaw !== null && $exerciseYearRaw !== '' ? (int) $exerciseYearRaw : null;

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
            $boletos = $this->eligibleRemittanceBoletos($tenantId, $bankAccountId, $boletoIds, true, 0, 0, $exerciseYear);
            $registrationMethod = $provider->layout() === BankProviderRegistry::LAYOUT_CAIXA_SITCS_CNAB240 ? 'caixa_sitcs' : 'cnab';
            $isSitcs = $registrationMethod === 'caixa_sitcs';

            if ($boletos === []) {
                $pdo->rollBack();
                $this->respond(false, [], 'Nenhum boleto elegível para remessa.', 422);
                return;
            }

            if ($isSitcs) {
                $split = $this->splitSitcsRemittanceEligibility($tenantId, $account, $boletos);
                if ($split['invalid_boletos'] !== []) {
                    if ($split['valid_boletos'] === []) {
                        $pdo->rollBack();
                        $this->respond(false, [
                            'invalid_boletos' => $split['invalid_boletos'],
                            'invalid_count' => count($split['invalid_boletos']),
                            'valid_count' => 0,
                        ], 'Nenhuma guia SITCS está elegível para remessa. Corrija as pendências e tente novamente.', 422);
                        return;
                    }

                    if (empty($payload['ack_sitcs_exclusions'])) {
                        $pdo->rollBack();
                        $this->respond(false, [
                            'invalid_boletos' => $split['invalid_boletos'],
                            'invalid_count' => count($split['invalid_boletos']),
                            'valid_count' => count($split['valid_boletos']),
                            'requires_confirmation' => true,
                        ], sprintf(
                            '%d guia(s) ficarão fora da remessa SITCS por pendências cadastrais. Confirme para gerar somente as %d válida(s).',
                            count($split['invalid_boletos']),
                            count($split['valid_boletos'])
                        ), 409);
                        return;
                    }
                }

                $boletos = $split['valid_boletos'];
            }

            $batchNumber = (int) $account['next_batch_number'];
            $nextBoletoNumber = (int) $account['next_boleto_number'];
            $total = 0.0;

            foreach ($boletos as $index => $boleto) {
                $boletos[$index]['nosso_numero'] = $isSitcs
                    ? str_repeat('0', 15)
                    : $this->newNossoNumero($nextBoletoNumber + $index);
                $total += (float) $boleto['amount_original'];
            }

            $generatedAt = date('Y-m-d H:i:s');
            $content = $provider->buildRemittance($account, $boletos, $batchNumber, $generatedAt);
            $layoutSlug = preg_replace('/[^A-Za-z0-9_]+/', '_', $provider->layout()) ?: 'cnab240';
            $extension = $isSitcs ? 'REM.bin' : 'rem';
            $filename = sprintf('sindg_remessa_%s_%d_%06d_%s.%s', strtolower($layoutSlug), $tenantId, $batchNumber, date('Ymd_His'), $extension);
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
            $updateBoleto = $isSitcs
                ? $pdo->prepare(
                    'UPDATE boletos
                     SET bank_registration_method = :bank_registration_method,
                         codigo_barras = NULL, linha_digitavel = NULL
                     WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
                )
                : $pdo->prepare(
                    'UPDATE boletos
                     SET nosso_numero = :nosso_numero, bank_registration_method = :bank_registration_method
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

                $updateParams = [
                    'bank_registration_method' => $registrationMethod,
                    'id'                      => (int) $boleto['id'],
                    'tenant_id'               => $tenantId,
                ];

                if (!$isSitcs) {
                    $updateParams['nosso_numero'] = (string) $boleto['nosso_numero'];
                }

                $updateBoleto->execute($updateParams);
            }

            $pdo->prepare(
                'UPDATE bank_accounts
                 SET next_batch_number = next_batch_number + 1,
                     next_boleto_number = next_boleto_number + :items
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'items' => $isSitcs ? 0 : count($boletos),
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

        $successMessage = ($provider->layout() === BankProviderRegistry::LAYOUT_CAIXA_SITCS_CNAB240)
            ? 'Remessa de Guias SITCS gerada com sucesso. Transmita o arquivo no Conexão SITCS/Portal da Entidade.'
            : 'Remessa CNAB gerada com sucesso.';
        $this->respond(true, ['id' => $remittanceId] + $new, $successMessage, 201);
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

        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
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

        $items = $this->fetchRemittanceItems($id, $tenantId);
        $pendingSitcsConfirmation = 0;
        foreach ($items as $item) {
            if ((int) ($item['awaiting_sitcs_confirmation'] ?? 0) === 1) {
                $pendingSitcsConfirmation++;
            }
        }

        $this->respond(true, [
            'remittance' => $remittance,
            'items' => $items,
            'pending_sitcs_confirmation_count' => $pendingSitcsConfirmation,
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
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(10, min(100, (int) ($_GET['per_page'] ?? 50)));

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
        $offset = ($page - 1) * $perPage;
        $usesApi = $provider->supportsApiRegistration();
        $boletos = $usesApi
            ? $this->eligibleApiCancellationBoletos($tenantId, $bankAccountId, [], $perPage, $offset)
            : $this->eligibleInstructionBoletos($tenantId, $bankAccountId, [], false, $perPage, $offset);
        $total = $usesApi
            ? $this->countEligibleApiCancellationBoletos($tenantId, $bankAccountId)
            : $this->countEligibleInstructionBoletos($tenantId, $bankAccountId);

        Router::json([
            'success' => true,
            'data' => [
                'account' => $account,
                'boletos' => $boletos,
            ],
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                ],
            ],
            'message' => 'Boletos elegíveis para instrução carregados.',
        ]);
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
                    cnab_return_items.gross_paid_amount, cnab_return_items.net_credit_amount,
                    cnab_return_items.distribution_amount,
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
                    cnab_return_items.gross_paid_amount, cnab_return_items.net_credit_amount,
                    cnab_return_items.distribution_amount,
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
                AND boletos.deleted_at IS NULL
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

            if ($this->boletoRemovedFromPlatform($boleto)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Boleto removido da plataforma não recebe baixa.', 409);
                return;
            }

            if (in_array((string) $boleto['status'], ['paid', 'cancelled', 'voided'], true)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Boleto pago, cancelado ou desconsiderado não pode receber baixa por conciliação.', 409);
                return;
            }

            $paidAmount = round((float) ($item['paid_amount'] ?? 0), 2);
            $paidAt = (string) ($item['paid_at'] ?? '');

            if ($paidAmount <= 0 || !$this->validDate($paidAt)) {
                $pdo->rollBack();
                $this->respond(false, [], 'Item de retorno não possui valor/data válidos para baixa.', 422);
                return;
            }

            $result = $this->applyBankPayment(
                $boleto,
                $paidAmount,
                $paidAt,
                (int) $item['return_file_id'],
                $tenantId,
                $pdo,
                (string) ($item['occurrence_code'] ?? ''),
                $this->nullableMoney($item['net_credit_amount'] ?? null),
                round((float) ($item['distribution_amount'] ?? 0), 2)
            );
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
        description: 'Envia o arquivo de retorno `.ret`, `.ret.bin` ou `.rem.bin` (multipart/form-data). Analisa o arquivo, reconcilia pagamentos automáticos e armazena os itens com divergência para conciliação manual.',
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
                            description: 'Arquivo de retorno CNAB (.ret, .ret.bin ou .rem.bin).'),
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

    public function uploadSitcsLog(): void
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

        if (empty($_FILES['sitcs_log_file']) || !is_array($_FILES['sitcs_log_file'])) {
            $this->respond(false, [], 'Arquivo LOG SITCS é obrigatório.', 422);
            return;
        }

        $upload = $_FILES['sitcs_log_file'];

        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            $this->respond(false, [], 'Não foi possível receber o LOG SITCS.', 422);
            return;
        }

        $originalName = basename((string) ($upload['name'] ?? 'sitcs.log'));
        $content = file_get_contents((string) $upload['tmp_name']);

        if ($content === false) {
            $this->respond(false, [], 'Não foi possível ler o LOG SITCS.', 422);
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

            if ($provider->layout() !== BankProviderRegistry::LAYOUT_CAIXA_SITCS_CNAB240) {
                $this->respond(false, [], 'LOG de pré-crítica é exclusivo de Guias SITCS Caixa.', 422);
                return;
            }

            $storedLayout = BankProviderRegistry::LAYOUT_CAIXA_SITCS_LOG;
            $isStructuredConfirmation = false;

            try {
                $parsed = (new CnabCaixaSitcs240PreCriticaService())->parse($content);
            } catch (InvalidArgumentException $preCriticaException) {
                try {
                    $returnParsed = $provider->parseReturn($content);
                } catch (InvalidArgumentException $returnException) {
                    throw new InvalidArgumentException(
                        'Nenhuma guia SITCS foi identificada neste arquivo. Importe o arquivo CNAB/RET bruto baixado no SITCS, não a tela de visualização ou relatório. Detalhe técnico: '
                        . $returnException->getMessage()
                        . ' / '
                        . $preCriticaException->getMessage()
                    );
                }
                $nonConfirmationItems = array_values(array_filter(
                    $returnParsed['items'],
                    static fn (array $item): bool => !in_array((string) ($item['occurrence_code'] ?? ''), ['02', '03'], true)
                ));

                if ($nonConfirmationItems !== []) {
                    throw new InvalidArgumentException('Este arquivo possui ocorrências de pagamento/baixa. Use o modal Retorno de Pagamentos (D+1).');
                }

                if ($returnParsed['items'] === []) {
                    throw $preCriticaException;
                }

                $parsed = $returnParsed;
                $storedLayout = $provider->layout();
                $isStructuredConfirmation = true;
            }
            $hash = $parsed['hash'];

            if ($this->returnHashExists($tenantId, $bankAccountId, $hash)) {
                $this->respond(false, [], 'Este LOG SITCS já foi processado.', 409);
                return;
            }

            $filename = sprintf('sindg_log_sitcs_%d_%s_%s', $tenantId, date('Ymd_His'), preg_replace('/[^A-Za-z0-9_.-]/', '_', $originalName));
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
                'layout' => $storedLayout,
                'filename' => $filename,
                'storage_path' => $relativePath,
                'file_hash' => $hash,
                'created_by' => (int) ($user['id'] ?? 0) ?: null,
            ]);
            $returnFileId = (int) $pdo->lastInsertId();
            $summary = $isStructuredConfirmation
                ? $this->processReturnItems($parsed['items'], $returnFileId, $tenantId, $bankAccountId, $pdo)
                : $this->processSitcsLogItems($parsed['items'], $returnFileId, $tenantId, $bankAccountId, $pdo);
            $pdo->prepare(
                'UPDATE cnab_return_files
                 SET total_items = :total_items, total_applied = :total_applied, total_partial = :total_partial,
                     total_divergent = :total_divergent, total_ignored = :total_ignored, total_amount = :total_amount
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'total_items' => $summary['total_items'],
                'total_applied' => $summary['total_applied'] ?? 0,
                'total_partial' => $summary['total_partial'] ?? 0,
                'total_divergent' => $summary['total_divergent'],
                'total_ignored' => $summary['total_ignored'],
                'total_amount' => round((float) ($summary['total_amount'] ?? 0), 2),
                'id' => $returnFileId,
                'tenant_id' => $tenantId,
            ]);
            $pdo->commit();
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            $this->respond(false, [], $exception->getMessage(), 422);
            return;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->deleteWrittenFile($writtenPath);
            Logger::write('Erro ao importar LOG SITCS', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível importar o LOG SITCS.', 422);
            return;
        }

        $new = ['id' => $returnFileId, 'tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId, 'filename' => $filename, 'file_hash' => $hash] + $summary;
        $this->auditLog('CAIXA_SITCS_LOG_IMPORT', 'cnab_return_files', $returnFileId, [], $new, $tenantId);
        Logger::write('LOG SITCS importado', 'INFO', $new);

        $message = !empty($isStructuredConfirmation)
            ? 'Confirmação SITCS importada. Nosso Número oficial registrado quando a guia foi localizada.'
            : 'LOG SITCS importado. Aceites e rejeições da pré-crítica foram registrados.';
        $this->respond(true, $new, $message, 201);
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

        $toEmails = (new BoletoEmailRecipientService())->parseEmailList($toEmail);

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

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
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

        $emailSettings = $this->boletoEmailSettings($tenantId);
        $result = (new BoletoEmailSendService())->sendSingle(
            $tenantId,
            (int) ($user['id'] ?? 0),
            $boleto,
            $toEmails,
            $toName,
            $subject,
            $message,
            $smtp,
            $emailSettings,
            rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'),
            $this->generatePublicToken($tenantId, $id)
        );
        $sent = $result['sent'];
        $failed = $result['failed'];
        $lastError = $result['last_error'];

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
        $sendGroupedPdf = (int) ($settings['send_grouped_pdf'] ?? 0) === 1
            && ($settings['email_recipient'] ?? 'company') === 'accountant';
        $candidates = $this->emailBatchCandidates($tenantId, $filters, $settings, false, $batchLimit);
        $recipientService = new BoletoEmailRecipientService();
        $preview    = $recipientService->buildPreview($candidates, $settings, $batchLimit, $consolidateByAccountant, $sendGroupedPdf);
        $sendableRows = array_values(array_filter(
            $candidates,
            static fn (array $row): bool => $recipientService->recipients($row, $settings) !== []
        ));
        $dispatchBatches = (new BoletoDispatchBatchService())->planByAccountant($sendableRows, self::TOOL_PRINT_LIMIT);

        $this->respond(true, [
            'preference' => (string) ($settings['email_recipient'] ?? 'company'),
            'batch_limit' => $batchLimit,
            'consolidate_by_accountant' => $consolidateByAccountant ? 1 : 0,
            'can_consolidate_by_accountant' => ($settings['email_recipient'] ?? 'company') === 'accountant' ? 1 : 0,
            'send_grouped_pdf' => $sendGroupedPdf ? 1 : 0,
            'settings'   => [
                'company_email_policy'    => (string) ($settings['company_email_policy'] ?? 'email_1'),
                'accountant_email_policy' => (string) ($settings['accountant_email_policy'] ?? 'primary'),
                'include_company_copy'    => (int) ($settings['include_company_copy'] ?? 0),
                'send_grouped_pdf'        => (int) ($settings['send_grouped_pdf'] ?? 0),
            ],
            'dispatch_batches' => $dispatchBatches,
            ...$preview,
        ], '');
    }

    #[OA\Get(
        path: '/api/boletos/email/history',
        operationId: 'boletosEmailHistory',
        summary: 'Histórico paginado de envios de e-mail de boletos',
        description: 'Filtra boleto_email_logs do tenant. date_to inclui o dia inteiro. Página padrão 1, 50 linhas, máximo 100. Ordenação created_at DESC, id DESC.',
        tags: ['Boletos'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'boleto_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Filtrar por boleto específico.'),
            new OA\Parameter(name: 'accountant_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Escritório (companies.id_contador).'),
            new OA\Parameter(name: 'company_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Contribuinte/tomador (boletos.company_id).'),
            new OA\Parameter(name: 'status', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['sent', 'failed']), description: 'Vazio retorna enviados e falhas.'),
            new OA\Parameter(name: 'date_from', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', format: 'date'), description: 'Início do período (Y-m-d), inclusive.'),
            new OA\Parameter(name: 'date_to', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', format: 'date'), description: 'Fim do período (Y-m-d), inclui o dia inteiro.'),
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', example: 2026), description: 'Exercício do boleto.'),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Tipo de contribuição do boleto.'),
            new OA\Parameter(name: 'page', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Histórico paginado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'rows', type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(
                                    property: 'pagination',
                                    properties: [
                                        new OA\Property(property: 'page', type: 'integer'),
                                        new OA\Property(property: 'per_page', type: 'integer'),
                                        new OA\Property(property: 'total', type: 'integer'),
                                        new OA\Property(property: 'total_pages', type: 'integer'),
                                    ],
                                    type: 'object'
                                ),
                            ],
                            type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Filtros inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function emailHistory(): void
    {
        $user = $this->requireEmail(true);
        if ($user === null) {
            return;
        }

        $filters = $this->emailHistoryFilters();
        if ($filters === null) {
            $this->respond(false, [], 'Filtros do histórico de e-mails inválidos.', 422);
            return;
        }

        $result = (new BoletoEmailRepository())->history($this->tenantId($user), $filters);
        $perPage = (int) $result['per_page'];
        $total = (int) $result['total'];

        $this->respond(true, [
            'rows' => $result['rows'],
            'pagination' => [
                'page' => (int) $result['page'],
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $total > 0 ? (int) ceil($total / $perPage) : 1,
            ],
        ], 'Histórico de e-mails carregado.');
    }

    /**
     * GET /app/boletos/email-historico-impressao
     * Relatório imprimível do histórico (mesmos filtros do modal), com resumo por tipo de carteira.
     */
    public function emailHistoryPrint(): void
    {
        $user = $this->requireEmail(false);
        if ($user === null) {
            return;
        }

        $filters = $this->emailHistoryFilters(paginated: false);
        if ($filters === null) {
            $this->printEmailHistoryError('Filtros do histórico de e-mails inválidos.', 422);

            return;
        }

        $tenantId = $this->tenantId($user);
        $repository = new BoletoEmailRepository();
        $export = $repository->historyForPrint($tenantId, $filters);
        $report = (new BoletoEmailHistoryReportService())->build($export['rows']);

        $tenantRow = Database::getInstance()->getConnection()->prepare(
            'SELECT name, nome_fantasia FROM tenants WHERE id = :id LIMIT 1'
        );
        $tenantRow->execute(['id' => $tenantId]);
        $tenant = $tenantRow->fetch(\PDO::FETCH_ASSOC) ?: [];

        $this->auditLog('BOLETO_EMAIL_HISTORY_PRINT', 'boleto_email_logs', null, [], [
            'filters' => $filters,
            'total_logs' => (int) $export['total'],
            'printed_logs' => count($export['rows']),
            'truncated' => (bool) $export['truncated'],
            'summary' => $report['summary'],
        ], $tenantId);
        Logger::write('Relatório imprimível do histórico de e-mails de boletos', 'INFO', [
            'tenant_id' => $tenantId,
            'filters' => $filters,
            'total_logs' => (int) $export['total'],
        ]);

        $data = [
            'tenant_label' => trim((string) ($tenant['nome_fantasia'] ?? '')) !== ''
                ? (string) $tenant['nome_fantasia']
                : (string) ($tenant['name'] ?? 'Sindicato'),
            'filters' => $this->emailHistoryFilterLabels($tenantId, $filters),
            'groups' => $report['groups'],
            'summary' => $report['summary'],
            'log_line_count' => $report['log_line_count'],
            'total_matching' => (int) $export['total'],
            'truncated' => (bool) $export['truncated'],
            'print_max' => BoletoEmailRepository::HISTORY_PRINT_MAX_ROWS,
            'generated_at' => date('d/m/Y H:i'),
        ];

        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__, 2) . '/views/boletos/email_history_print.php';
    }

    /**
     * POST /api/boletos/email/history/retry  {log_id}
     * Reenvia (envio individual) um e-mail de boleto que falhou por erro SMTP temporário, após 1h.
     * O destinatário é resolvido pelas configurações e cadastros atuais.
     */
    public function retryEmailHistory(): void
    {
        $user = $this->requireEmail(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $logId = (int) ($this->jsonPayload()['log_id'] ?? 0);
        $smtp = $this->smtpSettings($tenantId);
        if ($smtp === [] || (int) ($smtp['enabled'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP não configurado ou não liberado em Configurações → E-mail e SMTP.', 422);
            return;
        }

        $result = $this->retryEmailLog($tenantId, $user, $logId, $smtp, $this->boletoEmailSettings($tenantId));
        $this->respond($result['ok'], [], $result['message'], $result['ok'] ? 200 : $result['status']);
    }

    /**
     * POST /api/boletos/email/history/retry-all  {log_ids: int[]}
     * Reenvia todos os itens liberados; para no primeiro erro temporário de SMTP.
     */
    public function retryEmailHistoryAll(): void
    {
        $user = $this->requireEmail(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) ($this->jsonPayload()['log_ids'] ?? [])),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            $this->respond(false, [], 'Nenhum envio selecionado.', 422);
            return;
        }
        $ids = array_slice($ids, 0, $this->boletoEmailBatchLimit($tenantId));

        $smtp = $this->smtpSettings($tenantId);
        if ($smtp === [] || (int) ($smtp['enabled'] ?? 0) !== 1) {
            $this->respond(false, [], 'SMTP não configurado ou não liberado em Configurações → E-mail e SMTP.', 422);
            return;
        }
        $emailSettings = $this->boletoEmailSettings($tenantId);

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $stopped = false;
        foreach ($ids as $logId) {
            $result = $this->retryEmailLog($tenantId, $user, $logId, $smtp, $emailSettings);
            if ($result['ok']) {
                $sent++;
            } elseif ($result['status'] === 502) {
                $failed++;
                $stopped = true;
                break;
            } else {
                $skipped++;
            }
        }

        $pending = count($ids) - $sent - $skipped - $failed;
        $message = "Reenviados: {$sent}";
        if ($skipped > 0) {
            $message .= " | Ignorados: {$skipped}";
        }
        if ($stopped) {
            $message .= " | Interrompido por erro de SMTP; restantes: {$pending}. Tente novamente mais tarde.";
        }
        $this->respond(!$stopped, compact('sent', 'skipped', 'failed', 'pending'), $message);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $smtp
     * @param array<string, mixed> $emailSettings
     * @return array{ok:bool, message:string, status:int}
     */
    private function retryEmailLog(int $tenantId, array $user, int $logId, array $smtp, array $emailSettings): array
    {
        $repository = new BoletoEmailRepository();
        $log = $logId > 0 ? $repository->findRetryableFailure($tenantId, $logId) : null;
        if ($log === null) {
            return ['ok' => false, 'status' => 422, 'message' => 'Este envio não está liberado para nova tentativa (aguarde 1h após a falha, ou já foi reenviado).'];
        }

        $boletoId = (int) $log['boleto_id'];
        $boleto = $this->fetchBoleto($boletoId, $tenantId);
        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Boleto não encontrado.'];
        }

        $candidate = null;
        foreach ($repository->batchCandidates($tenantId, [
            'exercise_year' => 0,
            'contribution_type_id' => 0,
            'company_id' => (int) ($boleto['company_id'] ?? 0),
        ], 2000) as $row) {
            if ((int) $row['id'] === $boletoId) {
                $candidate = $row;
                break;
            }
        }
        $recipients = $candidate !== null ? (new BoletoEmailRecipientService())->recipients($candidate, $emailSettings) : [];
        if ($recipients === []) {
            return ['ok' => false, 'status' => 422, 'message' => 'Boleto não está mais em aberto ou não há e-mail de destinatário cadastrado.'];
        }

        $result = (new BoletoEmailSendService())->sendSingle(
            $tenantId,
            (int) ($user['id'] ?? 0),
            $boleto,
            array_map(static fn (array $r): string => (string) $r['email'], $recipients),
            (string) ($candidate['razao_social'] ?? ''),
            '',
            '',
            $smtp,
            $emailSettings,
            rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'),
            $this->generatePublicToken($tenantId, $boletoId)
        );

        $this->auditLog('BOLETO_EMAIL_RETRY', 'boletos', $boletoId, [], [
            'log_id' => $logId,
            'sent' => $result['sent'],
            'failed' => $result['failed'],
        ], $tenantId);

        if ($result['sent'] === 0) {
            return ['ok' => false, 'status' => 502, 'message' => 'Nova tentativa falhou. ' . ($result['last_error'] ?? '')];
        }

        return ['ok' => true, 'status' => 200, 'message' => 'E-mail reenviado com sucesso.'];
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
                properties: [
                    new OA\Property(property: 'subject',                    type: 'string'),
                    new OA\Property(property: 'message',                    type: 'string', nullable: true),
                    new OA\Property(property: 'use_type_templates',         type: 'integer', enum: [0, 1], description: '1 = sem override, cada boleto usa o template do próprio tipo'),
                    new OA\Property(property: 'override_subject',           type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'override_message',           type: 'integer', enum: [0, 1]),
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
        $useTypeTemplates = !array_key_exists('use_type_templates', $payload) || !empty($payload['use_type_templates']);
        $overrideSubject = array_key_exists('override_subject', $payload)
            ? !empty($payload['override_subject'])
            : $subject !== '';
        $overrideMessage = array_key_exists('override_message', $payload)
            ? !empty($payload['override_message'])
            : $message !== '';

        if ($overrideSubject && $subject === '') {
            $this->respond(false, [], 'Informe o assunto para substituir o template em todo o lote.', 422);
            return;
        }

        if (!$useTypeTemplates && !$overrideSubject) {
            $this->respond(false, [], 'Assunto é obrigatório.', 422);
            return;
        }

        if (!$overrideSubject) {
            $subject = '';
        }

        $forceMessage = $overrideMessage;
        if (!$overrideMessage) {
            $message = '';
            $forceMessage = false;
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
        $sendGroupedPdf = (int) ($emailSettings['send_grouped_pdf'] ?? 0) === 1
            && ($emailSettings['email_recipient'] ?? 'company') === 'accountant';
        $filters       = $this->listFilters();
        $batchLimit    = $this->boletoEmailBatchLimit($tenantId);
        $boletos       = $this->emailBatchCandidates($tenantId, $filters, $emailSettings, true, $batchLimit);

        if ($boletos === []) {
            $this->respond(false, [], 'Nenhum boleto em aberto/parcial com e-mail cadastrado para os filtros selecionados.', 422);
            return;
        }

        try {
            $result = (new BoletoEmailSendService())->sendBatch(
                $tenantId,
                (int) ($user['id'] ?? 0),
                $boletos,
                $emailSettings,
                $smtp,
                $subject,
                $message,
                rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'),
                $consolidateByAccountant,
                $sendGroupedPdf,
                $forceMessage
            );
        } catch (Throwable $exception) {
            Logger::write('Falha no envio em lote de boletos por e-mail', 'ERROR', [
                'tenant_id' => $tenantId,
                'send_grouped_pdf' => $sendGroupedPdf ? 1 : 0,
                'batch_size' => count($boletos),
                'error' => $exception->getMessage(),
            ]);
            $hint = $sendGroupedPdf
                ? 'O envio com link agrupado falhou. Tente um lote menor ou tente novamente.'
                : 'O servidor não concluiu o envio a tempo. Reduza o lote ou tente novamente.';
            $this->respond(false, [], $hint . ' Detalhe: ' . $exception->getMessage(), 500);
            return;
        }
        $sent = $result['sent'];
        $failed = $result['failed'];
        $skipped = $result['skipped'];
        $emailsSent = $result['emails_sent'];
        $lastError = $result['last_error'];

        $this->auditLog('BOLETO_EMAIL_BATCH', 'boletos', null, [], [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'filters' => $filters,
            'batch_limit' => $batchLimit,
            'consolidate_by_accountant' => $consolidateByAccountant,
            'send_grouped_pdf' => $sendGroupedPdf,
            'emails_sent' => $emailsSent,
        ], $tenantId);

        Logger::write('Disparo em lote de boletos por e-mail', 'INFO', [
            'tenant_id' => $tenantId,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
        ]);

        $summary = $consolidateByAccountant || $sendGroupedPdf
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

    /**
     * Impressão de amostra GRCSU com nosso número e código de barras informados pelo operador,
     * sem gravar registro na Caixa (homologação presencial / validação de layout).
     */
    public function sitcsHomologationPrint(): void
    {
        $user = $this->requireManage(false);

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

        $nossoDigits = preg_replace('/\D/', '', trim((string) ($_GET['nosso_numero'] ?? ''))) ?? '';
        if ($nossoDigits === '' || strlen($nossoDigits) > 15) {
            $this->printSecondCopyError('Informe um nosso número de homologação com até 15 dígitos (ex.: 0 a 9 para amostras).', 422);

            return;
        }

        $identifier15 = str_pad($nossoDigits, 15, '0', STR_PAD_LEFT);
        $displayNossoNumero = ltrim($identifier15, '0');
        if ($displayNossoNumero === '') {
            $displayNossoNumero = '0';
        }

        $data = $this->secondCopyData($id, $tenantId, $referenceDate, false);

        if ($data === null) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        if (!$this->isCaixaSitcsGuia($data['boleto'], $pdo, $tenantId)) {
            $this->printSecondCopyError('Homologação SITCS disponível apenas para guias da conta Caixa SITCS.', 422);

            return;
        }

        $barcode = $this->sitcsBarcodeForBoleto($data['boleto'], $identifier15, $tenantId, $pdo);
        if ($barcode['codigo_barras'] === '' || $barcode['linha_digitavel'] === '') {
            $this->printSecondCopyError(
                'Não foi possível calcular o código de barras. Verifique convênio SITCS (7 dígitos), vencimento e valor da guia.',
                422
            );

            return;
        }

        $data['boleto']['nosso_numero'] = $displayNossoNumero;
        $data['boleto']['codigo_barras'] = $barcode['codigo_barras'];
        $data['boleto']['linha_digitavel'] = $barcode['linha_digitavel'];
        $data['homologation_sample'] = true;

        $this->auditLog('SITCS_HOMOLOGATION_PRINT', 'boletos', $id, [], [
            'nosso_numero' => $displayNossoNumero,
            'reference_date' => $referenceDate,
        ], $tenantId);
        Logger::write('Amostra GRCSU homologação impressa', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'nosso_numero' => $displayNossoNumero,
        ]);

        $this->renderSecondCopyHtml($data, $user);
    }

    /**
     * Kit de homologação: 9 amostras GRCSU (DV geral 1–9) na mesma guia base, sem gravar na Caixa.
     */
    public function sitcsHomologationDvSuitePrint(): void
    {
        $user = $this->requireManage(false);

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

        $pdo = Database::getInstance()->getConnection();
        if (!$this->isCaixaSitcsGuia($data['boleto'], $pdo, $tenantId)) {
            $this->printSecondCopyError('Homologação SITCS disponível apenas para guias da conta Caixa SITCS.', 422);

            return;
        }

        $statement = $pdo->prepare(
            'SELECT agreement_code
             FROM bank_accounts
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => (int) ($data['boleto']['bank_account_id'] ?? 0),
            'tenant_id' => $tenantId,
        ]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);
        $agreementCode = (string) ($account['agreement_code'] ?? '');
        $dueDate = (string) ($data['boleto']['due_date'] ?? '');
        $amount = (float) ($data['boleto']['amount_original'] ?? $data['boleto']['total_due_amount'] ?? 0);

        $startRaw = preg_replace('/\D/', '', trim((string) ($_GET['start_nosso_numero'] ?? ''))) ?? '';
        if ($startRaw !== '' && strlen($startRaw) > 15) {
            $this->printSecondCopyError('Nosso número inicial deve ter até 15 dígitos.', 422);

            return;
        }
        if ($startRaw === '') {
            $bankAccountId = (int) ($data['boleto']['bank_account_id'] ?? 0);
            $last = $this->maxSitcsNossoNumeroForAccount($tenantId, $bankAccountId, $pdo);
            $startRaw = preg_replace('/\D/', '', $this->incrementSitcsNossoNumeroString($last)) ?? '1';
        }

        try {
            $suite = (new CaixaSitcsBarcodeService())->findHomologationSamplesForDvGerais(
                $agreementCode,
                $dueDate,
                $amount,
                $startRaw
            );
        } catch (\InvalidArgumentException $exception) {
            $this->printSecondCopyError($exception->getMessage(), 422);

            return;
        } catch (\RuntimeException $exception) {
            $this->printSecondCopyError($exception->getMessage(), 422);

            return;
        }

        $style = '';
        $sheets = [];

        $boletoBase = $data['boleto'];
        foreach ($suite['samples'] as $sample) {
            $copy = $data;
            $copy['boleto'] = array_merge($boletoBase, [
                'nosso_numero' => $sample['nosso_numero'],
                'codigo_barras' => $sample['codigo_barras'],
                'linha_digitavel' => $sample['linha_digitavel'],
            ]);
            $copy['homologation_sample'] = true;
            $copy['homologation_dv_geral'] = $sample['dv_geral'];

            $html = $this->renderSecondCopyTemplate($copy, $user);
            if ($style === '') {
                $style = $this->extractSecondCopyStyle($html);
            }
            $sheet = $this->extractSecondCopySheet($html);
            if ($sheet !== '') {
                $sheets[] = $sheet;
            }
        }

        if ($sheets === []) {
            $this->printSecondCopyError('Não foi possível montar as páginas de homologação.', 500);

            return;
        }

        $this->auditLog('SITCS_HOMOLOGATION_DV_SUITE_PRINT', 'boletos', $id, [], [
            'reference_date' => $referenceDate,
            'start_nosso_numero' => $suite['start_nosso_numero'],
            'scanned' => $suite['scanned'],
            'samples' => array_map(
                static fn (array $row): array => [
                    'dv_geral' => $row['dv_geral'],
                    'nosso_numero' => $row['nosso_numero'],
                ],
                $suite['samples']
            ),
        ], $tenantId);
        Logger::write('Kit homologação GRCSU (DV 1-9) impresso', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'scanned' => $suite['scanned'],
        ]);

        $summary = 'Kit homologação Caixa — <strong>9</strong> amostras com DV geral de <strong>1</strong> a <strong>9</strong> '
            . '(SIGCB não produz DV geral 0). Busca a partir do NN <strong>' . $this->e($suite['start_nosso_numero']) . '</strong>, '
            . number_format($suite['scanned'], 0, '', '.') . ' tentativas. Nada é gravado nem registrado na Caixa.';

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Homologação Caixa — DV 1 a 9</title>'
            . '<style>' . $style . "\n"
            . '.batch-summary{background:#fff;border-bottom:1px solid #d1d5db;color:#111827;font:13px Arial,sans-serif;padding:8px 16px}.batch-summary strong{font-weight:800}'
            . '.sheet{break-after:page;page-break-after:always}.sheet:last-of-type{break-after:auto;page-break-after:auto}'
            . '@media print{.batch-summary{display:none}.sheet{margin:0;break-after:page;page-break-after:always}.sheet:last-of-type{break-after:auto;page-break-after:auto}}'
            . '</style></head><body>'
            . '<div class="toolbar"><button class="btn" type="button" onclick="history.back()">Voltar</button>'
            . '<button class="btn btn-primary" type="button" onclick="window.print()">Imprimir kit</button></div>'
            . '<div class="batch-summary">' . $summary . '</div>'
            . implode('', $sheets)
            . '</body></html>';
    }

    public function sitcsHomologationSuggestedNossoNumero(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $boletoId = $this->resolveId([]);
        $bankAccountId = (int) ($_GET['bank_account_id'] ?? 0);

        $pdo = Database::getInstance()->getConnection();

        if ($boletoId > 0) {
            $statement = $pdo->prepare(
                'SELECT bank_account_id FROM boletos
                 WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL
                 LIMIT 1'
            );
            $statement->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                $this->respond(false, [], 'Guia não encontrada.', 404);

                return;
            }
            $bankAccountId = (int) ($row['bank_account_id'] ?? 0);
        }

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Informe a guia ou a conta SITCS.', 422);

            return;
        }

        $accountCheck = $pdo->prepare(
            'SELECT caixa_sitcs_enabled FROM bank_accounts
             WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $accountCheck->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $accountRow = $accountCheck->fetch(PDO::FETCH_ASSOC);
        if ($accountRow === false || (int) ($accountRow['caixa_sitcs_enabled'] ?? 0) !== 1) {
            $this->respond(false, [], 'Conta bancária não é Caixa SITCS.', 422);

            return;
        }

        $last = $this->maxSitcsNossoNumeroForAccount($tenantId, $bankAccountId, $pdo);
        $suggested = $this->incrementSitcsNossoNumeroString($last);

        $this->respond(true, [
            'last_nosso_numero' => $last,
            'suggested_nosso_numero' => $suggested,
            'bank_account_id' => $bankAccountId,
        ], 'Sugestão calculada a partir dos nosso números já gravados no SindG para esta conta SITCS.');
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
            $batchIndex = max(0, (int) ($_GET['batch_index'] ?? 0));
            $items = $this->toolPrintItemsForBatch($tenantId, $filters, $batchIndex);
            $referenceDate = $this->referenceDate() ?? date('Y-m-d');

            if ($items === []) {
                $this->printBatchError($this->toolPrintEmptyMessage($filters), 200);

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

            $plan = $this->toolPrintTotals($tenantId, $filters);
            $batchCount = $this->toolPrintBatchCount((int) $plan['total']);
            $scopeHash = $this->toolPrintScopeHash($filters);

            $this->auditLog('BOLETO_BATCH_PRINT', 'boletos', null, [], [
                'filters' => $filters,
                'batch_index' => $batchIndex,
                'batch_count' => $batchCount,
                'scope_hash' => $scopeHash,
                'total' => count($sheets),
            ], $tenantId);
            Logger::write('Impressão em lote de boletos aberta', 'INFO', [
                'tenant_id' => $tenantId,
                'total' => count($sheets),
                'batch_index' => $batchIndex,
                'filters' => $filters,
            ]);

            $batchLabel = $batchCount > 0
                ? 'Lote <strong>' . ($batchIndex + 1) . '</strong> de <strong>' . $batchCount . '</strong> — '
                : '';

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
                . '<div class="batch-summary">' . $batchLabel . '<strong>' . count($sheets) . '</strong> boleto(s) preparado(s) para impressão. Cada boleto será impresso em uma página.</div>'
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
            $items = $this->toolPrintItemsForBatch($tenantId, $filters, 0);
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
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "open" AND deleted_at IS NULL'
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

    private function requirePaymentOrManage(bool $json = false): ?array
    {
        $user = $this->requireView($json);

        if ($user === null) {
            return null;
        }

        if (
            $this->hasPermission(Permissions::TENANT_BOLETOS_PAYMENT, $user)
            || $this->hasPermission(Permissions::TENANT_BOLETOS_MANAGE, $user)
        ) {
            return $user;
        }

        $this->forbid($json);
        return null;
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

    /**
     * @return array<string, int|string>|null
     */
    private function emailHistoryFilters(bool $paginated = true): ?array
    {
        $filters = [];

        foreach (['boleto_id', 'accountant_id', 'company_id', 'contribution_type_id'] as $key) {
            $parsed = $this->optionalPositiveQueryInt($key);
            if ($parsed === null) {
                return null;
            }
            if ($parsed > 0) {
                $filters[$key] = $parsed;
            }
        }

        if ($this->queryParamPresent('exercise_year')) {
            $raw = $this->queryParamString('exercise_year');
            $year = (int) $raw;
            if (preg_match('/^\d{4}$/', $raw) !== 1 || $year < 1900 || $year > 2100) {
                return null;
            }
            $filters['exercise_year'] = $year;
        }

        foreach (['date_from', 'date_to'] as $key) {
            if (!$this->queryParamPresent($key)) {
                continue;
            }
            $raw = $this->queryParamString($key);
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
            if (!$parsed instanceof DateTimeImmutable || $parsed->format('Y-m-d') !== $raw) {
                return null;
            }
            $filters[$key] = $raw;
        }

        if (isset($filters['date_from'], $filters['date_to']) && $filters['date_from'] > $filters['date_to']) {
            return null;
        }

        if ($this->queryParamPresent('status')) {
            $status = $this->queryParamString('status');
            if (!in_array($status, ['sent', 'failed'], true)) {
                return null;
            }
            $filters['status'] = $status;
        }

        if ($paginated) {
            $page = 1;
            if ($this->queryParamPresent('page')) {
                $parsed = $this->optionalPositiveQueryInt('page');
                if ($parsed === null || $parsed < 1) {
                    return null;
                }
                $page = $parsed;
            }

            $perPage = 50;
            if ($this->queryParamPresent('per_page')) {
                $parsed = $this->optionalPositiveQueryInt('per_page');
                if ($parsed === null || $parsed < 1 || $parsed > 100) {
                    return null;
                }
                $perPage = $parsed;
            }

            $filters['page'] = $page;
            $filters['per_page'] = $perPage;
        }

        return $filters;
    }

    /**
     * @param array<string, int|string> $filters
     * @return array<int, string>
     */
    private function emailHistoryFilterLabels(int $tenantId, array $filters): array
    {
        $labels = [];
        $pdo = Database::getInstance()->getConnection();

        if (isset($filters['date_from'], $filters['date_to'])) {
            $labels[] = 'Período: ' . $this->formatBrDate((string) $filters['date_from'])
                . ' a ' . $this->formatBrDate((string) $filters['date_to']);
        } elseif (isset($filters['date_from'])) {
            $labels[] = 'A partir de: ' . $this->formatBrDate((string) $filters['date_from']);
        } elseif (isset($filters['date_to'])) {
            $labels[] = 'Até: ' . $this->formatBrDate((string) $filters['date_to']);
        }

        if (isset($filters['exercise_year'])) {
            $labels[] = 'Exercício: ' . (string) $filters['exercise_year'];
        }

        if (isset($filters['status'])) {
            $labels[] = 'Status: ' . ((string) $filters['status'] === 'sent' ? 'Enviado' : 'Falhou');
        }

        if (isset($filters['accountant_id'])) {
            $labels[] = 'Escritório: ' . $this->lookupLabel(
                $pdo,
                'SELECT name FROM accountants WHERE id = :id AND tenant_id = :tenant_id LIMIT 1',
                (int) $filters['accountant_id'],
                $tenantId
            );
        }

        if (isset($filters['company_id'])) {
            $labels[] = 'Contribuinte: ' . $this->lookupLabel(
                $pdo,
                'SELECT razao_social FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1',
                (int) $filters['company_id'],
                $tenantId
            );
        }

        if (isset($filters['contribution_type_id'])) {
            $labels[] = 'Tipo: ' . $this->lookupLabel(
                $pdo,
                'SELECT description FROM contribution_types WHERE id = :id AND tenant_id = :tenant_id LIMIT 1',
                (int) $filters['contribution_type_id'],
                $tenantId
            );
        }

        if ($labels === []) {
            $labels[] = 'Todos os registros (sem filtro adicional)';
        }

        return $labels;
    }

    private function formatBrDate(string $iso): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $iso);

        return $parsed instanceof DateTimeImmutable ? $parsed->format('d/m/Y') : $iso;
    }

    private function lookupLabel(\PDO $pdo, string $sql, int $id, int $tenantId): string
    {
        $statement = $pdo->prepare($sql);
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $value = $statement->fetchColumn();

        return $value !== false && (string) $value !== '' ? (string) $value : '#' . $id;
    }

    private function printEmailHistoryError(string $message, int $status): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><meta charset="utf-8"><title>Erro</title><body style="font-family:Arial,sans-serif;padding:24px">'
            . '<h1>Não foi possível gerar o relatório</h1><p>' . $safe . '</p></body>';
    }

    private function queryParamPresent(string $key): bool
    {
        if (!isset($_GET[$key]) || is_array($_GET[$key])) {
            return false;
        }

        return trim((string) $_GET[$key]) !== '';
    }

    private function queryParamString(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function optionalPositiveQueryInt(string $key): ?int
    {
        if (!$this->queryParamPresent($key)) {
            return 0;
        }

        $raw = $this->queryParamString($key);
        if (preg_match('/^[1-9]\d*$/', $raw) !== 1) {
            return null;
        }

        return (int) $raw;
    }

    private function listFilters(): array
    {
        $status = (string) ($_GET['status'] ?? '');
        $createdDate = (string) ($_GET['created_date'] ?? '');
        $bankFebraban = (string) ($_GET['bank_febraban'] ?? '');
        $barcodeDvGeral = (string) ($_GET['barcode_dv_geral'] ?? ($_GET['sigcb_dv_geral'] ?? ''));
        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'overdue' => (int) ($_GET['overdue'] ?? 0) === 1,
            'exercise_year' => (int) ($_GET['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($_GET['contribution_type_id'] ?? 0),
            'company_id' => (int) ($_GET['company_id'] ?? 0),
            'accountant_id' => (int) ($_GET['accountant_id'] ?? 0),
            'city_id' => (int) ($_GET['city_id'] ?? 0),
            'billing_batch_id' => (int) ($_GET['billing_batch_id'] ?? 0),
            'created_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $createdDate) ? $createdDate : '',
            'bank_febraban' => preg_match('/^\d{1,10}$/', $bankFebraban) ? $bankFebraban : '',
            'include_caixa' => (int) ($_GET['include_caixa'] ?? 0) === 1,
            'barcode_dv_geral' => $barcodeDvGeral,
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

        $bankFebraban = (string) ($source['bank_febraban'] ?? '');
        $emailDelivery = (string) ($source['email_delivery'] ?? '');
        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'exercise_year' => (int) ($source['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($source['contribution_type_id'] ?? 0),
            'company_id' => (int) ($source['company_id'] ?? 0),
            'accountant_id' => (int) ($source['accountant_id'] ?? 0),
            'city_id' => (int) ($source['city_id'] ?? 0),
            'bank_febraban' => preg_match('/^\d{1,10}$/', $bankFebraban) ? $bankFebraban : '',
            'email_delivery' => in_array($emailDelivery, ['without_email', 'with_email'], true) ? $emailDelivery : '',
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
     */
    private function toolPrintScopeHash(array $filters): string
    {
        $payload = [
            'accountant_id' => (int) ($filters['accountant_id'] ?? 0),
            'city_id' => (int) ($filters['city_id'] ?? 0),
            'bank_febraban' => (string) ($filters['bank_febraban'] ?? ''),
            'company_id' => (int) ($filters['company_id'] ?? 0),
            'contribution_type_id' => (int) ($filters['contribution_type_id'] ?? 0),
            'email_delivery' => (string) ($filters['email_delivery'] ?? ''),
            'exercise_year' => (int) ($filters['exercise_year'] ?? 0),
            'print_order' => (string) ($filters['print_order'] ?? 'city_accountant_company'),
            'status' => (string) ($filters['status'] ?? ''),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

  /**
   * @return array{total:int, scan_capped:bool, scan_limit:int|null}
   */
    private function toolPrintTotals(int $tenantId, array $filters): array
    {
        $mode = (string) ($filters['email_delivery'] ?? '');
        if (in_array($mode, ['without_email', 'with_email'], true)) {
            $items = $this->toolBoletoItems($tenantId, $filters, true, self::TOOL_PRINT_SCAN_LIMIT, 0);
            $filtered = $this->filterToolPrintRowsByEmail($items, $filters, $tenantId);

            return [
                'total' => count($filtered),
                'scan_capped' => count($items) >= self::TOOL_PRINT_SCAN_LIMIT,
                'scan_limit' => self::TOOL_PRINT_SCAN_LIMIT,
            ];
        }

        return [
            'total' => $this->toolBoletoCount($tenantId, $filters),
            'scan_capped' => false,
            'scan_limit' => null,
        ];
    }

    private function toolPrintBatchCount(int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return (int) ceil($total / self::TOOL_PRINT_LIMIT);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    private function toolPrintItemsForBatch(int $tenantId, array $filters, int $batchIndex): array
    {
        $batchIndex = max(0, $batchIndex);
        $offset = $batchIndex * self::TOOL_PRINT_LIMIT;
        $mode = (string) ($filters['email_delivery'] ?? '');

        if (in_array($mode, ['without_email', 'with_email'], true)) {
            $items = $this->toolBoletoItems($tenantId, $filters, true, self::TOOL_PRINT_SCAN_LIMIT, 0);
            $filtered = $this->filterToolPrintRowsByEmail($items, $filters, $tenantId);

            return array_slice($filtered, $offset, self::TOOL_PRINT_LIMIT);
        }

        return $this->toolBoletoItems($tenantId, $filters, true, self::TOOL_PRINT_LIMIT, $offset);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    private function filterToolPrintRowsByEmail(array $items, array $filters, int $tenantId): array
    {
        $mode = (string) ($filters['email_delivery'] ?? '');
        if (!in_array($mode, ['without_email', 'with_email'], true)) {
            return $items;
        }

        $settings = $this->boletoEmailSettings($tenantId);
        $recipientService = new BoletoEmailRecipientService();

        return array_values(array_filter(
            $items,
            static function (array $row) use ($recipientService, $settings, $mode): bool {
                $sendable = $recipientService->recipients($row, $settings) !== [];

                return $mode === 'with_email' ? $sendable : !$sendable;
            }
        ));
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function toolBoletoCount(int $tenantId, array $filters): int
    {
        $sql = 'SELECT COUNT(*)
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                    AND accountants.deleted_at IS NULL
                INNER JOIN bank_accounts ba ON ba.id = boletos.bank_account_id
                    AND ba.tenant_id = boletos.tenant_id
                INNER JOIN bank_branches bb ON bb.id = ba.branch_id
                    AND bb.tenant_id = boletos.tenant_id
                INNER JOIN banks bk ON bk.id = bb.bank_id
                    AND bk.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $febraban = (string) ($filters['bank_febraban'] ?? '');
        if ($febraban !== '') {
            $sql .= ' AND bk.code_febraban = :febraban_filter';
            $params['febraban_filter'] = $febraban;
        }

        if (($filters['status'] ?? '') !== '' && !in_array((string) $filters['status'], ['open', 'partial'], true)) {
            return 0;
        }

        if (($filters['status'] ?? '') !== '') {
            $sql .= ' AND boletos.status = :status';
            $params['status'] = (string) $filters['status'];
        } else {
            $sql .= ' AND boletos.status IN ("open", "partial")';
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

        if ((int) ($filters['city_id'] ?? 0) > 0) {
            $sql .= ' AND companies.city_id = :city_id';
            $params['city_id'] = (int) $filters['city_id'];
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function toolsPrintBatches(): void
    {
        $user = $this->requireView(true);
        if ($user === null) {
            return;
        }

        try {
            $tenantId = $this->tenantId($user);
            $filters = $this->toolFilters($_GET);
            $scopeHash = $this->toolPrintScopeHash($filters);
            $plan = $this->toolPrintTotals($tenantId, $filters);
            $total = (int) $plan['total'];
            $batchSize = self::TOOL_PRINT_LIMIT;
            $batchCount = $this->toolPrintBatchCount($total);
            $marks = [];
            foreach ((new BoletoPrintBatchRepository())->marksForScope($tenantId, $scopeHash) as $mark) {
                $marks[(int) $mark['batch_index']] = $mark;
            }

            $dispatchPlanner = new BoletoDispatchBatchService();
            $batches = [];
            for ($index = 0; $index < $batchCount; $index++) {
                $itemCount = min($batchSize, $total - ($index * $batchSize));
                $mark = $marks[$index] ?? null;
                $sliceItems = $this->toolPrintItemsForBatch($tenantId, $filters, $index);
                $accountant = $dispatchPlanner->summarizeAccountantSlice($sliceItems);
                $batches[] = [
                    'batch_index' => $index,
                    'label' => sprintf('%d / %d', $index + 1, $batchCount),
                    'item_count' => $itemCount,
                    'accountant_id' => (int) $accountant['accountant_id'],
                    'accountant_name' => (string) $accountant['accountant_name'],
                    'accountant_mixed' => !empty($accountant['accountant_mixed']),
                    'printed' => $mark !== null,
                    'printed_at' => $mark['printed_at'] ?? null,
                ];
            }

            $printedCount = count(array_filter($batches, static fn (array $row): bool => !empty($row['printed'])));

            $this->respond(true, [
                'scope_hash' => $scopeHash,
                'batch_size' => $batchSize,
                'total_items' => $total,
                'batch_count' => $batchCount,
                'printed_batch_count' => $printedCount,
                'scan_capped' => (bool) ($plan['scan_capped'] ?? false),
                'scan_limit' => $plan['scan_limit'],
                'batches' => $batches,
                'filters' => $filters,
            ], $total > 0 ? 'Plano de impressão em lotes carregado.' : 'Nenhum boleto imprimível para os filtros atuais.');
        } catch (\Throwable $exception) {
            Logger::write('Erro ao montar plano de impressão em lotes', 'ERROR', [
                'tenant_id' => $this->tenantId($user),
                'message' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível montar o plano de impressão em lotes.', 500);
        }
    }

    public function toolsPrintBatchMark(): void
    {
        $user = $this->requireView(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $filters = $this->toolFilters($payload);
        $expectedHash = $this->toolPrintScopeHash($filters);
        $scopeHash = preg_replace('/[^a-f0-9]/', '', mb_strtolower((string) ($payload['scope_hash'] ?? ''))) ?? '';
        if (strlen($scopeHash) !== 64 || !hash_equals($expectedHash, $scopeHash)) {
            $this->respond(false, [], 'Os filtros mudaram. Recarregue o plano de impressão.', 422);
            return;
        }

        $batchIndex = max(0, (int) ($payload['batch_index'] ?? -1));
        $plan = $this->toolPrintTotals($tenantId, $filters);
        $batchCount = $this->toolPrintBatchCount((int) $plan['total']);
        if ($batchIndex >= $batchCount) {
            $this->respond(false, [], 'Lote de impressão inválido.', 422);
            return;
        }

        $itemCount = min(self::TOOL_PRINT_LIMIT, (int) $plan['total'] - ($batchIndex * self::TOOL_PRINT_LIMIT));
        (new BoletoPrintBatchRepository())->markPrinted(
            $tenantId,
            $scopeHash,
            $batchIndex,
            (int) ($user['id'] ?? 0),
            max(0, $itemCount)
        );

        $this->auditLog('BOLETO_BATCH_PRINT_MARKED', 'boletos', null, [], [
            'scope_hash' => $scopeHash,
            'batch_index' => $batchIndex,
            'item_count' => $itemCount,
            'filters' => $filters,
        ], $tenantId);

        $this->respond(true, [
            'batch_index' => $batchIndex,
            'printed' => true,
        ], 'Lote marcado como impresso.');
    }

    public function toolsPrintBatchClearMarks(): void
    {
        $user = $this->requireView(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $filters = $this->toolFilters($payload);
        $expectedHash = $this->toolPrintScopeHash($filters);
        $scopeHash = preg_replace('/[^a-f0-9]/', '', mb_strtolower((string) ($payload['scope_hash'] ?? ''))) ?? '';
        if (strlen($scopeHash) !== 64 || !hash_equals($expectedHash, $scopeHash)) {
            $this->respond(false, [], 'Os filtros mudaram. Recarregue o plano de impressão.', 422);
            return;
        }

        $removed = (new BoletoPrintBatchRepository())->clearScope($tenantId, $scopeHash);
        $this->auditLog('BOLETO_BATCH_PRINT_MARKS_CLEARED', 'boletos', null, [], [
            'scope_hash' => $scopeHash,
            'removed' => $removed,
            'filters' => $filters,
        ], $tenantId);

        $this->respond(true, ['removed' => $removed], 'Marcações de impressão removidas para este conjunto de filtros.');
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function toolPrintEmptyMessage(array $filters): string
    {
        return match ((string) ($filters['email_delivery'] ?? '')) {
            'without_email' => 'Nenhum boleto em aberto/parcial sem e-mail elegível para envio foi encontrado nos filtros atuais.',
            'with_email' => 'Nenhum boleto em aberto/parcial com e-mail elegível para envio foi encontrado nos filtros atuais.',
            default => 'Nenhum boleto em aberto/parcial foi encontrado para os filtros atuais.',
        };
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    private function toolBoletoItems(
        int $tenantId,
        array $filters,
        bool $forPrint,
        int $limit = self::TOOL_PRINT_LIMIT,
        int $offset = 0
    ): array {
        $limit = max(1, min(self::TOOL_PRINT_SCAN_LIMIT, $limit));
        $offset = max(0, $offset);
        $sql = 'SELECT boletos.id, boletos.protocol, boletos.status, boletos.amount_paid,
                    boletos.bank_registration_method, boletos.exercise_year,
                    companies.razao_social, companies.cnpj,
                    companies.email_1, companies.email_2, companies.email_3,
                    accountants.id AS accountant_id, accountants.status AS accountant_status,
                    accountants.email AS accountant_general_email,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ",")
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                       AND ac.email IS NOT NULL
                       AND ac.email <> "") AS accountant_contact_emails,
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
                    AND accountants.deleted_at IS NULL
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                INNER JOIN bank_accounts ba ON ba.id = boletos.bank_account_id
                    AND ba.tenant_id = boletos.tenant_id
                INNER JOIN bank_branches bb ON bb.id = ba.branch_id
                    AND bb.tenant_id = boletos.tenant_id
                INNER JOIN banks bk ON bk.id = bb.bank_id
                    AND bk.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $febraban = (string) ($filters['bank_febraban'] ?? '');
        if ($febraban !== '') {
            $sql .= ' AND bk.code_febraban = :febraban_filter';
            $params['febraban_filter'] = $febraban;
        }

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

        if ((int) ($filters['city_id'] ?? 0) > 0) {
            $sql .= ' AND companies.city_id = :city_id';
            $params['city_id'] = (int) $filters['city_id'];
        }

        $orderBy = match ((string) ($filters['print_order'] ?? 'city_accountant_company')) {
            'city_company' => 'cities.name ASC, companies.razao_social ASC',
            'accountant_company' => 'accountants.name ASC, companies.razao_social ASC',
            'company' => 'companies.razao_social ASC',
            default => 'cities.name ASC, accountants.name ASC, companies.razao_social ASC',
        };

        $sql .= ' ORDER BY ' . $orderBy . ', boletos.id ASC LIMIT :tool_limit OFFSET :tool_offset';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':tool_limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':tool_offset', $offset, PDO::PARAM_INT);
        $statement->execute();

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
        return (new BoletoLookupRepository())->find($id, $tenantId);
    }

    /** @param array<string, mixed> $boleto */
    private function boletoRemovedFromPlatform(array $boleto): bool
    {
        $deletedAt = $boleto['deleted_at'] ?? null;

        return $deletedAt !== null && (string) $deletedAt !== '';
    }

    private function isApiRegisteredBoleto(array $boleto): bool
    {
        return (string) ($boleto['bank_registration_method'] ?? '') === 'api';
    }

    private function fetchCnabAccount(int $id, int $tenantId, bool $lock = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $sql = 'SELECT bank_accounts.id, bank_accounts.tenant_id,
                    bank_accounts.number AS account_number,
                    bank_accounts.digit AS account_digit,
                    bank_accounts.agreement_code, bank_accounts.sicoob_contract,
                    bank_accounts.wallet_code, bank_accounts.wallet_variation,
                    bank_accounts.next_batch_number,
                    bank_accounts.next_boleto_number, bank_accounts.status,
                    bank_accounts.account_type, bank_accounts.boleto_registration_enabled,
                    bank_accounts.bolepix_enabled, bank_accounts.pix_key, bank_accounts.pix_key_type,
                    bank_accounts.pix_expiration_seconds,
                    bank_accounts.caixa_sitcs_enabled, bank_accounts.caixa_sitcs_entity_type,
                    bank_accounts.caixa_sitcs_union_code_5, bank_accounts.caixa_sitcs_union_digit,
                    bank_accounts.caixa_sitcs_payment_type,
                    bank_accounts.caixa_sitcs_min_amount, bank_accounts.caixa_sitcs_max_amount,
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
                    CASE
                        WHEN boletos.nosso_numero IS NOT NULL AND boletos.nosso_numero <> "" THEN boletos.nosso_numero
                        WHEN cnab_remittance_items.nosso_numero REGEXP "^0+$" THEN ""
                        ELSE cnab_remittance_items.nosso_numero
                    END AS nosso_numero,
                    cnab_remittance_items.amount,
                    cnab_remittance_items.due_date,
                    cnab_remittance_items.status AS item_status,
                    CASE
                        WHEN boletos.bank_registration_method = "caixa_sitcs"
                         AND (boletos.nosso_numero IS NULL OR boletos.nosso_numero = "")
                        THEN 1
                        ELSE 0
                    END AS awaiting_sitcs_confirmation,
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
        return (new BoletoLookupRepository())->secondCopy($id, $tenantId);
    }

    /**
     * @return array{base_amount: float, fine_amount: float, interest_amount: float, total_amount: float, days_late: int}
     */
    private function paymentCharges(array $boleto, string $paidAt, int $tenantId): array
    {
        $typeRules = $this->fetchChargeRules((int) $boleto['contribution_type_id'], $tenantId);

        return (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($paidAt),
            (float) $typeRules['fine_percent'],
            (float) $typeRules['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );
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
                (int) $boleto['exercise_year'],
                (int) ($boleto['contribution_rate_id'] ?? 0)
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

    /**
     * @param array<string, mixed> $type
     */
    private function validateBankingReadinessForGeneration(int $tenantId, array $type, string $registrationMode): ?string
    {
        $bankAccountId = (int) ($type['bank_account_id'] ?? 0);
        $account = $this->fetchCnabAccount($bankAccountId, $tenantId);

        if ($account === null) {
            return 'Conta bancária ativa não encontrada para este tipo de contribuição.';
        }

        if (!$this->canRegisterBoletosWithAccount($account)) {
            return 'A conta bancária deste tipo está marcada como sem registro bancário. Ajuste a conta em Cadastros Base > Contas Bancárias antes de gerar boletos.';
        }

        if ($registrationMode === 'cnab') {
            try {
                $provider = ProviderFactory::forCnab($account);
                $provider->validateRemittanceAccount($account);
                return null;
            } catch (Throwable $exception) {
                return 'Esta conta não está pronta para remessa CNAB: ' . $exception->getMessage();
            }
        }

        $febraban = BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? ''));
        $expectedProvider = BankProviderRegistry::apiProviderForFebraban($febraban);

        if ($expectedProvider === null) {
            return sprintf(
                'O banco FEBRABAN %s não possui registro por API configurável. Se houver CNAB para este banco, escolha a opção de remessa CNAB.',
                $febraban
            );
        }

        $credentials = $this->fetchBankApiCredentialForGeneration($bankAccountId);
        if ($credentials === null) {
            return sprintf(
                'Não é possível gerar boletos por API. Configure as credenciais %s em Configurações > Integrações Bancárias ou escolha geração para remessa CNAB quando aplicável.',
                BankProviderRegistry::providerLabel($expectedProvider)
            );
        }

        if ((string) ($credentials['provider'] ?? '') !== $expectedProvider) {
            return sprintf(
                'A credencial bancária da conta está como %s, mas o banco FEBRABAN %s exige %s.',
                (string) ($credentials['provider'] ?? 'não informado'),
                $febraban,
                BankProviderRegistry::providerLabel($expectedProvider)
            );
        }

        $status = (string) ($credentials['status'] ?? '');
        if (!in_array($status, ['configured', 'testing', 'active'], true)) {
            return sprintf(
                'A credencial %s não está ativa para geração. Status atual: %s. Revise Configurações > Integrações Bancárias.',
                BankProviderRegistry::providerLabel($expectedProvider),
                $status !== '' ? $status : 'não informado'
            );
        }

        return null;
    }

    /** @param array<string, mixed> $type */
    private function requiresSicoobPayerValidation(int $tenantId, array $type): bool
    {
        $bankAccountId = (int) ($type['bank_account_id'] ?? 0);
        $account = $this->fetchCnabAccount($bankAccountId, $tenantId);
        if ($account === null) {
            return false;
        }

        $febraban = BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? ''));
        if ($febraban !== BankProviderRegistry::FEBRABAN_SICOOB) {
            return false;
        }

        $credentials = $this->fetchBankApiCredentialForGeneration($bankAccountId);

        return $credentials !== null
            && (string) ($credentials['provider'] ?? '') === BankProviderRegistry::PROVIDER_SICOOB_API;
    }

    /**
     * @param array<int, array<string, mixed>> $companies
     * @return list<array{company_id:int,razao_social:string,cnpj:string,issues:list<array{code:string,label:string,field:string}>}>
     */
    private function invalidSicoobPayers(array $companies): array
    {
        $readiness = new CompanyBankingReadinessService();
        $invalid = [];

        foreach ($companies as $company) {
            $issues = $readiness->validateSicoobBoletoPayer($company);
            if ($issues === []) {
                continue;
            }

            $invalid[] = [
                'company_id' => (int) ($company['id'] ?? 0),
                'razao_social' => (string) ($company['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($company['cnpj'] ?? '')),
                'issues' => $issues,
            ];
        }

        return $invalid;
    }

    /**
     * @param list<array{company_id:int,razao_social:string,cnpj:string,issues:list<array<string,mixed>>}> $invalidCompanies
     * @return list<array{company_id:int,razao_social:string,cnpj:string,issues:list<array<string,mixed>>}>
     */
    private function formatEligibilityInvalidCompanies(array $invalidCompanies): array
    {
        return array_map(static function (array $company): array {
            $company['cnpj'] = DataMasker::maskDocument((string) ($company['cnpj'] ?? ''));
            $company['issues'] = array_map(static function (array $issue): array {
                return array_filter([
                    'code' => (string) ($issue['code'] ?? ''),
                    'label' => (string) ($issue['label'] ?? 'Pendência cadastral'),
                    'field' => (string) ($issue['field'] ?? ''),
                    'flag' => (string) ($issue['flag'] ?? ''),
                    'bank_code' => (string) ($issue['bank_code'] ?? ''),
                ], static fn ($value): bool => $value !== '');
            }, $company['issues'] ?? []);

            return $company;
        }, $invalidCompanies);
    }

    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $companies
     * @return array{
     *     valid_company_ids:list<int>,
     *     valid_count:int,
     *     invalid_companies:list<array{company_id:int,razao_social:string,cnpj:string,issues:list<array<string,mixed>>}>
     * }
     */
    private function sitcsGenerationEligibility(
        int $tenantId,
        array $type,
        array $account,
        int $contributionTypeId,
        int $exerciseYear,
        string $dueDate,
        array $companies
    ): array {
        $pdo = Database::getInstance()->getConnection();
        $calculator = new CalculationService();
        $repository = new BoletoGenerationRepository();
        $eligibility = new BankingEligibilityService();
        $issuesByCompany = [];
        $candidateCompanies = [];
        $validCompanyIds = [];

        foreach ($companies as $company) {
            $companyId = (int) ($company['id'] ?? 0);
            if ($companyId <= 0) {
                continue;
            }

            $calculation = $calculator->calculate($companyId, $contributionTypeId, $exerciseYear, $pdo, $tenantId);
            if ($calculation === null) {
                continue;
            }

            $rateId = (int) ($calculation['rate']['id'] ?? 0);
            if ($rateId <= 0 || $repository->hasExistingBoleto($tenantId, $companyId, $contributionTypeId, $exerciseYear, $rateId, (int) $type['bank_account_id'])) {
                continue;
            }

            $candidateCompanies[] = $company;
            $issues = $eligibility->validate(
                BankingEligibilityService::PROVIDER_CAIXA_SITCS,
                $company,
                $account,
                $exerciseYear,
                $dueDate,
                $calculation
            );
            $issuesByCompany[$companyId] = $issues;
            if ($issues === []) {
                $validCompanyIds[] = $companyId;
            }
        }

        $eligibility->syncQualityFlags($pdo, $tenantId, BankingEligibilityService::PROVIDER_CAIXA_SITCS, $candidateCompanies, $issuesByCompany);

        return [
            'valid_company_ids' => $validCompanyIds,
            'valid_count' => count($validCompanyIds),
            'invalid_companies' => $this->formatEligibilityInvalidCompanies($eligibility->invalidCompanies($candidateCompanies, $issuesByCompany)),
        ];
    }

    /**
     * @param array<string, mixed> $type
     * @param array<int, array<string, mixed>> $companies
     * @return array<int, array<string, mixed>>
     */
    private function companiesRequiringBankRegistrationValidation(
        int $tenantId,
        array $type,
        int $contributionTypeId,
        int $exerciseYear,
        array $companies
    ): array {
        $pdo = Database::getInstance()->getConnection();
        $calculator = new CalculationService();
        $repository = new BoletoGenerationRepository();
        $bankAccountId = (int) ($type['bank_account_id'] ?? 0);
        $candidates = [];

        foreach ($companies as $company) {
            $calculation = $calculator->calculate((int) $company['id'], $contributionTypeId, $exerciseYear, $pdo, $tenantId);
            if ($calculation === null) {
                continue;
            }

            $rateId = (int) ($calculation['rate']['id'] ?? 0);
            if ($rateId <= 0 || $repository->hasExistingBoleto($tenantId, (int) $company['id'], $contributionTypeId, $exerciseYear, $rateId, $bankAccountId)) {
                continue;
            }

            $candidates[] = $company;
        }

        return $candidates;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchBankApiCredentialForGeneration(int $bankAccountId): ?array
    {
        if ($bankAccountId <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT provider, status
             FROM bank_api_credentials
             WHERE bank_account_id = :bank_account_id
             LIMIT 1'
        );
        $statement->execute(['bank_account_id' => $bankAccountId]);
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

    private function processSitcsLogItems(array $items, int $returnFileId, int $tenantId, int $bankAccountId, PDO $pdo): array
    {
        $summary = [
            'total_items' => 0,
            'total_divergent' => 0,
            'total_ignored' => 0,
        ];

        foreach ($items as $item) {
            $summary['total_items']++;
            $boleto = $this->findBoletoForReturn(
                $tenantId,
                (string) ($item['nosso_numero'] ?? ''),
                (string) ($item['protocol'] ?? ''),
                (string) ($item['company_identifier'] ?? '')
            );
            $accepted = !empty($item['accepted']);
            $status = $accepted ? 'ignored' : 'divergent';
            $message = $accepted
                ? 'Guia SITCS aceita na pré-crítica Caixa. Aguarde retorno D+1 para confirmação/liquidação.'
                : 'Guia SITCS rejeitada na pré-crítica Caixa: ' . (string) ($item['occurrence_description'] ?? 'rejeição não informada');

            if ($boleto !== null && (int) ($boleto['bank_account_id'] ?? 0) !== $bankAccountId) {
                $status = 'divergent';
                $message = 'Guia localizada pertence a outra conta bancária.';
            }

            if ($boleto !== null && $this->boletoRemovedFromPlatform($boleto)) {
                $status = 'ignored';
                $message = 'Boleto removido da plataforma; título no banco não foi alterado.';
            } elseif ($accepted && $status === 'ignored' && $boleto !== null) {
                $this->registerSitcsNossoNumero($boleto, (string) ($item['nosso_numero'] ?? ''), $tenantId, $pdo);
            }

            $this->insertReturnItem($returnFileId, $tenantId, $boleto, $item, $status, $message, $pdo);
            $summary[$status === 'ignored' ? 'total_ignored' : 'total_divergent']++;
        }

        return $summary;
    }

    private function applyReturnItem(array $item, int $returnFileId, int $tenantId, int $bankAccountId, PDO $pdo): string
    {
        $nossoNumero = (string) ($item['nosso_numero'] ?? '');
        $protocol = trim((string) ($item['protocol'] ?? ''));
        $companyIdentifier = trim((string) ($item['company_identifier'] ?? ''));
        $paidAmount = round((float) ($item['paid_amount'] ?? 0), 2);
        $netCreditAmount = $this->nullableMoney($item['net_credit_amount'] ?? null);
        $distributionAmount = $netCreditAmount !== null
            ? round(max(0.0, $paidAmount - $netCreditAmount), 2)
            : round((float) ($item['distribution_amount'] ?? 0), 2);
        $paidAt = trim((string) ($item['paid_at'] ?? ''));
        $boleto = $this->findBoletoForReturn($tenantId, $nossoNumero, $protocol, $companyIdentifier);
        $occurrenceCode = (string) ($item['occurrence_code'] ?? '');
        $status = 'divergent';
        $message = '';
        $instructionResult = null;

        if ($nossoNumero === '' && $protocol === '' && $companyIdentifier === '') {
            $message = 'Retorno sem Nosso Número, protocolo ou identificador interno da guia.';
        } elseif ($boleto === null) {
            $message = 'Boleto não localizado pelo nosso número/protocolo.';
        } elseif ((int) $boleto['bank_account_id'] !== $bankAccountId) {
            $message = 'Boleto localizado pertence a outra conta bancária.';
        } elseif ($this->boletoRemovedFromPlatform($boleto)) {
            $status = 'ignored';
            $message = 'Boleto removido da plataforma; baixa não aplicada e o título no banco não foi alterado.';
        } elseif (in_array($occurrenceCode, ['02', '03'], true)) {
            $status = $occurrenceCode === '02' ? 'ignored' : 'divergent';
            if ($occurrenceCode === '02') {
                $this->registerSitcsNossoNumero($boleto, $nossoNumero, $tenantId, $pdo);
                $message = 'Entrada confirmada pela Caixa. Nosso Número oficial registrado; boleto aguarda liquidação.';
            } else {
                $description = trim((string) ($item['occurrence_description'] ?? ''));
                $message = $description !== ''
                    ? $description
                    : 'Entrada rejeitada pela Caixa.';
            }
        } elseif (($pendingInstruction = $this->fetchPendingInstructionForBoleto((int) $boleto['id'], $tenantId)) !== null) {
            $status = 'ignored';
            $instructionResult = in_array($occurrenceCode, ['09', '10'], true) ? 'confirmed' : 'rejected';
            $message = $instructionResult === 'confirmed'
                ? 'Instrução bancária confirmada pelo retorno.'
                : 'Instrução bancária rejeitada/sem confirmação pelo retorno.';
        } elseif ($paidAmount <= 0 || !$this->validDate($paidAt)) {
            $message = 'Valor pago ou data de pagamento inválidos.';
        } elseif (in_array((string) $boleto['status'], ['cancelled', 'voided'], true)) {
            $message = (string) $boleto['status'] === 'voided'
                ? 'Boleto desconsiderado não recebe baixa automática.'
                : 'Boleto cancelado não recebe baixa automática.';
        } elseif ((string) $boleto['status'] === 'paid') {
            $status = 'ignored';
            $message = 'Boleto já estava quitado.';
        } else {
            if ((string) ($boleto['bank_registration_method'] ?? '') === 'caixa_sitcs') {
                $this->registerSitcsNossoNumero($boleto, $nossoNumero, $tenantId, $pdo);
            }

            $status = $this->applyBankPayment(
                $boleto,
                $paidAmount,
                $paidAt,
                $returnFileId,
                $tenantId,
                $pdo,
                $occurrenceCode,
                $netCreditAmount,
                $distributionAmount
            );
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

    private function applyBankPayment(
        array $boleto,
        float $paidAmount,
        string $paidAt,
        int $returnFileId,
        int $tenantId,
        PDO $pdo,
        string $occurrenceCode = '',
        ?float $sitcsNetCreditAmount = null,
        float $sitcsDistributionAmount = 0.0
    ): string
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
        $isSitcsLiquidation = (string) ($boleto['bank_registration_method'] ?? '') === 'caixa_sitcs'
            && in_array($occurrenceCode, ['06', '17'], true);
        $sitcsNetCreditAmount = $isSitcsLiquidation ? $sitcsNetCreditAmount : null;
        $sitcsDistributionAmount = $isSitcsLiquidation
            ? round(max(0.0, $sitcsDistributionAmount), 2)
            : 0.0;
        $newStatus = $isSitcsLiquidation || $totalPaid >= (float) $charges['total_amount'] ? 'paid' : 'partial';

        $pdo->prepare(
            'UPDATE boletos
             SET amount_paid = :amount_paid,
                 sitcs_net_credit_amount = :sitcs_net_credit_amount,
                 sitcs_distribution_amount = :sitcs_distribution_amount,
                 paid_at = :paid_at, payment_source = "bank_return",
                 payment_notes = :payment_notes, status = :status,
                 fine_amount = :fine_amount, interest_amount = :interest_amount,
                 total_due_amount = :total_due_amount, days_late = :days_late,
                 bank_fee = COALESCE(NULLIF(boletos.bank_fee, 0), (SELECT boleto_fee FROM bank_accounts ba WHERE ba.id = boletos.bank_account_id AND ba.tenant_id = boletos.tenant_id LIMIT 1)),
                 charges_calculated_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
        )->execute([
            'amount_paid' => $totalPaid,
            'sitcs_net_credit_amount' => $sitcsNetCreditAmount,
            'sitcs_distribution_amount' => $sitcsDistributionAmount,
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
                 WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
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
                 paid_amount, gross_paid_amount, net_credit_amount, distribution_amount,
                 paid_at, occurrence_code, occurrence_description, status, message,
                 resolution_status)
             VALUES
                (:tenant_id, :return_file_id, :boleto_id, :nosso_numero, :protocol,
                 :paid_amount, :gross_paid_amount, :net_credit_amount, :distribution_amount,
                 :paid_at, :occurrence_code, :occurrence_description, :status, :message,
                 :resolution_status)'
        )->execute([
            'tenant_id' => $tenantId,
            'return_file_id' => $returnFileId,
            'boleto_id' => $boleto !== null ? (int) $boleto['id'] : null,
            'nosso_numero' => (string) ($item['nosso_numero'] ?? ''),
            'protocol' => trim((string) ($item['protocol'] ?? '')) !== '' ? trim((string) $item['protocol']) : null,
            'paid_amount' => round((float) ($item['paid_amount'] ?? 0), 2),
            'gross_paid_amount' => isset($item['gross_paid_amount'])
                ? round((float) $item['gross_paid_amount'], 2)
                : round((float) ($item['paid_amount'] ?? 0), 2),
            'net_credit_amount' => $this->nullableMoney($item['net_credit_amount'] ?? null),
            'distribution_amount' => round((float) ($item['distribution_amount'] ?? 0), 2),
            'paid_at' => $this->validDate((string) ($item['paid_at'] ?? '')) ? (string) $item['paid_at'] : null,
            'occurrence_code' => (string) ($item['occurrence_code'] ?? ''),
            'occurrence_description' => (string) ($item['occurrence_description'] ?? ''),
            'status' => $status,
            'message' => mb_substr($message, 0, 255),
            'resolution_status' => $resolutionStatus,
        ]);

        return (int) $pdo->lastInsertId();
    }

    private function findBoletoForReturn(int $tenantId, string $nossoNumero, string $protocol = '', string $companyIdentifier = ''): ?array
    {
        $nossoNumero = $this->normalizeReturnNossoNumero($nossoNumero);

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

        if ($companyIdentifier !== '') {
            $boleto = $this->findBoletoForSitcsCompanyIdentifier($tenantId, $companyIdentifier);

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

    private function findBoletoForSitcsCompanyIdentifier(int $tenantId, string $companyIdentifier): ?array
    {
        if (!preg_match('/^0*(\d+)\/0*(\d+)\/0*(\d+)$/', trim($companyIdentifier), $matches)) {
            return null;
        }

        return $this->findSingleBoletoForReturn($tenantId, 'boletos.id = :boleto_id AND boletos.company_id = :company_id AND boletos.exercise_year = :exercise_year', [
            'tenant_id' => $tenantId,
            'boleto_id' => (int) $matches[1],
            'company_id' => (int) $matches[2],
            'exercise_year' => (int) $matches[3],
        ]);
    }

    private function normalizeReturnNossoNumero(string $nossoNumero): string
    {
        $digits = preg_replace('/\D+/', '', $nossoNumero) ?? '';
        $normalized = ltrim($digits, '0');

        return $normalized !== '' ? $normalized : '';
    }

    private function registerSitcsNossoNumero(array $boleto, string $nossoNumero, int $tenantId, PDO $pdo): void
    {
        $nossoNumero = $this->normalizeReturnNossoNumero($nossoNumero);

        if ($nossoNumero === '') {
            return;
        }

        $existingNossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
        $barcode = $this->sitcsBarcodeForBoleto($boleto, $nossoNumero, $tenantId, $pdo);

        if ($existingNossoNumero === '') {
            $pdo->prepare(
                'UPDATE boletos
                 SET nosso_numero = :nosso_numero,
                     bank_registration_method = "caixa_sitcs",
                     codigo_barras = COALESCE(NULLIF(codigo_barras, ""), :codigo_barras),
                     linha_digitavel = COALESCE(NULLIF(linha_digitavel, ""), :linha_digitavel)
                 WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
            )->execute([
                'nosso_numero' => $nossoNumero,
                'codigo_barras' => $barcode['codigo_barras'],
                'linha_digitavel' => $barcode['linha_digitavel'],
                'id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
            ]);
        } elseif (
            ((string) ($boleto['codigo_barras'] ?? '') === '' || (string) ($boleto['linha_digitavel'] ?? '') === '')
            && $barcode['codigo_barras'] !== ''
            && $barcode['linha_digitavel'] !== ''
        ) {
            $pdo->prepare(
                'UPDATE boletos
                 SET codigo_barras = COALESCE(NULLIF(codigo_barras, ""), :codigo_barras),
                     linha_digitavel = COALESCE(NULLIF(linha_digitavel, ""), :linha_digitavel)
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'codigo_barras' => $barcode['codigo_barras'],
                'linha_digitavel' => $barcode['linha_digitavel'],
                'id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
            ]);
        }

        $pdo->prepare(
            'UPDATE cnab_remittance_items
             SET nosso_numero = :nosso_numero
             WHERE boleto_id = :boleto_id
                AND tenant_id = :tenant_id
                AND (nosso_numero IS NULL OR nosso_numero = "" OR nosso_numero REGEXP "^0+$")'
        )->execute([
            'nosso_numero' => $nossoNumero,
            'boleto_id' => (int) $boleto['id'],
            'tenant_id' => $tenantId,
        ]);
    }

    private function maxSitcsNossoNumeroForAccount(int $tenantId, int $bankAccountId, PDO $pdo): ?string
    {
        $max = -1;
        $maxLabel = null;

        $consume = static function (?string $raw) use (&$max, &$maxLabel): void {
            $digits = preg_replace('/\D/', '', trim((string) $raw)) ?? '';
            if ($digits === '' || preg_match('/^0+$/', $digits) === 1 || strlen($digits) > 15) {
                return;
            }
            $value = (int) $digits;
            if ($value > $max) {
                $max = $value;
                $maxLabel = ltrim($digits, '0');
                if ($maxLabel === '') {
                    $maxLabel = '0';
                }
            }
        };

        $statement = $pdo->prepare(
            'SELECT nosso_numero FROM boletos
             WHERE tenant_id = :tenant_id AND bank_account_id = :bank_account_id
               AND deleted_at IS NULL
               AND nosso_numero IS NOT NULL AND TRIM(nosso_numero) <> ""'
        );
        $statement->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $consume((string) ($row['nosso_numero'] ?? ''));
        }

        $statement = $pdo->prepare(
            'SELECT ri.nosso_numero
             FROM cnab_remittance_items ri
             INNER JOIN cnab_remittance_files rf
                     ON rf.id = ri.remittance_file_id AND rf.tenant_id = ri.tenant_id
             WHERE ri.tenant_id = :tenant_id
               AND rf.bank_account_id = :bank_account_id
               AND ri.nosso_numero IS NOT NULL AND TRIM(ri.nosso_numero) <> ""'
        );
        $statement->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $consume((string) ($row['nosso_numero'] ?? ''));
        }

        return $maxLabel;
    }

    private function incrementSitcsNossoNumeroString(?string $last): string
    {
        if ($last === null) {
            return '1';
        }

        $digits = preg_replace('/\D/', '', $last) ?? '';
        if ($digits === '') {
            return '1';
        }

        $next = (int) $digits + 1;
        if ($next > 999999999999999) {
            return '1';
        }

        return (string) $next;
    }

    /**
     * @param array<string, mixed> $boleto
     */
    private function isCaixaSitcsGuia(array $boleto, PDO $pdo, int $tenantId): bool
    {
        $method = (string) ($boleto['bank_registration_method'] ?? '');
        if ($method === 'api') {
            return false;
        }
        if ($method === 'caixa_sitcs') {
            return true;
        }

        $bankAccountId = (int) ($boleto['bank_account_id'] ?? 0);
        if ($bankAccountId <= 0) {
            return false;
        }

        $statement = $pdo->prepare(
            'SELECT caixa_sitcs_enabled
             FROM bank_accounts
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false && (int) ($row['caixa_sitcs_enabled'] ?? 0) === 1;
    }

    /**
     * @param array<string, mixed> $boleto
     * @return array{codigo_barras:string, linha_digitavel:string}
     */
    private function sitcsBarcodeForBoleto(array $boleto, string $nossoNumero, int $tenantId, PDO $pdo): array
    {
        $statement = $pdo->prepare(
            'SELECT agreement_code
             FROM bank_accounts
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => (int) ($boleto['bank_account_id'] ?? 0),
            'tenant_id' => $tenantId,
        ]);
        $account = $statement->fetch(PDO::FETCH_ASSOC);

        if ($account === false) {
            return ['codigo_barras' => '', 'linha_digitavel' => ''];
        }

        return (new CaixaSitcsBarcodeService())->calculate(
            (string) ($account['agreement_code'] ?? ''),
            $nossoNumero,
            (string) ($boleto['due_date'] ?? ''),
            (float) ($boleto['amount_original'] ?? $boleto['total_due_amount'] ?? 0)
        );
    }

    // $limit=0 mantém o comportamento original (sem teto) — usado pelo fluxo de geração de
    // remessa, que precisa de TODOS os boletos selecionados/elegíveis, nunca só uma página.
    // Paginação só é aplicada quando quem chama (a tela de listagem) passa $limit>0.
    private function eligibleRemittanceBoletos(
        int $tenantId,
        int $bankAccountId,
        array $boletoIds = [],
        bool $lock = false,
        int $limit = 0,
        int $offset = 0,
        ?int $exerciseYear = null
    ): array {
        $params = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
        ];
        $idClause = '';
        $yearClause = '';

        if ($boletoIds !== []) {
            $placeholders = [];
            foreach ($boletoIds as $index => $boletoId) {
                $key = 'boleto_id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $boletoId;
            }
            $idClause = ' AND boletos.id IN (' . implode(',', $placeholders) . ')';
        }

        $minExerciseYear = (new BoletoRemittanceScope())->minExerciseYear($tenantId);
        $params['min_remittance_exercise_year'] = $minExerciseYear;

        if ($exerciseYear !== null) {
            $yearClause = ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $exerciseYear;
        }

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.company_id, boletos.exercise_year,
                    boletos.created_at, boletos.nosso_numero,
                    companies.razao_social, companies.cnpj, companies.address, companies.number,
                    companies.complement, companies.district, companies.zip_code,
                    companies.capital_social,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code AS activity_code,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN cities ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                LEFT JOIN activities ON activities.id = companies.main_activity_id
                    AND activities.tenant_id = companies.tenant_id
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                LEFT JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.deleted_at IS NULL
                    AND boletos.status = "open"
                    AND boletos.exercise_year >= :min_remittance_exercise_year
                    AND boletos.nosso_numero IS NULL
                    AND cnab_remittance_items.id IS NULL'
                . $idClause . $yearClause .
                ' ORDER BY boletos.due_date ASC, boletos.id ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        if ($limit > 0) {
            $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
            $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $account
     * @param list<array<string, mixed>> $boletos
     * @return array{
     *     valid_boletos:list<array<string, mixed>>,
     *     invalid_boletos:list<array{boleto_id:int,company_id:int,razao_social:string,cnpj:string,issues:list<array<string,mixed>>}>
     * }
     */
    private function splitSitcsRemittanceEligibility(int $tenantId, array $account, array $boletos): array
    {
        $eligibility = new BankingEligibilityService();
        $valid = [];
        $invalid = [];
        $issuesByCompany = [];

        foreach ($boletos as $boleto) {
            $companyId = (int) ($boleto['company_id'] ?? 0);
            $issues = $eligibility->validate(
                BankingEligibilityService::PROVIDER_CAIXA_SITCS,
                $boleto,
                $account,
                (int) ($boleto['exercise_year'] ?? 0),
                (string) ($boleto['due_date'] ?? ''),
                ['amount' => (float) ($boleto['amount_original'] ?? 0)]
            );
            $issuesByCompany[$companyId] = $issues;

            if ($issues === []) {
                $valid[] = $boleto;
                continue;
            }

            $invalid[] = [
                'boleto_id' => (int) ($boleto['id'] ?? 0),
                'company_id' => $companyId,
                'razao_social' => (string) ($boleto['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($boleto['cnpj'] ?? '')),
                'issues' => array_map(static function (array $issue): array {
                    return array_filter([
                        'code' => (string) ($issue['code'] ?? ''),
                        'label' => (string) ($issue['label'] ?? 'Pendência cadastral'),
                        'field' => (string) ($issue['field'] ?? ''),
                        'flag' => (string) ($issue['flag'] ?? ''),
                        'bank_code' => (string) ($issue['bank_code'] ?? ''),
                    ], static fn ($value): bool => $value !== '');
                }, $issues),
            ];
        }

        $eligibility->syncQualityFlags(Database::getInstance()->getConnection(), $tenantId, BankingEligibilityService::PROVIDER_CAIXA_SITCS, $boletos, $issuesByCompany);

        return [
            'valid_boletos' => $valid,
            'invalid_boletos' => $invalid,
        ];
    }

    private function countEligibleRemittanceBoletos(int $tenantId, int $bankAccountId, ?int $exerciseYear = null): int
    {
        $minExerciseYear = (new BoletoRemittanceScope())->minExerciseYear($tenantId);
        $params = [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'min_remittance_exercise_year' => $minExerciseYear,
        ];
        $yearClause = '';

        if ($exerciseYear !== null) {
            $yearClause = ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $exerciseYear;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
                FROM boletos
                LEFT JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.deleted_at IS NULL
                    AND boletos.status = "open"
                    AND boletos.exercise_year >= :min_remittance_exercise_year
                    AND boletos.nosso_numero IS NULL
                    AND cnab_remittance_items.id IS NULL'
            . $yearClause
        );
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function eligibleRemittanceYears(int $tenantId, int $bankAccountId): array
    {
        $minExerciseYear = (new BoletoRemittanceScope())->minExerciseYear($tenantId);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT boletos.exercise_year
                FROM boletos
                LEFT JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.deleted_at IS NULL
                    AND boletos.status = "open"
                    AND boletos.exercise_year >= :min_remittance_exercise_year
                    AND boletos.nosso_numero IS NULL
                    AND cnab_remittance_items.id IS NULL
                ORDER BY boletos.exercise_year DESC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'min_remittance_exercise_year' => $minExerciseYear,
        ]);

        return array_map(
            'intval',
            array_column($statement->fetchAll(PDO::FETCH_ASSOC), 'exercise_year')
        );
    }

    // Mesma regra do método de remessa: $limit=0 preserva o comportamento original (sem teto),
    // usado pelo fluxo de geração de instrução. Paginação só entra quando a tela de listagem pede.
    private function eligibleApiCancellationBoletos(
        int $tenantId,
        int $bankAccountId,
        array $boletoIds = [],
        int $limit = 0,
        int $offset = 0
    ): array {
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
                    AND boletos.deleted_at IS NULL
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND boletos.bank_registration_method = "api"'
                . $idClause .
                ' ORDER BY boletos.due_date ASC, boletos.id ASC';

        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        if ($limit > 0) {
            $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
            $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function countEligibleApiCancellationBoletos(int $tenantId, int $bankAccountId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
                FROM boletos
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.deleted_at IS NULL
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND boletos.bank_registration_method = "api"'
        );
        $statement->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);

        return (int) $statement->fetchColumn();
    }

    private function eligibleInstructionBoletos(
        int $tenantId,
        int $bankAccountId,
        array $boletoIds = [],
        bool $lock = false,
        int $limit = 0,
        int $offset = 0
    ): array {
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
                    AND boletos.deleted_at IS NULL
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND cnab_instruction_items.id IS NULL'
                . $idClause .
                ' GROUP BY boletos.id
                  ORDER BY boletos.due_date ASC, boletos.id ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        if ($limit > 0) {
            $sql .= ' LIMIT :limit OFFSET :offset';
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        if ($limit > 0) {
            $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
            $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function countEligibleInstructionBoletos(int $tenantId, int $bankAccountId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(DISTINCT boletos.id)
                FROM boletos
                INNER JOIN cnab_remittance_items ON cnab_remittance_items.boleto_id = boletos.id
                    AND cnab_remittance_items.tenant_id = boletos.tenant_id
                LEFT JOIN cnab_instruction_items ON cnab_instruction_items.boleto_id = boletos.id
                    AND cnab_instruction_items.tenant_id = boletos.tenant_id
                    AND cnab_instruction_items.instruction = "cancel"
                    AND cnab_instruction_items.status = "sent"
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.bank_account_id = :bank_account_id
                    AND boletos.deleted_at IS NULL
                    AND boletos.status IN ("open", "partial")
                    AND boletos.nosso_numero IS NOT NULL
                    AND cnab_instruction_items.id IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<int, int> $accountantIds
     */
    private function companiesForGeneration(int $tenantId, int $contributionTypeId, array $companyIds, array $accountantIds = [], array $cityIds = []): array
    {
        return (new BoletoGenerationRepository())->companiesForGeneration($tenantId, $contributionTypeId, $companyIds, $accountantIds, $cityIds);
    }

    /**
     * @param array<int, int> $accountantIds
     * @param array<int, int> $cityIds
     */
    private function companiesForGenerationDiagnostics(int $tenantId, int $contributionTypeId, array $accountantIds = [], array $cityIds = []): array
    {
        return (new BoletoGenerationRepository())->companiesForDiagnostics($tenantId, $contributionTypeId, $accountantIds, $cityIds);
    }

    /**
     * @param array<string, mixed> $source
     * @return array<int, int>
     */
    private function resolveAccountantIds(array $source): array
    {
        $ids = $this->normalizeIntList($source['accountant_ids'] ?? []);
        if ($ids !== []) {
            return $ids;
        }

        $single = (int) ($source['accountant_id'] ?? 0);

        return $single > 0 ? [$single] : [];
    }

    /**
     * @param array<string, mixed> $source
     * @return array<int, int>
     */
    private function resolveCityIds(array $source): array
    {
        return $this->normalizeIntList($source['city_ids'] ?? []);
    }

    /**
     * @param array<string, mixed> $source
     */
    private function resolveGenerationEmailDelivery(array $source): string
    {
        $value = (string) ($source['email_delivery'] ?? '');

        return in_array($value, ['with_email', 'without_email'], true) ? $value : '';
    }

    private function generationEmailDeliveryEmptyMessage(string $delivery): string
    {
        return match ($delivery) {
            'with_email' => 'Nenhum contribuinte com e-mail elegível para envio encontrado nos filtros atuais.',
            'without_email' => 'Nenhum contribuinte sem e-mail elegível para envio encontrado nos filtros atuais (correio).',
            default => 'Nenhum contribuinte ativo e aplicável encontrado para geração.',
        };
    }

    /**
     * @param array<int, int> $companyIds
     * @return array<int, array{count:int,protocols:string,statuses:string}>
     */
    private function existingBoletosByCompany(int $tenantId, int $typeId, int $exerciseYear, array $companyIds): array
    {
        return (new BoletoGenerationRepository())->existingBoletosByCompany($tenantId, $typeId, $exerciseYear, $companyIds);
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
        return (new BoletoGenerationRepository())->hasActiveRateForTypeYear($tenantId, $typeId, $exerciseYear);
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

    /**
     * @param array<string, mixed> $payload
     * @return array{dates: list<string>}|array{error: string}
     */
    private function resolveInstallmentSchedule(array $payload, string $dueDate, bool $sitcs): array
    {
        $count = (int) ($payload['installment_count'] ?? 1);
        if ($count < 1 || $count > 3) {
            return ['error' => 'O parcelamento aceita de 1 a 3 parcelas.'];
        }

        if ($sitcs && $count > 1) {
            return ['error' => 'Guias SITCS não aceitam parcelamento. Gere à vista.'];
        }

        if ($count === 1) {
            return ['dates' => [$dueDate]];
        }

        $rawDates = $payload['due_dates'] ?? null;
        if (!is_array($rawDates) || count($rawDates) !== $count) {
            return ['error' => 'Informe uma data para cada parcela.'];
        }

        $dates = [];
        foreach ($rawDates as $rawDate) {
            $date = trim((string) $rawDate);
            if (!$this->validDate($date)) {
                return ['error' => 'Informe datas válidas para todas as parcelas.'];
            }
            $dates[] = $date;
        }

        if ($dates[0] !== $dueDate) {
            return ['error' => 'A primeira parcela deve usar o vencimento informado.'];
        }

        for ($index = 1; $index < count($dates); $index++) {
            if ($dates[$index] <= $dates[$index - 1]) {
                return ['error' => 'As datas das parcelas devem ser distintas e em ordem crescente.'];
            }
        }

        return ['dates' => $dates];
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
        $method = (string) ($data['boleto']['bank_registration_method'] ?? '');
        $bankCode = preg_replace('/\D+/', '', (string) ($data['boleto']['bank_code_febraban'] ?? '')) ?? '';
        if ($method === 'caixa_sitcs' || $bankCode === '104') {
            $path = dirname(__DIR__, 2) . '/views/boletos/templates/caixa_sitcs_grcsu.php';
            if (is_file($path)) {
                return $path;
            }
        }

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
    private function fetchBoletoRatesTable(int $tenantId, int $contributionTypeId, int $exerciseYear, int $contributionRateId = 0): array
    {
        // Boleto já emitido usa a versão do contribution_rate_id, mesmo com status = 0.
        // Sem esse id, a segunda via continua na maior versão ativa.
        $pinnedVersion = $contributionRateId > 0;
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
                    company_sizes.name AS company_size_name,
                    company_sizes.display_order AS company_size_display_order
             FROM contribution_rates
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :contribution_type_id
                AND contribution_rates.exercise_year = :exercise_year
                AND contribution_rates.version = (' . ($pinnedVersion
                    ? 'SELECT pinned.version
                       FROM contribution_rates pinned
                       WHERE pinned.id = :contribution_rate_id
                          AND pinned.tenant_id = :pinned_tenant_id
                          AND pinned.contribution_type_id = :pinned_type_id
                          AND pinned.exercise_year = :pinned_exercise_year
                       LIMIT 1'
                    : 'SELECT MAX(version)
                       FROM contribution_rates latest
                       WHERE latest.tenant_id = contribution_rates.tenant_id
                          AND latest.contribution_type_id = contribution_rates.contribution_type_id
                          AND latest.exercise_year = contribution_rates.exercise_year
                          AND latest.status = 1') . ')
             ' . ($pinnedVersion ? '' : 'AND contribution_rates.status = 1') . '
             ORDER BY COALESCE(company_sizes.display_order, 500) ASC,
                      COALESCE(company_sizes.acronym, company_sizes.name, contribution_rates.row_description, \'\') ASC,
                      contribution_rates.range_start ASC'
        );
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
        ];
        if ($pinnedVersion) {
            $params['contribution_rate_id'] = $contributionRateId;
            $params['pinned_tenant_id'] = $tenantId;
            $params['pinned_type_id'] = $contributionTypeId;
            $params['pinned_exercise_year'] = $exerciseYear;
        }
        $statement->execute($params);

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

    private function formatUnionCode(string $value): string
    {
        return (new BoletoSecondCopyViewRenderer())->formatUnionCode($value);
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

    private function nullableMoney(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->decimalValue($value);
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
     * Processa itens pendentes na fila de retentativa só do tenant da sessão.
     * O cron de todos os sindicatos usa tasks/process_api_retry_queue.php.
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
        $result = (new ApiRetryQueueService())->process($tenantId, 50);
        $processed = $result['processed'];
        $retried = $result['retried'];
        $exhausted = $result['exhausted'];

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
               AND b.deleted_at IS NULL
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

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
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
                $valorPago = BankHistoryAmountParser::extractPaidAmount($bankStatus)
                    ?? round((float) $boleto['amount_original'], 2);
                $paidAt = $this->parseBankPaymentDate($bankStatus['dataCredito'] ?? $bankStatus['dataPagamento'] ?? '');
                (new BoletoPaymentService())->apply(
                    $tenantId,
                    $nossoNumero,
                    $valorPago,
                    $paidAt,
                    'syncBankStatus',
                    BankHistoryAmountParser::extractBankFee($bankStatus),
                    BankHistoryAmountParser::extractBankFeeBreakdown($bankStatus)
                );
                $changed = true;
            } elseif ($normalized === 'cancelled' && $currentStatus === 'open') {
                Database::getInstance()->getConnection()->prepare(
                    'UPDATE boletos SET status = "cancelled"
                     WHERE id = :id AND tenant_id = :tenant_id AND status = "open" AND deleted_at IS NULL'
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

    public function pollPayments(): void
    {
        $user = $this->requireManage(true);
        if ($user === null) {
            return;
        }

        $payload = json_decode((string) file_get_contents('php://input'), true);
        $payload = is_array($payload) ? $payload : [];
        $from = trim((string) ($payload['from'] ?? ''));
        $to = trim((string) ($payload['to'] ?? ''));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $this->respond(false, [], 'Informe o período no formato AAAA-MM-DD.', 422);
            return;
        }

        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable || $end < $start) {
            $this->respond(false, [], 'A data inicial não pode ser maior que a data final.', 422);
            return;
        }

        if ($start->diff($end)->days > 14) {
            $this->respond(false, [], 'O período máximo é de 15 dias. O Sicoob entrega as liquidações em janelas de 2 dias.', 422);
            return;
        }

        $tenantId = $this->tenantId($user);
        set_time_limit(240);

        try {
            $result = (new SicoobMovementReconciliationService())->reconcileLiquidations(
                $tenantId,
                0,
                $from,
                $to,
                false,
                30,
                5
            );
        } catch (Throwable $e) {
            Logger::write('pollPayments: erro inesperado', 'ERROR', ['error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro interno ao consultar liquidações do Sicoob.', 500);
            return;
        }

        $this->respond(true, $result, $this->pollPaymentsMessage($from, $to, $result));
    }

    /**
     * @param array{accounts:int, requests:int, files:int, items:int, matched:int, updated:int, paid:int, skipped:int, pending:int, missing:int, errors:int} $result
     */
    private function pollPaymentsMessage(string $from, string $to, array $result): string
    {
        $fromLabel = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $toLabel = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        $period = ($fromLabel instanceof DateTimeImmutable ? $fromLabel->format('d/m/Y') : $from)
            . ' a '
            . ($toLabel instanceof DateTimeImmutable ? $toLabel->format('d/m/Y') : $to);

        if ($result['accounts'] === 0) {
            return 'Nenhuma conta Sicoob em produção para consultar liquidações.';
        }

        $parts = ["Período {$period}."];

        if ($result['files'] === 0 && $result['pending'] > 0) {
            $parts[] = 'O Sicoob ainda está gerando o arquivo de liquidações. Sincronize de novo em instantes.';
        } elseif ($result['items'] === 0) {
            $parts[] = 'Nenhuma liquidação nesse período.';
        } else {
            $parts[] = "{$result['items']} liquidação(ões) no Sicoob.";
        }

        if ($result['paid'] > 0) {
            $parts[] = "{$result['paid']} baixa(s) registrada(s).";
        }
        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} já estava(m) baixada(s).";
        }
        if ($result['missing'] > 0) {
            $parts[] = "{$result['missing']} título(s) sem boleto correspondente.";
        }
        if ($result['pending'] > 0 && $result['files'] > 0) {
            $parts[] = 'Parte do arquivo ainda não ficou pronta. Sincronize de novo para completar o período.';
        }
        if ($result['errors'] > 0) {
            $parts[] = "{$result['errors']} erro(s) na consulta.";
        }

        return implode(' ', $parts);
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

        if ($boleto === null || $this->boletoRemovedFromPlatform($boleto)) {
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

        $cityId = (int) ($boleto['city_id'] ?? 0);
        $effectiveDueDate = $this->effectiveDueDate(
            new CalendarService(),
            $newDueDate,
            $cityId > 0 ? $cityId : null,
            $tenantId
        );

        $account = $this->fetchCnabAccount((int) $boleto['bank_account_id'], $tenantId);
        if ($account === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        try {
            $provider = ProviderFactory::for($account);
            $provider->alterarVencimento($account, $nossoNumero, $effectiveDueDate);

            Database::getInstance()->getConnection()->prepare(
                'UPDATE boletos SET due_date = :due_date
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "open"'
            )->execute(['due_date' => $effectiveDueDate, 'id' => $id, 'tenant_id' => $tenantId]);

            $this->auditLog('API_UPDATE_DUE_DATE', 'boletos', $id,
                ['due_date' => $boleto['due_date']],
                ['due_date' => $effectiveDueDate, 'nosso_numero' => $nossoNumero],
                $tenantId
            );

            $message = $effectiveDueDate === $newDueDate
                ? 'Vencimento atualizado com sucesso via API bancária.'
                : 'Vencimento prorrogado para o próximo dia útil e atualizado via API bancária.';
            $this->respond(true, ['new_due_date' => $effectiveDueDate], $message);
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

    private function emailBatchCandidates(int $tenantId, array $filters, array $settings, bool $onlySendable = true, ?int $limit = null): array
    {
        $limit = max(1, min(2000, $limit ?? self::DEFAULT_EMAIL_BATCH_LIMIT));
        $rows = (new BoletoEmailRepository())->batchCandidates($tenantId, $filters, $limit);
        if (!$onlySendable) {
            return $rows;
        }

        $recipientService = new BoletoEmailRecipientService();

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => $recipientService->recipients($row, $settings) !== []
        ));
    }

    private function smtpSettings(int $tenantId): array
    {
        return (new TenantSmtpRepository())->settings($tenantId);
    }

    private function boletoEmailBatchLimit(int $tenantId): int
    {
        return (new BoletoEmailRepository())->batchLimit($tenantId, self::DEFAULT_EMAIL_BATCH_LIMIT);
    }

    private function boletoEmailSettings(int $tenantId): array
    {
        $repository = new BoletoEmailRepository();
        $settings = $repository->settings($tenantId);
        $settings['type_templates'] = $repository->typeTemplatesById($tenantId);

        return $settings;
    }

    #[OA\Get(
        path: '/boleto',
        operationId: 'boletoPublicSecondCopy',
        summary: 'Segunda via publica do boleto enviada por e-mail (sem autenticacao)',
        description: 'Endpoint publico acessado pelo link enviado ao contribuinte via e-mail. Valida o token de uso unico (60 dias), incrementa o contador de acessos e renderiza o boleto atualizado com encargos do dia. Nao requer sessao.',
        tags: ['Boletos'],
        security: [],
        parameters: [
            new OA\Parameter(name: 'token', in: 'query', required: true,
                schema: new OA\Schema(type: 'string', pattern: '^[a-f0-9]{64}$'),
                description: 'Token SHA-256 de 64 caracteres gerado no envio do e-mail'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'HTML da segunda via do boleto com encargos atualizados.',
                content: new OA\MediaType(mediaType: 'text/html')),
            new OA\Response(response: 404, description: 'Token invalido.',
                content: new OA\MediaType(mediaType: 'text/html')),
            new OA\Response(response: 410, description: 'Token expirado (60 dias). Solicite novo envio ao sindicato.',
                content: new OA\MediaType(mediaType: 'text/html')),
        ]
    )]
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

    public function publicBundleSecondCopy(): void
    {
        $token = preg_replace('/[^a-f0-9]/i', '', (string) ($_GET['token'] ?? ''));

        if (strlen($token) !== 64) {
            $this->printSecondCopyError('Link inválido ou expirado.', 404);
            return;
        }

        $bundleService = new BoletoPublicBundleTokenService();
        $bundle = $bundleService->findValid($token);

        if ($bundle === null) {
            $this->printSecondCopyError('Link expirado ou inválido. Solicite um novo envio ao sindicato.', 410);
            return;
        }

        $bundleService->recordAccess((int) $bundle['id']);
        $tenantId = (int) $bundle['tenant_id'];
        $referenceDate = date('Y-m-d');
        $dataService = new BoletoSecondCopyDataService();
        $renderer = new BoletoSecondCopyViewRenderer();
        $style = '';
        $sheets = [];

        foreach ($bundle['boleto_ids'] as $boletoId) {
            $data = $dataService->build($boletoId, $tenantId, $referenceDate);
            if ($data === null) {
                continue;
            }

            $html = $renderer->render($data);
            $parts = $renderer->extractStyleAndSheet($html);

            if ($style === '' && $parts['style'] !== '') {
                $style = $parts['style'];
            }

            if ($parts['sheet'] !== '') {
                $sheets[] = $parts['sheet'];
            }
        }

        if ($sheets === []) {
            $this->printSecondCopyError('Nenhum boleto disponível neste pacote.', 410);
            return;
        }

        Logger::write('Pacote público de boletos acessado via token', 'INFO', [
            'tenant_id' => $tenantId,
            'bundle_token_id' => (int) $bundle['id'],
            'total' => count($sheets),
        ]);

        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Boletos — visualização agrupada</title>'
            . '<style>' . $style . "\n"
            . '.batch-summary{background:#fff;border-bottom:1px solid #d1d5db;color:#111827;font:13px Arial,sans-serif;padding:8px 16px}'
            . '.sheet{break-after:page;page-break-after:always}.sheet:last-of-type{break-after:auto;page-break-after:auto}'
            . '@media print{.batch-summary,.toolbar{display:none}.sheet{margin:0}}'
            . '</style></head><body>'
            . '<div class="toolbar"><button class="btn" type="button" onclick="window.close()">Fechar</button>'
            . '<button class="btn btn-primary" type="button" onclick="window.print()">Imprimir todos</button></div>'
            . '<div class="batch-summary"><strong>' . count($sheets) . '</strong> boleto(s) neste pacote. Cada um será impresso em uma página.</div>'
            . implode('', $sheets)
            . '</body></html>';
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status:string, overdue:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, billing_batch_id:int, created_date:string, bank_febraban:string, include_caixa:bool}
     */
    private function guiasDeleteFilters(array $payload): array
    {
        $status = (string) ($payload['status'] ?? '');
        $createdDate = (string) ($payload['created_date'] ?? '');
        $overdue = $payload['overdue'] ?? false;

        return [
            'status' => in_array($status, self::STATUSES, true) ? $status : '',
            'overdue' => $overdue === true || $overdue === 1 || $overdue === '1',
            'exercise_year' => (int) ($payload['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($payload['contribution_type_id'] ?? 0),
            'company_id' => (int) ($payload['company_id'] ?? 0),
            'accountant_id' => (int) ($payload['accountant_id'] ?? 0),
            'billing_batch_id' => (int) ($payload['billing_batch_id'] ?? 0),
            'created_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $createdDate) === 1 ? $createdDate : '',
            'bank_febraban' => '104',
            'include_caixa' => false,
        ];
    }

    private function guiasDeleteExpectedTotal(mixed $value): ?int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function analyzeSitcsGuiasDelete(
        PDO $pdo,
        BoletoListRepository $repository,
        int $tenantId,
        array $filters,
        bool $forUpdate
    ): array {
        $rows = $repository->sitcsGuiasDeleteRows($pdo, $tenantId, $filters, $forUpdate);
        $names = [];
        $boletoIds = [];
        $batchIds = [];
        $idsByReason = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $boletoIds[] = $id;
            $name = trim((string) ($row['razao_social'] ?? ''));
            $names[$id] = $name !== '' ? $name : 'Contribuinte';
            $batchId = (int) ($row['billing_batch_id'] ?? 0);
            if ($batchId > 0) {
                $batchIds[$batchId] = $batchId;
            }

            $amountPaid = (float) ($row['amount_paid'] ?? 0);
            $paymentSource = trim((string) ($row['payment_source'] ?? ''));
            if (
                in_array((string) $row['status'], ['paid', 'partial'], true)
                || $amountPaid > 0
                || $paymentSource !== ''
            ) {
                $this->addSitcsDeleteBlock($idsByReason, 'Guia paga, parcial ou com pagamento registrado', $id);
            }
            if (trim((string) ($row['nosso_numero'] ?? '')) !== '') {
                $this->addSitcsDeleteBlock($idsByReason, 'Nosso número preenchido', $id);
            }
            if ((string) ($row['category'] ?? '') === 'patronal') {
                $this->addSitcsDeleteBlock($idsByReason, 'Contribuição patronal', $id);
            }
            $method = (string) ($row['bank_registration_method'] ?? '');
            if ($method !== '' && $method !== 'caixa_sitcs') {
                $this->addSitcsDeleteBlock($idsByReason, 'Registro por API bancária', $id);
            }
        }

        foreach ([
            ['cnab_return_items', 'boleto_id', 'Retorno ou confirmação SITCS vinculado'],
            ['cnab_return_items', 'resolved_boleto_id', 'Retorno ou confirmação SITCS vinculado'],
            ['cnab_instruction_items', 'boleto_id', 'Instrução bancária vinculada'],
            ['bank_reconciliation_items', 'boleto_id', 'Conciliação bancária vinculada'],
            ['api_retry_queue', 'boleto_id', 'Registro por API bancária'],
            ['bank_api_logs', 'boleto_id', 'Registro por API bancária'],
        ] as [$table, $column, $reason]) {
            foreach ($repository->relatedBoletoIds($pdo, $table, $column, $tenantId, $boletoIds) as $id) {
                if (isset($names[$id])) {
                    $this->addSitcsDeleteBlock($idsByReason, $reason, $id);
                }
            }
        }

        $remittances = $this->sitcsRemittancesForDelete($pdo, $repository, $tenantId, $boletoIds, $names, $idsByReason, $forUpdate);
        $blocks = $this->sitcsDeleteBlockGroups($names, $idsByReason);
        $truncated = count($blocks) > self::SITCS_DELETE_BLOCK_LIMIT;
        if ($truncated) {
            $blocks = array_slice($blocks, 0, self::SITCS_DELETE_BLOCK_LIMIT);
        }
        $blockedIds = [];
        foreach ($idsByReason as $ids) {
            foreach ($ids as $id) {
                $blockedIds[$id] = $id;
            }
        }
        $blocked = $blockedIds !== [];

        return [
            'total' => count($boletoIds),
            'boleto_ids' => $boletoIds,
            'batch_ids' => array_values($batchIds),
            'blocked' => $blocked,
            'blocked_count' => count($blockedIds),
            'can_confirm' => !$blocked && $boletoIds !== [],
            'blocks' => $blocks,
            'blocks_truncated' => $truncated,
            'filters' => [
                'status' => (string) $filters['status'],
                'overdue' => (bool) $filters['overdue'],
                'exercise_year' => (int) $filters['exercise_year'],
                'contribution_type_id' => (int) $filters['contribution_type_id'],
                'billing_batch_id' => (int) $filters['billing_batch_id'],
                'accountant_id' => (int) $filters['accountant_id'],
                'company_id' => (int) $filters['company_id'],
                'bank_febraban' => '104',
            ],
            'remittances' => $blocked ? [] : $remittances,
        ];
    }

    /**
     * @param array<string, array<int, int>> $idsByReason
     */
    private function addSitcsDeleteBlock(array &$idsByReason, string $reason, int $id): void
    {
        $idsByReason[$reason][$id] = $id;
    }

    /**
     * @param array<int, int> $boletoIds
     * @param array<int, string> $names
     * @param array<string, array<int, int>> $idsByReason
     * @return array<int, array{id:int, filename:string, storage_path:string}>
     */
    private function sitcsRemittancesForDelete(
        PDO $pdo,
        BoletoListRepository $repository,
        int $tenantId,
        array $boletoIds,
        array $names,
        array &$idsByReason,
        bool $forUpdate
    ): array {
        $links = $repository->remittanceLinksForBoletos($pdo, $tenantId, $boletoIds);
        $fileIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['remittance_file_id'],
            $links
        )));
        if ($fileIds === []) {
            return [];
        }

        sort($fileIds);
        if ($forUpdate) {
            $repository->lockSitcsRemittanceRows($pdo, 'cnab_remittance_files', $tenantId, $fileIds);
            $repository->lockSitcsRemittanceRows($pdo, 'cnab_remittance_items', $tenantId, $fileIds);
        }

        $set = array_fill_keys($boletoIds, true);
        $outsideByFile = [];
        $insideByFile = [];
        foreach ($repository->remittanceLinksForFiles($pdo, $tenantId, $fileIds) as $link) {
            $fileId = (int) $link['remittance_file_id'];
            $boletoId = (int) $link['boleto_id'];
            if (isset($set[$boletoId])) {
                $insideByFile[$fileId][$boletoId] = $boletoId;
            } else {
                $outsideByFile[$fileId] = true;
            }
        }

        $files = [];
        foreach ($repository->remittanceFilesByIds($pdo, $tenantId, $fileIds) as $file) {
            $files[(int) $file['id']] = $file;
        }

        $removable = [];
        foreach ($fileIds as $fileId) {
            $file = $files[$fileId] ?? null;
            if ($file === null) {
                throw new RuntimeException('Remessa da guia não foi encontrada.');
            }
            $filename = (string) $file['filename'];
            if (!empty($outsideByFile[$fileId])) {
                $reason = 'Remessa compartilhada com guia fora do filtro (' . $filename . ')';
                foreach ($insideByFile[$fileId] ?? [] as $boletoId) {
                    $this->addSitcsDeleteBlock($idsByReason, $reason, $boletoId);
                }
                continue;
            }
            if (($insideByFile[$fileId] ?? []) === []) {
                continue;
            }
            $removable[] = [
                'id' => $fileId,
                'filename' => $filename,
                'storage_path' => (string) $file['storage_path'],
            ];
        }

        usort($removable, static fn (array $a, array $b): int => strcmp($a['filename'], $b['filename']));

        return $removable;
    }

    /**
     * @param array<int, string> $names
     * @param array<string, array<int, int>> $idsByReason
     * @return array<int, array{company:string, reason:string, count:int}>
     */
    private function sitcsDeleteBlockGroups(array $names, array $idsByReason): array
    {
        $groups = [];
        foreach ($idsByReason as $reason => $ids) {
            $counts = [];
            foreach ($ids as $id) {
                $company = $names[$id] ?? 'Contribuinte';
                $counts[$company] = ($counts[$company] ?? 0) + 1;
            }
            foreach ($counts as $company => $count) {
                $groups[] = [
                    'company' => $company,
                    'reason' => $reason,
                    'count' => $count,
                ];
            }
        }

        usort($groups, static function (array $left, array $right): int {
            $company = strcmp($left['company'], $right['company']);

            return $company !== 0 ? $company : strcmp($left['reason'], $right['reason']);
        });

        return $groups;
    }

    /**
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    private function sitcsGuiasDeletePublicData(array $analysis): array
    {
        return [
            'total' => $analysis['total'],
            'blocked' => $analysis['blocked'],
            'can_confirm' => $analysis['can_confirm'],
            'blocked_count' => $analysis['blocked_count'],
            'blocks' => $analysis['blocks'],
            'blocks_truncated' => $analysis['blocks_truncated'],
            'filters' => $analysis['filters'],
            'remittances' => array_map(static fn (array $file): array => [
                'id' => (int) $file['id'],
                'filename' => (string) $file['filename'],
            ], $analysis['remittances']),
        ];
    }

    /**
     * @param array<string, mixed> $analysis
     */
    private function sitcsGuiasDeletePreviewMessage(array $analysis): string
    {
        $total = (int) $analysis['total'];
        if ($total === 0) {
            return 'Nenhuma guia Caixa SITCS encontrada no filtro.';
        }
        if ($analysis['blocked']) {
            return 'Há guias bloqueadas no filtro. A exclusão não pode continuar.';
        }

        return $total === 1
            ? '1 guia será apagada, em todas as páginas do filtro.'
            : $total . ' guias serão apagadas, em todas as páginas do filtro.';
    }

    /**
     * @param array<string, mixed> $analysis
     * @param array<int, string> $unlinkedPaths
     * @return array{deleted:int, boleto_ids:array<int, int>, batch_ids:array<int, int>, remittances_removed:array<int, array{id:int, filename:string}>, deleted_paths:array<int, string>, missing_paths:array<int, string>}
     */
    private function hardDeleteSitcsGuias(
        PDO $pdo,
        BoletoListRepository $repository,
        int $tenantId,
        array $analysis,
        array &$unlinkedPaths
    ): array {
        $ids = $analysis['boleto_ids'];
        $files = [];
        foreach ($analysis['remittances'] as $file) {
            $files[] = [
                'id' => (int) $file['id'],
                'filename' => (string) $file['filename'],
                'storage_path' => (string) $file['storage_path'],
                'absolute_path' => $this->sitcsRemittanceAbsolutePath((string) $file['storage_path']),
            ];
        }

        $repository->deleteRowsForSitcsGuias($pdo, 'cnab_remittance_items', $tenantId, $ids);
        foreach ($files as $file) {
            if ($repository->remittanceFileItemCount($pdo, $tenantId, $file['id']) !== 0) {
                throw new RuntimeException('A remessa ainda tem guia fora do filtro.');
            }
        }

        $removed = [];
        $deletedPaths = [];
        $missingPaths = [];
        foreach ($files as $file) {
            $existed = is_file($file['absolute_path']);
            $this->deleteWrittenFile($file['absolute_path']);
            if ($existed) {
                if (is_file($file['absolute_path'])) {
                    throw new RuntimeException('Não foi possível apagar o arquivo de remessa.');
                }
                $unlinkedPaths[] = $file['storage_path'];
                $deletedPaths[] = $file['storage_path'];
            } else {
                $missingPaths[] = $file['storage_path'];
            }
            if ($repository->deleteRemittanceFile($pdo, $tenantId, $file['id']) !== 1) {
                throw new RuntimeException('Não foi possível apagar o registro da remessa.');
            }
            $removed[] = [
                'id' => $file['id'],
                'filename' => $file['filename'],
            ];
        }

        $repository->deleteRowsForSitcsGuias($pdo, 'boleto_public_tokens', $tenantId, $ids);
        $deleted = $repository->deleteRowsForSitcsGuias($pdo, 'boletos', $tenantId, $ids);
        if ($deleted !== count($ids)) {
            throw new RuntimeException('A quantidade de guias apagadas não confere.');
        }

        foreach ($analysis['batch_ids'] as $batchId) {
            if (!$repository->recalculateBillingBatchTotals($pdo, $tenantId, (int) $batchId)) {
                throw new RuntimeException('Não foi possível recalcular o lote interno.');
            }
        }

        return [
            'deleted' => $deleted,
            'boleto_ids' => $ids,
            'batch_ids' => $analysis['batch_ids'],
            'remittances_removed' => $removed,
            'deleted_paths' => $deletedPaths,
            'missing_paths' => $missingPaths,
        ];
    }

    private function sitcsRemittanceAbsolutePath(string $storagePath): string
    {
        $normalized = str_replace('\\', '/', trim($storagePath));
        if (
            $normalized === ''
            || str_contains($normalized, "\0")
            || str_contains($normalized, '..')
            || str_starts_with($normalized, '/')
            || !str_starts_with($normalized, 'storage/cnab/remessas/')
        ) {
            throw new InvalidArgumentException('Caminho de remessa inválido.');
        }

        $absolute = BASE_PATH . '/' . $normalized;
        $root = BASE_PATH . '/storage/cnab/remessas';
        $rootReal = realpath($root);
        if (is_file($absolute)) {
            $real = realpath($absolute);
            if (
                $real === false
                || $rootReal === false
                || !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR)
            ) {
                throw new InvalidArgumentException('Caminho de remessa inválido.');
            }

            return $real;
        }

        $parent = realpath(dirname($absolute));
        if ($parent !== false && $rootReal !== false && !str_starts_with($parent, $rootReal)) {
            throw new InvalidArgumentException('Caminho de remessa inválido.');
        }

        return $absolute;
    }

    private function generatePublicToken(int $tenantId, int $boletoId): string
    {
        return (new \App\Services\BoletoPublicTokenService())->getOrCreate($tenantId, $boletoId);
    }

    private function parseBankPaymentDate(mixed $raw): string
    {
        $date = trim((string) $raw);
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }

        return date('Y-m-d');
    }

}
