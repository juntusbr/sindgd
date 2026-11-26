(function () {
    'use strict';

    const modalElement = document.getElementById('recentAuthenticationModal');
    const form = document.getElementById('recentAuthenticationForm');
    const reason = document.getElementById('recentAuthenticationReason');
    const passwordStep = document.getElementById('recentAuthenticationPasswordStep');
    const passwordInput = document.getElementById('recentAuthenticationPassword');
    const codeStep = document.getElementById('recentAuthenticationCodeStep');
    const codeInput = document.getElementById('recentAuthenticationCode');
    const codeMessage = document.getElementById('recentAuthenticationCodeMessage');
    const errorBox = document.getElementById('recentAuthenticationError');
    const submitButton = document.getElementById('recentAuthenticationSubmit');

    if (!modalElement || !form || typeof bootstrap === 'undefined') {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    let phase = 'password';
    let continuation = null;

    function setError(message) {
        errorBox.textContent = String(message || 'Não foi possível confirmar sua identidade.');
        errorBox.classList.remove('d-none');
    }

    function clearError() {
        errorBox.textContent = '';
        errorBox.classList.add('d-none');
    }

    function setBusy(busy) {
        submitButton.disabled = busy;
        submitButton.classList.toggle('btn-loading', busy);
    }

    function showPassword() {
        phase = 'password';
        passwordStep.classList.remove('d-none');
        codeStep.classList.add('d-none');
        passwordInput.required = true;
        codeInput.required = false;
        codeInput.value = '';
        submitButton.textContent = 'Confirmar senha';
        passwordInput.focus();
    }

    function showCode(message) {
        phase = 'code';
        passwordStep.classList.add('d-none');
        codeStep.classList.remove('d-none');
        passwordInput.required = false;
        passwordInput.value = '';
        codeInput.required = true;
        codeMessage.textContent = String(message || 'Digite o código enviado ao seu e-mail.');
        submitButton.textContent = 'Confirmar código';
        codeInput.focus();
    }

    async function request(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(body),
        });
        let payload;
        try {
            payload = await response.json();
        } catch (error) {
            payload = {success: false, message: 'Resposta inválida do servidor.'};
        }
        return {status: response.status, payload};
    }

    async function confirmPassword() {
        const result = await request('/auth/recent-auth/', {password: passwordInput.value});
        if (!result.payload.success || result.payload.data?.delivery_failed) {
            setError(result.payload.message);
            passwordInput.value = '';
            passwordInput.focus();
            return;
        }
        showCode(result.payload.message);
    }

    async function confirmCode() {
        const code = codeInput.value.replace(/\D/g, '');
        if (code.length !== 6) {
            setError('Digite o código de 6 dígitos enviado ao seu e-mail.');
            return;
        }

        const result = await request('/auth/recent-auth/verify/', {code});
        if (!result.payload.success) {
            setError(result.payload.message);
            if (result.status === 401) {
                showPassword();
            }
            return;
        }

        const next = continuation;
        continuation = null;
        modal.hide();
        if (typeof next === 'function') {
            await next();
        }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        clearError();
        setBusy(true);
        try {
            if (phase === 'password') {
                await confirmPassword();
            } else {
                await confirmCode();
            }
        } catch (error) {
            setError('Erro de comunicação. A operação sensível não foi executada.');
        } finally {
            setBusy(false);
        }
    });

    codeInput.addEventListener('input', function () {
        codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
    });

    modalElement.addEventListener('hidden.bs.modal', function () {
        form.reset();
        continuation = null;
        showPassword();
        clearError();
    });

    window.SindGRecentAuthentication = {
        request(options) {
            continuation = typeof options?.onVerified === 'function' ? options.onVerified : null;
            reason.textContent = String(options?.reason || 'Confirme sua identidade para continuar.');
            clearError();
            showPassword();
            modal.show();
        },
    };
}());
