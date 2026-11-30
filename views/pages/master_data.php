<?php

declare(strict_types=1);

use App\Banking\BankProviderRegistry;

$canManage = (bool) ($can_manage ?? false);
$canEditBankLogo = $isSuperAdmin ?? false;
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissions = is_array($permissions) ? $permissions : [];
$canViewContributionTypes = in_array('tenant.feature.contribution_types', $permissions, true);
$canManageContributionTypes = in_array('tenant.cct.create', $permissions, true);
$canUseCreateButton = $canManage || $canManageContributionTypes;
?>

<style>
    .nav-tabs .nav-link.active {
        border-bottom-color: #F97316;
        color: #F97316;
    }
    .btn-orange {
        background-color: #F97316;
        border-color: #F97316;
        color: #fff;
    }
    .btn-orange:hover {
        background-color: #ea6c0a;
        border-color: #ea6c0a;
        color: #fff;
    }
    .status-badge-active   { background-color: #2fb344; color: #fff; }
    .status-badge-inactive { background-color: #adb5bd; color: #fff; }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Cadastros Base</h2>
            </div>
            <?php if ($canUseCreateButton): ?>
                <div class="col-auto ms-auto">
                    <button class="btn btn-orange" id="btnNovoRegistro">+ Novo</button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        <ul class="nav nav-tabs mb-3" id="masterDataTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-cities-btn" data-bs-toggle="tab" data-bs-target="#tab-cities" type="button" role="tab">Cidades</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-activities-btn" data-bs-toggle="tab" data-bs-target="#tab-activities" type="button" role="tab">CNAEs</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-regimes-btn" data-bs-toggle="tab" data-bs-target="#tab-regimes" type="button" role="tab">Regimes</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-sizes-btn" data-bs-toggle="tab" data-bs-target="#tab-sizes" type="button" role="tab">Portes</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-banks-btn" data-bs-toggle="tab" data-bs-target="#tab-banks" type="button" role="tab">Bancos</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-branches-btn" data-bs-toggle="tab" data-bs-target="#tab-branches" type="button" role="tab">Agências</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-accounts-btn" data-bs-toggle="tab" data-bs-target="#tab-accounts" type="button" role="tab">Contas</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-holidays-btn" data-bs-toggle="tab" data-bs-target="#tab-holidays" type="button" role="tab">Feriados</button>
            </li>
            <?php if ($canViewContributionTypes): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="tab-contribution-types-btn" data-bs-toggle="tab" data-bs-target="#tab-contribution-types" type="button" role="tab">Tipos de Contribuição</button>
                </li>
            <?php endif; ?>
        </ul>

        <div class="tab-content">

            <!-- ================================================================
                 CIDADES
                 ================================================================ -->
            <div class="tab-pane fade show active" id="tab-cities" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="citiesSearch" placeholder="Buscar cidade ou UF…">
                            </div>
                            <div class="col-auto">
                                <select class="form-select" id="citiesActiveCompaniesFilter">
                                    <option value="">Todas</option>
                                    <option value="1">Com contribuintes ativos</option>
                                    <option value="0">Sem contribuintes ativos</option>
                                </select>
                            </div>
                            <div class="col-auto text-secondary" id="citiesCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Cód. IBGE</th>
                                    <th>CEP ref.</th>
                                    <th>Município</th>
                                    <th>UF</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="citiesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 ATIVIDADES (CNAE)
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-activities" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="activitiesSearch" placeholder="Buscar código ou descrição…">
                            </div>
                            <div class="col-auto">
                                <select class="form-select" id="activitiesActiveCompaniesFilter">
                                    <option value="">Todas</option>
                                    <option value="1">Com contribuintes ativos</option>
                                    <option value="0">Sem contribuintes ativos</option>
                                </select>
                            </div>
                            <div class="col-auto text-secondary" id="activitiesCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Código CNAE</th>
                                    <th data-sort="false">Descrição</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="activitiesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 REGIMES
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-regimes" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="regimesSearch" placeholder="Buscar regime…">
                            </div>
                            <div class="col-auto text-secondary" id="regimesCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="regimesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 PORTES
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-sizes" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="sizesSearch" placeholder="Buscar sigla ou nome…">
                            </div>
                            <div class="col-auto text-secondary" id="sizesCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Sigla</th>
                                    <th>Nome</th>
                                    <th>Ordem</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="sizesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 BANCOS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-banks" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="banksSearch" placeholder="Buscar banco ou FEBRABAN…">
                            </div>
                            <div class="col-auto text-secondary" id="banksCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>FEBRABAN</th>
                                    <th>Banco</th>
                                    <th data-sort="false">Logo no boleto</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="banksBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 AGÊNCIAS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-branches" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="branchesSearch" placeholder="Buscar banco, agência ou nome…">
                            </div>
                            <div class="col-auto text-secondary" id="branchesCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Banco</th>
                                    <th>Agência</th>
                                    <th>Dígito</th>
                                    <th>Nome</th>
                                    <th>Contato</th>
                                    <th>Telefone</th>
                                    <th>Status</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="branchesBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 CONTAS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-accounts" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="accountsSearch" placeholder="Buscar conta, banco, finalidade ou convênio…">
                            </div>
                            <div class="col-auto text-secondary" id="accountsCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Banco</th>
                                    <th>Conta</th>
                                    <th data-sort="false" class="d-none-until-1000">Finalidade</th>
                                    <th data-sort="false">Serviços</th>
                                    <th>Status</th>
                                    <th class="w-1">Ações</th>
                                </tr>
                            </thead>
                            <tbody id="accountsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 FERIADOS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-holidays" role="tabpanel">
                <div class="alert alert-info d-flex align-items-start gap-2" role="alert">
                    <div class="mt-1">
                        <span class="avatar avatar-sm bg-info-lt text-info">i</span>
                    </div>
                    <div>
                        <div class="fw-semibold">Feriados alimentam o calendário do sindicato.</div>
                        <div>Feriados nacionais aparecem como somente leitura. Feriados municipais são cadastrados por cidade da base territorial. Eles só prorrogam vencimento quando a opção abaixo está ligada.</div>
                    </div>
                </div>
                <div class="card mb-2">
                    <div class="card-body py-3">
                        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                            <div>
                                <div class="form-check form-switch mb-1">
                                    <input class="form-check-input" type="checkbox" id="shiftDueDateToBusinessDay" <?= !empty($shift_due_date_to_business_day) ? 'checked' : '' ?> <?= $canManage ? '' : 'disabled' ?>>
                                    <label class="form-check-label fw-semibold" for="shiftDueDateToBusinessDay">Prorrogar vencimento em fim de semana ou feriado</label>
                                </div>
                                <div class="form-hint">Ligada, o vencimento vai para o próximo dia útil. Desligada, fica no dia definido.</div>
                            </div>
                            <?php if ($canManage): ?>
                                <button type="button" class="btn btn-orange btn-sm" id="saveShiftDueDateButton">Salvar</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-2">
                                <input type="number" class="form-control" id="holidaysYear" min="2000" max="2100" step="1" placeholder="Ano">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" id="holidaysCityFilter">
                                    <option value="">Todas as cidades</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" id="holidaysScopeFilter">
                                    <option value="">Todos</option>
                                    <option value="national">Nacionais</option>
                                    <option value="municipal">Municipais</option>
                                </select>
                            </div>
                            <div class="col">
                                <input type="search" class="form-control" id="holidaysSearch" placeholder="Buscar feriado, cidade ou data…">
                            </div>
                            <div class="col-auto text-secondary" id="holidaysCount">0 registros</div>
                        </div>
                    </div>
                </div>
                <div id="holidaysReplicateBanner" class="alert alert-warning d-none d-flex align-items-center gap-3 mb-2" role="alert">
                    <div>Nenhum feriado municipal cadastrado para <strong id="holidaysReplicateYear"></strong>. Deseja replicar de <strong id="holidaysReplicatePrevYear"></strong>?</div>
                    <button type="button" class="btn btn-warning btn-sm ms-auto flex-shrink-0" id="holidaysReplicateBtn" onclick="replicateHolidays()">Replicar ano anterior</button>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Nome</th>
                                    <th>Escopo</th>
                                    <th>Cidade/UF</th>
                                    <th>Origem</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="holidaysBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if ($canViewContributionTypes): ?>
                <!-- ================================================================
                     TIPOS DE CONTRIBUIÇÃO
                     ================================================================ -->
                <div class="tab-pane fade" id="tab-contribution-types" role="tabpanel">
                    <div class="alert alert-info alert-dismissible d-flex align-items-start gap-2" role="alert">
                        <div class="mt-1">
                            <span class="avatar avatar-sm bg-info-lt text-info">i</span>
                        </div>
                        <div class="flex-fill">
                            <div class="fw-semibold">Tipos de Contribuição são o molde da cobrança.</div>
                            <div>
                                Aqui você configura definição, conta bancária, enquadramento, cálculo e instruções de boleto.
                                Faixas de capital, valores, alíquotas, parcelas e vencimentos agora são gerenciados em
                                <strong>Financeiro &gt; CCT e Tabelas de Valores</strong>.
                            </div>
                            <a class="btn btn-sm btn-orange mt-2" href="/app/cct/">Ir para CCT</a>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                    </div>
                    <div class="card mb-2">
                        <div class="card-body py-2">
                            <div class="row g-2 align-items-center">
                                <div class="col">
                                    <input type="search" class="form-control" id="contributionTypesSearch" placeholder="Buscar descrição, conta, regime ou porte…">
                                </div>
                                <div class="col-auto text-secondary" id="contributionTypesCount">0 registros</div>
                            </div>
                        </div>
                    </div>
                    <div class="card">
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th class="d-none-until-1000">Periodicidade</th>
                                    <th class="d-none-until-900">Conta</th>
                                    <th class="d-none-until-1100">Regimes</th>
                                    <th class="d-none-until-1200">Portes</th>
                                    <th class="d-none-until-1300">Certificado</th>
                                    <th>Status</th>
                                    <th class="w-1">Ações</th>
                                </tr>
                                </thead>
                                <tbody id="contributionTypesBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div><!-- /tab-content -->
    </div>
</div>

<!-- ================================================================
     MODAL: Cidade
     ================================================================ -->
<div class="modal modal-blur fade" id="cityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="cityForm" novalidate>
            <input type="hidden" id="cityEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="cityModalTitle">Nova Cidade</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="cityName">Município <span class="text-danger">*</span></label>
                        <input class="form-control" id="cityName" name="name" required maxlength="150">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="cityUf">UF <span class="text-danger">*</span></label>
                        <input class="form-control text-uppercase" id="cityUf" name="uf" maxlength="2" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="cityCodeIbge">Código IBGE</label>
                        <input class="form-control" id="cityCodeIbge" name="code_ibge" maxlength="10" placeholder="Opcional">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="cityReferenceZipCode">CEP de referência</label>
                        <input class="form-control" id="cityReferenceZipCode" name="reference_zip_code" maxlength="9" placeholder="Opcional">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="citySaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Atividade (CNAE)
     ================================================================ -->
<div class="modal modal-blur fade" id="activityModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="activityForm" novalidate>
            <input type="hidden" id="activityEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="activityModalTitle">Nova Atividade (CNAE)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label" for="activityCnaeCode">Código CNAE <span class="text-danger">*</span></label>
                        <input class="form-control" id="activityCnaeCode" name="cnae_code" placeholder="00.00-0-00" maxlength="10" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="activityDescription">Descrição <span class="text-danger">*</span></label>
                        <input class="form-control" id="activityDescription" name="description" maxlength="255" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="activitySaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Regime
     ================================================================ -->
<div class="modal modal-blur fade" id="regimeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <form class="modal-content" id="regimeForm" novalidate>
            <input type="hidden" id="regimeEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="regimeModalTitle">Novo Regime</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="regimeName">Nome <span class="text-danger">*</span></label>
                <input class="form-control" id="regimeName" name="name" maxlength="100" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="regimeSaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Porte
     ================================================================ -->
<div class="modal modal-blur fade" id="sizeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="sizeForm" novalidate>
            <input type="hidden" id="sizeEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="sizeModalTitle">Novo Porte</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-4">
                        <label class="form-label" for="sizeAcronym">Sigla <span class="text-danger">*</span></label>
                        <input class="form-control text-uppercase" id="sizeAcronym" name="acronym" maxlength="10" required>
                    </div>
                    <div class="col-8">
                        <label class="form-label" for="sizeName">Nome <span class="text-danger">*</span></label>
                        <input class="form-control" id="sizeName" name="name" maxlength="100" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="sizeDisplayOrder">Ordem de impressão</label>
                        <input class="form-control" id="sizeDisplayOrder" name="display_order" type="number" min="0" max="9999" step="1" value="500">
                        <div class="form-hint">Menor número aparece primeiro na tabela do boleto.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="sizeSaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Banco
     ================================================================ -->
<div class="modal modal-blur fade" id="bankModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="bankForm" novalidate>
            <input type="hidden" id="bankEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="bankModalTitle">Novo Banco</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="bankCodeFebraban">FEBRABAN <span class="text-danger">*</span></label>
                        <input class="form-control" id="bankCodeFebraban" name="code_febraban" maxlength="3" placeholder="001" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label" for="bankName">Banco <span class="text-danger">*</span></label>
                        <input class="form-control" id="bankName" name="name" maxlength="150" required>
                    </div>
                    <div class="col-12">
                        <?php if ($canEditBankLogo): ?>
                        <label class="form-label" for="bankLogoPath">Logo do banco no boleto</label>
                        <input class="form-control" id="bankLogoPath" name="logo_path" maxlength="255" placeholder="/assets/img/banks/bb.svg">
                        <div class="form-hint">Caminho local em <code>/assets/img/banks/</code> ou URL HTTPS. Deixar vazio usa o fallback automático pelo código FEBRABAN.</div>
                        <?php else: ?>
                        <div class="d-flex align-items-start gap-2 text-muted small py-1">
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-1"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0"/><path d="M12 9h.01"/><path d="M11 12h1v4h1"/></svg>
                            <span>Logo gerenciada pela SHZ. O sistema aplica automaticamente o logo correto pelo código FEBRABAN ao gerar boletos.</span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="bankSaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Agência
     ================================================================ -->
<div class="modal modal-blur fade" id="branchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="branchForm" novalidate>
            <input type="hidden" id="branchEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="branchModalTitle">Nova Agência</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label" for="branchBankId">Banco <span class="text-danger">*</span></label>
                        <select class="form-select" id="branchBankId" name="bank_id" required></select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="branchCode">Agência <span class="text-danger">*</span></label>
                        <input class="form-control" id="branchCode" name="code" maxlength="20" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="branchDigit">Dígito</label>
                        <input class="form-control" id="branchDigit" name="digit" maxlength="5">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label" for="branchName">Nome <span class="text-danger">*</span></label>
                        <input class="form-control" id="branchName" name="name" maxlength="150" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="branchContactName">Contato</label>
                        <input class="form-control" id="branchContactName" name="contact_name" maxlength="120">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="branchPhone">Telefone</label>
                        <input class="form-control" id="branchPhone" name="phone" maxlength="30">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="branchSaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Detalhes da Conta
     ================================================================ -->
<div class="modal modal-blur fade" id="accountDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="accountDetailsTitle">Detalhes da Conta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body" id="accountDetailsBody"></div>
        </div>
    </div>
</div>

<!-- ================================================================
     MODAL: Conta
     ================================================================ -->
<div class="modal modal-blur fade" id="accountModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" id="accountForm" novalidate>
            <input type="hidden" id="accountEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="accountModalTitle">Nova Conta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="accountBankId">Banco <span class="text-danger">*</span></label>
                        <select class="form-select" id="accountBankId" required></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="accountBranchId">Agência <span class="text-danger">*</span></label>
                        <select class="form-select" id="accountBranchId" name="branch_id" required></select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="accountNumber">Conta <span class="text-danger">*</span></label>
                        <input class="form-control" id="accountNumber" name="number" maxlength="30" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="accountDigit">Dígito</label>
                        <input class="form-control" id="accountDigit" name="digit" maxlength="5">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountType">Tipo <span class="text-danger">*</span></label>
                        <select class="form-select" id="accountType" name="account_type" required>
                            <option value="checking">Conta corrente</option>
                            <option value="investment">Aplicações</option>
                            <option value="unused">Sem uso</option>
                        </select>
                        <div class="form-hint text-warning d-none" id="accountUnusedHint">Conta sem uso não aparece para novos vínculos operacionais, tipos de contribuição ou remessas.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountAgreementCode">Convênio</label>
                        <input class="form-control" id="accountAgreementCode" name="agreement_code" maxlength="60">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountSicoobContract">Contrato Sicoob (API)</label>
                        <input class="form-control" id="accountSicoobContract" name="sicoob_contract" placeholder="Ex.: 363793" maxlength="30">
                        <div class="form-text">Contrato de cobrança API v3 (diferente do convênio CNAB).</div>
                    </div>
                    <div class="col-12">
                        <div class="hr-text">Integração bancária</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountWalletCode">Carteira</label>
                        <input class="form-control" id="accountWalletCode" name="wallet_code" maxlength="30">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountWalletVariation">Variação</label>
                        <input class="form-control" id="accountWalletVariation" name="wallet_variation" maxlength="30">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountNextBatchNumber">Próxima remessa CNAB</label>
                        <input class="form-control" id="accountNextBatchNumber" type="number" min="1" step="1" value="1">
                        <div class="form-hint">Sequencial da conta/convênio no banco.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountNextBoletoNumber">Próximo boleto</label>
                        <input class="form-control" id="accountNextBoletoNumber" type="number" min="1" step="1" value="1">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label" for="accountPurpose">Finalidade interna <span class="text-danger">*</span></label>
                        <input class="form-control" id="accountPurpose" name="purpose" maxlength="120" placeholder="Ex.: Conta operacional, arrecadação geral, aplicação" required>
                        <div class="form-hint">Não é o tipo de contribuição; o vínculo arrecadatório fica em Tipos de Contribuição.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountBoletoFee">Taxa de boleto (R$)</label>
                        <input class="form-control" id="accountBoletoFee" type="number" step="0.01" min="0" value="0.00">
                        <div class="form-hint">Custo por boleto emitido pelo banco.</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="accountBoletoRegistrationEnabled" checked>
                            <label class="form-check-label" for="accountBoletoRegistrationEnabled">Registrar boletos desta conta no banco</label>
                        </div>
                        <div class="form-hint">Desative apenas para contas internas que não devem gerar remessas CNAB de registro.</div>
                    </div>
                    <div class="col-12 d-none" id="accountSitcsSection">
                        <div class="hr-text">Guias SITCS Caixa</div>
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="accountSitcsEnabled">
                                    <label class="form-check-label" for="accountSitcsEnabled">Usar esta conta para Guias SITCS</label>
                                </div>
                                <div class="form-hint">Fluxo de Contribuição Sindical Urbana Caixa 104 via CNAB240. O operador transmite o arquivo no Conexão SITCS/Portal da Entidade.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="accountSitcsEntityType">Tipo de entidade sindical</label>
                                <select class="form-select" id="accountSitcsEntityType">
                                    <option value="">Selecione</option>
                                    <option value="1">1 — Sindicato</option>
                                    <option value="2">2 — Federação</option>
                                    <option value="3">3 — Confederação</option>
                                    <option value="4">4 — MTE</option>
                                    <option value="5">5 — Central Sindical</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="accountSitcsUnionCode">Código sindical SITCS</label>
                                <input class="form-control" id="accountSitcsUnionCode" maxlength="18" inputmode="numeric" placeholder="02447 ou 002127.02447-2">
                                <div class="form-hint">No CNAB SITCS usamos os 5 dígitos finais do código sindical.</div>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="accountSitcsUnionDigit">Dígito</label>
                                <input class="form-control" id="accountSitcsUnionDigit" maxlength="1" inputmode="numeric" placeholder="DV">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="accountSitcsPaymentType">Pagamento divergente</label>
                                <select class="form-select" id="accountSitcsPaymentType">
                                    <option value="fixed">Não aceita valor divergente</option>
                                    <option value="any">Aceita qualquer valor</option>
                                    <option value="range">Aceita valor dentro de range</option>
                                </select>
                            </div>
                            <div class="col-md-6 d-none account-sitcs-range">
                                <label class="form-label" for="accountSitcsMinAmount">Valor mínimo</label>
                                <input class="form-control" id="accountSitcsMinAmount" type="number" min="0" step="0.01">
                            </div>
                            <div class="col-md-6 d-none account-sitcs-range">
                                <label class="form-label" for="accountSitcsMaxAmount">Valor máximo</label>
                                <input class="form-control" id="accountSitcsMaxAmount" type="number" min="0" step="0.01">
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="hr-text">Bolepix</div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="accountBolepixEnabled">
                            <label class="form-check-label" for="accountBolepixEnabled">Gerar QR Code Pix nos boletos desta conta</label>
                        </div>
                        <div class="form-hint">Quando ativo, boletos registrados via API solicitam Bolepix ao banco. Conta sem Bolepix segue no fluxo tradicional.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="accountPixKeyType">Tipo da chave Pix</label>
                        <select class="form-select" id="accountPixKeyType">
                            <option value="">Selecione</option>
                            <option value="cpf">CPF</option>
                            <option value="cnpj">CNPJ</option>
                            <option value="email">E-mail</option>
                            <option value="phone">Telefone</option>
                            <option value="random">Chave aleatória</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="accountPixKey">Chave Pix</label>
                        <input class="form-control" id="accountPixKey" maxlength="140" placeholder="Informe a chave cadastrada no banco">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="accountPixExpirationSeconds">Expiração (seg.)</label>
                        <input class="form-control" id="accountPixExpirationSeconds" type="number" min="60" step="60" value="86400">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="accountSaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ================================================================
     MODAL: Feriado
     ================================================================ -->
<div class="modal modal-blur fade" id="holidayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="holidayForm" novalidate>
            <input type="hidden" id="holidayEditId">
            <div class="modal-header">
                <h5 class="modal-title" id="holidayModalTitle">Novo Feriado Municipal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="holidayCityId">Cidade da base <span class="text-danger">*</span></label>
                        <select class="form-select" id="holidayCityId" required></select>
                        <div class="form-hint">Somente cidades ativas da base territorial do sindicato podem receber feriados municipais.</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="holidayDate">Data <span class="text-danger">*</span></label>
                        <input class="form-control" id="holidayDate" type="date" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="holidayName">Nome <span class="text-danger">*</span></label>
                        <input class="form-control" id="holidayName" maxlength="150" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="holidaySaveBtn">Salvar</button>
            </div>
        </form>
    </div>
</div>

<?php if ($canViewContributionTypes && $canManageContributionTypes): ?>
    <!-- ================================================================
         MODAL: Tipo de Contribuição
         ================================================================ -->
    <div class="modal modal-blur fade" id="contributionTypeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" id="contributionTypeForm" novalidate>
                <input type="hidden" id="contributionTypeEditId">
                <div class="modal-header d-block pt-3 pb-2">
                    <div class="d-flex align-items-center">
                        <h5 class="modal-title" id="contributionTypeModalTitle">Novo Tipo de Contribuição</h5>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <ul class="nav nav-tabs mt-3" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="ctWizStep1" type="button" role="tab" onclick="goToCtWizStep(1)">Básico &amp; Financeiro</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="ctWizStep2" type="button" role="tab" onclick="goToCtWizStep(2)">Enquadramento</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="ctWizStep3" type="button" role="tab" onclick="goToCtWizStep(3)">Boleto</button>
                        </li>
                    </ul>
                </div>
                <div class="modal-body">
                    <!-- Etapa 1: Básico & Financeiro -->
                    <div id="ctStep1">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="contributionTypeDescription">Descrição <span class="text-danger">*</span></label>
                                <input class="form-control" id="contributionTypeDescription" maxlength="180" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="contributionTypeBankAccountId">Conta corrente <span class="text-danger">*</span></label>
                                <select class="form-select" id="contributionTypeBankAccountId" required></select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="contributionTypePeriodicity">Periodicidade <span class="text-danger">*</span></label>
                                <select class="form-select" id="contributionTypePeriodicity" required>
                                    <option value="annual">Anual</option>
                                    <option value="monthly">Mensal</option>
                                    <option value="single">Única</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="contributionTypeStrategy">Cálculo <span class="text-danger">*</span></label>
                                <select class="form-select" id="contributionTypeStrategy" required>
                                    <option value="progressive">Progressivo (Capital Social)</option>
                                    <option value="fixed_by_size">Fixo por Porte</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="contributionTypeCategory">Categoria</label>
                                <select class="form-select" id="contributionTypeCategory">
                                    <option value="">Não classificada</option>
                                    <option value="sindical">Sindical</option>
                                    <option value="patronal">Patronal</option>
                                    <option value="outro">Outro</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="contributionTypeCertificate">Certificado</label>
                                <select class="form-select" id="contributionTypeCertificate">
                                    <option value="0">Não obrigatório</option>
                                    <option value="1">Obrigatório</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <!-- Etapa 2: Enquadramento -->
                    <div id="ctStep2" class="d-none">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="alert alert-info mb-0">
                                    Sem seleção significa <strong>sem restrição</strong>: novos regimes/portes ativos também ficam elegíveis.
                                    Para cobrança e impressão do boleto, os valores de cada porte/faixa continuam dependendo das linhas cadastradas em CCT.
                                </div>
                            </div>
                            <div class="col-12" id="contributionTypeBulkApplyWrap">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="contributionTypeApplyToEligible">
                                    <label class="form-check-label" for="contributionTypeApplyToEligible">Ativar este tipo nos contribuintes elegíveis ao salvar</label>
                                </div>
                                <div class="form-hint">Útil para bases grandes. O sistema marca contribuintes ativos que respeitam os filtros de regime e porte definidos acima. A CCT continua sendo necessária para calcular valores.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="contributionTypeRegimeIds">Regimes aplicáveis</label>
                                <select class="form-select" id="contributionTypeRegimeIds" multiple size="6"></select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="contributionTypeCompanySizeIds">Portes aplicáveis</label>
                                <select class="form-select" id="contributionTypeCompanySizeIds" multiple size="6"></select>
                            </div>
                        </div>
                    </div>
                    <!-- Etapa 3: Boleto -->
                    <div id="ctStep3" class="d-none">
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="contributionTypeIncludeBankFee" value="1">
                                    <label class="form-check-label" for="contributionTypeIncludeBankFee">Repassar taxa bancária ao contribuinte</label>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="contributionTypeFinePercent">Multa por atraso (%)</label>
                                <input class="form-control" id="contributionTypeFinePercent" type="number" step="0.000001" min="0" value="0">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="contributionTypeMonthlyInterestPercent">Juros mensal (%)</label>
                                <input class="form-control" id="contributionTypeMonthlyInterestPercent" type="number" step="0.000001" min="0" value="0">
                            </div>
                            <div class="col-12">
                                <div class="form-hint">Percentuais oficiais usados na baixa de boletos em atraso. As instruções abaixo são apenas texto operacional do boleto.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="contributionTypeInstruction1">Instrução 1 — Juros / Multa</label>
                                <input class="form-control" id="contributionTypeInstruction1" maxlength="80">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="contributionTypeInstruction2">Instrução 2</label>
                                <input class="form-control" id="contributionTypeInstruction2" maxlength="80">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="contributionTypeInstruction3">Instrução 3</label>
                                <input class="form-control" id="contributionTypeInstruction3" maxlength="80">
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="contributionTypeInstruction4">Instrução 4</label>
                                <input class="form-control" id="contributionTypeInstruction4" maxlength="80">
                            </div>
                            <div class="col-12">
                                <div class="form-hint">Máximo de 80 caracteres por linha — padrão bancário FEBRABAN.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn ms-auto" id="ctWizBackBtn" style="display:none">&#8592; Voltar</button>
                    <button type="button" class="btn btn-orange" id="ctWizNextBtn">Próximo &#8594;</button>
                    <button type="submit" class="btn btn-orange" id="contributionTypeSaveBtn">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canViewContributionTypes): ?>
<div class="modal modal-blur fade" id="contributionTypeDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="contributionTypeDetailsTitle">Detalhes do Tipo de Contribuição</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body" id="contributionTypeDetailsBody"></div>
            <div class="modal-footer">
                <a class="btn btn-orange" href="/app/cct/">Ir para CCT</a>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canViewContributionTypes && $canManageContributionTypes): ?>
