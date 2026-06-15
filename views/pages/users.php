<?php

declare(strict_types=1);

$canManageAllTenants = (bool) ($can_manage_all_tenants ?? false);
$canCreateSuperAdmin = (bool) ($can_create_super_admin ?? false);
$canCreateAdminSindicato = (bool) ($can_create_admin_sindicato ?? false);
$canUpdateUsers = (bool) ($can_update_users ?? false);
$canToggleStatus = (bool) ($can_toggle_status ?? false);
$canResetPassword = (bool) ($can_reset_password ?? false);
$canBlockUsers = (bool) ($can_block_users ?? false);
$usersApiBase = rtrim((string) ($users_api_base ?? '/api/users/'), '/') . '/';
$usersScope = (string) ($users_scope ?? 'tenant');
$showLicenseUsage = (bool) ($show_license_usage ?? true);
$roleOptions = [];

if ($usersScope === 'master') {
    $roleOptions[] = ['value' => 'super_admin', 'label' => 'Super Admin'];
} else {
    if ($canCreateAdminSindicato) {
        $roleOptions[] = ['value' => 'admin_sindicato', 'label' => 'Admin Sindicato'];
    }

    $roleOptions[] = ['value' => 'operador_sindicato', 'label' => 'Operador Sindicato'];
}
?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title"><?= $usersScope === 'master' ? 'Usuários SHZ' : 'Identity Hub - Usuários do Sindicato' ?></h2>
            </div>
            <div class="col-auto ms-auto">
                <button class="btn btn-primary" id="openCreateUserModalButton">+ Novo Usuário</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="usersSearch">Busca rápida</label>
                        <input id="usersSearch" class="form-control" type="search" placeholder="Nome ou e-mail">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="usersRoleFilter">Perfil</label>
                        <select id="usersRoleFilter" class="form-select">
                            <option value="">Todos</option>
                            <option value="super_admin">Super Admin</option>
                            <option value="admin_sindicato">Admin Sindicato</option>
                            <option value="operador_sindicato">Operador Sindicato</option>
                        </select>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <span class="text-secondary fs-5" id="usersCountLabel">0 usuários</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Nome</th>
                        <th>E-mail</th>
                        <th>Perfil</th>
                        <?php if ($canManageAllTenants): ?>
                            <th>Sindicato</th>
                        <?php endif; ?>
                        <th>Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="usersTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="userForm">
            <input type="hidden" id="editing_user_id" name="editing_user_id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Novo Usuário</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <?php if ($canManageAllTenants): ?>
                        <div class="col-md-12">
                            <label class="form-label" for="tenant_id">Sindicato/Unidade</label>
                            <select class="form-select" id="tenant_id" name="tenant_id" required></select>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="name">Nome</label>
                        <input class="form-control" id="name" name="name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">E-mail</label>
                        <input class="form-control" id="email" name="email" type="email" required>
                    </div>
                    <div class="col-md-6" id="passwordFieldWrapper">
                        <label class="form-label" for="password">Senha</label>
                        <input class="form-control" id="password" name="password" type="password" minlength="8">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="role">Perfil</label>
                        <select class="form-select" id="role" name="role">
                            <?php foreach ($roleOptions as $option): ?>
                                <option value="<?= htmlspecialchars($option['value']) ?>"><?= htmlspecialchars($option['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if ($showLicenseUsage): ?>
                    <div class="alert alert-secondary mt-3 py-2 mb-0 d-flex align-items-center justify-content-between">
                        <span id="licenseUsageText">Você possui 0 de 0 licenças de usuário utilizadas.</span>
                        <span class="badge bg-secondary-lt text-secondary" id="licenseUsageBadge">Plano</span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveUserButton">Salvar</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="passwordResultModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Senha Temporária Gerada</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary mb-2">Esta senha é exibida apenas uma vez.</p>
                <input class="form-control" id="generatedPasswordField" readonly>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Ok</button>
            </div>
        </div>
    </div>
</div>

<script>
    const canManageAllTenants = <?= $canManageAllTenants ? 'true' : 'false' ?>;
    const canUpdateUsers = <?= $canUpdateUsers ? 'true' : 'false' ?>;
    const canToggleStatus = <?= $canToggleStatus ? 'true' : 'false' ?>;
    const canResetPassword = <?= $canResetPassword ? 'true' : 'false' ?>;
    const canBlockUsers = <?= $canBlockUsers ? 'true' : 'false' ?>;
    const canCreateSuperAdmin = <?= $canCreateSuperAdmin ? 'true' : 'false' ?>;
    const usersApiBase = <?= json_encode($usersApiBase) ?>;
    const usersScope = <?= json_encode($usersScope) ?>;
    const showLicenseUsage = <?= $showLicenseUsage ? 'true' : 'false' ?>;
    const tableColumns = canManageAllTenants ? 6 : 5;
    const usersState = {all: [], filtered: []};
    let createBlockedByLimit = false;
    let currentFormMode = 'create';

    const usersTableBody = document.getElementById('usersTableBody');
    const usersSearchInput = document.getElementById('usersSearch');
    const usersRoleFilter = document.getElementById('usersRoleFilter');
    const usersCountLabel = document.getElementById('usersCountLabel');
    const openCreateUserModalButton = document.getElementById('openCreateUserModalButton');
    const userForm = document.getElementById('userForm');
    const userModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('userModal'));
    const userModalTitle = document.getElementById('userModalTitle');
    const editingUserIdInput = document.getElementById('editing_user_id');
    const passwordFieldWrapper = document.getElementById('passwordFieldWrapper');
    const passwordField = document.getElementById('password');
    const saveUserButton = document.getElementById('saveUserButton');
    const generatedPasswordField = document.getElementById('generatedPasswordField');
    const passwordResultModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('passwordResultModal'));
    const licenseUsageText = document.getElementById('licenseUsageText');
    const licenseUsageBadge = document.getElementById('licenseUsageBadge');

    function roleBadge(role) {
        if (role === 'super_admin') return '<span class="badge bg-blue text-blue-fg">Super Admin</span>';
        if (role === 'admin_sindicato') return '<span class="badge bg-azure text-azure-fg">Admin Sindicato</span>';
        return '<span class="badge bg-green text-green-fg">Operador Sindicato</span>';
    }

    function canManageTarget(user) {
        if (usersScope === 'master') {
            return user.role === 'super_admin';
        }

        if (canCreateSuperAdmin) {
            return true;
        }

        return user.role === 'operador_sindicato';
    }

    function renderUsers(users) {
        if (!users.length) {
            usersTableBody.innerHTML = `<tr><td colspan="${tableColumns}" class="text-secondary text-center py-4">Nenhum usuário encontrado.</td></tr>`;
            usersCountLabel.textContent = '0 usuários';
            return;
        }

        usersTableBody.innerHTML = users.map((user) => {
            const isActive = Number(user.status) === 1;
            const manageable = canManageTarget(user);
            const switchDisabled = !canToggleStatus || !manageable;
            const editDisabled = !canUpdateUsers || !manageable;
            const resetDisabled = !canResetPassword || !manageable;
            const blockDisabled = !canBlockUsers || !manageable;

            return `
                <tr>
                    <td>${user.name}</td>
                    <td>${user.email}</td>
                    <td>${roleBadge(user.role)}</td>
                    ${canManageAllTenants ? `<td>${user.tenant_name || '-'}</td>` : ''}
                    <td>
                        <label class="form-check form-switch m-0">
                            <input class="form-check-input js-status-toggle" type="checkbox" data-user-id="${user.id}" ${isActive ? 'checked' : ''} ${switchDisabled ? 'disabled' : ''}>
                            <span class="form-check-label">${isActive ? 'Ativo' : 'Inativo'}</span>
                        </label>
                    </td>
                    <td>
                        <div class="sindg-actions">
                            <button class="btn btn-sm btn-icon sindg-action-btn js-action-edit" type="button" data-user-id="${user.id}" title="Editar" data-bs-toggle="tooltip" aria-label="Editar" ${editDisabled ? 'disabled' : ''}>✎</button>
                            <button class="btn btn-sm btn-icon sindg-action-btn js-action-reset-password" type="button" data-user-id="${user.id}" title="Redefinir senha" data-bs-toggle="tooltip" aria-label="Redefinir senha" ${resetDisabled ? 'disabled' : ''}>↻</button>
                            <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger js-action-block" type="button" data-user-id="${user.id}" title="Bloquear" data-bs-toggle="tooltip" aria-label="Bloquear" ${blockDisabled ? 'disabled' : ''}>×</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        usersCountLabel.textContent = `${users.length} usuário(s)`;
        bindRowEvents();
        window.SindGAction?.refresh(usersTableBody);
    }

    function applyFilters() {
        const search = (usersSearchInput.value || '').trim().toLowerCase();
        const roleFilter = usersRoleFilter.value;
        usersState.filtered = usersState.all.filter((user) => {
            const matchesRole = roleFilter === '' || user.role === roleFilter;
            const haystack = `${user.name} ${user.email}`.toLowerCase();
            return matchesRole && (search === '' || haystack.includes(search));
        });
        renderUsers(usersState.filtered);
    }

    function loadUsers() {
        fetch(usersApiBase)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar usuários.');
                    return;
                }
                usersState.all = Array.isArray(payload.data) ? payload.data : [];
                applyFilters();
            })
            .catch(() => showToast('Não foi possível carregar usuários.'));
    }

    function refreshUsageHint() {
        if (!showLicenseUsage || !licenseUsageText || !licenseUsageBadge) {
            createBlockedByLimit = false;
            updateSaveState();
            return Promise.resolve();
        }

        return fetch(`${usersApiBase}usage/`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    licenseUsageText.textContent = 'Não foi possível calcular licenças.';
                    licenseUsageBadge.textContent = 'Indisponível';
                    createBlockedByLimit = false;
                    updateSaveState();
                    return;
                }

                const usage = payload.data || {};
                const used = Number(usage.active_users || 0);
                const max = usage.max_users === null || usage.max_users === undefined ? 'Ilimitado' : Number(usage.max_users);
                const reached = Boolean(usage.limit_reached);
                licenseUsageText.textContent = `Você possui ${used} de ${max} licenças de usuário utilizadas.`;
                licenseUsageBadge.textContent = reached ? 'Limite Atingido' : 'Disponível';
                licenseUsageBadge.className = reached ? 'badge bg-red-lt text-red' : 'badge bg-green-lt text-green';
                createBlockedByLimit = reached;
                updateSaveState();
            })
            .catch(() => {
                licenseUsageText.textContent = 'Não foi possível calcular licenças.';
                licenseUsageBadge.textContent = 'Indisponível';
                createBlockedByLimit = false;
                updateSaveState();
            });
    }

    function updateSaveState() {
        const blocked = currentFormMode === 'create' && createBlockedByLimit;
        saveUserButton.disabled = blocked;
        saveUserButton.title = blocked ? 'Limite de usuários atingido para este tenant.' : '';
    }

    function openCreateModal() {
        currentFormMode = 'create';
        userModalTitle.textContent = 'Novo Usuário';
        userForm.reset();
        editingUserIdInput.value = '';
        passwordFieldWrapper.style.display = '';
        passwordField.required = true;
        updateSaveState();
        refreshUsageHint();
        userModal.show();
    }

    function openEditModal(userId) {
        const user = usersState.all.find((item) => Number(item.id) === Number(userId));

        if (!user) {
            showToast('Usuário não encontrado na listagem atual.');
            return;
        }

        currentFormMode = 'edit';
        userModalTitle.textContent = 'Editar Usuário';
        editingUserIdInput.value = String(user.id);
        document.getElementById('name').value = user.name || '';
        document.getElementById('email').value = user.email || '';
        document.getElementById('role').value = user.role || 'operador_sindicato';
        passwordField.value = '';
        passwordField.required = false;
        passwordFieldWrapper.style.display = 'none';
        createBlockedByLimit = false;
        updateSaveState();
        userModal.show();
    }

    function bindRowEvents() {
        document.querySelectorAll('.js-status-toggle').forEach((toggle) => {
            toggle.addEventListener('change', () => {
                const userId = Number(toggle.dataset.userId || 0);
                const status = toggle.checked;
                fetch(`${usersApiBase}status/?id=${userId}`, {
                    method: 'PATCH',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({status}),
                })
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message || 'Status atualizado.');
                        if (!payload.success) {
                            toggle.checked = !status;
                            return;
                        }
                        loadUsers();
                    })
                    .catch(() => {
                        toggle.checked = !status;
                        showToast('Não foi possível atualizar status do usuário.');
                    });
            });
        });

        document.querySelectorAll('.js-action-edit').forEach((button) => {
            button.addEventListener('click', () => openEditModal(button.dataset.userId));
        });

        document.querySelectorAll('.js-action-reset-password').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                if (!userId) return;
                fetch(`${usersApiBase}reset-password/?id=${userId}`, {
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
                        generatedPasswordField.value = payload.data?.new_password || '';
                        passwordResultModal.show();
                        showToast(payload.message || 'Senha resetada com sucesso.');
                    })
                    .catch(() => showToast('Não foi possível resetar a senha.'));
            });
        });

        document.querySelectorAll('.js-action-block').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                if (!userId) return;
                fetch(`${usersApiBase}block/?id=${userId}`, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({}),
                })
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message || 'Usuário bloqueado.');
                        if (payload.success) {
                            loadUsers();
                        }
                    })
                    .catch(() => showToast('Não foi possível bloquear o usuário.'));
            });
        });
    }

    userForm.addEventListener('submit', (event) => {
        event.preventDefault();

        if (currentFormMode === 'create' && createBlockedByLimit) {
            showToast('Limite de usuários atingido para este plano.');
            return;
        }

        const payload = Object.fromEntries(new FormData(userForm).entries());
        const userId = Number(editingUserIdInput.value || 0);
        const isEdit = currentFormMode === 'edit' && userId > 0;
        const endpoint = isEdit ? `${usersApiBase}update/?id=${userId}` : usersApiBase;
        const method = isEdit ? 'PUT' : 'POST';

        if (isEdit) {
            delete payload.password;
            delete payload.editing_user_id;
        }

        fetch(endpoint, {
            method,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payloadResponse) => {
                showToast(payloadResponse.message || 'Operação concluída.');
                if (payloadResponse.success) {
                    userModal.hide();
                    loadUsers();
                }
            })
            .catch(() => showToast('Não foi possível salvar o usuário.'))
            .finally(() => updateSaveState());
    });

    usersSearchInput.addEventListener('input', applyFilters);
    usersRoleFilter.addEventListener('change', applyFilters);
    openCreateUserModalButton.addEventListener('click', openCreateModal);

    loadUsers();
    refreshUsageHint();
</script>
