<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Repositories\BoletoEmailRepository;
use App\Repositories\PublicBoletoPortalRepository;
use App\Repositories\TenantAuditRepository;
use App\Repositories\TenantBoletoTemplateRepository;
use App\Repositories\TenantCnaeRepository;
use App\Repositories\TenantMailingSettingsRepository;
use App\Repositories\TenantSettingsRepository;
use App\Repositories\TenantSmtpRepository;
use App\Security\CredentialService;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\CalendarService;
use App\Services\SmtpMailerService;
use OpenApi\Attributes as OA;
use PDO;

final class TenantModuleController extends Controller
{
    public function companies(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_EMPRESAS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'empresas')) {
            return;
        }

        $this->render('pages/companies.php', [
            'title' => 'Contribuintes',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function duplicatasArquivar(array $params): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN], true);
        if ($user === null) {
            return;
        }

        $body = (string) file_get_contents('php://input');
        $data = json_decode($body, true);

        $groupCnpj      = trim((string) ($data['group_cnpj']      ?? ''));
        $placeholderIds = array_map('intval', (array) ($data['placeholder_ids'] ?? []));

        if ($groupCnpj === '' || empty($placeholderIds)) {
            Router::json(['error' => 'group_cnpj e placeholder_ids são obrigatórios'], 422);
            return;
        }

        $pdo      = Database::getInstance()->getConnection();
        $tenantId = $this->tenantId($user);

        $placeholderIds = array_filter($placeholderIds, static fn (int $id): bool => $id > 0);
        $in  = implode(',', array_fill(0, count($placeholderIds), '?'));
        $sql = "UPDATE companies
                   SET deleted_at = NOW(), updated_at = NOW()
                 WHERE tenant_id = ?
                   AND id IN ({$in})
                   AND cnpj_duplicate_group = ?
                   AND deleted_at IS NULL";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$tenantId], array_values($placeholderIds), [$groupCnpj]));
        $affected = $stmt->rowCount();

        Router::json(['ok' => true, 'archived' => $affected]);
    }

    public function duplicatasDecisoes(): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN], true);
        if ($user === null) {
            return;
        }

        $pdo      = Database::getInstance()->getConnection();
        $tenantId = $this->tenantId($user);

        $rows = $pdo->prepare(
            'SELECT group_cnpj, decision
               FROM duplicate_merge_decisions
              WHERE tenant_id = :tid'
        );
        $rows->execute(['tid' => $tenantId]);

        $decisions = [];
        foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $decisions[$row['group_cnpj']] = $row['decision'];
        }

        Router::json(['decisions' => $decisions]);
    }

    public function duplicatasDecisao(array $params): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN], true);
        if ($user === null) {
            return;
        }

        $body = (string) file_get_contents('php://input');
        $data = json_decode($body, true);

        $groupCnpj      = trim((string) ($data['group_cnpj']      ?? ''));
        $canonicalId    = (int)         ($data['canonical_id']    ?? 0);
        $placeholderIds = (array)        ($data['placeholder_ids'] ?? []);
        $decision       = (string)       ($data['decision']        ?? '');
        $notes          = trim((string) ($data['notes']            ?? ''));

        if ($groupCnpj === '' || $canonicalId === 0) {
            Router::json(['error' => 'group_cnpj e canonical_id são obrigatórios'], 422);
            return;
        }

        $pdo      = Database::getInstance()->getConnection();
        $tenantId = $this->tenantId($user);
        $userId   = (int) ($user['id'] ?? 0);

        if ($decision === '') {
            $pdo->prepare(
                'DELETE FROM duplicate_merge_decisions
                  WHERE tenant_id = :tid AND group_cnpj = :cnpj'
            )->execute(['tid' => $tenantId, 'cnpj' => $groupCnpj]);

            Router::json(['ok' => true, 'action' => 'deleted']);
            return;
        }

        if (!in_array($decision, ['merge', 'no_merge'], true)) {
            Router::json(['error' => 'decision inválida'], 422);
            return;
        }

        $pdo->prepare(
            'INSERT INTO duplicate_merge_decisions
                (tenant_id, group_cnpj, canonical_id, placeholder_ids, decision, notes, decided_by)
             VALUES
                (:tid, :cnpj, :can, :phs, :dec, :notes, :uid)
             ON DUPLICATE KEY UPDATE
                canonical_id    = VALUES(canonical_id),
                placeholder_ids = VALUES(placeholder_ids),
                decision        = VALUES(decision),
                notes           = VALUES(notes),
                decided_by      = VALUES(decided_by),
                decided_at      = CURRENT_TIMESTAMP'
        )->execute([
            'tid'   => $tenantId,
            'cnpj'  => $groupCnpj,
            'can'   => $canonicalId,
            'phs'   => json_encode(array_values(array_map('intval', $placeholderIds))),
            'dec'   => $decision,
            'notes' => $notes !== '' ? $notes : null,
            'uid'   => $userId,
        ]);

        Router::json(['ok' => true, 'action' => 'saved']);
    }

    public function duplicatasReview(): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN]);

        if ($user === null) {
            return;
        }

        $htmlPath = BASE_PATH . '/storage/imports/duplicates_report.html';

        if (!is_file($htmlPath)) {
            http_response_code(404);
            echo '<p>Relatorio nao encontrado. Execute <code>php tasks/analyze_duplicates.php</code>.</p>';
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        readfile($htmlPath);
    }

    public function regions(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_REGIONS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'regions')) {
            return;
        }

        $this->render('pages/regions.php', [
            'title' => 'Regiões',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/regions',
        operationId: 'regionsList',
        summary: 'Lista regioes/base territorial do tenant',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Regioes carregadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao ou recurso nao contratado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regionsList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_REGIONS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'regions', true)) {
            return;
        }

        $this->respond(true, [
            ['nome' => 'Centro', 'uf' => 'SP', 'status' => 'Ativa'],
            ['nome' => 'Norte', 'uf' => 'SP', 'status' => 'Ativa'],
        ], 'Regiões carregadas.');
    }

    public function cnaes(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes')) {
            return;
        }

        $this->render('pages/cnaes.php', [
            'title' => 'CNAEs',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/cnaes',
        operationId: 'legacyCnaesList',
        summary: 'Lista CNAEs do tenant no modulo legado de CNAEs',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'CNAEs carregados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao ou recurso nao contratado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function cnaesList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $this->respond(true, (new TenantCnaeRepository())->list($this->tenantId($user)), 'CNAEs carregados.');
    }

    #[OA\Post(
        path: '/api/cnaes',
        operationId: 'legacyCnaesStore',
        summary: 'Cria CNAE no modulo legado de CNAEs',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['codigo', 'descricao'],
                properties: [
                    new OA\Property(property: 'codigo', type: 'string', example: '47.11-3-02'),
                    new OA\Property(property: 'descricao', type: 'string', example: 'Comercio varejista'),
                    new OA\Property(property: 'status', type: 'string', enum: ['Ativo', 'Inativo'], example: 'Ativo'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'CNAE cadastrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 409, description: 'CNAE duplicado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function cnaesStore(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $code    = trim((string) ($payload['codigo'] ?? ''));
        $desc    = trim((string) ($payload['descricao'] ?? ''));

        if ($code === '' || !preg_match('/^\d{2}\.\d{2}-\d-\d{2}$/', $code)) {
            $this->respond(false, [], 'Código CNAE inválido. Use o formato 00.00-0-00.', 422);
            return;
        }

        if ($desc === '') {
            $this->respond(false, [], 'Descrição é obrigatória.', 422);
            return;
        }

        $status = (string) ($payload['status'] ?? 'Ativo') === 'Ativo' ? 1 : 0;
        $tenantId = $this->tenantId($user);
        $repository = new TenantCnaeRepository();

        if ($repository->codeExists($tenantId, $code)) {
            $this->respond(false, [], 'Este CNAE já está cadastrado.', 409);
            return;
        }

        $repository->create($tenantId, $code, $desc, $status);

        $this->respond(true, [], 'CNAE cadastrado com sucesso.');
    }

    #[OA\Put(
        path: '/api/cnaes',
        operationId: 'legacyCnaesUpdate',
        summary: 'Atualiza CNAE no modulo legado de CNAEs',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'CNAE atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'CNAE nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function cnaesUpdate(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CNAES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'cnaes', true)) {
            return;
        }

        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);

        if ($id <= 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $desc    = trim((string) ($payload['descricao'] ?? ''));

        if ($desc === '') {
            $this->respond(false, [], 'Descrição é obrigatória.', 422);
            return;
        }

        $status = (string) ($payload['status'] ?? 'Ativo') === 'Ativo' ? 1 : 0;
        if (!(new TenantCnaeRepository())->update($this->tenantId($user), $id, $desc, $status)) {
            $this->respond(false, [], 'CNAE não encontrado.', 404);
            return;
        }

        $this->respond(true, [], 'CNAE atualizado com sucesso.');
    }

    public function contributionTypesList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CONTRIBUTION_TYPES, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'contribution_types', true)) {
            return;
        }

        $this->respond(true, [
            ['tipo' => 'Contribuição Sindical Patronal', 'periodicidade' => 'Anual', 'ativo' => true],
            ['tipo' => 'Contribuição Assistencial', 'periodicidade' => 'Mensal', 'ativo' => true],
        ], 'Tipos de contribuição carregados.');
    }

    public function boletos(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_BOLETOS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'boletos')) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_BOLETOS_VIEW);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $boletoEmailRepository = new BoletoEmailRepository();
        $boletoEmailDefaults = $boletoEmailRepository->settings($tenantId);
        $boletoEmailDefaults['type_templates'] = $boletoEmailRepository->typeTemplatesById($tenantId);

        $this->render('pages/boletos.php', [
            'title'               => 'Guias e Boletos',
            'user'                => $user,
            'panel'               => 'tenant',
            'theme'               => 'light',
            'boletoEmailDefaults' => $boletoEmailDefaults,
            'shiftDueDateToBusinessDay' => (new CalendarService())->shiftsDueDateToBusinessDay($tenantId),
        ]);
    }

    public function boletosList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_BOLETOS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'boletos', true)) {
            return;
        }

        $this->respond(true, [
            ['tipo' => 'Guia Patronal', 'competencia' => '2026-04', 'status' => 'Em aberto'],
            ['tipo' => 'Boleto Sindical', 'competencia' => '2026-03', 'status' => 'Pago'],
        ], 'Boletos e guias carregados.');
    }

    public function calculator(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CALCULATOR);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'calculator')) {
            return;
        }

        $this->render('pages/calculator.php', [
            'title' => 'Calculadora Sindical',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/calculator',
        operationId: 'calculatorData',
        summary: 'Parametros da calculadora sindical',
        tags: ['Tipos de Contribuição'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Parametros carregados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao ou recurso nao contratado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function calculatorData(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_CALCULATOR, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'calculator', true)) {
            return;
        }

        $this->respond(true, [
            'aliquota_padrao' => 0.02,
            'multa_padrao' => 0.1,
            'juros_mensal' => 0.01,
        ], 'Parâmetros da calculadora carregados.');
    }

    public function documents(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_DOCUMENTS);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'documents')) {
            return;
        }

        $this->render('pages/documents.php', [
            'title' => 'Documentos',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function documentsList(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_DOCUMENTS, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'documents', true)) {
            return;
        }

        $this->respond(true, [], 'Nenhum documento cadastrado no momento.');
    }

    public function audit(): void
    {
        $user = $this->requireAuditAccess();

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit')) {
            return;
        }

        $this->render('pages/audit.php', [
            'title' => 'Auditoria',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/audit',
        operationId: 'tenantAuditList',
        summary: 'Lista eventos de auditoria do tenant',
        tags: ['Auditoria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 10, maximum: 100)),
            new OA\Parameter(name: 'action', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'entity_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'user_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Eventos de auditoria retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao ou recurso nao contratado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function auditList(): void
    {
        $user = $this->requireAuditAccess(true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit', true)) {
            return;
        }

        $this->respond(true, (new TenantAuditRepository())->paginated($this->tenantId($user), $_GET), 'Eventos de auditoria carregados.');
    }

    #[OA\Get(
        path: '/api/audit/export',
        operationId: 'tenantAuditExport',
        summary: 'Exporta auditoria do tenant em CSV',
        tags: ['Auditoria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'action', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'entity_type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'user_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'q', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'CSV gerado.'),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao ou recurso nao contratado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function auditExport(): void
    {
        $user = $this->requireAuditAccess(true, true);

        if ($user === null) {
            return;
        }

        if (!$this->ensureTenantFeatureEnabled($user, 'audit', true)) {
            return;
        }

        $rows = (new TenantAuditRepository())->exportRows($this->tenantId($user), $_GET, 10000);

        $this->auditLog('AUDIT_EXPORT', 'audit_logs', null, [], [
            'filters' => $_GET,
            'limit' => 10000,
        ], $this->tenantId($user));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="auditoria_sindg.csv"');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }

        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Data/Hora', 'Usuário', 'E-mail', 'Suporte', 'Ação', 'Código técnico', 'Entidade', 'Referência técnica', 'Antes', 'Depois'], ';');

        foreach ($rows as $normalized) {
            fputcsv($out, [
                $normalized['quando'],
                $normalized['usuario'],
                $normalized['user_email_masked'],
                $normalized['suporte_usuario'] ?: ($normalized['impersonated_by'] ? 'Sim' : 'Não'),
                $normalized['action_label'],
                $normalized['evento'],
                $normalized['entity_label'],
                trim((string) ($normalized['entity_type'] ?? '') . ($normalized['entity_id'] ? ' #' . $normalized['entity_id'] : '')),
                json_encode($normalized['old_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($normalized['new_values'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], ';');
        }

        fclose($out);
    }

    private function requireAuditAccess(bool $json = false, bool $export = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        $user = $this->requirePermission(Permissions::TENANT_FEATURE_AUDIT, $json);

        if ($user === null) {
            return null;
        }

        if ($export && !$this->hasPermission(Permissions::TENANT_AUDIT_EXPORT, $user) && !$this->hasPermission(Permissions::TENANT_ADMIN, $user)) {
            $this->forbid($json);
            return null;
        }

        if (!$export && !$this->hasPermission(Permissions::TENANT_AUDIT_VIEW, $user) && !$this->hasPermission(Permissions::TENANT_FEATURE_AUDIT, $user)) {
            $this->forbid($json);
            return null;
        }

        return $user;
    }

    public function institucional(): void
    {
        $user = $this->requireTenantPanelContext();

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::USERS_VIEW, $user)
        ) {
            $this->forbid();
            return;
        }

        $this->render('pages/institucional/index.php', [
            'title' => 'Institucional',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
            'users_api_base' => '/api/users/',
            'users_scope' => 'tenant',
            'can_manage_all_tenants' => false,
            'can_create_super_admin' => false,
            'can_create_admin_sindicato' => $this->hasPermission(Permissions::USERS_CREATE_ADMIN_SINDICATO, $user),
            'can_update_users' => $this->hasPermission(Permissions::USERS_UPDATE, $user),
            'can_toggle_status' => $this->hasPermission(Permissions::USERS_STATUS_TOGGLE, $user),
            'can_reset_password' => $this->hasPermission(Permissions::USERS_RESET_PASSWORD, $user),
            'can_block_users' => $this->hasPermission(Permissions::USERS_BLOCK, $user),
            'can_manage_operator_permissions' => (
                ((string) ($user['role'] ?? '') === Roles::ADMIN_SINDICATO
                    || ((string) ($user['role'] ?? '') === Roles::SUPER_ADMIN && !empty($_SESSION['is_impersonating'])))
                && $this->hasPermission(Permissions::USERS_UPDATE, $user)
            ),
            'show_license_usage' => true,
            'can_manage_profile' => $this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user),
        ]);
    }

    #[OA\Get(
        path: '/api/settings',
        operationId: 'tenantSettingsData',
        summary: 'Perfil institucional e dados de configuracao do sindicato',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Configuracoes carregadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function settingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenant = (new TenantSettingsRepository())->profileData($this->tenantId($user));

        if (!empty($tenant['features'])) {
            $tenant['features'] = $this->toArrayValue($tenant['features']);
        }

        $portalRepository = new PublicBoletoPortalRepository();
        $portalSettings = $portalRepository->settings($this->tenantId($user));
        $slug = (string) ($tenant['subdominio'] ?? '');
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $tenant['public_boleto_portal'] = [
            'enabled' => (int) ($portalSettings['enabled'] ?? 0),
            'url' => (int) ($portalSettings['enabled'] ?? 0) === 1 && $slug !== ''
                ? ($baseUrl !== '' ? $baseUrl : '') . '/portal/' . rawurlencode($slug) . '/boletos/'
                : '',
            'contact_email_mode' => (string) ($portalSettings['contact_email_mode'] ?? 'contribution'),
            'show_address' => (int) ($portalSettings['show_address'] ?? 0),
            'show_phone' => (int) ($portalSettings['show_phone'] ?? 0),
            'show_mobile' => (int) ($portalSettings['show_mobile'] ?? 0),
            'current_exercise_year' => $portalSettings['current_exercise_year'] ?? null,
        ];

        $this->respond(true, $tenant, 'Configurações carregadas.');
    }

    public function publicPortalUsage(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->tenantId($user);
        $days = (int) ($_GET['days'] ?? 30);
        $report = (new PublicBoletoPortalRepository())->usageReport($tenantId, $days);

        $this->respond(true, $report, 'Estatísticas do portal carregadas.');
    }

    /**
     * GET /app/institucional/portal-cnpjs-nao-cadastrados-impressao
     * Relatório imprimível de CNPJs consultados no portal sem cadastro (404).
     */
    public function publicPortalNotFoundPrint(): void
    {
        $user = $this->requireTenantPanelContext();

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(false);
            return;
        }

        $tenantId = $this->tenantId($user);
        $days = (int) ($_GET['days'] ?? 30);
        @set_time_limit(300);
        $repository = new PublicBoletoPortalRepository();
        $report = $repository->notFoundDocumentsForPrint($tenantId, $days);

        $tenantRow = Database::getInstance()->getConnection()->prepare(
            'SELECT name, nome_fantasia FROM tenants WHERE id = :id LIMIT 1'
        );
        $tenantRow->execute(['id' => $tenantId]);
        $tenant = $tenantRow->fetch(PDO::FETCH_ASSOC) ?: [];

        $this->auditLog('PRINT_PUBLIC_PORTAL_NOT_FOUND_CNPJ', 'public_boleto_portal_access_logs', null, [], [
            'days' => $days,
            'distinct' => $report['summary']['distinct_documents'] ?? 0,
            'with_full_document' => $report['summary']['with_full_document'] ?? 0,
        ], $tenantId);

        $report['print_max'] = PublicBoletoPortalRepository::NOT_FOUND_PRINT_MAX_ROWS;

        $data = [
            'tenant_label' => trim((string) ($tenant['nome_fantasia'] ?? '')) !== ''
                ? (string) $tenant['nome_fantasia']
                : (string) ($tenant['name'] ?? 'Sindicato'),
            'report' => $report,
            'generated_at' => date('d/m/Y H:i'),
        ];

        header('Content-Type: text/html; charset=utf-8');
        require dirname(__DIR__, 2) . '/views/institucional/portal_not_found_print.php';
    }

    public function publicPortalSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $repository = new PublicBoletoPortalRepository();
        $contactEmailMode = trim((string) ($payload['contact_email_mode'] ?? 'contribution'));

        if (!in_array($contactEmailMode, ['none', 'institutional', 'contribution', 'both'], true)) {
            $this->respond(false, [], 'Opção de exibição de e-mails inválida.', 422);
            return;
        }

        $currentExerciseYearProvided = array_key_exists('current_exercise_year', $payload);
        $currentExerciseYear = null;
        if ($currentExerciseYearProvided) {
            $parsedExerciseYear = PublicBoletoPortalRepository::parseCurrentExerciseYear($payload['current_exercise_year']);
            if (!$parsedExerciseYear['valid']) {
                $this->respond(false, [], $parsedExerciseYear['message'], 422);
                return;
            }
            $currentExerciseYear = $parsedExerciseYear['year'];
        }

        try {
            $before = $repository->settings($tenantId);
            if (!$currentExerciseYearProvided) {
                $existingYear = $before['current_exercise_year'] ?? null;
                $currentExerciseYear = is_int($existingYear) ? $existingYear : null;
            }

            $repository->saveContactVisibility(
                $tenantId,
                $contactEmailMode,
                (bool) ($payload['show_address'] ?? false),
                (bool) ($payload['show_phone'] ?? false),
                (bool) ($payload['show_mobile'] ?? false),
                $currentExerciseYear
            );

            $after = $repository->settings($tenantId);
            $this->auditLog('UPDATE_PUBLIC_BOLETO_PORTAL_CONTACT', 'tenant_public_boleto_portal_settings', $tenantId, $before, $after, $tenantId);
            $this->respond(true, [
                'contact_email_mode' => (string) ($after['contact_email_mode'] ?? 'contribution'),
                'show_address' => (int) ($after['show_address'] ?? 0),
                'show_phone' => (int) ($after['show_phone'] ?? 0),
                'show_mobile' => (int) ($after['show_mobile'] ?? 0),
                'current_exercise_year' => $after['current_exercise_year'] ?? null,
            ], 'Preferências do portal público salvas.');
        } catch (\Throwable $exception) {
            $this->logError('Erro ao salvar preferências do portal público', $exception);
            $message = str_contains($exception->getMessage(), '137_public_boleto_portal_current_exercise_year')
                ? 'Aplique a migration do exercício vigente antes de salvar este campo.'
                : 'Não foi possível salvar as preferências do portal público.';
            $this->respond(false, [], $message, 500);
        }
    }

    #[OA\Post(
        path: '/api/settings/profile',
        operationId: 'tenantProfileSave',
        summary: 'Salva o perfil institucional do sindicato',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Perfil salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function profileSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];

        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            $this->respond(false, [], 'O nome do sindicato é obrigatório.', 422);
            return;
        }

        $email = trim((string) ($payload['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail inválido.', 422);
            return;
        }

        $contributionEmail = trim((string) ($payload['contribution_email'] ?? ''));
        if ($contributionEmail !== '' && !filter_var($contributionEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail de contribuições inválido.', 422);
            return;
        }

        $state = strtoupper(trim((string) ($payload['state'] ?? '')));
        if ($state !== '' && strlen($state) !== 2) {
            $this->respond(false, [], 'UF deve ter 2 caracteres.', 422);
            return;
        }

        $grcsuCategory = trim((string) ($payload['grcsu_category'] ?? ''));
        if ($grcsuCategory !== '' && !in_array($grcsuCategory, ['patronal', 'empregados', 'prof_liberal', 'autonomos'], true)) {
            $this->respond(false, [], 'Categoria GRCSU inválida.', 422);
            return;
        }

        $logo = $this->safeLogoPath($payload['logo'] ?? '');
        $logoReport = $this->safeLogoPath($payload['logo_report'] ?? '');
        $logoBoleto = $this->safeLogoPath($payload['logo_boleto'] ?? '');
        $tenantId = $this->tenantId($user);
        $repository = new TenantSettingsRepository();
        $before = $repository->profileSnapshot($tenantId);
        $repository->updateProfile($tenantId, [
            'name'                    => $name,
            'nome_fantasia'           => $this->nullIfEmpty($payload['nome_fantasia'] ?? ''),
            'codigo_sindical'         => $this->nullIfEmpty($payload['codigo_sindical'] ?? ''),
            'grcsu_category'          => $grcsuCategory !== '' ? $grcsuCategory : null,
            'logo'                    => $logo,
            'logo_report'             => $logoReport,
            'logo_boleto'             => $logoBoleto,
            'address'                 => $this->nullIfEmpty($payload['address'] ?? ''),
            'address_number'          => $this->nullIfEmpty($payload['address_number'] ?? ''),
            'address_complement'      => $this->nullIfEmpty($payload['address_complement'] ?? ''),
            'district'                => $this->nullIfEmpty($payload['district'] ?? ''),
            'city'                    => $this->nullIfEmpty($payload['city'] ?? ''),
            'state'                   => $state !== '' ? $state : null,
            'zip_code'                => $this->nullIfEmpty($payload['zip_code'] ?? ''),
            'inscricao_estadual'      => $this->nullIfEmpty($payload['inscricao_estadual'] ?? ''),
            'phone'                   => $this->nullIfEmpty($payload['phone'] ?? ''),
            'fax'                     => $this->nullIfEmpty($payload['fax'] ?? ''),
            'site'                    => $this->nullIfEmpty($payload['site'] ?? ''),
            'email'                   => $email !== '' ? $email : null,
            'contribution_email'      => $contributionEmail !== '' ? $contributionEmail : null,
        ]);

        $after = $repository->profileSnapshot($tenantId);
        $this->auditLog('UPDATE', 'tenant_profile', $tenantId, $before, $after, $tenantId);
        Logger::write('Tenant profile updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
        ]);

        $this->respond(true, [], 'Perfil atualizado com sucesso.');
    }

    #[OA\Post(
        path: '/api/settings/profile-logo',
        operationId: 'tenantProfileLogoUpload',
        summary: 'Envia logo institucional, de relatorio ou de boleto do sindicato',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['slot', 'logo'],
                    properties: [
                        new OA\Property(property: 'slot', type: 'string', enum: ['logo', 'logo_report', 'logo_boleto']),
                        new OA\Property(property: 'logo', type: 'string', format: 'binary'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Logo enviada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Arquivo invalido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function profileLogoUpload(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $slot = (string) ($_POST['slot'] ?? '');
        if (!in_array($slot, ['logo', 'logo_report', 'logo_boleto'], true)) {
            $this->respond(false, [], 'Tipo de logo inválido.', 422);
            return;
        }

        if (empty($_FILES['logo']) || !is_array($_FILES['logo'])) {
            $this->respond(false, [], 'Arquivo de logo não recebido.', 422);
            return;
        }

        $upload = $_FILES['logo'];
        if ((int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            $this->respond(false, [], 'Não foi possível receber o arquivo de logo.', 422);
            return;
        }

        $size = (int) ($upload['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            $this->respond(false, [], 'Logo deve ter no máximo 2 MB.', 422);
            return;
        }

        $tmpPath = (string) $upload['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];

        if (!isset($extensions[$mime])) {
            $this->respond(false, [], 'Use uma imagem PNG, JPG ou WebP.', 422);
            return;
        }

        if (@getimagesize($tmpPath) === false) {
            $this->respond(false, [], 'Arquivo de imagem inválido.', 422);
            return;
        }

        $tenantId = $this->tenantId($user);
        $directory = dirname(__DIR__, 2) . '/public/uploads/tenant-logos/' . $tenantId;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            Logger::write('Tenant logo upload directory failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'slot' => $slot,
                'directory' => $directory,
                'parent_writable' => is_writable(dirname($directory)),
            ]);
            $this->respond(false, [], 'Não foi possível preparar o diretório de logos.', 500);
            return;
        }

        $filename = sprintf('%s_%s.%s', $slot, date('YmdHis'), $extensions[$mime]);
        $absolutePath = $directory . '/' . $filename;
        if (!move_uploaded_file($tmpPath, $absolutePath)) {
            Logger::write('Tenant logo upload move failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'slot' => $slot,
                'directory' => $directory,
                'directory_writable' => is_writable($directory),
                'tmp_path' => $tmpPath,
                'tmp_readable' => is_readable($tmpPath),
                'target' => $absolutePath,
            ]);
            $this->respond(false, [], 'Não foi possível salvar a logo.', 500);
            return;
        }

        $relativePath = '/uploads/tenant-logos/' . $tenantId . '/' . $filename;
        $repository = new TenantSettingsRepository();
        $before = $repository->profileSnapshot($tenantId);
        $repository->updateLogoPath($tenantId, $slot, $relativePath);
        $after = $repository->profileSnapshot($tenantId);

        $this->auditLog('UPLOAD_LOGO', 'tenant_profile', $tenantId, $before, $after, $tenantId);
        Logger::write('Tenant logo uploaded', 'INFO', [
            'tenant_id' => $tenantId,
            'slot' => $slot,
            'path' => $relativePath,
        ]);

        $this->respond(true, ['path' => $relativePath, 'slot' => $slot], 'Logo enviada com sucesso.');
    }

    #[OA\Get(
        path: '/api/settings/boleto-template',
        operationId: 'tenantBoletoTemplateData',
        summary: 'Carrega configuracoes e textos do template de boleto do tenant',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Template carregado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoTemplateData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $this->respond(true, (new TenantBoletoTemplateRepository())->data($this->tenantId($user)), 'Configuração de boleto carregada.');
    }

    #[OA\Post(
        path: '/api/settings/boleto-template',
        operationId: 'tenantBoletoTemplateSave',
        summary: 'Salva configuracoes e textos do template de boleto do tenant',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Template salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoTemplateSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);
        $settings = is_array($payload['settings'] ?? null) ? $payload['settings'] : [];
        $texts = is_array($payload['contribution_texts'] ?? null) ? $payload['contribution_texts'] : [];
        $primaryColor = trim((string) ($settings['primary_color'] ?? '#F97316'));

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor)) {
            $this->respond(false, [], 'Cor principal inválida.', 422);
            return;
        }

        $repository = new TenantBoletoTemplateRepository();
        $before = $repository->snapshot($tenantId);
        $normalizedTexts = [];

        foreach ($texts as $row) {
            if (!is_array($row)) {
                continue;
            }

            $typeId = (int) ($row['contribution_type_id'] ?? 0);
            if ($typeId <= 0) {
                continue;
            }

            $normalizedTexts[] = [
                'contribution_type_id' => $typeId,
                'intro_text' => $this->limitedText($row['intro_text'] ?? '', 20000),
                'late_payment_text' => $this->limitedText($row['late_payment_text'] ?? '', 8000),
                'after_table_text' => $this->limitedText($row['after_table_text'] ?? '', 20000),
                'bank_instruction_table_text' => $this->cleanBankInstructionTableText(
                    $row['bank_instruction_table_text'] ?? 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO',
                    160
                ),
                'show_rates_table' => !empty($row['show_rates_table']) ? 1 : 0,
            ];
        }

        try {
            $repository->save($tenantId, [
                'template_key' => $repository->activeTemplateKey((string) ($settings['template_key'] ?? 'legacy_a4')),
                'primary_color' => $primaryColor,
                'header_note' => $this->limitedText($settings['header_note'] ?? '', 12000),
                'footer_text' => $this->limitedText($settings['footer_text'] ?? '', 12000),
                'show_logo' => !empty($settings['show_logo']) ? 1 : 0,
                'show_union_code' => !empty($settings['show_union_code']) ? 1 : 0,
                'show_contribution_email' => !empty($settings['show_contribution_email']) ? 1 : 0,
            ], $normalizedTexts);
        } catch (\Throwable $exception) {
            Logger::write('Boleto template save failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível salvar os textos do boleto.', 500);
            return;
        }

        $after = $repository->snapshot($tenantId);
        $this->auditLog('UPDATE', 'tenant_boleto_settings', $tenantId, $before, $after, $tenantId);
        Logger::write('Boleto template settings updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
        ]);

        $this->respond(true, [], 'Textos do boleto salvos com sucesso.');
    }

    #[OA\Get(
        path: '/api/settings/smtp',
        operationId: 'tenantSmtpSettingsData',
        summary: 'Carrega configuracao SMTP do tenant sem expor senha',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'SMTP carregado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function smtpSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $this->respond(true, (new TenantSmtpRepository())->formData($this->tenantId($user)), 'Configuração SMTP carregada.');
    }

    #[OA\Post(
        path: '/api/settings/smtp',
        operationId: 'tenantSmtpSettingsSave',
        summary: 'Salva configuracao SMTP do tenant',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'SMTP salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function smtpSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);
        $enabled = !empty($payload['enabled']) ? 1 : 0;
        $allowMailing = !empty($payload['allow_mailing']) ? 1 : 0;
        $authRequired = !array_key_exists('auth_required', $payload) || !empty($payload['auth_required']) ? 1 : 0;
        $fromName = $this->limitedPlainText($payload['from_name'] ?? '', 150);
        $fromEmail = strtolower(trim((string) ($payload['from_email'] ?? '')));
        $replyToEmail = strtolower(trim((string) ($payload['reply_to_email'] ?? '')));
        $smtpHost = trim((string) ($payload['smtp_host'] ?? ''));
        $smtpPort = (int) ($payload['smtp_port'] ?? 0);
        $smtpUsername = $this->limitedPlainText($payload['smtp_username'] ?? '', 180);
        $smtpPassword = (string) ($payload['smtp_password'] ?? '');
        $clearPassword = !empty($payload['clear_password']);
        $encryption = (string) ($payload['encryption'] ?? 'tls');
        $mailingProcessLimit = $this->intClamp($payload['mailing_process_limit'] ?? 20, 1, 500);
        $boletoEmailBatchLimit = $this->intClamp($payload['boleto_email_batch_limit'] ?? 300, 1, 2000);

        if (!in_array($encryption, ['none', 'ssl', 'tls'], true)) {
            $this->respond(false, [], 'Tipo de criptografia inválido.', 422);
            return;
        }

        if ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail remetente inválido.', 422);
            return;
        }

        if ($replyToEmail !== '' && !filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'E-mail de resposta inválido.', 422);
            return;
        }

        if ($smtpHost !== '' && !preg_match('/^[A-Za-z0-9._:-]+$/', $smtpHost)) {
            $this->respond(false, [], 'Servidor SMTP inválido.', 422);
            return;
        }

        if ($smtpPort !== 0 && ($smtpPort < 1 || $smtpPort > 65535)) {
            $this->respond(false, [], 'Porta SMTP inválida.', 422);
            return;
        }

        if ($enabled === 1) {
            if ($fromEmail === '') {
                $this->respond(false, [], 'Informe o e-mail remetente para ativar SMTP.', 422);
                return;
            }

            if ($smtpHost === '') {
                $this->respond(false, [], 'Informe o servidor SMTP para ativar o envio.', 422);
                return;
            }

            if ($smtpPort === 0) {
                $this->respond(false, [], 'Informe a porta SMTP para ativar o envio.', 422);
                return;
            }

            if ($authRequired === 1 && $smtpUsername === null) {
                $this->respond(false, [], 'Informe o usuário SMTP ou desative autenticação.', 422);
                return;
            }
        }

        $repository = new TenantSmtpRepository();
        $before = $repository->settings($tenantId);
        $currentPasswordEnc = (string) ($before['smtp_password_enc'] ?? '');
        $passwordEnc = $clearPassword || $authRequired === 0 ? null : ($currentPasswordEnc !== '' ? $currentPasswordEnc : null);

        if ($smtpPassword !== '') {
            if (strlen($smtpPassword) > 255) {
                $this->respond(false, [], 'Senha SMTP muito longa.', 422);
                return;
            }

            try {
                $passwordEnc = (new CredentialService())->encrypt($smtpPassword);
            } catch (\Throwable $exception) {
                Logger::write('Tenant SMTP password encryption failed', 'ERROR', [
                    'tenant_id' => $tenantId,
                    'error' => $exception->getMessage(),
                ]);
                $this->respond(false, [], 'Não foi possível proteger a senha SMTP.', 500);
                return;
            }
        }

        if ($enabled === 1 && $authRequired === 1 && $passwordEnc === null) {
            $this->respond(false, [], 'Informe a senha SMTP para ativar envio autenticado.', 422);
            return;
        }

        $repository->save($tenantId, [
            'enabled' => $enabled,
            'allow_mailing' => $allowMailing,
            'from_name' => $fromName,
            'from_email' => $fromEmail !== '' ? $fromEmail : null,
            'reply_to_email' => $replyToEmail !== '' ? $replyToEmail : null,
            'smtp_host' => $smtpHost !== '' ? $smtpHost : null,
            'smtp_port' => $smtpPort > 0 ? $smtpPort : null,
            'smtp_username' => $smtpUsername,
            'smtp_password_enc' => $passwordEnc,
            'encryption' => $encryption,
            'auth_required' => $authRequired,
            'mailing_process_limit' => $mailingProcessLimit,
            'boleto_email_batch_limit' => $boletoEmailBatchLimit,
            'updated_by' => (int) ($user['id'] ?? 0),
        ]);

        $after = $repository->settings($tenantId);
        $this->auditLog('UPDATE', 'tenant_smtp_settings', $tenantId, $repository->safeAuditSnapshot($before), $repository->safeAuditSnapshot($after), $tenantId);
        Logger::write('Tenant SMTP settings updated', 'INFO', [
            'tenant_id' => $tenantId,
            'user_id' => (int) ($user['id'] ?? 0),
            'enabled' => $enabled,
            'allow_mailing' => $allowMailing,
            'mailing_process_limit' => $mailingProcessLimit,
            'boleto_email_batch_limit' => $boletoEmailBatchLimit,
        ]);

        $this->respond(true, [
            'password_configured' => trim((string) ($after['smtp_password_enc'] ?? '')) !== '',
        ], 'Configuração SMTP salva com sucesso.');
    }

    #[OA\Get(
        path: '/api/settings/boleto-email',
        operationId: 'tenantBoletoEmailSettingsData',
        summary: 'Carrega configuracao de envio de boletos por e-mail',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Configuracao carregada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoEmailSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $repository = new BoletoEmailRepository();
        $tenantId = $this->tenantId($user);
        $this->respond(true, [
            'settings' => $repository->settings($tenantId),
            'variables' => $repository->variables(),
            'type_templates' => $repository->typeTemplateCatalog($tenantId),
        ], '');
    }

    #[OA\Post(
        path: '/api/settings/boleto-email',
        operationId: 'tenantBoletoEmailSettingsSave',
        summary: 'Salva configuracao de envio de boletos por e-mail',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Configuracao salva.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoEmailSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload  = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId = $this->tenantId($user);
        $repository = new BoletoEmailRepository();
        $contributionTypeId = (int) ($payload['contribution_type_id'] ?? 0);

        if (!empty($payload['delete_template'])) {
            if ($contributionTypeId <= 0 || !$repository->tenantOwnsContributionType($tenantId, $contributionTypeId)) {
                $this->respond(false, [], 'Tipo de contribuição não encontrado.', 422);
                return;
            }

            $repository->deleteTypeTemplate($tenantId, $contributionTypeId);
            $this->auditLog('DELETE', 'tenant_boleto_email_type_templates', $contributionTypeId, [], [
                'contribution_type_id' => $contributionTypeId,
            ], $tenantId);
            $this->respond(true, [], 'Este tipo voltou a usar o template padrão.');
            return;
        }

        $defaultSubject  = $this->limitedPlainText($payload['default_subject'] ?? 'Boleto de Contribuição — Vcto {vencimento}', 255);
        $introText       = $this->limitedText($payload['intro_text'] ?? '', 4000);
        $buttonLabel     = $this->limitedPlainText($payload['button_label'] ?? 'Visualizar / Imprimir Boleto', 100);
        $signatureText   = $this->limitedText($payload['signature_text'] ?? '', 4000);
        $emailRecipient  = in_array($payload['email_recipient'] ?? '', ['company', 'accountant'], true)
            ? $payload['email_recipient']
            : 'company';
        $companyEmailPolicy = in_array($payload['company_email_policy'] ?? '', ['email_1', 'email_2', 'email_3', 'all'], true)
            ? $payload['company_email_policy']
            : 'email_1';
        $accountantEmailPolicy = in_array($payload['accountant_email_policy'] ?? '', ['primary', 'general', 'all'], true)
            ? $payload['accountant_email_policy']
            : 'primary';
        $includeCompanyCopy = !empty($payload['include_company_copy']) ? 1 : 0;
        $sendGroupedPdf = !empty($payload['send_grouped_pdf']) ? 1 : 0;

        if ($defaultSubject === null || trim($defaultSubject) === '') {
            $this->respond(false, [], $contributionTypeId > 0 ? 'Assunto deste tipo é obrigatório.' : 'Assunto padrão é obrigatório.', 422);
            return;
        }

        if ($buttonLabel === null || trim($buttonLabel) === '') {
            $this->respond(false, [], 'Label do botão é obrigatório.', 422);
            return;
        }

        if ($contributionTypeId > 0) {
            if (!$repository->tenantOwnsContributionType($tenantId, $contributionTypeId)) {
                $this->respond(false, [], 'Tipo de contribuição não encontrado.', 422);
                return;
            }

            $repository->saveTypeTemplate($tenantId, $contributionTypeId, [
                'default_subject' => trim($defaultSubject),
                'intro_text' => $introText !== '' ? $introText : null,
                'button_label' => trim($buttonLabel),
                'signature_text' => $signatureText !== '' ? $signatureText : null,
                'updated_by' => (int) ($user['id'] ?? 0),
            ]);
            $this->auditLog('UPDATE', 'tenant_boleto_email_type_templates', $contributionTypeId, [], [
                'contribution_type_id' => $contributionTypeId,
                'default_subject' => trim($defaultSubject),
                'button_label' => trim($buttonLabel),
            ], $tenantId);
            $this->respond(true, [], 'Texto deste tipo de contribuição salvo com sucesso.');
            return;
        }

        $repository->saveSettings($tenantId, [
            'default_subject' => trim($defaultSubject),
            'intro_text'      => $introText !== '' ? $introText : null,
            'button_label'    => trim($buttonLabel),
            'signature_text'  => $signatureText !== '' ? $signatureText : null,
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
            'send_grouped_pdf' => $sendGroupedPdf,
            'updated_by'      => (int) ($user['id'] ?? 0),
        ]);

        $this->auditLog('UPDATE', 'tenant_boleto_email_settings', null, [], [
            'default_subject' => trim($defaultSubject),
            'button_label'    => trim($buttonLabel),
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
            'send_grouped_pdf' => $sendGroupedPdf,
        ], $tenantId);

        $this->respond(true, [], 'Template de e-mail de boleto salvo com sucesso.');
    }

    #[OA\Get(
        path: '/api/settings/mailing',
        operationId: 'tenantMailingSettingsData',
        summary: 'Carrega preferencias de destinatario da Mala Direta',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Preferencias carregadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function mailingSettingsData(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::TENANT_SETTINGS_VIEW, $user)
            && !$this->hasPermission(Permissions::TENANT_SETTINGS_MANAGE, $user)
        ) {
            $this->forbid(true);
            return;
        }

        $this->respond(true, ['settings' => (new TenantMailingSettingsRepository())->settings($this->tenantId($user))], '');
    }

    #[OA\Post(
        path: '/api/settings/mailing',
        operationId: 'tenantMailingSettingsSave',
        summary: 'Salva preferencias de destinatario da Mala Direta',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Preferencias salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function mailingSettingsSave(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $payload        = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        $tenantId       = $this->tenantId($user);
        $emailRecipient = in_array($payload['email_recipient'] ?? '', ['company', 'accountant'], true)
            ? $payload['email_recipient']
            : 'company';
        $companyEmailPolicy = in_array($payload['company_email_policy'] ?? '', ['email_1', 'email_2', 'email_3', 'all'], true)
            ? $payload['company_email_policy']
            : 'email_1';
        $accountantEmailPolicy = in_array($payload['accountant_email_policy'] ?? '', ['primary', 'general', 'all'], true)
            ? $payload['accountant_email_policy']
            : 'primary';
        $includeCompanyCopy = !empty($payload['include_company_copy']) ? 1 : 0;

        (new TenantMailingSettingsRepository())->save($tenantId, [
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
            'updated_by'     => (int) ($user['id'] ?? 0),
        ]);

        $this->auditLog('UPDATE', 'tenant_mailing_settings', null, [], [
            'email_recipient' => $emailRecipient,
            'company_email_policy' => $companyEmailPolicy,
            'accountant_email_policy' => $accountantEmailPolicy,
            'include_company_copy' => $includeCompanyCopy,
        ], $tenantId);

        $this->respond(true, [], 'Preferência de destinatário da Mala Direta salva com sucesso.');
    }

    #[OA\Post(
        path: '/api/settings/smtp/test',
        operationId: 'tenantSmtpSettingsTest',
        summary: 'Testa conexao SMTP do tenant',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Teste SMTP bem-sucedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Falha amigavel de conexao SMTP.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function smtpSettingsTest(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_SETTINGS_MANAGE, true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $repository = new TenantSmtpRepository();
        $settings = $repository->settings($tenantId);
        if ($settings === []) {
            $this->respond(false, [], 'Configure e salve o SMTP antes de testar.', 422);
            return;
        }

        try {
            $message = (new SmtpMailerService(array_merge($settings, ['enabled' => 1])))->testConnection();
            $repository->updateTestStatus($tenantId, (int) ($user['id'] ?? 0), 'success', $message);
            $this->auditLog('SMTP_TEST', 'tenant_smtp_settings', $tenantId, [], ['status' => 'success'], $tenantId);
            $notEnabledWarning = (int) ($settings['enabled'] ?? 0) !== 1
                ? ' (atenção: SMTP não está liberado — marque "Liberar esta conta para enviar e-mail" e salve para usar envio)'
                : '';
            $this->respond(true, ['last_test_status' => 'success', 'last_test_message' => $message], $message . $notEnabledWarning);
        } catch (\Throwable $exception) {
            $technicalMessage = mb_substr($exception->getMessage(), 0, 240);
            $message = mb_substr(SmtpMailerService::friendlyError($exception), 0, 240);
            $repository->updateTestStatus($tenantId, (int) ($user['id'] ?? 0), 'error', $message);
            Logger::write('Tenant SMTP test failed', 'WARN', [
                'tenant_id' => $tenantId,
                'error' => $technicalMessage,
                'friendly_error' => $message,
            ]);
            $this->respond(false, ['last_test_status' => 'error', 'last_test_message' => $message], 'Falha no teste SMTP: ' . $message, 422);
        }
    }

    #[OA\Get(
        path: '/api/settings/operator-permissions',
        operationId: 'tenantOperatorPermissions',
        summary: 'Permissões atribuíveis a um operador do sindicato',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'user_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Permissões carregadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Operador não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function operatorPermissionsData(): void
    {
        $actor = $this->operatorPermissionManager(true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->tenantId($actor);
        $operator = $this->findTenantOperatorUser($tenantId, (int) ($_GET['user_id'] ?? 0));

        if ($operator === null) {
            $this->respond(false, [], 'Operador não encontrado neste sindicato.', 404);
            return;
        }

        $available = $this->tenantOperatorAssignablePermissions($actor);
        $selected = $this->resolvedPermissionMap((string) $operator['role'], (int) $operator['id']);
        $selected = array_intersect_key($selected, $available);

        $this->respond(true, [
            'user' => [
                'id' => (int) $operator['id'],
                'name' => (string) $operator['name'],
                'email' => (string) $operator['email'],
                'role' => (string) $operator['role'],
            ],
            'available_permissions' => array_map(
                static fn (string $slug, array $permission): array => [
                    'slug' => $slug,
                    'name' => (string) $permission['name'],
                    'scope' => (string) $permission['scope'],
                ],
                array_keys($available),
                array_values($available)
            ),
            'selected_permissions' => array_values(array_keys($selected)),
        ], 'Permissões do operador carregadas.');
    }

    #[OA\Post(
        path: '/api/settings/operator-permissions',
        operationId: 'tenantOperatorPermissionsSave',
        summary: 'Salva permissões finas de um operador do sindicato',
        tags: ['Configurações do Tenant'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'user_id', type: 'integer'),
                    new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Permissões salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Permissões inválidas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function operatorPermissionsSave(): void
    {
        $actor = $this->operatorPermissionManager(true);

        if ($actor === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $tenantId = $this->tenantId($actor);
        $operator = $this->findTenantOperatorUser($tenantId, (int) ($payload['user_id'] ?? 0));

        if ($operator === null) {
            $this->respond(false, [], 'Operador não encontrado neste sindicato.', 404);
            return;
        }

        $selected = $payload['permissions'] ?? [];

        if (!is_array($selected)) {
            $selected = [];
        }

        $selected = array_values(array_unique(array_map('strval', $selected)));
        $available = $this->tenantOperatorAssignablePermissions($actor);
        $invalid = array_values(array_diff($selected, array_keys($available)));

        if ($invalid !== []) {
            $this->auditLog('SECURITY_DENIED', 'user_permission_overrides', (int) $operator['id'], [], [
                'reason' => 'tenant_operator_invalid_permissions',
                'permissions' => $invalid,
                'target_user_id' => (int) $operator['id'],
            ], $tenantId);
            $this->respond(false, [], 'Permissões inválidas ou não disponíveis para este sindicato.', 422);
            return;
        }

        if ($available === []) {
            $this->respond(true, ['selected_permissions' => []], 'Nenhuma permissão disponível para alteração neste contexto.');
            return;
        }

        $connection = Database::getInstance()->getConnection();
        $roleDefaults = $this->rolePermissionMap((string) $operator['role']);
        $before = $this->resolvedPermissionMap((string) $operator['role'], (int) $operator['id']);

        try {
            $permissionQuery = $connection->prepare(
                'SELECT id, slug
                 FROM permissions
                 WHERE slug IN (' . $this->sqlInPlaceholders(count($available)) . ')'
            );
            $permissionQuery->execute(array_keys($available));
            $permissionIds = [];

            foreach ($permissionQuery->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $permissionIds[(string) $row['slug']] = (int) $row['id'];
            }

            $connection->beginTransaction();

            $delete = $connection->prepare(
                'DELETE user_permission_overrides
                 FROM user_permission_overrides
                 INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
                 WHERE user_permission_overrides.user_id = ?
                   AND permissions.slug IN (' . $this->sqlInPlaceholders(count($available)) . ')'
            );
            $delete->execute(array_merge([(int) $operator['id']], array_keys($available)));

            $insert = $connection->prepare(
                'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
                 VALUES (:user_id, :permission_id, :is_allowed)'
            );
            $selectedMap = array_fill_keys($selected, true);

            foreach ($available as $slug => $_permission) {
                if (!isset($permissionIds[$slug])) {
                    continue;
                }

                $isSelected = isset($selectedMap[$slug]);
                $isDefault = isset($roleDefaults[$slug]);

                if ($isSelected === $isDefault) {
                    continue;
                }

                $insert->execute([
                    'user_id' => (int) $operator['id'],
                    'permission_id' => (int) $permissionIds[$slug],
                    'is_allowed' => $isSelected ? 1 : 0,
                ]);
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }

            Logger::write('Tenant operator permissions update failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'operator_id' => (int) $operator['id'],
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível salvar permissões do operador.', 500);
            return;
        }

        $after = $this->resolvedPermissionMap((string) $operator['role'], (int) $operator['id']);
        $this->auditLog('UPDATE', 'user_permission_overrides', (int) $operator['id'], [
            'operator' => [
                'id' => (int) $operator['id'],
                'name' => (string) $operator['name'],
                'email' => (string) $operator['email'],
            ],
            'permissions' => array_values(array_keys(array_intersect_key($before, $available))),
        ], [
            'operator' => [
                'id' => (int) $operator['id'],
                'name' => (string) $operator['name'],
                'email' => (string) $operator['email'],
            ],
            'permissions' => $selected,
        ], $tenantId);

        $this->respond(true, [
            'selected_permissions' => array_values(array_keys(array_intersect_key($after, $available))),
        ], 'Permissões do operador salvas.');
    }

    private function safeLogoPath(mixed $value): ?string
    {
        $path = trim((string) $value);
        if ($path === '') {
            return null;
        }

        if (str_contains($path, '..')) {
            return null;
        }

        if (preg_match('#^/(uploads|assets)/[A-Za-z0-9_./-]+$#', $path) === 1) {
            return $path;
        }

        return null;
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $str = trim((string) $value);
        return $str !== '' ? $str : null;
    }

    private function limitedText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $limit);
    }

    private function cleanBankInstructionTableText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $lines = preg_split('/\R/u', $text) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), static function (string $line): bool {
            return $line !== '' && preg_match('/^Escrit[oó]rio\s*:/iu', $line) !== 1;
        }));
        $text = trim(implode(' ', $lines));

        return $text !== '' ? mb_substr($text, 0, $limit) : null;
    }

    private function limitedPlainText(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        return $text !== '' ? mb_substr($text, 0, $limit) : null;
    }

    private function intClamp(mixed $value, int $min, int $max): int
    {
        $number = (int) $value;

        return max($min, min($max, $number));
    }

    private function operatorPermissionManager(bool $json = false): ?array
    {
        $user = $this->requireTenantPanelContext($json);

        if ($user === null) {
            return null;
        }

        $role = (string) ($user['role'] ?? '');
        $isAdminSindicato = $role === Roles::ADMIN_SINDICATO;
        $isSupportImpersonating = $role === Roles::SUPER_ADMIN && !empty($_SESSION['is_impersonating']);

        if (!$isAdminSindicato && !$isSupportImpersonating) {
            $this->forbid($json, 'Apenas administradores do sindicato podem configurar permissões de operadores.');
            return null;
        }

        if (!$this->hasPermission(Permissions::USERS_UPDATE, $user)) {
            $this->forbid($json, 'Sem permissão para editar usuários do sindicato.');
            return null;
        }

        return $user;
    }

    private function findTenantOperatorUser(int $tenantId, int $userId): ?array
    {
        if ($tenantId <= 0 || $userId <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, name, email, role, status
             FROM users
             WHERE id = :id
               AND tenant_id = :tenant_id
               AND role = :role
             LIMIT 1'
        );
        $statement->execute([
            'id' => $userId,
            'tenant_id' => $tenantId,
            'role' => Roles::OPERADOR_SINDICATO,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function tenantOperatorAssignablePermissions(array $actor): array
    {
        $actorPermissions = $actor['permissions'] ?? [];

        if (is_string($actorPermissions)) {
            $actorPermissions = json_decode($actorPermissions, true) ?: [];
        }

        $actorPermissionMap = array_fill_keys(array_map('strval', is_array($actorPermissions) ? $actorPermissions : []), true);
        $isSupportImpersonating = (string) ($actor['role'] ?? '') === Roles::SUPER_ADMIN && !empty($_SESSION['is_impersonating']);

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT slug, name, scope
             FROM permissions
             WHERE is_assignable = 1
               AND scope = :scope
               AND slug LIKE :tenant_prefix
               AND slug <> :tenant_admin
             ORDER BY name ASC'
        );
        $statement->execute([
            'scope' => 'tenant',
            'tenant_prefix' => 'tenant.%',
            'tenant_admin' => Permissions::TENANT_ADMIN,
        ]);

        $catalog = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $slug = (string) ($row['slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            if (!$isSupportImpersonating && !isset($actorPermissionMap[$slug])) {
                continue;
            }

            $catalog[$slug] = [
                'name' => (string) ($row['name'] ?? $slug),
                'scope' => (string) ($row['scope'] ?? 'tenant'),
            ];
        }

        return $catalog;
    }

    private function rolePermissionMap(string $role): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT permissions.slug
             FROM role_permissions
             INNER JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role = :role'
        );
        $statement->execute(['role' => $role]);
        $rows = $statement->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $map = [];

        foreach ($rows as $slug) {
            $map[(string) $slug] = true;
        }

        return $map;
    }

    private function resolvedPermissionMap(string $role, int $userId): array
    {
        $resolved = $this->rolePermissionMap($role);

        if ($userId <= 0) {
            return $resolved;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT permissions.slug, user_permission_overrides.is_allowed
             FROM user_permission_overrides
             INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
             WHERE user_permission_overrides.user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $slug = (string) ($row['slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            if ((int) ($row['is_allowed'] ?? 0) === 1) {
                $resolved[$slug] = true;
                continue;
            }

            unset($resolved[$slug]);
        }

        return $resolved;
    }

    private function sqlInPlaceholders(int $count): string
    {
        return implode(',', array_fill(0, max(1, $count), '?'));
    }

    private function ensureTenantFeatureEnabled(array $user, string $feature, bool $json = false): bool
    {
        $features = $this->toArrayValue($user['features'] ?? []);

        if (in_array($feature, $features, true)) {
            return true;
        }

        $this->forbid($json, 'Módulo indisponível para este tenant.');
        return false;
    }
}
