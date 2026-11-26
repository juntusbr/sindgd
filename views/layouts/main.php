<?php

declare(strict_types=1);

use App\Core\Session;
use App\Security\Permissions;
use App\Security\Roles;

$title = $title ?? 'Portal SindG-SHZ';
$view = $view ?? '';
$user = $user ?? [];
$features = $user['features'] ?? [];
$permissions = $user['permissions'] ?? [];

if (is_string($features)) {
    $features = json_decode($features, true) ?: [];
}

if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}

$hasFeature = static fn (string $feature): bool => in_array($feature, is_array($features) ? $features : [], true);
$hasPermission = static fn (string $permission): bool => in_array($permission, is_array($permissions) ? $permissions : [], true);
$panel = $panel ?? ($hasPermission(Permissions::PANEL_SHZ_ACCESS) ? 'shz' : 'tenant');
$defaultTheme = $theme ?? ($panel === 'shz' ? 'dark' : 'light');
$isShzPanel = $panel === 'shz';
$isSuperAdmin = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN;
$isTenantProfile = in_array((string) ($user['role'] ?? ''), [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true);
$isImpersonating = $isSuperAdmin && !empty($_SESSION['is_impersonating']);
$showShzMenu = $isSuperAdmin && !$isImpersonating && $hasPermission(Permissions::PANEL_SHZ_ACCESS);
$showTenantMenu = ($isTenantProfile || $isImpersonating) && $hasPermission(Permissions::PANEL_TENANT_ACCESS);
$impersonatedTenantName = (string) ($_SESSION['impersonation']['tenant_name'] ?? ($user['tenant_name'] ?? 'Tenant'));
$supportExpiresAt = (int) ($_SESSION['impersonation']['expires_at'] ?? 0);
$brand = $isShzPanel ? 'SHZ Master' : 'SindG-SHZ';
$panelClass = $isShzPanel ? 'panel-shz' : 'panel-tenant';
$roleLabel = match ($user['role'] ?? '') {
    'super_admin' => 'Super Admin',
    'admin_sindicato' => 'Admin Sindicato',
    'operador_sindicato' => 'Operador Sindicato',
    default => 'Usuário',
};
$userInitials = implode('', array_map(
    static fn(string $w): string => mb_strtoupper(mb_substr($w, 0, 1)),
    array_slice(array_filter(explode(' ', trim($user['name'] ?? ''))), 0, 2)
));
if ($userInitials === '') {
    $userInitials = 'U';
}
$baseUrl = defined('BASE_URL') ? (string) BASE_URL : '';
$url = static fn (string $path): string => $baseUrl . $path;
$asset = static function (string $path) use ($baseUrl): string {
    $file = dirname(__DIR__, 2) . '/public' . $path;
    $version = is_file($file) ? (string) filemtime($file) : '1';
    return $baseUrl . $path . '?v=' . rawurlencode($version);
};
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$tablerIcon = static function (string $icon): string {
    return match ($icon) {
        'home' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M5 12l-2 0l9 -9l9 9l-2 0"></path><path d="M5 12v7a2 2 0 0 0 2 2h3m10 -9v7a2 2 0 0 1 -2 2h-3"></path><path d="M9 21v-6a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v6"></path></svg>',
        'building' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21l18 0"></path><path d="M9 8l1 0"></path><path d="M9 12l1 0"></path><path d="M9 16l1 0"></path><path d="M14 8l1 0"></path><path d="M14 12l1 0"></path><path d="M14 16l1 0"></path><path d="M5 21l0 -14a2 2 0 0 1 2 -2l10 0a2 2 0 0 1 2 2l0 14"></path></svg>',
        'users' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M9 7a4 4 0 1 0 8 0a4 4 0 0 0 -8 0"></path><path d="M17 11v1a3 3 0 0 1 -3 3h-2a3 3 0 0 1 -3 -3v-1"></path><path d="M5 21v-2a4 4 0 0 1 4 -4h6a4 4 0 0 1 4 4v2"></path></svg>',
        'wallet' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M17 8v-2a2 2 0 0 0 -2 -2h-10a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2"></path><path d="M20 8h-9a2 2 0 0 0 0 4h9v-4z"></path></svg>',
        'receipt' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3m0 2a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v14l-3 -2l-3 2l-3 -2l-3 2z"></path><path d="M9 7l6 0"></path><path d="M9 11l6 0"></path></svg>',
        'calculator' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z"></path><path d="M8 7l8 0"></path><path d="M8 11l0 .01"></path><path d="M12 11l0 .01"></path><path d="M16 11l0 .01"></path><path d="M8 15l0 .01"></path><path d="M12 15l0 .01"></path><path d="M16 15l0 .01"></path></svg>',
        'certificate' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M7 18a4.6 4.4 0 0 1 0 -9a5 4.8 0 0 1 9 1a4.6 4.4 0 0 1 1 8.8"></path><path d="M12 16l0 6"></path><path d="M9 19l3 -3l3 3"></path></svg>',
        'file' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"></path><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z"></path></svg>',
        'report' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19l16 0"></path><path d="M4 15l4 -5l4 3l4 -6l4 4"></path><path d="M4 5l0 14"></path></svg>',
        'mail' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2z"></path><path d="M3 7l9 6l9 -6"></path></svg>',
        'settings' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.572 1.065c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.065 -2.572c-1.756 -.426 -1.756 -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.572 -1.065z"></path><path d="M9 12a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"></path></svg>',
        'history' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8l0 4l2 2"></path><path d="M3.05 11a9 9 0 1 1 .5 4m-.5 5v-5h5"></path></svg>',
        'database' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6m-8 0a8 3 0 1 0 16 0a8 3 0 1 0 -16 0"></path><path d="M4 6v6a8 3 0 0 0 16 0v-6"></path><path d="M4 12v6a8 3 0 0 0 16 0v-6"></path></svg>',
        'briefcase' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 7m0 2a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v9a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2z"></path><path d="M8 7v-2a2 2 0 0 1 2 -2h4a2 2 0 0 1 2 2v2"></path><path d="M12 12l0 .01"></path><path d="M3 13a20 20 0 0 0 18 0"></path></svg>',
        'currency-dollar' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M16.7 8a3 3 0 0 0 -2.7 -2h-4a3 3 0 0 0 0 6h4a3 3 0 0 1 0 6h-4a3 3 0 0 1 -2.7 -2"></path><path d="M12 3v3m0 12v3"></path></svg>',
        'tool' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M7 10h3v-3l-3.5 -3.5a6 6 0 0 1 8 8l6 6a2 2 0 0 1 -3 3l-6 -6a6 6 0 0 1 -8 -8l3.5 3.5"></path></svg>',
        'building-bank' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 21l18 0"></path><path d="M3 10l18 0"></path><path d="M5 6l7 -3l7 3"></path><path d="M4 10l0 11"></path><path d="M20 10l0 11"></path><path d="M8 14l0 3"></path><path d="M12 14l0 3"></path><path d="M16 14l0 3"></path></svg>',
        'chart-bar' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 12m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M9 8m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v8a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M15 4m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v12a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M4 20l14 0"></path></svg>',
        'tag' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M11 3l9 9a1.5 1.5 0 0 1 0 2l-6 6a1.5 1.5 0 0 1 -2 0l-9 -9v-4a2 2 0 0 1 2 -2h6z"></path><path d="M9 7l.01 0"></path></svg>',
        'send' => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M10 14l11 -11"></path><path d="M21 3l-6.5 17.5l-4 -4l-4 -4z"></path></svg>',
        default => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-1" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"></circle></svg>',
    };
};
$isRoute = static function (string $route) use ($currentPath): bool {
    return rtrim($currentPath, '/') === rtrim($route, '/');
};
$roadmapHomologationMessage = 'Módulo em homologação: Este recurso estará disponível na próxima atualização do roadmap.';
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="<?= htmlspecialchars($defaultTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(Session::csrfToken()) ?>">
    <title><?= htmlspecialchars($title) ?> - SindG-SHZ</title>
    <link rel="icon" href="<?= htmlspecialchars($asset('/favicon.svg')) ?>" type="image/svg+xml">
    <script>
        (function () {
            const savedTheme = localStorage.getItem('sindg_theme');
            const fallbackTheme = <?= json_encode($defaultTheme) ?>;
            const resolvedTheme = savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : fallbackTheme;
            document.documentElement.setAttribute('data-bs-theme', resolvedTheme);
        })();
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/css/tabler.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($asset('/assets/css/style.css')) ?>">
</head>
<body class="<?= htmlspecialchars($panelClass) ?>">
<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="appToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="toast-header">
            <strong class="me-auto">SindG-SHZ</strong>
            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Fechar"></button>
        </div>
        <div class="toast-body"></div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/js/tabler.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/csrf_fetch.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/recent_auth.js')) ?>" defer></script>
<script src="<?= htmlspecialchars($asset('/assets/js/credential_reset.js')) ?>" defer></script>
<script>
    window.showToast = function (message) {
        const toastElement = document.getElementById('appToast');

        if (!toastElement || typeof bootstrap === 'undefined') {
            return;
        }

        toastElement.querySelector('.toast-body').textContent = message;
        bootstrap.Toast.getOrCreateInstance(toastElement).show();
    };
</script>
<script src="<?= htmlspecialchars($asset('/assets/js/cep_lookup.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/cnpj_lookup.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/cnae_lookup.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/bank_lookup.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/searchable_select.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/boleto_generator.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/copy_helper.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/action_buttons.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/table_pager.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/button_loading.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/loading_helper.js')) ?>"></script>
<script src="<?= htmlspecialchars($asset('/assets/js/page_help.js')) ?>"></script>
<?php if ($showShzMenu): ?>
    <script src="<?= htmlspecialchars($asset('/assets/js/support_mode.js')) ?>" defer></script>
<?php endif; ?>

<div class="page">
    <?php if ($isImpersonating): ?>
        <div class="support-mode-banner sticky-top">
            <div class="container-xl d-flex align-items-center justify-content-between gap-2 py-2">
                <div>
                    <strong>MODO SUPORTE:</strong>
                    acessando <?= htmlspecialchars($impersonatedTenantName) ?>
                    <?php if ($supportExpiresAt > 0): ?>
                        até <?= htmlspecialchars(date('H:i', $supportExpiresAt)) ?>.
                    <?php endif; ?>
                    <span class="small">Ao expirar, você volta ao painel SHZ sem encerrar seu login.</span>
                </div>
                <button type="button" class="btn btn-sm btn-light" id="stopImpersonationButton">Sair do Suporte</button>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($showShzMenu): ?>
        <div class="modal modal-blur fade" id="supportModeModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" id="supportModeForm">
                    <div class="modal-header">
                        <h5 class="modal-title">Iniciar modo suporte</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info" role="status">
                            Este acesso permite prestar suporte completo no sindicato selecionado. Ele dura no máximo
                            <strong>60 minutos</strong> e não renova com o uso. Chamado, finalidade, início e término ficam auditados.
                        </div>
                        <p class="text-muted small" id="supportModeTenantLabel"></p>
                        <div class="mb-3">
                            <label class="form-label" for="supportModeTicket">Número ou referência do chamado</label>
                            <input class="form-control" id="supportModeTicket" maxlength="64" minlength="3" required
                                   autocomplete="off" placeholder="Ex.: SUP-1234">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="supportModePurpose">Finalidade do acesso</label>
                            <textarea class="form-control" id="supportModePurpose" rows="3" maxlength="500" minlength="10"
                                      required placeholder="Descreva o atendimento que será realizado"></textarea>
                        </div>
                        <div class="d-none" id="supportModePasswordStep">
                            <div class="alert alert-warning py-2">
                                Sua autenticação completa tem mais de 15 minutos. Para proteger uma operação sensível,
                                confirme sua senha e o código enviado ao seu e-mail. Isso não reduz as 6 horas do login normal.
                            </div>
                            <label class="form-label" for="supportModePassword">Sua senha atual</label>
                            <input class="form-control" id="supportModePassword" type="password" maxlength="72"
                                   autocomplete="current-password">
                        </div>
                        <div class="d-none" id="supportModeCodeStep">
                            <div class="alert alert-success py-2" id="supportModeCodeMessage">
                                Senha confirmada. Digite o código de 6 dígitos enviado ao seu e-mail.
                            </div>
                            <label class="form-label" for="supportModeCode">Código de segundo fator</label>
                            <input class="form-control text-center" id="supportModeCode" inputmode="numeric"
                                   autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000">
                        </div>
                        <div class="alert alert-danger d-none mb-0 mt-3" id="supportModeError" role="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" id="supportModeSubmit">Continuar com segurança</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
    <div class="modal modal-blur fade" id="recentAuthenticationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="recentAuthenticationForm">
                <div class="modal-header">
                    <h5 class="modal-title">Confirme que é você</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <div class="fw-semibold">Proteção adicional para operação sensível</div>
                        <div class="small" id="recentAuthenticationReason"></div>
                        <div class="small mt-1">Essa confirmação libera operações sensíveis por 15 minutos e não reduz nem encerra as 6 horas do seu login normal.</div>
                    </div>
                    <div id="recentAuthenticationPasswordStep">
                        <label class="form-label" for="recentAuthenticationPassword">Sua senha atual</label>
                        <input class="form-control" id="recentAuthenticationPassword" type="password" maxlength="72"
                               autocomplete="current-password" required>
                    </div>
                    <div class="d-none" id="recentAuthenticationCodeStep">
                        <div class="alert alert-info py-2" id="recentAuthenticationCodeMessage">
                            Digite o código de 6 dígitos enviado ao seu e-mail.
                        </div>
                        <label class="form-label" for="recentAuthenticationCode">Código de segundo fator</label>
                        <input class="form-control text-center" id="recentAuthenticationCode" inputmode="numeric"
                               autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="000000">
                    </div>
                    <div class="alert alert-danger d-none mb-0 mt-3" id="recentAuthenticationError" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="recentAuthenticationSubmit">Confirmar senha</button>
                </div>
            </form>
        </div>
    </div>
    <div class="modal modal-blur fade" id="credentialResetConfirmationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="credentialResetConfirmationForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="credentialResetConfirmationTitle">Confirmar redefinição de credencial</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="credentialResetConfirmationTarget"></p>
                    <div class="alert alert-warning" id="credentialResetConfirmationImpact"></div>
                    <div class="alert alert-info mb-0">
                        Esta é uma operação sensível. Se sua autenticação completa tiver mais de 15 minutos,
                        o sistema pedirá sua senha e o código de segundo fator. Essa confirmação não reduz nem encerra
                        as 6 horas do login normal.
                    </div>
                    <div class="alert alert-danger d-none mb-0 mt-3" id="credentialResetConfirmationError" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning" id="credentialResetConfirmationSubmit">Confirmar e enviar</button>
                </div>
            </form>
        </div>
    </div>
    <aside class="navbar navbar-vertical navbar-expand-md panel-sidebar">
        <div class="container-fluid">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="Abrir navegação">
                <span class="navbar-toggler-icon"></span>
            </button>
            <h1 class="navbar-brand navbar-brand-autodark">
                <a class="sindg-brand-logo" href="<?= htmlspecialchars($isShzPanel ? $url('/admin/shz/') : $url('/app/home/')) ?>" aria-label="<?= htmlspecialchars($brand) ?>">
                    <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                    <img class="sindg-brand-logo-dark" src="/assets/img/brand/sindg-shz-logo-dark.svg" alt="" width="220" height="48">
                    <span class="visually-hidden"><?= htmlspecialchars($brand) ?></span>
                </a>
            </h1>
            <div class="collapse navbar-collapse" id="sidebar-menu">
                <ul class="navbar-nav pt-lg-3">
                    <?php if ($showShzMenu): ?>
                        <?php
                        $isShzGestao = $isRoute('/admin/shz/users')
                            || $isRoute('/admin/shz/tenants')
                            || $isRoute('/admin/shz/sindicatos')
                            || str_starts_with($currentPath, '/admin/shz/sindicato/');
                        $isShzPlataforma = $isRoute('/admin/shz/provider-settings')
                            || $isRoute('/admin/shz/privacy-notices')
                            || $isRoute('/admin/shz/email')
                            || $isRoute('/admin/shz/security');
                        $showShzGestao = $hasPermission(Permissions::USERS_VIEW) || $hasPermission(Permissions::SHZ_TENANTS_VIEW);
                        $showShzPlataforma = $isSuperAdmin || $hasPermission(Permissions::SHZ_SERVER_VIEW) || $hasPermission(Permissions::SHZ_LICENSES_VIEW);
                        ?>

                        <li class="nav-item">
                            <a class="nav-link<?= $isRoute('/admin/shz') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/')) ?>">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('home') ?></span>
                                <span class="nav-link-title">Visão Master</span>
                            </a>
                        </li>

                        <?php if ($showShzGestao): ?>
                            <li class="nav-item">
                                <a class="nav-link<?= !$isShzGestao ? ' collapsed' : '' ?>" href="#sidebar-shz-gestao" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isShzGestao ? 'true' : 'false' ?>" aria-controls="sidebar-shz-gestao">
                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('briefcase') ?></span>
                                    <span class="nav-link-title">Gestão SHZ</span>
                                </a>
                                <div class="nav-item-submenu collapse<?= $isShzGestao ? ' show' : '' ?>" id="sidebar-shz-gestao">
                                    <ul class="nav nav-sm flex-column">
                                        <?php if ($hasPermission(Permissions::SHZ_TENANTS_VIEW)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/tenants') || $isRoute('/admin/shz/sindicatos') || str_starts_with($currentPath, '/admin/shz/sindicato/') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/sindicatos/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building') ?></span>
                                                    <span class="nav-link-title">Sindicatos</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                        <?php if ($hasPermission(Permissions::USERS_VIEW)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/users') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/users/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('users') ?></span>
                                                    <span class="nav-link-title">Usuários SHZ</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </li>
                        <?php endif; ?>

                        <?php if ($showShzPlataforma): ?>
                            <li class="nav-item">
                                <a class="nav-link<?= !$isShzPlataforma ? ' collapsed' : '' ?>" href="#sidebar-shz-plataforma" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isShzPlataforma ? 'true' : 'false' ?>" aria-controls="sidebar-shz-plataforma">
                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('settings') ?></span>
                                    <span class="nav-link-title">Plataforma</span>
                                </a>
                                <div class="nav-item-submenu collapse<?= $isShzPlataforma ? ' show' : '' ?>" id="sidebar-shz-plataforma">
                                    <ul class="nav nav-sm flex-column">
                                        <?php if ($isSuperAdmin): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/provider-settings') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/provider-settings/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building-bank') ?></span>
                                                    <span class="nav-link-title">Integrações Bancárias</span>
                                                </a>
                                            </li>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/privacy-notices') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/privacy-notices/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('shield-lock') ?></span>
                                                    <span class="nav-link-title">LGPD Global</span>
                                                </a>
                                            </li>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/email') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/email/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('mail') ?></span>
                                                    <span class="nav-link-title">E-mail (SMTP)</span>
                                                </a>
                                            </li>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/admin/shz/security') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/admin/shz/security/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('shield-check') ?></span>
                                                    <span class="nav-link-title">Segurança anti-bot</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                        <?php if ($hasPermission(Permissions::SHZ_SERVER_VIEW)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="homologacao">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('database') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Servidor <span class="badge bg-primary-lt text-primary">Em Breve</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                        <?php if ($hasPermission(Permissions::SHZ_LICENSES_VIEW)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="homologacao">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Licenças e Trials <span class="badge bg-primary-lt text-primary">Em Breve</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($showTenantMenu): ?>
                        <?php
                        $isCadastros     = $isRoute('/app/contribuintes') || $isRoute('/app/escritorios') || $isRoute('/app/master-data') || $isRoute('/app/importacao-csv') || $isRoute('/app/prospeccao-rf');
                        $isFinanceiro    = $isRoute('/app/cct') || $isRoute('/app/boletos') || $isRoute('/app/arrecadacao');
                        $isConformidade  = $isRoute('/app/repis') || $isRoute('/app/audit') || $isRoute('/app/auditoria');
                        $isComunicacao   = $isRoute('/app/mala-direta') || $isRoute('/app/malling');
                        $isConfiguracoes = $isRoute('/app/institucional') || $isRoute('/app/configuracoes');
                        $canAccessBankingSettings = $isImpersonating || $hasPermission(Permissions::TENANT_CONFIGURACOES_API_BANKING);
                        $canAccessSindgCertificatesSettings = $isImpersonating || $hasPermission(Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES);
                        $showConfiguracoes = $hasPermission(Permissions::TENANT_SETTINGS_VIEW) || $hasPermission(Permissions::USERS_VIEW) || $canAccessBankingSettings || $canAccessSindgCertificatesSettings;
                        ?>

                        <!-- Home -->
                        <li class="nav-item">
                            <a class="nav-link<?= $isRoute('/app/home') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/home/')) ?>">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('home') ?></span>
                                <span class="nav-link-title">Home</span>
                            </a>
                        </li>

                        <!-- Dashboard -->
                        <li class="nav-item">
                            <a class="nav-link<?= $isRoute('/app/dashboard') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/dashboard/')) ?>">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('chart-bar') ?></span>
                                <span class="nav-link-title">Dashboard</span>
                            </a>
                        </li>

                        <!-- Relatórios -->
                        <?php if ($hasPermission(Permissions::TENANT_FEATURE_RELATORIOS) && $hasPermission(Permissions::TENANT_RELATORIOS_VIEW)): ?>
                            <li class="nav-item">
                                <?php if ($hasFeature('relatorios')): ?>
                                    <a class="nav-link<?= $isRoute('/app/relatorios') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/relatorios/')) ?>">
                                        <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('report') ?></span>
                                        <span class="nav-link-title">Relatórios</span>
                                    </a>
                                <?php else: ?>
                                    <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                        <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('report') ?></span>
                                        <span class="nav-link-title d-flex align-items-center gap-2">Relatórios <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endif; ?>

                        <!-- Grupo: Cadastros -->
                        <li class="nav-item">
                            <a class="nav-link<?= !$isCadastros ? ' collapsed' : '' ?>" href="#sidebar-cadastros" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isCadastros ? 'true' : 'false' ?>" aria-controls="sidebar-cadastros">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('briefcase') ?></span>
                                <span class="nav-link-title">Cadastros</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isCadastros ? ' show' : '' ?>" id="sidebar-cadastros">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_EMPRESAS)): ?>
                                        <?php if ($hasFeature('empresas')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/contribuintes') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/contribuintes/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building') ?></span>
                                                    <span class="nav-link-title">Contribuintes</span>
                                                </a>
                                            </li>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/prospeccao-rf') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/prospeccao-rf/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('report') ?></span>
                                                    <span class="nav-link-title">Prospecção RF</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Contribuintes <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_ESCRITORIOS)): ?>
                                        <?php if ($hasFeature('escritorios')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/escritorios') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/escritorios/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('users') ?></span>
                                                    <span class="nav-link-title">Escritórios</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('users') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Escritórios <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_MASTER_DATA_VIEW)): ?>
                                        <?php if ($hasFeature('master_data')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/master-data') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/master-data/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('database') ?></span>
                                                    <span class="nav-link-title">Cadastros Base</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('database') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Cadastros Base <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_CSV_IMPORT)): ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?= $isRoute('/app/importacao-csv') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/importacao-csv/')) ?>">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('file') ?></span>
                                                <span class="nav-link-title">Importação CSV</span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>

                        <!-- Grupo: Financeiro -->
                        <li class="nav-item">
                            <a class="nav-link<?= !$isFinanceiro ? ' collapsed' : '' ?>" href="#sidebar-financeiro" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isFinanceiro ? 'true' : 'false' ?>" aria-controls="sidebar-financeiro">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('currency-dollar') ?></span>
                                <span class="nav-link-title">Financeiro</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isFinanceiro ? ' show' : '' ?>" id="sidebar-financeiro">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_CCT) && $hasPermission(Permissions::TENANT_CCT_VIEW)): ?>
                                        <?php if ($hasFeature('cct')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/cct') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/cct/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('table') ?></span>
                                                    <span class="nav-link-title">CCT e Tabelas de Valores</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('table') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">CCT e Tabelas de Valores <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_BOLETOS) && $hasPermission(Permissions::TENANT_BOLETOS_VIEW)): ?>
                                        <?php if ($hasFeature('boletos')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/boletos') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/boletos/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('receipt') ?></span>
                                                    <span class="nav-link-title">Boletos e Guias</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('receipt') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Boletos e Guias <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($hasFeature('arrecadacao')): ?>
                                        <?php if ($hasPermission(Permissions::TENANT_ARRECADACAO_VIEW)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/arrecadacao') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/arrecadacao/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('wallet') ?></span>
                                                    <span class="nav-link-title">Arrecadação</span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <li class="nav-item">
                                            <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('wallet') ?></span>
                                                <span class="nav-link-title d-flex align-items-center gap-2">Arrecadação <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>

                        <!-- Grupo: Conformidade -->
                        <li class="nav-item">
                            <a class="nav-link<?= !$isConformidade ? ' collapsed' : '' ?>" href="#sidebar-conformidade" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isConformidade ? 'true' : 'false' ?>" aria-controls="sidebar-conformidade" title="Controles de regularidade, evidências e rastreabilidade do sindicato.">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                <span class="nav-link-title">Conformidade</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isConformidade ? ' show' : '' ?>" id="sidebar-conformidade">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_REPIS) && $hasPermission(Permissions::TENANT_REPIS_VIEW)): ?>
                                        <?php if ($hasFeature('repis')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/repis') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/repis/')) ?>" title="Valida elegibilidade REPIS e regularidade dos contribuintes no exercício.">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                    <span class="nav-link-title">REPIS</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado" title="Valida elegibilidade REPIS e regularidade dos contribuintes no exercício.">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php elseif ($hasFeature('repis')): ?>
                                        <li class="nav-item">
                                            <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="homologacao" title="Valida elegibilidade REPIS e regularidade dos contribuintes no exercício.">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-primary-lt text-primary">Em Breve</span></span>
                                            </a>
                                        </li>
                                    <?php else: ?>
                                        <li class="nav-item">
                                            <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado" title="Valida elegibilidade REPIS e regularidade dos contribuintes no exercício.">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_AUDIT)): ?>
                                        <?php if ($hasFeature('audit')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= ($isRoute('/app/audit') || $isRoute('/app/auditoria')) ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/audit/')) ?>" title="Consulta a trilha de ações auditáveis, filtros e exportação.">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('history') ?></span>
                                                    <span class="nav-link-title">Auditoria</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado" title="Consulta a trilha de ações auditáveis, filtros e exportação.">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('history') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Auditoria <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>

                        <!-- Grupo: Comunicação -->
                        <?php if ($hasPermission(Permissions::TENANT_FEATURE_MAILING) && $hasPermission(Permissions::TENANT_MAILING_VIEW)): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= !$isComunicacao ? ' collapsed' : '' ?>" href="#sidebar-comunicacao" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isComunicacao ? 'true' : 'false' ?>" aria-controls="sidebar-comunicacao">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('mail') ?></span>
                                <span class="nav-link-title">Comunicação</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isComunicacao ? ' show' : '' ?>" id="sidebar-comunicacao">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_MAILING) && $hasPermission(Permissions::TENANT_MAILING_VIEW)): ?>
                                        <?php if ($hasFeature('mailing')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/mala-direta') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/mala-direta/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('tag') ?></span>
                                                    <span class="nav-link-title">Etiquetas</span>
                                                </a>
                                            </li>
                                            <?php if ($hasPermission(Permissions::TENANT_MAILING_EMAIL)): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/malling') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/malling/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('send') ?></span>
                                                    <span class="nav-link-title">Malling</span>
                                                </a>
                                            </li>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('mail') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Mala Direta <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>
                        <?php endif; ?>

                        <!-- Grupo: Configurações -->
                        <?php if ($showConfiguracoes): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= !$isConfiguracoes ? ' collapsed' : '' ?>" href="#sidebar-configuracoes" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isConfiguracoes ? 'true' : 'false' ?>" aria-controls="sidebar-configuracoes">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('settings') ?></span>
                                <span class="nav-link-title">Configurações</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isConfiguracoes ? ' show' : '' ?>" id="sidebar-configuracoes">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_SETTINGS_VIEW) || $hasPermission(Permissions::USERS_VIEW)): ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?= $isRoute('/app/institucional') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/institucional/')) ?>">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building') ?></span>
                                                <span class="nav-link-title">Institucional e Equipe</span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canAccessBankingSettings || $canAccessSindgCertificatesSettings): ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?= $isRoute('/app/configuracoes') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/configuracoes/')) ?>">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('tool') ?></span>
                                                <span class="nav-link-title">Integrações</span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </aside>

    <header class="navbar navbar-expand-md d-print-none panel-topbar">
        <div class="container-xl">
            <div class="navbar-nav flex-row order-md-last ms-auto align-items-center gap-1">
                <button type="button" class="btn btn-sm btn-icon theme-toggle-btn" id="themeToggleButton" data-bs-toggle="tooltip" data-bs-placement="bottom">
                    <span id="themeIconSun" class="theme-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 12m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"/><path d="M3 12h1m8 -9v1m8 8h1m-9 8v1m-6.4 -15.4l.7 .7m12.1 -.7l-.7 .7m0 11.4l.7 .7m-12.1 -.7l-.7 .7"/></svg>
                    </span>
                    <span id="themeIconMoon" class="theme-icon d-none">
                        <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 3c.132 0 .263 0 .393 0a7.5 7.5 0 0 0 7.92 12.446a9 9 0 1 1 -8.313 -12.454z"/></svg>
                    </span>
                </button>
                <div class="nav-item dropdown ms-1">
                    <a href="#" class="nav-link px-2 d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu do usuário">
                        <span class="avatar avatar-sm header-user-avatar"><?= htmlspecialchars($userInitials) ?></span>
                        <span class="d-none d-md-flex flex-column lh-sm text-start">
                            <span class="d-block header-user-name"><?= htmlspecialchars($user['name'] ?? $brand) ?></span>
                            <span class="d-block text-muted header-user-role"><?= htmlspecialchars($roleLabel) ?></span>
                        </span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-end">
                        <div class="dropdown-item-text lh-sm">
                            <div class="fw-semibold small"><?= htmlspecialchars($user['name'] ?? '') ?></div>
                            <?php if (!empty($user['tenant_name'])): ?>
                            <div class="text-muted header-dropdown-meta"><?= htmlspecialchars($user['tenant_name']) ?></div>
                            <?php endif; ?>
                            <div class="text-muted header-dropdown-meta"><?= htmlspecialchars($roleLabel) ?></div>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item d-flex align-items-center gap-2" href="<?= htmlspecialchars($url('/app/perfil/')) ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 12m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"/><path d="M16 12v1.5a2.5 2.5 0 0 0 5 0v-1.5a9 9 0 1 0 -5.5 8.28"/></svg>
                            Meu Perfil
                        </a>
                        <div class="dropdown-divider"></div>
                        <form method="post" action="<?= htmlspecialchars($url('/logout/')) ?>" class="m-0">
                            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Session::csrfToken()) ?>">
                            <button class="dropdown-item text-danger d-flex align-items-center gap-2" type="submit">
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M14 8v-2a2 2 0 0 0 -2 -2h-7a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2 -2v-2"/><path d="M9 12h12l-3 -3m0 6l3 -3"/></svg>
                                Sair
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="page-wrapper">
        <?php require VIEW_PATH . '/' . $view; ?>
    </div>
