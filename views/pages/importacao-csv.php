<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$canManageMasterData = in_array(\App\Security\Permissions::TENANT_MASTER_DATA_MANAGE, $permissions, true);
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

    .preview-filter-badge { cursor: pointer; user-select: none; transition: box-shadow .15s ease, opacity .15s ease; }
    .preview-filter-badge:hover { opacity: .8; }
    .preview-filter-badge:focus-visible { outline: 2px solid var(--tblr-primary, #206bc4); outline-offset: 1px; }
    .preview-filter-badge.active { box-shadow: 0 0 0 2px currentColor inset; font-weight: 700; }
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
            <!-- Como funciona -->
            <div class="card mb-3">
                <div class="card-body py-3">
                    <div class="row row-cols-md-5 row-cols-2 g-3 text-center mb-3">
                        <div class="col">
                            <div class="text-primary fw-bold fs-2 lh-1">1</div>
                            <div class="small text-muted mt-1">Escolha o tipo de cadastro</div>
                        </div>
                        <div class="col">
                            <div class="text-primary fw-bold fs-2 lh-1">2</div>
                            <div class="small text-muted mt-1">Baixe o modelo CSV</div>
                        </div>
                        <div class="col">
                            <div class="text-primary fw-bold fs-2 lh-1">3</div>
                            <div class="small text-muted mt-1">Faça upload e clique em <strong>Pré-visualizar</strong></div>
                        </div>
                        <div class="col">
                            <div class="text-primary fw-bold fs-2 lh-1">4</div>
                            <div class="small text-muted mt-1">Revise inserções, atualizações e avisos</div>
                        </div>
                        <div class="col">
                            <div class="text-primary fw-bold fs-2 lh-1">5</div>
                            <div class="small text-muted mt-1">Confirme para aplicar</div>
                        </div>
                    </div>
                    <div class="row g-3 align-items-center">
                        <div class="col-md">
                            <p class="small text-muted mb-0">O modo saneamento permite importar dados legados com pendências visíveis. Campos sem dado podem ficar em branco; registros com erro crítico são ignorados automaticamente.</p>
                        </div>
                        <div class="col-md-auto">
                            <div class="alert alert-info mb-0 py-2 small">
                                <strong>Legado/Certificados:</strong> use esse tipo para planilhas do sistema legado ou para gerar CSV compatível com certificados externos.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Selecionar arquivo e tipo</h3>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label required" for="importType">Tipo de importação</label>
                            <select class="form-select" id="importType" name="type">
                                <option value="">— Selecione —</option>
                                <option value="contribuintes_completo">Contribuintes</option>
                                <option value="contribuintes_legado">Contribuintes - legado/certificados</option>
                                <option value="contribuintes_inativacao">Contribuintes — Inativação em massa por CNPJ (somente status)</option>
                                <option value="escritorios_completo">Escritórios</option>
                                <option value="escritorios_legado">Escritórios - legado/certificados</option>
                                <option value="cidades">Cidades (Cadastro Base)</option>
                                <option value="cnaes">CNAEs (Cadastro Base)</option>
                                <option value="tipos_contribuicao">Tipos de Contribuição</option>
                                <option value="cct_tabelas">CCT / Tabelas de Valores - criar ou atualizar faixas</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label required" for="csvFile">Arquivo CSV</label>
                            <input type="file" class="form-control" id="csvFile" accept=".csv,text/csv">
                            <div class="form-hint">Separador vírgula ou ponto-e-vírgula. Máx. 10.000 linhas e 15 MB.</div>
                            <div class="form-hint">Em contribuintes, vínculos de contribuição são definidos pela coluna do CSV ou pela seleção em lote no preview.</div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="csvEncoding">Codificação</label>
                            <select class="form-select" id="csvEncoding">
                                <option value="UTF-8">UTF-8 (padrão)</option>
                                <option value="ISO-8859-1">ISO-8859-1 / Latin1 (sistema legado)</option>
                            </select>
                        </div>
                    </div>
                    <div class="d-flex gap-2 mt-3">
                        <button class="btn btn-primary" id="btnPreview" disabled>
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            Pré-visualizar
                        </button>
                        <button class="btn btn-outline-secondary" id="btnTemplate" disabled>
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"></path><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z"></path><path d="M9 9l1 0"></path><path d="M9 13l6 0"></path><path d="M9 17l6 0"></path></svg>
                            Baixar Modelo
                        </button>
                        <button class="btn btn-outline-secondary" id="btnColumns" disabled type="button">
                            Ver colunas esperadas
                        </button>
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
                    <div class="ms-auto d-flex gap-2 flex-wrap" id="previewBadges">
                        <span class="badge bg-green-lt preview-filter-badge" id="badgeInsert" data-filter="create" role="button" tabindex="0">0 inserções</span>
                        <span class="badge bg-orange-lt preview-filter-badge" id="badgeUpdate" data-filter="update" role="button" tabindex="0">0 atualizações</span>
                        <span class="badge bg-secondary-lt preview-filter-badge" id="badgeSkip" data-filter="skip" role="button" tabindex="0">0 sem alteração</span>
                        <span class="badge bg-red-lt preview-filter-badge" id="badgeError" data-filter="reject" role="button" tabindex="0">0 erros</span>
                        <span class="badge bg-yellow-lt preview-filter-badge" id="badgeWarning" data-filter="warning" role="button" tabindex="0">0 avisos</span>
                        <span class="badge bg-purple-lt preview-filter-badge" id="badgePending" data-filter="pending" role="button" tabindex="0">0 pendências</span>
                    </div>
                </div>
                <div id="previewFilterHint" class="px-3 pt-2 small text-muted d-none"></div>
                <div id="previewNotice" class="alert alert-info m-3 mb-0 d-none"></div>
                <div id="missingReferencesBar" class="alert alert-warning m-3 mb-0 d-none d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span id="missingReferencesBarText"></span>
                    <button type="button" class="btn btn-sm btn-warning" id="btnOpenMissingReferences" data-bs-toggle="modal" data-bs-target="#missingReferencesModal">
                        Ver e cadastrar
                    </button>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-sm card-table" id="previewTable" data-sindg-paginated data-page-size="25">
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
                    <div id="bulkImportOptions" class="d-none border-bottom mb-3 pb-3">
                        <div class="mb-2 text-muted small fw-medium">Opções em lote</div>
                        <div class="mb-2">
                            <label class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="chkBulkRepis">
                                <span class="form-check-label small">REPIS ativo para todos os importados</span>
                            </label>
                        </div>
                        <div class="mb-2">
                            <label class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="chkBulkCertificateBlocked">
                                <span class="form-check-label small">Bloquear certificado para todos os importados</span>
                            </label>
                        </div>
                        <div class="mb-2">
                            <label class="form-check form-switch mb-0">
                                <input class="form-check-input" type="checkbox" id="chkBulkDirectMail">
                                <span class="form-check-label small">Mala direta ativa para todos os importados</span>
                            </label>
                        </div>
                        <div class="mb-2">
                            <div class="mb-1 text-muted small">Escritório contábil (quando selecionado, aplica a todos e substitui o CSV)</div>
                            <select class="form-select form-select-sm" id="bulkAccountantSelect" style="max-width:340px">
                                <option value="">— manter do CSV —</option>
                            </select>
                        </div>
                        <div>
                            <div class="mb-1 text-muted small">Tipos de Contribuição (obrigatório; quando selecionado, aplica a todos e substitui o CSV)</div>
                            <div id="bulkContributionTypes" class="d-flex flex-wrap gap-2">
                                <span class="text-muted small">Carregando...</span>
                            </div>
                            <div id="bulkContributionWarning" class="text-danger small mt-2 d-none"></div>
                        </div>
                    </div>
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
                            <option value="contribuintes_completo">Contribuintes</option>
                            <option value="contribuintes_legado">Contribuintes - legado/certificados</option>
                            <option value="escritorios_completo">Escritórios</option>
                            <option value="escritorios_legado">Escritórios - legado/certificados</option>
                            <option value="cidades">Cidades</option>
                            <option value="cnaes">CNAEs</option>
                            <option value="tipos_contribuicao">Tipos de Contribuição</option>
                            <option value="cct_tabelas">CCT / Tabelas de Valores - criar ou atualizar faixas</option>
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
                <hr>
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4">
                        <label class="form-label">Preset de colunas</label>
                        <select class="form-select" id="exportPreset">
                            <option value="">Exportação padrão</option>
                        </select>
                        <button type="button" class="btn btn-sm btn-ghost-danger mt-1 d-none" id="btnDeletePreset">
                            <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm me-1" width="16" height="16" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><line x1="4" y1="7" x2="20" y2="7"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12"/><path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3"/></svg>
                            Excluir preset
                        </button>
                    </div>
                    <div class="col-lg-8">
                        <label class="form-label">Colunas da exportação</label>
                        <div class="d-flex gap-2 mb-2">
                            <button class="btn btn-sm btn-outline-secondary" type="button" id="btnSelectAllColumns">Selecionar todas</button>
                            <button class="btn btn-sm btn-outline-secondary" type="button" id="btnClearColumns">Limpar</button>
                            <button class="btn btn-sm btn-outline-primary" type="button" id="btnSavePreset">Salvar preset</button>
                        </div>
                        <div id="exportColumns" class="row g-2 small"></div>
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

<div class="modal modal-blur fade" id="csvColumnsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Colunas esperadas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Use os nomes abaixo no cabeçalho do CSV. O sistema aceita algumas variações, mas o modelo baixado é o formato recomendado.</p>
                <div id="csvColumnsModalBody" class="row g-2"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="csvPresetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" id="csvPresetForm">
            <div class="modal-header">
                <h5 class="modal-title">Salvar preset de exportação</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <label class="form-label required" for="csvPresetName">Nome do preset</label>
                <input class="form-control" id="csvPresetName" maxlength="120" required placeholder="Ex.: Sistema externo X">
            </div>
            <div class="modal-footer">
                <button class="btn" type="button" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-primary" type="submit">Salvar preset</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="missingReferencesModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cadastrar valores não encontrados na base</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3" role="tablist">
                    <li class="nav-item" role="presentation"><a href="#tabsMissingCity" class="nav-link active" data-bs-toggle="tab">Cidade <span class="badge bg-warning-lt ms-1" id="missingCityCount">0</span></a></li>
                    <li class="nav-item" role="presentation"><a href="#tabsMissingCnae" class="nav-link" data-bs-toggle="tab">CNAE <span class="badge bg-warning-lt ms-1" id="missingCnaeCount">0</span></a></li>
                    <li class="nav-item" role="presentation"><a href="#tabsMissingRegime" class="nav-link" data-bs-toggle="tab">Regime <span class="badge bg-warning-lt ms-1" id="missingRegimeCount">0</span></a></li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane active show" id="tabsMissingCity">
                        <div id="missingCityList" class="d-flex flex-column gap-2"></div>
                    </div>
                    <div class="tab-pane" id="tabsMissingCnae">
                        <div id="missingCnaeList" class="d-flex flex-column gap-2"></div>
                    </div>
                    <div class="tab-pane" id="tabsMissingRegime">
                        <div id="missingRegimeList" class="d-flex flex-column gap-2"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn" type="button" data-bs-dismiss="modal">Fechar</button>
                <button class="btn btn-warning" type="button" id="btnCreateAllReferences">Criar todos pendentes</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    const elType     = document.getElementById('importType');
    const elFile     = document.getElementById('csvFile');
    const elEncoding = document.getElementById('csvEncoding');
    const btnPreview = document.getElementById('btnPreview');
    const btnTemplate = document.getElementById('btnTemplate');
    const btnColumns = document.getElementById('btnColumns');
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
    const bulkOptions                = document.getElementById('bulkImportOptions');
    const chkBulkRepis               = document.getElementById('chkBulkRepis');
    const chkBulkCertificateBlocked  = document.getElementById('chkBulkCertificateBlocked');
    const chkBulkDirectMail          = document.getElementById('chkBulkDirectMail');
    const bulkAccountantSelect       = document.getElementById('bulkAccountantSelect');
    const bulkCtContainer            = document.getElementById('bulkContributionTypes');
    const bulkCtWarning              = document.getElementById('bulkContributionWarning');

    const previewBody  = document.getElementById('previewBody');
    const badgeInsert  = document.getElementById('badgeInsert');
    const badgeUpdate  = document.getElementById('badgeUpdate');
    const badgeSkip    = document.getElementById('badgeSkip');
    const badgeError   = document.getElementById('badgeError');
    const badgeWarning = document.getElementById('badgeWarning');
    const badgePending = document.getElementById('badgePending');
    const previewNotice = document.getElementById('previewNotice');
    const previewFilterHint = document.getElementById('previewFilterHint');
    const previewBadges = document.getElementById('previewBadges');

    const canManageMasterData = <?= $canManageMasterData ? 'true' : 'false' ?>;
    const missingReferencesBar     = document.getElementById('missingReferencesBar');
    const missingReferencesBarText = document.getElementById('missingReferencesBarText');
    const missingCityList    = document.getElementById('missingCityList');
    const missingCnaeList    = document.getElementById('missingCnaeList');
    const missingRegimeList  = document.getElementById('missingRegimeList');
    const missingCityCount   = document.getElementById('missingCityCount');
    const missingCnaeCount   = document.getElementById('missingCnaeCount');
    const missingRegimeCount = document.getElementById('missingRegimeCount');
    const btnCreateAllReferences = document.getElementById('btnCreateAllReferences');

    let currentToken  = null;
    let currentType   = null;
    let hasApplicable = false;
    let hasRejected = false;
    let missingContributionTypeRows = [];
    let contributionTypesLoaded = false;
    let accountantsLoaded = false;
    let previewRows = [];
    let activeRowFilter = null;

    function runWithLoading(action, message, options = {}) {
        if (window.SindGLoading) {
            return window.SindGLoading.withOverlay(action, message, options);
        }

        return Promise.resolve(typeof action === 'function' ? action() : action);
    }

    function startButtonLoading(button) {
        if (window.SindGButtonLoading && button) {
            window.SindGButtonLoading.start(button);
            return;
        }

        if (button) button.disabled = true;
    }

    function stopButtonLoading(button) {
        if (window.SindGButtonLoading && button) {
            window.SindGButtonLoading.stop(button);
            return;
        }

        if (button) button.disabled = false;
    }

    const filterLabels = {
        create: 'Inserções',
        update: 'Atualizações',
        skip: 'Sem alteração',
        reject: 'Erros',
        warning: 'Avisos',
        pending: 'Pendências',
    };

    function rowMatchesFilter(row, filter) {
        if (!filter) return true;
        const action = row.action || 'reject';
        if (filter === 'warning') return (row.warnings || []).length > 0;
        if (filter === 'pending') return (row.quality_flags || []).length > 0;
        if (filter === 'update') return action === 'update' || action === 'restore';
        if (filter === 'skip') return !['create', 'update', 'restore', 'reject'].includes(action);
        return action === filter;
    }

    function applyRowFilter() {
        const filtered = activeRowFilter
            ? previewRows.filter(row => rowMatchesFilter(row, activeRowFilter))
            : previewRows;
        renderPreviewRows(filtered);

        previewBadges.querySelectorAll('.preview-filter-badge').forEach(badge => {
            badge.classList.toggle('active', badge.dataset.filter === activeRowFilter);
        });

        if (activeRowFilter) {
            previewFilterHint.textContent = `Filtrando por: ${filterLabels[activeRowFilter]} (${filtered.length}). Clique no badge novamente para ver todas as linhas.`;
            previewFilterHint.classList.remove('d-none');
        } else {
            previewFilterHint.textContent = '';
            previewFilterHint.classList.add('d-none');
        }

        window.SindGTablePager?.init(document.getElementById('previewTable'))?.setPage(1);
    }

    previewBadges.addEventListener('click', (event) => {
        const badge = event.target.closest('.preview-filter-badge');
        if (!badge) return;
        const filter = badge.dataset.filter;
        activeRowFilter = activeRowFilter === filter ? null : filter;
        applyRowFilter();
    });

    previewBadges.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const badge = event.target.closest('.preview-filter-badge');
        if (!badge) return;
        event.preventDefault();
        badge.click();
    });

    const typesWithInactivate  = ['contribuintes_completo', 'contribuintes_legado', 'escritorios_completo', 'escritorios_legado'];
    const typesWithBulkOptions = ['contribuintes_completo', 'contribuintes_legado'];
    const typesAllowingPartialApply = ['contribuintes_inativacao'];
    const columnSets = {
        contribuintes_completo: ['Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone', 'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Escritório Nome', 'Data Cadastro', 'Capital Social', 'REPIS', 'Mala Direta', 'Certificado Bloqueado', 'Tipos de Contribuição', 'Observações', 'Status'],
        contribuintes_legado: ['ATIVO', 'CODIGO', 'NOME', 'CGC', 'TELEFONE', 'CIDADE_NOME', 'ENDERECO', 'NUMERO', 'COMPLEMENTO', 'BAIRRO', 'CEP', 'UF', 'EMAIL1', 'EMAIL2', 'EMAIL3', 'ESCRITORIO', 'ESCRIT_NOME', 'TPEMPRESA', 'TPEMPRESA_DESCRICAO'],
        contribuintes_inativacao: ['CNPJ', 'Motivo', 'Data Cancelamento'],
        escritorios_completo: ['Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Responsável RH', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax', 'Contato Principal', 'Cargo Contato', 'Observações'],
        escritorios_legado: ['codigo', 'nome', 'fantasia', 'email', 'email2', 'email3', 'endereco', 'bairro', 'cep', 'cidade', 'cidade_nome', 'uf', 'fone', 'fax', 'responsavel'],
        cidades: ['Cidade', 'UF', 'IBGE', 'Status'],
        cnaes: ['CNAE', 'Descrição', 'Status'],
        tipos_contribuicao: ['Tipo de Contribuição', 'Periodicidade', 'Cálculo', 'Conta Bancária ID', 'Incluir Tarifa', 'Multa %', 'Juros % Mensal', 'Instrução 1', 'Instrução 2', 'Instrução 3', 'Instrução 4', 'Obrigatório Certificado', 'Status'],
        cct_tabelas: ['Tipo de Contribuição', 'Exercício', 'Versão', 'Porte', 'Faixa Inicial', 'Faixa Final', 'Alíquota %', 'Parcela Adicional', 'Valor Mínimo', 'Valor Máximo', 'Data Decisão', 'Vencimento Padrão', 'Descrição Impressa', 'Status'],
    };

    function showAlert(msg, type = 'danger') {
        alertBanner.className = `alert alert-${type} mb-3`;
        alertBanner.textContent = msg;
        alertBanner.classList.remove('d-none');
    }

    function notify(message, fallbackType = 'danger') {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
            return;
        }
        showAlert(message, fallbackType);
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
        btnColumns.disabled = !hasType;
    }

    elType.addEventListener('change', updateButtons);
    elFile.addEventListener('change', updateButtons);

    btnTemplate.addEventListener('click', () => {
        const type = elType.value;
        if (!type) return;
        window.location.href = `/api/csv-import/template?type=${encodeURIComponent(type)}`;
    });

    btnColumns.addEventListener('click', () => {
        const type = elType.value;
        const cols = columnSets[type] || [];
        const body = document.getElementById('csvColumnsModalBody');
        body.innerHTML = cols.map(col => `
            <div class="col-md-6">
                <span class="badge bg-secondary-lt w-100 text-start">${escapeHtml(col)}</span>
            </div>
        `).join('');
        new bootstrap.Modal(document.getElementById('csvColumnsModal')).show();
    });

    btnPreview.addEventListener('click', async () => {
        const type = elType.value;
        const file = elFile.files[0];
        if (!type || !file) return;

        hideAlert();
        progress.classList.remove('d-none');
        startButtonLoading(btnPreview);

        const form = new FormData();
        form.append('type', type);
        form.append('file', file);
        form.append('encoding', elEncoding.value || 'UTF-8');

        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/preview/', { method: 'POST', body: form }),
                'Lendo e validando CSV...'
            );
            const json = await res.json();

            if (!json.success) {
                notify(json.message || 'Erro ao processar o arquivo.');
                return;
            }

            renderPreview(json.data, json.data.type || type);
            showStep(stepPreview);
        } catch (e) {
            notify('Erro de comunicação com o servidor. Tente novamente.');
        } finally {
            progress.classList.add('d-none');
            stopButtonLoading(btnPreview);
            updateButtons();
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
        const pending = s.pending || 0;
        hasRejected = rejected > 0;

        badgeInsert.textContent  = toCreate === 1 ? '1 inserção' : `${toCreate} inserções`;
        badgeUpdate.textContent  = toUpdate === 1 ? '1 atualização' : `${toUpdate} atualizações`;
        badgeSkip.textContent    = `${(s.total || 0) - toCreate - toUpdate - rejected} sem alteração`;
        badgeError.textContent   = `${rejected} erro${rejected !== 1 ? 's' : ''}`;
        badgeWarning.textContent = `${warnings} aviso${warnings !== 1 ? 's' : ''}`;
        badgePending.textContent = `${pending} pendência${pending !== 1 ? 's' : ''}`;

        hasApplicable = (toCreate + toUpdate) > 0;

        inactivateWrapper.classList.toggle('d-none', !typesWithInactivate.includes(type));
        chkInactivate.checked = false;

        const showBulk = typesWithBulkOptions.includes(type);
        bulkOptions.classList.toggle('d-none', !showBulk);
        if (showBulk && !contributionTypesLoaded) {
            loadContributionTypes();
        }
        if (showBulk && !accountantsLoaded) {
            loadAccountants();
        }

        if (type === 'cct_tabelas') {
            previewNotice.textContent = 'CCT/Tabelas cria novas faixas ou atualiza faixas existentes quando tipo, exercício, versão, porte e faixa coincidirem. Linhas ausentes no CSV permanecem cadastradas.';
            previewNotice.classList.remove('d-none');
        } else if (type === 'contribuintes_inativacao') {
            previewNotice.textContent = 'Este tipo apenas inativa contribuintes existentes casados por CNPJ (status, data e motivo de cancelamento); nenhum outro dado cadastral é alterado e nenhum contribuinte novo é criado. CNPJs não encontrados aparecem como rejeitados, mas não impedem a aplicação das demais linhas.';
            previewNotice.classList.remove('d-none');
        } else if (showBulk) {
            previewNotice.textContent = 'Contribuintes novos precisam de Tipo de Contribuição. Atualizações sem essa coluna mantêm os vínculos já cadastrados; seleção em lote substitui para todos os importados.';
            previewNotice.classList.remove('d-none');
        } else {
            previewNotice.textContent = '';
            previewNotice.classList.add('d-none');
        }

        missingContributionTypeRows = showBulk
            ? (data.rows || [])
                .filter(row => row.action === 'create' && !String(row.data?.contribution_types || '').trim())
                .map(row => row._line || '')
                .filter(Boolean)
            : [];
        updateApplyButtonState();

        previewRows = data.rows || [];
        activeRowFilter = null;
        applyRowFilter();
        renderMissingReferencesPanel(previewRows);
    }

    function renderPreviewRows(rows) {
        previewBody.innerHTML = '';
        rows.forEach(row => {
            const tr = document.createElement('tr');

            const action = row.action || 'reject';
            const actionClass = {
                create: 'preview-action-insert',
                update: 'preview-action-update',
                restore: 'preview-action-update',
                reject: 'preview-action-error',
                pending: 'preview-action-error',
            }[action] || 'preview-action-skip';

            const actionLabel = {
                create: 'Inserir',
                update: 'Atualizar',
                restore: 'Restaurar',
                reject: 'Erro',
                pending: 'Pendência',
            }[action] || 'Ignorar';

            const flags = (row.quality_flags || []).map(f =>
                `<span class="badge bg-warning-lt text-warning quality-flag me-1">${escapeHtml(f)}</span>`
            ).join('');

            const warnings = (row.warnings || []).map(w =>
                `<span class="text-warning small d-block">${escapeHtml(w)}</span>`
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
                <td>${flags}${warnings}${errors}</td>
            `;
            previewBody.appendChild(tr);
        });

        if (rows.length === 0) {
            const tr = document.createElement('tr');
            tr.innerHTML = `<td colspan="4" class="text-muted text-center py-3">Nenhuma linha para este filtro.</td>`;
            previewBody.appendChild(tr);
        }
    }

    // --- Cadastro inline de cidade/CNAE/regime faltantes (preview) ---

    function collectMissingReferences(rows) {
        const groups = new Map();
        (rows || []).forEach(row => {
            (row.missing_references || []).forEach(ref => {
                const key = `${ref.type}|${ref.label}`;
                if (!groups.has(key)) {
                    groups.set(key, { type: ref.type, label: ref.label, raw: ref.raw || {}, key, lines: [] });
                }
                if (row._line) groups.get(key).lines.push(row._line);
            });
        });
        return [...groups.values()];
    }

    function referenceRowFields(ref, idx) {
        if (ref.type === 'city') {
            return `
                <input type="text" class="form-control form-control-sm" data-field="name" placeholder="Nome da cidade" value="${escapeHtml(ref.raw.name || '')}">
                <input type="text" class="form-control form-control-sm" data-field="uf" placeholder="UF" maxlength="2" style="max-width:70px;text-transform:uppercase" value="${escapeHtml(ref.raw.uf || '')}">
            `;
        }
        if (ref.type === 'cnae') {
            return `
                <input type="text" class="form-control form-control-sm" id="missingCnaeCode_${idx}" data-field="cnae_code" placeholder="00.00-0-00" style="max-width:140px" value="${escapeHtml(ref.raw.cnae_code || '')}">
                <input type="text" class="form-control form-control-sm" id="missingCnaeDescription_${idx}" data-field="description" placeholder="Descrição (buscando no IBGE...)">
            `;
        }
        return `
            <input type="text" class="form-control form-control-sm" data-field="name" placeholder="Nome do regime" value="${escapeHtml(ref.raw.name || '')}">
        `;
    }

    function renderMissingReferenceList(container, groups) {
        if (groups.length === 0) {
            container.innerHTML = '<div class="text-muted small py-2">Nenhum valor pendente desse tipo.</div>';
            return;
        }
        container.innerHTML = groups.map((group, idx) => {
            const lineSample = group.lines.length > 0 ? ` (${formatLineSample(group.lines)})` : '';
            return `
                <div class="border rounded p-2 missing-reference-row" data-type="${escapeHtml(group.type)}">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        ${referenceRowFields(group, idx)}
                        <button type="button" class="btn btn-sm btn-outline-warning btn-create-reference ms-auto">Criar</button>
                    </div>
                    <div class="text-muted small mt-1">${group.lines.length} linha${group.lines.length !== 1 ? 's' : ''} do arquivo${lineSample}.</div>
                </div>
            `;
        }).join('');

        // CNAE: busca a descrição automaticamente no IBGE a partir do código já
        // trazido pelo CSV — nossa exportação não devolve descrição, só código.
        if (window.SindGCnaeLookup) {
            groups.forEach((group, idx) => {
                if (group.type !== 'cnae') return;
                const codeInput = document.getElementById(`missingCnaeCode_${idx}`);
                const descInput = document.getElementById(`missingCnaeDescription_${idx}`);
                if (!codeInput || !descInput) return;

                window.SindGCnaeLookup.bind({
                    cnaeSelector: `#missingCnaeCode_${idx}`,
                    onFetched: (result) => { descInput.value = result.descricao; },
                    onNotFound: () => { descInput.placeholder = 'Não encontrado no IBGE — preencha manualmente'; },
                });

                if (window.SindGCnaeLookup.cleanCnae(codeInput.value).length === 7) {
                    codeInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }
    }

    function renderMissingReferencesPanel(rows) {
        const groups = collectMissingReferences(rows);

        if (!canManageMasterData || groups.length === 0) {
            missingReferencesBar.classList.add('d-none');
            return;
        }

        const cityGroups   = groups.filter(g => g.type === 'city');
        const cnaeGroups   = groups.filter(g => g.type === 'cnae');
        const regimeGroups = groups.filter(g => g.type === 'regime');

        missingCityCount.textContent   = cityGroups.length;
        missingCnaeCount.textContent   = cnaeGroups.length;
        missingRegimeCount.textContent = regimeGroups.length;
        renderMissingReferenceList(missingCityList, cityGroups);
        renderMissingReferenceList(missingCnaeList, cnaeGroups);
        renderMissingReferenceList(missingRegimeList, regimeGroups);

        missingReferencesBarText.textContent =
            `${groups.length} valor${groups.length !== 1 ? 'es' : ''} não encontrado${groups.length !== 1 ? 's' : ''} na base.`;
        missingReferencesBar.classList.remove('d-none');
    }

    function referenceFromRow(rowEl) {
        const fields = {};
        rowEl.querySelectorAll('[data-field]').forEach(input => {
            fields[input.dataset.field] = input.value.trim();
        });
        return { type: rowEl.dataset.type, fields };
    }

    function createReferencePromise(type, fields) {
        if (type === 'city') {
            const name = fields.name || '';
            const uf = (fields.uf || '').toUpperCase();
            if (!name || uf.length !== 2) {
                notify('Informe nome e UF (2 letras) da cidade.');
                return null;
            }
            return fetch('/api/master-data/cities/', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ name, uf }),
            }).then(res => res.json()).then(payload => {
                notify(payload.message, payload.success ? 'success' : 'danger');
                return !!payload.success;
            }).catch(() => { notify('Não foi possível cadastrar a cidade.'); return false; });
        }

        if (type === 'cnae') {
            const cnaeCode = fields.cnae_code || '';
            const description = fields.description || '';
            if (!cnaeCode || !description) {
                notify('Informe código e descrição do CNAE.');
                return null;
            }
            return fetch('/api/master-data/activities/', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ cnae_code: cnaeCode, description }),
            }).then(res => res.json()).then(payload => {
                notify(payload.message, payload.success ? 'success' : 'danger');
                return !!payload.success;
            }).catch(() => { notify('Não foi possível cadastrar o CNAE.'); return false; });
        }

        const name = fields.name || '';
        if (!name) {
            notify('Informe o nome do regime.');
            return null;
        }
        return fetch('/api/master-data/regimes/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name }),
        }).then(res => res.json()).then(payload => {
            notify(payload.message, payload.success ? 'success' : 'danger');
            return !!payload.success;
        }).catch(() => { notify('Não foi possível cadastrar o regime.'); return false; });
    }

    async function revalidatePreview() {
        if (!currentToken) return;

        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/revalidate/', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ token: currentToken }),
                }),
                'Atualizando pré-visualização...'
            );
            const json = await res.json();

            if (!json.success) {
                notify(json.message || 'Não foi possível atualizar a pré-visualização.');
                return;
            }

            renderPreview(json.data, json.data.type || currentType);
        } catch (e) {
            notify('Erro de comunicação ao atualizar a pré-visualização.');
        }
    }

    document.getElementById('missingReferencesModal').addEventListener('click', async (event) => {
        const button = event.target.closest('.btn-create-reference');
        if (!button) return;

        const rowEl = button.closest('.missing-reference-row');
        const { type, fields } = referenceFromRow(rowEl);
        const promise = createReferencePromise(type, fields);
        if (!promise) return; // validação falhou — mantém a linha pro usuário corrigir

        button.disabled = true;
        const success = await promise;
        if (success) {
            rowEl.remove();
            await revalidatePreview();
        } else {
            button.disabled = false;
        }
    });

    btnCreateAllReferences.addEventListener('click', async () => {
        const rows = [...document.querySelectorAll('#missingReferencesModal .missing-reference-row')];
        if (rows.length === 0) return;

        btnCreateAllReferences.disabled = true;
        const results = await Promise.all(rows.map(async (rowEl) => {
            const { type, fields } = referenceFromRow(rowEl);
            const promise = createReferencePromise(type, fields);
            if (!promise) return false;
            const success = await promise;
            if (success) rowEl.remove();
            return success;
        }));
        btnCreateAllReferences.disabled = false;

        if (results.some(Boolean)) {
            await revalidatePreview();
        }

        if (document.querySelectorAll('#missingReferencesModal .missing-reference-row').length === 0) {
            bootstrap.Modal.getInstance(document.getElementById('missingReferencesModal'))?.hide();
        }
    });

    function selectedBulkContributionTypeIds() {
        return [...document.querySelectorAll('.bulk-ct-check:checked')].map(el => parseInt(el.value)).filter(Boolean);
    }

    function formatLineSample(lines, limit = 12) {
        const visible = lines.slice(0, limit).join(', ');
        const remaining = lines.length - limit;
        return remaining > 0 ? `${visible} e mais ${remaining}` : visible;
    }

    function updateApplyButtonState() {
        const needsBulkContribution = typesWithBulkOptions.includes(currentType)
            && missingContributionTypeRows.length > 0
            && selectedBulkContributionTypeIds().length === 0;

        if (needsBulkContribution) {
            const total = missingContributionTypeRows.length;
            const noun = total === 1 ? 'contribuinte novo está' : 'contribuintes novos estão';
            bulkCtWarning.textContent = `${total} ${noun} sem Tipo de Contribuição. Selecione um tipo em lote ou preencha a coluna no CSV. Linhas: ${formatLineSample(missingContributionTypeRows)}.`;
            bulkCtWarning.classList.remove('d-none');
        } else {
            bulkCtWarning.textContent = '';
            bulkCtWarning.classList.add('d-none');
        }

        const blockingRejected = hasRejected && !typesAllowingPartialApply.includes(currentType);
        btnApply.disabled = !hasApplicable || blockingRejected || needsBulkContribution;
    }

    async function loadContributionTypes() {
        bulkCtContainer.innerHTML = '<span class="text-muted small">Carregando...</span>';
        try {
            const res  = await fetch('/api/contribution-types/');
            const json = await res.json();
            const types = json.success ? (json.data || []) : [];
            if (types.length === 0) {
                bulkCtContainer.innerHTML = '<span class="text-muted small">Nenhum tipo cadastrado.</span>';
                return;
            }
            bulkCtContainer.innerHTML = types.map(t =>
                `<label class="form-check form-check-inline mb-0">` +
                `<input class="form-check-input bulk-ct-check" type="checkbox" value="${parseInt(t.id)}">` +
                `<span class="form-check-label small">${escapeHtml(String(t.description))}</span>` +
                `</label>`
            ).join('');
            contributionTypesLoaded = true;
            updateApplyButtonState();
        } catch (e) {
            bulkCtContainer.innerHTML = '<span class="text-danger small">Erro ao carregar tipos de contribuição.</span>';
        }
    }

    async function loadAccountants() {
        bulkAccountantSelect.innerHTML = '<option value="">Carregando...</option>';
        try {
            const res  = await fetch('/api/escritorios');
            const json = await res.json();
            const list = (json.data || []).filter(a => parseInt(a.status) === 1);
            if (list.length === 0) {
                bulkAccountantSelect.innerHTML = '<option value="">— nenhum escritório ativo —</option>';
                accountantsLoaded = true;
                return;
            }
            bulkAccountantSelect.innerHTML = '<option value="">— manter do CSV —</option>' +
                list.map(a => `<option value="${parseInt(a.id)}">${escapeHtml(String(a.name))}</option>`).join('');
            accountantsLoaded = true;
        } catch (e) {
            bulkAccountantSelect.innerHTML = '<option value="">— erro ao carregar —</option>';
        }
    }

    bulkCtContainer.addEventListener('change', updateApplyButtonState);

    btnBack.addEventListener('click', () => {
        currentToken = null;
        showStep(stepUpload);
        hideAlert();
    });

    btnApply.addEventListener('click', async () => {
        if (!currentToken) return;

        const body = {
            token: currentToken,
            type:  currentType,
            inactivate_absent: chkInactivate.checked,
        };
        if (typesWithBulkOptions.includes(currentType)) {
            body.bulk_repis = chkBulkRepis.checked;
            body.bulk_certificate_blocked = chkBulkCertificateBlocked.checked;
            body.bulk_direct_mail = chkBulkDirectMail.checked;
            const accountantVal = parseInt(bulkAccountantSelect.value) || 0;
            if (accountantVal > 0) body.bulk_accountant_id = accountantVal;
            body.bulk_contribution_type_ids = selectedBulkContributionTypeIds();
            if (missingContributionTypeRows.length > 0 && body.bulk_contribution_type_ids.length === 0) {
                showAlert('Selecione ao menos um Tipo de Contribuição em lote ou preencha a coluna Tipos de Contribuição para os contribuintes novos.', 'warning');
                updateApplyButtonState();
                return;
            }
        }

        startButtonLoading(btnApply);

        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/apply/', {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body:    JSON.stringify(body),
                }),
                'Aplicando importação CSV...'
            );
            const json = await res.json();

            if (!json.success) {
                showAlert(json.message || 'Erro ao aplicar a importação.');
                updateApplyButtonState();
                return;
            }

            renderResult(json.data);
            showStep(stepResult);
        } catch (e) {
            showAlert('Erro de comunicação com o servidor.');
        } finally {
            stopButtonLoading(btnApply);
            updateApplyButtonState();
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
        hasRejected = false;
        missingContributionTypeRows = [];
        previewRows = [];
        activeRowFilter = null;
        previewBadges.querySelectorAll('.preview-filter-badge').forEach(badge => badge.classList.remove('active'));
        previewFilterHint.textContent = '';
        previewFilterHint.classList.add('d-none');
        elType.value = '';
        elFile.value = '';
        previewBody.innerHTML = '';
        previewNotice.textContent = '';
        previewNotice.classList.add('d-none');
        chkInactivate.checked = false;
        bulkCtWarning.textContent = '';
        bulkCtWarning.classList.add('d-none');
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
    const exportType        = document.getElementById('exportType');
    const exportStatus      = document.getElementById('exportStatus');
    const exportAdimplencia = document.getElementById('exportAdimplencia');
    const exportAccountant  = document.getElementById('exportAccountant');
    const exportPreset      = document.getElementById('exportPreset');
    const exportColumns     = document.getElementById('exportColumns');
    const btnSelectAllColumns = document.getElementById('btnSelectAllColumns');
    const btnClearColumns   = document.getElementById('btnClearColumns');
    const btnSavePreset     = document.getElementById('btnSavePreset');
    const btnDeletePreset   = document.getElementById('btnDeletePreset');
    const csvPresetForm     = document.getElementById('csvPresetForm');
    const csvPresetName     = document.getElementById('csvPresetName');
    const csvPresetModal    = new bootstrap.Modal(document.getElementById('csvPresetModal'));
    const btnExport         = document.getElementById('btnExport');

    const contribuintesFilters = document.querySelectorAll('.export-filter-contribuintes');

    function toggleExportFilters() {
        const isContrib = exportType.value === 'contribuintes_completo' || exportType.value === 'contribuintes_legado';
        contribuintesFilters.forEach(el => {
            el.style.display = isContrib ? '' : 'none';
        });
        renderExportColumns();
        loadPresets();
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

    btnExport.addEventListener('click', async () => {
        const params = new URLSearchParams({ type: exportType.value });
        if (exportStatus.value !== '') params.set('status', exportStatus.value);
        if (exportType.value === 'contribuintes_completo' || exportType.value === 'contribuintes_legado') {
            if (exportAdimplencia.value) params.set('adimplencia', exportAdimplencia.value);
            if (exportAccountant.value)  params.set('accountant_id', exportAccountant.value);
        }
        if (exportPreset.value && !exportPreset.value.startsWith('__')) {
            params.set('preset_id', exportPreset.value);
        } else {
            selectedExportColumns().forEach(col => params.append('columns[]', col));
        }

        startButtonLoading(btnExport);

        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/export/?' + params.toString()),
                'Preparando exportação CSV...'
            );
            if (!res.ok) {
                const json = await res.json().catch(() => ({}));
                showToast(json.message || 'Erro ao exportar.');
                return;
            }
            if (res.headers.get('X-Csv-Truncated') === '1') {
                showToast('Exportação limitada a 10.000 registros. Use filtros para reduzir o resultado.');
            }
            const blob = await res.blob();
            const cd   = res.headers.get('Content-Disposition') || '';
            const filename = cd.match(/filename="([^"]+)"/)?.[1] || ('export_' + exportType.value + '.csv');
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url; a.download = filename; a.click();
            URL.revokeObjectURL(url);
        } catch (e) {
            showToast('Erro ao exportar. Tente novamente.');
        } finally {
            stopButtonLoading(btnExport);
        }
    });

    function renderExportColumns(selected = null) {
        const cols = columnSets[exportType.value] || [];
        const selectedSet = new Set(selected || cols);
        exportColumns.innerHTML = cols.map((col, index) => `
            <div class="col-sm-6 col-lg-4">
                <label class="form-check mb-0">
                    <input class="form-check-input js-export-column" type="checkbox" value="${escapeHtml(col)}" ${selectedSet.has(col) ? 'checked' : ''}>
                    <span class="form-check-label">${escapeHtml(col)}</span>
                </label>
            </div>
        `).join('');
    }

    function selectedExportColumns() {
        return Array.from(document.querySelectorAll('.js-export-column:checked')).map(input => input.value);
    }

    function setAllColumns(checked) {
        document.querySelectorAll('.js-export-column').forEach(input => { input.checked = checked; });
        exportPreset.value = '';
    }

    btnSelectAllColumns.addEventListener('click', () => setAllColumns(true));
    btnClearColumns.addEventListener('click', () => setAllColumns(false));
    function updateDeletePresetBtn() {
        const val = exportPreset.value;
        const isNumeric = val !== '' && !val.startsWith('__') && /^\d+$/.test(val);
        btnDeletePreset.classList.toggle('d-none', !isNumeric);
    }

    exportPreset.addEventListener('change', () => {
        const selected = exportPreset.selectedOptions[0];
        const columns = selected?.dataset.columns ? JSON.parse(selected.dataset.columns) : null;
        if (columns) renderExportColumns(columns);
        updateDeletePresetBtn();
    });

    btnDeletePreset.addEventListener('click', async () => {
        const id = exportPreset.value;
        if (!id || !/^\d+$/.test(id)) return;
        const name = exportPreset.selectedOptions[0]?.textContent || 'este preset';
        if (!confirm(`Excluir "${name}"?`)) return;
        startButtonLoading(btnDeletePreset);
        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/export-presets/?id=' + encodeURIComponent(id), { method: 'DELETE' }),
                'Excluindo preset...'
            );
            const json = await res.json().catch(() => ({}));
            if (!json.success) { showToast(json.message || 'Não foi possível excluir.'); return; }
            if (window.showToast) showToast('Preset excluído.');
            await loadPresets();
        } catch (e) {
            showToast('Erro ao excluir preset.');
        } finally {
            stopButtonLoading(btnDeletePreset);
            updateDeletePresetBtn();
        }
    });

    btnSavePreset.addEventListener('click', () => {
        const columns = selectedExportColumns();
        if (columns.length === 0) {
            showAlert('Selecione pelo menos uma coluna para salvar o preset.', 'warning');
            return;
        }
        csvPresetName.value = '';
        csvPresetModal.show();
    });

    csvPresetForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const columns = selectedExportColumns();
        const name = csvPresetName.value.trim();
        if (!name) return;
        const submitButton = csvPresetForm.querySelector('[type="submit"]');
        startButtonLoading(submitButton);
        try {
            const res = await runWithLoading(
                () => fetch('/api/csv-import/export-presets/', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({name, type: exportType.value, columns}),
                }),
                'Salvando preset...'
            );
            const json = await res.json();
            if (!json.success) {
                showAlert(json.message || 'Não foi possível salvar o preset.');
                return;
            }
            if (window.showToast) showToast('Preset salvo.');
            csvPresetModal.hide();
            await loadPresets();
        } catch (e) {
            showAlert('Erro ao salvar preset.');
        } finally {
            stopButtonLoading(submitButton);
        }
    });

    async function loadPresets() {
        exportPreset.innerHTML = '<option value="">Exportação padrão</option>';
        try {
            const res = await fetch(`/api/csv-import/export-presets/?type=${encodeURIComponent(exportType.value)}`);
            const json = await res.json();
            (json.data?.presets || []).forEach(preset => {
                const opt = document.createElement('option');
                opt.value = preset.id;
                opt.textContent = preset.name;
                opt.dataset.columns = JSON.stringify(preset.columns || []);
                exportPreset.appendChild(opt);
            });
        } catch (e) {}
    }
    renderExportColumns();
    loadPresets();
})();
</script>
