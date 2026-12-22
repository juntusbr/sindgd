<?php

declare(strict_types=1);

use App\Core\Router;
use App\Core\Session;
use App\Core\Logger;
use App\Controllers\ArrecadacaoController;
use App\Controllers\ConfiguracoesController;
use App\Controllers\AuthController;
use App\Controllers\BankInfraController;
use App\Controllers\BoletoController;
use App\Controllers\CompanyController;
use App\Controllers\ContributionRulesController;
use App\Controllers\DashboardController;
use App\Controllers\EscritorioController;
use App\Controllers\HolidayController;
use App\Controllers\MailingController;
use App\Controllers\MasterDataController;
use App\Controllers\RepisController;
use App\Controllers\RelatoriosController;
use App\Controllers\ShzAdminController;
use App\Controllers\PublicController;
use App\Controllers\TenantDashboardController;
use App\Controllers\TenantModuleController;
use App\Controllers\UserController;
use App\Controllers\CsvImportController;
use App\Controllers\CertificateIntegrationController;
use App\Controllers\HomeController;
use App\Controllers\WebhookController;
use App\Controllers\ProspeccaoRfController;

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('VIEW_PATH', BASE_PATH . '/views');

// Carrega variáveis do .env (se existir) sem sobrescrever as já definidas no vhost/FPM
$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $_k => $_v) {
            if (getenv($_k) === false) {
                putenv("{$_k}={$_v}");
            }
        }
    }
}
unset($_envFile, $_parsed, $_k, $_v);

$appTimezone = (string) (getenv('APP_TIMEZONE') ?: 'America/Sao_Paulo');
if (!in_array($appTimezone, timezone_identifiers_list(), true)) {
    $appTimezone = 'America/Sao_Paulo';
}
date_default_timezone_set($appTimezone);
unset($appTimezone);

define('BASE_URL', rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/'));

if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function (string $class): void {
        $prefix = 'App\\';
        $baseDir = APP_PATH . '/';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relativeClass = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (is_file($file)) {
            require $file;
        }
    });
}

/**
 * Last-resort logging for uncaught exceptions/fatal errors.
 *
 * Controller-level errors already pass through Controller::respond(), but PHP
 * fatals such as ArgumentCountError can happen before a JSON response is built.
 * Keep the user-facing response generic and put the useful diagnosis in the
 * weekly technical log.
 */
$resolveLogChannel = static function (): string {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

    if (str_starts_with($uri, '/admin/shz')) {
        return 'shz';
    }

    if (
        str_contains($uri, '/banking')
        || str_contains($uri, '/boletos')
        || str_contains($uri, '/arrecadacao/bank-statements')
        || str_contains($uri, '/webhook/')
    ) {
        return 'banking';
    }

    return 'sindg';
};

$exceptionContext = static function (array $extra = []): array {
    return array_merge([
        'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
        'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
        'tenant_id' => $_SESSION['tenant_id'] ?? ($_SESSION['user']['tenant_id'] ?? null),
    ], $extra);
};

