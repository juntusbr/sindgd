<?php

declare(strict_types=1);

$canManage = (bool) ($can_manage ?? false);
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
    .prf-progress .progress-bar { background-color: #F97316; }
    .prf-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: .75rem; }
    .prf-filters .prf-wide { grid-column: span 2; }
    @media (max-width: 576px) { .prf-filters .prf-wide { grid-column: span 1; } }
    .prf-picker { display: flex; align-items: center; gap: .5rem; overflow: hidden; white-space: nowrap; cursor: pointer; }
    .prf-picker .prf-picker-codes { overflow: hidden; text-overflow: ellipsis; }
    #pickerList .list-group-item { cursor: pointer; }
    #pickerList .list-group-item.active-pick { background-color: #fff7ed; }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Prospecção RF</h2>
            </div>
            <div class="col-auto ms-auto">
                <span class="badge bg-secondary-lt text-secondary" id="prfCompetencia">Base RF: carregando…</span>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        <div class="alert alert-warning d-none" id="prfNotConfigured" role="alert">
            Configure as <strong>cidades atendidas</strong> pelo sindicato na aba Configurações para liberar a busca e o apontamento de contribuintes fora da base territorial.
        </div>

        <ul class="nav nav-tabs mb-3" id="prfTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-situacao-btn" data-bs-toggle="tab" data-bs-target="#tab-situacao" type="button" role="tab">Situação Cadastral</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-atualizadas-btn" data-bs-toggle="tab" data-bs-target="#tab-atualizadas" type="button" role="tab">Empresas Atualizadas</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-busca-btn" data-bs-toggle="tab" data-bs-target="#tab-busca" type="button" role="tab">Buscar Empresas</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-config-btn" data-bs-toggle="tab" data-bs-target="#tab-config" type="button" role="tab">Configurações</button>
            </li>
        </ul>

        <!-- Conferência (compartilhada pelas abas Situação e Atualizadas) -->
        <div class="card mb-2" id="prfConferenciaCard">
            <div class="card-body py-2">
                <div class="row g-2 align-items-center">
                    <div class="col">
                        <div class="fw-semibold">Conferência da base de contribuintes com a Receita Federal</div>
                        <div class="text-muted small" id="prfConferenciaInfo">Nenhuma conferência salva ainda. Somente consulta: nenhum cadastro é alterado.</div>
                        <div class="progress progress-sm prf-progress mt-2 d-none" id="prfProgress">
                            <div class="progress-bar" id="prfProgressBar" style="width: 0%" role="progressbar"></div>
                        </div>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-orange" type="button" id="prfRunConferencia">Conferir base</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-content">

            <!-- ================================================================
                 SITUAÇÃO CADASTRAL
                 ================================================================ -->
            <div class="tab-pane fade show active" id="tab-situacao" role="tabpanel">
                <div class="row row-cards mb-2" id="prfSummary">
                    <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Ativos no SindG, encerrados na RF</div><div class="h2 mb-0" data-summary="encerrada_na_rf">—</div></div></div></div>
                    <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Inativos no SindG, ativos na RF</div><div class="h2 mb-0" data-summary="ativa_na_rf">—</div></div></div></div>
                    <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Fora da base territorial</div><div class="h2 mb-0" data-summary="fora_da_base">—</div></div></div></div>
                    <div class="col-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Não encontrados / CNPJ inválido</div><div class="h2 mb-0" data-summary="nao_encontrado">—</div></div></div></div>
                </div>
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="situacaoSearch" placeholder="Buscar CNPJ ou razão social…">
                            </div>
                            <div class="col-auto">
                                <select class="form-select" id="situacaoFilter" data-native-select="1">
                                    <option value="">Todos os apontamentos</option>
                                    <option value="encerrada_na_rf">Ativos no SindG, encerrados na RF</option>
                                    <option value="ativa_na_rf">Inativos no SindG, ativos na RF</option>
                                    <option value="fora_da_base">Fora da base territorial</option>
                                    <option value="nao_encontrado">Não encontrados / CNPJ inválido</option>
                                </select>
                            </div>
                            <div class="col-auto text-secondary" id="situacaoCount">0 registros</div>
                            <div class="col-auto">
                                <button class="btn" type="button" id="situacaoExport" disabled>Exportar CSV</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated data-page-size="100">
                            <thead>
                                <tr>
                                    <th>CNPJ</th>
                                    <th>Razão social</th>
                                    <th>SindG</th>
                                    <th>Receita Federal</th>
                                    <th>Município RF</th>
                                    <th>Apontamento</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody id="situacaoBody">
                                <tr><td colspan="7" class="text-center text-secondary py-3">Clique em "Conferir base" para comparar os contribuintes com a Receita Federal.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 EMPRESAS ATUALIZADAS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-atualizadas" role="tabpanel">
                <div class="card mb-2">
                    <div class="card-body py-2">
                        <div class="row g-2 align-items-center">
                            <div class="col">
                                <input type="search" class="form-control" id="atualizadasSearch" placeholder="Buscar CNPJ ou razão social…">
                            </div>
                            <div class="col-auto">
                                <select class="form-select" id="atualizadasFilter" data-native-select="1">
                                    <option value="">Todos os campos</option>
                                    <option value="Razão social">Razão social</option>
                                    <option value="CNAE principal">CNAE principal</option>
                                    <option value="CEP">CEP</option>
                                    <option value="Cidade">Cidade</option>
                                </select>
                            </div>
                            <div class="col-auto text-secondary" id="atualizadasCount">0 registros</div>
                            <div class="col-auto">
                                <button class="btn" type="button" id="atualizadasExport" disabled>Exportar CSV</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated data-page-size="100">
                            <thead>
                                <tr>
                                    <th>CNPJ</th>
                                    <th>Razão social</th>
                                    <th>Campos divergentes</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody id="atualizadasBody">
                                <tr><td colspan="4" class="text-center text-secondary py-3">Clique em "Conferir base" para listar os dados que mudaram na Receita Federal.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 BUSCAR EMPRESAS
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-busca" role="tabpanel">
                <div class="alert alert-info" role="note">
                    Busca todas as empresas da categoria nas cidades atendidas pelo sindicato e indica quem já é contribuinte, quem é filial nova de contribuinte e quem é novo.
                    Use "Mostrar: fora da base" para a lista de prospecção. Somente consulta: nenhum cadastro é alterado.
                </div>
                <div class="card mb-2">
                    <div class="card-body">
                        <div class="prf-filters">
                            <div>
                                <label class="form-label" for="buscaOrigem">Origem</label>
                                <select class="form-select" id="buscaOrigem" data-native-select="1">
                                    <option value="base">Base completa da RF</option>
                                    <option value="novas_mes">Novas no último mês da RF</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaMostrar">Mostrar</label>
                                <select class="form-select" id="buscaMostrar" data-native-select="1">
                                    <option value="fora_base" title="Novas + filiais de contribuintes">Fora da base</option>
                                    <option value="novos">Somente novas</option>
                                    <option value="filiais">Somente filiais de contribuintes</option>
                                    <option value="contribuintes">Somente contribuintes</option>
                                    <option value="todas">Todas</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaMei">MEI</label>
                                <select class="form-select" id="buscaMei" data-native-select="1">
                                    <option value="incluir">Incluir MEI</option>
                                    <option value="excluir">Excluir MEI</option>
                                    <option value="somente">Somente MEI</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaPorte">Porte</label>
                                <select class="form-select" id="buscaPorte" data-native-select="1">
                                    <option value="">Todos</option>
                                    <option value="01">ME</option>
                                    <option value="03">EPP</option>
                                    <option value="05">Demais</option>
                                    <option value="00">Não informado</option>
                                </select>
                            </div>
                            <div class="prf-wide">
                                <label class="form-label" for="buscaCitiesBtn">Cidades</label>
                                <select class="d-none" id="buscaCities" multiple></select>
                                <button type="button" class="form-select text-start prf-picker" id="buscaCitiesBtn" data-picker="buscaCities">Todas as cidades atendidas</button>
                                <div class="form-hint">Nenhuma marcada = todas as cidades atendidas.</div>
                            </div>
                            <div class="prf-wide">
                                <label class="form-label" for="buscaActivitiesBtn">CNAE</label>
                                <select class="d-none" id="buscaActivities" multiple></select>
                                <button type="button" class="form-select text-start prf-picker" id="buscaActivitiesBtn" data-picker="buscaActivities">Nenhum CNAE selecionado</button>
                                <div class="form-hint">Clique para ver e escolher os CNAEs (busca pelo CNAE principal).</div>
                            </div>
                            <!-- CNAE secundário oculto até a API popular estabelecimento_cnaes_sec -->
                            <div class="d-none">
                                <label class="form-label" for="buscaCnaeMode">Tipo de CNAE</label>
                                <select class="form-select" id="buscaCnaeMode" data-native-select="1">
                                    <option value="principal">Principal</option>
                                    <option value="secundario">Secundário</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaSituacao">Situação na RF</label>
                                <select class="form-select" id="buscaSituacao" data-native-select="1">
                                    <option value="02">Ativa</option>
                                    <option value="08">Baixada</option>
                                    <option value="04">Inapta</option>
                                    <option value="03">Suspensa</option>
                                    <option value="01">Nula</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaAberturaDe">Abertura de</label>
                                <input class="form-control" id="buscaAberturaDe" type="date">
                            </div>
                            <div>
                                <label class="form-label" for="buscaAberturaAte">Abertura até</label>
                                <input class="form-control" id="buscaAberturaAte" type="date">
                            </div>
                            <div>
                                <label class="form-label" for="buscaAlteracaoDe">Última alteração de</label>
                                <input class="form-control" id="buscaAlteracaoDe" type="date">
                            </div>
                            <div>
                                <label class="form-label" for="buscaAlteracaoAte">Última alteração até</label>
                                <input class="form-control" id="buscaAlteracaoAte" type="date">
                            </div>
                            <div>
                                <label class="form-label" for="buscaMatrizFilial">Matriz/Filial</label>
                                <select class="form-select" id="buscaMatrizFilial" data-native-select="1">
                                    <option value="">Todos</option>
                                    <option value="1">Matriz</option>
                                    <option value="2">Filial</option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label" for="buscaBairro">Bairro</label>
                                <input class="form-control" id="buscaBairro" type="text" placeholder="Início do nome (mín. 3 letras)">
                            </div>
                            <div>
                                <label class="form-label" for="buscaCapital">Capital social mínimo (R$)</label>
                                <input class="form-control" id="buscaCapital" type="number" min="0" step="1000" placeholder="0">
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center mt-3">
                            <span class="text-muted small me-auto">Resultados de 100 em 100. A exportação (até 10.000 empresas) sai no formato da Importação CSV de contribuintes.</span>
                            <button class="btn" type="button" id="buscaClear">Limpar</button>
                            <button class="btn" type="button" id="buscaExport" disabled>Exportar CSV</button>
                            <button class="btn btn-orange" type="button" id="buscaRun">Buscar</button>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    <th>CNPJ</th>
                                    <th>Razão social</th>
                                    <th>CNAE principal</th>
                                    <th>Município / Bairro</th>
                                    <th>Abertura</th>
                                    <th>Porte</th>
                                    <th>Contato</th>
                                    <th>Na base</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody id="buscaBody">
                                <tr><td colspan="9" class="text-center text-secondary py-3">Defina os filtros e clique em Buscar.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer d-flex flex-wrap gap-2 align-items-center justify-content-between">
                        <div>
                            <div class="text-secondary" id="buscaCount">0 registros</div>
                            <div class="small text-muted" id="buscaCounts"></div>
                        </div>
                        <div class="btn-list">
                            <button class="btn btn-sm" type="button" id="buscaPrev" disabled>Anterior</button>
                            <button class="btn btn-sm" type="button" id="buscaNext" disabled>Próxima</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================================================================
                 CONFIGURAÇÕES
                 ================================================================ -->
            <div class="tab-pane fade" id="tab-config" role="tabpanel">
                <div class="card mb-3">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">Cidades atendidas (base territorial)</h3>
                            <div class="text-muted small">Conforme a convenção coletiva. Limita a busca e aponta contribuintes fora da base.</div>
                        </div>
                        <?php if ($canManage): ?>
                            <div class="card-actions btn-list">
                                <button class="btn" type="button" id="configSuggest">Sugerir pelos contribuintes</button>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($canManage): ?>
                        <div class="card-body border-bottom py-2">
                            <div class="row g-2 align-items-end">
                                <div class="col">
                                    <label class="form-label" for="configCityQuery">Adicionar município</label>
                                    <input type="search" class="form-control" id="configCityQuery" placeholder="Nome do município (mín. 3 letras)…">
                                </div>
                                <div class="col-auto">
                                    <label class="form-label" for="configCityUf">UF</label>
                                    <input type="text" class="form-control" id="configCityUf" maxlength="2" value="SP" style="width: 5rem">
                                </div>
                                <div class="col-auto">
                                    <button class="btn" type="button" id="configCitySearch">Pesquisar</button>
                                </div>
                            </div>
                            <div class="list-group list-group-flush mt-2" id="configCityResults"></div>
                        </div>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table">
                            <thead>
                                <tr>
                                    <th>Município</th>
                                    <th>UF</th>
                                    <th>Cód. RF</th>
                                    <?php if ($canManage): ?><th class="w-1">Ações</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="configCitiesBody"></tbody>
                        </table>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">CNAEs de interesse</h3>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <label class="form-label" for="configActivitiesBtn">CNAEs pré-selecionados na busca</label>
                                <select class="d-none" id="configActivities" multiple></select>
                                <button type="button" class="form-select text-start prf-picker" id="configActivitiesBtn" data-picker="configActivities">Nenhum CNAE selecionado</button>
                                <div class="form-hint">Vazio = nenhum pré-selecionado. Lista vem dos CNAEs em Cadastros Base.</div>
                            </div>
                            <div class="col-lg-4 d-none">
                                <label class="form-label" for="configCnaeMode">Tipo de CNAE padrão</label>
                                <select class="form-select" id="configCnaeMode" data-native-select="1">
                                    <option value="principal">Somente CNAE principal</option>
                                    <option value="secundario">CNAE secundário</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex align-items-center justify-content-between">
                        <div class="text-muted small" id="configUpdated"></div>
                        <?php if ($canManage): ?>
                            <button class="btn btn-orange" type="button" id="configSave">Salvar configurações</button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Modal: seleção múltipla (CNAEs e cidades) -->
