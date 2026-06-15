<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissions = is_array($permissions) ? $permissions : [];
$canManage = in_array('tenant.boletos.manage', $permissions, true);
$canPayment = in_array('tenant.boletos.payment', $permissions, true);
$canRemittance = in_array('tenant.boletos.remittance', $permissions, true);
$canReturn = in_array('tenant.boletos.return', $permissions, true);
$canReconcile = in_array('tenant.boletos.reconcile', $permissions, true);
$canInstructions = in_array('tenant.boletos.instructions', $permissions, true);
$canEmail = in_array('tenant.boletos.email', $permissions, true);
$canSecondCopy = true;
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .boletos-toolbar {
        display: grid;
        grid-template-columns: repeat(5, minmax(150px, 1fr)) auto;
        gap: .75rem;
        align-items: end;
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
        .boletos-toolbar,
        .remittance-toolbar,
        .return-toolbar,
        .reconcile-toolbar,
        .instruction-toolbar,
        .tools-toolbar {
            grid-template-columns: 1fr;
        }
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
                        <button class="btn btn-orange" type="button" id="newBatchButton">
                            Gerar boletos
                        </button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php $hasCnab = $canRemittance || $canInstructions || $canReturn || $canReconcile; ?>
        <?php if ($hasCnab): ?>
        <ul class="nav nav-tabs mb-3" id="boletosTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="tab-gestao-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-gestao"
                        type="button" role="tab">
                    Gestão de Boletos
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="tab-cnab-btn"
                        data-bs-toggle="tab" data-bs-target="#tab-cnab"
                        type="button" role="tab">
                    Contingência CNAB
                </button>
            </li>
        </ul>
        <div class="tab-content">
        <div class="tab-pane show active" id="tab-gestao" role="tabpanel">
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <div class="boletos-toolbar">
                    <div>
                        <label class="form-label" for="filterStatus">Status</label>
                        <select class="form-select" id="filterStatus">
                            <option value="">Todos</option>
                            <option value="open">Em aberto</option>
                            <option value="paid">Pago</option>
                            <option value="partial">Parcial</option>
                            <option value="cancelled">Cancelado</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="filterYear">Exercício</label>
                        <input class="form-control" id="filterYear" type="number" min="2000" max="2100" value="<?= date('Y') ?>">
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
                    <div class="btn-list flex-nowrap">
                        <button class="btn" type="button" id="applyFiltersButton">Filtrar</button>
                        <?php if ($canEmail): ?>
                            <button class="btn btn-outline-secondary" type="button" id="emailBatchButton" title="Envia apenas boletos dos filtros atuais">
                                ✉ Enviar filtrados
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-hint mt-2">
                    Os filtros acima afetam a lista, a impressão em lote, o envio por e-mail e o cancelamento em lote. Ao filtrar por escritório, entram apenas boletos de contribuintes da carteira selecionada.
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
                    <button class="btn" type="button" id="printBatchButton">Imprimir lote filtrado</button>
                    <?php if ($canManage): ?>
                        <button class="btn btn-outline-danger" type="button" id="cancelBatchButton">Cancelar lote filtrado</button>
                    <?php endif; ?>
                </div>
                <div class="form-hint mt-2">
                    A impressão abre as segundas vias dos boletos em aberto/parciais. A ordenação escolhida aqui muda apenas a sequência da impressão, não altera quais boletos entram nos filtros. Cancelamento em lote exige exercício e tipo de contribuição, ignora boletos pagos, parciais, registrados por API ou já remetidos ao banco.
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
                        <th>Tipo</th>
                        <th>Exercício</th>
                        <th>Vencimento</th>
                        <th>Valor</th>
                        <th>Status</th>
                        <th>Pagamento</th>
                        <th>Fonte</th>
                        <th>Protocolo</th>
                        <th>Pix</th>
                        <?php if ($canManage || $canPayment || $canSecondCopy || $canEmail): ?>
                            <th class="w-1">Ações</th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody id="boletosTableBody"></tbody>
                </table>
            </div>
        </div>

        <?php if ($hasCnab): ?>
        </div><!-- /tab-gestao -->
        <div class="tab-pane" id="tab-cnab" role="tabpanel">
        <?php endif; ?>

        <?php if ($canRemittance): ?>
            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Remessas CNAB</h3>
                        <div class="card-subtitle">Remessas CNAB geradas para contas com registro bancário habilitado.</div>
                    </div>
                </div>
                <div class="card-body border-bottom">
                    <div class="remittance-toolbar">
                        <div>
                            <label class="form-label" for="remittanceAccount">Conta bancária</label>
                            <select class="form-select" id="remittanceAccount"></select>
                        </div>
                        <button class="btn" type="button" id="loadEligibleButton">Ver elegíveis</button>
                        <button class="btn btn-orange" type="button" id="generateRemittanceButton">Gerar remessa</button>
                    </div>
                    <div class="form-hint mt-2">A remessa registra apenas boletos em aberto, sem nosso número e ainda não incluídos em arquivo anterior.</div>
                </div>
                <div class="row g-0">
                    <div class="col-lg-6 border-end">
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead>
                                <tr>
                                    <th>Elegíveis</th>
                                    <th>Vencimento</th>
                                    <th>Valor</th>
                                </tr>
                                </thead>
                                <tbody id="eligibleRemittanceBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead>
                                <tr>
                                    <th>Histórico</th>
                                    <th>Total</th>
                                    <th class="w-1">Arquivo</th>
                                </tr>
                                </thead>
                                <tbody id="remittancesBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="border-top">
                    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold" id="remittanceItemsTitle">Relação das contas enviadas</div>
                            <div class="text-muted small" id="remittanceItemsSubtitle">Selecione uma remessa no histórico para conferir os boletos enviados.</div>
                        </div>
                        <a class="btn btn-sm d-none" id="remittanceItemsExport" href="#" target="_blank" rel="noopener">Exportar CSV</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" data-sindg-paginated>
                            <thead>
                            <tr>
                                <th>Contribuinte</th>
                                <th>Nosso Número</th>
                                <th>Exercício</th>
                                <th>Emissão</th>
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
        <?php endif; ?>

        <?php if ($canInstructions): ?>
            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Instruções Bancárias</h3>
                        <div class="card-subtitle">Gere baixa/cancelamento CNAB. O boleto só muda para cancelado após confirmação no retorno.</div>
                    </div>
                </div>
                <div class="card-body border-bottom">
                    <div class="instruction-toolbar">
                        <div>
                            <label class="form-label" for="instructionAccount">Conta bancária</label>
                            <select class="form-select" id="instructionAccount"></select>
                        </div>
                        <button class="btn" type="button" id="loadInstructionEligibleButton">Ver elegíveis</button>
                        <button class="btn btn-orange" type="button" id="generateInstructionButton">Gerar instrução</button>
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="instructionReason">Justificativa</label>
                        <textarea class="form-control" id="instructionReason" rows="2" placeholder="Informe o motivo da baixa/cancelamento bancário"></textarea>
                        <div class="form-hint">Use uma justificativa objetiva. Não informe dados pessoais sensíveis ou detalhes bancários desnecessários.</div>
                    </div>
                    <div class="form-hint mt-2">Elegíveis: boletos já remetidos, com nosso número, em aberto/parcial e sem instrução pendente.</div>
                </div>
                <div class="row g-0">
                    <div class="col-lg-6 border-end">
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead>
                                <tr>
                                    <th>Elegíveis</th>
                                    <th>Valor</th>
                                </tr>
                                </thead>
                                <tbody id="eligibleInstructionBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="table-responsive">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead>
                                <tr>
                                    <th>Histórico</th>
                                    <th class="w-1">Arquivo</th>
                                </tr>
                                </thead>
                                <tbody id="instructionsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($canReturn): ?>
            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Retornos CNAB</h3>
                        <div class="card-subtitle">Baixa automática segura. Divergências ficam registradas para conciliação posterior.</div>
                    </div>
                </div>
                <div class="card-body border-bottom">
                    <form id="returnUploadForm" class="return-toolbar">
                        <div>
                            <label class="form-label" for="returnAccount">Conta bancária</label>
                            <select class="form-select" id="returnAccount" name="bank_account_id" required></select>
                        </div>
                        <div>
                            <label class="form-label" for="returnFile">Arquivo</label>
                            <input class="form-control" id="returnFile" name="return_file" type="file" accept=".ret,.txt" required>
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
                                    <th>Histórico</th>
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
                                    <th>Item</th>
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
        <?php endif; ?>

        <?php if ($canReconcile): ?>
            <div class="card mt-3">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Conciliação CNAB</h3>
                        <div class="card-subtitle">Resolva divergências do retorno vinculando ao boleto correto ou ignorando com justificativa.</div>
                    </div>
                    <div class="card-actions">
                        <button class="btn" type="button" id="refreshDivergencesButton">Atualizar</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table" data-sindg-paginated>
                        <thead>
                        <tr>
                            <th>Divergência</th>
                            <th>Pagamento</th>
                            <th>Arquivo</th>
                            <th class="w-1">Ação</th>
                        </tr>
                        </thead>
                        <tbody id="returnDivergencesBody"></tbody>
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

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="batchModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <form class="modal-content" id="batchForm">
                <div class="modal-header">
                    <h5 class="modal-title">Gerar boletos</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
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
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_accountant_id">Escritório</label>
                            <select class="form-select" id="batch_accountant_id"></select>
                            <div class="form-hint">Ao selecionar um escritório, a geração fica limitada aos contribuintes da carteira dele.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="batch_company_ids">Contribuintes</label>
                            <select class="form-select" id="batch_company_ids" multiple></select>
                            <div class="form-hint" id="batch_company_hint">Deixe vazio para gerar para todos os contribuintes ativos vinculados ao tipo selecionado. Se um escritório for selecionado, o lote será limitado à carteira dele.</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange" id="saveBatchButton">Gerar</button>
                </div>
            </form>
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
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-md-5">
                            <label class="form-label" for="diagnostic_contribution_type_id">Tipo de contribuição</label>
                            <select class="form-select" id="diagnostic_contribution_type_id" required></select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="diagnostic_exercise_year">Exercício</label>
                            <select class="form-select" id="diagnostic_exercise_year" required></select>
                            <div class="form-hint" id="diagnostic_exercise_hint">Selecione um tipo para listar exercícios com CCT ativa.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="diagnostic_accountant_id">Escritório</label>
                            <select class="form-select" id="diagnostic_accountant_id"></select>
                        </div>
                    </div>

                    <div class="row row-cards mb-3" id="generationDiagnosticSummary">
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Associados</div><div class="h2 mb-0" data-diagnostic-summary="associated">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Com boleto</div><div class="h2 mb-0" data-diagnostic-summary="generated">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Sem boleto</div><div class="h2 mb-0" data-diagnostic-summary="missing">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Sem valor CCT</div><div class="h2 mb-0" data-diagnostic-summary="no_rate">0</div></div></div></div>
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Cobertura</div><div class="h2 mb-0"><span data-diagnostic-summary="coverage_percent">0</span>%</div></div></div></div>
                        <div class="col-sm-6 col-lg-2"><div class="card"><div class="card-body"><div class="subheader">Valor pendente</div><div class="h2 mb-0" data-diagnostic-money="total_value_pending">R$ 0,00</div></div></div></div>
                    </div>

                    <div class="alert alert-info">
                        O diagnóstico não gera boletos. Ele compara contribuintes ativos vinculados ao tipo com boletos já existentes no exercício e com a CCT aplicável.
                    </div>

                    <div class="table-responsive sindg-table-card">
                        <table class="table table-vcenter card-table" id="generationDiagnosticTable" data-sindg-paginated>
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
                    <div class="form-hint">Informe apenas o motivo operacional da alteração de status.</div>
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

<?php if ($canPayment): ?>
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
                    <div class="col-12">
                        <label class="form-label" for="emailBatch_subject">Assunto <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="emailBatch_subject" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="emailBatch_message">Mensagem adicional</label>
                        <textarea class="form-control" id="emailBatch_message" rows="3" placeholder="Texto opcional que aparecerá no corpo de cada e-mail antes das informações do boleto."></textarea>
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
                    <table class="table table-sm table-vcenter">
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
                <div class="table-responsive" style="max-height: 520px;">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Boleto</th>
                                <th>Contribuinte</th>
                                <th>Destinatário</th>
                                <th>Assunto</th>
                                <th>Status</th>
                                <th>Erro</th>
                            </tr>
                        </thead>
                        <tbody id="emailHistoryRows">
                            <tr><td colspan="7" class="text-muted">Carregando histórico...</td></tr>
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
    const canRemittanceBoletos = <?= $canRemittance ? 'true' : 'false' ?>;
    const canReturnBoletos = <?= $canReturn ? 'true' : 'false' ?>;
    const canReconcileBoletos = <?= $canReconcile ? 'true' : 'false' ?>;
    const canInstructionBoletos = <?= $canInstructions ? 'true' : 'false' ?>;
    const canEmailBoletos = <?= $canEmail ? 'true' : 'false' ?>;
    const canSecondCopyBoletos = <?= $canSecondCopy ? 'true' : 'false' ?>;
    const boletoEmailDefaults = <?= json_encode($boletoEmailDefaults ?? ['default_subject' => 'Boleto de Contribuição — Vcto {vencimento}', 'intro_text' => null], JSON_UNESCAPED_UNICODE) ?>;
    const boletosTableBody = document.getElementById('boletosTableBody');
    const boletoFormData = {companies: [], accountants: [], contribution_types: [], contribution_type_years: {}};
    let boletos = [];
    let eligibleRemittanceBoletos = [];
    let remittanceAccounts = [];
    let selectedRemittanceId = null;
    let returnFiles = [];
    let returnDivergences = [];
    let eligibleInstructionBoletos = [];
    let batchModal = null;
    let generationDiagnosticModal = null;
    let paymentModal = null;
    let statusModal = null;
    let secondCopyModal = null;
    let reconcileModal = null;
    let editDueDateModal = null;
    let cancelBatchModal = null;
    let emailBoletoModal = null;
    let emailBatchModal = null;
    let emailBatchDetailsModal = null;
    let emailHistoryModal = null;
    let emailBatchSendablePreview = [];
    let emailBatchIgnoredPreview = [];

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
        };

        return map[status] || escapeHtml(status);
    }

    function generationDiagnosticBadge(status) {
        const map = {
            generated: '<span class="badge bg-green-lt">Com boleto</span>',
            missing: '<span class="badge bg-yellow-lt">Sem boleto</span>',
            no_rate: '<span class="badge bg-red-lt">Sem valor CCT</span>',
        };

        return map[status] || escapeHtml(status || '-');
    }

    function paymentSourceLabel(source) {
        const map = { manual: 'Manual', bank_return: 'Retorno', bank_instruction: 'Instrução', bank_api: 'API bancária' };
        return map[source] || '-';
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

    function companiesForAccountant(accountantId) {
        const id = Number(accountantId || 0);
        if (id <= 0) {
            return boletoFormData.companies || [];
        }

        return (boletoFormData.companies || []).filter((item) => Number(item.accountant_id || 0) === id);
    }

    function yearsForContributionType(typeId) {
        return (boletoFormData.contribution_type_years || {})[String(typeId || '')] || [];
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function accountLabel(item) {
        const digit = item.bank_account_digit ? `-${item.bank_account_digit}` : '';
        return `${item.bank_code_febraban} ${item.bank_name} / Ag. ${item.branch_code} / Cc. ${item.bank_account_number}${digit}`;
    }

    function remittanceAccountLabel(item) {
        const digit = item.bank_account_digit ? `-${item.bank_account_digit}` : '';
        const wallet = item.wallet_code ? ` / Cart. ${item.wallet_code}` : '';
        return `${item.bank_code_febraban} ${item.bank_name} / Ag. ${item.branch_code} / Cc. ${item.bank_account_number}${digit}${wallet}`;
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
            });
        });

        return Array.from(map.values());
    }

    function fillSelect(select, items, labelFactory, selectedValues = [], includeAllLabel = '') {
        const selected = selectedValues.map(String);
        const allOption = includeAllLabel ? `<option value="">${escapeHtml(includeAllLabel)}</option>` : '';
        select.innerHTML = allOption + items.map((item) => {
            const value = String(item.id);
            const isSelected = selected.includes(value) ? ' selected' : '';
            return `<option value="${value}"${isSelected}>${escapeHtml(labelFactory(item))}</option>`;
        }).join('');
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter(Boolean);
    }

    function renderBoletos() {
        if (boletos.length === 0) {
            boletosTableBody.innerHTML = `<tr><td colspan="${canManageBoletos || canPaymentBoletos || canSecondCopyBoletos || canEmailBoletos ? 11 : 10}" class="text-muted">Nenhum boleto encontrado.</td></tr>`;
            return;
        }

        boletosTableBody.innerHTML = boletos.map((item) => `
            ${(() => {
                const baseAmount = Number(item.amount_original || 0);
                const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : baseAmount;
                const chargesAmount = Number(item.fine_amount || 0) + Number(item.interest_amount || 0);

                return `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.razao_social)}</div>
                    <div class="text-muted small">${documentInline(item.cnpj, 'CNPJ')}</div>
                </td>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.contribution_type_description)}</div>
                    ${Number(item.is_required_for_certificate) === 1 ? '<span class="badge bg-blue-lt">Certificado</span>' : ''}
                </td>
                <td>${escapeHtml(item.exercise_year)}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>
                    <div class="fw-semibold">${money(totalDue)}</div>
                    ${chargesAmount > 0 ? `<div class="text-muted small">Base ${money(baseAmount)} + encargos ${money(chargesAmount)} (${Number(item.days_late || 0)} dias)</div>` : `<div class="text-muted small">Base ${money(baseAmount)}</div>`}
                </td>
                <td>${statusBadge(item.status)}</td>
                <td>
                    ${item.paid_at ? `${dateLabel(item.paid_at)}<div class="text-muted small">${money(item.amount_paid)}</div>` : '-'}
                </td>
                <td><span class="text-muted small">${paymentSourceLabel(item.payment_source)}</span></td>
                <td><span class="text-muted">${escapeHtml(item.protocol)}</span></td>
                <td>
                    ${item.pix_copy_paste || item.pix_qr_code || item.pix_txid ? '<span class="badge bg-teal-lt text-teal" title="Boleto com Pix vinculado">Bolepix</span>' : '<span class="text-muted small">—</span>'}
                </td>
                ${canManageBoletos || canPaymentBoletos || canSecondCopyBoletos || canEmailBoletos ? `
                    <td>
                        <div class="sindg-actions">
                            ${canSecondCopyBoletos && ['open', 'partial'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('second-copy', item.id, '🖨', 'Imprimir ou baixar boleto', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="second-copy" data-id="${item.id}" title="Imprimir ou baixar boleto">🖨</button>`) : ''}
                            ${canEmailBoletos && ['open', 'partial'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('email-boleto', item.id, '✉', 'Enviar por e-mail', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="email-boleto" data-id="${item.id}" title="Enviar por e-mail">✉</button>`) : ''}
                            ${canPaymentBoletos && !['paid', 'cancelled'].includes(item.status) ? (window.SindGAction ? window.SindGAction.button('payment', item.id, '$', 'Baixa manual', 'btn-outline-teal', `data-amount="${totalDue}"`) : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-teal" type="button" data-action="payment" data-id="${item.id}" data-amount="${totalDue}" title="Baixa manual">$</button>`) : ''}
                            ${canManageBoletos && item.status === 'open' ? (window.SindGAction ? window.SindGAction.button('cancel', item.id, '×', 'Cancelar', 'btn-outline-danger') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger" type="button" data-action="cancel" data-id="${item.id}" title="Cancelar">×</button>`) : ''}
                            ${canManageBoletos && item.status === 'cancelled' ? (window.SindGAction ? window.SindGAction.button('reopen', item.id, '↻', 'Reabrir', 'btn-outline-warning') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-warning" type="button" data-action="reopen" data-id="${item.id}" title="Reabrir">↻</button>`) : ''}
                            ${canManageBoletos && item.status === 'open' && item.bank_registration_method === 'api' ? (window.SindGAction ? window.SindGAction.button('edit-due-date', item.id, '📅', 'Alterar vencimento', 'btn-outline-secondary') : `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-action="edit-due-date" data-id="${item.id}" title="Alterar vencimento">📅</button>`) : ''}
                            ${canManageBoletos && ['open','partial'].includes(item.status) && item.bank_registration_method === 'api' ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" title="Sincronizar status com o banco" onclick="syncBankStatus(${item.id}, this)">⟳</button>` : ''}
                        </div>
                    </td>
                ` : ''}
            </tr>
                `;
            })()}
        `).join('');
        window.SindGCopy?.refresh(boletosTableBody);
        window.SindGAction?.refresh(boletosTableBody);
    }

    function renderEligibleRemittance(items) {
        const body = document.getElementById('eligibleRemittanceBody');

        if (!body) {
            return;
        }

        if (!items.length) {
            body.innerHTML = '<tr><td colspan="3" class="text-muted">Nenhum boleto elegível para esta conta.</td></tr>';
            return;
        }

        body.innerHTML = items.map((item) => `
            <tr>
                <td>
                    <div class="fw-semibold">${escapeHtml(item.razao_social)}</div>
                    <div class="text-muted small">${escapeHtml(item.protocol)}</div>
                </td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${money(item.amount_original)}</td>
            </tr>
        `).join('');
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
                    <div class="fw-semibold">Lote ${escapeHtml(item.batch_number)} · ${escapeHtml(item.filename)}</div>
                    <div class="text-muted small">${dateLabel(String(item.created_at || '').slice(0, 10))} · ${escapeHtml(item.created_by_name || '-')}</div>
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

    function renderRemittanceItems(items, remittance) {
        const body = document.getElementById('remittanceItemsBody');
        const title = document.getElementById('remittanceItemsTitle');
        const subtitle = document.getElementById('remittanceItemsSubtitle');
        const exportButton = document.getElementById('remittanceItemsExport');

        if (!body) {
            return;
        }

        if (!remittance) {
            selectedRemittanceId = null;
            title.textContent = 'Relação das contas enviadas';
            subtitle.textContent = 'Selecione uma remessa no histórico para conferir os boletos enviados.';
            exportButton.classList.add('d-none');
            exportButton.href = '#';
            body.innerHTML = '<tr><td colspan="7" class="text-muted">Selecione uma remessa.</td></tr>';
            return;
        }

        selectedRemittanceId = Number(remittance.id || 0);
        title.textContent = `Relação das contas enviadas · Lote ${remittance.batch_number || selectedRemittanceId}`;
        subtitle.textContent = `${items.length} boleto(s) enviados no arquivo ${remittance.filename || '-'}.`;
        exportButton.href = `/api/boletos/remittances/export/?id=${encodeURIComponent(selectedRemittanceId)}`;
        exportButton.classList.toggle('d-none', items.length === 0);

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
                <td>${escapeHtml(item.nosso_numero || '-')}</td>
                <td>${escapeHtml(item.exercise_year || '-')}</td>
                <td>${dateLabel(String(item.emitted_at || '').slice(0, 10))}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${money(item.amount)}</td>
                <td>
                    <div>${statusBadge(item.boleto_status)}</div>
                    <div class="text-muted small">Item: ${escapeHtml(item.item_status || '-')}</div>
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
            return;
        }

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
                    <div class="fw-semibold">Lote ${escapeHtml(item.batch_number)} · ${escapeHtml(item.filename)}</div>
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
                    ${item.message ? `<div class="text-muted small">${escapeHtml(item.message)}</div>` : ''}
                </td>
                <td>
                    <div>${money(item.paid_amount)}</div>
                    <div class="text-muted small">${dateLabel(item.paid_at)}</div>
                </td>
                <td>
                    ${returnStatusBadge(item.status)}
                    <div class="text-muted small">${escapeHtml(item.occurrence_description || '')}</div>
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
                    <div class="text-muted small">${item.protocol ? `Protocolo ${escapeHtml(item.protocol)}` : 'Sem protocolo'} · ${escapeHtml(item.message || '')}</div>
                    <div class="text-muted small">${escapeHtml(item.occurrence_description || '')}</div>
                </td>
                <td>
                    <div>${money(item.paid_amount)}</div>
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
                fillSelect(document.getElementById('filterType'), boletoFormData.contribution_types || [], typeLabel, [], 'Todos');
                fillSelect(document.getElementById('filterCompany'), boletoFormData.companies || [], companyLabel, [], 'Todos');
                fillSelect(document.getElementById('filterAccountant'), boletoFormData.accountants || [], accountantLabel, [], 'Todos');
                remittanceAccounts = uniqueRemittanceAccounts(boletoFormData.contribution_types || []);
                const cnabAccounts = remittanceAccounts.filter((account) => Number(account.cnab_supported || 0) === 1);
                if (canRemittanceBoletos) {
                    fillSelect(document.getElementById('remittanceAccount'), cnabAccounts, remittanceAccountLabel, [], 'Selecione');
                }
                if (canReturnBoletos) {
                    fillSelect(document.getElementById('returnAccount'), cnabAccounts, remittanceAccountLabel, [], 'Selecione');
                }
                if (canInstructionBoletos) {
                    fillSelect(document.getElementById('instructionAccount'), remittanceAccounts, remittanceAccountLabel, [], 'Selecione');
                }
                applyInitialFilters();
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
        const hasInitialFilters = params.has('status') || params.has('exercise_year')
            || params.has('contribution_type_id') || params.has('company_id') || params.has('accountant_id');

        if (['open', 'paid', 'partial', 'cancelled'].includes(status)) {
            document.getElementById('filterStatus').value = status;
        }

        if (/^\d{4}$/.test(year)) {
            document.getElementById('filterYear').value = year;
        } else if (hasInitialFilters) {
            document.getElementById('filterYear').value = '';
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
    }

    function filterQuery() {
        const params = new URLSearchParams();
        const status = document.getElementById('filterStatus').value;
        const year = document.getElementById('filterYear').value;
        const typeId = document.getElementById('filterType').value;
        const companyId = document.getElementById('filterCompany').value;
        const accountantId = document.getElementById('filterAccountant').value;

        if (status) params.set('status', status);
        if (year) params.set('exercise_year', year);
        if (typeId) params.set('contribution_type_id', typeId);
        if (companyId) params.set('company_id', companyId);
        if (accountantId) params.set('accountant_id', accountantId);

        return params.toString();
    }

    function toolQuery() {
        const params = new URLSearchParams(filterQuery());
        params.set('print_order', document.getElementById('toolsPrintOrder')?.value || 'city_accountant_company');
        return params;
    }

    function loadBoletos() {
        const query = filterQuery();
        return fetch(`/api/boletos/${query ? `?${query}` : ''}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                boletos = payload.data;
                renderBoletos();
            })
            .catch(() => showToast('Não foi possível carregar boletos.'));
    }

    function selectedRemittanceAccountId() {
        return Number(document.getElementById('remittanceAccount')?.value || 0);
    }

    function loadEligibleRemittance() {
        const bankAccountId = selectedRemittanceAccountId();

        if (!bankAccountId) {
            renderEligibleRemittance([]);
            return Promise.resolve();
        }

        return fetch(`/api/boletos/remittances/eligible/?bank_account_id=${encodeURIComponent(bankAccountId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderEligibleRemittance([]);
                    return;
                }

                eligibleRemittanceBoletos = payload.data.boletos || [];
                renderEligibleRemittance(eligibleRemittanceBoletos);
            })
            .catch(() => showToast('Não foi possível carregar boletos elegíveis.'));
    }

    function loadRemittances() {
        const bankAccountId = selectedRemittanceAccountId();
        const query = bankAccountId ? `?bank_account_id=${encodeURIComponent(bankAccountId)}` : '';

        return fetch(`/api/boletos/remittances/${query}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderRemittances([]);
                    return;
                }

                renderRemittances(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar remessas.'));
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

                renderRemittanceItems(payload.data.items || [], payload.data.remittance || null);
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

    function selectedInstructionAccountId() {
        return Number(document.getElementById('instructionAccount')?.value || 0);
    }

    function loadEligibleInstructions() {
        const bankAccountId = selectedInstructionAccountId();

        if (!bankAccountId) {
            renderEligibleInstructions([]);
            return Promise.resolve();
        }

        return fetch(`/api/boletos/instructions/eligible/?bank_account_id=${encodeURIComponent(bankAccountId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    renderEligibleInstructions([]);
                    return;
                }

                eligibleInstructionBoletos = payload.data.boletos || [];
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

        fetch('/api/boletos/instructions/generate/', {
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
            .catch(() => showToast('Não foi possível gerar a instrução.'));
    }

    function generateRemittance() {
        const bankAccountId = selectedRemittanceAccountId();

        if (!bankAccountId) {
            showToast('Selecione uma conta bancária.');
            return;
        }

        fetch('/api/boletos/remittances/generate/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({bank_account_id: bankAccountId}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    refreshRemittancePanel();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível gerar a remessa.'));
    }

    function selectedReturnAccountId() {
        return Number(document.getElementById('returnAccount')?.value || 0);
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

        fetch('/api/boletos/returns/upload/', {
            method: 'POST',
            body: formData,
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    form.reset();
                    if (selectedReturnAccountId() === 0 && payload.data.bank_account_id) {
                        document.getElementById('returnAccount').value = payload.data.bank_account_id;
                    }
                    loadReturns();
                    loadReturnDivergences();
                    loadBoletos();
                }
            })
            .catch(() => showToast('Não foi possível importar o retorno.'));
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
        const form = document.getElementById('batchForm');
        form.reset();
        fillSelect(document.getElementById('batch_contribution_type_id'), boletoFormData.contribution_types || [], (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
        fillSelect(document.getElementById('batch_accountant_id'), boletoFormData.accountants || [], accountantLabel, [], 'Todos os escritórios');
        refreshBatchExerciseOptions();
        refreshBatchCompanies();
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(document.getElementById('batch_accountant_id'), {
                placeholder: 'Buscar escritório',
                emptyText: 'Escritório não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('batch_company_ids'), {
                placeholder: 'Buscar e adicionar contribuintes',
                emptyText: 'Contribuinte não encontrado.',
                multiple: true,
            });
        }
        batchModal.show();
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
            button.disabled = years.length === 0;
        }
    }

    function refreshBatchCompanies() {
        const accountantId = document.getElementById('batch_accountant_id')?.value || '';
        fillSelect(document.getElementById('batch_company_ids'), companiesForAccountant(accountantId), companyLabel);
        window.SindGSearchableSelect?.refreshAll();
    }

    function openGenerationDiagnosticModal() {
        const form = document.getElementById('generationDiagnosticForm');
        form.reset();
        fillSelect(document.getElementById('diagnostic_contribution_type_id'), boletoFormData.contribution_types || [], (item) => `${typeLabel(item)} / ${accountLabel(item)}`);
        fillSelect(document.getElementById('diagnostic_accountant_id'), boletoFormData.accountants || [], accountantLabel, [], 'Todos os escritórios');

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
            hint.textContent = years.length
                ? 'Exercícios com CCT ativa para o tipo selecionado.'
                : 'Cadastre uma tabela CCT ativa para este tipo antes de diagnosticar ou gerar boletos.';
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
        const typeId = document.getElementById('diagnostic_contribution_type_id').value;
        const year = document.getElementById('diagnostic_exercise_year').value;
        const accountantId = document.getElementById('diagnostic_accountant_id').value;
        const button = document.getElementById('loadGenerationDiagnosticButton');
        const params = new URLSearchParams({
            contribution_type_id: typeId,
            exercise_year: year,
        });

        if (accountantId) {
            params.set('accountant_id', accountantId);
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
            const pager = window.SindGTablePager?.init(document.getElementById('generationDiagnosticTable'));
            pager?.refresh();
            pager?.setPage(1);
            return;
        }

        body.innerHTML = rows.map((row) => {
            const city = [row.city_name, row.city_uf].filter(Boolean).join('/');
            const existing = row.existing_protocols ? `<div class="text-muted small">Protocolos: ${escapeHtml(row.existing_protocols)}</div>` : '';
            return `
                <tr>
                    <td>
                        <div class="fw-semibold">${escapeHtml(row.razao_social || '-')}</div>
                        <div class="text-muted small">${escapeHtml(row.cnpj || '-')}</div>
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
        const pager = window.SindGTablePager?.init(document.getElementById('generationDiagnosticTable'));
        pager?.refresh();
        pager?.setPage(1);
    }

    function openPaymentModal(item) {
        document.getElementById('paymentForm').reset();
        document.getElementById('payment_boleto_id').value = item.id;
        const totalDue = Number(item.total_due_amount || 0) > 0 ? Number(item.total_due_amount) : Number(item.amount_original || 0);
        document.getElementById('amount_paid').value = totalDue.toFixed(2);
        document.getElementById('paid_at').value = new Date().toISOString().slice(0, 10);
        paymentModal.show();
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
        statusModal.show();
    }

    function printBatch() {
        const params = toolQuery();
        const opened = window.open(`/app/boletos/impressao-lote/?${params.toString()}`, '_blank', 'noopener');

        if (opened) {
            showToast('Impressão em lote aberta.');
        } else {
            showToast('Permita pop-ups para abrir a impressão em lote.');
        }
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

    function openSecondCopyModal(item) {
        document.getElementById('secondCopyForm').reset();
        document.getElementById('second_copy_boleto_id').value = item.id;
        document.getElementById('second_copy_reference_date').value = new Date().toISOString().slice(0, 10);
        setSecondCopyPreview({charges: {}, amount_paid: 0, balance_due: 0});
        secondCopyModal.show();
        loadSecondCopyPreview();
    }

    function openEmailBoletoModal(item) {
        if (!emailBoletoModal) return;
        document.getElementById('emailBoletoForm').reset();
        document.getElementById('emailBoleto_id').value = item.id;
        const emails = resolveItemEmails(item);
        document.getElementById('emailBoleto_to_email').value = emails.join(', ');
        document.getElementById('emailBoleto_to_name').value = item.razao_social || '';
        document.getElementById('emailBoleto_subject').value = boletoEmailDefaults.default_subject || '';
        document.getElementById('emailBoleto_message').value = boletoEmailDefaults.intro_text || '';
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
        btn.disabled = true;
        btn.textContent = 'Enviando...';
        fetch('/api/boletos/email/', {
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
                btn.disabled = false;
                btn.textContent = 'Enviar';
                if (payload.success) {
                    emailBoletoModal.hide();
                    showToast(payload.message || 'Boleto enviado por e-mail.');
                } else {
                    showToast(payload.message || 'Erro ao enviar e-mail.');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Enviar';
                showToast('Erro ao enviar e-mail. Verifique se o SMTP está configurado.');
            });
    }

    function openEmailBatchModal(resetForm = true) {
        if (!emailBatchModal) return;
        if (resetForm) {
            document.getElementById('emailBatchForm').reset();
            document.getElementById('emailBatchConsolidateWrap')?.classList.add('d-none');
        }
        const info = document.getElementById('emailBatchInfo');
        info.className = 'alert alert-info';
        info.textContent = 'Verificando destinatários...';
        setEmailBatchSummary({will_send: 0, recipient_count: 0, ignored_count: 0}, [], []);
        document.getElementById('emailBatchSubmitBtn').disabled = true;
        if (resetForm) {
            emailBatchModal.show();
        }

        const params = new URLSearchParams(filterQuery());
        if (document.getElementById('emailBatch_consolidate_by_accountant')?.checked) {
            params.set('consolidate_by_accountant', '1');
        }
        fetch(`/api/boletos/email/batch/?${params.toString()}`)
            .then((r) => r.json())
            .then((payload) => {
                document.getElementById('emailBatchSubmitBtn').disabled = false;
                if (!payload.success) {
                    info.className = 'alert alert-warning';
                    info.textContent = payload.message || 'Não foi possível verificar destinatários.';
                    return;
                }
                const data = payload.data || {};
                const consolidateWrap = document.getElementById('emailBatchConsolidateWrap');
                if (consolidateWrap) {
                    consolidateWrap.classList.toggle('d-none', Number(data.can_consolidate_by_accountant || 0) !== 1);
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
                if (Number(data.using_accountant || 0) > 0) parts.push(`${data.using_accountant} destinatário(s) de escritório`);
                if (Number(data.using_company || 0) > 0) parts.push(`${data.using_company} destinatário(s) de contribuinte`);
                if (Number(data.using_company_copy || 0) > 0) parts.push(`${data.using_company_copy} cópia(s) para contribuinte`);
                const skipNote = ignored > 0 ? ` ${ignored} boleto(s) serão ignorados; veja a lista ao lado.` : '';
                const capNote = Number(data.total_open_partial || 0) >= Number(data.capped_at || 0)
                    ? ` Limite de ${data.capped_at} boletos atingido; refine os filtros para continuar em outro envio.`
                    : '';
                const consolidateNote = Number(data.consolidate_by_accountant || 0) === 1
                    ? ' Consolidação por escritório ativa.'
                    : '';
                info.textContent = `${toSend} boleto(s), ${recipientCount} destinatário(s): ${parts.join(', ')}.${skipNote}${capNote}${consolidateNote}`;
            })
            .catch(() => {
                document.getElementById('emailBatchSubmitBtn').disabled = false;
                info.className = 'alert alert-warning';
                info.textContent = 'Não foi possível verificar destinatários.';
            });
    }

    function setEmailBatchSummary(data, sendable, ignored) {
        emailBatchSendablePreview = sendable || [];
        emailBatchIgnoredPreview = ignored || [];
        const sendableCount = Number(data.will_send || emailBatchSendablePreview.length || 0);
        const recipientCount = Number(data.recipient_count || 0);
        const ignoredCount = Number(data.ignored_count || emailBatchIgnoredPreview.length || 0);
        document.getElementById('emailBatchSendableCount').textContent = String(sendableCount);
        document.getElementById('emailBatchRecipientCount').textContent = `${recipientCount} destinatário${recipientCount === 1 ? '' : 's'}`;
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
            : '<tr><th>Contribuinte</th><th>Protocolo</th><th>Destinatários</th></tr>';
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
                <td>${escapeHtml(row.protocol || '-')}</td>
                <td>${(row.recipients || []).map((r) => `<div>${escapeHtml(r.email || '')}<span class="text-muted"> · ${escapeHtml(r.source || '')}</span></div>`).join('')}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="3" class="text-muted">Nenhum item para exibir.</td></tr>';
        emailBatchDetailsModal.show();
    }

    function openEmailHistoryModal() {
        if (!emailHistoryModal) return;
        const rows = document.getElementById('emailHistoryRows');
        rows.innerHTML = '<tr><td colspan="7" class="text-muted">Carregando histórico...</td></tr>';
        emailHistoryModal.show();
        fetch('/api/boletos/email/history')
            .then((r) => r.json())
            .then((payload) => {
                const data = payload.data || [];
                rows.innerHTML = data.length ? data.map((row) => `
                    <tr>
                        <td>${dateLabel(row.created_at)}</td>
                        <td>${escapeHtml(row.protocol || row.boleto_id || '-')}</td>
                        <td>${escapeHtml(row.razao_social || '-')}</td>
                        <td>${escapeHtml(row.recipient_email_masked || '-')}</td>
                        <td>${escapeHtml(row.subject || '-')}</td>
                        <td><span class="badge ${row.status === 'sent' ? 'bg-success-lt' : 'bg-danger-lt'}">${escapeHtml(row.status || '-')}</span></td>
                        <td>${escapeHtml(row.error_message || '')}</td>
                    </tr>
                `).join('') : '<tr><td colspan="7" class="text-muted">Nenhum e-mail de boleto enviado ainda.</td></tr>';
            })
            .catch(() => {
                rows.innerHTML = '<tr><td colspan="7" class="text-danger">Não foi possível carregar o histórico.</td></tr>';
            });
    }

    function submitEmailBatch(event) {
        event.preventDefault();
        const btn = document.getElementById('emailBatchSubmitBtn');
        btn.disabled = true;
        btn.textContent = 'Enviando...';
        const params = new URLSearchParams(filterQuery());
        fetch(`/api/boletos/email/batch/?${params.toString()}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                subject: document.getElementById('emailBatch_subject').value.trim(),
                message: document.getElementById('emailBatch_message').value.trim(),
                consolidate_by_accountant: document.getElementById('emailBatch_consolidate_by_accountant')?.checked ? 1 : 0,
            }),
        })
            .then((r) => r.json())
            .then((payload) => {
                btn.disabled = false;
                btn.textContent = 'Enviar lote';
                if (payload.success) {
                    emailBatchModal.hide();
                    showToast(payload.message || 'Lote enviado.');
                } else {
                    document.getElementById('emailBatchInfo').textContent = payload.message || 'Erro ao enviar lote.';
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Enviar lote';
                showToast('Erro de rede ao enviar lote.');
            });
    }

    window.syncBankStatus = function (boletoId, btn) {
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = '...';
        fetch('/api/boletos/sync-bank-status/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ boleto_id: Number(boletoId) }),
        })
            .then((r) => r.json())
            .then((payload) => {
                btn.disabled = false;
                btn.textContent = original;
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
            .catch(() => { btn.disabled = false; btn.textContent = original; showToast('Erro de rede.'); });
    };

    document.getElementById('applyFiltersButton').addEventListener('click', loadBoletos);
    document.getElementById('printBatchButton')?.addEventListener('click', printBatch);

    <?php if ($canManage): ?>
    document.getElementById('newBatchButton').addEventListener('click', () => {
        window.SindGBoletoGenerator?.open({onSuccess: () => loadBoletos()});
    });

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
                showToast(payload.message);
                if (payload.success) {
                    statusModal.hide();
                    loadBoletos();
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
                }
            })
            .catch(() => showToast('Não foi possível registrar a baixa.'));
    });
    <?php endif; ?>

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

        if (button.dataset.action === 'payment') {
            openPaymentModal(item);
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
            openStatusModal(id, 'open');
            return;
        }

        if (button.dataset.action === 'edit-due-date') {
            openEditDueDateModal(item);
            return;
        }

        if (button.dataset.action === 'email-boleto') {
            openEmailBoletoModal(item);
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        batchModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('batchModal')) : null;
        generationDiagnosticModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('generationDiagnosticModal')) : null;
        paymentModal = canPaymentBoletos ? new bootstrap.Modal(document.getElementById('paymentModal')) : null;
        statusModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('statusModal')) : null;
        secondCopyModal = new bootstrap.Modal(document.getElementById('secondCopyModal'));
        reconcileModal = canReconcileBoletos ? new bootstrap.Modal(document.getElementById('reconcileModal')) : null;
        editDueDateModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('editDueDateModal')) : null;
        cancelBatchModal = canManageBoletos ? new bootstrap.Modal(document.getElementById('cancelBatchModal')) : null;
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
        document.getElementById('emailBoletoForm')?.addEventListener('submit', submitEmailBoleto);
        document.getElementById('emailBatchForm')?.addEventListener('submit', submitEmailBatch);
        document.getElementById('emailBatchButton')?.addEventListener('click', openEmailBatchModal);
        document.getElementById('emailBatch_consolidate_by_accountant')?.addEventListener('change', () => openEmailBatchModal(false));
        document.getElementById('emailBatchSendableDetailsBtn')?.addEventListener('click', () => openEmailBatchDetails('sendable'));
        document.getElementById('emailBatchIgnoredDetailsBtn')?.addEventListener('click', () => openEmailBatchDetails('ignored'));
        document.getElementById('emailHistoryButton')?.addEventListener('click', openEmailHistoryModal);
        document.getElementById('editDueDateForm')?.addEventListener('submit', submitEditDueDate);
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
        if (canRemittanceBoletos) {
            document.getElementById('remittanceAccount').addEventListener('change', refreshRemittancePanel);
            document.getElementById('loadEligibleButton').addEventListener('click', refreshRemittancePanel);
            document.getElementById('generateRemittanceButton').addEventListener('click', generateRemittance);
        }
        if (canInstructionBoletos) {
            document.getElementById('instructionAccount').addEventListener('change', refreshInstructionPanel);
            document.getElementById('loadInstructionEligibleButton').addEventListener('click', refreshInstructionPanel);
            document.getElementById('generateInstructionButton').addEventListener('click', generateInstruction);
        }
        if (canReturnBoletos) {
            document.getElementById('returnAccount').addEventListener('change', loadReturns);
            document.getElementById('returnUploadForm').addEventListener('submit', uploadReturn);
            document.getElementById('returnsBody').addEventListener('click', (event) => {
                const button = event.target.closest('button[data-action="return-items"]');
                if (button) {
                    loadReturnItems(button.dataset.id);
                }
            });
        }
        if (canReconcileBoletos) {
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
        loadFormData().then(() => loadBoletos());

        const cnabTabBtn = document.getElementById('tab-cnab-btn');
        if (cnabTabBtn) {
            let cnabLoaded = false;
            cnabTabBtn.addEventListener('shown.bs.tab', () => {
                if (cnabLoaded) return;
                cnabLoaded = true;
                Promise.all([
                    canRemittanceBoletos ? refreshRemittancePanel() : Promise.resolve(),
                    canInstructionBoletos ? refreshInstructionPanel() : Promise.resolve(),
                    canReturnBoletos ? loadReturns() : Promise.resolve(),
                    canReconcileBoletos ? loadReturnDivergences() : Promise.resolve(),
                ]);
            });
        }
    });
</script>
