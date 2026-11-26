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
                    <div class="col-12">
                        <div class="alert alert-info mb-0">
                            O administrador receberá um convite de uso único, válido por um período configurável (7 dias por padrão), para definir a própria senha e ativar a conta.
                        </div>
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

<div class="modal modal-blur fade" id="tenantProvisionConfirmationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="tenantProvisionConfirmationForm">
            <div class="modal-header">
                <h5 class="modal-title">Confirmar criação do sindicato</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-3 small">
                    <dt class="col-4">Sindicato</dt><dd class="col-8" id="tenantProvisionConfirmationName"></dd>
                    <dt class="col-4">Administrador</dt><dd class="col-8" id="tenantProvisionConfirmationAdmin"></dd>
                    <dt class="col-4">Limites</dt><dd class="col-8" id="tenantProvisionConfirmationLimits"></dd>
                    <dt class="col-4">Módulos</dt><dd class="col-8" id="tenantProvisionConfirmationFeatures"></dd>
                </dl>
                <div class="alert alert-warning">
                    O sindicato será criado ativo com os módulos e limites informados. A conta administrativa ficará
                    pendente até o titular aceitar o convite e definir a própria senha.
                </div>
                <div class="alert alert-info mb-0">
                    Esta é uma operação sensível. Se sua autenticação completa tiver mais de 15 minutos, o sistema
                    pedirá sua senha e o código de segundo fator. Isso não reduz nem encerra as 6 horas do login normal.
                </div>
                <div class="alert alert-danger d-none mb-0 mt-3" id="tenantProvisionConfirmationError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-warning" id="tenantProvisionConfirmationSubmit">
                    Confirmar e criar sindicato
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    const tenantsTableBody = document.getElementById('tenantsTableBody');
    const tenantSearchInput = document.getElementById('tenantSearchInput');
    const tenantStatusFilter = document.getElementById('tenantStatusFilter');
    const newTenantForm = document.getElementById('newTenantForm');
    const newTenantModalElement = document.getElementById('newTenantModal');
    const newTenantModal = bootstrap.Modal.getOrCreateInstance(newTenantModalElement);
    const tenantCnpjLookupHint = document.getElementById('tenantCnpjLookupHint');
    const provisionConfirmationElement = document.getElementById('tenantProvisionConfirmationModal');
    const provisionConfirmationModal = bootstrap.Modal.getOrCreateInstance(provisionConfirmationElement);
    const provisionConfirmationForm = document.getElementById('tenantProvisionConfirmationForm');
    const provisionConfirmationError = document.getElementById('tenantProvisionConfirmationError');
    const provisionConfirmationSubmit = document.getElementById('tenantProvisionConfirmationSubmit');
    const provisionConfirmationName = document.getElementById('tenantProvisionConfirmationName');
    const provisionConfirmationAdmin = document.getElementById('tenantProvisionConfirmationAdmin');
    const provisionConfirmationLimits = document.getElementById('tenantProvisionConfirmationLimits');
    const provisionConfirmationFeatures = document.getElementById('tenantProvisionConfirmationFeatures');
    let allTenants = [];
    let pendingProvision = null;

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

    function appendDocument(cell, value, label = 'CNPJ') {
        const documentValue = String(value || '');
        if (documentValue === '') {
            cell.textContent = '-';
            cell.classList.add('text-muted');
            return;
        }

        const wrapper = document.createElement('span');
        wrapper.className = 'd-inline-flex align-items-center gap-1 sindg-document-inline';
        const text = document.createElement('span');
        text.textContent = documentValue;
        wrapper.appendChild(text);

        const cleaned = window.SindGCopy?.cleanDocument(documentValue) || '';
        if (cleaned !== '') {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-icon btn-ghost-secondary sindg-copy-document';
            button.dataset.copyDocument = cleaned;
            button.dataset.copyLabel = label;
            button.title = `Copiar ${label}`;
            button.setAttribute('data-bs-toggle', 'tooltip');
            button.setAttribute('aria-label', `Copiar ${label}`);
            button.textContent = '⧉';
            wrapper.appendChild(button);
        }

        cell.appendChild(wrapper);
    }

    function renderTenants(tenants) {
        tenantsTableBody.replaceChildren();

        if (!tenants.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 6;
            cell.className = 'text-muted py-4';
            cell.textContent = 'Nenhum sindicato encontrado para o filtro atual.';
            row.appendChild(cell);
            tenantsTableBody.appendChild(row);
            return;
        }

        const fragment = document.createDocumentFragment();
        tenants.forEach((tenant) => {
            const tenantId = Number(tenant.id || 0);
            const row = document.createElement('tr');
            row.dataset.tenantId = String(tenantId);

            const identityCell = document.createElement('td');
            const name = document.createElement('div');
            name.className = 'fw-semibold';
            name.textContent = String(tenant.name || '');
            const id = document.createElement('div');
            id.className = 'text-muted small';
            id.textContent = `ID #${tenantId}`;
            identityCell.append(name, id);
            row.appendChild(identityCell);

            const documentCell = document.createElement('td');
            appendDocument(documentCell, tenant.cnpj, 'CNPJ');
            row.appendChild(documentCell);

            const subdomainCell = document.createElement('td');
            subdomainCell.textContent = String(tenant.subdominio || '-');
            row.appendChild(subdomainCell);

            const dateCell = document.createElement('td');
            dateCell.textContent = formatDate(tenant.created_at);
            row.appendChild(dateCell);

            const statusCell = document.createElement('td');
            const status = document.createElement('span');
            const active = Number(tenant.status) === 1;
            status.className = `status-pill ${active ? 'status-pill-active' : 'status-pill-suspended'}`;
            status.textContent = active ? 'Ativo' : 'Suspenso';
            statusCell.appendChild(status);
            row.appendChild(statusCell);

            const actionsCell = document.createElement('td');
            const actions = document.createElement('div');
            actions.className = 'sindg-actions';
            const details = document.createElement('a');
            details.className = 'btn btn-sm btn-icon sindg-action-btn btn-outline-primary';
            details.href = `/admin/shz/sindicato/detalhes/?id=${encodeURIComponent(String(tenantId))}`;
            details.title = 'Detalhes';
            details.setAttribute('data-bs-toggle', 'tooltip');
            details.setAttribute('aria-label', 'Detalhes');
            details.textContent = 'i';
            const impersonate = document.createElement('button');
            impersonate.type = 'button';
            impersonate.className = 'btn btn-sm btn-icon sindg-action-btn btn-primary js-impersonate-button';
            impersonate.dataset.tenantId = String(tenantId);
            impersonate.dataset.tenantName = String(tenant.name || '');
            impersonate.title = 'Acessar painel';
            impersonate.setAttribute('data-bs-toggle', 'tooltip');
            impersonate.setAttribute('aria-label', 'Acessar painel');
            impersonate.textContent = '↪';
            actions.append(details, impersonate);
            actionsCell.appendChild(actions);
            row.appendChild(actionsCell);
            fragment.appendChild(row);
        });
        tenantsTableBody.appendChild(fragment);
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

        if (!window.SindGSupportMode) {
            showToast('A confirmação segura do modo suporte não está disponível. Recarregue a página.');
            return;
        }

        window.SindGSupportMode.open({
            tenantId,
            tenantName: button.dataset.tenantName || '',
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

    function showProvisionError(message) {
        if (!provisionConfirmationElement.classList.contains('show')) {
            provisionConfirmationModal.show();
        }
        provisionConfirmationError.textContent = String(message || 'Não foi possível criar o sindicato.');
        provisionConfirmationError.classList.remove('d-none');
    }

    function setProvisionBusy(busy) {
        provisionConfirmationSubmit.disabled = busy;
        provisionConfirmationSubmit.classList.toggle('btn-loading', busy);
    }

    async function submitProvision() {
        if (!pendingProvision) return;

        provisionConfirmationError.classList.add('d-none');
        setProvisionBusy(true);
        try {
            const response = await fetch('/admin/shz/api/sindicatos/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({...pendingProvision, confirmed: true}),
            });
            const payloadResponse = await response.json();

            if (response.status === 428 && payloadResponse.data?.step_up_required) {
                if (!window.SindGRecentAuthentication) {
                    showProvisionError('A confirmação segura não está disponível. Recarregue a página.');
                    return;
                }

                provisionConfirmationElement.addEventListener('hidden.bs.modal', function () {
                    window.SindGRecentAuthentication.request({
                        reason: 'Para criar um sindicato ativo e sua conta administrativa, confirme sua senha e o segundo fator.',
                        onVerified: submitProvision,
                    });
                }, {once: true});
                provisionConfirmationModal.hide();
                return;
            }

            if (!payloadResponse.success) {
                showProvisionError(payloadResponse.message);
                return;
            }

            pendingProvision = null;
            provisionConfirmationModal.hide();
            newTenantForm.reset();
            tenantCnpjLookupHint.textContent = 'Ao informar um CNPJ válido, o sistema pode sugerir o nome oficial pela BrasilAPI.';
            showToast(payloadResponse.message || 'Sindicato criado.');
            loadTenants();
        } catch (error) {
            showProvisionError('Erro de comunicação. Nenhuma confirmação de criação foi recebida.');
        } finally {
            setProvisionBusy(false);
        }
    }

    provisionConfirmationForm.addEventListener('submit', (event) => {
        event.preventDefault();
        submitProvision();
    });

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
            max_users: formData.get('max_users') === '' ? null : Number(formData.get('max_users') || 10),
            max_companies: formData.get('max_companies') === '' ? null : Number(formData.get('max_companies')),
            features,
        };

        pendingProvision = payload;
        provisionConfirmationName.textContent = payload.name;
        provisionConfirmationAdmin.textContent = `${payload.admin_name} (${payload.admin_email})`;
        provisionConfirmationLimits.textContent = `Usuários: ${payload.max_users === null ? 'ilimitado' : payload.max_users}; contribuintes: ${payload.max_companies === null ? 'ilimitado' : payload.max_companies}`;
        provisionConfirmationFeatures.textContent = features.length > 0
            ? features.map((feature) => featureLabels[feature] || feature).join(', ')
            : 'Nenhum módulo adicional';
        provisionConfirmationError.classList.add('d-none');
        newTenantModalElement.addEventListener('hidden.bs.modal', function () {
            provisionConfirmationModal.show();
        }, {once: true});
        newTenantModal.hide();
    });

    loadTenants();
</script>
