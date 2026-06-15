<?php

declare(strict_types=1);

$tenantId = (int) ($tenant['id'] ?? 0);
?>
<style>
    .tenant-permissions-grid .form-check {
        border: 1px solid rgba(98, 105, 118, .16);
        border-radius: 6px;
        height: 100%;
        margin: 0;
        padding: .5rem .5rem .5rem 2rem;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master</div>
                <h2 class="page-title">Sindicato: <span id="tenantPageTitle"><?= htmlspecialchars((string) ($tenant['name'] ?? '')) ?></span></h2>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <button class="btn btn-primary js-quick-action" data-action="impersonate">Impersonate</button>
                <button class="btn btn-outline-warning js-quick-action" data-action="reset_admin_password">Resetar Senha de Admin</button>
                <button class="btn btn-outline-danger js-quick-action" data-action="suspend">Suspender Sindicato</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card master-card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist">
                    <li class="nav-item" role="presentation"><a href="#tabs-geral" class="nav-link active" data-bs-toggle="tab">Geral</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-usuarios" class="nav-link" data-bs-toggle="tab">Usuários</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-limites" class="nav-link" data-bs-toggle="tab">Limites & Módulos</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-auditoria" class="nav-link" data-bs-toggle="tab">Auditoria</a></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane active show" id="tabs-geral">
                        <form id="generalForm" class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="general_name">Nome do sindicato</label>
                                <input class="form-control" id="general_name" name="name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="general_cnpj">CNPJ</label>
                                <input class="form-control" id="general_cnpj" name="cnpj" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="general_subdominio">Subdomínio</label>
                                <input class="form-control" id="general_subdominio" name="subdominio" required>
                                <div class="form-hint">Usado para identificar o acesso do sindicato no ambiente.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="general_status">Status</label>
                                <select class="form-select" id="general_status" name="status">
                                    <option value="1">Ativo</option>
                                    <option value="0">Suspenso</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="general_subscription_expires_at">Validade contratual</label>
                                <input class="form-control" id="general_subscription_expires_at" name="subscription_expires_at" type="datetime-local">
                                <div class="form-hint">Em branco = vitalício/sem vencimento comercial.</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Data de Contrato</div>
                                <div class="h3 mb-0" data-geral="data_contrato">-</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Resumo do Status</div>
                                <div class="h3 mb-0" data-geral="status_label">-</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Resumo da Assinatura</div>
                                <div class="h3 mb-0" data-geral="subscription_expires_at">-</div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary" id="saveGeneralButton">Salvar Dados Gerais</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane" id="tabs-usuarios">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <div class="subheader mb-1">Usuários do sindicato</div>
                                <div class="text-secondary">Crie operadores, promova administradores e ajuste permissões finas do tenant.</div>
                            </div>
                            <button class="btn btn-primary" type="button" id="newTenantUserButton">+ Novo usuário</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th class="w-1">Ações</th>
                                </tr>
                                </thead>
                                <tbody id="tenantUsersBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="tabs-limites">
                        <form id="limitsForm" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="max_users">Limite de usuários</label>
                                <input id="max_users" name="max_users" type="number" min="1" class="form-control" placeholder="Ilimitado">
                                <div class="form-hint">Deixe em branco para permitir usuários ilimitados.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="max_companies">Máx. Contribuintes</label>
                                <input id="max_companies" name="max_companies" type="number" min="1" class="form-control" placeholder="Ilimitado">
                                <div class="form-hint">Deixe em branco para permitir contribuintes ilimitados.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="subscription_expires_at">Validade contratual</label>
                                <input id="subscription_expires_at" name="subscription_expires_at" type="datetime-local" class="form-control">
                                <div class="form-hint">Deixe em branco para acesso vitalício/sem vencimento comercial.</div>
                            </div>
                            <div class="col-12">
                                <div class="form-label">Módulos (features)</div>
                                <div class="alert alert-info py-2 mb-2">
                                    <div class="fw-semibold">Dependências entre módulos</div>
                                    <div class="small">Cadastros Base agrupa municípios/base, CNAEs e tipos de contribuição. Módulos dependentes não podem ser salvos sem a base necessária.</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2" id="featuresCheckboxes"></div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary" id="saveLimitsButton">Salvar Configurações</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane" id="tabs-auditoria">
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Evento</th>
                                    <th>Usuário</th>
                                    <th>Data/Hora</th>
                                </tr>
                                </thead>
                                <tbody id="tenantAuditBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserPermissionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form class="modal-content" id="tenantUserPermissionsForm">
            <div class="modal-header">
                <h5 class="modal-title">Editar Permissões do Usuário</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="permissionEditorUserId" value="">
                <div class="text-secondary mb-3" id="permissionEditorUserInfo">-</div>
                <div class="row g-2 tenant-permissions-grid" id="tenantUserPermissionsCheckboxes"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveTenantUserPermissionsButton">Salvar Permissões</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="tenantUserForm">
            <div class="modal-header">
                <h5 class="modal-title" id="tenantUserModalTitle">Novo usuário do sindicato</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="tenantUserId" value="">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="tenantUserName">Nome</label>
                        <input class="form-control" id="tenantUserName" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="tenantUserEmail">E-mail</label>
                        <input class="form-control" id="tenantUserEmail" type="email" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="tenantUserRole">Perfil</label>
                        <select class="form-select" id="tenantUserRole">
                            <option value="operador_sindicato">Operador Sindicato</option>
                            <option value="admin_sindicato">Admin Sindicato</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="tenantUserStatus">Status</label>
                        <select class="form-select" id="tenantUserStatus">
                            <option value="1">Ativo</option>
                            <option value="0">Inativo</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-hint">Ao criar, o sistema gera uma senha temporária exibida apenas uma vez.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveTenantUserButton">Salvar usuário</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Senha Temporária Gerada</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary mb-2">Esta senha é exibida apenas uma vez.</p>
                <input id="tenantGeneratedPasswordField" class="form-control" readonly>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Ok</button>
            </div>
        </div>
    </div>
</div>

<script>
    const tenantId = <?= $tenantId ?>;
    const availableFeatures = [
        {slug: 'empresas', label: 'Contribuintes'},
        {slug: 'escritorios', label: 'Escritórios'},
        {slug: 'master_data', label: 'Cadastros Base'},
        {slug: 'mailing', label: 'Mala Direta'},
        {slug: 'arrecadacao', label: 'Arrecadação'},
        {slug: 'relatorios', label: 'Relatórios'},
        {slug: 'cct', label: 'CCT e Tabelas'},
        {slug: 'repis', label: 'REPIS'},
        {slug: 'boletos', label: 'Boletos'},
        {slug: 'documents', label: 'Documentos/Certificados'},
        {slug: 'audit', label: 'Auditoria'}
    ];
    const featureLabels = Object.fromEntries(availableFeatures.map((feature) => [feature.slug, feature.label]));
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
    const tenantUserPermissionsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserPermissionsModal'));
    const tenantUserModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserModal'));
    const tenantUserPasswordModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserPasswordModal'));
    let tenantUsers = [];

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function roleLabel(role) {
        if (role === 'admin_sindicato') return 'Admin Sindicato';
        if (role === 'operador_sindicato') return 'Operador Sindicato';
        return role || '-';
    }

    function formatDateLabel(value) {
        if (!value) return '-';
        return new Date(value).toLocaleString('pt-BR');
    }

    function toInputDateTime(value) {
        if (!value) return '';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        const yyyy = date.getFullYear();
        const mm = String(date.getMonth() + 1).padStart(2, '0');
        const dd = String(date.getDate()).padStart(2, '0');
        const hh = String(date.getHours()).padStart(2, '0');
        const ii = String(date.getMinutes()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}T${hh}:${ii}`;
    }

    function loadGeneral() {
        fetch(`/admin/shz/api/sindicato/geral/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const data = payload.data || {};
                document.getElementById('tenantPageTitle').textContent = data.name || '-';
                document.getElementById('general_name').value = data.name || '';
                document.getElementById('general_cnpj').value = data.cnpj || '';
                document.getElementById('general_subdominio').value = data.subdominio || '';
                document.getElementById('general_status').value = Number(data.status) === 1 ? '1' : '0';
                document.getElementById('general_subscription_expires_at').value = toInputDateTime(data.subscription_expires_at);
                document.querySelector('[data-geral="status_label"]').textContent = Number(data.status) === 1 ? 'Ativo' : 'Suspenso';
                document.querySelector('[data-geral="data_contrato"]').textContent = formatDateLabel(data.data_contrato);
                document.querySelector('[data-geral="subscription_expires_at"]').textContent = data.subscription_expires_at ? formatDateLabel(data.subscription_expires_at) : 'Vitalício';
            })
            .catch(() => showToast('Não foi possível carregar dados gerais.'));
    }

    function loadUsers() {
        fetch(`/admin/shz/api/sindicato/usuarios/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('tenantUsersBody');

                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                tenantUsers = Array.isArray(payload.data) ? payload.data : [];
                body.innerHTML = tenantUsers.map((user) => `
                    <tr>
                        <td>${escapeHtml(user.name)}</td>
                        <td>${escapeHtml(user.email)}</td>
                        <td>${escapeHtml(roleLabel(user.role))}</td>
                        <td>${Number(user.status) === 1 ? 'Ativo' : 'Inativo'}</td>
                        <td>
                            <div class="sindg-actions">
                                <button class="btn btn-sm btn-icon sindg-action-btn js-tenant-user-edit" data-user-id="${user.id}" type="button" title="Editar usuário" data-bs-toggle="tooltip" aria-label="Editar usuário">✎</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn js-tenant-user-reset-password" data-user-id="${user.id}" type="button" title="Resetar senha" data-bs-toggle="tooltip" aria-label="Resetar senha">↻</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-primary js-tenant-user-edit-permissions" data-user-id="${user.id}" type="button" title="Editar permissões" data-bs-toggle="tooltip" aria-label="Editar permissões">☑</button>
                            </div>
                        </td>
                    </tr>
                `).join('');

                window.SindGAction?.refresh(body);
                bindTenantUserActions();
            })
            .catch(() => showToast('Não foi possível carregar usuários do sindicato.'));
    }

    function bindTenantUserActions() {
        document.querySelectorAll('.js-tenant-user-edit').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                const user = tenantUsers.find((item) => Number(item.id) === userId);
                if (!user) return;
                openTenantUserModal(user);
            });
        });

        document.querySelectorAll('.js-tenant-user-reset-password').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);

                if (!userId) {
                    return;
                }

                fetch(`/admin/shz/api/sindicato/usuario/reset-password/?id=${tenantId}&user_id=${userId}`, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({}),
                })
                    .then((response) => response.json())
                    .then((payload) => {
                        if (!payload.success) {
                            showToast(payload.message || 'Não foi possível resetar a senha.');
                            return;
                        }

                        document.getElementById('tenantGeneratedPasswordField').value = payload.data?.new_password || '';
                        tenantUserPasswordModal.show();
                        showToast(payload.message || 'Senha resetada com sucesso.');
                    })
                    .catch(() => showToast('Não foi possível resetar a senha.'));
            });
        });

        document.querySelectorAll('.js-tenant-user-edit-permissions').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                if (!userId) return;
                openTenantUserPermissionsEditor(userId);
            });
        });
    }

    function openTenantUserPermissionsEditor(userId) {
        fetch(`/admin/shz/api/sindicato/usuario/permissoes/?id=${tenantId}&user_id=${userId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar permissões.');
                    return;
                }

                const data = payload.data || {};
                const selected = new Set(Array.isArray(data.selected_permissions) ? data.selected_permissions : []);
                const user = data.user || {};
                document.getElementById('permissionEditorUserId').value = String(user.id || '');
                document.getElementById('permissionEditorUserInfo').textContent = `${user.name || '-'} (${user.role || '-'})`;

                document.getElementById('tenantUserPermissionsCheckboxes').innerHTML = (data.available_permissions || []).map((permission) => `
                    <div class="col-md-4">
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="permissions[]" value="${escapeHtml(permission.slug)}" ${selected.has(permission.slug) ? 'checked' : ''}>
                            <span class="form-check-label">${escapeHtml(permission.name)}</span>
                        </label>
                    </div>
                `).join('');

                tenantUserPermissionsModal.show();
            })
            .catch(() => showToast('Não foi possível carregar permissões do usuário.'));
    }

    function openTenantUserModal(user = null) {
        const isEdit = !!user;
        document.getElementById('tenantUserModalTitle').textContent = isEdit ? 'Editar usuário do sindicato' : 'Novo usuário do sindicato';
        document.getElementById('tenantUserId').value = isEdit ? String(user.id || '') : '';
        document.getElementById('tenantUserName').value = isEdit ? (user.name || '') : '';
        document.getElementById('tenantUserEmail').value = isEdit ? (user.email || '') : '';
        document.getElementById('tenantUserRole').value = isEdit ? (user.role || 'operador_sindicato') : 'operador_sindicato';
        document.getElementById('tenantUserStatus').value = isEdit && Number(user.status) === 0 ? '0' : '1';
        document.getElementById('tenantUserStatus').closest('.col-md-5')?.classList.toggle('d-none', !isEdit);
        tenantUserModal.show();
    }

    function buildFeatures(features) {
        const wrapper = document.getElementById('featuresCheckboxes');
        wrapper.innerHTML = availableFeatures.map((feature) => `
            <label class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="features[]" value="${feature.slug}" ${features.includes(feature.slug) ? 'checked' : ''}>
                <span class="form-check-label">${feature.label}</span>
            </label>
        `).join('');
    }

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

    function loadLimitsAndFeatures() {
        fetch(`/admin/shz/api/sindicato/limites-modulos/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const data = payload.data || {};
                document.getElementById('max_users').value = data.max_users === null || data.max_users === undefined ? '' : data.max_users;
                document.getElementById('max_companies').value = data.max_companies === null || data.max_companies === undefined ? '' : data.max_companies;
                document.getElementById('subscription_expires_at').value = toInputDateTime(data.subscription_expires_at);
                buildFeatures(Array.isArray(data.features) ? data.features : []);
            })
            .catch(() => showToast('Não foi possível carregar limites e módulos.'));
    }

    function loadAudit() {
        fetch(`/admin/shz/api/sindicato/auditoria/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('tenantAuditBody');

                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                body.innerHTML = (payload.data || []).map((item) => `
                    <tr>
                        <td>${item.evento}</td>
                        <td>${item.usuario || '-'}</td>
                        <td>${formatDateLabel(item.quando)}</td>
                    </tr>
                `).join('');
            })
            .catch(() => showToast('Não foi possível carregar auditoria.'));
    }

    document.getElementById('limitsForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const button = document.getElementById('saveLimitsButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const formData = new FormData(event.currentTarget);
        const features = formData.getAll('features[]');
        const dependencyError = featureDependencyError(features);
        if (dependencyError !== '') {
            showToast(dependencyError);
            button.classList.remove('btn-loading');
            button.disabled = false;
            return;
        }

        const payload = {
            max_users: formData.get('max_users') === '' ? null : Number(formData.get('max_users')),
            max_companies: formData.get('max_companies') === '' ? null : Number(formData.get('max_companies')),
            subscription_expires_at: formData.get('subscription_expires_at') || '',
            features,
        };

        fetch(`/admin/shz/api/sindicato/limites-modulos/?id=${tenantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    loadLimitsAndFeatures();
                }
            })
            .catch(() => showToast('Não foi possível salvar as configurações.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('generalForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const button = document.getElementById('saveGeneralButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const formData = new FormData(event.currentTarget);
        const payload = {
            name: String(formData.get('name') || '').trim(),
            cnpj: String(formData.get('cnpj') || '').trim(),
            subdominio: String(formData.get('subdominio') || '').trim().toLowerCase(),
            status: Number(formData.get('status') || 0),
            subscription_expires_at: formData.get('subscription_expires_at') || '',
        };

        fetch(`/admin/shz/api/sindicato/geral/?id=${tenantId}`, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    loadGeneral();
                    loadLimitsAndFeatures();
                }
            })
            .catch(() => showToast('Não foi possível salvar dados gerais.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('newTenantUserButton').addEventListener('click', () => openTenantUserModal());

    document.getElementById('tenantUserForm').addEventListener('submit', (event) => {
        event.preventDefault();

        const userId = Number(document.getElementById('tenantUserId').value || 0);
        const isEdit = userId > 0;
        const button = document.getElementById('saveTenantUserButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const payload = {
            name: document.getElementById('tenantUserName').value.trim(),
            email: document.getElementById('tenantUserEmail').value.trim(),
            role: document.getElementById('tenantUserRole').value,
            status: Number(document.getElementById('tenantUserStatus').value || 1),
        };

        fetch(isEdit
            ? `/admin/shz/api/sindicato/usuario/?id=${tenantId}&user_id=${userId}`
            : `/admin/shz/api/sindicato/usuarios/?id=${tenantId}`,
            {
                method: isEdit ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (isEdit ? 'Usuário atualizado.' : 'Usuário criado.'));

                if (!payload.success) {
                    return;
                }

                tenantUserModal.hide();
                loadUsers();

                if (!isEdit && payload.data?.new_password) {
                    document.getElementById('tenantGeneratedPasswordField').value = payload.data.new_password;
                    tenantUserPasswordModal.show();
                }
            })
            .catch(() => showToast(isEdit ? 'Não foi possível atualizar usuário.' : 'Não foi possível criar usuário.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.querySelectorAll('.js-quick-action').forEach((button) => {
        button.addEventListener('click', () => {
            const action = button.dataset.action;
            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/admin/shz/api/sindicato/quick-action/?id=${tenantId}`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action}),
            })
                .then((response) => response.json())
                .then((payload) => {
                    if (!payload.success) {
                        showToast(payload.message || 'Ação não concluída.');
                        return;
                    }

                    if (action === 'impersonate') {
                        window.location.href = payload.data?.redirect || '/app/dashboard/';
                        return;
                    }

                    if (action === 'reset_admin_password' && payload.data?.new_password) {
                        document.getElementById('tenantGeneratedPasswordField').value = payload.data.new_password;
                        tenantUserPasswordModal.show();
                        return;
                    }

                    showToast(payload.message || 'Ação executada com sucesso.');
                    if (action === 'suspend') {
                        loadGeneral();
                    }
                })
                .catch(() => showToast('Não foi possível executar ação rápida.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });
    });

    document.getElementById('tenantUserPermissionsForm').addEventListener('submit', (event) => {
        event.preventDefault();

        const userId = Number(document.getElementById('permissionEditorUserId').value || 0);

        if (!userId) {
            showToast('Usuário inválido para edição de permissões.');
            return;
        }

        const button = document.getElementById('saveTenantUserPermissionsButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const selected = Array.from(document.querySelectorAll('#tenantUserPermissionsCheckboxes input[name="permissions[]"]:checked'))
            .map((checkbox) => checkbox.value);

        fetch(`/admin/shz/api/sindicato/usuario/permissoes/?id=${tenantId}&user_id=${userId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({permissions: selected}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Permissões atualizadas.');

                if (payload.success) {
                    tenantUserPermissionsModal.hide();
                }
            })
            .catch(() => showToast('Não foi possível salvar permissões do usuário.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    loadGeneral();
    loadUsers();
    loadLimitsAndFeatures();
    loadAudit();
</script>
