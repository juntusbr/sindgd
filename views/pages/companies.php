<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissionList = is_array($permissions) ? $permissions : [];
$canManage = in_array('tenant.contribuintes.manage', $permissionList, true);
$canManageMasterData = in_array('tenant.master_data.manage', $permissionList, true);
$canViewBoletoHistory = in_array('tenant.feature.boletos', $permissionList, true)
    && in_array('tenant.boletos.view', $permissionList, true);
$canGenerateBoletos = $canViewBoletoHistory
    && in_array('tenant.boletos.manage', $permissionList, true);
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .wizard-step {
        display: none;
    }

    .wizard-step.active {
        display: block;
    }

    .wizard-tabs .nav-link.active {
        border-bottom-color: #F97316;
        color: #F97316;
        font-weight: 600;
    }

    .contribution-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(130px, 1fr));
        gap: .75rem;
    }

    .table-card-spacious {
        padding: .75rem;
    }

    .company-actions {
        display: inline-flex;
        gap: .25rem;
        white-space: nowrap;
    }

    .company-actions .btn {
        width: 2rem;
        height: 2rem;
        padding: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .details-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem 1rem;
    }

    .detail-item {
        min-width: 0;
    }

    .detail-label {
        color: var(--tblr-muted);
        font-size: .75rem;
        text-transform: uppercase;
        letter-spacing: .02em;
    }

    .detail-value {
        font-weight: 500;
        overflow-wrap: anywhere;
    }

    .searchable-field {
        position: relative;
    }

    .searchable-options {
        position: absolute;
        z-index: 1060;
        top: calc(100% + .25rem);
        left: 0;
        right: 0;
        max-height: 14rem;
        overflow-y: auto;
        background: var(--tblr-bg-surface, #fff);
        border: 1px solid var(--tblr-border-color, #dadfe5);
        border-radius: .375rem;
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .08);
    }

    .searchable-option {
        width: 100%;
        padding: .5rem .75rem;
        border: 0;
        background: transparent;
        text-align: left;
    }

    .searchable-option:hover,
    .searchable-option:focus {
        background: rgba(249, 115, 22, .08);
        outline: 0;
    }

    .searchable-option.active {
        color: #F97316;
        font-weight: 600;
    }

    .searchable-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .375rem;
        margin-top: .5rem;
    }

    .searchable-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        max-width: 100%;
        padding: .25rem .5rem;
        border-radius: 999px;
        background: rgba(249, 115, 22, .1);
        color: #9A3412;
        font-size: .8125rem;
    }

    .searchable-chip button {
        border: 0;
        background: transparent;
        color: inherit;
        line-height: 1;
        padding: 0;
    }

    .contribution-checkbox-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .5rem .75rem;
    }

    @media (max-width: 768px) {
        .contribution-checkbox-grid {
            grid-template-columns: 1fr;
        }

        .details-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 992px) {
        .contribution-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Gestão de Contribuintes</h2>
            </div>
            <div class="col-auto ms-auto">
                <div class="btn-list">
                    <?php if ($canManage): ?>
                    <button class="btn btn-orange" id="newCompanyButton" type="button">Novo Contribuinte</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <div class="row g-2 align-items-end">
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label" for="companiesListSearch">Buscar</label>
                        <input class="form-control" id="companiesListSearch" type="search" placeholder="Contribuinte, CNPJ, cidade ou CNAE">
                    </div>
                </div>
            </div>
            <div class="table-responsive table-card-spacious">
                <table class="table table-vcenter card-table" id="companiesTable" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Contribuinte</th>
                        <th>CNPJ</th>
                        <th>Cidade/UF</th>
                        <th>CNAE principal</th>
                        <th>Enquadramento</th>
                        <th>Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="companiesTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="companyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <form class="modal-content" id="companyForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="companyModalTitle">Contribuinte</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="company_id" name="id">
                    <ul class="nav nav-tabs wizard-tabs mb-3">
                        <li class="nav-item"><button class="nav-link active" type="button" data-step-target="0">Identificação</button></li>
                        <li class="nav-item"><button class="nav-link" type="button" data-step-target="1">Localização</button></li>
                        <li class="nav-item"><button class="nav-link" type="button" data-step-target="2">Operacional</button></li>
                    </ul>

                    <div class="wizard-step active" data-step="0">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="razao_social">Razão Social <span class="text-danger">*</span></label>
                                <input class="form-control" id="razao_social" name="razao_social" required maxlength="180">
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="nome_fantasia">Nome Fantasia</label>
                                <input class="form-control" id="nome_fantasia" name="nome_fantasia" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="cnpj">CNPJ <span class="text-danger">*</span></label>
                                <input class="form-control" id="cnpj" name="cnpj" required maxlength="18">
                                <div class="invalid-feedback" id="cnpjFeedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="ie">IE</label>
                                <input class="form-control" id="ie" name="ie" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="nire">NIRE</label>
                                <input class="form-control" id="nire" name="nire" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="regime_id">Regime <span class="text-danger">*</span></label>
                                <select class="form-select" id="regime_id" name="regime_id" required></select>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="company_size_id">Porte <span class="text-danger">*</span></label>
                                <select class="form-select" id="company_size_id" name="company_size_id" required></select>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="main_activity_id">CNAE Principal <span class="text-danger">*</span></label>
                                <select class="form-select d-none" id="main_activity_id" name="main_activity_id"></select>
                                <div id="mainActivitySearch"></div>
                                <div id="mainActivityError" class="text-danger small mt-1 d-none">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="secondary_activity_ids">CNAEs Secundários</label>
                                <select class="form-select d-none" id="secondary_activity_ids" name="secondary_activity_ids" multiple></select>
                                <div id="secondaryActivitiesSearch"></div>
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="1">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label" for="zip_code">CEP</label>
                                <input class="form-control" id="zip_code" name="zip_code" maxlength="9">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="address">Endereço</label>
                                <input class="form-control" id="address" name="address" maxlength="180">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="number">Número</label>
                                <input class="form-control" id="number" name="number" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="district">Bairro</label>
                                <input class="form-control" id="district" name="district" maxlength="120">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="complement">Complemento</label>
                                <input class="form-control" id="complement" name="complement" maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="city_id">Cidade da base <span class="text-danger">*</span></label>
                                <select class="form-select d-none" id="city_id" name="city_id"></select>
                                <div id="citySearch"></div>
                                <div class="form-hint d-none" id="cityLockHint">
                                    Cidade definida pelo CEP.
                                    <button class="btn btn-link btn-sm p-0 align-baseline" type="button" id="unlockCityButton">Alterar manualmente</button>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="city_lookup_text">Município retornado pelo CEP</label>
                                <input class="form-control" id="city_lookup_text" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="city_uf">UF</label>
                                <input class="form-control" id="city_uf" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="phone">Telefone</label>
                                <input class="form-control" id="phone" name="phone" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_1">E-mail 1</label>
                                <input class="form-control" id="email_1" name="email_1" type="email" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_2">E-mail 2</label>
                                <input class="form-control" id="email_2" name="email_2" type="email" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_3">E-mail 3</label>
                                <input class="form-control" id="email_3" name="email_3" type="email" maxlength="180">
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="2">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="registered_at">Data de cadastro <span class="text-danger">*</span></label>
                                <input class="form-control" id="registered_at" name="registered_at" type="date" required>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="capital_social">Capital Social <span class="text-danger">*</span></label>
                                <input class="form-control" id="capital_social" name="capital_social" inputmode="decimal" required>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="escritorio_id">Escritório</label>
                                <select class="form-select d-none" id="escritorio_id" name="escritorio_id"></select>
                                <div id="escritorioSearch"></div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="contribution_type_ids">Gerar contribuições</label>
                                <select class="form-select d-none" id="contribution_type_ids" name="contribution_type_ids" multiple></select>
                                <div class="contribution-checkbox-grid" id="contributionCheckboxes"></div>
                                <div class="form-hint">Lista dinâmica baseada nos Tipos de Contribuição ativos em Cadastros Base.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="status_repis" name="status_repis" value="1">
                                    <span class="form-check-label">REPIS ativo</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="direct_mail_enabled" name="direct_mail_enabled" value="1">
                                    <span class="form-check-label">Emitir mala direta</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="contribuinte_ativo" checked disabled>
                                    <span class="form-check-label">Contribuinte ativo</span>
                                </label>
                                <div class="form-hint">Use a ação de status na lista para ativar ou inativar.</div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="notes">Observações</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3"></textarea>
                                <div class="form-hint">Use apenas informações operacionais necessárias. Não informe dados de saúde, dados familiares, política, religião ou documentos de terceiros sem necessidade.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn" id="wizardPrevButton">Voltar</button>
                    <button type="button" class="btn btn-orange" id="wizardNextButton">Avançar</button>
                    <button type="submit" class="btn btn-orange d-none" id="saveCompanyButton">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal modal-blur fade" id="statusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="statusForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="statusModalTitle">Alterar status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="status_company_id">
                    <input type="hidden" id="status_value">
                    <div id="cancelFields">
                        <div class="mb-3">
                            <label class="form-label" for="cancelled_at">Data de cancelamento</label>
                            <input class="form-control" id="cancelled_at" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="cancellation_reason">Motivo</label>
                            <textarea class="form-control" id="cancellation_reason" rows="3"></textarea>
                            <div class="form-hint">Informe um motivo objetivo de cadastro. Evite dados pessoais sensíveis ou detalhes que não sejam necessários para a decisão.</div>
                        </div>
                    </div>
                    <p class="mb-0 text-muted d-none" id="reactivateMessage">A reativação limpará a data e o motivo de cancelamento.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canViewBoletoHistory): ?>
    <div class="modal modal-blur fade" id="contributionsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="contributionsModalTitle">Contribuições do Contribuinte</h5>
                        <div class="text-muted small" id="contributionsModalSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-md-3">
                            <label class="form-label" for="contributionFilterYear">Exercício</label>
                            <select class="form-select" id="contributionFilterYear"></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="contributionFilterStatus">Status</label>
                            <select class="form-select" id="contributionFilterStatus">
                                <option value="">Todos</option>
                                <option value="open">Em aberto</option>
                                <option value="paid">Pago</option>
                                <option value="partial">Parcial</option>
                                <option value="cancelled">Cancelado</option>
                            </select>
                        </div>
                        <div class="col-md-auto ms-auto">
                            <div class="btn-list">
                                <?php if ($canGenerateBoletos): ?>
                                <button class="btn" id="generateBoletoForCompanyButton" type="button">Gerar boleto</button>
                                <?php endif; ?>
                                <a class="btn btn-orange" id="openBoletosForCompanyButton" href="/app/boletos/">Abrir em Boletos</a>
                            </div>
                        </div>
                    </div>

                    <div class="contribution-summary mb-3">
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Emitido</div><div class="h3 mb-0" id="summaryIssued">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Recebido</div><div class="h3 mb-0" id="summaryReceived">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Em aberto</div><div class="h3 mb-0" id="summaryOpen">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Vencido</div><div class="h3 mb-0" id="summaryOverdue">R$ 0,00</div></div></div>
                    </div>

                    <div class="text-muted small mb-2" id="summaryCounts"></div>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Nosso Número</th>
                                <th>Tipo</th>
                                <th>Exercício</th>
                                <th>Emissão</th>
                                <th>Vencimento</th>
                                <th>Pagamento</th>
                                <th>Valor</th>
                                <th>Status</th>
                                <th>Origem</th>
                                <th>Ações</th>
                            </tr>
                            </thead>
                            <tbody id="contributionsTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal modal-blur fade" id="companyDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="companyDetailsTitle">Detalhes do Contribuinte</h5>
                    <div class="text-muted small" id="companyDetailsSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="details-grid" id="companyDetailsBody"></div>
            </div>
        </div>
    </div>