$renderUnhandledError = static function (): void {
    if (headers_sent()) {
        return;
    }

    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
    http_response_code(500);

    if (str_starts_with($path, '/api/') || str_contains($path, '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'data' => [],
            'message' => 'Erro interno. O suporte técnico já recebeu o diagnóstico.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Erro interno</title>'
        . '<body style="font-family:Arial,sans-serif;padding:24px">'
        . '<h1>Erro interno</h1><p>O suporte técnico já recebeu o diagnóstico.</p></body>';
};

$logUnhandledException = static function (\Throwable $exception) use ($resolveLogChannel, $exceptionContext): void {
    Logger::write('Unhandled application exception', 'ERROR', $exceptionContext([
        'type' => $exception::class,
        'message' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
    ]), $resolveLogChannel());
};

set_exception_handler(static function (\Throwable $exception) use ($logUnhandledException, $renderUnhandledError): void {
    $logUnhandledException($exception);
    $renderUnhandledError();
});

register_shutdown_function(static function () use ($resolveLogChannel, $exceptionContext): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    if (!in_array((int) ($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    Logger::write('Fatal application error', 'ERROR', $exceptionContext([
        'type' => (int) ($error['type'] ?? 0),
        'message' => (string) ($error['message'] ?? ''),
        'file' => (string) ($error['file'] ?? ''),
        'line' => (int) ($error['line'] ?? 0),
    ]), $resolveLogChannel());
});

Session::start();

$requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';

if (in_array($requestMethod, ['GET', 'HEAD'], true) && $requestPath === '/favicon.ico') {
    $faviconPath = BASE_PATH . '/public/favicon.svg';
    if (is_file($faviconPath)) {
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=604800');
        header('Content-Length: ' . filesize($faviconPath));
        if ($requestMethod !== 'HEAD') {
            readfile($faviconPath);
        }
        exit;
    }

    http_response_code(204);
    exit;
}

if (
    in_array($requestMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
    && !str_starts_with($requestPath, '/assets/')
) {
    $requestBodyForLog = str_starts_with($requestPath, '/auth/') || rtrim($requestPath, '/') === '/logout'
        ? ''
        : (file_get_contents('php://input') ?: '');
    Logger::write('Operational request received', 'INFO', Logger::operationalRequestContext($requestBodyForLog));
}

$router = new Router();

if (!function_exists('lazyController')) {
    /**
     * Builds controllers only when the matched route invokes them.
     *
     * The project still uses a single front controller, but eager-loading every
     * module here makes unrelated routes sensitive to constructor failures in
     * distant modules. This proxy keeps the route table stable while reducing
     * the blast radius of module-specific changes.
     *
     * @template T of object
     * @param class-string<T> $controllerClass
     */
    function lazyController(string $controllerClass): object
    {
        return new class ($controllerClass) {
            private string $controllerClass;
            private ?object $instance = null;

            public function __construct(string $controllerClass)
            {
                $this->controllerClass = $controllerClass;
            }

            public function __call(string $method, array $arguments): mixed
            {
                $controller = $this->instance();

                return $controller->{$method}(...$arguments);
            }

            private function instance(): object
            {
                if ($this->instance === null) {
                    $class = $this->controllerClass;
                    $this->instance = new $class();
                }

                return $this->instance;
            }
        };
    }
}

$authController = lazyController(AuthController::class);
$dashboardController = lazyController(DashboardController::class);
$shzAdminController = lazyController(ShzAdminController::class);
$tenantDashboardController = lazyController(TenantDashboardController::class);
$tenantModuleController = lazyController(TenantModuleController::class);
$userController = lazyController(UserController::class);
$masterDataController = lazyController(MasterDataController::class);
$prospeccaoRfController = lazyController(ProspeccaoRfController::class);
$bankInfraController = lazyController(BankInfraController::class);
$boletoController = lazyController(BoletoController::class);
$contributionRulesController = lazyController(ContributionRulesController::class);
$companyController = lazyController(CompanyController::class);
$escritorioController = lazyController(EscritorioController::class);
$repisController = lazyController(RepisController::class);
$arrecadacaoController = lazyController(ArrecadacaoController::class);
$relatoriosController = lazyController(RelatoriosController::class);
$mailingController = lazyController(MailingController::class);
$holidayController = lazyController(HolidayController::class);
$configuracoesController = lazyController(ConfiguracoesController::class);
$csvImportController = lazyController(CsvImportController::class);
$certificateIntegrationController = lazyController(CertificateIntegrationController::class);
$webhookController = lazyController(WebhookController::class);
$homeController = lazyController(HomeController::class);
$publicController = lazyController(PublicController::class);

/*
 * Rotas iniciais do sistema.
 * Controllers reais devem ser conectados aqui conforme os módulos forem criados.
 */
$router->get('/', function (): void {
    header('Location: /login/');
});

$router->get('/login', [$authController, 'login']);
$router->post('/auth/login', [$authController, 'authenticate']);
$router->post('/auth/recent-auth', static fn (): mixed => $authController->startRecentAuthentication());
$router->post('/auth/recent-auth/verify', static fn (): mixed => $authController->verifyRecentAuthentication());
$router->post('/logout', [$authController, 'logout']);
$router->get('/auth/2fa', [$authController, 'twoFactorForm']);
$router->post('/auth/2fa/verificar', static fn (): mixed => $authController->verify2fa());
$router->post('/auth/2fa/reenviar', static fn (): mixed => $authController->resend2fa());
$router->get('/senha/recuperar', [$authController, 'forgotPasswordForm']);
$router->post('/auth/senha/recuperar', static fn (): mixed => $authController->requestReset());
$router->get('/senha/redefinir', [$authController, 'resetForm']);
$router->post('/auth/senha/redefinir', static fn (): mixed => $authController->doReset());
$router->get('/app/perfil', [$userController, 'profilePage']);
$router->post('/api/perfil', static fn (): mixed => $userController->updateOwnProfile());
$router->post('/api/perfil/senha', static fn (): mixed => $userController->changeOwnPassword());
$router->get('/privacidade/{subdominio}', static fn (array $params): mixed => $publicController->privacy($params));
$router->get('/privacidade', static fn (): mixed => $publicController->privacy([]));
$router->get('/portal/{subdominio}/boletos', static fn (array $params): mixed => $publicController->boletoPortal($params));
$router->get('/portal/boletos', static fn (): mixed => $publicController->boletoPortal([]));
$router->post('/api/public/boletos/search', static fn (): mixed => $publicController->boletoPortalSearch());

$router->get('/api/health', function (): void {
    Router::json([
        'success' => true,
        'data' => [
            'status' => 'online',
            'version' => '2.0',
        ],
        'message' => 'API operacional.',
    ]);
});

$router->get('/api/dashboard/stats', [$dashboardController, 'stats']);
$router->get('/api/integrations/certificates/repis/eligibility', [$certificateIntegrationController, 'repisEligibility']);
$router->get('/api/integrations/certificates/exercise/current', [$certificateIntegrationController, 'exerciseCurrent']);
$router->get('/api/integrations/certificates/companies/changes', [$certificateIntegrationController, 'companiesChanges']);
$router->get('/api/integrations/certificates/accountants/changes', [$certificateIntegrationController, 'accountantsChanges']);
$router->get('/api/integrations/certificates/companies', [$certificateIntegrationController, 'companiesDetail']);
$router->get('/api/integrations/certificates/accountants', [$certificateIntegrationController, 'accountantsDetail']);

$router->get('/admin/shz', [$shzAdminController, 'index']);
$router->get('/admin/shz/users', [$userController, 'masterIndex']);
$router->get('/admin/shz/api/stats', [$shzAdminController, 'stats']);
$router->get('/admin/shz/api/users', [$userController, 'masterList']);
$router->post('/admin/shz/api/users', [$userController, 'masterStore']);
$router->put('/admin/shz/api/users/{id}', static fn (array $params): mixed => $userController->masterUpdate($params));
$router->put('/admin/shz/api/users/update', static fn (): mixed => $userController->masterUpdate([]));
$router->patch('/admin/shz/api/users/{id}/status', static fn (array $params): mixed => $userController->masterToggleStatus($params));
$router->patch('/admin/shz/api/users/status', static fn (): mixed => $userController->masterToggleStatus([]));
$router->post('/admin/shz/api/users/{id}/block', static fn (array $params): mixed => $userController->masterBlock($params));
$router->post('/admin/shz/api/users/block', static fn (): mixed => $userController->masterBlock([]));
$router->post('/admin/shz/api/users/{id}/reset-password', static fn (array $params): mixed => $userController->masterResetPassword($params));
$router->post('/admin/shz/api/users/reset-password', static fn (): mixed => $userController->masterResetPassword([]));
$router->get('/admin/shz/tenants', [$shzAdminController, 'tenants']);
$router->get('/admin/shz/sindicatos', [$shzAdminController, 'tenants']);
$router->get('/admin/shz/api/sindicatos', [$shzAdminController, 'sindicatosList']);
$router->post('/admin/shz/api/sindicatos', [$shzAdminController, 'sindicatosStore']);
$router->get('/admin/shz/sindicato/detalhes/{id}', static fn (array $params): mixed => $shzAdminController->sindicatoDetails($params));
$router->get('/admin/shz/sindicato/detalhes', static fn (): mixed => $shzAdminController->sindicatoDetails([]));
$router->get('/admin/shz/api/sindicato/{id}/geral', static fn (array $params): mixed => $shzAdminController->sindicatoDetailsGeneral($params));
$router->get('/admin/shz/api/sindicato/geral', static fn (): mixed => $shzAdminController->sindicatoDetailsGeneral([]));
$router->put('/admin/shz/api/sindicato/{id}/geral', static fn (array $params): mixed => $shzAdminController->sindicatoSaveGeneral($params));
$router->put('/admin/shz/api/sindicato/geral', static fn (): mixed => $shzAdminController->sindicatoSaveGeneral([]));
$router->get('/admin/shz/api/sindicato/{id}/usuarios', static fn (array $params): mixed => $shzAdminController->sindicatoDetailsUsers($params));
$router->get('/admin/shz/api/sindicato/usuarios', static fn (): mixed => $shzAdminController->sindicatoDetailsUsers([]));
$router->post('/admin/shz/api/sindicato/{id}/usuarios', static fn (array $params): mixed => $shzAdminController->sindicatoCreateUser($params));
$router->post('/admin/shz/api/sindicato/usuarios', static fn (): mixed => $shzAdminController->sindicatoCreateUser([]));
$router->put('/admin/shz/api/sindicato/{id}/usuarios/{user_id}', static fn (array $params): mixed => $shzAdminController->sindicatoUpdateUser($params));
$router->put('/admin/shz/api/sindicato/usuario', static fn (): mixed => $shzAdminController->sindicatoUpdateUser([]));
$router->post('/admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password', static fn (array $params): mixed => $shzAdminController->sindicatoResetUserPassword($params));
$router->post('/admin/shz/api/sindicato/usuario/reset-password', static fn (): mixed => $shzAdminController->sindicatoResetUserPassword([]));
$router->get('/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes', static fn (array $params): mixed => $shzAdminController->sindicatoUserPermissions($params));
$router->get('/admin/shz/api/sindicato/usuario/permissoes', static fn (): mixed => $shzAdminController->sindicatoUserPermissions([]));
$router->post('/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes', static fn (array $params): mixed => $shzAdminController->sindicatoSaveUserPermissions($params));
$router->post('/admin/shz/api/sindicato/usuario/permissoes', static fn (): mixed => $shzAdminController->sindicatoSaveUserPermissions([]));
$router->get('/admin/shz/api/sindicato/{id}/limites-modulos', static fn (array $params): mixed => $shzAdminController->sindicatoDetailsLimitsFeatures($params));
$router->get('/admin/shz/api/sindicato/limites-modulos', static fn (): mixed => $shzAdminController->sindicatoDetailsLimitsFeatures([]));
$router->post('/admin/shz/api/sindicato/{id}/limites-modulos', static fn (array $params): mixed => $shzAdminController->sindicatoSaveLimitsFeatures($params));
$router->post('/admin/shz/api/sindicato/limites-modulos', static fn (): mixed => $shzAdminController->sindicatoSaveLimitsFeatures([]));
$router->get('/admin/shz/api/sindicato/{id}/auditoria', static fn (array $params): mixed => $shzAdminController->sindicatoAudit($params));
$router->get('/admin/shz/api/sindicato/auditoria', static fn (): mixed => $shzAdminController->sindicatoAudit([]));
$router->post('/admin/shz/api/sindicato/{id}/quick-action', static fn (array $params): mixed => $shzAdminController->sindicatoQuickAction($params));
$router->post('/admin/shz/api/sindicato/quick-action', static fn (): mixed => $shzAdminController->sindicatoQuickAction([]));
$router->get('/admin/shz/api/sindicato/{tenant_id}/integration-tokens', static fn (array $params): mixed => $certificateIntegrationController->tokensList($params));
$router->get('/admin/shz/api/sindicato/integration-tokens', static fn (): mixed => $certificateIntegrationController->tokensList([]));
$router->post('/admin/shz/api/sindicato/{tenant_id}/integration-tokens', static fn (array $params): mixed => $certificateIntegrationController->tokensStore($params));
$router->post('/admin/shz/api/sindicato/integration-tokens', static fn (): mixed => $certificateIntegrationController->tokensStore([]));
$router->post('/admin/shz/api/sindicato/{tenant_id}/integration-tokens/{token_id}/revoke', static fn (array $params): mixed => $certificateIntegrationController->tokensRevoke($params));
$router->post('/admin/shz/api/sindicato/integration-tokens/revoke', static fn (): mixed => $certificateIntegrationController->tokensRevoke([]));
$router->post('/admin/shz/api/sindicato/{tenant_id}/integration-tokens/{token_id}/rotate', static fn (array $params): mixed => $certificateIntegrationController->tokensRotate($params));
$router->post('/admin/shz/api/sindicato/integration-tokens/rotate', static fn (): mixed => $certificateIntegrationController->tokensRotate([]));
$router->get('/admin/shz/api/sindicato/{tenant_id}/integration-logs', static fn (array $params): mixed => $certificateIntegrationController->integrationLogsList($params));
$router->get('/admin/shz/api/sindicato/integration-logs', static fn (): mixed => $certificateIntegrationController->integrationLogsList([]));
$router->get('/admin/shz/api/sindicato/{tenant_id}/sindg-certificates', static fn (array $params): mixed => $certificateIntegrationController->sindgCertificatesStatus($params));
$router->get('/admin/shz/api/sindicato/sindg-certificates', static fn (): mixed => $certificateIntegrationController->sindgCertificatesStatus([]));
$router->post('/admin/shz/api/sindicato/{tenant_id}/sindg-certificates', static fn (array $params): mixed => $certificateIntegrationController->sindgCertificatesStore($params));
$router->post('/admin/shz/api/sindicato/sindg-certificates', static fn (): mixed => $certificateIntegrationController->sindgCertificatesStore([]));
$router->delete('/admin/shz/api/sindicato/{tenant_id}/sindg-certificates', static fn (array $params): mixed => $certificateIntegrationController->sindgCertificatesDelete($params));
$router->delete('/admin/shz/api/sindicato/sindg-certificates', static fn (): mixed => $certificateIntegrationController->sindgCertificatesDelete([]));
$router->get('/admin/shz/api/sindicato/{id}/public-boleto-portal', static fn (array $params): mixed => $shzAdminController->sindicatoPublicBoletoPortal($params));
$router->get('/admin/shz/api/sindicato/public-boleto-portal', static fn (): mixed => $shzAdminController->sindicatoPublicBoletoPortal([]));
$router->post('/admin/shz/api/sindicato/{id}/public-boleto-portal', static fn (array $params): mixed => $shzAdminController->sindicatoSavePublicBoletoPortal($params));
$router->post('/admin/shz/api/sindicato/public-boleto-portal', static fn (): mixed => $shzAdminController->sindicatoSavePublicBoletoPortal([]));
$router->get('/admin/shz/api/sindicato/{id}/public-boleto-portal/usage', static fn (array $params): mixed => $shzAdminController->sindicatoPublicBoletoPortalUsage($params));
$router->get('/admin/shz/api/sindicato/public-boleto-portal/usage', static fn (): mixed => $shzAdminController->sindicatoPublicBoletoPortalUsage([]));
$router->get('/admin/shz/api/sindicato/{id}/ui-preferences', static fn (array $params): mixed => $shzAdminController->sindicatoUiPreferences($params));
$router->get('/admin/shz/api/sindicato/ui-preferences', static fn (): mixed => $shzAdminController->sindicatoUiPreferences([]));
$router->post('/admin/shz/api/sindicato/{id}/ui-preferences', static fn (array $params): mixed => $shzAdminController->sindicatoSaveUiPreferences($params));
$router->post('/admin/shz/api/sindicato/ui-preferences', static fn (): mixed => $shzAdminController->sindicatoSaveUiPreferences([]));
$router->post('/admin/shz/impersonate', [$shzAdminController, 'impersonate']);
$router->post('/admin/shz/stop-impersonate', [$shzAdminController, 'stopImpersonating']);
$router->get('/admin/shz/privacy-notices', [$shzAdminController, 'privacyNoticesPage']);
$router->get('/admin/shz/api/privacy-notices', [$shzAdminController, 'privacyNoticesList']);
$router->post('/admin/shz/api/privacy-notices', static fn (): mixed => $shzAdminController->privacyNoticesSave());
$router->delete('/admin/shz/api/privacy-notices', static fn (): mixed => $shzAdminController->privacyNoticesDelete());
$router->get('/admin/shz/email', [$shzAdminController, 'smtpPage']);
$router->get('/api/admin/shz/smtp', [$shzAdminController, 'getSmtp']);
$router->post('/api/admin/shz/smtp', static fn (): mixed => $shzAdminController->saveSmtp());
$router->post('/api/admin/shz/smtp/test', static fn (): mixed => $shzAdminController->testSmtp());
$router->get('/admin/shz/security', [$shzAdminController, 'antiBotPage']);
$router->get('/admin/shz/api/security/antibot', [$shzAdminController, 'antiBotSettings']);
$router->post('/admin/shz/api/security/antibot', static fn (): mixed => $shzAdminController->saveAntiBotSettings());
$router->get('/admin/shz/provider-settings', [$shzAdminController, 'providerSettingsPage']);
$router->get('/admin/shz/api/provider-settings', [$shzAdminController, 'providerSettingsList']);
$router->post('/admin/shz/api/provider-settings', static fn (): mixed => $shzAdminController->providerSettingsUpdate());
$router->put('/admin/shz/api/provider-settings', static fn (): mixed => $shzAdminController->providerSettingsUpdate());
$router->post('/admin/shz/api/provider-settings/certificate', [$shzAdminController, 'providerSettingsUploadCertificate']);
$router->get('/admin/shz/api/bank-logos', [$shzAdminController, 'bankLogosList']);
$router->put('/admin/shz/api/bank-logos', static fn (): mixed => $shzAdminController->bankLogosUpdate());
$router->get('/admin/shz/api/boleto-templates', [$shzAdminController, 'boletoTemplatesList']);
$router->put('/admin/shz/api/boleto-templates', static fn (): mixed => $shzAdminController->boletoTemplatesUpdate());

$router->get('/app/home', [$homeController, 'index']);
$router->get('/app/dashboard', [$tenantDashboardController, 'index']);
$router->get('/app/repis', [$repisController, 'index']);
$router->get('/app/contribuintes', [$tenantModuleController, 'companies']);
$router->get('/app/contribuintes/duplicatas', [$tenantModuleController, 'duplicatasReview']);

// Prospecção RF (base da Receita Federal via API CNPJ) — fase 1, somente consulta
$router->get('/app/prospeccao-rf', [$prospeccaoRfController, 'index']);
$router->get('/api/prospeccao-rf/settings', [$prospeccaoRfController, 'settings']);
$router->post('/api/prospeccao-rf/settings', [$prospeccaoRfController, 'settingsSave']);
$router->get('/api/prospeccao-rf/suggest-cities', [$prospeccaoRfController, 'suggestCities']);
$router->get('/api/prospeccao-rf/municipios', [$prospeccaoRfController, 'municipios']);
$router->get('/api/prospeccao-rf/conferencia', [$prospeccaoRfController, 'conferencia']);
$router->get('/api/prospeccao-rf/search', [$prospeccaoRfController, 'search']);
$router->post('/api/prospeccao-rf/status', [$prospeccaoRfController, 'statusSave']);
$router->get('/api/prospeccao-rf/empresa', [$prospeccaoRfController, 'empresa']);
$router->get('/api/prospeccao-rf/competencia', [$prospeccaoRfController, 'competencia']);
$router->get('/api/contribuintes/duplicatas', [$tenantModuleController, 'duplicatasDecisoes']);
$router->post('/api/contribuintes/duplicatas', static fn (): mixed => $tenantModuleController->duplicatasDecisao([]));
$router->post('/api/contribuintes/duplicatas/arquivar', static fn (): mixed => $tenantModuleController->duplicatasArquivar([]));
$router->get('/app/escritorios', [$escritorioController, 'index']);
$router->get('/app/regions', [$tenantModuleController, 'regions']);
$router->get('/app/cnaes', [$tenantModuleController, 'cnaes']);
$router->get('/app/arrecadacao', [$tenantDashboardController, 'arrecadacao']);
$router->get('/app/arrecadacao/imprimir', [$arrecadacaoController, 'printDashboard']);
$router->get('/app/relatorios', [$tenantDashboardController, 'relatorios']);
$router->get('/app/relatorios/imprimir', [$relatoriosController, 'printReport']);
$router->get('/app/mala-direta', [$mailingController, 'index']);
$router->get('/app/mala-direta/etiquetas', [$mailingController, 'labels']);
$router->get('/app/malling', [$mailingController, 'mailingIndex']);
$router->get('/mala-direta/descadastro', [$mailingController, 'optOut']);
$router->get('/app/boletos', [$tenantModuleController, 'boletos']);
$router->get('/app/calculator', [$tenantModuleController, 'calculator']);
$router->get('/app/cct', [$tenantDashboardController, 'cct']);
$router->get('/app/audit', [$tenantModuleController, 'audit']);
$router->get('/app/auditoria', [$tenantModuleController, 'audit']);
$router->get('/app/audit/index.php', [$tenantModuleController, 'audit']);
$router->get('/app/auditoria/index.php', [$tenantModuleController, 'audit']);
$router->get('/app/institucional', [$tenantModuleController, 'institucional']);
$router->get('/app/institucional/portal-cnpjs-nao-cadastrados-impressao', [$tenantModuleController, 'publicPortalNotFoundPrint']);
$router->get('/app/institucional/portal-cnpjs-nao-cadastrados-impressao/', [$tenantModuleController, 'publicPortalNotFoundPrint']);

$router->get('/api/users', [$userController, 'list']);
$router->get('/api/users/usage', [$userController, 'usage']);
$router->post('/api/users', [$userController, 'store']);
$router->put('/api/users/{id}', static fn (array $params): mixed => $userController->update($params));
$router->put('/api/users', static fn (): mixed => $userController->update([]));
$router->patch('/api/users/{id}/status', static fn (array $params): mixed => $userController->toggleStatus($params));
$router->patch('/api/users/status', static fn (): mixed => $userController->toggleStatus([]));
$router->post('/api/users/{id}/block', static fn (array $params): mixed => $userController->block($params));
$router->post('/api/users/block', static fn (): mixed => $userController->block([]));
$router->post('/api/users/{id}/reset-password', static fn (array $params): mixed => $userController->resetPassword($params));
$router->post('/api/users/reset-password', static fn (): mixed => $userController->resetPassword([]));
$router->get('/api/tenants', [$userController, 'tenants']);
$router->get('/api/audit', [$tenantModuleController, 'auditList']);
$router->get('/api/audit/export', [$tenantModuleController, 'auditExport']);
$router->get('/api/contribuintes', [$companyController, 'list']);
$router->post('/api/contribuintes', [$companyController, 'store']);
$router->put('/api/contribuintes', static fn (): mixed => $companyController->update([]));
$router->patch('/api/contribuintes/status', static fn (): mixed => $companyController->toggleStatus([]));
$router->delete('/api/contribuintes', static fn (): mixed => $companyController->destroy([]));
$router->get('/api/contribuintes/form-data', [$companyController, 'formData']);
$router->get('/api/escritorios', [$escritorioController, 'list']);
$router->post('/api/escritorios', [$escritorioController, 'store']);
$router->put('/api/escritorios', static fn (): mixed => $escritorioController->update([]));
$router->patch('/api/escritorios/status', static fn (): mixed => $escritorioController->toggleStatus([]));
$router->delete('/api/escritorios', static fn (): mixed => $escritorioController->destroy([]));
$router->get('/api/escritorios/active-companies', static fn (): mixed => $escritorioController->activeCompanies([]));
$router->post('/api/escritorios/reassign-companies', static fn (): mixed => $escritorioController->reassignCompanies([]));
$router->get('/api/regions', [$tenantModuleController, 'regionsList']);
$router->get('/api/cnaes', [$tenantModuleController, 'cnaesList']);
$router->post('/api/cnaes', [$tenantModuleController, 'cnaesStore']);
$router->put('/api/cnaes', static fn (): mixed => $tenantModuleController->cnaesUpdate([]));
$router->get('/api/arrecadacao/stats', [$arrecadacaoController, 'stats']);
$router->get('/api/arrecadacao/by-type', [$arrecadacaoController, 'byType']);
$router->get('/api/arrecadacao/by-accountant', [$arrecadacaoController, 'byAccountant']);
$router->get('/api/arrecadacao/by-city', [$arrecadacaoController, 'byCity']);
$router->get('/api/arrecadacao/overdue', [$arrecadacaoController, 'overdue']);
$router->get('/api/arrecadacao/batches', [$arrecadacaoController, 'batches']);
$router->get('/api/arrecadacao/payments', [$arrecadacaoController, 'payments']);
$router->get('/api/arrecadacao/export', [$arrecadacaoController, 'export']);
$router->get('/api/arrecadacao/bank-statements/accounts', [$arrecadacaoController, 'bankStatementAccounts']);
$router->get('/api/arrecadacao/bank-statements', [$arrecadacaoController, 'bankStatements']);
$router->post('/api/arrecadacao/bank-statements/query', [$arrecadacaoController, 'bankStatementQuery']);
$router->get('/api/arrecadacao/bank-statements/entries', [$arrecadacaoController, 'bankStatementEntries']);
$router->get('/api/arrecadacao/bank-statements/export', [$arrecadacaoController, 'bankStatementExport']);
$router->get('/api/arrecadacao/reconciliation/runs', [$arrecadacaoController, 'reconciliationRuns']);
$router->post('/api/arrecadacao/reconciliation/run', [$arrecadacaoController, 'reconciliationRun']);
$router->get('/api/arrecadacao/reconciliation/items', [$arrecadacaoController, 'reconciliationItems']);
$router->get('/api/arrecadacao/reconciliation/candidates', [$arrecadacaoController, 'reconciliationCandidates']);
$router->post('/api/arrecadacao/reconciliation/resolve', [$arrecadacaoController, 'reconciliationResolve']);
$router->get('/api/arrecadacao/collection-balance',        [$arrecadacaoController, 'collectionBalance']);
$router->get('/app/arrecadacao/print-balance',             [$arrecadacaoController, 'printBalance']);
$router->get('/api/relatorios/form-data', [$relatoriosController, 'formData']);
$router->get('/api/relatorios/financial', [$relatoriosController, 'financial']);
$router->get('/api/relatorios/payments', [$relatoriosController, 'payments']);
$router->get('/api/relatorios/open', [$relatoriosController, 'open']);
$router->get('/api/relatorios/overdue', [$relatoriosController, 'overdue']);
$router->get('/api/relatorios/by-dimension', [$relatoriosController, 'byDimension']);
$router->get('/api/relatorios/company-summary', [$relatoriosController, 'companySummary']);
$router->get('/api/relatorios/contribuintes', [$relatoriosController, 'contribuintes']);
$router->get('/api/relatorios/escritorios', [$relatoriosController, 'escritorios']);
$router->get('/api/relatorios/master-data', [$relatoriosController, 'masterData']);
$router->get('/api/relatorios/repis-protocols', [$relatoriosController, 'repisProtocols']);
$router->get('/api/relatorios/export', [$relatoriosController, 'export']);
$router->get('/api/mailing/form-data', [$mailingController, 'formData']);
$router->get('/api/mailing/recipients', [$mailingController, 'recipients']);
$router->get('/api/mailing/export', [$mailingController, 'export']);
$router->get('/api/mailing/templates', [$mailingController, 'templates']);
$router->post('/api/mailing/templates', [$mailingController, 'templateStore']);
$router->put('/api/mailing/templates', static fn (): mixed => $mailingController->templateUpdate([]));
$router->delete('/api/mailing/templates', static fn (): mixed => $mailingController->templateDelete([]));
$router->get('/api/mailing/email-templates', [$mailingController, 'emailTemplates']);
$router->post('/api/mailing/email-templates', [$mailingController, 'emailTemplateStore']);
$router->put('/api/mailing/email-templates', static fn (): mixed => $mailingController->emailTemplateUpdate([]));
$router->delete('/api/mailing/email-templates', static fn (): mixed => $mailingController->emailTemplateDelete([]));
$router->get('/api/mailing/campaigns', [$mailingController, 'campaigns']);
$router->get('/api/mailing/campaigns/preview', [$mailingController, 'campaignPreview']);
$router->post('/api/mailing/campaigns', [$mailingController, 'campaignCreate']);
$router->get('/api/mailing/queue', [$mailingController, 'queue']);
$router->post('/api/mailing/queue/retry', [$mailingController, 'queueRetry']);
$router->delete('/api/mailing/campaigns', static fn (): mixed => $mailingController->campaignCancel([]));
$router->post('/api/mailing/email-templates/preview', [$mailingController, 'emailTemplatePreview']);
$router->post('/api/mailing/process', [$mailingController, 'processEmailQueue']);
$router->get('/api/contribution-types', [$contributionRulesController, 'typesList']);
$router->post('/api/contribution-types', [$contributionRulesController, 'typesStore']);
$router->put('/api/contribution-types', static fn (): mixed => $contributionRulesController->typesUpdate([]));
$router->delete('/api/contribution-types', static fn (): mixed => $contributionRulesController->typesDestroy([]));
$router->patch('/api/contribution-types/status', static fn (): mixed => $contributionRulesController->typesToggleStatus([]));
$router->post('/api/contribution-types/apply-companies', static fn (): mixed => $contributionRulesController->typesApplyToCompanies([]));
$router->get('/api/contribution-types/form-data', [$contributionRulesController, 'typesFormData']);
$router->get('/api/contribution-rates', [$contributionRulesController, 'ratesList']);
$router->post('/api/contribution-rates', [$contributionRulesController, 'ratesStore']);
$router->put('/api/contribution-rates', static fn (): mixed => $contributionRulesController->ratesUpdate([]));
$router->delete('/api/contribution-rates', static fn (): mixed => $contributionRulesController->ratesDestroy([]));
$router->patch('/api/contribution-rates/description', static fn (): mixed => $contributionRulesController->ratesDescriptionUpdate([]));
$router->patch('/api/contribution-rates/status', static fn (): mixed => $contributionRulesController->ratesToggleStatus([]));
$router->get('/api/contribution-rates/form-data', [$contributionRulesController, 'ratesFormData']);
$router->get('/api/boletos', [$boletoController, 'list']);
$router->post('/api/boletos/generate', [$boletoController, 'generate']);
$router->get('/api/boletos/generation-diagnostics', [$boletoController, 'generationDiagnostics']);
$router->get('/api/boletos/generation-jobs/status', [$boletoController, 'generationJobStatus']);
$router->post('/api/boletos/generation-jobs/process', [$boletoController, 'processGenerationJob']);
$router->get('/api/boletos/tools/print-list', [$boletoController, 'toolsPrintList']);
$router->get('/api/boletos/tools/print-batches', [$boletoController, 'toolsPrintBatches']);
$router->post('/api/boletos/tools/print-batch-mark', [$boletoController, 'toolsPrintBatchMark']);
$router->post('/api/boletos/tools/print-batch-clear-marks', [$boletoController, 'toolsPrintBatchClearMarks']);
$router->post('/api/boletos/tools/cancel-batch', [$boletoController, 'toolsCancelBatch']);
$router->get('/api/boletos/payment-preview', [$boletoController, 'paymentPreview']);
$router->patch('/api/boletos/payment', static fn (): mixed => $boletoController->payment([]));
$router->patch('/api/boletos/void', static fn (): mixed => $boletoController->voidPayment([]));
$router->patch('/api/boletos/void/restore', static fn (): mixed => $boletoController->restoreVoidedPayment([]));
$router->patch('/api/boletos/status', static fn (): mixed => $boletoController->status([]));
$router->post('/api/boletos/delete', static fn (): mixed => $boletoController->softDelete([]));
$router->post('/api/boletos/guias/delete-filtered', [$boletoController, 'deleteFilteredGuias']);
$router->patch('/api/boletos/due-date', static fn (): mixed => $boletoController->updateDueDate());
$router->get('/api/boletos/second-copy', [$boletoController, 'secondCopy']);
$router->get('/api/boletos/remittances', [$boletoController, 'remittances']);
$router->get('/api/boletos/remittances/eligible', [$boletoController, 'remittanceEligible']);
$router->post('/api/boletos/remittances/generate', [$boletoController, 'generateRemittance']);
$router->get('/api/boletos/remittances/download', [$boletoController, 'downloadRemittance']);
$router->get('/api/boletos/remittances/items', [$boletoController, 'remittanceItems']);
$router->get('/api/boletos/remittances/export', [$boletoController, 'exportRemittanceItems']);
$router->get('/api/boletos/instructions', [$boletoController, 'instructions']);
$router->get('/api/boletos/instructions/eligible', [$boletoController, 'instructionEligible']);
$router->post('/api/boletos/instructions/generate', [$boletoController, 'generateInstruction']);
$router->get('/api/boletos/instructions/download', [$boletoController, 'downloadInstruction']);
$router->get('/api/boletos/returns', [$boletoController, 'returns']);
$router->get('/api/boletos/returns/items', [$boletoController, 'returnItems']);
$router->get('/api/boletos/returns/divergences', [$boletoController, 'returnDivergences']);
$router->get('/api/boletos/returns/candidates', [$boletoController, 'returnCandidates']);
$router->post('/api/boletos/returns/upload', [$boletoController, 'uploadReturn']);
$router->post('/api/boletos/returns/sitcs-log', [$boletoController, 'uploadSitcsLog']);
$router->post('/api/boletos/returns/reconcile', [$boletoController, 'reconcileReturnItem']);
$router->post('/api/boletos/email', [$boletoController, 'sendEmail']);
$router->get('/api/boletos/email/batch', [$boletoController, 'countEmailBatch']);
$router->post('/api/boletos/email/batch', [$boletoController, 'sendEmailBatch']);
$router->get('/api/boletos/email/history', [$boletoController, 'emailHistory']);
$router->get('/api/boletos/email/history/', [$boletoController, 'emailHistory']);
$router->post('/api/boletos/email/history/retry', [$boletoController, 'retryEmailHistory']);
$router->post('/api/boletos/email/history/retry-all', [$boletoController, 'retryEmailHistoryAll']);
$router->get('/api/boletos/form-data', [$boletoController, 'formData']);
$router->get('/app/boletos/segunda-via', [$boletoController, 'secondCopyPrint']);
$router->get('/app/boletos/homologacao-sitcs', [$boletoController, 'sitcsHomologationPrint']);
$router->get('/app/boletos/homologacao-sitcs-dv-suite', [$boletoController, 'sitcsHomologationDvSuitePrint']);
$router->get('/app/boletos/homologacao-sitcs-dv-suite/', [$boletoController, 'sitcsHomologationDvSuitePrint']);
$router->get('/api/boletos/sitcs-homologation-suggested-nosso-numero', [$boletoController, 'sitcsHomologationSuggestedNossoNumero']);
$router->get('/boleto', [$boletoController, 'publicSecondCopy']);
$router->get('/boleto/pacote', [$boletoController, 'publicBundleSecondCopy']);
$router->get('/boleto/pacote/', [$boletoController, 'publicBundleSecondCopy']);
$router->get('/app/boletos/impressao-lote', [$boletoController, 'toolsBatchPrint']);
$router->get('/app/boletos/email-historico-impressao', [$boletoController, 'emailHistoryPrint']);
$router->get('/app/boletos/email-historico-impressao/', [$boletoController, 'emailHistoryPrint']);
$router->get('/api/repis', [$repisController, 'list']);
$router->get('/api/repis/form-data', [$repisController, 'formData']);
$router->post('/api/repis/validate', [$repisController, 'validate']);
$router->post('/api/repis/validate-batch', [$repisController, 'validateBatch']);
$router->post('/api/repis/override', static fn (): mixed => $repisController->override([]));
$router->post('/api/repis/settings', [$repisController, 'settingsSave']);
$router->get('/api/repis/companies',    [$repisController, 'companySearch']);
$router->get('/api/repis/protocols',    [$repisController, 'listProtocols']);
$router->post('/api/repis/protocols',   [$repisController, 'createProtocol']);
$router->patch('/api/repis/protocols',  [$repisController, 'updateProtocol']);
$router->delete('/api/repis/protocols', [$repisController, 'deleteProtocol']);
$router->get('/api/repis/sindg-balance', [$repisController, 'sindgBalance']);
$router->get('/api/calculator', [$tenantModuleController, 'calculatorData']);
$router->get('/api/settings', [$tenantModuleController, 'settingsData']);
$router->post('/api/settings/profile', [$tenantModuleController, 'profileSave']);
$router->post('/api/settings/profile-logo', [$tenantModuleController, 'profileLogoUpload']);
$router->post('/api/settings/public-portal', [$tenantModuleController, 'publicPortalSettingsSave']);
$router->get('/api/settings/public-portal/usage', [$tenantModuleController, 'publicPortalUsage']);
$router->get('/api/settings/boleto-template', [$tenantModuleController, 'boletoTemplateData']);
$router->post('/api/settings/boleto-template', [$tenantModuleController, 'boletoTemplateSave']);
$router->get('/api/settings/boleto-email', [$tenantModuleController, 'boletoEmailSettingsData']);
$router->post('/api/settings/boleto-email', [$tenantModuleController, 'boletoEmailSettingsSave']);
$router->get('/api/settings/mailing', [$tenantModuleController, 'mailingSettingsData']);
$router->post('/api/settings/mailing', [$tenantModuleController, 'mailingSettingsSave']);
$router->get('/api/settings/operator-permissions', [$tenantModuleController, 'operatorPermissionsData']);
$router->post('/api/settings/operator-permissions', [$tenantModuleController, 'operatorPermissionsSave']);
$router->get('/api/settings/smtp', [$tenantModuleController, 'smtpSettingsData']);
$router->post('/api/settings/smtp', [$tenantModuleController, 'smtpSettingsSave']);
$router->post('/api/settings/smtp/test', [$tenantModuleController, 'smtpSettingsTest']);

$router->get('/app/configuracoes', [$configuracoesController, 'index']);
$router->get('/api/configuracoes/banking-accounts', [$configuracoesController, 'bankingAccounts']);
$router->post('/api/configuracoes/banking-credentials', [$configuracoesController, 'saveCredentials']);
$router->post('/api/configuracoes/banking-certificate', [$configuracoesController, 'uploadCertificate']);
$router->post('/api/configuracoes/banking-test', [$configuracoesController, 'testConnection']);
$router->delete('/api/configuracoes/banking-credentials', static fn (): mixed => $configuracoesController->deleteCredentials());
$router->get('/api/configuracoes/banking-logs', [$configuracoesController, 'bankingLogs']);

$router->get('/api/configuracoes/sindg-certificates', [$configuracoesController, 'sindgCertificatesStatus']);
$router->post('/api/configuracoes/sindg-certificates', [$configuracoesController, 'sindgCertificatesStore']);
$router->delete('/api/configuracoes/sindg-certificates', static fn (): mixed => $configuracoesController->sindgCertificatesDelete());

// Sentido oposto ao credential acima: token que ESTE tenant gera para o
// sistema de Certificados usar ao consultar o SindG. Até aqui só existia
// pela tela interna da SHZ Master (/admin/shz/api/sindicato/{id}/integration-tokens);
// aqui é o autosserviço do próprio tenant, tenant_id sempre da sessão.
$router->get('/api/configuracoes/sindg-certificates/tokens', static fn (): mixed => $certificateIntegrationController->tenantTokensList());
$router->post('/api/configuracoes/sindg-certificates/tokens', static fn (): mixed => $certificateIntegrationController->tenantTokensStore());
$router->post('/api/configuracoes/sindg-certificates/tokens/revoke', static fn (): mixed => $certificateIntegrationController->tenantTokensRevoke());
$router->post('/api/configuracoes/sindg-certificates/tokens/rotate', static fn (): mixed => $certificateIntegrationController->tenantTokensRotate());

$router->get('/api/boletos/retry-queue/pending', [$boletoController, 'retryQueuePending']);
$router->post('/api/boletos/retry-queue/process', [$boletoController, 'processApiRetryQueue']);
$router->post('/api/boletos/sync-bank-status', [$boletoController, 'syncBankStatus']);
$router->post('/api/boletos/poll-payments', [$boletoController, 'pollPayments']);

$router->get('/app/master-data', [$masterDataController, 'index']);

// Cadastros Base — Fase 1
// Padrão desta infra: ID via query string (?id=X), sem segmento de URL dinâmico.
$router->get('/api/master-data/cities', [$masterDataController, 'citiesList']);
$router->post('/api/master-data/cities', [$masterDataController, 'citiesStore']);
$router->post('/api/master-data/cities/resolve', [$masterDataController, 'citiesResolve']);
$router->put('/api/master-data/cities', static fn (): mixed => $masterDataController->citiesUpdate([]));
$router->patch('/api/master-data/cities/status', static fn (): mixed => $masterDataController->citiesToggleStatus([]));
$router->delete('/api/master-data/cities', static fn (): mixed => $masterDataController->citiesDestroy([]));

$router->get('/api/master-data/activities', [$masterDataController, 'activitiesList']);
$router->post('/api/master-data/activities', [$masterDataController, 'activitiesStore']);
$router->post('/api/master-data/activities/resolve', [$masterDataController, 'activitiesResolve']);
$router->put('/api/master-data/activities', static fn (): mixed => $masterDataController->activitiesUpdate([]));
$router->patch('/api/master-data/activities/status', static fn (): mixed => $masterDataController->activitiesToggleStatus([]));
$router->delete('/api/master-data/activities', static fn (): mixed => $masterDataController->activitiesDestroy([]));

$router->get('/api/master-data/regimes', [$masterDataController, 'regimesList']);
$router->post('/api/master-data/regimes', [$masterDataController, 'regimesStore']);
$router->put('/api/master-data/regimes', static fn (): mixed => $masterDataController->regimesUpdate([]));
$router->patch('/api/master-data/regimes/status', static fn (): mixed => $masterDataController->regimesToggleStatus([]));
$router->delete('/api/master-data/regimes', static fn (): mixed => $masterDataController->regimesDestroy([]));

$router->get('/api/master-data/company-sizes', [$masterDataController, 'companySizesList']);
$router->post('/api/master-data/company-sizes', [$masterDataController, 'companySizesStore']);
$router->post('/api/master-data/company-sizes/resolve', [$masterDataController, 'companySizesResolve']);
$router->put('/api/master-data/company-sizes', static fn (): mixed => $masterDataController->companySizesUpdate([]));
$router->patch('/api/master-data/company-sizes/status', static fn (): mixed => $masterDataController->companySizesToggleStatus([]));
$router->delete('/api/master-data/company-sizes', static fn (): mixed => $masterDataController->companySizesDestroy([]));

// Cadastros Base — Fase 2: Infraestrutura Bancária
$router->get('/api/master-data/banks', [$bankInfraController, 'banksList']);
$router->post('/api/master-data/banks', [$bankInfraController, 'banksStore']);
$router->put('/api/master-data/banks', static fn (): mixed => $bankInfraController->banksUpdate([]));
$router->patch('/api/master-data/banks/status', static fn (): mixed => $bankInfraController->banksToggleStatus([]));
$router->delete('/api/master-data/banks', static fn (): mixed => $bankInfraController->banksDestroy([]));

$router->get('/api/master-data/bank-branches', [$bankInfraController, 'branchesList']);
$router->post('/api/master-data/bank-branches', [$bankInfraController, 'branchesStore']);
$router->put('/api/master-data/bank-branches', static fn (): mixed => $bankInfraController->branchesUpdate([]));
$router->patch('/api/master-data/bank-branches/status', static fn (): mixed => $bankInfraController->branchesToggleStatus([]));
$router->delete('/api/master-data/bank-branches', static fn (): mixed => $bankInfraController->branchesDestroy([]));

$router->get('/api/master-data/bank-accounts', [$bankInfraController, 'accountsList']);
$router->post('/api/master-data/bank-accounts', [$bankInfraController, 'accountsStore']);
$router->put('/api/master-data/bank-accounts', static fn (): mixed => $bankInfraController->accountsUpdate([]));
$router->patch('/api/master-data/bank-accounts/status', static fn (): mixed => $bankInfraController->accountsToggleStatus([]));
$router->delete('/api/master-data/bank-accounts', static fn (): mixed => $bankInfraController->accountsDestroy([]));

$router->get('/api/master-data/holidays', [$holidayController, 'holidaysList']);
$router->post('/api/master-data/holidays', [$holidayController, 'store']);
$router->put('/api/master-data/holidays', static fn (): mixed => $holidayController->update([]));
$router->delete('/api/master-data/holidays', static fn (): mixed => $holidayController->destroy([]));
$router->get('/api/master-data/calendar-settings', [$holidayController, 'calendarSettings']);
$router->put('/api/master-data/calendar-settings', [$holidayController, 'saveCalendarSettings']);

$router->get('/app/importacao-csv', [$csvImportController, 'page']);
$router->get('/api/csv-import/template', [$csvImportController, 'template']);
$router->get('/api/csv-import/export', [$csvImportController, 'export']);
$router->get('/api/csv-import/export-presets', [$csvImportController, 'exportPresetsIndex']);
$router->post('/api/csv-import/export-presets', [$csvImportController, 'exportPresetsStore']);
$router->put('/api/csv-import/export-presets/{id}', static fn (array $params): mixed => $csvImportController->exportPresetsUpdate($params));
$router->delete('/api/csv-import/export-presets/{id}', static fn (array $params): mixed => $csvImportController->exportPresetsDestroy($params));
$router->post('/api/csv-import/preview', [$csvImportController, 'preview']);
$router->post('/api/csv-import/revalidate', [$csvImportController, 'revalidate']);
$router->post('/api/csv-import/apply', [$csvImportController, 'apply']);

$router->post('/webhook/sicoob/{tenant_id}', [$webhookController, 'sicoob']);
$router->post('/webhook/bb/{tenant_id}', [$webhookController, 'bb']);
$router->post('/webhook/sicoob', static fn (): mixed => $webhookController->sicoob(['tenant_id' => $_GET['tenant_id'] ?? 0]));
$router->post('/webhook/bb', static fn (): mixed => $webhookController->bb(['tenant_id' => $_GET['tenant_id'] ?? 0]));

$router->notFound(static function (array $context): void {
    $path = (string) ($context['path'] ?? '/');
    $method = (string) ($context['method'] ?? 'GET');

    Logger::write('Route not found', 'WARN', [
        'method' => $method,
        'path' => $path,
        'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
        'user_id' => (int) ($_SESSION['user']['id'] ?? 0),
        'tenant_id' => $_SESSION['tenant_id'] ?? ($_SESSION['user']['tenant_id'] ?? null),
    ]);

    if (str_starts_with($path, '/api/') || str_starts_with($path, '/webhook/')) {
        Router::json([
            'success' => false,
            'data' => [],
            'message' => 'Rota não encontrada.',
        ], 404);
        return;
    }

    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');

    $user = $_SESSION['user'] ?? [];
    $role = (string) ($user['role'] ?? '');
    $isLogged = is_array($user) && $user !== [];
    $isSuperAdmin = $role === 'super_admin' && empty($_SESSION['is_impersonating']);
    $title = 'Página não encontrada';
    $view = 'errors/404.php';
    $message = 'O endereço informado não existe ou não está disponível neste ambiente.';
    $primaryUrl = !$isLogged ? '/login/' : ($isSuperAdmin ? '/admin/shz/' : '/app/home/');
    $primaryLabel = !$isLogged ? 'Ir para login' : 'Voltar ao painel';

    require VIEW_PATH . '/layouts/main.php';
});

try {
    $router->dispatch(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'
    );
} catch (Throwable $exception) {
    $logUnhandledException($exception);
    $renderUnhandledError();
}
