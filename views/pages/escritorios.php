<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissionList = is_array($permissions) ? $permissions : [];
$canManage = in_array('tenant.escritorios.manage', $permissionList, true);
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .wizard-step {
        display: none;
    }

    .wizard-step.active {
        display: block;
    }

    .wizard-tabs .nav-link.active {
        border-bottom-color: #F97316;
        color: #F97316;
        font-weight: 600;
    }

    .metric-tile {
        border: 1px solid var(--tblr-border-color);
        border-radius: 6px;
        padding: .75rem;
        min-height: 74px;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Escritórios de Contabilidade</h2>
            </div>
            <?php if ($canManage): ?>
                <div class="col-auto ms-auto">
                    <button class="btn btn-orange" type="button" id="newEscritorioButton">Novo Escritório</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <div class="sindg-filter-grid">
                    <div>
                        <label class="form-label" for="escritoriosListSearch">Buscar</label>
                        <input class="form-control" id="escritoriosListSearch" type="search" placeholder="Escritório, documento, responsável ou contato">
                    </div>
                    <div>
                        <label class="form-label" for="escritoriosStatusFilter">Status</label>
                        <select class="form-select" id="escritoriosStatusFilter">
                            <option value="1" selected>Ativos</option>
                            <option value="0">Inativos</option>
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="escritoriosLegacyImportFilter">Origem</label>
                        <select class="form-select" id="escritoriosLegacyImportFilter">
                            <option value="">Todos</option>
                            <option value="1">Importado de sistema legado</option>
                            <option value="0">Cadastrado no SindG</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="escritoriosFlagFilter">Flags</label>
                        <select class="form-select" id="escritoriosFlagFilter">
                            <option value="">Todos</option>
                            <option value="inactive_with_active_companies">Inativo com contribuintes ativos</option>
                            <option value="missing_email">Sem e-mail cadastrado</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" id="escritoriosTable" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Escritório</th>
                        <th class="d-none-until-1000">Documento</th>
                        <th class="d-none-until-1200">Responsável técnico</th>
                        <th class="d-none-until-1100">Contato</th>
                        <th class="d-none-until-1300">Carteira</th>
                        <th>Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="escritoriosTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="escritorioModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
            <form class="modal-content" id="escritorioForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="escritorioModalTitle">Escritório</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="escritorio_id" name="id">
                    <ul class="nav nav-tabs wizard-tabs mb-3">
                        <li class="nav-item">
                            <button class="nav-link active" type="button" data-step-target="0">Identificação</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" type="button" data-step-target="1">Localização</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" type="button" data-step-target="2">Responsáveis &amp; Contatos</button>
                        </li>
                    </ul>

                    <div class="wizard-step active" data-step="0">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="name">Razão social / Nome <span class="text-danger">*</span></label>
                                <input class="form-control" id="name" name="name" maxlength="150" required>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="trade_name">Nome fantasia</label>
                                <input class="form-control" id="trade_name" name="trade_name" maxlength="180">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="document_type">Tipo de documento</label>
                                <select class="form-select" id="document_type" name="document_type">
                                    <option value="cnpj">CNPJ</option>
                                    <option value="cpf">CPF</option>
                                    <option value="unknown">Não informado</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="document">Documento</label>
                                <input class="form-control" id="document" name="document" maxlength="20">
                                <div class="form-hint text-warning d-none" id="documentDuplicateHint"></div>
                                <div class="form-hint">Para CNPJ, a busca usa BrasilAPI e, quando necessário, CNPJJá público (5 consultas/minuto por IP; possível defasagem de até 45 dias).</div>
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="1">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label" for="zip_code">CEP</label>
                                <input class="form-control" id="zip_code" name="zip_code" maxlength="12">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="uf">UF</label>
                                <input class="form-control text-uppercase" id="uf" name="uf" maxlength="2">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="address">Endereço</label>
                                <input class="form-control" id="address" name="address" maxlength="180">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="number">Número</label>
                                <input class="form-control" id="number" name="number" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="complement">Complemento</label>
                                <input class="form-control" id="complement" name="complement" maxlength="80">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="district">Bairro</label>
                                <input class="form-control" id="district" name="district" maxlength="100">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="city">Cidade</label>
                                <input class="form-control" id="city" name="city" maxlength="100">
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="2">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="responsible_name">Responsável Técnico</label>
                                <input class="form-control" id="responsible_name" name="responsible_name" maxlength="150">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="crc_number">CRC</label>
                                <input class="form-control text-uppercase" id="crc_number" name="crc_number" maxlength="40" aria-describedby="crcHelp">
                                <div class="form-hint" id="crcHelp">Informe quando disponível. O cadastro pode ser concluído sem CRC.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="crc_status">Situação CRC</label>
                                <select class="form-select" id="crc_status" name="crc_status">
                                    <option value="unknown">Não informado</option>
                                    <option value="active">Ativo</option>
                                    <option value="inactive">Inativo</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="responsavel_rh">Responsável (RH)</label>
                                <input class="form-control" id="responsavel_rh" name="responsavel_rh" maxlength="100">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="notes">Observações internas</label>
                                <textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"></textarea>
                                <div class="form-hint">Use apenas informações operacionais necessárias. Não informe dados pessoais sensíveis ou documentos de terceiros sem necessidade.</div>
                            </div>
                        </div>

                        <div class="hr-text mt-3">Contatos</div>
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>E-mail</th>
                                    <th>Telefone</th>
                                    <th>Função</th>
                                    <th>Principal</th>
                                    <th>Ativo</th>
                                </tr>
                                </thead>
                                <tbody id="contactsTableBody"></tbody>
                            </table>
                        </div>
                        <button class="btn btn-sm" type="button" id="addContactButton">Adicionar contato</button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn" id="wizardEscPrevButton">Voltar</button>
                    <button type="button" class="btn btn-orange" id="wizardEscNextButton">Avançar</button>
                    <button type="submit" class="btn btn-orange d-none" id="saveEscritorioButton">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="modal modal-blur fade" id="detailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="detailTitle">Detalhes do Escritório</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3" id="metricsRow"></div>
                <ul class="nav nav-tabs" role="tablist">
                    <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabContacts" type="button">Contatos</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLocation" type="button">Localização</button></li>
                    <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPortfolio" type="button">Contribuintes vinculados</button></li>
                </ul>
                <div class="tab-content pt-3">
                    <div class="tab-pane active" id="tabContacts">
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead><tr><th>Nome</th><th>E-mail</th><th>Telefone</th><th>Função</th><th>Status</th></tr></thead>
                                <tbody id="detailContactsBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tabLocation">
                        <div class="row g-3" id="detailLocationBody"></div>
                    </div>
                    <div class="tab-pane" id="tabPortfolio">
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead><tr><th>Contribuinte</th><th>CNPJ</th><th>REPIS</th><th>Certificado</th><th>Status</th></tr></thead>
                                <tbody id="detailPortfolioBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="reviewCompaniesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Revisar contribuintes vinculados — <span id="reviewCompaniesAccountantName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning" id="reviewCompaniesAlert"></div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table" id="reviewCompaniesTable" data-sindg-paginated data-page-size="25">
                        <thead><tr><th>Contribuinte</th><th>CNPJ</th><th class="w-1"></th></tr></thead>
                        <tbody id="reviewCompaniesBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <label class="form-label mb-0" for="reviewCompaniesDestination">Reatribuir restantes para</label>
                    <select class="form-select" id="reviewCompaniesDestination" style="width:auto"></select>
                    <button type="button" class="btn btn-orange" id="reviewCompaniesBulkButton">Reatribuir restantes</button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn" id="reviewCompaniesRefreshButton">Atualizar lista</button>
                    <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="reviewCompaniesBulkConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirmar reatribuição</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p id="reviewCompaniesBulkConfirmMessage"></p>
                <div class="alert alert-info">Só os contribuintes ainda ativos vinculados a este escritório serão movidos. Quem você já editou individualmente não é afetado.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-orange" id="reviewCompaniesBulkConfirmBtn">Confirmar reatribuição</button>
            </div>
        </div>
    </div>
</div>

<script>
    const canManageEscritorios = <?= $canManage ? 'true' : 'false' ?>;
    const escritoriosTableBody = document.getElementById('escritoriosTableBody');
    const escritoriosListSearch = document.getElementById('escritoriosListSearch');
    const escritoriosLegacyImportFilter = document.getElementById('escritoriosLegacyImportFilter');
    const escritoriosStatusFilter = document.getElementById('escritoriosStatusFilter');
    const escritoriosFlagFilter = document.getElementById('escritoriosFlagFilter');
    const contactsTableBody = document.getElementById('contactsTableBody');
    let escritorios = [];
    let escritoriosTablePager = null;
    let escritorioModal = null;
    let detailModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('detailModal'));
    let reviewCompaniesModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('reviewCompaniesModal'));
    let reviewCompaniesBulkConfirmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('reviewCompaniesBulkConfirmModal'));
    let reviewCompaniesState = {accountantId: null, accountantName: ''};

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
        }[char]));
    }

    function statusBadge(status) {
        return Number(status) === 1
            ? '<span class="badge bg-green-lt">Ativo</span>'
            : '<span class="badge bg-red-lt">Inativo</span>';
    }

    function crcBadge(status) {
        const labels = {active: 'Ativo', inactive: 'Inativo', unknown: 'Não informado'};
        const colors = {active: 'green', inactive: 'red', unknown: 'secondary'};
        const key = labels[status] ? status : 'unknown';
        return `<span class="badge bg-${colors[key]}-lt">${labels[key]}</span>`;
    }

    function yesNoBadge(value, yesLabel = 'Sim', noLabel = 'Não') {
        return Number(value) === 1
            ? `<span class="badge bg-orange-lt">${yesLabel}</span>`
            : `<span class="badge bg-secondary-lt">${noLabel}</span>`;
    }

    function initTooltips() {
        document.querySelectorAll('#escritoriosTableBody [data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
    }

    function inactiveWithActiveCompaniesBadge(item) {
        if (Number(item.status) === 1 || Number(item.contribuintes_ativos || 0) === 0) {
            return '';
        }

        const title = `Escritório inativo, mas ainda tem ${escapeHtml(String(item.contribuintes_ativos))} contribuinte(s) ativo(s) vinculado(s). Se o envio de boleto estiver configurado para ir ao escritório (não ao contribuinte), esses e-mails continuam sendo enviados pra este contato mesmo inativo — revise o vínculo ou a política de envio.`;
        return `<span class="badge bg-orange-lt ms-1" title="${title}" data-bs-toggle="tooltip" aria-label="${title}">contribuintes ativos vinculados</span>`;
    }

    function missingEmailBadge(item) {
        if (!escritorioHasFlag(item, 'missing_email')) {
            return '';
        }

        const title = 'Escritório sem e-mail cadastrado (nem geral, nem de contato). Boletos/mala direta configurados para enviar a este escritório caem no fallback para o contribuinte.';
        return `<span class="badge bg-yellow-lt ms-1" title="${title}" data-bs-toggle="tooltip" aria-label="${title}">sem e-mail</span>`;
    }

    function escritorioHasFlag(item, flag) {
        if (flag === 'inactive_with_active_companies') {
            return Number(item.status) === 0 && Number(item.contribuintes_ativos || 0) > 0;
        }
        if (flag === 'missing_email') {
            return !String(item.email || '').trim() && !String(item.primary_email || '').trim();
        }
        return false;
    }

    function renderEscritorios() {
        const query = normalizeListSearch(escritoriosListSearch?.value || '');
        const legacyImportFilter = escritoriosLegacyImportFilter?.value || '';
        const flagFilter = escritoriosFlagFilter?.value || '';
        const statusFilter = escritoriosStatusFilter?.value ?? '1';
        const rows = escritorios.filter((item) => {
            if (legacyImportFilter !== '' && String(Number(item.is_legacy_import) === 1 ? 1 : 0) !== legacyImportFilter) {
                return false;
            }
            if (flagFilter !== '') {
                // A flag já define o status implicitamente (ex.: só existe em inativos) — o filtro
                // de Status fica desabilitado e ignorado enquanto uma flag estiver selecionada.
                return escritorioHasFlag(item, flagFilter);
            }
            if (statusFilter !== '' && String(Number(item.status) === 1 ? 1 : 0) !== statusFilter) {
                return false;
            }
            if (!query) return true;

            return normalizeListSearch([
                item.name,
                item.trade_name,
                item.document,
                item.responsible_name,
                item.crc_number,
                item.primary_email,
                item.email,
                item.primary_phone,
                item.phone,
            ].join(' ')).includes(query);
        });

        if (rows.length === 0) {
            escritoriosTableBody.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum escritório encontrado.</td></tr>';
            escritoriosTablePager?.refresh();
            return;
        }

        escritoriosTableBody.innerHTML = rows.map((item) => `
            <tr>
                <td class="fw-semibold">${escapeHtml(item.name)} ${Number(item.is_legacy_import) === 1 ? '<span class="badge bg-secondary-lt" title="Importado de sistema legado">legado</span>' : ''}<div class="text-muted small">${escapeHtml(item.trade_name || '')}</div></td>
                <td class="d-none-until-1000">${documentInline(item.document_type, item.document)}</td>
                <td class="d-none-until-1200">${escapeHtml(item.responsible_name || '-')}<div class="text-muted small">CRC ${escapeHtml(item.crc_number || 'não informado')}</div><div>${crcBadge(item.crc_status)}</div></td>
                <td class="d-none-until-1100">${escapeHtml(item.primary_email || item.email || '-')}<div class="text-muted small">${escapeHtml(item.primary_phone || item.phone || '')}</div></td>
                <td class="d-none-until-1300">${escapeHtml(item.total_contribuintes || 0)}<div class="text-muted small">${escapeHtml(item.contribuintes_ativos || 0)} ativos · ${escapeHtml(item.repis_ativos || 0)} REPIS</div></td>
                <td>${statusBadge(item.status)}${inactiveWithActiveCompaniesBadge(item)}${missingEmailBadge(item)}</td>
                <td>
                    <div class="sindg-actions">
                        ${window.SindGAction ? window.SindGAction.button('detail', item.id, 'i', 'Detalhes') : `<button class="btn btn-sm" type="button" data-action="detail" data-id="${item.id}">Detalhes</button>`}
                        ${canManageEscritorios ? `
                            ${window.SindGAction ? window.SindGAction.button('edit', item.id, '✎', 'Editar') : `<button class="btn btn-sm" type="button" data-action="edit" data-id="${item.id}">Editar</button>`}
                            ${window.SindGAction ? window.SindGAction.button('status', item.id, Number(item.status) === 1 ? '⏸' : '▶', Number(item.status) === 1 ? 'Inativar' : 'Ativar', '', `data-status="${Number(item.status) === 1 ? 0 : 1}"`) : `<button class="btn btn-sm" type="button" data-action="status" data-id="${item.id}" data-status="${Number(item.status) === 1 ? 0 : 1}">${Number(item.status) === 1 ? 'Inativar' : 'Ativar'}</button>`}
                            ${window.SindGAction ? window.SindGAction.button('delete', item.id, '×', 'Arquivar', 'btn-outline-danger') : `<button class="btn btn-sm btn-outline-danger" type="button" data-action="delete" data-id="${item.id}">Arquivar</button>`}
                            ${escritorioHasFlag(item, 'inactive_with_active_companies') ? (window.SindGAction
                                ? window.SindGAction.button('review-companies', item.id, '⚠', `Revisar ${item.contribuintes_ativos} contribuinte(s) ativo(s) vinculado(s)`, 'btn-orange')
                                : `<button class="btn btn-sm btn-orange" type="button" data-action="review-companies" data-id="${item.id}">Revisar vínculos</button>`) : ''}
                        ` : ''}
                    </div>
                </td>
            </tr>
        `).join('');

        initTooltips();

        window.SindGCopy?.refresh(escritoriosTableBody);
        window.SindGAction?.refresh(escritoriosTableBody);
        escritoriosTablePager = window.SindGTablePager?.init(document.getElementById('escritoriosTable')) || escritoriosTablePager;
        escritoriosTablePager?.refresh();
    }

    function loadEscritorios() {
        return fetch('/api/escritorios/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                escritorios = payload.data;
                renderEscritorios();
            })
            .catch(() => showToast('Não foi possível carregar os escritórios.'));
    }

    function contactRow(contact = {}) {
        const checked = Number(contact.is_primary || 0) === 1 ? ' checked' : '';
        const active = contact.status === undefined || Number(contact.status) === 1 ? ' checked' : '';
        return `
            <tr>
                <td><input class="form-control form-control-sm" data-contact="name" maxlength="150" value="${escapeHtml(contact.name || '')}"></td>
                <td><input class="form-control form-control-sm" data-contact="email" type="email" maxlength="180" value="${escapeHtml(contact.email || '')}"></td>
                <td><input class="form-control form-control-sm contact-phone-input" data-contact="phone" maxlength="20" value="${escapeHtml(contact.phone || '')}"></td>
                <td><input class="form-control form-control-sm" data-contact="contact_role" maxlength="80" value="${escapeHtml(contact.contact_role || '')}"></td>
                <td class="text-center"><input class="form-check-input" type="radio" name="primary_contact"${checked}></td>
                <td>
                    <label class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" data-contact="status"${active}>
                        <span class="form-check-label small">Ativo</span>
                    </label>
                    <button class="btn btn-sm btn-outline-danger mt-1" type="button" data-remove-contact>Remover</button>
                </td>
            </tr>
        `;
    }

    function setFormValues(accountant = {}) {
        ['name', 'trade_name', 'document', 'crc_number', 'responsible_name', 'responsavel_rh', 'zip_code', 'address', 'number', 'complement', 'district', 'city', 'uf', 'notes'].forEach((field) => {
            document.getElementById(field).value = accountant[field] || '';
        });
        document.getElementById('document_type').value = accountant.document_type || 'cnpj';
        document.getElementById('crc_status').value = accountant.crc_status || 'unknown';
    }

    function collectContacts() {
        return Array.from(contactsTableBody.querySelectorAll('tr')).map((row) => ({
            name: row.querySelector('[data-contact="name"]').value.trim(),
            email: row.querySelector('[data-contact="email"]').value.trim(),
            phone: row.querySelector('[data-contact="phone"]').value.trim(),
            contact_role: row.querySelector('[data-contact="contact_role"]').value.trim(),
            is_primary: row.querySelector('input[name="primary_contact"]').checked ? 1 : 0,
            status: row.querySelector('[data-contact="status"]').checked ? 1 : 0,
        }));
    }

    function collectPayload() {
        const fields = ['name', 'trade_name', 'document_type', 'document', 'crc_number', 'crc_status', 'responsible_name', 'responsavel_rh', 'zip_code', 'address', 'number', 'complement', 'district', 'city', 'uf', 'notes'];
        const payload = {};
        fields.forEach((field) => payload[field] = document.getElementById(field).value.trim());
        payload.document = normalizeDocument(payload.document, payload.document_type);
        payload.crc_number = normalizeCrc(payload.crc_number);
        payload.contacts = collectContacts();
        return payload;
    }

    function documentLabel(type, documentValue) {
        if (!documentValue) {
            return '-';
        }

        const label = type === 'cpf' ? 'CPF' : (type === 'cnpj' ? 'CNPJ' : 'Doc.');

        return `${label}: ${documentValue}`;
    }

    function documentInline(type, documentValue) {
        if (!documentValue) {
            return '<span class="text-muted">-</span>';
        }

        const label = type === 'cpf' ? 'CPF' : (type === 'cnpj' ? 'CNPJ' : 'Documento');

        return window.SindGCopy
            ? `<span class="d-inline-flex align-items-center gap-1"><span>${escapeHtml(label)}: </span>${window.SindGCopy.inlineDocument(documentValue, label)}</span>`
            : escapeHtml(documentLabel(type, documentValue));
    }

    function normalizeDocument(value, type) {
        if (type === 'cpf') {
            return formatCpf(value);
        }

        if (type === 'cnpj' && window.SindGCnpjLookup) {
            return window.SindGCnpjLookup.formatCnpj(value);
        }

        return String(value || '').trim().slice(0, 20);
    }

    function formatCpf(value) {
        const digits = String(value || '').replace(/\D/g, '').slice(0, 11);

        if (digits.length <= 3) return digits;
        if (digits.length <= 6) return `${digits.slice(0, 3)}.${digits.slice(3)}`;
        if (digits.length <= 9) return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6)}`;
        return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}-${digits.slice(9)}`;
    }

    function detailField(label, value, cols = 'col-md-4') {
        return `
            <div class="${cols}">
                <div class="text-muted small">${escapeHtml(label)}</div>
                <div class="fw-medium">${escapeHtml(value || '-')}</div>
            </div>
        `;
    }

    function detailHtml(label, html, cols = 'col-md-4') {
        return `
            <div class="${cols}">
                <div class="text-muted small">${escapeHtml(label)}</div>
                <div class="fw-medium">${html || '-'}</div>
            </div>
        `;
    }

    function normalizeCrc(value) {
        return String(value || '')
            .trim()
            .toUpperCase()
            .replace(/[^A-Z0-9 .\/-]/g, '')
            .replace(/\s+/g, ' ')
            .slice(0, 40)
            .trim();
    }

    function normalizedDocument(value) {
        return String(value || '').replace(/[^A-Z0-9]/gi, '').toUpperCase();
    }

    function normalizeListSearch(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function findDuplicateEscritorioDocument(value) {
        const clean = normalizedDocument(value);
        const currentId = Number(document.getElementById('escritorio_id')?.value || 0);

        if (clean.length < 11) {
            return null;
        }

        return escritorios.find((item) => {
            if (Number(item.id) === currentId) {
                return false;
            }

            return normalizedDocument(item.document) === clean;
        }) || null;
    }

    function refreshDocumentDuplicateHint() {
        const hint = document.getElementById('documentDuplicateHint');
        if (!hint) {
            return;
        }

        const duplicate = findDuplicateEscritorioDocument(document.getElementById('document').value);
        hint.classList.toggle('d-none', !duplicate);
        hint.textContent = duplicate
            ? `Documento já aparece no escritório ${duplicate.name || 'existente'}. Revise antes de salvar.`
            : '';
    }

    function formatPhone(value) {
        const digits = value.replace(/\D/g, '').slice(0, 11);
        if (digits.length === 0) return '';
        if (digits.length <= 2) return `(${digits}`;
        if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
        if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
        return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
    }

    let currentEscStep = 0;
    const ESC_TOTAL_STEPS = 3;

    function setEscritorioWizardStep(step) {
        currentEscStep = Math.max(0, Math.min(ESC_TOTAL_STEPS - 1, step));
        document.querySelectorAll('#escritorioModal .wizard-step').forEach((el) => {
            el.classList.toggle('active', Number(el.dataset.step) === currentEscStep);
        });
        document.querySelectorAll('#escritorioModal [data-step-target]').forEach((el) => {
            el.classList.toggle('active', Number(el.dataset.stepTarget) === currentEscStep);
        });
        document.getElementById('wizardEscPrevButton').disabled = currentEscStep === 0;
        document.getElementById('wizardEscNextButton').classList.toggle('d-none', currentEscStep === ESC_TOTAL_STEPS - 1);
        document.getElementById('saveEscritorioButton').classList.toggle('d-none', currentEscStep !== ESC_TOTAL_STEPS - 1);
    }

    function validateEscStep(step) {
        let valid = true;
        if (step === 0) {
            const el = document.getElementById('name');
            const empty = !el.value.trim();
            el.classList.toggle('is-invalid', empty);
            if (empty) valid = false;
        }
        return valid;
    }

    function openEditModal(detail = null) {
        const form = document.getElementById('escritorioForm');
        form.reset();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        document.getElementById('documentDuplicateHint')?.classList.add('d-none');
        document.getElementById('escritorio_id').value = detail ? detail.accountant.id : '';
        document.getElementById('escritorioModalTitle').textContent = detail ? 'Editar Escritório' : 'Novo Escritório';
        setFormValues(detail ? detail.accountant : {});
        contactsTableBody.innerHTML = (detail && detail.contacts.length ? detail.contacts : [{}]).map(contactRow).join('');
        setEscritorioWizardStep(0);
        escritorioModal.show();
    }

    function openDetail(id) {
        fetch(`/api/escritorios/?id=${id}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const data = payload.data;
                document.getElementById('detailTitle').textContent = data.accountant.name || 'Escritório';
                const metrics = data.metrics || {};
                document.getElementById('metricsRow').innerHTML = [
                    ['Contribuintes', metrics.total_contribuintes || 0],
                    ['Ativos', metrics.contribuintes_ativos || 0],
                    ['Certificados bloqueados', metrics.certificados_bloqueados || 0],
                    ['REPIS', metrics.repis_ativos || 0],
                ].map(([label, value]) => `<div class="col-md-3"><div class="metric-tile"><div class="text-muted small">${escapeHtml(label)}</div><div class="h2 mb-0">${escapeHtml(value)}</div></div></div>`).join('');
                document.getElementById('detailContactsBody').innerHTML = (data.contacts || []).length
                    ? data.contacts.map((contact) => `<tr><td>${escapeHtml(contact.name || '-')}</td><td>${escapeHtml(contact.email || '-')}</td><td>${escapeHtml(contact.phone || '-')}</td><td>${escapeHtml(contact.contact_role || '-')}</td><td>${statusBadge(contact.status)}</td></tr>`).join('')
                    : '<tr><td colspan="5" class="text-muted">Nenhum contato cadastrado.</td></tr>';
                const accountant = data.accountant || {};
                document.getElementById('detailLocationBody').innerHTML = [
                    detailHtml('Documento', documentInline(accountant.document_type, accountant.document)),
                    detailField('CEP', accountant.zip_code),
                    detailField('UF', accountant.uf),
                    detailField('Cidade', accountant.city),
                    detailField('Endereço', accountant.address, 'col-md-8'),
                    detailField('Número', accountant.number, 'col-md-4'),
                    detailField('Bairro', accountant.district),
                    detailField('Complemento', accountant.complement),
                ].join('');
                document.getElementById('detailPortfolioBody').innerHTML = (data.companies || []).length
                    ? data.companies.map((company) => `<tr><td>${escapeHtml(company.razao_social)}<div class="text-muted small">${escapeHtml(company.nome_fantasia || '')}</div></td><td>${window.SindGCopy ? window.SindGCopy.inlineDocument(company.cnpj, 'CNPJ') : escapeHtml(company.cnpj)}</td><td>${yesNoBadge(company.status_repis)}</td><td>${yesNoBadge(company.certificate_blocked, 'Bloqueado', 'Liberado')}</td><td>${statusBadge(company.status)}</td></tr>`).join('')
                    : '<tr><td colspan="5" class="text-muted">Nenhum contribuinte vinculado.</td></tr>';
                window.SindGCopy?.refresh(document.getElementById('detailModal'));
                detailModal.show();
            })
            .catch(() => showToast('Não foi possível carregar o escritório.'));
    }

    function renderReviewCompanies(data) {
        document.getElementById('reviewCompaniesAccountantName').textContent = data.accountant.name || '';
        document.getElementById('reviewCompaniesAlert').textContent = data.count > 0
            ? `${data.count} contribuinte(s) ativo(s) ainda vinculado(s) a este escritório inativo. Edite individualmente quem já tem novo contador, ou reatribua o restante em massa.`
            : 'Nenhum contribuinte ativo restante vinculado a este escritório.';

        document.getElementById('reviewCompaniesBody').innerHTML = (data.companies || []).length
            ? data.companies.map((company) => `
                <tr>
                    <td>${escapeHtml(company.razao_social)}<div class="text-muted small">${escapeHtml(company.nome_fantasia || '')}</div></td>
                    <td>${window.SindGCopy ? window.SindGCopy.inlineDocument(company.cnpj, 'CNPJ') : escapeHtml(company.cnpj)}</td>
                    <td><a class="btn btn-sm" href="/app/contribuintes?edit_company_id=${company.id}" target="_blank" rel="noopener">Editar</a></td>
                </tr>`).join('')
            : '<tr><td colspan="3" class="text-muted">Nenhum contribuinte ativo restante.</td></tr>';

        const bulkButton = document.getElementById('reviewCompaniesBulkButton');
        if (bulkButton) {
            bulkButton.disabled = data.count === 0;
        }

        window.SindGCopy?.refresh(document.getElementById('reviewCompaniesModal'));
    }

    function fetchReviewCompanies(accountantId) {
        return fetch(`/api/escritorios/active-companies/?id=${accountantId}`)
            .then((response) => response.json());
    }

    function refreshReviewCompaniesModal() {
        if (!reviewCompaniesState.accountantId) {
            return;
        }

        fetchReviewCompanies(reviewCompaniesState.accountantId)
            .then((payload) => {
                if (payload.success) {
                    renderReviewCompanies(payload.data);
                }
            })
            .catch(() => showToast('Não foi possível atualizar a lista.'));
    }

    function openReviewCompaniesModal(accountantId) {
        fetchReviewCompanies(accountantId)
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                reviewCompaniesState.accountantId = accountantId;
                reviewCompaniesState.accountantName = payload.data.accountant.name || '';
                renderReviewCompanies(payload.data);

                const destinationSelect = document.getElementById('reviewCompaniesDestination');
                const destinations = escritorios.filter((item) => Number(item.status) === 1 && Number(item.id) !== Number(accountantId));
                destinationSelect.innerHTML = '<option value="">Selecione...</option>' + destinations
                    .map((item) => `<option value="${item.id}">${escapeHtml(item.name)}</option>`)
                    .join('');
                window.SindGSearchableSelect?.enhance(destinationSelect, {
                    placeholder: 'Buscar escritório',
                    emptyText: 'Escritório não encontrado.',
                    allowClear: false,
                });

                reviewCompaniesModal.show();
            })
            .catch(() => showToast('Não foi possível carregar os contribuintes vinculados.'));
    }

    document.getElementById('reviewCompaniesRefreshButton')?.addEventListener('click', () => {
        refreshReviewCompaniesModal();
    });

    document.getElementById('reviewCompaniesBulkButton')?.addEventListener('click', () => {
        const destinationId = Number(document.getElementById('reviewCompaniesDestination')?.value || 0);
        if (destinationId <= 0) {
            showToast('Selecione o escritório de destino.');
            return;
        }

        const destinationName = escritorios.find((item) => Number(item.id) === destinationId)?.name || '';
        document.getElementById('reviewCompaniesBulkConfirmMessage').textContent =
            `Tem certeza que deseja reatribuir os contribuintes ativos restantes de "${reviewCompaniesState.accountantName}" para "${destinationName}"?`;
        document.getElementById('reviewCompaniesBulkConfirmBtn').dataset.destinationId = String(destinationId);
        reviewCompaniesBulkConfirmModal.show();
    });

    document.getElementById('reviewCompaniesBulkConfirmBtn')?.addEventListener('click', (event) => {
        const button = event.currentTarget;
        const destinationId = Number(button.dataset.destinationId || 0);
        button.classList.add('btn-loading');
        button.disabled = true;

        fetch(`/api/escritorios/reassign-companies/?id=${reviewCompaniesState.accountantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({destination_accountant_id: destinationId}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    reviewCompaniesBulkConfirmModal.hide();
                    refreshReviewCompaniesModal();
                    loadEscritorios();
                }
            })
            .catch(() => showToast('Não foi possível reatribuir os contribuintes.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    if (canManageEscritorios) {
        escritorioModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('escritorioModal'));

        if (window.SindGCepLookup) {
            window.SindGCepLookup.bind({
                zipSelector: '#zip_code',
                fields: {
                    zipCode: '#zip_code',
                    address: '#address',
                    district: '#district',
                    city: '#city',
                    uf: '#uf',
                },
                resolveCity: true,
                preserveCityOnNotFound: true,
                onCityNotFound: (message) => showToast(`${message}. O endereço do escritório será mantido apenas para comunicação.`),
            });
        }

        if (window.SindGCnpjLookup) {
            window.SindGCnpjLookup.bind({
                cnpjSelector: '#document',
                enabled: () => document.getElementById('document_type').value === 'cnpj',
                fields: {
                    razaoSocial: '#name',
                    nomeFantasia: '#trade_name',
                    zipCode: '#zip_code',
                    address: '#address',
                    number: '#number',
                    district: '#district',
                    complement: '#complement',
                    phone: '#contactsTableBody tr:first-child [data-contact="phone"]',
                    email: '#contactsTableBody tr:first-child [data-contact="email"]',
                },
                onFetched: (data, metadata) => {
                    const firstRow = contactsTableBody.querySelector('tr:first-child');
                    const hasContact = firstRow && (
                        firstRow.querySelector('[data-contact="email"]')?.value.trim()
                        || firstRow.querySelector('[data-contact="phone"]')?.value.trim()
                    );
                    if (hasContact && !contactsTableBody.querySelector('input[name="primary_contact"]:checked')) {
                        const primary = firstRow.querySelector('input[name="primary_contact"]');
                        if (primary) primary.checked = true;
                    }
                    if (metadata && metadata.warnings && metadata.warnings.length) {
                        showToast(metadata.warnings[0]);
                    }
                },
            });
        }

        document.getElementById('newEscritorioButton').addEventListener('click', () => openEditModal());
        document.getElementById('addContactButton').addEventListener('click', () => contactsTableBody.insertAdjacentHTML('beforeend', contactRow()));

        document.getElementById('name').addEventListener('input', () => {
            document.getElementById('name').classList.remove('is-invalid');
        });

        document.getElementById('wizardEscPrevButton').addEventListener('click', () => setEscritorioWizardStep(currentEscStep - 1));
        document.getElementById('wizardEscNextButton').addEventListener('click', () => {
            if (!validateEscStep(currentEscStep)) return;
            setEscritorioWizardStep(currentEscStep + 1);
        });
        document.querySelectorAll('#escritorioModal [data-step-target]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = Number(btn.dataset.stepTarget);
                if (target > currentEscStep && !validateEscStep(currentEscStep)) return;
                setEscritorioWizardStep(target);
            });
        });

        contactsTableBody.addEventListener('input', (event) => {
            if (event.target.matches('.contact-phone-input')) {
                event.target.value = formatPhone(event.target.value);
            }
        });

        document.getElementById('crc_number').addEventListener('input', (event) => {
            const cursor = event.target.selectionStart;
            event.target.value = normalizeCrc(event.target.value);
            event.target.setSelectionRange(cursor, cursor);
        });

        document.getElementById('document').addEventListener('input', (event) => {
            const type = document.getElementById('document_type').value;

            if (type === 'cpf') {
                event.target.value = formatCpf(event.target.value);
            } else if (type === 'cnpj' && window.SindGCnpjLookup) {
                event.target.value = window.SindGCnpjLookup.formatCnpj(event.target.value);
            }

            refreshDocumentDuplicateHint();
        });

        document.getElementById('document_type').addEventListener('change', () => {
            const input = document.getElementById('document');
            input.value = normalizeDocument(input.value, document.getElementById('document_type').value);
            refreshDocumentDuplicateHint();
        });

        contactsTableBody.addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-contact]');
            if (button) {
                button.closest('tr').remove();
            }
        });

        document.getElementById('escritorioForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const id = document.getElementById('escritorio_id').value;
            const button = document.getElementById('saveEscritorioButton');
            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/api/escritorios/${id ? `?id=${id}` : ''}`, {
                method: id ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(collectPayload()),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        escritorioModal.hide();
                        loadEscritorios();
                    }
                })
                .catch(() => showToast('Não foi possível salvar o escritório.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });
    }

    escritoriosTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const id = Number(button.dataset.id);

        if (button.dataset.action === 'detail') {
            openDetail(id);
            return;
        }

        if (!canManageEscritorios) {
            return;
        }

        if (button.dataset.action === 'edit') {
            fetch(`/api/escritorios/?id=${id}`)
                .then((response) => response.json())
                .then((payload) => payload.success ? openEditModal(payload.data) : showToast(payload.message))
                .catch(() => showToast('Não foi possível carregar o escritório.'));
            return;
        }

        if (button.dataset.action === 'status') {
            fetch(`/api/escritorios/status/?id=${id}`, {
                method: 'PATCH',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({status: Number(button.dataset.status)}),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        loadEscritorios();
                    }
                })
                .catch(() => showToast('Não foi possível alterar o status.'));
            return;
        }

        if (button.dataset.action === 'delete') {
            fetch(`/api/escritorios/?id=${id}`, {method: 'DELETE'})
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        loadEscritorios();
                    }
                })
                .catch(() => showToast('Não foi possível arquivar o escritório.'));
            return;
        }

        if (button.dataset.action === 'review-companies') {
            openReviewCompaniesModal(id);
        }
    });

    escritoriosListSearch?.addEventListener('input', () => {
        renderEscritorios();
        escritoriosTablePager?.setPage(1);
    });

    escritoriosLegacyImportFilter?.addEventListener('change', () => {
        renderEscritorios();
        escritoriosTablePager?.setPage(1);
    });

    escritoriosStatusFilter?.addEventListener('change', () => {
        renderEscritorios();
        escritoriosTablePager?.setPage(1);
    });

    escritoriosFlagFilter?.addEventListener('change', () => {
        const flagActive = escritoriosFlagFilter.value !== '';
        if (escritoriosStatusFilter) {
            escritoriosStatusFilter.disabled = flagActive;
            escritoriosStatusFilter.title = flagActive ? 'Ignorado enquanto uma flag estiver selecionada — a flag já define o status.' : '';
        }
        renderEscritorios();
        escritoriosTablePager?.setPage(1);
    });

    function openEscritorioFromQuery() {
        if (!canManageEscritorios) {
            return;
        }

        const id = Number(new URLSearchParams(window.location.search).get('edit_accountant_id') || 0);
        if (id <= 0) {
            return;
        }

        fetch(`/api/escritorios/?id=${encodeURIComponent(id)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Escritório indicado para saneamento não foi encontrado.');
                    return;
                }
                openEditModal(payload.data);
            })
            .catch(() => showToast('Não foi possível abrir o escritório para edição.'));
    }

    loadEscritorios().then(openEscritorioFromQuery);
</script>