</div>

<script>
    (function () {
        const button = document.getElementById('themeToggleButton');
        const iconSun = document.getElementById('themeIconSun');
        const iconMoon = document.getElementById('themeIconMoon');

        if (!button) {
            return;
        }

        const syncIcons = () => {
            const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            if (iconSun) iconSun.classList.toggle('d-none', !isDark);
            if (iconMoon) iconMoon.classList.toggle('d-none', isDark);
            const newTitle = isDark ? 'Mudar para modo claro' : 'Mudar para modo escuro';
            button.setAttribute('title', newTitle);
            button.setAttribute('data-bs-original-title', newTitle);
        };

        syncIcons();

        if (window.bootstrap?.Tooltip) {
            bootstrap.Tooltip.getOrCreateInstance(button, { placement: 'bottom' });
        }

        button.addEventListener('click', () => {
            const current = document.documentElement.getAttribute('data-bs-theme') || 'light';
            const next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            localStorage.setItem('sindg_theme', next);
            if (window.bootstrap?.Tooltip) {
                bootstrap.Tooltip.getInstance(button)?.dispose();
            }
            syncIcons();
            if (window.bootstrap?.Tooltip) {
                bootstrap.Tooltip.getOrCreateInstance(button, { placement: 'bottom' });
            }
        });
    })();

    (function () {
        const button = document.getElementById('stopImpersonationButton');

        if (!button) {
            return;
        }

        button.addEventListener('click', () => {
            fetch('/admin/shz/stop-impersonate/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({}),
            })
                .then(async (response) => ({
                    status: response.status,
                    payload: await response.json(),
                }))
                .then(({status, payload}) => {
                    if (status === 401) {
                        window.location.href = payload.data?.redirect || '/login/';
                        return;
                    }

                    if (!payload.success) {
                        showToast(payload.message || 'Não foi possível encerrar o modo suporte.');
                        return;
                    }

                    window.location.href = payload.data?.redirect || '/admin/shz/';
                })
                .catch(() => showToast('Não foi possível encerrar o modo suporte.'));
        });
    })();

    (function () {
        const links = document.querySelectorAll('.js-roadmap-link');

        if (!links.length) {
            return;
        }

        links.forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();

                if (link.dataset.roadmapState === 'nao_contratado') {
                    showToast('Módulo não contratado para este sindicato.');
                    return;
                }

                showToast(<?= json_encode($roadmapHomologationMessage) ?>);
            });
        });
    })();
</script>
</body>
</html>
