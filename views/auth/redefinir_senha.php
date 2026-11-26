<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title ?? 'Redefinir senha') ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/auth_sensitive.css">
    <script src="/assets/js/password_reset.js" defer></script>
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
    <div class="login-clean-card">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark"  src="/assets/img/brand/sindg-shz-logo-dark.svg"  alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>

        <?php if (($error ?? '') !== ''): ?>
            <div class="alert alert-danger mb-3"><?= htmlspecialchars($error) ?></div>
            <a class="btn btn-secondary w-100" href="/senha/recuperar/">Solicitar novo link</a>
        <?php else: ?>
            <form id="passwordResetForm" action="/auth/senha/redefinir/" method="post">
                <div class="mb-3">
                    <label class="form-label" for="new_password">Nova senha</label>
                    <div class="input-group">
                        <input type="password" class="form-control login-clean-input" id="new_password" name="password" placeholder="Mínimo 12 caracteres" minlength="12" maxlength="72" autocomplete="new-password" required autofocus>
                        <button class="btn btn-outline-secondary" type="button" data-pw-toggle="new_password" tabindex="-1" aria-label="Mostrar/ocultar senha">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="new_password_confirm">Confirmar nova senha</label>
                    <div class="input-group">
                        <input type="password" class="form-control login-clean-input" id="new_password_confirm" name="password_confirm" placeholder="Repita a nova senha" minlength="12" maxlength="72" autocomplete="new-password" required>
                        <button class="btn btn-outline-secondary" type="button" data-pw-toggle="new_password_confirm" tabindex="-1" aria-label="Mostrar/ocultar senha">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 login-clean-submit" id="submitBtn">Definir nova senha</button>
                <input type="hidden" id="resetExchange" name="exchange" value="<?= htmlspecialchars($exchange ?? '', ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
            </form>
        <?php endif; ?>

        <?php if (($error ?? '') === ''): ?>
            <div class="text-center mt-3">
                <a class="link-secondary small" href="/senha/redefinir/?cancel=1">Voltar ao login</a>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
