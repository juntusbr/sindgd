<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Core\Session;
use App\Security\Permissions;
use App\Security\Roles;
use OpenApi\Attributes as OA;
use PDO;

final class AuthController extends Controller
{
    public function login(): void
    {
        Session::start();

        if (!empty($_SESSION['user'])) {
            header('Location: ' . $this->redirectForRole((string) ($_SESSION['user']['role'] ?? '')));
            return;
        }

        $title = 'Entrar';

        require VIEW_PATH . '/auth/login.php';
    }

    #[OA\Post(
        path: '/auth/login',
        operationId: 'authLogin',
        summary: 'Autenticar usuário',
        description: 'Valida credenciais, inicia sessão PHP e retorna a URL de redirecionamento conforme o papel do usuário.',
        tags: ['Autenticação'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email',    type: 'string', format: 'email', example: 'admin@sindicato.org.br'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'SgXYZ!456abc'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Login realizado. Redirecionar para `data.redirect`.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'redirect', type: 'string', example: '/app/dashboard/'),
                                new OA\Property(property: 'user',
                                    properties: [
                                        new OA\Property(property: 'id',          type: 'integer'),
                                        new OA\Property(property: 'tenant_id',   type: 'integer', nullable: true),
                                        new OA\Property(property: 'tenant_name', type: 'string'),
                                        new OA\Property(property: 'name',        type: 'string'),
                                        new OA\Property(property: 'email',       type: 'string', format: 'email'),
                                        new OA\Property(property: 'role',        type: 'string',
                                            enum: ['super_admin', 'admin_sindicato', 'operador_sindicato']),
                                    ], type: 'object'
                                ),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string', example: 'Login realizado com sucesso.'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Credenciais inválidas ou usuário inativo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'E-mail ou senha não informados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function authenticate(): void
    {
        Session::start();

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $email = trim((string) ($payload['email'] ?? ''));
        $password = (string) ($payload['password'] ?? '');

        if ($email === '' || $password === '') {
            Logger::write('Login attempt rejected: missing credentials', 'WARN', [
                'email' => $email,
            ]);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe e-mail e senha.',
            ], 422);
            return;
        }

        $user = $this->findUserByEmail($email);

        $allowedRoles = Roles::ALL;
        $role = $user ? (string) $user['role'] : '';
        $isSuperAdmin = $role === Roles::SUPER_ADMIN;
        $hasValidTenant = $user && (
            $isSuperAdmin
            || ((int) ($user['tenant_id'] ?? 0) > 0 && (int) ($user['tenant_status'] ?? 0) === 1)
        );
        $hasValidRole = $user && in_array($role, $allowedRoles, true);

        if (
            !$user
            || !$hasValidTenant
            || !$hasValidRole
            || (int) $user['status'] !== 1
            || !password_verify($password, (string) $user['password'])
        ) {
            Logger::write('Login attempt failed', 'WARN', [
                'email' => $email,
                'has_user' => (bool) $user,
                'role' => $role,
            ]);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Credenciais inválidas ou usuário inativo.',
            ], 401);
            return;
        }

        $features = $isSuperAdmin
            ? []
            : json_decode((string) ($user['features'] ?? '[]'), true);

        if (!is_array($features)) {
            $features = [];
        }
        $permissions = $this->loadPermissions((string) $user['role'], (int) $user['id']);

        // A sessão carrega o escopo do tenant e a role para preservar o isolamento SaaS.
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'tenant_id' => $isSuperAdmin ? null : (int) $user['tenant_id'],
            'tenant_name' => $isSuperAdmin ? '' : (string) ($user['tenant_name'] ?? ''),
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'features' => $features,
            'permissions' => $permissions,
        ];
        $_SESSION['tenant_id'] = $isSuperAdmin ? null : (int) $user['tenant_id'];
        $_SESSION['role'] = (string) $user['role'];
        unset($_SESSION['is_impersonating'], $_SESSION['impersonation'], $_SESSION['impersonation_original']);
        $this->auditLog('LOGIN', 'users', (int) $user['id'], [], [
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ], $isSuperAdmin ? null : (int) $user['tenant_id']);
        Logger::write('Login successful', 'INFO', [
            'user_id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'tenant_id' => $isSuperAdmin ? null : (int) $user['tenant_id'],
        ]);

        Router::json([
            'success' => true,
            'data' => [
                'redirect' => $this->redirectForRole((string) $user['role']),
                'user' => $_SESSION['user'],
            ],
            'message' => 'Login realizado com sucesso.',
        ]);
    }

    #[OA\Get(
        path: '/logout',
        operationId: 'authLogout',
        summary: 'Encerrar sessão',
        description: 'Destrói a sessão PHP e redireciona para /login/. Não retorna JSON.',
        tags: ['Autenticação'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 302, description: 'Redirecionamento para /login/.'),
        ]
    )]
    public function logout(): void
    {
        Session::start();
        Logger::write('Logout', 'INFO', [
            'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
            'email' => (string) ($_SESSION['user']['email'] ?? ''),
        ]);
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        header('Location: /login/');
    }

    private function redirectForRole(string $role): string
    {
        $permissions = $this->loadPermissions($role);

        return in_array(Permissions::PANEL_SHZ_ACCESS, $permissions, true)
            ? '/admin/shz/'
            : '/app/dashboard/';
    }

    private function loadPermissions(string $role, ?int $userId = null): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT permissions.slug
             FROM role_permissions
             INNER JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role = :role
             ORDER BY permissions.slug ASC'
        );
        try {
            $statement->execute(['role' => $role]);
            $permissions = $statement->fetchAll(PDO::FETCH_COLUMN);
        } catch (\Throwable) {
            $permissions = [];
        }

        $resolved = array_values(array_unique(array_map('strval', $permissions ?: [])));

        if ($userId === null || $userId <= 0) {
            return $resolved;
        }

        $overrideStatement = Database::getInstance()->getConnection()->prepare(
            'SELECT permissions.slug, user_permission_overrides.is_allowed
             FROM user_permission_overrides
             INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
             WHERE user_permission_overrides.user_id = :user_id'
        );

        try {
            $overrideStatement->execute(['user_id' => $userId]);
            $overrides = $overrideStatement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable) {
            $overrides = [];
        }

        foreach ($overrides as $override) {
            $slug = (string) ($override['slug'] ?? '');
            $isAllowed = (int) ($override['is_allowed'] ?? 0) === 1;

            if ($slug === '') {
                continue;
            }

            if ($isAllowed) {
                if (!in_array($slug, $resolved, true)) {
                    $resolved[] = $slug;
                }

                continue;
            }

            $resolved = array_values(array_filter(
                $resolved,
                static fn (string $permission): bool => $permission !== $slug
            ));
        }

        return $resolved;
    }

    private function findUserByEmail(string $email): array|false
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT users.id, users.tenant_id, users.name, users.email, users.password, users.role, users.status,
                    tenants.name AS tenant_name, tenants.status AS tenant_status, tenants.features
             FROM users
             LEFT JOIN tenants ON tenants.id = users.tenant_id
             WHERE users.email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }
}
