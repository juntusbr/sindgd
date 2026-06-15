<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
?>

<style>
    .import-step { display: none; }
    .import-step.active { display: block; }

    .preview-action-insert  { color: #2fb344; font-weight: 600; }
    .preview-action-update  { color: #f76707; font-weight: 600; }
    .preview-action-skip    { color: #6c757d; }
    .preview-action-error   { color: #d63939; font-weight: 600; }

    .quality-flag { font-size: .75rem; }
    .progress-bar-animated { transition: width .4s ease; }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Importação CSV</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        <div id="alertBanner" class="d-none mb-3"></div>

        <!-- Passo 1: Upload -->
        <div id="stepUpload" class="import-step active">
            <div class="row">
                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Selecionar arquivo e tipo</h3>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label required" for="importType">Tipo de importação</label>
                                <select class="form-select" id="importType" name="type">
                                    <option value="">— Selecione —</option>
                                    <option value="contribuintes">Contribuintes (Empresas)</option>
                                    <option value="escritorios">Escritórios Contábeis</option>
                                    <option value="cidades">Cidades (Cadastro Base)</option>
                                    <option value="cnaes">CNAEs (Cadastro Base)</option>
                                    <option value="regimes">Regimes Tributários (Cadastro Base)</option>
                                    <option value="portes">Portes de Empresa (Cadastro Base)</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label required" for="csvFile">Arquivo CSV</label>
                                <input type="file" class="form-control" id="csvFile" accept=".csv,text/csv">
                                <div class="form-hint">UTF-8 ou ISO-8859-1, separador vírgula ou ponto-e-vírgula. Máx. 5 MB.</div>
                            </div>
                            <div class="d-flex gap-2">
                                <button class="btn btn-primary" id="btnPreview" disabled>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    Pré-visualizar
                                </button>
                                <button class="btn btn-outline-secondary" id="btnTemplate" disabled>
                                    <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"></path><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z"></path><path d="M9 9l1 0"></path><path d="M9 13l6 0"></path><path d="M9 17l6 0"></path></svg>
                                    Baixar Modelo
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title">Como funciona</h3></div>
                        <div class="card-body">
                            <ol class="m-0 ps-3 small text-muted" style="line-height:1.8">
                                <li>Escolha o tipo de cadastro que deseja importar.</li>
                                <li>Baixe o modelo CSV e preencha com seus dados.</li>
                                <li>Faça upload do arquivo e clique em <strong>Pré-visualizar</strong>.</li>
                                <li>Revise o resultado: inserções, atualizações e avisos.</li>
                                <li>Confirme para aplicar as alterações.</li>
                            </ol>
                            <hr class="my-3">
                            <p class="small text-muted mb-0">
                                Registros com erro de validação são ignorados automaticamente.
                                Linhas sem alteração (idênticas ao cadastro existente) também são puladas.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Progresso do upload -->
            <div id="uploadProgress" class="d-none mt-3">
                <div class="card">
                    <div class="card-body py-3">
                        <div class="d-flex align-items-center gap-3">
                            <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                            <span id="uploadProgressLabel" class="text-muted">Processando arquivo…</span>
                        </div>
                        <div class="progress mt-2" style="height:4px">
                            <div class="progress-bar progress-bar-animated bg-primary w-100"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Passo 2: Preview -->
        <div id="stepPreview" class="import-step">
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center gap-3 flex-wrap">
                    <h3 class="card-title mb-0">Pré-visualização</h3>
                    <div class="ms-auto d-flex gap-2 flex-wrap">
                        <span class="badge bg-green-lt" id="badgeInsert">0 inserções</span>
                        <span class="badge bg-orange-lt" id="badgeUpdate">0 atualizações</span>
                        <span class="badge bg-secondary-lt" id="badgeSkip">0 sem alteração</span>
                        <span class="badge bg-red-lt" id="badgeError">0 erros</span>
                        <span class="badge bg-yellow-lt" id="badgeWarning">0 avisos</span>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-sm card-table" id="previewTable">
                        <thead>
                            <tr>
                                <th style="width:60px">Linha</th>
                                <th style="width:100px">Ação</th>
                                <th>Identificador</th>
                                <th>Avisos / Erros</th>
                            </tr>
                        </thead>
                        <tbody id="previewBody"></tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <div class="row align-items-center">
                        <div class="col">
                            <div id="inactivateAbsentWrapper" class="d-none">
                                <label class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" id="chkInactivateAbsent">
                                    <span class="form-check-label">
                                        Inativar registros ausentes no arquivo
                                        <span class="text-muted small">(cadastros não listados serão marcados como inativos)</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                        <div class="col-auto d-flex gap-2">
                            <button class="btn btn-outline-secondary" id="btnBack">
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6l6 6"></path></svg>
                                Voltar
                            </button>
                            <button class="btn btn-success" id="btnApply" disabled>
                                <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5l10 -10"></path></svg>
                                Confirmar Importação
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Passo 3: Resultado -->
        <div id="stepResult" class="import-step">
            <div class="card">
                <div class="card-body text-center py-5">
                    <div id="resultIcon" class="mb-3"></div>
                    <h3 id="resultTitle" class="mb-1"></h3>
                    <p id="resultMessage" class="text-muted mb-4"></p>
                    <button class="btn btn-primary" id="btnNewImport">Nova Importação</button>
                </div>
            </div>
        </div>

        <!-- Exportação CSV -->
        <div class="card mt-3">
            <div class="card-header">
                <h3 class="card-title">Exportar Dados</h3>
                <div class="card-subtitle">Baixe um CSV pronto para editar e reimportar.</div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-4">
                        <label class="form-label">Tipo</label>
                        <select class="form-select" id="exportType">
                            <option value="contribuintes">Contribuintes</option>
                            <option value="escritorios">Escritórios</option>
                            <option value="cidades">Cidades</option>
                            <option value="cnaes">CNAEs</option>
                            <option value="regimes">Regimes Tributários</option>
                            <option value="portes">Portes de Empresa</option>
                        </select>
                    </div>
                    <div class="col-sm-2" id="exportFilterStatus">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="exportStatus">
                            <option value="">Todos</option>
                            <option value="1">Ativos</option>
                            <option value="0">Inativos</option>
                        </select>
                    </div>
                    <div class="col-sm-3 export-filter-contribuintes" id="exportFilterAdimplencia">
                        <label class="form-label">Adimplência</label>
                        <select class="form-select" id="exportAdimplencia">
                            <option value="">Todos</option>
                            <option value="em_dia">Em dia</option>
                            <option value="inadimplente">Inadimplente</option>
                        </select>
                    </div>
                    <div class="col-sm-3 export-filter-contribuintes">
                        <label class="form-label">Escritório</label>
                        <select class="form-select" id="exportAccountant">
                            <option value="">Todos</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="card-footer">
                <button class="btn btn-success" id="btnExport">
                    <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2"/><polyline points="7 11 12 16 17 11"/><line x1="12" y1="4" x2="12" y2="16"/></svg>
                    Baixar CSV
                </button>
            </div>
        </div>

    </div>
</div>

<script>
(function () {
    'use strict';

    const elType     = document.getElementById('importType');
    const elFile     = document.getElementById('csvFile');
    const btnPreview = document.getElementById('btnPreview');
    const btnTemplate = document.getElementById('btnTemplate');
    const btnBack    = document.getElementById('btnBack');
    const btnApply   = document.getElementById('btnApply');
    const btnNew     = document.getElementById('btnNewImport');

    const stepUpload  = document.getElementById('stepUpload');
    const stepPreview = document.getElementById('stepPreview');
    const stepResult  = document.getElementById('stepResult');
    const progress    = document.getElementById('uploadProgress');
    const alertBanner = document.getElementById('alertBanner');

    const inactivateWrapper = document.getElementById('inactivateAbsentWrapper');
    const chkInactivate     = document.getElementById('chkInactivateAbsent');

    const previewBody  = document.getElementById('previewBody');
    const badgeInsert  = document.getElementById('badgeInsert');
    const badgeUpdate  = document.getElementById('badgeUpdate');
    const badgeSkip    = document.getElementById('badgeSkip');
    const badgeError   = document.getElementById('badgeError');
    const badgeWarning = document.getElementById('badgeWarning');

    let currentToken  = null;
    let currentType   = null;
    let hasApplicable = false;

    const typesWithInactivate = ['contribuintes', 'escritorios'];

    function showAlert(msg, type = 'danger') {
        alertBanner.className = `alert alert-${type} mb-3`;
        alertBanner.textContent = msg;
        alertBanner.classList.remove('d-none');
    }

    function hideAlert() {
        alertBanner.classList.add('d-none');
    }

    function showStep(step) {
        [stepUpload, stepPreview, stepResult].forEach(s => s.classList.remove('active'));
        step.classList.add('active');
    }

    function updateButtons() {
        const hasType = elType.value !== '';
        const hasFile = elFile.files.length > 0;
        btnPreview.disabled  = !(hasType && hasFile);
        btnTemplate.disabled = !hasType;
    }

    elType.addEventListener('change', updateButtons);
    elFile.addEventListener('change', updateButtons);

    btnTemplate.addEventListener('click', () => {
        const type = elType.value;
        if (!type) return;
        window.location.href = `/api/csv-import/template?type=${encodeURIComponent(type)}`;
    });

    btnPreview.addEventListener('click', async () => {
        const type = elType.value;
        const file = elFile.files[0];
        if (!type || !file) return;

        hideAlert();
        progress.classList.remove('d-none');
        btnPreview.disabled = true;

        const form = new FormData();
        form.append('type', type);
        form.append('file', file);

        try {
            const res = await fetch('/api/csv-import/preview/', { method: 'POST', body: form });
            const json = await res.json();

            if (!json.success) {
                showAlert(json.message || 'Erro ao processar o arquivo.');
                return;
            }

            renderPreview(json.data, type);
            showStep(stepPreview);
        } catch (e) {
            showAlert('Erro de comunicação com o servidor. Tente novamente.');
        } finally {
            progress.classList.add('d-none');
            btnPreview.disabled = false;
        }
    });

    function renderPreview(data, type) {
        currentToken = data.token;
        currentType  = type;

        const s = data.summary || {};
        const toCreate = s.to_create || 0;
        const toUpdate = s.to_update || 0;
        const rejected = s.rejected  || 0;
        const warnings = s.warnings  || 0;

        badgeInsert.textContent  = `${toCreate} inserção${toCreate !== 1 ? 'ões' : ''}`;
        badgeUpdate.textContent  = `${toUpdate} atualização${toUpdate !== 1 ? 'ões' : ''}`;
        badgeSkip.textContent    = `${(s.total || 0) - toCreate - toUpdate - rejected} sem alteração`;
        badgeError.textContent   = `${rejected} erro${rejected !== 1 ? 's' : ''}`;
        badgeWarning.textContent = `${warnings} aviso${warnings !== 1 ? 's' : ''}`;

        hasApplicable = (toCreate + toUpdate) > 0;
        btnApply.disabled = !hasApplicable || rejected > 0;

        inactivateWrapper.classList.toggle('d-none', !typesWithInactivate.includes(type));
        chkInactivate.checked = false;

        previewBody.innerHTML = '';
        (data.rows || []).forEach(row => {
            const tr = document.createElement('tr');

            const action = row.action || 'reject';
            const actionClass = {
                create: 'preview-action-insert',
                update: 'preview-action-update',
                reject: 'preview-action-error',
            }[action] || 'preview-action-skip';

            const actionLabel = {
                create: 'Inserir',
                update: 'Atualizar',
                reject: 'Erro',
            }[action] || 'Ignorar';

            const flags = (row.quality_flags || []).map(f =>
                `<span class="badge bg-warning-lt text-warning quality-flag me-1">${escapeHtml(f)}</span>`
            ).join('');

            const errors = (row.errors || []).map(e =>
                `<span class="text-danger small d-block">${escapeHtml(e)}</span>`
            ).join('');

            const d = row.data || {};
            const identifier = d.cnpj || d.document || d.cnae_code || d.name || '—';

            tr.innerHTML = `
                <td class="text-muted">${row._line || ''}</td>
                <td><span class="${actionClass}">${actionLabel}</span></td>
                <td class="text-muted small">${escapeHtml(identifier)}</td>
                <td>${flags}${errors}</td>
            `;
            previewBody.appendChild(tr);
        });
    }

    btnBack.addEventListener('click', () => {
        currentToken = null;
        showStep(stepUpload);
        hideAlert();
    });

    btnApply.addEventListener('click', async () => {
        if (!currentToken) return;

        btnApply.disabled = true;
        btnApply.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Importando…';

        const body = {
            token: currentToken,
            type:  currentType,
            inactivate_absent: chkInactivate.checked,
        };

        try {
            const res = await fetch('/api/csv-import/apply/', {
                method:  'POST',
                headers: { 'Content-Type': 'application/json' },
                body:    JSON.stringify(body),
            });
            const json = await res.json();

            if (!json.success) {
                showAlert(json.message || 'Erro ao aplicar a importação.');
                btnApply.disabled = !hasApplicable;
                btnApply.innerHTML = `
                    <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5l10 -10"></path></svg>
                    Confirmar Importação`;
                return;
            }

            renderResult(json.data);
            showStep(stepResult);
        } catch (e) {
            showAlert('Erro de comunicação com o servidor.');
            btnApply.disabled = false;
            btnApply.textContent = 'Confirmar Importação';
        }
    });

    function renderResult(data) {
        const resultIcon  = document.getElementById('resultIcon');
        const resultTitle = document.getElementById('resultTitle');
        const resultMsg   = document.getElementById('resultMessage');

        const created = data.created || 0;
        const updated = data.updated || 0;

        resultIcon.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" stroke-width="1.5" stroke="#2fb344" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"></path>
                <path d="M9 12l2 2l4 -4"></path>
            </svg>`;
        resultTitle.textContent = 'Importação concluída!';

        const parts = [];
        if (created > 0) parts.push(`${created} registro${created !== 1 ? 's' : ''} inserido${created !== 1 ? 's' : ''}`);
        if (updated > 0) parts.push(`${updated} atualizado${updated !== 1 ? 's' : ''}`);
        resultMsg.textContent = parts.length > 0 ? parts.join(', ') + '.' : 'Nenhuma alteração aplicada.';
    }

    btnNew.addEventListener('click', () => {
        currentToken = null;
        currentType  = null;
        elType.value = '';
        elFile.value = '';
        previewBody.innerHTML = '';
        chkInactivate.checked = false;
        hideAlert();
        updateButtons();
        showStep(stepUpload);
    });

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ── Exportação ───────────────────────────────────────────────────────────
    const exportType       = document.getElementById('exportType');
    const exportStatus     = document.getElementById('exportStatus');
    const exportAdimplencia = document.getElementById('exportAdimplencia');
    const exportAccountant = document.getElementById('exportAccountant');
    const btnExport        = document.getElementById('btnExport');

    const contribuintesFilters = document.querySelectorAll('.export-filter-contribuintes');

    function toggleExportFilters() {
        const isContrib = exportType.value === 'contribuintes';
        contribuintesFilters.forEach(el => {
            el.style.display = isContrib ? '' : 'none';
        });
    }

    exportType.addEventListener('change', toggleExportFilters);
    toggleExportFilters();

    // populate accountant select
    fetch('/api/relatorios/form-data')
        .then(r => r.json())
        .then(json => {
            const accountants = json.data?.accountants ?? [];
            accountants.forEach(a => {
                const opt = document.createElement('option');
                opt.value = a.id;
                opt.textContent = a.label;
                exportAccountant.appendChild(opt);
            });
        })
        .catch(() => {});

    btnExport.addEventListener('click', () => {
        const params = new URLSearchParams({ type: exportType.value });
        if (exportStatus.value !== '') params.set('status', exportStatus.value);
        if (exportType.value === 'contribuintes') {
            if (exportAdimplencia.value) params.set('adimplencia', exportAdimplencia.value);
            if (exportAccountant.value)  params.set('accountant_id', exportAccountant.value);
        }
        window.location.href = '/api/csv-import/export/?' + params.toString();
    });
})();
</script>
