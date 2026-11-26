<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">CNAEs</h2>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" id="openCreateCnaeBtn">+ Novo CNAE</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom py-3">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="cnaesSearch">Busca rápida</label>
                        <input id="cnaesSearch" class="form-control" type="search" placeholder="Código ou descrição">
                    </div>
                    <div class="col-md-3 text-md-end ms-auto">
                        <span class="text-secondary" id="cnaesCountLabel">0 CNAEs</span>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th style="width:140px">Código</th>
                        <th>Descrição</th>
                        <th style="width:100px">Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="cnaesTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal fora do card para evitar overflow/z-index -->
<div class="modal modal-blur fade" id="cnaeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="cnaeForm" autocomplete="off">
            <input type="hidden" id="editing_cnae_id" name="editing_cnae_id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="cnaeModalTitle">Novo CNAE</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label required" for="cnae_code">Código CNAE</label>
                        <input class="form-control font-monospace" id="cnae_code" name="cnae_code"
                               placeholder="00.00-0-00" maxlength="10" required autocomplete="off">
                        <div class="form-hint">7 dígitos — busca automática via IBGE.</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label required" for="cnae_descricao">Descrição</label>
                        <input class="form-control" id="cnae_descricao" name="cnae_descricao"
                               maxlength="500" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="cnae_status">Status</label>
                        <select class="form-select" id="cnae_status" name="cnae_status">
                            <option value="Ativo">Ativo</option>
                            <option value="Inativo">Inativo</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveCnaeBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const tableBody       = document.getElementById('cnaesTableBody');
    const countLabel      = document.getElementById('cnaesCountLabel');
    const searchInput     = document.getElementById('cnaesSearch');
    const openCreateBtn   = document.getElementById('openCreateCnaeBtn');
    const cnaeForm        = document.getElementById('cnaeForm');
    const cnaeModalEl     = document.getElementById('cnaeModal');
    const modalTitle      = document.getElementById('cnaeModalTitle');
    const editingIdInput  = document.getElementById('editing_cnae_id');
    const codeInput       = document.getElementById('cnae_code');
    const descInput       = document.getElementById('cnae_descricao');
    const statusSelect    = document.getElementById('cnae_status');
    const saveBtn         = document.getElementById('saveCnaeBtn');

    const state = {all: [], filtered: []};
    let formMode = 'create';

    // ── IBGE lookup — bind before Bootstrap modal init ────────────
    if (window.SindGCnaeLookup) {
        window.SindGCnaeLookup.bind({
            cnaeSelector: '#cnae_code',
            onFetched(result) {
                descInput.value = result.descricao;
            },
            onNotFound() {
                showToast('CNAE não encontrado no IBGE. Preencha a descrição manualmente.');
            },
        });
    }

    const cnaeModal = bootstrap.Modal.getOrCreateInstance(cnaeModalEl);

    // ── Render ────────────────────────────────────────────────────
    function statusBadge(status) {
        return status === 'Ativo'
            ? '<span class="badge bg-green-lt text-green">Ativo</span>'
            : '<span class="badge bg-secondary-lt text-secondary">Inativo</span>';
    }

    function render(list) {
        if (!list.length) {
            tableBody.innerHTML = `<tr><td colspan="4" class="text-secondary text-center py-4">Nenhum CNAE cadastrado.</td></tr>`;
            countLabel.textContent = '0 CNAEs';
            return;
        }

        tableBody.innerHTML = list.map((item) => `
            <tr data-id="${item.id ?? ''}">
                <td class="font-monospace">${item.codigo}</td>
                <td>${item.descricao}</td>
                <td>${statusBadge(item.status)}</td>
                <td>
                    <div class="sindg-actions">
                        <button class="btn btn-sm btn-icon sindg-action-btn js-edit" type="button"
                                data-id="${item.id ?? ''}" title="Editar" aria-label="Editar">✎</button>
                    </div>
                </td>
            </tr>
        `).join('');

        countLabel.textContent = `${list.length} CNAE(s)`;
        bindRowEvents();
    }

    function applyFilter() {
        const q = (searchInput.value || '').trim().toLowerCase();
        state.filtered = q
            ? state.all.filter((c) => c.codigo.toLowerCase().includes(q) || c.descricao.toLowerCase().includes(q))
            : [...state.all];
        render(state.filtered);
    }

    function loadCnaes() {
        fetch('/api/cnaes/')
            .then((r) => r.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Erro ao carregar CNAEs.');
                    return;
                }

                state.all = Array.isArray(payload.data) ? payload.data : [];
                applyFilter();
            })
            .catch(() => showToast('Não foi possível carregar os CNAEs.'));
    }

    // ── Modal ─────────────────────────────────────────────────────
    function openCreate() {
        formMode = 'create';
        modalTitle.textContent = 'Novo CNAE';
        cnaeForm.reset();
        editingIdInput.value = '';
        cnaeModal.show();
    }

    function openEdit(id) {
        const item = state.all.find((c) => String(c.id) === String(id));

        if (!item) {
            showToast('CNAE não encontrado na listagem.');
            return;
        }

        formMode = 'edit';
        modalTitle.textContent = 'Editar CNAE';
        editingIdInput.value = String(item.id ?? '');
        codeInput.value      = item.codigo;
        descInput.value      = item.descricao;
        statusSelect.value   = item.status;
        cnaeModal.show();
    }

    function bindRowEvents() {
        document.querySelectorAll('.js-edit').forEach((btn) => {
            btn.addEventListener('click', () => openEdit(btn.dataset.id));
        });
    }

    // ── Submit ────────────────────────────────────────────────────
    cnaeForm.addEventListener('submit', (e) => {
        e.preventDefault();

        const id      = editingIdInput.value;
        const isEdit  = formMode === 'edit' && id !== '';
        const payload = {
            codigo:   codeInput.value.trim(),
            descricao: descInput.value.trim(),
            status:   statusSelect.value,
        };

        const endpoint = isEdit ? `/api/cnaes/?id=${id}` : '/api/cnaes/';
        const method   = isEdit ? 'PUT' : 'POST';

        saveBtn.disabled    = true;
        saveBtn.textContent = 'Salvando…';

        fetch(endpoint, {
            method,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((r) => r.json())
            .then((resp) => {
                showToast(resp.message || 'Operação concluída.');

                if (resp.success) {
                    cnaeModal.hide();
                    loadCnaes();
                }
            })
            .catch(() => showToast('Não foi possível salvar o CNAE.'))
            .finally(() => {
                saveBtn.disabled    = false;
                saveBtn.textContent = 'Salvar';
            });
    });

    // ── Init ──────────────────────────────────────────────────────
    openCreateBtn.addEventListener('click', openCreate);
    searchInput.addEventListener('input', applyFilter);
    loadCnaes();
}());
</script>
