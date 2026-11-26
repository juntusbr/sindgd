(function () {
    'use strict';

    const form = document.getElementById('passwordResetForm');
    if (!form) {
        return;
    }

    const submitBtn = document.getElementById('submitBtn');
    const toastEl = document.getElementById('pageToast');
    const passwordInput = form.elements.namedItem('password');
    const confirmationInput = form.elements.namedItem('password_confirm');
    const exchangeInput = form.elements.namedItem('exchange');

    function showToast(message, type = 'danger') {
        toastEl.className = `toast ${type === 'success' ? 'is-success' : ''} is-visible`;
        toastEl.querySelector('.toast-body').textContent = message;
        window.clearTimeout(window.passwordResetToastTimer);
        window.passwordResetToastTimer = window.setTimeout(
            () => toastEl.classList.remove('is-visible'),
            5000
        );
    }

    function restoreSubmit() {
        submitBtn.classList.remove('btn-loading');
        submitBtn.disabled = false;
    }

    document.querySelectorAll('[data-pw-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.pwToggle);
            if (input) {
                input.type = input.type === 'password' ? 'text' : 'password';
            }
        });
    });

    toastEl.querySelector('.btn-close').addEventListener('click', () => {
        toastEl.classList.remove('is-visible');
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const password = passwordInput.value;
        const passwordConfirm = confirmationInput.value;
        const exchange = exchangeInput.value;

        if (password.length < 12) {
            showToast('A senha deve ter pelo menos 12 caracteres.');
            return;
        }
        if (new TextEncoder().encode(password).length > 72) {
            showToast('A senha deve ter no máximo 72 bytes.');
            return;
        }
        if (password !== passwordConfirm) {
            showToast('As senhas não coincidem.');
            return;
        }

        submitBtn.classList.add('btn-loading');
        submitBtn.disabled = true;

        fetch('/auth/senha/redefinir/', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({exchange, password, password_confirm: passwordConfirm}),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (payload.success) {
                    passwordInput.value = '';
                    confirmationInput.value = '';
                    exchangeInput.value = '';
                    const redirect = typeof payload.data?.redirect === 'string'
                        ? payload.data.redirect
                        : '/login/';
                    showToast(payload.message || 'Senha definida! Redirecionando…', 'success');
                    window.setTimeout(() => window.location.assign(redirect), 1500);
                    return;
                }

                showToast(payload.message || 'Não foi possível redefinir a senha.');
                restoreSubmit();
            })
            .catch(() => {
                showToast('Erro de comunicação com o servidor.');
                restoreSubmit();
            });
    });
}());
