(function () {
    'use strict';

    const verifyButton = document.getElementById('verifyBtn');
    const resendButton = document.getElementById('resendBtn');
    const resendCooldown = document.getElementById('resendCooldown');
    const codeInput = document.getElementById('code');
    const toast = document.getElementById('pageToast');
    const toastBody = toast ? toast.querySelector('.toast-body') : null;
    const toastClose = toast ? toast.querySelector('[data-toast-close]') : null;
    let toastTimer = null;
    let cooldownTimer = null;

    if (!verifyButton || !resendButton || !resendCooldown || !codeInput || !toast || !toastBody) {
        return;
    }

    function hideToast() {
        toast.classList.remove('is-visible');
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
            toastTimer = null;
        }
    }

    function showToast(message, type) {
        toastBody.textContent = String(message || 'Não foi possível concluir a operação.');
        toast.classList.toggle('is-success', type === 'success');
        toast.classList.add('is-visible');
        if (toastTimer !== null) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(hideToast, 5000);
    }

    if (toastClose) {
        toastClose.addEventListener('click', hideToast);
    }

    codeInput.addEventListener('input', function () {
        codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
    });

    verifyButton.addEventListener('click', function () {
        const code = codeInput.value.replace(/\D/g, '');
        if (code.length !== 6) {
            showToast('Digite o código de 6 dígitos.');
            return;
        }

        verifyButton.classList.add('btn-loading');
        verifyButton.disabled = true;

        fetch('/auth/2fa/verificar/', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
            body: JSON.stringify({code: code}),
        })
            .then(async function (response) {
                return {status: response.status, payload: await response.json()};
            })
            .then(function (result) {
                if (result.payload.success) {
                    window.location.assign(
                        result.payload.data && result.payload.data.redirect
                            ? result.payload.data.redirect
                            : '/app/dashboard/'
                    );
                    return;
                }

                showToast(result.payload.message || 'Código inválido.');
                verifyButton.classList.remove('btn-loading');
                verifyButton.disabled = false;
                if (result.status === 401) {
                    window.setTimeout(function () {
                        window.location.assign('/login/');
                    }, 2000);
                }
            })
            .catch(function () {
                showToast('Erro de comunicação com o servidor.');
                verifyButton.classList.remove('btn-loading');
                verifyButton.disabled = false;
            });
    });

    codeInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            verifyButton.click();
        }
    });

    function startCooldown(seconds) {
        resendButton.classList.add('d-none');
        resendCooldown.classList.remove('d-none');

        let remaining = seconds;
        resendCooldown.textContent = 'Reenviar em ' + remaining + 's';

        cooldownTimer = window.setInterval(function () {
            remaining -= 1;
            if (remaining <= 0) {
                window.clearInterval(cooldownTimer);
                cooldownTimer = null;
                resendButton.classList.remove('d-none');
                resendCooldown.classList.add('d-none');
                resendButton.disabled = false;
                return;
            }
            resendCooldown.textContent = 'Reenviar em ' + remaining + 's';
        }, 1000);
    }

    resendButton.addEventListener('click', function () {
        resendButton.disabled = true;

        fetch('/auth/2fa/reenviar/', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
        })
            .then(async function (response) {
                return {status: response.status, payload: await response.json()};
            })
            .then(function (result) {
                if (result.payload.success) {
                    showToast(result.payload.message || 'Código reenviado para o seu e-mail.', 'success');
                    startCooldown(Number(result.payload.data?.cooldown_seconds || 60));
                    return;
                }
                showToast(result.payload.message || 'Não foi possível reenviar.');
                if (result.status === 429) {
                    startCooldown(Number(result.payload.data?.retry_after || 60));
                    return;
                }
                if (result.status === 401) {
                    window.setTimeout(function () {
                        window.location.assign('/login/');
                    }, 2000);
                    return;
                }
                resendButton.disabled = false;
            })
            .catch(function () {
                showToast('Erro de comunicação com o servidor.');
                resendButton.disabled = false;
            });
    });
}());
