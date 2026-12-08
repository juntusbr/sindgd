<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Core\Session;
use App\Models\User;
use App\Repositories\ShzDashboardRepository;
use App\Repositories\ShzAntiBotSettingsRepository;
use App\Repositories\ShzPrivacyNoticeRepository;
use App\Repositories\ShzProviderSettingsRepository;
use App\Repositories\ShzVisualCatalogRepository;
use App\Repositories\PublicBoletoPortalRepository;
use App\Repositories\TenantSecuritySettingsRepository;
use App\Repositories\TenantUiPreferencesRepository;
use App\Security\CredentialService;
use App\Security\Permissions;
use App\Security\Roles;
use App\Security\UserCredentialState;
use App\Services\PrivacyNoticeService;
use App\Services\CredentialResetException;
use App\Services\CredentialResetService;
use App\Services\ImpersonationException;
use App\Services\ImpersonationService;
use App\Services\AuthEmailOutboxDispatcher;
use App\Services\TenantProvisioningException;
use App\Services\TenantProvisioningService;
use App\Services\UserCreationException;
use App\Services\UserCreationService;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use RuntimeException;
use Throwable;

final class ShzAdminController extends Controller
{
    private const TENANT_PRODUCT_FEATURES = [
        'empresas',
        'escritorios',
        'master_data',
        'mailing',
        'arrecadacao',
        'boletos',
        'relatorios',
        'cct',
        'repis',
        'documents',
        'audit',
    ];

    private const TENANT_FEATURE_DEPENDENCIES = [
        'empresas'    => ['master_data'],
        'escritorios' => ['master_data'],
        'master_data' => ['regions', 'cnaes', 'contribution_types'],
        'mailing'     => ['empresas', 'master_data'],
        'arrecadacao' => ['boletos'],
        'boletos'     => ['cct', 'master_data', 'contribution_types'],
        'relatorios'  => [],
        'cct'         => ['master_data', 'contribution_types'],
        'repis'       => ['empresas', 'master_data'],
        'documents'   => ['empresas', 'master_data'],
        'audit'       => [],
    ];

    public function __construct(
        private ?ShzProviderSettingsRepository $providerSettingsRepository = null,
        private ?ShzVisualCatalogRepository $visualCatalogRepository = null,
        private ?ShzPrivacyNoticeRepository $privacyNoticeRepository = null,
        private ?ShzDashboardRepository $dashboardRepository = null,
        private ?PublicBoletoPortalRepository $publicBoletoPortalRepository = null,
        private ?ShzAntiBotSettingsRepository $antiBotSettingsRepository = null,
        private ?TenantUiPreferencesRepository $tenantUiPreferencesRepository = null
    ) {
    }

    protected function auditLog(string $action, string $entity, ?int $id = null, array $old = [], array $new = [], ?int $tenantId = null): void
    {
        parent::auditLog($action, $entity, $id, $old, $new, $tenantId);

        $level = str_contains($action, 'DENIED') ? 'WARN' : 'INFO';
        $label = $id !== null ? " id={$id}" : '';
        $context = array_filter([
            'tenant_id' => $tenantId,
            'changes'   => $new !== [] ? $new : null,
        ]);

        Logger::write("SHZ {$action} {$entity}{$label}", $level, $context, 'shz');
    }

    public function index(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_dashboard.php', [
            'title' => 'SHZ Master',
            'user' => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    #[OA\Get(
        path: '/admin/shz/api/stats',
        operationId: 'shzStats',
        summary: 'Cards do dashboard SHZ: totais de sindicatos, usuarios e modulos ativos',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Painel SHZ carregado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function stats(): void
    {
        if ($this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true) === null) {
            return;
        }

        Router::json([
            'success' => true,
            'data' => [
                'cards' => $this->dashboardRepository()->cards(),
                'server' => [
                    'php' => PHP_VERSION,
                    'database' => 'online',
                    'environment' => 'produção',
                ],
                'sindicato_growth' => [
                    'labels' => $this->growthSeriesLabels(),
                    'values' => $this->dashboardRepository()->growthSeriesValues(),
                ],
            ],
            'message' => 'Painel SHZ carregado.',
        ]);
    }

