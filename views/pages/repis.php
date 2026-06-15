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
        grid-template-columns: 1.5fr minmax(150px, 220px) minmax(180px, 260px);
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

    @media (max-width: 992px) {
        .repis-toolbar,
        .repis-filter-grid,
        .repis-summary-grid {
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
                <div class="col-auto ms-auto">
                    <button class="btn btn-orange" type="button" id="validateBatchButton" title="Valida todos os contribuintes do exercício selecionado." data-bs-toggle="tooltip" aria-label="Valida todos os contribuintes do exercício selecionado.">
                        Validar exercício
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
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
                </div>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" data-sindg-paginated>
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
<?php endif; ?>

<script>
    const canValidateRepis = <?= $canValidate ? 'true' : 'false' ?>;
    const canOverrideRepis = <?= $canOverride ? 'true' : 'false' ?>;
    const repisTableBody = document.getElementById('repisTableBody');
    const repisData = {company_sizes: [], allowed_company_size_ids: [], settings: {}};
    let repisRows = [];
    let filteredRows = [];
    let exerciseSelectControl = null;
    let sizesSelectControl = null;
    let sizeFilterControl = null;
    let detailsModal = null;
    let overrideModal = null;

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
            .replace(/[\u0300-\u036f]/g, '')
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

    function updateSummary(rows) {
        const summary = rows.reduce((acc, row) => {
            acc.total++;
            if (row.status === 'eligible') acc.eligible++;
            if (row.status === 'ineligible') acc.ineligible++;
            if (row.status === 'not_validated') acc.notValidated++;
            if (Number(row.manual_override) === 1) acc.overrides++;
            return acc;
        }, {total: 0, eligible: 0, ineligible: 0, notValidated: 0, overrides: 0});

        document.getElementById('summaryTotal').textContent = summary.total;
        document.getElementById('summaryEligible').textContent = summary.eligible;
        document.getElementById('summaryIneligible').textContent = summary.ineligible;
        document.getElementById('summaryNotValidated').textContent = summary.notValidated;
        document.getElementById('summaryOverrides').textContent = summary.overrides;
    }

    function rowMatchesFilters(row) {
        const search = normalizeText(document.getElementById('repisSearch').value);
        const status = document.getElementById('statusFilter').value;
        const size = document.getElementById('sizeFilter').value;
        const haystack = normalizeText(`${row.razao_social || ''} ${row.cnpj || ''}`);

        if (search && !haystack.includes(search)) {
            return false;
        }

        if (size && String(row.company_size_id || '') !== size) {
            return false;
        }

        if (status === 'override') {
            return Number(row.manual_override) === 1;
        }

        if (status === 'pending') {
            return Number(row.pending_count || 0) > 0;
        }

        return status === '' || row.status === status;
    }

    function applyFilters() {
        filteredRows = repisRows.filter(rowMatchesFilters);
        renderRows();
    }

    function renderRows() {
        updateSummary(repisRows);

        if (filteredRows.length === 0) {
            repisTableBody.innerHTML = '<tr><td colspan="8" class="text-muted text-center py-4">Nenhum contribuinte encontrado.</td></tr>';
            return;
        }

        repisTableBody.innerHTML = filteredRows.map((row) => `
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
                        ${canValidateRepis ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-success" type="button" data-action="validate" data-company-id="${row.company_id}" title="Validar" data-bs-toggle="tooltip" aria-label="Validar">✓</button>` : ''}
                        ${canOverrideRepis && row.authorization_id ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="override" data-id="${row.authorization_id}" title="Override" data-bs-toggle="tooltip" aria-label="Override">!</button>` : ''}
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(repisTableBody);
        window.SindGAction?.refresh(repisTableBody);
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

    function loadRows() {
        const year = document.getElementById('exerciseYear').value;
        return fetch(`/api/repis/?exercise_year=${encodeURIComponent(year)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                repisRows = payload.data;
                applyFilters();
            })
            .catch(() => showToast('Não foi possível carregar REPIS.'));
    }

    function validateCompany(companyId) {
        return fetch('/api/repis/validate/', {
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
    }

    function detailsHtml(row) {
        const checked = row.checked_values || {};
        const pending = row.pending_items || [];
        const contributions = checked.required_contributions || [];

        return `
            <div class="mb-3">
                <div class="fw-semibold">${escapeHtml(row.razao_social)}</div>
                <div class="text-muted">${documentInline(row.cnpj, 'CNPJ')} · Exercício ${escapeHtml(row.exercise_year)}</div>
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

    document.getElementById('reloadButton').addEventListener('click', loadRows);
    document.getElementById('exerciseYear').addEventListener('change', loadRows);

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
    <?php endif; ?>

    document.getElementById('repisSearch').addEventListener('input', applyFilters);
    document.getElementById('statusFilter').addEventListener('change', applyFilters);
    document.getElementById('sizeFilter').addEventListener('change', applyFilters);

    <?php if ($canValidate): ?>
    document.getElementById('validateBatchButton').addEventListener('click', () => {
        fetch('/api/repis/validate-batch/', {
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
            validateCompany(companyId);
            return;
        }

        if (action === 'override') {
            document.getElementById('overrideForm').reset();
            document.getElementById('override_authorization_id').value = row.authorization_id;
            document.getElementById('override_status').value = row.status === 'eligible' ? 'ineligible' : 'eligible';
            overrideModal.show();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        detailsModal = new bootstrap.Modal(document.getElementById('detailsModal'));
        overrideModal = canOverrideRepis ? new bootstrap.Modal(document.getElementById('overrideModal')) : null;
        loadFormData().then(loadRows);
    });
</script>
