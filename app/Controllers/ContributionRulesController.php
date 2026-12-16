<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\Permissions;
use App\Services\ContributionRateOverlapService;
use App\Support\ContributionAliquot;
use OpenApi\Attributes as OA;
use PDO;
use PDOException;
use Throwable;

final class ContributionRulesController extends Controller
{
    private const PERIODICITIES = ['monthly', 'annual', 'single'];

    #[OA\Get(
        path: '/api/contribution-types',
        operationId: 'contributionTypesList',
        summary: 'Listar tipos de contribuicao do sindicato',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Tipos retornados com regimes e portes vinculados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesList(): void
    {
        $user = $this->requireTypesView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id, contribution_types.description,
                    contribution_types.bank_account_id, contribution_types.periodicity,
                    contribution_types.calculation_strategy, contribution_types.include_bank_fee,
                    contribution_types.fine_percent, contribution_types.monthly_interest_percent,
                    contribution_types.instruction_1, contribution_types.instruction_2,
                    contribution_types.instruction_3, contribution_types.instruction_4,
                    contribution_types.is_required_for_certificate, contribution_types.category, contribution_types.status,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name
             FROM contribution_types
             INNER JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
                AND bank_accounts.tenant_id = contribution_types.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = contribution_types.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = contribution_types.tenant_id
             WHERE contribution_types.tenant_id = :tenant_id
             ORDER BY contribution_types.description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $types = $statement->fetchAll(PDO::FETCH_ASSOC);

        $this->appendTypeRelations($types, $tenantId);

        $this->respond(true, $types, 'Tipos de contribuição carregados.');
    }

    #[OA\Get(
        path: '/api/contribution-types/form-data',
        operationId: 'contributionTypesFormData',
        summary: 'Dados de apoio para formulario de tipo de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'bank_accounts, regimes, company_sizes, periodicities.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesFormData(): void
    {
        $user = $this->requireTypesView(true);

        if ($user === null) {
            return;
        }

        $this->respond(true, [
            'bank_accounts' => $this->activeBankAccounts($this->tenantId($user)),
            'regimes' => $this->activeRegimes($this->tenantId($user)),
            'company_sizes' => $this->activeCompanySizes($this->tenantId($user)),
            'periodicities' => $this->periodicityOptions(),
        ], 'Dados do formulário carregados.');
    }

