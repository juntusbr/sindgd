<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Calculadora Sindical</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="subheader">Alíquota Padrão</div>
                        <div class="h2 mb-0 text-orange" data-calculator="aliquota_padrao">0</div>
                    </div>
                    <div class="col-md-4">
                        <div class="subheader">Multa Padrão</div>
                        <div class="h2 mb-0 text-orange" data-calculator="multa_padrao">0</div>
                    </div>
                    <div class="col-md-4">
                        <div class="subheader">Juros Mensal</div>
                        <div class="h2 mb-0 text-orange" data-calculator="juros_mensal">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    fetch('/api/calculator/')
        .then((response) => response.json())
        .then((payload) => {
            if (!payload.success) {
                showToast(payload.message);
                return;
            }

            Object.entries(payload.data).forEach(([key, value]) => {
                const element = document.querySelector(`[data-calculator="${key}"]`);

                if (!element) {
                    return;
                }

                element.textContent = `${(Number(value) * 100).toFixed(2)}%`;
            });
        })
        .catch(() => showToast('Não foi possível carregar a calculadora sindical.'));
</script>
