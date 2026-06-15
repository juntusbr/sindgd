<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];

if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}

$canExportReports = in_array('tenant.relatorios.export', is_array($permissions) ? $permissions : [], true);
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .reports-toolbar {
        display: grid;
        grid-template-columns: repeat(5, minmax(130px, 1fr));
        gap: .75rem;
        align-items: end;
    }

    .reports-advanced-toolbar {
        border-top: 1px solid var(--tblr-border-color);
        display: grid;
        grid-template-columns: repeat(4, minmax(130px, 1fr));
        gap: .75rem;
        margin-top: 1rem;
        padding-top: 1rem;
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

    @media (max-width: 1200px) {
        .reports-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .reports-advanced-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 768px) {
        .reports-toolbar,
        .reports-advanced-toolbar {
            grid-template-columns: 1fr;
        }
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
                <div class="reports-toolbar">
                    <div>
                        <label class="form-label" for="filterReport">Relatório</label>
                        <select class="form-select" id="filterReport">
                            <option value="financial">Extrato financeiro</option>
                            <option value="payments">Contribuições pagas</option>
                            <option value="open">Contribuições em aberto</option>
                            <option value="overdue">Inadimplência</option>
                            <option value="by_dimension">Resumos / Consolidação</option>
                            <option value="contribuintes">Contribuintes</option>
                            <option value="escritorios">Escritórios</option>
                            <option value="master_data">Cadastros Base</option>
                            <option value="repis_protocols">Protocolos REPIS</option>
                        </select>
                    </div>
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
                    <div class="reports-advanced-toolbar">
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
                            <label class="form-label" for="filterCompany">Contribuinte ID</label>
                            <input class="form-control" id="filterCompany" type="number" min="1" placeholder="Opcional">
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
                        <div>
                            <label class="form-label" for="filterCity">Cidade</label>
                            <select class="form-select" id="filterCity"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterActivity">CNAE</label>
                            <select class="form-select" id="filterActivity"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRegime">Regime</label>
                            <select class="form-select" id="filterRegime"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterSize">Porte</label>
                            <select class="form-select" id="filterSize"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterAccountant">Escritório</label>
                            <select class="form-select" id="filterAccountant"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRegistrationStatus">Status cadastro</label>
                            <select class="form-select" id="filterRegistrationStatus">
                                <option value="">Todos</option>
                                <option value="1">Ativo</option>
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

        <div class="row row-cards mb-3" id="cardsArea">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Emitidos</div><div class="reports-card-value" data-card="boletos_emitidos">0</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Pagos</div><div class="reports-card-value" data-card="boletos_pagos">0</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Previsto</div><div class="reports-card-value" data-card-money="valor_previsto">R$ 0,00</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Recebido</div><div class="reports-card-value" data-card-money="valor_recebido">R$ 0,00</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Em aberto</div><div class="reports-card-value" data-card-money="valor_em_aberto">R$ 0,00</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Vencido</div><div class="reports-card-value" data-card-money="valor_vencido">R$ 0,00</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Inadimplência</div><div class="reports-card-value"><span data-card="taxa_inadimplencia">0</span>%</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Cancelados</div><div class="reports-card-value" data-card="boletos_cancelados">0</div></div></div></div>
        </div>

        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs">
                    <li class="nav-item"><a href="#tab-financeiro" class="nav-link active" data-bs-toggle="tab">Financeiro</a></li>
                    <li class="nav-item"><a href="#tab-cadastral" class="nav-link" data-bs-toggle="tab">Cadastral</a></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane active show" id="tab-financeiro">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead id="financialHead"></thead>
                                <tbody id="financialBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-cadastral">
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
    const moneyFormatter = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});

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

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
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
            `<option value="${escapeHtml(row.id)}">${escapeHtml(row.label)}</option>`
        )).join('');
    }

    function queryParams() {
        const params = new URLSearchParams();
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
            activity_id: 'filterActivity',
            regime_id: 'filterRegime',
            company_size_id: 'filterSize',
            accountant_id: 'filterAccountant',
            registration_status: 'filterRegistrationStatus',
            status_repis: 'filterRepis',
            direct_mail_enabled: 'filterDirectMail',
            registered_from: 'filterRegisteredFrom',
            registered_to: 'filterRegisteredTo',
            payment_mode: 'filterPaymentMode',
            open_mode: 'filterOpenMode',
            company_order: 'filterCompanyOrder',
        };

        Object.entries(map).forEach(([key, id]) => {
            const element = document.getElementById(id);
            const value = element ? element.value : '';
            if (value !== '') params.set(key, value);
        });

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
            filterCompany: 'Contribuinte ID',
            filterDueFrom: 'Vencimento de',
            filterDueTo: 'Vencimento até',
            filterPaidFrom: 'Pagamento de',
            filterPaidTo: 'Pagamento até',
            filterCity: 'Cidade',
            filterActivity: 'CNAE',
            filterRegime: 'Regime',
            filterSize: 'Porte',
            filterAccountant: 'Escritório',
            filterRegistrationStatus: 'Status cadastro',
            filterRepis: 'REPIS',
            filterDirectMail: 'Mala direta',
            filterRegisteredFrom: 'Cadastro de',
            filterRegisteredTo: 'Cadastro até',
        };
        const defaults = {
            filterReport: '',
            filterDimension: 'type',
            filterPaymentMode: 'analytic',
            filterOpenMode: 'analytic',
            filterCompanyOrder: 'alphabetic',
        };
        const chips = Object.entries(labels)
            .map(([id, label]) => {
                const element = document.getElementById(id);
                if (!element) return '';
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

    function setHead(targetId, columns) {
        const thead = document.getElementById(targetId);
        thead.innerHTML = `<tr>${columns.map((column) => `<th>${escapeHtml(column)}</th>`).join('')}</tr>`;
        window.SindGTablePager?.init(thead.closest('table'))?.reinitSort();
    }

    function setRows(targetId, rows, renderer, colspan) {
        const body = document.getElementById(targetId);

        if (!rows.length) {
            body.innerHTML = `<tr><td colspan="${colspan}" class="text-muted">Nenhum registro encontrado.</td></tr>`;
            return;
        }

        body.innerHTML = rows.map(renderer).join('');
        window.SindGCopy?.refresh(body);
    }

    function setCards(cards) {
        document.querySelectorAll('[data-card]').forEach((element) => {
            element.textContent = String(cards[element.dataset.card] ?? 0);
        });
        document.querySelectorAll('[data-card-money]').forEach((element) => {
            element.textContent = money(cards[element.dataset.cardMoney] ?? 0);
        });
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
        const mode = payload?.mode || 'analytic';
        const rows = payload?.rows || [];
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
            return;
        }

        setHead('financialHead', ['Contribuinte', 'Tipo', 'Pagamento', 'Valor pago', 'Origem', 'Status', 'Protocolo']);
        setRows('financialBody', rows, (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td data-sort-value="${escapeHtml(row.paid_at || '')}">${dateLabel(row.paid_at)}</td>
                <td data-sort-value="${Number(row.amount_paid) || 0}">${money(row.amount_paid)}</td>
                <td>${escapeHtml(row.payment_source || '-')}</td>
                <td>${statusLabel(row.status)}</td>
                <td>${escapeHtml(row.protocol)}</td>
            </tr>
        `, 7);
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
            setHead('financialHead', ['Descrição', 'Ano', 'Nro Emp.', 'Líquido', 'Recebido']);
            setRows('financialBody', payload.rows || [], (row) => `
                <tr>
                    <td><strong>${escapeHtml(row.label)}</strong></td>
                    <td>${escapeHtml(row.exercise_year || '-')}</td>
                    <td>${escapeHtml(row.contribuintes_total || 0)}</td>
                    <td data-sort-value="${Number(row.valor_liquido) || 0}">${money(row.valor_liquido)}</td>
                    <td data-sort-value="${Number(row.valor_recebido) || 0}">${money(row.valor_recebido)}</td>
                </tr>
            `, 5);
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

    function renderContribuintes(rows) {
        setHead('cadastralHead', ['Contribuinte', 'Cidade', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Contato', 'Cadastro', 'Mala direta', 'Status']);
        setRows('cadastralBody', rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.city_name || '-')}/${escapeHtml(row.city_uf || '-')}</td>
                <td>${escapeHtml(row.cnae_code || '-')}</td>
                <td>${escapeHtml(row.regime_name || '-')}</td>
                <td>${escapeHtml(row.company_size_acronym || '-')}</td>
                <td>${escapeHtml(row.accountant_name || '-')}</td>
                <td data-sort-value="${escapeHtml(row.phone || '')}">${escapeHtml(row.phone || '-')}<div class="text-muted">${escapeHtml(row.email_1 || '')}</div></td>
                <td data-sort-value="${escapeHtml(row.registered_at || '')}">${dateLabel(row.registered_at)}</td>
                <td>${yesNo(row.direct_mail_enabled)}</td>
                <td>${statusLabel(row.status)}</td>
            </tr>
        `, 10);
    }

    function renderEscritorios(rows) {
        setHead('cadastralHead', ['Escritório', 'CRC', 'Responsável', 'Cidade', 'Contato', 'Contribuintes', 'REPIS', 'Status']);
        setRows('cadastralBody', rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.name)}"><strong>${escapeHtml(row.name)}</strong><div class="text-muted">${documentInline(row.document, row.document_type ? (row.document_type === 'cpf' ? 'CPF' : 'CNPJ') : '')}</div></td>
                <td data-sort-value="${escapeHtml(row.crc_number || '')}">${escapeHtml(row.crc_number || '-')}<div class="text-muted">${escapeHtml(row.crc_status || '')}</div></td>
                <td>${escapeHtml(row.responsible_name || '-')}</td>
                <td>${escapeHtml(row.city || '-')}/${escapeHtml(row.uf || '-')}</td>
                <td data-sort-value="${escapeHtml(row.primary_phone || '')}">${escapeHtml(row.primary_phone || '-')}<div class="text-muted">${escapeHtml(row.primary_email || '')}</div></td>
                <td>${escapeHtml(row.total_contribuintes || 0)}</td>
                <td>${escapeHtml(row.contribuintes_repis || 0)}</td>
                <td>${statusLabel(row.status)}</td>
            </tr>
        `, 8);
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
        setHead('cadastralHead', ['Contribuinte', 'Exercício', 'Cidade', 'CNAE', 'Escritório', 'Status', 'Protocolo/Hash', 'Validado em']);
        setRows('cadastralBody', rows || [], (row) => `
            <tr>
                <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${escapeHtml(row.city_name || '-')}/${escapeHtml(row.city_uf || '-')}</td>
                <td>${escapeHtml(row.cnae_code || '-')}</td>
                <td>${escapeHtml(row.accountant_name || '-')}</td>
                <td>${escapeHtml(row.status || '-')}</td>
                <td><code>${escapeHtml(row.authorization_hash || '-')}</code></td>
                <td data-sort-value="${escapeHtml(row.validated_at || '')}">${escapeHtml(row.validated_at || '-')}</td>
            </tr>
        `, 8);
    }

    function requestJson(path, callback) {
        return fetch(apiUrl(path), {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o relatório.');
                    return;
                }

                callback(payload.data);
            })
            .catch(() => showToast('Não foi possível carregar o relatório.'));
    }

    function loadReport() {
        updateFilterSummary();
        const report = document.getElementById('filterReport').value;

        if (report === 'payments') {
            requestJson('/api/relatorios/payments/', renderPayments);
            return;
        }

        if (report === 'open') {
            requestJson('/api/relatorios/open/', renderOpen);
            return;
        }

        if (report === 'overdue') {
            requestJson('/api/relatorios/overdue/', renderOverdue);
            return;
        }

        if (report === 'by_dimension') {
            requestJson('/api/relatorios/by-dimension/', renderDimension);
            return;
        }

        if (report === 'contribuintes') {
            requestJson('/api/relatorios/contribuintes/', renderContribuintes);
            return;
        }

        if (report === 'escritorios') {
            requestJson('/api/relatorios/escritorios/', renderEscritorios);
            return;
        }

        if (report === 'master_data') {
            requestJson('/api/relatorios/master-data/', renderMasterData);
            return;
        }

        if (report === 'repis_protocols') {
            requestJson('/api/relatorios/repis-protocols/', renderRepisProtocols);
            return;
        }

        requestJson('/api/relatorios/financial/', renderFinancial);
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
                fillSelect('filterActivity', data.activities || []);
                fillSelect('filterRegime', data.regimes || []);
                fillSelect('filterSize', data.company_sizes || []);
                fillSelect('filterAccountant', data.accountants || []);
                if (window.SindGSearchableSelect) {
                    [
                        ['filterYear', 'Buscar exercício'],
                        ['filterCity', 'Buscar cidade'],
                        ['filterActivity', 'Buscar CNAE'],
                        ['filterAccountant', 'Buscar escritório'],
                    ].forEach(([id, placeholder]) => {
                        window.SindGSearchableSelect.enhance(document.getElementById(id), {
                            placeholder,
                            emptyText: 'Nenhum resultado encontrado.',
                            allowClear: true,
                        });
                    });
                }
                loadReport();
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

            element.value = '';
        });
        window.SindGSearchableSelect?.refreshAll();
        loadReport();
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
        params.set('report', document.getElementById('filterReport').value);

        const sortedTh = document.querySelector('table[data-sindg-paginated] th[data-sort-dir]');
        if (sortedTh) {
            params.set('sort_col_name', sortedTh.textContent.trim());
            params.set('sort_dir', sortedTh.dataset.sortDir);
        }

        window.open(`/app/relatorios/imprimir/?${params.toString()}`, '_blank', 'noopener');
    }

    document.getElementById('applyFiltersButton').addEventListener('click', loadReport);
    document.getElementById('clearFiltersButton').addEventListener('click', clearFilters);
    document.getElementById('filterReport').addEventListener('change', loadReport);
    document.getElementById('filterDimension').addEventListener('change', loadReport);
    document.getElementById('advancedFilters')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Ocultar filtros';
    });
    document.getElementById('advancedFilters')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Filtros avançados';
    });
    document.getElementById('exportButton')?.addEventListener('click', exportCurrentReport);
    document.getElementById('printButton')?.addEventListener('click', printCurrentReport);

    loadFormData();
</script>
