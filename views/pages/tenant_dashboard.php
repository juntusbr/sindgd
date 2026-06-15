<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Painel de Governança</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="dashboard_period">Período</label>
                        <select class="form-select" id="dashboard_period">
                            <option value="year">Ano</option>
                            <option value="month">Mês</option>
                            <option value="week">Semana</option>
                        </select>
                    </div>
                    <div class="col-md-3" data-filter-field="year">
                        <label class="form-label" for="dashboard_year">Ano</label>
                        <select class="form-select" id="dashboard_year"></select>
                    </div>
                    <div class="col-md-3 d-none" data-filter-field="month">
                        <label class="form-label" for="dashboard_month">Mês</label>
                        <select class="form-select" id="dashboard_month">
                            <option value="1">Janeiro</option>
                            <option value="2">Fevereiro</option>
                            <option value="3">Março</option>
                            <option value="4">Abril</option>
                            <option value="5">Maio</option>
                            <option value="6">Junho</option>
                            <option value="7">Julho</option>
                            <option value="8">Agosto</option>
                            <option value="9">Setembro</option>
                            <option value="10">Outubro</option>
                            <option value="11">Novembro</option>
                            <option value="12">Dezembro</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-none" data-filter-field="week">
                        <label class="form-label" for="dashboard_week_date">Semana de referência</label>
                        <input class="form-control" type="date" id="dashboard_week_date">
                    </div>
                    <div class="col-md-auto">
                        <button class="btn btn-orange" type="button" id="dashboard_apply_filter">Aplicar</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm h-100">
                    <div class="card-body">
                        <div class="subheader">Total Arrecadado</div>
                        <div class="h2 mb-0 text-orange" data-stat="total_arrecadado">R$ 0,00</div>
                        <div class="text-muted small mt-1" data-period-label>Período atual</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <button class="card card-sm h-100 w-100 text-start dashboard-stat-card" type="button" data-drilldown="contribuintes_ativos" title="Ver evolução e expansão territorial">
                    <span class="card-body d-block">
                        <span class="subheader d-block">Contribuintes ativos</span>
                        <span class="h2 mb-0 text-orange d-block" data-stat="empresas_ativas">0</span>
                        <span class="text-muted small mt-1 d-block">Ver detalhes</span>
                    </span>
                </button>
            </div>
            <div class="col-sm-6 col-lg-3">
                <button class="card card-sm h-100 w-100 text-start dashboard-stat-card" type="button" data-drilldown="contribuintes_pagantes" title="Ver comportamento de pagamento">
                    <span class="card-body d-block">
                        <span class="subheader d-block">Contribuintes pagantes</span>
                        <span class="h2 mb-0 text-orange d-block" data-stat="contribuintes_pagantes">0</span>
                        <span class="text-muted small mt-1 d-block">Ver detalhes</span>
                    </span>
                </button>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm h-100">
                    <div class="card-body">
                        <div class="subheader">Boletos emitidos</div>
                        <div class="h2 mb-0 text-orange" data-stat="boletos_emitidos">0</div>
                        <div class="text-muted small mt-1" data-period-label>Período atual</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Estatísticas de Arrecadação</h3>
                    <p class="card-subtitle mb-0" id="dashboard_chart_subtitle">Carregando período...</p>
                </div>
            </div>
            <div class="card-body">
                <div id="revenueChart" class="dashboard-chart"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="activeContributorsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Contribuintes ativos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#active-growth-tab" type="button" role="tab">Evolução</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#active-territory-tab" type="button" role="tab">Território</button>
                    </li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane active show" id="active-growth-tab" role="tabpanel">
                        <div id="activeContributorsGrowthChart" class="dashboard-chart"></div>
                    </div>
                    <div class="tab-pane" id="active-territory-tab" role="tabpanel">
                        <div id="activeContributorsTerritoryChart" class="dashboard-chart"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="payingContributorsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Contribuintes pagantes</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small" id="payingComparisonLabel"></p>
                <div id="payingContributorsChart" class="dashboard-chart"></div>
            </div>
        </div>
    </div>
</div>

<style>
    .dashboard-stat-card {
        border: var(--tblr-card-border-width) solid var(--tblr-card-border-color);
        background: var(--tblr-card-bg);
        transition: border-color .16s ease, box-shadow .16s ease, transform .16s ease;
    }

    .dashboard-stat-card:hover {
        border-color: rgba(249, 115, 22, .45);
        box-shadow: 0 10px 26px rgba(249, 115, 22, .14);
        transform: translateY(-1px);
    }
</style>

