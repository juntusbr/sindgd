<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\ComplianceService;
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

        $tenantId = $this->tenantId($user);
        $year = $this->resolveExerciseYear($tenantId);
        $statement = Database::getInstance()->getConnection()->prepare(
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
                    repis_authorizations.overridden_at
             FROM companies
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN repis_authorizations ON repis_authorizations.company_id = companies.id
                AND repis_authorizations.tenant_id = companies.tenant_id
                AND repis_authorizations.exercise_year = :exercise_year
             WHERE companies.tenant_id = :tenant_id
             ORDER BY companies.razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId, 'exercise_year' => $year]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['exercise_year'] = $year;
            $row['status'] = $row['authorization_status'] ?: 'not_validated';
            $row['pending_items'] = $this->toArrayValue($row['pending_items'] ?? []);
            $row['checked_values'] = $this->toArrayValue($row['checked_values'] ?? []);
            $row['pending_count'] = count($row['pending_items']);
        }
        unset($row);

        $this->respond(true, $rows, 'Status REPIS carregado.');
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
            'years' => range((int) date('Y') - 2, (int) date('Y') + 2),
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

    private function companySizes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, acronym, name
             FROM company_sizes
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY acronym ASC, name ASC'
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
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id FROM companies WHERE tenant_id = :tenant_id ORDER BY id ASC'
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
