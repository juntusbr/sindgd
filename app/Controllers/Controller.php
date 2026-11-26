<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Router;
use App\Core\Session;
use App\Core\Logger;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\AuditService;

abstract class Controller
{
    protected function render(string $view, array $data = [], string $layout = 'main.php'): void
    {
        extract($data, EXTR_SKIP);

        require VIEW_PATH . '/layouts/' . $layout;
    }

    protected function sessionUser(): array
    {
        Session::start();

        $user = $_SESSION['user'] ?? [];

        if ($user !== []) {
            $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);

            if ($lastActivity > 0 && (time() - $lastActivity) > Session::idleTtl()) {
                $_SESSION = [];
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_destroy();
                }
                return [];
            }

            $_SESSION['last_activity'] = time();

        }

        if ((string) ($user['role'] ?? '') === Roles::SUPER_ADMIN) {
            $permissions = $user['permissions'] ?? [];

            if (is_string($permissions)) {
                $permissions = json_decode($permissions, true) ?: [];
            }

            $user['permissions'] = array_values(array_unique(array_merge(
                is_array($permissions) ? $permissions : [],
                Permissions::ALL
            )));
            $_SESSION['user']['permissions'] = $user['permissions'];
        }

        return $user;
    }

    private function invalidateCurrentSession(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    protected function requireUser(bool $json = false): ?array
    {
        $user = $this->sessionUser();

        if ($user !== []) {
            if (!$this->csrfTokenValid()) {
                $this->forbid($json, 'Token de segurança inválido ou expirado. Recarregue a página e tente novamente.');
                return null;
            }

            return $user;
        }

        if ($json) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Sessão expirada. Faça login novamente.',
            ], 401);
            return null;
        }

        header('Location: /login/');
        return null;
    }

    protected function requireRole(array $roles, bool $json = false): ?array
    {
        $user = $this->requireUser($json);

        if ($user === null) {
            return null;
        }

        if (in_array((string) ($user['role'] ?? ''), $roles, true)) {
            return $user;
        }

        $this->forbid($json);
        return null;
    }

    protected function requireFeature(string $feature, bool $json = false): ?array
    {
        $user = $this->requirePermission(Permissions::TENANT_ADMIN, $json);

        if ($user === null) {
            return null;
        }

        $features = $user['features'] ?? [];

        if (is_string($features)) {
            $features = json_decode($features, true) ?: [];
        }

        if (in_array($feature, is_array($features) ? $features : [], true)) {
            return $user;
        }

        $this->forbid($json, 'Módulo indisponível para este tenant.');
        return null;
    }

    protected function hasTenantFeature(string $feature, ?array $user = null): bool
    {
        $user = $user ?? $this->sessionUser();
        $features = $user['features'] ?? [];

        if (is_string($features)) {
            $features = json_decode($features, true) ?: [];
        }

        return in_array($feature, is_array($features) ? $features : [], true);
    }

    protected function requireTenantFeature(string $feature, bool $json = false): ?array
    {
        $user = $this->requireUser($json);

        if ($user === null) {
            return null;
        }

        if ($this->hasTenantFeature($feature, $user)) {
            return $user;
        }

        $this->forbid($json, 'Módulo indisponível para este sindicato.');
        return null;
    }

    protected function hasPermission(string $permission, ?array $user = null): bool
    {
        $user = $user ?? $this->sessionUser();
        $permissions = $user['permissions'] ?? [];

        if (is_string($permissions)) {
            $permissions = json_decode($permissions, true) ?: [];
        }

        return in_array($permission, is_array($permissions) ? $permissions : [], true);
    }

    protected function requirePermission(string $permission, bool $json = false): ?array
    {
        $user = $this->requireUser($json);

        if ($user === null) {
            return null;
        }

        if ($this->hasPermission($permission, $user)) {
            return $user;
        }

        $this->forbid($json);
        return null;
    }

    private function csrfTokenValid(): bool
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if (in_array($method, ['GET', 'HEAD'], true)) {
            return true;
        }

        $expected = (string) ($_SESSION['csrf_token'] ?? '');
        $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($provided === '' && isset($_POST['_csrf_token']) && is_string($_POST['_csrf_token'])) {
            $provided = $_POST['_csrf_token'];
        }

        return $expected !== '' && $provided !== '' && hash_equals($expected, $provided);
    }

    protected function forbid(bool $json = false, string $message = 'Acesso não autorizado.'): void
    {
        if ($json) {
            $this->respond(false, [], $message, 403);
            return;
        }

        http_response_code(403);
        $this->render('errors/403.php', [
            'title' => 'Acesso negado',
            'user' => $this->sessionUser(),
            'message' => $message,
        ]);
    }

    protected function respond(bool $success, array $data, string $message, int $statusCode = 200): void
    {
        if ($statusCode >= 400) {
            Logger::write('Controller response error', $statusCode >= 500 ? 'ERROR' : 'WARN', [
                'status' => $statusCode,
                'message' => $message,
                'route' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
                'user_id' => (int) ($this->sessionUser()['id'] ?? 0),
            ]);
        }

        Router::json([
            'success' => $success,
            'data' => $data,
            'message' => $message,
        ], $statusCode);
    }

    protected function tenantId(array $user): int
    {
        return (int) ($user['tenant_id'] ?? 0);
    }

    protected function auditLog(string $action, string $entity, ?int $id = null, array $old = [], array $new = [], ?int $tenantId = null): void
    {
        AuditService::getInstance()->log($action, $entity, $id, $old, $new, $tenantId);
    }

    protected function toArrayValue(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    protected function requireTenantPanelContext(bool $json = false): ?array
    {
        $user = $this->requireUser($json);

        if ($user === null) {
            return null;
        }

        $role = (string) ($user['role'] ?? '');
        $isTenantRole = in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true);
        $isImpersonating = $role === Roles::SUPER_ADMIN && !empty($_SESSION['is_impersonating']);

        if ($isTenantRole || $isImpersonating) {
            return $user;
        }

        $this->forbid($json, 'Acesso ao painel do tenant disponível apenas para perfis do sindicato ou suporte em impersonate.');
        return null;
    }
}
