<?php

declare(strict_types=1);

$privacySlug = strtolower(trim((string) ($_GET['tenant'] ?? '')));
if ($privacySlug === '') {
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;
    $firstLabel = explode('.', $host)[0] ?? '';
    if (!in_array($firstLabel, ['', 'www', 'sindgd', 'localhost', '127'], true)) {
        $privacySlug = $firstLabel;
    }
}
$privacyUrl = preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $privacySlug)
    ? '/privacidade/?tenant=' . rawurlencode($privacySlug)
    : '';
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title ?? 'Entrar') ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/auth_sensitive.css">
</head>
<body class="login-clean" data-bs-theme="dark">
<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="loginToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <span class="toast-body"></span>
        <button type="button" class="btn-close" data-toast-close aria-label="Fechar"></button>
    </div>
</div>

<main class="login-clean-shell">
    <form class="login-clean-card" id="loginForm" action="/auth/login/" method="post">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark" src="/assets/img/brand/sindg-shz-logo-dark.svg" alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" class="form-control login-clean-input" id="email" name="email" autocomplete="username" inputmode="email" placeholder="seu@email.com" required autofocus>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Senha</label>
            <div class="input-group">
                <input type="password" class="form-control login-clean-input" id="password" name="password" autocomplete="current-password" placeholder="Senha" required>
                <button class="btn btn-outline-secondary" type="button" data-pw-toggle="password" tabindex="-1" aria-label="Mostrar/ocultar senha">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
            </div>
        </div>
        <button type="submit" class="btn btn-primary w-100 login-clean-submit" id="loginButton">Entrar</button>
        <div class="text-center mt-3">
            <a class="link-secondary small" href="/senha/recuperar/">Esqueceu sua senha?</a>
        </div>
        <?php if ($privacyUrl !== ''): ?>
            <div class="text-center mt-3">
                <a class="link-secondary small" href="<?= htmlspecialchars($privacyUrl) ?>">Privacidade e LGPD</a>
            </div>
        <?php endif; ?>
    </form>
</main>

<script src="/assets/js/login.js" defer></script>
</body>
</html>
