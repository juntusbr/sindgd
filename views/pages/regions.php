<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Regiões</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Região</th>
                        <th>UF</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody id="regionsTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
    const regionsTableBody = document.getElementById('regionsTableBody');

    fetch('/api/regions/')
        .then((response) => response.json())
        .then((payload) => {
            if (!payload.success) {
                showToast(payload.message);
                return;
            }

            regionsTableBody.innerHTML = payload.data.map((region) => `
                <tr>
                    <td>${region.nome}</td>
                    <td>${region.uf}</td>
                    <td>${region.status}</td>
                </tr>
            `).join('');
        })
        .catch(() => showToast('Não foi possível carregar as regiões.'));
</script>
