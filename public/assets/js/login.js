(function () {
    'use strict';

    const form = document.getElementById('loginForm');
    const button = document.getElementById('loginButton');
    const toast = document.getElementById('loginToast');
    const toastBody = toast ? toast.querySelector('.toast-body') : null;
    const toastClose = toast ? toast.querySelector('[data-toast-close]') : null;
    let toastTimer = null;
    let cooldownTimer = null;

    if (!form || !button || !toast || !toastBody) {
        return;
    }

    function hideToast() {
        toast.classList.remove('is-visible');
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
            toastTimer = null;
        }
    }

    function showToast(message) {
        toastBody.textContent = String(message || 'Não foi possível entrar.');
        toast.classList.add('is-visible');
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(hideToast, 5000);
    }

    if (toastClose) {
        toastClose.addEventListener('click', hideToast);
    }

    document.querySelectorAll('[data-pw-toggle]').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const input = document.getElementById(toggle.dataset.pwToggle || '');
            if (input) {
                input.type = input.type === 'password' ? 'text' : 'password';
            }
        });
    });

    function startCooldown(seconds) {
        let remaining = Math.max(1, seconds);
        button.disabled = true;
        button.textContent = 'Entrar (' + remaining + 's)';
        if (cooldownTimer !== null) {
            window.clearInterval(cooldownTimer);
        }
        cooldownTimer = window.setInterval(function () {
            remaining -= 1;
            if (remaining <= 0) {
                window.clearInterval(cooldownTimer);
                cooldownTimer = null;
                button.textContent = 'Entrar';
                button.disabled = false;
                return;
            }
            button.textContent = 'Entrar (' + remaining + 's)';
        }, 1000);
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        hideToast();
        button.classList.add('btn-loading');
        button.disabled = true;

        const email = form.elements.namedItem('email');
        const password = form.elements.namedItem('password');
        let retryAfter = 0;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    email: email ? email.value : '',
                    password: password ? password.value : '',
                }),
            });
            const payload = await response.json();

            if (!payload.success) {
                if (response.status === 429) {
                    retryAfter = Number.parseInt(response.headers.get('Retry-After') || '', 10)
                        || Number.parseInt(payload.data && payload.data.retry_after, 10)
                        || 1;
                }
                throw new Error(payload.message || 'Não foi possível entrar.');
            }

            window.location.assign(payload.data && payload.data.redirect
                ? payload.data.redirect
                : '/app/dashboard/');
        } catch (error) {
            showToast(error instanceof Error ? error.message : 'Não foi possível entrar.');
            if (retryAfter > 0) {
                startCooldown(retryAfter);
            }
        } finally {
            button.classList.remove('btn-loading');
            if (cooldownTimer === null) {
                button.disabled = false;
            }
        }
    });
}());
