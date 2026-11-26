(function () {
    'use strict';

    const modalElement = document.getElementById('credentialResetConfirmationModal');
    const form = document.getElementById('credentialResetConfirmationForm');
    const title = document.getElementById('credentialResetConfirmationTitle');
    const targetLabel = document.getElementById('credentialResetConfirmationTarget');
    const impact = document.getElementById('credentialResetConfirmationImpact');
    const errorBox = document.getElementById('credentialResetConfirmationError');
    const submitButton = document.getElementById('credentialResetConfirmationSubmit');

    if (!modalElement || !form || typeof bootstrap === 'undefined') {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalElement);
    let operation = null;
    let stepUpHandoff = false;

    function showError(message) {
        if (!modalElement.classList.contains('show')) {
            modal.show();
        }
        errorBox.textContent = String(message || 'Não foi possível redefinir a credencial.');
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

    async function parseResponse(response) {
        try {
            return await response.json();
        } catch (error) {
            return {success: false, data: {}, message: 'Resposta inválida do servidor.'};
        }
    }

    async function execute() {
        const current = operation;
        if (!current) {
            return;
        }

        clearError();
        setBusy(true);
        try {
            const response = await fetch(current.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({confirmed: true}),
            });
            const payload = await parseResponse(response);

            if (response.status === 428 && payload.data?.step_up_required) {
                if (!window.SindGRecentAuthentication) {
                    showError('A confirmação segura não está disponível. Recarregue a página.');
                    return;
                }

                operation = null;
                stepUpHandoff = true;
                modalElement.addEventListener('hidden.bs.modal', function () {
                    stepUpHandoff = false;
                    window.SindGRecentAuthentication.request({
                        reason: current.recentAuthenticationReason,
                        onVerified: async function () {
                            operation = current;
                            await execute();
                        },
                    });
                }, {once: true});
                modal.hide();
                return;
            }

            if (!payload.success) {
                showError(payload.message);
                return;
            }

            operation = null;
            modal.hide();
            if (typeof current.onCompleted === 'function') {
                current.onCompleted(payload);
            } else if (typeof window.showToast === 'function') {
                window.showToast(payload.message || 'Convite seguro de redefinição enviado.');
            }
        } catch (error) {
            showError('Erro de comunicação. A credencial não foi alterada.');
        } finally {
            setBusy(false);
        }
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        execute();
    });

    modalElement.addEventListener('hidden.bs.modal', function () {
        clearError();
        setBusy(false);
        if (!stepUpHandoff) {
            operation = null;
        }
    });

    window.SindGCredentialReset = {
        request(options) {
            const endpoint = String(options?.endpoint || '');
            if (!endpoint.startsWith('/')) {
                throw new Error('Endpoint de redefinição inválido.');
            }

            const invitation = Boolean(options?.invitation);
            const inactive = Boolean(options?.inactive);
            operation = {
                endpoint,
                onCompleted: options?.onCompleted,
                recentAuthenticationReason: String(
                    options?.recentAuthenticationReason
                    || 'Para enviar uma nova credencial, confirme sua senha e o segundo fator.'
                ),
            };
            title.textContent = invitation
                ? 'Confirmar reenvio do convite'
                : 'Confirmar redefinição de credencial';
            targetLabel.textContent = `Usuário: ${String(options?.targetName || '')}`;
            impact.textContent = invitation
                ? 'Um novo convite será enviado e qualquer link anterior deixará de funcionar.'
                : 'As sessões, recuperações e códigos de segundo fator atuais serão revogados. O titular receberá um link de redefinição válido por 30 minutos.'
                    + (inactive ? ' A conta continuará inativa após a redefinição.' : '');
            clearError();
            modal.show();
        },
    };
}());