<div class="modal modal-blur fade" id="pickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="pickerTitle">CNAEs</h5>
                    <div class="text-muted small" id="pickerCount"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body border-bottom py-2 flex-shrink-0 overflow-visible">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md">
                        <input type="search" class="form-control" id="pickerSearch" placeholder="Buscar por código ou descrição…">
                    </div>
                    <div class="col-auto">
                        <div class="btn-group" role="group" aria-label="Exibir">
                            <button type="button" class="btn btn-sm" data-picker-view="sel">Selecionados</button>
                            <button type="button" class="btn btn-sm" data-picker-view="all">Todos</button>
                        </div>
                    </div>
                    <div class="col-auto picker-edit">
                        <button type="button" class="btn btn-sm" id="pickerCheckVisible">Marcar exibidos</button>
                        <button type="button" class="btn btn-sm" id="pickerUncheckVisible">Desmarcar exibidos</button>
                    </div>
                </div>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush" id="pickerList"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal" id="pickerCancel">Cancelar</button>
                <button type="button" class="btn btn-orange picker-edit" id="pickerApply">Aplicar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: divergências (somente exibição) -->
<div class="modal modal-blur fade" id="diffModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="diffTitle">Divergências</h5>
                    <div class="text-muted small" id="diffSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-vcenter card-table mb-0">
                    <thead><tr><th>Campo</th><th>Atual no SindG</th><th>Na Receita Federal</th></tr></thead>
                    <tbody id="diffBody"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <div class="text-muted small me-auto">Somente exibição: nenhum dado é alterado. Para corrigir, edite o contribuinte em Cadastros › Contribuintes.</div>
                <a class="btn" id="diffReceita" href="#" target="_blank" rel="noopener">Ver na Receita</a>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ficha da empresa (somente exibição) -->
