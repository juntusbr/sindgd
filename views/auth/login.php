<?php

declare(strict_types=1);
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title ?? 'Entrar') ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/css/tabler.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="login-clean" data-bs-theme="dark">
<div class="toast-container position-fixed top-0 end-0 p-3">
    <div id="loginToast" class="toast text-bg-danger border-0" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Fechar"></button>
        </div>
    </div>
</div>

<main class="login-clean-shell">
    <form class="login-clean-card" id="loginForm" autocomplete="off">
        <div class="login-clean-brand">
            <span class="sindg-brand-logo" aria-label="SindG-SHZ">
                <img class="sindg-brand-logo-light" src="/assets/img/brand/sindg-shz-logo-light.svg" alt="" width="220" height="48">
                <img class="sindg-brand-logo-dark" src="/assets/img/brand/sindg-shz-logo-dark.svg" alt="" width="220" height="48">
                <span class="visually-hidden">SindG-SHZ</span>
            </span>
        </div>
        <div class="mb-3">
            <label class="form-label" for="email">E-mail</label>
            <input type="email" class="form-control login-clean-input" id="email" name="email" placeholder="seu@email.com" required autofocus>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Senha</label>
            <input type="password" class="form-control login-clean-input" id="password" name="password" placeholder="Senha" required>
        </div>
        <button type="submit" class="btn btn-primary w-100 login-clean-submit" id="loginButton">Entrar</button>
    </form>
</main>

<script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/js/tabler.min.js"></script>
<script>
    const form = document.getElementById('loginForm');
    const button = document.getElementById('loginButton');
    const toastElement = document.getElementById('loginToast');

    function showLoginToast(message) {
        toastElement.querySelector('.toast-body').textContent = message;
        bootstrap.Toast.getOrCreateInstance(toastElement).show();
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        button.classList.add('btn-loading');
        button.disabled = true;

        try {
            const response = await fetch('/auth/login/', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    email: form.email.value,
                    password: form.password.value,
                }),
            });
            const payload = await response.json();

            if (!payload.success) {
                throw new Error(payload.message || 'Não foi possível entrar.');
            }

            window.location.assign(payload.data.redirect || '/app/dashboard/');
        } catch (error) {
            showLoginToast(error.message);
        } finally {
            button.classList.remove('btn-loading');
            button.disabled = false;
        }
    });
</script>
</body>
</html>
