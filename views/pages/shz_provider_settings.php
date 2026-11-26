<?php
use App\Banking\BankProviderRegistry;
?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master</div>
                <h2 class="page-title">Integrações Bancárias — Providers</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Providers disponíveis</h3>
                <div class="card-subtitle mt-1">
                    Links e status exibidos aos tenants no modal de configuração de integração bancária.
                    Desabilitar um provider oculta a opção para todos os tenants. Novo provider bancário exige implementação técnica antes de aparecer aqui.
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Status</th>
                            <th>Link do portal</th>
                            <th>Label do link</th>
                            <th>Docs</th>
                            <th>Certificado</th>
                            <th class="w-1">Ações</th>
                        </tr>
                    </thead>
                    <tbody id="providersTableBody">
                        <tr><td colspan="7" class="text-center text-secondary py-4">Carregando…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="container-xl mt-3">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Logos globais por FEBRABAN</h3>
                <div class="card-subtitle mt-1">
                    Aplicadas automaticamente pelo código FEBRABAN. Tenants não configuram este campo — o sistema resolve o logo na geração do boleto.
                </div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline-primary" id="newBankLogoBtn" type="button">+ Nova logo</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-sindg-paginated>
                <thead>
                    <tr>
                        <th>FEBRABAN</th>
                        <th>Banco</th>
                        <th>Logo / caminho</th>
                        <th>Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                </thead>
                <tbody id="bankLogosTableBody">
                    <tr><td colspan="5" class="text-center text-secondary py-4">Carregando…</td></tr>
                </tbody>
            </table>
        </div>
        <div class="card-footer text-muted small">
            Para usar uma nova imagem, inclua o arquivo em <code>public/assets/img/banks/</code> e cadastre o caminho público, por exemplo <code>/assets/img/banks/banco.svg</code>.
        </div>
    </div>
</div>

<div class="container-xl mt-3">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="card-title">Templates globais de boleto</h3>
                <div class="card-subtitle mt-1">
                    Estrutura visual aprovada pela SHZ. Tenants escolhem o template e editam identidade/textos, mas não alteram a ficha bancária.
                </div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline-primary" id="newBoletoTemplateBtn" type="button">+ Novo template</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table" data-sindg-paginated>
                <thead>
                    <tr>
                        <th>Template</th>
                        <th>Arquivo</th>
                        <th>Status</th>
                        <th>Padrão</th>
                        <th class="w-1">Ações</th>
                    </tr>
                </thead>
                <tbody id="boletoTemplatesTableBody">
                    <tr><td colspan="5" class="text-center text-secondary py-4">Carregando…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal edição -->
