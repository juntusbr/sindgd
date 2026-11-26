<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Core\Session;
use App\Security\Permissions;
use App\Security\RequestOrigin;
use App\Security\Roles;
use App\Services\AuthEmailOutboxDispatcher;
use App\Services\InvitationSecondFactorService;
use App\Services\LoginAuthenticationService;
use App\Services\PasswordResetCompletionException;
use App\Services\PasswordResetCompletionService;
use App\Services\PasswordRecoveryRequestService;
use App\Services\RecentAuthenticationService;
use App\Services\TwoFactorVerificationException;
use App\Services\TwoFactorResendException;
use App\Services\TwoFactorResendService;
use App\Services\TwoFactorVerificationService;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class AuthController extends Controller
{
    public function login(): void
    {
        Session::start();
        $this->authSensitivePageHeaders();

        $currentUser = $this->sessionUser();
        if ($currentUser !== []) {
            header('Location: ' . $this->redirectForRole((string) ($currentUser['role'] ?? '')));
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
            new OA\Response(response: 400, description: 'JSON malformado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Campos ausentes, inválidos ou acima do limite.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 413, description: 'Corpo da requisição excede 4 KiB.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 415, description: 'Content-Type diferente de application/json.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite compartilhado excedido; inclui Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function authenticate(): void
    {
        Session::start();

        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 4096) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Requisição de autenticação muito grande.',
            ], 413);
            return;
        }

        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/json') {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Envie os dados de autenticação em JSON.',
            ], 415);
            return;
        }

        $rawBody = file_get_contents('php://input', false, null, 0, 4097) ?: '';
        if (strlen($rawBody) > 4096) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Requisição de autenticação muito grande.',
            ], 413);
            return;
        }

        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'JSON de autenticação inválido.',
            ], 400);
            return;
        }

        if (!is_array($payload) || array_is_list($payload)) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Dados de autenticação inválidos.',
            ], 422);
            return;
        }

        $rawEmail = $payload['email'] ?? null;
        $rawPassword = $payload['password'] ?? null;
        if (!is_string($rawEmail) || !is_string($rawPassword)) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Dados de autenticação inválidos.',
            ], 422);
            return;
        }

        $email = mb_strtolower(trim($rawEmail));
        $password = $rawPassword;

        if ($email === '' || $password === '') {
            Logger::write('Login attempt rejected: missing credentials', 'WARN', [
                'email' => $email,
                'resolved_ip' => RequestOrigin::clientIp(),
                'forwarded_for' => RequestOrigin::forwardedForHeader(),
            ]);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe e-mail e senha.',
            ], 422);
            return;
        }

        if (strlen($email) > 180 || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($password) > 72) {
            Logger::write('Login attempt rejected: invalid credential format', 'WARN', [
                'email' => $email,
                'resolved_ip' => RequestOrigin::clientIp(),
                'forwarded_for' => RequestOrigin::forwardedForHeader(),
            ]);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Dados de autenticação inválidos.',
            ], 422);
            return;
        }

        $clientIp = RequestOrigin::clientIp();
        $result = (new LoginAuthenticationService())->authenticate($email, $password, $clientIp);

        if ($result['status_code'] === 429) {
            $retryAfter = max(1, (int) ($result['retry_after'] ?? 1));
            header('Retry-After: ' . $retryAfter);
            Logger::write('Login attempt rate limited', 'WARN', [
                'email' => $email,
                'resolved_ip' => $clientIp,
                'forwarded_for' => RequestOrigin::forwardedForHeader(),
                'reason' => (string) $result['reason'],
                'correlation_id' => (string) $result['correlation_id'],
            ]);
            Router::json([
                'success' => false,
                'data' => ['retry_after' => $retryAfter],
                'message' => 'Muitas tentativas. Aguarde antes de tentar novamente.',
            ], 429);
            return;
        }

        if ($result['status_code'] !== 200 || !is_array($result['user'])) {
            Logger::write('Login attempt failed', 'WARN', [
                'email' => $email,
                'resolved_ip' => $clientIp,
                'forwarded_for' => RequestOrigin::forwardedForHeader(),
                'reason' => (string) $result['reason'],
                'correlation_id' => (string) $result['correlation_id'],
            ]);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Credenciais inválidas ou usuário inativo.',
            ], 401);
            return;
        }

        $user = $result['user'];
        $userId = (int) $user['id'];
        $_SESSION['pending_2fa'] = [
            'user_id' => $userId,
            'credential_version' => (int) ($user['credential_version'] ?? 0),
        ];

        Router::json([
            'success'      => true,
            'requires_2fa' => true,
            'data'         => ['redirect' => '/auth/2fa/'],
            'message'      => 'Código enviado para o seu e-mail.',
        ]);
    }

    #[OA\Post(
        path: '/auth/recent-auth',
        operationId: 'authRecentAuthenticationStart',
        summary: 'Confirmar senha para iniciar autenticação recente',
        description: 'Mantém a sessão atual e envia um código de segundo fator para autorizar operações sensíveis por 15 minutos.',
        tags: ['Autenticação'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['password'],
                properties: [new OA\Property(property: 'password', type: 'string', format: 'password')]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Senha confirmada e código de segundo fator emitido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Senha inválida ou identidade deixou de ser elegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Senha ausente ou acima do limite.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de tentativas excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function startRecentAuthentication(): void
    {
        Session::start();
        $sessionActor = $this->requireUser(true);
        if ($sessionActor === null) {
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $password = $payload['password'] ?? null;
        if (!is_string($password) || $password === '' || strlen($password) > 72) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe sua senha atual para confirmar que é você.',
            ], 422);
            return;
        }

        $result = (new LoginAuthenticationService())->authenticate(
            (string) ($sessionActor['email'] ?? ''),
            $password,
            RequestOrigin::clientIp()
        );

        if ((int) ($result['status_code'] ?? 500) === 429) {
            $retryAfter = max(1, (int) ($result['retry_after'] ?? 1));
            header('Retry-After: ' . $retryAfter);
            Router::json([
                'success' => false,
                'data' => ['retry_after' => $retryAfter],
                'message' => 'Muitas tentativas de confirmação. Aguarde antes de tentar novamente.',
            ], 429);
            return;
        }

        $verifiedActor = $result['user'] ?? null;
        if (
            (int) ($result['status_code'] ?? 500) !== 200
            || !is_array($verifiedActor)
            || (int) ($verifiedActor['id'] ?? 0) !== (int) ($sessionActor['id'] ?? 0)
            || (int) ($verifiedActor['credential_version'] ?? -1) !== (int) ($sessionActor['credential_version'] ?? 0)
        ) {
            unset($_SESSION['pending_recent_auth']);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Senha incorreta ou conta indisponível para confirmação.',
            ], 401);
            return;
        }

        $_SESSION['pending_recent_auth'] = [
            'user_id' => (int) $verifiedActor['id'],
            'credential_version' => (int) ($verifiedActor['credential_version'] ?? 0),
            'issued_at' => time(),
        ];

        Router::json([
            'success' => true,
            'data' => [
                'expires_in' => RecentAuthenticationService::PENDING_TTL_SECONDS,
                'delivery_failed' => (bool) ($result['delivery_failed'] ?? false),
            ],
            'message' => !empty($result['delivery_failed'])
                ? 'Senha confirmada, mas o código não pôde ser entregue. Tente novamente.'
                : 'Senha confirmada. Digite o código enviado ao seu e-mail.',
        ]);
    }

    #[OA\Post(
        path: '/auth/recent-auth/verify',
        operationId: 'authRecentAuthenticationVerify',
        summary: 'Concluir autenticação recente com segundo fator',
        description: 'Consome o código e autoriza operações sensíveis na sessão atual por 15 minutos.',
        tags: ['Autenticação'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code'],
                properties: [new OA\Property(property: 'code', type: 'string', pattern: '^\\d{6}$')]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Autenticação recente válida por 15 minutos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Fluxo expirado, identidade inelegível ou desafio indisponível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Código inválido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Atraso progressivo ou limite excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function verifyRecentAuthentication(): void
    {
        Session::start();
        $sessionActor = $this->requireUser(true);
        if ($sessionActor === null) {
            return;
        }

        $pending = $_SESSION['pending_recent_auth'] ?? [];
        if (
            !is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== (int) ($sessionActor['id'] ?? 0)
            || (int) ($pending['credential_version'] ?? -1) !== (int) ($sessionActor['credential_version'] ?? 0)
            || (int) ($pending['issued_at'] ?? 0) < time() - RecentAuthenticationService::PENDING_TTL_SECONDS
        ) {
            unset($_SESSION['pending_recent_auth']);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'A confirmação expirou. Informe sua senha novamente.',
            ], 401);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $code = trim((string) ($payload['code'] ?? ''));

        try {
            $verifiedActor = (new TwoFactorVerificationService())->verify(
                (int) $pending['user_id'],
                (int) $pending['credential_version'],
                $code,
                RequestOrigin::clientIp()
            );
        } catch (TwoFactorVerificationException $exception) {
            if ($exception->challengeInvalidated()) {
                unset($_SESSION['pending_recent_auth']);
            }
            if ($exception->retryAfter() !== null) {
                header('Retry-After: ' . $exception->retryAfter());
            }
            Router::json([
                'success' => false,
                'data' => $exception->retryAfter() === null
                    ? []
                    : ['retry_after' => $exception->retryAfter()],
                'message' => $exception->challengeInvalidated()
                    ? 'A confirmação não está mais disponível. Informe sua senha novamente.'
                    : $exception->getMessage(),
            ], $exception->statusCode());
            return;
        }

        if ((int) ($verifiedActor['id'] ?? 0) !== (int) ($sessionActor['id'] ?? 0)) {
            unset($_SESSION['pending_recent_auth']);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Não foi possível confirmar a identidade atual.',
            ], 401);
            return;
        }

        if (!Session::regenerate()) {
            unset($_SESSION['pending_recent_auth']);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Não foi possível proteger a confirmação. Tente novamente.',
            ], 500);
            return;
        }

        unset($_SESSION['pending_recent_auth']);
        $_SESSION['recent_auth'] = RecentAuthenticationService::verifiedState($verifiedActor);

        Router::json([
            'success' => true,
            'data' => ['valid_for_seconds' => RecentAuthenticationService::TTL_SECONDS],
            'message' => 'Identidade confirmada. Operações sensíveis estão liberadas por 15 minutos.',
        ]);
    }

    #[OA\Post(
        path: '/logout',
        operationId: 'authLogout',
        summary: 'Encerrar sessão',
        description: 'Exige sessão e token CSRF, expira o cookie, destrói a sessão PHP e redireciona para /login/. Não retorna JSON.',
        tags: ['Autenticação'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 303, description: 'Sessão encerrada; redirecionamento para /login/.'),
            new OA\Response(response: 302, description: 'Sessão ausente; redirecionamento para /login/.'),
            new OA\Response(response: 403, description: 'Token CSRF inválido.'),
        ]
    )]
    public function logout(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        Logger::write('Logout', 'INFO', [
            'user_id' => (int) ($user['id'] ?? 0),
            'email' => (string) ($user['email'] ?? ''),
        ]);

        if (!Session::destroy(true)) {
            Logger::write('Logout cleanup incomplete', 'ERROR', [
                'user_id' => (int) ($user['id'] ?? 0),
            ]);
        }

        http_response_code(303);
        header('Location: /login/');
    }

    public function forgotPasswordForm(): void
    {
        Session::start();
        $this->authSensitivePageHeaders();
        $title = 'Recuperar senha';
        require VIEW_PATH . '/auth/recuperar_senha.php';
    }

    #[OA\Post(
        path: '/auth/senha/recuperar',
        operationId: 'authRequestPasswordRecovery',
        summary: 'Solicitar recuperação de senha',
        description: 'Aceita o pedido em resposta uniforme e enfileira o e-mail quando a identidade for elegível.',
        tags: ['Autenticação'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Resposta genérica, sem revelar se a conta existe.'),
            new OA\Response(response: 429, description: 'Limite por origem ou global excedido; inclui Retry-After.'),
        ]
    )]
    public function requestReset(): void
    {
        Session::start();
        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $email = (string) ($payload['email'] ?? '');

        $result = (new PasswordRecoveryRequestService())->request(
            $email,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
        );

        if ($result['status_code'] === 429) {
            $retryAfter = max(1, (int) ($result['retry_after'] ?? 1));
            header('Retry-After: ' . $retryAfter);
            Router::json([
                'success' => false,
                'data' => ['retry_after' => $retryAfter],
                'message' => 'Muitas solicitações. Aguarde antes de tentar novamente.',
            ], 429);
            return;
        }

        Router::json([
            'success' => true,
            'data' => [],
            'message' => 'Se o e-mail estiver cadastrado, você receberá as instruções em instantes.',
        ]);

        $queueId = (int) ($result['queue_id'] ?? 0);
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

    public function resetForm(): void
    {
        Session::start();
        $this->authSensitivePageHeaders();

        if (array_key_exists('cancel', $_GET)) {
            unset(
                $_SESSION['password_reset_grant'],
                $_SESSION['password_reset_landing_error']
            );
            Session::regenerate();
            header('Location: /login/', true, 303);
            return;
        }

        $token = trim((string) ($_GET['token'] ?? ''));
        $title = 'Redefinir senha';

        if ($token !== '') {
            if (!$this->passwordResetTokenIsUsable($token)) {
                unset($_SESSION['password_reset_grant']);
                $_SESSION['password_reset_landing_error'] = true;
                header('Location: /senha/redefinir/', true, 303);
                return;
            }

            Session::regenerate();
            $_SESSION['password_reset_grant'] = [
                'token' => $token,
                'exchange' => bin2hex(random_bytes(32)),
                'expires_at' => time() + 300,
            ];
            header('Location: /senha/redefinir/', true, 303);
            return;
        }

        if (!empty($_SESSION['password_reset_landing_error'])) {
            unset($_SESSION['password_reset_landing_error']);
            $error = 'Link inválido ou expirado.';
            $exchange = '';
            require VIEW_PATH . '/auth/redefinir_senha.php';
            return;
        }

        $grant = $_SESSION['password_reset_grant'] ?? null;
        if (
            !is_array($grant)
            || (int) ($grant['expires_at'] ?? 0) < time()
            || preg_match('/^[a-f0-9]{64}$/', (string) ($grant['token'] ?? '')) !== 1
            || preg_match('/^[a-f0-9]{64}$/', (string) ($grant['exchange'] ?? '')) !== 1
            || !$this->passwordResetTokenIsUsable((string) $grant['token'])
        ) {
            unset($_SESSION['password_reset_grant']);
            $error = 'Link inválido ou expirado.';
            $exchange = '';
            require VIEW_PATH . '/auth/redefinir_senha.php';
            return;
        }

        $error = '';
        $exchange = (string) $grant['exchange'];
        require VIEW_PATH . '/auth/redefinir_senha.php';
    }

    public function doReset(): void
    {
        Session::start();
        $payload  = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $exchange = trim((string) ($payload['exchange'] ?? ''));
        $grant = $_SESSION['password_reset_grant'] ?? null;
        $usesSessionGrant = is_array($grant)
            && (int) ($grant['expires_at'] ?? 0) >= time()
            && preg_match('/^[a-f0-9]{64}$/', $exchange) === 1
            && hash_equals((string) ($grant['exchange'] ?? ''), $exchange);
        $token = $usesSessionGrant
            ? (string) ($grant['token'] ?? '')
            : trim((string) ($payload['token'] ?? ''));
        $password = (string) ($payload['password'] ?? '');
        $confirm  = (string) ($payload['password_confirm'] ?? '');

        try {
            $result = (new PasswordResetCompletionService())->complete(
                $token,
                $password,
                $confirm,
                $this->directClientIp()
            );
        } catch (PasswordResetCompletionException $exception) {
            if ($usesSessionGrant && in_array($exception->reasonCode(), [
                'invalid_token_format',
                'token_invalid_or_expired',
                'invitation_target_invalid',
                'target_not_found',
                'token_already_consumed',
            ], true)) {
                unset($_SESSION['password_reset_grant']);
            }
            Router::json([
                'success' => false,
                'data' => [],
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
            return;
        }

        if ($usesSessionGrant) {
            unset($_SESSION['password_reset_grant']);
        }

        $notificationQueueId = (int) ($result['notification_queue_id'] ?? 0);
        $activatedUserId = (int) ($result['activated_user_id'] ?? 0);
        $credentialVersion = (int) ($result['credential_version'] ?? 0);
        unset($result['notification_queue_id'], $result['activated_user_id'], $result['credential_version']);

        if (!empty($result['invitation_activated']) && $activatedUserId > 0 && $credentialVersion > 0) {
            try {
                $challenge = (new InvitationSecondFactorService())->issue($activatedUserId, $credentialVersion);
                Session::regenerate();
                $_SESSION['pending_2fa'] = [
                    'user_id' => $activatedUserId,
                    'credential_version' => $credentialVersion,
                    'source' => 'invitation_acceptance',
                    'issued_at' => time(),
                ];
                $result['redirect'] = '/auth/2fa/';
                $result['requires_2fa'] = true;
                $result['two_factor_delivery_failed'] = (bool) ($challenge['delivery_failed'] ?? false);
            } catch (Throwable $exception) {
                Logger::write('Invitation 2FA handoff failed', 'ERROR', [
                    'user_id' => $activatedUserId,
                    'error_class' => $exception::class,
                ]);
                $result['redirect'] = '/login/';
                $result['requires_2fa'] = false;
                $result['two_factor_delivery_failed'] = true;
            }
        }

        Router::json([
            'success' => true,
            'data' => $result,
            'message' => $result['invitation_activated']
                ? (!empty($result['requires_2fa'])
                    ? (!empty($result['two_factor_delivery_failed'])
                        ? 'Conta ativada. Não foi possível enviar o código; solicite um novo na próxima tela.'
                        : 'Conta ativada. Confirme o código enviado para concluir o acesso.')
                    : 'Conta ativada, mas não foi possível iniciar a verificação. Faça login para continuar.')
                : 'Senha redefinida com sucesso.',
        ]);

        if ($notificationQueueId > 0) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            (new AuthEmailOutboxDispatcher())->dispatch($notificationQueueId);
        }
    }

    private function passwordResetTokenIsUsable(string $plainToken): bool
    {
        if (preg_match('/^[a-f0-9]{64}$/', $plainToken) !== 1) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT 1 FROM user_password_reset_tokens
             WHERE token_hash = :token_hash
               AND expires_at > NOW()
               AND used_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['token_hash' => hash('sha256', $plainToken)]);

        return $statement->fetchColumn() !== false;
    }

    private function authSensitivePageHeaders(): void
    {
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; base-uri 'none'; connect-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'none'; img-src 'self' data:; script-src 'self'; style-src 'self'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
    }

    public function twoFactorForm(): void
    {
        Session::start();
        $this->authSensitivePageHeaders();

        if (empty($_SESSION['pending_2fa'])) {
            header('Location: /login/');
            return;
        }

        if (!$this->pendingCredentialIsCurrent()) {
            unset($_SESSION['pending_2fa']);
            header('Location: /login/');
            return;
        }

        $title = 'Verificação em dois fatores';
        require VIEW_PATH . '/auth/2fa.php';
    }

    #[OA\Post(
        path: '/auth/2fa/verificar',
        operationId: 'authVerifyTwoFactor',
        summary: 'Verificar e consumir o código de segundo fator',
        tags: ['Autenticação'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code'],
                properties: [
                    new OA\Property(property: 'code', type: 'string', pattern: '^\\d{6}$', example: '123456'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Código consumido e login concluído.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Sessão/desafio inválido ou identidade inelegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Código inválido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Atraso progressivo ou limite compartilhado excedido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 500, description: 'Falha interna de verificação.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function verify2fa(): void
    {
        Session::start();

        if (empty($_SESSION['pending_2fa'])) {
            Router::json(['success' => false, 'data' => [], 'message' => 'Sessão expirada. Faça login novamente.'], 401);
            return;
        }

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $code = trim((string) ($payload['code'] ?? ''));
        $pending = $_SESSION['pending_2fa'];

        try {
            $user = (new TwoFactorVerificationService())->verify(
                (int) ($pending['user_id'] ?? 0),
                (int) ($pending['credential_version'] ?? 0),
                $code,
                $this->directClientIp()
            );
        } catch (TwoFactorVerificationException $exception) {
            if ($exception->challengeInvalidated()) {
                unset($_SESSION['pending_2fa']);
            }
            if ($exception->retryAfter() !== null) {
                header('Retry-After: ' . $exception->retryAfter());
            }
            Router::json([
                'success' => false,
                'data' => [],
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
            return;
        }

        unset($_SESSION['pending_2fa']);
        $this->finalizeLogin($user);
    }

    #[OA\Post(
        path: '/auth/2fa/reenviar',
        operationId: 'authResendTwoFactor',
        summary: 'Reenviar código do segundo fator',
        description: 'Rotaciona o desafio após revalidar identidade e limites compartilhados; não aceita identificador no corpo.',
        tags: ['Autenticação'],
        responses: [
            new OA\Response(response: 200, description: 'Novo código entregue e desafio confirmado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Fluxo, identidade ou desafio não elegível.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Cooldown ou limite compartilhado excedido; inclui Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Falha de entrega; desafio anterior preservado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function resend2fa(): void
    {
        Session::start();

        if (empty($_SESSION['pending_2fa'])) {
            Router::json(['success' => false, 'data' => [], 'message' => 'Sessão expirada. Faça login novamente.'], 401);
            return;
        }

        $pending = $_SESSION['pending_2fa'];
        $sessionFlowExpiresAt = (string) ($pending['source'] ?? '') === 'invitation_acceptance'
            ? (int) ($pending['issued_at'] ?? 0) + 600
            : null;
        try {
            $result = (new TwoFactorResendService())->resend(
                (int) ($pending['user_id'] ?? 0),
                (int) ($pending['credential_version'] ?? 1),
                $this->directClientIp(),
                $sessionFlowExpiresAt
            );
        } catch (TwoFactorResendException $exception) {
            if ($exception->challengeInvalidated()) {
                unset($_SESSION['pending_2fa']);
            }
            if ($exception->retryAfter() !== null) {
                header('Retry-After: ' . $exception->retryAfter());
            }
            Router::json([
                'success' => false,
                'data' => $exception->retryAfter() === null
                    ? []
                    : ['retry_after' => $exception->retryAfter()],
                'message' => $exception->getMessage(),
            ], $exception->statusCode());
            return;
        }

        Router::json([
            'success' => true,
            'data' => $result,
            'message' => 'Código reenviado para o seu e-mail.',
        ]);
    }

    private function finalizeLogin(array $user): void
    {
        $isSuperAdmin = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN;

        $features = $isSuperAdmin
            ? []
            : json_decode((string) ($user['features'] ?? '[]'), true);

        if (!is_array($features)) {
            $features = [];
        }

        $permissions = $this->loadPermissions((string) $user['role'], (int) $user['id']);

        Session::regenerate();

        $_SESSION['user'] = [
            'id'          => (int) $user['id'],
            'tenant_id'   => $isSuperAdmin ? null : (int) $user['tenant_id'],
            'tenant_name' => $isSuperAdmin ? '' : (string) ($user['tenant_name'] ?? ''),
            'name'        => (string) $user['name'],
            'email'       => (string) $user['email'],
            'role'        => (string) $user['role'],
            'features'    => $features,
            'permissions' => $permissions,
            'credential_version' => (int) ($user['credential_version'] ?? 0),
        ];
        $_SESSION['tenant_id']    = $isSuperAdmin ? null : (int) $user['tenant_id'];
        $_SESSION['role']         = (string) $user['role'];
        $_SESSION['last_activity'] = time();
        $_SESSION['recent_auth'] = RecentAuthenticationService::verifiedState($user);
        unset($_SESSION['is_impersonating'], $_SESSION['impersonation'], $_SESSION['impersonation_original']);

        $this->auditLog('LOGIN', 'users', (int) $user['id'], [], [
            'email' => (string) $user['email'],
            'role'  => (string) $user['role'],
        ], $isSuperAdmin ? null : (int) $user['tenant_id']);

        Logger::write('Login successful', 'INFO', [
            'user_id'   => (int) $user['id'],
            'email'     => (string) $user['email'],
            'role'      => (string) $user['role'],
            'tenant_id' => $isSuperAdmin ? null : (int) $user['tenant_id'],
        ]);

        Router::json([
            'success' => true,
            'data'    => [
                'redirect' => $this->redirectForRole((string) $user['role']),
                'user'     => $_SESSION['user'],
            ],
            'message' => 'Login realizado com sucesso.',
        ]);
    }

    private function redirectForRole(string $role): string
    {
        $permissions = $this->loadPermissions($role);

        return in_array(Permissions::PANEL_SHZ_ACCESS, $permissions, true)
            ? '/admin/shz/'
            : '/app/home/';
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

    private function pendingCredentialIsCurrent(): bool
    {
        $pending = $_SESSION['pending_2fa'] ?? [];
        $userId = (int) ($pending['user_id'] ?? 0);
        // Desafios iniciados antes da migration equivalem à versão inicial.
        $pendingVersion = array_key_exists('credential_version', $pending)
            ? (int) $pending['credential_version']
            : 1;

        if ($userId <= 0 || $pendingVersion <= 0) {
            return false;
        }

        if (
            (string) ($pending['source'] ?? '') === 'invitation_acceptance'
            && (int) ($pending['issued_at'] ?? 0) < time() - 600
        ) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT credential_version, status, credential_activated_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $current = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($current)
            && (int) ($current['credential_version'] ?? 0) === $pendingVersion
            && (int) ($current['status'] ?? 0) === 1
            && ($current['credential_activated_at'] ?? null) !== null;
    }

    private function directClientIp(): string
    {
        return RequestOrigin::clientIp();
    }
}
