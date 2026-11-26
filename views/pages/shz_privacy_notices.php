<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master</div>
                <h2 class="page-title">LGPD Global</h2>
                <div class="text-muted mt-1">
                    Modelo público de privacidade por tenant. Sindicatos usam o texto global, salvo quando houver exceção específica.
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="alert alert-warning d-none" id="privacyMigrationAlert">
            A migração 079 ainda não foi aplicada. A página pública continua usando o modelo fixo do SindG, mas a edição no Master fica bloqueada.
        </div>

        <div class="row g-3 align-items-start">
            <div class="col-xl-8">
                <div class="accordion" id="privacyNoticesAccordion">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="globalPrivacyHeading">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#globalPrivacyCollapse" aria-expanded="true" aria-controls="globalPrivacyCollapse">
                                Modelo global
                            </button>
                        </h2>
                        <div id="globalPrivacyCollapse" class="accordion-collapse collapse show" aria-labelledby="globalPrivacyHeading" data-bs-parent="#privacyNoticesAccordion">
                            <div class="accordion-body">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                                    <div class="text-muted small">Base usada automaticamente por todos os sindicatos sem exceção própria.</div>
                                    <button class="btn btn-primary btn-sm" type="button" id="saveGlobalPrivacyBtn">Salvar global</button>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="globalPrivacyTitle">Título público</label>
                                    <input class="form-control" id="globalPrivacyTitle" maxlength="160">
                                </div>
                                <div>
                                    <label class="form-label" for="globalPrivacyBody">Conteúdo HTML permitido</label>
                                    <textarea class="form-control font-monospace" id="globalPrivacyBody" rows="16"></textarea>
                                    <div class="form-hint">
                                        Tags permitidas: parágrafos, listas, títulos, links e destaques simples. Scripts e atributos de evento são removidos.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header" id="tenantPrivacyHeading">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#tenantPrivacyCollapse" aria-expanded="false" aria-controls="tenantPrivacyCollapse">
                                Exceção por sindicato
                            </button>
                        </h2>
                        <div id="tenantPrivacyCollapse" class="accordion-collapse collapse" aria-labelledby="tenantPrivacyHeading" data-bs-parent="#privacyNoticesAccordion">
                            <div class="accordion-body">
                                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                                    <div class="text-muted small">Use somente quando um tenant precisar de texto próprio validado juridicamente.</div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-outline-primary btn-sm" type="button" id="loadTenantPrivacyBtn">Carregar exceção</button>
                                        <button class="btn btn-primary btn-sm" type="button" id="saveTenantPrivacyBtn">Salvar exceção</button>
                                        <button class="btn btn-outline-danger btn-sm" type="button" id="restoreTenantPrivacyBtn">Usar global</button>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="privacyTenantSelect">Sindicato</label>
                                    <select class="form-select" id="privacyTenantSelect" data-searchable-select data-placeholder="Buscar sindicato"></select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="tenantPrivacyTitle">Título público</label>
                                    <input class="form-control" id="tenantPrivacyTitle" maxlength="160">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="tenantPrivacyBody">Conteúdo específico</label>
                                    <textarea class="form-control font-monospace" id="tenantPrivacyBody" rows="12"></textarea>
                                </div>
                                <div class="text-muted small" id="tenantPrivacyStatus">Selecione um sindicato para carregar uma exceção.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Orientação</h3>
                            <div class="card-subtitle mt-1">Placeholders e links de teste.</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small">
                            Os placeholders são substituídos automaticamente na página pública de cada sindicato.
                        </p>
                        <div class="d-flex flex-wrap gap-2 mb-4" id="privacyPlaceholders"></div>
                        <p class="text-muted small mb-2">Links de teste:</p>
                        <div class="d-flex flex-column gap-1 small" id="privacyPreviewLinks">
                            <span class="text-muted">Selecione um sindicato para ver os links.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="restorePrivacyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Restaurar modelo global?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                A exceção específica deste sindicato será removida. A página pública voltará a usar o texto global da SHZ.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="confirmRestorePrivacyBtn">Restaurar global</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const migrationAlert = document.getElementById('privacyMigrationAlert');
    const globalTitle = document.getElementById('globalPrivacyTitle');
    const globalBody = document.getElementById('globalPrivacyBody');
    const tenantSelect = document.getElementById('privacyTenantSelect');
    const tenantTitle = document.getElementById('tenantPrivacyTitle');
    const tenantBody = document.getElementById('tenantPrivacyBody');
    const tenantStatus = document.getElementById('tenantPrivacyStatus');
    const placeholdersBox = document.getElementById('privacyPlaceholders');
    const previewLinks = document.getElementById('privacyPreviewLinks');
    const restoreModal = new bootstrap.Modal(document.getElementById('restorePrivacyModal'));
    let migrationReady = false;
    let tenants = [];

    function toast(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
        }
    }

    function selectedTenant() {
        const id = Number(tenantSelect.value || 0);
        return tenants.find((tenant) => Number(tenant.id) === id) || null;
    }

    function renderPreviewLinks() {
        const tenant = selectedTenant();
        if (!tenant) {
            previewLinks.innerHTML = '<span class="text-muted">Selecione um sindicato para ver os links.</span>';
            return;
        }

        const slug = tenant.subdominio || '';
        previewLinks.innerHTML = `
            <a href="/privacidade/?tenant=${encodeURIComponent(slug)}" target="_blank" rel="noopener">Fallback: /privacidade/?tenant=${escapeHtml(slug)}</a>
            <a href="/privacidade/${encodeURIComponent(slug)}/" target="_blank" rel="noopener">Rota bonita: /privacidade/${escapeHtml(slug)}/</a>
            <span class="text-muted">A rota bonita depende do rewrite do Apache apontando para o index.php.</span>
        `;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function setEditingEnabled(enabled) {
        document.getElementById('saveGlobalPrivacyBtn').disabled = !enabled;
        document.getElementById('saveTenantPrivacyBtn').disabled = !enabled;
        document.getElementById('restoreTenantPrivacyBtn').disabled = !enabled;
    }

    function loadPrivacy(tenantId = 0) {
        const url = tenantId ? `/admin/shz/api/privacy-notices/?tenant_id=${encodeURIComponent(tenantId)}` : '/admin/shz/api/privacy-notices/';
        return fetch(url)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    toast(payload.message || 'Não foi possível carregar LGPD.');
                    return;
                }

                const data = payload.data || {};
                migrationReady = Boolean(data.migration_ready);
                migrationAlert.classList.toggle('d-none', migrationReady);
                setEditingEnabled(migrationReady);

                if (!tenantId) {
                    tenants = Array.isArray(data.tenants) ? data.tenants : [];
                    tenantSelect.innerHTML = '<option value="">Selecione...</option>' + tenants.map((tenant) => (
                        `<option value="${Number(tenant.id)}">${escapeHtml(tenant.name)} (${escapeHtml(tenant.subdominio || 'sem subdomínio')})</option>`
                    )).join('');
                    if (window.SindGSearchableSelect?.enhance) {
                        window.SindGSearchableSelect.enhance(tenantSelect, {
                            placeholder: 'Buscar sindicato',
                            allowClear: true,
                            enableSearch: true,
                        });
                    }

                    const placeholders = Array.isArray(data.placeholders) ? data.placeholders : [];
                    placeholdersBox.innerHTML = placeholders.map((item) => `<code>${escapeHtml(item)}</code>`).join('');
                }

                const global = data.global || {};
                globalTitle.value = global.title || '';
                globalBody.value = global.body_html || '';

                const override = data.tenant_override || null;
                if (tenantId) {
                    if (override) {
                        tenantTitle.value = override.title || '';
                        tenantBody.value = override.body_html || '';
                        tenantStatus.textContent = 'Este sindicato possui exceção própria.';
                    } else {
                        tenantTitle.value = global.title || '';
                        tenantBody.value = global.body_html || '';
                        tenantStatus.textContent = 'Este sindicato usa o modelo global. Edite e salve para criar uma exceção.';
                    }
                }

                renderPreviewLinks();
            })
            .catch(() => toast('Erro ao carregar modelos LGPD.'));
    }

    function savePrivacy(scope) {
        const tenant = selectedTenant();
        const payload = {
            scope,
            title: scope === 'global' ? globalTitle.value : tenantTitle.value,
            body_html: scope === 'global' ? globalBody.value : tenantBody.value,
            status: 1,
        };

        if (scope === 'tenant') {
            if (!tenant) {
                toast('Selecione um sindicato para salvar a exceção.');
                return;
            }
            payload.tenant_id = Number(tenant.id);
        }

        fetch('/admin/shz/api/privacy-notices/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((result) => {
                toast(result.message || (result.success ? 'Modelo LGPD salvo.' : 'Não foi possível salvar.'));
                if (result.success) {
                    loadPrivacy(scope === 'tenant' ? payload.tenant_id : 0);
                }
            })
            .catch(() => toast('Erro ao salvar modelo LGPD.'));
    }

    document.getElementById('saveGlobalPrivacyBtn').addEventListener('click', () => savePrivacy('global'));
    document.getElementById('saveTenantPrivacyBtn').addEventListener('click', () => savePrivacy('tenant'));
    document.getElementById('loadTenantPrivacyBtn').addEventListener('click', () => {
        const tenant = selectedTenant();
        if (!tenant) {
            toast('Selecione um sindicato.');
            return;
        }
        loadPrivacy(Number(tenant.id));
    });
    document.getElementById('restoreTenantPrivacyBtn').addEventListener('click', () => {
        if (!selectedTenant()) {
            toast('Selecione um sindicato.');
            return;
        }
        restoreModal.show();
    });
    document.getElementById('confirmRestorePrivacyBtn').addEventListener('click', () => {
        const tenant = selectedTenant();
        if (!tenant) {
            return;
        }

        fetch(`/admin/shz/api/privacy-notices/?tenant_id=${encodeURIComponent(tenant.id)}`, { method: 'DELETE' })
            .then((response) => response.json())
            .then((result) => {
                restoreModal.hide();
                toast(result.message || 'Modelo global restaurado.');
                if (result.success) {
                    loadPrivacy(Number(tenant.id));
                }
            })
            .catch(() => {
                restoreModal.hide();
                toast('Erro ao restaurar modelo global.');
            });
    });
    tenantSelect.addEventListener('change', renderPreviewLinks);

    loadPrivacy();
});
</script>