    #[OA\Post(
        path: '/api/contribution-types',
        operationId: 'contributionTypesStore',
        summary: 'Cadastrar novo tipo de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['description', 'bank_account_id', 'periodicity'],
                properties: [
                    new OA\Property(property: 'description',               type: 'string'),
                    new OA\Property(property: 'bank_account_id',           type: 'integer'),
                    new OA\Property(property: 'periodicity',               type: 'string', enum: ['annual', 'monthly']),
                    new OA\Property(property: 'calculation_strategy',      type: 'string', nullable: true),
                    new OA\Property(property: 'include_bank_fee',          type: 'boolean'),
                    new OA\Property(property: 'fine_percent',              type: 'number'),
                    new OA\Property(property: 'monthly_interest_percent',  type: 'number'),
                    new OA\Property(property: 'instruction_1',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_2',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_3',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_4',             type: 'string', nullable: true),
                    new OA\Property(property: 'is_required_for_certificate', type: 'boolean'),
                    new OA\Property(property: 'regime_ids',                type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'company_size_ids',          type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'apply_to_companies',        type: 'string', enum: ['none', 'eligible']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Tipo criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Campos invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesStore(): void
    {
        $user = $this->requireTypesManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $description = trim((string) ($payload['description'] ?? ''));
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $periodicity = (string) ($payload['periodicity'] ?? 'annual');
        $strategy = $this->sanitizeStrategy($payload['calculation_strategy'] ?? '');
        $includeBankFee = !empty($payload['include_bank_fee']) ? 1 : 0;
        $finePercent = $this->percentValue($payload['fine_percent'] ?? 0);
        $monthlyInterestPercent = $this->percentValue($payload['monthly_interest_percent'] ?? 0);
        $instruction1 = $this->nullableText($payload['instruction_1'] ?? '', 80);
        $instruction2 = $this->nullableText($payload['instruction_2'] ?? '', 80);
        $instruction3 = $this->nullableText($payload['instruction_3'] ?? '', 80);
        $instruction4 = $this->nullableText($payload['instruction_4'] ?? '', 80);
        $required = !empty($payload['is_required_for_certificate']) ? 1 : 0;
        $category = $this->sanitizeCategory($payload['category'] ?? '');
        $regimeIds = $this->normalizeIntList($payload['regime_ids'] ?? []);
        $companySizeIds = $this->normalizeIntList($payload['company_size_ids'] ?? []);
        $applyToCompanies = $this->bulkApplyMode($payload['apply_to_companies'] ?? 'none');

        if (!$this->validateTypePayload($tenantId, $description, $bankAccountId, $periodicity, $regimeIds, $companySizeIds, $finePercent, $monthlyInterestPercent)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'INSERT INTO contribution_types
                    (tenant_id, description, bank_account_id, periodicity, calculation_strategy,
                     include_bank_fee, fine_percent, monthly_interest_percent,
                     instruction_1, instruction_2, instruction_3, instruction_4,
                     is_required_for_certificate, category)
                 VALUES
                    (:tenant_id, :description, :bank_account_id, :periodicity, :calculation_strategy,
                     :include_bank_fee, :fine_percent, :monthly_interest_percent,
                     :instruction_1, :instruction_2, :instruction_3, :instruction_4,
                     :is_required_for_certificate, :category)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'description' => $description,
                'bank_account_id' => $bankAccountId,
                'periodicity' => $periodicity,
                'calculation_strategy' => $strategy,
                'include_bank_fee' => $includeBankFee,
                'fine_percent' => $finePercent,
                'monthly_interest_percent' => $monthlyInterestPercent,
                'instruction_1' => $instruction1,
                'instruction_2' => $instruction2,
                'instruction_3' => $instruction3,
                'instruction_4' => $instruction4,
                'is_required_for_certificate' => $required,
                'category' => $category,
            ]);
            $id = (int) $pdo->lastInsertId();
            $this->syncTypeRelations($pdo, $id, $tenantId, $regimeIds, $companySizeIds);
            $bulkResult = $applyToCompanies === 'eligible'
                ? $this->applyContributionTypeToCompanies($pdo, $tenantId, $id)
                : ['affected' => 0, 'eligible' => 0, 'mode' => 'none'];
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível salvar o tipo. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $new = [
            'tenant_id' => $tenantId,
            'description' => $description,
            'bank_account_id' => $bankAccountId,
            'periodicity' => $periodicity,
            'calculation_strategy' => $strategy,
            'include_bank_fee' => $includeBankFee,
            'fine_percent' => $finePercent,
            'monthly_interest_percent' => $monthlyInterestPercent,
            'instruction_1' => $instruction1,
            'instruction_2' => $instruction2,
            'instruction_3' => $instruction3,
            'instruction_4' => $instruction4,
            'is_required_for_certificate' => $required,
            'category' => $category,
            'regime_ids' => $regimeIds,
            'company_size_ids' => $companySizeIds,
            'apply_to_companies' => $applyToCompanies,
            'bulk_result' => $bulkResult,
        ];
        $this->auditLog('CREATE', 'contribution_types', $id, [], $new, $tenantId);
        Logger::write('Tipo de contribuição criado', 'INFO', ['id' => $id] + $new);

        $message = 'Tipo de contribuição cadastrado com sucesso.';
        if ($applyToCompanies === 'eligible') {
            $message .= sprintf(' Aplicado a %d contribuinte(s) elegível(is).', (int) $bulkResult['affected']);
        }

        $this->respond(true, ['id' => $id, 'bulk_result' => $bulkResult], $message, 201);
    }

    #[OA\Put(
        path: '/api/contribution-types',
        operationId: 'contributionTypesUpdate',
        summary: 'Atualizar tipo de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['description', 'bank_account_id', 'periodicity'],
                properties: [
                    new OA\Property(property: 'description',               type: 'string'),
                    new OA\Property(property: 'bank_account_id',           type: 'integer'),
                    new OA\Property(property: 'periodicity',               type: 'string', enum: ['annual', 'monthly']),
                    new OA\Property(property: 'calculation_strategy',      type: 'string', nullable: true),
                    new OA\Property(property: 'include_bank_fee',          type: 'boolean'),
                    new OA\Property(property: 'fine_percent',              type: 'number'),
                    new OA\Property(property: 'monthly_interest_percent',  type: 'number'),
                    new OA\Property(property: 'instruction_1',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_2',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_3',             type: 'string', nullable: true),
                    new OA\Property(property: 'instruction_4',             type: 'string', nullable: true),
                    new OA\Property(property: 'is_required_for_certificate', type: 'boolean'),
                    new OA\Property(property: 'regime_ids',                type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'company_size_ids',          type: 'array', items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Tipo atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tipo nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesUpdate(array $params): void
    {
        $user = $this->requireTypesManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $description = trim((string) ($payload['description'] ?? ''));
        $bankAccountId = (int) ($payload['bank_account_id'] ?? 0);
        $periodicity = (string) ($payload['periodicity'] ?? 'annual');
        $strategy = $this->sanitizeStrategy($payload['calculation_strategy'] ?? '');
        $includeBankFee = !empty($payload['include_bank_fee']) ? 1 : 0;
        $finePercent = $this->percentValue($payload['fine_percent'] ?? 0);
        $monthlyInterestPercent = $this->percentValue($payload['monthly_interest_percent'] ?? 0);
        $instruction1 = $this->nullableText($payload['instruction_1'] ?? '', 80);
        $instruction2 = $this->nullableText($payload['instruction_2'] ?? '', 80);
        $instruction3 = $this->nullableText($payload['instruction_3'] ?? '', 80);
        $instruction4 = $this->nullableText($payload['instruction_4'] ?? '', 80);
        $required = !empty($payload['is_required_for_certificate']) ? 1 : 0;
        $category = $this->sanitizeCategory($payload['category'] ?? '');
        $regimeIds = $this->normalizeIntList($payload['regime_ids'] ?? []);
        $companySizeIds = $this->normalizeIntList($payload['company_size_ids'] ?? []);

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $old = $this->fetchTypeWithRelations($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Tipo de contribuição não encontrado.', 404);
            return;
        }

        if (!$this->validateTypePayload($tenantId, $description, $bankAccountId, $periodicity, $regimeIds, $companySizeIds, $finePercent, $monthlyInterestPercent)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'UPDATE contribution_types
                 SET description = :description, bank_account_id = :bank_account_id,
                     periodicity = :periodicity, calculation_strategy = :calculation_strategy,
                     include_bank_fee = :include_bank_fee,
                     fine_percent = :fine_percent,
                     monthly_interest_percent = :monthly_interest_percent,
                     instruction_1 = :instruction_1, instruction_2 = :instruction_2,
                     instruction_3 = :instruction_3, instruction_4 = :instruction_4,
                     is_required_for_certificate = :is_required_for_certificate,
                     category = :category
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'description' => $description,
                'bank_account_id' => $bankAccountId,
                'periodicity' => $periodicity,
                'calculation_strategy' => $strategy,
                'include_bank_fee' => $includeBankFee,
                'fine_percent' => $finePercent,
                'monthly_interest_percent' => $monthlyInterestPercent,
                'instruction_1' => $instruction1,
                'instruction_2' => $instruction2,
                'instruction_3' => $instruction3,
                'instruction_4' => $instruction4,
                'is_required_for_certificate' => $required,
                'category' => $category,
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);
            $this->syncTypeRelations($pdo, $id, $tenantId, $regimeIds, $companySizeIds);
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível atualizar o tipo. Verifique duplicidade.', 422);
            return;
        }

        $new = [
            'description' => $description,
            'bank_account_id' => $bankAccountId,
            'periodicity' => $periodicity,
            'calculation_strategy' => $strategy,
            'include_bank_fee' => $includeBankFee,
            'fine_percent' => $finePercent,
            'monthly_interest_percent' => $monthlyInterestPercent,
            'instruction_1' => $instruction1,
            'instruction_2' => $instruction2,
            'instruction_3' => $instruction3,
            'instruction_4' => $instruction4,
            'is_required_for_certificate' => $required,
            'category' => $category,
            'regime_ids' => $regimeIds,
            'company_size_ids' => $companySizeIds,
        ];
        $this->auditLog('UPDATE', 'contribution_types', $id, $old, $new, $tenantId);
        Logger::write('Tipo de contribuição atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Tipo de contribuição atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/contribution-types/status',
        operationId: 'contributionTypesToggleStatus',
        summary: 'Ativar ou inativar tipo de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesToggleStatus(array $params): void
    {
        $user = $this->requireTypesManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('contribution_types', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/contribution-types',
        operationId: 'contributionTypesDestroy',
        summary: 'Excluir tipo de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Tipo excluido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Tipo vinculado a boletos ou contribuintes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesDestroy(array $params): void
    {
        $user = $this->requireTypesManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('contribution_types', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Post(
        path: '/api/contribution-types/apply-companies',
        operationId: 'contributionTypesApplyToCompanies',
        summary: 'Aplicar ou remover tipo de contribuicao em massa nos contribuintes elegiveis',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action', type: 'string', enum: ['apply_eligible', 'remove_all']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Acao em massa executada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tipo nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Tipo inativo ou acao invalida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function typesApplyToCompanies(array $params): void
    {
        $user = $this->requireTypesManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $action = (string) ($payload['action'] ?? 'apply_eligible');

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $type = $this->fetchTypeWithRelations($id, $tenantId);

        if ($type === null) {
            $this->respond(false, [], 'Tipo de contribuição não encontrado.', 404);
            return;
        }

        if ((int) ($type['status'] ?? 0) !== 1 && $action === 'apply_eligible') {
            $this->respond(false, [], 'Ative o tipo de contribuição antes de aplicar aos contribuintes.', 422);
            return;
        }

        if (!in_array($action, ['apply_eligible', 'remove_all'], true)) {
            $this->respond(false, [], 'Ação inválida.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $result = $action === 'apply_eligible'
                ? $this->applyContributionTypeToCompanies($pdo, $tenantId, $id)
                : $this->removeContributionTypeFromCompanies($pdo, $tenantId, $id);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao aplicar tipo de contribuição em massa', 'ERROR', [
                'tenant_id' => $tenantId,
                'contribution_type_id' => $id,
                'action' => $action,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível executar a ação em massa.', 422);
            return;
        }

        $this->auditLog(
            $action === 'apply_eligible' ? 'CONTRIBUTION_TYPE_BULK_APPLY' : 'CONTRIBUTION_TYPE_BULK_REMOVE',
            'contribution_types',
            $id,
            [],
            $result,
            $tenantId
        );
        Logger::write('Tipo de contribuição atualizado em massa nos contribuintes', 'INFO', [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $id,
            'action' => $action,
        ] + $result);

        $message = $action === 'apply_eligible'
            ? sprintf('Tipo aplicado a %d contribuinte(s) elegível(is).', (int) $result['affected'])
            : sprintf('Tipo removido de %d contribuinte(s).', (int) $result['affected']);

        $this->respond(true, $result, $message);
    }

    #[OA\Get(
        path: '/api/contribution-rates',
        operationId: 'contributionRatesList',
        summary: 'Listar faixas CCT de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Faixas retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesList(): void
    {
        $user = $this->requireRatesView(true);

        if ($user === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_rates.id, contribution_rates.contribution_type_id,
                    contribution_rates.company_size_id, contribution_rates.exercise_year,
                    contribution_rates.range_start, contribution_rates.range_end, contribution_rates.aliquot,
                    contribution_rates.add_amount, contribution_rates.min_amount,
                    contribution_rates.max_amount, contribution_rates.version,
                    contribution_rates.decision_date, contribution_rates.standard_due_date,
                    contribution_rates.row_description, contribution_rates.status,
                    contribution_types.description AS contribution_type_description,
                    contribution_types.calculation_strategy,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    company_sizes.display_order AS company_size_display_order,
                    COUNT(boletos.id) AS boletos_count
             FROM contribution_rates
             INNER JOIN contribution_types ON contribution_types.id = contribution_rates.contribution_type_id
                AND contribution_types.tenant_id = contribution_rates.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             LEFT JOIN boletos ON boletos.contribution_rate_id = contribution_rates.id
                AND boletos.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
             GROUP BY contribution_rates.id, contribution_rates.contribution_type_id,
                    contribution_rates.company_size_id, contribution_rates.exercise_year,
                    contribution_rates.range_start, contribution_rates.range_end, contribution_rates.aliquot,
                    contribution_rates.add_amount, contribution_rates.min_amount,
                    contribution_rates.max_amount, contribution_rates.version,
                    contribution_rates.decision_date, contribution_rates.standard_due_date,
                    contribution_rates.row_description, contribution_rates.status,
                    contribution_types.description, contribution_types.calculation_strategy,
                    company_sizes.acronym, company_sizes.name, company_sizes.display_order
             ORDER BY contribution_rates.exercise_year DESC, contribution_types.description ASC,
                      contribution_rates.version DESC,
                      COALESCE(company_sizes.display_order, 500) ASC,
                      COALESCE(company_sizes.acronym, company_sizes.name, contribution_rates.row_description, \'\') ASC,
                      contribution_rates.range_start ASC'
        );
        $tenantId = $this->tenantId($user);
        $statement->execute(['tenant_id' => $tenantId]);

        $rows = array_map(static function (array $row): array {
            $row['boletos_count'] = (int) $row['boletos_count'];
            $row['in_use'] = $row['boletos_count'] > 0;
            $row['aliquot'] = ContributionAliquot::fractionToPercentPoints((float) ($row['aliquot'] ?? 0));

            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
        $this->appendGapAnalysis($rows, $tenantId);

        $this->respond(true, $rows, 'Linhas CCT carregadas.');
    }

    #[OA\Get(
        path: '/api/contribution-rates/form-data',
        operationId: 'contributionRatesFormData',
        summary: 'Dados de apoio para formulario de faixa CCT',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'contribution_types, company_sizes, calculation_strategies.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesFormData(): void
    {
        $user = $this->requireRatesView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $this->respond(true, [
            'contribution_types' => $this->activeContributionTypes($tenantId),
            'company_sizes' => $this->activeCompanySizes($tenantId),
        ], 'Dados do formulário carregados.');
    }

    #[OA\Post(
        path: '/api/contribution-rates',
        operationId: 'contributionRatesStore',
        summary: 'Cadastrar nova faixa CCT de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['contribution_type_id', 'exercise_year'],
                properties: [
                    new OA\Property(property: 'contribution_type_id', type: 'integer'),
                    new OA\Property(property: 'company_size_id',      type: 'integer', nullable: true),
                    new OA\Property(property: 'exercise_year',        type: 'integer'),
                    new OA\Property(property: 'range_start',          type: 'number', nullable: true),
                    new OA\Property(property: 'range_end',            type: 'number', nullable: true),
                    new OA\Property(property: 'aliquot',              type: 'number', nullable: true),
                    new OA\Property(property: 'add_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'min_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'max_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'version',              type: 'integer', nullable: true),
                    new OA\Property(property: 'decision_date',        type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'standard_due_date',    type: 'string', nullable: true, description: 'MM-DD'),
                    new OA\Property(property: 'row_description',      type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Faixa criada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Faixa sobreposta ja existe.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesStore(): void
    {
        $user = $this->requireRatesManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $data = $this->normalizeRatePayload($payload);

        if (!$this->validateRatePayload($tenantId, $data)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $data['version'] = $this->currentActiveRateVersion(
            $pdo,
            $tenantId,
            (int) $data['contribution_type_id'],
            (int) $data['exercise_year']
        );

        $overlap = new ContributionRateOverlapService();
        $overlaps = $overlap->findActiveOverlaps($pdo, $tenantId, $data);
        if ($overlaps !== []) {
            $this->respond(
                false,
                ['overlapping_rates' => $overlaps],
                $overlap->message($overlaps, $data['range_start'], $data['range_end']),
                409
            );
            return;
        }

        $pdo->beginTransaction();

        try {
            $id = $this->insertContributionRate($pdo, $tenantId, $data);
            $deactivated = $this->deactivateOlderRateVersions($pdo, $tenantId, $data, $id);
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível salvar a linha CCT.', 422);
            return;
        }

        $new = ['tenant_id' => $tenantId] + $data;
        $this->auditLog('CREATE', 'contribution_rates', $id, [], $new, $tenantId);
        if ($deactivated > 0) {
            $this->auditLog('CCT_OLDER_VERSIONS_DEACTIVATED', 'contribution_rates', $id, [], [
                'tenant_id' => $tenantId,
                'contribution_type_id' => (int) $data['contribution_type_id'],
                'exercise_year' => (int) $data['exercise_year'],
                'active_version' => (int) $data['version'],
                'deactivated_count' => $deactivated,
            ], $tenantId);
        }
        Logger::write('Linha CCT criada', 'INFO', ['id' => $id, 'older_versions_deactivated' => $deactivated] + $new);

        $this->respond(true, ['id' => $id, 'older_versions_deactivated' => $deactivated], 'Linha CCT cadastrada com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/contribution-rates',
        operationId: 'contributionRatesUpdate',
        summary: 'Atualizar faixa CCT de contribuicao',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['contribution_type_id', 'exercise_year'],
                properties: [
                    new OA\Property(property: 'contribution_type_id', type: 'integer'),
                    new OA\Property(property: 'company_size_id',      type: 'integer', nullable: true),
                    new OA\Property(property: 'exercise_year',        type: 'integer'),
                    new OA\Property(property: 'range_start',          type: 'number', nullable: true),
                    new OA\Property(property: 'range_end',            type: 'number', nullable: true),
                    new OA\Property(property: 'aliquot',              type: 'number', nullable: true),
                    new OA\Property(property: 'add_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'min_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'max_amount',           type: 'number', nullable: true),
                    new OA\Property(property: 'version',              type: 'integer', nullable: true),
                    new OA\Property(property: 'decision_date',        type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'standard_due_date',    type: 'string', nullable: true),
                    new OA\Property(property: 'row_description',      type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Faixa atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Faixa nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesUpdate(array $params): void
    {
        $user = $this->requireRatesManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $old = $this->fetchOne('contribution_rates', $id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Linha CCT não encontrada.', 404);
            return;
        }

        $data = $this->normalizeRatePayload($this->jsonPayload());
        $type = $this->fetchOne('contribution_types', (int) $data['contribution_type_id'], $tenantId);
        $isFixed = ($type['calculation_strategy'] ?? 'progressive') === 'fixed_by_size';
        if (!$isFixed) {
            $data['company_size_id'] = $this->nullableInt($old['company_size_id'] ?? null);
        }

        if (!$this->rateIdentityMatches($old, $data)) {
            $this->respond(false, [], 'Tipo, exercício e porte não podem ser alterados na edição.', 422);
            return;
        }

        $data['contribution_type_id'] = (int) $old['contribution_type_id'];
        $data['exercise_year'] = (int) $old['exercise_year'];
        $data['company_size_id'] = $this->nullableInt($old['company_size_id'] ?? null);
        $data['version'] = (int) $old['version'];

        if (!$this->validateRatePayload($tenantId, $data)) {
            return;
        }

        if ($this->isRateInUse($id, $tenantId)) {
            $this->saveUsedRateByCopyingVersion($tenantId, $id, $old, $data);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $overlap = new ContributionRateOverlapService();
        $overlaps = $overlap->findActiveOverlaps($pdo, $tenantId, $data, $id);
        $boundaryUnchanged = $this->rateBoundaryUnchanged($old, $data);
        if ($overlaps !== [] && !$boundaryUnchanged) {
            $this->respond(
                false,
                ['overlapping_rates' => $overlaps],
                $overlap->message($overlaps, $data['range_start'], $data['range_end']),
                409
            );
            return;
        }

        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'UPDATE contribution_rates
                 SET contribution_type_id = :contribution_type_id, company_size_id = :company_size_id,
                     exercise_year = :exercise_year, range_start = :range_start, range_end = :range_end,
                     aliquot = :aliquot, add_amount = :add_amount, min_amount = :min_amount,
                     max_amount = :max_amount, version = :version,
                     decision_date = :decision_date, standard_due_date = :standard_due_date,
                     row_description = :row_description
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => $id, 'tenant_id' => $tenantId] + $data);
            $pdo->commit();
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->respond(false, [], 'Não foi possível atualizar a linha CCT.', 422);
            return;
        }

        $this->auditLog('UPDATE', 'contribution_rates', $id, $old, $data, $tenantId);
        Logger::write('Linha CCT atualizada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $data);

        $message = 'Linha CCT atualizada com sucesso.';
        $response = [];
        if ($overlaps !== [] && $boundaryUnchanged) {
            $message .= ' ' . $overlap->boundaryWarning($overlaps);
            $response['overlapping_rates'] = $overlaps;
            $response['boundary_still_crossed'] = true;
        }

        $this->respond(true, $response, $message);
    }

    #[OA\Patch(
        path: '/api/contribution-rates/description',
        operationId: 'contributionRatesDescriptionUpdate',
        summary: 'Corrigir somente a descricao impressa de uma linha CCT',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'row_description', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Descricao impressa atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Faixa nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesDescriptionUpdate(array $params): void
    {
        $user = $this->requireRatesManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $old = $this->fetchOne('contribution_rates', $id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Linha CCT não encontrada.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $description = $this->nullableText($payload['row_description'] ?? '', 150);

        Database::getInstance()->getConnection()->prepare(
            'UPDATE contribution_rates
             SET row_description = :row_description
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'row_description' => $description,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = ['row_description' => $description];
        $this->auditLog('UPDATE_RATE_PRINT_DESCRIPTION', 'contribution_rates', $id, [
            'row_description' => $old['row_description'] ?? null,
        ], $new, $tenantId);
        Logger::write('Descrição impressa da linha CCT atualizada', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'in_use' => $this->isRateInUse($id, $tenantId),
        ] + $new);

        $this->respond(true, $new, 'Descrição impressa atualizada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/contribution-rates/status',
        operationId: 'contributionRatesToggleStatus',
        summary: 'Ativar ou inativar faixa CCT',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesToggleStatus(array $params): void
    {
        $user = $this->requireRatesManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('contribution_rates', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/contribution-rates',
        operationId: 'contributionRatesDestroy',
        summary: 'Excluir faixa CCT',
        tags: ['Tipos de Contribuicao'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Faixa excluida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Faixa em uso por boletos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ratesDestroy(array $params): void
    {
        $user = $this->requireRatesManage(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);

        if ($this->isRateInUse($id, $tenantId)) {
            $this->respond(false, [], 'Linha CCT em uso deve ser versionada, não excluída.', 409);
            return;
        }

        $this->destroy('contribution_rates', $id, $tenantId);
    }

    private function requireTypesView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('contribution_types', $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES, $json);
    }

    private function requireTypesManage(bool $json = false): ?array
    {
        if ($this->requireTypesView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_CCT_CREATE, $json);
    }

    private function requireRatesView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('cct', $json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_CCT, $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_CCT_VIEW, $json);
    }

    private function requireRatesManage(bool $json = false): ?array
    {
        if ($this->requireRatesView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_CCT_CREATE, $json);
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

    private function fetchOne(string $table, int $id, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchTypeWithRelations(int $id, int $tenantId): ?array
    {
        $type = $this->fetchOne('contribution_types', $id, $tenantId);

        if ($type === null) {
            return null;
        }

        $type['regime_ids'] = $this->relationIds('contribution_type_regimes', 'regime_id', $id, $tenantId);
        $type['company_size_ids'] = $this->relationIds('contribution_type_company_sizes', 'company_size_id', $id, $tenantId);

        return $type;
    }

    private function relationIds(string $table, string $column, int $typeId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$column} FROM {$table} WHERE contribution_type_id = :type_id AND tenant_id = :tenant_id ORDER BY {$column} ASC"
        );
        $statement->execute(['type_id' => $typeId, 'tenant_id' => $tenantId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function appendTypeRelations(array &$types, int $tenantId): void
    {
        foreach ($types as &$type) {
            $id = (int) $type['id'];
            $type['regime_ids'] = $this->relationIds('contribution_type_regimes', 'regime_id', $id, $tenantId);
            $type['company_size_ids'] = $this->relationIds('contribution_type_company_sizes', 'company_size_id', $id, $tenantId);
            $type['regimes'] = $this->relationNames(
                'contribution_type_regimes',
                'regime_id',
                'regimes',
                'name',
                $id,
                $tenantId
            );
            $type['company_sizes'] = $this->relationNames(
                'contribution_type_company_sizes',
                'company_size_id',
                'company_sizes',
                'CONCAT(acronym, " - ", name)',
                $id,
                $tenantId
            );
            $type['rates_summary'] = $this->typeRatesSummary($id, $tenantId);
        }
        unset($type);
    }

    private function typeRatesSummary(int $typeId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_rates.id,
                    contribution_rates.exercise_year,
                    contribution_rates.version,
                    contribution_rates.company_size_id,
                    contribution_rates.range_start,
                    contribution_rates.range_end,
                    contribution_rates.aliquot,
                    contribution_rates.add_amount,
                    contribution_rates.min_amount,
                    contribution_rates.max_amount,
                    contribution_rates.standard_due_date,
                    contribution_rates.row_description,
                    contribution_rates.status,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    company_sizes.display_order AS company_size_display_order
             FROM contribution_rates
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :type_id
             ORDER BY contribution_rates.exercise_year DESC,
                      contribution_rates.version DESC,
                      contribution_rates.status DESC,
                      COALESCE(company_sizes.display_order, 500) ASC,
                      COALESCE(company_sizes.acronym, company_sizes.name, contribution_rates.row_description, \'\') ASC,
                      contribution_rates.range_start ASC
             LIMIT 80'
        );
        $statement->execute(['tenant_id' => $tenantId, 'type_id' => $typeId]);

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'exercise_year' => (int) $row['exercise_year'],
                'version' => (int) $row['version'],
                'company_size_id' => $row['company_size_id'] === null ? null : (int) $row['company_size_id'],
                'company_size_label' => trim((string) (($row['company_size_acronym'] ?? '') . ' - ' . ($row['company_size_name'] ?? '')), ' -'),
                'range_start' => (float) $row['range_start'],
                'range_end' => $row['range_end'] === null ? null : (float) $row['range_end'],
                'aliquot' => ContributionAliquot::fractionToPercentPoints((float) $row['aliquot']),
                'add_amount' => (float) $row['add_amount'],
                'min_amount' => (float) $row['min_amount'],
                'max_amount' => $row['max_amount'] === null ? null : (float) $row['max_amount'],
                'standard_due_date' => $row['standard_due_date'],
                'row_description' => $row['row_description'],
                'status' => (int) $row['status'],
            ];
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    private function relationNames(string $pivotTable, string $pivotColumn, string $targetTable, string $labelExpression, int $typeId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$labelExpression} AS label
             FROM {$pivotTable}
             INNER JOIN {$targetTable} ON {$targetTable}.id = {$pivotTable}.{$pivotColumn}
                AND {$targetTable}.tenant_id = {$pivotTable}.tenant_id
             WHERE {$pivotTable}.contribution_type_id = :type_id
                AND {$pivotTable}.tenant_id = :tenant_id
             ORDER BY label ASC"
        );
        $statement->execute(['type_id' => $typeId, 'tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    private function validateTypePayload(
        int $tenantId,
        string $description,
        int $bankAccountId,
        string $periodicity,
        array $regimeIds,
        array $companySizeIds,
        float $finePercent,
        float $monthlyInterestPercent
    ): bool {
        if ($description === '' || strlen($description) > 180) {
            $this->respond(false, [], 'Descrição é obrigatória (máx. 180 caracteres).', 422);
            return false;
        }

        if (!$this->bankAccountBelongsToTenant($bankAccountId, $tenantId)) {
            $this->respond(false, [], 'Conta bancária inválida para este tenant.', 422);
            return false;
        }

        if (!in_array($periodicity, self::PERIODICITIES, true)) {
            $this->respond(false, [], 'Periodicidade inválida.', 422);
            return false;
        }

        if ($finePercent < 0 || $monthlyInterestPercent < 0) {
            $this->respond(false, [], 'Multa e juros não podem ser negativos.', 422);
            return false;
        }

        if (!$this->idsBelongToTenant('regimes', $regimeIds, $tenantId)) {
            $this->respond(false, [], 'Regime inválido para este tenant.', 422);
            return false;
        }

        if (!$this->idsBelongToTenant('company_sizes', $companySizeIds, $tenantId)) {
            $this->respond(false, [], 'Porte inválido para este tenant.', 422);
            return false;
        }

        return true;
    }

    private function syncTypeRelations(PDO $pdo, int $typeId, int $tenantId, array $regimeIds, array $companySizeIds): void
    {
        $pdo->prepare('DELETE FROM contribution_type_regimes WHERE contribution_type_id = :id AND tenant_id = :tenant_id')
            ->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
        $pdo->prepare('DELETE FROM contribution_type_company_sizes WHERE contribution_type_id = :id AND tenant_id = :tenant_id')
            ->execute(['id' => $typeId, 'tenant_id' => $tenantId]);

        $regimeStatement = $pdo->prepare(
            'INSERT INTO contribution_type_regimes (contribution_type_id, regime_id, tenant_id)
             VALUES (:contribution_type_id, :regime_id, :tenant_id)'
        );
        foreach ($regimeIds as $regimeId) {
            $regimeStatement->execute([
                'contribution_type_id' => $typeId,
                'regime_id' => $regimeId,
                'tenant_id' => $tenantId,
            ]);
        }

        $sizeStatement = $pdo->prepare(
            'INSERT INTO contribution_type_company_sizes (contribution_type_id, company_size_id, tenant_id)
             VALUES (:contribution_type_id, :company_size_id, :tenant_id)'
        );
        foreach ($companySizeIds as $companySizeId) {
            $sizeStatement->execute([
                'contribution_type_id' => $typeId,
                'company_size_id' => $companySizeId,
                'tenant_id' => $tenantId,
            ]);
        }
    }

    private function bulkApplyMode(mixed $value): string
    {
        return (string) $value === 'eligible' ? 'eligible' : 'none';
    }

    /**
     * @return array{affected: int, eligible: int, mode: string}
     */
    private function applyContributionTypeToCompanies(PDO $pdo, int $tenantId, int $typeId): array
    {
        $eligibleIds = $this->eligibleCompanyIdsForContributionType($pdo, $tenantId, $typeId);

        if ($eligibleIds === []) {
            return ['affected' => 0, 'eligible' => 0, 'mode' => 'apply_eligible'];
        }

        $statement = $pdo->prepare(
            'INSERT INTO company_contribution_types
                (company_id, contribution_type_id, tenant_id, status)
             VALUES
                (:company_id, :contribution_type_id, :tenant_id, 1)
             ON DUPLICATE KEY UPDATE status = 1'
        );
        $affected = 0;

        foreach ($eligibleIds as $companyId) {
            $statement->execute([
                'company_id' => $companyId,
                'contribution_type_id' => $typeId,
                'tenant_id' => $tenantId,
            ]);
            $affected++;
        }

        return ['affected' => $affected, 'eligible' => count($eligibleIds), 'mode' => 'apply_eligible'];
    }

    /**
     * @return array{affected: int, eligible: int, mode: string}
     */
    private function removeContributionTypeFromCompanies(PDO $pdo, int $tenantId, int $typeId): array
    {
        $statement = $pdo->prepare(
            'UPDATE company_contribution_types
             SET status = 0
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND status = 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
        ]);

        return ['affected' => $statement->rowCount(), 'eligible' => 0, 'mode' => 'remove_all'];
    }

    /**
     * @return array<int, int>
     */
    private function eligibleCompanyIdsForContributionType(PDO $pdo, int $tenantId, int $typeId): array
    {
        $type = $this->fetchTypeWithRelations($typeId, $tenantId);

        if ($type === null) {
            return [];
        }

        $params = [
            'tenant_id' => $tenantId,
            'type_id' => $typeId,
        ];
        $filters = [
            'companies.tenant_id = :tenant_id',
            'companies.status = 1',
            'companies.certificate_blocked = 0',
        ];

        $regimeIds = array_map('intval', $type['regime_ids'] ?? []);
        if ($regimeIds !== []) {
            $placeholders = [];
            foreach ($regimeIds as $index => $regimeId) {
                $key = 'regime_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $regimeId;
            }
            $filters[] = 'companies.regime_id IN (' . implode(',', $placeholders) . ')';
        }

        $sizeIds = array_map('intval', $type['company_size_ids'] ?? []);
        if ($sizeIds !== []) {
            $placeholders = [];
            foreach ($sizeIds as $index => $sizeId) {
                $key = 'size_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = $sizeId;
            }
            $filters[] = 'companies.company_size_id IN (' . implode(',', $placeholders) . ')';
        }

        $sql = 'SELECT companies.id
                FROM companies
                LEFT JOIN company_contribution_types existing
                    ON existing.company_id = companies.id
                    AND existing.tenant_id = companies.tenant_id
                    AND existing.contribution_type_id = :type_id
                    AND existing.status = 1
                WHERE ' . implode(' AND ', $filters) . '
                    AND existing.company_id IS NULL
                ORDER BY companies.id ASC';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function normalizeRatePayload(array $payload): array
    {
        $rangeEnd = $payload['range_end'] ?? null;
        $maxAmount = $payload['max_amount'] ?? null;
        $companySizeId = $payload['company_size_id'] ?? null;

        return [
            'contribution_type_id' => (int) ($payload['contribution_type_id'] ?? 0),
            'company_size_id' => ($companySizeId === '' || $companySizeId === null) ? null : (int) $companySizeId,
            'exercise_year' => (int) ($payload['exercise_year'] ?? date('Y')),
            'range_start' => $this->decimalValue($payload['range_start'] ?? 0),
            'range_end' => ($rangeEnd === '' || $rangeEnd === null) ? null : $this->decimalValue($rangeEnd),
            'aliquot' => ContributionAliquot::percentPointsToFraction($this->decimalValue($payload['aliquot'] ?? 0)),
            'add_amount' => $this->decimalValue($payload['add_amount'] ?? 0),
            'min_amount' => $this->decimalValue($payload['min_amount'] ?? 0),
            'max_amount' => ($maxAmount === '' || $maxAmount === null) ? null : $this->decimalValue($maxAmount),
            'version'          => max(1, (int) ($payload['version'] ?? 1)),
            'decision_date'    => $this->nullableDate($payload['decision_date'] ?? null),
            'standard_due_date' => $this->nullableDate($payload['standard_due_date'] ?? null),
            'row_description'  => $this->nullableText($payload['row_description'] ?? '', 150),
        ];
    }

    private function validateRatePayload(int $tenantId, array $data): bool
    {
        if (!$this->activeContributionTypeBelongsToTenant((int) $data['contribution_type_id'], $tenantId)) {
            $this->respond(false, [], 'Tipo de contribuição ativo é obrigatório para este tenant.', 422);
            return false;
        }

        if ((int) $data['exercise_year'] < 2000 || (int) $data['exercise_year'] > 2100) {
            $this->respond(false, [], 'Exercício inválido.', 422);
            return false;
        }

        $type = $this->fetchOne('contribution_types', (int) $data['contribution_type_id'], $tenantId);
        $isFixed = ($type['calculation_strategy'] ?? 'progressive') === 'fixed_by_size';

        if ($isFixed) {
            if ($data['company_size_id'] === null) {
                $this->respond(false, [], 'Porte é obrigatório para tipo de contribuição fixo por porte.', 422);
                return false;
            }
            if (!$this->idsBelongToTenant('company_sizes', [$data['company_size_id']], $tenantId)) {
                $this->respond(false, [], 'Porte inválido para este tenant.', 422);
                return false;
            }
        }

        foreach (['range_start', 'aliquot', 'add_amount', 'min_amount'] as $field) {
            if ((float) $data[$field] < 0) {
                $this->respond(false, [], 'Valores monetários e alíquota não podem ser negativos.', 422);
                return false;
            }
        }

        foreach (['range_end', 'max_amount'] as $field) {
            if ($data[$field] !== null && (float) $data[$field] < 0) {
                $this->respond(false, [], 'Valores monetários não podem ser negativos.', 422);
                return false;
            }
        }

        if (!$isFixed) {
            if ($data['range_end'] !== null && (float) $data['range_start'] > (float) $data['range_end']) {
                $this->respond(false, [], 'Faixa inicial deve ser menor ou igual à faixa final.', 422);
                return false;
            }

            if ($data['max_amount'] !== null && (float) $data['min_amount'] > (float) $data['max_amount']) {
                $this->respond(false, [], 'Valor mínimo deve ser menor ou igual ao valor máximo.', 422);
                return false;
            }
        }

        return true;
    }

    /**
     * Linha com boleto não é alterada. A coorte ativa da mesma versão é copiada;
     * a linha editada entra com o payload novo. A versão anterior só sai depois da cópia.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $data
     */
    private function saveUsedRateByCopyingVersion(int $tenantId, int $id, array $old, array $data): void
    {
        $pdo = Database::getInstance()->getConnection();
        $overlap = new ContributionRateOverlapService();
        $boundaryUnchanged = $this->rateBoundaryUnchanged($old, $data);
        $typeId = (int) $old['contribution_type_id'];
        $year = (int) $old['exercise_year'];
        $sourceVersion = (int) $old['version'];
        $inherited = [];
        $newId = 0;
        $deactivated = 0;
        $edited = $data;

        $pdo->beginTransaction();

        try {
            $locked = $pdo->prepare(
                'SELECT status FROM contribution_rates WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE'
            );
            $locked->execute(['id' => $id, 'tenant_id' => $tenantId]);
            $lockedStatus = $locked->fetchColumn();
            if ($lockedStatus === false || (int) $lockedStatus !== 1) {
                $pdo->rollBack();
                $this->respond(false, [], 'Linha CCT já foi atualizada. Recarregue a tabela.', 409);
                return;
            }

            $pdo->prepare(
                'SELECT id FROM contribution_rates
                 WHERE tenant_id = :tenant_id
                    AND contribution_type_id = :contribution_type_id
                    AND exercise_year = :exercise_year
                    AND version = :version
                    AND status = 1
                 FOR UPDATE'
            )->execute([
                'tenant_id' => $tenantId,
                'contribution_type_id' => $typeId,
                'exercise_year' => $year,
                'version' => $sourceVersion,
            ]);

            $cohort = $this->activeRateCohort($pdo, $tenantId, $typeId, $year, $sourceVersion);
            $newVersion = $this->nextRateVersion($pdo, $tenantId, $typeId, $year);
            $siblings = [];
            foreach ($cohort as $row) {
                if ((int) $row['id'] === $id) {
                    continue;
                }
                $siblings[] = $row;
            }

            $edited['contribution_type_id'] = $typeId;
            $edited['exercise_year'] = $year;
            $edited['company_size_id'] = $this->nullableInt($old['company_size_id'] ?? null);
            $edited['version'] = $newVersion;

            $inherited = $overlap->overlapsAmong($edited, $siblings);
            if (!$boundaryUnchanged && $inherited !== []) {
                $pdo->rollBack();
                $this->respond(
                    false,
                    ['overlapping_rates' => $inherited],
                    $overlap->message($inherited, $edited['range_start'], $edited['range_end']),
                    409
                );
                return;
            }

            foreach ($siblings as $row) {
                $copy = $row;
                $copy['version'] = $newVersion;
                $this->insertContributionRate($pdo, $tenantId, $copy);
            }
            $newId = $this->insertContributionRate($pdo, $tenantId, $edited);
            $deactivated = $this->deactivateOlderRateVersions($pdo, $tenantId, $edited, $newId);
            $pdo->commit();
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->respond(false, [], 'Não foi possível atualizar a linha CCT.', 422);
            return;
        }

        $this->auditLog('CREATE', 'contribution_rates', $newId, [], [
            'source_rate_id' => $id,
        ] + $edited, $tenantId);
        if ($deactivated > 0) {
            $this->auditLog('CCT_OLDER_VERSIONS_DEACTIVATED', 'contribution_rates', $newId, [], [
                'tenant_id' => $tenantId,
                'contribution_type_id' => $typeId,
                'exercise_year' => $year,
                'active_version' => (int) $edited['version'],
                'deactivated_count' => $deactivated,
                'source_rate_id' => $id,
            ], $tenantId);
        }
        Logger::write('Linha CCT atualizada', 'INFO', [
            'id' => $newId,
            'source_rate_id' => $id,
            'tenant_id' => $tenantId,
            'older_versions_deactivated' => $deactivated,
        ] + $edited);

        $message = 'Linha CCT atualizada com sucesso.';
        $response = ['id' => $newId];
        if ($boundaryUnchanged && $inherited !== []) {
            $message .= ' ' . $overlap->boundaryWarning($inherited);
            $response['overlapping_rates'] = $inherited;
            $response['boundary_still_crossed'] = true;
        }

        $this->respond(true, $response, $message);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertContributionRate(PDO $pdo, int $tenantId, array $data): int
    {
        $pdo->prepare(
            'INSERT INTO contribution_rates
                (tenant_id, contribution_type_id, company_size_id, exercise_year, range_start, range_end,
                 aliquot, add_amount, min_amount, max_amount, version,
                 decision_date, standard_due_date, row_description, status)
             VALUES
                (:tenant_id, :contribution_type_id, :company_size_id, :exercise_year, :range_start, :range_end,
                 :aliquot, :add_amount, :min_amount, :max_amount, :version,
                 :decision_date, :standard_due_date, :row_description, 1)'
        )->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => (int) $data['contribution_type_id'],
            'company_size_id' => $this->nullableInt($data['company_size_id'] ?? null),
            'exercise_year' => (int) $data['exercise_year'],
            'range_start' => $data['range_start'],
            'range_end' => ($data['range_end'] ?? null) === '' ? null : ($data['range_end'] ?? null),
            'aliquot' => $data['aliquot'],
            'add_amount' => $data['add_amount'],
            'min_amount' => $data['min_amount'],
            'max_amount' => ($data['max_amount'] ?? null) === '' ? null : ($data['max_amount'] ?? null),
            'version' => (int) $data['version'],
            'decision_date' => $data['decision_date'] ?? null,
            'standard_due_date' => $data['standard_due_date'] ?? null,
            'row_description' => $data['row_description'] ?? null,
        ]);

        return (int) $pdo->lastInsertId();
    }

    private function currentActiveRateVersion(PDO $pdo, int $tenantId, int $typeId, int $year): int
    {
        $statement = $pdo->prepare(
            'SELECT COALESCE(MAX(version), 0)
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND status = 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
        ]);
        $max = (int) $statement->fetchColumn();

        return $max > 0 ? $max : 1;
    }

    private function nextRateVersion(PDO $pdo, int $tenantId, int $typeId, int $year): int
    {
        $statement = $pdo->prepare(
            'SELECT COALESCE(MAX(version), 0) + 1
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
        ]);

        return max(1, (int) $statement->fetchColumn());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activeRateCohort(PDO $pdo, int $tenantId, int $typeId, int $year, int $version): array
    {
        $statement = $pdo->prepare(
            'SELECT contribution_rates.*,
                    contribution_types.description AS contribution_type_description,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name
             FROM contribution_rates
             INNER JOIN contribution_types ON contribution_types.id = contribution_rates.contribution_type_id
                AND contribution_types.tenant_id = contribution_rates.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :contribution_type_id
                AND contribution_rates.exercise_year = :exercise_year
                AND contribution_rates.version = :version
                AND contribution_rates.status = 1
             ORDER BY contribution_rates.id ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
            'version' => $version,
        ]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $data
     */
    private function rateIdentityMatches(array $old, array $data): bool
    {
        return (int) $old['contribution_type_id'] === (int) $data['contribution_type_id']
            && (int) $old['exercise_year'] === (int) $data['exercise_year']
            && $this->nullableInt($old['company_size_id'] ?? null) === $this->nullableInt($data['company_size_id'] ?? null);
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $data
     */
    private function rateBoundaryUnchanged(array $old, array $data): bool
    {
        return $this->rateIdentityMatches($old, $data)
            && (int) $old['version'] === (int) $data['version']
            && $this->moneyToCents($old['range_start']) === $this->moneyToCents($data['range_start'])
            && $this->sameNullableCents($old['range_end'] ?? null, $data['range_end'] ?? null);
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function sameNullableCents(mixed $left, mixed $right): bool
    {
        $leftOpen = $left === null || $left === '';
        $rightOpen = $right === null || $right === '';
        if ($leftOpen || $rightOpen) {
            return $leftOpen && $rightOpen;
        }

        return $this->moneyToCents($left) === $this->moneyToCents($right);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function deactivateOlderRateVersions(PDO $pdo, int $tenantId, array $data, int $currentRateId): int
    {
        $statement = $pdo->prepare(
            'UPDATE contribution_rates
             SET status = 0
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND version < :version
                AND id <> :current_rate_id
                AND status = 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => (int) $data['contribution_type_id'],
            'exercise_year' => (int) $data['exercise_year'],
            'version' => (int) $data['version'],
            'current_rate_id' => $currentRateId,
        ]);

        return $statement->rowCount();
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function appendGapAnalysis(array &$rows, int $tenantId): void
    {
        if ($rows === []) {
            return;
        }

        $groups = [];

        foreach ($rows as $index => $row) {
            if (($row['calculation_strategy'] ?? 'progressive') !== 'progressive') {
                $rows[$index]['gap_status'] = 'not_applicable';
                $rows[$index]['gaps'] = [];
                continue;
            }

            $key = $this->gapGroupKey($row);
            $groups[$key]['indexes'][] = $index;
            $groups[$key]['meta'] = [
                'contribution_type_id' => (int) $row['contribution_type_id'],
                'exercise_year' => (int) $row['exercise_year'],
                'version' => (int) $row['version'],
                'company_size_id' => $row['company_size_id'] === null ? null : (int) $row['company_size_id'],
            ];
        }

        foreach ($groups as $group) {
            $analysis = $this->analyzeRateGaps($tenantId, $group['meta']);

            foreach ($group['indexes'] as $index) {
                $rows[$index]['gap_status'] = $analysis['status'];
                $rows[$index]['gaps'] = $analysis['gaps'];
            }
        }
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{status: string, gaps: array<int, array{from: string, to: ?string}>}
     */
    private function analyzeRateGaps(int $tenantId, array $meta): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT range_start, range_end
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND version = :version
                AND (company_size_id <=> :company_size_id)
                AND status = 1
             ORDER BY range_start ASC, COALESCE(range_end, 999999999999.99) ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $meta['contribution_type_id'],
            'exercise_year' => $meta['exercise_year'],
            'version' => $meta['version'],
            'company_size_id' => $meta['company_size_id'],
        ]);

        $ranges = $statement->fetchAll(PDO::FETCH_ASSOC);

        if ($ranges === []) {
            return ['status' => 'incomplete', 'gaps' => [['from' => '0.00', 'to' => null]]];
        }

        $expectedStart = 0;
        $gaps = [];
        $hasOpenEndedRange = false;

        foreach ($ranges as $range) {
            $start = $this->moneyToCents($range['range_start']);

            if ($start > $expectedStart) {
                $gaps[] = [
                    'from' => $this->centsToMoney($expectedStart),
                    'to' => $this->centsToMoney($start - 1),
                ];
            }

            if ($range['range_end'] === null) {
                $hasOpenEndedRange = true;
                break;
            }

            $end = $this->moneyToCents($range['range_end']);
            $expectedStart = max($expectedStart, $end + 1);
        }

        if (!$hasOpenEndedRange) {
            $gaps[] = ['from' => $this->centsToMoney($expectedStart), 'to' => null];
            return ['status' => 'incomplete', 'gaps' => $gaps];
        }

        return [
            'status' => $gaps === [] ? 'ok' : 'has_gaps',
            'gaps' => $gaps,
        ];
    }

    private function gapGroupKey(array $row): string
    {
        return implode(':', [
            (int) $row['contribution_type_id'],
            (int) $row['exercise_year'],
            (int) $row['version'],
            $row['company_size_id'] === null ? 'null' : (string) (int) $row['company_size_id'],
        ]);
    }

    private function moneyToCents(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    private function centsToMoney(int $cents): string
    {
        return number_format(max(0, $cents) / 100, 2, '.', '');
    }

    private function toggleStatus(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $record = $this->fetchOne($table, $id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $status = isset($payload['status']) ? (int) (bool) $payload['status'] : null;

        if ($status === null) {
            $this->respond(false, [], 'Status inválido.', 422);
            return;
        }

        if ($table === 'contribution_rates' && $status === 1 && (int) $record['status'] !== 1) {
            $overlap = new ContributionRateOverlapService();
            $overlaps = $overlap->findActiveOverlaps(
                Database::getInstance()->getConnection(),
                $tenantId,
                $record,
                $id
            );
            if ($overlaps !== []) {
                $this->respond(
                    false,
                    ['overlapping_rates' => $overlaps],
                    $overlap->message($overlaps, $record['range_start'], $record['range_end']),
                    409
                );
                return;
            }
        }

        Database::getInstance()->getConnection()->prepare(
            "UPDATE {$table} SET status = :status WHERE id = :id AND tenant_id = :tenant_id"
        )->execute(['status' => $status, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->auditLog('STATUS_CHANGE', $table, $id, ['status' => (int) $record['status']], ['status' => $status], $tenantId);
        Logger::write('Status de regra de contribuição alterado', 'INFO', ['table' => $table, 'id' => $id, 'status' => $status, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Status atualizado.');
    }

    private function destroy(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $record = $this->fetchOne($table, $id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                "UPDATE {$table} SET status = 0 WHERE id = :id AND tenant_id = :tenant_id"
            )->execute(['id' => $id, 'tenant_id' => $tenantId]);
        } catch (PDOException $e) {
            if (str_starts_with($e->getCode(), '23')) {
                $this->respond(false, [], 'Não é possível inativar: registro está vinculado a outros cadastros.', 409);
                return;
            }

            Logger::write('Erro ao inativar regra de contribuição', 'ERROR', ['table' => $table, 'id' => $id, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro ao inativar o registro.', 500);
            return;
        }

        $this->auditLog('STATUS_CHANGE', $table, $id, ['status' => (int) ($record['status'] ?? 1)], ['status' => 0], $tenantId);
        Logger::write('Regra de contribuição inativada', 'INFO', ['table' => $table, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Registro inativado com sucesso.');
    }

    private function activeBankAccounts(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT bank_accounts.id, bank_accounts.number, bank_accounts.digit, bank_accounts.purpose,
                    bank_accounts.account_type, bank_accounts.boleto_registration_enabled,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
             FROM bank_accounts
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = bank_accounts.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = bank_accounts.tenant_id
             WHERE bank_accounts.tenant_id = :tenant_id
                AND bank_accounts.status = 1
                AND bank_accounts.account_type <> "unused"
                AND bank_accounts.boleto_registration_enabled = 1
                AND bank_branches.status = 1
                AND banks.status = 1
             ORDER BY banks.code_febraban ASC, bank_branches.code ASC, bank_accounts.number ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activeRegimes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name FROM regimes WHERE tenant_id = :tenant_id AND status = 1 ORDER BY name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activeCompanySizes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, acronym, name, display_order
             FROM company_sizes
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY display_order ASC, acronym ASC, name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function activeContributionTypes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, description, calculation_strategy
             FROM contribution_types
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function bankAccountBelongsToTenant(int $accountId, int $tenantId): bool
    {
        if ($accountId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM bank_accounts
             WHERE id = :id
                AND tenant_id = :tenant_id
                AND status = 1
                AND account_type <> "unused"'
        );
        $statement->execute(['id' => $accountId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function activeContributionTypeBelongsToTenant(int $typeId, int $tenantId): bool
    {
        if ($typeId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM contribution_types WHERE id = :id AND tenant_id = :tenant_id AND status = 1'
        );
        $statement->execute(['id' => $typeId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function idsBelongToTenant(string $table, array $ids, int $tenantId): bool
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return true;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE tenant_id = ? AND id IN ({$placeholders})"
        );
        $statement->execute([$tenantId, ...$ids]);

        return (int) $statement->fetchColumn() === count($ids);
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

    private function decimalValue(mixed $value): float
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', $value);
        }

        return round((float) $value, 6);
    }

    private function percentValue(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return $this->decimalValue($value);
    }

    private function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $d = \DateTime::createFromFormat('Y-m-d', (string) $value);
        return ($d !== false && $d->format('Y-m-d') === (string) $value) ? (string) $value : null;
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $text = mb_substr(trim((string) $value), 0, $maxLength);
        return $text !== '' ? $text : null;
    }

    private function periodicityOptions(): array
    {
        return [
            ['value' => 'monthly', 'label' => 'Mensal'],
            ['value' => 'annual', 'label' => 'Anual'],
            ['value' => 'single', 'label' => 'Única'],
        ];
    }

    private function isRateInUse(int $id, int $tenantId): bool
    {
        if ($id <= 0) {
            return false;
        }

        // Soft delete não libera a faixa: a linha continua contando como uso.
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND contribution_rate_id = :contribution_rate_id'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_rate_id' => $id,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function sanitizeStrategy(string $value): string
    {
        return in_array($value, ['progressive', 'fixed_by_size'], true) ? $value : 'progressive';
    }

    private function sanitizeCategory(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return in_array($v, ['sindical', 'patronal', 'outro'], true) ? $v : null;
    }
}
