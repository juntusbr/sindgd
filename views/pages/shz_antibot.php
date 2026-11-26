<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master &rsaquo; Plataforma</div>
                <h2 class="page-title">Segurança anti-bot</h2>
            </div>
            <div class="col-auto ms-auto">
                <button class="btn btn-primary" id="newProviderButton" type="button">+ Novo provider</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card mb-3">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Padrão global</h3>
                            <div class="card-subtitle mt-1">Usado por tenants configurados para seguir o padrão SHZ.</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-8">
                                <label class="form-label" for="globalAntiBotProvider">Provider padrão</label>
                                <select class="form-select" id="globalAntiBotProvider"></select>
                                <div class="form-hint">Providers externos aparecem aqui depois de cadastrados e ativos.</div>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-primary w-100" id="saveGlobalProviderButton" type="button">Salvar padrão</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Providers configuráveis</h3>
                            <div class="card-subtitle mt-1">Cadastre reCAPTCHA e Turnstile com chaves separadas, status e hostnames permitidos.</div>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-vcenter">
                            <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Tipo</th>
                                <th>Status</th>
                                <th>Secret</th>
                                <th>Hostnames</th>
                                <th>Falha</th>
                                <th class="w-1">Ações</th>
                            </tr>
                            </thead>
                            <tbody id="providersBody">
                            <tr><td colspan="7" class="text-secondary">Carregando providers...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Como usar</h3>
                    </div>
                    <div class="card-body text-secondary">
                        <p><strong>Nenhum</strong> e <strong>Captcha simples</strong> são opções internas e não precisam de cadastro.</p>
                        <p>Providers externos ficam salvos na lista. Cada provider tem sua própria site key, secret key, hostnames e modo de falha.</p>
                        <p class="mb-0">No detalhe do sindicato, a aba <strong>Portal Público</strong> pode herdar o padrão global ou escolher um provider específico.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="providerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="providerModalTitle">Provider anti-bot</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="providerId">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="providerName">Nome</label>
                        <input class="form-control" id="providerName" maxlength="120" placeholder="Ex: Turnstile produção">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="providerType">Tipo</label>
                        <select class="form-select" id="providerType">
                            <option value="turnstile">Cloudflare Turnstile</option>
                            <option value="recaptcha">reCAPTCHA</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="providerSiteKey">Site key</label>
                        <input class="form-control" id="providerSiteKey" maxlength="255" autocomplete="off">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="providerSecretKey">Secret key</label>
                        <textarea class="form-control" id="providerSecretKey" rows="3" autocomplete="new-password" placeholder="Deixe em branco para manter"></textarea>
                        <div class="form-hint" id="providerSecretHint">Nenhuma secret configurada.</div>
                    </div>
                    <div class="col-12 d-none" id="recaptchaEnterpriseFields">
                        <div class="row g-3 border rounded p-3">
                            <div class="col-md-6">
                                <label class="form-label" for="providerRecaptchaProjectId">Google Cloud Project ID</label>
                                <input class="form-control" id="providerRecaptchaProjectId" maxlength="120" placeholder="sindg-503916">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="providerRecaptchaCredentialMode">Credencial backend</label>
                                <select class="form-select" id="providerRecaptchaCredentialMode">
                                    <option value="service_account_json">Conta de serviço JSON</option>
                                    <option value="api_key">API key</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="providerRecaptchaExpectedAction">Ação esperada</label>
                                <input class="form-control" id="providerRecaptchaExpectedAction" maxlength="80" value="public_boleto_search">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="providerRecaptchaMinScore">Score mínimo</label>
                                <input class="form-control" id="providerRecaptchaMinScore" type="number" min="0" max="1" step="0.1" value="0.5">
                                <div class="form-hint">Valores menores aceitam mais tráfego; maiores bloqueiam mais.</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="providerAllowedHostnames">Hostnames permitidos</label>
                        <textarea class="form-control" id="providerAllowedHostnames" rows="3" placeholder="sindgd.shz.com.br"></textarea>
                        <div class="form-hint">Um hostname por linha.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="providerFailMode">Falha do provedor externo</label>
                        <select class="form-select" id="providerFailMode">
                            <option value="fail_closed">Bloquear consulta</option>
                            <option value="fail_open">Permitir consulta</option>
                        </select>
                        <label class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" id="providerStatus" checked>
                            <span class="form-check-label">Provider ativo</span>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" id="providerSurfacePortal" checked>
                            <span class="form-check-label">Portal público de boletos</span>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" id="providerClearSecret">
                            <span class="form-check-label">Remover secret salva</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-link" type="button" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary" id="saveProviderButton" type="button">Salvar provider</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="deleteProviderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Remover provider?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0">Tenants que usam este provider voltarão para o padrão global.</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-link" type="button" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-danger" id="confirmDeleteProviderButton" type="button">Remover</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const globalProvider = document.getElementById('globalAntiBotProvider');
    const saveGlobalButton = document.getElementById('saveGlobalProviderButton');
    const providersBody = document.getElementById('providersBody');
    const providerModal = new bootstrap.Modal(document.getElementById('providerModal'));
    const deleteModal = new bootstrap.Modal(document.getElementById('deleteProviderModal'));
    let providers = [];
    let settings = {};
    let deleteProviderId = 0;

    const fields = {
        id: document.getElementById('providerId'),
        name: document.getElementById('providerName'),
        type: document.getElementById('providerType'),
        siteKey: document.getElementById('providerSiteKey'),
        secret: document.getElementById('providerSecretKey'),
        secretHint: document.getElementById('providerSecretHint'),
        clearSecret: document.getElementById('providerClearSecret'),
        hostnames: document.getElementById('providerAllowedHostnames'),
        failMode: document.getElementById('providerFailMode'),
        surfacePortal: document.getElementById('providerSurfacePortal'),
        status: document.getElementById('providerStatus'),
        recaptchaFields: document.getElementById('recaptchaEnterpriseFields'),
        recaptchaProjectId: document.getElementById('providerRecaptchaProjectId'),
        recaptchaCredentialMode: document.getElementById('providerRecaptchaCredentialMode'),
        recaptchaExpectedAction: document.getElementById('providerRecaptchaExpectedAction'),
        recaptchaMinScore: document.getElementById('providerRecaptchaMinScore'),
    };

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function providerLabel(provider) {
        return provider === 'recaptcha' ? 'reCAPTCHA' : 'Cloudflare Turnstile';
    }

    function failModeLabel(mode) {
        return mode === 'fail_open' ? 'Permitir' : 'Bloquear';
    }

    function listFromTextarea(value) {
        return String(value || '')
            .split(/\r?\n|,/)
            .map((item) => item.trim())
            .filter(Boolean);
    }

    function updateProviderModeUi() {
        const isRecaptcha = fields.type.value === 'recaptcha';
        fields.recaptchaFields.classList.toggle('d-none', !isRecaptcha);
        fields.secretKeyLabel = fields.secretKeyLabel || document.querySelector('label[for="providerSecretKey"]');
        fields.secretKeyLabel.textContent = isRecaptcha ? 'Credencial backend' : 'Secret key';
        fields.secret.placeholder = isRecaptcha
            ? 'Cole o JSON da conta de serviço ou a API key. Deixe em branco para manter.'
            : 'Deixe em branco para manter';
    }

    function renderGlobalOptions() {
        const activeProviders = providers.filter((provider) => Number(provider.status || 0) === 1);
        globalProvider.innerHTML = [
            '<option value="none">Nenhum</option>',
            '<option value="simple">Captcha simples</option>',
            ...activeProviders.map((provider) => `<option value="provider:${provider.id}">${escapeHtml(provider.name)} (${providerLabel(provider.provider)})</option>`),
        ].join('');

        globalProvider.value = settings.default_provider_id
            ? `provider:${settings.default_provider_id}`
            : (settings.provider || 'simple');
    }

    function renderProviders() {
        providersBody.innerHTML = providers.length > 0 ? providers.map((provider) => `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(provider.name)}</div>
                    <div class="text-secondary small">Site key ${provider.site_key ? 'configurada' : 'não informada'}</div>
                </td>
                <td>${providerLabel(provider.provider)}</td>
                <td>${Number(provider.status || 0) === 1 ? '<span class="badge bg-green-lt">Ativo</span>' : '<span class="badge bg-secondary-lt">Inativo</span>'}</td>
                <td>${provider.secret_configured ? '<span class="badge bg-green-lt">Configurada</span>' : '<span class="badge bg-warning-lt">Pendente</span>'}</td>
                <td>${(provider.allowed_hostnames || []).map(escapeHtml).join('<br>') || '<span class="text-secondary">Sem restrição</span>'}</td>
                <td>${failModeLabel(provider.fail_mode)}</td>
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon sindg-action-btn js-provider-edit" data-provider-id="${provider.id}" type="button" title="Editar provider" data-bs-toggle="tooltip" aria-label="Editar provider">✎</button>
                        <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger js-provider-delete" data-provider-id="${provider.id}" type="button" title="Remover provider" data-bs-toggle="tooltip" aria-label="Remover provider">×</button>
                    </div>
                </td>
            </tr>
        `).join('') : '<tr><td colspan="7" class="text-secondary">Nenhum provider externo configurado.</td></tr>';

        window.SindGAction?.refresh(providersBody);
        document.querySelectorAll('.js-provider-edit').forEach((button) => {
            button.addEventListener('click', () => openProviderModal(Number(button.dataset.providerId || 0)));
        });
        document.querySelectorAll('.js-provider-delete').forEach((button) => {
            button.addEventListener('click', () => {
                deleteProviderId = Number(button.dataset.providerId || 0);
                deleteModal.show();
            });
        });
    }

    function loadSettings() {
        fetch('/admin/shz/api/security/antibot/')
            .then((response) => response.json())
            .then((response) => {
                if (!response.success) {
                    showToast(response.message || 'Não foi possível carregar anti-bot.');
                    return;
                }
                settings = response.data?.settings || {};
                providers = Array.isArray(response.data?.providers) ? response.data.providers : [];
                renderGlobalOptions();
                renderProviders();
            })
            .catch(() => showToast('Não foi possível carregar anti-bot.'));
    }

    function openProviderModal(id) {
        const provider = providers.find((item) => Number(item.id) === Number(id)) || {};
        document.getElementById('providerModalTitle').textContent = id ? 'Editar provider anti-bot' : 'Novo provider anti-bot';
        fields.id.value = provider.id || '';
        fields.name.value = provider.name || '';
        fields.type.value = provider.provider || 'turnstile';
        fields.siteKey.value = provider.site_key || '';
        fields.secret.value = '';
        fields.secretHint.textContent = provider.secret_configured ? 'Secret configurada. Deixe em branco para manter.' : 'Nenhuma secret configurada.';
        fields.clearSecret.checked = false;
        fields.hostnames.value = Array.isArray(provider.allowed_hostnames) ? provider.allowed_hostnames.join('\n') : 'sindgd.shz.com.br';
        fields.failMode.value = provider.fail_mode || 'fail_closed';
        fields.surfacePortal.checked = (provider.enabled_surfaces || ['public_boleto_portal']).includes('public_boleto_portal');
        fields.status.checked = id ? Number(provider.status || 0) === 1 : true;
        fields.recaptchaProjectId.value = provider.settings?.project_id || '';
        fields.recaptchaCredentialMode.value = provider.settings?.credential_mode || 'service_account_json';
        fields.recaptchaExpectedAction.value = provider.settings?.expected_action || 'public_boleto_search';
        fields.recaptchaMinScore.value = provider.settings?.min_score ?? '0.5';
        updateProviderModeUi();
        providerModal.show();
    }

    function providerPayload() {
        return {
            action: 'save_provider',
            id: Number(fields.id.value || 0),
            name: fields.name.value.trim(),
            provider: fields.type.value,
            site_key: fields.siteKey.value.trim(),
            secret_key: fields.secret.value,
            clear_secret: fields.clearSecret.checked,
            allowed_hostnames: listFromTextarea(fields.hostnames.value),
            fail_mode: fields.failMode.value,
            enabled_surfaces: fields.surfacePortal.checked ? ['public_boleto_portal'] : [],
            settings: {
                project_id: fields.recaptchaProjectId.value.trim(),
                credential_mode: fields.recaptchaCredentialMode.value,
                expected_action: fields.recaptchaExpectedAction.value.trim() || 'public_boleto_search',
                min_score: Number(fields.recaptchaMinScore.value || 0.5),
            },
            status: fields.status.checked,
        };
    }

    function postAntiBot(payload, button, successCallback) {
        button.classList.add('btn-loading');
        button.disabled = true;
        fetch('/admin/shz/api/security/antibot/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((response) => {
                showToast(response.message || (response.success ? 'Configuração salva.' : 'Não foi possível salvar.'));
                if (response.success) {
                    settings = response.data?.settings || settings;
                    providers = Array.isArray(response.data?.providers) ? response.data.providers : providers;
                    renderGlobalOptions();
                    renderProviders();
                    successCallback?.();
                }
            })
            .catch(() => showToast('Erro de comunicação ao salvar anti-bot.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    }

    saveGlobalButton.addEventListener('click', () => {
        const value = globalProvider.value;
        postAntiBot({
            action: 'save_global',
            provider: value.startsWith('provider:') ? 'configured' : value,
            default_provider_id: value.startsWith('provider:') ? Number(value.replace('provider:', '')) : null,
        }, saveGlobalButton);
    });

    document.getElementById('newProviderButton').addEventListener('click', () => openProviderModal(0));
    fields.type.addEventListener('change', updateProviderModeUi);
    document.getElementById('saveProviderButton').addEventListener('click', () => {
        postAntiBot(providerPayload(), document.getElementById('saveProviderButton'), () => providerModal.hide());
    });
    document.getElementById('confirmDeleteProviderButton').addEventListener('click', () => {
        if (!deleteProviderId) return;
        postAntiBot({action: 'delete_provider', id: deleteProviderId}, document.getElementById('confirmDeleteProviderButton'), () => {
            deleteProviderId = 0;
            deleteModal.hide();
        });
    });

    loadSettings();
}());
</script>
