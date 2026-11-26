<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Painel de Controle SHZ</div>
                <h2 class="page-title">Gestão Master</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Sindicatos Ativos</div>
                        <div class="h1 mb-0" data-stat="sindicatos_ativos">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Usuários Ativos</div>
                        <div class="h1 mb-0" data-stat="usuarios_ativos">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Módulos Ativos</div>
                        <div class="h1 mb-0" data-stat="modulos_ativos">0</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card master-card">
                    <div class="card-body">
                        <div class="subheader">Sindicatos Suspensos</div>
                        <div class="h1 mb-0" data-stat="sindicatos_suspensos">0</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card master-card">
                    <div class="card-header">
                        <h3 class="card-title">Crescimento de Novos Sindicatos</h3>
                    </div>
                    <div class="card-body">
                        <div id="sindicatoGrowthChart" class="dashboard-chart"></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card master-card">
                    <div class="card-header">
                        <h3 class="card-title">Status de Servidor</h3>
                    </div>
                    <div class="card-body">
                        <div class="status-row"><span>PHP</span><strong data-server="php">-</strong></div>
                        <div class="status-row"><span>Banco</span><strong data-server="database">-</strong></div>
                        <div class="status-row"><span>Ambiente</span><strong data-server="environment">-</strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    fetch('/admin/shz/api/stats/')
        .then((response) => response.json())
        .then((payload) => {
            if (!payload.success) {
                showToast(payload.message);
                return;
            }

            Object.entries(payload.data.cards).forEach(([key, value]) => {
                const element = document.querySelector(`[data-stat="${key}"]`);

                if (element) {
                    element.textContent = value;
                }
            });

            Object.entries(payload.data.server).forEach(([key, value]) => {
                const element = document.querySelector(`[data-server="${key}"]`);

                if (element) {
                    element.textContent = value;
                }
            });

            new ApexCharts(document.querySelector('#sindicatoGrowthChart'), {
                chart: {
                    type: 'line',
                    height: 320,
                    toolbar: {show: false},
                    foreColor: '#cbd5e1',
                },
                colors: ['#F97316'],
                series: [{name: 'Novos Sindicatos', data: payload.data.sindicato_growth.values}],
                xaxis: {categories: payload.data.sindicato_growth.labels},
                stroke: {curve: 'smooth', width: 3},
                markers: {size: 4},
                dataLabels: {enabled: false},
                grid: {borderColor: 'rgba(148, 163, 184, .18)'},
            }).render();
        })
        .catch(() => showToast('Não foi possível carregar o painel SHZ.'));
</script>
