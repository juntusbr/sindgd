<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$canManage = in_array('tenant.cct.create', is_array($permissions) ? $permissions : [], true);
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">CCT e Tabelas de Valores</h2>
                <div class="text-secondary small">Uma tabela CCT completa é o conjunto de linhas com o mesmo tipo, exercício e versão.</div>
            </div>
            <?php if ($canManage): ?>
                <div class="col-auto ms-auto">
                    <button class="btn btn-orange" type="button" id="newRateButton">
                        Adicionar linha CCT
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="alert alert-info" role="alert">
            Para tipos fixos por porte, cadastre uma linha por porte/faixa. Exemplo: ME, EPP, DEMAIS e MEI devem ter linhas separadas com o mesmo tipo, exercício e versão para aparecerem juntos no boleto.
        </div>
        <div class="alert alert-warning d-none" id="rateGapsAlert" role="alert"></div>
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label" for="cctSearch">Buscar</label>
                        <input class="form-control" id="cctSearch" type="search" placeholder="Tipo, porte ou descrição impressa">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="cctTypeFilter">Tipo</label>
                        <select class="form-select" id="cctTypeFilter">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="cctYearFilter">Exercício</label>
                        <select class="form-select" id="cctYearFilter">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" for="cctVersionFilter">Versão</label>
                        <select class="form-select" id="cctVersionFilter">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" for="cctStatusFilter">Status</label>
                        <select class="form-select" id="cctStatusFilter">
                            <option value="">Todos</option>
                            <option value="1">Ativas</option>
                            <option value="0">Inativas</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" for="cctUseFilter">Uso</label>
                        <select class="form-select" id="cctUseFilter">
                            <option value="">Todos</option>
                            <option value="in_use">Em uso</option>
                            <option value="free">Livres</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label" for="cctGapFilter">Alertas</label>
                        <select class="form-select" id="cctGapFilter">
                            <option value="">Todos</option>
                            <option value="issues">Com alerta</option>
                            <option value="ok">OK</option>
                        </select>
                    </div>
                    <div class="col-md-1">
                        <button class="btn w-100" type="button" id="cctClearFilters">Limpar</button>
                    </div>
                </div>
                <div class="text-secondary small mt-2" id="cctFilterCount">0 linhas</div>
            </div>
        </div>
        <div class="card">
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" data-sindg-paginated data-sindg-sort="false">
                    <thead>
                    <tr>
                        <th>Exercício</th>
                        <th>Tipo</th>
                        <th>Versão</th>
                        <th>Dt. Decisão</th>
                        <th>Vencimento CCT</th>
                        <th>Faixa / Porte</th>
                        <th>Alíquota</th>
                        <th>Valor / Parcela</th>
                        <th>Mínimo</th>
                        <th>Máximo</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th class="w-1">Ações</th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody id="ratesTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="rateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <form class="modal-content" id="rateForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="rateModalTitle">Linha CCT</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="rate_id" name="id">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="contribution_type_id">Tipo de contribuição</label>
                            <select class="form-select" id="contribution_type_id" name="contribution_type_id" required></select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="exercise_year">Exercício</label>
                            <input class="form-control" id="exercise_year" name="exercise_year" type="number" min="2000" max="2100" value="<?= date('Y') ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="version">Versão</label>
                            <input class="form-control" id="version" name="version" type="number" min="1" value="1" required>
                        </div>

                        <!-- Campos visíveis apenas para tipos PROGRESSIVOS -->
                        <div class="col-md-3 rate-progressive-field">
                            <label class="form-label" for="range_start">Faixa inicial</label>
                            <input class="form-control" id="range_start" name="range_start" type="number" step="0.01" min="0">
                        </div>
                        <div class="col-md-3 rate-progressive-field">
                            <label class="form-label" for="range_end">Faixa final</label>
                            <input class="form-control" id="range_end" name="range_end" type="number" step="0.01" min="0">
                        </div>
                        <div class="col-md-3 rate-progressive-field">
                            <label class="form-label" for="aliquot">Alíquota</label>
                            <input class="form-control" id="aliquot" name="aliquot" type="number" step="0.000001" min="0">
                        </div>
                        <div class="col-md-3 rate-progressive-field">
                            <label class="form-label" for="min_amount">Mínimo</label>
                            <input class="form-control" id="min_amount" name="min_amount" type="number" step="0.01" min="0">
                        </div>
                        <div class="col-md-3 rate-progressive-field">
                            <label class="form-label" for="max_amount">Máximo</label>
                            <input class="form-control" id="max_amount" name="max_amount" type="number" step="0.01" min="0">
                        </div>

                        <!-- Campo visível apenas para tipos FIXOS POR PORTE -->
                        <div class="col-md-6 rate-fixed-field d-none">
                            <label class="form-label" for="company_size_id">Porte <span class="text-danger">*</span></label>
                            <select class="form-select" id="company_size_id" name="company_size_id"></select>
                        </div>

                        <!-- Parcela/Valor — visível para ambos -->
                        <div class="col-md-3">
                            <label class="form-label" for="add_amount" id="addAmountLabel">Parcela</label>
                            <input class="form-control" id="add_amount" name="add_amount" type="number" step="0.01" min="0" required>
                        </div>

                        <!-- Metadados legais -->
                        <div class="col-12">
                            <label class="form-label" for="row_description">Descrição impressa da linha</label>
                            <input class="form-control" id="row_description" maxlength="150"
                                placeholder="Ex: (Faturamento bruto exercício anterior até 360.000,00 mil)">
                            <div class="form-hint">Este texto aparece na tabela impressa do boleto.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="decision_date">Data da decisão (assembleia)</label>
                            <input class="form-control" id="decision_date" type="date">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="standard_due_date">Vencimento padrão (CCT)</label>
                            <input class="form-control" id="standard_due_date" type="date">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange" id="saveRateButton">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    const canManageRates = <?= $canManage ? 'true' : 'false' ?>;
    const ratesTableBody = document.getElementById('ratesTableBody');
    const rateFormData = {contribution_types: [], company_sizes: []};
    const cctFilters = {
        search: document.getElementById('cctSearch'),
        type: document.getElementById('cctTypeFilter'),
        year: document.getElementById('cctYearFilter'),
        version: document.getElementById('cctVersionFilter'),
        status: document.getElementById('cctStatusFilter'),
        use: document.getElementById('cctUseFilter'),
        gap: document.getElementById('cctGapFilter'),
        clear: document.getElementById('cctClearFilters'),
        count: document.getElementById('cctFilterCount'),
    };
    let contributionRates = [];
    let rateModal = null;
    let cctTypeSearch = null;
    let cctYearSearch = null;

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
        if (value === null || value === undefined || value === '') {
            return 'Sem limite';
        }

        return new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(Number(value));
    }

    function dateLabel(value) {
        if (!value) {
            return '—';
        }

        return String(value).split('-').reverse().join('/');
    }

    function statusBadge(status) {
        return Number(status) === 1
            ? '<span class="badge bg-green-lt">Ativa</span>'
            : '<span class="badge bg-red-lt">Inativa</span>';
    }

    function useBadge(item) {
        if (!item.in_use) {
            return '';
        }

        const count = Number(item.boletos_count || 0);
        const label = count === 1 ? '1 boleto' : `${count} boletos`;

        return `<span class="badge bg-blue-lt ms-1" title="Regra vinculada a ${label}. Edite criando nova versão.">Em uso</span>`;
    }

    function gapBadge(item) {
        const status = item.gap_status || 'ok';

        if (status === 'has_gaps') {
            return '<span class="badge bg-orange-lt ms-1" title="Existem lacunas entre faixas ativas desta versão.">Gaps</span>';
        }

        if (status === 'incomplete') {
            return '<span class="badge bg-yellow-lt ms-1" title="Tabela sem faixa aberta final com Sem teto.">Incompleta</span>';
        }

        return '';
    }

    function typeLabel(item) {
        return item.description;
    }

    function sizeLabelById(id) {
        const size = (rateFormData.company_sizes || []).find((s) => Number(s.id) === Number(id));
        return size ? `${escapeHtml(size.acronym)} — ${escapeHtml(size.name)}` : `Porte #${id}`;
    }

    function renderRates() {
        renderGapAlert();
        const filteredRates = filteredContributionRates();

        cctFilters.count.textContent = `${filteredRates.length} linha${filteredRates.length !== 1 ? 's' : ''} exibida${filteredRates.length !== 1 ? 's' : ''} de ${contributionRates.length}`;

        if (contributionRates.length === 0) {
            ratesTableBody.innerHTML = `<tr><td colspan="${canManageRates ? 12 : 11}" class="text-muted">Nenhuma linha CCT cadastrada.</td></tr>`;
            return;
        }

        if (filteredRates.length === 0) {
            ratesTableBody.innerHTML = `<tr><td colspan="${canManageRates ? 12 : 11}" class="text-muted">Nenhuma linha CCT encontrada para os filtros aplicados.</td></tr>`;
            return;
        }

        const rows = [];
        let currentGroup = '';

        filteredRates.forEach((item) => {
            const group = rateTableGroupKey(item);
            if (group !== currentGroup) {
                currentGroup = group;
                rows.push(`
                    <tr class="cct-group-row">
                        <td colspan="${canManageRates ? 12 : 11}">
                            <div class="fw-semibold cct-group-title">${escapeHtml(rateTableGroupLabel(item))}</div>
                            <div class="small cct-group-subtitle">Linhas abaixo formam a tabela impressa no boleto para este tipo, exercício e versão.</div>
                        </td>
                    </tr>`);
            }

            const isFixed = item.calculation_strategy === 'fixed_by_size';
            const faixaOuPorte = isFixed
                ? sizeLabelById(item.company_size_id)
                : `${money(item.range_start)} — ${item.range_end !== null ? money(item.range_end) : 'Sem teto'}`;
            const aliquotaCell = isFixed ? '—' : escapeHtml(item.aliquot);
            const minimoCell = isFixed ? '—' : money(item.min_amount);
            const maximoCell = isFixed ? '—' : (item.max_amount !== null ? money(item.max_amount) : 'Sem limite');

            rows.push(`
            <tr>
                <td>${escapeHtml(item.exercise_year)}</td>
                <td class="fw-semibold">${escapeHtml(item.contribution_type_description)} ${useBadge(item)} ${gapBadge(item)}</td>
                <td>${escapeHtml(item.version)}</td>
                <td class="text-muted small">${item.decision_date ? dateLabel(item.decision_date) : '—'}</td>
                <td class="text-muted small">${item.standard_due_date ? dateLabel(item.standard_due_date) : '—'}</td>
                <td>${faixaOuPorte}${item.row_description ? `<div class="text-muted small">${escapeHtml(item.row_description)}</div>` : ''}</td>
                <td>${aliquotaCell}</td>
                <td>${money(item.add_amount)}</td>
                <td>${minimoCell}</td>
                <td>${maximoCell}</td>
                <td>${statusBadge(item.status)}</td>
                ${canManageRates ? `
                    <td>
                        <div class="sindg-actions">
                            ${window.SindGAction ? window.SindGAction.button('edit', item.id, item.in_use ? '↥' : '✎', item.in_use ? 'Versionar' : 'Editar') : `<button class="btn btn-sm" type="button" data-action="edit" data-id="${item.id}">${item.in_use ? 'Versionar' : 'Editar'}</button>`}
                            ${window.SindGAction ? window.SindGAction.button('status', item.id, Number(item.status) === 1 ? '⏸' : '▶', Number(item.status) === 1 ? 'Inativar' : 'Ativar', '', `data-status="${Number(item.status) === 1 ? 0 : 1}"`) : `<button class="btn btn-sm" type="button" data-action="status" data-id="${item.id}" data-status="${Number(item.status) === 1 ? 0 : 1}">${Number(item.status) === 1 ? 'Inativar' : 'Ativar'}</button>`}
                            ${window.SindGAction ? window.SindGAction.button('delete', item.id, '×', 'Excluir', 'btn-outline-danger') : `<button class="btn btn-sm btn-outline-danger" type="button" data-action="delete" data-id="${item.id}">Excluir</button>`}
                        </div>
                    </td>
                ` : ''}
            </tr>`);
        });

        ratesTableBody.innerHTML = rows.join('');
        window.SindGAction?.refresh(ratesTableBody);
    }

    function filteredContributionRates() {
        const query = cctFilters.search.value.trim().toLowerCase();
        const type = cctFilters.type.value;
        const year = cctFilters.year.value;
        const version = cctFilters.version.value;
        const status = cctFilters.status.value;
        const use = cctFilters.use.value;
        const gap = cctFilters.gap.value;

        return contributionRates.filter((item) => {
            if (type && String(item.contribution_type_id) !== type) return false;
            if (year && String(item.exercise_year) !== year) return false;
            if (version && String(item.version) !== version) return false;
            if (status !== '' && String(Number(item.status)) !== status) return false;
            if (use === 'in_use' && !item.in_use) return false;
            if (use === 'free' && item.in_use) return false;
            if (gap === 'issues' && !['has_gaps', 'incomplete'].includes(item.gap_status)) return false;
            if (gap === 'ok' && (item.gap_status || 'ok') !== 'ok') return false;

            if (!query) return true;

            const haystack = [
                item.contribution_type_description,
                item.exercise_year,
                item.version,
                item.row_description,
                item.company_size_id ? sizeLabelById(item.company_size_id).replace(/&amp;/g, '&') : '',
                item.range_start,
                item.range_end,
            ].join(' ').toLowerCase();

            return haystack.includes(query);
        });
    }

    function syncFilterOptions() {
        fillFilterSelect(cctFilters.type, uniqueOptions(
            contributionRates,
            (item) => item.contribution_type_id,
            (item) => item.contribution_type_description
        ), 'Todos');
        fillFilterSelect(cctFilters.year, uniqueOptions(
            contributionRates,
            (item) => item.exercise_year,
            (item) => item.exercise_year
        ), 'Todos');
        fillFilterSelect(cctFilters.version, uniqueOptions(
            contributionRates,
            (item) => item.version,
            (item) => item.version
        ), 'Todas');
        enhanceCctFilters();
    }

    function uniqueOptions(items, valueFactory, labelFactory) {
        const map = new Map();
        items.forEach((item) => {
            const value = String(valueFactory(item) ?? '');
            if (value !== '' && !map.has(value)) {
                map.set(value, String(labelFactory(item) ?? value));
            }
        });

        return Array.from(map.entries())
            .map(([value, label]) => ({value, label}))
            .sort((a, b) => a.label.localeCompare(b.label, 'pt-BR', {numeric: true}));
    }

    function fillFilterSelect(select, options, allLabel) {
        const selected = select.value;
        select.innerHTML = `<option value="">${escapeHtml(allLabel)}</option>` + options
            .map((option) => `<option value="${escapeHtml(option.value)}">${escapeHtml(option.label)}</option>`)
            .join('');
        if (options.some((option) => option.value === selected)) {
            select.value = selected;
        }
    }

    function enhanceCctFilters() {
        if (!window.SindGSearchableSelect) {
            return;
        }

        cctTypeSearch = window.SindGSearchableSelect.enhance(cctFilters.type, {
            placeholder: 'Todos',
            emptyText: 'Tipo não encontrado.',
            allowClear: true,
            maxResults: 80,
        });
        cctYearSearch = window.SindGSearchableSelect.enhance(cctFilters.year, {
            placeholder: 'Todos',
            emptyText: 'Exercício não encontrado.',
            allowClear: true,
            maxResults: 80,
        });
    }

    function clearCctFilters() {
        cctFilters.search.value = '';
        cctFilters.type.value = '';
        cctFilters.year.value = '';
        cctFilters.version.value = '';
        cctFilters.status.value = '';
        cctFilters.use.value = '';
        cctFilters.gap.value = '';
        cctTypeSearch?.refresh();
        cctYearSearch?.refresh();
        renderRates();
    }

    function rateTableGroupKey(item) {
        return [
            item.contribution_type_id,
            item.exercise_year,
            item.version,
        ].join(':');
    }

    function rateTableGroupLabel(item) {
        return `Tabela CCT: ${item.contribution_type_description} · Exercício ${item.exercise_year} · Versão ${item.version}`;
    }

    function gapGroupKey(item) {
        return [
            item.contribution_type_id,
            item.exercise_year,
            item.version,
            item.company_size_id || 'progressive',
        ].join(':');
    }

    function gapLabel(item) {
        return `${item.contribution_type_description} / ${item.exercise_year} / versão ${item.version}`;
    }

    function gapRangeLabel(gap) {
        return `${money(gap.from)} até ${gap.to === null ? 'sem teto' : money(gap.to)}`;
    }

    function gapGroupsWithIssues() {
        const groups = new Map();

        contributionRates.forEach((item) => {
            if (!['has_gaps', 'incomplete'].includes(item.gap_status)) {
                return;
            }

            const key = gapGroupKey(item);
            if (!groups.has(key)) {
                groups.set(key, {
                    label: gapLabel(item),
                    status: item.gap_status,
                    gaps: item.gaps || [],
                });
            }
        });

        return Array.from(groups.values());
    }

    function renderGapAlert() {
        const alert = document.getElementById('rateGapsAlert');
        const groups = gapGroupsWithIssues();

        if (groups.length === 0) {
            alert.classList.add('d-none');
            alert.innerHTML = '';
            return;
        }

        const items = groups.slice(0, 5).map((group) => {
            const status = group.status === 'incomplete' ? 'incompleta' : 'com gaps';
            const ranges = (group.gaps || []).slice(0, 3).map(gapRangeLabel).join('; ');
            return `<li><strong>${escapeHtml(group.label)}</strong>: ${status}${ranges ? ` — ${escapeHtml(ranges)}` : ''}</li>`;
        }).join('');
        const extra = groups.length > 5 ? `<div class="small mt-1">Mais ${groups.length - 5} grupo(s) com alerta.</div>` : '';

        alert.classList.remove('d-none');
        alert.innerHTML = `
            <div class="fw-semibold">Atenção: há tabelas CCT progressivas com lacunas ou sem faixa final aberta.</div>
            <div class="small">O salvamento continua permitido nesta fase, mas contribuintes com capital social fora da cobertura podem ficar sem boleto gerado.</div>
            <ul class="mb-0 mt-2">${items}</ul>
            ${extra}
        `;
    }

    function fillTypeSelect(selectedValue = '') {
        const select = document.getElementById('contribution_type_id');
        select.innerHTML = (rateFormData.contribution_types || []).map((item) => {
            const selected = String(item.id) === String(selectedValue) ? ' selected' : '';
            return `<option value="${item.id}" data-strategy="${item.calculation_strategy || 'progressive'}"${selected}>${escapeHtml(typeLabel(item))}</option>`;
        }).join('');

        toggleRateFields();
    }

    function fillSizeSelect(selectedValue = '') {
        const select = document.getElementById('company_size_id');
        select.innerHTML = (rateFormData.company_sizes || []).map((item) => {
            const selected = String(item.id) === String(selectedValue) ? ' selected' : '';
            return `<option value="${item.id}"${selected}>${escapeHtml(item.acronym)} — ${escapeHtml(item.name)}</option>`;
        }).join('');
    }

    function selectedTypeStrategy() {
        const select = document.getElementById('contribution_type_id');
        const selected = select.options[select.selectedIndex];
        return selected ? (selected.dataset.strategy || 'progressive') : 'progressive';
    }

    function toggleRateFields() {
        const isFixed = selectedTypeStrategy() === 'fixed_by_size';
        document.querySelectorAll('.rate-progressive-field').forEach((el) => el.classList.toggle('d-none', isFixed));
        document.querySelectorAll('.rate-fixed-field').forEach((el) => el.classList.toggle('d-none', !isFixed));
        document.getElementById('addAmountLabel').textContent = isFixed ? 'Valor fixo' : 'Parcela';

        const progressiveInputs = document.querySelectorAll('.rate-progressive-field input');
        progressiveInputs.forEach((input) => {
            if (isFixed) {
                input.removeAttribute('required');
            }
        });
        if (!isFixed) {
            document.getElementById('range_start').setAttribute('required', '');
            document.getElementById('aliquot').setAttribute('required', '');
            document.getElementById('min_amount').setAttribute('required', '');
        }
        const sizeSelect = document.getElementById('company_size_id');
        if (isFixed) {
            sizeSelect.setAttribute('required', '');
        } else {
            sizeSelect.removeAttribute('required');
        }
    }

    function loadRateFormData() {
        return fetch('/api/contribution-rates/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                Object.assign(rateFormData, payload.data);
            })
            .catch(() => showToast('Não foi possível carregar dados do formulário.'));
    }

    function loadRates() {
        return fetch('/api/contribution-rates/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                contributionRates = payload.data;
                syncFilterOptions();
                renderRates();
            })
            .catch((error) => {
                console.error('Erro ao carregar/renderizar tabelas CCT:', error);
                showToast('Não foi possível carregar linhas CCT.');
            });
    }

    function openRateModal(item = null) {
        const form = document.getElementById('rateForm');
        form.reset();
        document.getElementById('rate_id').value = item ? item.id : '';
        document.getElementById('rateModalTitle').textContent = item ? 'Editar linha CCT' : 'Nova linha CCT';
        fillTypeSelect(item ? item.contribution_type_id : '');
        fillSizeSelect(item ? item.company_size_id : '');

        if (item) {
            document.getElementById('exercise_year').value = item.exercise_year;
            document.getElementById('version').value = item.version;
            document.getElementById('range_start').value = item.range_start ?? '0.00';
            document.getElementById('range_end').value = item.range_end ?? '';
            document.getElementById('aliquot').value = item.aliquot ?? '0';
            document.getElementById('add_amount').value = item.add_amount;
            document.getElementById('min_amount').value = item.min_amount ?? '0';
            document.getElementById('max_amount').value = item.max_amount ?? '';
            document.getElementById('decision_date').value = item.decision_date ?? '';
            document.getElementById('standard_due_date').value = item.standard_due_date ?? '';
            document.getElementById('row_description').value = item.row_description ?? '';
        } else {
            document.getElementById('exercise_year').value = String(new Date().getFullYear());
            document.getElementById('version').value = '1';
            document.getElementById('range_start').value = '0.00';
            document.getElementById('aliquot').value = '0';
            document.getElementById('add_amount').value = '0';
            document.getElementById('min_amount').value = '0';
            document.getElementById('decision_date').value = '';
            document.getElementById('standard_due_date').value = '';
            document.getElementById('row_description').value = '';
        }

        rateModal.show();
    }

    if (canManageRates) {
        rateModal = new bootstrap.Modal(document.getElementById('rateModal'));

        document.getElementById('contribution_type_id').addEventListener('change', toggleRateFields);

        document.getElementById('newRateButton').addEventListener('click', () => openRateModal());

        document.getElementById('rateForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const button = document.getElementById('saveRateButton');
            const id = document.getElementById('rate_id').value;
            const isFixed = selectedTypeStrategy() === 'fixed_by_size';
            const payload = {
                contribution_type_id: Number(document.getElementById('contribution_type_id').value),
                company_size_id: isFixed ? Number(document.getElementById('company_size_id').value) || null : null,
                exercise_year: Number(document.getElementById('exercise_year').value),
                range_start: isFixed ? '0' : document.getElementById('range_start').value,
                range_end: isFixed ? null : (document.getElementById('range_end').value || null),
                aliquot: isFixed ? '0' : document.getElementById('aliquot').value,
                add_amount: document.getElementById('add_amount').value,
                min_amount: isFixed ? '0' : document.getElementById('min_amount').value,
                max_amount: isFixed ? null : (document.getElementById('max_amount').value || null),
                version:          Number(document.getElementById('version').value),
                decision_date:    document.getElementById('decision_date').value || null,
                standard_due_date: document.getElementById('standard_due_date').value || null,
                row_description:  document.getElementById('row_description').value.trim() || null,
            };

            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/api/contribution-rates/${id ? `?id=${id}` : ''}`, {
                method: id ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        rateModal.hide();
                        loadRates().then(() => {
                            if (gapGroupsWithIssues().length > 0) {
                                showToast('Linha CCT salva. Ainda existem alertas de cobertura.');
                            }
                        });
                    }
                })
                .catch(() => showToast('Não foi possível salvar a linha CCT.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });

        ratesTableBody.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button) {
                return;
            }

            const id = Number(button.dataset.id);
            const item = contributionRates.find((rate) => Number(rate.id) === id);

            if (button.dataset.action === 'edit' && item) {
                if (item.in_use) {
                    showToast('Linha CCT usada por boletos deve ser versionada; crie uma nova versão.');
                    openRateModal({...item, id: '', version: Number(item.version || 1) + 1});
                    return;
                }

                openRateModal(item);
                return;
            }

            if (button.dataset.action === 'status') {
                fetch(`/api/contribution-rates/status/?id=${id}`, {
                    method: 'PATCH',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({status: Number(button.dataset.status)}),
                })
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message);
                        if (payload.success) {
                            loadRates();
                        }
                    })
                    .catch(() => showToast('Não foi possível alterar o status.'));
                return;
            }

            if (button.dataset.action === 'delete') {
                if (item && item.in_use) {
                    showToast('Linha CCT usada por boletos deve ser versionada, não excluída.');
                    return;
                }

                fetch(`/api/contribution-rates/?id=${id}`, {method: 'DELETE'})
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message);
                        if (payload.success) {
                            loadRates();
                        }
                    })
                    .catch(() => showToast('Não foi possível excluir a linha CCT.'));
            }
        });
    }

    Object.values(cctFilters).forEach((element) => {
        if (!element || element === cctFilters.count || element === cctFilters.clear) {
            return;
        }

        element.addEventListener('input', renderRates);
        element.addEventListener('change', renderRates);
    });
    cctFilters.clear.addEventListener('click', clearCctFilters);

    Promise.all([loadRateFormData(), loadRates()]);
</script>
