<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissions = is_array($permissions) ? $permissions : [];
$canValidate = in_array('tenant.repis.validate', $permissions, true);
$canOverride = in_array('tenant.repis.override', $permissions, true);
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .repis-toolbar {
        display: grid;
        grid-template-columns: minmax(160px, 220px) 1fr auto auto;
        gap: .75rem;
        align-items: start;
    }

    .repis-toolbar > .repis-toolbar-field {
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
    }

    .repis-toolbar > .btn {
        align-self: start;
        margin-top: 1.85rem;
    }

    .repis-filter-grid {
        display: grid;
        grid-template-columns: 1.3fr minmax(150px, 200px) minmax(150px, 200px) minmax(200px, 280px);
        gap: .75rem;
    }

    .repis-summary-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: .75rem;
    }

    .repis-summary-card {
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        padding: .85rem;
        background: var(--tblr-bg-surface);
    }

    .repis-summary-value {
        font-size: 1.35rem;
        line-height: 1.1;
        font-weight: 700;
    }

    .sindg-balance-summary-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .75rem;
    }

    .protocols-filter-bar {
        display: flex;
        flex-wrap: wrap;
        gap: .75rem;
        align-items: flex-end;
    }

    .protocols-filter-bar > .protocols-filter-field {
        display: flex;
        flex-direction: column;
    }

    .protocols-filter-bar > .protocols-filter-field.flex-grow {
        flex: 1 1 200px;
    }

    .company-search-wrapper {
        position: relative;
    }

    .company-search-dropdown {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 1050;
        background: var(--tblr-bg-surface);
        border: 1px solid var(--tblr-border-color);
        border-radius: 4px;
        max-height: 220px;
        overflow-y: auto;
        box-shadow: 0 4px 12px rgba(0,0,0,.15);
    }

    .company-search-dropdown .company-search-item {
        padding: .5rem .75rem;
        cursor: pointer;
        border-bottom: 1px solid var(--tblr-border-color-translucent);
    }

    .company-search-dropdown .company-search-item:last-child {
        border-bottom: none;
    }

    .company-search-dropdown .company-search-item:hover {
        background: var(--tblr-active-bg);
    }

    @media (max-width: 992px) {
        .repis-toolbar,
        .repis-filter-grid,
        .repis-summary-grid,
        .sindg-balance-summary-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">REPIS Gatekeeper</h2>
            </div>
            <?php if ($canValidate): ?>
                <div class="col-auto ms-auto" id="validateBatchWrapper">
                    <button class="btn btn-orange" type="button" id="validateBatchButton" title="Valida todos os contribuintes do exercício selecionado." data-bs-toggle="tooltip" aria-label="Valida todos os contribuintes do exercício selecionado.">
                        Validar exercício
                    </button>
                </div>
            <?php endif; ?>
            <?php if ($canOverride): ?>
                <div class="col-auto d-none" id="newProtocolWrapper">
                    <button class="btn btn-primary" type="button" id="newProtocolButton">Novo protocolo</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        <ul class="nav nav-tabs mb-3" id="repisTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-autorizacoes" data-bs-toggle="tab" data-bs-target="#tabAutorizacoes" type="button" role="tab">Autorizações</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-protocolos" data-bs-toggle="tab" data-bs-target="#tabProtocolos" type="button" role="tab">Protocolos</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-balanco-sindg" data-bs-toggle="tab" data-bs-target="#tabBalancoSindg" type="button" role="tab">Balanço SindG</button>
            </li>
        </ul>

        <div class="tab-content">

            <div class="tab-pane fade show active" id="tabAutorizacoes" role="tabpanel">

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                            <div>
                                <h3 class="card-title mb-1">Regra e exercício REPIS</h3>
                                <div class="text-muted small">
                                    Defina o exercício avaliado e quais portes podem receber REPIS. Depois rode a validação para gravar o snapshot de apto/inapto.
                                </div>
                            </div>
                        </div>
                        <div class="repis-toolbar">
                            <div class="repis-toolbar-field">
                                <label class="form-label" for="exerciseYear">Exercício avaliado</label>
                                <select class="form-select" id="exerciseYear"></select>
                            </div>
                            <div class="repis-toolbar-field">
                                <label class="form-label" for="allowedCompanySizeIds">Portes elegíveis</label>
                                <select class="form-select" id="allowedCompanySizeIds" multiple></select>
                            </div>
                            <?php if ($canOverride): ?>
                                <button class="btn" type="button" id="saveSettingsButton">Salvar regra</button>
                            <?php endif; ?>
                            <button class="btn" type="button" id="reloadButton">Atualizar</button>
                        </div>
                    </div>
                </div>

                <div class="repis-summary-grid mb-3" id="repisSummaryGrid">
                    <div class="repis-summary-card">
                        <div class="text-muted small">Total</div>
                        <div class="repis-summary-value" id="summaryTotal">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Aptos</div>
                        <div class="repis-summary-value text-green" id="summaryEligible">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Inaptos</div>
                        <div class="repis-summary-value text-red" id="summaryIneligible">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Não validados</div>
                        <div class="repis-summary-value text-secondary" id="summaryNotValidated">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Overrides</div>
                        <div class="repis-summary-value text-orange" id="summaryOverrides">0</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                            <div>
                                <h3 class="card-title mb-1">Consulta de solicitações</h3>
                                <div class="text-muted small">
                                    Use estes filtros para localizar uma empresa pelo CNPJ recebido e consultar o resultado já validado.
                                </div>
                            </div>
                        </div>
                        <div class="repis-filter-grid">
                            <div>
                                <label class="form-label" for="repisSearch">Busca</label>
                                <input class="form-control" id="repisSearch" type="search" placeholder="Contribuinte ou CNPJ">
                            </div>
                            <div>
                                <label class="form-label" for="statusFilter">Status</label>
                                <select class="form-select" id="statusFilter">
                                    <option value="">Todos</option>
                                    <option value="eligible">Aptos</option>
                                    <option value="ineligible">Inaptos</option>
                                    <option value="not_validated">Não validados</option>
                                    <option value="override">Com override</option>
                                    <option value="pending">Com pendências</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="sizeFilter">Porte</label>
                                <select class="form-select" id="sizeFilter">
                                    <option value="">Todos</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="pendingCodeFilter">Tipo de pendência</label>
                                <select class="form-select" id="pendingCodeFilter">
                                    <option value="">Todos</option>
                                    <option value="required_boleto_not_paid">Boleto obrigatório não pago</option>
                                    <option value="missing_capital_social">Capital social não informado</option>
                                    <option value="missing_main_activity_id">CNAE principal não informado</option>
                                    <option value="missing_city_id">Cidade não informada</option>
                                    <option value="missing_regime_id">Regime não informado</option>
                                    <option value="missing_company_size_id">Porte não informado</option>
                                    <option value="company_size_not_allowed">Porte não elegível para REPIS</option>
                                    <option value="repis_sizes_not_configured">Nenhum porte elegível configurado</option>
                                    <option value="required_contributions_not_configured">Sem contribuição obrigatória configurada</option>
                                    <option value="certificate_blocked">Certificado bloqueado</option>
                                    <option value="company_inactive">Contribuinte inativo</option>
                                    <option value="company_not_found">Contribuinte não encontrado</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table" id="repisTable" data-page-size="50" data-sindg-sort="false">
                            <thead>
                            <tr>
                                <th>Contribuinte</th>
                                <th>Porte</th>
                                <th>Exercício</th>
                                <th>Status</th>
                                <th>Pendências</th>
                                <th>Última validação</th>
                                <th>Hash</th>
                                <th class="w-1">Ações</th>
                            </tr>
                            </thead>
                            <tbody id="repisTableBody"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- #tabAutorizacoes -->

            <div class="tab-pane fade" id="tabProtocolos" role="tabpanel">

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="protocols-filter-bar">
                            <div class="protocols-filter-field flex-grow">
                                <label class="form-label" for="protocolsYearFilter">Exercício</label>
                                <select class="form-select" id="protocolsYearFilter">
                                    <option value="">Todos</option>
                                </select>
                            </div>
                            <div class="protocols-filter-field flex-grow">
                                <label class="form-label" for="protocolsSituationFilter">Situação</label>
                                <select class="form-select" id="protocolsSituationFilter">
                                    <option value="">Todas</option>
                                    <option value="pending">Pendente</option>
                                    <option value="approved">Aprovado</option>
                                    <option value="rejected">Indeferido</option>
                                    <option value="revoked">Revogado</option>
                                </select>
                            </div>
                            <div class="protocols-filter-field flex-grow">
                                <label class="form-label" for="protocolsSearchInput">Busca</label>
                                <input class="form-control" id="protocolsSearchInput" type="search" placeholder="Contribuinte ou CNPJ">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table" id="protocolsTable" data-sindg-paginated>
                            <thead>
                            <tr>
                                <th>Contribuinte</th>
                                <th>Exercício</th>
                                <th>Protocolo</th>
                                <th>Recebido em</th>
                                <th>Situação</th>
                                <th>Expedido em</th>
                                <th>Escritório</th>
                                <th>Origem</th>
                                <?php if ($canOverride): ?>
                                    <th class="w-1">Ações</th>
                                <?php endif; ?>
                            </tr>
                            </thead>
                            <tbody id="protocolsTableBody"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- #tabProtocolos -->

            <div class="tab-pane fade" id="tabBalancoSindg" role="tabpanel">

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="protocols-filter-bar">
                            <div class="protocols-filter-field flex-grow">
                                <label class="form-label" for="sindgBalanceYearFilter">Exercício</label>
                                <select class="form-select" id="sindgBalanceYearFilter">
                                    <option value="">Todos</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="sindg-balance-summary-grid mb-3">
                    <div class="repis-summary-card">
                        <div class="text-muted small">Protocoladas</div>
                        <div class="repis-summary-value" id="sindgSummaryProtocoladas">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Expedidos</div>
                        <div class="repis-summary-value text-green" id="sindgSummaryExpedidos">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Indeferidos</div>
                        <div class="repis-summary-value text-red" id="sindgSummaryIndeferidos">0</div>
                    </div>
                    <div class="repis-summary-card">
                        <div class="text-muted small">Revogados</div>
                        <div class="repis-summary-value text-orange" id="sindgSummaryRevogados">0</div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <h3 class="card-title mb-1">Detalhe por status (dado bruto)</h3>
                        <div class="text-muted small">
                            Uma linha por valor de <code>status</code> recebido do sistema de Certificados, sem
                            re-rotulagem — os cards acima já agrupam em Protocoladas/Expedidos/Indeferidos/Revogados.
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table">
                            <thead>
                            <tr>
                                <th>Status</th>
                                <th>Exercício</th>
                                <th>Quantidade</th>
                                <th>Atualizado em</th>
                            </tr>
                            </thead>
                            <tbody id="sindgBalanceStatusBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-body">
                        <h3 class="card-title mb-1">Revogações</h3>
                        <div class="text-muted small">
                            Contribuintes com revogação detectada pelo sync — quando o código externo não casa com
                            nenhum contribuinte cadastrado, o código bruto é exibido no lugar da razão social.
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table">
                            <thead>
                            <tr>
                                <th>Contribuinte</th>
                                <th>CNPJ</th>
                                <th>Exercício</th>
                                <th>Detectado em</th>
                            </tr>
                            </thead>
                            <tbody id="sindgBalanceRevocationsBody"></tbody>
                        </table>
                    </div>
                </div>

            </div><!-- #tabBalancoSindg -->

        </div><!-- .tab-content -->

    </div>
</div>

<div class="modal modal-blur fade" id="detailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Snapshot REPIS</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div id="detailsContent"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<?php if ($canOverride): ?>
    <div class="modal modal-blur fade" id="overrideModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="overrideForm">
                <div class="modal-header">
                    <h5 class="modal-title">Override REPIS</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="override_authorization_id">
                    <div class="mb-3">
                        <label class="form-label" for="override_status">Status</label>
                        <select class="form-select" id="override_status" required>
                            <option value="eligible">Apto</option>
                            <option value="ineligible">Inapto</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="override_reason">Justificativa</label>
                        <textarea class="form-control" id="override_reason" rows="4" required></textarea>
                        <div class="form-hint">Justifique a decisão de REPIS com fatos operacionais. Não informe dados pessoais sensíveis ou detalhes sem relação com a elegibilidade.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Aplicar override</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal modal-blur fade" id="protocolModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="protocolForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="protocolModalTitle">Novo protocolo REPIS</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="protocol_id">
                    <div class="mb-3">
                        <label class="form-label" for="protocol_company_search">Contribuinte</label>
                        <div class="company-search-wrapper">
                            <input class="form-control" id="protocol_company_search" type="search" placeholder="Digite nome ou CNPJ..." autocomplete="off">
                            <div class="company-search-dropdown d-none" id="companySearchDropdown"></div>
                        </div>
                        <input type="hidden" id="protocol_company_id">
                        <div class="form-hint" id="protocol_company_label"></div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="protocol_exercise_year">Exercício</label>
                            <select class="form-select" id="protocol_exercise_year" required></select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="protocol_number">Nº Protocolo</label>
                            <input class="form-control" id="protocol_number" type="text" placeholder="Auto-gerado se vazio">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="protocol_received_at">Recebido em</label>
                            <input class="form-control" id="protocol_received_at" type="date">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="protocol_situation">Situação</label>
                            <select class="form-select" id="protocol_situation" required>
                                <option value="pending">Pendente</option>
                                <option value="approved">Aprovado</option>
                                <option value="rejected">Indeferido</option>
                                <option value="revoked">Revogado</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3" id="protocol_issued_at_group">
                        <label class="form-label" for="protocol_issued_at">Expedido em</label>
                        <input class="form-control" id="protocol_issued_at" type="date">
                    </div>
                    <div>
                        <label class="form-label" for="protocol_notes">Observações</label>
                        <textarea class="form-control" id="protocol_notes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="protocolSubmitBtn">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    const canValidateRepis = <?= $canValidate ? 'true' : 'false' ?>;
    const canOverrideRepis = <?= $canOverride ? 'true' : 'false' ?>;
    const repisTableBody = document.getElementById('repisTableBody');
    const repisData = {company_sizes: [], allowed_company_size_ids: [], settings: {}};
    let repisRows = [];
    let repisPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let repisTablePager = null;
    let repisSearchTimer = null;
    let exerciseSelectControl = null;
    let sizesSelectControl = null;
    let sizeFilterControl = null;
    let detailsModal = null;
    let overrideModal = null;
    let protocolModal = null;
    let protocolRows = [];
    let protocolSearchTimer = null;
    let protocolYearSelectControl = null;
    let companySearchTimer = null;
    let sindgBalanceLoaded = false;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter(Boolean);
    }

    function normalizeText(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLowerCase();
    }

    function fillYearsSelect() {
        const select = document.getElementById('exerciseYear');
        const years = Array.isArray(repisData.years) && repisData.years.length
            ? repisData.years
            : [new Date().getFullYear()];
        const current = String(repisData.settings.default_exercise_year || new Date().getFullYear());

        select.innerHTML = years.map((year) => {
            const value = String(year);
            return `<option value="${escapeHtml(value)}"${value === current ? ' selected' : ''}>${escapeHtml(value)}</option>`;
        }).join('');

        exerciseSelectControl = window.SindGSearchableSelect?.enhance(select, {
            placeholder: 'Buscar exercício...',
            allowClear: false,
        }) || null;

        const protocolsYearFilter = document.getElementById('protocolsYearFilter');
        const mostRecent = years.length > 0 ? String(years[0]) : '';
        protocolsYearFilter.innerHTML = years.map((year) => {
            const value = String(year);
            const sel = value === mostRecent ? ' selected' : '';
            return `<option value="${escapeHtml(value)}"${sel}>${escapeHtml(value)}</option>`;
        }).join('');

        const protocolYearSelect = document.getElementById('protocol_exercise_year');
        protocolYearSelect.innerHTML = years.map((year) => {
            const value = String(year);
            const sel = value === mostRecent ? ' selected' : '';
            return `<option value="${escapeHtml(value)}"${sel}>${escapeHtml(value)}</option>`;
        }).join('');
        protocolYearSelectControl = window.SindGSearchableSelect?.enhance(protocolYearSelect, {
            placeholder: 'Buscar exercício...',
            allowClear: false,
        }) || null;
    }

    function fillSizesSelect() {
        const selected = (repisData.allowed_company_size_ids || []).map(String);
        document.getElementById('allowedCompanySizeIds').innerHTML = (repisData.company_sizes || []).map((size) => {
            const isSelected = selected.includes(String(size.id)) ? ' selected' : '';
            return `<option value="${size.id}"${isSelected}>${escapeHtml(size.acronym)} - ${escapeHtml(size.name)}</option>`;
        }).join('');

        const sizeFilter = document.getElementById('sizeFilter');
        sizeFilter.innerHTML = '<option value="">Todos</option>' + (repisData.company_sizes || []).map((size) => (
            `<option value="${size.id}">${escapeHtml(size.acronym)} - ${escapeHtml(size.name)}</option>`
        )).join('');

        sizesSelectControl = window.SindGSearchableSelect?.enhance(document.getElementById('allowedCompanySizeIds'), {
            placeholder: 'Buscar portes elegíveis...',
            multiple: true,
            emptyText: 'Nenhum porte encontrado.',
        }) || null;

        if (!canOverrideRepis) {
            sizesSelectControl?.setDisabled(true);
        }

        sizeFilterControl = window.SindGSearchableSelect?.enhance(sizeFilter, {
            placeholder: 'Buscar porte...',
            allowClear: true,
        }) || null;
    }

    function statusBadge(row) {
        const status = row.status;
        if (status === 'eligible') {
            return Number(row.manual_override) === 1
                ? '<span class="badge bg-blue-lt">Apto por override</span>'
                : '<span class="badge bg-green-lt">Apto</span>';
        }

        if (status === 'ineligible') {
            return Number(row.manual_override) === 1
                ? '<span class="badge bg-orange-lt">Inapto por override</span>'
                : '<span class="badge bg-red-lt">Inapto</span>';
        }

        return '<span class="badge bg-secondary-lt" title="Ainda não existe snapshot REPIS para este contribuinte no exercício selecionado.">Não validado</span>';
    }

    function situationBadge(situation) {
        const map = {
            approved: ['bg-success-lt', 'Aprovado'],
            pending:  ['bg-warning-lt', 'Pendente'],
            rejected: ['bg-danger-lt', 'Indeferido'],
            revoked:  ['bg-secondary-lt', 'Revogado'],
        };
        const [cls, label] = map[situation] || ['bg-secondary-lt', escapeHtml(situation)];
        return `<span class="badge ${cls}">${label}</span>`;
    }

    function dateTimeLabel(value) {
        if (!value) {
            return '-';
        }

        return value.replace('T', ' ').replace('.000000Z', '');
    }

    function moneyLabel(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }

        return Number(value || 0).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
    }

    function dateLabel(value) {
        if (!value) {
            return '-';
        }

        const parts = String(value).slice(0, 10).split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : escapeHtml(value);
    }

    function boletoStatusLabel(status) {
        const labels = {
            missing: 'Não gerado',
            open: 'Em aberto',
            partial: 'Parcial',
            paid: 'Pago',
            cancelled: 'Cancelado',
        };

        return labels[status] || status || '-';
    }

    function repisBoletoAction(item, row) {
        const boleto = item.boleto || {};
        const status = String(boleto.status || '');

        if (boleto.id && ['open', 'partial'].includes(status)) {
            return `
                <a class="btn btn-sm btn-orange" href="/app/boletos/segunda-via/?id=${encodeURIComponent(boleto.id)}" target="_blank" rel="noopener">
                    Imprimir boleto
                </a>`;
        }

        if (boleto.id) {
            return `
                <a class="btn btn-sm" href="/app/boletos/?company_id=${encodeURIComponent(row.company_id)}&contribution_type_id=${encodeURIComponent(item.contribution_type_id)}&exercise_year=${encodeURIComponent(row.exercise_year)}" target="_blank" rel="noopener">
                    Abrir boletos
                </a>`;
        }

        return '<span class="text-muted small">Sem boleto para envio</span>';
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function updateSummary(summary) {
        document.getElementById('summaryTotal').textContent = summary.total || 0;
        document.getElementById('summaryEligible').textContent = summary.eligible || 0;
        document.getElementById('summaryIneligible').textContent = summary.ineligible || 0;
        document.getElementById('summaryNotValidated').textContent = summary.not_validated || 0;
        document.getElementById('summaryOverrides').textContent = summary.overrides || 0;
    }

    function renderRows() {
        if (repisRows.length === 0) {
            repisTableBody.innerHTML = '<tr><td colspan="8" class="text-muted text-center py-4">Nenhum contribuinte encontrado.</td></tr>';
            renderRepisPagination();
            return;
        }

        repisTableBody.innerHTML = repisRows.map((row) => `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(row.razao_social)}</div>
                    <div class="text-muted small">${documentInline(row.cnpj, 'CNPJ')}</div>
                </td>
                <td>${escapeHtml(row.company_size_acronym || '-')}<div class="text-muted small">${escapeHtml(row.company_size_name || '')}</div></td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${statusBadge(row)}</td>
                <td>${Number(row.pending_count || 0)}</td>
                <td>${dateTimeLabel(row.validated_at || row.overridden_at)}</td>
                <td><span class="text-muted">${escapeHtml(row.authorization_hash ? `${row.authorization_hash.slice(0, 12)}...` : '-')}</span></td>
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="details" data-company-id="${row.company_id}" title="Detalhes" data-bs-toggle="tooltip" aria-label="Detalhes">i</button>
                        ${canValidateRepis ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-success" type="button" data-action="validate" data-company-id="${row.company_id}" title="Validar" data-bs-toggle="tooltip" aria-label="Validar">&#x2713;</button>` : ''}
                        ${canOverrideRepis && row.authorization_id ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="override" data-id="${row.authorization_id}" title="Override" data-bs-toggle="tooltip" aria-label="Override">!</button>` : ''}
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(repisTableBody);
        window.SindGAction?.refresh(repisTableBody);
        renderRepisPagination();
    }

    function renderRepisPagination() {
        repisTablePager = window.SindGTablePager?.init(document.getElementById('repisTable'), {
            serverSide: true,
            onPageChange: (state) => {
                repisPagination.per_page = state.pageSize;
                loadRows(state.page);
            },
        }) || repisTablePager;
        repisTablePager?.setServerData(repisPagination);
    }

    function repisQueryString(page = repisPagination.page || 1) {
        const params = new URLSearchParams();
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(repisPagination.per_page || 50));
        params.set('exercise_year', document.getElementById('exerciseYear').value);

        const search = (document.getElementById('repisSearch')?.value || '').trim();
        if (search !== '') {
            params.set('search', search);
        }

        const status = document.getElementById('statusFilter')?.value || '';
        if (status !== '') {
            params.set('status', status);
        }

        const size = document.getElementById('sizeFilter')?.value || '';
        if (size !== '') {
            params.set('company_size_id', size);
        }

        const pendingCode = document.getElementById('pendingCodeFilter')?.value || '';
        if (pendingCode !== '') {
            params.set('pending_code', pendingCode);
        }

        return params.toString();
    }

    function loadFormData() {
        return fetch('/api/repis/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                Object.assign(repisData, payload.data);
                fillYearsSelect();
                fillSizesSelect();
            })
            .catch(() => showToast('Não foi possível carregar configurações REPIS.'));
    }

    function loadRows(page = repisPagination.page || 1) {
        repisTableBody.innerHTML = '<tr><td colspan="8" class="text-muted text-center py-4">Carregando...</td></tr>';

        return fetch(`/api/repis/?${repisQueryString(page)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                repisRows = payload.data;
                repisPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(repisPagination.per_page || 50),
                    total: repisRows.length,
                    total_pages: 1,
                };
                updateSummary(payload.meta?.summary || {});
                renderRows();
            })
            .catch(() => showToast('Não foi possível carregar REPIS.'));
    }

    function validateCompany(companyId, button) {
        const request = () => fetch('/api/repis/validate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                company_id: companyId,
                exercise_year: Number(document.getElementById('exerciseYear').value),
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    return loadRows();
                }
            })
            .catch(() => showToast('Não foi possível validar REPIS.'));

        return window.SindGButtonLoading ? window.SindGButtonLoading.wrap(button, request) : request();
    }

    function detailsHtml(row) {
        const checked = row.checked_values || {};
        const pending = row.pending_items || [];
        const contributions = checked.required_contributions || [];

        return `
            <div class="mb-3">
                <div class="fw-semibold">${escapeHtml(row.razao_social)}</div>
                <div class="text-muted">${documentInline(row.cnpj, 'CNPJ')} &middot; Exercício ${escapeHtml(row.exercise_year)}</div>
            </div>
            <div class="row g-3 mb-3">
                ${[
                    ['Status', statusBadge(row)],
                    ['Cidade', escapeHtml(checked.city || '-')],
                    ['CNAE', escapeHtml(checked.main_activity || '-')],
                    ['Regime', escapeHtml(checked.regime || '-')],
                    ['Porte', escapeHtml(checked.company_size || '-')],
                    ['Capital social', escapeHtml(checked.capital_social ?? '-')],
                ].map(([label, value]) => `<div class="col-md-4"><div class="text-muted small">${label}</div><div>${value}</div></div>`).join('')}
            </div>
            <h4>Contribuições obrigatórias</h4>
            <div class="table-responsive mb-3">
                <table class="table table-sm">
                    <thead><tr><th>Tipo</th><th>Boleto</th><th>Status</th><th>Vencimento</th><th>Valor</th><th>Pago</th><th>Ação</th></tr></thead>
                    <tbody>
                    ${contributions.length ? contributions.map((item) => `
                        <tr>
                            <td>${escapeHtml(item.description)}</td>
                            <td>${escapeHtml(item.boleto?.protocol || '-')}</td>
                            <td>${escapeHtml(boletoStatusLabel(item.boleto?.status))}</td>
                            <td>${dateLabel(item.boleto?.due_date)}</td>
                            <td>${moneyLabel(item.boleto?.total_due_amount ?? item.boleto?.amount_original)}</td>
                            <td>${moneyLabel(item.boleto?.amount_paid)}</td>
                            <td>${repisBoletoAction(item, row)}</td>
                        </tr>
                    `).join('') : '<tr><td colspan="7" class="text-muted">Nenhuma contribuição obrigatória no snapshot.</td></tr>'}
                    </tbody>
                </table>
            </div>
            <h4>Pendências</h4>
            ${pending.length ? `<ul>${pending.map((item) => `<li>${escapeHtml(item.message || item.code)}</li>`).join('')}</ul>` : '<div class="text-success">Sem pendências.</div>'}
            ${row.override_reason ? `<div class="alert alert-warning mt-3 mb-0">Override: ${escapeHtml(row.override_reason)}</div>` : ''}
        `;
    }

    // ── Protocols tab ────────────────────────────────────────────────────────

    function protocolsFilteredRows() {
        const situation = document.getElementById('protocolsSituationFilter')?.value || '';
        const search = normalizeText(document.getElementById('protocolsSearchInput')?.value || '');
        return protocolRows.filter((row) => {
            if (situation && row.situation !== situation) {
                return false;
            }
            if (search) {
                const hay = normalizeText(row.razao_social + ' ' + row.cnpj + ' ' + (row.protocol_number || ''));
                if (!hay.includes(search)) {
                    return false;
                }
            }
            return true;
        });
    }

    function renderProtocolsTable() {
        const tbody = document.getElementById('protocolsTableBody');
        const rows = protocolsFilteredRows();
        const colCount = canOverrideRepis ? 9 : 8;

        if (rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${colCount}" class="text-muted text-center py-4">Nenhum protocolo encontrado.</td></tr>`;
            return;
        }

        tbody.innerHTML = rows.map((row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}">
                    <strong>${escapeHtml(row.razao_social)}</strong>
                    <div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div>
                </td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${row.protocol_number ? `<code>${escapeHtml(row.protocol_number)}</code>` : '<span class="text-muted">&mdash;</span>'}</td>
                <td data-sort-value="${escapeHtml(row.received_at || '')}">${dateLabel(row.received_at)}</td>
                <td>${situationBadge(row.situation)}</td>
                <td data-sort-value="${escapeHtml(row.issued_at || '')}">${dateLabel(row.issued_at)}</td>
                <td>${escapeHtml(row.accountant_name || '-')}</td>
                <td>${row.source === 'legacy' ? '<span class="badge bg-secondary-lt">SCVA</span>' : '<span class="badge bg-azure-lt">Manual</span>'}</td>
                ${canOverrideRepis ? `
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon btn-outline-secondary" type="button" data-action="edit-protocol" data-protocol-id="${row.id}" title="Editar" data-bs-toggle="tooltip" aria-label="Editar">&#x270E;</button>
                        <button class="btn btn-sm btn-icon btn-outline-danger" type="button" data-action="delete-protocol" data-protocol-id="${row.id}" title="Excluir" data-bs-toggle="tooltip" aria-label="Excluir">&times;</button>
                    </div>
                </td>` : ''}
            </tr>
        `).join('');
        window.SindGCopy?.refresh(tbody);
        window.SindGTablePager?.init(document.getElementById('protocolsTable'))?.reinitSort();
    }

    function loadProtocols() {
        const tbody = document.getElementById('protocolsTableBody');
        const colCount = canOverrideRepis ? 9 : 8;
        tbody.innerHTML = `<tr><td colspan="${colCount}" class="text-muted text-center py-4">Carregando...</td></tr>`;

        const year = document.getElementById('protocolsYearFilter')?.value || '';
        const params = new URLSearchParams();
        if (year) {
            params.set('exercise_year', year);
        }

        return fetch(`/api/repis/protocols/?${params.toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }
                protocolRows = payload.data || [];
                renderProtocolsTable();
            })
            .catch(() => showToast('Não foi possível carregar protocolos REPIS.'));
    }

    function openNewProtocolModal() {
        document.getElementById('protocolModalTitle').textContent = 'Novo protocolo REPIS';
        document.getElementById('protocol_id').value = '';
        document.getElementById('protocol_company_search').value = '';
        document.getElementById('protocol_company_id').value = '';
        document.getElementById('protocol_company_label').textContent = '';
        document.getElementById('protocol_exercise_year').value = document.getElementById('protocolsYearFilter')?.value || String(new Date().getFullYear());
        protocolYearSelectControl?.refresh();
        document.getElementById('protocol_number').value = '';
        document.getElementById('protocol_received_at').value = '';
        document.getElementById('protocol_situation').value = 'pending';
        document.getElementById('protocol_issued_at').value = '';
        document.getElementById('protocol_notes').value = '';
        syncIssuedAtVisibility();
        protocolModal?.show();
    }

    function openEditProtocolModal(id) {
        const row = protocolRows.find((r) => Number(r.id) === Number(id));
        if (!row) {
            return;
        }

        document.getElementById('protocolModalTitle').textContent = 'Editar protocolo REPIS';
        document.getElementById('protocol_id').value = row.id;
        document.getElementById('protocol_company_search').value = row.razao_social;
        document.getElementById('protocol_company_id').value = '';
        document.getElementById('protocol_company_label').textContent = row.razao_social + ' — ' + row.cnpj;
        document.getElementById('protocol_exercise_year').value = row.exercise_year;
        protocolYearSelectControl?.refresh();
        document.getElementById('protocol_number').value = row.protocol_number || '';
        document.getElementById('protocol_received_at').value = row.received_at || '';
        document.getElementById('protocol_situation').value = row.situation;
        document.getElementById('protocol_issued_at').value = row.issued_at || '';
        document.getElementById('protocol_notes').value = row.notes || '';
        syncIssuedAtVisibility();
        protocolModal?.show();
    }

    function syncIssuedAtVisibility() {
        const situation = document.getElementById('protocol_situation')?.value || '';
        const group = document.getElementById('protocol_issued_at_group');
        if (group) {
            group.classList.toggle('d-none', situation === 'pending');
        }
    }

    function searchCompanies(q) {
        const dropdown = document.getElementById('companySearchDropdown');
        if (q.length < 2) {
            dropdown.classList.add('d-none');
            dropdown.innerHTML = '';
            return;
        }

        fetch(`/api/repis/companies/?q=${encodeURIComponent(q)}`)
            .then((r) => r.json())
            .then((payload) => {
                const companies = payload.data || [];
                if (companies.length === 0) {
                    dropdown.innerHTML = '<div class="company-search-item text-muted">Nenhuma empresa encontrada.</div>';
                } else {
                    dropdown.innerHTML = companies.map((c) => `
                        <div class="company-search-item" data-company-id="${c.id}" data-razao-social="${escapeHtml(c.razao_social)}" data-cnpj="${escapeHtml(c.cnpj)}">
                            <strong>${escapeHtml(c.razao_social)}</strong>
                            <div class="text-muted small">${escapeHtml(c.cnpj)}</div>
                        </div>
                    `).join('');
                }
                dropdown.classList.remove('d-none');
            })
            .catch(() => {
                dropdown.classList.add('d-none');
            });
    }

    // ── SindG balance tab ────────────────────────────────────────────────────

    function renderSindgBalanceYearOptions(years, selectedYear) {
        const select = document.getElementById('sindgBalanceYearFilter');
        const current = selectedYear !== '' ? String(selectedYear) : '';
        select.innerHTML = '<option value="">Todos</option>' + (years || []).map((year) => {
            const value = String(year);
            return `<option value="${escapeHtml(value)}"${value === current ? ' selected' : ''}>${escapeHtml(value)}</option>`;
        }).join('');
    }

    function renderSindgBalanceSummary(summary) {
        document.getElementById('sindgSummaryProtocoladas').textContent = summary.protocoladas || 0;
        document.getElementById('sindgSummaryExpedidos').textContent = summary.expedidos || 0;
        document.getElementById('sindgSummaryIndeferidos').textContent = summary.indeferidos || 0;
        document.getElementById('sindgSummaryRevogados').textContent = summary.revogados || 0;
    }

    function renderSindgBalanceStatusTable(rows) {
        const tbody = document.getElementById('sindgBalanceStatusBody');
        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-muted text-center py-4">Nenhum dado de balanço para este exercício.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((row) => `
            <tr>
                <td><span class="badge bg-secondary-lt">${escapeHtml(row.status)}</span></td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${Number(row.quantidade || 0)}</td>
                <td>${dateTimeLabel(row.updated_at)}</td>
            </tr>
        `).join('');
    }

    function renderSindgBalanceRevocationsTable(rows) {
        const tbody = document.getElementById('sindgBalanceRevocationsBody');
        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-muted text-center py-4">Nenhuma revogação registrada.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map((row) => `
            <tr>
                <td>${row.razao_social
                    ? escapeHtml(row.razao_social)
                    : `<span class="text-muted">Código ${escapeHtml(row.external_code)} (sem contribuinte correspondente)</span>`}</td>
                <td>${row.cnpj ? documentInline(row.cnpj, 'CNPJ') : '-'}</td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${dateTimeLabel(row.created_at)}</td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(tbody);
    }

    function loadSindgBalance(year = '', isInitial = false) {
        const params = new URLSearchParams();
        if (year !== '') {
            params.set('exercise_year', year);
        }

        return fetch(`/api/repis/sindg-balance/?${params.toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const years = payload.data.years || [];
                renderSindgBalanceYearOptions(years, year);
                renderSindgBalanceSummary(payload.data.summary || {});
                renderSindgBalanceStatusTable(payload.data.status_breakdown || []);
                renderSindgBalanceRevocationsTable(payload.data.revocations || []);

                // Primeiro carregamento sem exercício: descobre os anos disponíveis
                // e recarrega já filtrado pelo mais recente, mesmo padrão de
                // "mais recente por padrão" usado para protocolsYearFilter.
                if (isInitial && year === '' && years.length > 0) {
                    return loadSindgBalance(String(years[0]));
                }
            })
            .catch(() => showToast('Não foi possível carregar o balanço SindG.'));
    }

    // ── Event listeners ──────────────────────────────────────────────────────

    document.getElementById('reloadButton').addEventListener('click', () => loadRows(1));
    document.getElementById('exerciseYear').addEventListener('change', () => loadRows(1));

    <?php if ($canOverride): ?>
    document.getElementById('saveSettingsButton').addEventListener('click', () => {
        fetch('/api/repis/settings/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                default_exercise_year: Number(document.getElementById('exerciseYear').value),
                allowed_company_size_ids: selectedValues(document.getElementById('allowedCompanySizeIds')),
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    Object.assign(repisData, payload.data);
                    fillYearsSelect();
                    fillSizesSelect();
                    loadRows();
                }
            })
            .catch(() => showToast('Não foi possível salvar regra REPIS.'));
    });

    document.getElementById('overrideForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const id = document.getElementById('override_authorization_id').value;
        fetch(`/api/repis/override/?id=${encodeURIComponent(id)}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                status: document.getElementById('override_status').value,
                override_reason: document.getElementById('override_reason').value,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    overrideModal.hide();
                    loadRows();
                }
            })
            .catch(() => showToast('Não foi possível aplicar override.'));
    });

    document.getElementById('newProtocolButton')?.addEventListener('click', openNewProtocolModal);

    document.getElementById('protocol_situation').addEventListener('change', syncIssuedAtVisibility);

    document.getElementById('protocol_company_search').addEventListener('input', (e) => {
        window.clearTimeout(companySearchTimer);
        const q = e.target.value.trim();
        companySearchTimer = window.setTimeout(() => searchCompanies(q), 300);
    });

    document.getElementById('companySearchDropdown').addEventListener('click', (e) => {
        const item = e.target.closest('.company-search-item[data-company-id]');
        if (!item) {
            return;
        }
        document.getElementById('protocol_company_id').value = item.dataset.companyId;
        document.getElementById('protocol_company_search').value = item.dataset.razaoSocial;
        document.getElementById('protocol_company_label').textContent = item.dataset.razaoSocial + ' — ' + item.dataset.cnpj;
        document.getElementById('companySearchDropdown').classList.add('d-none');
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.company-search-wrapper')) {
            document.getElementById('companySearchDropdown')?.classList.add('d-none');
        }
    });

    document.getElementById('protocolForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const id = document.getElementById('protocol_id').value;
        const companyId = document.getElementById('protocol_company_id').value;
        const isEdit = id !== '';

        if (!isEdit && !companyId) {
            showToast('Selecione um contribuinte na lista de busca.');
            return;
        }

        const body = {
            situation:      document.getElementById('protocol_situation').value,
            exercise_year:  Number(document.getElementById('protocol_exercise_year').value),
            protocol_number: document.getElementById('protocol_number').value.trim(),
            received_at:    document.getElementById('protocol_received_at').value,
            issued_at:      document.getElementById('protocol_issued_at').value,
            notes:          document.getElementById('protocol_notes').value.trim(),
        };

        if (!isEdit) {
            body.company_id = Number(companyId);
        }

        const url = isEdit ? `/api/repis/protocols/?id=${encodeURIComponent(id)}` : '/api/repis/protocols/';
        const method = isEdit ? 'PATCH' : 'POST';

        const btn = document.getElementById('protocolSubmitBtn');
        const request = () => fetch(url, {
            method,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(body),
        })
            .then((r) => r.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    protocolModal.hide();
                    loadProtocols();
                }
            })
            .catch(() => showToast('Não foi possível salvar protocolo.'));

        window.SindGButtonLoading ? window.SindGButtonLoading.wrap(btn, request) : request();
    });
    <?php endif; ?>

    document.getElementById('repisSearch').addEventListener('input', () => {
        window.clearTimeout(repisSearchTimer);
        repisSearchTimer = window.setTimeout(() => loadRows(1), 350);
    });
    document.getElementById('statusFilter').addEventListener('change', () => loadRows(1));
    document.getElementById('sizeFilter').addEventListener('change', () => loadRows(1));
    document.getElementById('pendingCodeFilter').addEventListener('change', () => loadRows(1));

    document.getElementById('protocolsYearFilter').addEventListener('change', loadProtocols);
    document.getElementById('protocolsSituationFilter').addEventListener('change', renderProtocolsTable);
    document.getElementById('protocolsSearchInput').addEventListener('input', () => {
        window.clearTimeout(protocolSearchTimer);
        protocolSearchTimer = window.setTimeout(renderProtocolsTable, 250);
    });

    document.getElementById('sindgBalanceYearFilter').addEventListener('change', (e) => loadSindgBalance(e.target.value));

    <?php if ($canValidate): ?>
    document.getElementById('validateBatchButton').addEventListener('click', (event) => {
        const request = () => fetch('/api/repis/validate-batch/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({exercise_year: Number(document.getElementById('exerciseYear').value)}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    loadRows();
                }
            })
            .catch(() => showToast('Não foi possível validar exercício.'));

        window.SindGButtonLoading ? window.SindGButtonLoading.wrap(event.currentTarget, request) : request();
    });
    <?php endif; ?>

    repisTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const action = button.dataset.action;
        const companyId = Number(button.dataset.companyId || 0);
        const row = repisRows.find((item) => Number(item.company_id) === companyId)
            || repisRows.find((item) => Number(item.authorization_id) === Number(button.dataset.id || 0));

        if (!row) {
            showToast('Registro REPIS não encontrado na lista.');
            return;
        }

        if (action === 'details') {
            document.getElementById('detailsContent').innerHTML = detailsHtml(row);
            window.SindGCopy?.refresh(document.getElementById('detailsContent'));
            detailsModal.show();
            return;
        }

        if (action === 'validate') {
            validateCompany(companyId, button);
            return;
        }

        if (action === 'override') {
            document.getElementById('overrideForm').reset();
            document.getElementById('override_authorization_id').value = row.authorization_id;
            document.getElementById('override_status').value = row.status === 'eligible' ? 'ineligible' : 'eligible';
            overrideModal.show();
        }
    });

    document.getElementById('protocolsTableBody').addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const action = button.dataset.action;
        const id = Number(button.dataset.protocolId || 0);

        if (action === 'edit-protocol') {
            openEditProtocolModal(id);
            return;
        }

        if (action === 'delete-protocol') {
            if (!window.confirm('Excluir este protocolo?')) {
                return;
            }
            fetch(`/api/repis/protocols/?id=${encodeURIComponent(id)}`, {method: 'DELETE'})
                .then((r) => r.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        loadProtocols();
                    }
                })
                .catch(() => showToast('Não foi possível excluir protocolo.'));
        }
    });

    // Show/hide contextual buttons based on active tab.
    document.getElementById('repisTabs').addEventListener('shown.bs.tab', (event) => {
        const target = event.target.getAttribute('data-bs-target');
        const isProtocolos = target === '#tabProtocolos';
        document.getElementById('validateBatchWrapper')?.classList.toggle('d-none', target !== '#tabAutorizacoes');
        document.getElementById('newProtocolWrapper')?.classList.toggle('d-none', !isProtocolos);
        if (isProtocolos && protocolRows.length === 0) {
            loadProtocols();
        }
        if (target === '#tabBalancoSindg' && !sindgBalanceLoaded) {
            sindgBalanceLoaded = true;
            loadSindgBalance('', true);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        detailsModal = new bootstrap.Modal(document.getElementById('detailsModal'));
        overrideModal = canOverrideRepis ? new bootstrap.Modal(document.getElementById('overrideModal')) : null;
        protocolModal = canOverrideRepis ? new bootstrap.Modal(document.getElementById('protocolModal')) : null;
        loadFormData().then(loadRows);
    });
</script>
