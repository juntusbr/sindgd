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
                    <div class="col-md-3">
                        <label class="form-label" for="dashboard_contribution_type">Tipo de contribuição</label>
                        <select class="form-select" id="dashboard_contribution_type">
                            <option value="">Todos os tipos</option>
                        </select>
                    </div>
                    <div class="col-md-auto">
                        <button class="btn btn-orange" type="button" id="dashboard_apply_filter">Aplicar</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3 border-orange-lt">
            <div class="card-header bg-orange-lt">
                <div>
                    <h3 class="card-title mb-0">Visão por Exercício</h3>
                    <div class="card-subtitle">Desempenho de arrecadação do exercício financeiro selecionado — independente do filtro de período acima, pois um boleto de um exercício pode ser pago em outro ano.</div>
                </div>
                <div class="card-actions">
                    <button class="btn btn-sm" type="button" id="exerciseSectionToggle" data-bs-toggle="collapse" data-bs-target="#exerciseSectionCollapse" aria-expanded="true" aria-controls="exerciseSectionCollapse">
                        Recolher
                    </button>
                </div>
            </div>
            <div class="collapse show" id="exerciseSectionCollapse">
            <div class="card-body">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-md-3">
                        <label class="form-label" for="dashboard_exercise_year">Exercício</label>
                        <select class="form-select" id="dashboard_exercise_year"></select>
                    </div>
                    <div class="col-md-auto">
                        <button class="btn btn-outline-orange" type="button" id="dashboard_exercise_apply">Aplicar</button>
                    </div>
                </div>
                <div class="row row-cards">
                    <div class="col-sm-6 col-lg-3">
                        <div class="card card-sm h-100">
                            <div class="card-body">
                                <div class="subheader">% Arrecadado do Exercício</div>
                                <div class="h2 mb-0 text-orange" data-exercise-stat="percentual_arrecadado">0%</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card card-sm h-100">
                            <div class="card-body">
                                <div class="subheader">Arrecadado</div>
                                <div class="h3 mb-0 text-green" data-exercise-stat="valor_arrecadado">R$ 0,00</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card card-sm h-100">
                            <div class="card-body">
                                <div class="subheader">Pendente (ainda não vencido)</div>
                                <div class="h3 mb-0" data-exercise-stat="valor_pendente">R$ 0,00</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card card-sm h-100">
                            <div class="card-body">
                                <div class="subheader">Vencido</div>
                                <div class="h3 mb-0 text-red" data-exercise-stat="valor_vencido">R$ 0,00</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>

        <div class="row row-cards mb-4">
            <div class="col-sm-6 col-lg-3">
                <button class="card card-sm h-100 w-100 text-start dashboard-stat-card" type="button" data-drilldown="total_arrecadado" title="Ver de quais exercícios veio essa arrecadação">
                    <span class="card-body d-block">
                        <span class="subheader d-block">Total Arrecadado</span>
                        <span class="h2 mb-0 text-orange d-block" data-stat="total_arrecadado">R$ 0,00</span>
                        <span class="text-muted small mt-1 d-block" data-period-label>Período atual</span>
                    </span>
                </button>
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

