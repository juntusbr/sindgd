<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title ?? 'Recuperar senha') ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/auth_sensitive.css">
    <script src="/assets/js/password_recovery.js" defer></script>
</head>
<body class="login-clean" data-bs-theme="dark">
<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="pageToast" class="toast border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>
        </div>
    </div>
</div>

<main class="login-clean-shell">
    <form class="login-clean-card" id="passwordRecoveryForm" action="/auth/senha/recuperar/" method="post">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark"  src="/assets/img/brand/sindg-shz-logo-dark.svg"  alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>
        <p class="text-muted small text-center mb-3">Informe o e-mail da sua conta. Se estiver cadastrado, enviaremos as instruções de recuperação.</p>
        <div class="mb-3">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" class="form-control login-clean-input" id="email" name="email" autocomplete="username" inputmode="email" maxlength="180" placeholder="seu@email.com" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary w-100 login-clean-submit" id="submitBtn">Enviar instruções</button>
        <div class="text-center mt-3">
            <a class="link-secondary small" href="/login/">Voltar ao login</a>
        </div>
    </form>

    <div class="login-clean-card d-none" id="successMsg">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark"  src="/assets/img/brand/sindg-shz-logo-dark.svg"  alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>
        <p class="text-center mb-3 login-clean-message">Verifique sua caixa de entrada. Se o e-mail estiver cadastrado, você receberá as instruções em instantes.</p>
        <a class="btn btn-secondary w-100" href="/login/">Voltar ao login</a>
    </div>
</main>

</body>
</html>