<script>
    const moneyFormatter = new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });

    const dashboardState = {
        payload: null,
        revenueChart: null,
        activeGrowthChart: null,
        activeTerritoryChart: null,
        payingChart: null,
    };

    const currentYear = new Date().getFullYear();
    const yearSelect = document.getElementById('dashboard_year');
    for (let year = currentYear + 1; year >= currentYear - 8; year -= 1) {
        const option = document.createElement('option');
        option.value = String(year);
        option.textContent = String(year);
        option.selected = year === currentYear;
        yearSelect.appendChild(option);
    }

    document.getElementById('dashboard_month').value = String(new Date().getMonth() + 1);
    document.getElementById('dashboard_week_date').value = new Date().toISOString().slice(0, 10);

    document.getElementById('dashboard_period').addEventListener('change', syncDashboardFilters);
    document.getElementById('dashboard_apply_filter').addEventListener('click', loadDashboardStats);
    document.querySelectorAll('[data-drilldown]').forEach((button) => {
        button.addEventListener('click', () => openDashboardDrilldown(button.dataset.drilldown));
    });

    syncDashboardFilters();
    loadDashboardStats();

    function syncDashboardFilters() {
        const period = document.getElementById('dashboard_period').value;
        document.querySelector('[data-filter-field="month"]').classList.toggle('d-none', period !== 'month');
        document.querySelector('[data-filter-field="week"]').classList.toggle('d-none', period !== 'week');
    }

    function dashboardQueryString() {
        const params = new URLSearchParams();
        const period = document.getElementById('dashboard_period').value;
        params.set('period', period);

        if (period === 'year') {
            params.set('year', document.getElementById('dashboard_year').value);
        } else if (period === 'month') {
            params.set('year', document.getElementById('dashboard_year').value);
            params.set('month', document.getElementById('dashboard_month').value);
        } else {
            params.set('date', document.getElementById('dashboard_week_date').value);
        }

        return params.toString();
    }

    function loadDashboardStats() {
        const button = document.getElementById('dashboard_apply_filter');
        button.disabled = true;
        button.textContent = 'Carregando...';

        fetch(`/api/dashboard/stats/?${dashboardQueryString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o painel.');
                    return;
                }

                dashboardState.payload = payload.data;
                updateDashboardCards(payload.data);
                renderRevenueChart(payload.data.arrecadacao);
            })
            .catch(() => showToast('Não foi possível carregar o painel de governança.'))
            .finally(() => {
                button.disabled = false;
                button.textContent = 'Aplicar';
            });
    }

    function updateDashboardCards(data) {
        Object.entries(data.cards).forEach(([key, value]) => {
            const element = document.querySelector(`[data-stat="${key}"]`);

            if (!element) {
                return;
            }

            element.textContent = key === 'total_arrecadado' ? moneyFormatter.format(value) : value;
        });

        document.querySelectorAll('[data-period-label]').forEach((element) => {
            element.textContent = data.period.label;
        });

        document.getElementById('dashboard_chart_subtitle').textContent = `Arrecadação em ${data.period.label}`;
    }

    function renderRevenueChart(series) {
        if (dashboardState.revenueChart) {
            dashboardState.revenueChart.destroy();
        }

        dashboardState.revenueChart = new ApexCharts(document.querySelector('#revenueChart'), {
            chart: {
                type: 'bar',
                height: 320,
                toolbar: {show: false},
            },
            colors: ['#F97316'],
            series: [{name: 'Arrecadação', data: series.values}],
            xaxis: {categories: series.labels},
            yaxis: {
                labels: {
                    formatter: (value) => moneyFormatter.format(value),
                },
            },
            dataLabels: {enabled: false},
            plotOptions: {
                bar: {
                    borderRadius: 4,
                    columnWidth: '44%',
                },
            },
        });
        dashboardState.revenueChart.render();
    }

    function openDashboardDrilldown(type) {
        if (!dashboardState.payload) {
            return;
        }

        if (type === 'contribuintes_ativos') {
            renderActiveContributorsDrilldown(dashboardState.payload.drilldowns.contribuintes_ativos);
            new bootstrap.Modal(document.getElementById('activeContributorsModal')).show();
            return;
        }

        renderPayingContributorsDrilldown(dashboardState.payload.drilldowns.contribuintes_pagantes);
        new bootstrap.Modal(document.getElementById('payingContributorsModal')).show();
    }

    function renderActiveContributorsDrilldown(data) {
        if (dashboardState.activeGrowthChart) {
            dashboardState.activeGrowthChart.destroy();
        }
        if (dashboardState.activeTerritoryChart) {
            dashboardState.activeTerritoryChart.destroy();
        }

        dashboardState.activeGrowthChart = new ApexCharts(document.querySelector('#activeContributorsGrowthChart'), {
            chart: {type: 'area', height: 300, toolbar: {show: false}},
            colors: ['#F97316'],
            series: [{name: 'Novos cadastros ativos', data: data.growth.values}],
            xaxis: {categories: data.growth.labels},
            stroke: {curve: 'smooth', width: 3},
            dataLabels: {enabled: false},
        });
        dashboardState.activeGrowthChart.render();

        dashboardState.activeTerritoryChart = new ApexCharts(document.querySelector('#activeContributorsTerritoryChart'), {
            chart: {type: 'bar', height: 300, toolbar: {show: false}},
            colors: ['#0EA5E9'],
            series: [{name: 'Contribuintes ativos', data: data.territory.values}],
            xaxis: {categories: data.territory.labels},
            plotOptions: {bar: {horizontal: true, borderRadius: 4}},
            dataLabels: {enabled: false},
        });
        dashboardState.activeTerritoryChart.render();
    }

    function renderPayingContributorsDrilldown(data) {
        if (dashboardState.payingChart) {
            dashboardState.payingChart.destroy();
        }

        document.getElementById('payingComparisonLabel').textContent = `Comparativo contra ${data.comparison_label}.`;
        dashboardState.payingChart = new ApexCharts(document.querySelector('#payingContributorsChart'), {
            chart: {type: 'bar', height: 320, toolbar: {show: false}},
            colors: ['#16A34A', '#F97316', '#DC2626'],
            series: [{name: 'Contribuintes', data: data.values}],
            xaxis: {categories: data.labels},
            plotOptions: {bar: {distributed: true, borderRadius: 4, columnWidth: '42%'}},
            dataLabels: {enabled: true},
            legend: {show: false},
        });
        dashboardState.payingChart.render();
    }
</script>
