<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Conta</div>
                <h2 class="page-title">Meu Perfil</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row g-3 justify-content-center">
            <div class="col-lg-7">

                <!-- Dados pessoais -->
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">Dados da conta</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="perfil_name">Nome</label>
                                <input class="form-control" id="perfil_name" maxlength="150"
                                       value="<?= htmlspecialchars($user['name'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">E-mail</label>
                                <input class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>" readonly disabled>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Perfil de acesso</label>
                                <input class="form-control" value="<?= htmlspecialchars(match ($user['role'] ?? '') {
                                    'super_admin'          => 'Super Admin',
                                    'admin_sindicato'      => 'Admin Sindicato',
                                    'operador_sindicato'   => 'Operador Sindicato',
                                    default                => (string) ($user['role'] ?? '')
                                }) ?>" readonly disabled>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end">
                        <button class="btn btn-primary" id="saveProfileBtn" type="button">Salvar dados</button>
                    </div>
                </div>

                <!-- Alterar senha -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Alterar senha</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="current_password">Senha atual</label>
                                <div class="input-group">
                                    <input class="form-control" id="current_password" type="password" autocomplete="current-password" maxlength="1024">
                                    <button class="btn btn-outline-secondary" type="button" data-pw-toggle="current_password" tabindex="-1" aria-label="Mostrar/ocultar senha">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="new_password">Nova senha</label>
                                <div class="input-group">
                                    <input class="form-control" id="new_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" placeholder="Mínimo 12 caracteres">
                                    <button class="btn btn-outline-secondary" type="button" data-pw-toggle="new_password" tabindex="-1" aria-label="Mostrar/ocultar senha">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="new_password_confirm">Confirmar nova senha</label>
                                <div class="input-group">
                                    <input class="form-control" id="new_password_confirm" type="password" autocomplete="new-password" minlength="12" maxlength="72">
                                    <button class="btn btn-outline-secondary" type="button" data-pw-toggle="new_password_confirm" tabindex="-1" aria-label="Mostrar/ocultar senha">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-check">
                                    <input class="form-check-input" id="logout_current_session" type="checkbox">
                                    <span class="form-check-label">Encerrar também esta sessão após alterar a senha</span>
                                </label>
                                <div class="form-hint">As outras sessões, links de recuperação e desafios 2FA serão sempre revogados.</div>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end">
                        <button class="btn btn-warning" id="changePasswordBtn" type="button">Alterar senha</button>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<script>
(function () {
    document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.pwToggle);
            if (!input) return;
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });

    const saveProfileBtn     = document.getElementById('saveProfileBtn');
    const changePasswordBtn  = document.getElementById('changePasswordBtn');

    saveProfileBtn.addEventListener('click', function () {
        const name = document.getElementById('perfil_name').value.trim();
        if (!name) { showToast('O nome não pode ser vazio.'); return; }

        saveProfileBtn.classList.add('btn-loading');
        saveProfileBtn.disabled = true;

        fetch('/api/perfil/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name }),
        })
            .then(r => r.json())
            .then(payload => {
                showToast(payload.message || (payload.success ? 'Perfil atualizado.' : 'Erro ao salvar.'));
            })
            .catch(() => showToast('Erro de comunicação com o servidor.'))
            .finally(() => {
                saveProfileBtn.classList.remove('btn-loading');
                saveProfileBtn.disabled = false;
            });
    });

    changePasswordBtn.addEventListener('click', function () {
        const current = document.getElementById('current_password').value;
        const newPw   = document.getElementById('new_password').value;
        const confirm = document.getElementById('new_password_confirm').value;

        if (!current || !newPw || !confirm) { showToast('Preencha todos os campos de senha.'); return; }
        if (newPw.length < 12) { showToast('A nova senha deve ter pelo menos 12 caracteres.'); return; }
        if (new TextEncoder().encode(newPw).length > 72) { showToast('A nova senha deve ter no máximo 72 bytes.'); return; }
        if (newPw !== confirm) { showToast('A confirmação não coincide com a nova senha.'); return; }
        const logoutCurrent = document.getElementById('logout_current_session').checked;

        changePasswordBtn.classList.add('btn-loading');
        changePasswordBtn.disabled = true;

        fetch('/api/perfil/senha/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                current_password: current,
                new_password: newPw,
                new_password_confirm: confirm,
                logout_current: logoutCurrent,
            }),
        })
            .then(r => r.json())
            .then(payload => {
                showToast(payload.message || (payload.success ? 'Senha alterada.' : 'Erro ao alterar senha.'));
                if (payload.success) {
                    document.getElementById('current_password').value    = '';
                    document.getElementById('new_password').value        = '';
                    document.getElementById('new_password_confirm').value = '';
                    if (payload.data?.logout_current) {
                        window.setTimeout(() => window.location.assign(payload.data.redirect || '/login/'), 1000);
                    }
                } else if (payload.data?.reauthenticate) {
                    document.getElementById('current_password').value = '';
                    document.getElementById('new_password').value = '';
                    document.getElementById('new_password_confirm').value = '';
                    window.setTimeout(() => window.location.assign(payload.data.redirect || '/login/'), 1200);
                }
            })
            .catch(() => showToast('Erro de comunicação com o servidor.'))
            .finally(() => {
                changePasswordBtn.classList.remove('btn-loading');
                changePasswordBtn.disabled = false;
            });
    });
}());
</script>
