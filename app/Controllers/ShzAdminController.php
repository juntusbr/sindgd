<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Core\Session;
use App\Models\User;
use App\Security\Permissions;
use App\Security\Roles;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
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

        $pdo = Database::getInstance()->getConnection();

        Router::json([
            'success' => true,
            'data' => [
                'cards' => [
                    'sindicatos_ativos' => $this->count($pdo, 'tenants', 'status = 1'),
                    'usuarios_ativos' => $this->count($pdo, 'users', 'status = 1'),
                    'modulos_ativos' => $this->countActiveFeatures($pdo),
                    'sindicatos_suspensos' => $this->count($pdo, 'tenants', 'status = 0'),
                ],
                'server' => [
                    'php' => PHP_VERSION,
                    'database' => 'online',
                    'environment' => 'produção',
                ],
                'sindicato_growth' => [
                    'labels' => $this->growthSeriesLabels(),
                    'values' => $this->growthSeriesValues($pdo),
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
                required: ['name', 'cnpj', 'subdominio', 'admin_name', 'admin_email', 'admin_password'],
                properties: [
                    new OA\Property(property: 'name',           type: 'string'),
                    new OA\Property(property: 'cnpj',           type: 'string'),
                    new OA\Property(property: 'subdominio',     type: 'string'),
                    new OA\Property(property: 'admin_name',     type: 'string'),
                    new OA\Property(property: 'admin_email',    type: 'string', format: 'email'),
                    new OA\Property(property: 'admin_password', type: 'string'),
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
        ]
    )]
    public function sindicatosStore(): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::SHZ_TENANTS_VIEW, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $cnpj = Cnpj::normalize((string) ($payload['cnpj'] ?? ''));
        $subdomain = trim((string) ($payload['subdominio'] ?? ''));
        $adminName = trim((string) ($payload['admin_name'] ?? ''));
        $adminEmail = trim((string) ($payload['admin_email'] ?? ''));
        $adminPassword = (string) ($payload['admin_password'] ?? '');
        $maxUsers = $this->nullablePositiveLimit(array_key_exists('max_users', $payload) ? $payload['max_users'] : 10);
        $maxCompanies = $this->nullablePositiveLimit(array_key_exists('max_companies', $payload) ? $payload['max_companies'] : 100);
        $features = $payload['features'] ?? [];

        if ($name === '' || $cnpj === '' || $subdomain === '' || $adminName === '' || $adminEmail === '' || $adminPassword === '') {
            $this->respond(false, [], 'Preencha todos os campos obrigatórios para criar o sindicato.', 422);
            return;
        }

        if (!Cnpj::validate($cnpj)) {
            $this->respond(false, [], 'CNPJ do sindicato inválido.', 422);
            return;
        }

        if (!is_array($features)) {
            $features = [];
        }

        $features = $this->normalizeTenantFeatures($features);
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $tenantStatement = $pdo->prepare(
                'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
                 VALUES (:uuid, :name, :cnpj, :subdominio, 1, :features)'
            );
            $tenantStatement->execute([
                'uuid' => $this->uuidV4(),
                'name' => $name,
                'cnpj' => $cnpj,
                'subdominio' => $subdomain,
                'features' => json_encode($features, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $tenantId = (int) $pdo->lastInsertId();

            $adminStatement = $pdo->prepare(
                'INSERT INTO users (tenant_id, name, email, password, role, status)
                 VALUES (:tenant_id, :name, :email, :password, :role, 1)'
            );
            $adminStatement->execute([
                'tenant_id' => $tenantId,
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => password_hash($adminPassword, PASSWORD_DEFAULT),
                'role' => Roles::ADMIN_SINDICATO,
            ]);
            $adminUserId = (int) $pdo->lastInsertId();

            $limitsStatement = $pdo->prepare(
                'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
                 VALUES (:tenant_id, :max_users, :max_companies, NULL)'
            );
            $limitsStatement->execute([
                'tenant_id' => $tenantId,
                'max_users' => $maxUsers,
                'max_companies' => $maxCompanies,
            ]);

            $regimeStatement = $pdo->prepare(
                'INSERT INTO regimes (tenant_id, name) VALUES (:tenant_id, :name)'
            );
            foreach (['Simples Nacional', 'Indefinido'] as $regime) {
                $regimeStatement->execute(['tenant_id' => $tenantId, 'name' => $regime]);
            }

            $sizeStatement = $pdo->prepare(
                'INSERT INTO company_sizes (tenant_id, acronym, name) VALUES (:tenant_id, :acronym, :name)'
            );
            foreach ([
                ['acronym' => 'MEI',    'name' => 'Microempreendedor Individual'],
                ['acronym' => 'ME',     'name' => 'Microempresa'],
                ['acronym' => 'EPP',    'name' => 'Empresa de Pequeno Porte'],
                ['acronym' => 'DEMAIS', 'name' => 'Demais'],
                ['acronym' => 'INDEF',  'name' => 'Indefinido'],
            ] as $size) {
                $sizeStatement->execute(['tenant_id' => $tenantId] + $size);
            }

            $bankStatement = $pdo->prepare(
                'INSERT INTO banks (tenant_id, code_febraban, name, logo_path) VALUES (:tenant_id, :code_febraban, :name, :logo_path)'
            );
            foreach ([
                ['code_febraban' => BankProviderRegistry::FEBRABAN_BB,     'name' => 'Banco do Brasil S.A.'],
                ['code_febraban' => BankProviderRegistry::FEBRABAN_SICOOB, 'name' => 'Banco Cooperativo Sicoob S.A.'],
            ] as $bank) {
                $logoPath = BankProviderRegistry::defaultLogoPath($bank['code_febraban']);
                $bankStatement->execute(['tenant_id' => $tenantId, 'logo_path' => ($logoPath !== '' ? $logoPath : null)] + $bank);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            $this->respond(false, [], (string) $exception->getCode() === '23000'
                ? 'CNPJ, subdomínio ou e-mail já cadastrado.'
                : 'Não foi possível criar o sindicato.', 422);
            return;
        }

        $this->auditLog('CREATE', 'tenants', $tenantId, [], [
            'name' => $name,
            'cnpj' => $cnpj,
            'subdominio' => $subdomain,
            'status' => 1,
            'features' => $features,
            'max_users' => $maxUsers,
            'max_companies' => $maxCompanies,
            'admin_user_id' => $adminUserId ?? null,
        ], $tenantId);

        $this->respond(true, [
            'tenant_id' => $tenantId,
        ], 'Sindicato criado com sucesso.', 201);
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
    public function sindicatoDetailsUsers(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, email, role, status
             FROM users
             WHERE tenant_id = :tenant_id
               AND role <> :role_super_admin
             ORDER BY id DESC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'role_super_admin' => Roles::SUPER_ADMIN,
        ]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Usuários do sindicato carregados.');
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
        ]
    )]
    public function sindicatoCreateUser(array $params): void
    {
        $actor = $this->requirePermission(Permissions::USERS_CREATE, true);

        if ($actor === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);

        if ($tenantId <= 0 || $this->findTenant($tenantId) === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        if (!$this->canManageTenantPermissions($actor, $tenantId)) {
            $this->forbid(true, 'Sem permissão para criar usuários neste tenant.');
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $role = $this->tenantUserRole((string) ($payload['role'] ?? Roles::OPERADOR_SINDICATO));
        $password = 'Sg' . strtoupper(bin2hex(random_bytes(2))) . '!' . (string) random_int(100, 999);

        if ($name === '' || $email === '') {
            $this->respond(false, [], 'Nome e e-mail são obrigatórios.', 422);
            return;
        }

        if ($role === null) {
            $this->respond(false, [], 'Perfil inválido para usuário do sindicato.', 422);
            return;
        }

        try {
            $user = new User([
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => $role,
                'status' => 1,
            ]);
            $user->save();

            $created = $user->toArray();
            $this->auditLog('CREATE', 'users', (int) ($created['id'] ?? 0), [], [
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => 1,
            ], $tenantId);

            unset($created['password']);
            $this->respond(true, [
                'user' => $created,
                'new_password' => $password,
            ], 'Usuário do sindicato criado com sucesso.', 201);
        } catch (Throwable $exception) {
            $isDuplicatedEmail = (string) $exception->getCode() === '23000';
            $this->respond(false, [], $isDuplicatedEmail ? 'E-mail já cadastrado.' : 'Não foi possível criar usuário do sindicato.', $isDuplicatedEmail ? 422 : 500);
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
        summary: 'Resetar senha de usuario de sindicato — retorna nova senha temporaria',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id',      in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'user_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Senha resetada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuario nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindicatoResetUserPassword(array $params): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $tenantId = $this->resolveTenantId($params);
        $userId = (int) ($params['user_id'] ?? ($_GET['user_id'] ?? 0));
        $targetUser = $this->findTenantUser($tenantId, $userId);

        if ($targetUser === null) {
            $this->respond(false, [], 'Usuário do sindicato não encontrado.', 404);
            return;
        }

        $password = 'Sg' . strtoupper(bin2hex(random_bytes(2))) . '!' . (string) random_int(100, 999);
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET password = :password WHERE id = :id'
        );
        $statement->execute([
            'id' => (int) $targetUser['id'],
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $this->auditLog('RESET_PASSWORD', 'users', (int) $targetUser['id'], [], [
            'id' => (int) $targetUser['id'],
            'email' => (string) $targetUser['email'],
        ], $tenantId);

        $this->respond(true, [
            'new_password' => $password,
            'user_name' => (string) $targetUser['name'],
        ], 'Senha resetada com sucesso.');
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

        $this->respond(true, [
            'max_users' => isset($limits['max_users']) && $limits['max_users'] !== null ? (int) $limits['max_users'] : null,
            'max_companies' => isset($limits['max_companies']) && $limits['max_companies'] !== null ? (int) $limits['max_companies'] : null,
            'subscription_expires_at' => (string) ($limits['subscription_expires_at'] ?? ''),
            'features' => $this->toArrayValue($tenant['features'] ?? []),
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
        ]
    )]
    public function sindicatoSaveLimitsFeatures(array $params): void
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

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $maxUsers = $this->nullablePositiveLimit(array_key_exists('max_users', $payload) ? $payload['max_users'] : 10);
        $maxCompanies = $this->nullablePositiveLimit(array_key_exists('max_companies', $payload) ? $payload['max_companies'] : 100);
        $subscription = $this->normalizeDateTimeOrNull($payload['subscription_expires_at'] ?? null);
        $features = $payload['features'] ?? [];

        if ($subscription === false) {
            $this->respond(false, [], 'Validade contratual inválida.', 422);
            return;
        }

        $features = $this->normalizeTenantFeatures(is_array($features) ? $features : []);

        $oldLimits = $this->tenantLimits($tenantId);
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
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

            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível salvar limites e módulos.', 500);
            return;
        }

        $this->auditLog('UPDATE', 'tenant_limits', $tenantId, [
            'features' => $this->toArrayValue($tenant['features'] ?? []),
            'limits' => $oldLimits,
        ], [
            'features' => $features,
            'max_users' => $maxUsers,
            'max_companies' => $maxCompanies,
            'subscription_expires_at' => $subscription,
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
            new OA\Response(response: 422, description: 'Acao invalida.',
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
        $tenant = $this->findTenant($tenantId);

        if ($tenant === null) {
            $this->respond(false, [], 'Sindicato não encontrado.', 404);
            return;
        }

        if ($action === 'impersonate') {
            if ((int) ($tenant['status'] ?? 0) !== 1) {
                $this->respond(false, [], 'Sindicato suspenso não pode ser impersonado.', 422);
                return;
            }

            $_SESSION['impersonation_original'] = [
                'tenant_id' => (int) ($user['tenant_id'] ?? 0),
                'tenant_name' => (string) ($user['tenant_name'] ?? ''),
                'features' => $user['features'] ?? [],
            ];
            $_SESSION['user']['permissions'] = $this->resolvedPermissionSlugs(
                (string) ($user['role'] ?? ''),
                (int) ($user['id'] ?? 0)
            );
            $_SESSION['impersonation'] = [
                'tenant_id' => (int) $tenant['id'],
                'tenant_name' => (string) $tenant['name'],
            ];
            $_SESSION['is_impersonating'] = true;
            $_SESSION['tenant_id'] = (int) $tenant['id'];
            $_SESSION['user']['tenant_id'] = (int) $tenant['id'];
            $_SESSION['user']['tenant_name'] = (string) $tenant['name'];
            $_SESSION['user']['features'] = $this->toArrayValue($tenant['features'] ?? []);
            $this->auditLog('IMPERSONATE_START', 'tenants', (int) $tenant['id'], [], [
                'tenant_name' => (string) $tenant['name'],
            ], (int) $tenant['id']);

            $this->respond(true, ['redirect' => '/app/dashboard/'], 'Modo suporte ativado.');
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
                required: ['tenant_id'],
                properties: [
                    new OA\Property(property: 'tenant_id', type: 'integer'),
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
            new OA\Response(response: 422, description: 'Tenant invalido ou suspenso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function impersonate(): void
    {
        Session::start();

        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null || (string) ($user['role'] ?? '') !== Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Apenas Super Admin pode iniciar modo suporte.');
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $tenantId = (int) ($payload['tenant_id'] ?? ($_POST['tenant_id'] ?? 0));

        if ($tenantId <= 0) {
            $this->respond(false, [], 'Tenant inválido para suporte.', 422);
            return;
        }

        $tenant = $this->findTenant($tenantId);

        if ($tenant === null || (int) ($tenant['status'] ?? 0) !== 1) {
            $this->respond(false, [], 'Tenant não encontrado ou inativo.', 404);
            return;
        }

        $_SESSION['impersonation_original'] = [
            'tenant_id' => (int) ($user['tenant_id'] ?? 0),
            'tenant_name' => (string) ($user['tenant_name'] ?? ''),
            'features' => $user['features'] ?? [],
        ];
        $_SESSION['user']['permissions'] = $this->resolvedPermissionSlugs(
            (string) ($user['role'] ?? ''),
            (int) ($user['id'] ?? 0)
        );
        $_SESSION['impersonation'] = [
            'tenant_id' => (int) $tenant['id'],
            'tenant_name' => (string) $tenant['name'],
        ];
        $_SESSION['is_impersonating'] = true;
        $_SESSION['tenant_id'] = (int) $tenant['id'];
        $_SESSION['user']['tenant_id'] = (int) $tenant['id'];
        $_SESSION['user']['tenant_name'] = (string) $tenant['name'];
        $_SESSION['user']['features'] = $this->toArrayValue($tenant['features'] ?? []);
        $this->auditLog('IMPERSONATE_START', 'tenants', (int) $tenant['id'], [], [
            'tenant_name' => (string) $tenant['name'],
        ], (int) $tenant['id']);

        $this->respond(true, [
            'redirect' => '/app/dashboard/',
            'tenant_name' => (string) $tenant['name'],
        ], 'Modo suporte ativado.');
    }

    #[OA\Post(
        path: '/admin/shz/stop-impersonate',
        operationId: 'shzStopImpersonating',
        summary: 'Encerrar modo suporte e voltar ao painel SHZ',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Modo suporte encerrado.',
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

        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);

        if ($user === null || (string) ($user['role'] ?? '') !== Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Apenas Super Admin pode encerrar modo suporte.');
            return;
        }

        $original = $_SESSION['impersonation_original'] ?? [];

        $currentTenantId = (int) ($_SESSION['impersonation']['tenant_id'] ?? ($_SESSION['tenant_id'] ?? 0));
        $this->auditLog('IMPERSONATE_STOP', 'tenants', $currentTenantId > 0 ? $currentTenantId : null, [], [], $currentTenantId > 0 ? $currentTenantId : null);

        if (is_array($original)) {
            $_SESSION['tenant_id'] = (int) ($original['tenant_id'] ?? 0);
            $_SESSION['tenant_id'] = $_SESSION['tenant_id'] > 0 ? $_SESSION['tenant_id'] : null;
            $_SESSION['user']['tenant_id'] = $_SESSION['tenant_id'];
            $_SESSION['user']['tenant_name'] = (string) ($original['tenant_name'] ?? '');
            $_SESSION['user']['features'] = $original['features'] ?? [];
        }

        unset($_SESSION['is_impersonating'], $_SESSION['impersonation'], $_SESSION['impersonation_original']);

        $this->respond(true, [
            'redirect' => '/admin/shz/',
        ], 'Modo suporte encerrado.');
    }

    private function count(PDO $pdo, string $table, ?string $where = null): int
    {
        $sql = "SELECT COUNT(*) FROM {$table}";

        if ($where !== null) {
            $sql .= " WHERE {$where}";
        }

        $statement = $pdo->prepare($sql);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    private function growthSeriesLabels(): array
    {
        $labels = [];

        for ($i = 5; $i >= 0; $i--) {
            $labels[] = date('M/Y', strtotime("-{$i} months"));
        }

        return $labels;
    }

    private function growthSeriesValues(PDO $pdo): array
    {
        $values = [];

        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-{$i} months"));
            $statement = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM tenants
                 WHERE DATE_FORMAT(created_at, "%Y-%m") = :month'
            );
            $statement->execute(['month' => $month]);
            $values[] = (int) $statement->fetchColumn();
        }

        return $values;
    }

    private function countActiveFeatures(PDO $pdo): int
    {
        $statement = $pdo->prepare(
            'SELECT features FROM tenants WHERE status = 1'
        );
        $statement->execute();
        $featuresRows = $statement->fetchAll(PDO::FETCH_COLUMN);
        $total = 0;

        foreach ($featuresRows as $features) {
            $decoded = $this->toArrayValue($features);
            $total += count($decoded);
        }

        return $total;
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
            $statement = Database::getInstance()->getConnection()->prepare(
                'SELECT provider, enabled, portal_url, portal_label, docs_url, updated_at
                 FROM provider_settings
                 ORDER BY provider ASC'
            );
            $statement->execute();
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            Logger::write('Provider settings list failed', 'ERROR', [
                'error' => $exception->getMessage(),
            ], 'shz');
            $this->respond(false, [], 'Não foi possível carregar os providers bancários.', 500);
            return;
        }

        foreach ($rows as &$row) {
            $row['enabled'] = (bool) $row['enabled'];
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

        $allowed = BankProviderRegistry::apiProviders();
        if (!in_array($provider, $allowed, true)) {
            $this->respond(false, [], 'Provider inválido.', 422);
            return;
        }

        try {
            $pdo = Database::getInstance()->getConnection();

            $currentStatement = $pdo->prepare(
                'SELECT enabled, portal_url, portal_label, docs_url
                 FROM provider_settings
                 WHERE provider = :provider
                 LIMIT 1'
            );
            $currentStatement->execute(['provider' => $provider]);
            $current = $currentStatement->fetch(PDO::FETCH_ASSOC);

            if ($current === false) {
                $this->respond(false, [], 'Provider não encontrado.', 404);
                return;
            }

            $nextEnabled = $enabled ?? (int) ($current['enabled'] ?? 0);
            $pdo->prepare(
                'UPDATE provider_settings
                 SET enabled = :enabled,
                     portal_url = :portal_url,
                     portal_label = :portal_label,
                     docs_url = :docs_url
                 WHERE provider = :provider'
            )->execute([
                'enabled'      => $nextEnabled,
                'portal_url'   => $portalUrl,
                'portal_label' => $portalLabel,
                'docs_url'     => $docsUrl,
                'provider'     => $provider,
            ]);

            $this->auditLog('UPDATE', 'provider_settings', 0, $current, [
                'provider'     => $provider,
                'enabled'      => $nextEnabled,
                'portal_url'   => $portalUrl,
                'portal_label' => $portalLabel,
                'docs_url'     => $docsUrl,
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
            $statement = Database::getInstance()->getConnection()->prepare(
                'SELECT febraban_code, bank_name, logo_path, status, updated_at
                 FROM bank_logo_catalog
                 ORDER BY febraban_code ASC'
            );
            $statement->execute();
            $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Logos bancárias carregadas.');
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

        $pdo = Database::getInstance()->getConnection();
        $old = [];

        try {
            $oldStatement = $pdo->prepare(
                'SELECT febraban_code, bank_name, logo_path, status
                 FROM bank_logo_catalog
                 WHERE febraban_code = :febraban_code
                 LIMIT 1'
            );
            $oldStatement->execute(['febraban_code' => $febraban]);
            $old = $oldStatement->fetch(PDO::FETCH_ASSOC) ?: [];

            $pdo->prepare(
                'INSERT INTO bank_logo_catalog
                    (febraban_code, bank_name, logo_path, status)
                 VALUES
                    (:febraban_code, :bank_name, :logo_path, :status)
                 ON DUPLICATE KEY UPDATE
                    bank_name = VALUES(bank_name),
                    logo_path = VALUES(logo_path),
                    status = VALUES(status)'
            )->execute([
                'febraban_code' => $febraban,
                'bank_name' => $bankName,
                'logo_path' => $logoPath,
                'status' => $status,
            ]);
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
            $statement = Database::getInstance()->getConnection()->prepare(
                'SELECT template_key, name, description, view_path, is_default, status, updated_at
                 FROM boleto_print_templates
                 ORDER BY is_default DESC, status DESC, name ASC'
            );
            $statement->execute();
            $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Templates de boleto carregados.');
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

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            if ($isDefault === 1) {
                $pdo->prepare('UPDATE boleto_print_templates SET is_default = 0')->execute();
            }

            $pdo->prepare(
                'INSERT INTO boleto_print_templates
                    (template_key, name, description, view_path, is_default, status)
                 VALUES
                    (:template_key, :name, :description, :view_path, :is_default, :status)
                 ON DUPLICATE KEY UPDATE
                    name = VALUES(name),
                    description = VALUES(description),
                    view_path = VALUES(view_path),
                    is_default = VALUES(is_default),
                    status = VALUES(status)'
            )->execute([
                'template_key' => $templateKey,
                'name' => $name,
                'description' => $description,
                'view_path' => 'views/boletos/templates/' . $templateKey . '.php',
                'is_default' => $isDefault,
                'status' => $status,
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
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
}
