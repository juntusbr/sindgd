<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];

if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}

$canExportReports = in_array('tenant.relatorios.export', is_array($permissions) ? $permissions : [], true);
$uiPreferences = is_array($uiPreferences ?? null) ? $uiPreferences : [];
$showReportIndicators = (int) ($uiPreferences['reports_show_indicators'] ?? 1) === 1;
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .reports-advanced-toolbar {
        border-top: 1px solid var(--tblr-border-color);
        margin-top: 1rem;
        padding-top: 1rem;
    }

    .filter-activity-wrapper {
        grid-column: 1 / -1;
    }

    .filter-activity-wrapper .sindg-searchable-chips {
        max-height: 3.75rem;
        overflow-y: auto;
    }

    .reports-filter-summary {
        display: flex;
        flex-wrap: wrap;
        gap: .35rem;
        margin-top: .75rem;
    }

    .reports-actions {
        border-top: 1px solid var(--tblr-border-color);
        margin-top: 1rem;
        padding-top: 1rem;
    }

    .reports-card-value {
        color: #F97316;
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .reports-metric-tile {
        border: 1px solid var(--tblr-border-color);
        border-radius: 6px;
        min-height: 5rem;
        padding: .875rem;
        background: var(--tblr-bg-surface);
    }

    .reports-city-group-row > td {
        background: var(--tblr-bg-surface-secondary, #f3f4f6);
        color: var(--tblr-body-color, #1f2937);
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: 0;
        text-transform: uppercase;
    }

    .reports-result-view[hidden] {
        display: none !important;
    }

    .reports-month-table td,
    .reports-month-table th {
        vertical-align: top;
    }

    .reports-month-detail {
        color: var(--tblr-secondary-color);
        display: block;
        font-size: .75rem;
        line-height: 1.35;
    }

    @media (max-width: 767.98px) {
        .reports-month-table .reports-month-composition,
        .reports-month-table .reports-month-distribution {
            display: none;
        }
    }

    .reports-clickable,
    #toggleAdvancedFiltersButton,
    #toggleIndicatorsButton,
    #applyFiltersButton,
    #clearFiltersButton,
    #printButton,
    #exportButton,
    #filterReport,
    .nav-tabs .nav-link {
        cursor: pointer;
    }

    button.card-header.reports-clickable {
        background: var(--tblr-card-bg, var(--tblr-bg-surface));
        border-left: 0;
        border-right: 0;
        border-top: 0;
        color: inherit;
    }

    button.card-header.reports-clickable:focus-visible {
        box-shadow: inset 0 0 0 2px var(--sind-primary);
        outline: 0;
    }

</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Relatórios</h2>
            </div>
            <div class="col-auto ms-auto btn-list">
                <a class="btn" href="/app/arrecadacao/">Arrecadação</a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body">
                <div class="reports-toolbar sindg-filter-grid">
                    <div>
                        <label class="form-label" for="filterReport">Relatório</label>
                        <select class="form-select" id="filterReport">
                            <option value="financial">Extrato financeiro</option>
                            <option value="payments">Contribuições pagas</option>
                            <option value="open">Contribuições em aberto</option>
                            <option value="overdue">Inadimplência</option>
                            <option value="by_dimension">Resumos / Consolidação</option>
                            <option value="company_summary">Resumo cadastral</option>
                            <option value="contribuintes">Contribuintes</option>
                            <option value="escritorios">Escritórios</option>
                            <option value="master_data">Cadastros Base</option>
                            <option value="repis_protocols">Protocolos REPIS</option>
                        </select>
                    </div>
                    <div id="accountantTopAnchor" hidden></div>
                    <div id="cityTopAnchor" hidden></div>
                    <div id="registrationStatusTopAnchor" hidden></div>
                    <div>
                        <label class="form-label" for="filterYear">Exercício</label>
                        <select class="form-select" id="filterYear"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterType">Tipo de contribuição</label>
                        <select class="form-select" id="filterType"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterStatus">Status boleto</label>
                        <select class="form-select" id="filterStatus">
                            <option value="">Todos</option>
                            <option value="open">Em aberto</option>
                            <option value="paid">Pago</option>
                            <option value="partial">Parcial</option>
                            <option value="cancelled">Cancelado</option>
                        </select>
                    </div>
                    <div class="btn-list">
                        <button class="btn" type="button" id="toggleAdvancedFiltersButton" data-bs-toggle="collapse" data-bs-target="#advancedFilters" aria-expanded="false" aria-controls="advancedFilters">Filtros avançados</button>
                    </div>
                </div>

                <div class="collapse" id="advancedFilters">
                    <div class="reports-advanced-toolbar sindg-filter-grid">
                        <div>
                            <label class="form-label" for="filterDimension">Modelo do resumo</label>
                            <select class="form-select" id="filterDimension">
                                <option value="type">Tipo de contribuição</option>
                                <option value="city">Cidade</option>
                                <option value="activity">CNAE</option>
                                <option value="accountant">Escritório</option>
                                <option value="size">Porte</option>
                                <option value="regime">Regime</option>
                                <option value="city_activity">Município / Atividade</option>
                                <option value="city_accountant">Município / Escritório</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterPaymentMode">Pagas</label>
                            <select class="form-select" id="filterPaymentMode">
                                <option value="analytic">Analítico</option>
                                <option value="general">Geral</option>
                                <option value="day">Dia a dia</option>
                                <option value="month">Mês a mês</option>
                                <option value="city">Por município</option>
                                <option value="activity">Por ramo de atividade</option>
                                <option value="accountant">Por escritório</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterOpenMode">Em aberto</label>
                            <select class="form-select" id="filterOpenMode">
                                <option value="analytic">Analítico</option>
                                <option value="general">Geral</option>
                                <option value="day">Dia a dia</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterCompanyOrder">Modelo da listagem</label>
                            <select class="form-select" id="filterCompanyOrder">
                                <option value="alphabetic">Geral por ordem alfabética</option>
                                <option value="code">Geral por código</option>
                                <option value="activity">Por atividade</option>
                                <option value="accountant">Por escritório</option>
                                <option value="city">Por município</option>
                                <option value="city_activity">Município / Atividade</option>
                                <option value="city_accountant">Município / Escritório</option>
                                <option value="cancelled">Cancelados</option>
                                <option value="registered_at">Data de cadastro</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterCompany">Contribuinte</label>
                            <select class="form-select" id="filterCompany"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterDueFrom">Vencimento de</label>
                            <input class="form-control" id="filterDueFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterDueTo">Vencimento até</label>
                            <input class="form-control" id="filterDueTo" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidFrom">Pagamento de</label>
                            <input class="form-control" id="filterPaidFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidTo">Pagamento até</label>
                            <input class="form-control" id="filterPaidTo" type="date">
                        </div>
                        <div id="cityAdvancedAnchor" hidden></div>
                        <div>
                            <label class="form-label" for="filterCity">Cidade do contribuinte</label>
                            <select class="form-select" id="filterCity"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterAccountantCity">Cidade do escritório</label>
                            <select class="form-select" id="filterAccountantCity"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRegime">Regime</label>
                            <select class="form-select" id="filterRegime"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterSize">Porte</label>
                            <select class="form-select" id="filterSize"></select>
                        </div>
                        <div id="accountantAdvancedAnchor" hidden></div>
                        <div>
                            <label class="form-label" for="filterAccountant">Escritório</label>
                            <select class="form-select" id="filterAccountant"></select>
                        </div>
                        <div id="registrationStatusAdvancedAnchor" hidden></div>
                        <div id="registrationStatusFilterWrapper">
                            <label class="form-label" for="filterRegistrationStatus">Status cadastro</label>
                            <select class="form-select" id="filterRegistrationStatus">
                                <option value="">Todos</option>
                                <option value="1" selected>Ativo</option>
                                <option value="0">Inativo</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRepis">REPIS</label>
                            <select class="form-select" id="filterRepis">
                                <option value="">Todos</option>
                                <option value="1">Sim</option>
                                <option value="0">Não</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterDirectMail">Mala direta</label>
                            <select class="form-select" id="filterDirectMail">
                                <option value="">Todos</option>
                                <option value="1">Sim</option>
                                <option value="0">Não</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRegisteredFrom">Cadastro de</label>
                            <input class="form-control" id="filterRegisteredFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterRegisteredTo">Cadastro até</label>
                            <input class="form-control" id="filterRegisteredTo" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterCancelledFrom">Cancelado de</label>
                            <input class="form-control" id="filterCancelledFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterCancelledTo">Cancelado até</label>
                            <input class="form-control" id="filterCancelledTo" type="date">
                        </div>
                        <div class="filter-activity-wrapper">
                            <label class="form-label" for="filterActivity">CNAE</label>
                            <select class="form-select" id="filterActivity" multiple></select>
                        </div>
                        <div class="btn-list align-self-end">
                            <button class="btn" type="button" id="clearFiltersButton">Limpar</button>
                        </div>
                    </div>
                </div>
                <div class="reports-actions">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="subheader">Ações com os filtros atuais</div>
                            <div class="text-muted small">Gerar, imprimir e exportar usam o relatório e os filtros selecionados acima.</div>
                        </div>
                        <div class="btn-list">
                            <button class="btn btn-orange" type="button" id="applyFiltersButton">Gerar</button>
                            <?php if ($canExportReports): ?>
                                <button class="btn" type="button" id="printButton">Imprimir relatório</button>
                                <button class="btn" type="button" id="exportButton">Exportar CSV</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="reports-filter-summary" id="filterSummary"></div>
            </div>
        </div>

        <div class="card mb-3 <?= $showReportIndicators ? '' : 'd-none' ?>" id="indicatorsCard">
            <button class="card-header reports-clickable w-100 text-start" type="button" data-bs-toggle="collapse" data-bs-target="#reportsIndicatorsCollapse" aria-expanded="false" aria-controls="reportsIndicatorsCollapse">
                <div>
                    <h3 class="card-title mb-0">Indicadores do relatório</h3>
                    <div class="text-muted small">Valores calculados com os filtros atuais.</div>
                </div>
                <div class="card-actions">
                    <span class="btn btn-sm" id="toggleIndicatorsButton" aria-hidden="true">
                        Mostrar indicadores
                    </span>
                </div>
            </button>
            <div class="collapse" id="reportsIndicatorsCollapse">
                <div class="card-body">
                    <?php if ($showReportIndicators): ?>
                    <div class="row g-2 mb-2" id="cardsArea">
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Emitidos</div><div class="reports-card-value" data-card="boletos_emitidos">0</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Pagos</div><div class="reports-card-value" data-card="boletos_pagos">0</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Previsto</div><div class="reports-card-value" data-card-money="valor_previsto">R$ 0,00</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Recebido</div><div class="reports-card-value" data-card-money="valor_recebido">R$ 0,00</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Em aberto</div><div class="reports-card-value" data-card-money="valor_em_aberto">R$ 0,00</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Vencido</div><div class="reports-card-value" data-card-money="valor_vencido">R$ 0,00</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Inadimplência</div><div class="reports-card-value"><span data-card="taxa_inadimplencia">0</span>%</div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="reports-metric-tile"><div class="subheader">Cancelados</div><div class="reports-card-value" data-card="boletos_cancelados">0</div></div></div>
                    </div>
                    <?php endif; ?>

                    <div class="row g-2 d-none" id="paymentsTotalsBar">
                        <div class="col-6 col-sm-4 col-lg-2">
                            <div class="reports-metric-tile">
                                <div class="subheader">Total empresas pagas</div>
                                <div class="h3 mb-0" id="ptPagantes">0</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2">
                            <div class="reports-metric-tile">
                                <div class="subheader">Valor total</div>
                                <div class="h3 mb-0 text-muted" id="ptOriginal">R$ 0,00</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2">
                            <div class="reports-metric-tile">
                                <div class="subheader">(+) Juros/Mora</div>
                                <div class="h3 mb-0 text-muted" id="ptJuros">R$ 0,00</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2">
                            <div class="reports-metric-tile">
                                <div class="subheader">(-) Desconto</div>
                                <div class="h3 mb-0 text-muted" id="ptDiscount">R$ 0,00</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2">
                            <div class="reports-metric-tile">
                                <div class="subheader">= Total Líquido</div>
                                <div class="h3 mb-0 text-green" id="ptLiquido">R$ 0,00</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2 d-none" id="ptSitcsRepasseCard">
                            <div class="reports-metric-tile">
                                <div class="subheader">Repasse SITCS</div>
                                <div class="h3 mb-0 text-muted" id="ptSitcsRepasse">R$ 0,00</div>
                            </div>
                        </div>
                        <div class="col-6 col-sm-4 col-lg-2 d-none" id="ptTarifaCard">
                            <div class="reports-metric-tile">
                                <div class="subheader">Tarifas</div>
                                <div class="h3 mb-0 text-muted" id="ptTarifa">R$ 0,00</div>
                            </div>
                        </div>
                    </div>
                    <div id="paymentsMonthSummary" class="d-none">
                        <table class="table table-sm table-borderless mb-0" id="paymentsMonthSummaryTable">
                            <thead>
                                <tr><th>Mês</th><th class="text-end">Valor recebido</th></tr>
                            </thead>
                            <tbody></tbody>
                            <tfoot>
                                <tr class="fw-bold border-top">
                                    <td>Total Geral</td>
                                    <td class="text-end" id="paymentsMonthSummaryTotal"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" id="reportsResultCard">
            <div class="card-header">
                <div>
                    <h3 class="card-title mb-0" id="reportsResultTitle">Resultado do relatório</h3>
                    <div class="text-muted small" id="reportsResultHint">Escolha os filtros e clique em Gerar.</div>
                </div>
            </div>
            <div class="card-body">
                <div>
                    <div class="reports-result-view" id="tab-financeiro">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead id="financialHead"></thead>
                                <tbody id="financialBody"></tbody>
                                <tfoot id="financialFoot"></tfoot>
                            </table>
                            <div id="financialMonthly" class="d-none py-2"></div>
                        </div>
                    </div>
                    <div class="reports-result-view" id="tab-cadastral" hidden>
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead id="cadastralHead"></thead>
                                <tbody id="cadastralBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    const canExportReports = <?= json_encode($canExportReports) ?>;
    const showReportGeneralIndicators = <?= json_encode($showReportIndicators) ?>;
    const moneyFormatter = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
    const financialDimensionOptions = [
        ['type', 'Tipo de contribuição'],
        ['city', 'Cidade'],
        ['activity', 'CNAE'],
        ['accountant', 'Escritório'],
        ['size', 'Porte'],
        ['regime', 'Regime'],
        ['city_activity', 'Município / Atividade'],
        ['city_accountant', 'Município / Escritório'],
    ];
    const companySummaryDimensionOptions = [
        ['general', 'Geral'],
        ['city', 'Cidade'],
        ['activity', 'CNAE'],
        ['accountant', 'Escritório'],
        ['size', 'Porte'],
        ['regime', 'Regime'],
        ['city_activity', 'Município / Atividade'],
        ['city_accountant', 'Município / Escritório'],
        ['registered_month', 'Mês de cadastro'],
        ['status', 'Status cadastral'],
    ];
    const reportFilterConfig = {
        financial: ['filterYear', 'filterType', 'filterStatus', 'filterCompany', 'filterDueFrom', 'filterDueTo', 'filterPaidFrom', 'filterPaidTo', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant'],
        payments: ['filterYear', 'filterType', 'filterCompany', 'filterPaidFrom', 'filterPaidTo', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant', 'filterPaymentMode'],
        open: ['filterYear', 'filterType', 'filterCompany', 'filterDueFrom', 'filterDueTo', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant', 'filterOpenMode'],
        overdue: ['filterYear', 'filterType', 'filterCompany', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant'],
        by_dimension: ['filterDimension', 'filterYear', 'filterType', 'filterStatus', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant'],
        company_summary: ['filterDimension', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant', 'filterRegistrationStatus', 'filterRepis', 'filterDirectMail', 'filterRegisteredFrom', 'filterRegisteredTo'],
        contribuintes: ['filterCompanyOrder', 'filterCompany', 'filterCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterAccountant', 'filterRegistrationStatus', 'filterRepis', 'filterDirectMail', 'filterRegisteredFrom', 'filterRegisteredTo', 'filterCancelledFrom', 'filterCancelledTo'],
        escritorios: ['filterRegistrationStatus', 'filterCity', 'filterAccountantCity', 'filterActivity', 'filterRegime', 'filterSize', 'filterRepis', 'filterDirectMail'],
        master_data: [],
        repis_protocols: ['filterYear', 'filterCity', 'filterActivity', 'filterAccountant'],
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
        return moneyFormatter.format(Number(value || 0));
    }

    function netPaid(row) {
        return Math.max(
            0,
            Number(row?.amount_paid || 0)
                - Number(row?.bank_fee || 0)
                - Number(row?.sitcs_distribution_amount || 0)
        );
    }

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
    }

    const MONTHS_PT = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    function monthLabel(ym) {
        if (!ym) return '-';
        const [year, month] = ym.split('-');
        return `${MONTHS_PT[parseInt(month, 10) - 1] || month}/${year}`;
    }

    function renderPaymentsMonthly(rows) {
        const hasBankFee    = rows.some((r) => Number(r.bank_fee || 0) > 0);
        const hasSitcsSplit = rows.some((r) => Number(r.sitcs_net_credit_amount || 0) > 0 || Number(r.sitcs_distribution_amount || 0) > 0);

        const headers = ['Pagamento', 'Contribuinte', 'Composição', 'Distribuição', 'Pago pelo contribuinte', 'Valor líquido'];
        const ncols = headers.length;
        const theadHtml = `<thead><tr>${headers.map((h) => `<th>${escapeHtml(h)}</th>`).join('')}</tr></thead>`;

        const groups = [];
        const index  = {};
        rows.forEach((row) => {
            const key = (row.paid_at || '').substring(0, 7);
            if (!index[key]) { index[key] = []; groups.push(key); }
            index[key].push(row);
        });

        let grandTotal = 0;
        let html = '';

        groups.forEach((key) => {
            const monthRows = index[key];
            let monthTotal = 0;

            const bodyHtml = monthRows.map((row) => {
                const interest  = Number(row.fine_amount || 0) + Number(row.interest_amount || 0);
                const totalDue  = Number(row.total_due_amount || 0) || Number(row.amount_original || 0);
                const discount  = Math.max(0, Number(row.amount_original || 0) + interest - totalDue);
                const rowTotal  = netPaid(row);
                const amtPaid   = Number(row.amount_paid || 0);
                monthTotal += rowTotal;

                const cells = `
                    <td data-sort-value="${escapeHtml(row.paid_at || '')}">${dateLabel(row.paid_at)}<span class="reports-month-detail">Venc. ${dateLabel(row.due_date)}</span></td>
                    <td data-sort-value="${escapeHtml(row.razao_social || '')}"><strong>${escapeHtml(row.razao_social || '-')}</strong><span class="reports-month-detail">${escapeHtml(row.cnpj || '')}</span></td>
                    <td class="reports-month-composition text-end">${money(row.amount_original)}<span class="reports-month-detail">Desc. ${discount > 0 ? money(discount) : '-'} · Juros ${interest > 0 ? money(interest) : '-'}</span></td>
                    <td class="reports-month-distribution text-end">${hasSitcsSplit && Number(row.sitcs_net_credit_amount || 0) > 0 ? money(row.sitcs_net_credit_amount) : '-'}<span class="reports-month-detail">Tarifa ${hasBankFee && Number(row.bank_fee || 0) > 0 ? money(row.bank_fee) : '-'} · Repasse ${hasSitcsSplit && Number(row.sitcs_distribution_amount || 0) > 0 ? money(row.sitcs_distribution_amount) : '-'}</span></td>
                    <td class="text-end fw-medium">${money(row.amount_paid)}</td>
                    <td class="text-end fw-bold">${money(rowTotal)}</td>`;
                return `<tr>${cells}</tr>`;
            }).join('');

            grandTotal += monthTotal;

            html += `<div class="mb-4">
                <div class="fw-bold mb-1">${escapeHtml(monthLabel(key))}</div>
                <div class="table-responsive"><table class="table table-sm table-vcenter reports-month-table mb-0">
                    ${theadHtml}
                    <tbody>${bodyHtml}</tbody>
                    <tfoot>
                        <tr class="fw-bold table-active">
                            <td colspan="${ncols - 1}" class="text-end">Total ${escapeHtml(monthLabel(key))}</td>
                            <td class="text-end">${money(monthTotal)}</td>
                        </tr>
                    </tfoot>
                </table></div>
            </div>`;
        });

        html += `<div class="fw-bold border-top pt-2 d-flex justify-content-between px-1 mb-2">
            <span>Total Geral &mdash; ${groups.length} ${groups.length === 1 ? 'mes' : 'meses'}</span>
            <span>${money(grandTotal)}</span>
        </div>`;

        return html;
    }

    function renderMonthSummary(rows) {
        const totals = {};
        const order = [];
        rows.forEach((row) => {
            const key = (row.paid_at || '').substring(0, 7);
            if (!key) { return; }
            if (!Object.prototype.hasOwnProperty.call(totals, key)) { order.push(key); totals[key] = 0; }
            totals[key] += netPaid(row);
        });
        const tbody = document.querySelector('#paymentsMonthSummaryTable tbody');
        if (tbody) {
            tbody.innerHTML = order.map((key) =>
                `<tr><td>${escapeHtml(monthLabel(key))}</td><td class="text-end">${money(totals[key])}</td></tr>`
            ).join('');
        }
        const grandTotal = order.reduce((s, key) => s + totals[key], 0);
        const totalEl = document.getElementById('paymentsMonthSummaryTotal');
        if (totalEl) { totalEl.textContent = money(grandTotal); }
    }

    function yesNo(value) {
        return Number(value) === 1 ? 'Sim' : 'Não';
    }

    function statusLabel(status) {
        const map = {
            open: 'Em aberto',
            paid: 'Pago',
            partial: 'Parcial',
            cancelled: 'Cancelado',
            1: 'Ativo',
            0: 'Inativo',
        };

        return map[status] || status || '-';
    }

    function fillSelect(id, rows, placeholder = 'Todos') {
        const select = document.getElementById(id);

        if (!select) return;

        select.innerHTML = `<option value="">${placeholder}</option>` + (rows || []).map((row) => (
            `<option value="${escapeHtml(row.id)}"${row.search ? ` data-search="${escapeHtml(row.search)}"` : ''}>${escapeHtml(row.label)}</option>`
        )).join('');
    }

    function fillStaticSelect(id, options) {
        const select = document.getElementById(id);
        if (!select) return;
        select.innerHTML = options.map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`).join('');
    }

    function activeReport() {
        return document.getElementById('filterReport').value || 'financial';
    }

    function visibleFilterIds(report = activeReport()) {
        return new Set(['filterReport', ...(reportFilterConfig[report] || [])]);
    }

    function filterWrapper(id) {
        const element = document.getElementById(id);
        return element ? element.closest('.reports-toolbar > div, .reports-advanced-toolbar > div') : null;
    }

    function syncRegistrationStatusPlacement(report = activeReport()) {
        const wrapper = document.getElementById('registrationStatusFilterWrapper');
        const topAnchor = document.getElementById('registrationStatusTopAnchor');
        const advancedAnchor = document.getElementById('registrationStatusAdvancedAnchor');
        if (!wrapper || !topAnchor || !advancedAnchor) return;

        if (report === 'escritorios') {
            topAnchor.after(wrapper);
            return;
        }

        advancedAnchor.after(wrapper);
    }

    function syncContribuinteTopFilterPlacement(report = activeReport()) {
        const cityWrapper = filterWrapper('filterCity');
        const accountantWrapper = filterWrapper('filterAccountant');
        const cityTopAnchor = document.getElementById('cityTopAnchor');
        const accountantTopAnchor = document.getElementById('accountantTopAnchor');
        const cityAdvancedAnchor = document.getElementById('cityAdvancedAnchor');
        const accountantAdvancedAnchor = document.getElementById('accountantAdvancedAnchor');

        if (!cityWrapper || !accountantWrapper || !cityTopAnchor || !accountantTopAnchor || !cityAdvancedAnchor || !accountantAdvancedAnchor) {
            return;
        }

        if (report === 'contribuintes') {
            accountantTopAnchor.after(accountantWrapper);
            cityTopAnchor.after(cityWrapper);
            return;
        }

        accountantAdvancedAnchor.after(accountantWrapper);
        cityAdvancedAnchor.after(cityWrapper);
    }

    function syncCancelledDateVisibility() {
        const isCancelled = activeReport() === 'contribuintes' && document.getElementById('filterCompanyOrder')?.value === 'cancelled';
        ['filterRegisteredFrom', 'filterRegisteredTo', 'filterRegistrationStatus'].forEach((id) => {
            const wrapper = filterWrapper(id);
            if (wrapper) wrapper.classList.toggle('d-none', isCancelled);
            if (isCancelled && document.getElementById(id)) document.getElementById(id).value = id === 'filterRegistrationStatus' ? '1' : '';
        });
        ['filterCancelledFrom', 'filterCancelledTo'].forEach((id) => {
            const wrapper = filterWrapper(id);
            if (wrapper) wrapper.classList.toggle('d-none', !isCancelled);
            if (!isCancelled && document.getElementById(id)) document.getElementById(id).value = '';
        });
    }

    function syncDimensionOptions(report = activeReport()) {
        const select = document.getElementById('filterDimension');
        if (!select) return;

        const previous = select.value;
        const options = report === 'company_summary' ? companySummaryDimensionOptions : financialDimensionOptions;
        fillStaticSelect('filterDimension', options);
        select.value = options.some(([value]) => value === previous) ? previous : options[0][0];
    }

    function syncVisibleFilters() {
        const report = activeReport();
        syncDimensionOptions(report);
        syncContribuinteTopFilterPlacement(report);
        syncRegistrationStatusPlacement(report);
        const allowed = visibleFilterIds(report);

        Object.values({
            dimension: 'filterDimension',
            exercise_year: 'filterYear',
            contribution_type_id: 'filterType',
            status: 'filterStatus',
            company_id: 'filterCompany',
            due_from: 'filterDueFrom',
            due_to: 'filterDueTo',
            paid_from: 'filterPaidFrom',
            paid_to: 'filterPaidTo',
            city_id: 'filterCity',
            accountant_city: 'filterAccountantCity',
            activity_id: 'filterActivity',
            regime_id: 'filterRegime',
            company_size_id: 'filterSize',
            accountant_id: 'filterAccountant',
            registration_status: 'filterRegistrationStatus',
            status_repis: 'filterRepis',
            direct_mail_enabled: 'filterDirectMail',
            registered_from: 'filterRegisteredFrom',
            registered_to: 'filterRegisteredTo',
            cancelled_from: 'filterCancelledFrom',
            cancelled_to: 'filterCancelledTo',
            payment_mode: 'filterPaymentMode',
            open_mode: 'filterOpenMode',
            company_order: 'filterCompanyOrder',
        }).forEach((id) => {
            const wrapper = filterWrapper(id);
            const element = document.getElementById(id);
            const show = allowed.has(id);
            wrapper?.classList.toggle('d-none', !show);
            if (!show && element) {
                if (id === 'filterDimension') element.value = report === 'company_summary' ? 'general' : 'type';
                else if (id === 'filterPaymentMode' || id === 'filterOpenMode') element.value = 'analytic';
                else if (id === 'filterCompanyOrder') element.value = 'alphabetic';
                else if (id === 'filterRegistrationStatus') element.value = '1';
                else element.value = '';
            }
        });

        const hasAdvancedFilters = [...allowed].some((id) => id !== 'filterReport' && !['filterYear', 'filterType', 'filterStatus'].includes(id));
        document.getElementById('toggleAdvancedFiltersButton')?.classList.toggle('d-none', !hasAdvancedFilters);
        syncCancelledDateVisibility();
        window.SindGSearchableSelect?.refreshAll();
    }

    function queryParams() {
        const params = new URLSearchParams();
        const allowed = visibleFilterIds();
        const map = {
            report: 'filterReport',
            dimension: 'filterDimension',
            exercise_year: 'filterYear',
            contribution_type_id: 'filterType',
            status: 'filterStatus',
            company_id: 'filterCompany',
            due_from: 'filterDueFrom',
            due_to: 'filterDueTo',
            paid_from: 'filterPaidFrom',
            paid_to: 'filterPaidTo',
            city_id: 'filterCity',
            accountant_city: 'filterAccountantCity',
            regime_id: 'filterRegime',
            company_size_id: 'filterSize',
            accountant_id: 'filterAccountant',
            registration_status: 'filterRegistrationStatus',
            status_repis: 'filterRepis',
            direct_mail_enabled: 'filterDirectMail',
            registered_from: 'filterRegisteredFrom',
            registered_to: 'filterRegisteredTo',
            cancelled_from: 'filterCancelledFrom',
            cancelled_to: 'filterCancelledTo',
            payment_mode: 'filterPaymentMode',
            open_mode: 'filterOpenMode',
            company_order: 'filterCompanyOrder',
        };

        Object.entries(map).forEach(([key, id]) => {
            if (!allowed.has(id)) return;
            const element = document.getElementById(id);
            const value = element ? element.value : '';
            if (value !== '') params.set(key, value);
        });

        if (allowed.has('filterActivity')) {
            const el = document.getElementById('filterActivity');
            if (el) {
                Array.from(el.selectedOptions).forEach((opt) => {
                    if (opt.value !== '') params.append('activity_id[]', opt.value);
                });
            }
        }

        return params;
    }

    function updateFilterSummary() {
        const container = document.getElementById('filterSummary');
        if (!container) return;

        const labels = {
            filterReport: 'Relatório',
            filterYear: 'Exercício',
            filterType: 'Tipo',
            filterStatus: 'Status',
            filterDimension: 'Modelo do resumo',
            filterPaymentMode: 'Pagas',
            filterOpenMode: 'Em aberto',
            filterCompanyOrder: 'Modelo da listagem',
            filterCompany: 'Contribuinte',
            filterDueFrom: 'Vencimento de',
            filterDueTo: 'Vencimento até',
            filterPaidFrom: 'Pagamento de',
            filterPaidTo: 'Pagamento até',
            filterCity: 'Cidade do contribuinte',
            filterAccountantCity: 'Cidade do escritório',
            filterActivity: 'CNAE',
            filterRegime: 'Regime',
            filterSize: 'Porte',
            filterAccountant: 'Escritório',
            filterRegistrationStatus: 'Status cadastro',
            filterRepis: 'REPIS',
            filterDirectMail: 'Mala direta',
            filterRegisteredFrom: 'Cadastro de',
            filterRegisteredTo: 'Cadastro até',
            filterCancelledFrom: 'Cancelado de',
            filterCancelledTo: 'Cancelado até',
        };
        const defaults = {
            filterReport: '',
            filterDimension: 'type',
            filterPaymentMode: 'analytic',
            filterOpenMode: 'analytic',
            filterCompanyOrder: 'alphabetic',
            filterRegistrationStatus: '1',
        };
        const chips = Object.entries(labels)
            .map(([id, label]) => {
                const element = document.getElementById(id);
                if (!element) return '';
                if (!visibleFilterIds().has(id)) return '';
                if (id === 'filterActivity') {
                    const selected = Array.from(element.selectedOptions).map((o) => o.text).filter(Boolean);
                    if (selected.length === 0) return '';
                    return `<span class="badge bg-orange-lt text-orange">${escapeHtml(label)}: ${escapeHtml(selected.join(', '))}</span>`;
                }
                const value = element.value || '';
                if (value === '' || value === defaults[id]) return '';
                const text = element.tagName === 'SELECT'
                    ? (element.options[element.selectedIndex]?.text || value)
                    : value;
                return `<span class="badge bg-orange-lt text-orange">${escapeHtml(label)}: ${escapeHtml(text)}</span>`;
            })
            .filter(Boolean);

        container.innerHTML = chips.length ? chips.join('') : '<span class="text-muted small">Sem filtros avançados aplicados.</span>';
    }

    function apiUrl(path) {
        const params = queryParams();
        const separator = path.includes('?') ? '&' : '?';
        return params.toString() ? `${path}${separator}${params.toString()}` : path;
    }

    function reportLabel(report = activeReport()) {
        const select = document.getElementById('filterReport');
        const option = Array.from(select?.options || []).find((item) => item.value === report);
        return option?.textContent?.trim() || 'Relatório';
    }

    function syncResultView(report = activeReport()) {
        const cadastralReports = ['company_summary', 'contribuintes', 'escritorios', 'master_data', 'repis_protocols'];
        const cadastral = cadastralReports.includes(report);
        document.getElementById('tab-financeiro').hidden = cadastral;
        document.getElementById('tab-cadastral').hidden = !cadastral;
        const title = document.getElementById('reportsResultTitle');
        if (title) title.textContent = reportLabel(report);
    }

    function setResultHint(message, tone = 'muted') {
        const hint = document.getElementById('reportsResultHint');
        if (!hint) return;
        hint.className = tone === 'warning' ? 'text-warning small' : 'text-muted small';
        hint.textContent = message;
    }

    function setHead(targetId, columns, options = {}) {
        const thead = document.getElementById(targetId);
        const table = thead.closest('table');
        if (options.sortable === false) {
            table.dataset.sindgSort = 'false';
        } else {
            delete table.dataset.sindgSort;
        }
        thead.innerHTML = `<tr>${columns.map((column) => `<th>${escapeHtml(column)}</th>`).join('')}</tr>`;
        window.SindGTablePager?.init(table)?.reinitSort();
    }

    function setRows(targetId, rows, renderer, colspan) {
        const body = document.getElementById(targetId);

        if (!rows.length) {
            body.innerHTML = `<tr><td colspan="${colspan}" class="text-muted">Nenhum registro encontrado.</td></tr>`;
            return;
        }

        body.innerHTML = rows.map(renderer).join('');
        window.SindGCopy?.refresh(body);
        applyResponsiveColumns(body.closest('table'));
    }

    function applyResponsiveColumns(table) {
        if (!table) return;
        const alwaysVisible = /contribuinte|agrupamento|dimens[aã]o|descri[cç][aã]o|escrit[oó]rio|valor l[ií]quido|valor recebido|saldo|valor vencido|status|pagamento|vencimento/i;
        const mediumPriority = /tipo|exerc[ií]cio|cidade|contato|cadastro|boletos|total/i;
        Array.from(table.querySelectorAll('thead th')).forEach((th, index) => {
            const label = th.textContent.trim();
            const className = alwaysVisible.test(label) ? '' : (mediumPriority.test(label) ? 'd-none-until-800' : 'd-none-until-1000');
            if (!className) return;
            th.classList.add(className);
            table.querySelectorAll('tbody tr:not([data-group-row])').forEach((row) => row.cells[index]?.classList.add(className));
            table.querySelectorAll('tfoot tr').forEach((row) => row.cells[index]?.classList.add(className));
        });
    }

    function setCards(cards) {
        document.querySelectorAll('[data-card]').forEach((element) => {
            element.textContent = String(cards[element.dataset.card] ?? 0);
        });
        document.querySelectorAll('[data-card-money]').forEach((element) => {
            element.textContent = money(cards[element.dataset.cardMoney] ?? 0);
        });
    }

    function showReportIdle(report = activeReport()) {
        syncResultView(report);
        setResultHint('Escolha os filtros e clique em Gerar para carregar o relatório.');
        clearPaymentsExtras();
        setCards({});
        document.getElementById('financialHead').innerHTML = '<tr><th>Relatório</th></tr>';
        document.getElementById('financialBody').innerHTML = '<tr><td class="text-muted">Escolha os filtros e clique em Gerar para carregar o relatório.</td></tr>';
        document.getElementById('financialFoot').innerHTML = '';
        document.getElementById('cadastralHead').innerHTML = '<tr><th>Relatório</th></tr>';
        document.getElementById('cadastralBody').innerHTML = '<tr><td class="text-muted">Escolha os filtros e clique em Gerar para carregar o relatório.</td></tr>';
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function renderFinancial(payload) {
        setCards(payload.cards || {});
        setHead('financialHead', ['Contribuinte', 'Tipo', 'Exercício', 'Vencimento', 'Original', 'Pago', 'Saldo', 'Status', 'Protocolo']);
        setRows('financialBody', payload.rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td data-sort-value="${escapeHtml(row.due_date || '')}">${dateLabel(row.due_date)}</td>
                <td data-sort-value="${Number(row.amount_original) || 0}">${money(row.amount_original)}</td>
                <td data-sort-value="${Number(row.amount_paid) || 0}">${money(row.amount_paid)}</td>
                <td data-sort-value="${Number(row.balance_amount) || 0}">${money(row.balance_amount)}</td>
                <td>${statusLabel(row.status)}</td>
                <td>${escapeHtml(row.protocol)}</td>
            </tr>
        `, 9);
    }

    function renderPayments(payload) {
        setCards(payload.cards || {});
        const mode = payload?.mode || 'analytic';
        const rows = payload?.rows || [];
        const foot = document.getElementById('financialFoot');
        const mainTable = document.querySelector('#tab-financeiro .sindg-table-card table');
        const monthlyDiv = document.getElementById('financialMonthly');

        mainTable?.classList.remove('d-none');
        monthlyDiv?.classList.add('d-none');

        if (mode === 'month') {
            mainTable?.classList.add('d-none');
            monthlyDiv.classList.remove('d-none');
            monthlyDiv.innerHTML = rows.length
                ? renderPaymentsMonthly(rows)
                : '<p class="text-muted py-3 text-center">Nenhum registro encontrado.</p>';
            document.getElementById('paymentsTotalsBar')?.classList.add('d-none');
            document.getElementById('indicatorsCard')?.classList.remove('d-none');
            const monthSummary = document.getElementById('paymentsMonthSummary');
            if (monthSummary) {
                monthSummary.classList.remove('d-none');
                if (rows.length) { renderMonthSummary(rows); }
            }
            return;
        }

        if (mode !== 'analytic') {
            setHead('financialHead', ['Agrupamento', 'Boletos', 'Contribuintes', 'Valor recebido']);
            setRows('financialBody', rows, (row) => `
                <tr>
                    <td><strong>${escapeHtml(row.label || '-')}</strong></td>
                    <td>${escapeHtml(row.boletos_total || 0)}</td>
                    <td>${escapeHtml(row.contribuintes_total || 0)}</td>
                    <td data-sort-value="${Number(row.valor_recebido) || 0}">${money(row.valor_recebido)}</td>
                </tr>
            `, 4);
            if (rows.length) {
                const totalBoletos = rows.reduce((s, r) => s + Number(r.boletos_total || 0), 0);
                const totalContrib = rows.reduce((s, r) => s + Number(r.contribuintes_total || 0), 0);
                const totalValor = rows.reduce((s, r) => s + Number(r.valor_recebido || 0), 0);
                foot.innerHTML = `<tr class="fw-bold table-active"><td>Total Geral</td><td>${totalBoletos}</td><td>${totalContrib}</td><td>${money(totalValor)}</td></tr>`;
                applyResponsiveColumns(mainTable);
            }
            renderPaymentsTotals(payload.totals);
            return;
        }

        const hasSitcsSplit = rows.some((row) => Number(row.sitcs_net_credit_amount || 0) > 0 || Number(row.sitcs_distribution_amount || 0) > 0);
        setHead('financialHead', hasSitcsSplit
            ? ['Contribuinte', 'Tipo', 'Pagamento', 'Valor pago', 'Valor do sindicato', 'Repasse SITCS', 'Origem', 'Status', 'Nosso Nº / Protocolo']
            : ['Contribuinte', 'Tipo', 'Pagamento', 'Valor pago', 'Origem', 'Status', 'Nosso Nº / Protocolo']
        );
        setRows('financialBody', rows, (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td data-sort-value="${escapeHtml(row.paid_at || '')}">${dateLabel(row.paid_at)}</td>
                <td data-sort-value="${Number(row.amount_paid) || 0}">${money(row.amount_paid)}</td>
                ${hasSitcsSplit ? `<td data-sort-value="${Number(row.sitcs_net_credit_amount) || 0}">${Number(row.sitcs_net_credit_amount || 0) > 0 ? money(row.sitcs_net_credit_amount) : '-'}</td>` : ''}
                ${hasSitcsSplit ? `<td data-sort-value="${Number(row.sitcs_distribution_amount) || 0}">${Number(row.sitcs_distribution_amount || 0) > 0 ? money(row.sitcs_distribution_amount) : '-'}</td>` : ''}
                <td>${escapeHtml(row.payment_source || '-')}</td>
                <td>${statusLabel(row.status)}</td>
                <td data-sort-value="${escapeHtml(row.nosso_numero || row.protocol || '')}">${escapeHtml(row.nosso_numero || row.protocol || '-')}</td>
            </tr>
        `, hasSitcsSplit ? 9 : 7);
        foot.innerHTML = '';
        renderPaymentsTotals(payload.totals);
    }

    function renderPaymentsTotals(totals) {
        const bar = document.getElementById('paymentsTotalsBar');
        if (!bar) {
            return;
        }
        if (!totals) {
            bar.classList.add('d-none');
            document.getElementById('paymentsMonthSummary')?.classList.add('d-none');
            if (!showReportGeneralIndicators) {
                document.getElementById('indicatorsCard')?.classList.add('d-none');
            }
            return;
        }
        document.getElementById('indicatorsCard')?.classList.remove('d-none');
        document.getElementById('ptPagantes').textContent = Number(totals.contribuintes_total || 0);
        document.getElementById('ptOriginal').textContent = money(totals.valor_original);
        document.getElementById('ptJuros').textContent = money(totals.juros_mora_total);
        document.getElementById('ptDiscount').textContent = money(totals.discount_total);
        document.getElementById('ptLiquido').textContent = money(totals.valor_liquido);
        const sitcsRepasse = Number(totals.sitcs_repasse_total || 0);
        const tarifa = Number(totals.custo_tarifa_total || 0);
        document.getElementById('ptSitcsRepasse').textContent = money(sitcsRepasse);
        document.getElementById('ptTarifa').textContent = money(tarifa);
        document.getElementById('ptSitcsRepasseCard').classList.toggle('d-none', sitcsRepasse <= 0);
        document.getElementById('ptTarifaCard').classList.toggle('d-none', tarifa <= 0);
        bar.classList.remove('d-none');
    }

    function clearPaymentsExtras() {
        document.getElementById('paymentsTotalsBar')?.classList.add('d-none');
        document.getElementById('paymentsMonthSummary')?.classList.add('d-none');
        if (!showReportGeneralIndicators) {
            document.getElementById('indicatorsCard')?.classList.add('d-none');
        }
        document.getElementById('ptSitcsRepasseCard')?.classList.add('d-none');
        document.getElementById('ptTarifaCard')?.classList.add('d-none');
        document.getElementById('financialFoot').innerHTML = '';
        document.getElementById('financialMonthly')?.classList.add('d-none');
        document.querySelector('#tab-financeiro .sindg-table-card table')?.classList.remove('d-none');
    }

    function renderOpen(payload) {
        const mode = payload?.mode || 'analytic';
        const rows = payload?.rows || [];
        if (mode !== 'analytic') {
            setHead('financialHead', ['Agrupamento', 'Boletos', 'Contribuintes', 'Em aberto', 'Vencido']);
            setRows('financialBody', rows, (row) => `
                <tr>
                    <td><strong>${escapeHtml(row.label || '-')}</strong></td>
                    <td>${escapeHtml(row.boletos_total || 0)}</td>
                    <td>${escapeHtml(row.contribuintes_total || 0)}</td>
                    <td data-sort-value="${Number(row.valor_em_aberto) || 0}">${money(row.valor_em_aberto)}</td>
                    <td data-sort-value="${Number(row.valor_vencido) || 0}">${money(row.valor_vencido)}</td>
                </tr>
            `, 5);
            return;
        }

        setHead('financialHead', ['Contribuinte', 'Tipo', 'Exercício', 'Vencimento', 'Original', 'Pago', 'Saldo', 'Status', 'Protocolo']);
        setRows('financialBody', rows, (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td data-sort-value="${escapeHtml(row.due_date || '')}">${dateLabel(row.due_date)}</td>
                <td data-sort-value="${Number(row.amount_original) || 0}">${money(row.amount_original)}</td>
                <td data-sort-value="${Number(row.amount_paid) || 0}">${money(row.amount_paid)}</td>
                <td data-sort-value="${Number(row.balance_amount) || 0}">${money(row.balance_amount)}</td>
                <td>${statusLabel(row.status)}</td>
                <td>${escapeHtml(row.protocol)}</td>
            </tr>
        `, 9);
    }

    function renderOverdue(rows) {
        setHead('financialHead', ['Contribuinte', 'Tipos', 'Boletos vencidos', 'Vencimento mais antigo', 'Valor vencido']);
        setRows('financialBody', rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.tipos)}</td>
                <td>${escapeHtml(row.boletos_vencidos)}</td>
                <td data-sort-value="${escapeHtml(row.vencimento_mais_antigo || '')}">${dateLabel(row.vencimento_mais_antigo)}</td>
                <td data-sort-value="${Number(row.valor_vencido) || 0}">${money(row.valor_vencido)}</td>
            </tr>
        `, 5);
    }

    function renderDimension(payload) {
        if ((payload?.dimension || '') === 'type') {
            setHead('financialHead', ['Descrição', 'Ano', 'Nro Emp.', 'Emp. pagas', 'Líquido', 'Recebido']);
            setRows('financialBody', payload.rows || [], (row) => `
                <tr>
                    <td><strong>${escapeHtml(row.label)}</strong></td>
                    <td>${escapeHtml(row.exercise_year || '-')}</td>
                    <td>${escapeHtml(row.contribuintes_total || 0)}</td>
                    <td>${escapeHtml(row.contribuintes_pagos || 0)}</td>
                    <td data-sort-value="${Number(row.valor_liquido) || 0}">${money(row.valor_liquido)}</td>
                    <td data-sort-value="${Number(row.valor_recebido) || 0}">${money(row.valor_recebido)}</td>
                </tr>
            `, 6);
            return;
        }

        setHead('financialHead', ['Dimensão', 'Emitidos', 'Pagos', 'Vencidos', 'Previsto', 'Recebido', 'Em aberto']);
        setRows('financialBody', payload.rows || [], (row) => `
            <tr>
                <td><strong>${escapeHtml(row.label)}</strong></td>
                <td>${escapeHtml(row.boletos_emitidos)}</td>
                <td>${escapeHtml(row.boletos_pagos)}</td>
                <td>${escapeHtml(row.boletos_vencidos)}</td>
                <td data-sort-value="${Number(row.valor_previsto) || 0}">${money(row.valor_previsto)}</td>
                <td data-sort-value="${Number(row.valor_recebido) || 0}">${money(row.valor_recebido)}</td>
                <td data-sort-value="${Number(row.valor_em_aberto) || 0}">${money(row.valor_em_aberto)}</td>
            </tr>
        `, 7);
    }

    function renderCompanySummary(payload) {
        const rows = payload?.rows || [];
        setHead('cadastralHead', ['Agrupamento', 'Total', 'Ativos', 'Inativos', 'REPIS', 'Mala direta', 'Com e-mail', 'Sem e-mail']);
        setRows('cadastralBody', rows, (row) => `
            <tr>
                <td><strong>${escapeHtml(row.label || '-')}</strong></td>
                <td>${escapeHtml(row.total || 0)}</td>
                <td>${escapeHtml(row.active || 0)}</td>
                <td>${escapeHtml(row.inactive || 0)}</td>
                <td>${escapeHtml(row.repis || 0)}</td>
                <td>${escapeHtml(row.direct_mail || 0)}</td>
                <td>${escapeHtml(row.with_email ?? 0)}</td>
                <td>${escapeHtml(row.without_email ?? 0)}</td>
            </tr>
        `, 8);
    }

    function contribuinteCityLabel(row) {
        const city = String(row?.city_name || '').trim();
        const uf   = String(row?.city_uf   || '').trim();
        if (!city) { return 'Sem cidade'; }
        return uf ? `${city}/${uf}` : city;
    }

    function renderContribuintes(rows) {
        const isCancelled = document.getElementById('filterCompanyOrder')?.value === 'cancelled';
        if (isCancelled) {
            setHead('cadastralHead', ['Contribuinte', 'Escritório', 'Cancelado em', 'Motivo', 'Observações']);
            setRows('cadastralBody', rows || [], (row) => `
                <tr>
                    <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                    <td>${escapeHtml(row.accountant_name || '-')}</td>
                    <td data-sort-value="${escapeHtml(row.cancelled_at || '')}">${dateLabel(row.cancelled_at)}</td>
                    <td>${escapeHtml(row.cancellation_reason || '-')}</td>
                    <td>${escapeHtml(row.notes || '-')}</td>
                </tr>
            `, 5);
            return;
        }

        setHead('cadastralHead', ['Contribuinte', 'Cidade', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Contato', 'Cadastro'], {sortable: false});
        const body = document.getElementById('cadastralBody');
        const displayRows = rows || [];
        const companyOrder = document.getElementById('filterCompanyOrder')?.value || '';
        const groupByCity = ['city', 'city_activity', 'city_accountant'].includes(companyOrder);

        if (!displayRows.length) {
            body.innerHTML = '<tr><td colspan="8" class="text-muted">Nenhum registro encontrado.</td></tr>';
            return;
        }

        let previousCity = '';
        body.innerHTML = displayRows.map((row) => {
            const city  = contribuinteCityLabel(row);
            const group = groupByCity && city !== previousCity
                ? `<tr class="reports-city-group-row" data-group-row="1"><td colspan="8">${escapeHtml(city)}</td></tr>`
                : '';
            previousCity = city;
            return group + `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.city_name || '-')}/${escapeHtml(row.city_uf || '-')}</td>
                <td>${escapeHtml(row.cnae_code || '-')}</td>
                <td>${escapeHtml(row.regime_name || '-')}</td>
                <td>${escapeHtml(row.company_size_acronym || '-')}</td>
                <td>${escapeHtml(row.accountant_name || '-')}</td>
                <td data-sort-value="${escapeHtml(row.phone || '')}">${escapeHtml(row.phone || '-')}<div class="text-muted">${escapeHtml(row.email_1 || '')}</div></td>
                <td data-sort-value="${escapeHtml(row.registered_at || '')}">${dateLabel(row.registered_at)}</td>
            </tr>`;
        }).join('');

        window.SindGCopy?.refresh(body);
        window.SindGTablePager?.init(body.closest('table'))?.refresh();
        applyResponsiveColumns(body.closest('table'));
    }

    function renderEscritorios(rows) {
        setHead('cadastralHead', ['Escritório', 'Responsável', 'Cidade', 'UF', 'Contato', 'Contribuintes', 'REPIS'], {sortable: false});
        const body = document.getElementById('cadastralBody');
        const sortedRows = [...(rows || [])].sort((left, right) => {
            const cityCompare = accountantCityLabel(left).localeCompare(accountantCityLabel(right), 'pt-BR', {sensitivity: 'base'});
            return cityCompare || String(left.name || '').localeCompare(String(right.name || ''), 'pt-BR', {sensitivity: 'base'});
        });

        if (!sortedRows.length) {
            setRows('cadastralBody', [], () => '', 7);
            return;
        }

        let previousCity = '';
        body.innerHTML = sortedRows.map((row) => {
            const city = accountantCityLabel(row);
            const group = city !== previousCity
                ? `<tr class="reports-city-group-row" data-group-row="1"><td colspan="7">${escapeHtml(city)}</td></tr>`
                : '';
            previousCity = city;
            return group + `
            <tr>
                <td data-sort-value="${escapeHtml(row.name)}"><strong>${escapeHtml(row.name)}</strong></td>
                <td>${escapeHtml(row.responsible_name || '-')}</td>
                <td>${escapeHtml(row.city || '-')}</td>
                <td style="white-space: nowrap">${escapeHtml(row.uf || '-')}</td>
                <td data-sort-value="${escapeHtml(row.primary_phone || '')}">${escapeHtml(row.primary_phone || '-')}<div class="text-muted">${escapeHtml(row.emails || '')}</div></td>
                <td>${escapeHtml(row.total_contribuintes || 0)}</td>
                <td>${escapeHtml(row.contribuintes_repis || 0)}</td>
            </tr>
            `;
        }).join('');
        window.SindGCopy?.refresh(body);
        window.SindGTablePager?.init(body.closest('table'))?.refresh();
        applyResponsiveColumns(body.closest('table'));
    }

    function accountantCityLabel(row) {
        const grouped = String(row?.city_group || '').trim();
        if (grouped) return grouped;

        const city = String(row?.city || '').trim();
        const uf = String(row?.uf || '').trim();
        if (!city) return 'Sem cidade';

        return uf ? `${city}/${uf}` : city;
    }

    function renderMasterData(data) {
        const rows = [
            ['Cidades', data.cities],
            ['CNAEs', data.activities],
            ['Regimes', data.regimes],
            ['Portes', data.company_sizes],
            ['Tipos de Contribuição', data.contribution_types],
            ['Contas Bancárias', data.bank_accounts],
        ];
        setHead('cadastralHead', ['Cadastro', 'Total', 'Ativos', 'Inativos']);
        setRows('cadastralBody', rows, ([label, item]) => `
            <tr>
                <td><strong>${escapeHtml(label)}</strong></td>
                <td>${escapeHtml(item?.total || 0)}</td>
                <td>${escapeHtml(item?.active || 0)}</td>
                <td>${escapeHtml(item?.inactive || 0)}</td>
            </tr>
        `, 4);
    }

    function renderRepisProtocols(rows) {
        const situationLabel = {approved: 'Aprovado', pending: 'Pendente', rejected: 'Indeferido', revoked: 'Revogado'};
        const situationBadge = (s) => {
            const cls = {approved: 'bg-success-lt', pending: 'bg-warning-lt', rejected: 'bg-danger-lt', revoked: 'bg-secondary-lt'}[s] || 'bg-secondary-lt';
            return `<span class="badge ${cls}">${escapeHtml(situationLabel[s] || s)}</span>`;
        };
        setHead('cadastralHead', ['Contribuinte', 'Exercício', 'Protocolo', 'Recebido em', 'Situação', 'Expedido em', 'Escritório', 'Origem']);
        setRows('cadastralBody', rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${row.protocol_number ? `<code>${escapeHtml(row.protocol_number)}</code>` : '<span class="text-muted">&mdash;</span>'}</td>
                <td data-sort-value="${escapeHtml(row.received_at || '')}">${dateLabel(row.received_at)}</td>
                <td>${situationBadge(row.situation)}</td>
                <td data-sort-value="${escapeHtml(row.issued_at || '')}">${dateLabel(row.issued_at)}</td>
                <td>${escapeHtml(row.accountant_name || '-')}</td>
                <td>${row.source === 'legacy' ? '<span class="badge bg-secondary-lt">SCVA</span>' : '<span class="badge bg-azure-lt">Manual</span>'}</td>
            </tr>
        `, 8);
    }

    function requestJson(path, callback, loadingMessage = 'Carregando relatório...') {
        const request = () => fetch(apiUrl(path), {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o relatório.');
                    return;
                }

                callback(payload.data);
            })
            .catch(() => showToast('Não foi possível carregar o relatório.'));

        if (window.SindGLoading) {
            return window.SindGLoading.withOverlay(request, loadingMessage, {delayMs: 260});
        }

        return request();
    }

    function loadReport() {
        syncVisibleFilters();
        updateFilterSummary();
        clearPaymentsExtras();
        const report = document.getElementById('filterReport').value;
        syncResultView(report);
        setResultHint('Resultado correspondente aos filtros exibidos acima.');

        if (report === 'payments') {
            return requestJson('/api/relatorios/payments/', renderPayments, 'Carregando contribuições pagas...');
        }

        if (report === 'open') {
            return requestJson('/api/relatorios/open/', renderOpen, 'Carregando contribuições em aberto...');
        }

        if (report === 'overdue') {
            return requestJson('/api/relatorios/overdue/', renderOverdue, 'Carregando vencidos...');
        }

        if (report === 'by_dimension') {
            return requestJson('/api/relatorios/by-dimension/', renderDimension, 'Carregando resumo...');
        }

        if (report === 'company_summary') {
            return requestJson('/api/relatorios/company-summary/', renderCompanySummary, 'Carregando resumo cadastral...');
        }

        if (report === 'contribuintes') {
            return requestJson('/api/relatorios/contribuintes/', renderContribuintes, 'Carregando contribuintes...');
        }

        if (report === 'escritorios') {
            return requestJson('/api/relatorios/escritorios/', renderEscritorios, 'Carregando escritórios...');
        }

        if (report === 'master_data') {
            return requestJson('/api/relatorios/master-data/', renderMasterData, 'Carregando cadastros base...');
        }

        if (report === 'repis_protocols') {
            return requestJson('/api/relatorios/repis-protocols/', renderRepisProtocols, 'Carregando protocolos REPIS...');
        }

        return requestJson('/api/relatorios/financial/', renderFinancial, 'Carregando relatório financeiro...');
    }

    function loadFormData() {
        fetch('/api/relatorios/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar filtros.');
                    return;
                }

                const data = payload.data;
                fillSelect('filterYear', (data.years || []).map((year) => ({id: year, label: year})));
                fillSelect('filterType', data.contribution_types || []);
                fillSelect('filterCity', data.cities || []);
                fillSelect('filterAccountantCity', data.accountant_cities || []);
                fillSelect('filterCompany', data.companies || []);
                fillSelect('filterActivity', data.activities || []);
                fillSelect('filterRegime', data.regimes || []);
                fillSelect('filterSize', data.company_sizes || []);
                fillSelect('filterAccountant', data.accountants || []);

                const yearEl = document.getElementById('filterYear');
                if (yearEl && yearEl.value === '' && data.default_exercise_year) {
                    yearEl.value = String(data.default_exercise_year);
                }

                if (window.SindGSearchableSelect) {
                    [
                        ['filterYear', 'Buscar exercício'],
                        ['filterCompany', 'Buscar contribuinte'],
                        ['filterCity', 'Buscar cidade do contribuinte'],
                        ['filterAccountantCity', 'Buscar cidade do escritório'],
                        ['filterAccountant', 'Buscar escritório'],
                    ].forEach(([id, placeholder]) => {
                        window.SindGSearchableSelect.enhance(document.getElementById(id), {
                            placeholder,
                            emptyText: 'Nenhum resultado encontrado.',
                            allowClear: true,
                        });
                    });

                    window.SindGSearchableSelect.enhance(document.getElementById('filterActivity'), {
                        placeholder: 'Buscar CNAE',
                        emptyText: 'Nenhum resultado encontrado.',
                        allowClear: true,
                        multiple: true,
                    });
                }
                syncVisibleFilters();
                updateFilterSummary();
                showReportIdle(activeReport());
            })
            .catch(() => showToast('Não foi possível carregar filtros.'));
    }

    function clearFilters() {
        document.querySelectorAll('.reports-toolbar input, .reports-toolbar select, .reports-advanced-toolbar input, .reports-advanced-toolbar select').forEach((element) => {
            if (element.id === 'filterReport') {
                element.value = 'financial';
                return;
            }

            if (element.id === 'filterDimension') {
                element.value = 'type';
                return;
            }

            if (element.id === 'filterPaymentMode' || element.id === 'filterOpenMode') {
                element.value = 'analytic';
                return;
            }

            if (element.id === 'filterCompanyOrder') {
                element.value = 'alphabetic';
                return;
            }

            if (element.id === 'filterRegistrationStatus') {
                element.value = '1';
                return;
            }

            if (element.multiple) {
                Array.from(element.options).forEach((opt) => { opt.selected = false; });
                return;
            }

            element.value = '';
        });
        window.SindGSearchableSelect?.refreshAll();
        syncVisibleFilters();
        updateFilterSummary();
        showReportIdle(activeReport());
    }

    function markReportFiltersChanged() {
        syncVisibleFilters();
        updateFilterSummary();
        showReportIdle(activeReport());
        setResultHint('Filtros alterados; clique em Gerar para atualizar o resultado.', 'warning');
    }

    function exportCurrentReport() {
        if (!canExportReports) {
            showToast('Seu perfil não possui permissão de exportação.');
            return;
        }

        const params = queryParams();
        params.set('report', document.getElementById('filterReport').value);
        window.location.href = `/api/relatorios/export/?${params.toString()}`;
    }

    function printCurrentReport() {
        if (!canExportReports) {
            showToast('Seu perfil não possui permissão de impressão.');
            return;
        }

        const params = queryParams();
        const report = document.getElementById('filterReport').value;
        params.set('report', report);

        const cadastralReports = ['company_summary', 'contribuintes', 'escritorios', 'master_data', 'repis_protocols'];
        const table = document.querySelector(cadastralReports.includes(report)
            ? '#tab-cadastral table[data-sindg-paginated]'
            : '#tab-financeiro table[data-sindg-paginated]');
        const datasetSort = table?.dataset?.sortCol
            ? {
                colIndex: table.dataset.sortCol,
                direction: table.dataset.sortDir || 'asc',
                header: table.dataset.sortColName || '',
            }
            : null;
        const sortState = datasetSort || (table ? window.SindGTablePager?.init(table)?.getSortState?.() : null);
        const sortedTh = sortState ? null : table?.querySelector('th[data-sort-dir]');
        if (sortState) {
            params.set('sort_col_index', String(sortState.colIndex));
            params.set('sort_col_name', sortState.header);
            params.set('sort_dir', sortState.direction);
        } else if (sortedTh) {
            params.set('sort_col_index', String(sortedTh.cellIndex));
            params.set('sort_col_name', sortedTh.textContent.trim());
            params.set('sort_dir', sortedTh.dataset.sortDir);
        }

        window.open(`/app/relatorios/imprimir/?${params.toString()}`, '_blank', 'noopener');
    }

    document.getElementById('applyFiltersButton').addEventListener('click', (event) => {
        const button = event.currentTarget;
        if (window.SindGLoading) {
            window.SindGLoading.withButton(button, loadReport);
            return;
        }

        loadReport();
    });
    document.getElementById('clearFiltersButton').addEventListener('click', clearFilters);
    document.querySelectorAll('.reports-toolbar, .reports-advanced-toolbar').forEach((container) => {
        container.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement || event.target instanceof HTMLSelectElement) {
                markReportFiltersChanged();
            }
        });
    });
    document.getElementById('advancedFilters')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Ocultar filtros';
    });
    document.getElementById('advancedFilters')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Filtros avançados';
    });
    document.getElementById('reportsIndicatorsCollapse')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleIndicatorsButton').textContent = 'Ocultar indicadores';
    });
    document.getElementById('reportsIndicatorsCollapse')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleIndicatorsButton').textContent = 'Mostrar indicadores';
    });
    document.getElementById('exportButton')?.addEventListener('click', exportCurrentReport);
    document.getElementById('printButton')?.addEventListener('click', printCurrentReport);

    loadFormData();
</script>
