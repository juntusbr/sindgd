<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master</div>
                <h2 class="page-title">Sindicatos (Patronal)</h2>
            </div>
            <div class="col-auto ms-auto">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newTenantModal">+ Novo Sindicato</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Total de Sindicatos</div>
                        <div class="h1 mb-0" data-kpi="total">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Ativos</div>
                        <div class="h1 mb-0 text-success" data-kpi="ativos">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Suspensos</div>
                        <div class="h1 mb-0 text-warning" data-kpi="suspensos">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Em Suporte</div>
                        <div class="h1 mb-0 text-orange">1</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card master-card">
            <div class="card-header">
                <h3 class="card-title">Gestão Centralizada de Sindicatos</h3>
                <div class="card-actions d-flex gap-2">
                    <input type="search" class="form-control form-control-sm shz-filter-input" id="tenantSearchInput" placeholder="Buscar sindicato...">
                    <select class="form-select form-select-sm shz-filter-select" id="tenantStatusFilter">
                        <option value="all">Todos</option>
                        <option value="active">Ativos</option>
                        <option value="suspended">Suspensos</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Sindicato</th>
                        <th>CNPJ</th>
                        <th>Subdomínio</th>
                        <th>Contrato</th>
                        <th>Status</th>
                        <th class="w-1"></th>
                    </tr>
                    </thead>
                    <tbody id="tenantsTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="newTenantModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="newTenantForm">
            <div class="modal-header">
                <h5 class="modal-title">Novo Sindicato (Patronal)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="tenant_name">Nome do Sindicato</label>
                        <input class="form-control" id="tenant_name" name="name" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="tenant_cnpj">CNPJ</label>
                        <input class="form-control" id="tenant_cnpj" name="cnpj" required>
                        <div class="form-hint" id="tenantCnpjLookupHint">Ao informar um CNPJ válido, o sistema pode sugerir o nome oficial pela BrasilAPI.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_subdominio">Subdomínio</label>
                        <input class="form-control" id="tenant_subdominio" name="subdominio" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="tenant_max_users">Limite Usuários</label>
                        <input class="form-control" id="tenant_max_users" name="max_users" type="number" min="1" value="10" placeholder="Ilimitado">
                        <div class="form-hint">Em branco = ilimitado.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="tenant_max_companies">Limite Contribuintes</label>
                        <input class="form-control" id="tenant_max_companies" name="max_companies" type="number" min="1" value="100" placeholder="Ilimitado">
                        <div class="form-hint">Em branco = ilimitado.</div>
                    </div>
                    <div class="col-12"><hr class="my-2"></div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_admin_name">Admin Sindicato - Nome</label>
                        <input class="form-control" id="tenant_admin_name" name="admin_name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_admin_email">Admin Sindicato - E-mail</label>
                        <input class="form-control" id="tenant_admin_email" name="admin_email" type="email" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tenant_admin_password">Admin Sindicato - Senha Inicial</label>
                        <input class="form-control" id="tenant_admin_password" name="admin_password" type="password" minlength="8" required>
                    </div>
                    <div class="col-12">
                        <div class="form-label">Módulos Ativos</div>
                        <div class="alert alert-info py-2 mb-2">
                            <div class="fw-semibold">Dependências entre módulos</div>
                            <div class="small">Cadastros Base inclui municípios/base, CNAEs e tipos de contribuição. Contribuintes, Escritórios, CCT, Boletos, REPIS, Mala Direta e Documentos dependem dessa base cadastral. Combinações inválidas são bloqueadas antes do salvamento.</div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="empresas" checked><span class="form-check-label">Contribuintes</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="escritorios" checked><span class="form-check-label">Escritórios</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="master_data" checked><span class="form-check-label">Cadastros Base</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="mailing" checked><span class="form-check-label">Mala Direta</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="arrecadacao" checked><span class="form-check-label">Arrecadação</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="boletos" checked><span class="form-check-label">Boletos</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="relatorios" checked><span class="form-check-label">Relatórios</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="cct" checked><span class="form-check-label">CCT</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="repis"><span class="form-check-label">REPIS</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="documents"><span class="form-check-label">Documentos/Certificados</span></label>
                            <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="features[]" value="audit"><span class="form-check-label">Auditoria</span></label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveTenantButton">Criar Sindicato</button>
            </div>
        </form>
    </div>