<div class="modal modal-blur fade" id="empresaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="empresaTitle">Empresa</h5>
                    <div class="text-muted small" id="empresaSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0" id="empresaBody"></div>
            <div class="modal-footer">
                <div class="text-muted small me-auto">Dados da base mensal da Receita Federal. Somente exibição.</div>
                <a class="btn" id="empresaReceita" href="#" target="_blank" rel="noopener">Ver na Receita</a>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: sugestão de cidades -->
<div class="modal modal-blur fade" id="suggestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Cidades dos contribuintes ativos</h5>
                    <div class="text-muted small">Endereço na Receita Federal de até 2.000 contribuintes ativos. Marque as cidades da base territorial.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <table class="table table-vcenter card-table mb-0">
                    <thead><tr><th class="w-1"></th><th>Município</th><th>UF</th><th>Cód. RF</th><th>Contribuintes</th></tr></thead>
                    <tbody id="suggestBody"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-orange" id="suggestApply">Adicionar selecionadas</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const canManage = <?= $canManage ? 'true' : 'false' ?>;

    // ------------------------------------------------------------------
    // Utilitários
    // ------------------------------------------------------------------

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c]));
    }

    function fmtCnpj(value) {
        const d = String(value || '').replace(/\D/g, '');
        return d.length === 14 ? d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : String(value || '');
    }

    function fmtDate(value) {
        const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? `${m[3]}/${m[2]}/${m[1]}` : '—';
    }

    function fmtCnae(value) {
        const d = String(value || '').replace(/\D/g, '');
        return d.length === 7 ? d.replace(/^(\d{2})(\d{2})(\d)(\d{2})$/, '$1.$2-$3-$4') : String(value || '');
    }

    function api(url, options) {
        return fetch(url, options).then(async (response) => {
            const payload = await response.json().catch(() => ({success: false, message: 'Resposta inválida do servidor.'}));
            if (response.status === 401) {
                window.location.href = '/login/';
            }
            if (!payload.success) {
                throw new Error(payload.message || 'Falha na requisição.');
            }
            return payload.data;
        });
    }

    function downloadCsv(filename, header, rows) {
        const cell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
        const lines = [header, ...rows].map((r) => r.map(cell).join(';'));
        const blob = new Blob(['﻿' + lines.join('\r\n')], {type: 'text/csv;charset=utf-8'});
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = filename;
        link.click();
        URL.revokeObjectURL(link.href);
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((o) => o.value);
    }

    const ISSUE_LABELS = {
        encerrada_na_rf: ['Encerrada na RF', 'bg-red-lt'],
        ativa_na_rf: ['Ativa na RF', 'bg-green-lt'],
        fora_da_base: ['Fora da base', 'bg-yellow-lt'],
        nao_encontrado: ['Não encontrado na RF', 'bg-secondary-lt'],
        cnpj_invalido: ['CNPJ inválido', 'bg-secondary-lt'],
        dados_divergentes: ['Dados divergentes', 'bg-azure-lt'],
    };

    const state = {
        settings: null,
        activities: [],
        conferencia: {rows: [], running: false},
        busca: {items: [], page: 1, totalPages: 0},
    };

    // ------------------------------------------------------------------
    // Competência e configurações
    // ------------------------------------------------------------------

    api('/api/prospeccao-rf/competencia/')
        .then((d) => {
            const badge = document.getElementById('prfCompetencia');
            const pub = d.publicado_em ? new Date(d.publicado_em) : null;
            const carga = pub && !isNaN(pub) ? pub.toLocaleDateString('pt-BR') : null;
            badge.textContent = d.extraido_em
                ? 'Dados extraídos em ' + d.extraido_em.split('-').reverse().join('/')
                : 'Base RF: ' + (d.competencia || '—');
            badge.title = 'Base mensal da Receita Federal' + (carga ? ', carregada em ' + carga : '')
                + '. Alterações lançadas na Receita depois da extração entram na próxima base.';
        })
        .catch(() => { document.getElementById('prfCompetencia').textContent = 'Base RF: indisponível'; });

    function loadSettings() {
        return api('/api/prospeccao-rf/settings/').then((d) => {
            state.settings = d.settings;
            state.activities = d.activities;
            document.getElementById('prfNotConfigured').classList.toggle('d-none', d.settings.cities.length > 0);
            renderConfig();
            fillBuscaFilters();
        }).catch((e) => showToast(e.message));
    }

    function renderConfig() {
        const s = state.settings;
        const body = document.getElementById('configCitiesBody');
        const cols = canManage ? 4 : 3;
        body.innerHTML = s.cities.length ? s.cities.map((c) => `
            <tr>
                <td>${esc(c.name)}</td>
                <td>${esc(c.uf)}</td>
                <td>${esc(c.rf_code)}</td>
                ${canManage ? `<td><button class="btn btn-sm btn-icon btn-outline-danger" type="button" data-remove-city="${esc(c.rf_code)}" title="Remover" aria-label="Remover">✕</button></td>` : ''}
            </tr>`).join('') : `<tr><td colspan="${cols}" class="text-center text-secondary py-3">Nenhuma cidade configurada.</td></tr>`;

        const activitiesSelect = document.getElementById('configActivities');
        const chosen = new Set((s.activity_ids || []).map(String));
        activitiesSelect.innerHTML = state.activities.map((a) => `<option value="${a.id}"${chosen.has(String(a.id)) ? ' selected' : ''}>${esc(a.cnae_code)} — ${esc(a.description)}</option>`).join('');
        activitiesSelect.disabled = !canManage;
        updatePicker('configActivities');

        document.getElementById('configCnaeMode').value = s.cnae_mode || 'principal';
        document.getElementById('configCnaeMode').disabled = !canManage;
        document.getElementById('configUpdated').textContent = s.updated_at ? `Atualizado em ${new Date(s.updated_at).toLocaleString('pt-BR')} por ${s.updated_by || '—'}` : 'Ainda não configurado.';
    }

    // ------------------------------------------------------------------
    // Seletor múltiplo compacto (CNAEs e cidades): campo-resumo + modal.
    // O <select multiple> oculto continua guardando a escolha.
    // ------------------------------------------------------------------

    const CNAE_PICKER = {
        one: '1 CNAE selecionado', many: (n) => `${n} CNAEs selecionados`, none: 'Nenhum CNAE selecionado',
        views: ['Selecionados', 'Todos'], search: 'Buscar por código ou descrição…',
        emptySelected: 'Nenhum CNAE selecionado. Clique em "Todos" para escolher.', notFound: 'Nenhum CNAE encontrado.',
    };
    const PICKERS = {
        buscaActivities: {...CNAE_PICKER, title: 'CNAEs da busca'},
        configActivities: {...CNAE_PICKER, title: 'CNAEs pré-selecionados na busca'},
        buscaCities: {
            title: 'Cidades da busca', one: '1 cidade selecionada', many: (n) => `${n} cidades selecionadas`, none: 'Todas as cidades atendidas',
            views: ['Selecionadas', 'Todas'], search: 'Buscar cidade…',
            emptySelected: 'Nenhuma cidade marcada: a busca usa todas as cidades atendidas.', notFound: 'Nenhuma cidade encontrada.',
        },
    };
    const picker = {selectId: null, draft: new Set(), view: 'sel', editable: true};

    function pickerCode(option) {
        return option.text.split(' — ')[0];
    }

    function updatePicker(selectId) {
        const cfg = PICKERS[selectId];
        const select = document.getElementById(selectId);
        const button = document.querySelector(`[data-picker="${selectId}"]`);
        const chosen = Array.from(select.selectedOptions);
        if (!chosen.length) {
            button.innerHTML = `<span class="text-secondary">${esc(cfg.none)}</span>`;
            return;
        }
        const label = chosen.length === 1 ? cfg.one : cfg.many(chosen.length);
        const codes = chosen.slice(0, 3).map(pickerCode).join(', ') + (chosen.length > 3 ? ` +${chosen.length - 3}` : '');
        button.innerHTML = `<span class="fw-medium">${esc(label)}</span><span class="text-muted small prf-picker-codes">${esc(codes)}</span>`;
    }

    function normalizeSearch(value) {
        return String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    function pickerCountText() {
        return `${picker.draft.size} de ${document.getElementById(picker.selectId).options.length} selecionados`;
    }

    function renderPickerList() {
        const cfg = PICKERS[picker.selectId];
        const select = document.getElementById(picker.selectId);
        const q = normalizeSearch(document.getElementById('pickerSearch').value.trim());
        const qDigits = q.replace(/\D/g, '');
        const options = Array.from(select.options).filter((o) => {
            if (picker.view === 'sel' && !picker.draft.has(o.value)) return false;
            if (!q) return true;
            return normalizeSearch(o.text).includes(q) || (qDigits.length >= 2 && o.text.replace(/\D/g, '').includes(qDigits));
        });
        document.getElementById('pickerCount').textContent = pickerCountText();
        document.querySelectorAll('[data-picker-view]').forEach((b) => {
            b.classList.toggle('btn-orange', b.dataset.pickerView === picker.view);
        });
        document.getElementById('pickerList').innerHTML = options.length ? options.map((o) => {
            const [code, ...rest] = o.text.split(' — ');
            const checked = picker.draft.has(o.value);
            return `<label class="list-group-item d-flex align-items-start gap-2${checked ? ' active-pick' : ''}">
                <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" value="${esc(o.value)}"${checked ? ' checked' : ''}${picker.editable ? '' : ' disabled'}>
                <span><span class="fw-medium">${esc(code)}</span>${rest.length ? ` <span class="text-muted">${esc(rest.join(' — '))}</span>` : ''}</span>
            </label>`;
        }).join('') : `<div class="text-center text-secondary py-4">${esc(picker.view === 'sel' && !q ? cfg.emptySelected : cfg.notFound)}</div>`;
    }

    function openPicker(selectId) {
        const cfg = PICKERS[selectId];
        const select = document.getElementById(selectId);
        picker.selectId = selectId;
        picker.editable = !select.disabled;
        picker.draft = new Set(Array.from(select.selectedOptions).map((o) => o.value));
        picker.view = picker.draft.size ? 'sel' : 'all';
        document.getElementById('pickerTitle').textContent = cfg.title;
        document.getElementById('pickerSearch').value = '';
        document.getElementById('pickerSearch').placeholder = cfg.search;
        document.querySelectorAll('[data-picker-view]').forEach((b) => { b.textContent = cfg.views[b.dataset.pickerView === 'sel' ? 0 : 1]; });
        document.querySelectorAll('#pickerModal .picker-edit').forEach((el) => el.classList.toggle('d-none', !picker.editable));
        document.getElementById('pickerCancel').textContent = picker.editable ? 'Cancelar' : 'Fechar';
        renderPickerList();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('pickerModal')).show();
    }

    document.querySelectorAll('[data-picker]').forEach((button) => {
        button.addEventListener('click', () => openPicker(button.dataset.picker));
    });
    document.getElementById('pickerSearch').addEventListener('input', renderPickerList);
    document.querySelectorAll('[data-picker-view]').forEach((button) => {
        button.addEventListener('click', () => { picker.view = button.dataset.pickerView; renderPickerList(); });
    });
    document.getElementById('pickerList').addEventListener('change', (event) => {
        const box = event.target.closest('input[type="checkbox"]');
        if (!box) return;
        if (box.checked) picker.draft.add(box.value); else picker.draft.delete(box.value);
        box.closest('.list-group-item').classList.toggle('active-pick', box.checked);
        document.getElementById('pickerCount').textContent = pickerCountText();
    });
    ['pickerCheckVisible', 'pickerUncheckVisible'].forEach((id) => {
        document.getElementById(id).addEventListener('click', () => {
            document.querySelectorAll('#pickerList input[type="checkbox"]').forEach((box) => {
                if (id === 'pickerCheckVisible') picker.draft.add(box.value); else picker.draft.delete(box.value);
            });
            renderPickerList();
        });
    });
    document.getElementById('pickerApply').addEventListener('click', () => {
        const select = document.getElementById(picker.selectId);
        Array.from(select.options).forEach((o) => { o.selected = picker.draft.has(o.value); });
        select.dispatchEvent(new Event('change', {bubbles: true}));
        updatePicker(picker.selectId);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('pickerModal')).hide();
    });

    function addCity(city) {
        if (state.settings.cities.some((c) => c.rf_code === city.rf_code)) return;
        state.settings.cities.push({rf_code: city.rf_code, name: city.name, uf: city.uf});
        state.settings.cities.sort((a, b) => a.name.localeCompare(b.name));
        renderConfig();
    }

    if (canManage) {
        document.getElementById('configCitiesBody').addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-city]');
            if (!button) return;
            state.settings.cities = state.settings.cities.filter((c) => c.rf_code !== button.dataset.removeCity);
            renderConfig();
        });

        const searchCity = () => {
            const q = document.getElementById('configCityQuery').value.trim();
            const uf = document.getElementById('configCityUf').value.trim().toUpperCase();
            const results = document.getElementById('configCityResults');
            if (q.length < 3 || !/^[A-Z]{2}$/.test(uf)) {
                showToast('Informe ao menos 3 letras do município e a UF.');
                return;
            }
            results.innerHTML = '<div class="list-group-item text-secondary">Pesquisando…</div>';
            api('/api/prospeccao-rf/municipios/?q=' + encodeURIComponent(q))
                .then((items) => {
                    results.innerHTML = items.length ? items.map((m) => `
                        <div class="list-group-item d-flex align-items-center justify-content-between">
                            <span>${esc(m.descricao)} <span class="text-muted">· cód. RF ${esc(m.codigo)}</span></span>
                            <button class="btn btn-sm" type="button" data-add-city="${esc(m.codigo)}" data-name="${esc(m.descricao)}">Adicionar (${esc(uf)})</button>
                        </div>`).join('') : '<div class="list-group-item text-secondary">Nenhum município encontrado.</div>';
                    if (items.length > 1) {
                        results.insertAdjacentHTML('afterbegin', '<div class="list-group-item small text-warning">Há municípios com o mesmo nome em outros estados. Na dúvida, use "Sugerir pelos contribuintes", que identifica o código pelo endereço real.</div>');
                    }
                })
                .catch((e) => { results.innerHTML = ''; showToast(e.message); });
        };

        document.getElementById('configCitySearch').addEventListener('click', searchCity);
        document.getElementById('configCityQuery').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); searchCity(); } });
        document.getElementById('configCityResults').addEventListener('click', (event) => {
            const button = event.target.closest('[data-add-city]');
            if (!button) return;
            addCity({rf_code: button.dataset.addCity, name: button.dataset.name, uf: document.getElementById('configCityUf').value.trim().toUpperCase()});
            button.disabled = true;
        });

        const suggestModal = new bootstrap.Modal(document.getElementById('suggestModal'));
        document.getElementById('configSuggest').addEventListener('click', (event) => {
            const button = event.currentTarget;
            window.SindGButtonLoading?.start(button);
            api('/api/prospeccao-rf/suggest-cities/')
                .then((items) => {
                    const chosen = new Set(state.settings.cities.map((c) => c.rf_code));
                    document.getElementById('suggestBody').innerHTML = items.length ? items.map((c) => `
                        <tr>
                            <td><input class="form-check-input" type="checkbox" value="${esc(c.rf_code)}" data-name="${esc(c.name)}" data-uf="${esc(c.uf)}"${chosen.has(c.rf_code) ? ' checked disabled' : ''}></td>
                            <td>${esc(c.name)}</td><td>${esc(c.uf)}</td><td>${esc(c.rf_code)}</td><td>${Number(c.contribuintes)}</td>
                        </tr>`).join('') : '<tr><td colspan="5" class="text-center text-secondary py-3">Nenhum contribuinte ativo localizado na RF.</td></tr>';
                    suggestModal.show();
                })
                .catch((e) => showToast(e.message))
                .finally(() => window.SindGButtonLoading?.stop(button));
        });

        document.getElementById('suggestApply').addEventListener('click', () => {
            document.querySelectorAll('#suggestBody input:checked:not(:disabled)').forEach((input) => {
                addCity({rf_code: input.value, name: input.dataset.name, uf: input.dataset.uf});
            });
            suggestModal.hide();
        });

        document.getElementById('configSave').addEventListener('click', (event) => {
            const button = event.currentTarget;
            window.SindGButtonLoading?.start(button);
            api('/api/prospeccao-rf/settings/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    cities: state.settings.cities,
                    activity_ids: selectedValues(document.getElementById('configActivities')).map(Number),
                    cnae_mode: document.getElementById('configCnaeMode').value,
                }),
            })
                .then(() => { showToast('Configurações salvas.'); return loadSettings(); })
                .catch((e) => showToast(e.message))
                .finally(() => window.SindGButtonLoading?.stop(button));
        });
    }

    // ------------------------------------------------------------------
    // Conferência (Situação Cadastral + Empresas Atualizadas)
    // ------------------------------------------------------------------

    function runConferencia() {
        if (state.conferencia.running) return;
        const button = document.getElementById('prfRunConferencia');
        const info = document.getElementById('prfConferenciaInfo');
        const progress = document.getElementById('prfProgress');
        const bar = document.getElementById('prfProgressBar');
        const rows = [];

        state.conferencia.running = true;
        window.SindGButtonLoading?.start(button);
        progress.classList.remove('d-none');
        bar.style.width = '0%';

        const step = (offset) => api('/api/prospeccao-rf/conferencia/?offset=' + offset).then((d) => {
            rows.push(...d.rows);
            const pct = d.total ? Math.round((d.processed / d.total) * 100) : 100;
            bar.style.width = pct + '%';
            info.textContent = `Conferindo ${d.processed.toLocaleString('pt-BR')} de ${d.total.toLocaleString('pt-BR')} contribuintes…`;
            return d.next_offset === null ? d : step(d.next_offset);
        });

        step(0)
            .then((d) => {
                state.conferencia.rows = rows;
                info.textContent = `Conferidos ${d.total.toLocaleString('pt-BR')} contribuintes em ${new Date().toLocaleString('pt-BR')}. ${rows.length.toLocaleString('pt-BR')} com apontamento.`;
                renderSummary();
                renderSituacao();
                renderAtualizadas();
            })
            .catch((e) => { info.textContent = 'Conferência interrompida: ' + e.message; showToast(e.message); })
            .finally(() => {
                state.conferencia.running = false;
                window.SindGButtonLoading?.stop(button);
                setTimeout(() => progress.classList.add('d-none'), 800);
            });
    }

    document.getElementById('prfRunConferencia').addEventListener('click', runConferencia);

    function situacaoKey(issue) {
        return issue === 'cnpj_invalido' ? 'nao_encontrado' : issue;
    }

    function renderSummary() {
        const counts = {encerrada_na_rf: 0, ativa_na_rf: 0, fora_da_base: 0, nao_encontrado: 0};
        state.conferencia.rows.forEach((r) => {
            new Set(r.issues.map(situacaoKey)).forEach((k) => { if (k in counts) counts[k]++; });
        });
        document.querySelectorAll('[data-summary]').forEach((el) => {
            el.textContent = counts[el.dataset.summary].toLocaleString('pt-BR');
        });
    }

    function situacaoRows() {
        const filter = document.getElementById('situacaoFilter').value;
        const q = document.getElementById('situacaoSearch').value.trim().toLowerCase();
        const qDigits = q.replace(/\D/g, '');
        return state.conferencia.rows.filter((r) => {
            const keys = r.issues.map(situacaoKey).filter((k) => k !== 'dados_divergentes');
            if (!keys.length) return false;
            if (filter && !keys.includes(filter)) return false;
            if (q && !(r.razao_social.toLowerCase().includes(q) || (qDigits && r.cnpj.replace(/\D/g, '').includes(qDigits)))) return false;
            return true;
        });
    }

    function issueBadges(issues) {
        return issues.filter((i) => i !== 'dados_divergentes').map((i) => {
            const [label, cls] = ISSUE_LABELS[i] || [i, 'bg-secondary-lt'];
            return `<span class="badge ${cls} me-1">${esc(label)}</span>`;
        }).join('');
    }

    function rfCell(rf) {
        if (!rf) return '<span class="text-secondary">—</span>';
        return `${esc(rf.situacao_desc)} <div class="text-muted small">desde ${fmtDate(rf.data_situacao)}${rf.motivo && rf.motivo !== 'SEM MOTIVO' ? ' · ' + esc(rf.motivo) : ''}</div>`;
    }

    function renderSituacao() {
        const items = situacaoRows();
        const tbody = document.getElementById('situacaoBody');
        document.getElementById('situacaoCount').textContent = items.length + ' registro' + (items.length !== 1 ? 's' : '');
        document.getElementById('situacaoExport').disabled = !items.length;
        tbody.innerHTML = items.length ? items.map((r) => `
            <tr>
                <td class="text-nowrap">${esc(fmtCnpj(r.cnpj))}</td>
                <td>${esc(r.razao_social)}</td>
                <td><span class="badge ${r.status === 1 ? 'status-badge-active' : 'status-badge-inactive'}">${r.status === 1 ? 'Ativo' : 'Inativo'}</span></td>
                <td>${rfCell(r.rf)}</td>
                <td>${r.rf ? esc(r.rf.municipio + '/' + r.rf.uf) : '—'}</td>
                <td>${issueBadges(r.issues)}</td>
                <td class="text-nowrap">${diffButton(r)} ${receitaButton(r.cnpj)}</td>
            </tr>`).join('') : '<tr><td colspan="7" class="text-center text-secondary py-3">Nenhum apontamento para os filtros.</td></tr>';
    }

    // ------------------------------------------------------------------
    // Modal de divergências (somente exibição)
    // ------------------------------------------------------------------

    // Consulta oficial da Receita, já com o CNPJ preenchido; o usuário resolve o captcha lá.
    function receitaUrl(cnpj) {
        return 'https://solucoes.receita.fazenda.gov.br/Servicos/cnpjreva/Cnpjreva_Solicitacao.asp?cnpj=' + String(cnpj).replace(/\D/g, '');
    }

    function receitaButton(cnpj) {
        return `<a class="btn btn-sm" href="${receitaUrl(cnpj)}" target="_blank" rel="noopener" title="Abre a consulta oficial da Receita Federal (situação atual)">Ver na Receita</a>`;
    }

    function diffButton(r) {
        const situacao = r.rf && (r.issues.includes('encerrada_na_rf') || r.issues.includes('ativa_na_rf'));
        return r.changes.length || situacao ? `<button class="btn btn-sm" type="button" data-diff-id="${r.id}">Ver divergência</button>` : '';
    }

    function fmtCep(value) {
        const d = String(value || '').replace(/\D/g, '');
        return d.length === 8 ? d.replace(/^(\d{5})(\d{3})$/, '$1-$2') : String(value || '');
    }

    function showField(campo, value) {
        if (campo === 'CNAE principal') return fmtCnae(value);
        if (campo === 'CEP') return fmtCep(value);
        return value;
    }

    function openDiff(id) {
        const r = state.conferencia.rows.find((row) => row.id === id);
        if (!r) return;
        document.getElementById('diffTitle').textContent = r.razao_social;
        document.getElementById('diffSubtitle').textContent = 'CNPJ ' + fmtCnpj(r.cnpj);
        document.getElementById('diffReceita').href = receitaUrl(r.cnpj);
        const lines = r.changes.map((c) => ({campo: c.campo, sindg: showField(c.campo, c.sindg), rf: showField(c.campo, c.rf)}));
        if (r.rf && (r.issues.includes('encerrada_na_rf') || r.issues.includes('ativa_na_rf'))) {
            lines.unshift({campo: 'Situação', sindg: r.status === 1 ? 'Ativo' : 'Inativo', rf: r.rf.situacao_desc + ' desde ' + fmtDate(r.rf.data_situacao)});
        }
        document.getElementById('diffBody').innerHTML = lines.map((l) => `
            <tr>
                <td class="fw-semibold">${esc(l.campo)}</td>
                <td>${l.sindg ? esc(l.sindg) : '<span class="text-secondary">vazio</span>'}</td>
                <td class="fw-semibold text-orange">${esc(l.rf)}</td>
            </tr>`).join('');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('diffModal')).show();
    }

    ['situacaoBody', 'atualizadasBody'].forEach((bodyId) => {
        document.getElementById(bodyId).addEventListener('click', (event) => {
            const button = event.target.closest('[data-diff-id]');
            if (button) openDiff(Number(button.dataset.diffId));
        });
    });

    function atualizadasRows() {
        const filter = document.getElementById('atualizadasFilter').value;
        const q = document.getElementById('atualizadasSearch').value.trim().toLowerCase();
        const qDigits = q.replace(/\D/g, '');
        const rows = [];
        state.conferencia.rows.forEach((r) => {
            if (q && !(r.razao_social.toLowerCase().includes(q) || (qDigits && r.cnpj.replace(/\D/g, '').includes(qDigits)))) return;
            r.changes.forEach((c) => {
                if (!filter || c.campo === filter) rows.push({...c, id: r.id, cnpj: r.cnpj, razao_social: r.razao_social});
            });
        });
        return rows;
    }

    function renderAtualizadas() {
        const filter = document.getElementById('atualizadasFilter').value;
        const ids = new Set(atualizadasRows().map((c) => c.id));
        const items = state.conferencia.rows.filter((r) => ids.has(r.id));
        const tbody = document.getElementById('atualizadasBody');
        document.getElementById('atualizadasCount').textContent = items.length + ' empresa' + (items.length !== 1 ? 's' : '');
        document.getElementById('atualizadasExport').disabled = !items.length;
        tbody.innerHTML = items.length ? items.map((r) => `
            <tr>
                <td class="text-nowrap">${esc(fmtCnpj(r.cnpj))}</td>
                <td>${esc(r.razao_social)}</td>
                <td>${r.changes.filter((c) => !filter || c.campo === filter).map((c) => `<span class="badge bg-azure-lt me-1">${esc(c.campo)}</span>`).join('')}</td>
                <td class="text-nowrap">${diffButton(r)} ${receitaButton(r.cnpj)}</td>
            </tr>`).join('') : '<tr><td colspan="4" class="text-center text-secondary py-3">Nenhuma divergência para os filtros.</td></tr>';
    }

    document.getElementById('situacaoSearch').addEventListener('input', renderSituacao);
    document.getElementById('situacaoFilter').addEventListener('change', renderSituacao);
    document.getElementById('atualizadasSearch').addEventListener('input', renderAtualizadas);
    document.getElementById('atualizadasFilter').addEventListener('change', renderAtualizadas);

    document.getElementById('situacaoExport').addEventListener('click', () => {
        downloadCsv('situacao-cadastral-rf.csv',
            ['CNPJ', 'Razão social', 'Status SindG', 'Situação RF', 'Data situação RF', 'Motivo RF', 'Município RF', 'Apontamentos'],
            situacaoRows().map((r) => [fmtCnpj(r.cnpj), r.razao_social, r.status === 1 ? 'Ativo' : 'Inativo', r.rf?.situacao_desc || '', fmtDate(r.rf?.data_situacao), r.rf?.motivo || '', r.rf ? r.rf.municipio + '/' + r.rf.uf : '', r.issues.filter((i) => i !== 'dados_divergentes').map((i) => (ISSUE_LABELS[i] || [i])[0]).join(', ')]));
    });

    document.getElementById('atualizadasExport').addEventListener('click', () => {
        downloadCsv('empresas-atualizadas-rf.csv', ['CNPJ', 'Razão social', 'Campo', 'No SindG', 'Na Receita Federal'],
            atualizadasRows().map((r) => [fmtCnpj(r.cnpj), r.razao_social, r.campo, r.sindg, r.rf]));
    });

    // ------------------------------------------------------------------
    // Buscar empresas
    // ------------------------------------------------------------------

    function fillBuscaFilters() {
        const s = state.settings;
        const cities = document.getElementById('buscaCities');
        cities.innerHTML = s.cities.map((c) => `<option value="${esc(c.rf_code)}">${esc(c.name)}/${esc(c.uf)}</option>`).join('');
        updatePicker('buscaCities');

        const activities = document.getElementById('buscaActivities');
        const chosen = new Set((s.activity_ids || []).map(String));
        activities.innerHTML = state.activities.map((a) => `<option value="${a.id}"${chosen.has(String(a.id)) ? ' selected' : ''}>${esc(a.cnae_code)} — ${esc(a.description)}</option>`).join('');
        updatePicker('buscaActivities');

        document.getElementById('buscaCnaeMode').value = 'principal';
    }

    function buscaParams(page) {
        const value = (id) => document.getElementById(id).value;
        const params = new URLSearchParams({
            page: String(page),
            origem: value('buscaOrigem'),
            mostrar: value('buscaMostrar'),
            mei: value('buscaMei'),
            porte: value('buscaPorte'),
            matriz_filial: value('buscaMatrizFilial'),
            bairro: value('buscaBairro').trim(),
            capital_min: value('buscaCapital'),
            situacao: value('buscaSituacao'),
            abertura_de: value('buscaAberturaDe'),
            abertura_ate: value('buscaAberturaAte'),
            alteracao_de: value('buscaAlteracaoDe'),
            alteracao_ate: value('buscaAlteracaoAte'),
            cities: selectedValues(document.getElementById('buscaCities')).join(','),
            activity_ids: selectedValues(document.getElementById('buscaActivities')).join(','),
        });
        return params.toString();
    }

    // "Novas no último mês" usa a carga mensal da RF: os filtros de data não se aplicam.
    function syncOrigem() {
        const novas = document.getElementById('buscaOrigem').value === 'novas_mes';
        ['buscaAberturaDe', 'buscaAberturaAte', 'buscaAlteracaoDe', 'buscaAlteracaoAte'].forEach((id) => {
            const input = document.getElementById(id);
            input.disabled = novas;
            if (novas) input.value = '';
        });
    }
    document.getElementById('buscaOrigem').addEventListener('change', syncOrigem);

    function runBusca(page) {
        const button = document.getElementById('buscaRun');
        const tbody = document.getElementById('buscaBody');
        window.SindGButtonLoading?.start(button);
        tbody.innerHTML = '<tr><td colspan="9" class="text-center text-secondary py-3">Consultando a base da Receita Federal…</td></tr>';

        api('/api/prospeccao-rf/search/?' + buscaParams(page))
            .then((d) => {
                state.busca = {items: d.items, page: d.pagination?.page || page, totalPages: d.pagination?.total_pages || 0, counts: d.counts};
                renderBusca(d.pagination?.total || 0);
            })
            .catch((e) => {
                tbody.innerHTML = `<tr><td colspan="9" class="text-center text-danger py-3">${esc(e.message)}</td></tr>`;
                showToast(e.message);
            })
            .finally(() => window.SindGButtonLoading?.stop(button));
    }


    function baseBadge(item) {
        if (item.na_base) return '<span class="badge status-badge-active">Contribuinte</span>';
        if (item.filial_de_contribuinte) return '<span class="badge bg-yellow-lt">Filial de contribuinte</span>';
        return '<span class="badge bg-orange-lt">Novo</span>';
    }

    function contatoCell(item) {
        const lines = [];
        if (item.telefones) lines.push(esc(item.telefones));
        if (item.email) lines.push(`<a href="mailto:${esc(item.email)}">${esc(item.email)}</a>`);
        return lines.length ? `<div class="small" style="max-width: 250px; overflow-wrap: anywhere">${lines.join('<br>')}</div>` : '<span class="text-secondary">—</span>';
    }

    function renderBusca(total) {
        const {items, page, totalPages, counts} = state.busca;
        document.getElementById('buscaCount').textContent = `${total.toLocaleString('pt-BR')} empresa${total !== 1 ? 's' : ''}${totalPages > 1 ? ` · página ${page} de ${totalPages}` : ''}`;
        document.getElementById('buscaCounts').textContent = counts
            ? `Na busca: ${counts.total.toLocaleString('pt-BR')} empresas · ${counts.contribuintes.toLocaleString('pt-BR')} contribuintes · ${counts.filiais.toLocaleString('pt-BR')} filiais de contribuintes · ${counts.novos.toLocaleString('pt-BR')} novas`
            : '';
        document.getElementById('buscaPrev').disabled = page <= 1;
        document.getElementById('buscaNext').disabled = page >= totalPages;
        document.getElementById('buscaExport').disabled = !items.length;
        document.getElementById('buscaBody').innerHTML = items.length ? items.map((i) => `
            <tr>
                <td class="text-nowrap">${esc(fmtCnpj(i.cnpj))}<div class="text-muted small">${i.matriz_filial === '2' ? 'Filial' : 'Matriz'} · <a href="${receitaUrl(i.cnpj)}" target="_blank" rel="noopener" title="Abre a consulta oficial da Receita Federal (situação atual)">Ver na Receita</a></div></td>
                <td>${esc(i.razao_social)}${i.nome_fantasia ? `<div class="text-muted small">${esc(i.nome_fantasia)}</div>` : ''}</td>
                <td><span title="${esc(i.cnae_fiscal_principal_desc)}">${esc(fmtCnae(i.cnae_fiscal_principal))}</span></td>
                <td>${esc(i.municipio_nome)}/${esc(i.uf)}${i.bairro ? `<div class="text-muted small">${esc(i.bairro)}</div>` : ''}</td>
                <td>${fmtDate(i.data_inicio_atividade)}</td>
                <td>${esc(i.porte_empresa_desc || '—')}</td>
                <td>${contatoCell(i)}</td>
                <td>${baseBadge(i)}</td>
                <td class="text-end text-nowrap"><button class="btn btn-sm" type="button" data-empresa-cnpj="${esc(i.cnpj)}">Ver</button></td>
            </tr>`).join('') : '<tr><td colspan="9" class="text-center text-secondary py-3">Nenhuma empresa encontrada.</td></tr>';
    }

    document.getElementById('buscaBody').addEventListener('click', (event) => {
        const button = event.target.closest('[data-empresa-cnpj]');
        if (button) openEmpresa(button.dataset.empresaCnpj);
    });

    // ------------------------------------------------------------------
    // Modal "Ver": ficha da empresa na Receita (somente exibição)
    // ------------------------------------------------------------------

    function money(value) {
        return value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
    }

    function regime(simples) {
        if (!simples) return 'Normal (sem opção pelo Simples)';
        const since = (d) => d ? ' desde ' + fmtDate(d) : '';
        if (simples.opcao_mei === 'S') return 'MEI' + since(simples.data_opcao_mei);
        if (simples.opcao_simples === 'S') return 'Simples Nacional' + since(simples.data_opcao_simples);
        const saiu = simples.data_exclusao_simples ? ' (excluída do Simples em ' + fmtDate(simples.data_exclusao_simples) + ')' : '';
        return 'Normal' + saiu;
    }

    function fone(ddd, numero) {
        return numero ? `(${ddd || ''}) ${String(numero).replace(/^(\d{4,5})(\d{4})$/, '$1-$2')}` : '';
    }

    function empresaRows(e) {
        const end = e.endereco || {};
        const ct = e.contato || {};
        const endereco = [[end.tipo_logradouro, end.logradouro].filter(Boolean).join(' '), end.numero, end.complemento].filter(Boolean).join(', ');
        const secundarios = String(e.cnae_fiscal_secundaria || '').split(',').map((c) => c.trim()).filter(Boolean).map(fmtCnae).join(', ');
        return [
            ['Razão social', e.razao_social],
            ['Nome fantasia', e.nome_fantasia],
            ['Matriz/Filial', e.matriz_filial_desc],
            ['Situação', [e.situacao_cadastral_desc, e.data_situacao_cadastral ? 'desde ' + fmtDate(e.data_situacao_cadastral) : '', e.motivo_situacao_cadastral && e.motivo_situacao_cadastral !== '00' ? '· ' + e.motivo_situacao_desc : ''].filter(Boolean).join(' ')],
            ['Situação especial', e.situacao_especial ? e.situacao_especial + (e.data_situacao_especial ? ' desde ' + fmtDate(e.data_situacao_especial) : '') : ''],
            ['Abertura', fmtDate(e.data_inicio_atividade)],
            ['Natureza jurídica', e.natureza_juridica_desc],
            ['Porte', e.porte_empresa_desc],
            ['Capital social', money(e.capital_social)],
            ['Regime tributário', regime(e.simples)],
            ['CNAE principal', e.cnae_fiscal_principal ? fmtCnae(e.cnae_fiscal_principal) + ' · ' + (e.cnae_fiscal_principal_desc || '') : ''],
            ['CNAEs secundários', secundarios],
            ['Endereço', endereco],
            ['Bairro', end.bairro],
            ['CEP', fmtCep(end.cep)],
            ['Município', end.municipio_nome ? end.municipio_nome + '/' + (end.uf || '') : ''],
            ['Telefones', [fone(ct.ddd_1, ct.telefone_1), fone(ct.ddd_2, ct.telefone_2)].filter(Boolean).join(' · ')],
            ['Fax', fone(ct.ddd_fax, ct.fax)],
            ['E-mail', ct.email ? String(ct.email).toLowerCase() : ''],
            ['Responsável (qualificação)', e.qualificacao_responsavel_desc],
        ];
    }

    function openEmpresa(cnpj) {
        const modal = document.getElementById('empresaModal');
        document.getElementById('empresaTitle').textContent = 'Carregando…';
        document.getElementById('empresaSubtitle').textContent = 'CNPJ ' + fmtCnpj(cnpj);
        document.getElementById('empresaReceita').href = receitaUrl(cnpj);
        document.getElementById('empresaBody').innerHTML = '<div class="p-4 text-center text-secondary">Consultando a base da Receita Federal…</div>';
        bootstrap.Modal.getOrCreateInstance(modal).show();
        api('/api/prospeccao-rf/empresa/?cnpj=' + encodeURIComponent(cnpj))
            .then((d) => {
                const e = d.empresa;
                document.getElementById('empresaTitle').textContent = e.razao_social || 'Empresa';
                const dados = empresaRows(e).map(([k, v]) => `
                    <tr><td class="fw-semibold text-nowrap" style="width: 30%">${esc(k)}</td><td>${v ? esc(v) : '<span class="text-secondary">—</span>'}</td></tr>`).join('');
                const socios = d.socios.length ? d.socios.map((sc) => `
                    <tr>
                        <td>${esc(sc.nome_socio || '')}</td>
                        <td>${esc(sc.qualificacao_socio_desc || '')}</td>
                        <td class="text-nowrap">${fmtDate(sc.data_entrada_sociedade)}</td>
                    </tr>`).join('') : '<tr><td colspan="3" class="text-secondary">Nenhum sócio informado (ex.: empresário individual / MEI).</td></tr>';
                document.getElementById('empresaBody').innerHTML = `
                    <table class="table table-sm card-table mb-0"><tbody>${dados}
                        <tr><td class="fw-semibold">NIRE / Inscrição estadual</td><td class="text-secondary">Não constam na base da Receita Federal.</td></tr>
                    </tbody></table>
                    <div class="px-3 pt-3 pb-1 fw-semibold">Sócios e administradores</div>
                    <table class="table table-sm card-table mb-0">
                        <thead><tr><th>Nome</th><th>Qualificação</th><th>Entrada</th></tr></thead>
                        <tbody>${socios}</tbody>
                    </table>`;
            })
            .catch((err) => {
                document.getElementById('empresaTitle').textContent = 'Empresa';
                document.getElementById('empresaBody').innerHTML = `<div class="p-4 text-center text-danger">${esc(err.message)}</div>`;
            });
    }

    document.getElementById('buscaRun').addEventListener('click', () => runBusca(1));
    document.getElementById('buscaPrev').addEventListener('click', () => runBusca(state.busca.page - 1));
    document.getElementById('buscaNext').addEventListener('click', () => runBusca(state.busca.page + 1));
    document.getElementById('buscaClear').addEventListener('click', () => {
        ['buscaAberturaDe', 'buscaAberturaAte', 'buscaAlteracaoDe', 'buscaAlteracaoAte', 'buscaBairro', 'buscaCapital'].forEach((id) => { document.getElementById(id).value = ''; });
        const defaults = {buscaSituacao: '02', buscaOrigem: 'base', buscaMostrar: 'fora_base', buscaMei: 'incluir', buscaPorte: '', buscaMatrizFilial: ''};
        Object.entries(defaults).forEach(([id, v]) => { document.getElementById(id).value = v; });
        syncOrigem();
        fillBuscaFilters();
    });

    document.getElementById('buscaExport').addEventListener('click', () => {
        const button = document.getElementById('buscaExport');
        const label = button.textContent;
        button.disabled = true;
        button.textContent = 'Exportando…';
        showToast('Montando o arquivo com a ficha completa de cada empresa. Pode levar até 2 minutos.');
        api('/api/prospeccao-rf/search/?export=1&' + buscaParams(1))
            .then((d) => {
                if (d.truncated) {
                    showToast(`A exportação traz no máximo 10.000 empresas (a busca tem ${d.total.toLocaleString('pt-BR')}). Refine os filtros para exportar o restante.`);
                }
                // Layout da Importação CSV de contribuintes (montado no servidor), pronto para Cadastros › Importação CSV.
                if (!d.items.length) return;
                const header = Object.keys(d.items[0].importacao);
                downloadCsv('empresas-rf-importacao.csv', header, d.items.map((i) => header.map((h) => i.importacao[h])));
            })
            .catch((e) => showToast('Exportação interrompida: ' + e.message))
            .finally(() => { button.textContent = label; button.disabled = false; });
    });

    function loadSavedConferencia() {
        return api('/api/prospeccao-rf/conferencia/?saved=1').then((d) => {
            const saved = d.saved;
            if (!saved || state.conferencia.running || state.conferencia.rows.length) return;
            state.conferencia.rows = saved.rows || [];
            document.getElementById('prfConferenciaInfo').textContent = `Última conferência: ${new Date(saved.gerado_em).toLocaleString('pt-BR')}${saved.gerado_por ? ' por ' + saved.gerado_por : ''} (base RF ${saved.competencia || '—'}). ${Number(saved.total).toLocaleString('pt-BR')} contribuintes, ${state.conferencia.rows.length.toLocaleString('pt-BR')} com apontamento. Clique em "Conferir base" para atualizar.`;
            renderSummary();
            renderSituacao();
            renderAtualizadas();
        }).catch(() => {});
    }

    loadSettings();
    loadSavedConferencia();
})();
</script>
