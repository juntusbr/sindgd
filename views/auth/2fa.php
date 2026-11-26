<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title ?? 'Verificação') ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/auth_sensitive.css">
</head>
<body class="login-clean" data-bs-theme="dark">
<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="pageToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
        <span class="toast-body"></span>
        <button type="button" class="btn-close" data-toast-close aria-label="Fechar"></button>
    </div>
</div>

<main class="login-clean-shell">
    <div class="login-clean-card">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark"  src="/assets/img/brand/sindg-shz-logo-dark.svg"  alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>
        <p class="text-center text-muted small mb-4">Enviamos um código de 6 dígitos para o seu e-mail. Ele expira em 10 minutos.</p>
        <div class="mb-4">
            <label class="form-label" for="code">Código de verificação</label>
            <input type="text" class="form-control login-clean-input text-center"
                   id="code" inputmode="numeric" pattern="\d{6}" maxlength="6"
                   placeholder="000000" autocomplete="one-time-code" autofocus>
        </div>
        <button type="button" class="btn btn-primary w-100 login-clean-submit" id="verifyBtn">Verificar</button>
        <div class="text-center mt-3">
            <button type="button" class="btn btn-link text-secondary small p-0" id="resendBtn">Reenviar código</button>
            <span class="text-muted small d-none" id="resendCooldown"></span>
        </div>
        <div class="text-center mt-2">
            <a class="link-secondary small" href="/login/">Voltar ao login</a>
        </div>
    </div>
</main>

<script src="/assets/js/two_factor.js" defer></script>
</body>
</html>
