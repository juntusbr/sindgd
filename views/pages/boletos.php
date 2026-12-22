<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissions = is_array($permissions) ? $permissions : [];
$canManage = in_array('tenant.boletos.manage', $permissions, true);
$canPayment = in_array('tenant.boletos.payment', $permissions, true);
$canVoidPayment = $canPayment || $canManage;
$canRemittance = in_array('tenant.boletos.remittance', $permissions, true);
$canReturn = in_array('tenant.boletos.return', $permissions, true);
$canReconcile = in_array('tenant.boletos.reconcile', $permissions, true);
$canInstructions = in_array('tenant.boletos.instructions', $permissions, true);
$canEmail = in_array('tenant.boletos.email', $permissions, true);
$canSecondCopy = true;
$hasCnab = $canRemittance || $canReturn || $canReconcile;
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .remittance-toolbar,
    .return-toolbar,
    .reconcile-toolbar,
    .instruction-toolbar,
    .tools-toolbar {
        display: grid;
        grid-template-columns: minmax(240px, 1fr) auto auto;
        gap: .75rem;
        align-items: end;
    }

    @media (max-width: 992px) {
        .remittance-toolbar,
        .return-toolbar,
        .reconcile-toolbar,
        .instruction-toolbar,
        .tools-toolbar {
            grid-template-columns: 1fr;
        }
    }

    /* A lista patronal cabe no card: colunas curtas ficam no conteúdo e
       Contribuinte/Escritório encolhem com reticências. O scroll horizontal,
       se ainda faltar espaço, fica só neste wrap — não na página. */
    #boletosTableWrap {
        max-width: 100%;
        overflow-x: auto;
    }

    #boletosTable {
        width: 100%;
        margin-bottom: 0;
    }

    #boletosTable .boleto-col-fit {
        width: 1%;
        white-space: nowrap;
    }

    #boletosTable .boleto-col-valor {
        width: 1%;
        white-space: nowrap;
    }

    #boletosTable .boleto-col-valor .text-muted {
        white-space: normal;
        max-width: 9rem;
    }

    #boletosTable .boleto-col-contribuinte {
        width: 28%;
        max-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #boletosTable .boleto-col-escritorio {
        width: 20%;
        max-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #boletosTable .boleto-ellipsis {
        display: block;
        max-width: 100%;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #boletosTable .boleto-col-contribuinte .sindg-document-inline {
        display: flex;
        max-width: 100%;
        min-width: 0;
    }

    #boletosTable .boleto-col-contribuinte .sindg-document-inline > span {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #boletosTable .boleto-col-tipo {
        width: 14%;
        max-width: 0;
    }

    #boletosTable .boleto-col-protocolo {
        width: 8rem;
        font-size: .75rem;
        line-height: 1.25;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    #boletosTable th.boleto-col-protocolo {
        white-space: nowrap;
    }

    #boletosTable .boleto-col-actions {
        width: 1%;
        white-space: nowrap;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Boletos e Adimplência</h2>
            </div>
            <?php if ($canManage): ?>
                <div class="col-auto ms-auto">
                    <div class="btn-list">
                        <?php if ($canEmail): ?>
                            <button class="btn" type="button" id="emailHistoryButton" title="Histórico de e-mails">
                                Histórico de e-mails
                            </button>
                        <?php endif; ?>
                        <button class="btn" type="button" id="generationDiagnosticButton">
                            Diagnóstico de geração
                        </button>
                        <?php if ($hasCnab): ?>
                        <button class="btn btn-orange d-none" type="button" id="newGuiasButton">
                            Gerar sindical
                        </button>
                        <?php endif; ?>
                        <button class="btn btn-orange" type="button" id="newBatchButton">
                            Gerar patronal
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if ($hasCnab): ?>
        <ul class="nav nav-tabs mb-3" id="boletosTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-gestao-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-gestao"
                        type="button" role="tab">
                    Boletos Patronal
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-cnab-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-cnab"
                        type="button" role="tab">
                    Boletos Sindical
                </button>
            </li>
        </ul>
        <div class="tab-content">
        <div class="tab-pane show active" id="tab-gestao" role="tabpanel">
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <div class="sindg-filter-grid">
                    <div>
                        <label class="form-label" for="filterStatus">Status</label>
                        <select class="form-select" id="filterStatus">
                            <option value="">Todos</option>
                            <option value="open">Em aberto</option>
                            <option value="overdue">Vencidos</option>
                            <option value="paid">Pago</option>
                            <option value="partial">Parcial</option>
                            <option value="cancelled">Cancelado</option>
                            <option value="voided">Desconsiderado</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="filterYear">Exercício</label>
                        <select class="form-select" id="filterYear"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterType">Tipo</label>
                        <select class="form-select" id="filterType"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterCompany">Contribuinte</label>
                        <select class="form-select" id="filterCompany"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterAccountant">Escritório</label>
                        <select class="form-select" id="filterAccountant"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterCity">Cidade</label>
                        <select class="form-select" id="filterCity"></select>
                    </div>
                    <div class="btn-list" style="min-width:0">
                        <button class="btn" type="button" id="applyFiltersButton">Filtrar</button>
                        <?php if ($canEmail): ?>
                            <button class="btn btn-outline-secondary" type="button" id="emailBatchButton" title="Envia apenas boletos dos filtros atuais">
                                ✉ Enviar filtrados
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="mt-2">
                    <button class="btn" type="button"
                            data-bs-toggle="collapse" data-bs-target="#boletosAdvancedFilters"
                            aria-expanded="false" aria-controls="boletosAdvancedFilters"
                            id="advancedFiltersToggle">
                        Filtros avançados
                        <span id="advancedFiltersBadge" class="badge bg-blue-lt ms-1 d-none">ativo</span>
                    </button>
                    <div class="collapse" id="boletosAdvancedFilters">
                        <div class="sindg-filter-grid mt-2">
                            <div>
                                <label class="form-label" for="filterBatch">Lote</label>
                                <select class="form-select" id="filterBatch"></select>
                            </div>
                            <div>
                                <label class="form-label" for="filterCreatedDate">Dia gerado</label>
                                <input class="form-control" id="filterCreatedDate" type="date">
                            </div>
                            <div>
                                <label class="form-label" for="filterPatronalSigcbDv" title="4º campo da linha digitável (DV geral do código de barras FEBRABAN)">DV geral</label>
                                <select class="form-select" id="filterPatronalSigcbDv">
                                    <option value="">Todos</option>
                                    <option value="none">Sem código de barras</option>
                                    <?php for ($dv = 0; $dv <= 9; $dv++): ?>
                                    <option value="<?= $dv ?>"><?= $dv ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="form-hint mt-2">
                    Os filtros acima afetam a lista, a impressão em lote, o envio por e-mail e o cancelamento em lote. Ao filtrar por escritório ou cidade, entram apenas boletos de contribuintes do recorte selecionado (cidade = cadastro do contribuinte).
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Ferramentas</h3>
                    <div class="card-subtitle">Impressão em lote e cancelamento auditado com base nos filtros atuais.</div>
                </div>
                <div class="card-actions">
                    <button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#boletosToolsCollapse" aria-expanded="false" aria-controls="boletosToolsCollapse">
                        Mostrar ferramentas
                    </button>
                </div>
            </div>
            <div class="collapse" id="boletosToolsCollapse">
            <div class="card-body">
                <div class="tools-toolbar">
                    <div>
                        <label class="form-label" for="toolsPrintOrder">Ordenar impressão por</label>
                        <select class="form-select" id="toolsPrintOrder">
                            <option value="city_accountant_company">Cidade + Escritório + Contribuinte</option>
                            <option value="city_company">Cidade + Contribuinte</option>
                            <option value="accountant_company">Escritório + Contribuinte</option>
                            <option value="company">Contribuinte</option>
                        </select>
                    </div>
                    <label class="form-check mb-0 align-self-end">
                        <input class="form-check-input" type="checkbox" id="toolsPrintWithoutEmail" value="1">
                        <span class="form-check-label">Somente sem e-mail elegível para envio</span>
                    </label>
                    <button class="btn" type="button" id="printBatchButton">Imprimir lote filtrado</button>
                    <?php if ($canManage): ?>
                        <button class="btn btn-outline-danger" type="button" id="cancelBatchButton">Cancelar lote filtrado</button>
                    <?php endif; ?>
                </div>
                <div class="form-hint mt-2">
                    A impressão abre um plano em lotes de até 100 boletos (em aberto/parciais). Marque o filtro sem e-mail para correio físico. Use as marcações para saber quais lotes já imprimiu neste conjunto de filtros. Cancelamento em lote exige exercício e tipo de contribuição.
                </div>
            </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Boletos</h3>
                <?php if ($canManage): ?>
                    <div class="card-actions d-flex flex-wrap align-items-center gap-2">
                        <label class="form-label mb-0" for="pollPaymentsFrom">De</label>
                        <input class="form-control form-control-sm" type="date" id="pollPaymentsFrom" style="width: 9.5rem;" required>
                        <label class="form-label mb-0" for="pollPaymentsTo">até</label>
                        <input class="form-control form-control-sm" type="date" id="pollPaymentsTo" style="width: 9.5rem;" required>
                        <button class="btn btn-outline-secondary" type="button" id="pollPaymentsButton">
                            Sincronizar pagamentos
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($canManage): ?>
                <div id="pollPaymentsResult" class="alert d-none mx-3 mt-3 mb-0" role="status"></div>
            <?php endif; ?>
            <div class="table-responsive sindg-table-card" id="boletosTableWrap">
                <table class="table table-vcenter card-table" id="boletosTable" data-page-size="50" data-sindg-sort="false">
                    <thead>
                    <tr>
                        <th class="boleto-col-contribuinte">Contribuinte</th>
                        <th class="boleto-col-escritorio d-none-until-900">Escritório</th>
                        <th class="boleto-col-tipo d-none-until-1100">Tipo</th>
                        <th class="boleto-col-fit d-none-until-1000">Exercício</th>
                        <th class="boleto-col-fit">Vencimento</th>
                        <th class="boleto-col-valor">Valor</th>
                        <th class="boleto-col-fit">Status</th>
                        <th class="boleto-col-fit d-none-until-1200">Pagamento</th>
                        <th class="boleto-col-fit d-none-until-1300">Fonte</th>
                        <th class="boleto-col-protocolo d-none-until-1400">Protocolo</th>
                        <th class="boleto-col-fit d-none-until-1400">Pix</th>
                        <th class="boleto-col-actions w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="boletosTableBody"></tbody>
                </table>
            </div>
        </div>

        <?php if ($hasCnab): ?>
        </div><!-- /tab-gestao -->
        <div class="tab-pane" id="tab-cnab" role="tabpanel">

            <div class="d-flex flex-wrap align-items-end gap-2 mt-3 mb-2">
                <div>
                    <label class="form-label mb-1" for="sitcsAccount">Conta Caixa SITCS</label>
                    <select class="form-select" id="sitcsAccount"></select>
                </div>
                <div class="ms-auto btn-list" id="cnabToolbar">
                    <?php if ($canManage): ?>
                    <button class="btn btn-outline-warning" type="button" id="sitcsHomologationHelpButton"
                            data-sindg-tooltip
                            title="Gere amostra GRCSU com nosso n&uacute;mero e c&oacute;digo de barras locais (sem registro na Caixa) para homologa&ccedil;&atilde;o presencial."
                            aria-label="Homologação Caixa SITCS">Homologação Caixa</button>
                    <?php endif; ?>
                    <?php if ($canRemittance): ?>
                    <button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#lotesModal"
                            data-sindg-tooltip
                            title="Gere o arquivo .REM para transmiss&atilde;o no Portal da Entidade SITCS. Consulte o hist&oacute;rico de remessas da conta selecionada."
                            aria-label="Remessas de Guias SITCS">Remessas</button>
                    <?php endif; ?>
                    <?php if ($canReturn): ?>
                    <button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#confirmacaoSitcsModal"
                            data-sindg-tooltip
                            title="Importe o .RET retornado pelo SITCS (~15 min ap&oacute;s transmiss&atilde;o) para confirmar aceites e rejei&ccedil;&otilde;es de cada guia."
                            aria-label="Confirma&ccedil;&atilde;o SITCS">Confirma&ccedil;&atilde;o SITCS</button>
                    <button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#importRetornoModal"
                            data-sindg-tooltip
                            title="Importe o .RET de liquida&ccedil;&otilde;es do dia &uacute;til seguinte (D+1) para registrar automaticamente os pagamentos confirmados."
                            aria-label="Retorno D+1">Retorno D+1</button>
                    <?php endif; ?>
                    <?php if ($canReconcile): ?>
                    <button class="btn" type="button" data-bs-toggle="modal" data-bs-target="#conciliacaoModal"
                            data-sindg-tooltip
                            title="Resolva diverg&ecirc;ncias do retorno: vincule ao boleto correto ou ignore com justificativa."
                            aria-label="Concilia&ccedil;&atilde;o de Guias">Concilia&ccedil;&atilde;o</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <div class="sindg-filter-grid">
                        <div>
                            <label class="form-label" for="filterGuiasStatus">Status</label>
                            <select class="form-select" id="filterGuiasStatus">
                                <option value="">Todos</option>
                                <option value="open">Em aberto</option>
                                <option value="overdue">Vencidas</option>
                                <option value="partial">Parcial</option>
                                <option value="paid">Pago</option>
                                <option value="cancelled">Cancelado</option>
                                <option value="voided">Desconsiderado</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasType">Tipo</label>
                            <select class="form-select" id="filterGuiasType"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasYear">Exerc&iacute;cio</label>
                            <select class="form-select" id="filterGuiasYear"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasLote">Lote interno</label>
                            <select class="form-select" id="filterGuiasLote"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasAccountant">Escrit&oacute;rio</label>
                            <select class="form-select" id="filterGuiasAccountant"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasCompany">Contribuinte</label>
                            <select class="form-select" id="filterGuiasCompany"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterGuiasSigcbDv" title="4º campo da linha digitável SIGCB (dígito verificador geral do código de barras)">DV geral</label>
                            <select class="form-select" id="filterGuiasSigcbDv">
                                <option value="">Todos</option>
                                <option value="none">Sem código de barras</option>
                                <?php for ($dv = 0; $dv <= 9; $dv++): ?>
                                <option value="<?= $dv ?>"><?= $dv ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="btn-list">
                            <button class="btn" type="button" id="applyGuiasFiltersButton">Filtrar</button>
                            <?php if ($canManage && $canRemittance): ?>
                            <button class="btn btn-outline-danger" type="button" id="deleteGuiasBatchButton">Deletar filtrados</button>
                            <?php endif; ?>
                            <?php if ($canEmail): ?>
                            <button class="btn btn-outline-secondary" type="button" id="emailGuiasBatchButton" title="Envia apenas guias dos filtros atuais">
                                ✉ Enviar filtrados
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Ferramentas</h3>
                        <div class="card-subtitle">Impressão em lote com base nos filtros atuais.</div>
                    </div>
                    <div class="card-actions">
                        <button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#guiasToolsCollapse" aria-expanded="false" aria-controls="guiasToolsCollapse">
                            Mostrar ferramentas
                        </button>
                    </div>
                </div>
                <div class="collapse" id="guiasToolsCollapse">
                    <div class="card-body">
                        <div class="tools-toolbar">
                            <div>
                                <label class="form-label" for="toolsGuiasPrintOrder">Ordenar impressão por</label>
                                <select class="form-select" id="toolsGuiasPrintOrder">
                                    <option value="city_accountant_company">Cidade + Escritório + Contribuinte</option>
                                    <option value="city_company">Cidade + Contribuinte</option>
                                    <option value="accountant_company">Escritório + Contribuinte</option>
                                    <option value="company">Contribuinte</option>
                                </select>
                            </div>
                            <label class="form-check mb-0 align-self-end">
                                <input class="form-check-input" type="checkbox" id="toolsGuiasPrintWithoutEmail" value="1">
                                <span class="form-check-label">Somente sem e-mail elegível para envio</span>
                            </label>
                            <button class="btn" type="button" id="printGuiasBatchButton">Imprimir lote filtrado</button>
                        </div>
                        <div class="form-hint mt-2">
                            Mesma regra de elegibilidade do envio por e-mail. Combine com o filtro de escritório (ex.: escritório próprio) para correio físico dos sem e-mail.
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="table-responsive">
                    <table class="table table-vcenter card-table" id="guiasTable" data-sindg-sort="false">
                        <thead>
                        <tr>
                            <th>Contribuinte</th>
                            <th class="d-none-until-800">Tipo</th>
                            <th class="d-none-until-900">Exerc&iacute;cio</th>
                            <th>Nosso N&uacute;mero</th>
                            <th class="d-none-until-1000" title="DV geral do código de barras (4º campo da linha digitável)">DV</th>
                            <th>Vencimento</th>
                            <th class="d-none-until-1100">Capital social</th>
                            <th>Valor</th>
                            <th>Status</th>
                            <th class="d-none-until-1000">Pagamento</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="guiasTableBody"></tbody>
                    </table>
                </div>
            </div>

        <?php endif; ?>




        <?php if ($hasCnab): ?>
        </div><!-- /tab-cnab -->
        </div><!-- /tab-content -->
        <?php endif; ?>
    </div>
</div>

<?php if ($canRemittance): ?>
<div class="modal modal-blur fade" id="lotesModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Remessas de Guias SITCS</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body border-bottom">
                <p class="text-muted small mb-3">Arquivo CNAB240 para transmiss&atilde;o no Portal da Entidade / Conex&atilde;o SITCS.</p>
                <div class="remittance-toolbar">
                    <div>
                        <label class="form-label" for="remittanceExerciseYear">Exerc&iacute;cio</label>
                        <select class="form-select" id="remittanceExerciseYear">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <button class="btn btn-orange" type="button" id="generateRemittanceButton">Gerar remessa</button>
                </div>
                <div class="form-hint mt-2">A remessa usa o pr&oacute;ximo sequencial da conta/conv&ecirc;nio Caixa SITCS selecionado e inclui apenas guias em aberto ainda n&atilde;o enviadas, a partir do exerc&iacute;cio em que o sindicato passou a usar o SindG. O combo lista anos com guias eleg&iacute;veis nesta conta (ou use <strong>Todos</strong>).</div>
                <div id="remittancePendingSummary" class="alert alert-info d-none mt-3 mb-0" role="status"></div>
                <div class="form-hint mt-2 mb-0">A rela&ccedil;&atilde;o abaixo mostra boletos de remessas <strong>j&aacute; geradas</strong>. Guias pendentes aparecem ao clicar em <strong>Gerar remessa</strong>.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Hist&oacute;rico</th>
                        <th>Total</th>
                        <th class="w-1">Arquivo</th>
                    </tr>
                    </thead>
                    <tbody id="remittancesBody"></tbody>
                </table>
            </div>
            <div class="border-top">
                <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="fw-semibold" id="remittanceItemsTitle">Rela&ccedil;&atilde;o das contas enviadas</div>
                        <div class="text-muted small" id="remittanceItemsSubtitle">Selecione uma remessa no hist&oacute;rico para conferir os boletos enviados.</div>
                    </div>
                    <a class="btn btn-sm d-none" id="remittanceItemsExport" href="#" target="_blank" rel="noopener">Exportar CSV</a>
                </div>
                <div id="remittanceItemsPendingAlert" class="alert alert-warning d-none mx-3 mb-0 py-2 small" role="status"></div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table" data-sindg-paginated>
                        <thead>
                        <tr>
                            <th>Contribuinte</th>
                            <th>Nosso N&uacute;mero</th>
                            <th>Exerc&iacute;cio</th>
                            <th>Emiss&atilde;o</th>
                            <th>Vencimento</th>
                            <th>Valor</th>
                            <th>Status</th>
                        </tr>
                        </thead>
                        <tbody id="remittanceItemsBody">
                            <tr><td colspan="7" class="text-muted">Selecione uma remessa.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canReturn): ?>
<div class="modal modal-blur fade" id="confirmacaoSitcsModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirma&ccedil;&atilde;o SITCS</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">Ap&oacute;s transmitir no portal, o SITCS devolve um arquivo <code>.RET</code>, <code>.RET.bin</code> ou <code>.REM.bin</code> em ~15 min. Baixe-o do portal e importe aqui para saber quais guias foram aceitas ou rejeitadas.</p>
                <div class="return-toolbar">
                    <div>
                        <label class="form-label" for="sitcsLogFile">Arquivo SITCS de confirma&ccedil;&atilde;o</label>
                        <input class="form-control" id="sitcsLogFile" type="file" accept=".log,.txt,.ret,.RET,.bin,.BIN,.rem,.REM,.ret.bin,.RET.bin,.rem.bin,.REM.bin">
                    </div>
                    <button class="btn btn-orange" type="button" id="uploadSitcsLogButton">Importar</button>
                </div>
                <div id="sitcsLogResult" class="mt-2"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="importRetornoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Retorno de Pagamentos (D+1)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body border-bottom">
                <p class="text-muted small mb-3">No dia &uacute;til seguinte, baixe o arquivo <code>.RET</code>, <code>.RET.bin</code> ou <code>.REM.bin</code> do Portal da Entidade e importe aqui. Os pagamentos confirmados pelo SITCS ser&atilde;o baixados automaticamente.</p>
                <form id="returnUploadForm" class="return-toolbar">
                    <div>
                        <label class="form-label" for="returnFile">Arquivo de retorno D+1</label>
                        <input class="form-control" id="returnFile" name="return_file" type="file" accept=".ret,.RET,.txt,.bin,.BIN,.rem,.REM,.ret.bin,.RET.bin,.rem.bin,.REM.bin" required>
                    </div>
                    <button class="btn btn-orange" type="submit">Importar retorno</button>
                </form>
            </div>
            <div class="row g-0">
                <div class="col-lg-5 border-end">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                            <tr>
                                <th>Arquivos importados</th>
                                <th>Resumo</th>
                            </tr>
                            </thead>
                            <tbody id="returnsBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                            <tr>
                                <th>Guia</th>
                                <th>Pagamento</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody id="returnItemsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canReconcile): ?>
<div class="modal modal-blur fade" id="conciliacaoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Concilia&ccedil;&atilde;o de Guias</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body py-2 d-flex align-items-center justify-content-between border-bottom">
                <p class="text-muted small mb-0">Resolva diverg&ecirc;ncias do retorno vinculando ao boleto correto ou ignorando com justificativa.</p>
                <button class="btn btn-sm ms-3" type="button" id="refreshDivergencesButton">Atualizar</button>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table" data-sindg-paginated>
                    <thead>
                    <tr>
                        <th>Diverg&ecirc;ncia</th>
                        <th>Pagamento</th>
                        <th>Arquivo</th>
                        <th class="w-1">A&ccedil;&atilde;o</th>
                    </tr>
                    </thead>
                    <tbody id="returnDivergencesBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="modal modal-blur fade" id="boletoDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Detalhes do Boleto</h5>
                    <div class="text-muted small" id="boletoDetailsSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="details-grid" id="boletoDetailsBody"></div>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="batchModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <form class="modal-content" id="batchForm">
                <div class="modal-header">
                    <h5 class="modal-title">Gerar patronal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3" id="batchFormFields">
                        <div class="col-12">
                            <label class="form-label" for="batch_contribution_type_id">Tipo de contribuição</label>
                            <select class="form-select" id="batch_contribution_type_id" required></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="batch_exercise_year">Exercício</label>
                            <select class="form-select" id="batch_exercise_year" required></select>
                            <div class="form-hint" id="batch_exercise_hint">Selecione um tipo para listar exercícios com CCT ativa.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="batch_due_date">Vencimento</label>
                            <input class="form-control" id="batch_due_date" type="date" required>
                            <div class="form-hint" id="batch_due_date_hint">Selecione tipo e exercício ou informe o vencimento.</div>
                        </div>
                        <div class="col-md-3" id="batchInstallmentWrap">
                            <label class="form-label" for="batch_installment_count">Parcelas</label>
                            <select class="form-select" id="batch_installment_count">
                                <option value="1">À vista</option>
                                <option value="2">2x</option>
                                <option value="3">3x</option>
                            </select>
                            <div class="form-hint">O valor da CCT é dividido em partes iguais. O centavo restante fica na última.</div>
                        </div>
                        <div class="col-md-3 d-none" id="batchDueDate2Wrap">
                            <label class="form-label" for="batch_due_date_2">2ª parcela</label>
                            <input class="form-control" id="batch_due_date_2" type="date">
                        </div>
                        <div class="col-md-3 d-none" id="batchDueDate3Wrap">
                            <label class="form-label" for="batch_due_date_3">3ª parcela</label>
                            <input class="form-control" id="batch_due_date_3" type="date">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_accountant_ids">Escritórios</label>
                            <div class="d-flex flex-wrap gap-2 mb-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantSelectAll">Marcar todos</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantExceptOwnWriting">Todos exceto escrita própria</button>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="batchAccountantClear">Limpar</button>
                            </div>
                            <select class="form-select" id="batch_accountant_ids" multiple></select>
                            <div class="form-hint" id="batch_accountant_hint">Deixe vazio para incluir todos os escritórios. Selecione um ou mais para limitar a geração às carteiras escolhidas.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_city_ids">Cidades</label>
                            <select class="form-select" id="batch_city_ids" multiple></select>
                            <div class="form-hint" id="batch_city_hint">Deixe vazio para todas as cidades. São listadas apenas cidades com contribuintes ativos vinculados a tipos de contribuição.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_email_delivery">E-mail para envio (patronal)</label>
                            <select class="form-select" id="batch_email_delivery">
                                <option value="">Todos (com e sem e-mail elegível)</option>
                                <option value="with_email">Somente com e-mail elegível</option>
                                <option value="without_email">Somente sem e-mail elegível (correio)</option>
                            </select>
                            <div class="form-hint">Mesma regra do envio por e-mail (Institucional). Gere um lote para quem recebe por e-mail e outro para quem precisa de correio ou impressão.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_company_ids">Contribuintes</label>
                            <select class="form-select" id="batch_company_ids" multiple></select>
                            <div class="form-hint" id="batch_company_hint">Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado. Com escritórios selecionados, o lote fica limitado às carteiras marcadas.</div>
                        </div>
                    </div>
                    <div id="batchConfirmContent" class="d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn d-none" id="batchBackButton">Voltar</button>
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange" id="saveBatchButton">Verificar</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Preview de contribuintes do lote -->
    <div class="modal modal-blur fade" id="batchPreviewModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Contribuintes do lote</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body" id="batchPreviewBody"></div>
            </div>
        </div>
    </div>

    <!-- Loading de geração em lote -->
    <div class="modal modal-blur fade" id="batchLoadingModal" tabindex="-1" aria-hidden="true"
         data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <div id="batchLoadingMessage" class="fw-medium">Gerando boletos…</div>
                    <div class="text-muted small mt-1">Aguarde a criação do lote. O registro na API abre em outra janela e pode continuar em segundo plano.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal modal-blur fade" id="generationDiagnosticModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
            <form class="modal-content" id="generationDiagnosticForm">
                <div class="modal-header">
                    <h5 class="modal-title">Diagnóstico de geração</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="sindg-filter-grid mb-3">
                        <div>
                            <label class="form-label" for="diagnostic_contribution_type_id">Tipo de contribuição</label>
                            <select class="form-select" id="diagnostic_contribution_type_id" required></select>
                        </div>
                        <div>
                            <label class="form-label" for="diagnostic_exercise_year">
                                Exercício
                                <span id="diagnostic_exercise_hint" class="text-muted" data-bs-toggle="tooltip" aria-label="Selecione um tipo para listar exercícios com CCT ativa." style="cursor:help">ⓘ</span>
                            </label>
                            <select class="form-select" id="diagnostic_exercise_year" required></select>
                        </div>
                        <div>
                            <label class="form-label" for="diagnostic_accountant_id">Escritório</label>
                            <select class="form-select" id="diagnostic_accountant_id"></select>
                        </div>
                        <div>
                            <label class="form-label" for="diagnostic_city_id">Cidade</label>
                            <select class="form-select" id="diagnostic_city_id"></select>
                        </div>
                        <div>
                            <label class="form-label" for="diagnostic_status_filter">Situação</label>
                            <select class="form-select" id="diagnostic_status_filter">
                                <option value="">Todos</option>
                                <option value="generated">Com boleto</option>
                                <option value="api_error">Erro de registro bancário</option>
                                <option value="banking_invalid">Cadastro bancário inválido</option>
                                <option value="missing">Sem boleto</option>
                                <option value="no_rate">Sem valor CCT</option>
                            </select>
                        </div>
                    </div>

                    <div class="row row-cards mb-3" id="generationDiagnosticSummary">
                        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Associados</div><div class="h2 mb-0" data-diagnostic-summary="associated">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Com boleto</div><div class="h2 mb-0" data-diagnostic-summary="generated">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Erro bancário</div><div class="h2 mb-0 text-warning" data-diagnostic-summary="api_error">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Sem boleto</div><div class="h2 mb-0" data-diagnostic-summary="missing">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Cadastro inválido</div><div class="h2 mb-0 text-danger" data-diagnostic-summary="banking_invalid">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="subheader">Sem valor CCT</div><div class="h2 mb-0" data-diagnostic-summary="no_rate">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="subheader">Cobertura</div><div class="h2 mb-0"><span data-diagnostic-summary="coverage_percent">0</span>%</div></div></div></div>
                        <div class="col-sm-6 col-lg-4"><div class="card"><div class="card-body"><div class="subheader">Valor pendente</div><div class="h2 mb-0" data-diagnostic-money="total_value_pending">R$ 0,00</div></div></div></div>
                    </div>

                    <div class="alert alert-info">
                        O diagnóstico não gera boletos. Ele compara contribuintes ativos vinculados ao tipo com boletos já existentes no exercício e com a CCT aplicável.
                    </div>

                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table" id="generationDiagnosticTable" data-page-size="50" data-sindg-sort="false">
                            <thead>
                            <tr>
                                <th>Contribuinte</th>
                                <th>Escritório</th>
                                <th>Cidade/Base</th>
                                <th>Porte</th>
                                <th>Situação</th>
                                <th>Valor</th>
                                <th>Motivo</th>
                            </tr>
                            </thead>
                            <tbody id="generationDiagnosticBody">
                                <tr><td colspan="7" class="text-muted">Informe tipo e exercício para carregar o diagnóstico.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-orange" id="loadGenerationDiagnosticButton">Carregar diagnóstico</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal modal-blur fade" id="statusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="statusForm">
                <div class="modal-header">
                    <h5 class="modal-title">Alterar status do boleto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="status_boleto_id">
                    <input type="hidden" id="status_value">
                    <label class="form-label" for="status_notes">Justificativa</label>
                    <textarea class="form-control" id="status_notes" rows="3" required></textarea>
                    <div class="form-hint" id="status_hint">Informe apenas o motivo operacional da alteração de status.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal modal-blur fade" id="cancelBatchModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="cancelBatchForm">
                <div class="modal-header">
                    <h5 class="modal-title">Cancelar lote filtrado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        O cancelamento em lote usa os filtros atuais de exercício, tipo e contribuinte. Boletos pagos, parciais, registrados por API ou remetidos ao banco serão ignorados.
                    </div>
                    <label class="form-label" for="cancel_batch_reason">Justificativa</label>
                    <textarea class="form-control" id="cancel_batch_reason" rows="3" required></textarea>
                    <div class="form-hint">Use uma justificativa objetiva. Não informe dados pessoais sensíveis.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Voltar</button>
                    <button type="submit" class="btn btn-outline-danger">Cancelar boletos elegíveis</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canManage && $canRemittance): ?>
    <div class="modal modal-blur fade" id="deleteGuiasBatchModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
            <form class="modal-content" id="deleteGuiasBatchForm">
                <div class="modal-header">
                    <h5 class="modal-title">Deletar guias filtradas</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div id="deleteGuiasBatchLoading" class="text-muted">Consultando o filtro em todas as páginas...</div>
                    <div id="deleteGuiasBatchBody" class="d-none">
                        <p class="mb-2" id="deleteGuiasBatchCount"></p>
                        <div class="mb-3">
                            <div class="fw-semibold">Filtros ativos</div>
                            <ul class="mb-0" id="deleteGuiasBatchFilters"></ul>
                        </div>
                        <div class="mb-3">
                            <div class="fw-semibold">Arquivos .REM que serão removidos</div>
                            <ul class="mb-0" id="deleteGuiasBatchRemittances"></ul>
                        </div>
                        <div class="alert alert-warning">
                            A remessa local será desfeita, a faixa ficará liberada para gerar de novo o mesmo contribuinte, tipo e exercício, e o SindG não cancela título já transmitido no SITCS.
                        </div>
                        <div id="deleteGuiasBatchBlocks" class="d-none">
                            <div class="alert alert-danger">Há guias bloqueadas. Nada será apagado.</div>
                            <ul class="mb-0" id="deleteGuiasBatchBlockList"></ul>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Voltar</button>
                    <button type="submit" class="btn btn-outline-danger" id="deleteGuiasBatchConfirm" disabled>Apagar guias do filtro</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="editDueDateModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="editDueDateForm">
                <div class="modal-header">
                    <h5 class="modal-title">Alterar vencimento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="edit_due_date_boleto_id">
                    <p class="text-muted small mb-3" id="edit_due_date_context"></p>
                    <label class="form-label" for="edit_due_date_new_value">Nova data de vencimento</label>
                    <input class="form-control" id="edit_due_date_new_value" type="date" required>
                    <div class="form-hint">A alteração é enviada ao banco via API e, em caso de sucesso, atualiza o vencimento local.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Alterar vencimento</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canVoidPayment): ?>
    <div class="modal modal-blur fade" id="paymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="paymentForm">
                <div class="modal-header">
                    <h5 class="modal-title">Baixa manual</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="payment_boleto_id">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="paid_at">Data de pagamento</label>
                            <input class="form-control" id="paid_at" type="date" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="amount_paid">Valor pago</label>
                            <input class="form-control" id="amount_paid" type="number" step="0.01" min="0.01" required>
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info mb-0" id="paymentChargePreview">Informe a data para calcular o total devido.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Modo de baixa</label>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-selectgroup-item w-100">
                                        <input type="radio" name="payment_mode" id="payment_mode_updated" value="updated" class="form-selectgroup-input" checked>
                                        <span class="form-selectgroup-label d-flex flex-column align-items-start">
                                            <span class="fw-semibold">Atualizado</span>
                                            <span class="text-muted small">Usa o total calculado na data.</span>
                                        </span>
                                    </label>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-selectgroup-item w-100">
                                        <input type="radio" name="payment_mode" id="payment_mode_settle" value="settle" class="form-selectgroup-input">
                                        <span class="form-selectgroup-label d-flex flex-column align-items-start">
                                            <span class="fw-semibold">Sem correções / acordo</span>
                                            <span class="text-muted small">Quita pelo valor informado.</span>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <input class="d-none" id="payment_settle_as_paid" type="checkbox" aria-hidden="true" tabindex="-1">
                            <div class="form-hint">Use "Sem correções / acordo" para pagamento via chave Pix, legado ou autorização interna em que o saldo deve ser encerrado mesmo abaixo do total recalculado.</div>
                        </div>
                        <div class="col-12 d-none" id="paymentCancelBankWrapper">
                            <div class="alert alert-warning mb-0">
                                <label class="form-check mb-1">
                                    <input class="form-check-input" id="payment_cancel_bank_after_manual" type="checkbox" checked>
                                    <span class="form-check-label fw-semibold">Cancelar boleto no banco ao registrar esta baixa</span>
                                </label>
                                <div class="small">
                                    Recomendado para boleto registrado via API ainda em aberto, quando o pagamento foi feito por fora, para evitar cobrança duplicada.
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="payment_notes">Justificativa</label>
                            <textarea class="form-control" id="payment_notes" rows="3" required></textarea>
                            <div class="form-hint">Use referência operacional da baixa. Evite dados pessoais sensíveis ou dados bancários além do necessário.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Registrar baixa</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canVoidPayment): ?>
    <div class="modal modal-blur fade" id="voidPaymentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="voidPaymentForm">
                <div class="modal-header">
                    <h5 class="modal-title">Desconsiderar boleto baixado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="void_boleto_id">
                    <p class="text-muted small mb-3" id="void_boleto_context"></p>
                    <div class="alert alert-warning">
                        O boleto não será excluído. Ele ficará marcado como desconsiderado, sairá dos totais de arrecadação e permanecerá no histórico para auditoria.
                    </div>
                    <label class="form-label" for="void_reason">Justificativa</label>
                    <textarea class="form-control" id="void_reason" rows="3" required placeholder="Ex.: baixa duplicada importada no retorno bancário"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Desconsiderar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canPayment): ?>
    <div class="modal modal-blur fade" id="restoreVoidedModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="modal-content" id="restoreVoidedForm">
                <div class="modal-header">
                    <h5 class="modal-title">Restaurar boleto desconsiderado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="restore_voided_boleto_id">
                    <p class="text-muted small mb-0" id="restore_voided_context"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">Restaurar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="modal modal-blur fade" id="secondCopyModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" id="secondCopyForm">
            <div class="modal-header">
                <h5 class="modal-title">Segunda via</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="second_copy_boleto_id">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="second_copy_reference_date">Data de referência</label>
                        <input class="form-control" id="second_copy_reference_date" type="date" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Total atualizado</label>
                        <div class="form-control-plaintext fw-semibold" id="secondCopyTotal">-</div>
                    </div>
                    <div class="col-12">
                        <div class="card bg-muted-lt">
                            <div class="card-body">
                                <div class="row g-2">
                                    <div class="col-6">
                                        <div class="text-muted small">Base</div>
                                        <div id="secondCopyBase">-</div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted small">Multa</div>
                                        <div id="secondCopyFine">-</div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted small">Juros</div>
                                        <div id="secondCopyInterest">-</div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted small">Dias em atraso</div>
                                        <div id="secondCopyDays">-</div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted small">Valor pago</div>
                                        <div id="secondCopyPaid">-</div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-muted small">Saldo para quitação</div>
                                        <div id="secondCopyBalance">-</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-hint">Preview consultivo: os encargos não são gravados no boleto até baixa ou retorno bancário.</div>
                    </div>
                    <div class="col-12 d-none" id="secondCopyPixBox">
                        <label class="form-label">Pix copia-e-cola</label>
                        <div class="input-group">
                            <input class="form-control" id="secondCopyPixCopyPaste" readonly>
                            <button class="btn" type="button" id="secondCopyPixCopyButton">Copiar</button>
                        </div>
                        <div class="form-hint">Disponível apenas quando o banco retornar Bolepix para este boleto.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-orange">Abrir impressão</button>
            </div>
        </form>
    </div>