    public function tenants(): void
    {
        $user = $this->requirePermission(Permissions::SHZ_TENANTS_VIEW);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_tenants.php', [
            'title' => 'Sindicatos (Patronal)',
            'user' => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicatos',
        operationId: 'shzSindicatosList',
        summary: 'Lista todos os sindicatos (tenants) da plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Sindicatos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatosList(): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, cnpj, subdominio, status, created_at
             FROM tenants
             ORDER BY id DESC'
        );
        $statement->execute();

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Sindicatos carregados.');
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicatos',
        operationId: 'shzSindicatosStore',
        summary: 'Criar novo sindicato (tenant) na plataforma com usuario admin inicial',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'cnpj', 'subdominio', 'admin_name', 'admin_email', 'confirmed'],
                properties: [
                    new OA\Property(property: 'name',           type: 'string'),
                    new OA\Property(property: 'cnpj',           type: 'string'),
                    new OA\Property(property: 'subdominio',     type: 'string'),
                    new OA\Property(property: 'admin_name',     type: 'string'),
                    new OA\Property(property: 'admin_email',    type: 'string', format: 'email'),
                    new OA\Property(property: 'confirmed',      type: 'boolean', example: true),
                    new OA\Property(property: 'max_users',      type: 'integer', nullable: true),
                    new OA\Property(property: 'max_companies',  type: 'integer', nullable: true),
                    new OA\Property(property: 'features',       type: 'array', items: new OA\Items(type: 'string')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Sindicato criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Senha e segundo fator recentes são necessários.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 500, description: 'Falha transacional no provisionamento.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatosStore(): void
    {
        $sessionUser = $this->requireUser(true);

        if ($sessionUser === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $maxUsers = $this->nullablePositiveLimit(array_key_exists('max_users', $payload) ? $payload['max_users'] : 10);
        $maxCompanies = $this->nullablePositiveLimit(array_key_exists('max_companies', $payload) ? $payload['max_companies'] : 100);
        $features = $payload['features'] ?? [];

        if (!is_array($features)) {
            $features = [];
        }

        $features = $this->normalizeTenantFeatures($features);
        try {
            $result = (new TenantProvisioningService())->provision(
                $sessionUser,
                (string) ($payload['name'] ?? ''),
                (string) ($payload['cnpj'] ?? ''),
                (string) ($payload['subdominio'] ?? ''),
                (string) ($payload['admin_name'] ?? ''),
                (string) ($payload['admin_email'] ?? ''),
                $maxUsers,
                $maxCompanies,
                $features,
                !empty($_SESSION['is_impersonating']),
                is_array($_SESSION['recent_auth'] ?? null) ? $_SESSION['recent_auth'] : [],
                ($payload['confirmed'] ?? null) === true
            );
        } catch (TenantProvisioningException $exception) {
            $data = $exception->statusCode() === 428
                ? [
                    'step_up_required' => true,
                    'valid_for_seconds' => \App\Services\RecentAuthenticationService::TTL_SECONDS,
                ]
                : ($exception->reasonCode() === 'provisioning_confirmation_required'
                    ? ['confirmation_required' => true]
                    : []);
            $this->respond(false, $data, $exception->getMessage(), $exception->statusCode());
            return;
        }

        $this->respond(true, [
            'tenant_id' => (int) $result['tenant_id'],
            'admin_user_id' => (int) $result['admin_user_id'],
            'admin_status' => 'pending_activation',
            'invitation_expires_at' => (string) $result['invitation_expires_at'],
        ], 'Sindicato criado. O administrador receberá um convite para ativar a conta.', 201);

        $queueId = (int) $result['invitation_queue_id'];
        if ($queueId > 0) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            (new AuthEmailOutboxDispatcher())->dispatch($queueId);
        }
    }

    public function sindicatoDetails(array $params): void
    {
        $user = $this->requirePermission(Permissions::SHZ_TENANTS_VIEW);

        if ($user === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if ($tenantId <= 0) {
            $this->forbid(false, 'Sindicato inválido.');
            return;
        }

        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->forbid(false, 'Sindicato não encontrado.');
            return;
        }

        $this->render('pages/shz_sindicato_details.php', [
            'title' => 'Sindicato: ' . (string) $tenant['name'],
            'user' => $user,
            'tenant' => $tenant,
            'panel' => 'shz',
            'theme' => 'dark',
            'can_reset_tenant_user_password' => $this->canCurrentlyResetTenantUserPassword(
                (int) ($user['id'] ?? 0)
            ),
        ]);
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicato/{id}/geral',
        operationId: 'shzSindicatoDetailsGeneral',
        summary: 'Dados gerais de um sindicato (nome, CNPJ, status, vencimento)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dados gerais retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Get(
        path: '/admin/shz/api/sindicato/geral',
        operationId: 'shzSindicatoDetailsGeneralByQuery',
        summary: 'Dados gerais de um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dados gerais retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoDetailsGeneral(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenant = $this->findTenant($this->resolveTenantId($params));

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $limits = $this->tenantLimits((int) $tenant['id']);

        $this->respond(true, [
            'id' => (int) $tenant['id'],
            'name' => (string) $tenant['name'],
            'cnpj' => (string) ($tenant['cnpj'] ?? ''),
            'subdominio' => (string) ($tenant['subdominio'] ?? ''),
            'status' => (int) ($tenant['status'] ?? 0),
            'data_contrato' => (string) ($tenant['created_at'] ?? ''),
            'subscription_expires_at' => (string) ($limits['subscription_expires_at'] ?? ''),
        ], 'Dados gerais carregados.');
    }

    #[OA\Put(
        path: '/admin/shz/api/sindicato/{id}/geral',
        operationId: 'shzSindicatoSaveGeneral',
        summary: 'Atualizar dados gerais do sindicato (nome, CNPJ, status, vencimento)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name',                    type: 'string'),
                    new OA\Property(property: 'cnpj',                    type: 'string'),
                    new OA\Property(property: 'subdominio',              type: 'string'),
                    new OA\Property(property: 'status',                  type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'subscription_expires_at', type: 'string', format: 'date', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Dados atualizados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Put(
        path: '/admin/shz/api/sindicato/geral',
        operationId: 'shzSindicatoSaveGeneralByQuery',
        summary: 'Atualizar dados gerais do sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dados atualizados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoSaveGeneral(array $params): void
    {
        $actor = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($actor === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::SHZ_TENANTS_VIEW, $actor)) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $cnpj = Cnpj::normalize((string) ($payload['cnpj'] ?? ''));
        $subdomain = mb_strtolower(trim((string) ($payload['subdominio'] ?? '')));
        $status = isset($payload['status']) ? (int) (bool) $payload['status'] : 1;
        $subscription = $this->normalizeDateTimeOrNull($payload['subscription_expires_at'] ?? null);

        if ($name === '' || $cnpj === '' || $subdomain === '') {
            $this->respond(false, [], 'Nome, CNPJ e subdomínio são obrigatórios.', 422);
            return;
        }

        if (!Cnpj::validate($cnpj)) {
            $this->respond(false, [], 'CNPJ do sindicato inválido.', 422);
            return;
        }

        if (!preg_match('/^[a-z0-9][a-z0-9.-]{1,62}[a-z0-9]$/', $subdomain)) {
            $this->respond(false, [], 'Subdomínio inválido. Use letras, números, pontos ou hífens.', 422);
            return;
        }

        if ($subscription === false) {
            $this->respond(false, [], 'Validade contratual inválida.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $duplicate = $pdo->prepare(
            'SELECT id
             FROM tenants
             WHERE id <> :id
               AND (cnpj = :cnpj OR subdominio = :subdominio)
             LIMIT 1'
        );
        $duplicate->execute([
            'id' => $tenantId,
            'cnpj' => $cnpj,
            'subdominio' => $subdomain,
        ]);

        if ($duplicate->fetch(PDO::FETCH_ASSOC)) {
            $this->respond(false, [], 'CNPJ ou subdomínio já cadastrado para outro sindicato.', 409);
            return;
        }

        $oldLimits = $this->tenantLimits($tenantId);
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'UPDATE tenants
                 SET name = :name, cnpj = :cnpj, subdominio = :subdominio, status = :status
                 WHERE id = :id'
            )->execute([
                'name' => $name,
                'cnpj' => $cnpj,
                'subdominio' => $subdomain,
                'status' => $status,
                'id' => $tenantId,
            ]);

            $pdo->prepare(
                'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
                 VALUES (:tenant_id, :max_users, :max_companies, :subscription_expires_at)
                 ON DUPLICATE KEY UPDATE subscription_expires_at = VALUES(subscription_expires_at)'
            )->execute([
                'tenant_id' => $tenantId,
                'max_users' => $oldLimits['max_users'] ?? null,
                'max_companies' => $oldLimits['max_companies'] ?? null,
                'subscription_expires_at' => $subscription,
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao salvar dados gerais do sindicato', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar dados gerais do sindicato.', 500);
            return;
        }

        $this->auditLog('UPDATE_GENERAL', 'tenants', $tenantId, [
            'name' => (string) ($tenant['name'] ?? ''),
            'cnpj' => (string) ($tenant['cnpj'] ?? ''),
            'subdominio' => (string) ($tenant['subdominio'] ?? ''),
            'status' => (int) ($tenant['status'] ?? 0),
            'subscription_expires_at' => $oldLimits['subscription_expires_at'] ?? null,
        ], [
            'name' => $name,
            'cnpj' => $cnpj,
            'subdominio' => $subdomain,
            'status' => $status,
            'subscription_expires_at' => $subscription,
        ], $tenantId);

        $this->respond(true, [], 'Dados gerais do sindicato atualizados.');
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicato/{id}/usuarios',
        operationId: 'shzSindicatoDetailsUsers',
        summary: 'Lista usuarios de um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Usuarios retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Get(
        path: '/admin/shz/api/sindicato/usuarios',
        operationId: 'shzSindicatoDetailsUsersByQuery',
        summary: 'Lista usuarios de um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Usuarios retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoDetailsUsers(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT users.id, users.name, users.email, users.role, users.status,
                    users.credential_activated_at, tokens.expires_at AS invitation_expires_at
             FROM users
             LEFT JOIN user_password_reset_tokens AS tokens
               ON tokens.user_id = users.id
              AND tokens.used_at IS NULL
              AND tokens.purpose IN ('user_invitation', 'tenant_admin_invitation', 'super_admin_invitation')
             WHERE users.tenant_id = :tenant_id
               AND users.role <> :role_super_admin
             ORDER BY users.id DESC"
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'role_super_admin' => Roles::SUPER_ADMIN,
        ]);

        $rows = array_map(UserCredentialState::enrich(...), $statement->fetchAll(PDO::FETCH_ASSOC));
        $this->respond(true, $rows, 'Usuários do sindicato carregados.');
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicato/{id}/usuarios',
        operationId: 'shzSindicatoCreateUser',
        summary: 'Criar usuario em um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'role'],
                properties: [
                    new OA\Property(property: 'name',  type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'role',  type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Usuario criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de tentativas excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Convite nao entregue; conta revertida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Post(
        path: '/admin/shz/api/sindicato/usuarios',
        operationId: 'shzSindicatoCreateUserByQuery',
        summary: 'Criar usuario em um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Usuario criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de tentativas excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Convite nao entregue; conta revertida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoCreateUser(array $params): void
    {
        $actor = $this->requirePermission(Permissions::USERS_CREATE, true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato inválido.', 422);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = (string) ($payload['name'] ?? '');
        $email = (string) ($payload['email'] ?? '');
        $role = (string) ($payload['role'] ?? Roles::OPERADOR_SINDICATO);
        $isImpersonating = (string) ($actor['role'] ?? '') === Roles::SUPER_ADMIN
            && !empty($_SESSION['is_impersonating']);
        $effectiveTenantId = $isImpersonating
            ? (int) ($_SESSION['impersonation']['tenant_id'] ?? ($actor['tenant_id'] ?? 0))
            : null;

        try {
            $result = (new UserCreationService())->createTenantUser(
                $actor,
                $tenantId,
                $name,
                $email,
                $role,
                $isImpersonating,
                $effectiveTenantId
            );

            $this->respond(
                true,
                $result,
                'Usuário criado. O convite para definir a senha foi enviado ao titular.',
                201
            );
        } catch (UserCreationException $exception) {
            if ($exception->retryAfter() !== null) {
                header('Retry-After: ' . $exception->retryAfter());
            }
            $this->respond(false, [], $exception->getMessage(), $exception->statusCode());
        }
    }

    #[OA\Put(
        path: '/admin/shz/api/sindicato/{id}/usuarios/{user_id}',
        operationId: 'shzSindicatoUpdateUser',
        summary: 'Atualizar usuario de um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name',  type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                    new OA\Property(property: 'role',  type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Usuario atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuario nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Put(
        path: '/admin/shz/api/sindicato/usuario',
        operationId: 'shzSindicatoUpdateUserByQuery',
        summary: 'Atualizar usuario de sindicato usando id e user_id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Usuario atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuario nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoUpdateUser(array $params): void
    {
        $actor = $this->requirePermission(Permissions::USERS_UPDATE, true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if ($tenantId <= 0 || $this->findTenant($tenantId) === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        if (!$this->canManageTenantPermissions($actor, $tenantId)) {
            $this->forbid(true, 'Sem permissão para editar usuários deste tenant.');
            return;
        }

        $userId = (int) ($params['user_id'] ?? ($_GET['user_id'] ?? 0));
        $targetUser = $this->findTenantUser($tenantId, $userId);

        if ($targetUser === null) {
            $this->respond(false, [], 'Usuário do sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $role = $this->tenantUserRole((string) ($payload['role'] ?? ''));
        $status = (int) ($payload['status'] ?? 1) === 1 ? 1 : 0;

        if ($name === '' || $email === '') {
            $this->respond(false, [], 'Nome e e-mail são obrigatórios.', 422);
            return;
        }

        if ($role === null) {
            $this->respond(false, [], 'Perfil inválido para usuário do sindicato.', 422);
            return;
        }

        if (!$this->canManageAdminSindicatoRole($actor, $role, $targetUser)) {
            $this->forbid(true, 'Sem permissão para editar usuários Admin Sindicato.');
            return;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                'UPDATE users
                 SET name = :name,
                     email = :email,
                     role = :role,
                     status = :status
                 WHERE id = :id
                   AND tenant_id = :tenant_id
                   AND role <> :role_super_admin'
            );
            $statement->execute([
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => $status,
                'id' => (int) $targetUser['id'],
                'tenant_id' => $tenantId,
                'role_super_admin' => Roles::SUPER_ADMIN,
            ]);

            if ($role !== (string) $targetUser['role']) {
                $clearOverrides = Database::getInstance()->getConnection()->prepare(
                    'DELETE FROM user_permission_overrides WHERE user_id = :user_id'
                );
                $clearOverrides->execute(['user_id' => (int) $targetUser['id']]);
            }

            $this->auditLog('UPDATE', 'users', (int) $targetUser['id'], [
                'name' => (string) $targetUser['name'],
                'email' => (string) $targetUser['email'],
                'role' => (string) $targetUser['role'],
            ], [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => $status,
            ], $tenantId);

            $this->respond(true, [], 'Usuário do sindicato atualizado.');
        } catch (Throwable $exception) {
            $isDuplicatedEmail = (string) $exception->getCode() === '23000';
            $this->respond(false, [], $isDuplicatedEmail ? 'E-mail já cadastrado.' : 'Não foi possível atualizar usuário do sindicato.', $isDuplicatedEmail ? 422 : 500);
        }
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes',
        operationId: 'shzSindicatoUserPermissions',
        summary: 'Permissoes de um usuario de sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Permissoes retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Get(
        path: '/admin/shz/api/sindicato/usuario/permissoes',
        operationId: 'shzSindicatoUserPermissionsByQuery',
        summary: 'Permissoes de um usuario de sindicato usando id e user_id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Permissoes retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoUserPermissions(array $params): void
    {
        $actor = $this->requirePermission(Permissions::SHZ_USER_PERMISSIONS_MANAGE, true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if (!$this->canManageTenantPermissions($actor, $tenantId)) {
            $this->auditLog('SECURITY_DENIED', 'user_permission_overrides', null, [], [
                'reason' => 'cross_tenant_permission_read',
                'tenant_id' => $tenantId,
            ], $tenantId > 0 ? $tenantId : null);
            $this->forbid(true, 'Sem permissão para gerenciar permissões deste tenant.');
            return;
        }

        $userId = (int) ($params['user_id'] ?? ($_GET['user_id'] ?? 0));
        $targetUser = $this->findTenantUser($tenantId, $userId);

        if ($targetUser === null) {
            $this->respond(false, [], 'Usuário do sindicato não encontrado.', 404);
            return;
        }

        $available = $this->manageablePermissionsCatalog($actor);
        $roleDefaults = $this->rolePermissionsMap((string) $targetUser['role']);
        $overrides = $this->userPermissionOverridesMap((int) $targetUser['id']);
        $effective = array_intersect_key($roleDefaults, $available);

        foreach ($overrides as $slug => $isAllowed) {
            if (!array_key_exists($slug, $available)) {
                continue;
            }

            if ($isAllowed) {
                $effective[$slug] = true;
                continue;
            }

            unset($effective[$slug]);
        }

        $this->respond(true, [
            'user' => [
                'id' => (int) $targetUser['id'],
                'name' => (string) $targetUser['name'],
                'email' => (string) $targetUser['email'],
                'role' => (string) $targetUser['role'],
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
            'selected_permissions' => array_values(array_keys($effective)),
        ], 'Permissões do usuário carregadas.');
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes',
        operationId: 'shzSindicatoSaveUserPermissions',
        summary: 'Salvar permissoes de um usuario de sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Permissoes salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Post(
        path: '/admin/shz/api/sindicato/usuario/permissoes',
        operationId: 'shzSindicatoSaveUserPermissionsByQuery',
        summary: 'Salvar permissoes de usuario de sindicato usando id e user_id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'permissions', type: 'array', items: new OA\Items(type: 'string')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Permissoes salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoSaveUserPermissions(array $params): void
    {
        $actor = $this->requirePermission(Permissions::SHZ_USER_PERMISSIONS_MANAGE, true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if (!$this->canManageTenantPermissions($actor, $tenantId)) {
            $this->auditLog('SECURITY_DENIED', 'user_permission_overrides', null, [], [
                'reason' => 'cross_tenant_permission_write',
                'tenant_id' => $tenantId,
            ], $tenantId > 0 ? $tenantId : null);
            $this->forbid(true, 'Sem permissão para gerenciar permissões deste tenant.');
            return;
        }

        $userId = (int) ($params['user_id'] ?? ($_GET['user_id'] ?? 0));
        $targetUser = $this->findTenantUser($tenantId, $userId);

        if ($targetUser === null) {
            $this->respond(false, [], 'Usuário do sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $selectedPermissions = $payload['permissions'] ?? [];

        if (!is_array($selectedPermissions)) {
            $selectedPermissions = [];
        }

        $selectedPermissions = array_values(array_unique(array_map('strval', $selectedPermissions)));
        $available = $this->manageablePermissionsCatalog($actor);
        $invalidPermissions = array_values(array_diff($selectedPermissions, array_keys($available)));

        if ($invalidPermissions !== []) {
            $this->auditLog('SECURITY_DENIED', 'user_permission_overrides', (int) $targetUser['id'], [], [
                'reason' => 'invalid_or_unassignable_permissions',
                'permissions' => $invalidPermissions,
                'target_user_id' => (int) $targetUser['id'],
            ], $tenantId);
            $this->respond(false, [], 'Permissões inválidas ou não atribuíveis para este contexto.', 422);
            return;
        }

        $roleDefaults = $this->rolePermissionsMap((string) $targetUser['role']);
        $connection = Database::getInstance()->getConnection();

        $permissionQuery = $connection->prepare(
            'SELECT id, slug
             FROM permissions
             WHERE slug IN (' . $this->sqlInPlaceholders(count($available)) . ')'
        );
        $permissionQuery->execute(array_keys($available));
        $permissionRows = $permissionQuery->fetchAll(PDO::FETCH_ASSOC);
        $permissionIds = [];

        foreach ($permissionRows as $row) {
            $permissionIds[(string) $row['slug']] = (int) $row['id'];
        }

        $connection->beginTransaction();

        try {
            $deleteStatement = $connection->prepare(
                'DELETE user_permission_overrides
                 FROM user_permission_overrides
                 INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
                 WHERE user_permission_overrides.user_id = ?
                   AND permissions.slug IN (' . $this->sqlInPlaceholders(count($available)) . ')'
            );
            $deleteStatement->execute(array_merge(
                [(int) $targetUser['id']],
                array_keys($available)
            ));

            $insertStatement = $connection->prepare(
                'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
                 VALUES (:user_id, :permission_id, :is_allowed)'
            );

            foreach ($available as $slug => $_permission) {
                if (!isset($permissionIds[$slug])) {
                    continue;
                }

                $isSelected = in_array($slug, $selectedPermissions, true);
                $isDefault = isset($roleDefaults[$slug]);

                if ($isSelected === $isDefault) {
                    continue;
                }

                $insertStatement->execute([
                    'user_id' => (int) $targetUser['id'],
                    'permission_id' => (int) $permissionIds[$slug],
                    'is_allowed' => $isSelected ? 1 : 0,
                ]);
            }

            $connection->commit();
        } catch (Throwable) {
            $connection->rollBack();
            $this->respond(false, [], 'Não foi possível salvar permissões do usuário.', 500);
            return;
        }

        $this->auditLog('UPDATE_PERMISSIONS', 'users', (int) $targetUser['id'], [
            'role' => (string) $targetUser['role'],
            'permissions' => array_values(array_keys($roleDefaults)),
        ], [
            'permissions' => $selectedPermissions,
        ], $tenantId);

        $this->respond(true, [], 'Permissões do usuário atualizadas.');
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password',
        operationId: 'shzSindicatoResetUserPassword',
        summary: 'Enviar convite seguro de redefinicao para usuario de sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmed'],
                properties: [new OA\Property(property: 'confirmed', type: 'boolean', example: true)]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Convite enviado ou convite valido ja existente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuario nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Confirmacao explicita obrigatoria.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de solicitacoes excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Senha e segundo fator recentes sao necessarios.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Falha ao entregar o convite.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Post(
        path: '/admin/shz/api/sindicato/usuario/reset-password',
        operationId: 'shzSindicatoResetUserPasswordByQuery',
        summary: 'Enviar convite seguro de redefinicao usando id e user_id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmed'],
                properties: [new OA\Property(property: 'confirmed', type: 'boolean', example: true)]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Convite enviado ou convite valido ja existente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuario nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Confirmacao explicita obrigatoria.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de solicitacoes excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Senha e segundo fator recentes sao necessarios.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Falha ao entregar o convite.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoResetUserPassword(array $params): void
    {
        $actor = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $userId = (int) ($params['user_id'] ?? ($_GET['user_id'] ?? 0));
        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $confirmed = ($payload['confirmed'] ?? null) === true;

        try {
            $result = (new CredentialResetService())->requestTenantReset(
                $actor,
                $tenantId,
                $userId,
                !empty($_SESSION['is_impersonating']),
                is_array($_SESSION['recent_auth'] ?? null) ? $_SESSION['recent_auth'] : [],
                $confirmed
            );
        } catch (CredentialResetException $exception) {
            if ($exception->retryAfter() !== null) {
                header('Retry-After: ' . $exception->retryAfter());
            }
            $data = $exception->statusCode() === 428
                ? [
                    'step_up_required' => true,
                    'valid_for_seconds' => \App\Services\RecentAuthenticationService::TTL_SECONDS,
                ]
                : ($exception->reasonCode() === 'reset_confirmation_required'
                    ? ['confirmation_required' => true]
                    : []);
            $this->respond(false, $data, $exception->getMessage(), $exception->statusCode());
            return;
        }

        $isInvitation = (bool) ($result['invitation'] ?? true);
        $message = $result['already_pending']
            ? ($isInvitation ? 'Já existe um convite válido para este usuário.' : 'Já existe uma redefinição de senha em andamento para este usuário.')
            : ($isInvitation ? 'Convite seguro enviado. Sessões e códigos anteriores foram revogados.' : 'Redefinição de senha enviada. Sessões e códigos anteriores foram revogados.');

        $this->respond(true, $result, $message);
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicato/{id}/limites-modulos',
        operationId: 'shzSindicatoDetailsLimitsFeatures',
        summary: 'Limites e modulos habilitados de um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Limites e modulos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Get(
        path: '/admin/shz/api/sindicato/limites-modulos',
        operationId: 'shzSindicatoDetailsLimitsFeaturesByQuery',
        summary: 'Limites e modulos habilitados de um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Limites e modulos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoDetailsLimitsFeatures(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenant = $this->findTenant($this->resolveTenantId($params));

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $limits = $this->tenantLimits((int) $tenant['id']);
        $invitationTtlMinutes = (new TenantSecuritySettingsRepository())->invitationTtlMinutes((int) $tenant['id']);

        $this->respond(true, [
            'max_users' => isset($limits['max_users']) && $limits['max_users'] !== null ? (int) $limits['max_users'] : null,
            'max_companies' => isset($limits['max_companies']) && $limits['max_companies'] !== null ? (int) $limits['max_companies'] : null,
            'subscription_expires_at' => (string) ($limits['subscription_expires_at'] ?? ''),
            'features' => $this->toArrayValue($tenant['features'] ?? []),
            'invitation_ttl_days' => (int) round($invitationTtlMinutes / 1440),
        ], 'Limites e módulos carregados.');
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicato/{id}/limites-modulos',
        operationId: 'shzSindicatoSaveLimitsFeatures',
        summary: 'Salvar limites e modulos habilitados de um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'max_users',     type: 'integer', nullable: true),
                    new OA\Property(property: 'max_companies', type: 'integer', nullable: true),
                    new OA\Property(property: 'features',      type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'invitation_ttl_days', type: 'integer', minimum: 1, maximum: 30, description: 'Prazo do convite em dias (1-30).'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Limites e modulos salvos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Prazo do convite invalido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Post(
        path: '/admin/shz/api/sindicato/limites-modulos',
        operationId: 'shzSindicatoSaveLimitsFeaturesByQuery',
        summary: 'Salvar limites e modulos habilitados de um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Limites e modulos salvos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Prazo do convite invalido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoSaveLimitsFeatures(array $params): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);
        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::SHZ_TENANTS_VIEW, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $maxUsers = $this->nullablePositiveLimit(array_key_exists('max_users', $payload) ? $payload['max_users'] : 10);
        $maxCompanies = $this->nullablePositiveLimit(array_key_exists('max_companies', $payload) ? $payload['max_companies'] : 100);
        $subscription = $this->normalizeDateTimeOrNull($payload['subscription_expires_at'] ?? null);
        $features = $payload['features'] ?? [];
        $invitationTtlProvided = array_key_exists('invitation_ttl_days', $payload);
        if (
            $invitationTtlProvided
            && (!is_int($payload['invitation_ttl_days'])
                || $payload['invitation_ttl_days'] < 1
                || $payload['invitation_ttl_days'] > 30)
        ) {
            $this->respond(false, [], 'O prazo do convite deve ser um número inteiro entre 1 e 30 dias.', 422);
            return;
        }

        if ($subscription === false) {
            $this->respond(false, [], 'Validade contratual inválida.', 422);
            return;
        }

        $features = $this->normalizeTenantFeatures(is_array($features) ? $features : []);

        $oldLimits = $this->tenantLimits($tenantId);
        $securitySettings = new TenantSecuritySettingsRepository();
        $oldInvitationTtlDays = (int) round($securitySettings->invitationTtlMinutes($tenantId) / 1440);
        $invitationTtlDays = $invitationTtlProvided
            ? (int) $payload['invitation_ttl_days']
            : $oldInvitationTtlDays;
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            if (!$this->isCurrentGlobalSuperAdmin($pdo, (int) ($sessionUser['id'] ?? 0))) {
                $pdo->rollBack();
                $this->forbid(true);
                return;
            }

            $tenantStatement = $pdo->prepare(
                'UPDATE tenants
                 SET features = :features
                 WHERE id = :id'
            );
            $tenantStatement->execute([
                'id' => $tenantId,
                'features' => json_encode($features, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            $limitsStatement = $pdo->prepare(
                'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
                 VALUES (:tenant_id, :max_users, :max_companies, :subscription_expires_at)
                 ON DUPLICATE KEY UPDATE
                    max_users = VALUES(max_users),
                    max_companies = VALUES(max_companies),
                    subscription_expires_at = VALUES(subscription_expires_at)'
            );
            $limitsStatement->execute([
                'tenant_id' => $tenantId,
                'max_users' => $maxUsers,
                'max_companies' => $maxCompanies,
                'subscription_expires_at' => $subscription,
            ]);

            if ($invitationTtlProvided) {
                $securitySettings->save(
                    $tenantId,
                    $invitationTtlDays * 1440,
                    (int) ($sessionUser['id'] ?? 0)
                );
            }

            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível salvar limites e módulos.', 500);
            return;
        }

        $this->auditLog('UPDATE', 'tenant_limits', $tenantId, [
            'features' => $this->toArrayValue($tenant['features'] ?? []),
            'limits' => $oldLimits,
            'invitation_ttl_days' => $oldInvitationTtlDays,
        ], [
            'features' => $features,
            'max_users' => $maxUsers,
            'max_companies' => $maxCompanies,
            'subscription_expires_at' => $subscription,
            'invitation_ttl_days' => $invitationTtlDays,
        ], $tenantId);

        $this->respond(true, [], 'Limites e módulos atualizados com sucesso.');
    }

    #[OA\Get(
        path: '/admin/shz/api/sindicato/{id}/auditoria',
        operationId: 'shzSindicatoAudit',
        summary: 'Ultimas 50 entradas de auditoria de um sindicato',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Logs de auditoria retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Get(
        path: '/admin/shz/api/sindicato/auditoria',
        operationId: 'shzSindicatoAuditByQuery',
        summary: 'Ultimas 50 entradas de auditoria de um sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Logs de auditoria retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoAudit(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT audit_logs.action AS evento, users.name AS usuario, audit_logs.created_at AS quando
             FROM audit_logs
             INNER JOIN users ON users.id = audit_logs.user_id
             WHERE audit_logs.tenant_id = :tenant_id
             ORDER BY audit_logs.id DESC
             LIMIT 50'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Auditoria do sindicato carregada.');
    }

    public function sindicatoPublicBoletoPortalUsage(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        if ($this->findTenant($tenantId) === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $days = (int) ($_GET['days'] ?? 30);
        $this->respond(true, $this->publicBoletoPortalRepository()->usageReport($tenantId, $days), 'Estatísticas do portal carregadas.');
    }

    public function sindicatoPublicBoletoPortal(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $slug = (string) ($tenant['subdominio'] ?? '');
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $portalPath = '/portal/boletos/?tenant=' . rawurlencode($slug);

        try {
            $this->respond(true, [
                'settings' => $this->publicBoletoPortalRepository()->settings($tenantId),
                'contribution_types' => $this->publicBoletoPortalRepository()->contributionTypesForMaster($tenantId),
                'anti_bot_providers' => $this->antiBotSettingsRepository()->providers(true),
                'portal_url' => ($baseUrl !== '' ? $baseUrl : '') . $portalPath,
                'pretty_portal_url' => ($baseUrl !== '' ? $baseUrl : '') . '/portal/' . rawurlencode($slug) . '/boletos/',
            ], 'Configuração do portal público carregada.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao carregar portal público de boletos do tenant', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar a configuração do portal público.', 500);
        }
    }

    public function sindicatoSavePublicBoletoPortal(array $params): void
    {
        $actor = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($actor === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::SHZ_TENANTS_VIEW, $actor)) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $enabled = (bool) ($payload['enabled'] ?? false);
        $captchaEnabled = array_key_exists('captcha_enabled', $payload) ? (bool) $payload['captcha_enabled'] : true;
        $antiBotProvider = trim((string) ($payload['anti_bot_provider'] ?? 'global'));
        if (!in_array($antiBotProvider, ['global', 'none', 'simple', 'recaptcha', 'turnstile'], true)) {
            $this->respond(false, [], 'Provedor anti-bot inválido para o portal.', 422);
            return;
        }
        $antiBotProviderId = isset($payload['anti_bot_provider_id']) ? (int) $payload['anti_bot_provider_id'] : null;
        if ($antiBotProviderId !== null && $antiBotProviderId <= 0) {
            $antiBotProviderId = null;
        }
        if ($antiBotProviderId !== null) {
            $providerRow = $this->antiBotSettingsRepository()->findProvider($antiBotProviderId);
            if ($providerRow === null || (int) ($providerRow['status'] ?? 0) !== 1) {
                $this->respond(false, [], 'Provedor anti-bot configurado não encontrado ou inativo.', 422);
                return;
            }
        }
        $privacyLinkEnabled = (bool) ($payload['privacy_link_enabled'] ?? false);
        $typeIds = array_values(array_unique(array_map('intval', is_array($payload['contribution_type_ids'] ?? null)
            ? $payload['contribution_type_ids']
            : []
        )));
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
            $old = [
                'settings' => $this->publicBoletoPortalRepository()->settings($tenantId),
                'types' => array_values(array_filter(
                    $this->publicBoletoPortalRepository()->contributionTypesForMaster($tenantId),
                    static fn (array $type): bool => (int) ($type['published'] ?? 0) === 1
                )),
            ];

            if (!$currentExerciseYearProvided) {
                $existingYear = $old['settings']['current_exercise_year'] ?? null;
                $currentExerciseYear = is_int($existingYear) ? $existingYear : null;
            }

            $this->publicBoletoPortalRepository()->saveSettings($tenantId, $enabled, $captchaEnabled, $privacyLinkEnabled, $typeIds, $antiBotProvider, $antiBotProviderId, $currentExerciseYear);

            $this->auditLog('UPDATE_PUBLIC_BOLETO_PORTAL', 'tenant_public_boleto_portal_settings', $tenantId, $old, [
                'enabled' => $enabled ? 1 : 0,
                'captcha_enabled' => $captchaEnabled ? 1 : 0,
                'anti_bot_provider' => $antiBotProvider,
                'anti_bot_provider_id' => $antiBotProviderId,
                'privacy_link_enabled' => $privacyLinkEnabled ? 1 : 0,
                'contribution_type_ids' => $typeIds,
                'current_exercise_year' => $currentExerciseYear,
            ], $tenantId);

            $this->respond(true, [], 'Portal público de boletos atualizado.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao salvar portal público de boletos do tenant', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $message = str_contains($exception->getMessage(), '137_public_boleto_portal_current_exercise_year')
                ? 'Aplique a migration do exercício vigente antes de salvar este campo.'
                : 'Não foi possível salvar a configuração do portal público.';
            $this->respond(false, [], $message, 500);
        }
    }

    public function sindicatoUiPreferences(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        try {
            $this->respond(true, [
                'settings' => $this->tenantUiPreferencesRepository()->settings($tenantId),
            ], 'Preferências de exibição carregadas.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao carregar preferências de exibição do tenant', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar as preferências de exibição.', 500);
        }
    }

    public function sindicatoSaveUiPreferences(array $params): void
    {
        $actor = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($actor === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::SHZ_TENANTS_VIEW, $actor)) {
            $this->forbid(true);
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $reportsShowIndicators = array_key_exists('reports_show_indicators', $payload)
            ? (bool) $payload['reports_show_indicators']
            : true;
        $regimeNormalAutoSelect = array_key_exists('regime_normal_auto_select', $payload)
            ? (bool) $payload['regime_normal_auto_select']
            : false;

        try {
            $this->tenantUiPreferencesRepository()->save($tenantId, $reportsShowIndicators, $regimeNormalAutoSelect);
            $this->auditLog('UPDATE_UI_PREFERENCES', 'tenant_ui_preferences', $tenantId, [], [
                'reports_show_indicators'   => $reportsShowIndicators ? 1 : 0,
                'regime_normal_auto_select' => $regimeNormalAutoSelect ? 1 : 0,
            ], $tenantId);
            $this->respond(true, [
                'settings' => $this->tenantUiPreferencesRepository()->settings($tenantId),
            ], 'Preferências de exibição atualizadas.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao salvar preferências de exibição do tenant', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar as preferências de exibição.', 500);
        }
    }

    #[OA\Post(
        path: '/admin/shz/api/sindicato/{id}/quick-action',
        operationId: 'shzSindicatoQuickAction',
        summary: 'Acoes rapidas em sindicato: impersonate, suspend, reset_admin_password',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action', type: 'string', enum: ['impersonate', 'suspend', 'reset_admin_password']),
                    new OA\Property(property: 'purpose', type: 'string', minLength: 10, maxLength: 500),
                    new OA\Property(property: 'ticket', type: 'string', minLength: 3, maxLength: 64),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Acao executada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Modo suporte ja esta ativo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Acao invalida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Autenticacao recente necessaria para impersonate.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    #[OA\Post(
        path: '/admin/shz/api/sindicato/quick-action',
        operationId: 'shzSindicatoQuickActionByQuery',
        summary: 'Acoes rapidas em sindicato usando id por query string',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action', type: 'string', enum: ['impersonate', 'suspend', 'reset_admin_password']),
                    new OA\Property(property: 'purpose', type: 'string', minLength: 10, maxLength: 500),
                    new OA\Property(property: 'ticket', type: 'string', minLength: 3, maxLength: 64),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Acao executada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Sindicato nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Modo suporte ja esta ativo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Acao invalida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Autenticacao recente necessaria para impersonate.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoQuickAction(array $params): void
    {
        Session::start();

        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null || (string) ($user['role'] ?? '') !== Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Apenas Super Admin pode executar ações rápidas.');
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $action = (string) ($payload['action'] ?? '');

        if ($action === 'impersonate') {
            $this->activateImpersonation(
                $user,
                $tenantId,
                (string) ($payload['purpose'] ?? ''),
                (string) ($payload['ticket'] ?? '')
            );
            return;
        }

        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        if ($action === 'suspend') {
            $statement = Database::getInstance()->getConnection()->prepare(
                'UPDATE tenants SET status = 0 WHERE id = :id'
            );
            $statement->execute(['id' => $tenantId]);
            $this->auditLog('SUSPEND', 'tenants', $tenantId, [
                'status' => (int) ($tenant['status'] ?? 0),
            ], [
                'status' => 0,
            ], $tenantId);

            $this->respond(true, [], 'Sindicato suspenso com sucesso.');
            return;
        }

        if ($action === 'reset_admin_password') {
            $password = 'Admin#' . strtoupper(bin2hex(random_bytes(3)));
            $statement = Database::getInstance()->getConnection()->prepare(
                'UPDATE users
                 SET password = :password
                 WHERE tenant_id = :tenant_id
                   AND role = :role
                 ORDER BY id ASC
                 LIMIT 1'
            );
            $statement->execute([
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'tenant_id' => $tenantId,
                'role' => Roles::ADMIN_SINDICATO,
            ]);
            $this->auditLog('RESET_PASSWORD', 'users', null, [], [
                'role' => Roles::ADMIN_SINDICATO,
                'tenant_id' => $tenantId,
            ], $tenantId);

            $this->respond(true, ['new_password' => $password], 'Senha do Admin Sindicato resetada.');
            return;
        }

        $this->respond(false, [], 'Ação rápida inválida.', 422);
    }

    #[OA\Post(
        path: '/admin/shz/impersonate',
        operationId: 'shzImpersonate',
        summary: 'Iniciar modo suporte (impersonate) num tenant — Super Admin only',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['tenant_id', 'purpose', 'ticket'],
                properties: [
                    new OA\Property(property: 'tenant_id', type: 'integer'),
                    new OA\Property(property: 'purpose', type: 'string', minLength: 10, maxLength: 500),
                    new OA\Property(property: 'ticket', type: 'string', minLength: 3, maxLength: 64),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Modo suporte ativado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Modo suporte ja esta ativo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Tenant inexistente ou inativo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Tenant invalido ou suspenso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 428, description: 'Senha e segundo fator recentes sao necessarios.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function impersonate(): void
    {
        Session::start();

        $user = $this->requireUser(true);

        if ($user === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $tenantId = (int) ($payload['tenant_id'] ?? ($_POST['tenant_id'] ?? 0));

        $this->activateImpersonation(
            $user,
            $tenantId,
            (string) ($payload['purpose'] ?? ''),
            (string) ($payload['ticket'] ?? '')
        );
    }

    /** @param array<string, mixed> $sessionActor */
    private function activateImpersonation(
        array $sessionActor,
        int $tenantId,
        string $purpose,
        string $ticket
    ): void {
        try {
            $context = (new ImpersonationService())->begin(
                $sessionActor,
                $tenantId,
                !empty($_SESSION['is_impersonating']),
                is_array($_SESSION['recent_auth'] ?? null) ? $_SESSION['recent_auth'] : [],
                $purpose,
                $ticket
            );
        } catch (ImpersonationException $exception) {
            $data = $exception->statusCode() === 428
                ? [
                    'step_up_required' => true,
                    'valid_for_seconds' => \App\Services\RecentAuthenticationService::TTL_SECONDS,
                ]
                : [];
            $this->respond(false, $data, $exception->getMessage(), $exception->statusCode());
            return;
        }

        $actor = $context['actor'];
        $tenant = $context['tenant'];
        $permissions = $context['permissions'];
        if (!Session::regenerate()) {
            (new ImpersonationService())->auditAutomaticStop(
                (int) ($actor['id'] ?? 0),
                (int) ($tenant['id'] ?? 0),
                'session_rotation_failed',
                (string) ($context['correlation_id'] ?? '')
            );
            $this->respond(false, [], 'Não foi possível proteger a sessão de suporte. Tente novamente.', 500);
            return;
        }

        $_SESSION['impersonation_original'] = [
            'tenant_id' => null,
            'tenant_name' => '',
            'features' => [],
            'permissions' => $permissions,
            'actor_credential_version' => (int) $actor['credential_version'],
        ];
        $_SESSION['impersonation'] = [
            'real_actor_id' => (int) $actor['id'],
            'actor_credential_version' => (int) $actor['credential_version'],
            'tenant_id' => (int) $tenant['id'],
            'tenant_name' => (string) $tenant['name'],
            'started_at' => (int) $context['started_at'],
            'expires_at' => (int) $context['expires_at'],
            'correlation_id' => (string) $context['correlation_id'],
            'transition_nonce' => (string) $context['transition_nonce'],
            'support_permissions' => 'full_tenant_support_product_pending',
            'purpose' => (string) $context['purpose'],
            'ticket' => (string) $context['ticket'],
            'approver' => 'product_pending',
        ];
        $_SESSION['is_impersonating'] = true;
        $_SESSION['tenant_id'] = (int) $tenant['id'];
        $_SESSION['user'] = [
            'id' => (int) $actor['id'],
            'tenant_id' => (int) $tenant['id'],
            'tenant_name' => (string) $tenant['name'],
            'name' => (string) $actor['name'],
            'email' => (string) $actor['email'],
            'role' => Roles::SUPER_ADMIN,
            'status' => 1,
            'features' => $this->toArrayValue($tenant['features'] ?? []),
            'permissions' => $permissions,
            'credential_version' => (int) $actor['credential_version'],
        ];

        $this->respond(true, [
            'redirect' => '/app/home/',
            'tenant_name' => (string) $tenant['name'],
            'expires_at' => gmdate(DATE_ATOM, (int) $context['expires_at']),
            'ttl_seconds' => ImpersonationService::TTL_SECONDS,
        ], 'Modo suporte ativado por até 60 minutos.');
    }

    #[OA\Post(
        path: '/admin/shz/stop-impersonate',
        operationId: 'shzStopImpersonating',
        summary: 'Encerrar modo suporte e voltar ao painel SHZ',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Modo suporte encerrado ou já inativo; pode exigir novo login.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function stopImpersonating(): void
    {
        Session::start();

        $user = $this->requireUser(true);

        if ($user === null || (string) ($user['role'] ?? '') !== Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Apenas Super Admin pode encerrar modo suporte.');
            return;
        }

        $isImpersonating = !empty($_SESSION['is_impersonating']);
        if (!$isImpersonating) {
            $this->respond(true, [
                'redirect' => '/admin/shz/',
                'already_stopped' => true,
            ], 'Modo suporte já estava encerrado.');
            return;
        }

        $context = $_SESSION['impersonation'] ?? [];
        if (!is_array($context)) {
            Session::destroy();
            $this->respond(true, ['redirect' => '/login/'], 'Modo suporte encerrado. Faça login novamente.');
            return;
        }

        $result = (new ImpersonationService())->stop($user, $context, true);
        $actor = $result['actor'] ?? null;
        $permissions = $result['permissions'] ?? null;

        if (
            ($result['invalidate_session'] ?? true) === true
            || !is_array($actor)
            || !is_array($permissions)
            || !Session::regenerate()
        ) {
            Session::destroy();
            $this->respond(true, ['redirect' => '/login/'], 'Modo suporte encerrado. Faça login novamente.');
            return;
        }

        $_SESSION['tenant_id'] = null;
        $_SESSION['user'] = [
            'id' => (int) ($actor['id'] ?? 0),
            'tenant_id' => null,
            'tenant_name' => '',
            'name' => (string) ($actor['name'] ?? ''),
            'email' => (string) ($actor['email'] ?? ''),
            'role' => Roles::SUPER_ADMIN,
            'status' => (int) ($actor['status'] ?? 0),
            'features' => [],
            'permissions' => array_values(array_map('strval', $permissions)),
            'credential_version' => (int) ($actor['credential_version'] ?? 0),
        ];
        unset($_SESSION['is_impersonating'], $_SESSION['impersonation'], $_SESSION['impersonation_original']);

        $this->respond(true, [
            'redirect' => '/admin/shz/',
        ], 'Modo suporte encerrado.');
    }

    private function growthSeriesLabels(): array
    {
        $labels = [];

        for ($i = 5; $i >= 0; $i--) {
            $labels[] = date('M/Y', strtotime("-{$i} months"));
        }

        return $labels;
    }

    private function tenantLimits(int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT max_users, max_companies, subscription_expires_at
             FROM tenant_limits
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    private function resolveTenantId(array $params): int
    {
        if (isset($params['id'])) {
            return (int) $params['id'];
        }

        return (int) ($_GET['id'] ?? 0);
    }

    private function findTenant(int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, cnpj, subdominio, status, created_at, features
             FROM tenants
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC);

        return $tenant ?: null;
    }

    private function findTenantUser(int $tenantId, int $userId): ?array
    {
        if ($tenantId <= 0 || $userId <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, name, email, role
             FROM users
             WHERE id = :id
               AND tenant_id = :tenant_id
               AND role <> :role_super_admin
             LIMIT 1'
        );
        $statement->execute([
            'id' => $userId,
            'tenant_id' => $tenantId,
            'role_super_admin' => Roles::SUPER_ADMIN,
        ]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    private function tenantUserRole(string $role): ?string
    {
        return in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true)
            ? $role
            : null;
    }

    private function canManageAdminSindicatoRole(array $actor, string $role, ?array $targetUser = null): bool
    {
        $touchesAdminSindicato = $role === Roles::ADMIN_SINDICATO
            || (string) ($targetUser['role'] ?? '') === Roles::ADMIN_SINDICATO;

        if (!$touchesAdminSindicato) {
            return true;
        }

        return $this->hasPermission(Permissions::USERS_CREATE_ADMIN_SINDICATO, $actor);
    }

    private function manageablePermissionsCatalog(array $actor): array
    {
        $isSuperAdmin = (string) ($actor['role'] ?? '') === Roles::SUPER_ADMIN;
        $sql = 'SELECT slug, name, scope
                FROM permissions
                WHERE is_assignable = 1';
        $params = [];

        if (!$isSuperAdmin) {
            $sql .= ' AND scope <> :scope_shz';
            $params['scope_shz'] = 'shz';
            $sql .= ' AND slug <> :create_admin_sindicato_permission';
            $params['create_admin_sindicato_permission'] = Permissions::USERS_CREATE_ADMIN_SINDICATO;
        }

        $sql .= ' ORDER BY name ASC';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $catalog = [];

        foreach ($rows as $row) {
            $catalog[(string) $row['slug']] = [
                'name' => (string) $row['name'],
                'scope' => (string) $row['scope'],
            ];
        }

        return $catalog;
    }

    private function canManageTenantPermissions(array $actor, int $tenantId): bool
    {
        if ((string) ($actor['role'] ?? '') === Roles::SUPER_ADMIN) {
            return true;
        }

        return $tenantId > 0 && (int) ($actor['tenant_id'] ?? 0) === $tenantId;
    }

    private function isCurrentGlobalSuperAdmin(PDO $pdo, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $statement = $pdo->prepare(
            'SELECT id, tenant_id, role, status
             FROM users
             WHERE id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $userId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);

        if (
            !$actor
            || (string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN
            || $actor['tenant_id'] !== null
            || (int) ($actor['status'] ?? 0) !== 1
        ) {
            return false;
        }

        return in_array(
            Permissions::SHZ_TENANTS_VIEW,
            $this->resolvedPermissionSlugs(Roles::SUPER_ADMIN, $userId),
            true
        );
    }

    private function rolePermissionsMap(string $role): array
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

    private function resolvedPermissionSlugs(string $role, int $userId): array
    {
        $resolved = $this->rolePermissionsMap($role);

        if ($userId <= 0) {
            return array_values(array_keys($resolved));
        }

        foreach ($this->userPermissionOverridesMap($userId) as $slug => $isAllowed) {
            if ($isAllowed) {
                $resolved[$slug] = true;
                continue;
            }

            unset($resolved[$slug]);
        }

        return array_values(array_keys($resolved));
    }

    private function userPermissionOverridesMap(int $userId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT permissions.slug, user_permission_overrides.is_allowed
             FROM user_permission_overrides
             INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
             WHERE user_permission_overrides.user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $map = [];

        foreach ($rows as $row) {
            $map[(string) ($row['slug'] ?? '')] = (int) ($row['is_allowed'] ?? 0) === 1;
        }

        return $map;
    }

    private function canCurrentlyResetTenantUserPassword(int $actorId): bool
    {
        if ($actorId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT role, status FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);

        if (
            !$actor
            || (int) ($actor['status'] ?? 0) !== 1
            || (string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN
        ) {
            return false;
        }

        return in_array(
            Permissions::SHZ_USERS_RESET_PASSWORD,
            $this->resolvedPermissionSlugs((string) $actor['role'], $actorId),
            true
        );
    }

    private function nullablePositiveLimit(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(1, (int) $value);
    }

    private function normalizeDateTimeOrNull(mixed $value): string|null|false
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        $normalized = str_replace('T', ' ', $raw);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $normalized) === 1) {
            $normalized .= ' 23:59:59';
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalized) === 1) {
            $normalized .= ':00';
        }

        $date = date_create_immutable($normalized);

        if ($date === false) {
            return false;
        }

        return $date->format('Y-m-d H:i:s');
    }

    private function sqlInPlaceholders(int $count): string
    {
        if ($count <= 0) {
            return "''";
        }

        return implode(',', array_fill(0, $count, '?'));
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public function privacyNoticesPage(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_privacy_notices.php', [
            'title' => 'LGPD Global',
            'user'  => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    public function antiBotPage(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_antibot.php', [
            'title' => 'Segurança anti-bot',
            'user'  => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    public function antiBotSettings(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        try {
            $this->respond(true, $this->antiBotSettingsRepository()->configuration(), 'Configuração anti-bot carregada.');
        } catch (Throwable $exception) {
            Logger::write('SHZ anti-bot settings load failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar a configuração anti-bot.', 500);
        }
    }

    public function saveAntiBotSettings(): void
    {
        $actor = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($actor === null) {
            return;
        }

        $body = $this->jsonBody();
        $action = (string) ($body['action'] ?? 'save_global');

        try {
            if ($action === 'save_global') {
                $current = $this->antiBotSettingsRepository()->settings();
                $provider = trim((string) ($body['provider'] ?? 'simple'));
                if (!in_array($provider, ['none', 'simple', 'configured'], true)) {
                    $this->respond(false, [], 'Provedor padrão inválido.', 422);
                    return;
                }
                $defaultProviderId = isset($body['default_provider_id']) ? (int) $body['default_provider_id'] : 0;
                if ($provider === 'configured') {
                    $providerRow = $defaultProviderId > 0 ? $this->antiBotSettingsRepository()->findProvider($defaultProviderId) : null;
                    if ($providerRow === null || (int) ($providerRow['status'] ?? 0) !== 1) {
                        $this->respond(false, [], 'Provider padrão não encontrado ou inativo.', 422);
                        return;
                    }
                }
                $this->antiBotSettingsRepository()->saveGlobal([
                    'provider' => $provider,
                    'default_provider_id' => $defaultProviderId,
                ]);
                $this->auditLog('UPDATE_ANTIBOT_SETTINGS', 'shz_antibot_settings', 1, $current, [
                    'provider' => $provider,
                    'default_provider_id' => $provider === 'configured' ? $defaultProviderId : null,
                ]);

                $this->respond(true, $this->antiBotSettingsRepository()->configuration(), 'Padrão anti-bot atualizado.');
                return;
            }

            if ($action === 'save_provider') {
                $id = isset($body['id']) ? (int) $body['id'] : 0;
                $provider = trim((string) ($body['provider'] ?? 'turnstile'));
                if (!in_array($provider, ['recaptcha', 'turnstile'], true)) {
                    $this->respond(false, [], 'Tipo de provedor inválido.', 422);
                    return;
                }
                if (trim((string) ($body['name'] ?? '')) === '') {
                    $this->respond(false, [], 'Informe o nome do provider.', 422);
                    return;
                }
                if (trim((string) ($body['site_key'] ?? '')) === '') {
                    $this->respond(false, [], 'Informe a site key do provider.', 422);
                    return;
                }
                $providerSettings = is_array($body['settings'] ?? null) ? $body['settings'] : [];
                if ($provider === 'recaptcha' && trim((string) ($providerSettings['project_id'] ?? '')) === '') {
                    $this->respond(false, [], 'Informe o Project ID do Google Cloud para reCAPTCHA Enterprise.', 422);
                    return;
                }
                $failMode = trim((string) ($body['fail_mode'] ?? 'fail_closed'));
                if (!in_array($failMode, ['fail_open', 'fail_closed'], true)) {
                    $this->respond(false, [], 'Modo de falha inválido.', 422);
                    return;
                }

                $old = $id > 0 ? $this->antiBotSettingsRepository()->findProvider($id) : null;
                $savedId = $this->antiBotSettingsRepository()->saveProvider([
                    'id' => $id,
                    'name' => $body['name'] ?? '',
                    'provider' => $provider,
                    'site_key' => $body['site_key'] ?? '',
                    'secret_key' => $body['secret_key'] ?? '',
                    'clear_secret' => !empty($body['clear_secret']),
                    'allowed_hostnames' => $body['allowed_hostnames'] ?? [],
                    'fail_mode' => $failMode,
                    'enabled_surfaces' => $body['enabled_surfaces'] ?? ['public_boleto_portal'],
                    'settings' => is_array($body['settings'] ?? null) ? $body['settings'] : [],
                    'status' => !empty($body['status']),
                ]);

                $this->auditLog($id > 0 ? 'UPDATE_ANTIBOT_PROVIDER' : 'CREATE_ANTIBOT_PROVIDER', 'shz_antibot_providers', $savedId, $old ?? [], [
                    'name' => $body['name'] ?? '',
                    'provider' => $provider,
                    'site_key_configured' => trim((string) ($body['site_key'] ?? '')) !== '',
                    'secret_changed' => trim((string) ($body['secret_key'] ?? '')) !== '' || !empty($body['clear_secret']),
                    'allowed_hostnames' => $body['allowed_hostnames'] ?? [],
                    'fail_mode' => $failMode,
                    'enabled_surfaces' => $body['enabled_surfaces'] ?? ['public_boleto_portal'],
                    'settings' => is_array($body['settings'] ?? null) ? [
                        'project_id' => $body['settings']['project_id'] ?? '',
                        'credential_mode' => $body['settings']['credential_mode'] ?? '',
                        'expected_action' => $body['settings']['expected_action'] ?? '',
                        'min_score' => $body['settings']['min_score'] ?? null,
                    ] : [],
                    'status' => !empty($body['status']) ? 1 : 0,
                ]);

                $this->respond(true, $this->antiBotSettingsRepository()->configuration(), 'Provider anti-bot salvo.');
                return;
            }

            if ($action === 'delete_provider') {
                $id = (int) ($body['id'] ?? 0);
                if ($id <= 0) {
                    $this->respond(false, [], 'Provider inválido.', 422);
                    return;
                }
                $old = $this->antiBotSettingsRepository()->findProvider($id);
                if ($old === null) {
                    $this->respond(false, [], 'Provider não encontrado.', 404);
                    return;
                }
                $this->antiBotSettingsRepository()->deleteProvider($id);
                $this->auditLog('DELETE_ANTIBOT_PROVIDER', 'shz_antibot_providers', $id, $old, []);

                $this->respond(true, $this->antiBotSettingsRepository()->configuration(), 'Provider removido.');
                return;
            }

            $this->respond(false, [], 'Ação anti-bot inválida.', 422);
        } catch (Throwable $exception) {
            Logger::write('SHZ anti-bot settings save failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar a configuração anti-bot.', 500);
        }
    }

    public function privacyNoticesList(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        try {
            $service = new PrivacyNoticeService();
            $migrationReady = $this->privacyNoticeRepository()->tableExists();
            $tenantId = max(0, (int) ($_GET['tenant_id'] ?? 0));

            $data = [
                'migration_ready' => $migrationReady,
                'global' => $service->globalNotice(),
                'tenant_override' => $tenantId > 0 ? $service->tenantOverride($tenantId) : null,
                'tenants' => $this->privacyNoticeRepository()->listTenants(),
                'placeholders' => [
                    '{tenant_name}',
                    '{tenant_document}',
                    '{tenant_city_uf}',
                    '{tenant_contact_email}',
                    '{tenant_site}',
                    '{privacy_url}',
                    '{updated_at}',
                ],
            ];

            $this->respond(true, $data, 'Modelos LGPD carregados.');
        } catch (Throwable $exception) {
            Logger::write('Privacy notices list failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar os modelos de LGPD.', 500);
        }
    }

    public function privacyNoticesSave(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body = $this->jsonBody();
        $scope = trim((string) ($body['scope'] ?? 'global'));
        $tenantId = (int) ($body['tenant_id'] ?? 0);
        $title = trim((string) ($body['title'] ?? ''));
        $bodyHtml = trim((string) ($body['body_html'] ?? ''));
        $status = isset($body['status']) ? (int) (bool) $body['status'] : 1;

        if (!in_array($scope, ['global', 'tenant'], true)) {
            $this->respond(false, [], 'Escopo inválido para o modelo LGPD.', 422);
            return;
        }

        if ($scope === 'tenant' && $tenantId <= 0) {
            $this->respond(false, [], 'Selecione um sindicato para salvar uma exceção.', 422);
            return;
        }

        if ($title === '' || mb_strlen($title) > 160) {
            $this->respond(false, [], 'Informe um título com até 160 caracteres.', 422);
            return;
        }

        if ($bodyHtml === '') {
            $this->respond(false, [], 'Informe o conteúdo do aviso LGPD.', 422);
            return;
        }

        try {
            $service = new PrivacyNoticeService();
            if (!$this->privacyNoticeRepository()->tableExists()) {
                $this->respond(false, [], 'Migração 079 de modelos LGPD ainda não aplicada.', 422);
                return;
            }

            if ($scope === 'tenant' && !$this->privacyNoticeRepository()->tenantExists($tenantId)) {
                $this->respond(false, [], 'Sindicato não encontrado.', 404);
                return;
            }

            $bodyHtml = $service->sanitizeBodyHtml($bodyHtml);
            $resolvedTenantId = $scope === 'tenant' ? $tenantId : null;
            $current = $this->privacyNoticeRepository()->current($scope, $resolvedTenantId);
            $id = $this->privacyNoticeRepository()->upsert(
                $scope,
                $resolvedTenantId,
                $title,
                $bodyHtml,
                $status,
                (int) ($user['id'] ?? 0)
            );

            $this->auditLog('UPDATE', 'privacy_notice_templates', $id, $current ?? [], [
                'scope' => $scope,
                'tenant_id' => $scope === 'tenant' ? $tenantId : null,
                'title' => $title,
                'status' => $status,
            ]);

            $this->respond(true, ['id' => $id], $scope === 'tenant' ? 'Exceção LGPD salva.' : 'Modelo global LGPD salvo.');
        } catch (Throwable $exception) {
            Logger::write('Privacy notice save failed', 'ERROR', [
                'scope' => $scope,
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar o modelo LGPD.', 500);
        }
    }

    public function privacyNoticesDelete(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $tenantId = (int) ($_GET['tenant_id'] ?? 0);
        if ($tenantId <= 0) {
            $body = $this->jsonBody();
            $tenantId = (int) ($body['tenant_id'] ?? 0);
        }

        if ($tenantId <= 0) {
            $this->respond(false, [], 'Selecione um sindicato para restaurar o padrão global.', 422);
            return;
        }

        try {
            if (!$this->privacyNoticeRepository()->tableExists()) {
                $this->respond(false, [], 'Migração 079 de modelos LGPD ainda não aplicada.', 422);
                return;
            }

            $current = $this->privacyNoticeRepository()->current('tenant', $tenantId);
            if ($current === null) {
                $this->respond(true, [], 'Este sindicato já usa o modelo global.');
                return;
            }

            $this->privacyNoticeRepository()->deleteTenantOverride($tenantId);

            $this->auditLog('DELETE', 'privacy_notice_templates', (int) ($current['id'] ?? 0), $current, [
                'tenant_id' => $tenantId,
                'restored_to_global' => true,
            ]);

            $this->respond(true, [], 'Exceção removida. O sindicato volta a usar o modelo global.');
        } catch (Throwable $exception) {
            Logger::write('Privacy notice delete failed', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível restaurar o modelo global.', 500);
        }
    }

    private function privacyNoticeRepository(): ShzPrivacyNoticeRepository
    {
        if ($this->privacyNoticeRepository === null) {
            $this->privacyNoticeRepository = new ShzPrivacyNoticeRepository();
        }

        return $this->privacyNoticeRepository;
    }

    private function publicBoletoPortalRepository(): PublicBoletoPortalRepository
    {
        if ($this->publicBoletoPortalRepository === null) {
            $this->publicBoletoPortalRepository = new PublicBoletoPortalRepository();
        }

        return $this->publicBoletoPortalRepository;
    }

    private function antiBotSettingsRepository(): ShzAntiBotSettingsRepository
    {
        if ($this->antiBotSettingsRepository === null) {
            $this->antiBotSettingsRepository = new ShzAntiBotSettingsRepository();
        }

        return $this->antiBotSettingsRepository;
    }

    private function tenantUiPreferencesRepository(): TenantUiPreferencesRepository
    {
        if ($this->tenantUiPreferencesRepository === null) {
            $this->tenantUiPreferencesRepository = new TenantUiPreferencesRepository();
        }

        return $this->tenantUiPreferencesRepository;
    }

    private function dashboardRepository(): ShzDashboardRepository
    {
        if ($this->dashboardRepository === null) {
            $this->dashboardRepository = new ShzDashboardRepository();
        }

        return $this->dashboardRepository;
    }

    public function providerSettingsPage(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_provider_settings.php', [
            'title' => 'Integrações Bancárias — Providers',
            'user'  => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    #[OA\Get(
        path: '/admin/shz/api/provider-settings',
        operationId: 'shzProviderSettingsList',
        summary: 'Lista configuracoes de providers bancarios habilitados na plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Providers retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function providerSettingsList(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        try {
            $rows = $this->providerSettingsRepository()->list();
        } catch (Throwable $exception) {
            Logger::write('Provider settings list failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar os providers bancários.', 500);
            return;
        }

        $this->respond(true, $rows, 'Providers carregados.');
    }

    #[OA\Post(
        path: '/admin/shz/api/provider-settings',
        operationId: 'shzProviderSettingsUpdate',
        summary: 'Salvar configuracoes de um provider bancario (enable/disable, portal_url, docs_url)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['provider'],
                properties: [
                    new OA\Property(property: 'provider',     type: 'string'),
                    new OA\Property(property: 'enabled',      type: 'boolean'),
                    new OA\Property(property: 'portal_url',   type: 'string', nullable: true),
                    new OA\Property(property: 'portal_label', type: 'string', nullable: true),
                    new OA\Property(property: 'docs_url',     type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Provider salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function providerSettingsUpdate(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body        = $this->jsonBody();
        $provider    = trim((string) ($body['provider']    ?? ''));
        $enabled     = isset($body['enabled']) ? (int) (bool) $body['enabled'] : null;
        $portalUrl   = $this->nullIfEmpty(trim((string) ($body['portal_url']   ?? '')));
        $portalLabel = $this->nullIfEmpty(trim((string) ($body['portal_label'] ?? '')));
        $docsUrl     = $this->nullIfEmpty(trim((string) ($body['docs_url']     ?? '')));
        $certificateMode = trim((string) ($body['certificate_mode'] ?? 'tenant'));
        $certificateNotes = $this->nullIfEmpty(trim((string) ($body['partner_certificate_notes'] ?? '')));

        $allowed = BankProviderRegistry::apiProviders();
        if (!in_array($provider, $allowed, true)) {
            $this->respond(false, [], 'Provider inválido.', 422);
            return;
        }

        if (!in_array($certificateMode, ['tenant', 'partner_with_tenant_fallback'], true)) {
            $this->respond(false, [], 'Modo de certificado inválido.', 422);
            return;
        }

        try {
            $hasCertificateColumns = $this->providerSettingsRepository()->hasPartnerCertificateColumns();
            $current = $this->providerSettingsRepository()->find($provider);

            if ($current === null) {
                $this->respond(false, [], 'Provider não encontrado.', 404);
                return;
            }

            $nextEnabled = $enabled ?? (int) ($current['enabled'] ?? 0);
            $this->providerSettingsRepository()->update(
                $provider,
                $nextEnabled,
                $portalUrl,
                $portalLabel,
                $docsUrl,
                $certificateMode,
                $certificateNotes
            );

            $this->auditLog('UPDATE', 'provider_settings', 0, $current, [
                'provider'                  => $provider,
                'enabled'                   => $nextEnabled,
                'portal_url'                => $portalUrl,
                'portal_label'              => $portalLabel,
                'docs_url'                  => $docsUrl,
                'certificate_mode'          => $hasCertificateColumns ? $certificateMode : 'tenant',
                'partner_certificate_notes' => $hasCertificateColumns ? $certificateNotes : null,
            ]);

            $this->respond(true, [], $nextEnabled ? 'Provider habilitado.' : 'Provider desabilitado.');
        } catch (Throwable $exception) {
            Logger::write('Provider settings update failed', 'ERROR', [
                'provider' => $provider,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível atualizar o provider bancário.', 500);
        }
    }

    #[OA\Post(
        path: '/admin/shz/api/provider-settings/certificate',
        operationId: 'shzProviderSettingsUploadCertificate',
        summary: 'Upload de certificado global de parceria para provider bancario',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['provider', 'certificate'],
                    properties: [
                        new OA\Property(property: 'provider', type: 'string'),
                        new OA\Property(property: 'certificate', type: 'string', format: 'binary'),
                        new OA\Property(property: 'certificate_password', type: 'string', nullable: true),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Certificado salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Provider, formato ou migration invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function providerSettingsUploadCertificate(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $provider = trim((string) ($_POST['provider'] ?? ''));
        $password = (string) ($_POST['certificate_password'] ?? '');

        if (!in_array($provider, BankProviderRegistry::apiProviders(), true)) {
            $this->respond(false, [], 'Provider inválido.', 422);
            return;
        }

        if (empty($_FILES['certificate']) || (int) ($_FILES['certificate']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->respond(false, [], 'Arquivo de certificado é obrigatório.', 422);
            return;
        }

        $upload = $_FILES['certificate'];
        $originalName = (string) ($upload['name'] ?? '');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($extension, ['pem', 'p12'], true)) {
            $this->respond(false, [], 'Apenas certificados .pem ou .p12 são aceitos.', 422);
            return;
        }

        $tmpPath = (string) ($upload['tmp_name'] ?? '');
        if (!is_uploaded_file($tmpPath)) {
            $this->respond(false, [], 'Arquivo de certificado inválido.', 422);
            return;
        }

        try {
            if (!$this->providerSettingsRepository()->hasPartnerCertificateColumns()) {
                $this->respond(false, [], 'Migração de certificado de parceria ainda não aplicada.', 422);
                return;
            }

            $certDir = BASE_PATH . "/storage/certs/provider-partners/{$provider}";
            if (!is_dir($certDir) && !mkdir($certDir, 0700, true)) {
                throw new RuntimeException('Não foi possível criar o diretório do certificado de parceria.');
            }

            if ($extension === 'p12') {
                $content = file_get_contents($tmpPath);
                if ($content === false) {
                    throw new RuntimeException('Não foi possível ler o arquivo .p12.');
                }

                $certs = [];
                if (!openssl_pkcs12_read($content, $certs, $password)) {
                    $this->respond(false, [], 'Senha do certificado .p12 incorreta ou arquivo inválido.', 422);
                    return;
                }

                $certForParse = (string) ($certs['cert'] ?? '');
                file_put_contents($certDir . '/cert.pem', $certForParse);
                file_put_contents($certDir . '/key.pem', (string) ($certs['pkey'] ?? ''));
            } else {
                $certForParse = (string) file_get_contents($tmpPath);
                if ($certForParse === '') {
                    throw new RuntimeException('Não foi possível ler o arquivo .pem.');
                }

                file_put_contents($certDir . '/cert.pem', $certForParse);
                if (!is_file($certDir . '/key.pem')) {
                    file_put_contents($certDir . '/key.pem', '');
                }
            }

            chmod($certDir . '/cert.pem', 0600);
            chmod($certDir . '/key.pem', 0600);

            $expiresAt = null;
            $parsed = openssl_x509_parse($certForParse);
            if (is_array($parsed) && isset($parsed['validTo_time_t'])) {
                $expiresAt = date('Y-m-d H:i:s', (int) $parsed['validTo_time_t']);
            }

            $relativePath = "certs/provider-partners/{$provider}/cert.pem";
            $credential = new CredentialService();
            $passwordEnc = $password !== '' ? $credential->encrypt($password) : null;

            $this->providerSettingsRepository()->updatePartnerCertificate(
                $provider,
                $relativePath,
                $passwordEnc,
                $expiresAt,
                (int) $user->id
            );

            $this->auditLog('UPLOAD_PARTNER_CERTIFICATE', 'provider_settings', 0, [], [
                'provider' => $provider,
                'expires_at' => $expiresAt,
            ]);

            Logger::write('Certificado de parceria bancária enviado', 'INFO', [
                'provider' => $provider,
                'expires_at' => $expiresAt,
                'uploaded_by' => $user->id,
            ], 'shz');

            $this->respond(true, [
                'certificate_expires_at' => $expiresAt,
            ], 'Certificado de parceria salvo. O certificado do tenant será fallback quando necessário.');
        } catch (Throwable $exception) {
            Logger::write('Provider partner certificate upload failed', 'ERROR', [
                'provider' => $provider,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível processar o certificado de parceria.', 500);
        }
    }

    private function providerSettingsRepository(): ShzProviderSettingsRepository
    {
        if ($this->providerSettingsRepository === null) {
            $this->providerSettingsRepository = new ShzProviderSettingsRepository();
        }

        return $this->providerSettingsRepository;
    }

    private function visualCatalogRepository(): ShzVisualCatalogRepository
    {
        if ($this->visualCatalogRepository === null) {
            $this->visualCatalogRepository = new ShzVisualCatalogRepository();
        }

        return $this->visualCatalogRepository;
    }

    #[OA\Get(
        path: '/admin/shz/api/bank-logos',
        operationId: 'shzBankLogosList',
        summary: 'Lista logos de bancos cadastrados na plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Logos de bancos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankLogosList(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        try {
            $this->respond(true, $this->visualCatalogRepository()->listBankLogos(), 'Logos bancárias carregadas.');
        } catch (Throwable $exception) {
            Logger::write('Bank logo catalog list failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');

            $fallback = [
                ['febraban_code' => '001', 'bank_name' => 'Banco do Brasil', 'logo_path' => BankProviderRegistry::defaultLogoPath('001'), 'status' => 1],
                ['febraban_code' => '104', 'bank_name' => 'Caixa Econômica Federal', 'logo_path' => BankProviderRegistry::defaultLogoPath('104'), 'status' => 1],
                ['febraban_code' => '756', 'bank_name' => 'Sicoob', 'logo_path' => BankProviderRegistry::defaultLogoPath('756'), 'status' => 1],
            ];

            $this->respond(true, $fallback, 'Catálogo físico de logos ainda não migrado; exibindo fallback técnico.');
        }
    }

    #[OA\Put(
        path: '/admin/shz/api/bank-logos',
        operationId: 'shzBankLogosUpdate',
        summary: 'Atualizar logo de um banco (upload multipart/form-data)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    properties: [
                        new OA\Property(property: 'logo', type: 'string', format: 'binary'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Logo atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankLogosUpdate(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body = $this->jsonBody();
        $febraban = str_pad(preg_replace('/\D+/', '', (string) ($body['febraban_code'] ?? '')) ?? '', 3, '0', STR_PAD_LEFT);
        $bankName = trim((string) ($body['bank_name'] ?? ''));
        $logoPath = $this->nullIfEmpty(trim((string) ($body['logo_path'] ?? '')));
        $status = isset($body['status']) ? (int) (bool) $body['status'] : 1;

        if (!preg_match('/^\d{3}$/', $febraban) || $bankName === '') {
            $this->respond(false, [], 'FEBRABAN com 3 dígitos e nome do banco são obrigatórios.', 422);
            return;
        }

        if (!$this->isValidBankLogoPath($logoPath)) {
            $this->respond(false, [], 'Logo deve apontar para arquivo em /assets/img/banks/ com extensão SVG, PNG, JPG, JPEG ou WEBP.', 422);
            return;
        }

        $old = [];

        try {
            $old = $this->visualCatalogRepository()->findBankLogo($febraban);
            $this->visualCatalogRepository()->upsertBankLogo($febraban, $bankName, $logoPath, $status);
        } catch (Throwable $exception) {
            Logger::write('Bank logo catalog update failed', 'ERROR', [
                'febraban_code' => $febraban,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar a logo bancária.', 500);
            return;
        }

        $this->auditLog('UPDATE', 'bank_logo_catalog', null, $old, [
            'febraban_code' => $febraban,
            'bank_name' => $bankName,
            'logo_path' => $logoPath,
            'status' => $status,
        ]);

        $this->respond(true, [], 'Logo bancária salva.');
    }

    #[OA\Get(
        path: '/admin/shz/api/boleto-templates',
        operationId: 'shzBoletoTemplatesList',
        summary: 'Lista templates de boleto para impressao disponíveis na plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Templates de boleto retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoTemplatesList(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        try {
            $this->respond(true, $this->visualCatalogRepository()->listBoletoTemplates(), 'Templates de boleto carregados.');
        } catch (Throwable $exception) {
            Logger::write('Boleto templates list failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar templates de boleto.', 500);
        }
    }

    #[OA\Put(
        path: '/admin/shz/api/boleto-templates',
        operationId: 'shzBoletoTemplatesUpdate',
        summary: 'Definir template de boleto padrao da plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Template de boleto atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function boletoTemplatesUpdate(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body = $this->jsonBody();
        $templateKey = preg_replace('/[^a-z0-9_\-]/i', '', (string) ($body['template_key'] ?? ''));
        $name = trim((string) ($body['name'] ?? ''));
        $description = $this->nullIfEmpty(trim((string) ($body['description'] ?? '')));
        $status = isset($body['status']) ? (int) (bool) $body['status'] : 1;
        $isDefault = isset($body['is_default']) ? (int) (bool) $body['is_default'] : 0;

        if ($templateKey === '' || $name === '') {
            $this->respond(false, [], 'Template e nome são obrigatórios.', 422);
            return;
        }

        $physicalPath = dirname(__DIR__, 2) . '/views/boletos/templates/' . $templateKey . '.php';
        if (!is_file($physicalPath)) {
            $this->respond(false, [], 'Arquivo físico do template não existe em views/boletos/templates/.', 422);
            return;
        }

        try {
            $this->visualCatalogRepository()->upsertBoletoTemplate(
                $templateKey,
                $name,
                $description,
                'views/boletos/templates/' . $templateKey . '.php',
                $isDefault,
                $status
            );
        } catch (Throwable $exception) {
            Logger::write('Boleto template update failed', 'ERROR', [
                'template_key' => $templateKey,
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível salvar o template de boleto.', 500);
            return;
        }

        $this->auditLog('UPDATE', 'boleto_print_templates', null, [], [
            'template_key' => $templateKey,
            'name' => $name,
            'status' => $status,
            'is_default' => $isDefault,
        ]);

        $this->respond(true, [], 'Template de boleto salvo.');
    }

    private function nullIfEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function jsonBody(): array
    {
        $decoded = json_decode(file_get_contents('php://input') ?: '[]', true);

        return is_array($decoded) ? $decoded : [];
    }

    private function normalizeTenantFeatures(array $features): array
    {
        $allowed = array_unique(array_merge(
            self::TENANT_PRODUCT_FEATURES,
            ...array_values(self::TENANT_FEATURE_DEPENDENCIES)
        ));

        $normalized = [];
        foreach ($features as $feature) {
            $feature = trim((string) $feature);
            if ($feature !== '' && in_array($feature, $allowed, true)) {
                $normalized[] = $feature;
            }
        }

        $normalized = array_values(array_unique($normalized));
        $changed = true;

        while ($changed) {
            $changed = false;
            foreach ($normalized as $feature) {
                foreach (self::TENANT_FEATURE_DEPENDENCIES[$feature] ?? [] as $dependency) {
                    if (!in_array($dependency, $normalized, true)) {
                        $normalized[] = $dependency;
                        $changed = true;
                    }
                }
            }
        }

        return array_values(array_unique($normalized));
    }

    private function isValidBankLogoPath(?string $logoPath): bool
    {
        if ($logoPath === null) {
            return true;
        }

        if (!preg_match('#^/assets/img/banks/[a-z0-9._/-]+\.(svg|png|jpe?g|webp)$#i', $logoPath)) {
            return false;
        }

        if (str_contains($logoPath, '..')) {
            return false;
        }

        return is_file(dirname(__DIR__, 2) . '/public' . $logoPath);
    }

    // -----------------------------------------------------------------------
    // SMTP global SHZ (Fase 31A)
    // -----------------------------------------------------------------------

    public function smtpPage(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS);

        if ($user === null) {
            return;
        }

        $this->render('pages/shz_email.php', [
            'title' => 'E-mail (SMTP) — SHZ Master',
            'user'  => $user,
            'panel' => 'shz',
            'theme' => 'dark',
        ]);
    }

    public function getSmtp(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $data = (new \App\Repositories\ShzSmtpRepository())->formData();

        $this->respond(true, $data, '');
    }

    public function saveSmtp(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body = $this->jsonBody();

        $host      = trim((string) ($body['smtp_host'] ?? ''));
        $port      = (int) ($body['smtp_port'] ?? 587);
        $enc       = trim((string) ($body['smtp_encryption'] ?? 'tls'));
        $smtpUser  = trim((string) ($body['smtp_user'] ?? ''));
        $password  = (string) ($body['smtp_password'] ?? '');
        $fromEmail = trim((string) ($body['smtp_from_email'] ?? ''));
        $fromName  = trim((string) ($body['smtp_from_name'] ?? 'SindG'));

        if ($host === '') {
            $this->respond(false, [], 'Informe o servidor SMTP.', 422);
            return;
        }

        if ($port < 1 || $port > 65535) {
            $this->respond(false, [], 'Porta SMTP inválida (1–65535).', 422);
            return;
        }

        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) {
            $this->respond(false, [], 'Tipo de criptografia inválido.', 422);
            return;
        }

        if ($smtpUser === '') {
            $this->respond(false, [], 'Informe o usuário SMTP.', 422);
            return;
        }

        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $this->respond(false, [], 'Informe um e-mail remetente válido.', 422);
            return;
        }

        $repo    = new \App\Repositories\ShzSmtpRepository();
        $current = $repo->formData();

        try {
            $repo->save([
                'smtp_host'        => $host,
                'smtp_port'        => $port,
                'smtp_encryption'  => $enc,
                'smtp_user'        => $smtpUser,
                'smtp_password'    => $password,
                'smtp_from_email'  => $fromEmail,
                'smtp_from_name'   => $fromName !== '' ? $fromName : 'SindG',
            ]);

            $this->auditLog('UPDATE', 'shz_smtp_settings', null, $current, [
                'smtp_host'       => $host,
                'smtp_port'       => $port,
                'smtp_encryption' => $enc,
                'smtp_user'       => $smtpUser,
                'smtp_from_email' => $fromEmail,
                'smtp_from_name'  => $fromName,
            ]);

            $this->respond(true, [], 'Configurações de e-mail salvas.');
        } catch (\Throwable $e) {
            Logger::write('SHZ SMTP save failed', 'ERROR', ['error' => $e->getMessage()], 'shz');
            $this->respond(false, [], 'Não foi possível salvar as configurações de e-mail.', 500);
        }
    }

    public function testSmtp(): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null) {
            return;
        }

        $body = $this->jsonBody();

        $host     = trim((string) ($body['smtp_host'] ?? ''));
        $port     = (int) ($body['smtp_port'] ?? 587);
        $enc      = trim((string) ($body['smtp_encryption'] ?? 'tls'));
        $smtpUser = trim((string) ($body['smtp_user'] ?? ''));

        if ($host === '' || $smtpUser === '') {
            $this->respond(false, [], 'Preencha ao menos host e usuário SMTP antes de testar.', 422);
            return;
        }

        $plainPassword = (string) ($body['smtp_password'] ?? '');

        if ($plainPassword === '') {
            $saved         = (new \App\Repositories\ShzSmtpRepository())->settings();
            $plainPassword = (string) ($saved['smtp_password'] ?? '');
        }

        if ($plainPassword === '') {
            $this->respond(false, [], 'Informe a senha SMTP para testar a conexão.', 422);
            return;
        }

        $passwordEnc = (new \App\Security\CredentialService())->encrypt($plainPassword);

        $smtpSettings = [
            'smtp_host'        => $host,
            'smtp_port'        => $port,
            'encryption'       => $enc,
            'smtp_username'    => $smtpUser,
            'smtp_password_enc' => $passwordEnc,
            'from_email'       => trim((string) ($body['smtp_from_email'] ?? $smtpUser)),
            'from_name'        => 'SindG',
            'auth_required'    => 1,
            'enabled'          => 1,
        ];

        try {
            $message = (new \App\Services\SmtpMailerService($smtpSettings))->testConnection();

            (new \App\Repositories\ShzSmtpRepository())->updateTestStatus('success', $message);

            $this->respond(true, ['message' => $message], $message);
        } catch (\Throwable $e) {
            $friendly = \App\Services\SmtpMailerService::friendlyError($e);

            (new \App\Repositories\ShzSmtpRepository())->updateTestStatus('error', $friendly);

            $this->respond(false, ['message' => $friendly], $friendly, 422);
        }
    }
}