<div class="modal modal-blur fade" id="providerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Editar Provider</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editProvider">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="text-secondary text-uppercase small fw-semibold mb-3">Dados do provider</div>
                        <div class="mb-3">
                            <label class="form-label">Provider</label>
                            <input class="form-control" id="editProviderName" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="editEnabled">
                                <label class="form-check-label" for="editEnabled">Habilitado</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">URL do portal</label>
                            <input class="form-control" type="url" id="editPortalUrl" placeholder="https://developers.banco.com.br/">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Label do link</label>
                            <input class="form-control" id="editPortalLabel" placeholder="Portal Banco Developer" maxlength="100">
                        </div>
                        <div class="mb-0">
                            <label class="form-label">URL de documentação <span class="text-muted">(opcional)</span></label>
                            <input class="form-control" type="url" id="editDocsUrl" placeholder="https://developers.banco.com.br/docs">
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="text-secondary text-uppercase small fw-semibold mb-3">Certificado e parceria</div>
                        <div class="mb-3">
                            <label class="form-label">Certificado mTLS do provider</label>
                            <select class="form-select" id="editCertificateMode">
                                <option value="tenant">Certificado do sindicato</option>
                                <option value="partner_with_tenant_fallback">Certificado de parceria SHZ + fallback do sindicato</option>
                            </select>
                            <div class="form-hint">
                                Sicoob sem parceria usa Client ID + certificado A1 do cooperado. Com parceria, a SHZ mantém um certificado global; se ele não existir ou não estiver válido, o certificado cadastrado pelo tenant segue como fallback.
                            </div>
                        </div>
                        <div class="alert alert-info" id="partnerCertificateStatus"></div>
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label class="form-label">Enviar certificado de parceria <span class="text-muted">(.pem ou .p12)</span></label>
                                <input class="form-control" type="file" id="partnerCertificateFile" accept=".pem,.p12">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label">Senha do certificado <span class="text-muted">(para .p12)</span></label>
                                <input class="form-control" type="password" id="partnerCertificatePassword" autocomplete="new-password">
                            </div>
                            <div class="col-12">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="uploadPartnerCertificateBtn">Enviar certificado de parceria</button>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label class="form-label">Observações internas SHZ</label>
                            <textarea class="form-control" id="editPartnerCertificateNotes" rows="2" maxlength="500" placeholder="Ex.: parceria Sicoob sem necessidade de certificado do tenant em produção."></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="saveProviderBtn">Salvar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="bankLogoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="bankLogoModalTitle">Logo Bancária</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">FEBRABAN</label>
                        <input class="form-control" id="editBankLogoFebraban" maxlength="3" inputmode="numeric" placeholder="001">
                        <div class="form-hint" id="bankLogoLookupHint">Digite 3 dígitos para buscar o banco na BrasilAPI.</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Banco</label>
                        <input class="form-control" id="editBankLogoName" maxlength="150" placeholder="Nome oficial do banco">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Caminho público da logo <span class="text-muted">(opcional)</span></label>
                        <input class="form-control" id="editBankLogoPath" maxlength="255" placeholder="/assets/img/banks/banco.svg">
                        <div class="form-hint">Se ficar vazio, o boleto imprime o nome do banco em texto.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="editBankLogoStatus">
                            <span class="form-check-label">Ativo para impressão</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="saveBankLogoBtn">Salvar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="boletoTemplateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Editar Template de Boleto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Chave do template</label>
                    <input class="form-control" id="editBoletoTemplateKey" maxlength="60">
                    <div class="form-hint">A chave precisa corresponder a um arquivo em <code>views/boletos/templates/{chave}.php</code>.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nome</label>
                    <input class="form-control" id="editBoletoTemplateName" maxlength="120">
                </div>
                <div class="mb-3">
                    <label class="form-label">Descrição</label>
                    <textarea class="form-control" id="editBoletoTemplateDescription" rows="3" maxlength="255"></textarea>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="editBoletoTemplateStatus">
                            <span class="form-check-label">Ativo para tenants</span>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="editBoletoTemplateDefault">
                            <span class="form-check-label">Template padrão global</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="saveBoletoTemplateBtn">Salvar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const PROVIDER_LABELS = <?= json_encode(\App\Banking\BankProviderRegistry::providerLabels(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    const tbody       = document.getElementById('providersTableBody');
    const bankLogoTbody = document.getElementById('bankLogosTableBody');
    const boletoTbody = document.getElementById('boletoTemplatesTableBody');
    const modal       = bootstrap.Modal.getOrCreateInstance(document.getElementById('providerModal'));
    const bankLogoModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bankLogoModal'));
    const boletoModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('boletoTemplateModal'));
    const saveBtn     = document.getElementById('saveProviderBtn');
    const saveBankLogoBtn = document.getElementById('saveBankLogoBtn');
    const saveBoletoTemplateBtn = document.getElementById('saveBoletoTemplateBtn');
    const uploadPartnerCertificateBtn = document.getElementById('uploadPartnerCertificateBtn');
    const newBankLogoBtn = document.getElementById('newBankLogoBtn');
    const newBoletoTemplateBtn = document.getElementById('newBoletoTemplateBtn');
    const bankLogoLookupHint = document.getElementById('bankLogoLookupHint');

    function load() {
        fetch('/admin/shz/api/provider-settings/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message || 'Erro ao carregar.'); return; }
                render(p.data);
            })
            .catch(() => showToast('Erro ao carregar providers.'));
    }

    function loadBoletoTemplates() {
        fetch('/admin/shz/api/boleto-templates')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message || 'Erro ao carregar templates.'); return; }
                renderBoletoTemplates(p.data);
            })
            .catch(() => showToast('Erro ao carregar templates de boleto.'));
    }

    function loadBankLogos() {
        fetch('/admin/shz/api/bank-logos')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message || 'Erro ao carregar logos.'); return; }
                renderBankLogos(p.data);
            })
            .catch(() => showToast('Erro ao carregar logos bancárias.'));
    }

    function render(rows) {
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-secondary py-4">Nenhum provider.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(r => `
            <tr>
                <td><strong>${PROVIDER_LABELS[r.provider] ?? r.provider}</strong><br>
                    <code class="text-secondary small">${r.provider}</code></td>
                <td>${r.enabled
                    ? '<span class="badge bg-green-lt text-green">Habilitado</span>'
                    : '<span class="badge bg-secondary-lt text-secondary">Desabilitado</span>'}</td>
                <td>${r.portal_url ? `<a href="${r.portal_url}" target="_blank" rel="noopener">${r.portal_url}</a>` : '<span class="text-secondary">—</span>'}</td>
                <td>${r.portal_label ?? '<span class="text-secondary">—</span>'}</td>
                <td>${r.docs_url ? `<a href="${r.docs_url}" target="_blank" rel="noopener">Ver docs</a>` : '<span class="text-secondary">—</span>'}</td>
                <td>${providerCertificateBadge(r)}</td>
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon sindg-action-btn js-toggle-provider"
                            type="button"
                            data-provider="${r.provider}"
                            data-enabled="${r.enabled ? '1' : '0'}"
                            title="${r.enabled ? 'Desabilitar provider' : 'Habilitar provider'}"
                            data-bs-toggle="tooltip"
                            aria-label="${r.enabled ? 'Desabilitar provider' : 'Habilitar provider'}">${r.enabled ? '⏸' : '▶'}</button>
                        <button class="btn btn-sm btn-icon sindg-action-btn js-edit" type="button" data-provider="${r.provider}" title="Editar provider" data-bs-toggle="tooltip" aria-label="Editar provider">✎</button>
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(tbody);

        tbody.dataset.rows = JSON.stringify(rows);
    }

    function providerCertificateBadge(row) {
        if (row.certificate_mode === 'partner_with_tenant_fallback') {
            const expires = row.partner_certificate_expires_at ? ` · vence ${dateLabel(row.partner_certificate_expires_at)}` : '';
            return row.has_partner_certificate
                ? `<span class="badge bg-green-lt text-green">Parceria SHZ</span><div class="text-secondary small">${escapeHtml(row.partner_certificate_filename || 'cert.pem')}${escapeHtml(expires)}</div>`
                : '<span class="badge bg-yellow-lt text-yellow">Parceria sem arquivo</span><div class="text-secondary small">Tenant será fallback.</div>';
        }

        return '<span class="badge bg-blue-lt text-blue">Tenant</span><div class="text-secondary small">Certificado por sindicato.</div>';
    }

    function dateLabel(value) {
        if (!value) return '';
        return String(value).slice(0, 10).split('-').reverse().join('/');
    }

    function renderBoletoTemplates(rows) {
        if (!rows.length) {
            boletoTbody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhum template.</td></tr>';
            return;
        }

        boletoTbody.innerHTML = rows.map(r => `
            <tr>
                <td><strong>${escapeHtml(r.name)}</strong><br><code class="text-secondary small">${escapeHtml(r.template_key)}</code><div class="text-secondary small">${escapeHtml(r.description || '')}</div></td>
                <td><code class="small">${escapeHtml(r.view_path)}</code></td>
                <td>${Number(r.status) === 1
                    ? '<span class="badge bg-green-lt text-green">Ativo</span>'
                    : '<span class="badge bg-secondary-lt text-secondary">Inativo</span>'}</td>
                <td>${Number(r.is_default) === 1
                    ? '<span class="badge bg-orange-lt text-orange">Padrão</span>'
                    : '<span class="text-secondary">—</span>'}</td>
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon sindg-action-btn js-edit-template" type="button" data-template="${escapeHtml(r.template_key)}" title="Editar template" data-bs-toggle="tooltip" aria-label="Editar template">✎</button>
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(boletoTbody);

        document.querySelectorAll('.js-edit-template').forEach(btn => {
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                openBoletoTemplateEdit(btn.dataset.template, rows);
            });
        });
    }

    function renderBankLogos(rows) {
        if (!rows.length) {
            bankLogoTbody.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">Nenhuma logo cadastrada.</td></tr>';
            return;
        }

        bankLogoTbody.innerHTML = rows.map(r => {
            const path = r.logo_path || '';
            return `
                <tr>
                    <td><code>${escapeHtml(r.febraban_code)}</code></td>
                    <td>${escapeHtml(r.bank_name)}</td>
                    <td>${path
                        ? `<span class="d-inline-flex align-items-center gap-2"><img src="${escapeHtml(path)}" alt="" style="max-height:22px;max-width:82px;object-fit:contain"><code class="small text-muted">${escapeHtml(path)}</code></span>`
                        : '<span class="text-secondary">Sem logo — imprime texto</span>'}</td>
                    <td>${Number(r.status) === 1
                        ? '<span class="badge bg-green-lt text-green">Ativo</span>'
                        : '<span class="badge bg-secondary-lt text-secondary">Inativo</span>'}</td>
                    <td>
                        <div class="sindg-actions">
                            <button class="btn btn-sm btn-icon sindg-action-btn js-edit-bank-logo" type="button" data-febraban="${escapeHtml(r.febraban_code)}" title="Editar logo" data-bs-toggle="tooltip" aria-label="Editar logo">✎</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
        window.SindGAction?.refresh(bankLogoTbody);

        document.querySelectorAll('.js-edit-bank-logo').forEach(btn => {
            btn.addEventListener('click', (event) => {
                event.preventDefault();
                openBankLogoEdit(btn.dataset.febraban, rows);
            });
        });
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
    }

    function openEdit(provider, rows) {
        const r = rows.find(x => x.provider === provider);
        if (!r) return;

        document.getElementById('editProvider').value      = r.provider;
        document.getElementById('editProviderName').value  = PROVIDER_LABELS[r.provider] ?? r.provider;
        document.getElementById('editEnabled').checked     = r.enabled;
        document.getElementById('editPortalUrl').value     = r.portal_url   ?? '';
        document.getElementById('editPortalLabel').value   = r.portal_label ?? '';
        document.getElementById('editDocsUrl').value       = r.docs_url     ?? '';
        document.getElementById('editCertificateMode').value = r.certificate_mode || 'tenant';
        document.getElementById('editPartnerCertificateNotes').value = r.partner_certificate_notes || '';
        document.getElementById('partnerCertificateFile').value = '';
        document.getElementById('partnerCertificatePassword').value = '';
        document.getElementById('partnerCertificateStatus').innerHTML = providerCertificateHelp(r);
        modal.show();
    }

    function providerCertificateHelp(row) {
        if ((row.certificate_mode || 'tenant') === 'partner_with_tenant_fallback') {
            if (row.has_partner_certificate) {
                return `Certificado de parceria cadastrado para <strong>${escapeHtml(PROVIDER_LABELS[row.provider] || row.provider)}</strong>. O tenant poderá manter certificado próprio como fallback. ${row.partner_certificate_expires_at ? `Validade: <strong>${dateLabel(row.partner_certificate_expires_at)}</strong>.` : 'Validade não identificada.'}`;
            }

            return `Modo de parceria ativo, mas sem certificado global enviado. Até o envio do arquivo, o tenant continuará usando o certificado próprio quando o provider exigir mTLS.`;
        }

        return `Modo padrão: cada sindicato informa o próprio certificado quando o banco exigir mTLS. Para Sicoob com parceria homologada, selecione o modo de parceria e envie o certificado global SHZ.`;
    }

    function tableRowsFromDataset(tableBody) {
        try {
            return JSON.parse(tableBody.dataset.rows || '[]');
        } catch (error) {
            return [];
        }
    }

    function toggleProvider(provider, enabled, rows, button = null) {
        const r = rows.find(x => x.provider === provider);
        if (!r) return;

        const payload = {
            provider: r.provider,
            enabled,
            portal_url: r.portal_url || '',
            portal_label: r.portal_label || '',
            docs_url: r.docs_url || '',
        };

        if (button) {
            button.disabled = true;
        }

        fetch('/admin/shz/api/provider-settings/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || (enabled ? 'Provider habilitado.' : 'Provider desabilitado.'));
                if (p.success) load();
            })
            .catch(() => showToast('Erro ao alterar status do provider.'))
            .finally(() => {
                if (button) {
                    button.disabled = false;
                }
            });
    }

    function openBoletoTemplateEdit(templateKey, rows) {
        const r = rows.find(x => x.template_key === templateKey);
        if (!r) return;

        document.querySelector('#boletoTemplateModal .modal-title').textContent = 'Editar Template de Boleto';
        document.getElementById('editBoletoTemplateKey').value = r.template_key;
        document.getElementById('editBoletoTemplateKey').readOnly = true;
        document.getElementById('editBoletoTemplateName').value = r.name || '';
        document.getElementById('editBoletoTemplateDescription').value = r.description || '';
        document.getElementById('editBoletoTemplateStatus').checked = Number(r.status) === 1;
        document.getElementById('editBoletoTemplateDefault').checked = Number(r.is_default) === 1;
        boletoModal.show();
    }

    function openBoletoTemplateCreate() {
        document.querySelector('#boletoTemplateModal .modal-title').textContent = 'Novo Template de Boleto';
        document.getElementById('editBoletoTemplateKey').value = '';
        document.getElementById('editBoletoTemplateKey').readOnly = false;
        document.getElementById('editBoletoTemplateName').value = '';
        document.getElementById('editBoletoTemplateDescription').value = '';
        document.getElementById('editBoletoTemplateStatus').checked = true;
        document.getElementById('editBoletoTemplateDefault').checked = false;
        boletoModal.show();
    }

    function openBankLogoEdit(febraban, rows) {
        const r = rows.find(x => x.febraban_code === febraban);
        if (!r) return;

        document.getElementById('bankLogoModalTitle').textContent = 'Editar Logo Bancária';
        document.getElementById('editBankLogoFebraban').value = r.febraban_code || '';
        document.getElementById('editBankLogoFebraban').readOnly = true;
        document.getElementById('editBankLogoName').value = r.bank_name || '';
        document.getElementById('editBankLogoPath').value = r.logo_path || '';
        document.getElementById('editBankLogoStatus').checked = Number(r.status) === 1;
        bankLogoModal.show();
    }

    function openBankLogoCreate() {
        document.getElementById('bankLogoModalTitle').textContent = 'Nova Logo Bancária';
        document.getElementById('editBankLogoFebraban').value = '';
        document.getElementById('editBankLogoFebraban').readOnly = false;
        document.getElementById('editBankLogoName').value = '';
        document.getElementById('editBankLogoPath').value = '';
        document.getElementById('editBankLogoStatus').checked = true;
        bankLogoModal.show();
    }

    saveBtn.addEventListener('click', () => {
        const payload = {
            provider:     document.getElementById('editProvider').value,
            enabled:      document.getElementById('editEnabled').checked,
            portal_url:   document.getElementById('editPortalUrl').value.trim(),
            portal_label: document.getElementById('editPortalLabel').value.trim(),
            docs_url:     document.getElementById('editDocsUrl').value.trim(),
            certificate_mode: document.getElementById('editCertificateMode').value,
            partner_certificate_notes: document.getElementById('editPartnerCertificateNotes').value.trim(),
        };

        saveBtn.disabled    = true;
        saveBtn.textContent = 'Salvando…';

        fetch('/admin/shz/api/provider-settings/', {
            method:  'POST',
            headers: {'Content-Type': 'application/json'},
            body:    JSON.stringify(payload),
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || 'Salvo.');
                if (p.success) { modal.hide(); load(); }
            })
            .catch(() => showToast('Erro ao salvar.'))
            .finally(() => { saveBtn.disabled = false; saveBtn.textContent = 'Salvar'; });
    });

    document.getElementById('editCertificateMode').addEventListener('change', () => {
        const rows = tableRowsFromDataset(tbody);
        const provider = document.getElementById('editProvider').value;
        const current = rows.find(x => x.provider === provider) || { provider };
        current.certificate_mode = document.getElementById('editCertificateMode').value;
        document.getElementById('partnerCertificateStatus').innerHTML = providerCertificateHelp(current);
    });

    uploadPartnerCertificateBtn.addEventListener('click', () => {
        const provider = document.getElementById('editProvider').value;
        const file = document.getElementById('partnerCertificateFile').files[0];

        if (!provider) {
            showToast('Selecione um provider antes de enviar o certificado.');
            return;
        }

        if (!file) {
            showToast('Selecione um arquivo .pem ou .p12.');
            return;
        }

        const form = new FormData();
        form.append('provider', provider);
        form.append('certificate', file);
        form.append('certificate_password', document.getElementById('partnerCertificatePassword').value);

        uploadPartnerCertificateBtn.disabled = true;
        uploadPartnerCertificateBtn.textContent = 'Enviando…';

        fetch('/admin/shz/api/provider-settings/certificate/', {
            method: 'POST',
            body: form,
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || 'Certificado enviado.');
                if (p.success) {
                    document.getElementById('partnerCertificateFile').value = '';
                    document.getElementById('partnerCertificatePassword').value = '';
                    load();
                }
            })
            .catch(() => showToast('Erro ao enviar certificado de parceria.'))
            .finally(() => {
                uploadPartnerCertificateBtn.disabled = false;
                uploadPartnerCertificateBtn.textContent = 'Enviar certificado de parceria';
            });
    });

    saveBoletoTemplateBtn.addEventListener('click', () => {
        const payload = {
            template_key: document.getElementById('editBoletoTemplateKey').value,
            name: document.getElementById('editBoletoTemplateName').value.trim(),
            description: document.getElementById('editBoletoTemplateDescription').value.trim(),
            status: document.getElementById('editBoletoTemplateStatus').checked,
            is_default: document.getElementById('editBoletoTemplateDefault').checked,
        };

        saveBoletoTemplateBtn.disabled = true;
        saveBoletoTemplateBtn.textContent = 'Salvando…';

        fetch('/admin/shz/api/boleto-templates', {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || 'Template salvo.');
                if (p.success) { boletoModal.hide(); loadBoletoTemplates(); }
            })
            .catch(() => showToast('Erro ao salvar template.'))
            .finally(() => { saveBoletoTemplateBtn.disabled = false; saveBoletoTemplateBtn.textContent = 'Salvar'; });
    });

    saveBankLogoBtn.addEventListener('click', () => {
        const payload = {
            febraban_code: document.getElementById('editBankLogoFebraban').value.trim(),
            bank_name: document.getElementById('editBankLogoName').value.trim(),
            logo_path: document.getElementById('editBankLogoPath').value.trim(),
            status: document.getElementById('editBankLogoStatus').checked,
        };

        saveBankLogoBtn.disabled = true;
        saveBankLogoBtn.textContent = 'Salvando…';

        fetch('/admin/shz/api/bank-logos', {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || 'Logo salva.');
                if (p.success) { bankLogoModal.hide(); loadBankLogos(); }
            })
            .catch(() => showToast('Erro ao salvar logo.'))
            .finally(() => { saveBankLogoBtn.disabled = false; saveBankLogoBtn.textContent = 'Salvar'; });
    });

    tbody.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button || !tbody.contains(button)) {
            return;
        }

        if (button.classList.contains('js-edit')) {
            event.preventDefault();
            openEdit(button.dataset.provider, tableRowsFromDataset(tbody));
            return;
        }

        if (button.classList.contains('js-toggle-provider')) {
            event.preventDefault();
            toggleProvider(
                button.dataset.provider,
                button.dataset.enabled !== '1',
                tableRowsFromDataset(tbody),
                button
            );
        }
    });

    newBankLogoBtn.addEventListener('click', openBankLogoCreate);
    newBoletoTemplateBtn.addEventListener('click', openBoletoTemplateCreate);

    if (window.SindGBankLookup) {
        window.SindGBankLookup.bind({
            bankSelector: '#editBankLogoFebraban',
            onFetched(result) {
                const nameField = document.getElementById('editBankLogoName');
                if (nameField) nameField.value = result.fullName || result.name || '';
                if (bankLogoLookupHint) bankLogoLookupHint.textContent = 'Banco encontrado na BrasilAPI.';
            },
            onNotFound(isNotFound) {
                if (bankLogoLookupHint) {
                    bankLogoLookupHint.textContent = isNotFound
                        ? 'Banco não encontrado. Preencha o nome manualmente.'
                        : 'Não foi possível consultar a BrasilAPI. Preencha o nome manualmente.';
                }
                showToast('Banco não encontrado na BrasilAPI. Preencha o nome manualmente.');
            },
        });
    }

    load();
    loadBankLogos();
    loadBoletoTemplates();
}());
</script>
