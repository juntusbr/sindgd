<?php

declare(strict_types=1);

$isSuperAdmin = ($user['role'] ?? '') === 'super_admin';
?>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sincomercio') ?></div>
                <h2 class="page-title">Dashboard</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards mb-4" id="dashboardCards">
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-orange text-white avatar">R$</span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">Total Arrecadado</div>
                                <div class="h2 mb-0 text-orange" data-stat="total_arrecadado">R$ 0,00</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-orange text-white avatar">E</span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">Contribuintes Ativos</div>
                                <div class="h2 mb-0 text-orange" data-stat="empresas_ativas">0</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-4">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-orange text-white avatar">C</span>
                            </div>
                            <div class="col">
                                <div class="font-weight-medium">Certificados Emitidos</div>
                                <div class="h2 mb-0 text-orange" data-stat="certificados_emitidos">0</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards">
            <div class="<?= $isSuperAdmin ? 'col-lg-8' : 'col-12' ?>">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Estatísticas de Arrecadação</h3>
                    </div>
                    <div class="card-body">
                        <div id="revenueChart" class="dashboard-chart"></div>
                    </div>
                </div>
            </div>

            <?php if ($isSuperAdmin): ?>
                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Crescimento de Tenants</h3>
                        </div>
                        <div class="card-body">
                            <div id="tenantGrowthChart" class="dashboard-chart"></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    const moneyFormatter = new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });

    fetch('/api/dashboard/stats/')
        .then((response) => response.json())
        .then((payload) => {
            if (!payload.success) {
                showToast(payload.message);
                return;
            }

            Object.entries(payload.data.cards).forEach(([key, value]) => {
                const element = document.querySelector(`[data-stat="${key}"]`);

                if (!element) {
                    return;
                }

                element.textContent = key === 'total_arrecadado' ? moneyFormatter.format(value) : value;
            });

            new ApexCharts(document.querySelector('#revenueChart'), {
                chart: {
                    type: 'bar',
                    height: 320,
                    toolbar: {
                        show: false,
                    },
                },
                colors: ['#F97316'],
                series: [{
                    name: 'Arrecadação',
                    data: payload.data.arrecadacao.values,
                }],
                xaxis: {
                    categories: payload.data.arrecadacao.labels,
                },
                yaxis: {
                    labels: {
                        formatter: (value) => moneyFormatter.format(value),
                    },
                },
                dataLabels: {
                    enabled: false,
                },
                plotOptions: {
                    bar: {
                        borderRadius: 4,
                        columnWidth: '44%',
                    },
                },
            }).render();

            const tenantGrowthElement = document.querySelector('#tenantGrowthChart');

            if (tenantGrowthElement && payload.data.tenant_growth) {
                new ApexCharts(tenantGrowthElement, {
                    chart: {
                        type: 'area',
                        height: 320,
                        toolbar: {
                            show: false,
                        },
                    },
                    colors: ['#F97316'],
                    series: [{
                        name: 'Tenants',
                        data: payload.data.tenant_growth.values,
                    }],
                    xaxis: {
                        categories: payload.data.tenant_growth.labels,
                    },
                    stroke: {
                        curve: 'smooth',
                        width: 3,
                    },
                    dataLabels: {
                        enabled: false,
                    },
                }).render();
            }
        })
        .catch(() => showToast('Não foi possível carregar o dashboard.'));
</script>
