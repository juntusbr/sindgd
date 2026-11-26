<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master &rsaquo; Plataforma</div>
                <h2 class="page-title">E-mail (SMTP)</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row g-3">

            <!-- Remetente -->
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Remetente</h3>
                        <div class="card-subtitle mt-1">
                            Nome e endere&ccedil;o que aparecem nos e-mails de autentica&ccedil;&atilde;o (recupera&ccedil;&atilde;o de senha e c&oacute;digo 2FA).
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="shz_smtp_from_name">Nome do remetente</label>
                                <input class="form-control" id="shz_smtp_from_name" maxlength="150" placeholder="SindG" value="SindG">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="shz_smtp_from_email">E-mail remetente</label>
                                <input class="form-control" id="shz_smtp_from_email" type="email" maxlength="255" placeholder="noreply@sindg.com.br">
                                <div class="form-hint">Use o <strong>mesmo dom&iacute;nio do usu&aacute;rio SMTP</strong> para evitar rejei&ccedil;&atilde;o ou classifica&ccedil;&atilde;o como spam.</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Servidor SMTP -->
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Servidor SMTP</h3>
                        <div class="card-options">
                            <button class="btn btn-sm" id="shzTestSmtpBtn" type="button">Testar conex&atilde;o</button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label" for="shz_smtp_host">Servidor de sa&iacute;da (SMTP)</label>
                                <input class="form-control" id="shz_smtp_host" maxlength="255" placeholder="mail.example.com">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="shz_smtp_port">Porta</label>
                                <input class="form-control" id="shz_smtp_port" type="number" min="1" max="65535" value="587">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="shz_smtp_encryption">Conex&atilde;o</label>
                                <select class="form-select" id="shz_smtp_encryption">
                                    <option value="tls">TLS (porta 587)</option>
                                    <option value="ssl">SSL (porta 465)</option>
                                    <option value="none">Sem criptografia</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="shz_smtp_user">Usu&aacute;rio SMTP</label>
                                <input class="form-control" id="shz_smtp_user" maxlength="255" autocomplete="off">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="shz_smtp_password">Senha SMTP</label>
                                <input class="form-control" id="shz_smtp_password" type="password" maxlength="255" autocomplete="new-password"
                                       placeholder="Deixe em branco para manter a senha atual">
                                <div class="form-hint" id="shzSmtpPasswordHint">Nenhuma senha configurada.</div>
                            </div>
                            <div class="col-12">
                                <div class="alert alert-secondary mb-0" role="alert">
                                    Este SMTP &eacute; exclusivo para e-mails de autentica&ccedil;&atilde;o da plataforma (recupera&ccedil;&atilde;o de senha e 2FA).
                                    E-mails de boleto e mala direta dos sindicatos usam o SMTP configurado em cada sindicato.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Status de teste -->
            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge" id="shzSmtpTestBadge">N&atilde;o testado</span>
                        <span class="text-secondary small" id="shzSmtpTestMessage">Salve e use &ldquo;Testar conex&atilde;o&rdquo; para validar o envio.</span>
                    </div>
                </div>
            </div>

            <!-- Botão salvar -->
            <div class="col-12">
                <div class="d-flex justify-content-end gap-2">
                    <button class="btn btn-primary" id="shzSaveSmtpBtn" type="button">Salvar configura&ccedil;&otilde;es</button>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
(function () {
    const badgeEl   = document.getElementById('shzSmtpTestBadge');
    const msgEl     = document.getElementById('shzSmtpTestMessage');
    const hintEl    = document.getElementById('shzSmtpPasswordHint');
    const saveBtn   = document.getElementById('shzSaveSmtpBtn');
    const testBtn   = document.getElementById('shzTestSmtpBtn');

    function setTestStatus(status, message) {
        const map = {
            not_tested: ['bg-secondary-lt text-secondary', 'Não testado'],
            success:    ['bg-success-lt text-success',     'Conexão OK'],
            error:      ['bg-danger-lt text-danger',       'Falha na conexão'],
        };
        const [cls, label] = map[status] || map.not_tested;
        badgeEl.className = `badge ${cls}`;
        badgeEl.textContent = label;
        msgEl.textContent = message || '';
    }

    function formPayload() {
        return {
            smtp_from_name:    document.getElementById('shz_smtp_from_name').value.trim(),
            smtp_from_email:   document.getElementById('shz_smtp_from_email').value.trim(),
            smtp_host:         document.getElementById('shz_smtp_host').value.trim(),
            smtp_port:         parseInt(document.getElementById('shz_smtp_port').value, 10) || 587,
            smtp_encryption:   document.getElementById('shz_smtp_encryption').value,
            smtp_user:         document.getElementById('shz_smtp_user').value.trim(),
            smtp_password:     document.getElementById('shz_smtp_password').value,
        };
    }

    // Carregar configurações existentes
    fetch('/api/admin/shz/smtp/')
        .then(r => r.json())
        .then(payload => {
            if (!payload.success) return;
            const d = payload.data;
            document.getElementById('shz_smtp_from_name').value    = d.smtp_from_name    || 'SindG';
            document.getElementById('shz_smtp_from_email').value   = d.smtp_from_email   || '';
            document.getElementById('shz_smtp_host').value         = d.smtp_host         || '';
            document.getElementById('shz_smtp_port').value         = d.smtp_port         || 587;
            document.getElementById('shz_smtp_encryption').value   = d.smtp_encryption   || 'tls';
            document.getElementById('shz_smtp_user').value         = d.smtp_user         || '';
            if (hintEl) {
                hintEl.textContent = d.password_configured
                    ? 'Senha configurada. Deixe em branco para manter.'
                    : 'Nenhuma senha configurada.';
            }
            setTestStatus(d.last_test_status || 'not_tested', d.last_test_message || '');
        })
        .catch(() => {});

    // Salvar
    saveBtn.addEventListener('click', function () {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Salvando…';

        fetch('/api/admin/shz/smtp/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formPayload()),
        })
            .then(r => r.json())
            .then(payload => {
                if (payload.success) {
                    showToast(payload.message || 'Configurações salvas.');
                    if (hintEl && formPayload().smtp_password !== '') {
                        hintEl.textContent = 'Senha configurada. Deixe em branco para manter.';
                        document.getElementById('shz_smtp_password').value = '';
                    }
                } else {
                    showToast(payload.message || 'Não foi possível salvar.');
                }
            })
            .catch(() => showToast('Erro de comunicação com o servidor.'))
            .finally(() => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Salvar configurações';
            });
    });

    // Testar conexão
    testBtn.addEventListener('click', function () {
        testBtn.disabled = true;
        testBtn.textContent = 'Testando…';
        setTestStatus('not_tested', 'Testando conexão…');

        fetch('/api/admin/shz/smtp/test/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formPayload()),
        })
            .then(r => r.json())
            .then(payload => {
                const status  = payload.success ? 'success' : 'error';
                const message = payload.data?.message || payload.message || '';
                setTestStatus(status, message);
                showToast(message || (payload.success ? 'Conexão testada com sucesso.' : 'Falha ao testar SMTP.'));
            })
            .catch(() => {
                setTestStatus('error', 'Erro de comunicação com o servidor.');
                showToast('Erro de comunicação com o servidor.');
            })
            .finally(() => {
                testBtn.disabled = false;
                testBtn.textContent = 'Testar conexão';
            });
    });
}());
</script>
