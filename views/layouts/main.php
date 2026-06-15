<?php

declare(strict_types=1);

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
    <title><?= htmlspecialchars($title) ?> - SindG-SHZ</title>
    <script>
        (function () {
            const savedTheme = localStorage.getItem('sindg_theme');
            const fallbackTheme = <?= json_encode($defaultTheme) ?>;
            const resolvedTheme = savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : fallbackTheme;
            document.documentElement.setAttribute('data-bs-theme', resolvedTheme);
        })();
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/css/tabler.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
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
<script src="/assets/js/cep_lookup.js"></script>
<script src="/assets/js/cnpj_lookup.js"></script>
<script src="/assets/js/cnae_lookup.js"></script>
<script src="/assets/js/bank_lookup.js"></script>
<script src="/assets/js/searchable_select.js"></script>
<script src="/assets/js/boleto_generator.js"></script>
<script src="/assets/js/copy_helper.js"></script>
<script src="/assets/js/action_buttons.js"></script>
<script src="/assets/js/table_pager.js"></script>
<script src="/assets/js/page_help.js"></script>

<div class="page">
    <?php if ($isImpersonating): ?>
        <div class="support-mode-banner sticky-top">
            <div class="container-xl d-flex align-items-center justify-content-between gap-2 py-2">
                <div>MODO SUPORTE: Acessando dados de <?= htmlspecialchars($impersonatedTenantName) ?></div>
                <button type="button" class="btn btn-sm btn-light" id="stopImpersonationButton">Sair do Suporte</button>
            </div>
        </div>
    <?php endif; ?>
    <aside class="navbar navbar-vertical navbar-expand-lg panel-sidebar">
        <div class="container-fluid">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu" aria-controls="sidebar-menu" aria-expanded="false" aria-label="Abrir navegação">
                <span class="navbar-toggler-icon"></span>
            </button>
            <h1 class="navbar-brand navbar-brand-autodark">
                <a class="sindg-brand-logo" href="<?= htmlspecialchars($isShzPanel ? $url('/admin/shz/') : $url('/app/dashboard/')) ?>" aria-label="<?= htmlspecialchars($brand) ?>">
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
                        $isShzPlataforma = $isRoute('/admin/shz/provider-settings');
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
                        $isCadastros     = $isRoute('/app/contribuintes') || $isRoute('/app/escritorios') || $isRoute('/app/master-data') || $isRoute('/app/importacao-csv');
                        $isFinanceiro    = $isRoute('/app/cct') || $isRoute('/app/boletos') || $isRoute('/app/arrecadacao') || $isRoute('/app/relatorios');
                        $isConformidade  = $isRoute('/app/repis') || $isRoute('/app/audit') || $isRoute('/app/auditoria');
                        $isComunicacao   = $isRoute('/app/mala-direta');
                        $isConfiguracoes = $isRoute('/app/institucional') || $isRoute('/app/configuracoes');
                        $canAccessBankingSettings = $isImpersonating || $hasPermission(Permissions::TENANT_CONFIGURACOES_API_BANKING);
                        $showConfiguracoes = $hasPermission(Permissions::TENANT_SETTINGS_VIEW) || $hasPermission(Permissions::USERS_VIEW) || $canAccessBankingSettings;
                        ?>

                        <!-- Dashboard -->
                        <li class="nav-item">
                            <a class="nav-link<?= $isRoute('/app/dashboard') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/dashboard/')) ?>">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('home') ?></span>
                                <span class="nav-link-title">Dashboard</span>
                            </a>
                        </li>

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
                                                    <span class="nav-link-title">Boletos</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('receipt') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Boletos <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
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
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_RELATORIOS) && $hasPermission(Permissions::TENANT_RELATORIOS_VIEW)): ?>
                                        <?php if ($hasFeature('relatorios')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/relatorios') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/relatorios/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('report') ?></span>
                                                    <span class="nav-link-title">Relatórios</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('report') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">Relatórios <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </li>

                        <!-- Grupo: Conformidade -->
                        <li class="nav-item">
                            <a class="nav-link<?= !$isConformidade ? ' collapsed' : '' ?>" href="#sidebar-conformidade" data-bs-toggle="collapse" role="button" aria-expanded="<?= $isConformidade ? 'true' : 'false' ?>" aria-controls="sidebar-conformidade">
                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                <span class="nav-link-title">Conformidade</span>
                            </a>
                            <div class="nav-item-submenu collapse<?= $isConformidade ? ' show' : '' ?>" id="sidebar-conformidade">
                                <ul class="nav nav-sm flex-column">
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_REPIS) && $hasPermission(Permissions::TENANT_REPIS_VIEW)): ?>
                                        <?php if ($hasFeature('repis')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= $isRoute('/app/repis') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/repis/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                    <span class="nav-link-title">REPIS</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                    <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                                </a>
                                            </li>
                                        <?php endif; ?>
                                    <?php elseif ($hasFeature('repis')): ?>
                                        <li class="nav-item">
                                            <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="homologacao">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-primary-lt text-primary">Em Breve</span></span>
                                            </a>
                                        </li>
                                    <?php else: ?>
                                        <li class="nav-item">
                                            <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('certificate') ?></span>
                                                <span class="nav-link-title d-flex align-items-center gap-2">REPIS <span class="badge bg-secondary-lt text-secondary">Não Contratado</span></span>
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($hasPermission(Permissions::TENANT_FEATURE_AUDIT)): ?>
                                        <?php if ($hasFeature('audit')): ?>
                                            <li class="nav-item">
                                                <a class="nav-link<?= ($isRoute('/app/audit') || $isRoute('/app/auditoria')) ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/audit/')) ?>">
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('history') ?></span>
                                                    <span class="nav-link-title">Auditoria</span>
                                                </a>
                                            </li>
                                        <?php else: ?>
                                            <li class="nav-item">
                                                <a class="nav-link nav-link-disabled js-roadmap-link" href="#" data-roadmap-state="nao_contratado">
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
                                                    <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('mail') ?></span>
                                                    <span class="nav-link-title">Mala Direta</span>
                                                </a>
                                            </li>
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
                                    <?php if ($canAccessBankingSettings): ?>
                                        <li class="nav-item">
                                            <a class="nav-link<?= $isRoute('/app/configuracoes') ? ' active' : '' ?>" href="<?= htmlspecialchars($url('/app/configuracoes/')) ?>">
                                                <span class="nav-link-icon d-md-none d-lg-inline-block"><?= $tablerIcon('building-bank') ?></span>
                                                <span class="nav-link-title">Contas Bancárias</span>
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
                        <a class="dropdown-item text-danger d-flex align-items-center gap-2" href="<?= htmlspecialchars($url('/logout/')) ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M14 8v-2a2 2 0 0 0 -2 -2h-7a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h7a2 2 0 0 0 2 -2v-2"/><path d="M9 12h12l-3 -3m0 6l3 -3"/></svg>
                            Sair
                        </a>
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
                .then((response) => response.json())
                .then((payload) => {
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
