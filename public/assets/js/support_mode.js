(function () {
    'use strict';

    const modalElement = document.getElementById('supportModeModal');
    const form = document.getElementById('supportModeForm');
    const tenantLabel = document.getElementById('supportModeTenantLabel');
    const ticketInput = document.getElementById('supportModeTicket');
    const purposeInput = document.getElementById('supportModePurpose');
    const passwordStep = document.getElementById('supportModePasswordStep');
    const passwordInput = document.getElementById('supportModePassword');
    const codeStep = document.getElementById('supportModeCodeStep');
    const codeInput = document.getElementById('supportModeCode');
    const codeMessage = document.getElementById('supportModeCodeMessage');
    const errorBox = document.getElementById('supportModeError');
    const submitButton = document.getElementById('supportModeSubmit');

    if (!modalElement || !form || typeof bootstrap === 'undefined') {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    let tenantId = 0;
    let phase = 'start';

    function setError(message) {
        errorBox.textContent = String(message || 'Não foi possível iniciar o modo suporte.');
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

    function showPasswordStep() {
        phase = 'password';
        passwordStep.classList.remove('d-none');
        codeStep.classList.add('d-none');
        submitButton.textContent = 'Confirmar senha e enviar código';
        passwordInput.required = true;
        codeInput.required = false;
        passwordInput.focus();
    }

    function showCodeStep(message) {
        phase = 'code';
        passwordStep.classList.add('d-none');
        codeStep.classList.remove('d-none');
        passwordInput.required = false;
        passwordInput.value = '';
        codeInput.required = true;
        codeMessage.textContent = String(message || 'Senha confirmada. Digite o código enviado ao seu e-mail.');
        submitButton.textContent = 'Confirmar código e iniciar suporte';
        codeInput.focus();
    }

    async function jsonRequest(url, body) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(body),
        });
        let payload = {};
        try {
            payload = await response.json();
        } catch (error) {
            payload = {success: false, message: 'Resposta inválida do servidor.'};
        }
        return {status: response.status, payload};
    }

    async function startSupport() {
        const result = await jsonRequest('/admin/shz/impersonate/', {
            tenant_id: tenantId,
            ticket: ticketInput.value.trim(),
            purpose: purposeInput.value.trim(),
        });

        if (result.payload.success) {
            window.location.assign(result.payload.data?.redirect || '/app/home/');
            return;
        }
        if (result.status === 428 && result.payload.data?.step_up_required) {
            showPasswordStep();
            return;
        }
        setError(result.payload.message);
    }

    async function confirmPassword() {
        const result = await jsonRequest('/auth/recent-auth/', {password: passwordInput.value});
        if (!result.payload.success) {
            setError(result.payload.message);
            return;
        }
        if (result.payload.data?.delivery_failed) {
            showPasswordStep();
            setError(result.payload.message);
            return;
        }
        showCodeStep(result.payload.message);
    }

    async function confirmCode() {
        const code = codeInput.value.replace(/\D/g, '');
        if (code.length !== 6) {
            setError('Digite o código de 6 dígitos enviado ao seu e-mail.');
            return;
        }
        const result = await jsonRequest('/auth/recent-auth/verify/', {code});
        if (!result.payload.success) {
            setError(result.payload.message);
            if (result.status === 401) {
                showPasswordStep();
            }
            return;
        }
        codeInput.value = '';
        phase = 'start';
        await startSupport();
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        clearError();
        setBusy(true);
        try {
            if (phase === 'password') {
                await confirmPassword();
            } else if (phase === 'code') {
                await confirmCode();
            } else {
                await startSupport();
            }
        } catch (error) {
            setError('Erro de comunicação. Sua sessão de suporte não foi iniciada.');
        } finally {
            setBusy(false);
        }
    });

    codeInput.addEventListener('input', function () {
        codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
    });

    modalElement.addEventListener('hidden.bs.modal', function () {
        form.reset();
        tenantId = 0;
        phase = 'start';
        passwordStep.classList.add('d-none');
        codeStep.classList.add('d-none');
        passwordInput.required = false;
        codeInput.required = false;
        submitButton.textContent = 'Continuar com segurança';
        clearError();
    });

    window.SindGSupportMode = {
        open(options) {
            tenantId = Number(options?.tenantId || 0);
            if (!tenantId) {
                window.showToast?.('Tenant inválido para suporte.');
                return;
            }
            tenantLabel.textContent = options?.tenantName
                ? `Sindicato selecionado: ${String(options.tenantName)}`
                : `Sindicato selecionado: ID #${tenantId}`;
            modal.show();
            ticketInput.focus();
        },
    };
}());
