<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Router;
use App\Models\User;
use App\Security\Permissions;
use App\Security\Roles;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class UserController extends Controller
{
    public function masterIndex(): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN]);

        if ($user === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_VIEW, $user)) {
            $this->forbid();
            return;
        }

        $this->render('pages/users.php', [
            'title' => 'Usuários SHZ',
            'user' => $user,
            'users_api_base' => '/admin/shz/api/users/',
            'users_scope' => 'master',
            'can_manage_all_tenants' => false,
            'can_create_super_admin' => true,
            'can_create_admin_sindicato' => false,
            'can_update_users' => $this->hasPermission(Permissions::USERS_UPDATE, $user),
            'can_toggle_status' => $this->hasPermission(Permissions::USERS_STATUS_TOGGLE, $user),
            'can_reset_password' => $this->hasPermission(Permissions::USERS_RESET_PASSWORD, $user),
            'can_block_users' => $this->hasPermission(Permissions::USERS_BLOCK, $user),
            'show_license_usage' => false,
        ]);
    }

    #[OA\Get(
        path: '/admin/shz/api/users',
        operationId: 'masterUserList',
        summary: 'Lista usuários de plataforma (super_admin)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Lista retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/UserSummary')),
                        new OA\Property(property: 'message', type: 'string', example: 'Usuários SHZ carregados.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Requer papel super_admin.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterList(): void
    {
        $user = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($user === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_VIEW, $user)) {
            $this->forbid(true);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, name, email, role, status
             FROM users
             WHERE role = :role
             ORDER BY id DESC'
        );
        $statement->execute(['role' => Roles::SUPER_ADMIN]);

        Router::json([
            'success' => true,
            'data' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'message' => 'Usuários SHZ carregados.',
        ]);
    }

    #[OA\Get(
        path: '/api/users',
        operationId: 'userList',
        summary: 'Lista usuários do tenant',
        tags: ['Usuários'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Lista retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/UserSummary')),
                        new OA\Property(property: 'message', type: 'string', example: 'Usuários carregados.'),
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
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::USERS_VIEW, true);

        if ($user === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, name, email, role, status
             FROM users
             WHERE tenant_id = :tenant_id
               AND role <> :role_super_admin
             ORDER BY id DESC'
        );
        $statement->execute([
            'tenant_id' => (int) ($user['tenant_id'] ?? 0),
            'role_super_admin' => Roles::SUPER_ADMIN,
        ]);

        Router::json([
            'success' => true,
            'data' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'message' => 'Usuários carregados.',
        ]);
    }

    #[OA\Get(
        path: '/api/users/usage',
        operationId: 'userUsage',
        summary: 'Consumo de licenças de usuários do tenant',
        tags: ['Usuários'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Consumo retornado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'tenant_id',       type: 'integer', example: 5),
                                new OA\Property(property: 'active_users',    type: 'integer', example: 8),
                                new OA\Property(property: 'max_users',       type: 'integer', nullable: true, example: 15),
                                new OA\Property(property: 'limit_reached',   type: 'boolean', example: false),
                                new OA\Property(property: 'can_bypass_limit',type: 'boolean', example: false),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Consumo de licenças carregado.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usage(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_CREATE, true);

        if ($sessionUser === null) {
            return;
        }

        $tenantId = (int) ($sessionUser['tenant_id'] ?? 0);

        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato/Unidade é obrigatório.', 422);
            return;
        }

        $usage = $this->userUsage($tenantId);
        $canBypassLimit = $this->hasPermission(Permissions::USERS_LIMIT_BYPASS, $sessionUser);
        $limitReached = !$canBypassLimit && $usage['max_users'] !== null && $usage['active_users'] >= $usage['max_users'];

        $this->respond(true, [
            'tenant_id' => $tenantId,
            'active_users' => $usage['active_users'],
            'max_users' => $usage['max_users'],
            'limit_reached' => $limitReached,
            'can_bypass_limit' => $canBypassLimit,
        ], 'Consumo de licenças carregado.');
    }

    #[OA\Post(
        path: '/api/users',
        operationId: 'userCreate',
        summary: 'Criar usuário no tenant',
        tags: ['Usuários'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password'],
                properties: [
                    new OA\Property(property: 'name',     type: 'string',  example: 'Maria Souza'),
                    new OA\Property(property: 'email',    type: 'string',  format: 'email', example: 'maria@sindicato.org.br'),
                    new OA\Property(property: 'password', type: 'string',  format: 'password', example: 'SgABC!123xyz'),
                    new OA\Property(property: 'role',     type: 'string',
                        enum: ['admin_sindicato', 'operador_sindicato'],
                        example: 'operador_sindicato'
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Usuário criado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',    ref: '#/components/schemas/UserSummary'),
                        new OA\Property(property: 'message', type: 'string', example: 'Usuário criado com sucesso.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Limite de usuários atingido ou sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'E-mail duplicado ou campos inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function store(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_CREATE, true);

        if ($sessionUser === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $canBypassLimit = $this->hasPermission(Permissions::USERS_LIMIT_BYPASS, $sessionUser);
        $tenantId = (int) ($sessionUser['tenant_id'] ?? 0);
        $role = (string) ($payload['role'] ?? Roles::OPERADOR_SINDICATO);
        $allowedRoles = $this->allowedRolesForUser($sessionUser);

        if ($tenantId <= 0) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Sindicato/Unidade é obrigatório.',
            ], 422);
            return;
        }

        if ($role === Roles::SUPER_ADMIN || !in_array($role, $allowedRoles, true)) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Perfil de usuário inválido para sua permissão.',
            ], 422);
            return;
        }

        if (!$canBypassLimit && $this->hasReachedUserLimit($tenantId)) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Limite de usuários atingido para seu plano. Contate a SHZ.',
            ], 403);
            return;
        }

        try {
            $user = new User([
                'tenant_id' => $tenantId,
                'name' => trim((string) ($payload['name'] ?? '')),
                'email' => trim((string) ($payload['email'] ?? '')),
                'password' => (string) ($payload['password'] ?? ''),
                'role' => $role,
                'status' => 1,
            ]);

            $user->save();
            $this->auditLog('CREATE', 'users', (int) ($user->toArray()['id'] ?? 0), [], [
                'tenant_id' => $tenantId,
                'name' => trim((string) ($payload['name'] ?? '')),
                'email' => trim((string) ($payload['email'] ?? '')),
                'role' => $role,
                'status' => 1,
            ], $tenantId);

            Router::json([
                'success' => true,
                'data' => $this->publicUserData($user->toArray()),
                'message' => 'Usuário criado com sucesso.',
            ], 201);
        } catch (Throwable $exception) {
            $isDuplicatedEmail = (string) $exception->getCode() === '23000';
            Router::json([
                'success' => false,
                'data' => [],
                'message' => $isDuplicatedEmail
                    ? 'E-mail já cadastrado.'
                    : 'Não foi possível criar o usuário.',
            ], $isDuplicatedEmail ? 422 : 500);
        }
    }

    #[OA\Put(
        path: '/api/users/{id}',
        operationId: 'userUpdate',
        summary: 'Atualizar usuário do tenant',
        tags: ['Usuários'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer'), example: 42),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email'],
                properties: [
                    new OA\Property(property: 'name',  type: 'string', example: 'Maria Souza'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'maria@sindicato.org.br'),
                    new OA\Property(property: 'role',  type: 'string',
                        enum: ['admin_sindicato', 'operador_sindicato'], example: 'admin_sindicato'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Usuário atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'Usuário não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'E-mail duplicado ou campos inválidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function update(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_UPDATE, true);

        if ($sessionUser === null) {
            return;
        }

        $userId = $this->resolveUserId($params);
        $target = $this->findUserById($userId);

        if ($target === null) {
            $this->respond(false, [], 'Usuário não encontrado.', 404);
            return;
        }

        if ((string) ($target['role'] ?? '') === Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Usuário de plataforma não pode ser gerido no painel do sindicato.');
            return;
        }

        if (!$this->canManageTargetUser($sessionUser, $target, 'update')) {
            $this->forbid(true, 'Sem permissão para editar este usuário.');
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $role = (string) ($payload['role'] ?? (string) $target['role']);
        $allowedRoles = $this->allowedRolesForUser($sessionUser);

        if ($name === '' || $email === '') {
            $this->respond(false, [], 'Nome e e-mail são obrigatórios.', 422);
            return;
        }

        if ($role === Roles::SUPER_ADMIN || !in_array($role, $allowedRoles, true)) {
            $this->respond(false, [], 'Perfil de usuário inválido para sua permissão.', 422);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users
             SET name = :name, email = :email, role = :role
             WHERE id = :id'
        );

        try {
            $statement->execute([
                'id' => (int) $target['id'],
                'name' => $name,
                'email' => $email,
                'role' => $role,
            ]);
            $this->auditLog('UPDATE', 'users', (int) $target['id'], $target, [
                'id' => (int) $target['id'],
                'tenant_id' => (int) $target['tenant_id'],
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => (int) $target['status'],
            ], (int) $target['tenant_id']);
        } catch (Throwable $exception) {
            $this->respond(false, [], (string) $exception->getCode() === '23000'
                ? 'E-mail já cadastrado.'
                : 'Não foi possível atualizar o usuário.', 422);
            return;
        }

        $this->respond(true, [], 'Usuário atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/users/{id}/status',
        operationId: 'userToggleStatus',
        summary: 'Ativar ou inativar usuário do tenant',
        tags: ['Usuários'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer'), example: 42),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'status', type: 'integer', enum: [0, 1], example: 1),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [
                                new OA\Property(property: 'status', type: 'integer', enum: [0, 1]),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Usuário ativado.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão ou limite de usuários.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuário não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function toggleStatus(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_STATUS_TOGGLE, true);

        if ($sessionUser === null) {
            return;
        }

        $userId = $this->resolveUserId($params);
        $target = $this->findUserById($userId);

        if ($target === null) {
            $this->respond(false, [], 'Usuário não encontrado.', 404);
            return;
        }

        if ((string) ($target['role'] ?? '') === Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Usuário de plataforma não pode ser gerido no painel do sindicato.');
            return;
        }

        if (!$this->canManageTargetUser($sessionUser, $target, 'status')) {
            $this->forbid(true, 'Sem permissão para alterar status deste usuário.');
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $status = !empty($payload['status']) ? 1 : 0;
        $canBypassLimit = $this->hasPermission(Permissions::USERS_LIMIT_BYPASS, $sessionUser);

        if (
            $status === 1
            && (int) $target['status'] !== 1
            && !$canBypassLimit
            && $this->hasReachedUserLimit((int) $target['tenant_id'])
        ) {
            $this->respond(false, [], 'Limite de usuários atingido para seu plano. Contate a SHZ.', 403);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET status = :status WHERE id = :id'
        );
        $statement->execute([
            'status' => $status,
            'id' => (int) $target['id'],
        ]);
        $this->auditLog('STATUS', 'users', (int) $target['id'], $target, array_merge($target, [
            'status' => $status,
        ]), (int) $target['tenant_id']);

        $this->respond(true, ['status' => $status], $status === 1 ? 'Usuário ativado.' : 'Usuário inativado.');
    }

    #[OA\Post(
        path: '/api/users/{id}/block',
        operationId: 'userBlock',
        summary: 'Bloquear usuário do tenant (força status=0)',
        tags: ['Usuários'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer'), example: 42),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Usuário bloqueado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuário não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function block(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_BLOCK, true);

        if ($sessionUser === null) {
            return;
        }

        $userId = $this->resolveUserId($params);
        $target = $this->findUserById($userId);

        if ($target === null) {
            $this->respond(false, [], 'Usuário não encontrado.', 404);
            return;
        }

        if ((string) ($target['role'] ?? '') === Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Usuário de plataforma não pode ser gerido no painel do sindicato.');
            return;
        }

        if (!$this->canManageTargetUser($sessionUser, $target, 'block')) {
            $this->forbid(true, 'Sem permissão para bloquear este usuário.');
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET status = 0 WHERE id = :id'
        );
        $statement->execute(['id' => (int) $target['id']]);
        $this->auditLog('BLOCK', 'users', (int) $target['id'], $target, array_merge($target, [
            'status' => 0,
        ]), (int) $target['tenant_id']);

        $this->respond(true, [], 'Usuário bloqueado com sucesso.');
    }

    #[OA\Post(
        path: '/api/users/{id}/reset-password',
        operationId: 'userResetPassword',
        summary: 'Resetar senha de usuário do tenant',
        description: 'Gera uma senha temporária aleatória e a retorna em texto plano. O usuário deve alterá-la no primeiro acesso.',
        tags: ['Usuários'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true,
                schema: new OA\Schema(type: 'integer'), example: 42),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Senha resetada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [
                                new OA\Property(property: 'new_password', type: 'string', example: 'SgABC!456xyz'),
                                new OA\Property(property: 'user_name',    type: 'string', example: 'Maria Souza'),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Senha resetada com sucesso.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Usuário não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function resetPassword(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $sessionUser = $this->requirePermission(Permissions::USERS_RESET_PASSWORD, true);

        if ($sessionUser === null) {
            return;
        }

        $userId = $this->resolveUserId($params);
        $target = $this->findUserById($userId);

        if ($target === null) {
            $this->respond(false, [], 'Usuário não encontrado.', 404);
            return;
        }

        if ((string) ($target['role'] ?? '') === Roles::SUPER_ADMIN) {
            $this->forbid(true, 'Usuário de plataforma não pode ser gerido no painel do sindicato.');
            return;
        }

        if (!$this->canManageTargetUser($sessionUser, $target, 'reset_password')) {
            $this->forbid(true, 'Sem permissão para resetar senha deste usuário.');
            return;
        }

        $temporaryPassword = $this->generateTemporaryPassword();
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET password = :password WHERE id = :id'
        );
        $statement->execute([
            'id' => (int) $target['id'],
            'password' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
        ]);
        $this->auditLog('RESET_PASSWORD', 'users', (int) $target['id'], [], [
            'id' => (int) $target['id'],
            'email' => (string) $target['email'],
        ], (int) $target['tenant_id']);

        $this->respond(true, [
            'new_password' => $temporaryPassword,
            'user_name' => (string) $target['name'],
        ], 'Senha resetada com sucesso.');
    }

    #[OA\Get(
        path: '/api/tenants',
        operationId: 'tenantList',
        summary: 'Lista sindicatos ativos (para seleção em dropdowns)',
        tags: ['Usuários'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Lista retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id',   type: 'integer', example: 1),
                                    new OA\Property(property: 'name', type: 'string',  example: 'Sindicato dos Metalúrgicos'),
                                ], type: 'object'
                            )
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Sindicatos carregados.'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function tenants(): void
    {
        if ($this->requirePermission(Permissions::SHZ_TENANTS_VIEW, true) === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name FROM tenants WHERE status = 1 ORDER BY name ASC'
        );
        $statement->execute();

        Router::json([
            'success' => true,
            'data' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'message' => 'Sindicatos carregados.',
        ]);
    }

    #[OA\Post(
        path: '/admin/shz/api/users',
        operationId: 'masterUserCreate',
        summary: 'Criar usuário de plataforma (super_admin)',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email', 'password'],
                properties: [
                    new OA\Property(property: 'name',     type: 'string', example: 'Operador SHZ'),
                    new OA\Property(property: 'email',    type: 'string', format: 'email', example: 'op@shz.com.br'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Usuário de plataforma criado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',    ref: '#/components/schemas/UserSummary'),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'E-mail duplicado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterStore(): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (
            !$this->hasPermission(Permissions::USERS_CREATE, $sessionUser)
            || !$this->hasPermission(Permissions::USERS_CREATE_SUPER_ADMIN, $sessionUser)
        ) {
            $this->forbid(true);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

        try {
            $user = new User([
                'tenant_id' => null,
                'name' => trim((string) ($payload['name'] ?? '')),
                'email' => trim((string) ($payload['email'] ?? '')),
                'password' => (string) ($payload['password'] ?? ''),
                'role' => Roles::SUPER_ADMIN,
                'status' => 1,
            ]);

            $user->save();
            $this->auditLog('CREATE', 'users', (int) ($user->toArray()['id'] ?? 0), [], [
                'tenant_id' => null,
                'name' => trim((string) ($payload['name'] ?? '')),
                'email' => trim((string) ($payload['email'] ?? '')),
                'role' => Roles::SUPER_ADMIN,
                'status' => 1,
            ], null);

            $this->respond(true, $this->publicUserData($user->toArray()), 'Usuário de plataforma criado com sucesso.', 201);
        } catch (Throwable $exception) {
            $isDuplicatedEmail = (string) $exception->getCode() === '23000';
            $this->respond(false, [], $isDuplicatedEmail ? 'E-mail já cadastrado.' : 'Não foi possível criar usuário de plataforma.', $isDuplicatedEmail ? 422 : 500);
        }
    }

    #[OA\Put(
        path: '/admin/shz/api/users/{id}',
        operationId: 'masterUserUpdate',
        summary: 'Atualizar usuário de plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'email'],
                properties: [
                    new OA\Property(property: 'name',  type: 'string'),
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'Não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'E-mail duplicado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterUpdate(array $params = []): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_UPDATE, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $target = $this->findMasterUserById($this->resolveUserId($params));

        if ($target === null) {
            $this->respond(false, [], 'Usuário de plataforma não encontrado.', 404);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $name = trim((string) ($payload['name'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));

        if ($name === '' || $email === '') {
            $this->respond(false, [], 'Nome e e-mail são obrigatórios.', 422);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users
             SET name = :name, email = :email
             WHERE id = :id'
        );

        try {
            $statement->execute([
                'id' => (int) $target['id'],
                'name' => $name,
                'email' => $email,
            ]);
            $this->auditLog('UPDATE', 'users', (int) $target['id'], $target, array_merge($target, [
                'name' => $name,
                'email' => $email,
            ]), null);
        } catch (Throwable $exception) {
            $this->respond(false, [], (string) $exception->getCode() === '23000'
                ? 'E-mail já cadastrado.'
                : 'Não foi possível atualizar usuário de plataforma.', 422);
            return;
        }

        $this->respond(true, [], 'Usuário de plataforma atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/admin/shz/api/users/{id}/status',
        operationId: 'masterUserToggleStatus',
        summary: 'Ativar ou inativar usuário de plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'status', type: 'integer', enum: [0, 1]),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'Não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Não pode alterar o próprio status.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterToggleStatus(array $params = []): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_STATUS_TOGGLE, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $target = $this->findMasterUserById($this->resolveUserId($params));

        if ($target === null) {
            $this->respond(false, [], 'Usuário de plataforma não encontrado.', 404);
            return;
        }

        if ((int) $target['id'] === (int) ($sessionUser['id'] ?? 0)) {
            $this->respond(false, [], 'Você não pode alterar o próprio status.', 422);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $status = !empty($payload['status']) ? 1 : 0;

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET status = :status WHERE id = :id'
        );
        $statement->execute([
            'id' => (int) $target['id'],
            'status' => $status,
        ]);
        $this->auditLog('STATUS', 'users', (int) $target['id'], $target, array_merge($target, [
            'status' => $status,
        ]), null);

        $this->respond(true, ['status' => $status], $status === 1 ? 'Usuário ativado.' : 'Usuário inativado.');
    }

    #[OA\Post(
        path: '/admin/shz/api/users/{id}/block',
        operationId: 'masterUserBlock',
        summary: 'Bloquear usuário de plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Bloqueado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 403, description: 'Sem permissão ou auto-bloqueio.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterBlock(array $params = []): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_BLOCK, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $target = $this->findMasterUserById($this->resolveUserId($params));

        if ($target === null) {
            $this->respond(false, [], 'Usuário de plataforma não encontrado.', 404);
            return;
        }

        if ((int) $target['id'] === (int) ($sessionUser['id'] ?? 0)) {
            $this->respond(false, [], 'Você não pode bloquear o próprio usuário.', 422);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET status = 0 WHERE id = :id'
        );
        $statement->execute(['id' => (int) $target['id']]);
        $this->auditLog('BLOCK', 'users', (int) $target['id'], $target, array_merge($target, [
            'status' => 0,
        ]), null);

        $this->respond(true, [], 'Usuário de plataforma bloqueado com sucesso.');
    }

    #[OA\Post(
        path: '/admin/shz/api/users/{id}/reset-password',
        operationId: 'masterUserResetPassword',
        summary: 'Resetar senha de usuário de plataforma',
        tags: ['Admin SHZ'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Senha resetada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [
                                new OA\Property(property: 'new_password', type: 'string'),
                                new OA\Property(property: 'user_name',    type: 'string'),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function masterResetPassword(array $params = []): void
    {
        $sessionUser = $this->requireRole([Roles::SUPER_ADMIN], true);

        if ($sessionUser === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::USERS_RESET_PASSWORD, $sessionUser)) {
            $this->forbid(true);
            return;
        }

        $target = $this->findMasterUserById($this->resolveUserId($params));

        if ($target === null) {
            $this->respond(false, [], 'Usuário de plataforma não encontrado.', 404);
            return;
        }

        $temporaryPassword = $this->generateTemporaryPassword();
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE users SET password = :password WHERE id = :id'
        );
        $statement->execute([
            'id' => (int) $target['id'],
            'password' => password_hash($temporaryPassword, PASSWORD_DEFAULT),
        ]);
        $this->auditLog('RESET_PASSWORD', 'users', (int) $target['id'], [], [
            'id' => (int) $target['id'],
            'email' => (string) $target['email'],
        ], null);

        $this->respond(true, [
            'new_password' => $temporaryPassword,
            'user_name' => (string) $target['name'],
        ], 'Senha resetada com sucesso.');
    }

    private function resolveUserId(array $params): int
    {
        if (isset($params['id'])) {
            return (int) $params['id'];
        }

        return (int) ($_GET['id'] ?? 0);
    }

    private function findUserById(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, name, email, role, status
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    private function findMasterUserById(int $userId): ?array
    {
        $user = $this->findUserById($userId);

        if ($user === null) {
            return null;
        }

        return (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN ? $user : null;
    }

    private function canManageTargetUser(array $manager, array $target, string $action): bool
    {
        $managerId = (int) ($manager['id'] ?? 0);
        $managerTenant = (int) ($manager['tenant_id'] ?? 0);
        $targetId = (int) ($target['id'] ?? 0);
        $targetTenant = (int) ($target['tenant_id'] ?? 0);
        $targetRole = (string) ($target['role'] ?? '');

        if (in_array($action, ['status', 'block'], true) && $managerId === $targetId) {
            return false;
        }

        if (!$this->hasPermission(Permissions::USERS_VIEW_ALL_TENANTS, $manager) && $managerTenant !== $targetTenant) {
            return false;
        }

        if (
            $targetRole === Roles::SUPER_ADMIN
            && !$this->hasPermission(Permissions::USERS_CREATE_SUPER_ADMIN, $manager)
        ) {
            return false;
        }

        if (
            $targetRole === Roles::ADMIN_SINDICATO
            && !$this->hasPermission(Permissions::USERS_CREATE_ADMIN_SINDICATO, $manager)
        ) {
            return false;
        }

        return true;
    }

    private function publicUserData(array $user): array
    {
        unset($user['password']);

        return $user;
    }

    private function allowedRolesForUser(array $sessionUser): array
    {
        $allowedRoles = [Roles::OPERADOR_SINDICATO];

        if ($this->hasPermission(Permissions::USERS_CREATE_ADMIN_SINDICATO, $sessionUser)) {
            $allowedRoles[] = Roles::ADMIN_SINDICATO;
        }

        if ($this->hasPermission(Permissions::USERS_CREATE_SUPER_ADMIN, $sessionUser)) {
            $allowedRoles[] = Roles::SUPER_ADMIN;
        }

        return $allowedRoles;
    }

    private function userUsage(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $limitStatement = $pdo->prepare(
            'SELECT max_users FROM tenant_limits WHERE tenant_id = :tenant_id LIMIT 1'
        );
        $limitStatement->execute(['tenant_id' => $tenantId]);
        $maxUsers = $limitStatement->fetchColumn();

        $countStatement = $pdo->prepare(
            'SELECT COUNT(*)
             FROM users
             WHERE tenant_id = :tenant_id
               AND status = 1
               AND role <> :role_super_admin'
        );
        $countStatement->execute([
            'tenant_id' => $tenantId,
            'role_super_admin' => Roles::SUPER_ADMIN,
        ]);
        $activeUsers = (int) $countStatement->fetchColumn();

        return [
            'active_users' => $activeUsers,
            'max_users' => $maxUsers === false || $maxUsers === null ? null : (int) $maxUsers,
        ];
    }

    private function hasReachedUserLimit(int $tenantId): bool
    {
        $usage = $this->userUsage($tenantId);

        // Fallback definido: sem limite configurado ou com limite ilimitado não bloqueia criação.
        if ($usage['max_users'] === null) {
            return false;
        }

        return $usage['active_users'] >= $usage['max_users'];
    }

    private function generateTemporaryPassword(): string
    {
        $letters = bin2hex(random_bytes(3));
        $digits = (string) random_int(100, 999);
        $symbols = ['!', '@', '#', '$', '%', '&'];
        $symbol = $symbols[array_rand($symbols)];

        return 'Sg' . strtoupper(substr($letters, 0, 3)) . $symbol . $digits . strtolower(substr($letters, 3, 3));
    }
}
