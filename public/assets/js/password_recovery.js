(function () {
    'use strict';

    const form = document.getElementById('passwordRecoveryForm');
    if (!form) {
        return;
    }

    const submitBtn = document.getElementById('submitBtn');
    const toastEl = document.getElementById('pageToast');
    const successMessage = document.getElementById('successMsg');
    const emailInput = form.elements.namedItem('email');

    function showToast(message) {
        toastEl.className = 'toast is-visible';
        toastEl.querySelector('.toast-body').textContent = message;
        window.clearTimeout(window.passwordRecoveryToastTimer);
        window.passwordRecoveryToastTimer = window.setTimeout(
            () => toastEl.classList.remove('is-visible'),
            5000
        );
    }

    toastEl.querySelector('.btn-close').addEventListener('click', () => {
        toastEl.classList.remove('is-visible');
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const email = emailInput.value.trim();
        if (email === '') {
            showToast('Informe o e-mail.');
            return;
        }

        submitBtn.classList.add('btn-loading');
        submitBtn.disabled = true;

        fetch('/auth/senha/recuperar/', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({email}),
        })
            .then(async (response) => ({
                response,
                payload: await response.json(),
            }))
            .then(({response, payload}) => {
                if (payload.success) {
                    emailInput.value = '';
                    form.remove();
                    successMessage.classList.remove('d-none');
                    return;
                }

                showToast(payload.message || 'Erro ao processar solicitação.');
                if (response.status === 429) {
                    const retryAfter = Math.max(
                        1,
                        Number(response.headers.get('Retry-After') || payload.data?.retry_after || 1)
                    );
                    submitBtn.dataset.cooldown = '1';
                    submitBtn.disabled = true;
                    window.setTimeout(() => {
                        delete submitBtn.dataset.cooldown;
                        submitBtn.disabled = false;
                    }, Math.min(retryAfter, 900) * 1000);
                }
            })
            .catch(() => showToast('Erro de comunicação com o servidor.'))
            .finally(() => {
                submitBtn.classList.remove('btn-loading');
                if (submitBtn.dataset.cooldown !== '1') {
                    submitBtn.disabled = false;
                }
            });
    });
}());
