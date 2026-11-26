<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\CredentialSessionGuard;
use App\Services\ImpersonationService;
use App\Security\RequestOrigin;
use Throwable;

final class Session
{
    private const IDLE_TTL = 21600; // 6 horas em segundos
    private static bool $credentialVersionChecked = false;
    private static bool $impersonationContextChecked = false;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::validateImpersonationContext();
            self::validateCredentialVersion();
            return;
        }

        // Usa diretório próprio do projeto para que o phpsessionclean do sistema
        // (que lê gc_maxlifetime=1440 do php.ini do Apache) não apague as sessões
        // antes do nosso TTL de 6 horas.
        session_save_path(dirname(__DIR__, 2) . '/storage/sessions');

        ini_set('session.gc_maxlifetime', (string) self::IDLE_TTL);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');

        session_set_cookie_params([
            'lifetime' => self::IDLE_TTL,
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => RequestOrigin::isSecureRequest(),
        ]);

        session_start();
        self::validateImpersonationContext();
        self::validateCredentialVersion();
    }

    public static function idleTtl(): int
    {
        return self::IDLE_TTL;
    }

    public static function regenerate(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return false;
        }

        try {
            $rotated = session_regenerate_id(true);
            if (!$rotated) {
                Logger::write('Session identifier rotation returned false', 'ERROR', [
                    'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
                    'tenant_id' => (int) ($_SESSION['impersonation']['tenant_id'] ?? ($_SESSION['tenant_id'] ?? 0)),
                    'correlation_id' => (string) ($_SESSION['impersonation']['correlation_id'] ?? ''),
                ]);
            }
            return $rotated;
        } catch (Throwable $exception) {
            Logger::write('Session identifier rotation failed', 'ERROR', [
                'error_class' => $exception::class,
                'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
                'tenant_id' => (int) ($_SESSION['impersonation']['tenant_id'] ?? ($_SESSION['tenant_id'] ?? 0)),
                'correlation_id' => (string) ($_SESSION['impersonation']['correlation_id'] ?? ''),
            ]);
            return false;
        }
    }

    public static function destroy(bool $expireCookie = false): bool
    {
        $context = [
            'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
            'tenant_id' => (int) ($_SESSION['tenant_id'] ?? 0),
        ];
        $cookieExpired = true;

        if ($expireCookie && (bool) ini_get('session.use_cookies')) {
            try {
                $params = session_get_cookie_params();
                $cookieExpired = !headers_sent() && setcookie(session_name(), '', [
                    'expires' => time() - 42000,
                    'path' => (string) ($params['path'] ?? '/'),
                    'domain' => (string) ($params['domain'] ?? ''),
                    'secure' => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => (string) ($params['samesite'] ?? 'Lax'),
                ]);
            } catch (Throwable $exception) {
                $cookieExpired = false;
                $context['error_class'] = $exception::class;
            }
            if (!$cookieExpired) {
                Logger::write('Session cookie expiration failed', 'ERROR', $context);
            }
        }

        $_SESSION = [];
        $sessionDestroyed = session_status() !== PHP_SESSION_ACTIVE || session_destroy();
        if (!$sessionDestroyed) {
            Logger::write('Session storage destruction failed', 'ERROR', $context);
        }

        return $cookieExpired && $sessionDestroyed;
    }

    public static function csrfToken(): string
    {
        self::start();

        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    private static function validateCredentialVersion(): void
    {
        if (self::$credentialVersionChecked) {
            return;
        }
        self::$credentialVersionChecked = true;

        $user = $_SESSION['user'] ?? [];
        if (!is_array($user) || $user === []) {
            return;
        }

        try {
            if ((new CredentialSessionGuard())->isCurrent($user)) {
                return;
            }
        } catch (Throwable $exception) {
            Logger::write('Credential session validation failed', 'ERROR', [
                'user_id' => (int) ($user['id'] ?? 0),
                'error_class' => $exception::class,
            ]);
        }

        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private static function validateImpersonationContext(): void
    {
        if (self::$impersonationContextChecked) {
            return;
        }
        self::$impersonationContextChecked = true;

        if (session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['is_impersonating'])) {
            return;
        }

        $user = $_SESSION['user'] ?? [];
        $context = $_SESSION['impersonation'] ?? [];
        if (!is_array($user) || !is_array($context)) {
            self::destroyInvalidImpersonationSession();
            return;
        }

        $service = new ImpersonationService();
        try {
            $validation = $service->validateCurrent($user, $context);
        } catch (Throwable $exception) {
            Logger::write('Impersonation session validation failed', 'ERROR', [
                'user_id' => (int) ($user['id'] ?? 0),
                'tenant_id' => (int) ($context['tenant_id'] ?? 0),
                'error_class' => $exception::class,
            ]);
            self::destroyInvalidImpersonationSession();
            return;
        }

        if (($validation['valid'] ?? false) === true) {
            return;
        }

        $actorId = (int) ($context['real_actor_id'] ?? ($user['id'] ?? 0));
        $tenantId = (int) ($context['tenant_id'] ?? ($user['tenant_id'] ?? 0));
        $correlationId = isset($context['correlation_id']) && is_string($context['correlation_id'])
            ? $context['correlation_id']
            : null;
        $reason = (string) ($validation['reason'] ?? 'impersonation_context_invalid');
        $service->auditAutomaticStop($actorId, $tenantId, $reason, $correlationId);

        $actor = $validation['actor'] ?? null;
        $permissions = $validation['permissions'] ?? null;
        if (
            ($validation['invalidate_session'] ?? true) === true
            || !is_array($actor)
            || !is_array($permissions)
        ) {
            self::destroyInvalidImpersonationSession();
            return;
        }

        if (!Session::regenerate()) {
            self::destroyInvalidImpersonationSession();
            return;
        }
        $_SESSION['tenant_id'] = null;
        $_SESSION['user'] = [
            'id' => (int) ($actor['id'] ?? 0),
            'tenant_id' => null,
            'tenant_name' => '',
            'name' => (string) ($actor['name'] ?? ''),
            'email' => (string) ($actor['email'] ?? ''),
            'role' => (string) ($actor['role'] ?? ''),
            'status' => (int) ($actor['status'] ?? 0),
            'features' => [],
            'permissions' => array_values(array_map('strval', $permissions)),
            'credential_version' => (int) ($actor['credential_version'] ?? 0),
        ];
        unset($_SESSION['is_impersonating'], $_SESSION['impersonation'], $_SESSION['impersonation_original']);
    }

    private static function destroyInvalidImpersonationSession(): void
    {
        self::destroy();
    }
}