</div>

<?php if ($canManage && $hasCnab): ?>
<div class="modal modal-blur fade" id="sitcsHomologationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" id="sitcsHomologationForm">
            <div class="modal-header">
                <h5 class="modal-title">Homologação Caixa (amostra GRCSU)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="sitcs_homologation_boleto_id">
                <div class="alert alert-warning py-2 mb-3">
                    Gera impressão com <strong>nosso número</strong> e <strong>código de barras SIGCB</strong> que você informar.
                    Nada é gravado no banco nem na guia — título <strong>não fica registrado</strong> na Caixa (amostra para levar na agência).
                </div>
                <div class="mb-3">
                    <label class="form-label" for="sitcs_homologation_company">Contribuinte</label>
                    <div class="form-control-plaintext fw-semibold" id="sitcs_homologation_company">—</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="sitcs_homologation_nosso_numero">Nosso número (homologação)</label>
                    <input class="form-control" id="sitcs_homologation_nosso_numero" type="text" inputmode="numeric" maxlength="15"
                           placeholder="Ex.: sequencial de teste" required>
                    <div class="form-hint" id="sitcs_homologation_nosso_hint">
                        Número sequencial de teste (máx. 15 dígitos). O 4º campo da linha digitável (DV geral) depende do cálculo SIGCB — não coincide com o dígito do nosso número.
                        Para levar na agência um jogo com cada DV geral possível (<strong>1 a 9</strong> no SIGCB), use <strong>Kit DV 1–9</strong> (9 guias).
                        <span class="d-none" id="sitcs_homologation_nosso_hint_last"></span>
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label" for="sitcs_homologation_reference_date">Data de referência (encargos)</label>
                    <input class="form-control" id="sitcs_homologation_reference_date" type="date" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-outline-warning" id="sitcs_homologation_dv_suite_btn"
                        title="Gera 9 páginas: uma amostra para cada DV geral (1–9) do código de barras SIGCB">Kit DV 1–9 (9 guias)</button>
                <button type="submit" class="btn btn-orange">Abrir amostra para impressão</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canRemittance): ?>
<div class="modal modal-blur fade" id="remittanceConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Confirmar geração de remessa</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <div class="text-center py-4" id="remittanceConfirmLoading">Carregando guias elegíveis...</div>
                <div class="table-responsive d-none" id="remittanceConfirmTableWrap">
                    <table class="table table-vcenter card-table" id="eligibleRemittanceTable" data-page-size="50" data-sindg-sort="false">
                        <thead>
                        <tr>
                            <th>Contribuinte</th>
                            <th>Vencimento</th>
                            <th>Valor</th>
                        </tr>
                        </thead>
                        <tbody id="eligibleRemittanceBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <div class="me-auto text-muted small" id="remittanceConfirmSummary"></div>
                <button type="button" class="btn btn-link" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-orange" id="confirmGenerateRemittanceButton" disabled>Gerar remessa</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canReconcile): ?>
    <div class="modal modal-blur fade" id="reconcileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <form class="modal-content" id="reconcileForm">
                <div class="modal-header">
                    <h5 class="modal-title">Conciliar divergência CNAB</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="reconcile_item_id">
                    <div class="alert alert-info">
                        <div id="reconcileItemSummary">Carregando item...</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="reconcile_action">Ação</label>
                            <select class="form-select" id="reconcile_action" required>
                                <option value="apply_payment">Vincular e aplicar baixa</option>
                                <option value="ignore">Ignorar divergência</option>
                            </select>
                        </div>
                        <div class="col-md-8" id="reconcileCandidateWrap">
                            <label class="form-label" for="reconcile_boleto_id">Boleto candidato</label>
                            <select class="form-select" id="reconcile_boleto_id"></select>
                            <div class="form-hint">Só aparecem boletos em aberto ou parciais da mesma conta bancária.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="reconcile_reason">Justificativa</label>
                            <textarea class="form-control" id="reconcile_reason" rows="3" required></textarea>
                            <div class="form-hint">Registre o motivo da resolução. Não inclua dados pessoais sensíveis ou documentos de terceiros sem necessidade.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Salvar conciliação</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="modal modal-blur fade" id="printBatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Impressão em lotes</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info py-2" id="printBatchPlanInfo">Carregando plano...</div>
                <div class="alert alert-warning d-none py-2" id="printBatchPlanCap"></div>
                <table class="table table-sm table-vcenter d-none" id="printBatchPlanTable">
                    <thead>
                    <tr>
                        <th>Lote</th>
                        <th>Escritório</th>
                        <th>Boletos</th>
                        <th>Situação</th>
                        <th class="w-1"></th>
                    </tr>
                    </thead>
                    <tbody id="printBatchPlanRows"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline-secondary" type="button" id="printBatchClearMarksBtn" disabled>Limpar marcações</button>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<?php if ($canEmail): ?>