</div>

<script>
    const canManageCompanies = <?= $canManage ? 'true' : 'false' ?>;
    const canManageMasterData = <?= $canManageMasterData ? 'true' : 'false' ?>;
    const canViewBoletoHistory = <?= $canViewBoletoHistory ? 'true' : 'false' ?>;
    const canGenerateBoletosFromCompany = <?= $canGenerateBoletos ? 'true' : 'false' ?>;
    const companiesTableBody = document.getElementById('companiesTableBody');
    const companiesListSearch = document.getElementById('companiesListSearch');
    const formData = {escritorios: [], cities: [], activities: [], regimes: [], company_sizes: [], contribution_types: []};
    let companies = [];
    let companiesTablePager = null;
    let companyModal = null;
    let statusModal = null;
    let contributionsModal = null;
    let companyDetailsModal = null;
    let contributionHistory = [];
    let currentContributionCompany = null;
    let currentStep = 0;
    const searchableControls = {};
    let searchableCloseListenerAttached = false;
    let cityLockedByZip = false;
    const referencePromptQueue = [];
    let referencePromptShowing = false;
    const cnpjAutoSelected = {
        activity: false,
        companySize: false,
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

    function money(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }

        return new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(Number(value));
    }

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
    }

    function statusBadge(status) {
        return Number(status) === 1
            ? '<span class="badge bg-green-lt">Ativa</span>'
            : '<span class="badge bg-red-lt">Inativa</span>';
    }

    function boletoStatusBadge(status) {
        const map = {
            open: '<span class="badge bg-yellow-lt">Em aberto</span>',
            paid: '<span class="badge bg-green-lt">Pago</span>',
            partial: '<span class="badge bg-orange-lt">Parcial</span>',
            cancelled: '<span class="badge bg-red-lt">Cancelado</span>',
        };

        return map[status] || escapeHtml(status);
    }

    function yesNo(value) {
        return Number(value) === 1 ? 'Sim' : 'Não';
    }

    function iconButton(action, id, icon, title, extra = '', attributes = '') {
        if (window.SindGAction) {
            return window.SindGAction.button(action, id, icon, title, extra, attributes);
        }

        return `<button class="btn btn-sm btn-icon sindg-action-btn${extra ? ` ${extra}` : ''}" type="button" data-action="${action}" data-id="${id}" ${attributes} title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">${icon}</button>`;
    }

    function detailItem(label, value) {
        return `
            <div class="detail-item">
                <div class="detail-label">${escapeHtml(label)}</div>
                <div class="detail-value">${escapeHtml(value || '-')}</div>
            </div>
        `;
    }

    function detailHtml(label, html) {
        return `
            <div class="detail-item">
                <div class="detail-label">${escapeHtml(label)}</div>
                <div class="detail-value">${html || '-'}</div>
            </div>
        `;
    }

    function companyAddress(company) {
        const parts = [
            company.address,
            company.number ? `nº ${company.number}` : '',
            company.complement,
            company.district,
            company.cidade ? `${company.cidade}${company.uf ? `/${company.uf}` : ''}` : '',
            company.zip_code ? `CEP ${company.zip_code}` : '',
        ].filter(Boolean);

        return parts.join(', ');
    }

    function companySecondaryActivities(company) {
        const ids = (company.secondary_activity_ids || []).map(Number);
        return (formData.activities || [])
            .filter((activity) => ids.includes(Number(activity.id)))
            .map((activity) => `${escapeHtml(activity.cnae_code)} - ${escapeHtml(activity.description)}`)
            .join('<br>');
    }

    function companyContributionTypes(company) {
        const ids = (company.contribution_type_ids || []).map(Number);
        return (formData.contribution_types || [])
            .filter((type) => ids.includes(Number(type.id)))
            .map((type) => escapeHtml(type.description || type.code || `Tipo ${type.id}`))
            .join('<br>');
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function normalizedDocument(value) {
        return String(value || '').replace(/[^A-Z0-9]/gi, '').toUpperCase();
    }

    function findDuplicateCompanyByCnpj(value) {
        const clean = normalizedDocument(value);
        const currentId = Number(document.getElementById('company_id')?.value || 0);

        if (clean.length !== 14) {
            return null;
        }

        return companies.find((company) => {
            if (Number(company.id) === currentId) {
                return false;
            }

            return normalizedDocument(company.cnpj) === clean;
        }) || null;
    }

    function validateUniqueCnpj(showMessage = true) {
        const input = document.getElementById('cnpj');
        const feedback = document.getElementById('cnpjFeedback');
        const duplicate = findDuplicateCompanyByCnpj(input.value);

        if (duplicate) {
            input.classList.add('is-invalid');
            if (feedback) {
                feedback.textContent = `CNPJ já cadastrado para ${duplicate.razao_social || 'outro contribuinte'}.`;
            }
            if (showMessage) {
                showToast('CNPJ já cadastrado. Abra o contribuinte existente ou corrija o documento.');
            }
            return false;
        }

        if (feedback) {
            feedback.textContent = 'Campo obrigatório.';
        }
        return true;
    }

    function openCompanyDetails(company) {
        if (!companyDetailsModal || !company) {
            return;
        }

        const accountant = company.escritorio || company.escritorio_name || company.accountant_name || '-';
        const emails = [company.email_1, company.email_2, company.email_3].filter(Boolean).map(escapeHtml).join('<br>');
        const cancelled = Number(company.status) === 0
            ? `${dateLabel(company.cancelled_at)}${company.cancellation_reason ? ` - ${company.cancellation_reason}` : ''}`
            : '-';

        document.getElementById('companyDetailsTitle').textContent = 'Detalhes do Contribuinte';
        document.getElementById('companyDetailsSubtitle').innerHTML = `${escapeHtml(company.razao_social)} | ${documentInline(company.cnpj, 'CNPJ')}`;
        document.getElementById('companyDetailsBody').innerHTML = [
            detailHtml('CNPJ', documentInline(company.cnpj, 'CNPJ')),
            detailItem('Capital social', money(company.capital_social)),
            detailItem('Escritório', accountant),
            detailItem('Telefone', company.phone || '-'),
            detailHtml('E-mails', emails || '-'),
            detailItem('Data de cadastro', dateLabel(company.registered_at)),
            detailItem('Mala direta', yesNo(company.direct_mail_enabled)),
            detailItem('REPIS', Number(company.status_repis) === 1 ? 'Ativo' : 'Inativo'),
            detailHtml('CNAEs secundários', companySecondaryActivities(company) || '-'),
            detailItem('Endereço', companyAddress(company) || '-'),
            detailItem('IE', company.ie || '-'),
            detailItem('NIRE', company.nire || '-'),
            detailItem('Cancelamento', cancelled),
            detailItem('Observações', company.notes || '-'),
            detailHtml('Contribuições aplicáveis', companyContributionTypes(company) || '-'),
        ].join('');
        window.SindGCopy?.refresh(document.getElementById('companyDetailsSubtitle'));
        window.SindGCopy?.refresh(document.getElementById('companyDetailsBody'));
        companyDetailsModal.show();
    }

    function formatPhone(value) {
        const digits = value.replace(/\D/g, '').slice(0, 11);
        if (digits.length === 0) return '';
        if (digits.length <= 2) return `(${digits}`;
        if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
        if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
        return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
    }

    function initTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
        window.SindGCopy?.refresh();
        window.SindGAction?.refresh();
    }

    function renderCompanies() {
        const query = normalizeSearch(companiesListSearch?.value || '');
        const rows = companies.filter((company) => {
            if (!query) return true;

            return normalizeSearch([
                company.razao_social,
                company.nome_fantasia,
                company.cnpj,
                company.cidade,
                company.uf,
                company.main_activity,
                company.porte,
                company.regime_apuracao,
            ].join(' ')).includes(query);
        });

        if (rows.length === 0) {
            companiesTableBody.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum contribuinte encontrado.</td></tr>';
            initTooltips();
            companiesTablePager?.refresh();
            return;
        }

        companiesTableBody.innerHTML = rows.map((company) => `
            <tr>
                <td><div class="fw-semibold">${escapeHtml(company.razao_social)}</div><div class="text-muted small">${escapeHtml(company.nome_fantasia || '')}</div></td>
                <td>${documentInline(company.cnpj, 'CNPJ')}</td>
                <td>${escapeHtml(company.cidade || '-')}${company.uf ? `<div class="text-muted small">${escapeHtml(company.uf)}</div>` : ''}</td>
                <td>${escapeHtml(company.main_activity || '-')}</td>
                <td><div>${escapeHtml(company.porte || '-')}</div><div class="text-muted small">${escapeHtml(company.regime_apuracao || '-')}</div></td>
                <td>${statusBadge(company.status)}</td>
                <td>
                    <div class="company-actions">
                        ${iconButton('details', company.id, 'i', 'Detalhes', 'btn-outline-secondary')}
                        ${canManageCompanies ? `
                            ${iconButton('edit', company.id, '✎', 'Editar', 'btn-outline-secondary')}
                            ${iconButton('status', company.id, Number(company.status) === 1 ? '⏸' : '▶', Number(company.status) === 1 ? 'Inativar' : 'Ativar', 'btn-outline-warning', `data-status="${Number(company.status) === 1 ? 0 : 1}"`)}
                            ${iconButton('delete', company.id, '×', 'Excluir', 'btn-outline-danger')}
                        ` : ''}
                        ${canViewBoletoHistory ? iconButton('contributions', company.id, '$', 'Contribuições', 'btn-outline-teal') : ''}
                        ${iconButton('certificates', company.id, '✓', 'Certificados', 'btn-outline-secondary')}
                    </div>
                </td>
            </tr>
        `).join('');

        initTooltips();
        companiesTablePager = window.SindGTablePager?.init(document.getElementById('companiesTable')) || companiesTablePager;
        companiesTablePager?.refresh();
    }

    function fillSelect(select, items, labelFactory, selectedValues = [], placeholder = '') {
        const selected = selectedValues.map(String);
        const placeholderOption = placeholder ? `<option value="">${escapeHtml(placeholder)}</option>` : '';
        select.innerHTML = placeholderOption + items.map((item) => {
            const value = String(item.id);
            const isSelected = selected.includes(value) ? ' selected' : '';
            return `<option value="${value}"${isSelected}>${escapeHtml(labelFactory(item))}</option>`;
        }).join('');
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter((value) => value > 0);
    }

    function normalizeSearch(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function updateSearchableFromSelect(key) {
        if (searchableControls[key]) {
            searchableControls[key].refresh();
        }
    }

    function setCityLockedByZip(locked) {
        cityLockedByZip = Boolean(locked);
        const hint = document.getElementById('cityLockHint');
        const input = document.querySelector('#citySearch .searchable-input');

        if (hint) {
            hint.classList.toggle('d-none', !cityLockedByZip);
        }

        if (input) {
            input.disabled = cityLockedByZip;
            input.classList.toggle('bg-muted-lt', cityLockedByZip);
        }
    }

    function renderSearchableField(config) {
        const container = document.getElementById(config.containerId);
        const select = document.getElementById(config.selectId);

        if (!container || !select) {
            return;
        }

        const selectedIds = () => selectedValues(select).map(String);
        const isSelected = (id) => selectedIds().includes(String(id));
        const label = (item) => config.labelFactory(item);
        const searchText = (item) => normalizeSearch(config.searchFactory ? config.searchFactory(item) : label(item));

        container.innerHTML = `
            <div class="searchable-field">
                <input class="form-control searchable-input" type="search" autocomplete="off" placeholder="${escapeHtml(config.placeholder || 'Buscar...')}">
                <div class="searchable-options" hidden></div>
                ${config.multiple ? '<div class="searchable-chips"></div>' : ''}
            </div>
        `;

        const input = container.querySelector('.searchable-input');
        const options = container.querySelector('.searchable-options');
        const chips = container.querySelector('.searchable-chips');

        function selectedItems() {
            return (config.items || []).filter((item) => isSelected(item.id));
        }

        function syncInput() {
            if (config.multiple) {
                input.value = '';
                return;
            }

            const item = selectedItems()[0];
            input.value = item ? label(item) : '';
        }

        function syncSelect(values) {
            const selected = values.map(String);
            Array.from(select.options).forEach((option) => {
                option.selected = selected.includes(String(option.value));
            });
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function renderChips() {
            if (!chips) {
                return;
            }

            const items = selectedItems();
            chips.innerHTML = items.map((item) => `
                <span class="searchable-chip">
                    <span>${escapeHtml(label(item))}</span>
                    <button type="button" aria-label="Remover ${escapeHtml(label(item))}" data-remove-id="${item.id}">&times;</button>
                </span>
            `).join('');
        }

        function renderOptions() {
            const term = normalizeSearch(input.value);
            const rows = (config.items || [])
                .filter((item) => !term || searchText(item).includes(term))
                .slice(0, 50);

            const clearButton = config.allowClear && selectedIds().length > 0
                ? '<button class="searchable-option text-muted" type="button" data-clear-selection="1">Limpar seleção</button>'
                : '';

            if (rows.length === 0) {
                options.innerHTML = clearButton + `<div class="p-2 text-muted small">${escapeHtml(config.emptyText || 'Nenhum resultado encontrado.')}</div>`;
            } else {
                options.innerHTML = clearButton + rows.map((item) => `
                    <button class="searchable-option${isSelected(item.id) ? ' active' : ''}" type="button" data-select-id="${item.id}">
                        ${escapeHtml(label(item))}
                    </button>
                `).join('');
            }

            options.hidden = false;
        }

        input.addEventListener('focus', renderOptions);
        input.addEventListener('input', renderOptions);

        options.addEventListener('click', (event) => {
            if (event.target.closest('[data-clear-selection]')) {
                syncSelect([]);
                syncInput();
                options.hidden = true;
                return;
            }

            const button = event.target.closest('[data-select-id]');

            if (!button) {
                return;
            }

            const value = String(button.dataset.selectId);

            if (config.multiple) {
                const next = Array.from(new Set([...selectedIds(), value]));
                syncSelect(next);
                input.value = '';
                renderChips();
                renderOptions();
                return;
            }

            syncSelect(value ? [value] : []);
            syncInput();
            options.hidden = true;
        });

        if (chips) {
            chips.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-id]');

                if (!button) {
                    return;
                }

                syncSelect(selectedIds().filter((id) => id !== String(button.dataset.removeId)));
                renderChips();
                renderOptions();
            });
        }

        ensureSearchableCloseListener();

        syncInput();
        renderChips();
        searchableControls[config.key] = {
            refresh: () => {
                syncInput();
                renderChips();
            },
        };
    }

    function ensureSearchableCloseListener() {
        if (searchableCloseListenerAttached) {
            return;
        }

        searchableCloseListenerAttached = true;
        document.addEventListener('click', (event) => {
            const clickedInsideSearchable = event.target.closest('.searchable-field');
            document.querySelectorAll('.searchable-field').forEach((field) => {
                if (!field.contains(event.target)) {
                    const options = field.querySelector('.searchable-options');
                    if (options) {
                        options.hidden = true;
                    }
                }
            });
            if (!clickedInsideSearchable) {
                Object.values(searchableControls).forEach((control) => control.refresh());
            }
        });
    }

    function renderContributionCheckboxes() {
        const container = document.getElementById('contributionCheckboxes');
        const select = document.getElementById('contribution_type_ids');

        if (!container || !select) {
            return;
        }

        const selected = selectedValues(select).map(String);
        const items = formData.contribution_types || [];

        if (items.length === 0) {
            container.innerHTML = '<div class="text-muted small">Nenhum tipo de contribuição ativo.</div>';
            return;
        }

        container.innerHTML = items.map((type) => {
            const value = String(type.id);
            const checked = selected.includes(value) ? ' checked' : '';
            const label = type.description || type.code || `Tipo ${value}`;

            return `
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" value="${escapeHtml(value)}"${checked}>
                    <span class="form-check-label">${escapeHtml(label)}</span>
                </label>
            `;
        }).join('');
    }

    function syncContributionCheckboxesToSelect() {
        const container = document.getElementById('contributionCheckboxes');
        const select = document.getElementById('contribution_type_ids');

        if (!container || !select) {
            return;
        }

        const selected = Array.from(container.querySelectorAll('input[type="checkbox"]:checked')).map((input) => input.value);
        Array.from(select.options).forEach((option) => {
            option.selected = selected.includes(String(option.value));
        });
    }

    function renderEnhancedCompanyFields() {
        renderSearchableField({
            key: 'city',
            containerId: 'citySearch',
            selectId: 'city_id',
            items: formData.cities || [],
            placeholder: 'Buscar cidade por nome ou UF',
            emptyText: 'Cidade não encontrada na base territorial.',
            labelFactory: (city) => `${city.name}/${city.uf}`,
            searchFactory: (city) => `${city.name} ${city.uf} ${city.code_ibge || ''}`,
        });
        setCityLockedByZip(cityLockedByZip);
        renderSearchableField({
            key: 'mainActivity',
            containerId: 'mainActivitySearch',
            selectId: 'main_activity_id',
            items: formData.activities || [],
            placeholder: 'Buscar CNAE por código ou descrição',
            emptyText: 'CNAE não encontrado na base econômica.',
            labelFactory: (activity) => `${activity.cnae_code} - ${activity.description}`,
            searchFactory: (activity) => `${activity.cnae_code} ${activity.description}`,
        });
        renderSearchableField({
            key: 'secondaryActivities',
            containerId: 'secondaryActivitiesSearch',
            selectId: 'secondary_activity_ids',
            items: formData.activities || [],
            multiple: true,
            placeholder: 'Buscar e adicionar CNAEs secundários',
            emptyText: 'CNAE não encontrado na base econômica.',
            labelFactory: (activity) => `${activity.cnae_code} - ${activity.description}`,
            searchFactory: (activity) => `${activity.cnae_code} ${activity.description}`,
        });
        renderSearchableField({
            key: 'escritorio',
            containerId: 'escritorioSearch',
            selectId: 'escritorio_id',
            items: formData.escritorios || [],
            placeholder: 'Buscar escritório',
            emptyText: 'Escritório não encontrado.',
            allowClear: true,
            labelFactory: (escritorio) => escritorio.name,
            searchFactory: (escritorio) => `${escritorio.name || ''} ${escritorio.document || ''} ${escritorio.trade_name || ''}`,
        });
        renderContributionCheckboxes();
    }

    function selectedCity() {
        const id = Number(document.getElementById('city_id').value);
        return formData.cities.find((city) => Number(city.id) === id) || {};
    }

    function selectCityById(id) {
        const select = document.getElementById('city_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        updateSearchableFromSelect('city');
    }

    function selectActivityById(id) {
        const select = document.getElementById('main_activity_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        updateSearchableFromSelect('mainActivity');
    }

    function selectCompanySizeById(id) {
        const select = document.getElementById('company_size_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function formatMoneyInput(value) {
        const raw = String(value || '').trim();

        if (raw === '') {
            return '';
        }

        let normalized = raw.replace(/[^\d,.-]/g, '');

        if (normalized.includes(',') && normalized.includes('.')) {
            normalized = normalized.replace(/\./g, '').replace(',', '.');
        } else if (normalized.includes(',')) {
            normalized = normalized.replace(',', '.');
        }
        const amount = Number(normalized);

        if (!Number.isFinite(amount)) {
            return '';
        }

        return amount.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function decimalFromMoney(value) {
        const raw = String(value || '').trim();

        if (raw === '') {
            return '';
        }

        let normalized = raw.replace(/[^\d,.-]/g, '');

        if (normalized.includes(',') && normalized.includes('.')) {
            normalized = normalized.replace(/\./g, '').replace(',', '.');
        } else if (normalized.includes(',')) {
            normalized = normalized.replace(',', '.');
        }

        return normalized;
    }

    function syncCityLabels() {
        const city = selectedCity();
        document.getElementById('city_lookup_text').value = city.name ? `${city.name}/${city.uf}` : '';
        document.getElementById('city_uf').value = city.uf || '';
    }

    function referenceConfirmModalElement() {
        const modalId = 'referenceConfirmModal';
        let modalElement = document.getElementById(modalId);

        if (!modalElement) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal modal-blur fade" id="${modalId}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="${modalId}Title"></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body" id="${modalId}Body"></div>
                            <div class="modal-footer">
                                <button type="button" class="btn" data-bs-dismiss="modal">Agora não</button>
                                <button type="button" class="btn btn-orange" id="${modalId}Confirm"></button>
                            </div>
                        </div>
                    </div>
                </div>
            `);
            modalElement = document.getElementById(modalId);
        }

        return modalElement;
    }

    function showNextReferencePrompt() {
        if (referencePromptShowing || referencePromptQueue.length === 0) {
            return;
        }

        const prompt = referencePromptQueue.shift();
        const modalId = 'referenceConfirmModal';
        const modalElement = referenceConfirmModalElement();

        referencePromptShowing = true;
        document.getElementById(`${modalId}Title`).textContent = prompt.title;
        document.getElementById(`${modalId}Body`).textContent = prompt.message;
        const confirmButton = document.getElementById(`${modalId}Confirm`);
        confirmButton.textContent = prompt.confirmLabel;
        confirmButton.onclick = () => {
            bootstrap.Modal.getOrCreateInstance(modalElement).hide();
            prompt.onConfirm();
        };

        modalElement.addEventListener('hidden.bs.modal', () => {
            referencePromptShowing = false;
            showNextReferencePrompt();
        }, {once: true});

        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    }

    function askCreateReference(title, message, confirmLabel, onConfirm) {
        referencePromptQueue.push({title, message, confirmLabel, onConfirm});
        showNextReferencePrompt();
    }

    function createSuggestedActivity(meta) {
        const cnaeCode = meta.cnae_code || '';
        const description = meta.description || 'Atividade retornada pela consulta CNPJ';

        return fetch('/api/master-data/activities/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({cnae_code: cnaeCode, description}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectActivityById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar o CNAE sugerido.'));
    }

    function createSuggestedCity(meta) {
        return fetch('/api/master-data/cities/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                name: meta.name || '',
                uf: meta.uf || '',
                code_ibge: meta.code_ibge || '',
                reference_zip_code: meta.reference_zip_code || document.getElementById('zip_code').value,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectCityById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar a cidade sugerida.'));
    }

    function createSuggestedCompanySize(meta) {
        const suggestion = meta.suggestion || {};

        return fetch('/api/master-data/company-sizes/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                acronym: suggestion.acronym || 'NOVO',
                name: suggestion.name || meta.descricao_porte || meta.porte || 'Porte retornado pela consulta CNPJ',
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectCompanySizeById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar o porte sugerido.'));
    }

    function setWizardStep(step) {
        currentStep = Math.max(0, Math.min(2, step));
        document.querySelectorAll('.wizard-step').forEach((element) => {
            element.classList.toggle('active', Number(element.dataset.step) === currentStep);
        });
        document.querySelectorAll('[data-step-target]').forEach((element) => {
            element.classList.toggle('active', Number(element.dataset.stepTarget) === currentStep);
        });
        document.getElementById('wizardPrevButton').disabled = currentStep === 0;
        document.getElementById('wizardNextButton').classList.toggle('d-none', currentStep === 2);
        document.getElementById('saveCompanyButton').classList.toggle('d-none', currentStep !== 2);
    }

    function loadCompanyFormData() {
        return fetch('/api/contribuintes/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                Object.assign(formData, payload.data || {});
            })
            .catch(() => showToast('Não foi possível carregar dados do formulário.'));
    }

    function refreshCompanyFormSelects() {
        syncContributionCheckboxesToSelect();
        const selectedCity = document.getElementById('city_id').value;
        const selectedRegime = document.getElementById('regime_id').value;
        const selectedSize = document.getElementById('company_size_id').value;
        const selectedActivity = document.getElementById('main_activity_id').value;
        const selectedSecondary = selectedValues(document.getElementById('secondary_activity_ids'));
        const selectedEscritorio = document.getElementById('escritorio_id').value;
        const selectedContributions = selectedValues(document.getElementById('contribution_type_ids'));

        fillSelect(document.getElementById('city_id'), formData.cities || [], (city) => `${city.name}/${city.uf}`, selectedCity ? [selectedCity] : [], 'Selecione');
        fillSelect(document.getElementById('regime_id'), formData.regimes || [], (regime) => regime.name, selectedRegime ? [selectedRegime] : [], 'Selecione');
        fillSelect(document.getElementById('company_size_id'), formData.company_sizes || [], (size) => `${size.acronym} - ${size.name}`, selectedSize ? [selectedSize] : [], 'Selecione');
        fillSelect(document.getElementById('main_activity_id'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, selectedActivity ? [selectedActivity] : [], 'Selecione');
        fillSelect(document.getElementById('secondary_activity_ids'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, selectedSecondary);
        fillSelect(document.getElementById('escritorio_id'), formData.escritorios || [], (escritorio) => escritorio.name, selectedEscritorio ? [selectedEscritorio] : [], 'Sem escritório');
        fillSelect(document.getElementById('contribution_type_ids'), formData.contribution_types || [], (type) => type.description, selectedContributions);
        renderEnhancedCompanyFields();
        syncCityLabels();
    }

    function loadCompanies() {
        return fetch('/api/contribuintes/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                companies = payload.data;
                renderCompanies();
            })
            .catch(() => showToast('Não foi possível carregar os contribuintes.'));
    }

    function currentContributionRows() {
        const year = document.getElementById('contributionFilterYear')?.value || '';
        const status = document.getElementById('contributionFilterStatus')?.value || '';

        return contributionHistory.filter((item) => {
            if (year && String(item.exercise_year) !== year) {
                return false;
            }

            if (status && String(item.status) !== status) {
                return false;
            }

            return true;
        });
    }

    function renderContributionYears() {
        const select = document.getElementById('contributionFilterYear');

        if (!select) {
            return;
        }

        const years = Array.from(new Set(contributionHistory.map((item) => String(item.exercise_year || '')).filter(Boolean))).sort().reverse();
        select.innerHTML = '<option value="">Todos</option>' + years.map((year) => `<option value="${escapeHtml(year)}">${escapeHtml(year)}</option>`).join('');
    }

    function renderContributionHistory() {
        const body = document.getElementById('contributionsTableBody');

        if (!body) {
            return;
        }

        const rows = currentContributionRows();
        const today = new Date().toISOString().slice(0, 10);
        const summary = rows.reduce((acc, item) => {
            const amountOriginal = Number(item.amount_original || 0);
            const amountPaid = Number(item.amount_paid || 0);
            const balance = Math.max(0, amountOriginal - amountPaid);
            const status = String(item.status || '');

            acc.counts[status] = (acc.counts[status] || 0) + 1;

            if (status !== 'cancelled') {
                acc.issued += amountOriginal;
            }

            if (['paid', 'partial'].includes(status)) {
                acc.received += amountPaid;
            }

            if (['open', 'partial'].includes(status)) {
                acc.open += balance;

                if (item.due_date && item.due_date < today) {
                    acc.overdue += balance;
                }
            }

            return acc;
        }, {issued: 0, received: 0, open: 0, overdue: 0, counts: {}});

        document.getElementById('summaryIssued').textContent = money(summary.issued);
        document.getElementById('summaryReceived').textContent = money(summary.received);
        document.getElementById('summaryOpen').textContent = money(summary.open);
        document.getElementById('summaryOverdue').textContent = money(summary.overdue);
        document.getElementById('summaryCounts').textContent = `Registros: ${rows.length} | Em aberto: ${summary.counts.open || 0} | Pagos: ${summary.counts.paid || 0} | Parciais: ${summary.counts.partial || 0} | Cancelados: ${summary.counts.cancelled || 0}`;

        if (rows.length === 0) {
            body.innerHTML = '<tr><td colspan="11" class="text-muted">Nenhuma contribuição encontrada para os filtros.</td></tr>';
            return;
        }

        body.innerHTML = rows.map((item) => `
            <tr>
                <td>${escapeHtml(item.protocol || '-')}</td>
                <td>${escapeHtml(item.nosso_numero || '-')}</td>
                <td>${escapeHtml(item.contribution_type_description || '-')}</td>
                <td>${escapeHtml(item.exercise_year || '-')}</td>
                <td>${dateLabel(item.created_at ? String(item.created_at).slice(0, 10) : '')}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${item.paid_at ? `${dateLabel(item.paid_at)}<div class="text-muted small">${money(item.amount_paid)}</div>` : '-'}</td>
                <td>${money(item.amount_original)}</td>
                <td>${boletoStatusBadge(item.status)}</td>
                <td>${escapeHtml(item.payment_source || '-')}</td>
                <td>
                    <div class="sindg-actions">
                        ${['open', 'partial'].includes(String(item.status || ''))
                            ? (window.SindGAction
                                ? window.SindGAction.button('print-boleto', item.id, '2ª', 'Imprimir ou salvar 2ª via')
                                : `<button class="btn btn-sm" type="button" data-action="print-boleto" data-id="${item.id}" title="Imprimir ou salvar 2ª via">2a via</button>`)
                            : '<span class="text-muted small">—</span>'}
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(body);
    }

    function loadContributionHistoryForCompany(company) {
        if (!company) {
            return;
        }

        fetch(`/api/boletos/?company_id=${encodeURIComponent(company.id)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    contributionHistory = [];
                    renderContributionYears();
                    renderContributionHistory();
                    return;
                }

                contributionHistory = payload.data || [];
                renderContributionYears();
                renderContributionHistory();
            })
            .catch(() => showToast('Não foi possível carregar o histórico de contribuições.'));
    }

    function openContributionsModal(company) {
        if (!contributionsModal || !company) {
            return;
        }

        currentContributionCompany = company;
        contributionHistory = [];
        document.getElementById('contributionsModalTitle').textContent = 'Contribuições do Contribuinte';
        document.getElementById('contributionsModalSubtitle').innerHTML = `${escapeHtml(company.razao_social)} | ${documentInline(company.cnpj, 'CNPJ')}`;
        window.SindGCopy?.refresh(document.getElementById('contributionsModalSubtitle'));
        document.getElementById('openBoletosForCompanyButton').href = `/app/boletos/?company_id=${encodeURIComponent(company.id)}`;
        document.getElementById('contributionFilterStatus').value = '';
        document.getElementById('contributionFilterYear').innerHTML = '<option value="">Todos</option>';
        document.getElementById('contributionsTableBody').innerHTML = '<tr><td colspan="11" class="text-muted">Carregando contribuições...</td></tr>';
        document.getElementById('summaryIssued').textContent = money(0);
        document.getElementById('summaryReceived').textContent = money(0);
        document.getElementById('summaryOpen').textContent = money(0);
        document.getElementById('summaryOverdue').textContent = money(0);
        document.getElementById('summaryCounts').textContent = 'Carregando histórico financeiro...';
        contributionsModal.show();
        loadContributionHistoryForCompany(company);
    }

    function validateStep(step) {
        let valid = true;

        function checkRequired(id) {
            const el = document.getElementById(id);
            if (!el) return;
            const empty = !el.value.trim();
            el.classList.toggle('is-invalid', empty);
            if (empty) valid = false;
        }

        if (step === 0) {
            checkRequired('razao_social');
            checkRequired('cnpj');
            if (!validateUniqueCnpj(false)) valid = false;
            checkRequired('regime_id');
            checkRequired('company_size_id');
            const hasActivity = !!document.getElementById('main_activity_id').value;
            document.getElementById('mainActivityError').classList.toggle('d-none', hasActivity);
            if (!hasActivity) valid = false;
        }

        if (step === 2) {
            checkRequired('registered_at');
            checkRequired('capital_social');
        }

        return valid;
    }

    function openCompanyModal(company = null) {
        const form = document.getElementById('companyForm');
        form.reset();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        document.getElementById('cnpjFeedback').textContent = 'Campo obrigatório.';
        document.getElementById('mainActivityError').classList.add('d-none');
        setCityLockedByZip(false);
        document.getElementById('company_id').value = company ? company.id : '';
        document.getElementById('companyModalTitle').textContent = company ? 'Editar contribuinte' : 'Novo contribuinte';

        fillSelect(document.getElementById('city_id'), formData.cities || [], (city) => `${city.name}/${city.uf}`, company ? [company.city_id] : [], 'Selecione');
        fillSelect(document.getElementById('regime_id'), formData.regimes || [], (regime) => regime.name, company ? [company.regime_id] : [], 'Selecione');
        fillSelect(document.getElementById('company_size_id'), formData.company_sizes || [], (size) => `${size.acronym} - ${size.name}`, company ? [company.company_size_id] : [], 'Selecione');
        fillSelect(document.getElementById('main_activity_id'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, company ? [company.main_activity_id] : [], 'Selecione');
        fillSelect(document.getElementById('secondary_activity_ids'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, company ? company.secondary_activity_ids : []);
        fillSelect(document.getElementById('escritorio_id'), formData.escritorios || [], (escritorio) => escritorio.name, company && company.escritorio_id ? [company.escritorio_id] : [], 'Sem escritório');
        fillSelect(document.getElementById('contribution_type_ids'), formData.contribution_types || [], (type) => type.description, company ? company.contribution_type_ids : []);
        renderEnhancedCompanyFields();

        document.getElementById('registered_at').value = new Date().toISOString().slice(0, 10);
        document.getElementById('contribuinte_ativo').checked = true;

        if (company) {
            [
                'razao_social', 'nome_fantasia', 'cnpj', 'ie', 'nire', 'phone',
                'email_1', 'email_2', 'email_3', 'zip_code', 'address', 'number',
                'district', 'complement', 'registered_at', 'capital_social', 'notes',
            ].forEach((field) => {
                document.getElementById(field).value = company[field] || '';
            });
            document.getElementById('capital_social').value = formatMoneyInput(company.capital_social || '');
            document.getElementById('status_repis').checked = Number(company.status_repis) === 1;
            document.getElementById('direct_mail_enabled').checked = Number(company.direct_mail_enabled) === 1;
            document.getElementById('contribuinte_ativo').checked = Number(company.status) === 1;
        }

        syncCityLabels();
        setWizardStep(0);
        companyModal.show();
    }

    function companyPayload() {
        syncContributionCheckboxesToSelect();
        const city = selectedCity();

        return {
            razao_social: document.getElementById('razao_social').value,
            nome_fantasia: document.getElementById('nome_fantasia').value,
            cnpj: document.getElementById('cnpj').value,
            ie: document.getElementById('ie').value,
            nire: document.getElementById('nire').value,
            phone: document.getElementById('phone').value,
            email_1: document.getElementById('email_1').value,
            email_2: document.getElementById('email_2').value,
            email_3: document.getElementById('email_3').value,
            zip_code: document.getElementById('zip_code').value,
            address: document.getElementById('address').value,
            number: document.getElementById('number').value,
            district: document.getElementById('district').value,
            complement: document.getElementById('complement').value,
            city_id: Number(document.getElementById('city_id').value),
            cidade: city.name || '',
            uf: city.uf || '',
            regime_id: Number(document.getElementById('regime_id').value),
            company_size_id: Number(document.getElementById('company_size_id').value),
            main_activity_id: Number(document.getElementById('main_activity_id').value),
            secondary_activity_ids: selectedValues(document.getElementById('secondary_activity_ids')),
            registered_at: document.getElementById('registered_at').value,
            capital_social: decimalFromMoney(document.getElementById('capital_social').value),
            escritorio_id: Number(document.getElementById('escritorio_id').value),
            status_repis: document.getElementById('status_repis').checked ? 1 : 0,
            direct_mail_enabled: document.getElementById('direct_mail_enabled').checked ? 1 : 0,
            notes: document.getElementById('notes').value,
            contribution_type_ids: selectedValues(document.getElementById('contribution_type_ids')),
        };
    }

    if (canManageCompanies) {
        companyModal = new bootstrap.Modal(document.getElementById('companyModal'));
        statusModal = new bootstrap.Modal(document.getElementById('statusModal'));

        document.getElementById('newCompanyButton').addEventListener('click', () => openCompanyModal());
        document.getElementById('city_id').addEventListener('change', syncCityLabels);
        document.getElementById('wizardPrevButton').addEventListener('click', () => setWizardStep(currentStep - 1));
        document.getElementById('wizardNextButton').addEventListener('click', () => {
            if (!validateStep(currentStep)) return;
            setWizardStep(currentStep + 1);
        });
        document.querySelectorAll('[data-step-target]').forEach((button) => {
            button.addEventListener('click', () => {
                const target = Number(button.dataset.stepTarget);
                if (target > currentStep && !validateStep(currentStep)) return;
                setWizardStep(target);
            });
        });

        if (window.SindGCnpjLookup) {
            window.SindGCnpjLookup.bind({
                cnpjSelector: '#cnpj',
                resolveActivity: true,
                fields: {
                    razaoSocial: '#razao_social',
                    nomeFantasia: '#nome_fantasia',
                    capitalSocial: '#capital_social',
                    zipCode: '#zip_code',
                    address: '#address',
                    number: '#number',
                    district: '#district',
                    complement: '#complement',
                    phone: '#phone',
                    email: '#email_1',
                },
                onResolvedActivity: (activity) => {
                    if (!document.getElementById('main_activity_id').value) {
                        selectActivityById(activity.id);
                        cnpjAutoSelected.activity = true;
                    }
                },
                onActivityNotFound: (message, meta) => {
                    if (!document.getElementById('main_activity_id').value) {
                        selectActivityById('');
                    }
                    showToast(message);

                    if (canManageMasterData && meta && meta.cnae_code) {
                        askCreateReference(
                            'Cadastrar CNAE?',
                            `O CNPJ retornou o CNAE ${meta.cnae_code}, que não está na base econômica. Deseja cadastrá-lo agora?`,
                            'Cadastrar CNAE',
                            () => createSuggestedActivity(meta)
                        );
                    }
                },
                resolveCompanySize: true,
                onResolvedCompanySize: (size) => {
                    if (!document.getElementById('company_size_id').value) {
                        selectCompanySizeById(size.id);
                        cnpjAutoSelected.companySize = true;
                    }
                },
                onCompanySizeNotFound: (message, meta) => {
                    if (!document.getElementById('company_size_id').value) {
                        selectCompanySizeById('');
                    }
                    showToast(message);

                    if (canManageMasterData && meta) {
                        const suggestion = meta.suggestion || {};
                        askCreateReference(
                            'Cadastrar porte?',
                            `O CNPJ retornou o porte ${meta.descricao_porte || meta.porte || suggestion.name || ''}, que não está na base. Deseja cadastrá-lo agora?`,
                            'Cadastrar porte',
                            () => createSuggestedCompanySize(meta)
                        );
                    }
                },
                onAutoFillCleared: (clearedSelectors) => {
                    if (cnpjAutoSelected.activity) {
                        selectActivityById('');
                        cnpjAutoSelected.activity = false;
                    }

                    if (cnpjAutoSelected.companySize) {
                        selectCompanySizeById('');
                        cnpjAutoSelected.companySize = false;
                    }

                    if ((clearedSelectors || []).includes('#zip_code')) {
                        selectCityById('');
                        setCityLockedByZip(false);
                        syncCityLabels();
                    }
                },
            });
        }

        if (window.SindGCepLookup) {
            window.SindGCepLookup.bind({
                zipSelector: '#zip_code',
                resolveCity: true,
                preserveCityOnNotFound: false,
                fields: {
                    zipCode: '#zip_code',
                    address: '#address',
                    district: '#district',
                    city: '#city_lookup_text',
                    uf: '#city_uf',
                },
                onResolvedCity: (city) => {
                    selectCityById(city.id);
                    setCityLockedByZip(true);
                },
                onCityNotFound: (message, meta) => {
                    selectCityById('');
                    setCityLockedByZip(false);
                    showToast(message);

                    if (canManageMasterData && meta && meta.name && meta.uf) {
                        askCreateReference(
                            'Cadastrar cidade?',
                            `O CEP retornou ${meta.name}/${meta.uf}, que não está na base territorial. Deseja cadastrá-la agora?`,
                            'Cadastrar cidade',
                            () => createSuggestedCity(meta)
                        );
                    }
                },
            });
        }

        ['razao_social', 'cnpj', 'regime_id', 'company_size_id', 'registered_at', 'capital_social'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', () => {
                    el.classList.remove('is-invalid');
                    if (id === 'cnpj') {
                        document.getElementById('cnpjFeedback').textContent = 'Campo obrigatório.';
                    }
                });
                el.addEventListener('change', () => {
                    el.classList.remove('is-invalid');
                    if (id === 'cnpj') {
                        validateUniqueCnpj(false);
                    }
                });
            }
        });

        document.getElementById('cnpj').addEventListener('blur', () => validateUniqueCnpj(true));

        document.getElementById('main_activity_id').addEventListener('change', () => {
            if (document.getElementById('main_activity_id').value) {
                document.getElementById('mainActivityError').classList.add('d-none');
            }
        });

        document.getElementById('companyForm').addEventListener('submit', (event) => {
            event.preventDefault();

            if (!validateStep(2)) return;

            const button = document.getElementById('saveCompanyButton');
            const id = document.getElementById('company_id').value;

            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/api/contribuintes/${id ? `?id=${id}` : ''}`, {
                method: id ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(companyPayload()),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        companyModal.hide();
                        loadCompanies();
                    }
                })
                .catch(() => showToast('Não foi possível salvar o contribuinte.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });

        document.getElementById('phone').addEventListener('input', function () {
            this.value = formatPhone(this.value);
        });

        document.getElementById('zip_code').addEventListener('input', function () {
            if (this.value.replace(/\D/g, '').length < 8) {
                setCityLockedByZip(false);
            }
        });

        document.getElementById('unlockCityButton').addEventListener('click', () => {
            setCityLockedByZip(false);
            const input = document.querySelector('#citySearch .searchable-input');
            if (input) {
                input.focus();
            }
        });

        document.getElementById('capital_social').addEventListener('blur', function () {
            this.value = formatMoneyInput(this.value);
        });

        ['email_1', 'email_2', 'email_3'].forEach((id) => {
            document.getElementById(id).addEventListener('blur', function () {
                const v = this.value.trim();
                if (v && /[,\s]/.test(v)) {
                    showToast('Verifique o e-mail informado: pode conter vírgula ou espaço.');
                }
            });
        });

        document.getElementById('statusForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const id = document.getElementById('status_company_id').value;
            const status = Number(document.getElementById('status_value').value);
            const payload = {status};

            if (status === 0) {
                payload.cancelled_at = document.getElementById('cancelled_at').value;
                payload.cancellation_reason = document.getElementById('cancellation_reason').value;
            }

            fetch(`/api/contribuintes/status/?id=${encodeURIComponent(id)}`, {
                method: 'PATCH',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        statusModal.hide();
                        loadCompanies();
                    }
                })
                .catch(() => showToast('Não foi possível alterar o status.'));
        });

    }

    if (canViewBoletoHistory) {
        contributionsModal = new bootstrap.Modal(document.getElementById('contributionsModal'));
        document.getElementById('contributionFilterYear').addEventListener('change', renderContributionHistory);
        document.getElementById('contributionFilterStatus').addEventListener('change', renderContributionHistory);
        document.getElementById('generateBoletoForCompanyButton')?.addEventListener('click', () => {
            if (!currentContributionCompany || !window.SindGBoletoGenerator) {
                return;
            }

            window.SindGBoletoGenerator.open({
                companyId: currentContributionCompany.id,
                companyName: currentContributionCompany.razao_social || currentContributionCompany.nome_fantasia || 'contribuinte selecionado',
                lockCompany: true,
                onSuccess: () => loadContributionHistoryForCompany(currentContributionCompany),
            });
        });
        document.getElementById('contributionsTableBody')?.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action="print-boleto"]');

            if (!button) {
                return;
            }

            const boletoId = Number(button.dataset.id || 0);
            const item = contributionHistory.find((boleto) => Number(boleto.id) === boletoId);

            if (!item || !['open', 'partial'].includes(String(item.status || ''))) {
                showToast('A 2ª via está disponível apenas para boletos em aberto ou parciais.');
                return;
            }

            const referenceDate = new Date().toISOString().slice(0, 10);
            window.open(
                `/app/boletos/segunda-via/?id=${encodeURIComponent(boletoId)}&reference_date=${encodeURIComponent(referenceDate)}`,
                '_blank',
                'noopener'
            );
        });
    }

    companyDetailsModal = new bootstrap.Modal(document.getElementById('companyDetailsModal'));
    initTooltips();

    companiesTableBody.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button) {
                return;
            }

            const id = Number(button.dataset.id);
            const company = companies.find((item) => Number(item.id) === id);

            if (button.dataset.action === 'details' && company) {
                openCompanyDetails(company);
                return;
            }

            if (button.dataset.action === 'edit' && company) {
                openCompanyModal(company);
                return;
            }

            if (button.dataset.action === 'contributions' && company) {
                openContributionsModal(company);
                return;
            }

            if (button.dataset.action === 'certificates') {
                showToast('Histórico de certificados pertence ao sistema externo e está registrado no roadmap.');
                return;
            }

            if (button.dataset.action === 'status') {
                const status = Number(button.dataset.status);
                document.getElementById('status_company_id').value = String(id);
                document.getElementById('status_value').value = String(status);
                document.getElementById('statusModalTitle').textContent = status === 0 ? 'Inativar contribuinte' : 'Ativar contribuinte';
                document.getElementById('cancelFields').classList.toggle('d-none', status === 1);
                document.getElementById('reactivateMessage').classList.toggle('d-none', status === 0);
                document.getElementById('cancelled_at').value = new Date().toISOString().slice(0, 10);
                document.getElementById('cancellation_reason').value = '';
                statusModal.show();
                return;
            }

            if (button.dataset.action === 'delete') {
                fetch(`/api/contribuintes/?id=${id}`, {method: 'DELETE'})
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message);
                        if (payload.success) {
                            loadCompanies();
                        }
                    })
                    .catch(() => showToast('Não foi possível excluir o contribuinte.'));
            }
        });

    companiesListSearch?.addEventListener('input', () => {
        renderCompanies();
        companiesTablePager?.setPage(1);
    });

    function openCompanyFromQuery() {
        if (!canManageCompanies) {
            return;
        }

        const id = Number(new URLSearchParams(window.location.search).get('edit_company_id') || 0);
        if (id <= 0) {
            return;
        }

        const company = companies.find((item) => Number(item.id) === id);
        if (company) {
            openCompanyModal(company);
        } else {
            showToast('Contribuinte indicado para saneamento não foi encontrado.');
        }
    }

    Promise.all([loadCompanyFormData(), loadCompanies()]).then(openCompanyFromQuery);
</script>