<div class="modal modal-blur fade" id="contributionTypeBulkModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="contributionTypeBulkTitle">Confirmar ação em massa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p id="contributionTypeBulkMessage" class="mb-2"></p>
                <div class="alert alert-warning mb-0">
                    A ação altera apenas o vínculo futuro do tipo com os contribuintes. Boletos já gerados e tabelas CCT não serão alterados.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-orange" id="contributionTypeBulkConfirmBtn">Confirmar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ================================================================
     MODAL: Confirmação de exclusão
     ================================================================ -->
<div class="modal modal-blur fade" id="deleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirmar exclusão</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p id="deleteModalMsg" class="mb-0">Deseja realmente excluir este registro?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="deleteConfirmBtn">Excluir</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const canManage = <?= $canManage ? 'true' : 'false' ?>;
    const canViewContributionTypes = <?= $canViewContributionTypes ? 'true' : 'false' ?>;
    const canManageContributionTypes = <?= $canManageContributionTypes ? 'true' : 'false' ?>;

    // ------------------------------------------------------------------
    // Utilitários compartilhados
    // ------------------------------------------------------------------

    function statusBadge(status) {
        const active = Number(status) === 1;
        return `<span class="badge ${active ? 'status-badge-active' : 'status-badge-inactive'}">${active ? 'Ativo' : 'Inativo'}</span>`;
    }

    function actionsBtns(id, entity) {
        if (!canManage) return '';
        return `
            <div class="sindg-actions">
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" onclick="openEdit('${entity}', ${id})" title="Editar" data-bs-toggle="tooltip" aria-label="Editar">✎</button>
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-${Number(id) > 0 ? 'warning' : 'secondary'}" onclick="toggleSt('${entity}', ${id})" title="Alternar status" data-bs-toggle="tooltip" aria-label="Alternar status">⏸</button>
            </div>`;
    }

    function refreshActionTooltips(root) {
        if (window.SindGAction) {
            window.SindGAction.refresh(root || document);
            return;
        }

        if (typeof bootstrap !== 'undefined') {
            (root || document).querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
                bootstrap.Tooltip.getOrCreateInstance(element);
            });
        }
    }

    function applyFilter(items, query, ...fields) {
        if (!query) return items;
        const q = query.toLowerCase();
        return items.filter(item => fields.some(f => String(item[f] ?? '').toLowerCase().includes(q)));
    }

    // ------------------------------------------------------------------
    // Estado global
    // ------------------------------------------------------------------

    const state = {
        cities:     { all: [], modal: null },
        activities: { all: [], modal: null },
        regimes:    { all: [], modal: null },
        sizes:      { all: [], modal: null },
        banks:      { all: [], modal: null },
        branches:   { all: [], modal: null },
        accounts:   { all: [], modal: null, detailsModal: null },
        holidays:   { all: [], modal: null },
        contributionTypes: { all: [], modal: null, detailsModal: null, detailsRows: [], detailsStrategy: '', formData: { bank_accounts: [], regimes: [], company_sizes: [] } },
    };

    // ------------------------------------------------------------------
    // CIDADES
    // ------------------------------------------------------------------

    function loadCities() {
        fetch('/api/master-data/cities/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.cities.all = p.data;
                renderCities(p.data);
                syncHolidayCitySelect();
            })
            .catch(() => showToast('Erro ao carregar cidades.'));
    }

    function renderCities(items) {
        const tbody = document.getElementById('citiesBody');
        document.getElementById('citiesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="${canManage ? 6 : 5}" class="text-center text-secondary py-3">Nenhuma cidade cadastrada.</td></tr>`;
            return;
        }
        tbody.innerHTML = items.map(c => `
            <tr>
                <td>${c.code_ibge ? htmlEsc(c.code_ibge) : '<span class="text-secondary">—</span>'}</td>
                <td>${c.reference_zip_code ? htmlEsc(c.reference_zip_code) : '<span class="text-secondary">—</span>'}</td>
                <td>${htmlEsc(c.name)} ${Number(c.is_legacy_import) === 1 ? `<span class="badge bg-secondary-lt" title="${htmlEsc(c.notes || 'Importado de sistema legado')}">legado</span>` : ''}<div class="text-muted small">${Number(c.active_companies_count || 0)} contribuinte(s) ativo(s)</div></td>
                <td>${htmlEsc(c.uf)}</td>
                <td>${statusBadge(c.status)}</td>
                ${canManage ? `<td>${actionsBtns(c.id, 'cities')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    function applyCitiesFilters() {
        const query = document.getElementById('citiesSearch').value;
        const activeCompanies = document.getElementById('citiesActiveCompaniesFilter').value;
        let items = applyFilter(state.cities.all, query, 'name', 'uf', 'code_ibge');
        if (activeCompanies !== '') {
            items = items.filter((c) => String(Number(c.active_companies_count || 0) > 0 ? 1 : 0) === activeCompanies);
        }
        renderCities(items);
    }

    document.getElementById('citiesSearch').addEventListener('input', applyCitiesFilters);
    document.getElementById('citiesActiveCompaniesFilter').addEventListener('change', applyCitiesFilters);

    // Formulário Cidade
    const cityForm    = document.getElementById('cityForm');
    const cityEditId  = document.getElementById('cityEditId');
    const citySaveBtn = document.getElementById('citySaveBtn');

    state.cities.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('cityModal'));

    if (window.SindGCepLookup) {
        window.SindGCepLookup.bind({
            zipSelector: '#cityReferenceZipCode',
            fields: {
                zipCode: '#cityReferenceZipCode',
                city: '#cityName',
                uf: '#cityUf',
                codeIbge: '#cityCodeIbge',
            },
        });
    }

    cityForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id      = cityEditId.value;
        const payload = {
            name:      document.getElementById('cityName').value.trim(),
            uf:        document.getElementById('cityUf').value.trim().toUpperCase(),
            code_ibge: document.getElementById('cityCodeIbge').value.trim() || null,
            reference_zip_code: document.getElementById('cityReferenceZipCode').value.trim() || null,
        };
        const url    = id ? `/api/master-data/cities/?id=${id}` : '/api/master-data/cities/';
        const method = id ? 'PUT' : 'POST';

        citySaveBtn.classList.add('btn-loading');
        citySaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.cities.modal.hide(); loadCities(); }
            })
            .catch(() => showToast('Erro ao salvar cidade.'))
            .finally(() => { citySaveBtn.classList.remove('btn-loading'); citySaveBtn.disabled = false; });
    });

    // ------------------------------------------------------------------
    // ATIVIDADES (CNAE)
    // ------------------------------------------------------------------

    function loadActivities() {
        fetch('/api/master-data/activities/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.activities.all = p.data;
                renderActivities(p.data);
            })
            .catch(() => showToast('Erro ao carregar atividades.'));
    }

    function renderActivities(items) {
        const tbody = document.getElementById('activitiesBody');
        document.getElementById('activitiesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-secondary py-3">Nenhuma atividade cadastrada.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(a => `
            <tr>
                <td><code>${htmlEsc(a.cnae_code)}</code></td>
                <td>${htmlEsc(a.description)} ${Number(a.is_legacy_import) === 1 ? `<span class="badge bg-secondary-lt" title="${htmlEsc(a.notes || 'Importado de sistema legado')}">legado</span>` : ''}<div class="text-muted small">${Number(a.active_companies_count || 0)} contribuinte(s) ativo(s)</div></td>
                <td>${statusBadge(a.status)}</td>
                ${canManage ? `<td>${actionsBtns(a.id, 'activities')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    function applyActivitiesFilters() {
        const query = document.getElementById('activitiesSearch').value;
        const activeCompanies = document.getElementById('activitiesActiveCompaniesFilter').value;
        let items = applyFilter(state.activities.all, query, 'cnae_code', 'description');
        if (activeCompanies !== '') {
            items = items.filter((a) => String(Number(a.active_companies_count || 0) > 0 ? 1 : 0) === activeCompanies);
        }
        renderActivities(items);
    }

    document.getElementById('activitiesActiveCompaniesFilter').addEventListener('change', applyActivitiesFilters);

    document.getElementById('activitiesSearch').addEventListener('input', applyActivitiesFilters);

    // Máscara + busca IBGE via SindGCnaeLookup
    if (window.SindGCnaeLookup) {
        window.SindGCnaeLookup.bind({
            cnaeSelector: '#activityCnaeCode',
            onFetched(result) {
                const desc = document.getElementById('activityDescription');
                if (desc) desc.value = result.descricao;
            },
            onNotFound() {
                showToast('CNAE não encontrado no IBGE. Preencha a descrição manualmente.');
            },
        });
    }

    // Formulário Atividade
    const activityForm    = document.getElementById('activityForm');
    const activityEditId  = document.getElementById('activityEditId');
    const activitySaveBtn = document.getElementById('activitySaveBtn');

    state.activities.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('activityModal'));

    activityForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id      = activityEditId.value;
        const payload = {
            cnae_code:   document.getElementById('activityCnaeCode').value.trim(),
            description: document.getElementById('activityDescription').value.trim(),
        };
        const url    = id ? `/api/master-data/activities/?id=${id}` : '/api/master-data/activities/';
        const method = id ? 'PUT' : 'POST';

        activitySaveBtn.classList.add('btn-loading');
        activitySaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.activities.modal.hide(); loadActivities(); }
            })
            .catch(() => showToast('Erro ao salvar atividade.'))
            .finally(() => { activitySaveBtn.classList.remove('btn-loading'); activitySaveBtn.disabled = false; });
    });

    // ------------------------------------------------------------------
    // REGIMES
    // ------------------------------------------------------------------

    function loadRegimes() {
        fetch('/api/master-data/regimes/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.regimes.all = p.data;
                renderRegimes(p.data);
            })
            .catch(() => showToast('Erro ao carregar regimes.'));
    }

    function renderRegimes(items) {
        const tbody = document.getElementById('regimesBody');
        document.getElementById('regimesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="3" class="text-center text-secondary py-3">Nenhum regime cadastrado.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(r => `
            <tr>
                <td>${htmlEsc(r.name)}</td>
                <td>${statusBadge(r.status)}</td>
                ${canManage ? `<td>${actionsBtns(r.id, 'regimes')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('regimesSearch').addEventListener('input', function () {
        renderRegimes(applyFilter(state.regimes.all, this.value, 'name'));
    });

    // Formulário Regime
    const regimeForm    = document.getElementById('regimeForm');
    const regimeEditId  = document.getElementById('regimeEditId');
    const regimeSaveBtn = document.getElementById('regimeSaveBtn');

    state.regimes.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('regimeModal'));

    regimeForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id      = regimeEditId.value;
        const payload = { name: document.getElementById('regimeName').value.trim() };
        const url     = id ? `/api/master-data/regimes/?id=${id}` : '/api/master-data/regimes/';
        const method  = id ? 'PUT' : 'POST';

        regimeSaveBtn.classList.add('btn-loading');
        regimeSaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) {
                    state.regimes.modal.hide();
                    loadRegimes();
                    if (!id) {
                        notifyContributionTypeRestrictionReview('regime');
                    }
                }
            })
            .catch(() => showToast('Erro ao salvar regime.'))
            .finally(() => { regimeSaveBtn.classList.remove('btn-loading'); regimeSaveBtn.disabled = false; });
    });

    // ------------------------------------------------------------------
    // PORTES
    // ------------------------------------------------------------------

    function loadSizes() {
        fetch('/api/master-data/company-sizes/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.sizes.all = p.data;
                renderSizes(p.data);
            })
            .catch(() => showToast('Erro ao carregar portes.'));
    }

    function renderSizes(items) {
        const tbody = document.getElementById('sizesBody');
        document.getElementById('sizesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="<?= $canManage ? 5 : 4 ?>" class="text-center text-secondary py-3">Nenhum porte cadastrado.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(s => `
            <tr>
                <td><strong>${htmlEsc(s.acronym)}</strong></td>
                <td>${htmlEsc(s.name)}</td>
                <td class="text-muted">${Number(s.display_order ?? 500)}</td>
                <td>${statusBadge(s.status)}</td>
                ${canManage ? `<td>${actionsBtns(s.id, 'sizes')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('sizesSearch').addEventListener('input', function () {
        renderSizes(applyFilter(state.sizes.all, this.value, 'acronym', 'name'));
    });

    // Formulário Porte
    const sizeForm    = document.getElementById('sizeForm');
    const sizeEditId  = document.getElementById('sizeEditId');
    const sizeSaveBtn = document.getElementById('sizeSaveBtn');

    state.sizes.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('sizeModal'));

    sizeForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id      = sizeEditId.value;
        const payload = {
            acronym: document.getElementById('sizeAcronym').value.trim().toUpperCase(),
            name:    document.getElementById('sizeName').value.trim(),
            display_order: Number(document.getElementById('sizeDisplayOrder').value || 500),
        };
        const url    = id ? `/api/master-data/company-sizes/?id=${id}` : '/api/master-data/company-sizes/';
        const method = id ? 'PUT' : 'POST';

        sizeSaveBtn.classList.add('btn-loading');
        sizeSaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) {
                    state.sizes.modal.hide();
                    loadSizes();
                    if (!id) {
                        notifyContributionTypeRestrictionReview('porte');
                    }
                }
            })
            .catch(() => showToast('Erro ao salvar porte.'))
            .finally(() => { sizeSaveBtn.classList.remove('btn-loading'); sizeSaveBtn.disabled = false; });
    });

    // ------------------------------------------------------------------
    // BANCOS
    // ------------------------------------------------------------------

    const canEditBankLogo = <?= json_encode($canEditBankLogo) ?>;
    const BANK_DEFAULT_LOGOS = <?= json_encode([
        BankProviderRegistry::FEBRABAN_BB     => BankProviderRegistry::defaultLogoPath(BankProviderRegistry::FEBRABAN_BB),
        BankProviderRegistry::FEBRABAN_SICOOB => BankProviderRegistry::defaultLogoPath(BankProviderRegistry::FEBRABAN_SICOOB),
        BankProviderRegistry::FEBRABAN_CAIXA  => BankProviderRegistry::defaultLogoPath(BankProviderRegistry::FEBRABAN_CAIXA),
    ], JSON_UNESCAPED_SLASHES) ?>;

    function bankLogoCell(b) {
        const logoPath = b.logo_path || BANK_DEFAULT_LOGOS[b.code_febraban] || '';
        if (!logoPath) {
            return '<span class="text-secondary small">—</span>';
        }
        const img = '<img src="' + htmlEsc(logoPath) + '" alt="" height="22" style="max-width:82px;object-fit:contain">';
        const path = canEditBankLogo ? '<code class="small text-muted">' + htmlEsc(logoPath) + '</code>' : '';
        return '<span class="d-inline-flex align-items-center gap-2">' + img + path + '</span>';
    }

    function loadBanks() {
        fetch('/api/master-data/banks/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.banks.all = p.data;
                renderBanks(p.data);
                syncBankSelects();
            })
            .catch(() => showToast('Erro ao carregar bancos.'));
    }

    function renderBanks(items) {
        const tbody = document.getElementById('banksBody');
        document.getElementById('banksCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="<?= $canManage ? 5 : 4 ?>" class="text-center text-secondary py-3">Nenhum banco cadastrado.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(b => `
            <tr>
                <td><code>${htmlEsc(b.code_febraban)}</code></td>
                <td>${htmlEsc(b.name)}</td>
                <td>${bankLogoCell(b)}</td>
                <td>${statusBadge(b.status)}</td>
                ${canManage ? `<td>${actionsBtns(b.id, 'banks')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('banksSearch').addEventListener('input', function () {
        renderBanks(applyFilter(state.banks.all, this.value, 'code_febraban', 'name', 'logo_path'));
    });

    const bankForm    = document.getElementById('bankForm');
    const bankEditId  = document.getElementById('bankEditId');
    const bankSaveBtn = document.getElementById('bankSaveBtn');

    state.banks.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('bankModal'));

    bankForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id = bankEditId.value;
        const payload = {
            code_febraban: document.getElementById('bankCodeFebraban').value.trim(),
            name: document.getElementById('bankName').value.trim(),
            ...(canEditBankLogo ? { logo_path: (document.getElementById('bankLogoPath')?.value ?? '').trim() } : {}),
        };
        const url = id ? `/api/master-data/banks/?id=${id}` : '/api/master-data/banks/';
        const method = id ? 'PUT' : 'POST';

        bankSaveBtn.classList.add('btn-loading');
        bankSaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.banks.modal.hide(); loadBanks(); loadBranches(); loadAccounts(); }
            })
            .catch(() => showToast('Erro ao salvar banco.'))
            .finally(() => { bankSaveBtn.classList.remove('btn-loading'); bankSaveBtn.disabled = false; });
    });

    if (window.SindGBankLookup) {
        window.SindGBankLookup.bind({
            bankSelector: '#bankCodeFebraban',
            onFetched(result) {
                const nameField = document.getElementById('bankName');
                if (nameField) nameField.value = result.fullName;
            },
            onNotFound() {
                showToast('Banco não encontrado na BrasilAPI. Preencha o nome manualmente.');
            },
        });
    }

    // ------------------------------------------------------------------
    // AGÊNCIAS
    // ------------------------------------------------------------------

    function loadBranches() {
        fetch('/api/master-data/bank-branches/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.branches.all = p.data;
                renderBranches(p.data);
                syncBranchSelect();
            })
            .catch(() => showToast('Erro ao carregar agências.'));
    }

    function renderBranches(items) {
        const tbody = document.getElementById('branchesBody');
        document.getElementById('branchesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-secondary py-3">Nenhuma agência cadastrada.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(b => `
            <tr>
                <td><code>${htmlEsc(b.bank_code_febraban)}</code> ${htmlEsc(b.bank_name)}</td>
                <td>${htmlEsc(b.code)}</td>
                <td>${b.digit ? htmlEsc(b.digit) : '<span class="text-secondary">—</span>'}</td>
                <td>${htmlEsc(b.name)}</td>
                <td>${b.contact_name ? htmlEsc(b.contact_name) : '<span class="text-secondary">—</span>'}</td>
                <td>${b.phone ? htmlEsc(b.phone) : '<span class="text-secondary">—</span>'}</td>
                <td>${statusBadge(b.status)}</td>
                ${canManage ? `<td>${actionsBtns(b.id, 'branches')}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('branchesSearch').addEventListener('input', function () {
        renderBranches(applyFilter(state.branches.all, this.value, 'bank_code_febraban', 'bank_name', 'code', 'name', 'contact_name', 'phone'));
    });

    const branchForm    = document.getElementById('branchForm');
    const branchEditId  = document.getElementById('branchEditId');
    const branchSaveBtn = document.getElementById('branchSaveBtn');

    state.branches.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('branchModal'));

    branchForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id = branchEditId.value;
        const payload = {
            bank_id: Number(document.getElementById('branchBankId').value || 0),
            code: document.getElementById('branchCode').value.trim(),
            digit: document.getElementById('branchDigit').value.trim(),
            name: document.getElementById('branchName').value.trim(),
            contact_name: document.getElementById('branchContactName').value.trim(),
            phone: document.getElementById('branchPhone').value.trim(),
        };
        const url = id ? `/api/master-data/bank-branches/?id=${id}` : '/api/master-data/bank-branches/';
        const method = id ? 'PUT' : 'POST';

        branchSaveBtn.classList.add('btn-loading');
        branchSaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.branches.modal.hide(); loadBranches(); loadAccounts(); }
            })
            .catch(() => showToast('Erro ao salvar agência.'))
            .finally(() => { branchSaveBtn.classList.remove('btn-loading'); branchSaveBtn.disabled = false; });
    });

    document.getElementById('branchCode').addEventListener('input', (event) => {
        event.target.value = onlyDigits(event.target.value).slice(0, 20);
    });
    document.getElementById('branchDigit').addEventListener('input', (event) => {
        event.target.value = cleanBankInput(event.target.value).slice(0, 5);
    });
    document.getElementById('branchPhone').addEventListener('input', (event) => {
        event.target.value = event.target.value.replace(/[^0-9()+\-\s]/g, '').slice(0, 30);
    });

    // ------------------------------------------------------------------
    // CONTAS
    // ------------------------------------------------------------------

    function loadAccounts() {
        fetch('/api/master-data/bank-accounts/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.accounts.all = p.data;
                renderAccounts(p.data);
            })
            .catch(() => showToast('Erro ao carregar contas.'));
    }

    function renderAccounts(items) {
        const tbody = document.getElementById('accountsBody');
        document.getElementById('accountsCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-secondary py-3">Nenhuma conta cadastrada.</td></tr>';
            return;
        }
        tbody.innerHTML = items.map(a => {
            const servBadges = [
                Number(a.boleto_registration_enabled ?? 1) === 0 ? '<span class="badge bg-yellow-lt text-yellow">Sem registro</span>' : '',
                Number(a.bolepix_enabled ?? 0) === 1 ? '<span class="badge bg-teal-lt text-teal">Bolepix</span>' : '',
                Number(a.caixa_sitcs_enabled ?? 0) === 1 ? '<span class="badge bg-orange-lt text-orange">SITCS</span>' : '',
                a.pix_key_type ? '<span class="badge bg-azure-lt text-azure">PIX</span>' : '',
            ].filter(Boolean).join(' ');
            const branch = `Ag.&nbsp;${htmlEsc(a.branch_code)}${a.branch_digit ? '-' + htmlEsc(a.branch_digit) : ''}`;
            return `
                <tr>
                    <td><code class="me-1">${htmlEsc(a.bank_code_febraban)}</code>${htmlEsc(a.bank_name)}</td>
                    <td>
                        <div>${htmlEsc(a.number)}${a.digit ? '-' + htmlEsc(a.digit) : ''}</div>
                        <div class="text-secondary small">${branch}</div>
                    </td>
                    <td class="d-none-until-1000">${htmlEsc(a.purpose)}</td>
                    <td>${servBadges || '<span class="text-secondary">—</span>'}</td>
                    <td>${statusBadge(a.status)}</td>
                    <td>${accountActions(a)}</td>
                </tr>`;
        }).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('accountsSearch').addEventListener('input', function () {
        renderAccounts(applyFilter(state.accounts.all, this.value, 'bank_code_febraban', 'bank_name', 'branch_code', 'number', 'agreement_code', 'wallet_code', 'wallet_variation', 'purpose'));
    });

    const accountForm    = document.getElementById('accountForm');
    const accountEditId  = document.getElementById('accountEditId');
    const accountSaveBtn = document.getElementById('accountSaveBtn');
    const accountBankId  = document.getElementById('accountBankId');

    state.accounts.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('accountModal'));
    state.accounts.detailsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('accountDetailsModal'));

    accountBankId.addEventListener('change', () => {
        syncBranchSelect();
        toggleSitcsSection();
    });

    accountForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const id = accountEditId.value;
        const sitcsUnion = normalizeSitcsUnionCode(
            document.getElementById('accountSitcsUnionCode').value,
            document.getElementById('accountSitcsUnionDigit').value
        );
        const payload = {
            branch_id: Number(document.getElementById('accountBranchId').value || 0),
            number: document.getElementById('accountNumber').value.trim(),
            digit: document.getElementById('accountDigit').value.trim(),
            account_type: document.getElementById('accountType').value,
            agreement_code: document.getElementById('accountAgreementCode').value.trim(),
            sicoob_contract: document.getElementById('accountSicoobContract').value.trim() || null,
            wallet_code: document.getElementById('accountWalletCode').value.trim(),
            wallet_variation: document.getElementById('accountWalletVariation').value.trim(),
            purpose: document.getElementById('accountPurpose').value.trim(),
            boleto_fee: document.getElementById('accountBoletoFee').value || '0.00',
            boleto_registration_enabled: document.getElementById('accountBoletoRegistrationEnabled').checked ? 1 : 0,
            bolepix_enabled: document.getElementById('accountBolepixEnabled').checked ? 1 : 0,
            pix_key_type: document.getElementById('accountPixKeyType').value,
            pix_key: normalizePixKeyInput(document.getElementById('accountPixKey').value, document.getElementById('accountPixKeyType').value),
            pix_expiration_seconds: document.getElementById('accountPixExpirationSeconds').value || '86400',
            caixa_sitcs_enabled: document.getElementById('accountSitcsEnabled').checked ? 1 : 0,
            caixa_sitcs_entity_type: document.getElementById('accountSitcsEntityType').value,
            caixa_sitcs_union_code_5: sitcsUnion.code,
            caixa_sitcs_union_digit: sitcsUnion.digit,
            caixa_sitcs_payment_type: document.getElementById('accountSitcsPaymentType').value,
            caixa_sitcs_min_amount: document.getElementById('accountSitcsMinAmount').value || null,
            caixa_sitcs_max_amount: document.getElementById('accountSitcsMaxAmount').value || null,
            next_batch_number: document.getElementById('accountNextBatchNumber').value || '1',
            next_boleto_number: document.getElementById('accountNextBoletoNumber').value || '1',
        };
        const url = id ? `/api/master-data/bank-accounts/?id=${id}` : '/api/master-data/bank-accounts/';
        const method = id ? 'PUT' : 'POST';

        accountSaveBtn.classList.add('btn-loading');
        accountSaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.accounts.modal.hide(); loadAccounts(); }
            })
            .catch(() => showToast('Erro ao salvar conta.'))
            .finally(() => { accountSaveBtn.classList.remove('btn-loading'); accountSaveBtn.disabled = false; });
    });

    ['accountNumber', 'accountDigit', 'accountAgreementCode', 'accountSicoobContract', 'accountWalletCode', 'accountWalletVariation'].forEach((id) => {
        const input = document.getElementById(id);
        input.addEventListener('input', (event) => {
            event.target.value = cleanBankInput(event.target.value);
        });
    });
    ['accountNextBatchNumber', 'accountNextBoletoNumber'].forEach((id) => {
        const input = document.getElementById(id);
        input.addEventListener('input', (event) => {
            event.target.value = onlyDigits(event.target.value).slice(0, 10);
        });
    });
    document.getElementById('accountPixKey').addEventListener('input', (event) => {
        event.target.value = normalizePixKeyInput(event.target.value, document.getElementById('accountPixKeyType').value);
    });
    document.getElementById('accountSitcsUnionCode').addEventListener('input', (event) => {
        event.target.value = event.target.value.replace(/[^0-9.\-]/g, '').slice(0, 18);
    });
    document.getElementById('accountSitcsUnionCode').addEventListener('blur', syncSitcsUnionFieldsFromFullCode);
    document.getElementById('accountSitcsUnionDigit').addEventListener('input', (event) => {
        event.target.value = onlyDigits(event.target.value).slice(0, 1);
    });
    document.getElementById('accountSitcsPaymentType').addEventListener('change', toggleSitcsRangeFields);
    document.getElementById('accountType').addEventListener('change', toggleAccountTypeHint);

    function toggleAccountTypeHint() {
        document.getElementById('accountUnusedHint').classList.toggle('d-none', document.getElementById('accountType').value !== 'unused');
    }

    function selectedAccountBankCode() {
        const bankId = Number(accountBankId.value || 0);
        const bank = state.banks.all.find(item => Number(item.id) === bankId);
        return String(bank?.code_febraban || '').padStart(3, '0');
    }

    function toggleSitcsSection() {
        const isCaixa = selectedAccountBankCode() === '104';
        const section = document.getElementById('accountSitcsSection');
        section.classList.toggle('d-none', !isCaixa);
        if (!isCaixa) {
            document.getElementById('accountSitcsEnabled').checked = false;
            document.getElementById('accountSitcsEntityType').value = '';
            document.getElementById('accountSitcsUnionCode').value = '';
            document.getElementById('accountSitcsUnionDigit').value = '';
            document.getElementById('accountSitcsPaymentType').value = 'fixed';
            document.getElementById('accountSitcsMinAmount').value = '';
            document.getElementById('accountSitcsMaxAmount').value = '';
        }
        toggleSitcsRangeFields();
    }

    function toggleSitcsRangeFields() {
        const showRange = document.getElementById('accountSitcsPaymentType').value === 'range'
            && !document.getElementById('accountSitcsSection').classList.contains('d-none');
        document.querySelectorAll('.account-sitcs-range').forEach((el) => el.classList.toggle('d-none', !showRange));
    }

    function syncBankSelects() {
        const options = '<option value="">Selecione</option>' + state.banks.all
            .filter(bank => Number(bank.status) === 1)
            .map(bank => `<option value="${bank.id}">${htmlEsc(bank.code_febraban)} — ${htmlEsc(bank.name)}</option>`)
            .join('');
        document.getElementById('branchBankId').innerHTML = options;
        accountBankId.innerHTML = options;
        syncBranchSelect();
        toggleSitcsSection();
    }

    function syncBranchSelect(selectedBranchId = '') {
        const bankId = Number(accountBankId.value || 0);
        const branches = state.branches.all.filter(branch => Number(branch.status) === 1 && (!bankId || Number(branch.bank_id) === bankId));
        document.getElementById('accountBranchId').innerHTML = '<option value="">Selecione</option>' + branches
            .map(branch => `<option value="${branch.id}">${htmlEsc(branch.code)}${branch.digit ? '-' + htmlEsc(branch.digit) : ''} — ${htmlEsc(branch.name)}</option>`)
            .join('');

        if (selectedBranchId) {
            document.getElementById('accountBranchId').value = String(selectedBranchId);
        }
    }

    function accountTypeLabel(type) {
        if (type === 'investment') return 'Aplicações';
        if (type === 'unused') return '<span class="badge bg-secondary-lt text-secondary">Sem uso</span>';
        return 'Conta corrente';
    }

    function accountActions(a) {
        const detailsButton = `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-primary" onclick="openAccountDetails(${a.id})" title="Detalhes" data-bs-toggle="tooltip" aria-label="Detalhes">?</button>`;
        if (!canManage) {
            return `<div class="sindg-actions">${detailsButton}</div>`;
        }

        return `<div class="sindg-actions">${detailsButton}${actionsBtns(a.id, 'accounts')}</div>`;
    }

    function pixKeyTypeLabel(type) {
        return { cpf: 'CPF', cnpj: 'CNPJ', phone: 'Celular', email: 'E-mail', random: 'Chave Aleatória' }[type] || type || '—';
    }

    function sitcsEntityTypeLabel(type) {
        return { '1': 'Sindicato', '2': 'Federação', '3': 'Confederação', '4': 'MTE', '5': 'Central Sindical' }[String(type)] || type || '—';
    }

    function sitcsPaymentTypeLabel(type) {
        if (type === 'any') return 'Aceita qualquer valor';
        if (type === 'range') return 'Aceita valor dentro de faixa';
        return 'Não aceita valor divergente';
    }

    function fmtCurrency(value) {
        return Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function fmtExpiration(secs) {
        const n = Number(secs || 86400);
        if (n % 3600 === 0) return `${n / 3600}h`;
        if (n % 60 === 0) return `${n / 60} min`;
        return `${n}s`;
    }

    window.openAccountDetails = function (id) {
        const item = state.accounts.all.find(account => Number(account.id) === Number(id));
        if (!item) return;

        const boletoRegEnabled = Number(item.boleto_registration_enabled ?? 1) === 1;
        const bolepixEnabled   = Number(item.bolepix_enabled ?? 0) === 1;
        const sitcsEnabled     = Number(item.caixa_sitcs_enabled ?? 0) === 1;
        const hasPix           = !!(item.pix_key_type);
        const accountTypeTxt   = item.account_type === 'investment' ? 'Aplicações' : (item.account_type === 'unused' ? 'Sem uso' : 'Conta corrente');

        document.getElementById('accountDetailsTitle').textContent = `${item.bank_name || 'Conta'} — ${item.number}${item.digit ? '-' + item.digit : ''}`;
        document.getElementById('accountDetailsBody').innerHTML = `
            <div class="row g-3">
                ${detailBlock('Banco', `${item.bank_code_febraban} — ${item.bank_name || ''}`)}
                ${detailBlock('Agência', `${item.branch_code || '—'}${item.branch_digit ? '-' + item.branch_digit : ''}${item.branch_name ? ' — ' + item.branch_name : ''}`)}
                ${detailBlock('Conta', `${item.number || '—'}${item.digit ? '-' + item.digit : ''}`)}
                ${detailBlock('Tipo', accountTypeTxt)}
                ${detailBlock('Finalidade interna', item.purpose)}
                ${detailBlock('Status', Number(item.status) === 1 ? 'Ativo' : 'Inativo')}
            </div>
            <hr class="my-3">
            <div class="text-secondary small fw-semibold mb-2 text-uppercase" style="letter-spacing:.05em">Boleto</div>
            <div class="row g-3">
                ${detailBlock('Convênio', item.agreement_code || '—')}
                ${detailBlock('Carteira', (item.wallet_code || item.wallet_variation) ? `${item.wallet_code || '—'}${item.wallet_variation ? ' / Var. ' + item.wallet_variation : ''}` : '—')}
                ${item.sicoob_contract ? detailBlock('Contrato Sicoob', item.sicoob_contract) : ''}
                ${detailBlock('Taxa por boleto', fmtCurrency(item.boleto_fee))}
                ${detailBlock('Registro bancário', boletoRegEnabled ? 'Habilitado' : 'Sem registro bancário')}
                ${detailBlock('Bolepix', bolepixEnabled ? 'Habilitado' : 'Não habilitado')}
                ${detailBlock('Seq. remessa (lote)', String(item.next_batch_number || 1))}
                ${detailBlock('Próx. nosso número', String(item.next_boleto_number || 1))}
            </div>
            ${hasPix ? `
            <hr class="my-3">
            <div class="text-secondary small fw-semibold mb-2 text-uppercase" style="letter-spacing:.05em">PIX</div>
            <div class="row g-3">
                ${detailBlock('Tipo de chave', pixKeyTypeLabel(item.pix_key_type))}
                ${detailBlock('Chave PIX', item.pix_key || '—')}
                ${detailBlock('Expiração do QR Code', fmtExpiration(item.pix_expiration_seconds))}
            </div>` : ''}
            ${sitcsEnabled ? `
            <hr class="my-3">
            <div class="text-secondary small fw-semibold mb-2 text-uppercase" style="letter-spacing:.05em">Guias SITCS (Caixa)</div>
            <div class="row g-3">
                ${detailBlock('Tipo de entidade', sitcsEntityTypeLabel(item.caixa_sitcs_entity_type))}
                ${detailBlock('Código sindical', item.caixa_sitcs_union_code_5 ? `${item.caixa_sitcs_union_code_5}${item.caixa_sitcs_union_digit ? '-' + item.caixa_sitcs_union_digit : ''}` : '—')}
                ${detailBlock('Pagamento divergente', sitcsPaymentTypeLabel(item.caixa_sitcs_payment_type))}
                ${item.caixa_sitcs_payment_type === 'range' ? detailBlock('Faixa de valores', `${fmtCurrency(item.caixa_sitcs_min_amount)} a ${fmtCurrency(item.caixa_sitcs_max_amount)}`) : ''}
            </div>` : ''}
        `;
        state.accounts.detailsModal.show();
    };

    function onlyDigits(value) {
        return String(value ?? '').replace(/\D/g, '');
    }

    function normalizeSitcsUnionCode(codeValue, digitValue = '') {
        const codeDigits = onlyDigits(codeValue);
        const explicitDigit = onlyDigits(digitValue).slice(0, 1);
        const code = codeDigits.length > 5
            ? codeDigits.slice(-6, -1)
            : codeDigits.slice(0, 5);
        const digit = explicitDigit || (codeDigits.length > 5 ? codeDigits.slice(-1) : '');

        return { code, digit };
    }

    function syncSitcsUnionFieldsFromFullCode() {
        const codeField = document.getElementById('accountSitcsUnionCode');
        const digitField = document.getElementById('accountSitcsUnionDigit');
        const normalized = normalizeSitcsUnionCode(codeField.value, digitField.value);

        codeField.value = normalized.code;
        if (normalized.digit) {
            digitField.value = normalized.digit;
        }
    }

    function cleanBankInput(value) {
        return String(value ?? '').replace(/[^A-Za-z0-9.\-\/]/g, '');
    }

    function normalizePixKeyInput(value, type) {
        const raw = String(value ?? '').trim();
        if (type === 'cpf') return onlyDigits(raw).slice(0, 11);
        if (type === 'cnpj') return onlyDigits(raw).slice(0, 14);
        if (type === 'phone') return raw.replace(/[^0-9+]/g, '').slice(0, 20);
        if (type === 'email') return raw.toLowerCase().slice(0, 140);
        if (type === 'random') return raw.replace(/[^A-Za-z0-9.\-]/g, '').slice(0, 140);
        return raw.slice(0, 140);
    }

    // ------------------------------------------------------------------
    // FERIADOS
    // ------------------------------------------------------------------

    function loadHolidays() {
        const params = new URLSearchParams();
        const year = document.getElementById('holidaysYear').value;
        const cityId = document.getElementById('holidaysCityFilter').value;
        const scope = document.getElementById('holidaysScopeFilter').value;

        if (year) params.set('year', year);
        if (cityId) params.set('city_id', cityId);
        if (scope) params.set('scope', scope);

        fetch(`/api/master-data/holidays/${params.toString() ? '?' + params.toString() : ''}`)
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.holidays.all = p.data;
                renderHolidays(filteredHolidaysBySearch());
            })
            .catch(() => showToast('Erro ao carregar feriados.'));
    }

    function renderHolidays(items) {
        updateReplicateBanner();
        const tbody = document.getElementById('holidaysBody');
        document.getElementById('holidaysCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = `<tr><td colspan="${canManage ? 6 : 5}" class="text-center text-secondary py-3">Nenhum feriado cadastrado.</td></tr>`;
            return;
        }

        tbody.innerHTML = items.map(holiday => `
            <tr>
                <td data-sort-value="${holiday.holiday_date || ''}">${formatDatePtBr(holiday.holiday_date)}</td>
                <td>${htmlEsc(holiday.name)}</td>
                <td>${holidayScopeLabel(holiday.scope)}</td>
                <td>${holiday.city_name ? `${htmlEsc(holiday.city_name)}/${htmlEsc(holiday.city_uf)}` : '<span class="text-secondary">Todas</span>'}</td>
                <td>${holidaySourceLabel(holiday.source)}</td>
                ${canManage ? `<td>${holidayActions(holiday)}</td>` : ''}
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    document.getElementById('holidaysSearch').addEventListener('input', function () {
        renderHolidays(filteredHolidaysBySearch());
    });
    document.getElementById('holidaysYear').value = String(new Date().getFullYear());
    ['holidaysYear', 'holidaysCityFilter', 'holidaysScopeFilter'].forEach((id) => {
        document.getElementById(id).addEventListener('change', loadHolidays);
    });

    function applyShiftDueDateSetting(enabled) {
        const input = document.getElementById('shiftDueDateToBusinessDay');
        if (input) {
            input.checked = Number(enabled) === 1 || enabled === true;
        }
    }

    function loadShiftDueDateSetting() {
        fetch('/api/master-data/calendar-settings/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar a opção de vencimento.');
                    return;
                }
                applyShiftDueDateSetting(payload.data?.shift_due_date_to_business_day);
            })
            .catch(() => showToast('Erro ao carregar a opção de vencimento.'));
    }

    document.getElementById('saveShiftDueDateButton')?.addEventListener('click', function () {
        const button = this;
        const enabled = document.getElementById('shiftDueDateToBusinessDay')?.checked === true;
        button.disabled = true;
        fetch('/api/master-data/calendar-settings/', {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({shift_due_date_to_business_day: enabled}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Configuração salva.' : 'Não foi possível salvar.'));
                if (payload.success) {
                    applyShiftDueDateSetting(payload.data?.shift_due_date_to_business_day);
                }
            })
            .catch(() => showToast('Erro ao salvar a opção de vencimento.'))
            .finally(() => {
                button.disabled = false;
            });
    });

    loadShiftDueDateSetting();

    function filteredHolidaysBySearch() {
        const query = (document.getElementById('holidaysSearch').value || '').toLowerCase();

        if (!query) {
            return state.holidays.all;
        }

        return state.holidays.all.filter((holiday) => [
            holiday.name,
            holiday.holiday_date,
            holiday.scope,
            holiday.source,
            holiday.city_name,
            holiday.city_uf,
        ].join(' ').toLowerCase().includes(query));
    }

    const holidayForm = document.getElementById('holidayForm');
    const holidayEditId = document.getElementById('holidayEditId');
    const holidaySaveBtn = document.getElementById('holidaySaveBtn');

    state.holidays.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('holidayModal'));

    holidayForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const id = holidayEditId.value;
        const payload = {
            city_id: Number(document.getElementById('holidayCityId').value || 0),
            holiday_date: document.getElementById('holidayDate').value,
            name: document.getElementById('holidayName').value.trim(),
        };
        const url = id ? `/api/master-data/holidays/?id=${id}` : '/api/master-data/holidays/';
        const method = id ? 'PUT' : 'POST';

        holidaySaveBtn.classList.add('btn-loading');
        holidaySaveBtn.disabled = true;

        fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(p => {
                showToast(p.message);
                if (p.success) { state.holidays.modal.hide(); loadHolidays(); }
            })
            .catch(() => showToast('Erro ao salvar feriado.'))
            .finally(() => { holidaySaveBtn.classList.remove('btn-loading'); holidaySaveBtn.disabled = false; });
    });

    function syncHolidayCitySelect(selectedCityId = '') {
        const select = document.getElementById('holidayCityId');
        const filterSelect = document.getElementById('holidaysCityFilter');
        if (!select || !filterSelect) return;
        const current = selectedCityId || select.value;
        const filterCurrent = filterSelect.value;
        select.innerHTML = '<option value="">Selecione</option>' + state.cities.all
            .filter(city => Number(city.status) === 1)
            .map(city => `<option value="${city.id}">${htmlEsc(city.name)}/${htmlEsc(city.uf)}</option>`)
            .join('');
        filterSelect.innerHTML = '<option value="">Todas as cidades</option>' + state.cities.all
            .filter(city => Number(city.status) === 1)
            .map(city => `<option value="${city.id}">${htmlEsc(city.name)}/${htmlEsc(city.uf)}</option>`)
            .join('');
        if (current) {
            select.value = String(current);
        }
        if (filterCurrent) {
            filterSelect.value = String(filterCurrent);
        }
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(select, {
                placeholder: 'Buscar cidade',
                emptyText: 'Cidade não encontrada.',
            });
            window.SindGSearchableSelect.enhance(filterSelect, {
                placeholder: 'Buscar cidade',
                emptyText: 'Cidade não encontrada.',
                allowClear: true,
            });
        }
    }

    function updateReplicateBanner() {
        const banner = document.getElementById('holidaysReplicateBanner');
        if (!banner || !canManage) return;
        const year = parseInt(document.getElementById('holidaysYear').value) || 0;
        const scopeFilter = document.getElementById('holidaysScopeFilter').value;
        const cityFilter = document.getElementById('holidaysCityFilter').value;
        const hasMunicipal = state.holidays.all.some(h => h.scope === 'municipal');
        const show = year >= new Date().getFullYear() && !cityFilter && scopeFilter !== 'national' && !hasMunicipal;
        banner.classList.toggle('d-none', !show);
        if (show) {
            document.getElementById('holidaysReplicateYear').textContent = year;
            document.getElementById('holidaysReplicatePrevYear').textContent = year - 1;
        }
    }

    window.replicateHolidays = async function () {
        const year = parseInt(document.getElementById('holidaysYear').value);
        const prevYear = year - 1;
        const btn = document.getElementById('holidaysReplicateBtn');
        btn.classList.add('btn-loading');
        btn.disabled = true;
        try {
            const [prevResp, curResp] = await Promise.all([
                fetch(`/api/master-data/holidays/?year=${prevYear}&scope=municipal`).then(r => r.json()),
                fetch(`/api/master-data/holidays/?year=${year}&scope=municipal`).then(r => r.json()),
            ]);
            if (!prevResp.success || !prevResp.data.length) {
                showToast(`Nenhum feriado municipal em ${prevYear} para replicar.`);
                return;
            }
            const existing = new Set((curResp.data || []).map(h => `${h.city_id}|${h.holiday_date.slice(5)}`));
            const toCreate = prevResp.data.filter(h => !existing.has(`${h.city_id}|${h.holiday_date.slice(5)}`));
            if (!toCreate.length) {
                showToast(`Feriados de ${prevYear} já foram replicados para ${year}.`);
                return;
            }
            let imported = 0;
            for (const h of toCreate) {
                const r = await fetch('/api/master-data/holidays/', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ city_id: h.city_id, holiday_date: String(year) + h.holiday_date.slice(4), name: h.name }),
                });
                const p = await r.json();
                if (p.success) imported++;
            }
            showToast(`${imported} feriado(s) replicado(s) de ${prevYear} para ${year}. Revise as datas.`);
            loadHolidays();
        } catch {
            showToast('Erro ao replicar feriados.');
        } finally {
            btn.classList.remove('btn-loading');
            btn.disabled = false;
        }
    }

    function holidayActions(holiday) {
        if (holiday.scope !== 'municipal') {
            return '<span class="badge bg-secondary-lt text-secondary">Somente leitura</span>';
        }

        return `
            <div class="sindg-actions">
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" onclick="openEdit('holidays', ${holiday.id})" title="Editar" data-bs-toggle="tooltip" aria-label="Editar">✎</button>
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger" onclick="confirmDelete('holidays', ${holiday.id})" title="Excluir" data-bs-toggle="tooltip" aria-label="Excluir">×</button>
            </div>`;
    }

    function holidayScopeLabel(scope) {
        return scope === 'municipal'
            ? '<span class="badge bg-orange-lt text-orange">Municipal</span>'
            : '<span class="badge bg-blue-lt text-blue">Nacional</span>';
    }

    function holidaySourceLabel(source) {
        if (source === 'manual') return 'Manual';
        if (source === 'manual_override') return 'Ajustado pelo operador';
        if (source === 'municipal_api') return 'API municipal';
        if (source === 'brasilapi') return 'BrasilAPI';
        return 'Sincronizado';
    }

    function formatDatePtBr(date) {
        if (!date) return '—';
        const parts = String(date).split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : htmlEsc(date);
    }

    // ------------------------------------------------------------------
    // TIPOS DE CONTRIBUIÇÃO
    // ------------------------------------------------------------------

    function loadContributionTypeFormData() {
        if (!canViewContributionTypes) {
            return Promise.resolve();
        }

        return fetch('/api/contribution-types/form-data/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.contributionTypes.formData = p.data;
            })
            .catch(() => showToast('Erro ao carregar dados dos tipos de contribuição.'));
    }

    function loadContributionTypes() {
        if (!canViewContributionTypes) {
            return;
        }

        fetch('/api/contribution-types/')
            .then(r => r.json())
            .then(p => {
                if (!p.success) { showToast(p.message); return; }
                state.contributionTypes.all = p.data;
                renderContributionTypes(p.data);
            })
            .catch(() => showToast('Erro ao carregar tipos de contribuição.'));
    }

    function renderContributionTypes(items) {
        const tbody = document.getElementById('contributionTypesBody');

        if (!tbody) {
            return;
        }

        document.getElementById('contributionTypesCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        if (!items.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="text-center text-secondary py-3">Nenhum tipo de contribuição cadastrado.</td></tr>';
            return;
        }

        tbody.innerHTML = items.map(type => `
            <tr>
                <td data-sort-value="${htmlEsc(type.description)}">
                    <div class="fw-semibold">${htmlEsc(type.description)}</div>
                    <div class="text-muted small">Multa ${Number(type.fine_percent || 0).toLocaleString('pt-BR', {maximumFractionDigits: 6})}% / Juros ${Number(type.monthly_interest_percent || 0).toLocaleString('pt-BR', {maximumFractionDigits: 6})}% a.m.</div>
                </td>
                <td class="d-none-until-1000">${htmlEsc(periodicityLabel(type.periodicity))}</td>
                <td class="d-none-until-900">${htmlEsc(contributionTypeAccountLabel(type))}</td>
                <td class="d-none-until-1100">${htmlEsc(restrictionLabel(type.regimes, 'regime'))}</td>
                <td class="d-none-until-1200">${htmlEsc(restrictionLabel(type.company_sizes, 'porte'))}</td>
                <td class="d-none-until-1300">${Number(type.is_required_for_certificate) === 1 ? 'Obrigatório' : 'Não'}</td>
                <td>${statusBadge(type.status)}</td>
                <td>${contributionTypeActions(type.id)}</td>
            </tr>`).join('');
        refreshActionTooltips(tbody);
    }

    function contributionTypeActions(id) {
        const detailsButton = `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-primary" onclick="openContributionTypeDetails(${id})" title="Detalhes" data-bs-toggle="tooltip" aria-label="Detalhes">?</button>`;
        if (!canManageContributionTypes) {
            return `<div class="sindg-actions">${detailsButton}</div>`;
        }

        return `
            <div class="sindg-actions">
                ${detailsButton}
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" onclick="openEdit('contributionTypes', ${id})" title="Editar" data-bs-toggle="tooltip" aria-label="Editar">✎</button>
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-success" onclick="applyContributionTypeToCompanies(${id})" title="Aplicar aos contribuintes elegíveis" data-bs-toggle="tooltip" aria-label="Aplicar aos contribuintes elegíveis">✓</button>
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" onclick="removeContributionTypeFromCompanies(${id})" title="Remover dos contribuintes" data-bs-toggle="tooltip" aria-label="Remover dos contribuintes">−</button>
                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" onclick="toggleSt('contributionTypes', ${id})" title="Alternar status" data-bs-toggle="tooltip" aria-label="Alternar status">⏸</button>
            </div>`;
    }

    function restrictionLabel(values, kind) {
        if ((values || []).length) {
            return values.join(', ');
        }

        return kind === 'porte'
            ? 'Sem restrição de porte'
            : 'Sem restrição de regime';
    }

    function notifyContributionTypeRestrictionReview(kind) {
        if (!canViewContributionTypes) {
            return;
        }

        const restrictedTypes = state.contributionTypes.all.filter((type) => {
            const values = kind === 'porte' ? type.company_sizes : type.regimes;
            return (values || []).length > 0;
        });

        if (!restrictedTypes.length) {
            showToast(`Novo ${kind} cadastrado. Tipos sem restrição passam a incluí-lo automaticamente.`);
            return;
        }

        showToast(`Novo ${kind} cadastrado. Revise ${restrictedTypes.length} tipo(s) de contribuição com restrição explícita antes de cobrar esse enquadramento.`);
    }

    if (canViewContributionTypes) {
        document.getElementById('contributionTypesSearch').addEventListener('input', function () {
            const q = this.value.toLowerCase();
            renderContributionTypes(state.contributionTypes.all.filter((type) => {
                const haystack = [
                    type.description,
                    type.bank_code_febraban,
                    type.bank_name,
                    type.branch_code,
                    type.bank_account_number,
                    type.bank_account_purpose,
                    ...(type.regimes || []),
                    ...(type.company_sizes || []),
                ].join(' ').toLowerCase();

                return haystack.includes(q);
            }));
        });
    }

    let pendingContributionTypeBulkAction = null;

    if (canViewContributionTypes && canManageContributionTypes) {
        const contributionTypeForm = document.getElementById('contributionTypeForm');
        const contributionTypeEditId = document.getElementById('contributionTypeEditId');
        const contributionTypeSaveBtn = document.getElementById('contributionTypeSaveBtn');

        state.contributionTypes.modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('contributionTypeModal'));
        state.contributionTypes.bulkModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('contributionTypeBulkModal'));

        contributionTypeForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const id = contributionTypeEditId.value;
            const payload = {
                description: document.getElementById('contributionTypeDescription').value.trim(),
                bank_account_id: Number(document.getElementById('contributionTypeBankAccountId').value || 0),
                periodicity: document.getElementById('contributionTypePeriodicity').value,
                calculation_strategy: document.getElementById('contributionTypeStrategy').value,
                include_bank_fee: document.getElementById('contributionTypeIncludeBankFee').checked ? 1 : 0,
                fine_percent: document.getElementById('contributionTypeFinePercent').value || 0,
                monthly_interest_percent: document.getElementById('contributionTypeMonthlyInterestPercent').value || 0,
                instruction_1: document.getElementById('contributionTypeInstruction1').value.trim() || null,
                instruction_2: document.getElementById('contributionTypeInstruction2').value.trim() || null,
                instruction_3: document.getElementById('contributionTypeInstruction3').value.trim() || null,
                instruction_4: document.getElementById('contributionTypeInstruction4').value.trim() || null,
                is_required_for_certificate: Number(document.getElementById('contributionTypeCertificate').value || 0),
                category: document.getElementById('contributionTypeCategory').value || null,
                regime_ids: selectedIds(document.getElementById('contributionTypeRegimeIds')),
                company_size_ids: selectedIds(document.getElementById('contributionTypeCompanySizeIds')),
                apply_to_companies: !id && document.getElementById('contributionTypeApplyToEligible').checked ? 'eligible' : 'none',
            };
            const url = id ? `/api/contribution-types/?id=${id}` : '/api/contribution-types/';
            const method = id ? 'PUT' : 'POST';

            contributionTypeSaveBtn.classList.add('btn-loading');
            contributionTypeSaveBtn.disabled = true;

            fetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
                .then(r => r.json())
                .then(p => {
                    showToast(p.message);
                    if (p.success) { state.contributionTypes.modal.hide(); loadContributionTypes(); }
                })
                .catch(() => showToast('Erro ao salvar tipo de contribuição.'))
                .finally(() => { contributionTypeSaveBtn.classList.remove('btn-loading'); contributionTypeSaveBtn.disabled = false; });
        });

        document.getElementById('ctWizNextBtn').addEventListener('click', () => {
            if (ctWizCurrentStep === 1) {
                const desc = document.getElementById('contributionTypeDescription').value.trim();
                const acct = document.getElementById('contributionTypeBankAccountId').value;
                if (!desc) {
                    showToast('Informe a descrição do tipo de contribuição.');
                    document.getElementById('contributionTypeDescription').focus();
                    return;
                }
                if (!acct) {
                    showToast('Selecione a conta corrente.');
                    document.getElementById('contributionTypeBankAccountId').focus();
                    return;
                }
            }
            window.goToCtWizStep(ctWizCurrentStep + 1);
        });

        document.getElementById('ctWizBackBtn').addEventListener('click', () => {
            window.goToCtWizStep(ctWizCurrentStep - 1);
        });

        document.getElementById('contributionTypeBulkConfirmBtn').addEventListener('click', () => {
            if (!pendingContributionTypeBulkAction) return;
            executeContributionTypeBulkAction(pendingContributionTypeBulkAction);
        });
    }

    function contributionTypeAccountLabel(account) {
        const number = account.bank_account_number ?? account.number ?? '';
        const digitValue = account.bank_account_digit ?? account.digit ?? '';
        const digit = digitValue ? `-${digitValue}` : '';
        return `${account.bank_code_febraban || ''} ${account.bank_name || ''} / Ag. ${account.branch_code || ''} / Cc. ${number}${digit}`;
    }

    function periodicityLabel(value) {
        return { monthly: 'Mensal', annual: 'Anual', single: 'Única' }[value] || value;
    }

    function selectedIds(select) {
        return Array.from(select.selectedOptions).map(option => Number(option.value)).filter(Boolean);
    }

    function fillContributionSelect(select, items, labelFactory, selectedValues = []) {
        const selected = selectedValues.map(String);
        select.innerHTML = items.map((item) => {
            const value = String(item.id);
            const isSelected = selected.includes(value) ? ' selected' : '';
            return `<option value="${value}"${isSelected}>${htmlEsc(labelFactory(item))}</option>`;
        }).join('');
    }

    let ctWizCurrentStep = 1;

    window.goToCtWizStep = function (step) {
        ctWizCurrentStep = Math.max(1, Math.min(3, Number(step) || 1));
        [1, 2, 3].forEach((n) => {
            document.getElementById(`ctStep${n}`).classList.toggle('d-none', n !== ctWizCurrentStep);
            document.getElementById(`ctWizStep${n}`).classList.toggle('active', n === ctWizCurrentStep);
        });
        document.getElementById('ctWizBackBtn').style.display = ctWizCurrentStep > 1 ? '' : 'none';
        document.getElementById('ctWizNextBtn').style.display = ctWizCurrentStep < 3 ? '' : 'none';
    };

    function prepareContributionTypeModal(item = null) {
        if (!canViewContributionTypes || !canManageContributionTypes) {
            return;
        }

        const formData = state.contributionTypes.formData;
        document.getElementById('contributionTypeEditId').value = item ? item.id : '';
        document.getElementById('contributionTypeForm').reset();
        document.getElementById('contributionTypeModalTitle').textContent = item ? 'Editar Tipo de Contribuição' : 'Novo Tipo de Contribuição';
        fillContributionSelect(document.getElementById('contributionTypeBankAccountId'), formData.bank_accounts || [], contributionTypeAccountLabel, item ? [item.bank_account_id] : []);
        fillContributionSelect(document.getElementById('contributionTypeRegimeIds'), formData.regimes || [], regime => regime.name, item ? item.regime_ids : []);
        fillContributionSelect(document.getElementById('contributionTypeCompanySizeIds'), formData.company_sizes || [], size => `${size.acronym} — ${size.name}`, item ? item.company_size_ids : []);
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(document.getElementById('contributionTypeRegimeIds'), {
                placeholder: 'Buscar e adicionar regimes',
                emptyText: 'Regime não encontrado.',
                multiple: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('contributionTypeCompanySizeIds'), {
                placeholder: 'Buscar e adicionar portes',
                emptyText: 'Porte não encontrado.',
                multiple: true,
            });
        }

        document.getElementById('contributionTypeIncludeBankFee').checked = false;
        document.getElementById('contributionTypeFinePercent').value = '0';
        document.getElementById('contributionTypeMonthlyInterestPercent').value = '0';
        document.getElementById('contributionTypeInstruction1').value = '';
        document.getElementById('contributionTypeInstruction2').value = '';
        document.getElementById('contributionTypeInstruction3').value = '';
        document.getElementById('contributionTypeInstruction4').value = '';
        document.getElementById('contributionTypeCategory').value = '';
        document.getElementById('contributionTypeApplyToEligible').checked = false;
        document.getElementById('contributionTypeBulkApplyWrap').classList.toggle('d-none', Boolean(item));

        if (item) {
            document.getElementById('contributionTypeDescription').value = item.description;
            document.getElementById('contributionTypePeriodicity').value = item.periodicity;
            document.getElementById('contributionTypeStrategy').value = item.calculation_strategy || 'progressive';
            document.getElementById('contributionTypeIncludeBankFee').checked = Number(item.include_bank_fee) === 1;
            document.getElementById('contributionTypeFinePercent').value = Number(item.fine_percent || 0);
            document.getElementById('contributionTypeMonthlyInterestPercent').value = Number(item.monthly_interest_percent || 0);
            document.getElementById('contributionTypeInstruction1').value = item.instruction_1 || '';
            document.getElementById('contributionTypeInstruction2').value = item.instruction_2 || '';
            document.getElementById('contributionTypeInstruction3').value = item.instruction_3 || '';
            document.getElementById('contributionTypeInstruction4').value = item.instruction_4 || '';
            document.getElementById('contributionTypeCertificate').value = String(Number(item.is_required_for_certificate));
            document.getElementById('contributionTypeCategory').value = item.category || '';
        }

        window.goToCtWizStep(1);
        state.contributionTypes.modal.show();
    }

    function postContributionTypeBulkAction(id, action, confirmationMessage) {
        const item = state.contributionTypes.all.find(type => Number(type.id) === Number(id));
        if (!item) return;

        const message = confirmationMessage.replace('{tipo}', item.description || 'este tipo');
        document.getElementById('contributionTypeBulkTitle').textContent = action === 'apply_eligible'
            ? 'Aplicar tipo aos contribuintes'
            : 'Remover tipo dos contribuintes';
        document.getElementById('contributionTypeBulkMessage').textContent = message;
        pendingContributionTypeBulkAction = { id, action };
        state.contributionTypes.bulkModal.show();
    }

    function executeContributionTypeBulkAction(pending) {
        const button = document.getElementById('contributionTypeBulkConfirmBtn');
        button.classList.add('btn-loading');
        button.disabled = true;

        fetch(`/api/contribution-types/apply-companies/?id=${encodeURIComponent(pending.id)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: pending.action }),
        })
            .then(r => r.json())
            .then(p => {
                showToast(p.message || 'Ação em massa concluída.');
                if (p.success) {
                    state.contributionTypes.bulkModal.hide();
                    loadContributionTypes();
                    if (window.SindGBoletoGenerator) {
                        window.SindGBoletoGenerator.resetCache();
                    }
                }
            })
            .catch(() => showToast('Erro ao executar ação em massa.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
                pendingContributionTypeBulkAction = null;
            });
    }

    window.applyContributionTypeToCompanies = function (id) {
        postContributionTypeBulkAction(
            id,
            'apply_eligible',
            'Aplicar "{tipo}" aos contribuintes ativos elegíveis? A ação respeita filtros de regime/porte e não cria boletos automaticamente.'
        );
    };

    window.removeContributionTypeFromCompanies = function (id) {
        postContributionTypeBulkAction(
            id,
            'remove_all',
            'Remover "{tipo}" dos contribuintes atualmente marcados? Boletos já gerados não serão alterados.'
        );
    };

    if (canViewContributionTypes) {
        state.contributionTypes.detailsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('contributionTypeDetailsModal'));
    }

    window.openContributionTypeDetails = function (id) {
        const item = state.contributionTypes.all.find(type => Number(type.id) === Number(id));
        if (!item) return;

        const regimes = (item.regimes || []).length
            ? item.regimes
            : ['Sem restrição: inclui regimes ativos atuais e futuros'];
        const sizes = (item.company_sizes || []).length
            ? item.company_sizes
            : ['Sem restrição: inclui portes ativos atuais e futuros'];
        const instructions = [item.instruction_1, item.instruction_2, item.instruction_3, item.instruction_4].filter(Boolean);
        document.getElementById('contributionTypeDetailsTitle').textContent = item.description || 'Detalhes do Tipo de Contribuição';
        document.getElementById('contributionTypeDetailsBody').innerHTML = `
            <div class="row g-3">
                ${detailBlock('Descrição', item.description)}
                ${detailBlock('Conta bancária', contributionTypeAccountLabel(item))}
                ${detailBlock('Periodicidade', periodicityLabel(item.periodicity))}
                ${detailBlock('Estratégia de cálculo', item.calculation_strategy === 'fixed_by_size' ? 'Fixo por porte' : 'Progressivo por capital social')}
                ${detailBlock('Categoria', item.category === 'sindical' ? 'Sindical' : item.category === 'patronal' ? 'Patronal' : item.category === 'outro' ? 'Outro' : 'Não classificada')}
                ${detailBlock('Certificado/REPIS', Number(item.is_required_for_certificate) === 1 ? 'Obrigatório para certificado' : 'Não obrigatório')}
                ${detailBlock('Status', Number(item.status) === 1 ? 'Ativo' : 'Inativo')}
                ${detailBlock('Multa por atraso', `${Number(item.fine_percent || 0).toLocaleString('pt-BR', {maximumFractionDigits: 6})}%`)}
                ${detailBlock('Juros mensal', `${Number(item.monthly_interest_percent || 0).toLocaleString('pt-BR', {maximumFractionDigits: 6})}% a.m.`)}
                ${detailList('Regimes aplicáveis', regimes)}
                ${detailList('Portes aplicáveis', sizes)}
                ${detailList('Instruções curtas do boleto', instructions.length ? instructions : ['Nenhuma instrução cadastrada'])}
                ${cctCoverageSection(item)}
                <div class="col-12">
                    <div class="alert alert-info mb-0">
                        Regimes e portes aqui definem elegibilidade. Valores, faixas, descrições impressas, alíquotas, vencimentos e versões jurídicas ficam em
                        <strong>Financeiro &gt; CCT e Tabelas de Valores</strong>. Se um porte não tiver linha de CCT no exercício, ele pode estar elegível no tipo, mas não terá valor/tabela para gerar ou imprimir corretamente.
                    </div>
                </div>
            </div>`;
        // Guardado pra filterCctDetailsRows() reconstruir a tabela sem precisar buscar o item
        // de novo — o modal pode acumular muitas linhas com o tempo (1 tipo recebe linhas
        // novas a cada exercício), por isso a tabela usa o helper de paginação client-side.
        state.contributionTypes.detailsRows = item.rates_summary || [];
        state.contributionTypes.detailsStrategy = item.calculation_strategy;
        enhanceContributionTypeDetailsFilters();
        const cctDetailsTable = document.getElementById('ctDetailsCctTable');
        if (cctDetailsTable && window.SindGTablePager) {
            window.SindGTablePager.init(cctDetailsTable, {pageSize: 10});
        }
        state.contributionTypes.detailsModal.show();
    };

    function cctCoverageSection(item) {
        const rows = item.rates_summary || [];
        const sectionId = `ctCctCoverage${Number(item.id) || 'New'}`;
        if (!rows.length) {
            return `
                <div class="col-12">
                    <div class="accordion" id="${sectionId}Accordion">
                        <div class="accordion-item">
                            <h2 class="accordion-header" id="${sectionId}Heading">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#${sectionId}" aria-expanded="false" aria-controls="${sectionId}">
                                    Valores CCT cadastrados
                                </button>
                            </h2>
                            <div id="${sectionId}" class="accordion-collapse collapse" aria-labelledby="${sectionId}Heading">
                                <div class="accordion-body">
                                    <div class="empty py-3">
                                        <div class="empty-title">Nenhum valor CCT cadastrado para este tipo.</div>
                                        <div class="empty-subtitle text-secondary">Cadastre as linhas em Financeiro &gt; CCT e Tabelas de Valores para que o boleto tenha valores/descrições por porte ou faixa.</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>`;
        }

        const years = [...new Set(rows.map(row => String(row.exercise_year || '')).filter(Boolean))].sort((a, b) => Number(b) - Number(a));

        return `
            <div class="col-12">
                <div class="accordion" id="${sectionId}Accordion">
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="${sectionId}Heading">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#${sectionId}" aria-expanded="false" aria-controls="${sectionId}">
                                Valores CCT cadastrados (${rows.length})
                            </button>
                        </h2>
                        <div id="${sectionId}" class="accordion-collapse collapse" aria-labelledby="${sectionId}Heading">
                            <div class="accordion-body">
                                <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
                                    <div class="small text-muted">É aqui que aparecem os portes/faixas que já têm valor e descrição para impressão.</div>
                                    <a class="btn btn-sm btn-orange" href="/app/cct/">Editar na CCT</a>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="ctDetailsCctYearFilter">Exercício</label>
                                        <select class="form-select form-select-sm" id="ctDetailsCctYearFilter">
                                            <option value="">Todos</option>
                                            ${years.map(year => `<option value="${htmlEsc(year)}">${htmlEsc(year)}</option>`).join('')}
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="ctDetailsCctStatusFilter">Status</label>
                                        <select class="form-select form-select-sm" id="ctDetailsCctStatusFilter">
                                            <option value="">Todos</option>
                                            <option value="1">Ativas</option>
                                            <option value="0">Inativas</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sm table-vcenter mb-0" id="ctDetailsCctTable" data-page-size="10" data-sindg-sort="false">
                                        <thead>
                                            <tr>
                                                <th>Exercício</th>
                                                <th>Versão</th>
                                                <th>Porte/Faixa</th>
                                                <th>Descrição impressa</th>
                                                <th>Valor</th>
                                                <th>Vencimento</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody id="ctDetailsCctRows">
                                            ${rows.map(row => cctCoverageRow(row, item.calculation_strategy)).join('')}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
    }

    function enhanceContributionTypeDetailsFilters() {
        const yearFilter = document.getElementById('ctDetailsCctYearFilter');
        const statusFilter = document.getElementById('ctDetailsCctStatusFilter');

        if (yearFilter && window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(yearFilter, {
                placeholder: 'Todos',
                emptyText: 'Exercício não encontrado.',
                allowClear: true,
                maxResults: 80,
            });
            window.SindGSearchableSelect.enhance(statusFilter, {
                placeholder: 'Todos',
                emptyText: 'Status não encontrado.',
                allowClear: true,
                maxResults: 20,
            });
        }

        yearFilter?.addEventListener('change', window.filterCctDetailsRows);
        statusFilter?.addEventListener('change', window.filterCctDetailsRows);
    }

    function cctCoverageRow(row, strategy) {
        const status = Number(row.status) === 1 ? '1' : '0';
        return `
            <tr data-year="${htmlEsc(row.exercise_year)}" data-status="${status}">
                <td>${htmlEsc(row.exercise_year)}</td>
                <td>${htmlEsc(row.version)}</td>
                <td>${htmlEsc(cctRateScope(row))}</td>
                <td>${htmlEsc(row.row_description || '-')}</td>
                <td>${htmlEsc(cctRateAmount(row, strategy))}</td>
                <td>${htmlEsc(dateBr(row.standard_due_date))}</td>
                <td>${status === '1' ? '<span class="badge bg-success-lt text-success">Ativa</span>' : '<span class="badge bg-secondary-lt text-secondary">Inativa</span>'}</td>
            </tr>`;
    }

    window.filterCctDetailsRows = function () {
        const year = document.getElementById('ctDetailsCctYearFilter')?.value || '';
        const status = document.getElementById('ctDetailsCctStatusFilter')?.value || '';
        const allRows = state.contributionTypes.detailsRows || [];
        const strategy = state.contributionTypes.detailsStrategy;
        const filtered = allRows.filter((row) => {
            const matchYear = !year || String(row.exercise_year || '') === year;
            const matchStatus = !status || String(Number(row.status) === 1 ? 1 : 0) === status;
            return matchYear && matchStatus;
        });

        // Reconstrói as linhas (em vez de só esconder via d-none) — o MutationObserver do
        // SindGTablePager detecta a troca de linhas no tbody e repagina automaticamente.
        const tbody = document.getElementById('ctDetailsCctRows');
        tbody.innerHTML = filtered.length
            ? filtered.map((row) => cctCoverageRow(row, strategy)).join('')
            : '<tr><td colspan="7" class="text-center text-secondary py-3">Nenhuma linha para este filtro.</td></tr>';

        const pager = window.SindGTablePager?.init(document.getElementById('ctDetailsCctTable'));
        pager?.setPage(1);
    };

    function cctRateScope(row) {
        if (row.company_size_label) {
            return row.company_size_label;
        }

        const start = moneyBr(row.range_start || 0);
        const end = row.range_end === null || row.range_end === undefined ? 'sem teto' : moneyBr(row.range_end);
        return `Capital ${start} até ${end}`;
    }

    function cctRateAmount(row, strategy) {
        if (strategy === 'fixed_by_size') {
            return moneyBr(row.add_amount || 0);
        }

        const pieces = [];
        if (Number(row.aliquot || 0) > 0) pieces.push(`${Number(row.aliquot).toLocaleString('pt-BR', {maximumFractionDigits: 6})}%`);
        if (Number(row.add_amount || 0) > 0) pieces.push(`+ ${moneyBr(row.add_amount)}`);
        if (Number(row.min_amount || 0) > 0) pieces.push(`mín. ${moneyBr(row.min_amount)}`);
        if (row.max_amount !== null && row.max_amount !== undefined) pieces.push(`máx. ${moneyBr(row.max_amount)}`);
        return pieces.join(' · ') || moneyBr(0);
    }

    function moneyBr(value) {
        return Number(value || 0).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
    }

    function dateBr(value) {
        if (!value) return '-';
        const parts = String(value).split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : value;
    }

    function detailBlock(label, value) {
        return `<div class="col-md-6"><div class="text-secondary small">${htmlEsc(label)}</div><div class="fw-semibold">${htmlEsc(value || '-')}</div></div>`;
    }

    function detailList(label, values) {
        return `
            <div class="col-md-6">
                <div class="text-secondary small mb-1">${htmlEsc(label)}</div>
                <div class="d-flex flex-wrap gap-1">
                    ${values.map(value => `<span class="badge bg-secondary-lt text-secondary">${htmlEsc(value)}</span>`).join('')}
                </div>
            </div>`;
    }

    // ------------------------------------------------------------------
    // Botão "+ Novo" — abre modal da aba ativa
    // ------------------------------------------------------------------

    const tabEntityMap = {
        'tab-cities':     'cities',
        'tab-activities': 'activities',
        'tab-regimes':    'regimes',
        'tab-sizes':      'sizes',
        'tab-banks':      'banks',
        'tab-branches':   'branches',
        'tab-accounts':   'accounts',
        'tab-holidays':   'holidays',
        'tab-contribution-types': 'contributionTypes',
    };

    function activeTab() {
        const pane = document.querySelector('.tab-pane.active');
        return pane ? pane.id : 'tab-cities';
    }

    const btnNovo = document.getElementById('btnNovoRegistro');
    if (btnNovo) {
        btnNovo.addEventListener('click', () => {
            const entity = tabEntityMap[activeTab()] || 'cities';
            const canCreate = entity === 'contributionTypes' ? canManageContributionTypes : canManage;

            if (!canCreate) {
                showToast('Você não tem permissão para criar registros nesta aba.');
                return;
            }

            openCreate(entity);
        });
    }

    // ------------------------------------------------------------------
    // Abrir modal de criação
    // ------------------------------------------------------------------

    window.openCreate = function (entity) {
        if (entity === 'cities') {
            cityEditId.value = '';
            cityForm.reset();
            document.getElementById('cityModalTitle').textContent = 'Nova Cidade';
            state.cities.modal.show();
        } else if (entity === 'activities') {
            activityEditId.value = '';
            activityForm.reset();
            document.getElementById('activityModalTitle').textContent = 'Nova Atividade (CNAE)';
            state.activities.modal.show();
        } else if (entity === 'regimes') {
            regimeEditId.value = '';
            regimeForm.reset();
            document.getElementById('regimeModalTitle').textContent = 'Novo Regime';
            state.regimes.modal.show();
        } else if (entity === 'sizes') {
            sizeEditId.value = '';
            sizeForm.reset();
            document.getElementById('sizeDisplayOrder').value = '500';
            document.getElementById('sizeModalTitle').textContent = 'Novo Porte';
            state.sizes.modal.show();
        } else if (entity === 'banks') {
            bankEditId.value = '';
            bankForm.reset();
            document.getElementById('bankModalTitle').textContent = 'Novo Banco';
            state.banks.modal.show();
        } else if (entity === 'branches') {
            branchEditId.value = '';
            branchForm.reset();
            syncBankSelects();
            document.getElementById('branchModalTitle').textContent = 'Nova Agência';
            state.branches.modal.show();
        } else if (entity === 'accounts') {
            accountEditId.value = '';
            accountForm.reset();
            document.getElementById('accountBoletoFee').value = '0.00';
            document.getElementById('accountBoletoRegistrationEnabled').checked = true;
            document.getElementById('accountBolepixEnabled').checked = false;
            document.getElementById('accountPixKeyType').value = '';
            document.getElementById('accountPixKey').value = '';
            document.getElementById('accountPixExpirationSeconds').value = '86400';
            document.getElementById('accountSitcsEnabled').checked = false;
            document.getElementById('accountSitcsEntityType').value = '';
            document.getElementById('accountSitcsUnionCode').value = '';
            document.getElementById('accountSitcsUnionDigit').value = '';
            document.getElementById('accountSitcsPaymentType').value = 'fixed';
            document.getElementById('accountSitcsMinAmount').value = '';
            document.getElementById('accountSitcsMaxAmount').value = '';
            document.getElementById('accountNextBatchNumber').value = '1';
            document.getElementById('accountNextBoletoNumber').value = '1';
            toggleAccountTypeHint();
            syncBankSelects();
            syncBranchSelect();
            toggleSitcsSection();
            document.getElementById('accountModalTitle').textContent = 'Nova Conta';
            state.accounts.modal.show();
        } else if (entity === 'holidays') {
            holidayEditId.value = '';
            holidayForm.reset();
            syncHolidayCitySelect();
            document.getElementById('holidayModalTitle').textContent = 'Novo Feriado Municipal';
            state.holidays.modal.show();
        } else if (entity === 'contributionTypes') {
            prepareContributionTypeModal();
        }
    };

    // ------------------------------------------------------------------
    // Abrir modal de edição (chamado pelos botões na tabela)
    // ------------------------------------------------------------------

    window.openEdit = function (entity, id) {
        if (entity === 'cities') {
            const item = state.cities.all.find(c => c.id == id);
            if (!item) return;
            cityEditId.value = item.id;
            document.getElementById('cityName').value      = item.name;
            document.getElementById('cityUf').value        = item.uf;
            document.getElementById('cityCodeIbge').value  = item.code_ibge || '';
            document.getElementById('cityReferenceZipCode').value = item.reference_zip_code || '';
            document.getElementById('cityModalTitle').textContent = 'Editar Cidade';
            state.cities.modal.show();
        } else if (entity === 'activities') {
            const item = state.activities.all.find(a => a.id == id);
            if (!item) return;
            activityEditId.value = item.id;
            document.getElementById('activityCnaeCode').value   = item.cnae_code;
            document.getElementById('activityDescription').value = item.description;
            document.getElementById('activityModalTitle').textContent = 'Editar Atividade (CNAE)';
            state.activities.modal.show();
        } else if (entity === 'regimes') {
            const item = state.regimes.all.find(r => r.id == id);
            if (!item) return;
            regimeEditId.value = item.id;
            document.getElementById('regimeName').value = item.name;
            document.getElementById('regimeModalTitle').textContent = 'Editar Regime';
            state.regimes.modal.show();
        } else if (entity === 'sizes') {
            const item = state.sizes.all.find(s => s.id == id);
            if (!item) return;
            sizeEditId.value = item.id;
            document.getElementById('sizeAcronym').value = item.acronym;
            document.getElementById('sizeName').value    = item.name;
            document.getElementById('sizeDisplayOrder').value = item.display_order ?? 500;
            document.getElementById('sizeModalTitle').textContent = 'Editar Porte';
            state.sizes.modal.show();
        } else if (entity === 'banks') {
            const item = state.banks.all.find(b => b.id == id);
            if (!item) return;
            bankEditId.value = item.id;
            document.getElementById('bankCodeFebraban').value = item.code_febraban;
            document.getElementById('bankName').value = item.name;
            if (canEditBankLogo && document.getElementById('bankLogoPath')) {
                document.getElementById('bankLogoPath').value = item.logo_path || '';
            }
            document.getElementById('bankModalTitle').textContent = 'Editar Banco';
            state.banks.modal.show();
        } else if (entity === 'branches') {
            const item = state.branches.all.find(b => b.id == id);
            if (!item) return;
            branchEditId.value = item.id;
            syncBankSelects();
            document.getElementById('branchBankId').value = String(item.bank_id);
            document.getElementById('branchCode').value = item.code;
            document.getElementById('branchDigit').value = item.digit || '';
            document.getElementById('branchName').value = item.name;
            document.getElementById('branchContactName').value = item.contact_name || '';
            document.getElementById('branchPhone').value = item.phone || '';
            document.getElementById('branchModalTitle').textContent = 'Editar Agência';
            state.branches.modal.show();
        } else if (entity === 'accounts') {
            const item = state.accounts.all.find(a => a.id == id);
            if (!item) return;
            accountEditId.value = item.id;
            syncBankSelects();
            accountBankId.value = String(item.bank_id);
            syncBranchSelect(item.branch_id);
            document.getElementById('accountNumber').value = item.number;
            document.getElementById('accountDigit').value = item.digit || '';
            document.getElementById('accountType').value = item.account_type;
            document.getElementById('accountAgreementCode').value = item.agreement_code || '';
            document.getElementById('accountSicoobContract').value = item.sicoob_contract || '';
            document.getElementById('accountWalletCode').value = item.wallet_code || '';
            document.getElementById('accountWalletVariation').value = item.wallet_variation || '';
            document.getElementById('accountPurpose').value = item.purpose;
            document.getElementById('accountBoletoFee').value = item.boleto_fee ?? '0.00';
            document.getElementById('accountBoletoRegistrationEnabled').checked = Number(item.boleto_registration_enabled ?? 1) === 1;
            document.getElementById('accountBolepixEnabled').checked = Number(item.bolepix_enabled ?? 0) === 1;
            document.getElementById('accountPixKeyType').value = item.pix_key_type || '';
            document.getElementById('accountPixKey').value = item.pix_key || '';
            document.getElementById('accountPixExpirationSeconds').value = item.pix_expiration_seconds || '86400';
            document.getElementById('accountSitcsEnabled').checked = Number(item.caixa_sitcs_enabled ?? 0) === 1;
            document.getElementById('accountSitcsEntityType').value = item.caixa_sitcs_entity_type || '';
            document.getElementById('accountSitcsUnionCode').value = item.caixa_sitcs_union_code_5 || '';
            document.getElementById('accountSitcsUnionDigit').value = item.caixa_sitcs_union_digit || '';
            document.getElementById('accountSitcsPaymentType').value = item.caixa_sitcs_payment_type || 'fixed';
            document.getElementById('accountSitcsMinAmount').value = item.caixa_sitcs_min_amount || '';
            document.getElementById('accountSitcsMaxAmount').value = item.caixa_sitcs_max_amount || '';
            document.getElementById('accountNextBatchNumber').value = item.next_batch_number || '1';
            document.getElementById('accountNextBoletoNumber').value = item.next_boleto_number || '1';
            toggleAccountTypeHint();
            toggleSitcsSection();
            document.getElementById('accountModalTitle').textContent = 'Editar Conta';
            state.accounts.modal.show();
        } else if (entity === 'holidays') {
            const item = state.holidays.all.find(h => h.id == id);
            if (!item || item.scope !== 'municipal') return;
            holidayEditId.value = item.id;
            syncHolidayCitySelect(item.city_id);
            document.getElementById('holidayDate').value = item.holiday_date;
            document.getElementById('holidayName').value = item.name;
            document.getElementById('holidayModalTitle').textContent = 'Editar Feriado Municipal';
            state.holidays.modal.show();
        } else if (entity === 'contributionTypes') {
            const item = state.contributionTypes.all.find(type => type.id == id);
            if (!item) return;
            prepareContributionTypeModal(item);
        }
    };

    // ------------------------------------------------------------------
    // Toggle de status
    // ------------------------------------------------------------------

    // ID goes in query string (?id=X) — infrastructure routes to physical dirs, not path segments.
    const urlMap = {
        cities:     '/api/master-data/cities/',
        activities: '/api/master-data/activities/',
        regimes:    '/api/master-data/regimes/',
        sizes:      '/api/master-data/company-sizes/',
        banks:      '/api/master-data/banks/',
        branches:   '/api/master-data/bank-branches/',
        accounts:   '/api/master-data/bank-accounts/',
        holidays:   '/api/master-data/holidays/',
        contributionTypes: '/api/contribution-types/',
    };

    const loaders = {
        cities:     loadCities,
        activities: loadActivities,
        regimes:    loadRegimes,
        sizes:      loadSizes,
        banks:      loadBanks,
        branches:   loadBranches,
        accounts:   loadAccounts,
        holidays:   loadHolidays,
        contributionTypes: loadContributionTypes,
    };

    window.toggleSt = function (entity, id) {
        const items = state[entity].all;
        const item  = items.find(i => i.id == id);
        if (!item) return;
        const newStatus = Number(item.status) === 1 ? 0 : 1;

        fetch(`${urlMap[entity]}status/?id=${id}`, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ status: newStatus }),
        })
            .then(r => r.json())
            .then(p => { showToast(p.message); if (p.success) loaders[entity](); })
            .catch(() => showToast('Erro ao alterar status.'));
    };

    // ------------------------------------------------------------------
    // Exclusão com confirmação
    // ------------------------------------------------------------------

    let pendingDelete = null;
    const deleteModal      = bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal'));
    const deleteModalMsg   = document.getElementById('deleteModalMsg');
    const deleteConfirmBtn = document.getElementById('deleteConfirmBtn');

    window.confirmDelete = function (entity, id) {
        pendingDelete = { entity, id };
        deleteModalMsg.textContent = 'Deseja realmente excluir este feriado? Esta ação não pode ser desfeita.';
        deleteModal.show();
    };

    deleteConfirmBtn.addEventListener('click', () => {
        if (!pendingDelete) return;
        const { entity, id } = pendingDelete;
        pendingDelete = null;
        deleteModal.hide();

        fetch(`${urlMap[entity]}?id=${id}`, { method: 'DELETE' })
            .then(r => r.json())
            .then(p => { showToast(p.message); if (p.success) loaders[entity](); })
            .catch(() => showToast('Erro ao excluir registro.'));
    });

    // ------------------------------------------------------------------
    // Escape HTML
    // ------------------------------------------------------------------

    function htmlEsc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ------------------------------------------------------------------
    // Carga inicial — todas as abas carregam ao abrir a página
    // ------------------------------------------------------------------

    loadCities();
    loadActivities();
    loadRegimes();
    loadSizes();
    loadBanks();
    loadBranches();
    loadAccounts();
    loadHolidays();
    loadContributionTypeFormData().then(loadContributionTypes);

})();
</script>