<div class="modal modal-blur fade" id="emailBatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <form class="modal-content" id="emailBatchForm">
            <div class="modal-header">
                <h5 class="modal-title">Enviar lote de boletos por e-mail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" id="emailBatchInfo">Carregando...</div>
                <div class="alert alert-light border">
                    O envio em lote de boletos é executado imediatamente para boletos em aberto/parciais dos filtros atuais, respeitando o limite configurado em Institucional > E-mail e SMTP. Para volumes maiores, refine os filtros e envie em etapas. O provedor SMTP pode ter limites próprios por hora/dia.
                </div>
                <div class="alert alert-warning d-none" id="emailBatchConsolidateWrap">
                    <label class="form-check mb-1">
                        <input class="form-check-input" id="emailBatch_consolidate_by_accountant" type="checkbox">
                        <span class="form-check-label">Consolidar boletos por escritório quando possível</span>
                    </label>
                    <div class="small">
                        Quando marcado, boletos destinados ao mesmo e-mail de escritório são enviados em um único e-mail com uma tabela de links públicos individuais. Cópias para contribuintes continuam individuais.
                    </div>
                </div>
                <div class="alert alert-success d-none" id="emailBatchGroupedPdfWrap">
                    <strong>Agrupar boletos ao escritório</strong> (Institucional → Template de e-mail de boleto).
                    O escritório recebe <strong>um link por pacote</strong> (até 100 boletos) com todas as segundas vias na mesma página do navegador — mesma qualidade do link individual. Acima de 100 boletos, o assunto pode trazer 1/2, 2/2, etc. Cópias ao contribuinte continuam com link individual.
                </div>
                <div id="emailBatchDispatchPlanWrap" class="d-none mb-3">
                    <div class="subheader mb-2">Lotes por escritório (até 100 boletos cada)</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-vcenter mb-0" id="emailBatchDispatchPlanTable">
                            <thead>
                            <tr>
                                <th>Lote</th>
                                <th>Escritório</th>
                                <th>Boletos</th>
                            </tr>
                            </thead>
                            <tbody id="emailBatchDispatchPlanRows"></tbody>
                        </table>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="card card-sm">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between gap-3">
                                    <div>
                                        <div class="subheader">Boletos que serão enviados</div>
                                        <div class="h2 mb-0" id="emailBatchSendableCount">0</div>
                                        <div class="text-muted small" id="emailBatchRecipientCount">0 destinatários</div>
                                    </div>
                                    <button class="btn btn-outline-primary btn-sm" type="button" id="emailBatchSendableDetailsBtn" disabled>Ver detalhes</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card card-sm">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between gap-3">
                                    <div>
                                        <div class="subheader">Ignorados</div>
                                        <div class="h2 mb-0" id="emailBatchIgnoredCount">0</div>
                                        <div class="text-muted small">Sem e-mail válido ou fora da regra</div>
                                    </div>
                                    <button class="btn btn-outline-secondary btn-sm" type="button" id="emailBatchIgnoredDetailsBtn" disabled>Ver motivos</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-12" id="emailBatchTemplateHint"></div>
                    <div class="col-12">
                        <label class="form-label" for="emailBatch_subject" id="emailBatchSubjectLabel">Assunto</label>
                        <input type="text" class="form-control" id="emailBatch_subject">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="emailBatch_message">Mensagem</label>
                        <textarea class="form-control" id="emailBatch_message" rows="3" placeholder="Opcional. Preencha só se quiser a mesma mensagem em todo o lote."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="emailBatchSubmitBtn">Enviar lote</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="emailBatchDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailBatchDetailsTitle">Detalhes do lote</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive" style="max-height: 560px;">
                    <table class="table table-sm table-vcenter" id="emailBatchDetailsTable" data-page-size="10" data-sindg-sort="false">
                        <thead id="emailBatchDetailsHead"></thead>
                        <tbody id="emailBatchDetailsRows"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Histórico de e-mails de boletos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small mb-3" id="emailHistoryHelp">
                    Envios agrupados (link ao escritório) aparecem em <strong>uma linha</strong>, com a lista de boletos no menu expansível. Envios individuais continuam uma linha por boleto. O agrupamento vale só para as linhas da página e dos filtros atuais.
                </div>
                <div class="sindg-filter-grid mb-3">
                    <div>
                        <label class="form-label" for="emailHistoryAccountant">Escritório</label>
                        <select class="form-select" id="emailHistoryAccountant"></select>
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryCompany">Contribuinte</label>
                        <select class="form-select" id="emailHistoryCompany"></select>
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryDateFrom">De</label>
                        <input class="form-control" id="emailHistoryDateFrom" type="date">
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryDateTo">Até</label>
                        <input class="form-control" id="emailHistoryDateTo" type="date">
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryStatus">Status</label>
                        <select class="form-select" id="emailHistoryStatus" data-native-select="1" data-searchable="0">
                            <option value="">Todos</option>
                            <option value="sent">Enviado</option>
                            <option value="failed">Falhou</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryYear">Exercício</label>
                        <select class="form-select" id="emailHistoryYear"></select>
                    </div>
                    <div>
                        <label class="form-label" for="emailHistoryType">Tipo de contribuição</label>
                        <select class="form-select" id="emailHistoryType"></select>
                    </div>
                    <div class="btn-list">
                        <button class="btn" type="button" id="emailHistoryFilterButton">Filtrar</button>
                        <button class="btn" type="button" id="emailHistoryClearButton">Limpar</button>
                        <button class="btn btn-primary d-none" type="button" id="emailHistoryRetryAllButton">Reenviar todos</button>
                        <button class="btn btn-outline-primary" type="button" id="emailHistoryPrintButton">Imprimir relatório</button>
                    </div>
                </div>
                <div class="table-responsive" style="max-height: 420px;">
                    <table class="table table-sm" id="emailHistoryTable" data-sindg-sort="false" data-page-size="50">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Boleto</th>
                                <th>Contribuinte</th>
                                <th>Escritório</th>
                                <th>Destinatário</th>
                                <th>Assunto</th>
                                <th>Envio</th>
                                <th>Status</th>
                                <th>Erro</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="emailHistoryRows">
                            <tr><td colspan="10" class="text-muted">Carregando histórico...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailBoletoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <form class="modal-content" id="emailBoletoForm">
            <div class="modal-header">
                <h5 class="modal-title">Enviar boleto por e-mail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="emailBoleto_id">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="emailBoleto_to_email">Destinatário <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" id="emailBoleto_to_email" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="emailBoleto_to_name">Nome do destinatário</label>
                        <input type="text" class="form-control" id="emailBoleto_to_name">
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border mb-0 d-none" id="emailBoletoTemplateHint"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="emailBoleto_subject">Assunto <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="emailBoleto_subject" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="emailBoleto_message">Mensagem adicional</label>
                        <textarea class="form-control" id="emailBoleto_message" rows="3" placeholder="Texto opcional que aparecerá no corpo do e-mail antes das informações do boleto."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange" id="emailBoletoSubmitBtn">Enviar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    const canManageBoletos = <?= $canManage ? 'true' : 'false' ?>;
    const canPaymentBoletos = <?= $canPayment ? 'true' : 'false' ?>;
    const canVoidPaymentBoletos = <?= $canVoidPayment ? 'true' : 'false' ?>;
    const canRemittanceBoletos = <?= $canRemittance ? 'true' : 'false' ?>;
    const canReturnBoletos = <?= $canReturn ? 'true' : 'false' ?>;
    const canReconcileBoletos = <?= $canReconcile ? 'true' : 'false' ?>;
    const canInstructionBoletos = <?= $canInstructions ? 'true' : 'false' ?>;
    const canEmailBoletos = <?= $canEmail ? 'true' : 'false' ?>;
    const canSecondCopyBoletos = <?= $canSecondCopy ? 'true' : 'false' ?>;
    const boletoEmailDefaults = <?= json_encode($boletoEmailDefaults ?? ['default_subject' => 'Boleto de Contribuição — Vcto {vencimento}', 'intro_text' => null], JSON_UNESCAPED_UNICODE) ?>;
    const shiftDueDateToBusinessDay = <?= !empty($shiftDueDateToBusinessDay) ? 'true' : 'false' ?>;
    const boletosTableBody = document.getElementById('boletosTableBody');
    const boletoFormData = {
        companies: [],
        accountants: [],
        contribution_types: [],
        contribution_type_years: {},
        contribution_type_standard_due_dates: {},
    };
    let boletos = [];
    let boletosPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let boletosTablePager = null;
    let guias = [];
    let guiasPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let guiasTablePager = null;
    let eligibleRemittanceBoletos = [];
    let ineligibleRemittanceBoletos = [];
    let eligibleRemittancePagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let eligibleRemittancePager = null;
    let remittanceAccounts = [];
    let selectedRemittanceId = null;
    let returnFiles = [];
    let returnDivergences = [];
    let eligibleInstructionBoletos = [];
    let eligibleInstructionPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let eligibleInstructionPager = null;
    let batchModal = null;
    let batchConfirming = false;
    let batchPendingPayload = null;
    let batchDiagnosticRows = [];
    let batchDiagnosticType = {};
    let generationDiagnosticModal = null;
    let generationDiagnosticPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let generationDiagnosticPager = null;
    let boletoDetailsModal = null;
    let paymentModal = null;
    let paymentAmountTouched = false;
    let paymentPreviewData = null;
    let currentPaymentItem = null;
    let voidPaymentModal = null;
    let restoreVoidedModal = null;
    let statusModal = null;
    let secondCopyModal = null;
    let sitcsHomologationModal = null;
    let reconcileModal = null;
    let editDueDateModal = null;
    let cancelBatchModal = null;
    let deleteGuiasBatchModal = null;
    let deleteGuiasSnapshot = null;
    let deleteGuiasExpectedTotal = null;
    let emailBoletoModal = null;
    let emailBatchModal = null;
    let emailBatchDetailsModal = null;
    let emailHistoryModal = null;
    let emailHistoryPager = null;
    let emailHistoryPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    const emailHistoryColspan = 10;
    let emailBatchSendablePreview = [];
    let emailBatchIgnoredPreview = [];

    function runWithLoading(action, message, options = {}) {
        if (window.SindGLoading) {
            return window.SindGLoading.withOverlay(action, message, options);
        }

        return Promise.resolve(typeof action === 'function' ? action() : action);
    }

    function runButtonLoading(button, action, message, options = {}) {
        const task = () => runWithLoading(action, message, options);
        if (window.SindGLoading && button) {
            return window.SindGLoading.withButton(button, task);
        }

        return task();
    }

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
        return new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(Number(value || 0));
    }

    function dateLabel(value) {
        if (!value) {
            return '-';
        }

        return value.split('-').reverse().join('/');
    }

    function renderBoletoEmailTemplate(text, item, toName = '') {
        const vars = {
            contribuinte: toName || item.razao_social || '',
            cnpj: item.cnpj || '',
            protocolo: item.protocol || '',
            vencimento: item.due_date ? dateLabel(item.due_date) : '',
            valor: money(item.amount_original || 0),
            exercicio: item.exercise_year || '',
            tipo_contribuicao: item.contribution_type_description || '',
        };

        return String(text || '').replace(/\{([a-z_]+)\}/g, (match, key) => {
            return Object.prototype.hasOwnProperty.call(vars, key) ? vars[key] : match;
        });
    }

    function bankErrorMessage(payload, fallback) {
        const error = payload?.data?.bank_error;
        let message = payload?.message || fallback || 'Operação bancária não concluída.';
        if (error?.bank_code) {
            message += ` Código do banco: ${error.bank_code}.`;
        }
        if (error?.action_hint) {
            message += ` ${error.action_hint}`;
        }
        return message;
    }

    function statusBadge(status) {
        const map = {
            open: '<span class="badge bg-yellow-lt">Em aberto</span>',
            paid: '<span class="badge bg-green-lt">Pago</span>',
            partial: '<span class="badge bg-orange-lt">Parcial</span>',
            cancelled: '<span class="badge bg-red-lt">Cancelado</span>',
            voided: '<span class="badge bg-secondary-lt">Desconsiderado</span>',
        };

        return map[status] || escapeHtml(status);
    }

    function generationDiagnosticBadge(status) {
        const map = {
            generated:  '<span class="badge bg-green-lt">Com boleto</span>',
            api_error:  '<span class="badge bg-orange-lt text-orange">Erro bancário</span>',
            banking_invalid: '<span class="badge bg-red-lt">Cadastro inválido</span>',
            missing:    '<span class="badge bg-yellow-lt">Sem boleto</span>',
            no_rate:    '<span class="badge bg-red-lt">Sem valor CCT</span>',
        };

        return map[status] || escapeHtml(status || '-');
    }

    function paymentSourceLabel(source) {
        const map = { manual: 'Manual', bank_return: 'Retorno', bank_instruction: 'Instrução', bank_api: 'API bancária' };
        return map[source] || '-';
    }

    function canVoidManualPayment(item) {
        return canVoidPaymentBoletos
            && ['paid', 'partial'].includes(item?.status)
            && String(item?.payment_source || '') === 'manual';
    }

    function isApiRegistered(item) {
        return Number(item?.is_api_registered || 0) === 1 || item?.bank_registration_method === 'api';
    }

    function isSitcsGuide(item) {
        return String(item?.bank_registration_method || '') === 'caixa_sitcs'
            || String(item?.bank_code_febraban || '').padStart(3, '0') === '104'
            || Number(item?.sitcs_net_credit_amount || 0) > 0
            || Number(item?.sitcs_distribution_amount || 0) > 0;
    }

    function sitcsPendingRemittanceMessage(item, remittance) {
        if (String(item?.nosso_numero || '').trim() !== '') {
            return '';
        }

        const batch = item?.sitcs_pending_remittance_batch ?? remittance?.batch_number;
        const at = item?.sitcs_pending_remittance_at ?? remittance?.created_at;
        const awaiting = Number(item?.awaiting_sitcs_confirmation || 0) === 1
            || (Number(batch || 0) > 0 && String(item?.bank_registration_method || '') === 'caixa_sitcs');

        if (!awaiting || !batch) {
            return '';
        }

        const day = at ? dateLabel(String(at).slice(0, 10)) : '—';
        return `A remessa feita no dia ${day}, Remessa ${batch}, ainda não foi confirmada ou enviada ao banco.`;
    }

    function sitcsPendingRemittanceHintHtml(item, remittance) {
        const message = sitcsPendingRemittanceMessage(item, remittance);
        if (!message) {
            return '';
        }

        return `<div class="text-warning small mt-1" title="${escapeHtml(message)}">${escapeHtml(message)}</div>`;
    }

    function remittanceItemStatusLabel(item) {
        if (Number(item?.awaiting_sitcs_confirmation || 0) === 1 && String(item?.item_status || '') === 'registered') {
            return 'Enviado na remessa';
        }

        return item?.item_status || '-';
    }

    function typeLabel(item) {
        return item.description;
    }

    function companyLabel(item) {
        return `${item.razao_social} (${item.cnpj})`;
    }

    function accountantLabel(item) {
        const doc = item.document || item.cnpj || '';
        return `${item.name || '-'}${doc ? ` (${doc})` : ''}`;
    }

    function cityLabel(item) {
        const name = item.name || '-';
        const uf = item.uf ? `/${item.uf}` : '';
        return `${name}${uf}`;
    }

    function normalizeAccountantName(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function isOwnWritingAccountant(item) {
        return /escrita\s*propria/.test(normalizeAccountantName(item?.name));
    }

    function batchAccountantIdsSelected() {
        const select = document.getElementById('batch_accountant_ids');
        return select ? selectedValues(select) : [];
    }

    function batchCityIdsSelected() {
        const select = document.getElementById('batch_city_ids');
        return select ? selectedValues(select) : [];
    }

    function appendAccountantIdsToSearchParams(params, accountantIds) {
        (accountantIds || []).forEach((id) => params.append('accountant_ids[]', String(id)));
    }

    function appendCityIdsToSearchParams(params, cityIds) {
        (cityIds || []).forEach((id) => params.append('city_ids[]', String(id)));
    }

    function companiesForAccountants(accountantIds) {
        const ids = (accountantIds || []).map(Number).filter(Boolean);
        if (ids.length === 0) {
            return boletoFormData.companies || [];
        }

        const allowed = new Set(ids);
        return (boletoFormData.companies || []).filter((item) => allowed.has(Number(item.accountant_id || 0)));
    }

    function companiesForBatchSelection(accountantIds, cityIds) {
        let list = companiesForAccountants(accountantIds);
        const cities = (cityIds || []).map(Number).filter(Boolean);
        if (cities.length === 0) {
            return list;
        }
        const allowedCities = new Set(cities);
        return list.filter((item) => allowedCities.has(Number(item.city_id || 0)));
    }

    function setBatchAccountantSelection(accountantIds) {
        const select = document.getElementById('batch_accountant_ids');
        if (!select) {
            return;
        }

        const selected = new Set((accountantIds || []).map(String));
        Array.from(select.options).forEach((option) => {
            option.selected = selected.has(option.value);
        });
        window.SindGSearchableSelect?.refreshAll();
        refreshBatchCompanies();
    }

    function yearsForContributionType(typeId) {
        return (boletoFormData.contribution_type_years || {})[String(typeId || '')] || [];
    }

    function standardDueDateForContribution(typeId, exerciseYear) {
        const byType = (boletoFormData.contribution_type_standard_due_dates || {})[String(typeId || '')] || {};
        return byType[String(exerciseYear || '')] || '';
    }

    let batchDueDateUserEdited = false;

    function refreshBatchDueDatePrefill(force = false) {
        const typeId = document.getElementById('batch_contribution_type_id')?.value || '';
        const year = document.getElementById('batch_exercise_year')?.value || '';
        const input = document.getElementById('batch_due_date');
        const hint = document.getElementById('batch_due_date_hint');
        if (!input) {
            return;
        }
        if (!force && batchDueDateUserEdited && input.value) {
            return;
        }
        const suggested = standardDueDateForContribution(typeId, year);
        if (suggested) {
            input.value = suggested;
            batchDueDateUserEdited = false;
            if (hint) {
                hint.textContent = 'Preenchido com o vencimento padrão da CCT; você pode alterar.';
            }
            return;
        }
        if (hint) {
            hint.textContent = typeId && year
                ? 'A CCT não tem vencimento padrão cadastrado; informe a data.'
                : 'Selecione tipo e exercício ou informe o vencimento.';
        }
    }

    function syncBatchInstallmentFields() {
        const allow = document.getElementById('batchForm')?.dataset.allowInstallments === '1';
        const count = allow ? Number(document.getElementById('batch_installment_count')?.value || 1) : 1;
        document.getElementById('batchInstallmentWrap')?.classList.toggle('d-none', !allow);
        document.getElementById('batchDueDate2Wrap')?.classList.toggle('d-none', !(allow && count >= 2));
        document.getElementById('batchDueDate3Wrap')?.classList.toggle('d-none', !(allow && count >= 3));
        const label = document.querySelector('label[for="batch_due_date"]');
        if (label) {
            label.textContent = allow && count > 1 ? '1ª parcela' : 'Vencimento';
        }
    }

    function batchInstallmentSchedule(payload) {
        if (document.getElementById('batchForm')?.dataset.allowInstallments !== '1') {
            payload.installment_count = 1;
            return payload;
        }
        const count = Number(document.getElementById('batch_installment_count')?.value || 1);
        payload.installment_count = count;
        if (count <= 1) {
            return payload;
        }
        const dates = [
            payload.due_date,
            document.getElementById('batch_due_date_2')?.value || '',
        ];
        if (count === 3) {
            dates.push(document.getElementById('batch_due_date_3')?.value || '');
        }
        if (dates.some((date) => !date)) {
            showToast('Informe a data de cada parcela.');
            return null;
        }
        for (let index = 1; index < dates.length; index++) {
            if (dates[index] <= dates[index - 1]) {
                showToast('As datas das parcelas devem ser distintas e em ordem crescente.');
                return null;
            }
        }
        payload.due_dates = dates;
        return payload;
    }

    function splitInstallmentAmounts(total, count) {
        const cents = Math.round(Number(total || 0) * 100);
        const parts = Math.min(3, Math.max(1, Number(count || 1)));
        const base = Math.floor(cents / parts);
        const amounts = [];
        let allocated = 0;
        for (let index = 1; index < parts; index++) {
            amounts.push(base / 100);
            allocated += base;
        }
        amounts.push((cents - allocated) / 100);
        return amounts;
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function normalizeDocument(value) {
        return String(value || '').replace(/[^A-Z0-9]/gi, '').toUpperCase();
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

    function bankFeeDetailHtml(item) {
        const total = Number(item.bank_fee || 0);
        if (total <= 0) {
            return '';
        }

        const breakdown = Array.isArray(item.bank_fee_breakdown) ? item.bank_fee_breakdown : [];
        if (breakdown.length === 0) {
            return detailItem('Tarifa bancária', money(total));
        }

        const lines = breakdown.map((entry) => {
            const label = escapeHtml(entry?.descricao || 'Tarifa bancária');
            const value = money(entry?.valor || 0);
            const date = entry?.data ? ` (${dateLabel(entry.data)})` : '';
            return `<div class="text-muted small">↳ ${label} — ${value}${date}</div>`;
        }).join('');

        return detailHtml('Tarifa bancária', `${money(total)}${lines}`);
    }

    function boletoRateRangeLabel(item) {
        if (item.rate_range_start === null || item.rate_range_start === undefined || item.rate_range_start === '') {
            return '-';
        }
        const end = item.rate_range_end === null || item.rate_range_end === undefined || item.rate_range_end === ''
            ? 'Sem teto'
            : money(item.rate_range_end);
        return `${money(item.rate_range_start)} — ${end}`;
    }

    function boletoRateAliquotLabel(item) {
        if (item.rate_aliquot === null || item.rate_aliquot === undefined || item.rate_aliquot === '') {
            return '-';
        }
        const pct = Number(item.rate_aliquot) * 100;
        if (!Number.isFinite(pct) || pct === 0) {
            return '-';
        }
        return pct.toLocaleString('pt-BR', { maximumFractionDigits: 6 }) + '%';
    }

    function openBoletoDetails(item) {
        if (!boletoDetailsModal || !item) {
            return;
        }

        const baseAmount = Number(item.amount_original || 0);
        const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : baseAmount;
        const charges = Number(item.fine_amount || 0) + Number(item.interest_amount || 0);
        const sitcsGuide = isSitcsGuide(item);
        const pixInfo = item.pix_copy_paste || item.pix_qr_code || item.pix_txid
            ? `${escapeHtml(item.pix_status || '-')}${item.pix_end_to_end_id ? `<div class="text-muted small">E2E ${escapeHtml(item.pix_end_to_end_id)}</div>` : ''}`
            : 'Sem Pix vinculado';

        document.getElementById('boletoDetailsSubtitle').innerHTML = `${escapeHtml(item.razao_social)} | ${documentInline(item.cnpj, 'CNPJ')}`;
        const sitcsPendingMessage = sitcsPendingRemittanceMessage(item);

        document.getElementById('boletoDetailsBody').innerHTML = [
            detailItem('Protocolo', item.protocol),
            detailItem('Nosso número', item.nosso_numero),
            sitcsPendingMessage ? detailHtml('Registro SITCS', `<span class="text-warning">${escapeHtml(sitcsPendingMessage)}</span>`) : '',
            detailItem('Tipo de contribuição', item.contribution_type_description),
            detailItem('Versão da tabela CCT', item.rate_version),
            detailItem('Faixa da tabela CCT', boletoRateRangeLabel(item)),
            detailItem('Alíquota da faixa', boletoRateAliquotLabel(item)),
            detailItem('Exercício', item.exercise_year),
            detailHtml('Status', statusBadge(item.status)),
            detailItem('Vencimento', dateLabel(item.due_date)),
            Number(item.installment_count || 1) > 1 ? detailItem('Parcela', `${Number(item.installment_number || 1)}/${Number(item.installment_count)}`) : '',
            detailItem('Valor original', money(baseAmount)),
            detailItem('Multa + juros', charges > 0 ? `${money(charges)} (${Number(item.days_late || 0)} dias de atraso)` : '-'),
            detailItem('Total devido', money(totalDue)),
            detailItem('Pago em', item.paid_at ? dateLabel(item.paid_at) : '-'),
            detailItem('Valor pago', item.amount_paid ? money(item.amount_paid) : '-'),
            bankFeeDetailHtml(item),
            sitcsGuide ? detailItem('Valor do sindicato', money(item.sitcs_net_credit_amount || 0)) : '',
            sitcsGuide ? detailItem('Repasse SITCS', money(item.sitcs_distribution_amount || 0)) : '',
            detailItem('Fonte do pagamento', paymentSourceLabel(item.payment_source)),
            detailItem('Observações do pagamento', item.payment_notes),
            item.status === 'voided' ? detailItem('Desconsiderado em', item.voided_at ? dateLabel(item.voided_at) : '-') : '',
            item.status === 'voided' ? detailItem('Motivo da desconsideração', item.void_reason) : '',
            detailItem('Banco/Conta', item.bank_code_febraban ? accountLabel(item) : '-'),
            detailItem('Registro bancário', item.bank_registration_method || '-'),
            detailHtml('Pix', pixInfo),
            detailHtml('E-mail do escritório', item.accountant_email ? escapeHtml(item.accountant_email) : '-'),
            detailItem('Criado em', dateLabel(item.created_at)),
        ].join('');
        window.SindGCopy?.refresh(document.getElementById('boletoDetailsSubtitle'));
        window.SindGCopy?.refresh(document.getElementById('boletoDetailsBody'));
        boletoDetailsModal.show();
    }

    function accountLabel(item) {
        const digit = item.bank_account_digit ? `-${item.bank_account_digit}` : '';
        return `${item.bank_code_febraban} ${item.bank_name} / Ag. ${item.branch_code} / Cc. ${item.bank_account_number}${digit}`;
    }

    function remittanceAccountLabel(item) {
        const digit = item.bank_account_digit ? `-${item.bank_account_digit}` : '';
        const wallet = item.wallet_code ? ` / Cart. ${item.wallet_code}` : '';
        const unionCode = item.caixa_sitcs_union_code_5
            ? ` ${item.caixa_sitcs_union_code_5}${item.caixa_sitcs_union_digit ? '-' + item.caixa_sitcs_union_digit : ''}`
            : '';
        const sitcs = Number(item.caixa_sitcs_enabled || 0) === 1 ? ` / SITCS${unionCode}` : '';
        return `${item.bank_code_febraban} ${item.bank_name} / Ag. ${item.branch_code} / Cc. ${item.bank_account_number}${digit}${wallet}${sitcs}`;
    }

    function contributionTypeById(typeId) {
        return (boletoFormData.contribution_types || []).find((item) => String(item.id) === String(typeId)) || null;
    }

    function registrationModeLabel(mode) {
        return mode === 'cnab' ? 'Remessa CNAB/manual' : 'API bancária';
    }

    function uniqueRemittanceAccounts(types) {
        const map = new Map();

        (types || []).forEach((type) => {
            const id = Number(type.bank_account_id || 0);

            if (id <= 0 || map.has(id)) {
                return;
            }

            map.set(id, {
                id,
                bank_code_febraban: type.bank_code_febraban,
                bank_name: type.bank_name,
                branch_code: type.branch_code,
                bank_account_number: type.bank_account_number,
                bank_account_digit: type.bank_account_digit,
                wallet_code: type.wallet_code || '',
                cnab_supported: Number(type.cnab_supported || 0),
                caixa_sitcs_enabled: Number(type.caixa_sitcs_enabled || 0),
                caixa_sitcs_entity_type: type.caixa_sitcs_entity_type || '',
                caixa_sitcs_union_code_5: type.caixa_sitcs_union_code_5 || '',
                caixa_sitcs_union_digit: type.caixa_sitcs_union_digit || '',
            });
        });

        return Array.from(map.values());
    }

    function fillSelect(select, items, labelFactory, selectedValues = [], includeAllLabel = '', searchTextFactory = null) {
        const selected = selectedValues.map(String);
        const allOption = includeAllLabel ? `<option value="">${escapeHtml(includeAllLabel)}</option>` : '';
        select.innerHTML = allOption + items.map((item) => {
            const value = String(item.id);
            const isSelected = selected.includes(value) ? ' selected' : '';
            const searchAttr = searchTextFactory ? ` data-search="${escapeHtml(searchTextFactory(item))}"` : '';
            return `<option value="${value}"${isSelected}${searchAttr}>${escapeHtml(labelFactory(item))}</option>`;
        }).join('');
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter(Boolean);
    }

    function generatedBoletoIds(result) {
        return (result?.data?.generated || [])
            .map((item) => Number(item.id || 0))
            .filter(Boolean);
    }

    function isGuiasBatchPayload(payload) {
        const type = contributionTypeById(payload?.contribution_type_id || 0);

        return String(payload?.registration_mode || '') === 'cnab'
            && Number(type?.caixa_sitcs_enabled || 0) === 1;
    }

    function openRemittanceDownload(remittanceId) {
        if (!remittanceId) {
            return;
        }

        const anchor = document.createElement('a');
        anchor.href = `/api/boletos/remittances/download/?id=${encodeURIComponent(remittanceId)}`;
        anchor.target = '_blank';
        anchor.rel = 'noopener';
        document.body.appendChild(anchor);
        anchor.click();
        anchor.remove();
    }

    function generateRemittanceForCreatedGuides(result, payload) {
        const ids = generatedBoletoIds(result);
        const type = contributionTypeById(payload?.contribution_type_id || 0);
        const bankAccountId = Number(type?.bank_account_id || 0);

        if (!canRemittanceBoletos) {
            showToast('Guias geradas. Gere a remessa pela aba Remessas CNAB.');
            return Promise.resolve(null);
        }

        if (ids.length === 0 || bankAccountId <= 0) {
            showToast('Guias geradas, mas não foi possível identificar os dados para criar a remessa.');
            return Promise.resolve(null);
        }

        return fetch('/api/boletos/remittances/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({bank_account_id: bankAccountId, boleto_ids: ids, ack_sitcs_exclusions: true}),
        })
            .then((response) => response.json())
            .then((remittancePayload) => {
                if (!remittancePayload.success) {
                    showToast(`Guias geradas, mas a remessa não foi criada: ${remittancePayload.message || 'verifique os dados da conta.'}`);
                    return null;
                }

                const remittance = remittancePayload.data || {};
                const filename = remittance.filename ? ` ${remittance.filename}` : '';
                showToast(`Guias geradas e remessa${filename} pronta para download.`);
                openRemittanceDownload(remittance.id);
                return remittancePayload;
            })
            .catch(() => {
                showToast('Guias geradas, mas não foi possível criar a remessa.');
                return null;
            });
    }

    function renderBoletos() {
        if (boletos.length === 0) {
            boletosTableBody.innerHTML = '<tr><td colspan="12" class="text-muted">Nenhum boleto encontrado.</td></tr>';
            renderBoletosPagination();
            return;
        }

        const _svgIcon = (paths) => '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">' + paths + '</svg>';
        const _icoChar = (c) => '<span style="display:inline-block;min-width:1.1em;text-align:center;margin-right:.35em;opacity:.75">' + c + '</span>';
        const _icoPrint = _svgIcon('<path d="M17 17h2a2 2 0 0 0 2-2v-4a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h2"/><path d="M17 9V5a2 2 0 0 0-2-2H9a2 2 0 0 0-2 2v4"/><rect x="7" y="13" width="10" height="8" rx="2"/>');
        const _icoCal  = _svgIcon('<rect x="4" y="5" width="16" height="16" rx="2"/><line x1="16" y1="3" x2="16" y2="7"/><line x1="8" y1="3" x2="8" y2="7"/><line x1="4" y1="11" x2="20" y2="11"/>');
        const _icoTrash = _svgIcon('<path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12"/><path d="M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/>');

        boletosTableBody.innerHTML = boletos.map((item) => `
            ${(() => {
                const baseAmount = Number(item.amount_original || 0);
                const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : baseAmount;
                const chargesAmount = Number(item.fine_amount || 0) + Number(item.interest_amount || 0);

                const _btn = (action, icon, title, extraClass, attrs) =>
                    window.SindGAction
                        ? window.SindGAction.button(action, item.id, icon, title, extraClass || 'btn-outline-secondary', attrs || '')
                        : '<button class="btn btn-sm btn-icon sindg-action-btn ' + (extraClass || 'btn-outline-secondary') + '" type="button" data-action="' + action + '" data-id="' + item.id + '" title="' + title + '" data-bs-toggle="tooltip">' + icon + '</button>';

                const menuItems = [
                    canSecondCopyBoletos && ['open', 'partial'].includes(item.status)
                        ? _btn('second-copy', _icoPrint, 'Imprimir / baixar') : '',
                    canEmailBoletos && ['open', 'partial'].includes(item.status)
                        ? _btn('email-boleto', '&#9993;', 'Enviar por e-mail') : '',
                    canPaymentBoletos && !['paid', 'cancelled', 'voided'].includes(item.status)
                        ? _btn('payment', '$', 'Baixa manual', 'btn-outline-teal') : '',
                    canVoidManualPayment(item)
                        ? _btn('void-payment', '!', 'Desconsiderar baixa', 'btn-outline-danger') : '',
                    canVoidPaymentBoletos && item.status === 'voided'
                        ? _btn('restore-voided', '&#8635;', 'Restaurar baixa', 'btn-outline-warning') : '',
                    canManageBoletos && item.status === 'open' && item.bank_registration_method === 'api'
                        ? _btn('edit-due-date', _icoCal, 'Alterar vencimento') : '',
                    canManageBoletos && ['open', 'partial'].includes(item.status) && item.bank_registration_method === 'api'
                        ? _btn('sync-bank', '&#10227;', 'Sincronizar com banco') : '',
                    canManageBoletos && item.status === 'open'
                        ? _btn('cancel', '&times;', 'Cancelar', 'btn-outline-danger') : '',
                    canManageBoletos && item.status === 'cancelled' && !isApiRegistered(item)
                        ? _btn('reopen', '&#8635;', 'Reabrir', 'btn-outline-warning') : '',
                    canManageBoletos
                        ? _btn('delete', _icoTrash, 'Deletar', 'btn-outline-danger') : '',
                ].filter(Boolean).join('');

                const detailsBtn = window.SindGAction
                    ? window.SindGAction.button('details', item.id, 'i', 'Detalhes', 'btn-outline-secondary')
                    : '<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="details" data-id="' + item.id + '" title="Detalhes" data-bs-toggle="tooltip">i</button>';

                const moreBtn = menuItems
                    ? '<div class="dropdown"><button class="btn btn-sm btn-icon" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config="{&quot;strategy&quot;:&quot;fixed&quot;}" aria-expanded="false" aria-label="Mais acoes"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></button><div class="dropdown-menu dropdown-menu-end p-2"><div class="sindg-actions">' + menuItems + '</div></div></div>'
                    : '';

                const accountantName = item.accountant_name || '';

                return `
            <tr>
                <td class="boleto-col-contribuinte">
                    <span class="boleto-ellipsis fw-semibold" title="${escapeHtml(item.razao_social)}">${escapeHtml(item.razao_social)}</span>
                    <div class="text-muted small">${documentInline(item.cnpj, 'CNPJ')}</div>
                </td>
                <td class="boleto-col-escritorio d-none-until-900"><span class="boleto-ellipsis" title="${escapeHtml(accountantName)}">${escapeHtml(accountantName || '—')}</span></td>
                <td class="boleto-col-tipo d-none-until-1100">
                    <div class="fw-semibold">${escapeHtml(item.contribution_type_description)}</div>
                    ${Number(item.is_required_for_certificate) === 1 ? '<span class="badge bg-blue-lt">Certificado</span>' : ''}
                </td>
                <td class="boleto-col-fit d-none-until-1000">${escapeHtml(item.exercise_year)}</td>
                <td class="boleto-col-fit">${dateLabel(item.due_date)}${Number(item.installment_count || 1) > 1 ? `<div class="text-muted small">Parcela ${Number(item.installment_number || 1)}/${Number(item.installment_count)}</div>` : ''}</td>
                <td class="boleto-col-valor">
                    <div class="fw-semibold">${money(totalDue)}</div>
                    ${chargesAmount > 0 ? `<div class="text-muted small">Base ${money(baseAmount)} + encargos ${money(chargesAmount)} (${Number(item.days_late || 0)} dias)</div>` : `<div class="text-muted small">Base ${money(baseAmount)}</div>`}
                </td>
                <td class="boleto-col-fit">${statusBadge(item.status)}</td>
                <td class="boleto-col-fit d-none-until-1200">
                    ${item.paid_at ? `${dateLabel(item.paid_at)}<div class="text-muted small">${money(item.amount_paid)}</div>` : '-'}
                </td>
                <td class="boleto-col-fit d-none-until-1300"><span class="text-muted small">${paymentSourceLabel(item.payment_source)}</span></td>
                <td class="boleto-col-protocolo d-none-until-1400" title="${escapeHtml(item.protocol || '')}">${escapeHtml(item.protocol || '—')}</td>
                <td class="boleto-col-fit d-none-until-1400">
                    ${item.pix_copy_paste || item.pix_qr_code || item.pix_txid ? '<span class="badge bg-teal-lt text-teal" title="Boleto com Pix vinculado">Bolepix</span>' : '<span class="text-muted small">—</span>'}
                </td>
                <td class="boleto-col-actions"><div class="d-flex align-items-center gap-1">${detailsBtn}${moreBtn}</div></td>
            </tr>
                `;
            })()}
        `).join('');
        window.SindGCopy?.refresh(boletosTableBody);
        window.SindGAction?.refresh(boletosTableBody);
        renderBoletosPagination();
    }

    function renderBoletosPagination() {
        boletosTablePager = window.SindGTablePager?.init(document.getElementById('boletosTable'), {
            serverSide: true,
            onPageChange: (state) => {
                boletosPagination.per_page = state.pageSize;
                loadBoletos(state.page);
            },
        }) || boletosTablePager;
        boletosTablePager?.setServerData(boletosPagination);
    }

    function filterGuiasQuery(page = guiasPagination.page || 1) {
        const params = new URLSearchParams();
        params.set('bank_febraban', '104');
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(guiasPagination.per_page || 50));
        const status = document.getElementById('filterGuiasStatus')?.value;
        const typeId = document.getElementById('filterGuiasType')?.value;
        const year = document.getElementById('filterGuiasYear')?.value;
        const loteId = document.getElementById('filterGuiasLote')?.value;
        const accountantId = document.getElementById('filterGuiasAccountant')?.value;
        const companyId = document.getElementById('filterGuiasCompany')?.value;
        if (status === 'overdue') {
            params.set('status', 'open');
            params.set('overdue', '1');
        } else if (status) {
            params.set('status', status);
        }
        if (typeId) params.set('contribution_type_id', typeId);
        if (year) params.set('exercise_year', year);
        if (loteId) params.set('billing_batch_id', loteId);
        if (accountantId) params.set('accountant_id', accountantId);
        if (companyId) params.set('company_id', companyId);
        const sigcbDv = document.getElementById('filterGuiasSigcbDv')?.value;
        if (sigcbDv) params.set('barcode_dv_geral', sigcbDv);
        return params.toString();
    }

    function defaultFilterYear(scope = 'boletos') {
        const defaults = boletoFormData.default_filter_years || {};
        const value = Number(defaults[scope] || defaults.all || 0);
        if (value >= 2000 && value <= 2100) {
            return String(value);
        }
        return '';
    }

    function filterYears(scope = 'boletos') {
        const available = boletoFormData.filter_years || {};
        const defaultYear = Number(defaultFilterYear(scope) || 0);
        let years = Array.isArray(available[scope]) ? available[scope] : [];
        if (years.length === 0 && Array.isArray(available.all)) {
            years = available.all;
        }
        years = [...new Set(years.map((year) => Number(year)).filter((year) => year > 0))];
        if (defaultYear > 0 && !years.includes(defaultYear)) {
            years.push(defaultYear);
        }
        return years.sort((a, b) => b - a);
    }

    function ensureYearOption(select, year) {
        if (!select || !/^\d{4}$/.test(String(year || ''))) {
            return;
        }
        if (![...select.options].some((option) => option.value === String(year))) {
            select.add(new Option(String(year), String(year)));
        }
    }

    function refreshBoletosYearOptions() {
        const yearSelect = document.getElementById('filterYear');
        if (!yearSelect) return;
        const current = yearSelect.value;
        const years = filterYears('boletos');
        yearSelect.innerHTML = '<option value="">Todos</option>'
            + years.map((year) => `<option value="${year}">${year}</option>`).join('');
        const selected = current || defaultFilterYear('boletos') || String(years[0] || '');
        ensureYearOption(yearSelect, selected);
        yearSelect.value = selected;
    }

    function refreshGuiasYearOptions() {
        const typeId = document.getElementById('filterGuiasType')?.value || '';
        const yearSelect = document.getElementById('filterGuiasYear');
        if (!yearSelect) return;
        const current = yearSelect.value;
        const allYears = boletoFormData.contribution_type_years || {};
        const defaultYear = Number(defaultFilterYear('guias') || 0);
        let years = typeId && allYears[typeId]
            ? allYears[typeId]
            : Object.values(allYears).flat();
        years = [...new Set(years.map((year) => Number(year)).filter((year) => year > 0))]
            .sort((a, b) => b - a);
        if (!typeId && defaultYear > 0 && !years.includes(defaultYear)) {
            years.push(defaultYear);
            years.sort((a, b) => b - a);
        }
        yearSelect.innerHTML = '<option value="">Todos</option>'
            + years.map((y) => `<option value="${y}">${y}</option>`).join('');
        const selected = Number(current || defaultYear || years[0] || 0);
        if (selected > 0 && years.includes(selected)) yearSelect.value = String(selected);
    }

    function loadGuias(page = guiasPagination.page || 1) {
        const body = document.getElementById('guiasTableBody');
        if (!body) return Promise.resolve();
        body.innerHTML = '<tr><td colspan="11" class="text-muted">Carregando guias...</td></tr>';
        const query = filterGuiasQuery(page);
        return fetch(`/api/boletos/?${query}`)
            .then((r) => r.json())
            .then((payload) => {
                if (!payload.success) { showToast(payload.message); return; }
                if (payload.meta?.sigcb_dv_scan_capped && payload.message) {
                    showToast(payload.message);
                }
                guias = payload.data;
                guiasPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(guiasPagination.per_page || 50),
                    total: guias.length,
                    total_pages: 1,
                };
                renderGuias();
            })
            .catch(() => showToast('Nao foi possivel carregar guias.'));
    }

    function renderGuias() {
        const body = document.getElementById('guiasTableBody');
        if (!body) return;
        const trashIcon = '<svg xmlns="http://www.w3.org/2000/svg" class="icon icon-sm" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12"/><path d="M9 7V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v3"/></svg>';
        if (guias.length === 0) {
            body.innerHTML = '<tr><td colspan="11" class="text-muted">Nenhuma guia encontrada.</td></tr>';
            renderGuiasPagination();
            return;
        }
        body.innerHTML = guias.map((item) => {
            const baseAmount = Number(item.amount_original || 0);
            const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : baseAmount;
            return `<tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.razao_social)}</div>
                    <div class="text-muted small">${documentInline(item.cnpj, 'CNPJ')}</div>
                </td>
                <td class="d-none-until-800">${escapeHtml(item.contribution_type_description)}</td>
                <td class="d-none-until-900">${escapeHtml(String(item.exercise_year))}</td>
                <td>
                    <span class="text-muted">${escapeHtml(item.nosso_numero || '—')}</span>
                    ${sitcsPendingRemittanceHintHtml(item)}
                </td>
                <td class="d-none-until-1000 text-center" title="DV geral (linha digitável)">${item.sigcb_dv_geral != null && item.sigcb_dv_geral !== '' ? escapeHtml(String(item.sigcb_dv_geral)) : '—'}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td class="d-none-until-1100">${item.capital_social === null || item.capital_social === undefined || item.capital_social === '' ? '—' : money(item.capital_social)}</td>
                <td>${money(totalDue)}</td>
                <td>${statusBadge(item.status)}</td>
                <td class="d-none-until-1000">${item.paid_at ? `${dateLabel(item.paid_at)}<div class="text-muted small">${money(item.amount_paid)}</div>` : '—'}</td>
                <td>
                    <div class="sindg-actions">
                        ${window.SindGAction ? window.SindGAction.button('details', item.id, 'i', 'Detalhes', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="details" data-id="${item.id}" title="Detalhes">i</button>`}
                        ${canSecondCopyBoletos && ['open', 'partial'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('second-copy', item.id, '🖨', 'Imprimir ou baixar guia', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="second-copy" data-id="${item.id}" title="Imprimir ou baixar guia">🖨</button>`) : ''}
                        ${canManageBoletos && ['open', 'partial'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('homologation-sitcs', item.id, 'H', 'Amostra homologação Caixa (barras local)', 'btn-outline-warning') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="homologation-sitcs" data-id="${item.id}" title="Amostra homologação Caixa (barras local)">H</button>`) : ''}
                        ${canEmailBoletos && ['open', 'partial'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('email-boleto', item.id, '&#9993;', 'Enviar por e-mail', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="email-boleto" data-id="${item.id}" title="Enviar por e-mail">&#9993;</button>`) : ''}
                        ${canPaymentBoletos && !['paid', 'cancelled', 'voided'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('payment', item.id, '$', 'Baixa manual', 'btn-outline-teal', `data-amount="${totalDue}"`) : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-teal" type="button" data-action="payment" data-id="${item.id}" data-amount="${totalDue}" title="Baixa manual">$</button>`) : ''}
                        ${canVoidManualPayment(item) ? (window.SindGAction ? window.SindGAction.button('void-payment', item.id, '!', 'Desconsiderar baixa manual', 'btn-outline-danger') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger" type="button" data-action="void-payment" data-id="${item.id}" title="Desconsiderar baixa manual">!</button>`) : ''}
                        ${canVoidPaymentBoletos && item.status === 'voided' ? (window.SindGAction ? window.SindGAction.button('restore-voided', item.id, '↻', 'Restaurar baixa', 'btn-outline-warning') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="restore-voided" data-id="${item.id}" title="Restaurar baixa">↻</button>`) : ''}
                        ${canManageBoletos && item.status === 'open' ? (window.SindGAction ? window.SindGAction.button('cancel', item.id, '×', 'Cancelar', 'btn-outline-danger') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger" type="button" data-action="cancel" data-id="${item.id}" title="Cancelar">×</button>`) : ''}
                        ${canManageBoletos && item.status === 'cancelled' && !isApiRegistered(item) ? (window.SindGAction ? window.SindGAction.button('reopen', item.id, '↻', 'Reabrir', 'btn-outline-warning') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="reopen" data-id="${item.id}" title="Reabrir">↻</button>`) : ''}
                        ${canManageBoletos ? (window.SindGAction ? window.SindGAction.button('delete', item.id, trashIcon, 'Deletar', 'btn-outline-danger') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger" type="button" data-action="delete" data-id="${item.id}" title="Deletar">${trashIcon}</button>`) : ''}
                    </div>
                </td>
            </tr>`;
        }).join('');
        window.SindGAction?.refresh(document.getElementById('guiasTableBody'));
        renderGuiasPagination();
    }

    function renderGuiasPagination() {
        guiasTablePager = window.SindGTablePager?.init(document.getElementById('guiasTable'), {
            serverSide: true,
            onPageChange: (state) => {
                guiasPagination.per_page = state.pageSize;
                loadGuias(state.page);
            },
        }) || guiasTablePager;
        guiasTablePager?.setServerData(guiasPagination);
    }

    function renderEligibleRemittance(items) {
        const body = document.getElementById('eligibleRemittanceBody');

        if (!body) {
            return;
        }

        const invalidRows = ineligibleRemittanceBoletos.slice(0, 20).map((item) => {
            const issues = (item.issues || []).map((issue) => issue.label || issue.code).join('; ');
            return `
                <tr class="table-warning">
                    <td>
                        <div class="fw-semibold">${escapeHtml(item.razao_social || '-')}</div>
                        <div class="text-muted small">${escapeHtml(item.cnpj || '')}</div>
                    </td>
                    <td colspan="2">${escapeHtml(issues || 'Não elegível para remessa')}</td>
                </tr>`;
        }).join('');

        if (!items.length && !invalidRows) {
            body.innerHTML = '<tr><td colspan="3" class="text-muted">Nenhum boleto elegível para esta conta.</td></tr>';
        } else {
            body.innerHTML = items.map((item) => `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(item.razao_social)}</div>
                        <div class="text-muted small">${escapeHtml(item.protocol)}</div>
                    </td>
                    <td>${dateLabel(item.due_date)}</td>
                    <td>${money(item.amount_original)}</td>
                </tr>
            `).join('') + invalidRows;
        }

        eligibleRemittancePager = window.SindGTablePager?.init(document.getElementById('eligibleRemittanceTable'), {
            serverSide: true,
            onPageChange: (state) => {
                eligibleRemittancePagination.per_page = state.pageSize;
                loadEligibleRemittance(state.page);
            },
        }) || eligibleRemittancePager;
        eligibleRemittancePager?.setServerData(eligibleRemittancePagination);
    }

    function renderRemittances(items) {
        const body = document.getElementById('remittancesBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="3" class="text-muted">Nenhuma remessa gerada.</td></tr>';
            renderRemittanceItems([], null);
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">Remessa ${escapeHtml(item.batch_number)} · ${escapeHtml(item.filename)}</div>
                    <div class="text-muted small">${dateLabel(String(item.created_at || '').slice(0, 10))} · ${escapeHtml(item.created_by_name || '-')}</div>
                    ${Number(item.sitcs_pending_confirmation_count || 0) > 0
                        ? `<div class="text-warning small">${escapeHtml(`Aguardando confirmação SITCS (${item.sitcs_pending_confirmation_count} guia(s)).`)}</div>`
                        : ''}
                </td>
                <td>
                    <div>${money(item.total_amount)}</div>
                    <div class="text-muted small">${Number(item.total_boletos || 0)} boleto(s)</div>
                </td>
                <td>
                    <div class="sindg-actions">
                        ${window.SindGAction ? window.SindGAction.button('remittance-items', item.id, '≡', 'Ver relação enviada', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="remittance-items" data-id="${escapeHtml(item.id)}" title="Ver relação enviada">≡</button>`}
                        ${window.SindGAction ? window.SindGAction.link(`/api/boletos/remittances/download/?id=${encodeURIComponent(item.id)}`, '↓', 'Baixar remessa', 'btn-outline-secondary', 'target="_blank" rel="noopener"') : `<a class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" href="/api/boletos/remittances/download/?id=${encodeURIComponent(item.id)}" target="_blank" rel="noopener">↓</a>`}
                    </div>
                </td>
            </tr>
        `).join('');
        body.querySelectorAll('[data-action="remittance-items"]').forEach((button) => {
            button.addEventListener('click', () => loadRemittanceItems(button.dataset.id));
        });
        window.SindGAction?.refresh(body);
    }

    function renderRemittanceItems(items, remittance, pendingSitcsConfirmationCount) {
        const body = document.getElementById('remittanceItemsBody');
        const title = document.getElementById('remittanceItemsTitle');
        const subtitle = document.getElementById('remittanceItemsSubtitle');
        const exportButton = document.getElementById('remittanceItemsExport');
        const pendingAlert = document.getElementById('remittanceItemsPendingAlert');

        if (!body) {
            return;
        }

        if (!remittance) {
            selectedRemittanceId = null;
            title.textContent = 'Relação das contas enviadas';
            subtitle.textContent = 'Selecione uma remessa no histórico para conferir os boletos enviados.';
            exportButton.classList.add('d-none');
            exportButton.href = '#';
            if (pendingAlert) {
                pendingAlert.classList.add('d-none');
                pendingAlert.textContent = '';
            }
            body.innerHTML = '<tr><td colspan="7" class="text-muted">Selecione uma remessa.</td></tr>';
            return;
        }

        selectedRemittanceId = Number(remittance.id || 0);
        title.textContent = `Relação das contas enviadas · Remessa ${remittance.batch_number || selectedRemittanceId}`;
        subtitle.textContent = `${items.length} boleto(s) enviados no arquivo ${remittance.filename || '-'}.`;
        exportButton.href = `/api/boletos/remittances/export/?id=${encodeURIComponent(selectedRemittanceId)}`;
        exportButton.classList.toggle('d-none', items.length === 0);

        const pendingCount = Number(pendingSitcsConfirmationCount ?? 0);
        if (pendingAlert) {
            if (pendingCount > 0) {
                const day = dateLabel(String(remittance.created_at || '').slice(0, 10));
                const batch = remittance.batch_number || selectedRemittanceId;
                const summary = `A remessa feita no dia ${day}, Remessa ${batch}, ainda não foi confirmada ou enviada ao banco.`;
                pendingAlert.classList.remove('d-none');
                pendingAlert.textContent = pendingCount === 1
                    ? `${summary} 1 guia abaixo ainda sem nosso número — envie o arquivo à Caixa e importe a confirmação SITCS.`
                    : `${summary} ${pendingCount} guias abaixo ainda sem nosso número — envie o arquivo à Caixa e importe a confirmação SITCS.`;
            } else {
                pendingAlert.classList.add('d-none');
                pendingAlert.textContent = '';
            }
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum item encontrado nesta remessa.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.razao_social)}</div>
                    <div class="text-muted small">${documentInline(item.cnpj, 'CNPJ')} · ${escapeHtml(item.protocol || '-')}</div>
                </td>
                <td>
                    <div>${escapeHtml(item.nosso_numero || '-')}</div>
                    ${sitcsPendingRemittanceHintHtml(item, remittance)}
                </td>
                <td>${escapeHtml(item.exercise_year || '-')}</td>
                <td>${dateLabel(String(item.emitted_at || '').slice(0, 10))}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${money(item.amount)}</td>
                <td>
                    <div>${statusBadge(item.boleto_status)}</div>
                    <div class="text-muted small">Item: ${escapeHtml(remittanceItemStatusLabel(item))}</div>
                </td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(body);
    }

    function renderEligibleInstructions(items) {
        const body = document.getElementById('eligibleInstructionBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="2" class="text-muted">Nenhum boleto elegível para instrução nesta conta.</td></tr>';
        } else {
            body.innerHTML = items.map((item) => `
                <tr>
                    <td>
                        <label class="form-check m-0">
                            <input class="form-check-input instruction-checkbox" type="checkbox" value="${escapeHtml(item.id)}" checked>
                            <span class="form-check-label">
                                <span class="fw-semibold">${escapeHtml(item.razao_social)}</span>
                                <span class="d-block text-muted small">NN ${escapeHtml(item.nosso_numero)} · ${escapeHtml(item.protocol)} · ${dateLabel(item.due_date)}</span>
                            </span>
                        </label>
                    </td>
                    <td>${money(item.amount_original)}</td>
                </tr>
            `).join('');
        }

        eligibleInstructionPager = window.SindGTablePager?.init(document.getElementById('eligibleInstructionTable'), {
            serverSide: true,
            onPageChange: (state) => {
                eligibleInstructionPagination.per_page = state.pageSize;
                loadEligibleInstructions(state.page);
            },
        }) || eligibleInstructionPager;
        eligibleInstructionPager?.setServerData(eligibleInstructionPagination);

        if (eligibleInstructionPagination.total_pages > 1) {
            showToast('Mais de uma página de boletos elegíveis: a geração de instrução considera apenas os selecionados na página atual.');
        }
    }

    function renderInstructions(items) {
        const body = document.getElementById('instructionsBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="2" class="text-muted">Nenhuma instrução gerada.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">Instrução ${escapeHtml(item.batch_number)} · ${escapeHtml(item.filename)}</div>
                    <div class="text-muted small">${dateLabel(String(item.created_at || '').slice(0, 10))} · ${escapeHtml(item.created_by_name || '-')}</div>
                    <div class="text-muted small">${Number(item.total_items || 0)} item(ns) · ${money(item.total_amount)}</div>
                </td>
                <td>
                    ${window.SindGAction ? window.SindGAction.link(`/api/boletos/instructions/download/?id=${encodeURIComponent(item.id)}`, '↓', 'Baixar instrução', '', 'target="_blank" rel="noopener"') : `<a class="btn btn-sm" href="/api/boletos/instructions/download/?id=${encodeURIComponent(item.id)}" target="_blank" rel="noopener">Baixar</a>`}
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(body);
    }

    function returnStatusBadge(status) {
        const map = {
            applied: '<span class="badge bg-green-lt">Aplicado</span>',
            partial: '<span class="badge bg-orange-lt">Parcial</span>',
            divergent: '<span class="badge bg-red-lt">Divergente</span>',
            ignored: '<span class="badge bg-secondary-lt">Ignorado</span>',
        };

        return map[status] || escapeHtml(status);
    }

    function returnIssueTitle(item) {
        const description = String(item.occurrence_description || '').trim();
        if (description.includes(':')) {
            return description.split(':', 1)[0].trim();
        }
        return description || item.message || 'Ocorrência não informada';
    }

    function returnIssueReason(item) {
        const description = String(item.occurrence_description || '').trim();
        if (description.includes(':')) {
            return description.slice(description.indexOf(':') + 1).trim();
        }
        const message = String(item.message || '').trim();
        const prefix = 'Entrada rejeitada pela Caixa:';
        if (message.startsWith(prefix)) {
            return message.slice(prefix.length).trim();
        }
        return '';
    }

    function returnIssueHint(item) {
        const text = `${item.occurrence_description || ''} ${item.message || ''}`.toLowerCase();
        if (text.includes('cnpj inválido') || text.includes('cnpj invalido')) {
            return 'Revise o CNPJ e confirme a situação cadastral na Receita Federal. CNPJ inapto, baixado, suspenso ou incompatível pode ser rejeitado pela Caixa.';
        }
        if (text.includes('cnae')) {
            return 'Revise o CNAE principal do contribuinte e confirme se ele está ativo/apto para emissão SITCS.';
        }
        if (text.includes('cep')) {
            return 'Revise CEP, cidade e UF do contribuinte.';
        }
        return '';
    }

    function returnIssueBlock(item) {
        const title = returnIssueTitle(item);
        const reason = returnIssueReason(item);
        const hint = returnIssueHint(item);
        const isProblem = ['divergent', 'partial'].includes(String(item.status || ''));
        const css = isProblem ? 'text-danger' : 'text-muted';

        return `
            <div class="${css} small mt-1">
                <div><strong>${escapeHtml(title)}</strong></div>
                ${reason ? `<div>Motivo: ${escapeHtml(reason)}</div>` : ''}
                ${hint ? `<div class="text-muted">${escapeHtml(hint)}</div>` : ''}
            </div>
        `;
    }

    function renderReturns(items) {
        const body = document.getElementById('returnsBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="2" class="text-muted">Nenhum retorno importado.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <button class="btn btn-link p-0 fw-semibold" type="button" data-action="return-items" data-id="${escapeHtml(item.id)}">${escapeHtml(item.filename)}</button>
                    <div class="text-muted small">${dateLabel(String(item.created_at || '').slice(0, 10))} · ${escapeHtml(item.created_by_name || '-')}</div>
                </td>
                <td>
                    <div>${money(item.total_amount)}</div>
                    <div class="text-muted small">Apl. ${Number(item.total_applied || 0)} · Parc. ${Number(item.total_partial || 0)} · Div. ${Number(item.total_divergent || 0)} · Ign. ${Number(item.total_ignored || 0)}</div>
                </td>
            </tr>
        `).join('');
    }

    function renderReturnItems(items) {
        const body = document.getElementById('returnItemsBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="3" class="text-muted">Selecione um retorno para ver os itens.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.razao_social || item.nosso_numero)}</div>
                    <div class="text-muted small">NN ${escapeHtml(item.nosso_numero)}${item.protocol ? ' · ' + escapeHtml(item.protocol) : ''}</div>
                </td>
                <td>
                    <div>${money(item.paid_amount)}</div>
                    ${Number(item.net_credit_amount || 0) > 0 ? `<div class="text-muted small">Valor do sindicato ${money(item.net_credit_amount)}</div>` : ''}
                    ${Number(item.distribution_amount || 0) > 0 ? `<div class="text-muted small">Repasse SITCS ${money(item.distribution_amount)}</div>` : ''}
                    <div class="text-muted small">${dateLabel(item.paid_at)}</div>
                </td>
                <td>
                    ${returnStatusBadge(item.status)}
                    ${returnIssueBlock(item)}
                </td>
            </tr>
        `).join('');
    }

    function renderReturnDivergences(items) {
        const body = document.getElementById('returnDivergencesBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="4" class="text-muted">Nenhuma divergência pendente.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">NN ${escapeHtml(item.nosso_numero || '-')}</div>
                    <div class="text-muted small">${item.protocol ? `Protocolo ${escapeHtml(item.protocol)}` : 'Sem protocolo'}</div>
                    ${returnIssueBlock(item)}
                </td>
                <td>
                    <div>${money(item.paid_amount)}</div>
                    ${Number(item.net_credit_amount || 0) > 0 ? `<div class="text-muted small">Valor do sindicato ${money(item.net_credit_amount)}</div>` : ''}
                    ${Number(item.distribution_amount || 0) > 0 ? `<div class="text-muted small">Repasse SITCS ${money(item.distribution_amount)}</div>` : ''}
                    <div class="text-muted small">${dateLabel(item.paid_at)}</div>
                </td>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.filename)}</div>
                    <div class="text-muted small">${escapeHtml(item.bank_code_febraban)} ${escapeHtml(item.bank_name)} / Ag. ${escapeHtml(item.branch_code)} / Cc. ${escapeHtml(item.bank_account_number)}${item.bank_account_digit ? '-' + escapeHtml(item.bank_account_digit) : ''}</div>
                </td>
                <td>
                    ${window.SindGAction ? window.SindGAction.button('reconcile', item.id, '✓', 'Conciliar', 'btn-orange') : `<button class="btn btn-sm btn-orange" type="button" data-action="reconcile" data-id="${escapeHtml(item.id)}">Conciliar</button>`}
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(body);
    }

    function reconcileCandidateLabel(item) {
        const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : Number(item.amount_original || 0);
        return `${item.razao_social} / ${item.protocol} / ${money(totalDue)} / ${dateLabel(item.due_date)} / ${item.match_reasons}`;
    }

    function loadFormData() {
        return fetch('/api/boletos/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                Object.assign(boletoFormData, payload.data);
                const boletoTypes = (boletoFormData.contribution_types || []).filter(
                    (t) => Number(t.caixa_sitcs_enabled || 0) !== 1
                );
                fillSelect(document.getElementById('filterType'), boletoTypes, typeLabel, [], 'Todos');
                refreshBoletosYearOptions();
                fillSelect(document.getElementById('filterCompany'), boletoFormData.companies || [], companyLabel, [], 'Todos', (c) => normalizeDocument(c.cnpj || ''));
                fillSelect(document.getElementById('filterAccountant'), boletoFormData.accountants || [], accountantLabel, [], 'Todos');
                fillSelect(document.getElementById('filterCity'), boletoFormData.generation_cities || [], cityLabel, [], 'Todas');
                const gestaoBatches = boletoFormData.billing_batches_gestao || [];
                fillSelect(
                    document.getElementById('filterBatch'),
                    gestaoBatches,
                    (b) => `${b.contribution_type_description} ${b.exercise_year} — venc. ${dateLabel(b.due_date)} (${Number(b.total_boletos).toLocaleString('pt-BR')} boletos)`,
                    [],
                    'Todos'
                );
                const sitcsTypes = (boletoFormData.contribution_types || []).filter(
                    (t) => Number(t.caixa_sitcs_enabled || 0) === 1
                );
                fillSelect(document.getElementById('filterGuiasType'), sitcsTypes, typeLabel, [], 'Todos');
                fillSelect(document.getElementById('filterGuiasAccountant'), boletoFormData.accountants || [], accountantLabel, [], 'Todos');
                fillSelect(document.getElementById('filterGuiasCompany'), boletoFormData.companies || [], companyLabel, [], 'Todos', (c) => normalizeDocument(c.cnpj || ''));
                refreshGuiasYearOptions();
                const guiasBatches = boletoFormData.billing_batches_guias || [];
                fillSelect(
                    document.getElementById('filterGuiasLote'),
                    guiasBatches,
                    (b) => `${b.contribution_type_description} ${b.exercise_year} — venc. ${dateLabel(b.due_date)} (${Number(b.total_boletos).toLocaleString('pt-BR')} guias)`,
                    [],
                    'Todos'
                );
                document.getElementById('filterGuiasType')?.addEventListener('change', refreshGuiasYearOptions);
                remittanceAccounts = uniqueRemittanceAccounts(boletoFormData.contribution_types || []);
                const sitcsAccounts = remittanceAccounts.filter((account) => Number(account.caixa_sitcs_enabled || 0) === 1);
                if (canRemittanceBoletos || canReturnBoletos) {
                    const defaultSitcsId = sitcsAccounts.length > 0 ? [sitcsAccounts[0].id] : [];
                    fillSelect(document.getElementById('sitcsAccount'), sitcsAccounts, remittanceAccountLabel, defaultSitcsId, sitcsAccounts.length > 1 ? 'Selecione' : '');
                }
                if (sitcsAccounts.length === 0) {
                    document.getElementById('tab-cnab-btn')?.closest('.nav-item')?.classList.add('d-none');
                }
                applyInitialFilters();
                fillEmailHistorySelects();
                if (window.SindGSearchableSelect) {
                    window.SindGSearchableSelect.enhance(document.getElementById('filterCompany'), {
                        placeholder: 'Buscar contribuinte',
                        emptyText: 'Contribuinte não encontrado.',
                        allowClear: true,
                    });
                    window.SindGSearchableSelect.enhance(document.getElementById('filterAccountant'), {
                        placeholder: 'Buscar escritório',
                        emptyText: 'Escritório não encontrado.',
                        allowClear: true,
                    });
                    window.SindGSearchableSelect.enhance(document.getElementById('filterCity'), {
                        placeholder: 'Buscar cidade',
                        emptyText: 'Cidade não encontrada.',
                        allowClear: true,
                    });
                    if (gestaoBatches.length > 0) {
                        window.SindGSearchableSelect.enhance(document.getElementById('filterBatch'), {
                            placeholder: 'Buscar lote',
                            emptyText: 'Lote não encontrado.',
                            allowClear: true,
                        });
                    }
                    window.SindGSearchableSelect.enhance(document.getElementById('filterGuiasAccountant'), {
                        placeholder: 'Buscar escritório',
                        emptyText: 'Escritório não encontrado.',
                        allowClear: true,
                    });
                    window.SindGSearchableSelect.enhance(document.getElementById('filterGuiasCompany'), {
                        placeholder: 'Buscar contribuinte',
                        emptyText: 'Contribuinte não encontrado.',
                        allowClear: true,
                    });
                }
            })
            .catch(() => showToast('Não foi possível carregar dados dos boletos.'));
    }

    function applyInitialFilters() {
        const params = new URLSearchParams(window.location.search);
        const status = params.get('status') || '';
        const year = params.get('exercise_year') || '';
        const typeId = params.get('contribution_type_id') || '';
        const companyId = params.get('company_id') || '';
        const accountantId = params.get('accountant_id') || '';
        const cityId = params.get('city_id') || '';
        const overdue = params.get('overdue') || '';
        const tab = params.get('tab') || '';
        const yearSelect = document.getElementById('filterYear');

        if (overdue === '1') {
            document.getElementById('filterStatus').value = 'overdue';
        } else if (['open', 'paid', 'partial', 'cancelled', 'voided'].includes(status)) {
            document.getElementById('filterStatus').value = status;
        }

        if (/^\d{4}$/.test(year)) {
            ensureYearOption(yearSelect, year);
            yearSelect.value = year;
        } else if (params.has('exercise_year')) {
            yearSelect.value = '';
        } else {
            yearSelect.value = defaultFilterYear('boletos');
        }

        if (typeId) {
            document.getElementById('filterType').value = typeId;
        }

        if (companyId) {
            document.getElementById('filterCompany').value = companyId;
        }

        if (accountantId) {
            document.getElementById('filterAccountant').value = accountantId;
        }

        if (cityId) {
            document.getElementById('filterCity').value = cityId;
        }

        if (tab === 'cnab') {
            const guiasYearSelect = document.getElementById('filterGuiasYear');
            if (guiasYearSelect && /^\d{4}$/.test(year)) {
                ensureYearOption(guiasYearSelect, year);
                guiasYearSelect.value = year;
            }
            if (overdue === '1') {
                const el = document.getElementById('filterGuiasStatus');
                if (el) el.value = 'overdue';
            }
            const guiasCompanyId = params.get('company_id') || '';
            if (guiasCompanyId) {
                const el = document.getElementById('filterGuiasCompany');
                if (el) el.value = guiasCompanyId;
            }
            document.getElementById('tab-cnab-btn')?.click();
        }

        syncAdvancedFiltersBadge();
    }

    function maybeOpenRemittanceFromUrl() {
        const params = new URLSearchParams(window.location.search);
        if (params.get('remittance') !== '1') {
            return;
        }

        const year = params.get('exercise_year') || '';
        const cnabTabButton = document.getElementById('tab-cnab-btn');
        const cnabTabVisible = cnabTabButton && !cnabTabButton.closest('.nav-item')?.classList.contains('d-none');

        if (!cnabTabVisible || !canRemittanceBoletos) {
            if (['open', 'paid', 'partial', 'cancelled', 'voided'].includes(params.get('status') || '')) {
                document.getElementById('filterStatus').value = params.get('status') || 'open';
            } else {
                document.getElementById('filterStatus').value = 'open';
            }
            if (/^\d{4}$/.test(year)) {
                const yearSelect = document.getElementById('filterYear');
                ensureYearOption(yearSelect, year);
                yearSelect.value = year;
            }
            return;
        }

        if (!document.getElementById('tab-cnab')?.classList.contains('active')) {
            cnabTabButton.click();
        }

        const guiasStatus = document.getElementById('filterGuiasStatus');
        if (guiasStatus && params.get('overdue') !== '1') {
            guiasStatus.value = 'open';
        }

        const remittanceYearSelect = document.getElementById('remittanceExerciseYear');
        if (remittanceYearSelect && /^\d{4}$/.test(year)) {
            ensureYearOption(remittanceYearSelect, year);
            remittanceYearSelect.value = year;
        }

        const modalEl = document.getElementById('lotesModal');
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    function syncAdvancedFiltersBadge() {
        const batchVal = document.getElementById('filterBatch')?.value || '';
        const dateVal  = document.getElementById('filterCreatedDate')?.value || '';
        const sigcbDvVal = document.getElementById('filterPatronalSigcbDv')?.value || '';
        const hasActive = batchVal !== '' || dateVal !== '' || sigcbDvVal !== '';
        const badge = document.getElementById('advancedFiltersBadge');
        if (badge) badge.classList.toggle('d-none', !hasActive);
        if (hasActive) {
            const collapseEl = document.getElementById('boletosAdvancedFilters');
            if (collapseEl && !collapseEl.classList.contains('show')) {
                bootstrap.Collapse.getOrCreateInstance(collapseEl).show();
            }
        }
    }

    function filterQuery(page = boletosPagination.page || 1) {
        const params = new URLSearchParams();
        const status = document.getElementById('filterStatus').value;
        const year = document.getElementById('filterYear').value;
        const typeId = document.getElementById('filterType').value;
        const companyId = document.getElementById('filterCompany').value;
        const accountantId = document.getElementById('filterAccountant').value;
        const cityId = document.getElementById('filterCity').value;
        const batchId = document.getElementById('filterBatch').value;
        const createdDate = document.getElementById('filterCreatedDate').value;

        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(boletosPagination.per_page || 50));
        if (status === 'overdue') {
            params.set('status', 'open');
            params.set('overdue', '1');
        } else if (status) {
            params.set('status', status);
        }
        if (year) params.set('exercise_year', year);
        if (typeId) params.set('contribution_type_id', typeId);
        if (companyId) params.set('company_id', companyId);
        if (accountantId) params.set('accountant_id', accountantId);
        if (cityId) params.set('city_id', cityId);
        if (batchId) params.set('billing_batch_id', batchId);
        if (createdDate) params.set('created_date', createdDate);
        const sigcbDv = document.getElementById('filterPatronalSigcbDv')?.value;
        if (sigcbDv) params.set('barcode_dv_geral', sigcbDv);

        return params.toString();
    }

    function toolQuery() {
        const params = new URLSearchParams(filterQuery());
        params.set('print_order', document.getElementById('toolsPrintOrder')?.value || 'city_accountant_company');
        if (document.getElementById('toolsPrintWithoutEmail')?.checked) {
            params.set('email_delivery', 'without_email');
        }
        return params;
    }

    function guiasToolQuery() {
        const params = new URLSearchParams(filterGuiasQuery());
        params.set('print_order', document.getElementById('toolsGuiasPrintOrder')?.value || 'city_accountant_company');
        if (document.getElementById('toolsGuiasPrintWithoutEmail')?.checked) {
            params.set('email_delivery', 'without_email');
        }
        return params;
    }

    function loadBoletos(page = boletosPagination.page || 1) {
        const query = filterQuery(page);
        boletosTableBody.innerHTML = '<tr><td colspan="12" class="text-muted">Carregando boletos...</td></tr>';

        return fetch(`/api/boletos/${query ? `?${query}` : ''}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }
                if (payload.meta?.sigcb_dv_scan_capped && payload.message) {
                    showToast(payload.message);
                }

                boletos = payload.data;
                boletosPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(boletosPagination.per_page || 50),
                    total: boletos.length,
                    total_pages: 1,
                };
                renderBoletos();
            })
            .catch(() => showToast('Não foi possível carregar boletos.'));
    }

    function selectedSitcsAccountId() {
        return Number(document.getElementById('sitcsAccount')?.value || 0);
    }

    function selectedRemittanceAccountId() {
        return selectedSitcsAccountId();
    }

    function loadEligibleRemittance(page = eligibleRemittancePagination.page || 1) {
        const bankAccountId = selectedRemittanceAccountId();

        if (!bankAccountId) {
            eligibleRemittancePagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
            ineligibleRemittanceBoletos = [];
            renderEligibleRemittance([]);
            return Promise.resolve();
        }

        const exerciseYear = document.getElementById('remittanceExerciseYear')?.value || '';
        const params = new URLSearchParams({
            bank_account_id: bankAccountId,
            page: String(Math.max(1, Number(page || 1))),
            per_page: String(eligibleRemittancePagination.per_page || 50),
        });
        if (exerciseYear) params.set('exercise_year', exerciseYear);

        return fetch(`/api/boletos/remittances/eligible/?${params.toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    eligibleRemittancePagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
                    ineligibleRemittanceBoletos = [];
                    renderEligibleRemittance([]);
                    return;
                }

                eligibleRemittanceBoletos = payload.data.boletos || [];
                ineligibleRemittanceBoletos = payload.data.invalid_boletos || [];
                eligibleRemittancePagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(eligibleRemittancePagination.per_page || 50),
                    total: eligibleRemittanceBoletos.length,
                    total_pages: 1,
                };
                renderEligibleRemittance(eligibleRemittanceBoletos);
            })
            .catch(() => showToast('Não foi possível carregar boletos elegíveis.'));
    }

    function loadRemittances() {
        const bankAccountId = selectedRemittanceAccountId();
        const params = new URLSearchParams();
        if (bankAccountId) {
            params.set('bank_account_id', String(bankAccountId));
        }
        const exerciseYear = document.getElementById('remittanceExerciseYear')?.value || '';
        if (exerciseYear) {
            params.set('exercise_year', exerciseYear);
        }
        const query = params.toString() ? `?${params.toString()}` : '';

        return fetch(`/api/boletos/remittances/${query}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderRemittances([]);
                    return;
                }

                renderRemittances(payload.data.remittances || []);
                populateRemittanceYearSelect(payload.data.eligible_years || []);
                const pendingBox = document.getElementById('remittancePendingSummary');
                const pendingCount = Number(payload.data?.pending_remittance_count || 0);
                if (pendingBox) {
                    if (pendingCount > 0) {
                        pendingBox.classList.remove('d-none');
                        pendingBox.textContent = pendingCount === 1
                            ? '1 guia nesta conta aguarda remessa (em aberto, sem nosso número). Clique em Gerar remessa para ver a lista — algumas podem aparecer em amarelo se houver pendência cadastral SITCS.'
                            : `${pendingCount} guias nesta conta aguardam remessa (em aberto, sem nosso número). Clique em Gerar remessa para ver a lista — algumas podem aparecer em amarelo se houver pendência cadastral SITCS.`;
                    } else {
                        pendingBox.classList.add('d-none');
                        pendingBox.textContent = '';
                    }
                }
            })
            .catch(() => showToast('Não foi possível carregar remessas.'));
    }

    function populateRemittanceYearSelect(years) {
        const select = document.getElementById('remittanceExerciseYear');
        if (!select) return;
        const current = select.value;
        const urlYear = new URLSearchParams(window.location.search).get('exercise_year') || '';
        const normalized = [...new Set(
            (years || [])
                .map((y) => Number(y))
                .filter((y) => y >= 1900 && y <= 9999),
        )];
        if (/^\d{4}$/.test(urlYear)) {
            normalized.push(Number(urlYear));
        }
        normalized.sort((a, b) => b - a);
        select.innerHTML = '<option value="">Todos</option>'
            + normalized.map((y) => `<option value="${escapeHtml(String(y))}">${escapeHtml(String(y))}</option>`).join('');
        const preferred = /^\d{4}$/.test(current) ? current : (/^\d{4}$/.test(urlYear) ? urlYear : '');
        if (preferred && normalized.includes(Number(preferred))) {
            select.value = preferred;
        }
    }

    function loadRemittanceItems(remittanceId) {
        if (!remittanceId) {
            renderRemittanceItems([], null);
            return Promise.resolve();
        }

        return fetch(`/api/boletos/remittances/items/?remittance_id=${encodeURIComponent(remittanceId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                renderRemittanceItems(
                    payload.data.items || [],
                    payload.data.remittance || null,
                    payload.data.pending_sitcs_confirmation_count
                );
            })
            .catch(() => showToast('Não foi possível carregar itens da remessa.'));
    }

    function refreshRemittancePanel() {
        if (!canRemittanceBoletos) {
            return Promise.resolve();
        }

        renderRemittanceItems([], null);
        return Promise.all([loadEligibleRemittance(), loadRemittances()]);
    }

    function openRemittanceConfirmModal() {
        const bankAccountId = selectedRemittanceAccountId();
        if (!bankAccountId) {
            showToast('Selecione uma conta Caixa SITCS.');
            return;
        }

        const loading = document.getElementById('remittanceConfirmLoading');
        const tableWrap = document.getElementById('remittanceConfirmTableWrap');
        const summary = document.getElementById('remittanceConfirmSummary');
        const confirmBtn = document.getElementById('confirmGenerateRemittanceButton');

        if (loading) loading.classList.remove('d-none');
        if (tableWrap) tableWrap.classList.add('d-none');
        if (summary) summary.textContent = '';
        if (confirmBtn) confirmBtn.disabled = true;

        const modal = new bootstrap.Modal(document.getElementById('remittanceConfirmModal'));
        modal.show();

        loadEligibleRemittance().then(() => {
            if (loading) loading.classList.add('d-none');
            if (tableWrap) tableWrap.classList.remove('d-none');
            const total = eligibleRemittancePagination.total || 0;
            const invalid = ineligibleRemittanceBoletos.length || 0;
            if (summary) {
                summary.textContent = total === 0
                    ? 'Nenhuma guia elegível para esta conta.'
                    : `${eligibleRemittanceBoletos.length} guia(s) válida(s) nesta página${invalid ? ` · ${invalid} não elegível(is)` : ''}`;
            }
            if (confirmBtn) confirmBtn.disabled = eligibleRemittanceBoletos.length === 0 && total === 0;
        });
    }

    function selectedInstructionAccountId() {
        return Number(document.getElementById('instructionAccount')?.value || 0);
    }

    function loadEligibleInstructions(page = eligibleInstructionPagination.page || 1) {
        const bankAccountId = selectedInstructionAccountId();

        if (!bankAccountId) {
            eligibleInstructionPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
            renderEligibleInstructions([]);
            return Promise.resolve();
        }

        const params = new URLSearchParams({
            bank_account_id: bankAccountId,
            page: String(Math.max(1, Number(page || 1))),
            per_page: String(eligibleInstructionPagination.per_page || 50),
        });

        return fetch(`/api/boletos/instructions/eligible/?${params.toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    eligibleInstructionPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
                    renderEligibleInstructions([]);
                    return;
                }

                eligibleInstructionBoletos = payload.data.boletos || [];
                eligibleInstructionPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(eligibleInstructionPagination.per_page || 50),
                    total: eligibleInstructionBoletos.length,
                    total_pages: 1,
                };
                renderEligibleInstructions(eligibleInstructionBoletos);
            })
            .catch(() => showToast('Não foi possível carregar boletos elegíveis para instrução.'));
    }

    function loadInstructions() {
        const bankAccountId = selectedInstructionAccountId();
        const query = bankAccountId ? `?bank_account_id=${encodeURIComponent(bankAccountId)}` : '';

        return fetch(`/api/boletos/instructions/${query}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderInstructions([]);
                    return;
                }

                renderInstructions(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar instruções.'));
    }

    function refreshInstructionPanel() {
        if (!canInstructionBoletos) {
            return Promise.resolve();
        }

        return Promise.all([loadEligibleInstructions(), loadInstructions()]);
    }

    function selectedInstructionBoletoIds() {
        return Array.from(document.querySelectorAll('.instruction-checkbox:checked'))
            .map((input) => Number(input.value))
            .filter(Boolean);
    }

    function generateInstruction() {
        const bankAccountId = selectedInstructionAccountId();
        const boletoIds = selectedInstructionBoletoIds();

        if (!bankAccountId) {
            showToast('Selecione uma conta bancária.');
            return;
        }

        if (!boletoIds.length) {
            showToast('Selecione ao menos um boleto elegível.');
            return;
        }

        const reason = document.getElementById('instructionReason').value || '';

        if (!reason.trim()) {
            showToast('Justificativa é obrigatória.');
            return;
        }

        return runWithLoading(() => fetch('/api/boletos/instructions/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({bank_account_id: bankAccountId, boleto_ids: boletoIds, instruction: 'cancel', reason}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.success ? payload.message : bankErrorMessage(payload, 'Não foi possível gerar a instrução.'));
                if (payload.success) {
                    document.getElementById('instructionReason').value = '';
                    refreshInstructionPanel();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível gerar a instrução.')), 'Gerando instrução bancária...');
    }

    function generateRemittance() {
        const bankAccountId = selectedRemittanceAccountId();

        if (!bankAccountId) {
            showToast('Selecione uma conta bancária.');
            return;
        }

        const exerciseYear = document.getElementById('remittanceExerciseYear')?.value || '';
        const body = {bank_account_id: bankAccountId};
        if (exerciseYear) body.exercise_year = Number(exerciseYear);

        const send = (payload) => fetch('/api/boletos/remittances/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success && payload.data?.requires_confirmation) {
                    const invalidCount = Number(payload.data.invalid_count || 0);
                    const validCount = Number(payload.data.valid_count || 0);
                    if (window.confirm(`${payload.message || 'Algumas guias ficarão fora.'}\n\nGerar remessa somente com ${validCount} guia(s) válida(s) e deixar ${invalidCount} fora?`)) {
                        return send({...body, ack_sitcs_exclusions: true});
                    }
                    return;
                }
                showToast(payload.message);
                if (payload.success) {
                    refreshRemittancePanel();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível gerar a remessa.'));

        return runWithLoading(() => send(body), 'Gerando remessa SITCS...');
    }

    function selectedReturnAccountId() {
        return selectedSitcsAccountId();
    }

    function loadReturns() {
        const bankAccountId = selectedReturnAccountId();
        const query = bankAccountId ? `?bank_account_id=${encodeURIComponent(bankAccountId)}` : '';

        return fetch(`/api/boletos/returns/${query}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderReturns([]);
                    return;
                }

                returnFiles = payload.data || [];
                renderReturns(returnFiles);
                renderReturnItems([]);
            })
            .catch(() => showToast('Não foi possível carregar retornos.'));
    }

    function loadReturnDivergences() {
        if (!canReconcileBoletos) {
            return Promise.resolve();
        }

        return fetch('/api/boletos/returns/divergences/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderReturnDivergences([]);
                    return;
                }

                returnDivergences = payload.data || [];
                renderReturnDivergences(returnDivergences);
            })
            .catch(() => showToast('Não foi possível carregar divergências.'));
    }

    function loadReturnItems(returnFileId) {
        return fetch(`/api/boletos/returns/items/?return_file_id=${encodeURIComponent(returnFileId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                renderReturnItems(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar itens do retorno.'));
    }

    function uploadReturn(event) {
        event.preventDefault();
        const form = document.getElementById('returnUploadForm');
        const formData = new FormData(form);
        formData.set('bank_account_id', String(selectedSitcsAccountId()));

        return runWithLoading(() => fetch('/api/boletos/returns/upload/', {
            method: 'POST',
            body: formData,
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    form.reset();
                    loadReturns();
                    loadReturnDivergences();
                    loadBoletos();
                    loadGuias();
                }
            })
            .catch(() => showToast('Não foi possível importar o retorno.')), 'Importando retorno SITCS...');
    }

    function uploadSitcsLog() {
        const bankAccountId = selectedSitcsAccountId();
        const fileInput = document.getElementById('sitcsLogFile');
        const resultEl = document.getElementById('sitcsLogResult');

        if (!bankAccountId) {
            showToast('Selecione a conta Caixa SITCS acima antes de importar.');
            return;
        }

        if (!fileInput?.files?.length) {
            showToast('Selecione o arquivo SITCS de confirmação (.RET, .RET.bin ou .REM.bin).');
            return;
        }

        const formData = new FormData();
        formData.append('bank_account_id', String(bankAccountId));
        formData.append('sitcs_log_file', fileInput.files[0]);

        return runWithLoading(() => fetch('/api/boletos/returns/sitcs-log/', {
            method: 'POST',
            body: formData,
        })
            .then((response) => response.json())
            .then((payload) => {
                if (payload.success) {
                    fileInput.value = '';
                    const data = payload.data || {};
                    const accepted = Number(data.total_ignored || 0);
                    const rejected = Number(data.total_divergent || 0);
                    showToast(rejected > 0
                        ? `Confirmação SITCS importada com ${rejected} guia(s) rejeitada(s).`
                        : (payload.message || 'Confirmação SITCS importada.'));
                    if (resultEl) {
                        const alertClass = rejected > 0 ? 'alert-warning' : 'alert-success';
                        const label = rejected > 0 ? 'Importado com rejeições' : 'Importado com sucesso';
                        resultEl.innerHTML = `<div class="alert ${alertClass} py-2 mb-0"><strong>${label}.</strong> ${accepted} guia(s) aceita(s) &middot; ${rejected} guia(s) rejeitada(s).</div>`;
                    }
                    loadReturns();
                    loadReturnDivergences();
                    loadBoletos();
                    loadGuias();
                    return;
                }

                showToast(payload.message);
                if (resultEl) {
                    resultEl.innerHTML = '';
                }
            })
            .catch(() => showToast('Não foi possível importar o LOG SITCS.')), 'Importando confirmação SITCS...');
    }

    function loadReconcileCandidates(itemId) {
        return fetch(`/api/boletos/returns/candidates/?return_item_id=${encodeURIComponent(itemId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const item = payload.data.item || {};
                const candidates = payload.data.candidates || [];
                document.getElementById('reconcileItemSummary').innerHTML = `
                    <div class="fw-semibold">Nosso número ${escapeHtml(item.nosso_numero || '-')} · ${money(item.paid_amount)} em ${dateLabel(item.paid_at)}</div>
                    <div class="small">${escapeHtml(item.message || '')}</div>
                `;
                fillSelect(document.getElementById('reconcile_boleto_id'), candidates, reconcileCandidateLabel, [], candidates.length ? 'Selecione' : 'Nenhum candidato encontrado');
                if (window.SindGSearchableSelect) {
                    window.SindGSearchableSelect.enhance(document.getElementById('reconcile_boleto_id'), {
                        placeholder: candidates.length ? 'Buscar boleto candidato' : 'Nenhum candidato encontrado',
                        emptyText: 'Nenhum candidato encontrado.',
                        allowClear: true,
                    });
                }
            })
            .catch(() => showToast('Não foi possível carregar candidatos.'));
    }

    function openReconcileModal(itemId) {
        const form = document.getElementById('reconcileForm');
        form.reset();
        document.getElementById('reconcile_item_id').value = itemId;
        document.getElementById('reconcile_action').value = 'apply_payment';
        document.getElementById('reconcileCandidateWrap').classList.remove('d-none');
        document.getElementById('reconcileItemSummary').textContent = 'Carregando item...';
        document.getElementById('reconcile_boleto_id').innerHTML = '<option value="">Carregando...</option>';
        reconcileModal.show();
        loadReconcileCandidates(itemId);
    }

    function submitReconciliation(event) {
        event.preventDefault();
        const id = document.getElementById('reconcile_item_id').value;
        const action = document.getElementById('reconcile_action').value;
        const payload = {
            action,
            reason: document.getElementById('reconcile_reason').value,
            boleto_id: action === 'apply_payment' ? Number(document.getElementById('reconcile_boleto_id').value || 0) : 0,
        };

        fetch(`/api/boletos/returns/reconcile/?item_id=${encodeURIComponent(id)}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    reconcileModal.hide();
                    loadReturnDivergences();
                    loadReturns();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível conciliar a divergência.'));
    }

    function openBatchModal() {
        const apiTypes = (boletoFormData.contribution_types || []).filter(
            (t) => Number(t.has_api_credentials || 0) === 1
        );
        const form = document.getElementById('batchForm');
        form.reset();
        resetBatchConfirm();
        batchDueDateUserEdited = false;
        delete form.dataset.forcedRegistrationMode;
        form.dataset.allowInstallments = '1';
        const modeRow = document.getElementById('batchRegistrationModeRow');
        if (modeRow) modeRow.classList.remove('d-none');
        const modalTitle = document.querySelector('#batchModal .modal-title');
        if (modalTitle) modalTitle.textContent = 'Gerar patronal';
        if (apiTypes.length === 0) {
            showToast('Nenhum tipo de contribuição com API bancária configurada. Configure em Cadastros Base → Integrações Bancárias.');
            return;
        }
        fillSelect(document.getElementById('batch_contribution_type_id'), apiTypes, (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
        fillSelect(document.getElementById('batch_accountant_ids'), boletoFormData.accountants || [], accountantLabel);
        refreshBatchCityOptions();
        refreshBatchExerciseOptions();
        refreshBatchCompanies();
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(document.getElementById('batch_accountant_ids'), {
                placeholder: 'Buscar e marcar escritórios',
                emptyText: 'Escritório não encontrado.',
                multiple: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('batch_city_ids'), {
                placeholder: 'Buscar e marcar cidades',
                emptyText: 'Cidade não encontrada.',
                multiple: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('batch_company_ids'), {
                placeholder: 'Buscar e adicionar contribuintes',
                emptyText: 'Contribuinte não encontrado.',
                multiple: true,
            });
        }
        syncBatchInstallmentFields();
        batchModal.show();
    }

    function openGuiasBatchModal() {
        const sitcsTypes = (boletoFormData.contribution_types || []).filter(
            (t) => Number(t.caixa_sitcs_enabled || 0) === 1
        );
        if (sitcsTypes.length === 0) {
            showToast('Nenhuma conta Caixa com Guias SITCS habilitado. Configure em Cadastros Base → Contas Bancárias.');
            return;
        }
        const form = document.getElementById('batchForm');
        form.reset();
        resetBatchConfirm();
        batchDueDateUserEdited = false;
        form.dataset.forcedRegistrationMode = 'cnab';
        form.dataset.allowInstallments = '0';
        const modeRow = document.getElementById('batchRegistrationModeRow');
        if (modeRow) modeRow.classList.add('d-none');
        const modalTitle = document.querySelector('#batchModal .modal-title');
        if (modalTitle) modalTitle.textContent = 'Gerar sindical';
        fillSelect(document.getElementById('batch_contribution_type_id'), sitcsTypes, (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
        fillSelect(document.getElementById('batch_accountant_ids'), boletoFormData.accountants || [], accountantLabel);
        refreshBatchCityOptions();
        refreshBatchExerciseOptions();
        refreshBatchCompanies();
        const saveBatchButton = document.getElementById('saveBatchButton');
        if (saveBatchButton) saveBatchButton.disabled = document.getElementById('batch_exercise_year')?.disabled ?? true;
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(document.getElementById('batch_accountant_ids'), {
                placeholder: 'Buscar e marcar escritórios',
                emptyText: 'Escritório não encontrado.',
                multiple: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('batch_city_ids'), {
                placeholder: 'Buscar e marcar cidades',
                emptyText: 'Cidade não encontrada.',
                multiple: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('batch_company_ids'), {
                placeholder: 'Buscar e adicionar contribuintes',
                emptyText: 'Contribuinte não encontrado.',
                multiple: true,
            });
        }
        syncBatchInstallmentFields();
        batchModal.show();
    }

    function refreshBatchRegistrationModeOptions() {
        const typeId = document.getElementById('batch_contribution_type_id')?.value || '';
        const type = contributionTypeById(typeId);
        const select = document.getElementById('batch_registration_mode');
        const hint = document.getElementById('batch_registration_hint');
        const button = document.getElementById('saveBatchButton');
        const options = [];

        if (!select) return;

        if (type && Number(type.has_api_credentials || 0) === 1) {
            options.push({
                value: 'api',
                label: 'Registrar pela API bancária',
                hint: 'A geração tentará registrar os boletos no banco imediatamente.',
            });
        }

        if (type && Number(type.cnab_supported || 0) === 1) {
            options.push({
                value: 'cnab',
                label: Number(type.has_api_credentials || 0) === 1
                    ? 'Gerar para remessa CNAB/manual'
                    : 'Gerar para remessa CNAB/manual (sem API configurada)',
                hint: 'Os boletos ficam internos até o operador gerar e transmitir a remessa CNAB.',
            });
        }

        select.innerHTML = '<option value="">Selecione a forma de registro</option>'
            + options.map((item) => `<option value="${escapeHtml(item.value)}">${escapeHtml(item.label)}</option>`).join('');
        select.disabled = options.length === 0;

        if (hint) {
            hint.textContent = options.length
                ? 'Escolha API somente quando as credenciais estiverem configuradas. Use CNAB apenas quando for gerar e transmitir remessa.'
                : 'Nenhum caminho bancário disponível. Configure Integrações Bancárias ou uma conta CNAB válida.';
        }

        if (button) {
            button.disabled = options.length === 0 || document.getElementById('batch_exercise_year')?.disabled || !select.value;
        }
    }

    function refreshBatchExerciseOptions() {
        const typeId = document.getElementById('batch_contribution_type_id')?.value || '';
        const years = yearsForContributionType(typeId);
        const select = document.getElementById('batch_exercise_year');
        const hint = document.getElementById('batch_exercise_hint');
        const button = document.getElementById('saveBatchButton');

        if (!select) return;

        select.innerHTML = years.map((year) => `<option value="${escapeHtml(year)}">${escapeHtml(year)}</option>`).join('');
        select.disabled = years.length === 0;
        if (hint) {
            hint.textContent = years.length
                ? 'Exercícios com CCT ativa para o tipo selecionado.'
                : 'Cadastre uma tabela CCT ativa para este tipo antes de gerar boletos.';
        }
        if (button) {
            const modeSelect = document.getElementById('batch_registration_mode');
            button.disabled = years.length === 0 || Boolean(modeSelect && (modeSelect.disabled || !modeSelect.value));
        }
        refreshBatchDueDatePrefill(true);
    }

    function refreshBatchCompanies() {
        const accountantIds = batchAccountantIdsSelected();
        const cityIds = batchCityIdsSelected();
        fillSelect(
            document.getElementById('batch_company_ids'),
            companiesForBatchSelection(accountantIds, cityIds),
            companyLabel,
            [],
            '',
            (c) => normalizeDocument(c.cnpj || '')
        );
        window.SindGSearchableSelect?.refreshAll();
    }

    function refreshBatchCityOptions() {
        const select = document.getElementById('batch_city_ids');
        if (!select) {
            return;
        }
        const selected = batchCityIdsSelected();
        fillSelect(select, boletoFormData.generation_cities || [], cityLabel, selected, '');
        window.SindGSearchableSelect?.refreshAll();
    }

    function resetBatchConfirm() {
        batchConfirming = false;
        batchPendingPayload = null;
        document.getElementById('batchFormFields')?.classList.remove('d-none');
        const confirmDiv = document.getElementById('batchConfirmContent');
        if (confirmDiv) { confirmDiv.classList.add('d-none'); confirmDiv.innerHTML = ''; }
        document.getElementById('batchBackButton')?.classList.add('d-none');
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = false; btn.textContent = 'Verificar'; }
    }

    function showBatchConfirmStep(count, isAllEligible, payload) {
        batchConfirming = true;
        batchPendingPayload = payload;
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');

        const typeText = document.getElementById('batch_contribution_type_id')?.selectedOptions[0]?.text || '-';
        const isGuia = isGuiasBatchPayload(payload);
        const generatedLabel = isGuia ? 'Guias a gerar' : 'Boletos a gerar';
        const autoRemittanceHint = isGuia && canRemittanceBoletos
            ? '<div class="form-hint text-info mt-2">Ao confirmar, o sistema também criará a remessa SITCS dessas guias e abrirá o download do arquivo.</div>'
            : '';
        const installmentCount = Math.min(3, Math.max(1, Number(payload.installment_count || 1)));
        const installmentDates = installmentCount > 1 && Array.isArray(payload.due_dates)
            ? payload.due_dates
            : [payload.due_date].filter(Boolean);
        const dueDateText = installmentDates.length
            ? installmentDates.map((date) => new Date(date + 'T12:00:00').toLocaleDateString('pt-BR')).join(', ')
            : '-';
        const boletoCount = count * installmentCount;
        const installmentRow = installmentCount > 1
            ? `<tr><th>Parcelas</th><td>${installmentCount}x — o valor da CCT é dividido em partes iguais</td></tr>`
            : '';
        const accountantIds = Array.isArray(payload.accountant_ids) ? payload.accountant_ids : [];
        const cityIds = Array.isArray(payload.city_ids) ? payload.city_ids : [];
        const accountantRow = accountantIds.length > 0
            ? `<tr><th>Escritórios</th><td>${escapeHtml(String(accountantIds.length))} selecionado(s)</td></tr>`
            : '';
        const cityRow = cityIds.length > 0
            ? `<tr><th>Cidades</th><td>${escapeHtml(String(cityIds.length))} selecionada(s)</td></tr>`
            : '';
        const emailDelivery = String(payload.email_delivery || '');
        const emailDeliveryLabel = emailDelivery === 'with_email'
            ? 'Somente com e-mail elegível'
            : (emailDelivery === 'without_email' ? 'Somente sem e-mail elegível (correio)' : '');
        const emailRow = emailDeliveryLabel
            ? `<tr><th>E-mail</th><td>${escapeHtml(emailDeliveryLabel)}</td></tr>`
            : '';
        const today = new Date().toISOString().slice(0, 10);
        const isPastDue = installmentDates.some((date) => date && date < today);
        const isWeekend = shiftDueDateToBusinessDay && installmentDates.some((date) => {
            const parsed = new Date(date + 'T12:00:00');
            return parsed.getDay() === 0 || parsed.getDay() === 6;
        });
        const scopeHints = [
            accountantIds.length ? 'nas carteiras selecionadas' : '',
            cityIds.length ? 'nas cidades selecionadas' : '',
        ].filter(Boolean).join(' e ');
        const warnings = [
            isAllEligible ? `<strong>Nenhum contribuinte selecionado.</strong> Serão gerados boletos para <strong>todos</strong> os ${escapeHtml(String(count))} contribuintes elegíveis${scopeHints ? ` ${scopeHints}` : ' do tipo selecionado'}.` : '',
            isPastDue ? `<strong>Vencimento anterior a hoje.</strong> Os boletos serão gerados já vencidos.` : '',
            isWeekend ? `<strong>Vencimento em fim de semana.</strong> O sistema adiará automaticamente para o próximo dia útil (feriados também são considerados por empresa).` : '',
        ].filter(Boolean).map((msg) => `<div class="form-hint text-warning mt-2">${msg}</div>`).join('');

        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <p class="mb-2">Confirme os dados antes de gerar:</p>
            <table class="table table-sm table-bordered mb-0">
                <tbody>
                    <tr><th class="w-40">Tipo</th><td>${escapeHtml(typeText)}</td></tr>
                    <tr><th>Exercício</th><td>${escapeHtml(String(payload.exercise_year))}</td></tr>
                    <tr><th>${installmentCount > 1 ? 'Vencimentos' : 'Vencimento'}</th><td>${escapeHtml(dueDateText)}</td></tr>
                    ${installmentRow}
                    ${accountantRow}
                    ${cityRow}
                    ${emailRow}
                    <tr><th>${generatedLabel}</th><td><strong>${escapeHtml(String(boletoCount))}</strong>${installmentCount > 1 ? ` <span class="text-muted">(${escapeHtml(String(count))} contribuintes)</span>` : ''}</td><td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary" id="btnBatchPreview">Ver</button></td></tr>
                </tbody>
            </table>${warnings}${autoRemittanceHint}`;
        confirmDiv.classList.remove('d-none');
        document.getElementById('btnBatchPreview')?.addEventListener('click', showBatchPreview);
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = false; btn.textContent = 'Confirmar e Gerar'; }
    }

    function showBatchPreview() {
        const toGenerate = batchDiagnosticRows.filter((r) => r.status === 'missing');
        const excluded   = batchDiagnosticRows.filter((r) => r.status !== 'missing');
        const rawDueDate = batchPendingPayload?.due_date || '';
        const weekendDueDate = Boolean(rawDueDate && (() => { const d = new Date(rawDueDate + 'T12:00:00'); return d.getDay() === 0 || d.getDay() === 6; })());
        const effectiveDueDateStr = (() => {
            if (!rawDueDate) return '-';
            const d = new Date(rawDueDate + 'T12:00:00');
            if (shiftDueDateToBusinessDay && weekendDueDate) {
                const day = d.getDay();
                if (day === 0) d.setDate(d.getDate() + 1); // domingo → segunda
                if (day === 6) d.setDate(d.getDate() + 2); // sábado → segunda
            }
            return d.toLocaleDateString('pt-BR');
        })();
        const dueDateLabel = effectiveDueDateStr + (shiftDueDateToBusinessDay && weekendDueDate ? ' <span class="text-muted small">(ajustado)</span>' : '');

        const statusBadge = (status) => {
            const map = {
                generated:       ['bg-success-lt text-success', 'Já gerado'],
                api_error:       ['bg-danger-lt text-danger',   'Erro API'],
                banking_invalid: ['bg-warning-lt text-warning', 'Cadastro inválido'],
                no_rate:         ['bg-secondary-lt text-muted', 'Sem CCT'],
            };
            const [cls, label] = map[status] || ['bg-secondary-lt text-muted', status];
            return `<span class="badge ${cls}">${label}</span>`;
        };

        const fmtBrl = (v) => v != null
            ? Number(v).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})
            : '—';

        const faixaKey = (r) => r.rate_range_start != null
            ? `${r.rate_range_start}|${r.rate_range_end ?? '+'}`
            : (r.company_size || '');

        const faixaLabel = (r) => {
            if (r.rate_range_start != null) {
                const fmt = (v) => Number(v).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL', minimumFractionDigits: 0, maximumFractionDigits: 0});
                return fmt(r.rate_range_start) + ' – ' + (r.rate_range_end != null ? fmt(r.rate_range_end) : '...');
            }
            return r.company_size || '—';
        };

        const previewInstallmentCount = Math.min(3, Math.max(1, Number(batchPendingPayload?.installment_count || 1)));
        const previewDates = previewInstallmentCount > 1 && Array.isArray(batchPendingPayload?.due_dates)
            ? batchPendingPayload.due_dates
            : [effectiveDueDateStr];
        const renderGenerateRows = (rows) => rows.length === 0
            ? '<tr><td colspan="6" class="text-muted text-center">Nenhum contribuinte encontrado para este filtro.</td></tr>'
            : rows.map((r) => {
                const porte = r.company_size || '—';
                const rangeTitle = r.rate_range_start != null ? faixaLabel(r) : '';
                const amounts = previewInstallmentCount > 1
                    ? splitInstallmentAmounts(r.amount, previewInstallmentCount)
                    : [r.amount];
                const amountHtml = previewInstallmentCount > 1
                    ? amounts.map((amount, index) => `<div>${escapeHtml(fmtBrl(amount))} <span class="text-muted">${index + 1}/${previewInstallmentCount}</span></div>`).join('')
                    : escapeHtml(fmtBrl(r.amount));
                const dateHtml = previewInstallmentCount > 1
                    ? previewDates.map((date) => `<div>${escapeHtml(new Date(date + 'T12:00:00').toLocaleDateString('pt-BR'))}</div>`).join('')
                    : dueDateLabel;
                return `<tr>
                    <td class="small">${escapeHtml(r.razao_social || '—')}</td>
                    <td class="text-muted small" style="white-space:nowrap">${escapeHtml(r.cnpj || '—')}</td>
                    <td class="small" style="white-space:nowrap">${amountHtml}</td>
                    <td class="small" style="white-space:nowrap">${dateHtml}</td>
                    <td class="small"${rangeTitle ? ` title="${escapeHtml(rangeTitle)}" style="cursor:help"` : ''}>${escapeHtml(porte)}</td>
                    <td class="small">${escapeHtml(r.accountant_name || '—')}</td>
                  </tr>`;
            }).join('');

        // Filter options for "Serão gerados"
        const genCountMap = (keyFn) => {
            const map = {};
            toGenerate.forEach((r) => { const v = keyFn(r) || ''; map[v] = (map[v] || 0) + 1; });
            return map;
        };
        const genAccountantCounts = genCountMap((r) => r.accountant_name || '');
        const genPorteCounts      = genCountMap((r) => r.company_size || '');
        const genFaixaCounts      = genCountMap(faixaKey);
        const genFaixaLabelMap    = {};
        toGenerate.forEach((r) => { genFaixaLabelMap[faixaKey(r)] = faixaLabel(r); });

        const genSelectOptions = (counts, labelFn, emptyLabel) => [
            `<option value="">Todos (${toGenerate.length})</option>`,
            ...Object.entries(counts)
                .sort((a, b) => a[0].localeCompare(b[0]))
                .map(([k, n]) => `<option value="${escapeHtml(k)}">${escapeHtml(labelFn(k) || emptyLabel)} (${n})</option>`),
        ].join('');

        const genFilterBar = toGenerate.length === 0 ? '' : `
            <div class="row g-2 mb-2">
                ${Object.keys(genAccountantCounts).length > 1 ? `<div class="col-auto">
                    <label class="form-label" for="bpGenFilterAccountant">Escritório</label>
                    <select class="form-select" id="bpGenFilterAccountant">${genSelectOptions(genAccountantCounts, (k) => k || 'Sem escritório', 'Sem escritório')}</select>
                </div>` : ''}
                <div class="col">
                    <label class="form-label" for="bpGenFilterCompany">Contribuinte</label>
                    <input type="search" class="form-control" id="bpGenFilterCompany" placeholder="Nome ou CNPJ…">
                </div>
                ${Object.keys(genFaixaCounts).length > 1 ? `<div class="col-auto">
                    <label class="form-label" for="bpGenFilterFaixa">Faixa</label>
                    <select class="form-select" id="bpGenFilterFaixa">${genSelectOptions(genFaixaCounts, (k) => genFaixaLabelMap[k] || k, '—')}</select>
                </div>` : ''}
                ${Object.keys(genPorteCounts).length > 1 ? `<div class="col-auto">
                    <label class="form-label" for="bpGenFilterPorte">Porte</label>
                    <select class="form-select" id="bpGenFilterPorte">${genSelectOptions(genPorteCounts, (k) => k || 'Sem porte', 'Sem porte')}</select>
                </div>` : ''}
            </div>`;

        const excludedStatusLabels = {
            generated:       'Já gerado',
            api_error:       'Erro API',
            banking_invalid: 'Cadastro inválido',
            no_rate:         'Sem CCT',
        };
        const excludedCounts = {};
        excluded.forEach((r) => { excludedCounts[r.status] = (excludedCounts[r.status] || 0) + 1; });

        const renderExcludedRows = (statusFilter) => {
            const filtered = statusFilter ? excluded.filter((r) => r.status === statusFilter) : excluded;
            return filtered.length === 0
                ? '<tr><td colspan="3" class="text-muted text-center">Nenhum contribuinte com este motivo.</td></tr>'
                : filtered.map((r) => `<tr>
                    <td class="small">${escapeHtml(r.razao_social || '—')}<div class="text-muted small">${documentInline(r.cnpj, 'CNPJ')}</div></td>
                    <td class="small" style="white-space:nowrap">${statusBadge(r.status)}</td>
                    <td class="small">${escapeHtml(r.reason || '—')}</td>
                  </tr>`).join('');
        };

        const excludedFilterOptions = [
            `<option value="">Todos (${excluded.length})</option>`,
            ...Object.entries(excludedStatusLabels)
                .filter(([k]) => (excludedCounts[k] || 0) > 0)
                .map(([k, label]) => `<option value="${k}">${escapeHtml(label)} (${excludedCounts[k]})</option>`),
        ].join('');

        const excludedFilterBar = excluded.length > 1 && Object.keys(excludedCounts).length > 1
            ? `<div class="mb-2"><label class="form-label" for="bpExcludedFilter">Filtrar por situação</label><select class="form-select" id="bpExcludedFilter">${excludedFilterOptions}</select></div>`
            : '';

        const fmtPct = (v) => Number(v || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 6}) + '%';
        const instructions = [
            batchDiagnosticType.instruction_1,
            batchDiagnosticType.instruction_2,
            batchDiagnosticType.instruction_3,
            batchDiagnosticType.instruction_4,
        ].filter(Boolean);
        const instructionBlock = instructions.length > 0 || batchDiagnosticType.fine_percent || batchDiagnosticType.monthly_interest_percent
            ? `<div class="card mb-3">
                <div class="card-body p-3">
                    <div class="row g-2">
                        ${instructions.map((t, i) => `<div class="col-12"><span class="text-muted small me-1">Instrução ${i + 1}:</span><span class="small">${escapeHtml(t)}</span></div>`).join('')}
                        ${Number(batchDiagnosticType.fine_percent || 0) > 0 ? `<div class="col-auto"><span class="text-muted small me-1">Multa:</span><span class="small">${escapeHtml(fmtPct(batchDiagnosticType.fine_percent))}</span></div>` : ''}
                        ${Number(batchDiagnosticType.monthly_interest_percent || 0) > 0 ? `<div class="col-auto"><span class="text-muted small me-1">Juros mensal:</span><span class="small">${escapeHtml(fmtPct(batchDiagnosticType.monthly_interest_percent))}</span></div>` : ''}
                    </div>
                </div>
               </div>`
            : '';

        document.getElementById('batchPreviewBody').innerHTML = instructionBlock + `
            <ul class="nav nav-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="bpTab-generate-btn" data-bs-toggle="tab"
                            data-bs-target="#bpTab-generate" type="button" role="tab">
                        Serão gerados <span class="badge bg-success-lt text-success ms-1">${toGenerate.length}</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="bpTab-excluded-btn" data-bs-toggle="tab"
                            data-bs-target="#bpTab-excluded" type="button" role="tab">
                        Ficaram de fora <span class="badge bg-secondary-lt text-muted ms-1">${excluded.length}</span>
                    </button>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane show active" id="bpTab-generate" role="tabpanel">
                    ${genFilterBar}
                    <div class="table-responsive">
                        <table class="table table-vcenter table-sm card-table" data-sindg-paginated data-page-size="25">
                            <thead><tr>
                                <th>Contribuinte</th><th>CNPJ</th><th>Valor</th>
                                <th>Vencimento</th><th>Faixa / Porte</th><th>Escritório</th>
                            </tr></thead>
                            <tbody id="bpGenerateTbody">${renderGenerateRows(toGenerate)}</tbody>
                        </table>
                    </div>
                </div>
                <div class="tab-pane" id="bpTab-excluded" role="tabpanel">
                    ${excludedFilterBar}
                    <div class="table-responsive">
                        <table class="table table-vcenter table-sm card-table" data-sindg-paginated data-page-size="25">
                            <thead><tr>
                                <th>Contribuinte</th><th>Situação</th><th>Motivo</th>
                            </tr></thead>
                            <tbody id="bpExcludedTbody">${renderExcludedRows('')}</tbody>
                        </table>
                    </div>
                </div>
            </div>`;

        window.SindGTablePager?.initAll(document.getElementById('batchPreviewBody'));

        const applyGenFilters = () => {
            const accountantVal = document.getElementById('bpGenFilterAccountant')?.value || '';
            const companyVal    = (document.getElementById('bpGenFilterCompany')?.value || '').toLowerCase().trim();
            const faixaVal      = document.getElementById('bpGenFilterFaixa')?.value || '';
            const porteVal      = document.getElementById('bpGenFilterPorte')?.value || '';
            const filtered = toGenerate.filter((r) => {
                if (accountantVal && (r.accountant_name || '') !== accountantVal) return false;
                if (companyVal && !((r.razao_social || '').toLowerCase().includes(companyVal) || (r.cnpj || '').includes(companyVal))) return false;
                if (faixaVal && faixaKey(r) !== faixaVal) return false;
                if (porteVal && (r.company_size || '') !== porteVal) return false;
                return true;
            });
            const tbdy = document.getElementById('bpGenerateTbody');
            if (tbdy) tbdy.innerHTML = renderGenerateRows(filtered);
            window.SindGTablePager?.initAll(document.getElementById('bpTab-generate'));
        };
        ['bpGenFilterAccountant', 'bpGenFilterFaixa', 'bpGenFilterPorte'].forEach((id) => {
            document.getElementById(id)?.addEventListener('change', applyGenFilters);
        });
        document.getElementById('bpGenFilterCompany')?.addEventListener('input', applyGenFilters);
        const bpAccountantEl = document.getElementById('bpGenFilterAccountant');
        if (bpAccountantEl && window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(bpAccountantEl, {
                placeholder: 'Buscar escritório',
                emptyText: 'Escritório não encontrado.',
                allowClear: true,
            });
        }

        document.getElementById('bpExcludedFilter')?.addEventListener('change', (e) => {
            const tbdy = document.getElementById('bpExcludedTbody');
            if (tbdy) tbdy.innerHTML = renderExcludedRows(e.target.value);
            window.SindGTablePager?.initAll(document.getElementById('bpTab-excluded'));
        });

        bootstrap.Modal.getOrCreateInstance(document.getElementById('batchPreviewModal')).show();
    }

    function showBatchInvalidPrecheck(invalidCount) {
        batchConfirming = false;
        batchPendingPayload = null;
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-danger mb-0">
                <div class="fw-semibold">${escapeHtml(String(invalidCount))} contribuinte(s) com cadastro inválido para registro bancário.</div>
                <div>Abra o diagnóstico de geração e filtre por <strong>Cadastro bancário inválido</strong> para corrigir os cadastros antes de gerar o lote.</div>
            </div>`;
        confirmDiv.classList.remove('d-none');
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = true; btn.textContent = 'Corrija os cadastros'; }
    }

    function showBatchSkippedCompanies(skipped, message) {
        batchConfirming = false;
        batchPendingPayload = null;
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const rows = skipped.slice(0, 40).map((item) => {
            const name = item.razao_social || `Contribuinte #${item.company_id || '?'}`;
            return `<tr>
                <td>${escapeHtml(name)}<div class="text-muted small">${escapeHtml(item.cnpj || '-')}</div></td>
                <td>${escapeHtml(item.reason || '-')}</td>
            </tr>`;
        }).join('');
        const extra = skipped.length > 40
            ? `<div class="form-hint mt-2">Mostrando 40 de ${escapeHtml(String(skipped.length))}. Ajuste o filtro ou cancele/remova boletos vigentes antes de gerar de novo.</div>`
            : '';
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-warning">
                <div class="fw-semibold">${escapeHtml(message || 'Nenhum boleto foi gerado.')}</div>
                <div class="small mt-1">Não é falha de CSRF nem de rede — a API respondeu e nenhum título novo foi criado. Se você removeu boletos da lista (exclusão segura), tente novamente após atualizar a página; boleto <strong>em aberto na lista</strong> ainda bloqueia nova geração até cancelar no banco.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Contribuinte</th><th>Motivo</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>${extra}`;
        confirmDiv.classList.remove('d-none');
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = false; btn.textContent = 'Voltar e ajustar'; }
    }

    function showBatchInvalidCompanies(invalidCompanies, message) {
        batchConfirming = false;
        batchPendingPayload = null;
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const rows = invalidCompanies.slice(0, 30).map((company) => {
            const issues = (company.issues || []).map((issue) => issue.label || issue.code).join('; ');
            return `<tr>
                <td>${escapeHtml(company.razao_social || '-')}<div class="text-muted small">${escapeHtml(company.cnpj || '-')}</div></td>
                <td>${escapeHtml(issues || '-')}</td>
            </tr>`;
        }).join('');
        const extra = invalidCompanies.length > 30
            ? `<div class="form-hint mt-2">Mostrando 30 de ${escapeHtml(String(invalidCompanies.length))} inválidos. Use o diagnóstico para ver todos.</div>`
            : '';
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-danger">
                <div class="fw-semibold">${escapeHtml(message || 'Cadastros inválidos para registro bancário.')}</div>
                <div>Corrija os contribuintes abaixo antes de gerar o lote.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Contribuinte</th><th>Pendência</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>${extra}`;
        confirmDiv.classList.remove('d-none');
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = true; btn.textContent = 'Corrija os cadastros'; }
    }

    function showBatchSitcsExclusions(invalidCompanies, message, validCount) {
        batchConfirming = true;
        batchPendingPayload = {...(batchPendingPayload || {}), ack_sitcs_exclusions: true};
        document.getElementById('batchFormFields')?.classList.add('d-none');
        document.getElementById('batchBackButton')?.classList.remove('d-none');
        const rows = invalidCompanies.slice(0, 40).map((company) => {
            const issues = (company.issues || []).map((issue) => issue.label || issue.code).join('; ');
            return `<tr>
                <td>${escapeHtml(company.razao_social || '-')}<div class="text-muted small">${escapeHtml(company.cnpj || '-')}</div></td>
                <td>${escapeHtml(issues || '-')}</td>
            </tr>`;
        }).join('');
        const extra = invalidCompanies.length > 40
            ? `<div class="form-hint mt-2">Mostrando 40 de ${escapeHtml(String(invalidCompanies.length))} excluídos. Corrija os cadastros e eles poderão entrar em uma próxima remessa.</div>`
            : '<div class="form-hint mt-2">Os contribuintes abaixo não serão gerados agora. Depois de corrigidos, poderão entrar em uma geração futura.</div>';
        const confirmDiv = document.getElementById('batchConfirmContent');
        confirmDiv.innerHTML = `
            <div class="alert alert-warning">
                <div class="fw-semibold">${escapeHtml(message || 'Alguns contribuintes ficarão fora da geração SITCS.')}</div>
                <div>${escapeHtml(String(validCount || 0))} guia(s) válida(s) podem ser geradas agora.</div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0">
                    <thead><tr><th>Contribuinte</th><th>Motivo</th></tr></thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>${extra}`;
        confirmDiv.classList.remove('d-none');
        const btn = document.getElementById('saveBatchButton');
        if (btn) { btn.disabled = Number(validCount || 0) <= 0; btn.textContent = 'Gerar apenas válidos'; }
    }

    function ensureApiProgressModal() {
        let modal = document.getElementById('apiGenerationProgressModal');
        if (!modal) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal modal-blur fade" id="apiGenerationProgressModal" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Registro bancário em andamento</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="fw-semibold" id="apiGenerationProgressTitle">0 / 0 registrados</div>
                                    <div class="text-muted small" id="apiGenerationProgressStatus">Processando...</div>
                                </div>
                                <div class="progress mb-3">
                                    <div class="progress-bar bg-orange" id="apiGenerationProgressBar" style="width:0%"></div>
                                </div>
                                <div class="row g-2 mb-3">
                                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-muted small">Registrados</div><div class="fw-semibold" id="apiGenerationRegistered">0</div></div></div>
                                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-muted small">Pendentes</div><div class="fw-semibold" id="apiGenerationPending">0</div></div></div>
                                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-muted small">Erros</div><div class="fw-semibold text-danger" id="apiGenerationErrors">0</div></div></div>
                                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="text-muted small">Total</div><div class="fw-semibold" id="apiGenerationTotal">0</div></div></div>
                                </div>
                                <div class="table-responsive d-none" id="apiGenerationErrorsWrap">
                                    <table class="table table-sm table-bordered mb-0">
                                        <thead><tr><th>Contribuinte</th><th>Erro</th></tr></thead>
                                        <tbody id="apiGenerationErrorsBody"></tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
                            </div>
                        </div>
                    </div>
                </div>
            `);
            modal = document.getElementById('apiGenerationProgressModal');
        }
        return modal;
    }

    function renderApiGenerationProgress(job) {
        const total = Number(job?.total || 0);
        const registered = Number(job?.registered || 0);
        const errors = Number(job?.errors || 0);
        const pending = Number(job?.pending || 0) + Number(job?.processing || 0);
        const done = registered + errors;
        const pct = total > 0 ? Math.min(100, Math.round((done / total) * 100)) : 0;
        document.getElementById('apiGenerationProgressTitle').textContent = `${registered} / ${total} registrados`;
        document.getElementById('apiGenerationProgressStatus').textContent = job?.status === 'completed' ? 'Concluído' : 'Processando em segundo plano';
        document.getElementById('apiGenerationProgressBar').style.width = `${pct}%`;
        document.getElementById('apiGenerationRegistered').textContent = String(registered);
        document.getElementById('apiGenerationPending').textContent = String(pending);
        document.getElementById('apiGenerationErrors').textContent = String(errors);
        document.getElementById('apiGenerationTotal').textContent = String(total);
        const errorItems = Array.isArray(job?.error_items) ? job.error_items : [];
        document.getElementById('apiGenerationErrorsWrap').classList.toggle('d-none', errorItems.length === 0);
        document.getElementById('apiGenerationErrorsBody').innerHTML = errorItems.map((item) => `
            <tr>
                <td>${escapeHtml(item.razao_social || '-')}<div class="text-muted small">${escapeHtml(item.cnpj || '')}</div></td>
                <td>${escapeHtml(item.error_message || '-')}</td>
            </tr>
        `).join('');
    }

    function hideBatchLoadingModal() {
        const el = document.getElementById('batchLoadingModal');
        if (!el) return;
        const instance = bootstrap.Modal.getInstance(el);
        if (instance) {
            instance.hide();
        }
        el.classList.remove('show');
        document.body.classList.remove('modal-open');
        document.querySelectorAll('.modal-backdrop').forEach((node) => node.remove());
    }

    function isApiGenerationJobComplete(job) {
        if (['completed', 'failed', 'cancelled'].includes(String(job?.status || ''))) {
            return true;
        }
        const total = Number(job?.total || 0);
        if (total <= 0) {
            return false;
        }
        const pending = Number(job?.pending || 0) + Number(job?.processing || 0);
        const done = Number(job?.registered || 0) + Number(job?.errors || 0);
        return pending === 0 && done >= total;
    }

    function openApiGenerationProgress(job) {
        hideBatchLoadingModal();
        const modal = ensureApiProgressModal();
        renderApiGenerationProgress(job || {});
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    function pollApiGenerationJob(jobId) {
        if (!jobId) return;
        fetch('/api/boletos/generation-jobs/process/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id: jobId, limit: 25}),
        })
            .then((response) => response.json())
            .then((payload) => {
                hideBatchLoadingModal();
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível consultar o progresso.');
                    return;
                }
                const job = payload.data || {};
                renderApiGenerationProgress(job);
                if (isApiGenerationJobComplete(job)) {
                    if (job.status !== 'completed') {
                        job.status = 'completed';
                        renderApiGenerationProgress(job);
                    }
                    showToast(`Processamento concluído: ${Number(job.registered || 0)} registrado(s), ${Number(job.errors || 0)} com erro.`);
                    loadBoletos();
                    return;
                }
                setTimeout(() => pollApiGenerationJob(jobId), 1500);
            })
            .catch(() => {
                hideBatchLoadingModal();
                setTimeout(() => pollApiGenerationJob(jobId), 3000);
            });
    }

    function submitBatch(event) {
        event.preventDefault();

        const button = document.getElementById('saveBatchButton');

        // Phase 2: confirmed — generate
        if (batchConfirming && batchPendingPayload) {
            button.disabled = true;
            button.textContent = 'Gerando...';
            const batchLoadingModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('batchLoadingModal'));
            const batchLoadingMsg   = document.getElementById('batchLoadingMessage');
            batchLoadingMsg.textContent = 'Gerando boletos…';
            batchLoadingModal.show();
            fetch('/api/boletos/generate/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(batchPendingPayload),
            })
                .then((response) => response.json())
                .then((result) => {
                    const data = result.data || {};
                    const invalidCompanies = Array.isArray(data.invalid_companies) ? data.invalid_companies : [];
                    const skipped = Array.isArray(data.skipped) ? data.skipped : [];
                    if (!result.success && invalidCompanies.length > 0) {
                        hideBatchLoadingModal();
                        button.disabled = false;
                        showToast(result.message || 'Cadastros inválidos para registro bancário.');
                        if (data.requires_confirmation) {
                            showBatchSitcsExclusions(invalidCompanies, result.message || '', Number(data.valid_count || 0));
                            return;
                        }
                        showBatchInvalidCompanies(invalidCompanies, result.message || '');
                        return;
                    }
                    if (!result.success && skipped.length > 0) {
                        hideBatchLoadingModal();
                        showBatchSkippedCompanies(skipped, result.message || 'Nenhum boleto foi gerado.');
                        showToast(result.message || 'Nenhum boleto foi gerado — veja os motivos no modal.');
                        return;
                    }
                    if (result.success && data.api_async && data.job_id) {
                        batchLoadingMsg.textContent = 'Registrando na API bancária…';
                        button.disabled = false;
                        batchModal.hide();
                        hideBatchLoadingModal();
                        showToast(result.message || 'Registro bancário iniciado em segundo plano.');
                        openApiGenerationProgress(data.job || {id: data.job_id, total: data.api_attempted || 0});
                        pollApiGenerationJob(data.job_id);
                        loadBoletos();
                        return;
                    }
                    hideBatchLoadingModal();
                    const apiErrors = Array.isArray(data.api_errors) ? data.api_errors : [];
                    const attempted = Number(data.api_attempted || 0);
                    const registered = Number(data.api_registered || 0);
                    let msg = result.message || (result.success ? 'Boletos gerados.' : 'Não foi possível gerar boletos.');
                    if (attempted > 0 && apiErrors.length > 0) {
                        const firstErr = apiErrors.find((e) => e.bank_error)?.bank_error;
                        msg += ` ${registered}/${attempted} registrado(s) via API.`;
                        if (firstErr?.action_hint) { msg += ' ' + firstErr.action_hint; }
                        const firstMsg = apiErrors[0]?.message;
                        if (firstMsg) { msg += ' Erro: ' + firstMsg; }
                    } else if (attempted > 0 && registered === attempted) {
                        msg += ` ${registered}/${attempted} registrado(s) via API.`;
                    }
                    if (result.success && isGuiasBatchPayload(batchPendingPayload)) {
                        button.textContent = 'Gerando remessa...';
                        return generateRemittanceForCreatedGuides(result, batchPendingPayload)
                            .finally(() => {
                                button.disabled = false;
                                batchModal.hide();
                                loadGuias();
                                if (canRemittanceBoletos) {
                                    loadRemittances();
                                }
                            });
                    }

                    button.disabled = false;
                    showToast(msg);
                    if (result.success) { batchModal.hide(); loadBoletos(); }
                    else { resetBatchConfirm(); }
                })
                .catch(() => {
                    hideBatchLoadingModal();
                    button.disabled = false;
                    showToast('Não foi possível gerar boletos.');
                    resetBatchConfirm();
                });
            return;
        }

        // Phase 1: gather payload and show confirmation
        const emailDelivery = document.getElementById('batch_email_delivery')?.value || '';
        const payload = {
            contribution_type_id: Number(document.getElementById('batch_contribution_type_id').value || 0),
            exercise_year: Number(document.getElementById('batch_exercise_year').value || 0),
            due_date: document.getElementById('batch_due_date').value,
            accountant_ids: batchAccountantIdsSelected(),
            city_ids: batchCityIdsSelected(),
            company_ids: selectedValues(document.getElementById('batch_company_ids')),
            registration_mode: document.getElementById('batchForm')?.dataset.forcedRegistrationMode
                || document.getElementById('batch_registration_mode')?.value || 'api',
        };
        if (emailDelivery === 'with_email' || emailDelivery === 'without_email') {
            payload.email_delivery = emailDelivery;
        }
        const scheduledPayload = batchInstallmentSchedule(payload);
        if (!scheduledPayload) {
            return;
        }

        if (payload.company_ids.length > 0) {
            batchDiagnosticRows = [];
            button.disabled = true;
            button.textContent = 'Verificando...';
            const diagParamsSpec = new URLSearchParams({
                contribution_type_id: String(payload.contribution_type_id),
                exercise_year: String(payload.exercise_year),
                due_date: String(payload.due_date || ''),
                all: '1',
            });
            appendAccountantIdsToSearchParams(diagParamsSpec, payload.accountant_ids);
            appendCityIdsToSearchParams(diagParamsSpec, payload.city_ids);
            if (payload.registration_mode) diagParamsSpec.set('registration_mode', String(payload.registration_mode));
            if (payload.email_delivery) diagParamsSpec.set('email_delivery', String(payload.email_delivery));
            fetch(`/api/boletos/generation-diagnostics/?${diagParamsSpec.toString()}`)
                .then((r) => r.json())
                .then((result) => {
                    button.disabled = false;
                    const allRows = result.data?.rows || [];
                    batchDiagnosticRows = allRows.filter((r) => payload.company_ids.includes(Number(r.company_id)));
                    batchDiagnosticType = result.data?.type || {};
                    const invalidCount = batchDiagnosticRows.filter((r) => r.status === 'banking_invalid').length;
                    const missingCount = batchDiagnosticRows.filter((r) => r.status === 'missing').length;
                    if (invalidCount > 0) {
                        if (missingCount <= 0) { showBatchInvalidPrecheck(invalidCount); return; }
                        showBatchConfirmStep(missingCount, false, payload);
                        batchPendingPayload = {...payload, ack_sitcs_exclusions: true};
                        document.getElementById('batchConfirmContent').insertAdjacentHTML('beforeend',
                            `<div class="form-hint text-warning mt-2">${invalidCount} contribuinte(s) ficarão fora por cadastro inválido — veja detalhes em <strong>Ver</strong>.</div>`);
                        return;
                    }
                    showBatchConfirmStep(missingCount || payload.company_ids.length, false, payload);
                })
                .catch(() => {
                    button.disabled = false;
                    button.textContent = 'Verificar';
                    showToast('Não foi possível verificar os contribuintes selecionados.');
                });
            return;
        }

        // No specific companies — fetch count from diagnostics
        button.disabled = true;
        button.textContent = 'Verificando...';
        const diagParams = new URLSearchParams({
            contribution_type_id: String(payload.contribution_type_id),
            exercise_year: String(payload.exercise_year),
            due_date: String(payload.due_date || ''),
            all: '1',
        });
        appendAccountantIdsToSearchParams(diagParams, payload.accountant_ids);
        appendCityIdsToSearchParams(diagParams, payload.city_ids);
        if (payload.registration_mode) diagParams.set('registration_mode', String(payload.registration_mode));
        if (payload.email_delivery) diagParams.set('email_delivery', String(payload.email_delivery));

        fetch(`/api/boletos/generation-diagnostics/?${diagParams.toString()}`)
            .then((r) => r.json())
            .then((result) => {
                button.disabled = false;
                batchDiagnosticRows = result.data?.rows || [];
                batchDiagnosticType = result.data?.type || {};
                const invalidCount = Number(result.data?.summary?.banking_invalid || 0);
                const missingCount = Number(result.data?.summary?.missing || 0);
                if (invalidCount > 0) {
                    if (missingCount <= 0) {
                        showBatchInvalidPrecheck(invalidCount);
                        return;
                    }
                    showBatchConfirmStep(missingCount, true, payload);
                    batchPendingPayload = {...payload, ack_sitcs_exclusions: true};
                    document.getElementById('batchConfirmContent').insertAdjacentHTML('beforeend',
                        `<div class="form-hint text-warning mt-2">${invalidCount} contribuinte(s) ficarão fora por cadastro inválido — veja detalhes em <strong>Ver</strong>.</div>`);
                    return;
                }
                const count = result.data?.summary?.missing ?? '?';
                showBatchConfirmStep(count, true, payload);
            })
            .catch(() => {
                button.disabled = false;
                button.textContent = 'Verificar';
                showToast('Não foi possível calcular o total de boletos.');
            });
    }

    function openGenerationDiagnosticModal() {
        const form = document.getElementById('generationDiagnosticForm');
        form.reset();
        fillSelect(document.getElementById('diagnostic_contribution_type_id'), boletoFormData.contribution_types || [], (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
        fillSelect(document.getElementById('diagnostic_accountant_id'), boletoFormData.accountants || [], accountantLabel, [], 'Todos os escritórios');
        fillSelect(document.getElementById('diagnostic_city_id'), boletoFormData.generation_cities || [], cityLabel, [], 'Todas as cidades');

        const currentType = document.getElementById('filterType')?.value || '';
        const currentYear = document.getElementById('filterYear')?.value || '';
        const currentAccountant = document.getElementById('filterAccountant')?.value || '';

        if (currentType) {
            document.getElementById('diagnostic_contribution_type_id').value = currentType;
        }
        if (currentAccountant) {
            document.getElementById('diagnostic_accountant_id').value = currentAccountant;
        }

        refreshDiagnosticExerciseOptions(currentYear);
        resetGenerationDiagnosticResults();

        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(document.getElementById('diagnostic_contribution_type_id'), {
                placeholder: 'Buscar tipo',
                emptyText: 'Tipo não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('diagnostic_accountant_id'), {
                placeholder: 'Buscar escritório',
                emptyText: 'Escritório não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('diagnostic_city_id'), {
                placeholder: 'Buscar cidade',
                emptyText: 'Cidade não encontrada.',
                allowClear: true,
            });
        }

        generationDiagnosticModal.show();
    }

    function refreshDiagnosticExerciseOptions(preferredYear = '') {
        const typeId = document.getElementById('diagnostic_contribution_type_id')?.value || '';
        const years = yearsForContributionType(typeId);
        const select = document.getElementById('diagnostic_exercise_year');
        const hint = document.getElementById('diagnostic_exercise_hint');
        const button = document.getElementById('loadGenerationDiagnosticButton');

        select.innerHTML = years.map((year) => {
            const selected = String(year) === String(preferredYear) ? ' selected' : '';
            return `<option value="${escapeHtml(year)}"${selected}>${escapeHtml(year)}</option>`;
        }).join('');
        select.disabled = years.length === 0;
        if (hint) {
            const hintText = years.length
                ? 'Exercícios com CCT ativa para o tipo selecionado.'
                : 'Cadastre uma tabela CCT ativa para este tipo antes de diagnosticar ou gerar boletos.';
            hint.setAttribute('aria-label', hintText);
            hint.setAttribute('data-bs-original-title', hintText);
            bootstrap.Tooltip.getOrCreateInstance(hint).setContent({'.tooltip-inner': hintText});
        }
        if (button) {
            button.disabled = years.length === 0;
        }
    }

    function resetGenerationDiagnosticResults() {
        document.querySelectorAll('[data-diagnostic-summary]').forEach((element) => {
            element.textContent = '0';
        });
        document.querySelectorAll('[data-diagnostic-money]').forEach((element) => {
            element.textContent = money(0);
        });
        document.getElementById('generationDiagnosticBody').innerHTML = '<tr><td colspan="7" class="text-muted">Informe tipo e exercício para carregar o diagnóstico.</td></tr>';
    }

    function submitGenerationDiagnostic(event) {
        event.preventDefault();
        loadGenerationDiagnostic(1);
    }

    function loadGenerationDiagnostic(page = generationDiagnosticPagination.page || 1) {
        const typeId = document.getElementById('diagnostic_contribution_type_id').value;
        const year = document.getElementById('diagnostic_exercise_year').value;
        const accountantId = document.getElementById('diagnostic_accountant_id').value;
        const cityId = document.getElementById('diagnostic_city_id').value;
        const statusFilter = document.getElementById('diagnostic_status_filter').value;
        const button = document.getElementById('loadGenerationDiagnosticButton');
        const params = new URLSearchParams({
            contribution_type_id: typeId,
            exercise_year: year,
            page: String(Math.max(1, Number(page || 1))),
            per_page: String(generationDiagnosticPagination.per_page || 50),
        });

        if (accountantId) {
            params.set('accountant_id', accountantId);
        }
        if (cityId) {
            params.append('city_ids[]', cityId);
        }
        if (statusFilter) {
            params.set('status', statusFilter);
        }

        button.disabled = true;
        fetch(`/api/boletos/generation-diagnostics/?${params.toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                button.disabled = false;
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o diagnóstico.');
                    return;
                }

                generationDiagnosticPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(generationDiagnosticPagination.per_page || 50),
                    total: (payload.data?.rows || []).length,
                    total_pages: 1,
                };
                renderGenerationDiagnostic(payload.data || {});
            })
            .catch(() => {
                button.disabled = false;
                showToast('Não foi possível carregar o diagnóstico.');
            });
    }

    function renderGenerationDiagnostic(data) {
        const summary = data.summary || {};
        document.querySelectorAll('[data-diagnostic-summary]').forEach((element) => {
            const key = element.dataset.diagnosticSummary;
            element.textContent = Number(summary[key] || 0).toLocaleString('pt-BR');
        });
        document.querySelectorAll('[data-diagnostic-money]').forEach((element) => {
            const key = element.dataset.diagnosticMoney;
            element.textContent = money(summary[key] || 0);
        });

        const rows = data.rows || [];
        const body = document.getElementById('generationDiagnosticBody');
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum contribuinte ativo vinculado a este tipo.</td></tr>';
            renderGenerationDiagnosticPagination();
            return;
        }

        body.innerHTML = rows.map((row) => {
            const city = [row.city_name, row.city_uf].filter(Boolean).join('/');
            const existing = row.existing_protocols ? `<div class="text-muted small">Protocolos: ${escapeHtml(row.existing_protocols)}</div>` : '';
            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(row.razao_social || '-')}</div>
                        <div class="text-muted small">${documentInline(row.cnpj, 'CNPJ')}</div>
                    </td>
                    <td>${escapeHtml(row.accountant_name || 'Sem escritório')}</td>
                    <td>${escapeHtml(city || 'Sem cidade')}</td>
                    <td>${escapeHtml(row.company_size || '-')}</td>
                    <td>${generationDiagnosticBadge(row.status)}${existing}</td>
                    <td>${row.amount === null || row.amount === undefined ? '-' : money(row.amount)}${row.rate_version ? `<div class="text-muted small">Versão ${escapeHtml(row.rate_version)}</div>` : ''}</td>
                    <td>${escapeHtml(row.reason || '-')}</td>
                </tr>
            `;
        }).join('');
        renderGenerationDiagnosticPagination();
    }

    function renderGenerationDiagnosticPagination() {
        generationDiagnosticPager = window.SindGTablePager?.init(document.getElementById('generationDiagnosticTable'), {
            serverSide: true,
            onPageChange: (state) => {
                generationDiagnosticPagination.per_page = state.pageSize;
                loadGenerationDiagnostic(state.page);
            },
        }) || generationDiagnosticPager;
        generationDiagnosticPager?.setServerData(generationDiagnosticPagination);
    }

    function openPaymentModal(item) {
        document.getElementById('paymentForm').reset();
        paymentAmountTouched = false;
        paymentPreviewData = null;
        currentPaymentItem = item;
        document.getElementById('payment_boleto_id').value = item.id;
        const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : Number(item.amount_original || 0);
        document.getElementById('amount_paid').value = totalDue.toFixed(2);
        document.getElementById('paid_at').value = new Date().toISOString().slice(0, 10);
        document.getElementById('payment_mode_updated').checked = true;
        document.getElementById('payment_settle_as_paid').checked = false;
        updatePaymentBankCancelOption();
        setPaymentChargePreview(null, 'Calculando total devido...');
        loadPaymentPreview();
        paymentModal.show();
    }

    function selectedPaymentMode() {
        return document.querySelector('input[name="payment_mode"]:checked')?.value || 'updated';
    }

    function syncPaymentSettleFlag() {
        const settle = selectedPaymentMode() === 'settle';
        document.getElementById('payment_settle_as_paid').checked = settle;
        updatePaymentBankCancelOption();
        return settle;
    }

    function isBankCancelAfterManualPaymentEligible() {
        return selectedPaymentMode() === 'settle'
            && currentPaymentItem
            && String(currentPaymentItem.status || '') === 'open'
            && String(currentPaymentItem.bank_registration_method || '') === 'api'
            && String(currentPaymentItem.nosso_numero || '').trim() !== '';
    }

    function updatePaymentBankCancelOption() {
        const wrapper = document.getElementById('paymentCancelBankWrapper');
        const checkbox = document.getElementById('payment_cancel_bank_after_manual');
        if (!wrapper || !checkbox) return;

        const eligible = isBankCancelAfterManualPaymentEligible();
        wrapper.classList.toggle('d-none', !eligible);
        checkbox.disabled = !eligible;
        checkbox.checked = eligible;
    }

    function suggestedPaymentAmountForMode() {
        if (!paymentPreviewData?.charges) {
            return 0;
        }

        if (selectedPaymentMode() === 'settle') {
            return Number(paymentPreviewData.original_amount || paymentPreviewData.charges.base_amount || 0);
        }

        return Number(paymentPreviewData.suggested_amount || paymentPreviewData.charges.total_amount || 0);
    }

    function applyPaymentModeSuggestion(force = false) {
        syncPaymentSettleFlag();
        const suggested = suggestedPaymentAmountForMode();
        if (suggested > 0 && (force || !paymentAmountTouched)) {
            document.getElementById('amount_paid').value = suggested.toFixed(2);
        }
    }

    function setPaymentChargePreview(data, fallback = '') {
        const box = document.getElementById('paymentChargePreview');
        if (!box) return;

        if (!data || !data.charges) {
            box.className = 'alert alert-info mb-0';
            box.textContent = fallback || 'Informe a data para calcular o total devido.';
            return;
        }

        const charges = data.charges;
        const chargesAmount = Number(charges.fine_amount || 0) + Number(charges.interest_amount || 0);
        const daysLate = Number(charges.days_late || 0);
        box.className = chargesAmount > 0 ? 'alert alert-warning mb-0' : 'alert alert-success mb-0';
        box.innerHTML = `
            <div class="d-flex flex-wrap gap-3 align-items-center">
                <div><strong>Total calculado:</strong> ${money(charges.total_amount)}</div>
                <div>Base ${money(charges.base_amount)}</div>
                <div>Encargos ${money(chargesAmount)}${daysLate > 0 ? ` (${daysLate} dias)` : ''}</div>
            </div>
        `;
    }

    function loadPaymentPreview() {
        const id = document.getElementById('payment_boleto_id')?.value;
        const paidAt = document.getElementById('paid_at')?.value;
        if (!id || !paidAt) {
            setPaymentChargePreview(null);
            return;
        }

        return fetch(`/api/boletos/payment-preview/?id=${encodeURIComponent(id)}&paid_at=${encodeURIComponent(paidAt)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    setPaymentChargePreview(null, payload.message || 'Não foi possível calcular a prévia.');
                    return;
                }

                paymentPreviewData = payload.data || null;
                setPaymentChargePreview(payload.data);
                applyPaymentModeSuggestion(false);
            })
            .catch(() => setPaymentChargePreview(null, 'Não foi possível calcular a prévia.'));
    }

    function openVoidPaymentModal(item) {
        document.getElementById('voidPaymentForm').reset();
        document.getElementById('void_boleto_id').value = item.id;
        document.getElementById('void_boleto_context').textContent =
            `Boleto ${item.protocol || item.id} — ${item.razao_social || ''} — valor pago ${money(item.amount_paid || 0)}`;
        voidPaymentModal.show();
    }

    function openRestoreVoidedModal(item) {
        document.getElementById('restoreVoidedForm').reset();
        document.getElementById('restore_voided_boleto_id').value = item.id;
        document.getElementById('restore_voided_context').textContent =
            `Restaurar boleto ${item.protocol || item.id} para a arrecadação?`;
        restoreVoidedModal.show();
    }

    function submitRestoreVoided(event) {
        event.preventDefault();
        const id = document.getElementById('restore_voided_boleto_id').value;

        fetch(`/api/boletos/void/restore/?id=${encodeURIComponent(id)}`, {
            method: 'PATCH',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Boleto restaurado.' : 'Não foi possível restaurar.'));
                if (payload.success) {
                    restoreVoidedModal.hide();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível restaurar o boleto.'));
    }

    function openEditDueDateModal(item) {
        document.getElementById('editDueDateForm').reset();
        document.getElementById('edit_due_date_boleto_id').value = item.id;
        document.getElementById('edit_due_date_context').textContent =
            `Boleto ${item.protocol || item.id} — vencimento atual: ${dateLabel(item.due_date)}`;

        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);

        const input = document.getElementById('edit_due_date_new_value');
        input.min = tomorrow.toISOString().slice(0, 10);
        input.value = '';
        editDueDateModal.show();
    }

    function submitEditDueDate(event) {
        event.preventDefault();

        const id = document.getElementById('edit_due_date_boleto_id').value;
        const newDueDate = document.getElementById('edit_due_date_new_value').value;
        const btn = event.target.querySelector('[type="submit"]');
        btn.disabled = true;

        fetch(`/api/boletos/due-date/?id=${encodeURIComponent(id)}`, {
            method: 'PATCH',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({new_due_date: newDueDate}),
        })
            .then((response) => response.json())
            .then((payload) => {
                btn.disabled = false;
                showToast(payload.success
                    ? (payload.message || 'Vencimento alterado.')
                    : bankErrorMessage(payload, 'Erro ao alterar vencimento.'));

                if (payload.success) {
                    editDueDateModal.hide();
                    loadBoletos();
                }
            })
            .catch(() => {
                btn.disabled = false;
                showToast('Erro de rede.');
            });
    }

    function openStatusModal(id, status) {
        document.getElementById('statusForm').reset();
        document.getElementById('status_boleto_id').value = id;
        document.getElementById('status_value').value = status;
        const item = [...boletos, ...guias].find((boleto) => Number(boleto.id) === Number(id));
        const hint = document.getElementById('status_hint');
        if (hint) {
            if (status === 'cancelled' && isApiRegistered(item)) {
                hint.textContent = 'Este boleto foi registrado via API. O cancelamento será enviado ao banco e o status local só será alterado se o banco confirmar.';
            } else if (status === 'open' && isApiRegistered(item)) {
                hint.textContent = 'Boleto registrado via API não deve ser reaberto apenas no SindG; gere um novo boleto para manter o banco consistente.';
            } else {
                hint.textContent = 'Informe apenas o motivo operacional da alteração de status.';
            }
        }
        statusModal.show();
    }

    let printBatchModal = null;

    function openPrintBatchWindow(queryFn, batchIndex) {
        const params = typeof queryFn === 'function' ? queryFn() : toolQuery();
        if (batchIndex !== undefined && batchIndex !== null) {
            params.set('batch_index', String(batchIndex));
        }
        const opened = window.open(`/app/boletos/impressao-lote/?${params.toString()}`, '_blank', 'noopener');
        if (opened) {
            showToast('Impressão do lote aberta em nova aba.');
        } else {
            showToast('Permita pop-ups para abrir a impressão em lote.');
        }
        return opened;
    }

    function renderPrintBatchPlan(data) {
        const info = document.getElementById('printBatchPlanInfo');
        const cap = document.getElementById('printBatchPlanCap');
        const table = document.getElementById('printBatchPlanTable');
        const rows = document.getElementById('printBatchPlanRows');
        const clearBtn = document.getElementById('printBatchClearMarksBtn');
        const total = Number(data.total_items || 0);
        const batchCount = Number(data.batch_count || 0);
        const printed = Number(data.printed_batch_count || 0);

        if (!info || !rows) {
            return;
        }

        if (total <= 0) {
            info.className = 'alert alert-warning py-2';
            info.textContent = 'Nenhum boleto imprimível para os filtros atuais.';
            table?.classList.add('d-none');
            if (clearBtn) clearBtn.disabled = true;
            if (cap) cap.classList.add('d-none');
            return;
        }

        info.className = 'alert alert-info py-2';
        info.textContent = `${total} boleto(s) em ${batchCount} lote(s) de até ${data.batch_size || 100}. Impressos marcados: ${printed}/${batchCount}.`;

        if (cap && data.scan_capped) {
            cap.classList.remove('d-none');
            cap.textContent = `Com o filtro de e-mail ativo, o plano considera no máximo ${data.scan_limit || 2000} registros na ordenação escolhida. Refine os filtros se faltar cobertura.`;
        } else if (cap) {
            cap.classList.add('d-none');
        }

        table?.classList.remove('d-none');
        rows.innerHTML = (data.batches || []).map((batch) => {
            const printed = Boolean(batch.printed);
            const statusBadge = printed
                ? `<span class="badge bg-green-lt">Impresso</span><div class="text-muted small">${escapeHtml(batch.printed_at || '')}</div>`
                : '<span class="badge bg-secondary-lt">Pendente</span>';
            const markBtn = printed
                ? ''
                : `<button class="btn btn-sm btn-outline-secondary" type="button" data-print-mark="${batch.batch_index}">Marcar impresso</button>`;
            const officeName = escapeHtml(batch.accountant_name || '—');
            const officeHint = batch.accountant_mixed ? '<div class="text-muted small">Mistura de carteiras neste recorte</div>' : '';
            return `<tr>
                <td>${escapeHtml(batch.label || '')}</td>
                <td>${officeName}${officeHint}</td>
                <td>${Number(batch.item_count || 0)}</td>
                <td>${statusBadge}</td>
                <td class="text-end text-nowrap">
                    <button class="btn btn-sm btn-primary" type="button" data-print-open="${batch.batch_index}">Imprimir</button>
                    ${markBtn}
                </td>
            </tr>`;
        }).join('');

        if (clearBtn) clearBtn.disabled = printed <= 0;
    }

    function loadPrintBatchPlan() {
        const queryFn = printBatchModal?._queryFn || toolQuery;
        const info = document.getElementById('printBatchPlanInfo');
        if (info) {
            info.textContent = 'Carregando plano...';
        }
        return fetch(`/api/boletos/tools/print-batches/?${queryFn().toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o plano de impressão.');
                    return;
                }
                const data = payload.data || {};
                printBatchModal._scopeHash = data.scope_hash || '';
                printBatchModal._filters = data.filters || {};
                renderPrintBatchPlan(data);
            })
            .catch(() => showToast('Erro ao carregar o plano de impressão.'));
    }

    function openPrintBatchModal(queryFn = toolQuery) {
        printBatchModal = printBatchModal || new bootstrap.Modal(document.getElementById('printBatchModal'));
        printBatchModal._queryFn = queryFn;
        loadPrintBatchPlan().then(() => printBatchModal.show());
    }

    function markPrintBatch(batchIndex) {
        if (!printBatchModal?._scopeHash || !printBatchModal?._filters) {
            return Promise.resolve();
        }
        return fetch('/api/boletos/tools/print-batch-mark/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                scope_hash: printBatchModal._scopeHash,
                batch_index: batchIndex,
                ...printBatchModal._filters,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível marcar o lote.');
                    return;
                }
                loadPrintBatchPlan();
            });
    }

    function clearPrintBatchMarks() {
        if (!printBatchModal?._scopeHash || !printBatchModal?._filters) {
            return;
        }
        fetch('/api/boletos/tools/print-batch-clear-marks/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                scope_hash: printBatchModal._scopeHash,
                ...printBatchModal._filters,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível limpar as marcações.');
                    return;
                }
                loadPrintBatchPlan();
            });
    }

    function printGuiasBatch() {
        openPrintBatchModal(guiasToolQuery);
    }

    function printBatch() {
        openPrintBatchModal(toolQuery);
    }

    function openCancelBatchModal() {
        const year = document.getElementById('filterYear').value;
        const typeId = document.getElementById('filterType').value;

        if (!year || !typeId) {
            showToast('Para cancelar em lote, filtre por exercício e tipo de contribuição.');
            return;
        }

        document.getElementById('cancelBatchForm').reset();
        cancelBatchModal.show();
    }

    function submitCancelBatch(event) {
        event.preventDefault();
        const params = toolQuery();
        const payload = {
            status: params.get('status') || '',
            exercise_year: params.get('exercise_year') || '',
            contribution_type_id: params.get('contribution_type_id') || '',
            company_id: params.get('company_id') || '',
            accountant_id: params.get('accountant_id') || '',
            print_order: params.get('print_order') || 'city_accountant_company',
            reason: document.getElementById('cancel_batch_reason').value,
        };

        fetch('/api/boletos/tools/cancel-batch/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Cancelamento em lote concluído.');
                if (payload.success) {
                    cancelBatchModal.hide();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível cancelar o lote filtrado.'));
    }

    function setSecondCopyPreview(data) {
        const charges = data.charges || {};
        document.getElementById('secondCopyBase').textContent = money(charges.base_amount);
        document.getElementById('secondCopyFine').textContent = money(charges.fine_amount);
        document.getElementById('secondCopyInterest').textContent = money(charges.interest_amount);
        document.getElementById('secondCopyDays').textContent = Number(charges.days_late || 0);
        document.getElementById('secondCopyTotal').textContent = money(charges.total_amount);
        document.getElementById('secondCopyPaid').textContent = money(data.amount_paid);
        document.getElementById('secondCopyBalance').textContent = money(data.balance_due);
        const pix = data.boleto?.pix_copy_paste || data.boleto?.pix_qr_code || '';
        document.getElementById('secondCopyPixBox').classList.toggle('d-none', pix === '');
        document.getElementById('secondCopyPixCopyPaste').value = pix;
    }

    function loadSecondCopyPreview() {
        const id = document.getElementById('second_copy_boleto_id').value;
        const referenceDate = document.getElementById('second_copy_reference_date').value;

        return fetch(`/api/boletos/second-copy/?id=${encodeURIComponent(id)}&reference_date=${encodeURIComponent(referenceDate)}`)
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    setSecondCopyPreview(payload.data);
                }
            })
            .catch(() => showToast('Não foi possível calcular a segunda via.'));
    }

    function openSitcsHomologationModal(item) {
        if (!canManageBoletos || !['open', 'partial'].includes(item.status)) {
            showToast('Homologação disponível apenas para guias em aberto ou parciais.');
            return;
        }
        document.getElementById('sitcsHomologationForm')?.reset();
        document.getElementById('sitcs_homologation_boleto_id').value = item.id;
        document.getElementById('sitcs_homologation_company').textContent = item.razao_social || 'Contribuinte';
        const nnInput = document.getElementById('sitcs_homologation_nosso_numero');
        const lastHint = document.getElementById('sitcs_homologation_nosso_hint_last');
        if (nnInput) nnInput.value = '';
        if (lastHint) {
            lastHint.textContent = '';
            lastHint.classList.add('d-none');
        }
        document.getElementById('sitcs_homologation_reference_date').value = new Date().toISOString().slice(0, 10);
        sitcsHomologationModal?.show();
        fetch(`/api/boletos/sitcs-homologation-suggested-nosso-numero/?id=${encodeURIComponent(item.id)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success || !nnInput) return;
                const suggested = String(payload.data?.suggested_nosso_numero ?? '');
                if (suggested !== '') {
                    nnInput.value = suggested;
                }
                const last = payload.data?.last_nosso_numero;
                if (lastHint && last != null && String(last) !== '') {
                    lastHint.textContent = ` Último no SindG nesta conta: ${last} → sugerido ${suggested}.`;
                    lastHint.classList.remove('d-none');
                } else if (lastHint) {
                    lastHint.textContent = ' Nenhum nosso número gravado ainda nesta conta — sugerido começar em 1.';
                    lastHint.classList.remove('d-none');
                }
            })
            .catch(() => {});
    }

    function openSecondCopyModal(item) {
        document.getElementById('secondCopyForm').reset();
        document.getElementById('second_copy_boleto_id').value = item.id;
        document.getElementById('second_copy_reference_date').value = new Date().toISOString().slice(0, 10);
        setSecondCopyPreview({charges: {}, amount_paid: 0, balance_due: 0});
        secondCopyModal.show();
        loadSecondCopyPreview();
    }

    function emailTemplateForType(typeId) {
        const map = boletoEmailDefaults.type_templates || {};
        const own = map[String(typeId)] || map[Number(typeId)] || null;
        if (own && String(own.default_subject || '').trim() !== '') {
            return {
                default_subject: own.default_subject || '',
                intro_text: own.intro_text || '',
                source: 'type',
            };
        }

        return {
            default_subject: boletoEmailDefaults.default_subject || 'Boleto de Contribuição — Vcto {vencimento}',
            intro_text: boletoEmailDefaults.intro_text || '',
            source: 'default',
        };
    }

    function applyEmailBatchTemplateFields(queryString) {
        const params = new URLSearchParams(queryString || '');
        const typeId = Number(params.get('contribution_type_id') || 0);
        const subjectEl = document.getElementById('emailBatch_subject');
        const messageEl = document.getElementById('emailBatch_message');
        const hint = document.getElementById('emailBatchTemplateHint');
        const subjectLabel = document.getElementById('emailBatchSubjectLabel');
        const mixed = typeId <= 0;
        let subject = '';
        let message = '';
        if (!mixed) {
            const template = emailTemplateForType(typeId);
            subject = template.default_subject || '';
            message = template.intro_text || '';
            if (hint) {
                hint.className = 'alert alert-light border mb-0';
                hint.textContent = template.source === 'type'
                    ? 'O filtro é um único tipo, com texto próprio. Os campos mostram esse texto, ainda com variáveis ({vencimento}, {contribuinte} e as demais). Sem alteração, cada boleto recebe o template do próprio tipo. Altere assunto ou mensagem somente para substituir em todo o lote.'
                    : 'O filtro é um único tipo, sem texto próprio. Os campos mostram o template padrão. Sem alteração, o lote usa o padrão. Altere assunto ou mensagem somente para substituir em todo o lote.';
            }
        } else if (hint) {
            hint.className = 'alert alert-info mb-0';
            hint.textContent = 'Os filtros misturam tipos de contribuição. Cada boleto usa o assunto, o texto, o botão e a assinatura do próprio tipo — ou o padrão, se o tipo não tiver texto. Não há um assunto único. Preencha assunto ou mensagem apenas se quiser substituir isso em todo o lote.';
        }
        if (subjectLabel) {
            subjectLabel.textContent = mixed ? 'Assunto (opcional)' : 'Assunto';
        }
        if (subjectEl) {
            subjectEl.value = subject;
            subjectEl.dataset.templateBaseline = subject;
            subjectEl.placeholder = mixed
                ? 'Vazio: cada boleto usa o assunto do próprio tipo.'
                : 'Variáveis como {vencimento} são trocadas em cada boleto.';
        }
        if (messageEl) {
            messageEl.value = message;
            messageEl.dataset.templateBaseline = message;
            messageEl.placeholder = mixed
                ? 'Vazio: cada boleto usa o texto do próprio tipo.'
                : 'Variáveis são trocadas em cada boleto. Limpe e envie só se quiser mensagem em branco em todo o lote.';
        }
    }

    function openEmailBoletoModal(item) {
        if (!emailBoletoModal) return;
        document.getElementById('emailBoletoForm').reset();
        document.getElementById('emailBoleto_id').value = item.id;
        const emails = resolveItemEmails(item);
        const template = emailTemplateForType(item.contribution_type_id);
        const toName = item.razao_social || '';
        document.getElementById('emailBoleto_to_email').value = emails.join(', ');
        document.getElementById('emailBoleto_to_name').value = toName;
        document.getElementById('emailBoleto_subject').value = renderBoletoEmailTemplate(template.default_subject || '', item, toName);
        document.getElementById('emailBoleto_message').value = renderBoletoEmailTemplate(template.intro_text || '', item, toName);
        const hint = document.getElementById('emailBoletoTemplateHint');
        if (hint) {
            const typeName = item.contribution_type_description || 'deste boleto';
            hint.classList.remove('d-none');
            hint.textContent = template.source === 'type'
                ? `Pré-preenchido com o texto de ${typeName}. O que você editar vale só para este envio. Botão e assinatura seguem o template desse tipo.`
                : `O tipo ${typeName} usa o template padrão. O que você editar no assunto ou na mensagem vale só para este envio.`;
        }
        emailBoletoModal.show();
    }

    function uniqueEmails(values) {
        const seen = new Set();
        return values.map((v) => String(v || '').trim())
            .filter((v) => v && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v))
            .filter((v) => {
                const key = v.toLowerCase();
                if (seen.has(key)) return false;
                seen.add(key);
                return true;
            });
    }

    function companyEmails(item) {
        const policy = boletoEmailDefaults.company_email_policy || 'email_1';
        if (policy === 'all') return uniqueEmails([item.email_1, item.email_2, item.email_3]);
        return uniqueEmails([item[policy]]);
    }

    function accountantEmails(item) {
        const policy = boletoEmailDefaults.accountant_email_policy || 'primary';
        const contacts = String(item.accountant_contact_emails || '')
            .split(',')
            .map((v) => v.trim())
            .filter(Boolean);
        const general = item.accountant_general_email || item.accountant_email || '';
        if (policy === 'general') return uniqueEmails([general]);
        if (policy === 'all') return uniqueEmails([...contacts, general]);
        return uniqueEmails([contacts[0] || general]);
    }

    function resolveItemEmails(item) {
        if ((boletoEmailDefaults.email_recipient || 'company') === 'accountant') {
            const accountant = accountantEmails(item);
            const company = companyEmails(item);
            const emails = [...accountant];
            if (Number(boletoEmailDefaults.include_company_copy || 0) === 1) {
                emails.push(...company);
            }
            return uniqueEmails(emails.length ? emails : company);
        }
        return companyEmails(item);
    }

    function submitEmailBoleto(event) {
        event.preventDefault();
        const btn = document.getElementById('emailBoletoSubmitBtn');

        return runButtonLoading(btn, () => fetch('/api/boletos/email/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                boleto_id: Number(document.getElementById('emailBoleto_id').value),
                to_email: document.getElementById('emailBoleto_to_email').value.trim(),
                to_name: document.getElementById('emailBoleto_to_name').value.trim(),
                subject: document.getElementById('emailBoleto_subject').value.trim(),
                message: document.getElementById('emailBoleto_message').value.trim(),
            }),
        })
            .then((r) => r.json())
            .then((payload) => {
                if (payload.success) {
                    emailBoletoModal.hide();
                    showToast(payload.message || 'Boleto enviado por e-mail.');
                } else {
                    showToast(payload.message || 'Erro ao enviar e-mail.');
                }
            })
            .catch(() => {
                showToast('Erro ao enviar e-mail. Verifique se o SMTP está configurado.');
            }), 'Enviando boleto por e-mail...');
    }

    function openEmailBatchModal(resetForm = true, queryFn = filterQuery) {
        if (!emailBatchModal) return;
        if (resetForm) {
            document.getElementById('emailBatchForm').reset();
            document.getElementById('emailBatchConsolidateWrap')?.classList.add('d-none');
            applyEmailBatchTemplateFields(queryFn());
        }
        const info = document.getElementById('emailBatchInfo');
        info.className = 'alert alert-info';
        info.textContent = 'Verificando destinatários...';
        setEmailBatchSummary({will_send: 0, recipient_count: 0, ignored_count: 0, dispatch_batches: []}, [], []);
        document.getElementById('emailBatchSubmitBtn').disabled = true;
        if (resetForm) {
            emailBatchModal.show();
        }
        emailBatchModal._activeQueryFn = queryFn;

        const params = new URLSearchParams(queryFn());
        if (document.getElementById('emailBatch_consolidate_by_accountant')?.checked) {
            params.set('consolidate_by_accountant', '1');
        }
        runWithLoading(() => fetch(`/api/boletos/email/batch/?${params.toString()}`)
            .then((r) => r.json())
            .then((payload) => {
                document.getElementById('emailBatchSubmitBtn').disabled = false;
                if (!payload.success) {
                    info.className = 'alert alert-warning';
                    info.textContent = payload.message || 'Não foi possível verificar destinatários.';
                    return;
                }
                const data = payload.data || {};
                const groupedPdf = Number(data.send_grouped_pdf || 0) === 1;
                const consolidateWrap = document.getElementById('emailBatchConsolidateWrap');
                const groupedPdfWrap = document.getElementById('emailBatchGroupedPdfWrap');
                if (groupedPdfWrap) {
                    groupedPdfWrap.classList.toggle('d-none', !groupedPdf);
                }
                if (consolidateWrap) {
                    consolidateWrap.classList.toggle('d-none', groupedPdf || Number(data.can_consolidate_by_accountant || 0) !== 1);
                }
                if (groupedPdf && document.getElementById('emailBatch_consolidate_by_accountant')) {
                    document.getElementById('emailBatch_consolidate_by_accountant').checked = false;
                }
                const toSend = Number(data.will_send || 0);
                const recipientCount = Number(data.recipient_count || 0);
                setEmailBatchSummary(data, data.sendable_preview || [], data.ignored_preview || []);
                if (toSend === 0) {
                    info.className = 'alert alert-warning';
                    info.textContent = 'Nenhum boleto em aberto/parcial com e-mail cadastrado nos filtros atuais.';
                    document.getElementById('emailBatchSubmitBtn').disabled = true;
                    return;
                }
                info.className = 'alert alert-info';
                const ignored = Number(data.ignored_count || 0);
                const parts = [];
                if (groupedPdf && Number(data.using_accountant || 0) > 0) {
                    const inboxes = Number(data.unique_accountant_inboxes || 0);
                    const smtp = Number(data.emails_estimated ?? data.recipient_count ?? 0);
                    parts.push(`${data.using_accountant} boleto(s) → ~${smtp} e-mail(s) ao escritório (${inboxes} caixa${inboxes === 1 ? '' : 's'})`);
                } else if (Number(data.using_accountant || 0) > 0) {
                    parts.push(`${data.using_accountant} destinatário(s) de escritório`);
                }
                if (Number(data.using_company || 0) > 0) parts.push(`${data.using_company} destinatário(s) de contribuinte`);
                if (Number(data.using_company_copy || 0) > 0) parts.push(`${data.using_company_copy} cópia(s) para contribuinte`);
                const skipNote = ignored > 0 ? ` ${ignored} boleto(s) serão ignorados; veja a lista ao lado.` : '';
                const capNote = Number(data.total_open_partial || 0) >= Number(data.capped_at || 0)
                    ? ` Limite de ${data.capped_at} boletos atingido; refine os filtros para continuar em outro envio.`
                    : '';
                const consolidateNote = Number(data.consolidate_by_accountant || 0) === 1
                    ? ' Consolidação por escritório ativa.'
                    : '';
                const pdfNote = groupedPdf
                    ? ' Modo agrupado: um link por pacote ao escritório (lista de detalhes: um boleto por linha).'
                    : '';
                info.textContent = groupedPdf
                    ? `${toSend} boleto(s) no lote, ~${recipientCount} disparo(s) SMTP: ${parts.join(', ')}.${skipNote}${capNote}${pdfNote}`
                    : `${toSend} boleto(s), ${recipientCount} destinatário(s): ${parts.join(', ')}.${skipNote}${capNote}${consolidateNote}`;
            })
            .catch(() => {
                document.getElementById('emailBatchSubmitBtn').disabled = false;
                info.className = 'alert alert-warning';
                info.textContent = 'Não foi possível verificar destinatários.';
            }), 'Verificando destinatários...');
    }

    function renderEmailDispatchPlan(batches) {
        const wrap = document.getElementById('emailBatchDispatchPlanWrap');
        const rows = document.getElementById('emailBatchDispatchPlanRows');
        if (!wrap || !rows) {
            return;
        }
        const list = Array.isArray(batches) ? batches : [];
        if (list.length === 0) {
            wrap.classList.add('d-none');
            rows.innerHTML = '';
            return;
        }
        wrap.classList.remove('d-none');
        rows.innerHTML = list.map((batch) => `<tr>
            <td>${escapeHtml(batch.label || '-')}</td>
            <td>${escapeHtml(batch.accountant_name || 'Sem escritório')}</td>
            <td>${Number(batch.item_count || 0)}</td>
        </tr>`).join('');
    }

    function setEmailBatchSummary(data, sendable, ignored) {
        emailBatchSendablePreview = sendable || [];
        emailBatchIgnoredPreview = ignored || [];
        renderEmailDispatchPlan(data.dispatch_batches);
        const sendableCount = Number(data.will_send || emailBatchSendablePreview.length || 0);
        const groupedPdf = Number(data.send_grouped_pdf || 0) === 1;
        const recipientCount = Number(data.recipient_count || 0);
        const ignoredCount = Number(data.ignored_count || emailBatchIgnoredPreview.length || 0);
        document.getElementById('emailBatchSendableCount').textContent = String(sendableCount);
        const recipientLabel = groupedPdf
            ? `${recipientCount} e-mail${recipientCount === 1 ? '' : 's'} (SMTP)`
            : `${recipientCount} destinatário${recipientCount === 1 ? '' : 's'}`;
        document.getElementById('emailBatchRecipientCount').textContent = recipientLabel;
        document.getElementById('emailBatchIgnoredCount').textContent = String(ignoredCount);
        document.getElementById('emailBatchSendableDetailsBtn').disabled = emailBatchSendablePreview.length === 0;
        document.getElementById('emailBatchIgnoredDetailsBtn').disabled = emailBatchIgnoredPreview.length === 0;
    }

    function openEmailBatchDetails(kind) {
        if (!emailBatchDetailsModal) return;
        const title = document.getElementById('emailBatchDetailsTitle');
        const head = document.getElementById('emailBatchDetailsHead');
        const rows = document.getElementById('emailBatchDetailsRows');
        const isIgnored = kind === 'ignored';
        const data = isIgnored ? emailBatchIgnoredPreview : emailBatchSendablePreview;
        title.textContent = isIgnored ? 'Boletos ignorados no lote' : 'Boletos que serão enviados';
        head.innerHTML = isIgnored
            ? '<tr><th>Contribuinte</th><th>Protocolo</th><th>Motivo</th><th>Ação</th></tr>'
            : '<tr><th>Contribuinte</th><th>Escritório</th><th>Protocolo</th><th>Destinatários</th></tr>';
        rows.innerHTML = data.length ? data.map((row) => {
            if (isIgnored) {
                return `<tr>
                    <td>${escapeHtml(row.contribuinte || '-')}<div class="text-muted">${escapeHtml(row.cnpj || '')}</div></td>
                    <td>${escapeHtml(row.protocol || '-')}</td>
                    <td>${escapeHtml(row.reason || '-')}</td>
                    <td class="text-nowrap">
                        ${row.company_id ? `<a class="btn btn-sm btn-outline-primary" href="/app/contribuintes/?edit_company_id=${encodeURIComponent(row.company_id)}">Contribuinte</a>` : ''}
                        ${row.accountant_id ? `<a class="btn btn-sm btn-outline-secondary ms-1" href="/app/escritorios/?edit_accountant_id=${encodeURIComponent(row.accountant_id)}">Escritório</a>` : ''}
                    </td>
                </tr>`;
            }
            return `<tr>
                <td>${escapeHtml(row.contribuinte || '-')}<div class="text-muted">${escapeHtml(row.cnpj || '')}</div></td>
                <td>${escapeHtml(row.accountant_name || 'Sem escritório')}</td>
                <td>${escapeHtml(row.protocol || '-')}</td>
                <td>${(row.recipients || []).map((r) => `<div>${escapeHtml(r.email || '')}<span class="text-muted"> · ${escapeHtml(r.source || '')}</span></div>`).join('')}</td>
            </tr>`;
        }).join('') : `<tr><td colspan="${isIgnored ? 4 : 4}" class="text-muted">Nenhum item para exibir.</td></tr>`;

        const pagerTable = document.getElementById('emailBatchDetailsTable');
        const pager = window.SindGTablePager?.init(pagerTable, {pageSize: 10});
        pager?.setPage(1);

        emailBatchDetailsModal.show();
    }

    function fillEmailHistorySelects() {
        const accountantSelect = document.getElementById('emailHistoryAccountant');
        const companySelect = document.getElementById('emailHistoryCompany');
        const typeSelect = document.getElementById('emailHistoryType');
        const yearSelect = document.getElementById('emailHistoryYear');
        if (!accountantSelect || !companySelect || !typeSelect || !yearSelect) {
            return;
        }

        const accountantId = accountantSelect.value;
        const companyId = companySelect.value;
        const typeId = typeSelect.value;
        const year = yearSelect.value;
        fillSelect(accountantSelect, boletoFormData.accountants || [], accountantLabel, accountantId ? [accountantId] : [], 'Todos');
        fillSelect(companySelect, boletoFormData.companies || [], companyLabel, companyId ? [companyId] : [], 'Todos', (company) => normalizeDocument(company.cnpj || ''));
        fillSelect(typeSelect, boletoFormData.contribution_types || [], typeLabel, typeId ? [typeId] : [], 'Todos');
        const years = filterYears('all');
        yearSelect.innerHTML = '<option value="">Todos</option>'
            + years.map((item) => `<option value="${item}"${String(item) === String(year) ? ' selected' : ''}>${item}</option>`).join('');

        if (!window.SindGSearchableSelect) {
            return;
        }

        window.SindGSearchableSelect.enhance(accountantSelect, {
            placeholder: 'Buscar escritório',
            emptyText: 'Escritório não encontrado.',
            allowClear: true,
            multiple: false,
        });
        window.SindGSearchableSelect.enhance(companySelect, {
            placeholder: 'Buscar contribuinte',
            emptyText: 'Contribuinte não encontrado.',
            allowClear: true,
            multiple: false,
        });
        window.SindGSearchableSelect.enhance(yearSelect, {
            placeholder: 'Buscar exercício',
            emptyText: 'Exercício não encontrado.',
            allowClear: true,
            multiple: false,
        });
        window.SindGSearchableSelect.enhance(typeSelect, {
            placeholder: 'Buscar tipo de contribuição',
            emptyText: 'Tipo não encontrado.',
            allowClear: true,
            multiple: false,
        });
    }

    function resetEmailHistoryFilters() {
        ['emailHistoryAccountant', 'emailHistoryCompany', 'emailHistoryYear', 'emailHistoryType', 'emailHistoryStatus'].forEach((id) => {
            const select = document.getElementById(id);
            if (select) {
                select.value = '';
            }
        });
        const dateFrom = document.getElementById('emailHistoryDateFrom');
        const dateTo = document.getElementById('emailHistoryDateTo');
        if (dateFrom) dateFrom.value = '';
        if (dateTo) dateTo.value = '';
        window.SindGSearchableSelect?.refreshAll();
    }

    function emailHistoryFilterParams() {
        const params = new URLSearchParams();
        const accountantId = document.getElementById('emailHistoryAccountant')?.value || '';
        const companyId = document.getElementById('emailHistoryCompany')?.value || '';
        const year = document.getElementById('emailHistoryYear')?.value || '';
        const typeId = document.getElementById('emailHistoryType')?.value || '';
        const status = document.getElementById('emailHistoryStatus')?.value || '';
        const dateFrom = document.getElementById('emailHistoryDateFrom')?.value || '';
        const dateTo = document.getElementById('emailHistoryDateTo')?.value || '';
        if (accountantId) params.set('accountant_id', accountantId);
        if (companyId) params.set('company_id', companyId);
        if (year) params.set('exercise_year', year);
        if (typeId) params.set('contribution_type_id', typeId);
        if (status) params.set('status', status);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        return params;
    }

    function emailHistoryQuery(page) {
        const params = emailHistoryFilterParams();
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(emailHistoryPagination.per_page || 50));
        return params.toString();
    }

    function openEmailHistoryPrint() {
        const dateFrom = document.getElementById('emailHistoryDateFrom')?.value || '';
        const dateTo = document.getElementById('emailHistoryDateTo')?.value || '';
        if (dateFrom && dateTo && dateFrom > dateTo) {
            showToast('A data inicial não pode ser maior que a data final.');
            return;
        }
        const url = `/app/boletos/email-historico-impressao/?${emailHistoryFilterParams().toString()}`;
        const opened = window.open(url, '_blank', 'noopener');
        if (!opened) {
            showToast('Permita pop-ups para abrir o relatório imprimível.');
        }
    }

    function emailHistoryDateLabel(value) {
        const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
        if (!match) {
            return dateLabel(value);
        }

        return `${match[3]}/${match[2]}/${match[1]}${match[4] ? ` ${match[4]}:${match[5]}` : ''}`;
    }

    function emailHistoryStatusBadge(status) {
        const normalized = String(status || '');
        const label = normalized === 'sent' ? 'Enviado' : (normalized === 'failed' ? 'Falhou' : (normalized || '-'));
        const tone = normalized === 'sent' ? 'bg-success-lt' : 'bg-danger-lt';
        return `<span class="badge ${tone}">${escapeHtml(label)}</span>`;
    }

    function emailHistoryAccountantLabel(rows) {
        const names = [...new Set((rows || []).map((row) => String(row.accountant_name || '').trim()).filter(Boolean))];
        if (names.length === 0) {
            return '—';
        }
        return names.join(', ');
    }

    function emailHistoryHasFilters() {
        return Boolean(
            document.getElementById('emailHistoryAccountant')?.value
            || document.getElementById('emailHistoryCompany')?.value
            || document.getElementById('emailHistoryYear')?.value
            || document.getElementById('emailHistoryType')?.value
            || document.getElementById('emailHistoryStatus')?.value
            || document.getElementById('emailHistoryDateFrom')?.value
            || document.getElementById('emailHistoryDateTo')?.value
        );
    }

    function renderEmailHistoryBoletoList(groupRows) {
        const items = groupRows.map((row) => {
            const protocol = escapeHtml(row.protocol || row.boleto_id || '-');
            const name = escapeHtml(row.razao_social || '-');
            return `<li class="mb-1"><span class="text-muted">${protocol}</span> — ${name}</li>`;
        }).join('');
        return `<ul class="list-unstyled small mb-0 mt-2 ps-1 border-start border-2 ms-1">${items}</ul>`;
    }

    function renderEmailHistorySingleRow(row) {
        return `
            <tr>
                <td>${emailHistoryDateLabel(row.created_at)}</td>
                <td>${escapeHtml(row.protocol || row.boleto_id || '-')}</td>
                <td>${escapeHtml(row.razao_social || '-')}</td>
                <td>${escapeHtml(row.accountant_name || '—')}</td>
                <td>${escapeHtml(row.recipient_email_masked || '-')}</td>
                <td>${escapeHtml(row.subject || '-')}</td>
                <td class="small text-muted">1 boleto</td>
                <td>${emailHistoryStatusBadge(row.status)}</td>
                <td>${escapeHtml(row.error_message || '')}</td>
                <td>${emailHistoryRetryCell(row)}</td>
            </tr>`;
    }

    function renderEmailHistoryGroupRow(head, groupRows, groupSize) {
        const nLabel = `${groupSize} boleto${groupSize === 1 ? '' : 's'}`;
        const details = `
            <details class="email-history-group-details">
                <summary class="user-select-none" style="cursor: pointer;">
                    <span class="badge bg-azure-lt me-1">1 e-mail</span>${nLabel}
                    <span class="text-muted small ms-1">— ver boletos</span>
                </summary>
                ${renderEmailHistoryBoletoList(groupRows)}
            </details>`;
        return `
            <tr class="email-history-group-row">
                <td>${emailHistoryDateLabel(head.created_at)}</td>
                <td colspan="2">${details}</td>
                <td>${escapeHtml(emailHistoryAccountantLabel(groupRows))}</td>
                <td>${escapeHtml(head.recipient_email_masked || '-')}</td>
                <td>${escapeHtml(head.subject || '-')}</td>
                <td class="small"><strong>1 e-mail</strong> · ${nLabel}</td>
                <td>${emailHistoryStatusBadge(head.status)}</td>
                <td>${escapeHtml(head.error_message || '')}</td>
                <td></td>
            </tr>`;
    }

    const emailHistoryRetryablePrefixes = [
        'O provedor SMTP recusou ou adiou',
        'O servidor SMTP não respondeu dentro do tempo limite',
        'Falha ao conectar ao servidor SMTP',
    ];

    function emailHistoryRetryCell(row) {
        if (row.status !== 'failed' || Number(row.has_later_log) === 1) return '';
        if (!emailHistoryRetryablePrefixes.some((prefix) => String(row.error_message || '').startsWith(prefix))) return '';
        if (Number(row.retry_ready) !== 1) {
            const at = new Date(String(row.created_at || '').replace(' ', 'T'));
            const hhmm = isNaN(at.getTime()) ? '' : new Date(at.getTime() + 3600 * 1000).toLocaleTimeString('pt-BR', {hour: '2-digit', minute: '2-digit'});
            return `<button type="button" class="btn btn-sm" disabled title="Disponível${hhmm ? ' às ' + hhmm : ' em até 1h'}">Tentar de novo${hhmm ? ` (${hhmm})` : ''}</button>`;
        }
        return `<button type="button" class="btn btn-sm btn-primary" data-email-history-retry="${Number(row.id)}">Tentar de novo</button>`;
    }

    function retryEmailHistoryItem(logId, button) {
        if (button) button.disabled = true;
        fetch('/api/boletos/email/history/retry', {
            method: 'POST',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({log_id: logId}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Concluído.');
                loadEmailHistory(emailHistoryPagination.page || 1);
            })
            .catch(() => {
                if (button) button.disabled = false;
                showToast('Não foi possível reenviar o e-mail.');
            });
    }

    document.getElementById('emailHistoryRows')?.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-email-history-retry]');
        if (btn && !btn.disabled) retryEmailHistoryItem(Number(btn.dataset.emailHistoryRetry), btn);
    });

    function updateEmailHistoryRetryAll() {
        const btn = document.getElementById('emailHistoryRetryAllButton');
        if (!btn) return;
        const onlyFailed = document.getElementById('emailHistoryStatus')?.value === 'failed';
        const n = onlyFailed ? document.querySelectorAll('#emailHistoryRows [data-email-history-retry]:not([disabled])').length : 0;
        btn.classList.toggle('d-none', n === 0);
        btn.textContent = `Reenviar todos (${n})`;
    }

    document.getElementById('emailHistoryRetryAllButton')?.addEventListener('click', (event) => {
        const btn = event.currentTarget;
        const ids = Array.from(document.querySelectorAll('#emailHistoryRows [data-email-history-retry]:not([disabled])'))
            .map((el) => Number(el.dataset.emailHistoryRetry));
        if (ids.length === 0) return;
        btn.disabled = true;
        btn.textContent = 'Reenviando…';
        fetch('/api/boletos/email/history/retry-all', {
            method: 'POST',
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify({log_ids: ids}),
        })
            .then((response) => response.json())
            .then((payload) => showToast(payload.message || 'Concluído.'))
            .catch(() => showToast('Não foi possível reenviar os e-mails.'))
            .finally(() => {
                btn.disabled = false;
                loadEmailHistory(emailHistoryPagination.page || 1);
            });
    });

    function renderEmailHistoryRows(data) {
        const rows = document.getElementById('emailHistoryRows');
        if (!rows) {
            return;
        }

        const perMessageId = new Map();
        const rowsByMessageId = new Map();
        data.forEach((row) => {
            const msgId = String(row.message_id || '').trim();
            if (msgId === '') {
                return;
            }
            perMessageId.set(msgId, (perMessageId.get(msgId) || 0) + 1);
            if (!rowsByMessageId.has(msgId)) {
                rowsByMessageId.set(msgId, []);
            }
            rowsByMessageId.get(msgId).push(row);
        });
        const emittedGroups = new Set();
        const htmlParts = [];
        data.forEach((row) => {
            const msgId = String(row.message_id || '').trim();
            const groupSize = msgId !== '' ? (perMessageId.get(msgId) || 1) : 1;
            if (msgId !== '' && groupSize > 1) {
                if (emittedGroups.has(msgId)) {
                    return;
                }
                emittedGroups.add(msgId);
                const groupRows = rowsByMessageId.get(msgId) || [row];
                groupRows.sort((a, b) => String(a.protocol || '').localeCompare(String(b.protocol || ''), 'pt-BR'));
                htmlParts.push(renderEmailHistoryGroupRow(groupRows[0], groupRows, groupSize));
                return;
            }
            htmlParts.push(renderEmailHistorySingleRow(row));
        });
        const emptyLabel = emailHistoryHasFilters()
            ? 'Nenhum e-mail encontrado para os filtros.'
            : 'Nenhum e-mail de boleto enviado ainda.';
        window.setTimeout(updateEmailHistoryRetryAll, 0);
        rows.innerHTML = htmlParts.length
            ? htmlParts.join('')
            : `<tr><td colspan="${emailHistoryColspan}" class="text-muted">${emptyLabel}</td></tr>`;
    }

    function renderEmailHistoryPagination() {
        const table = document.getElementById('emailHistoryTable');
        if (!table || !window.SindGTablePager) {
            return;
        }

        emailHistoryPager = window.SindGTablePager.init(table, {
            serverSide: true,
            pageSize: 50,
            onPageChange: (state) => {
                emailHistoryPagination.per_page = Number(state.pageSize) || 50;
                loadEmailHistory(state.page);
            },
        }) || emailHistoryPager;
        emailHistoryPager?.setServerData(emailHistoryPagination);
    }

    function loadEmailHistory(page = 1) {
        const rows = document.getElementById('emailHistoryRows');
        if (!rows) {
            return Promise.resolve();
        }

        const dateFrom = document.getElementById('emailHistoryDateFrom')?.value || '';
        const dateTo = document.getElementById('emailHistoryDateTo')?.value || '';
        if (dateFrom && dateTo && dateFrom > dateTo) {
            showToast('A data inicial não pode ser maior que a data final.');
            return Promise.resolve();
        }

        rows.innerHTML = `<tr><td colspan="${emailHistoryColspan}" class="text-muted">Carregando histórico...</td></tr>`;
        return fetch(`/api/boletos/email/history/?${emailHistoryQuery(page)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    rows.innerHTML = `<tr><td colspan="${emailHistoryColspan}" class="text-danger">${escapeHtml(payload.message || 'Não foi possível carregar o histórico.')}</td></tr>`;
                    emailHistoryPager?.setServerData(emailHistoryPagination);
                    return;
                }

                const data = payload.data || {};
                const list = Array.isArray(data.rows) ? data.rows : [];
                emailHistoryPagination = data.pagination || {
                    page: Number(page || 1),
                    per_page: Number(emailHistoryPagination.per_page || 50),
                    total: list.length,
                    total_pages: 1,
                };
                renderEmailHistoryRows(list);
                renderEmailHistoryPagination();
            })
            .catch(() => {
                rows.innerHTML = `<tr><td colspan="${emailHistoryColspan}" class="text-danger">Não foi possível carregar o histórico.</td></tr>`;
                emailHistoryPager?.setServerData(emailHistoryPagination);
            });
    }

    function openEmailHistoryModal() {
        if (!emailHistoryModal) return;
        emailHistoryModal.show();
        loadEmailHistory(1);
    }

    function submitEmailBatch(event) {
        event.preventDefault();
        const btn = document.getElementById('emailBatchSubmitBtn');
        const activeQueryFn = emailBatchModal._activeQueryFn || filterQuery;
        const params = new URLSearchParams(activeQueryFn());

        const groupedPdfActive = document.getElementById('emailBatchGroupedPdfWrap') && !document.getElementById('emailBatchGroupedPdfWrap').classList.contains('d-none');
        const subjectEl = document.getElementById('emailBatch_subject');
        const messageEl = document.getElementById('emailBatch_message');
        const subject = subjectEl?.value.trim() || '';
        const message = messageEl?.value.trim() || '';
        const subjectBaseline = (subjectEl?.dataset.templateBaseline || '').trim();
        const messageBaseline = (messageEl?.dataset.templateBaseline || '').trim();
        const overrideSubject = subject !== subjectBaseline;
        const overrideMessage = message !== messageBaseline;
        if (overrideSubject && subject === '') {
            const info = document.getElementById('emailBatchInfo');
            if (info) {
                info.className = 'alert alert-warning';
                info.textContent = 'Informe o assunto para substituir o template em todo o lote, ou restaure o texto sugerido.';
            }
            return Promise.resolve();
        }
        const sendLabel = 'Enviando lote por e-mail...';
        return runButtonLoading(btn, () => fetch(`/api/boletos/email/batch/?${params.toString()}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                use_type_templates: 1,
                override_subject: overrideSubject ? 1 : 0,
                override_message: overrideMessage ? 1 : 0,
                subject: overrideSubject ? subject : '',
                message: overrideMessage ? message : '',
                consolidate_by_accountant: document.getElementById('emailBatch_consolidate_by_accountant')?.checked ? 1 : 0,
            }),
        })
            .then(async (r) => {
                const raw = await r.text();
                let payload = null;
                try {
                    payload = raw ? JSON.parse(raw) : null;
                } catch (parseError) {
                    throw new Error(r.ok
                        ? 'Resposta inválida do servidor.'
                        : `Servidor respondeu ${r.status}. O envio pode ter expirado — confira o histórico de e-mails e reduza o lote se necessário.`);
                }
                if (!payload) {
                    throw new Error('Resposta vazia do servidor.');
                }
                return payload;
            })
            .then((payload) => {
                if (payload.success) {
                    emailBatchModal.hide();
                    showToast(payload.message || 'Lote enviado.');
                    loadBoletos();
                } else {
                    const info = document.getElementById('emailBatchInfo');
                    info.className = 'alert alert-warning';
                    info.textContent = payload.message || 'Erro ao enviar lote.';
                }
            })
            .catch((error) => {
                const base = error?.message || 'Erro de rede ao enviar lote.';
                const note = `${base} Se o lote for grande, filtre por escritório e tente novamente.`;
                const info = document.getElementById('emailBatchInfo');
                if (groupedPdfActive && info) {
                    info.className = 'alert alert-warning';
                    info.textContent = note;
                }
                showToast(note);
            }), sendLabel);
    }

    function isoDateOffset(days) {
        const date = new Date();
        date.setDate(date.getDate() + days);
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${date.getFullYear()}-${month}-${day}`;
    }

    const pollPaymentsFrom = document.getElementById('pollPaymentsFrom');
    const pollPaymentsTo = document.getElementById('pollPaymentsTo');
    if (pollPaymentsFrom && !pollPaymentsFrom.value) {
        pollPaymentsFrom.value = isoDateOffset(-7);
    }
    if (pollPaymentsTo && !pollPaymentsTo.value) {
        pollPaymentsTo.value = isoDateOffset(0);
    }

    function showPollPaymentsResult(message, tone) {
        const box = document.getElementById('pollPaymentsResult');
        if (!box) {
            showToast(message);
            return;
        }
        box.className = `alert alert-${tone} mx-3 mt-3 mb-0`;
        box.textContent = message;
        showToast(message);
    }

    document.getElementById('pollPaymentsButton')?.addEventListener('click', function () {
        const btn = this;
        const from = pollPaymentsFrom?.value || '';
        const to = pollPaymentsTo?.value || '';
        if (!from || !to || from > to) {
            showPollPaymentsResult('Informe um período válido para consultar as liquidações.', 'warning');
            return;
        }
        const spanDays = Math.round((new Date(`${to}T00:00:00`) - new Date(`${from}T00:00:00`)) / 86400000);
        if (spanDays > 14) {
            showPollPaymentsResult('O período máximo é de 15 dias.', 'warning');
            return;
        }

        runButtonLoading(btn, () => fetch('/api/boletos/poll-payments/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ from, to }),
        })
            .then((r) => r.json())
            .then((payload) => {
                const message = payload.message || 'Erro ao sincronizar pagamentos.';
                if (payload.success) {
                    const d = payload.data || {};
                    const tone = Number(d.errors || 0) > 0 || Number(d.pending || 0) > 0
                        ? 'warning'
                        : (Number(d.paid || 0) > 0 ? 'success' : 'info');
                    showPollPaymentsResult(message, tone);
                    if (Number(d.paid || 0) > 0) {
                        loadBoletos();
                    }
                } else {
                    showPollPaymentsResult(message, 'danger');
                }
            })
            .catch(() => {
                showPollPaymentsResult('Erro de rede ao sincronizar pagamentos. Se o período for longo, tente de novo: o Sicoob pode ainda estar gerando o arquivo.', 'danger');
            }), 'Consultando liquidações no Sicoob...');
    });

    window.syncBankStatus = function (boletoId, btn) {
        runButtonLoading(btn, () => fetch('/api/boletos/sync-bank-status/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ boleto_id: Number(boletoId) }),
        })
            .then((r) => r.json())
            .then((payload) => {
                if (payload.success) {
                    if (payload.data && payload.data.changed) {
                        loadBoletos();
                    } else {
                        showToast(payload.message || 'Status já estava atualizado.');
                    }
                } else {
                    showToast(bankErrorMessage(payload, 'Erro ao sincronizar.'));
                }
            })
            .catch(() => { showToast('Erro de rede.'); }), 'Sincronizando status bancário...');
    };

    document.getElementById('applyFiltersButton').addEventListener('click', (event) => {
        runButtonLoading(event.currentTarget, () => loadBoletos(1), 'Carregando boletos...');
    });
    document.getElementById('filterBatch')?.addEventListener('change', syncAdvancedFiltersBadge);
    document.getElementById('filterCreatedDate')?.addEventListener('change', syncAdvancedFiltersBadge);
    document.getElementById('filterPatronalSigcbDv')?.addEventListener('change', syncAdvancedFiltersBadge);
    document.getElementById('applyGuiasFiltersButton')?.addEventListener('click', (event) => {
        runButtonLoading(event.currentTarget, () => loadGuias(1), 'Carregando guias...');
    });
    document.getElementById('printGuiasBatchButton')?.addEventListener('click', printGuiasBatch);
    document.getElementById('printBatchButton')?.addEventListener('click', printBatch);
    document.getElementById('printBatchClearMarksBtn')?.addEventListener('click', clearPrintBatchMarks);
    document.getElementById('printBatchPlanRows')?.addEventListener('click', (event) => {
        const openBtn = event.target.closest('[data-print-open]');
        if (openBtn) {
            openPrintBatchWindow(printBatchModal?._queryFn || toolQuery, openBtn.getAttribute('data-print-open'));
            return;
        }
        const markBtn = event.target.closest('[data-print-mark]');
        if (markBtn) {
            markPrintBatch(Number(markBtn.getAttribute('data-print-mark') || 0));
        }
    });

    <?php if ($canManage): ?>
    document.getElementById('statusForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const id = document.getElementById('status_boleto_id').value;
        const payload = {
            status: document.getElementById('status_value').value,
            notes: document.getElementById('status_notes').value,
        };

        fetch(`/api/boletos/status/?id=${encodeURIComponent(id)}`, {
            method: 'PATCH',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.success
                    ? payload.message
                    : bankErrorMessage(payload, payload.message || 'Não foi possível atualizar o status.'));
                if (payload.success) {
                    statusModal.hide();
                    loadBoletos();
                    loadGuias();
                }
            })
            .catch(() => showToast('Não foi possível atualizar o status.'));
    });
    document.getElementById('cancelBatchButton')?.addEventListener('click', openCancelBatchModal);
    document.getElementById('cancelBatchForm')?.addEventListener('submit', submitCancelBatch);
    <?php endif; ?>

    <?php if ($canPayment): ?>
    document.getElementById('paymentForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const id = document.getElementById('payment_boleto_id').value;
        const payload = {
            paid_at: document.getElementById('paid_at').value,
            amount_paid: document.getElementById('amount_paid').value,
            payment_notes: document.getElementById('payment_notes').value,
            settle_as_paid: document.getElementById('payment_settle_as_paid').checked,
            cancel_bank_boleto_after_manual_payment: document.getElementById('payment_cancel_bank_after_manual')?.checked || false,
        };

        fetch(`/api/boletos/payment/?id=${encodeURIComponent(id)}`, {
            method: 'PATCH',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    paymentModal.hide();
                    loadBoletos();
                    loadGuias();
                }
            })
            .catch(() => showToast('Não foi possível registrar a baixa.'));
    });
    document.getElementById('paid_at')?.addEventListener('change', () => {
        paymentPreviewData = null;
        setPaymentChargePreview(null, 'Calculando total devido...');
        loadPaymentPreview();
    });
    document.getElementById('amount_paid')?.addEventListener('input', () => {
        paymentAmountTouched = true;
        syncPaymentSettleFlag();
    });
    document.querySelectorAll('input[name="payment_mode"]').forEach((input) => {
        input.addEventListener('change', () => {
            paymentAmountTouched = false;
            applyPaymentModeSuggestion(true);
        });
    });
    <?php endif; ?>

    <?php if ($canVoidPayment): ?>
    document.getElementById('voidPaymentForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const id = document.getElementById('void_boleto_id').value;
        const payload = {
            reason: document.getElementById('void_reason').value,
        };

        fetch(`/api/boletos/void/?id=${encodeURIComponent(id)}`, {
            method: 'PATCH',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Boleto desconsiderado.' : 'Não foi possível desconsiderar.'));
                if (payload.success) {
                    voidPaymentModal.hide();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível desconsiderar o boleto.'));
    });
    document.getElementById('restoreVoidedForm').addEventListener('submit', submitRestoreVoided);
    <?php endif; ?>

    function deleteBoleto(id) {
        const confirmed = window.confirm(
            'Remover este boleto da plataforma?\n\n'
            + 'Ele deixa de aparecer no SindG. O título no banco não é cancelado e pode continuar sendo pago. '
            + 'Não será emitido outro boleto para o mesmo contribuinte, tipo, exercício e faixa.'
        );
        if (!confirmed) {
            return;
        }

        fetch(`/api/boletos/delete/?id=${encodeURIComponent(id)}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: '{}',
        })
            .then((response) => response.json().then((payload) => payload).catch(() => null))
            .then((payload) => {
                if (!payload) {
                    showToast('Não foi possível remover o boleto.');
                    return;
                }
                showToast(payload.message || (payload.success ? 'Boleto removido da plataforma.' : 'Não foi possível remover o boleto.'));
                if (payload.success) {
                    loadBoletos();
                    loadGuias();
                }
            })
            .catch(() => showToast('Não foi possível remover o boleto.'));
    }

    boletosTableBody.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) {
            return;
        }

        const id = Number(button.dataset.id);
        const item = boletos.find((boleto) => Number(boleto.id) === id);

        if (!item) {
            showToast('Boleto não encontrado na lista.');
            return;
        }

        if (button.dataset.action === 'details') {
            openBoletoDetails(item);
            return;
        }

        if (button.dataset.action === 'payment') {
            openPaymentModal(item);
            return;
        }

        if (button.dataset.action === 'void-payment') {
            openVoidPaymentModal(item);
            return;
        }

        if (button.dataset.action === 'restore-voided') {
            openRestoreVoidedModal(item);
            return;
        }

        if (button.dataset.action === 'second-copy') {
            openSecondCopyModal(item);
            return;
        }

        if (button.dataset.action === 'cancel') {
            openStatusModal(id, 'cancelled');
            return;
        }

        if (button.dataset.action === 'reopen') {
            if (isApiRegistered(item)) {
                showToast('Boleto registrado via API não pode ser reaberto apenas no SindG. Gere um novo boleto.');
                return;
            }
            openStatusModal(id, 'open');
            return;
        }

        if (button.dataset.action === 'edit-due-date') {
            openEditDueDateModal(item);
            return;
        }

        if (button.dataset.action === 'email-boleto') {
            openEmailBoletoModal(item);
            return;
        }

        if (button.dataset.action === 'sync-bank') {
            syncBankStatus(id, button);
            return;
        }

        if (button.dataset.action === 'delete') {
            deleteBoleto(id);
        }
    });

    document.getElementById('guiasTableBody')?.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');
        if (!button) return;
        const id = Number(button.dataset.id);
        const item = guias.find((g) => Number(g.id) === id);
        if (!item) { showToast('Guia nao encontrada na lista.'); return; }
        if (button.dataset.action === 'details') { openBoletoDetails(item); return; }
        if (button.dataset.action === 'second-copy') { openSecondCopyModal(item); return; }
        if (button.dataset.action === 'homologation-sitcs') { openSitcsHomologationModal(item); return; }
        if (button.dataset.action === 'payment') { openPaymentModal(item); return; }
        if (button.dataset.action === 'void-payment') { openVoidPaymentModal(item); return; }
        if (button.dataset.action === 'restore-voided') { openRestoreVoidedModal(item); return; }
        if (button.dataset.action === 'cancel') { openStatusModal(id, 'cancelled'); return; }
        if (button.dataset.action === 'reopen') {
            if (isApiRegistered(item)) {
                showToast('Boleto registrado via API não pode ser reaberto apenas no SindG. Gere um novo boleto.');
                return;
            }
            openStatusModal(id, 'open');
            return;
        }
        if (button.dataset.action === 'email-boleto') { openEmailBoletoModal(item); return; }
        if (button.dataset.action === 'delete') { deleteBoleto(id); }
    });

    function guiasDeleteRequestBody(mode, expectedTotal) {
        const params = new URLSearchParams(filterGuiasQuery());
        params.delete('page');
        params.delete('per_page');
        const body = {mode};
        params.forEach((value, key) => {
            body[key] = value;
        });
        if (expectedTotal !== undefined && expectedTotal !== null) {
            body.expected_total = expectedTotal;
        }
        return body;
    }

    function selectedGuiasFilterLabel(id) {
        const select = document.getElementById(id);
        const text = select?.selectedOptions?.[0]?.textContent?.trim() || '';
        return text || 'Todos';
    }

    function guiasFilterSummary() {
        return [
            ['Status', selectedGuiasFilterLabel('filterGuiasStatus')],
            ['Tipo', selectedGuiasFilterLabel('filterGuiasType')],
            ['Exercício', selectedGuiasFilterLabel('filterGuiasYear')],
            ['Lote', selectedGuiasFilterLabel('filterGuiasLote')],
            ['Escritório', selectedGuiasFilterLabel('filterGuiasAccountant')],
            ['Contribuinte', selectedGuiasFilterLabel('filterGuiasCompany')],
        ];
    }

    function renderDeleteGuiasState(message, canConfirm) {
        document.getElementById('deleteGuiasBatchLoading')?.classList.add('d-none');
        document.getElementById('deleteGuiasBatchBody')?.classList.remove('d-none');
        const count = document.getElementById('deleteGuiasBatchCount');
        if (count) count.textContent = message;
        if (!canConfirm) {
            const remittances = document.getElementById('deleteGuiasBatchRemittances');
            if (remittances) remittances.innerHTML = '<li>Nenhum arquivo .REM será removido.</li>';
            document.getElementById('deleteGuiasBatchBlocks')?.classList.add('d-none');
        }
        const confirmButton = document.getElementById('deleteGuiasBatchConfirm');
        if (confirmButton) confirmButton.disabled = !canConfirm;
        deleteGuiasExpectedTotal = canConfirm ? deleteGuiasExpectedTotal : null;
    }

    function renderDeleteGuiasPreview(payload) {
        const data = payload?.data || {};
        const total = Number(data.total || 0);
        document.getElementById('deleteGuiasBatchLoading')?.classList.add('d-none');
        document.getElementById('deleteGuiasBatchBody')?.classList.remove('d-none');
        const count = document.getElementById('deleteGuiasBatchCount');
        if (!payload?.success) {
            if (count) count.textContent = payload?.message || 'Não foi possível consultar o filtro.';
            const filters = document.getElementById('deleteGuiasBatchFilters');
            if (filters) {
                filters.innerHTML = (deleteGuiasSnapshot?.labels || [])
                    .map(([label, value]) => `<li><span class="fw-semibold">${escapeHtml(label)}:</span> ${escapeHtml(value)}</li>`)
                    .join('');
            }
            const remittances = document.getElementById('deleteGuiasBatchRemittances');
            if (remittances) remittances.innerHTML = '<li>Nenhum arquivo .REM será removido.</li>';
            document.getElementById('deleteGuiasBatchBlocks')?.classList.add('d-none');
            const confirmButton = document.getElementById('deleteGuiasBatchConfirm');
            if (confirmButton) confirmButton.disabled = true;
            deleteGuiasExpectedTotal = null;
            return;
        }

        if (count) {
            const quantity = total.toLocaleString('pt-BR');
            if (total === 0) {
                count.textContent = 'Nenhuma guia Caixa SITCS no filtro. A consulta vale para todas as páginas.';
            } else if (data.blocked) {
                count.textContent = total === 1
                    ? '1 guia está no filtro. A contagem vale para todas as páginas, mas a exclusão está bloqueada.'
                    : `${quantity} guias estão no filtro. A contagem vale para todas as páginas, mas a exclusão está bloqueada.`;
            } else {
                count.textContent = total === 1
                    ? '1 guia será apagada. Vale para todas as páginas do filtro, não só a página atual.'
                    : `${quantity} guias serão apagadas. Vale para todas as páginas do filtro, não só a página atual.`;
            }
        }
        document.getElementById('deleteGuiasBatchFilters').innerHTML = (deleteGuiasSnapshot?.labels || [])
            .map(([label, value]) => `<li><span class="fw-semibold">${escapeHtml(label)}:</span> ${escapeHtml(value)}</li>`)
            .join('');
        const files = Array.isArray(data.remittances) ? data.remittances : [];
        document.getElementById('deleteGuiasBatchRemittances').innerHTML = files.length
            ? files.map((file) => `<li>${escapeHtml(file.filename || '')}</li>`).join('')
            : '<li>Nenhum arquivo .REM será removido.</li>';
        const blocks = Array.isArray(data.blocks) ? data.blocks : [];
        const blocksWrap = document.getElementById('deleteGuiasBatchBlocks');
        if (data.blocked) {
            blocksWrap?.classList.remove('d-none');
            const items = blocks.map((block) => `<li>${escapeHtml(block.company)} — ${escapeHtml(block.reason)} (${Number(block.count || 0).toLocaleString('pt-BR')})</li>`).join('');
            const extra = data.blocks_truncated ? '<li>Há mais bloqueios além dos listados.</li>' : '';
            document.getElementById('deleteGuiasBatchBlockList').innerHTML = items + extra;
        } else {
            blocksWrap?.classList.add('d-none');
            document.getElementById('deleteGuiasBatchBlockList').innerHTML = '';
        }
        const canConfirm = Boolean(data.can_confirm) && total > 0;
        deleteGuiasExpectedTotal = canConfirm ? total : null;
        const confirmButton = document.getElementById('deleteGuiasBatchConfirm');
        if (confirmButton) confirmButton.disabled = !canConfirm;
    }

    function openDeleteGuiasModal() {
        if (!deleteGuiasBatchModal) return;
        deleteGuiasSnapshot = {
            body: guiasDeleteRequestBody('preview'),
            labels: guiasFilterSummary(),
        };
        deleteGuiasExpectedTotal = null;
        document.getElementById('deleteGuiasBatchLoading')?.classList.remove('d-none');
        document.getElementById('deleteGuiasBatchBody')?.classList.add('d-none');
        const confirmButton = document.getElementById('deleteGuiasBatchConfirm');
        if (confirmButton) confirmButton.disabled = true;
        deleteGuiasBatchModal.show();
        fetch('/api/boletos/guias/delete-filtered', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(deleteGuiasSnapshot.body),
        })
            .then((response) => response.json().then((payload) => payload).catch(() => null))
            .then((payload) => {
                if (!payload) {
                    renderDeleteGuiasState('Não foi possível consultar as guias do filtro.', false);
                    return;
                }
                renderDeleteGuiasPreview(payload);
            })
            .catch(() => renderDeleteGuiasState('Não foi possível consultar as guias do filtro.', false));
    }

    function submitDeleteGuias(event) {
        event.preventDefault();
        const confirmButton = document.getElementById('deleteGuiasBatchConfirm');
        if (!deleteGuiasSnapshot || deleteGuiasExpectedTotal === null || confirmButton?.disabled) {
            return;
        }
        const body = Object.assign({}, deleteGuiasSnapshot.body, {
            mode: 'execute',
            expected_total: deleteGuiasExpectedTotal,
        });
        runButtonLoading(confirmButton, () => fetch('/api/boletos/guias/delete-filtered', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(body),
        })
            .then((response) => response.json().then((payload) => ({status: response.status, payload})).catch(() => ({status: response.status, payload: null})))
            .then(({status, payload}) => {
                if (!payload) {
                    showToast('Não foi possível apagar as guias do filtro.');
                    return;
                }
                if (payload.success) {
                    deleteGuiasBatchModal?.hide();
                    showToast(payload.message || 'Guias apagadas.');
                    return Promise.all([
                        loadGuias(1),
                        refreshGuiasBatchOptions(),
                        canRemittanceBoletos ? refreshRemittancePanel() : Promise.resolve(),
                    ]);
                }
                const blocked = Array.isArray(payload.data?.blocks) && payload.data.blocks.length > 0;
                if (blocked) {
                    renderDeleteGuiasPreview({
                        success: true,
                        data: Object.assign({}, payload.data, {can_confirm: false, blocked: true}),
                    });
                } else {
                    renderDeleteGuiasState(payload.message || (status === 409
                        ? 'O total do filtro mudou. Consulte de novo antes de apagar.'
                        : 'Não foi possível apagar as guias do filtro.'), false);
                }
                showToast(payload.message || 'Não foi possível apagar as guias do filtro.');
            })
            .catch(() => showToast('Não foi possível apagar as guias do filtro.')), 'Apagando guias do filtro...');
    }

    function refreshGuiasBatchOptions() {
        return fetch('/api/boletos/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) return;
                const select = document.getElementById('filterGuiasLote');
                if (!select) return;
                const current = select.value;
                const batches = payload.data.billing_batches_guias || [];
                boletoFormData.billing_batches_guias = batches;
                fillSelect(
                    select,
                    batches,
                    (batch) => `${batch.contribution_type_description} ${batch.exercise_year} — venc. ${dateLabel(batch.due_date)} (${Number(batch.total_boletos).toLocaleString('pt-BR')} guias)`,
                    current ? [Number(current)] : [],
                    'Todos'
                );
            })
            .catch(() => {});
    }

    document.addEventListener('DOMContentLoaded', () => {
        boletoDetailsModal = new bootstrap.Modal(document.getElementById('boletoDetailsModal'));
        batchModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('batchModal')) : null;
        generationDiagnosticModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('generationDiagnosticModal')) : null;
        paymentModal = canPaymentBoletos ? new bootstrap.Modal(document.getElementById('paymentModal')) : null;
        voidPaymentModal = canVoidPaymentBoletos ? new bootstrap.Modal(document.getElementById('voidPaymentModal')) : null;
        restoreVoidedModal = canVoidPaymentBoletos ? new bootstrap.Modal(document.getElementById('restoreVoidedModal')) : null;
        statusModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('statusModal')) : null;
        secondCopyModal = new bootstrap.Modal(document.getElementById('secondCopyModal'));
        sitcsHomologationModal = canManageBoletos && document.getElementById('sitcsHomologationModal')
            ? new bootstrap.Modal(document.getElementById('sitcsHomologationModal'))
            : null;
        reconcileModal = canReconcileBoletos ? new bootstrap.Modal(document.getElementById('reconcileModal')) : null;
        editDueDateModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('editDueDateModal')) : null;
        cancelBatchModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('cancelBatchModal')) : null;
        deleteGuiasBatchModal = document.getElementById('deleteGuiasBatchModal')
            ? new bootstrap.Modal(document.getElementById('deleteGuiasBatchModal'))
            : null;
        document.getElementById('deleteGuiasBatchButton')?.addEventListener('click', openDeleteGuiasModal);
        document.getElementById('deleteGuiasBatchForm')?.addEventListener('submit', submitDeleteGuias);
        emailBoletoModal = canEmailBoletos ? new bootstrap.Modal(document.getElementById('emailBoletoModal')) : null;
        emailBatchModal = canEmailBoletos ? new bootstrap.Modal(document.getElementById('emailBatchModal')) : null;
        emailBatchDetailsModal = canEmailBoletos ? new bootstrap.Modal(document.getElementById('emailBatchDetailsModal')) : null;
        emailHistoryModal = canEmailBoletos ? new bootstrap.Modal(document.getElementById('emailHistoryModal')) : null;
        document.getElementById('generationDiagnosticButton')?.addEventListener('click', openGenerationDiagnosticModal);
        document.getElementById('generationDiagnosticForm')?.addEventListener('submit', submitGenerationDiagnostic);
        document.getElementById('diagnostic_contribution_type_id')?.addEventListener('change', () => {
            refreshDiagnosticExerciseOptions();
            resetGenerationDiagnosticResults();
        });
        document.getElementById('diagnostic_status_filter')?.addEventListener('change', () => {
            const typeId = document.getElementById('diagnostic_contribution_type_id')?.value;
            const year = document.getElementById('diagnostic_exercise_year')?.value;
            if (typeId && year) loadGenerationDiagnostic(1);
        });
        document.getElementById('diagnostic_accountant_id')?.addEventListener('change', () => {
            const typeId = document.getElementById('diagnostic_contribution_type_id')?.value;
            const year = document.getElementById('diagnostic_exercise_year')?.value;
            if (typeId && year) loadGenerationDiagnostic(1);
        });
        document.getElementById('emailBoletoForm')?.addEventListener('submit', submitEmailBoleto);
        document.getElementById('emailBatchForm')?.addEventListener('submit', submitEmailBatch);
        document.getElementById('emailBatchButton')?.addEventListener('click', () => openEmailBatchModal(true, filterQuery));
        document.getElementById('emailGuiasBatchButton')?.addEventListener('click', () => openEmailBatchModal(true, filterGuiasQuery));
        document.getElementById('emailBatch_consolidate_by_accountant')?.addEventListener('change', () => openEmailBatchModal(false, emailBatchModal._activeQueryFn || filterQuery));
        document.getElementById('emailBatchSendableDetailsBtn')?.addEventListener('click', () => openEmailBatchDetails('sendable'));
        document.getElementById('emailBatchIgnoredDetailsBtn')?.addEventListener('click', () => openEmailBatchDetails('ignored'));
        document.getElementById('emailHistoryButton')?.addEventListener('click', openEmailHistoryModal);
        document.getElementById('emailHistoryPrintButton')?.addEventListener('click', openEmailHistoryPrint);
        document.getElementById('emailHistoryFilterButton')?.addEventListener('click', (event) => {
            runButtonLoading(event.currentTarget, () => loadEmailHistory(1), 'Carregando histórico...');
        });
        document.getElementById('emailHistoryClearButton')?.addEventListener('click', (event) => {
            resetEmailHistoryFilters();
            runButtonLoading(event.currentTarget, () => loadEmailHistory(1), 'Carregando histórico...');
        });
        document.getElementById('editDueDateForm')?.addEventListener('submit', submitEditDueDate);
        document.getElementById('newBatchButton')?.addEventListener('click', openBatchModal);
        document.getElementById('newGuiasButton')?.addEventListener('click', openGuiasBatchModal);
        document.getElementById('batchForm')?.addEventListener('submit', submitBatch);
        document.getElementById('batchBackButton')?.addEventListener('click', resetBatchConfirm);
        document.getElementById('batchModal')?.addEventListener('hidden.bs.modal', resetBatchConfirm);
        document.getElementById('batch_contribution_type_id')?.addEventListener('change', () => {
            batchDueDateUserEdited = false;
            refreshBatchExerciseOptions();
            if (!document.getElementById('batchForm')?.dataset.forcedRegistrationMode) {
                refreshBatchRegistrationModeOptions();
            } else {
                const saveBatchButton = document.getElementById('saveBatchButton');
                if (saveBatchButton) saveBatchButton.disabled = document.getElementById('batch_exercise_year')?.disabled ?? true;
            }
            refreshBatchCompanies();
        });
        document.getElementById('batch_exercise_year')?.addEventListener('change', () => {
            batchDueDateUserEdited = false;
            refreshBatchDueDatePrefill(true);
        });
        document.getElementById('batch_installment_count')?.addEventListener('change', syncBatchInstallmentFields);
        document.getElementById('batch_due_date')?.addEventListener('input', () => {
            batchDueDateUserEdited = true;
        });
        document.getElementById('batch_registration_mode')?.addEventListener('change', (event) => {
            const hint = document.getElementById('batch_registration_hint');
            const button = document.getElementById('saveBatchButton');
            if (!hint) return;
            hint.textContent = event.target.value === ''
                ? 'Escolha API somente quando as credenciais estiverem configuradas. Use CNAB apenas quando for gerar e transmitir remessa.'
                : (event.target.value === 'cnab'
                    ? 'Os boletos ficam internos até o operador gerar e transmitir a remessa CNAB.'
                    : 'A geração tentará registrar os boletos no banco imediatamente.');
            if (button) {
                button.disabled = !event.target.value || document.getElementById('batch_exercise_year')?.disabled;
            }
        });
        document.getElementById('batch_accountant_ids')?.addEventListener('change', refreshBatchCompanies);
        document.getElementById('batch_city_ids')?.addEventListener('change', refreshBatchCompanies);
        document.getElementById('batchAccountantSelectAll')?.addEventListener('click', () => {
            const accountants = boletoFormData.accountants || [];
            setBatchAccountantSelection(accountants.map((item) => Number(item.id || 0)).filter(Boolean));
        });
        document.getElementById('batchAccountantExceptOwnWriting')?.addEventListener('click', () => {
            const accountants = boletoFormData.accountants || [];
            setBatchAccountantSelection(
                accountants
                    .filter((item) => !isOwnWritingAccountant(item))
                    .map((item) => Number(item.id || 0))
                    .filter(Boolean)
            );
        });
        document.getElementById('batchAccountantClear')?.addEventListener('click', () => setBatchAccountantSelection([]));
        document.getElementById('second_copy_reference_date').addEventListener('change', loadSecondCopyPreview);
        document.getElementById('secondCopyPixCopyButton')?.addEventListener('click', () => {
            const value = document.getElementById('secondCopyPixCopyPaste').value;
            if (!value) return;
            navigator.clipboard?.writeText(value).then(
                () => showToast('Pix copia-e-cola copiado.'),
                () => showToast('Não foi possível copiar automaticamente.')
            );
        });
        document.getElementById('secondCopyForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const id = document.getElementById('second_copy_boleto_id').value;
            const referenceDate = document.getElementById('second_copy_reference_date').value;
            window.open(`/app/boletos/segunda-via/?id=${encodeURIComponent(id)}&reference_date=${encodeURIComponent(referenceDate)}`, '_blank', 'noopener');
        });
        document.getElementById('sitcsHomologationForm')?.addEventListener('submit', (event) => {
            event.preventDefault();
            const id = document.getElementById('sitcs_homologation_boleto_id').value;
            const nossoNumero = String(document.getElementById('sitcs_homologation_nosso_numero').value || '').replace(/\D/g, '');
            const referenceDate = document.getElementById('sitcs_homologation_reference_date').value;
            if (!nossoNumero || nossoNumero.length > 15) {
                showToast('Informe um nosso número de homologação com até 15 dígitos.');
                return;
            }
            const url = `/app/boletos/homologacao-sitcs/?id=${encodeURIComponent(id)}&reference_date=${encodeURIComponent(referenceDate)}&nosso_numero=${encodeURIComponent(nossoNumero)}`;
            window.open(url, '_blank', 'noopener');
        });
        document.getElementById('sitcs_homologation_dv_suite_btn')?.addEventListener('click', () => {
            const id = document.getElementById('sitcs_homologation_boleto_id').value;
            const referenceDate = document.getElementById('sitcs_homologation_reference_date').value;
            if (!referenceDate) {
                showToast('Informe a data de referência.');
                return;
            }
            const params = new URLSearchParams({
                id: String(id),
                reference_date: referenceDate,
            });
            const startNn = String(document.getElementById('sitcs_homologation_nosso_numero').value || '').replace(/\D/g, '');
            if (startNn && startNn.length <= 15) {
                params.set('start_nosso_numero', startNn);
            }
            window.open(`/app/boletos/homologacao-sitcs-dv-suite/?${params.toString()}`, '_blank', 'noopener');
        });
        document.getElementById('sitcsHomologationHelpButton')?.addEventListener('click', () => {
            showToast('Botão H: amostra avulsa. Kit DV 1–9 no modal gera 9 guias (DV geral 1 a 9) para homologação na agência.');
        });
        if (canRemittanceBoletos || canReturnBoletos) {
            document.getElementById('sitcsAccount')?.addEventListener('change', () => {
                const lotesOpen = document.getElementById('lotesModal')?.classList.contains('show');
                const retornoOpen = document.getElementById('importRetornoModal')?.classList.contains('show');
                if (canRemittanceBoletos && lotesOpen) {
                    document.getElementById('remittanceExerciseYear').innerHTML = '<option value="">Todos</option>';
                    loadRemittances();
                }
                if (canReturnBoletos && retornoOpen) loadReturns();
            });
        }
        if (canRemittanceBoletos) {
            document.getElementById('lotesModal')?.addEventListener('show.bs.modal', loadRemittances);
            document.getElementById('remittanceExerciseYear')?.addEventListener('change', loadRemittances);
            document.getElementById('generateRemittanceButton').addEventListener('click', openRemittanceConfirmModal);
            document.getElementById('confirmGenerateRemittanceButton')?.addEventListener('click', () => {
                bootstrap.Modal.getInstance(document.getElementById('remittanceConfirmModal'))?.hide();
                generateRemittance();
            });
        }
        if (canInstructionBoletos) {
            document.getElementById('instructionAccount')?.addEventListener('change', refreshInstructionPanel);
            document.getElementById('loadInstructionEligibleButton')?.addEventListener('click', refreshInstructionPanel);
            document.getElementById('generateInstructionButton')?.addEventListener('click', generateInstruction);
        }
        if (canReturnBoletos) {
            document.getElementById('importRetornoModal')?.addEventListener('show.bs.modal', loadReturns);
            document.getElementById('returnUploadForm').addEventListener('submit', uploadReturn);
            document.getElementById('uploadSitcsLogButton')?.addEventListener('click', uploadSitcsLog);
            document.getElementById('returnsBody').addEventListener('click', (event) => {
                const button = event.target.closest('button[data-action="return-items"]');
                if (button) {
                    loadReturnItems(button.dataset.id);
                }
            });
        }
        if (canReconcileBoletos) {
            document.getElementById('conciliacaoModal')?.addEventListener('show.bs.modal', loadReturnDivergences);
            document.getElementById('refreshDivergencesButton').addEventListener('click', loadReturnDivergences);
            document.getElementById('returnDivergencesBody').addEventListener('click', (event) => {
                const button = event.target.closest('button[data-action="reconcile"]');
                if (button) {
                    openReconcileModal(button.dataset.id);
                }
            });
            document.getElementById('reconcile_action').addEventListener('change', (event) => {
                document.getElementById('reconcileCandidateWrap').classList.toggle('d-none', event.target.value === 'ignore');
            });
            document.getElementById('reconcileForm').addEventListener('submit', submitReconciliation);
        }
        loadFormData().then(() => {
            maybeOpenRemittanceFromUrl();
            if (document.getElementById('tab-cnab')?.classList.contains('active')) {
                return loadGuias(1);
            }
            return loadBoletos();
        });
        document.querySelectorAll('#cnabToolbar [data-sindg-tooltip]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));

        const cnabTabBtn = document.getElementById('tab-cnab-btn');
        const gestaoTabBtn = document.getElementById('tab-gestao-btn');
        if (cnabTabBtn) {
            let cnabLoaded = false;
            cnabTabBtn.addEventListener('shown.bs.tab', () => {
                document.getElementById('newBatchButton')?.classList.add('d-none');
                document.getElementById('newGuiasButton')?.classList.remove('d-none');
                if (cnabLoaded) return;
                cnabLoaded = true;
                Promise.all([
                    canInstructionBoletos ? refreshInstructionPanel() : Promise.resolve(),
                    loadGuias(),
                ]);
            });
        }
        if (gestaoTabBtn) {
            gestaoTabBtn.addEventListener('shown.bs.tab', () => {
                document.getElementById('newBatchButton')?.classList.remove('d-none');
                document.getElementById('newGuiasButton')?.classList.add('d-none');
            });
        }
    });
</script>