<div class="modal modal-blur fade" id="revenueByExerciseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Total arrecadado por exercício</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">De quais exercícios financeiros veio a arrecadação do período selecionado — um boleto pode ser pago em um ano calendário diferente do seu exercício.</p>
                <div id="revenueByExerciseChart" class="dashboard-chart"></div>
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

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    const dashboardState = {
        payload: null,
        revenueChart: null,
        activeGrowthChart: null,
        activeTerritoryChart: null,
        payingChart: null,
        revenueByExerciseChart: null,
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

    const exerciseYearSelect = document.getElementById('dashboard_exercise_year');
    for (let year = currentYear + 1; year >= currentYear - 8; year -= 1) {
        const option = document.createElement('option');
        option.value = String(year);
        option.textContent = String(year);
        option.selected = year === currentYear;
        exerciseYearSelect.appendChild(option);
    }

    document.getElementById('dashboard_period').addEventListener('change', syncDashboardFilters);
    document.getElementById('dashboard_apply_filter').addEventListener('click', loadDashboardStats);
    document.getElementById('dashboard_exercise_apply').addEventListener('click', loadDashboardStats);

    document.getElementById('exerciseSectionCollapse')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('exerciseSectionToggle').textContent = 'Recolher';
    });
    document.getElementById('exerciseSectionCollapse')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('exerciseSectionToggle').textContent = 'Expandir';
    });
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

        params.set('exercise_year', document.getElementById('dashboard_exercise_year').value || currentYear);

        const contributionTypeId = document.getElementById('dashboard_contribution_type').value;
        if (contributionTypeId) {
            params.set('contribution_type_id', contributionTypeId);
        }

        return params.toString();
    }

    function loadDashboardStats() {
        const button = document.getElementById('dashboard_apply_filter');
        const exerciseButton = document.getElementById('dashboard_exercise_apply');
        button.disabled = true;
        button.textContent = 'Carregando...';
        exerciseButton.disabled = true;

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
                updateExerciseCards(payload.data.exercise);
                populateContributionTypeSelect(payload.data.contribution_types || []);
            })
            .catch(() => showToast('Não foi possível carregar o painel de governança.'))
            .finally(() => {
                button.disabled = false;
                button.textContent = 'Aplicar';
                exerciseButton.disabled = false;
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

    function updateExerciseCards(exercise) {
        if (!exercise) {
            return;
        }

        document.querySelectorAll('[data-exercise-stat]').forEach((element) => {
            const key = element.dataset.exerciseStat;
            const value = exercise[key];

            if (key === 'percentual_arrecadado') {
                element.textContent = `${Number(value || 0).toFixed(2)}%`;
            } else {
                element.textContent = moneyFormatter.format(value || 0);
            }
        });
    }

    let contributionTypeSelectEnhanced = false;

    function populateContributionTypeSelect(types) {
        const typeSelect = document.getElementById('dashboard_contribution_type');
        const currentValue = typeSelect.value;
        typeSelect.innerHTML = '<option value="">Todos os tipos</option>' + types.map((type) => {
            const selected = String(type.id) === currentValue ? ' selected' : '';
            return `<option value="${escapeHtml(type.id)}"${selected}>${escapeHtml(type.description)}</option>`;
        }).join('');

        if (!contributionTypeSelectEnhanced && window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(typeSelect, {
                placeholder: 'Buscar tipo',
                emptyText: 'Tipo não encontrado.',
                allowClear: true,
            });
            contributionTypeSelectEnhanced = true;
        }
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
            responsive: [{breakpoint: 768, options: {chart: {height: 240}}}],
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

        if (type === 'total_arrecadado') {
            renderRevenueByExerciseDrilldown(dashboardState.payload.drilldowns.total_arrecadado);
            new bootstrap.Modal(document.getElementById('revenueByExerciseModal')).show();
            return;
        }

        renderPayingContributorsDrilldown(dashboardState.payload.drilldowns.contribuintes_pagantes);
        new bootstrap.Modal(document.getElementById('payingContributorsModal')).show();
    }

    function renderRevenueByExerciseDrilldown(data) {
        if (dashboardState.revenueByExerciseChart) {
            dashboardState.revenueByExerciseChart.destroy();
        }

        dashboardState.revenueByExerciseChart = new ApexCharts(document.querySelector('#revenueByExerciseChart'), {
            chart: {type: 'donut', height: 320},
            responsive: [{breakpoint: 768, options: {chart: {height: 240}}}],
            labels: data.labels,
            series: data.values,
            colors: ['#F97316', '#0EA5E9', '#16A34A', '#DC2626', '#A855F7', '#EAB308', '#64748B'],
            legend: {position: 'bottom'},
            dataLabels: {
                enabled: true,
                formatter: (value) => `${value.toFixed(1)}%`,
            },
            tooltip: {
                y: {
                    formatter: (value) => moneyFormatter.format(value),
                },
            },
        });
        dashboardState.revenueByExerciseChart.render();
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
            responsive: [{breakpoint: 768, options: {chart: {height: 240}}}],
            colors: ['#F97316'],
            series: [{name: 'Novos cadastros ativos', data: data.growth.values}],
            xaxis: {categories: data.growth.labels},
            stroke: {curve: 'smooth', width: 3},
            dataLabels: {enabled: false},
        });
        dashboardState.activeGrowthChart.render();

        dashboardState.activeTerritoryChart = new ApexCharts(document.querySelector('#activeContributorsTerritoryChart'), {
            chart: {type: 'bar', height: 300, toolbar: {show: false}},
            responsive: [{breakpoint: 768, options: {chart: {height: 240}}}],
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
            responsive: [{breakpoint: 768, options: {chart: {height: 240}}}],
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
