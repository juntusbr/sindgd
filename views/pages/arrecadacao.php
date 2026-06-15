<?php
$permissionList = is_array($permissions ?? null) ? $permissions : [];
$canBankStatement = in_array('tenant.arrecadacao.bank_statement', $permissionList, true);
$canReconcile = in_array('tenant.arrecadacao.reconcile', $permissionList, true);
?>
<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .arrecadacao-toolbar {
        display: grid;
        grid-template-columns: repeat(5, minmax(130px, 1fr)) auto;
        gap: .75rem;
        align-items: end;
    }

    .arrecadacao-advanced-toolbar {
        border-top: 1px solid var(--tblr-border-color);
        display: grid;
        grid-template-columns: repeat(5, minmax(130px, 1fr));
        gap: .75rem;
        margin-top: 1rem;
        padding-top: 1rem;
    }

    .arrecadacao-card-value {
        color: #F97316;
        font-size: 1.35rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .arrecadacao-actions {
        border-top: 1px solid var(--tblr-border-color);
        margin-top: 1rem;
        padding-top: 1rem;
    }

    @media (max-width: 1200px) {
        .arrecadacao-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .arrecadacao-advanced-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 768px) {
        .arrecadacao-toolbar {
            grid-template-columns: 1fr;
        }

        .arrecadacao-advanced-toolbar {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Arrecadação</h2>
            </div>
            <div class="col-auto ms-auto">
                <a class="btn" href="/app/boletos/">Boletos</a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body">
                <div class="arrecadacao-toolbar">
                    <div>
                        <label class="form-label" for="filterYear">Exercício</label>
                        <select class="form-select" id="filterYear"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterType">Tipo de contribuição</label>
                        <select class="form-select" id="filterType"></select>
                    </div>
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
                        <label class="form-label" for="filterAccountant">Escritório</label>
                        <select class="form-select" id="filterAccountant"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterCompany">Contribuinte</label>
                        <select class="form-select" id="filterCompany"></select>
                    </div>
                    <div class="btn-list">
                        <button class="btn" type="button" id="toggleAdvancedFiltersButton" data-bs-toggle="collapse" data-bs-target="#advancedFilters" aria-expanded="false" aria-controls="advancedFilters">Filtros avançados</button>
                    </div>
                </div>
                <div class="collapse" id="advancedFilters">
                    <div class="arrecadacao-advanced-toolbar">
                        <div>
                            <label class="form-label" for="filterCity">Cidade/Base</label>
                            <select class="form-select" id="filterCity"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterDueFrom">Vencimento de</label>
                            <input class="form-control" id="filterDueFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterDueTo">Vencimento até</label>
                            <input class="form-control" id="filterDueTo" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidFrom">Pagamento de</label>
                            <input class="form-control" id="filterPaidFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidTo">Pagamento até</label>
                            <input class="form-control" id="filterPaidTo" type="date">
                        </div>
                        <div class="text-muted small align-self-end">Extrato bancário e conciliação possuem filtros próprios por conta e período.</div>
                    </div>
                </div>
                <div class="arrecadacao-actions">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="subheader">Ações com os filtros atuais</div>
                            <div class="text-muted small">Cards, tabelas, impressão e CSV usam o recorte selecionado acima. Extrato bancário e conciliação têm filtros próprios nas abas.</div>
                        </div>
                        <div class="btn-list">
                            <button class="btn btn-orange" type="button" id="applyFiltersButton">Filtrar</button>
                            <button class="btn" type="button" id="clearFiltersButton">Limpar</button>
                            <button class="btn" type="button" id="printButton">Imprimir arrecadação</button>
                            <button class="btn" type="button" id="exportButton">Exportar CSV</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards mb-3" id="cardsArea">
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Emitidos</div><div class="arrecadacao-card-value" data-card="boletos_emitidos">0</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Pagos</div><div class="arrecadacao-card-value" data-card="boletos_pagos">0</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Contribuintes pagantes</div><div class="arrecadacao-card-value" data-card="contribuintes_pagantes">0</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Vencidos</div><div class="arrecadacao-card-value" data-card="boletos_vencidos">0</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Previsto</div><div class="arrecadacao-card-value" data-card-money="valor_previsto">R$ 0,00</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Recebido</div><div class="arrecadacao-card-value" data-card-money="valor_recebido">R$ 0,00</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Em aberto</div><div class="arrecadacao-card-value" data-card-money="valor_em_aberto">R$ 0,00</div></div></div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card"><div class="card-body"><div class="subheader">Inadimplência</div><div class="arrecadacao-card-value"><span data-card="taxa_inadimplencia">0</span>%</div></div></div>
            </div>
        </div>

        <div class="mb-3">
            <button class="btn btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#complementaryIndicators" aria-expanded="false" aria-controls="complementaryIndicators">
                Indicadores complementares
            </button>
            <div class="collapse mt-2" id="complementaryIndicators">
                <div class="row row-cards">
                    <div class="col-sm-6 col-lg-3">
                        <div class="card"><div class="card-body"><div class="subheader">Abertos / Parciais</div><div class="arrecadacao-card-value"><span data-card="boletos_abertos">0</span> / <span data-card="boletos_parciais">0</span></div></div></div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card"><div class="card-body"><div class="subheader">Contribuintes inadimplentes</div><div class="arrecadacao-card-value" data-card="contribuintes_inadimplentes">0</div></div></div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card"><div class="card-body"><div class="subheader">Cancelados</div><div class="arrecadacao-card-value" data-card="boletos_cancelados">0</div></div></div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card"><div class="card-body"><div class="subheader">Taxa de recebimento</div><div class="arrecadacao-card-value"><span data-card="taxa_recebimento">0</span>%</div></div></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs">
                    <li class="nav-item"><a href="#tab-tipo" class="nav-link active" data-bs-toggle="tab">Por Tipo</a></li>
                    <li class="nav-item"><a href="#tab-escritorio" class="nav-link" data-bs-toggle="tab">Por Escritório</a></li>
                    <li class="nav-item"><a href="#tab-cidade" class="nav-link" data-bs-toggle="tab">Por Cidade/Base</a></li>
                    <li class="nav-item"><a href="#tab-inadimplencia" class="nav-link" data-bs-toggle="tab">Inadimplência</a></li>
                    <li class="nav-item"><a href="#tab-lotes" class="nav-link" data-bs-toggle="tab">Lotes</a></li>
                    <li class="nav-item"><a href="#tab-pagamentos" class="nav-link" data-bs-toggle="tab">Contribuições pagas</a></li>
                    <li class="nav-item"><a href="#tab-extrato" class="nav-link" data-bs-toggle="tab">Extrato Bancário</a></li>
                    <li class="nav-item"><a href="#tab-conciliacao" class="nav-link" data-bs-toggle="tab">Conciliação</a></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane active show" id="tab-tipo">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Tipo</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                                <tbody id="byTypeBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-escritorio">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Escritório</th><th>Contribuintes</th><th>Pagantes</th><th>Inadimplentes</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                                <tbody id="byAccountantBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-cidade">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Cidade/Base</th><th>Contribuintes</th><th>Pagantes</th><th>Inadimplentes</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                                <tbody id="byCityBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-inadimplencia">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Contribuinte</th><th>Tipos</th><th>Boletos</th><th>Vencimento mais antigo</th><th>Valor vencido</th></tr></thead>
                                <tbody id="overdueBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-lotes">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Lote</th><th>Tipo</th><th>Exercício</th><th>Vencimento</th><th>Status</th><th>Boletos</th><th>Total</th><th>Criado por</th></tr></thead>
                                <tbody id="batchesBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-pagamentos">
                        <div class="table-responsive sindg-table-card">
                            <table class="table table-vcenter card-table" data-sindg-paginated>
                                <thead><tr><th>Contribuinte</th><th>Tipo</th><th>Pagamento</th><th>Valor pago</th><th>Origem</th><th>Status</th><th>Protocolo</th></tr></thead>
                                <tbody id="paymentsBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-extrato">
                        <div class="alert alert-info mb-3">
                            Área de tesouraria: extrato bancário usa conta e período próprios. Ele não baixa boletos nem substitui retorno CNAB, webhook ou conciliação.
                        </div>
                        <div class="row g-3 align-items-end mb-3">
                            <div class="col-lg-5">
                                <label class="form-label" for="statementAccount">Conta</label>
                                <select class="form-select" id="statementAccount">
                                    <option value="">Carregando contas...</option>
                                </select>
                            </div>
                            <div class="col-md-3 col-lg-2">
                                <label class="form-label" for="statementDateFrom">Data inicial</label>
                                <input class="form-control" id="statementDateFrom" type="date">
                            </div>
                            <div class="col-md-3 col-lg-2">
                                <label class="form-label" for="statementDateTo">Data final</label>
                                <input class="form-control" id="statementDateTo" type="date">
                            </div>
                            <div class="col-lg-3">
                                <div class="btn-list">
                                    <?php if ($canBankStatement): ?>
                                        <button class="btn btn-orange" type="button" id="statementQueryButton">Consultar banco</button>
                                        <button class="btn" type="button" id="statementExportButton" disabled>Exportar CSV</button>
                                    <?php else: ?>
                                        <button class="btn" type="button" disabled>Consulta restrita ao admin</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="row row-cards mb-3">
                            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Saldo atual</div><div class="arrecadacao-card-value" data-statement-money="saldo_atual">R$ 0,00</div></div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Saldo anterior</div><div class="arrecadacao-card-value" data-statement-money="saldo_anterior">R$ 0,00</div></div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Créditos</div><div class="arrecadacao-card-value" data-statement-money="total_credit">R$ 0,00</div></div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Débitos</div><div class="arrecadacao-card-value" data-statement-money="total_debit">R$ 0,00</div></div></div></div>
                            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Lançamentos</div><div class="arrecadacao-card-value" data-statement-count="entry_count">0</div></div></div></div>
                        </div>

                        <div class="row g-3">
                            <div class="col-lg-8">
                                <div class="card">
                                    <div class="card-header"><h3 class="card-title">Lançamentos</h3></div>
                                    <div class="table-responsive sindg-table-card">
                                        <table class="table table-vcenter card-table" data-sindg-paginated>
                                            <thead><tr><th>Data</th><th>Tipo</th><th>Descrição</th><th>Documento</th><th>Valor</th><th>Complemento</th></tr></thead>
                                            <tbody id="statementEntriesBody"><tr><td colspan="6" class="text-muted">Selecione uma consulta de extrato.</td></tr></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card">
                                    <div class="card-header"><h3 class="card-title">Histórico de consultas</h3></div>
                                    <div class="table-responsive sindg-table-card">
                                        <table class="table table-vcenter card-table" data-sindg-paginated>
                                            <thead><tr><th>Período</th><th>Conta</th><th>Status</th><th></th></tr></thead>
                                            <tbody id="statementHistoryBody"><tr><td colspan="4" class="text-muted">Carregando histórico...</td></tr></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="tab-pane" id="tab-conciliacao">
                        <div class="alert alert-info mb-3">
                            Área de tesouraria: conciliação cruza lançamentos de extrato com boletos. Matches fortes podem baixar boletos; ambiguidades ficam para resolução manual auditada.
                        </div>
                        <div class="row g-3 align-items-end mb-3">
                            <div class="col-lg-5">
                                <label class="form-label" for="reconciliationAccount">Conta</label>
                                <select class="form-select" id="reconciliationAccount">
                                    <option value="">Carregando contas...</option>
                                </select>
                            </div>
                            <div class="col-md-3 col-lg-2">
                                <label class="form-label" for="reconciliationDateFrom">Data inicial</label>
                                <input class="form-control" id="reconciliationDateFrom" type="date">
                            </div>
                            <div class="col-md-3 col-lg-2">
                                <label class="form-label" for="reconciliationDateTo">Data final</label>
                                <input class="form-control" id="reconciliationDateTo" type="date">
                            </div>
                            <div class="col-lg-3">
                                <?php if ($canReconcile): ?>
                                    <button class="btn btn-orange" type="button" id="reconciliationRunButton">Conciliar período</button>
                                <?php else: ?>
                                    <button class="btn" type="button" disabled>Conciliação restrita ao admin</button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-lg-8">
                                <div class="card">
                                    <div class="card-header"><h3 class="card-title">Itens da conciliação</h3></div>
                                    <div class="table-responsive sindg-table-card">
                                        <table class="table table-vcenter card-table" data-sindg-paginated>
                                            <thead><tr><th>Data</th><th>Lançamento</th><th>Valor</th><th>Status</th><th>Boleto</th><th></th></tr></thead>
                                            <tbody id="reconciliationItemsBody"><tr><td colspan="6" class="text-muted">Selecione uma execução de conciliação.</td></tr></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="card">
                                    <div class="card-header"><h3 class="card-title">Histórico</h3></div>
                                    <div class="table-responsive sindg-table-card">
                                        <table class="table table-vcenter card-table" data-sindg-paginated>
                                            <thead><tr><th>Período</th><th>Resumo</th><th></th></tr></thead>
                                            <tbody id="reconciliationRunsBody"><tr><td colspan="3" class="text-muted">Carregando conciliações...</td></tr></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="reconciliationResolveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="reconciliationResolveForm">
            <div class="modal-header">
                <h5 class="modal-title">Resolver conciliação</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="reconciliationItemId">
                <div class="mb-3">
                    <label class="form-label" for="reconciliationAction">Ação</label>
                    <select class="form-select" id="reconciliationAction" required>
                        <option value="apply_payment">Vincular boleto e aplicar baixa</option>
                        <option value="ignore">Ignorar lançamento</option>
                        <option value="mark_fee">Marcar como taxa</option>
                        <option value="mark_direct_deposit">Marcar como depósito direto</option>
                        <option value="mark_refund">Marcar como estorno/devolução</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="reconciliationBoletoId">Boleto candidato</label>
                    <select class="form-select" id="reconciliationBoletoId"></select>
                </div>
                <div>
                    <label class="form-label" for="reconciliationReason">Justificativa</label>
                    <textarea class="form-control" id="reconciliationReason" rows="3" required></textarea>
                    <div class="form-hint">Descreva a decisão operacional de conciliação. Não inclua dados pessoais sensíveis ou informações bancárias desnecessárias.</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-orange">Resolver</button>
            </div>
        </form>
    </div>
</div>

<script>
    const canBankStatement = <?= json_encode($canBankStatement) ?>;
    const canReconcile = <?= json_encode($canReconcile) ?>;
    const moneyFormatter = new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'});
    let statementAccounts = [];
    let activeStatementQueryId = null;
    let activeReconciliationRunId = null;
    let reconciliationModal = null;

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
        return moneyFormatter.format(Number(value || 0));
    }

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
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
            generated: '<span class="badge bg-blue-lt">Gerado</span>',
        };

        return map[status] || escapeHtml(status || '-');
    }

    function filterQuery() {
        const params = new URLSearchParams();
        const mapping = {
            exercise_year: 'filterYear',
            contribution_type_id: 'filterType',
            status: 'filterStatus',
            due_from: 'filterDueFrom',
            due_to: 'filterDueTo',
            paid_from: 'filterPaidFrom',
            paid_to: 'filterPaidTo',
            company_id: 'filterCompany',
            accountant_id: 'filterAccountant',
            city_id: 'filterCity',
        };

        Object.entries(mapping).forEach(([key, id]) => {
            const value = document.getElementById(id).value;

            if (value) {
                params.set(key, value);
            }
        });

        return params.toString();
    }

    function apiUrl(path) {
        const query = filterQuery();
        return `${path}${query ? `?${query}` : ''}`;
    }

    function setEmpty(tbody, columns, message) {
        tbody.innerHTML = `<tr><td colspan="${columns}" class="text-muted">${escapeHtml(message)}</td></tr>`;
    }

    function renderCards(cards) {
        document.querySelectorAll('[data-card]').forEach((element) => {
            const key = element.dataset.card;
            element.textContent = Number(cards[key] || 0).toLocaleString('pt-BR');
        });
        document.querySelectorAll('[data-card-money]').forEach((element) => {
            const key = element.dataset.cardMoney;
            element.textContent = money(cards[key]);
        });
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function companyLabel(item) {
        return `${item.razao_social || '-'}${item.cnpj ? ` (${item.cnpj})` : ''}`;
    }

    function accountantLabel(item) {
        return `${item.name || '-'}${item.document ? ` (${item.document})` : ''}`;
    }

    function cityLabel(item) {
        return `${item.name || '-'}${item.uf ? `/${item.uf}` : ''}`;
    }

    function fillOptionSelect(select, items, labelFn, selectedValue = '') {
        select.innerHTML = '<option value="">Todos</option>' + (items || []).map((item) => {
            const selected = String(item.id) === String(selectedValue) ? ' selected' : '';
            return `<option value="${escapeHtml(item.id)}"${selected}>${escapeHtml(labelFn(item))}</option>`;
        }).join('');
    }

    function fillFilterOptions(data) {
        const yearSelect = document.getElementById('filterYear');
        const selectedYear = yearSelect.value;
        const years = data.years || [new Date().getFullYear()];
        yearSelect.innerHTML = '<option value="">Todos</option>' + years.map((year) => {
            const selected = String(year) === selectedYear ? ' selected' : '';
            return `<option value="${escapeHtml(year)}"${selected}>${escapeHtml(year)}</option>`;
        }).join('');
        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(yearSelect, {
                placeholder: 'Buscar exercício',
                emptyText: 'Exercício não encontrado.',
                allowClear: true,
            });
        }

        const typeSelect = document.getElementById('filterType');
        const selectedType = typeSelect.value;
        typeSelect.innerHTML = '<option value="">Todos</option>' + (data.contribution_types || []).map((type) => {
            const selected = String(type.id) === selectedType ? ' selected' : '';
            return `<option value="${escapeHtml(type.id)}"${selected}>${escapeHtml(type.description)}</option>`;
        }).join('');

        fillOptionSelect(document.getElementById('filterAccountant'), data.accountants || [], accountantLabel, document.getElementById('filterAccountant').value);
        fillOptionSelect(document.getElementById('filterCompany'), data.companies || [], companyLabel, document.getElementById('filterCompany').value);
        fillOptionSelect(document.getElementById('filterCity'), data.cities || [], cityLabel, document.getElementById('filterCity').value);

        if (window.SindGSearchableSelect) {
            window.SindGSearchableSelect.enhance(typeSelect, {
                placeholder: 'Buscar tipo',
                emptyText: 'Tipo não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('filterAccountant'), {
                placeholder: 'Buscar escritório',
                emptyText: 'Escritório não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('filterCompany'), {
                placeholder: 'Buscar contribuinte',
                emptyText: 'Contribuinte não encontrado.',
                allowClear: true,
            });
            window.SindGSearchableSelect.enhance(document.getElementById('filterCity'), {
                placeholder: 'Buscar cidade',
                emptyText: 'Cidade não encontrada.',
                allowClear: true,
            });
        }
    }

    function renderByType(rows) {
        const body = document.getElementById('byTypeBody');

        if (!rows.length) {
            setEmpty(body, 7, 'Nenhum valor por tipo encontrado.');
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td>${escapeHtml(row.description)}</td>
                <td>${Number(row.boletos_emitidos || 0).toLocaleString('pt-BR')}</td>
                <td>${Number(row.boletos_pagos || 0).toLocaleString('pt-BR')}</td>
                <td>${Number(row.boletos_vencidos || 0).toLocaleString('pt-BR')}</td>
                <td>${money(row.valor_previsto)}</td>
                <td>${money(row.valor_recebido)}</td>
                <td>${money(row.valor_em_aberto)}</td>
            </tr>
        `).join('');
    }

    function renderOverdue(rows) {
        const body = document.getElementById('overdueBody');

        if (!rows.length) {
            setEmpty(body, 5, 'Nenhum contribuinte inadimplente encontrado.');
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td><div class="fw-semibold">${escapeHtml(row.razao_social)}</div><div class="text-muted small">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.tipos)}</td>
                <td>${Number(row.boletos_vencidos || 0).toLocaleString('pt-BR')}</td>
                <td>${dateLabel(row.vencimento_mais_antigo)}</td>
                <td>${money(row.valor_vencido)}</td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(body);
    }

    function renderOperationalDimension(bodyId, rows, emptyMessage, labelRenderer = null) {
        const body = document.getElementById(bodyId);
        if (!rows.length) {
            setEmpty(body, 10, emptyMessage);
            return;
        }

        body.innerHTML = rows.map((row) => {
            const label = labelRenderer ? labelRenderer(row) : row.label;
            return `
                <tr>
                    <td>${escapeHtml(label || '-')}</td>
                    <td>${Number(row.contribuintes || 0).toLocaleString('pt-BR')}</td>
                    <td>${Number(row.contribuintes_pagantes || 0).toLocaleString('pt-BR')}</td>
                    <td>${Number(row.contribuintes_inadimplentes || 0).toLocaleString('pt-BR')}</td>
                    <td>${Number(row.boletos_emitidos || 0).toLocaleString('pt-BR')}</td>
                    <td>${Number(row.boletos_pagos || 0).toLocaleString('pt-BR')}</td>
                    <td>${Number(row.boletos_vencidos || 0).toLocaleString('pt-BR')}</td>
                    <td>${money(row.valor_previsto)}</td>
                    <td>${money(row.valor_recebido)}</td>
                    <td>${money(row.valor_em_aberto)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderBatches(rows) {
        const body = document.getElementById('batchesBody');

        if (!rows.length) {
            setEmpty(body, 8, 'Nenhum lote encontrado.');
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td>#${escapeHtml(row.id)}</td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td>${escapeHtml(row.exercise_year)}</td>
                <td>${dateLabel(row.due_date)}</td>
                <td>${statusBadge(row.status)}</td>
                <td>${Number(row.total_boletos || 0).toLocaleString('pt-BR')}</td>
                <td>${money(row.total_amount)}</td>
                <td>${escapeHtml(row.created_by_name || '-')}</td>
            </tr>
        `).join('');
    }

    function renderPayments(rows) {
        const body = document.getElementById('paymentsBody');

        if (!rows.length) {
            setEmpty(body, 7, 'Nenhum pagamento encontrado.');
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td><div class="fw-semibold">${escapeHtml(row.razao_social)}</div><div class="text-muted small">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                <td>${escapeHtml(row.contribution_type_description)}</td>
                <td>${dateLabel(row.paid_at)}</td>
                <td>${money(row.amount_paid)}</td>
                <td>${escapeHtml(row.payment_source || '-')}</td>
                <td>${statusBadge(row.status)}</td>
                <td><span class="text-muted">${escapeHtml(row.protocol)}</span></td>
            </tr>
        `).join('');
        window.SindGCopy?.refresh(body);
    }

    function statementAccountLabel(account) {
        const digit = account.account_digit ? `-${account.account_digit}` : '';
        const branchDigit = account.branch_digit ? `-${account.branch_digit}` : '';
        return `${account.bank_code_febraban} ${account.bank_name} / Ag. ${account.branch_code}${branchDigit} / Cc. ${account.account_number}${digit}`;
    }

    function resetStatementCards() {
        document.querySelectorAll('[data-statement-money]').forEach((element) => {
            element.textContent = money(0);
        });
        document.querySelectorAll('[data-statement-count]').forEach((element) => {
            element.textContent = '0';
        });
    }

    function renderStatementCards(query) {
        document.querySelectorAll('[data-statement-money]').forEach((element) => {
            element.textContent = money(query?.[element.dataset.statementMoney] || 0);
        });
        document.querySelectorAll('[data-statement-count]').forEach((element) => {
            element.textContent = Number(query?.[element.dataset.statementCount] || 0).toLocaleString('pt-BR');
        });
    }

    function directionBadge(direction) {
        if (direction === 'credit') {
            return '<span class="badge bg-green-lt">Crédito</span>';
        }
        if (direction === 'debit') {
            return '<span class="badge bg-red-lt">Débito</span>';
        }
        return '<span class="badge bg-secondary-lt">Outro</span>';
    }

    function statementStatusBadge(row) {
        if (row.status === 'success') {
            return '<span class="badge bg-green-lt">OK</span>';
        }
        return `<span class="badge bg-red-lt" title="${escapeHtml(row.error_message || '')}">Erro</span>`;
    }

    function reconciliationStatusBadge(status) {
        const map = {
            matched: '<span class="badge bg-green-lt">Conciliado</span>',
            possible_match: '<span class="badge bg-yellow-lt">Possível</span>',
            unmatched: '<span class="badge bg-secondary-lt">Sem vínculo</span>',
            fee: '<span class="badge bg-blue-lt">Taxa</span>',
            refund: '<span class="badge bg-red-lt">Estorno</span>',
            direct_deposit: '<span class="badge bg-purple-lt">Depósito</span>',
            ignored: '<span class="badge bg-secondary-lt">Ignorado</span>',
        };
        return map[status] || escapeHtml(status || '-');
    }

    function renderStatementAccounts(payload) {
        const select = document.getElementById('statementAccount');
        const reconciliationSelect = document.getElementById('reconciliationAccount');
        statementAccounts = payload.accounts || [];
        if (!statementAccounts.length) {
            select.innerHTML = '<option value="">Nenhuma conta com API configurada</option>';
            if (reconciliationSelect) reconciliationSelect.innerHTML = '<option value="">Nenhuma conta com API configurada</option>';
            return;
        }
        const current = select.value;
        select.innerHTML = '<option value="">Selecione uma conta</option>' + statementAccounts.map((account) => {
            const selected = String(account.id) === String(current) ? ' selected' : '';
            const env = account.environment === 'sandbox' ? ' · Sandbox' : '';
            return `<option value="${escapeHtml(account.id)}"${selected}>${escapeHtml(statementAccountLabel(account) + env)}</option>`;
        }).join('');
        if (reconciliationSelect) {
            const currentRec = reconciliationSelect.value;
            reconciliationSelect.innerHTML = '<option value="">Selecione uma conta</option>' + statementAccounts.map((account) => {
                const selected = String(account.id) === String(currentRec) ? ' selected' : '';
                const env = account.environment === 'sandbox' ? ' · Sandbox' : '';
                return `<option value="${escapeHtml(account.id)}"${selected}>${escapeHtml(statementAccountLabel(account) + env)}</option>`;
            }).join('');
        }
    }

    function renderStatementEntries(rows) {
        const body = document.getElementById('statementEntriesBody');
        if (!rows.length) {
            setEmpty(body, 6, 'Nenhum lançamento retornado nesta consulta.');
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td>${dateLabel(row.posted_at || row.movement_at)}</td>
                <td>${directionBadge(row.direction)}</td>
                <td><div class="fw-semibold">${escapeHtml(row.description || '-')}</div><div class="text-muted small">${escapeHtml(row.raw_type || '')}</div></td>
                <td>${escapeHtml(row.document_number || '-')}</td>
                <td class="${row.direction === 'debit' ? 'text-danger' : 'text-success'}">${money(row.amount)}</td>
                <td>${escapeHtml(row.complement || '-')}</td>
            </tr>
        `).join('');
    }

    function renderStatementHistory(rows) {
        const body = document.getElementById('statementHistoryBody');
        if (!rows.length) {
            setEmpty(body, 4, 'Nenhuma consulta de extrato registrada.');
            return;
        }

        body.innerHTML = rows.map((row) => {
            const account = `${row.code_febraban || ''} ${row.bank_name || ''} · ${row.account_number || ''}`;
            return `
                <tr>
                    <td><div>${dateLabel(row.date_from)} a ${dateLabel(row.date_to)}</div><div class="text-muted small">${Number(row.entry_count || 0).toLocaleString('pt-BR')} lançamento(s)</div></td>
                    <td>${escapeHtml(account)}</td>
                    <td>${statementStatusBadge(row)}</td>
                    <td><button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-statement-query="${escapeHtml(row.id)}" title="Ver lançamentos" data-bs-toggle="tooltip">↗</button></td>
                </tr>
            `;
        }).join('');
        window.bootstrap?.Tooltip && body.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
    }

    function loadStatementAccounts() {
        return fetch('/api/arrecadacao/bank-statements/accounts/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar contas de extrato.');
                    return;
                }
                renderStatementAccounts(payload.data || {});
            })
            .catch(() => showToast('Não foi possível carregar contas de extrato.'));
    }

    function loadStatementHistory() {
        const accountId = document.getElementById('statementAccount')?.value || '';
        const query = accountId ? `?bank_account_id=${encodeURIComponent(accountId)}` : '';
        return fetch('/api/arrecadacao/bank-statements/' + query)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar histórico de extratos.');
                    return;
                }
                renderStatementHistory(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar histórico de extratos.'));
    }

    function loadStatementEntries(queryId) {
        return fetch(`/api/arrecadacao/bank-statements/entries/?query_id=${encodeURIComponent(queryId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar lançamentos.');
                    return;
                }
                activeStatementQueryId = queryId;
                document.getElementById('statementExportButton')?.removeAttribute('disabled');
                renderStatementEntries(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar lançamentos.'));
    }

    function queryBankStatement() {
        if (!canBankStatement) {
            return;
        }
        const btn = document.getElementById('statementQueryButton');
        const payload = {
            bank_account_id: Number(document.getElementById('statementAccount').value || 0),
            date_from: document.getElementById('statementDateFrom').value,
            date_to: document.getElementById('statementDateTo').value,
        };
        if (!payload.bank_account_id || !payload.date_from || !payload.date_to) {
            showToast('Informe conta, data inicial e data final.');
            return;
        }
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Consultando...';
        fetch('/api/arrecadacao/bank-statements/query/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((responsePayload) => {
                btn.disabled = false;
                btn.textContent = original;
                if (!responsePayload.success) {
                    showToast(bankErrorMessage(responsePayload, 'Não foi possível consultar o extrato.'));
                    loadStatementHistory();
                    return;
                }
                const query = responsePayload.data?.query || {};
                activeStatementQueryId = query.id;
                renderStatementCards(query);
                renderStatementEntries(responsePayload.data?.entries || []);
                document.getElementById('statementExportButton')?.removeAttribute('disabled');
                loadStatementHistory();
                showToast(responsePayload.message || 'Extrato consultado.');
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = original;
                showToast('Erro de rede ao consultar extrato.');
            });
    }

    function exportBankStatement() {
        if (!activeStatementQueryId) {
            showToast('Selecione uma consulta de extrato antes de exportar.');
            return;
        }
        window.location.href = `/api/arrecadacao/bank-statements/export/?query_id=${encodeURIComponent(activeStatementQueryId)}`;
    }

    function loadReconciliationRuns() {
        const accountId = document.getElementById('reconciliationAccount')?.value || '';
        const query = accountId ? `?bank_account_id=${encodeURIComponent(accountId)}` : '';
        return fetch('/api/arrecadacao/reconciliation/runs' + query)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) { showToast(payload.message || 'Não foi possível carregar conciliações.'); return; }
                renderReconciliationRuns(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar conciliações.'));
    }

    function renderReconciliationRuns(rows) {
        const body = document.getElementById('reconciliationRunsBody');
        if (!rows.length) {
            setEmpty(body, 3, 'Nenhuma conciliação registrada.');
            return;
        }
        body.innerHTML = rows.map((row) => `
            <tr>
                <td><div>${dateLabel(row.date_from)} a ${dateLabel(row.date_to)}</div><div class="text-muted small">${escapeHtml(row.account_number || '')}</div></td>
                <td><div class="small">OK ${Number(row.matched_count || 0)} · Poss. ${Number(row.possible_count || 0)}</div><div class="small text-muted">Sem vínculo ${Number(row.unmatched_count || 0)} · Taxas ${Number(row.fee_count || 0)}</div></td>
                <td><button class="btn btn-sm btn-icon sindg-action-btn btn-outline-secondary" type="button" data-reconciliation-run="${escapeHtml(row.id)}" title="Ver itens" data-bs-toggle="tooltip">↗</button></td>
            </tr>
        `).join('');
        window.bootstrap?.Tooltip && body.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
    }

    function loadReconciliationItems(runId) {
        return fetch(`/api/arrecadacao/reconciliation/items/?run_id=${encodeURIComponent(runId)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) { showToast(payload.message || 'Não foi possível carregar itens.'); return; }
                activeReconciliationRunId = runId;
                renderReconciliationItems(payload.data || []);
            })
            .catch(() => showToast('Não foi possível carregar itens.'));
    }

    function renderReconciliationItems(rows) {
        const body = document.getElementById('reconciliationItemsBody');
        if (!rows.length) {
            setEmpty(body, 6, 'Nenhum item nesta conciliação.');
            return;
        }
        body.innerHTML = rows.map((row) => `
            <tr>
                <td>${dateLabel(row.posted_at || row.movement_at)}</td>
                <td><div class="fw-semibold">${escapeHtml(row.description || '-')}</div><div class="text-muted small">${escapeHtml(row.match_reason || '')}</div></td>
                <td class="${row.direction === 'debit' ? 'text-danger' : 'text-success'}">${money(row.amount)}</td>
                <td>${reconciliationStatusBadge(row.status)}</td>
                <td>${row.boleto_id ? `<div>${escapeHtml(row.protocol || '#'+row.boleto_id)}</div><div class="text-muted small">${escapeHtml(row.razao_social || '')}</div>` : '<span class="text-muted">—</span>'}</td>
                <td>${canReconcile && ['possible_match','unmatched','direct_deposit','fee','refund'].includes(row.status) ? `<button class="btn btn-sm btn-icon sindg-action-btn btn-outline-success" type="button" data-reconciliation-resolve="${escapeHtml(row.id)}" title="Resolver" data-bs-toggle="tooltip">✓</button>` : ''}</td>
            </tr>
        `).join('');
        window.bootstrap?.Tooltip && body.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
    }

    function runReconciliation() {
        if (!canReconcile) return;
        const btn = document.getElementById('reconciliationRunButton');
        const payload = {
            bank_account_id: Number(document.getElementById('reconciliationAccount').value || 0),
            date_from: document.getElementById('reconciliationDateFrom').value,
            date_to: document.getElementById('reconciliationDateTo').value,
        };
        if (!payload.bank_account_id || !payload.date_from || !payload.date_to) {
            showToast('Informe conta, data inicial e data final.');
            return;
        }
        const original = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Conciliando...';
        fetch('/api/arrecadacao/reconciliation/run/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        }).then((response) => response.json())
            .then((payloadResponse) => {
                btn.disabled = false;
                btn.textContent = original;
                if (!payloadResponse.success) { showToast(payloadResponse.message || 'Não foi possível conciliar.'); return; }
                activeReconciliationRunId = payloadResponse.data.id;
                showToast(payloadResponse.message || 'Conciliação executada.');
                loadReconciliationRuns();
                loadReconciliationItems(activeReconciliationRunId);
                loadAll();
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = original;
                showToast('Erro de rede ao conciliar.');
            });
    }

    function openReconciliationResolve(itemId) {
        document.getElementById('reconciliationResolveForm').reset();
        document.getElementById('reconciliationItemId').value = itemId;
        const select = document.getElementById('reconciliationBoletoId');
        select.innerHTML = '<option value="">Carregando candidatos...</option>';
        fetch(`/api/arrecadacao/reconciliation/candidates/?item_id=${encodeURIComponent(itemId)}`)
            .then((response) => response.json())
            .then((payload) => {
                const items = payload.data || [];
                select.innerHTML = '<option value="">Selecione se for aplicar baixa</option>' + items.map((item) => `<option value="${escapeHtml(item.id)}">${escapeHtml(item.protocol || '#'+item.id)} · ${money(item.expected_amount || item.amount_original)} · ${dateLabel(item.due_date)}</option>`).join('');
            })
            .catch(() => { select.innerHTML = '<option value="">Não foi possível carregar candidatos</option>'; });
        reconciliationModal.show();
    }

    function submitReconciliationResolve(event) {
        event.preventDefault();
        const itemId = document.getElementById('reconciliationItemId').value;
        const payload = {
            action: document.getElementById('reconciliationAction').value,
            boleto_id: Number(document.getElementById('reconciliationBoletoId').value || 0) || null,
            reason: document.getElementById('reconciliationReason').value.trim(),
        };
        fetch(`/api/arrecadacao/reconciliation/resolve/?item_id=${encodeURIComponent(itemId)}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        }).then((response) => response.json())
            .then((payloadResponse) => {
                if (!payloadResponse.success) { showToast(payloadResponse.message || 'Não foi possível resolver.'); return; }
                reconciliationModal.hide();
                showToast(payloadResponse.message || 'Item resolvido.');
                if (activeReconciliationRunId) loadReconciliationItems(activeReconciliationRunId);
                loadAll();
            })
            .catch(() => showToast('Erro de rede ao resolver conciliação.'));
    }

    function loadJson(path, renderer, message) {
        return fetch(apiUrl(path))
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                renderer(payload.data);
            })
            .catch(() => showToast(message));
    }

    function loadAll() {
        return fetch(apiUrl('/api/arrecadacao/stats/'))
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                renderCards(payload.data.cards || {});
                fillFilterOptions(payload.data || {});
                return Promise.all([
                    loadJson('/api/arrecadacao/by-type/', renderByType, 'Não foi possível carregar valores por tipo.'),
                    loadJson('/api/arrecadacao/by-accountant/', (rows) => renderOperationalDimension('byAccountantBody', rows, 'Nenhuma arrecadação por escritório encontrada.'), 'Não foi possível carregar valores por escritório.'),
                    loadJson('/api/arrecadacao/by-city/', (rows) => renderOperationalDimension('byCityBody', rows, 'Nenhuma arrecadação por cidade encontrada.', (row) => `${row.label || '-'}${row.uf ? `/${row.uf}` : ''}`), 'Não foi possível carregar valores por cidade.'),
                    loadJson('/api/arrecadacao/overdue/', renderOverdue, 'Não foi possível carregar inadimplência.'),
                    loadJson('/api/arrecadacao/batches/', renderBatches, 'Não foi possível carregar lotes.'),
                    loadJson('/api/arrecadacao/payments/', renderPayments, 'Não foi possível carregar pagamentos.'),
                    loadStatementAccounts().then(loadStatementHistory),
                    loadReconciliationRuns(),
                ]);
            })
            .catch(() => showToast('Não foi possível carregar o módulo de arrecadação.'));
    }

    document.getElementById('applyFiltersButton').addEventListener('click', loadAll);
    document.getElementById('clearFiltersButton').addEventListener('click', () => {
        ['filterYear', 'filterType', 'filterStatus', 'filterAccountant', 'filterCompany', 'filterCity', 'filterDueFrom', 'filterDueTo', 'filterPaidFrom', 'filterPaidTo'].forEach((id) => {
            document.getElementById(id).value = '';
        });
        loadAll();
    });
    document.getElementById('advancedFilters')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Ocultar filtros';
    });
    document.getElementById('advancedFilters')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Filtros avançados';
    });
    document.getElementById('exportButton').addEventListener('click', () => {
        window.location.href = apiUrl('/api/arrecadacao/export/');
    });
    document.getElementById('printButton').addEventListener('click', () => {
        window.open(apiUrl('/app/arrecadacao/imprimir'), '_blank', 'noopener');
    });
    document.getElementById('statementAccount')?.addEventListener('change', () => {
        activeStatementQueryId = null;
        document.getElementById('statementExportButton')?.setAttribute('disabled', 'disabled');
        resetStatementCards();
        setEmpty(document.getElementById('statementEntriesBody'), 6, 'Selecione uma consulta de extrato.');
        loadStatementHistory();
    });
    document.getElementById('statementQueryButton')?.addEventListener('click', queryBankStatement);
    document.getElementById('statementExportButton')?.addEventListener('click', exportBankStatement);
    document.getElementById('reconciliationRunButton')?.addEventListener('click', runReconciliation);
    document.getElementById('reconciliationResolveForm')?.addEventListener('submit', submitReconciliationResolve);
    document.getElementById('reconciliationAccount')?.addEventListener('change', () => {
        activeReconciliationRunId = null;
        setEmpty(document.getElementById('reconciliationItemsBody'), 6, 'Selecione uma execução de conciliação.');
        loadReconciliationRuns();
    });
    document.getElementById('statementHistoryBody')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-statement-query]');
        if (button) {
            loadStatementEntries(button.dataset.statementQuery);
        }
    });
    document.getElementById('reconciliationRunsBody')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-reconciliation-run]');
        if (button) loadReconciliationItems(button.dataset.reconciliationRun);
    });
    document.getElementById('reconciliationItemsBody')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-reconciliation-resolve]');
        if (button) openReconciliationResolve(button.dataset.reconciliationResolve);
    });

    document.addEventListener('DOMContentLoaded', () => {
        reconciliationModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('reconciliationResolveModal'));
        loadAll();
    });
</script>
