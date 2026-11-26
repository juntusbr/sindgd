<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\ComplianceService;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class RepisController extends Controller
{
    public function index(): void
    {
        $user = $this->requireView(false);

        if ($user === null) {
            return;
        }

        $this->render('pages/repis.php', [
            'title' => 'REPIS Gatekeeper',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/repis',
        operationId: 'repisList',
        summary: 'Lista registros REPIS do tenant com status de elegibilidade',
        tags: ['REPIS'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Lista REPIS retornada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function list(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $tenantId = $this->tenantId($user);
        $year = $this->resolveExerciseYear($tenantId);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(10, min(100, (int) ($_GET['per_page'] ?? 50)));
        $offset = ($page - 1) * $perPage;
        $search = trim((string) ($_GET['search'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $sizeId = (int) ($_GET['company_size_id'] ?? 0);

        // REPIS só faz sentido para contribuintes ativos hoje — inativos nunca entram aqui.
        $fromSql = ' FROM companies
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN repis_authorizations ON repis_authorizations.company_id = companies.id
                AND repis_authorizations.tenant_id = companies.tenant_id
                AND repis_authorizations.exercise_year = :exercise_year
             WHERE companies.tenant_id = :tenant_id
                AND companies.status = 1 AND companies.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId, 'exercise_year' => $year];

        if ($search !== '') {
            $fromSql .= ' AND (companies.razao_social LIKE :search
                OR REPLACE(REPLACE(REPLACE(companies.cnpj, ".", ""), "/", ""), "-", "") LIKE :search_cnpj)';
            $params['search'] = '%' . $search . '%';
            $params['search_cnpj'] = '%' . Cnpj::normalize($search) . '%';
        }

        if ($sizeId > 0) {
            $fromSql .= ' AND companies.company_size_id = :size_id';
            $params['size_id'] = $sizeId;
        }

        if ($status === 'eligible' || $status === 'ineligible') {
            $fromSql .= ' AND repis_authorizations.status = :auth_status';
            $params['auth_status'] = $status;
        } elseif ($status === 'not_validated') {
            $fromSql .= ' AND repis_authorizations.id IS NULL';
        } elseif ($status === 'override') {
            $fromSql .= ' AND repis_authorizations.manual_override = 1';
        } elseif ($status === 'pending') {
            $fromSql .= " AND repis_authorizations.pending_items IS NOT NULL AND JSON_LENGTH(repis_authorizations.pending_items) > 0";
        }

        $pendingCodeAllowlist = [
            'company_not_found', 'company_inactive', 'certificate_blocked',
            'missing_city_id', 'missing_main_activity_id', 'missing_regime_id',
            'missing_company_size_id', 'missing_capital_social',
            'repis_sizes_not_configured', 'company_size_not_allowed',
            'required_contributions_not_configured', 'required_boleto_not_paid',
        ];
        $pendingCode = (string) ($_GET['pending_code'] ?? '');
        if ($pendingCode !== '' && in_array($pendingCode, $pendingCodeAllowlist, true)) {
            $fromSql .= " AND repis_authorizations.pending_items IS NOT NULL
                AND JSON_SEARCH(repis_authorizations.pending_items, 'one', :pending_code, NULL, '\$[*].code') IS NOT NULL";
            $params['pending_code'] = $pendingCode;
        }

        $countStatement = $pdo->prepare('SELECT COUNT(*)' . $fromSql);
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $statement = $pdo->prepare(
            'SELECT companies.id AS company_id, companies.cnpj, companies.razao_social,
                    companies.status AS company_status, companies.certificate_blocked,
                    companies.company_size_id,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    repis_authorizations.id AS authorization_id,
                    repis_authorizations.status AS authorization_status,
                    repis_authorizations.authorization_hash,
                    repis_authorizations.pending_items,
                    repis_authorizations.checked_values,
                    repis_authorizations.manual_override,
                    repis_authorizations.override_reason,
                    repis_authorizations.validated_at,
                    repis_authorizations.overridden_at'
            . $fromSql . '
             ORDER BY companies.razao_social ASC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['exercise_year'] = $year;
            $row['status'] = $row['authorization_status'] ?: 'not_validated';
            $row['pending_items'] = $this->toArrayValue($row['pending_items'] ?? []);
            $row['checked_values'] = $this->toArrayValue($row['checked_values'] ?? []);
            $row['pending_count'] = count($row['pending_items']);
        }
        unset($row);

        // Resumo (cards) sempre sobre TODOS os ativos do exercício, sem paginação/filtro de busca/porte/status —
        // senão os cards mudariam de acordo com a página atual, o que não faz sentido pra um resumo.
        $summaryStatement = $pdo->prepare(
            'SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN repis_authorizations.status = "eligible" THEN 1 ELSE 0 END) AS eligible,
                SUM(CASE WHEN repis_authorizations.status = "ineligible" THEN 1 ELSE 0 END) AS ineligible,
                SUM(CASE WHEN repis_authorizations.id IS NULL THEN 1 ELSE 0 END) AS not_validated,
                SUM(CASE WHEN repis_authorizations.manual_override = 1 THEN 1 ELSE 0 END) AS overrides
             FROM companies
             LEFT JOIN repis_authorizations ON repis_authorizations.company_id = companies.id
                AND repis_authorizations.tenant_id = companies.tenant_id
                AND repis_authorizations.exercise_year = :exercise_year
             WHERE companies.tenant_id = :tenant_id
                AND companies.status = 1 AND companies.deleted_at IS NULL'
        );
        $summaryStatement->execute(['tenant_id' => $tenantId, 'exercise_year' => $year]);
        $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC) ?: [];

        Router::json([
            'success' => true,
            'data' => $rows,
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                ],
                'summary' => [
                    'total' => (int) ($summary['total'] ?? 0),
                    'eligible' => (int) ($summary['eligible'] ?? 0),
                    'ineligible' => (int) ($summary['ineligible'] ?? 0),
                    'not_validated' => (int) ($summary['not_validated'] ?? 0),
                    'overrides' => (int) ($summary['overrides'] ?? 0),
                ],
            ],
            'message' => 'Status REPIS carregado.',
        ]);
    }

    #[OA\Get(
        path: '/api/repis/form-data',
        operationId: 'repisFormData',
        summary: 'Dados para formulario REPIS (settings, portes, anos)',
        tags: ['REPIS'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Dados do formulario retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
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
            'settings' => $this->settings($tenantId),
            'company_sizes' => $this->companySizes($tenantId),
            'allowed_company_size_ids' => $this->allowedCompanySizeIds($tenantId),
            'years' => $this->cctYears($tenantId),
        ], 'Dados REPIS carregados.');
    }

    #[OA\Post(
        path: '/api/repis/validate',
        operationId: 'repisValidate',
        summary: 'Validar elegibilidade REPIS de um contribuinte',
        tags: ['REPIS'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['company_id', 'exercise_year'],
                properties: [
                    new OA\Property(property: 'company_id',    type: 'integer'),
                    new OA\Property(property: 'exercise_year', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Resultado da validacao REPIS.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function validate(): void
    {
        $user = $this->requireValidate(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $companyId = (int) ($payload['company_id'] ?? 0);
        $year = (int) ($payload['exercise_year'] ?? $this->settings($tenantId)['default_exercise_year']);

        if ($companyId <= 0 || !$this->validYear($year)) {
            $this->respond(false, [], 'Contribuinte e exercício são obrigatórios.', 422);
            return;
        }

        $result = (new ComplianceService())->evaluateRepis($tenantId, $companyId, $year);
        $authorization = $this->saveAuthorization($tenantId, $companyId, $year, $result, (int) ($user['id'] ?? 0));

        $this->auditLog('VALIDATE', 'repis_authorizations', (int) $authorization['id'], [], $authorization, $tenantId);
        Logger::write('Validação REPIS executada', 'INFO', [
            'id' => (int) $authorization['id'],
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'exercise_year' => $year,
            'status' => $authorization['status'],
        ]);

        $this->respond(true, $authorization, 'Validação REPIS concluída.');
    }

    #[OA\Post(
        path: '/api/repis/validate-batch',
        operationId: 'repisValidateBatch',
        summary: 'Validar elegibilidade REPIS de todos os contribuintes do tenant',
        tags: ['REPIS'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['exercise_year'],
                properties: [
                    new OA\Property(property: 'exercise_year', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Resumo da validacao em lote.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Exercicio invalido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function validateBatch(): void
    {
        $user = $this->requireValidate(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $year = (int) ($payload['exercise_year'] ?? $this->settings($tenantId)['default_exercise_year']);

        if (!$this->validYear($year)) {
            $this->respond(false, [], 'Exercício inválido.', 422);
            return;
        }

        $companyIds = $this->tenantCompanyIds($tenantId);
        $service = new ComplianceService();
        $summary = ['eligible' => 0, 'ineligible' => 0, 'total' => 0];

        foreach ($companyIds as $companyId) {
            $result = $service->evaluateRepis($tenantId, $companyId, $year);
            $authorization = $this->saveAuthorization($tenantId, $companyId, $year, $result, (int) ($user['id'] ?? 0));
            $summary[$authorization['status']]++;
            $summary['total']++;
        }

        $this->auditLog('VALIDATE_BATCH', 'repis_authorizations', null, [], [
            'tenant_id' => $tenantId,
            'exercise_year' => $year,
            'summary' => $summary,
        ], $tenantId);
        Logger::write('Validação REPIS em lote executada', 'INFO', [
            'tenant_id' => $tenantId,
            'exercise_year' => $year,
            'summary' => $summary,
        ]);

        $this->respond(true, $summary, 'Validação em lote concluída.');
    }

    #[OA\Post(
        path: '/api/repis/override',
        operationId: 'repisOverride',
        summary: 'Forcar status REPIS manualmente (override)',
        tags: ['REPIS'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status', 'override_reason'],
                properties: [
                    new OA\Property(property: 'status',          type: 'string', enum: ['eligible', 'ineligible']),
                    new OA\Property(property: 'override_reason', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Override aplicado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Autorizacao nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function override(array $params): void
    {
        $user = $this->requireOverride(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId($params);
        $old = $this->fetchAuthorization($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Autorização REPIS não encontrada.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $status = (string) ($payload['status'] ?? '');
        $reason = $this->privacySafeText($payload['override_reason'] ?? '', 255);

        if (!in_array($status, ['eligible', 'ineligible'], true) || $reason === '') {
            $this->respond(false, [], 'Status e justificativa são obrigatórios para override.', 422);
            return;
        }

        $hash = $this->authorizationHash($tenantId, (int) $old['company_id'], (int) $old['exercise_year'], [
            'status' => $status,
            'override_reason' => $reason,
            'overridden_by' => (int) ($user['id'] ?? 0),
            'time' => microtime(true),
        ]);

        Database::getInstance()->getConnection()->prepare(
            'UPDATE repis_authorizations
             SET status = :status, authorization_hash = :authorization_hash,
                 manual_override = 1, override_reason = :override_reason,
                 overridden_by = :overridden_by, overridden_at = CURRENT_TIMESTAMP
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'status' => $status,
            'authorization_hash' => $hash,
            'override_reason' => mb_substr($reason, 0, 255),
            'overridden_by' => (int) ($user['id'] ?? 0) ?: null,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $new = $this->fetchAuthorization($id, $tenantId) ?? [];
        $this->auditLog('OVERRIDE', 'repis_authorizations', $id, $old, $new, $tenantId);
        Logger::write('Override REPIS aplicado', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'status' => $status,
            'reason' => $reason,
        ]);

        $this->respond(true, $new, 'Override REPIS aplicado.');
    }

    #[OA\Post(
        path: '/api/repis/settings',
        operationId: 'repisSettingsSave',
        summary: 'Salvar configuracoes REPIS do tenant (exercicio padrao e portes elegíveis)',
        tags: ['REPIS'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['default_exercise_year'],
                properties: [
                    new OA\Property(property: 'default_exercise_year',   type: 'integer'),
                    new OA\Property(property: 'allowed_company_size_ids', type: 'array',
                        items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Configuracoes salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function settingsSave(): void
    {
        $user = $this->requireOverride(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $old = [
            'settings' => $this->settings($tenantId),
            'allowed_company_size_ids' => $this->allowedCompanySizeIds($tenantId),
        ];
        $payload = $this->jsonPayload();
        $allowedIds = $this->normalizeIntList($payload['allowed_company_size_ids'] ?? []);
        $year = (int) ($payload['default_exercise_year'] ?? $old['settings']['default_exercise_year']);

        if (!$this->validYear($year)) {
            $this->respond(false, [], 'Exercício inválido.', 422);
            return;
        }

        if (!$this->idsBelongToTenant('company_sizes', $allowedIds, $tenantId)) {
            $this->respond(false, [], 'Porte inválido para este tenant.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'INSERT INTO repis_settings (tenant_id, default_exercise_year)
                 VALUES (:tenant_id, :default_exercise_year)
                 ON DUPLICATE KEY UPDATE default_exercise_year = VALUES(default_exercise_year)'
            )->execute(['tenant_id' => $tenantId, 'default_exercise_year' => $year]);
            $pdo->prepare('DELETE FROM repis_allowed_company_sizes WHERE tenant_id = :tenant_id')
                ->execute(['tenant_id' => $tenantId]);
            $insert = $pdo->prepare(
                'INSERT INTO repis_allowed_company_sizes (tenant_id, company_size_id)
                 VALUES (:tenant_id, :company_size_id)'
            );
            foreach ($allowedIds as $sizeId) {
                $insert->execute(['tenant_id' => $tenantId, 'company_size_id' => $sizeId]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao salvar configurações REPIS', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível salvar configurações REPIS.', 422);
            return;
        }

        $new = [
            'settings' => $this->settings($tenantId),
            'allowed_company_size_ids' => $this->allowedCompanySizeIds($tenantId),
        ];
        $this->auditLog('UPDATE_SETTINGS', 'repis_settings', null, $old, $new, $tenantId);
        Logger::write('Configurações REPIS atualizadas', 'INFO', ['tenant_id' => $tenantId] + $new);

        $this->respond(true, $new, 'Configurações REPIS salvas.');
    }

    public function companySearch(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $q = trim((string) ($_GET['q'] ?? ''));

        if (strlen($q) < 2) {
            Router::json(['success' => true, 'data' => []]);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, razao_social, cnpj
             FROM companies
             WHERE tenant_id = :tenant_id AND deleted_at IS NULL
               AND (razao_social LIKE :q
                OR REPLACE(REPLACE(REPLACE(companies.cnpj, ".", ""), "/", ""), "-", "") LIKE :q_cnpj)
             ORDER BY razao_social ASC
             LIMIT 10'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'q' => '%' . $q . '%',
            'q_cnpj' => '%' . Cnpj::normalize($q) . '%',
        ]);

        Router::json(['success' => true, 'data' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
    }

    public function listProtocols(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $where = 'WHERE rp.tenant_id = :tenant_id AND rp.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $year = (int) ($_GET['exercise_year'] ?? 0);
        if ($this->validYear($year)) {
            $where .= ' AND rp.exercise_year = :exercise_year';
            $params['exercise_year'] = $year;
        }

        $companyId = (int) ($_GET['company_id'] ?? 0);
        if ($companyId > 0) {
            $where .= ' AND rp.company_id = :company_id';
            $params['company_id'] = $companyId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT rp.id, rp.exercise_year, rp.protocol_number, rp.situation,
                    rp.received_at, rp.issued_at, rp.notes, rp.source, rp.created_at,
                    companies.razao_social, companies.cnpj,
                    accountants.name AS accountant_name
             FROM repis_protocols rp
             INNER JOIN companies ON companies.id = rp.company_id AND companies.tenant_id = rp.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador AND accountants.tenant_id = companies.tenant_id
             {$where}
             ORDER BY rp.received_at DESC, rp.id DESC
             LIMIT 10000"
        );
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Protocolos REPIS carregados.');
    }

    public function createProtocol(): void
    {
        $user = $this->requireOverride(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $companyId = (int) ($payload['company_id'] ?? 0);
        $year = (int) ($payload['exercise_year'] ?? 0);
        $situation = (string) ($payload['situation'] ?? '');

        if ($companyId <= 0 || !$this->validYear($year) || !in_array($situation, ['pending', 'approved', 'rejected', 'revoked'], true)) {
            $this->respond(false, [], 'Contribuinte, exercício e situação são obrigatórios.', 422);
            return;
        }

        if (!$this->idsBelongToTenant('companies', [$companyId], $tenantId)) {
            $this->respond(false, [], 'Contribuinte inválido para este tenant.', 422);
            return;
        }

        $protocolNumber = trim((string) ($payload['protocol_number'] ?? ''));
        if ($protocolNumber === '') {
            $protocolNumber = 'REPIS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        }

        $receivedAt = $this->dateOrNull($payload['received_at'] ?? null);
        $issuedAt = $this->dateOrNull($payload['issued_at'] ?? null);
        $notes = trim((string) ($payload['notes'] ?? ''));

        $pdo = Database::getInstance()->getConnection();
        $pdo->prepare(
            'INSERT INTO repis_protocols
                (tenant_id, company_id, exercise_year, protocol_number, situation, received_at, issued_at, notes, source, created_by)
             VALUES
                (:tenant_id, :company_id, :exercise_year, :protocol_number, :situation, :received_at, :issued_at, :notes, "manual", :created_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'exercise_year' => $year,
            'protocol_number' => $protocolNumber,
            'situation' => $situation,
            'received_at' => $receivedAt,
            'issued_at' => $issuedAt,
            'notes' => $notes !== '' ? $notes : null,
            'created_by' => (int) ($user['id'] ?? 0) ?: null,
        ]);

        $newId = (int) $pdo->lastInsertId();
        $this->auditLog('CREATE', 'repis_protocols', $newId, [], [
            'tenant_id' => $tenantId, 'company_id' => $companyId,
            'exercise_year' => $year, 'situation' => $situation,
        ], $tenantId);

        $this->respond(true, ['id' => $newId], 'Protocolo REPIS criado.');
    }

    public function updateProtocol(): void
    {
        $user = $this->requireOverride(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);

        if ($id <= 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $old = $pdo->prepare('SELECT * FROM repis_protocols WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL LIMIT 1');
        $old->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $existing = $old->fetch(PDO::FETCH_ASSOC);

        if ($existing === false) {
            $this->respond(false, [], 'Protocolo não encontrado.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $situation = (string) ($payload['situation'] ?? $existing['situation']);

        if (!in_array($situation, ['pending', 'approved', 'rejected', 'revoked'], true)) {
            $this->respond(false, [], 'Situação inválida.', 422);
            return;
        }

        $protocolNumber = array_key_exists('protocol_number', $payload)
            ? trim((string) $payload['protocol_number'])
            : (string) $existing['protocol_number'];
        $receivedAt = array_key_exists('received_at', $payload)
            ? $this->dateOrNull($payload['received_at'])
            : $existing['received_at'];
        $issuedAt = array_key_exists('issued_at', $payload)
            ? $this->dateOrNull($payload['issued_at'])
            : $existing['issued_at'];
        $notes = array_key_exists('notes', $payload)
            ? trim((string) $payload['notes'])
            : (string) ($existing['notes'] ?? '');

        $pdo->prepare(
            'UPDATE repis_protocols
             SET situation = :situation, protocol_number = :protocol_number,
                 received_at = :received_at, issued_at = :issued_at, notes = :notes
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'situation' => $situation,
            'protocol_number' => $protocolNumber !== '' ? $protocolNumber : null,
            'received_at' => $receivedAt,
            'issued_at' => $issuedAt,
            'notes' => $notes !== '' ? $notes : null,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $this->auditLog('UPDATE', 'repis_protocols', $id, $existing, compact('situation', 'protocolNumber', 'receivedAt', 'issuedAt', 'notes'), $tenantId);

        $this->respond(true, ['id' => $id], 'Protocolo REPIS atualizado.');
    }

    public function deleteProtocol(): void
    {
        $user = $this->requireOverride(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $id = $this->resolveId([]);

        if ($id <= 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $rows = Database::getInstance()->getConnection()->prepare(
            'UPDATE repis_protocols SET deleted_at = CURRENT_TIMESTAMP WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
        );
        $rows->execute(['id' => $id, 'tenant_id' => $tenantId]);

        if ($rows->rowCount() === 0) {
            $this->respond(false, [], 'Protocolo não encontrado.', 404);
            return;
        }

        $this->auditLog('DELETE', 'repis_protocols', $id, [], ['deleted_at' => date('Y-m-d H:i:s')], $tenantId);

        $this->respond(true, [], 'Protocolo REPIS excluído.');
    }

    #[OA\Get(
        path: '/api/repis/sindg-balance',
        operationId: 'repisSindgBalance',
        summary: 'Balanço agregado de certificados REPIS recebido do sistema de Certificados via SindG',
        tags: ['REPIS'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Balanço SindG retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindgBalance(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();

        // Só o balanço REPIS interessa nesta aba (a página é REPIS) — tipo_processo
        // é uma dimensão do schema (a tabela aceitaria qualquer categoria que o
        // sistema de Certificados processe), mas hoje só ADESAO_REPIS chega
        // (SindgCertificatesSync::TIPO_PROCESSO_INTERESSE já filtra antes de
        // gravar) — fixo aqui por clareza e blindagem futura, não porque outro
        // valor exista de fato.
        $tipoProcesso = 'ADESAO_REPIS';
        $year = (int) ($_GET['exercise_year'] ?? 0);

        $countsWhere = 'tenant_id = :tenant_id AND tipo_processo = :tipo_processo';
        $markersWhere = 'rm.tenant_id = :tenant_id AND rm.tipo_processo = :tipo_processo';
        $params = ['tenant_id' => $tenantId, 'tipo_processo' => $tipoProcesso];

        if ($this->validYear($year)) {
            $countsWhere .= ' AND exercise_year = :exercise_year';
            $markersWhere .= ' AND rm.exercise_year = :exercise_year';
            $params['exercise_year'] = $year;
        }

        // Detalhe por status bruto — nunca reinterpretado aqui, mesma regra da
        // coluna sindg_certificates_balance_counts.status (migration 130): "Valor
        // bruto devolvido pelo sistema de certificados... nunca reinterpretado
        // aqui". Os 3 agrupamentos da query de resumo logo abaixo são só para os
        // cards.
        $statusStatement = $pdo->prepare(
            "SELECT status, exercise_year, quantidade, updated_at
             FROM sindg_certificates_balance_counts
             WHERE {$countsWhere}
             ORDER BY exercise_year DESC, status ASC"
        );
        $statusStatement->execute($params);
        $statusBreakdown = $statusStatement->fetchAll(PDO::FETCH_ASSOC);

        // "Expedidos"/"indeferidos" usam os mesmos status brutos que
        // app/service/sindg_certificates_history_changes.php (repositório
        // Certificados) filtra antes de enviar — se aquele filtro ganhar um novo
        // status terminal, esta lista precisa acompanhar. "Protocoladas" é a soma
        // de tudo, sem lista própria: todo status que chega aqui já é terminal (o
        // filtro de origem nunca deixa passar "pendente empresa" nem nenhum outro
        // status intermediário), então fica automaticamente correto mesmo se um
        // novo status terminal for adicionado à origem no futuro.
        $summaryStatement = $pdo->prepare(
            "SELECT
                COALESCE(SUM(quantidade), 0) AS protocoladas,
                COALESCE(SUM(CASE WHEN status IN ('aprovado', 'finalizado') THEN quantidade ELSE 0 END), 0) AS expedidos,
                COALESCE(SUM(CASE WHEN status IN ('rejeitada sincomercio', 'rejeitada sincomerciario') THEN quantidade ELSE 0 END), 0) AS indeferidos
             FROM sindg_certificates_balance_counts
             WHERE {$countsWhere}"
        );
        $summaryStatement->execute($params);
        $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC) ?: [];

        $revocationCountStatement = $pdo->prepare(
            "SELECT COUNT(*) FROM sindg_certificates_revocation_markers rm WHERE {$markersWhere}"
        );
        $revocationCountStatement->execute($params);
        $revocationCount = (int) $revocationCountStatement->fetchColumn();

        // LEFT JOIN (não INNER) de propósito — external_code sem contribuinte
        // correspondente em companies é dado real (visto em produção): mostra o
        // código bruto em vez de esconder a linha.
        $revocationsStatement = $pdo->prepare(
            "SELECT rm.external_code, rm.exercise_year, rm.created_at,
                    companies.razao_social, companies.cnpj
             FROM sindg_certificates_revocation_markers rm
             LEFT JOIN companies ON companies.tenant_id = rm.tenant_id
                AND companies.external_code = rm.external_code
             WHERE {$markersWhere}
             ORDER BY rm.created_at DESC"
        );
        $revocationsStatement->execute($params);
        $revocations = $revocationsStatement->fetchAll(PDO::FETCH_ASSOC);

        // Lista de anos SEMPRE completa (nunca filtrada por :exercise_year) — é o
        // que popula o <select> do filtro. Mesmo padrão de UNION de duas tabelas
        // já usado em cctYears() acima, com sufixo _2 nos parâmetros: MySQL com
        // ATTR_EMULATE_PREPARES=false (ver app/Core/Database.php) não aceita o
        // mesmo parâmetro nomeado duas vezes numa única query.
        $yearsStatement = $pdo->prepare(
            'SELECT exercise_year FROM sindg_certificates_balance_counts
                WHERE tenant_id = :tenant_id AND tipo_processo = :tipo_processo
             UNION
             SELECT exercise_year FROM sindg_certificates_revocation_markers
                WHERE tenant_id = :tenant_id_2 AND tipo_processo = :tipo_processo_2
             ORDER BY exercise_year DESC'
        );
        $yearsStatement->execute([
            'tenant_id' => $tenantId, 'tipo_processo' => $tipoProcesso,
            'tenant_id_2' => $tenantId, 'tipo_processo_2' => $tipoProcesso,
        ]);

        $this->respond(true, [
            'years' => array_map('intval', $yearsStatement->fetchAll(PDO::FETCH_COLUMN)),
            'summary' => [
                'protocoladas' => (int) ($summary['protocoladas'] ?? 0),
                'expedidos' => (int) ($summary['expedidos'] ?? 0),
                'indeferidos' => (int) ($summary['indeferidos'] ?? 0),
                'revogados' => $revocationCount,
            ],
            'status_breakdown' => $statusBreakdown,
            'revocations' => $revocations,
        ], 'Balanço SindG carregado.');
    }

    private function dateOrNull(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $ts = strtotime((string) $value);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_REPIS, $json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('repis', $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_REPIS_VIEW, $json);
    }

    private function requireValidate(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_REPIS_VALIDATE, $json);
    }

    private function requireOverride(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_REPIS_OVERRIDE, $json);
    }

    private function saveAuthorization(int $tenantId, int $companyId, int $year, array $result, int $userId): array
    {
        $hash = $this->authorizationHash($tenantId, $companyId, $year, $result);
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare(
            'INSERT INTO repis_authorizations
                (tenant_id, company_id, exercise_year, status, authorization_hash,
                 checked_values, pending_items, manual_override, override_reason,
                 created_by, overridden_by, validated_at, overridden_at)
             VALUES
                (:tenant_id, :company_id, :exercise_year, :status, :authorization_hash,
                 :checked_values, :pending_items, 0, NULL, :created_by, NULL, CURRENT_TIMESTAMP, NULL)
             ON DUPLICATE KEY UPDATE
                id = LAST_INSERT_ID(id),
                status = VALUES(status),
                authorization_hash = VALUES(authorization_hash),
                checked_values = VALUES(checked_values),
                pending_items = VALUES(pending_items),
                manual_override = 0,
                override_reason = NULL,
                created_by = VALUES(created_by),
                overridden_by = NULL,
                validated_at = CURRENT_TIMESTAMP,
                overridden_at = NULL'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'exercise_year' => $year,
            'status' => $result['status'],
            'authorization_hash' => $hash,
            'checked_values' => $this->jsonValue($result['checked_values'] ?? []),
            'pending_items' => $this->jsonValue($result['pending_items'] ?? []),
            'created_by' => $userId > 0 ? $userId : null,
        ]);

        return $this->fetchAuthorization((int) $pdo->lastInsertId(), $tenantId) ?? [];
    }

    private function fetchAuthorization(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM repis_authorizations
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['checked_values'] = $this->toArrayValue($row['checked_values'] ?? []);
        $row['pending_items'] = $this->toArrayValue($row['pending_items'] ?? []);

        return $row;
    }

    private function settings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT tenant_id, default_exercise_year, policy
             FROM repis_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return [
                'tenant_id' => $tenantId,
                'default_exercise_year' => (int) date('Y'),
                'policy' => [],
            ];
        }

        $row['default_exercise_year'] = (int) $row['default_exercise_year'];
        $row['policy'] = $this->toArrayValue($row['policy'] ?? []);

        return $row;
    }

    private function cctYears(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $stmt = $pdo->prepare(
            'SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id AND deleted_at IS NULL
             UNION
             SELECT DISTINCT exercise_year FROM repis_protocols WHERE tenant_id = :tenant_id2
             ORDER BY exercise_year DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'tenant_id2' => $tenantId]);
        $years = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $current = (int) date('Y');
        if (!in_array($current, $years, true)) {
            array_unshift($years, $current);
        }

        return $years;
    }

    private function companySizes(int $tenantId): array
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

    private function allowedCompanySizeIds(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT company_size_id
             FROM repis_allowed_company_sizes
             WHERE tenant_id = :tenant_id
             ORDER BY company_size_id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function tenantCompanyIds(int $tenantId): array
    {
        // REPIS só faz sentido para contribuintes ativos — inativos nunca precisam ser validados.
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id FROM companies WHERE tenant_id = :tenant_id AND status = 1 AND deleted_at IS NULL ORDER BY id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function resolveExerciseYear(int $tenantId): int
    {
        $year = (int) ($_GET['exercise_year'] ?? 0);

        if ($this->validYear($year)) {
            return $year;
        }

        return (int) $this->settings($tenantId)['default_exercise_year'];
    }

    private function jsonPayload(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    }

    private function privacySafeText(mixed $value, int $maxLength): string
    {
        $text = mb_substr(trim((string) $value), 0, $maxLength);

        return $text !== '' ? DataMasker::maskText($text) : '';
    }

    private function resolveId(array $params): int
    {
        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);
        return $id > 0 ? $id : 0;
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

    private function idsBelongToTenant(string $table, array $ids, int $tenantId): bool
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return true;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE tenant_id = ? AND status = 1 AND id IN ({$placeholders})"
        );
        $statement->execute([$tenantId, ...$ids]);

        return (int) $statement->fetchColumn() === count($ids);
    }

    private function validYear(int $year): bool
    {
        return $year >= 2000 && $year <= 2100;
    }

    private function jsonValue(array $value): ?string
    {
        if ($value === []) {
            return null;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    private function authorizationHash(int $tenantId, int $companyId, int $year, array $payload): string
    {
        return hash('sha256', json_encode([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'exercise_year' => $year,
            'payload' => $payload,
            'nonce' => bin2hex(random_bytes(8)),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
