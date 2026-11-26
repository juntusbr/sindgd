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
                    <div class="col-12">
                        <div class="alert alert-info mb-0" role="status">
                            O titular receberá um convite de uso único e curta duração para definir a própria senha.
                        </div>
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

<?php if ($usersScope === 'master'): ?>
    <div class="modal modal-blur fade" id="globalUserCreationConfirmationModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="globalUserCreationConfirmationForm">
                <div class="modal-header">
                    <h5 class="modal-title">Confirmar convite de Super Admin</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2" id="globalUserCreationConfirmationTarget"></p>
                    <div class="alert alert-warning">
                        Esta conta terá autoridade global sobre todos os sindicatos depois que o titular aceitar o convite
                        e definir a própria senha. A criação e o aceite ficarão auditados.
                    </div>
                    <div class="alert alert-info mb-0">
                        Esta é uma operação sensível. Se sua autenticação completa tiver mais de 15 minutos, o sistema
                        pedirá sua senha e o código de segundo fator. Isso não reduz nem encerra as 6 horas do login normal.
                    </div>
                    <div class="alert alert-danger d-none mb-0 mt-3" id="globalUserCreationConfirmationError" role="alert"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning" id="globalUserCreationConfirmationSubmit">
                        Confirmar e enviar convite
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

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
    const userModalElement = document.getElementById('userModal');
    const userModal = bootstrap.Modal.getOrCreateInstance(userModalElement);
    const userModalTitle = document.getElementById('userModalTitle');
    const editingUserIdInput = document.getElementById('editing_user_id');
    const saveUserButton = document.getElementById('saveUserButton');
    const licenseUsageText = document.getElementById('licenseUsageText');
    const licenseUsageBadge = document.getElementById('licenseUsageBadge');
    const globalCreationModalElement = document.getElementById('globalUserCreationConfirmationModal');
    const globalCreationForm = document.getElementById('globalUserCreationConfirmationForm');
    const globalCreationTarget = document.getElementById('globalUserCreationConfirmationTarget');
    const globalCreationError = document.getElementById('globalUserCreationConfirmationError');
    const globalCreationSubmit = document.getElementById('globalUserCreationConfirmationSubmit');
    const globalCreationModal = globalCreationModalElement
        ? bootstrap.Modal.getOrCreateInstance(globalCreationModalElement)
        : null;
    let pendingGlobalCreation = null;

    function roleBadge(role) {
        const badge = document.createElement('span');
        badge.className = role === 'super_admin'
            ? 'badge bg-blue text-blue-fg'
            : role === 'admin_sindicato'
                ? 'badge bg-azure text-azure-fg'
                : 'badge bg-green text-green-fg';
        badge.textContent = role === 'super_admin'
            ? 'Super Admin'
            : role === 'admin_sindicato'
                ? 'Admin Sindicato'
                : 'Operador Sindicato';
        return badge;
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

    function credentialStateLabel(user) {
        if (user.credential_state === 'pending_invitation') return 'Convite pendente';
        if (user.credential_state === 'expired_invitation') return 'Convite expirado';
        return Number(user.status) === 1 ? 'Ativo' : 'Inativo';
    }

    function renderUsers(users) {
        usersTableBody.replaceChildren();

        if (!users.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = tableColumns;
            cell.className = 'text-secondary text-center py-4';
            cell.textContent = 'Nenhum usuário encontrado.';
            row.appendChild(cell);
            usersTableBody.appendChild(row);
            usersCountLabel.textContent = '0 usuários';
            return;
        }

        const fragment = document.createDocumentFragment();

        users.forEach((user) => {
            const isActive = Number(user.status) === 1;
            const manageable = canManageTarget(user);
            const switchDisabled = !canToggleStatus || !manageable;
            const editDisabled = !canUpdateUsers || !manageable;
            const resetDisabled = !canResetPassword || !manageable;
            const blockDisabled = !canBlockUsers || !manageable;
            const row = document.createElement('tr');

            [user.name, user.email].forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = String(value ?? '');
                row.appendChild(cell);
            });

            const roleCell = document.createElement('td');
            roleCell.appendChild(roleBadge(String(user.role ?? '')));
            row.appendChild(roleCell);

            if (canManageAllTenants) {
                const tenantCell = document.createElement('td');
                tenantCell.textContent = String(user.tenant_name || '-');
                row.appendChild(tenantCell);
            }

            const statusCell = document.createElement('td');
            const statusLabel = document.createElement('label');
            statusLabel.className = 'form-check form-switch m-0';
            const statusToggle = document.createElement('input');
            statusToggle.className = 'form-check-input js-status-toggle';
            statusToggle.type = 'checkbox';
            statusToggle.dataset.userId = String(Number(user.id) || 0);
            statusToggle.checked = isActive;
            statusToggle.disabled = switchDisabled;
            const statusText = document.createElement('span');
            statusText.className = 'form-check-label';
            statusText.textContent = credentialStateLabel(user);
            statusLabel.append(statusToggle, statusText);
            statusCell.appendChild(statusLabel);
            row.appendChild(statusCell);

            const actionsCell = document.createElement('td');
            const actions = document.createElement('div');
            actions.className = 'sindg-actions';
            [
                ['js-action-edit', 'Editar', '✎', editDisabled, ''],
                ['js-action-reset-password', user.invitation_pending ? 'Reenviar convite' : 'Redefinir senha', '↻', resetDisabled, ''],
                ['js-action-block', 'Bloquear', '×', blockDisabled, 'btn-outline-danger'],
            ].forEach(([actionClass, label, symbol, disabled, extraClass]) => {
                const button = document.createElement('button');
                button.className = `btn btn-sm btn-icon sindg-action-btn ${extraClass} ${actionClass}`.trim();
                button.type = 'button';
                button.dataset.userId = String(Number(user.id) || 0);
                button.title = label;
                button.setAttribute('data-bs-toggle', 'tooltip');
                button.setAttribute('aria-label', label);
                button.disabled = Boolean(disabled);
                button.textContent = symbol;
                actions.appendChild(button);
            });
            actionsCell.appendChild(actions);
            row.appendChild(actionsCell);
            fragment.appendChild(row);
        });

        usersTableBody.appendChild(fragment);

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
        userModalTitle.textContent = usersScope === 'master' ? 'Convidar Super Admin' : 'Novo Usuário';
        userForm.reset();
        editingUserIdInput.value = '';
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
                const target = usersState.all.find((user) => Number(user.id) === userId);
                if (!target || !window.SindGCredentialReset) {
                    showToast('A confirmação segura não está disponível. Recarregue a página.');
                    return;
                }

                window.SindGCredentialReset.request({
                    endpoint: `${usersApiBase}${userId}/reset-password/`,
                    targetName: target.name,
                    invitation: target.credential_state === 'pending_invitation'
                        || target.credential_state === 'expired_invitation',
                    inactive: Number(target.status) === 0,
                    recentAuthenticationReason: `Para enviar uma nova credencial a ${String(target.name || 'este usuário')}, confirme sua senha e o segundo fator.`,
                    onCompleted(payload) {
                        showToast(payload.message || 'Convite seguro de redefinição enviado.');
                        loadUsers();
                    },
                });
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

    function showGlobalCreationError(message) {
        if (!globalCreationError) return;
        if (globalCreationModalElement && !globalCreationModalElement.classList.contains('show')) {
            globalCreationModal?.show();
        }
        globalCreationError.textContent = String(message || 'Não foi possível criar o usuário global.');
        globalCreationError.classList.remove('d-none');
    }

    function setGlobalCreationBusy(busy) {
        if (!globalCreationSubmit) return;
        globalCreationSubmit.disabled = busy;
        globalCreationSubmit.classList.toggle('btn-loading', busy);
    }

    async function submitGlobalCreation() {
        if (!pendingGlobalCreation || !globalCreationModalElement) return;

        const current = {...pendingGlobalCreation, confirmed: true};
        globalCreationError?.classList.add('d-none');
        setGlobalCreationBusy(true);

        try {
            const response = await fetch(usersApiBase, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify(current),
            });
            const payload = await response.json();

            if (response.status === 428 && payload.data?.step_up_required) {
                if (!window.SindGRecentAuthentication) {
                    showGlobalCreationError('A confirmação segura não está disponível. Recarregue a página.');
                    return;
                }

                globalCreationModalElement.addEventListener('hidden.bs.modal', function () {
                    window.SindGRecentAuthentication.request({
                        reason: 'Para convidar um Super Admin com acesso a todos os sindicatos, confirme sua senha e o segundo fator.',
                        onVerified: submitGlobalCreation,
                    });
                }, {once: true});
                globalCreationModal.hide();
                return;
            }

            if (!payload.success) {
                showGlobalCreationError(payload.message);
                return;
            }

            pendingGlobalCreation = null;
            globalCreationModal.hide();
            userForm.reset();
            showToast(payload.message || 'Convite de Super Admin enviado.');
            loadUsers();
        } catch (error) {
            showGlobalCreationError('Erro de comunicação. Nenhuma confirmação de criação foi recebida.');
        } finally {
            setGlobalCreationBusy(false);
        }
    }

    globalCreationForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        submitGlobalCreation();
    });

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

        delete payload.password;

        if (isEdit) {
            delete payload.editing_user_id;
        }

        if (!isEdit && usersScope === 'master' && globalCreationModal && globalCreationTarget) {
            delete payload.editing_user_id;
            pendingGlobalCreation = payload;
            globalCreationTarget.textContent = `${String(payload.name || '')} (${String(payload.email || '')})`;
            globalCreationError?.classList.add('d-none');
            userModalElement.addEventListener('hidden.bs.modal', function () {
                globalCreationModal.show();
            }, {once: true});
            userModal.hide();
            return;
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