</div>

<script>
    const tenantsTableBody = document.getElementById('tenantsTableBody');
    const tenantSearchInput = document.getElementById('tenantSearchInput');
    const tenantStatusFilter = document.getElementById('tenantStatusFilter');
    const newTenantForm = document.getElementById('newTenantForm');
    const saveTenantButton = document.getElementById('saveTenantButton');
    const tenantCnpjLookupHint = document.getElementById('tenantCnpjLookupHint');
    let allTenants = [];

    function setKpis(tenants) {
        const total = tenants.length;
        const active = tenants.filter((tenant) => Number(tenant.status) === 1).length;
        const suspended = total - active;

        document.querySelector('[data-kpi="total"]').textContent = String(total);
        document.querySelector('[data-kpi="ativos"]').textContent = String(active);
        document.querySelector('[data-kpi="suspensos"]').textContent = String(suspended);
    }

    function formatDate(value) {
        if (!value) {
            return '-';
        }

        return new Date(value).toLocaleDateString('pt-BR');
    }

    function statusBadge(status) {
        if (Number(status) === 1) {
            return '<span class="status-pill status-pill-active">Ativo</span>';
        }

        return '<span class="status-pill status-pill-suspended">Suspenso</span>';
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : (value || '-');
    }

    function renderTenants(tenants) {
        if (!tenants.length) {
            tenantsTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-muted py-4">Nenhum sindicato encontrado para o filtro atual.</td>
                </tr>
            `;
            return;
        }

        tenantsTableBody.innerHTML = tenants.map((tenant) => `
            <tr data-tenant-id="${tenant.id}">
                <td>
                    <div class="fw-semibold">${tenant.name}</div>
                    <div class="text-muted small">ID #${tenant.id}</div>
                </td>
                <td>${documentInline(tenant.cnpj, 'CNPJ')}</td>
                <td>${tenant.subdominio || '-'}</td>
                <td>${formatDate(tenant.created_at)}</td>
                <td>${statusBadge(tenant.status)}</td>
                <td>
                    <div class="sindg-actions">
                        ${window.SindGAction ? window.SindGAction.link(`/admin/shz/sindicato/detalhes/?id=${tenant.id}`, 'i', 'Detalhes', 'btn-outline-primary') : `<a class="btn btn-sm btn-outline-primary" href="/admin/shz/sindicato/detalhes/?id=${tenant.id}">Detalhes</a>`}
                        <button class="btn btn-sm btn-icon sindg-action-btn btn-primary js-impersonate-button" data-tenant-id="${tenant.id}" title="Acessar painel" data-bs-toggle="tooltip" aria-label="Acessar painel">↪</button>
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(tenantsTableBody);
        window.SindGAction?.refresh(tenantsTableBody);
    }

    function applyFilters() {
        const term = (tenantSearchInput.value || '').trim().toLowerCase();
        const statusFilter = tenantStatusFilter.value;
        const filtered = allTenants.filter((tenant) => {
            const matchesTerm = term === ''
                || String(tenant.name || '').toLowerCase().includes(term)
                || String(tenant.cnpj || '').toLowerCase().includes(term)
                || String(tenant.subdominio || '').toLowerCase().includes(term);
            const matchesStatus = statusFilter === 'all'
                || (statusFilter === 'active' && Number(tenant.status) === 1)
                || (statusFilter === 'suspended' && Number(tenant.status) !== 1);

            return matchesTerm && matchesStatus;
        });

        renderTenants(filtered);
    }

    function loadTenants() {
        fetch('/admin/shz/api/sindicatos/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                allTenants = Array.isArray(payload.data) ? payload.data : [];
                setKpis(allTenants);
                applyFilters();
            })
            .catch(() => showToast('Não foi possível carregar os sindicatos.'));
    }

    tenantsTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('.js-impersonate-button');

        if (!button) {
            return;
        }

        const tenantId = Number(button.dataset.tenantId || 0);

        if (!tenantId) {
            showToast('Tenant inválido para suporte.');
            return;
        }

        button.classList.add('btn-loading');
        button.disabled = true;

        fetch('/admin/shz/impersonate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({tenant_id: tenantId}),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível iniciar modo suporte.');
                    return;
                }

                window.location.href = payload.data?.redirect || '/app/dashboard/';
            })
            .catch(() => showToast('Não foi possível iniciar modo suporte.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    tenantSearchInput.addEventListener('input', applyFilters);
    tenantStatusFilter.addEventListener('change', applyFilters);

    window.SindGCnpjLookup?.bind({
        cnpjSelector: '#tenant_cnpj',
        fields: {
            razaoSocial: '#tenant_name',
        },
        onFetched(data) {
            const legalName = data?.razao_social || data?.nome_fantasia || '';
            tenantCnpjLookupHint.textContent = legalName
                ? `Dados encontrados para ${legalName}. Revise antes de criar o sindicato.`
                : 'CNPJ encontrado. Revise os dados antes de criar o sindicato.';
        },
        onAutoFillCleared() {
            tenantCnpjLookupHint.textContent = 'CNPJ alterado. O nome sugerido anteriormente foi limpo para nova consulta.';
        },
    });

    const featureLabels = {
        empresas: 'Contribuintes',
        escritorios: 'Escritórios',
        master_data: 'Cadastros Base',
        mailing: 'Mala Direta',
        arrecadacao: 'Arrecadação',
        boletos: 'Boletos',
        relatorios: 'Relatórios',
        cct: 'CCT',
        repis: 'REPIS',
        documents: 'Documentos/Certificados',
        audit: 'Auditoria',
    };

    const featureDependencies = {
        empresas: ['master_data'],
        escritorios: ['master_data'],
        mailing: ['empresas', 'master_data'],
        arrecadacao: ['boletos'],
        boletos: ['cct', 'master_data'],
        cct: ['master_data'],
        repis: ['empresas', 'master_data'],
        documents: ['empresas', 'master_data'],
    };

    function featureDependencyError(features) {
        const selected = new Set(features);

        for (const [feature, dependencies] of Object.entries(featureDependencies)) {
            if (!selected.has(feature)) {
                continue;
            }

            const missing = dependencies.filter((dependency) => !selected.has(dependency));
            if (missing.length > 0) {
                return `${featureLabels[feature]} depende de ${missing.map((dependency) => featureLabels[dependency] || dependency).join(', ')}. Marque os módulos necessários antes de salvar.`;
            }
        }

        return '';
    }

    newTenantForm.addEventListener('submit', (event) => {
        event.preventDefault();

        const formData = new FormData(newTenantForm);
        const features = formData.getAll('features[]');
        const dependencyError = featureDependencyError(features);
        if (dependencyError !== '') {
            showToast(dependencyError);
            return;
        }

        const payload = {
            name: String(formData.get('name') || '').trim(),
            cnpj: String(formData.get('cnpj') || '').trim(),
            subdominio: String(formData.get('subdominio') || '').trim().toLowerCase(),
            admin_name: String(formData.get('admin_name') || '').trim(),
            admin_email: String(formData.get('admin_email') || '').trim().toLowerCase(),
            admin_password: String(formData.get('admin_password') || ''),
            max_users: formData.get('max_users') === '' ? null : Number(formData.get('max_users') || 10),
            max_companies: formData.get('max_companies') === '' ? null : Number(formData.get('max_companies')),
            features,
        };

        saveTenantButton.classList.add('btn-loading');
        saveTenantButton.disabled = true;

        fetch('/admin/shz/api/sindicatos/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payloadResponse) => {
                showToast(payloadResponse.message || 'Operação concluída.');

                if (payloadResponse.success) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('newTenantModal')).hide();
                    newTenantForm.reset();
                    tenantCnpjLookupHint.textContent = 'Ao informar um CNPJ válido, o sistema pode sugerir o nome oficial pela BrasilAPI.';
                    loadTenants();
                }
            })
            .catch(() => showToast('Não foi possível criar o sindicato.'))
            .finally(() => {
                saveTenantButton.classList.remove('btn-loading');
                saveTenantButton.disabled = false;
            });
    });

    loadTenants();
</script>
