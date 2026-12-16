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
                <div class="text-secondary small">Uma tabela CCT completa é o conjunto de linhas com o mesmo tipo e exercício.</div>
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
            Para tipos fixos por porte, cadastre uma linha por porte/faixa. Exemplo: ME, EPP, DEMAIS e MEI devem ter linhas separadas com o mesmo tipo e exercício para aparecerem juntos no boleto.
        </div>
        <div class="alert alert-warning d-none" id="rateGapsAlert" role="alert"></div>
        <div class="card mb-3">
            <div class="card-body">
                <div class="sindg-filter-grid">
                    <div>
                        <label class="form-label" for="cctSearch">Buscar</label>
                        <input class="form-control" id="cctSearch" type="search" placeholder="Tipo, porte ou descrição impressa">
                    </div>
                    <div>
                        <label class="form-label" for="cctTypeFilter">Tipo</label>
                        <select class="form-select" id="cctTypeFilter">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="cctYearFilter">Exercício</label>
                        <select class="form-select" id="cctYearFilter">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="cctUseFilter">Uso</label>
                        <select class="form-select" id="cctUseFilter">
                            <option value="">Todos</option>
                            <option value="in_use">Em uso</option>
                            <option value="free">Livres</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="cctGapFilter">Alertas</label>
                        <select class="form-select" id="cctGapFilter">
                            <option value="">Todos</option>
                            <option value="issues">Com alerta</option>
                            <option value="ok">OK</option>
                        </select>
                    </div>
                    <div>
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
                        <th class="d-none-until-1400">Tipo</th>
                        <th class="d-none-until-1200">Dt. Decisão</th>
                        <th class="d-none-until-1300">Vencimento CCT</th>
                        <th>Faixa / Porte</th>
                        <th class="d-none-until-900">Alíquota (%)</th>
                        <th>Valor / Parcela</th>
                        <th class="d-none-until-1000">Mínimo</th>
                        <th class="d-none-until-1100">Máximo</th>
                        <th>Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="ratesTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="rateDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Detalhes da Linha CCT</h5>
                    <div class="text-muted small" id="rateDetailsSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="details-grid" id="rateDetailsBody"></div>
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
                        <div class="col-12">
                            <div class="alert alert-danger d-none" id="rateOverlapAlert" role="alert"></div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="contribution_type_id">Tipo de contribuição</label>
                            <select class="form-select" id="contribution_type_id" name="contribution_type_id" required></select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="exercise_year">Exercício</label>
                            <input class="form-control" id="exercise_year" name="exercise_year" type="number" min="2000" max="2100" value="<?= date('Y') ?>" required>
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
                            <label class="form-label" for="aliquot">Alíquota (%)</label>
                            <input class="form-control" id="aliquot" name="aliquot" type="number" step="0.000001" min="0" aria-describedby="aliquotPreview">
                            <div class="form-hint" id="aliquotPreview" aria-live="polite"></div>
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

    <div class="modal modal-blur fade" id="rateDescriptionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="rateDescriptionForm">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title">Corrigir descrição impressa</h5>
                        <div class="text-muted small" id="rateDescriptionSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="rate_description_id">
                    <div class="alert alert-warning" role="alert">
                        Esta ação altera somente o texto impresso da linha CCT. Valores, vencimento, porte e exercício não serão alterados. Segunda via e reimpressões de boletos que usam esta linha passarão a mostrar a descrição corrigida.
                    </div>
                    <label class="form-label" for="rate_description_text">Descrição impressa</label>
                    <textarea class="form-control" id="rate_description_text" rows="3" maxlength="150" placeholder="Ex: ME - Faturamento bruto anual até R$ 360.000,00"></textarea>
                    <div class="form-hint">Use para saneamento de descrições vindas do legado ou correção de texto exibido no boleto.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange" id="saveRateDescriptionButton">Confirmar correção</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    const canManageRates = <?= $canManage ? 'true' : 'false' ?>;
    const cctTenantId = <?= (int) ($user['tenant_id'] ?? 0) ?>;
    const ratesTableBody = document.getElementById('ratesTableBody');
    const rateFormData = {contribution_types: [], company_sizes: []};
    const cctFilters = {
        search: document.getElementById('cctSearch'),
        type: document.getElementById('cctTypeFilter'),
        year: document.getElementById('cctYearFilter'),
        use: document.getElementById('cctUseFilter'),
        gap: document.getElementById('cctGapFilter'),
        clear: document.getElementById('cctClearFilters'),
        count: document.getElementById('cctFilterCount'),
    };
    const CCT_OPEN_END = 999999999999.99;
    let contributionRates = [];
    let rateModalSource = null;
    let rateModal = null;
    let rateDetailsModal = null;
    let rateDescriptionModal = null;
    let rateSaveInFlight = false;
    let rateSaveOverlayShown = false;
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

    /** Pontos percentuais do formulário (0.20 = 0,20%). */
    function parseAliquotPercentPoints(raw) {
        if (raw === null || raw === undefined || raw === '') {
            return null;
        }
        const n = Number(raw);
        return Number.isFinite(n) ? n : null;
    }

    function formatAliquotPercentPoints(raw) {
        const n = parseAliquotPercentPoints(raw);
        if (n === null) {
            return null;
        }
        return n.toLocaleString('pt-BR', {maximumFractionDigits: 6}) + '%';
    }

    function aliquotDisplayLabel(raw) {
        const n = parseAliquotPercentPoints(raw);
        if (n === null || n === 0) {
            return '—';
        }
        return formatAliquotPercentPoints(n);
    }

    function syncAliquotPreview() {
        const el = document.getElementById('aliquotPreview');
        const input = document.getElementById('aliquot');
        if (!el || !input) {
            return;
        }

        if (selectedTypeStrategy() === 'fixed_by_size') {
            el.textContent = '';
            el.className = 'form-hint';
            return;
        }

        const n = parseAliquotPercentPoints(input.value);
        if (n === null) {
            el.textContent = 'Informe como na tabela (ex.: 0,20 para aplicar 0,20% sobre o capital social).';
            el.className = 'form-hint text-muted';
            return;
        }

        if (n === 0) {
            el.textContent = 'Sem percentual sobre o capital — entram parcela e limites mín./máx.';
            el.className = 'form-hint text-muted';
            return;
        }

        const pct = formatAliquotPercentPoints(n);
        const sampleCapital = 100000;
        const samplePortion = sampleCapital * (n / 100);
        let html = `Será aplicado <strong>${escapeHtml(pct)}</strong> sobre o capital social (+ parcela). `
            + `<span class="text-muted">Ex.: capital ${money(sampleCapital)} → ${money(samplePortion)} só do percentual.</span>`;

        el.className = 'form-hint';
        if (n >= 1) {
            html += ' <span class="text-warning d-block mt-1">Alíquota alta — confira a tabela da convenção. '
                + 'Valores como <strong>0,20</strong> significam <strong>0,20%</strong> (não digite <strong>20</strong> nesse caso).</span>';
        }
        el.innerHTML = html;
    }

    function dateLabel(value) {
        if (!value) {
            return '—';
        }

        return String(value).split('-').reverse().join('/');
    }

    function detailItem(label, value) {
        return `
            <div class="detail-item">
                <div class="detail-label">${escapeHtml(label)}</div>
                <div class="detail-value">${escapeHtml(value || '-')}</div>
            </div>
        `;
    }

    function detailHtml(label, html) {
        return `
            <div class="detail-item">
                <div class="detail-label">${escapeHtml(label)}</div>
                <div class="detail-value">${html || '-'}</div>
            </div>
        `;
    }

    function openRateDetails(item) {
        if (!rateDetailsModal || !item) {
            return;
        }

        const isFixed = item.calculation_strategy === 'fixed_by_size';
        const faixaOuPorte = isFixed
            ? sizeLabelById(item.company_size_id)
            : `${money(item.range_start)} — ${item.range_end !== null ? money(item.range_end) : 'Sem teto'}`;

        document.getElementById('rateDetailsSubtitle').textContent = rateTableGroupLabel(item);
        document.getElementById('rateDetailsBody').innerHTML = [
            detailItem('Tipo de contribuição', item.contribution_type_description),
            detailItem('Exercício', item.exercise_year),
            detailItem('Versão', item.version),
            detailHtml('Status', statusBadge(item.status)),
            detailItem('Estratégia de cálculo', isFixed ? 'Fixo por porte' : 'Progressivo por capital social'),
            detailItem('Faixa / Porte', faixaOuPorte),
            detailItem('Descrição impressa', item.row_description),
            detailItem('Alíquota', isFixed ? '—' : aliquotDisplayLabel(item.aliquot)),
            detailItem('Valor / Parcela adicional', money(item.add_amount)),
            detailItem('Valor mínimo', isFixed ? '—' : money(item.min_amount)),
            detailItem('Valor máximo', isFixed ? '—' : (item.max_amount !== null ? money(item.max_amount) : 'Sem limite')),
            detailItem('Data de decisão', item.decision_date ? dateLabel(item.decision_date) : '—'),
            detailItem('Vencimento padrão CCT', item.standard_due_date ? dateLabel(item.standard_due_date) : '—'),
            detailHtml('Em uso', useBadge(item) || 'Não vinculada a nenhum boleto ainda'),
            detailHtml('Alertas', gapBadge(item) || 'Sem lacunas detectadas'),
        ].join('');
        rateDetailsModal.show();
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
        const title = `Regra vinculada a ${label}.`;

        return `<span class="badge bg-blue-lt ms-1" title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">Em uso</span>`;
    }

    function gapBadge(item) {
        const status = item.gap_status || 'ok';

        if (status === 'has_gaps') {
            const title = 'Existem lacunas entre faixas ativas desta tabela.';
            return `<span class="badge bg-orange-lt ms-1" title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">Gaps</span>`;
        }

        if (status === 'incomplete') {
            const title = 'Tabela sem faixa aberta final com Sem teto.';
            return `<span class="badge bg-yellow-lt ms-1" title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">Incompleta</span>`;
        }

        return '';
    }

    function initTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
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
            ratesTableBody.innerHTML = '<tr><td colspan="11" class="text-muted">Nenhuma linha CCT cadastrada.</td></tr>';
            return;
        }

        if (filteredRates.length === 0) {
            ratesTableBody.innerHTML = '<tr><td colspan="11" class="text-muted">Nenhuma linha CCT encontrada para os filtros aplicados.</td></tr>';
            return;
        }

        const rows = [];
        let currentGroup = '';
        const moreActionsIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg>';

        filteredRates.forEach((item) => {
            const group = rateTableGroupKey(item);
            if (group !== currentGroup) {
                currentGroup = group;
                rows.push(`
                    <tr class="cct-group-row">
                        <td colspan="11">
                            <div class="fw-semibold cct-group-title">${escapeHtml(rateTableGroupLabel(item))}</div>
                            <div class="small cct-group-subtitle">Linhas abaixo formam a tabela impressa no boleto para este tipo e exercício.</div>
                        </td>
                    </tr>`);
            }

            const isFixed = item.calculation_strategy === 'fixed_by_size';
            const faixaOuPorte = isFixed
                ? sizeLabelById(item.company_size_id)
                : `${money(item.range_start)} — ${item.range_end !== null ? money(item.range_end) : 'Sem teto'}`;
            const aliquotaCell = isFixed ? '—' : escapeHtml(aliquotDisplayLabel(item.aliquot));
            const minimoCell = isFixed ? '—' : money(item.min_amount);
            const maximoCell = isFixed ? '—' : (item.max_amount !== null ? money(item.max_amount) : 'Sem limite');
            const detailsButton = window.SindGAction
                ? window.SindGAction.button('details', item.id, 'i', 'Detalhes', 'btn-outline-secondary')
                : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="details" data-id="${item.id}" title="Detalhes">i</button>`;
            const menuItems = canManageRates ? [
                window.SindGAction ? window.SindGAction.button('edit', item.id, '✎', 'Editar') : `<button class="btn btn-sm" type="button" data-action="edit" data-id="${item.id}">Editar</button>`,
                window.SindGAction ? window.SindGAction.button('description', item.id, 'T', 'Corrigir descrição impressa', 'btn-outline-secondary') : `<button class="btn btn-sm btn-outline-secondary" type="button" data-action="description" data-id="${item.id}">Descrição</button>`,
                window.SindGAction ? window.SindGAction.button('status', item.id, Number(item.status) === 1 ? '⏸' : '▶', Number(item.status) === 1 ? 'Inativar' : 'Ativar', '', `data-status="${Number(item.status) === 1 ? 0 : 1}"`) : `<button class="btn btn-sm" type="button" data-action="status" data-id="${item.id}" data-status="${Number(item.status) === 1 ? 0 : 1}">${Number(item.status) === 1 ? 'Inativar' : 'Ativar'}</button>`,
                window.SindGAction ? window.SindGAction.button('delete', item.id, '×', 'Inativar', 'btn-outline-danger') : `<button class="btn btn-sm btn-outline-danger" type="button" data-action="delete" data-id="${item.id}">Inativar</button>`,
            ].join('') : '';
            const moreButton = menuItems
                ? `<div class="dropdown">
                        <button class="btn btn-sm btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações">
                            ${moreActionsIcon}
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-2">
                            <div class="sindg-actions">${menuItems}</div>
                        </div>
                    </div>`
                : '';

            rows.push(`
            <tr data-rate-id="${item.id}">
                <td>${escapeHtml(item.exercise_year)}</td>
                <td class="fw-semibold d-none-until-1400">${escapeHtml(item.contribution_type_description)} ${useBadge(item)} ${gapBadge(item)}</td>
                <td class="text-muted small d-none-until-1200">${item.decision_date ? dateLabel(item.decision_date) : '—'}</td>
                <td class="text-muted small d-none-until-1300">${item.standard_due_date ? dateLabel(item.standard_due_date) : '—'}</td>
                <td>${faixaOuPorte}${item.row_description ? `<div class="text-muted small">${escapeHtml(item.row_description)}</div>` : ''}</td>
                <td class="d-none-until-900">${aliquotaCell}</td>
                <td>${money(item.add_amount)}</td>
                <td class="d-none-until-1000">${minimoCell}</td>
                <td class="d-none-until-1100">${maximoCell}</td>
                <td>${statusBadge(item.status)}</td>
                <td>
                    <div class="d-flex align-items-center gap-1">${detailsButton}${moreButton}</div>
                </td>
            </tr>`);
        });

        ratesTableBody.innerHTML = rows.join('');
        window.SindGAction?.refresh(ratesTableBody);
        initTooltips();
    }

    function filteredContributionRates() {
        const query = cctFilters.search.value.trim().toLowerCase();
        const type = cctFilters.type.value;
        const year = cctFilters.year.value;
        const use = cctFilters.use.value;
        const gap = cctFilters.gap.value;

        return contributionRates.filter((item) => {
            if (type && String(item.contribution_type_id) !== type) return false;
            if (year && String(item.exercise_year) !== year) return false;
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
        return `Tabela CCT: ${item.contribution_type_description} · Exercício ${item.exercise_year}`;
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
        return `${item.contribution_type_description} / ${item.exercise_year}`;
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
                    key,
                    label: gapLabel(item),
                    status: item.gap_status,
                    gaps: item.gaps || [],
                });
            }
        });

        return Array.from(groups.values());
    }

    function gapDismissStorageKey() {
        return `sindg_cct_gap_dismissed_${cctTenantId}`;
    }

    function gapDismissedKeys() {
        try {
            const raw = localStorage.getItem(gapDismissStorageKey());
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            return [];
        }
    }

    function dismissGapAlert(groupKeys) {
        try {
            localStorage.setItem(gapDismissStorageKey(), JSON.stringify(groupKeys));
        } catch (error) {
            // localStorage indisponível (modo privado, quota etc.) — ignora, alerta só não fica dispensável nesta sessão.
        }
        renderGapAlert();
    }

    function renderGapAlert() {
        const alert = document.getElementById('rateGapsAlert');
        const groups = gapGroupsWithIssues();

        if (groups.length === 0) {
            alert.classList.add('d-none');
            alert.innerHTML = '';
            return;
        }

        const groupKeys = groups.map((group) => group.key);
        const dismissed = gapDismissedKeys();
        const allDismissed = groupKeys.every((key) => dismissed.includes(key));

        if (allDismissed) {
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
            <div class="d-flex justify-content-between align-items-start gap-2">
                <div>
                    <div class="fw-semibold">Atenção: há tabelas CCT progressivas com lacunas ou sem faixa final aberta.</div>
                    <div class="small">O salvamento continua permitido nesta fase, mas contribuintes com capital social fora da cobertura podem ficar sem boleto gerado.</div>
                </div>
                <button class="btn btn-sm btn-outline-secondary flex-shrink-0" type="button" id="dismissGapAlertButton">Dispensar</button>
            </div>
            <ul class="mb-0 mt-2">${items}</ul>
            ${extra}
        `;
        document.getElementById('dismissGapAlertButton')?.addEventListener('click', () => dismissGapAlert(groupKeys));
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
        syncAliquotPreview();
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

                contributionRates = payload.data.filter((item) => Number(item.status) === 1);
                syncFilterOptions();
                renderRates();
            })
            .catch((error) => {
                console.error('Erro ao carregar/renderizar tabelas CCT:', error);
                showToast('Não foi possível carregar linhas CCT.');
            });
    }

    function hideRateOverlapAlert() {
        const alert = document.getElementById('rateOverlapAlert');
        if (!alert) {
            return;
        }
        alert.classList.add('d-none');
        alert.classList.remove('alert-warning');
        alert.classList.add('alert-danger');
        alert.innerHTML = '';
    }

    function showRateOverlapAlert(html, warning = false) {
        const alert = document.getElementById('rateOverlapAlert');
        if (!alert) {
            return;
        }
        alert.classList.remove('d-none', 'alert-danger', 'alert-warning');
        alert.classList.add(warning ? 'alert-warning' : 'alert-danger');
        alert.innerHTML = html;
    }

    function faixaLabel(start, end) {
        const endLabel = end === null || end === undefined || end === '' ? 'Sem teto' : money(end);
        return `${money(start)} – ${endLabel}`;
    }

    function rateCents(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }
        return Math.round(Number(value) * 100);
    }

    function rangesCross(startA, endA, startB, endB) {
        const aEnd = endA === null || endA === undefined || endA === '' ? CCT_OPEN_END : Number(endA);
        const bEnd = endB === null || endB === undefined || endB === '' ? CCT_OPEN_END : Number(endB);
        return Number(startA) <= bEnd && Number(startB) <= aEnd;
    }

    function sameSizeId(left, right) {
        const normalize = (value) => (value === null || value === undefined || value === '' ? null : Number(value));
        return normalize(left) === normalize(right);
    }

    function versionForPayload(payload, original) {
        if (original) {
            return Number(original.version);
        }
        const versions = contributionRates
            .filter((item) => Number(item.contribution_type_id) === Number(payload.contribution_type_id)
                && Number(item.exercise_year) === Number(payload.exercise_year))
            .map((item) => Number(item.version) || 1);
        return versions.length ? Math.max(...versions) : 1;
    }

    function boundaryUnchanged(original, payload) {
        if (!original) {
            return false;
        }
        return rateCents(original.range_start) === rateCents(payload.range_start)
            && rateCents(original.range_end) === rateCents(payload.range_end);
    }

    function loadedConflicts(payload, ignoreId, version) {
        return contributionRates.filter((item) => {
            if (ignoreId && Number(item.id) === Number(ignoreId)) {
                return false;
            }
            if (Number(item.contribution_type_id) !== Number(payload.contribution_type_id)) {
                return false;
            }
            if (Number(item.exercise_year) !== Number(payload.exercise_year)) {
                return false;
            }
            if (Number(item.version) !== Number(version)) {
                return false;
            }
            if (!sameSizeId(item.company_size_id, payload.company_size_id)) {
                return false;
            }
            return rangesCross(payload.range_start, payload.range_end, item.range_start, item.range_end);
        });
    }

    function conflictAlertHtml(conflicts, payload) {
        const items = conflicts.map((item) => {
            const porte = item.company_size_acronym || item.company_size_name
                ? `, porte ${escapeHtml(item.company_size_acronym || item.company_size_name)}`
                : '';
            return `<li>Linha ${escapeHtml(item.id)}: ${escapeHtml(faixaLabel(item.range_start, item.range_end))}${porte}</li>`;
        }).join('');
        const intro = conflicts.map((item) => {
            const porte = item.company_size_acronym || item.company_size_name
                ? `, porte ${item.company_size_acronym || item.company_size_name}`
                : '';
            return `A faixa ${faixaLabel(item.range_start, item.range_end)} (linha ${item.id}${porte}) cruza ${faixaLabel(payload.range_start, payload.range_end)}.`;
        }).join(' ');
        return `<div>${escapeHtml(intro)}</div><ul class="mb-0 mt-2">${items}</ul>`;
    }

    function setRateKeyLocked(locked) {
        document.getElementById('contribution_type_id').disabled = locked;
        document.getElementById('exercise_year').disabled = locked;
        document.getElementById('company_size_id').disabled = locked;
    }

    function setRateSaveBusy(busy) {
        const button = document.getElementById('saveRateButton');
        if (!button) {
            return;
        }

        if (busy) {
            if (!button.dataset.idleLabel) {
                button.dataset.idleLabel = button.textContent.trim() || 'Salvar';
            }
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Salvando…';
            return;
        }

        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.textContent = button.dataset.idleLabel || 'Salvar';
    }

    function showRateSaveLoading() {
        if (rateSaveOverlayShown) {
            return;
        }
        rateSaveOverlayShown = true;

        if (window.SindGLoading) {
            window.SindGLoading.show('Salvando a linha e atualizando a tabela…', {delayMs: 0});
            return;
        }

        let overlay = document.getElementById('rateSaveFallbackOverlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'rateSaveFallbackOverlay';
            overlay.setAttribute('role', 'status');
            overlay.setAttribute('aria-live', 'polite');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:2100;display:none;place-items:center;background:rgba(15,23,42,.28);';
            overlay.innerHTML = '<div style="display:flex;align-items:center;gap:.875rem;padding:1rem 1.125rem;background:#fff;border-radius:8px;border-left:4px solid #f97316;"><span class="spinner-border text-orange" role="status" aria-hidden="true"></span><div><strong>Processando</strong><div class="text-secondary">Salvando a linha e atualizando a tabela…</div></div></div>';
            document.body.appendChild(overlay);
        }
        overlay.style.display = 'grid';
    }

    function hideRateSaveLoading() {
        if (!rateSaveOverlayShown) {
            return;
        }
        rateSaveOverlayShown = false;

        if (window.SindGLoading) {
            window.SindGLoading.hide();
            return;
        }

        const overlay = document.getElementById('rateSaveFallbackOverlay');
        if (overlay) {
            overlay.style.display = 'none';
        }
    }

    function endRateSaveWaiting() {
        rateSaveInFlight = false;
        setRateSaveBusy(false);
        hideRateSaveLoading();
    }

    function openRateModal(item = null) {
        const form = document.getElementById('rateForm');
        const editing = Boolean(item && item.id);
        form.reset();
        hideRateOverlapAlert();
        rateModalSource = editing ? item : null;
        document.getElementById('rate_id').value = editing ? item.id : '';
        document.getElementById('rateModalTitle').textContent = editing ? 'Editar linha CCT' : 'Nova linha CCT';
        fillTypeSelect(item ? item.contribution_type_id : '');
        fillSizeSelect(item ? item.company_size_id : '');

        if (editing) {
            document.getElementById('exercise_year').value = item.exercise_year;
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
            document.getElementById('range_start').value = '0.00';
            document.getElementById('aliquot').value = '0';
            document.getElementById('add_amount').value = '0';
            document.getElementById('min_amount').value = '0';
            document.getElementById('decision_date').value = '';
            document.getElementById('standard_due_date').value = '';
            document.getElementById('row_description').value = '';
        }

        setRateKeyLocked(editing);
        syncAliquotPreview();
        rateModal.show();
    }

    function openRateDescriptionModal(item) {
        if (!rateDescriptionModal || !item) {
            return;
        }

        const isFixed = item.calculation_strategy === 'fixed_by_size';
        const faixaOuPorte = isFixed
            ? sizeLabelById(item.company_size_id)
            : `${money(item.range_start)} — ${item.range_end !== null ? money(item.range_end) : 'Sem teto'}`;

        document.getElementById('rate_description_id').value = item.id;
        document.getElementById('rateDescriptionSubtitle').textContent = `${rateTableGroupLabel(item)} · ${faixaOuPorte}`;
        document.getElementById('rate_description_text').value = item.row_description || '';
        rateDescriptionModal.show();
    }

    rateDetailsModal = new bootstrap.Modal(document.getElementById('rateDetailsModal'));

    if (canManageRates) {
        rateModal = new bootstrap.Modal(document.getElementById('rateModal'));
        rateDescriptionModal = new bootstrap.Modal(document.getElementById('rateDescriptionModal'));

        document.getElementById('contribution_type_id').addEventListener('change', toggleRateFields);
        document.getElementById('aliquot').addEventListener('input', syncAliquotPreview);
        document.getElementById('aliquot').addEventListener('change', syncAliquotPreview);

        document.getElementById('newRateButton').addEventListener('click', () => openRateModal());

        document.getElementById('rateForm').addEventListener('submit', (event) => {
            event.preventDefault();
            if (rateSaveInFlight) {
                return;
            }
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
                decision_date:    document.getElementById('decision_date').value || null,
                standard_due_date: document.getElementById('standard_due_date').value || null,
                row_description:  document.getElementById('row_description').value.trim() || null,
            };
            const original = id && rateModalSource && String(rateModalSource.id) === String(id) ? rateModalSource : null;
            const version = versionForPayload(payload, original);
            const conflicts = loadedConflicts(payload, id, version);
            const unchangedBoundary = boundaryUnchanged(original, payload);

            if (conflicts.length > 0 && !unchangedBoundary) {
                const html = conflictAlertHtml(conflicts, payload);
                showRateOverlapAlert(html);
                showToast(conflicts.map((item) => `A faixa ${faixaLabel(item.range_start, item.range_end)} (linha ${item.id}) cruza ${faixaLabel(payload.range_start, payload.range_end)}.`).join(' '));
                return;
            }

            if (conflicts.length > 0 && unchangedBoundary) {
                showRateOverlapAlert(`<div>A fronteira desta faixa continua cruzada. Início e fim não mudaram, então o salvamento segue.</div>${conflictAlertHtml(conflicts, payload)}`, true);
            } else {
                hideRateOverlapAlert();
            }

            rateSaveInFlight = true;
            setRateSaveBusy(true);
            showRateSaveLoading();

            fetch(`/api/contribution-rates/${id ? `?id=${id}` : ''}`, {
                method: id ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
                .then((response) => response.json().then((body) => ({ok: response.ok, body})))
                .then(({body}) => {
                    const overlaps = body.data && Array.isArray(body.data.overlapping_rates) ? body.data.overlapping_rates : [];
                    if (!body.success) {
                        if (overlaps.length > 0) {
                            showRateOverlapAlert(conflictAlertHtml(overlaps, payload));
                        } else if (body.message) {
                            showRateOverlapAlert(`<div>${escapeHtml(body.message)}</div>`);
                        }
                        showToast(body.message);
                        return null;
                    }
                    rateModal.hide();
                    return loadRates().then(() => {
                        showToast(body.message);
                        if (gapGroupsWithIssues().length > 0) {
                            showToast('Linha CCT salva. Ainda existem alertas de cobertura.');
                        }
                    });
                })
                .catch(() => showToast('Não foi possível salvar a linha CCT.'))
                .finally(() => {
                    endRateSaveWaiting();
                });
        });

        document.getElementById('rateDescriptionForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const button = document.getElementById('saveRateDescriptionButton');
            const id = Number(document.getElementById('rate_description_id').value || 0);
            const rowDescription = document.getElementById('rate_description_text').value.trim() || null;

            if (!id) {
                showToast('Linha CCT inválida para correção.');
                return;
            }

            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/api/contribution-rates/description/?id=${id}`, {
                method: 'PATCH',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({row_description: rowDescription}),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        rateDescriptionModal.hide();
                        loadRates();
                    }
                })
                .catch(() => showToast('Não foi possível corrigir a descrição impressa.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });

    }

    ratesTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const id = Number(button.dataset.id);
        const item = contributionRates.find((rate) => Number(rate.id) === id);

        if (button.dataset.action === 'details' && item) {
            openRateDetails(item);
            return;
        }

        if (button.dataset.action === 'edit' && item) {
            openRateModal(item);
            return;
        }

        if (button.dataset.action === 'description' && item) {
            openRateDescriptionModal(item);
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
                showToast('Linha CCT usada por boletos deve ser versionada ou inativada, não apagada.');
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
                .catch(() => showToast('Não foi possível inativar a linha CCT.'));
        }
    });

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
