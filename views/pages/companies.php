<?php
$permissions = $user['permissions'] ?? [];
if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}
$permissionList = is_array($permissions) ? $permissions : [];
$canManage = in_array('tenant.contribuintes.manage', $permissionList, true);
$canManageMasterData = in_array('tenant.master_data.manage', $permissionList, true);
$canViewBoletoHistory = in_array('tenant.feature.boletos', $permissionList, true)
    && in_array('tenant.boletos.view', $permissionList, true);
$canGenerateBoletos = $canViewBoletoHistory
    && in_array('tenant.boletos.manage', $permissionList, true);
$canGenerateGuias = $canGenerateBoletos
    && in_array('tenant.boletos.remittance', $permissionList, true);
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

    .contribution-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(130px, 1fr));
        gap: .75rem;
    }

    .table-card-spacious {
        padding: .75rem;
    }

    .company-actions {
        display: inline-flex;
        gap: .25rem;
        white-space: nowrap;
    }

    .searchable-field {
        position: relative;
    }

    .searchable-options {
        position: absolute;
        z-index: 1060;
        top: calc(100% + .25rem);
        left: 0;
        right: 0;
        max-height: 14rem;
        overflow-y: auto;
        background: var(--tblr-bg-surface, #fff);
        border: 1px solid var(--tblr-border-color, #dadfe5);
        border-radius: .375rem;
        box-shadow: 0 .5rem 1rem rgba(0, 0, 0, .08);
    }

    .searchable-option {
        width: 100%;
        padding: .5rem .75rem;
        border: 0;
        background: transparent;
        text-align: left;
    }

    .searchable-option:hover,
    .searchable-option:focus {
        background: rgba(249, 115, 22, .08);
        outline: 0;
    }

    .searchable-option.active {
        color: #F97316;
        font-weight: 600;
    }

    .searchable-chips {
        display: flex;
        flex-wrap: wrap;
        gap: .375rem;
        margin-top: .5rem;
    }

    .searchable-chip {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        max-width: 100%;
        padding: .25rem .5rem;
        border-radius: 999px;
        background: rgba(249, 115, 22, .1);
        color: #9A3412;
        font-size: .8125rem;
    }

    .searchable-chip button {
        border: 0;
        background: transparent;
        color: inherit;
        line-height: 1;
        padding: 0;
    }

    .contribution-checkbox-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .5rem .75rem;
    }

    @media (max-width: 768px) {
        .contribution-checkbox-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 992px) {
        .contribution-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Gestão de Contribuintes</h2>
            </div>
            <div class="col-auto ms-auto">
                <div class="btn-list">
                    <?php if ($canManage): ?>
                    <button class="btn btn-orange" id="newCompanyButton" type="button">Novo Contribuinte</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-body border-bottom">
                <div class="sindg-filter-grid">
                    <div>
                        <label class="form-label" for="companiesListSearch">Buscar</label>
                        <input class="form-control" id="companiesListSearch" type="search" placeholder="Contribuinte, CNPJ, código externo, cidade ou CNAE">
                    </div>
                    <div>
                        <label class="form-label" for="companiesStatusFilter">Status</label>
                        <select class="form-select" id="companiesStatusFilter">
                            <option value="1" selected>Ativos</option>
                            <option value="0">Inativos</option>
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="companiesLegacyImportFilter">Origem</label>
                        <select class="form-select" id="companiesLegacyImportFilter">
                            <option value="">Todos</option>
                            <option value="1">Importado de sistema legado</option>
                            <option value="0">Cadastrado no SindG</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="companiesQualityFlagFilter">Flags cadastrais</label>
                        <select class="form-select" id="companiesQualityFlagFilter">
                            <option value="">Todos</option>
                            <option value="cnpj_duplicate">Duplicado</option>
                            <option value="cnpj_duplicate_all_active">Duplicado — todos ativos</option>
                            <option value="duplicate_paid_collision_no_merge">Duplicado com pagamentos em ambos</option>
                            <option value="cnpj_invalid_digit">Dígito inválido</option>
                            <option value="cnpj_missing">Ausente</option>
                            <option value="bank_boleto_invalid">Cadastro bancário inválido</option>
                            <option value="bank_boleto_cnpj_invalid">CNPJ inválido para boleto</option>
                            <option value="bank_boleto_zip_invalid">CEP inválido para boleto</option>
                            <option value="bank_boleto_address_incomplete">Endereço incompleto para boleto</option>
                            <option value="sitcs_invalid">Cadastro SITCS inválido</option>
                            <option value="sitcs_cnpj_invalid">CNPJ inválido para guia SITCS</option>
                            <option value="sitcs_address_invalid">Endereço incompleto para guia SITCS</option>
                            <option value="sitcs_cnae_invalid">CNAE inválido para guia SITCS</option>
                            <option value="sitcs_capital_invalid">Capital inválido para guia SITCS</option>
                            <option value="sitcs_value_invalid">Valor inválido para guia SITCS</option>
                            <option value="sitcs_due_date_invalid">Vencimento inválido para guia SITCS</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="companiesEmailStatusFilter">Situação de e-mail</label>
                        <select class="form-select" id="companiesEmailStatusFilter">
                            <option value="">Todos</option>
                            <option value="incomunicavel">Incomunicável (sem e-mail próprio nem do escritório)</option>
                            <option value="company_only">Só tem e-mail próprio (escritório sem e-mail)</option>
                            <option value="accountant_only">Só tem e-mail do escritório (sem e-mail próprio)</option>
                            <option value="shared_with_unlinked_accountant">E-mail igual ao de outro escritório (não vinculado)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="companiesCnpjLookupInput">
                            Buscar CNPJ na Receita
                            <span class="badge bg-secondary-lt text-secondary ms-1" role="img" tabindex="0" style="cursor: help;"
                                  aria-label="BrasilAPI sem cota fixa publicada; CNPJJá público limitado a 5 consultas por minuto por IP e sujeito a defasagem de até 45 dias."
                                  title="BrasilAPI sem cota fixa publicada; CNPJJá público limitado a 5 consultas por minuto por IP e sujeito a defasagem de até 45 dias."
                                  data-bs-toggle="tooltip" data-bs-placement="top" data-bs-trigger="hover focus">?</span>
                        </label>
                        <div class="input-group">
                            <input class="form-control" id="companiesCnpjLookupInput" type="text" placeholder="00.000.000/0000-00" maxlength="18">
                            <button class="btn btn-outline-secondary" type="button" id="companiesCnpjLookupBtn">Buscar CNPJ</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="table-responsive table-card-spacious">
                <table class="table table-vcenter card-table" id="companiesTable" data-page-size="50">
                    <thead>
                    <tr>
                        <th data-sort-key="razao_social">Contribuinte</th>
                        <th data-sort-key="cnpj">CNPJ</th>
                        <th data-sort-key="city_name" class="d-none-until-1100">Cidade/UF</th>
                        <th data-sort-key="main_activity_code" class="d-none-until-1200">CNAE principal</th>
                        <th data-sort="false" class="d-none-until-1300">Enquadramento</th>
                        <th data-sort-key="status">Status</th>
                        <th class="w-1">Ações</th>
                    </tr>
                    </thead>
                    <tbody id="companiesTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
    <div class="modal modal-blur fade" id="companyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <form class="modal-content" id="companyForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="companyModalTitle">Contribuinte</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="company_id" name="id">
                    <ul class="nav nav-tabs wizard-tabs mb-3">
                        <li class="nav-item"><button class="nav-link active" type="button" data-step-target="0">Identificação</button></li>
                        <li class="nav-item"><button class="nav-link" type="button" data-step-target="1">Localização</button></li>
                        <li class="nav-item"><button class="nav-link" type="button" data-step-target="2">Operacional</button></li>
                    </ul>

                    <div class="wizard-step active" data-step="0">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="razao_social">Razão Social <span class="text-danger">*</span></label>
                                <input class="form-control" id="razao_social" name="razao_social" required maxlength="180">
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="nome_fantasia">Nome Fantasia</label>
                                <input class="form-control" id="nome_fantasia" name="nome_fantasia" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="cnpj">CNPJ <span class="text-danger">*</span></label>
                                <input class="form-control" id="cnpj" name="cnpj" required maxlength="18">
                                <div class="invalid-feedback" id="cnpjFeedback">Campo obrigatório.</div>
                                <div id="cnpj_situacao_hint" class="form-text d-none"></div>
                                <div class="form-hint">A busca usa fontes públicas intermediárias, pode sofrer limite temporário e não substitui o comprovante atual da Receita.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="ie">IE</label>
                                <input class="form-control" id="ie" name="ie" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="nire">NIRE</label>
                                <input class="form-control" id="nire" name="nire" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="regime_id">Regime <span class="text-danger">*</span></label>
                                <select class="form-select" id="regime_id" name="regime_id" required></select>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                                <div id="regime_api_hint" class="form-text text-muted d-none"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="company_size_id">Porte <span class="text-danger">*</span></label>
                                <select class="form-select" id="company_size_id" name="company_size_id" required></select>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                                <div id="company_size_api_hint" class="form-text text-muted d-none"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="main_activity_id">CNAE Principal <span class="text-danger">*</span></label>
                                <select class="form-select d-none" id="main_activity_id" name="main_activity_id"></select>
                                <div id="mainActivitySearch"></div>
                                <div id="mainActivityError" class="text-danger small mt-1 d-none">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="secondary_activity_ids">CNAEs Secundários</label>
                                <select class="form-select d-none" id="secondary_activity_ids" name="secondary_activity_ids" multiple></select>
                                <div id="secondaryActivitiesSearch"></div>
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="1">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label" for="zip_code">CEP</label>
                                <input class="form-control" id="zip_code" name="zip_code" maxlength="9">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="address">Endereço</label>
                                <input class="form-control" id="address" name="address" maxlength="180">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="number">Número</label>
                                <input class="form-control" id="number" name="number" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="district">Bairro</label>
                                <input class="form-control" id="district" name="district" maxlength="120">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="complement">Complemento</label>
                                <input class="form-control" id="complement" name="complement" maxlength="80">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="city_id">Cidade da base <span class="text-danger">*</span></label>
                                <select class="form-select d-none" id="city_id" name="city_id"></select>
                                <div id="citySearch"></div>
                                <div class="form-hint d-none" id="cityLockHint">
                                    Cidade definida pelo CEP.
                                    <button class="btn btn-link btn-sm p-0 align-baseline" type="button" id="unlockCityButton">Alterar manualmente</button>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="city_lookup_text">Município retornado pelo CEP</label>
                                <input class="form-control" id="city_lookup_text" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="city_uf">UF</label>
                                <input class="form-control" id="city_uf" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="phone">Telefone</label>
                                <input class="form-control" id="phone" name="phone" maxlength="30">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_1">E-mail 1</label>
                                <input class="form-control" id="email_1" name="email_1" type="email" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_2">E-mail 2</label>
                                <input class="form-control" id="email_2" name="email_2" type="email" maxlength="180">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="email_3">E-mail 3</label>
                                <input class="form-control" id="email_3" name="email_3" type="email" maxlength="180">
                            </div>
                        </div>
                    </div>

                    <div class="wizard-step" data-step="2">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="registered_at">Data de cadastro <span class="text-danger">*</span></label>
                                <input class="form-control" id="registered_at" name="registered_at" type="date" required>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="capital_social">Capital Social <span class="text-danger">*</span></label>
                                <input class="form-control" id="capital_social" name="capital_social" inputmode="decimal" required>
                                <div class="invalid-feedback">Campo obrigatório.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="escritorio_id">Escritório</label>
                                <select class="form-select d-none" id="escritorio_id" name="escritorio_id"></select>
                                <div id="escritorioSearch"></div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="contribution_type_ids">Gerar contribuições</label>
                                <select class="form-select d-none" id="contribution_type_ids" name="contribution_type_ids" multiple></select>
                                <div class="contribution-checkbox-grid" id="contributionCheckboxes"></div>
                                <div class="form-hint">Lista dinâmica baseada nos Tipos de Contribuição ativos em Cadastros Base.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="status_repis" name="status_repis" value="1">
                                    <span class="form-check-label">REPIS ativo</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="direct_mail_enabled" name="direct_mail_enabled" value="1">
                                    <span class="form-check-label">Emitir mala direta</span>
                                </label>
                            </div>
                            <div class="col-md-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="contribuinte_ativo" checked disabled>
                                    <span class="form-check-label">Contribuinte ativo</span>
                                </label>
                                <div class="form-hint">Use a ação de status na lista para ativar ou inativar.</div>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label" for="notes">Observações</label>
                                <textarea class="form-control" id="notes" name="notes" rows="3"></textarea>
                                <div class="form-hint">Use apenas informações operacionais necessárias. Não informe dados de saúde, dados familiares, política, religião ou documentos de terceiros sem necessidade.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn" id="wizardPrevButton">Voltar</button>
                    <button type="button" class="btn btn-orange" id="wizardNextButton">Avançar</button>
                    <button type="submit" class="btn btn-orange d-none" id="saveCompanyButton">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal modal-blur fade" id="statusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="statusForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="statusModalTitle">Alterar status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="status_company_id">
                    <input type="hidden" id="status_value">
                    <div id="cancelFields">
                        <div class="mb-3">
                            <label class="form-label" for="cancelled_at">Data de cancelamento</label>
                            <input class="form-control" id="cancelled_at" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="cancellation_reason">Motivo</label>
                            <textarea class="form-control" id="cancellation_reason" rows="3"></textarea>
                            <div class="form-hint">Informe um motivo objetivo de cadastro. Evite dados pessoais sensíveis ou detalhes que não sejam necessários para a decisão.</div>
                        </div>
                    </div>
                    <p class="mb-0 text-muted d-none" id="reactivateMessage">A reativação limpará a data e o motivo de cancelamento.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-orange">Salvar</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($canViewBoletoHistory): ?>
    <div class="modal modal-blur fade" id="contributionsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="contributionsModalTitle">Contribuições do Contribuinte</h5>
                        <div class="text-muted small" id="contributionsModalSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2 align-items-end mb-3">
                        <div class="col-md">
                            <label class="form-label" for="contributionFilterYear">Exercício</label>
                            <select class="form-select" id="contributionFilterYear"></select>
                        </div>
                        <div class="col-md">
                            <label class="form-label" for="contributionFilterType">Tipo</label>
                            <select class="form-select" id="contributionFilterType"></select>
                        </div>
                        <div class="col-md">
                            <label class="form-label" for="contributionFilterStatus">Status</label>
                            <select class="form-select" id="contributionFilterStatus">
                                <option value="">Todos</option>
                                <option value="open">Em aberto</option>
                                <option value="paid">Pago</option>
                                <option value="partial">Parcial</option>
                                <option value="cancelled">Cancelado</option>
                            </select>
                        </div>
                        <div class="col-md-auto">
                            <div class="btn-list">
                                <a class="btn btn-outline-secondary" id="openBoletosForCompanyButton" href="/app/boletos/"
                                   data-bs-toggle="tooltip" data-bs-placement="bottom"
                                   title="Abre a aba de Boletos filtrada por este contribuinte">Abrir em Boletos</a>
                                <?php if ($canGenerateGuias): ?>
                                <a class="btn btn-outline-secondary" id="openGuiasForCompanyButton" href="/app/boletos/"
                                   data-bs-toggle="tooltip" data-bs-placement="bottom"
                                   title="Abre a aba de Guias SITCS filtrada por este contribuinte">Abrir em Guias</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($canGenerateBoletos || $canGenerateGuias): ?>
                    <div class="mb-3">
                        <div class="btn-list">
                            <?php if ($canGenerateBoletos): ?>
                            <button class="btn" id="generateBoletoForCompanyButton" type="button"
                                    data-bs-toggle="tooltip" data-bs-placement="bottom"
                                    title="Gera boleto de contribuição patronal via API bancária">Gerar patronal</button>
                            <?php endif; ?>
                            <?php if ($canGenerateGuias): ?>
                            <button class="btn" id="generateGuiasForCompanyButton" type="button"
                                    data-bs-toggle="tooltip" data-bs-placement="bottom"
                                    title="Gera guia de contribuição sindical via Caixa SITCS com remessa automática">Gerar sindical</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="contribution-summary mb-3">
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Emitido</div><div class="h3 mb-0" id="summaryIssued">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Recebido</div><div class="h3 mb-0" id="summaryReceived">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Em aberto</div><div class="h3 mb-0" id="summaryOpen">R$ 0,00</div></div></div>
                        <div class="card"><div class="card-body p-3"><div class="text-muted small">Vencido</div><div class="h3 mb-0" id="summaryOverdue">R$ 0,00</div></div></div>
                    </div>

                    <div class="text-muted small mb-2" id="summaryCounts"></div>
                    <div class="table-responsive">
                        <table class="table table-vcenter card-table" id="contributionsHistoryTable" data-page-size="25">
                            <thead>
                            <tr>
                                <th>Protocolo</th>
                                <th>Nosso Número</th>
                                <th>Tipo</th>
                                <th>Exercício</th>
                                <th>Emissão</th>
                                <th>Vencimento</th>
                                <th>Pagamento</th>
                                <th>Valor</th>
                                <th>Status</th>
                                <th>Origem</th>
                                <th>Ações</th>
                            </tr>
                            </thead>
                            <tbody id="contributionsTableBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal modal-blur fade" id="companyDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="companyDetailsTitle">Detalhes do Contribuinte</h5>
                    <div class="text-muted small" id="companyDetailsSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="details-grid" id="companyDetailsBody"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="companiesCnpjLookupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Consulta de CNPJ (Receita Federal)</h5>
                    <div class="text-muted small">Dados intermediados por BrasilAPI e CNPJJá; podem divergir da consulta atual da Receita Federal.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div id="companiesCnpjLookupBody" aria-live="polite"></div>
            </div>
            <div class="modal-footer justify-content-start small text-muted">
                CNPJJá público: 5 consultas/minuto por IP, com possível defasagem de até 45 dias. BrasilAPI: cota fixa não publicada e sujeita a HTTP 429.
            </div>
        </div>
    </div>
</div>

<script>
    const canManageCompanies = <?= $canManage ? 'true' : 'false' ?>;
    const canManageMasterData = <?= $canManageMasterData ? 'true' : 'false' ?>;
    const canViewBoletoHistory = <?= $canViewBoletoHistory ? 'true' : 'false' ?>;
    const canGenerateBoletosFromCompany = <?= $canGenerateBoletos ? 'true' : 'false' ?>;
    const canGenerateGuiasFromCompany = <?= $canGenerateGuias ? 'true' : 'false' ?>;
    const companiesTableBody = document.getElementById('companiesTableBody');
    const companiesListSearch = document.getElementById('companiesListSearch');
    const companiesLegacyImportFilter = document.getElementById('companiesLegacyImportFilter');
    const companiesStatusFilter = document.getElementById('companiesStatusFilter');
    const companiesQualityFlagFilter = document.getElementById('companiesQualityFlagFilter');
    const companiesEmailStatusFilter = document.getElementById('companiesEmailStatusFilter');
    const formData = {escritorios: [], cities: [], activities: [], regimes: [], company_sizes: [], contribution_types: []};
    let companies = [];
    let companiesPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let companiesTablePager = null;
    let companiesSortKey = '';
    let companiesSortDir = 'desc';
    let companiesSearchTimer = null;
    let companyModal = null;
    let statusModal = null;
    let contributionsModal = null;
    let contributionHistoryPager = null;
    let companyDetailsModal = null;
    let contributionHistory = [];
    let contributionTypeDefaultPending = false;
    let currentContributionCompany = null;
    let currentStep = 0;
    const searchableControls = {};
    let searchableCloseListenerAttached = false;
    let cityLockedByZip = false;
    const referencePromptQueue = [];
    let referencePromptShowing = false;
    const cnpjAutoSelected = {
        activity: false,
        companySize: false,
        regime: false,
    };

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
            return '-';
        }

        return new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(Number(value));
    }

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
    }

    function statusBadge(status) {
        return Number(status) === 1
            ? '<span class="badge bg-green-lt">Ativa</span>'
            : '<span class="badge bg-red-lt">Inativa</span>';
    }

    function boletoStatusBadge(status) {
        const map = {
            open: '<span class="badge bg-yellow-lt">Em aberto</span>',
            paid: '<span class="badge bg-green-lt">Pago</span>',
            partial: '<span class="badge bg-orange-lt">Parcial</span>',
            cancelled: '<span class="badge bg-red-lt">Cancelado</span>',
        };

        return map[status] || escapeHtml(status);
    }

    function yesNo(value) {
        return Number(value) === 1 ? 'Sim' : 'Não';
    }

    function iconButton(action, id, icon, title, extra = '', attributes = '') {
        if (window.SindGAction) {
            return window.SindGAction.button(action, id, icon, title, extra, attributes);
        }

        return `<button class="btn btn-sm btn-icon sindg-action-btn${extra ? ` ${extra}` : ''}" type="button" data-action="${action}" data-id="${id}" ${attributes} title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">${icon}</button>`;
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

    function formatLookupDate(value, withTime = false) {
        const text = String(value || '').trim();
        if (!text) return '-';
        if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
            const [year, month, day] = text.split('-');
            return `${day}/${month}/${year}`;
        }
        const date = new Date(text);
        if (Number.isNaN(date.getTime())) return text;
        return date.toLocaleString('pt-BR', withTime ? {dateStyle: 'short', timeStyle: 'short'} : {dateStyle: 'short'});
    }

    function lookupSection(title, content) {
        return `<section class="cnpj-lookup-section"><h6>${escapeHtml(title)}</h6>${content}</section>`;
    }

    function lookupGrid(items) {
        return `<div class="details-grid">${items.join('')}</div>`;
    }

    function lookupStatusBadge(data) {
        const code = Number(data.situacao_cadastral || 0);
        const label = String(data.descricao_situacao_cadastral || 'Não informada');
        const color = code === 2 ? 'success' : ([1, 3].includes(code) ? 'warning' : 'danger');
        return `<span class="badge bg-${color}-lt">${escapeHtml(label)}</span>`;
    }

    function formatLookupPhone(phone) {
        const digits = String(phone && phone.number ? phone.number : phone || '').replace(/\D/g, '');
        if (digits.length === 11) return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
        if (digits.length === 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
        return digits || '-';
    }

    function renderCnpjLookup(result) {
        const data = result.data || {};
        const providers = result.providers || {};
        const active = Number(data.situacao_cadastral || 0) === 2 || String(data.descricao_situacao_cadastral || '').toUpperCase() === 'ATIVA';
        const reasonDescription = String(data.descricao_motivo_situacao_cadastral || '').trim();
        const reasonCode = data.motivo_situacao_cadastral;
        const reason = active
            ? 'Sem motivo aplicável'
            : (reasonDescription || (reasonCode !== null && reasonCode !== undefined && reasonCode !== '' ? `Código ${reasonCode}` : 'Não informado pelo provedor'));
        const cnpj = window.SindGCnpjLookup.formatCnpj(data.cnpj || '');
        const money = data.capital_social !== null && data.capital_social !== undefined && data.capital_social !== ''
            ? Number(data.capital_social).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'})
            : '-';
        const emails = (data.emails || []).map((email) => {
            const meta = [email.ownership, email.source].filter(Boolean).join(' · ');
            return `${escapeHtml(email.address)}${meta ? ` <span class="text-muted small">(${escapeHtml(meta)})</span>` : ''}`;
        });
        const phones = (data.phones || []).map((phone) => {
            const meta = [phone.type, phone.source].filter(Boolean).join(' · ');
            return `${escapeHtml(formatLookupPhone(phone))}${meta ? ` <span class="text-muted small">(${escapeHtml(meta)})</span>` : ''}`;
        });
        const secondaryActivities = (data.cnaes_secundarios || []).map((activity) =>
            `<li><strong>${escapeHtml(activity.codigo || activity.id || '')}</strong> — ${escapeHtml(activity.descricao || activity.text || '')}</li>`
        );
        const members = (data.qsa || []).map((member) => {
            const meta = [member.cnpj_cpf_do_socio, member.faixa_etaria, member.pais, member.source].filter(Boolean).join(' · ');
            return `<div class="border rounded p-2"><div class="fw-semibold">${escapeHtml(member.nome_socio || 'Sócio não identificado')}</div><div>${escapeHtml(member.qualificacao_socio || '-')}</div>${meta ? `<div class="text-muted small">${escapeHtml(meta)}</div>` : ''}${member.data_entrada_sociedade ? `<div class="text-muted small">Desde ${escapeHtml(formatLookupDate(member.data_entrada_sociedade))}</div>` : ''}</div>`;
        });
        const providerHtml = Object.entries({brasilapi: 'BrasilAPI', cnpja: 'CNPJJá público'}).map(([key, label]) => {
            const provider = providers[key] || {};
            const state = provider.ok ? '<span class="badge bg-success-lt">Respondido</span>'
                : (provider.attempted ? '<span class="badge bg-warning-lt">Indisponível</span>' : '<span class="badge bg-secondary-lt">Não necessário</span>');
            const detail = provider.updated_at ? ` · atualização ${formatLookupDate(provider.updated_at, true)}` : '';
            const complement = provider.complement ? ' · usado como complemento' : '';
            return `<div><strong>${escapeHtml(label)}</strong> ${state}<span class="text-muted small">${escapeHtml(detail + complement)}</span></div>`;
        }).join('');
        const warnings = (result.warnings || []).length
            ? `<div class="alert alert-warning" role="alert"><div class="fw-semibold mb-1">Atenções da consulta</div><ul class="mb-0">${result.warnings.map((warning) => `<li>${escapeHtml(warning)}</li>`).join('')}</ul></div>`
            : '';

        return [
            warnings,
            lookupSection('Identificação e situação cadastral', lookupGrid([
                detailItem('CNPJ', cnpj),
                detailItem('Razão social', data.razao_social),
                detailItem('Nome fantasia', data.nome_fantasia),
                detailHtml('Situação cadastral', lookupStatusBadge(data)),
                detailItem('Data da situação', formatLookupDate(data.data_situacao_cadastral)),
                detailItem('Motivo da situação', reason),
                detailItem('Código do motivo', active ? '-' : (reasonCode ?? '-')),
                detailItem('Situação especial', data.situacao_especial || '-'),
                detailItem('Data da situação especial', formatLookupDate(data.data_situacao_especial)),
                detailItem('Início das atividades', formatLookupDate(data.data_inicio_atividade)),
                detailItem('Matriz/filial', data.descricao_identificador_matriz_filial),
                detailItem('Natureza jurídica', data.natureza_juridica),
                detailItem('Porte', data.descricao_porte || data.porte),
                detailItem('Capital social', money),
            ])),
            lookupSection('Contatos', lookupGrid([
                detailHtml('E-mails', emails.length ? emails.join('<br>') : '-'),
                detailHtml('Telefones', phones.length ? phones.join('<br>') : '-'),
            ])),
            lookupSection('Endereço', lookupGrid([
                detailItem('Logradouro', data.logradouro), detailItem('Número', data.numero),
                detailItem('Complemento', data.complemento), detailItem('Bairro', data.bairro),
                detailItem('Cidade/UF', [data.municipio, data.uf].filter(Boolean).join('/')),
                detailItem('CEP', data.cep), detailItem('País', data.pais),
            ])),
            lookupSection('Regime', lookupGrid([
                detailItem('Simples Nacional', data.opcao_pelo_simples === null || data.opcao_pelo_simples === undefined ? '-' : (data.opcao_pelo_simples ? 'Sim' : 'Não')),
                detailItem('Desde o Simples', formatLookupDate(data.data_opcao_pelo_simples)),
                detailItem('MEI/SIMEI', data.opcao_pelo_mei === null || data.opcao_pelo_mei === undefined ? '-' : (data.opcao_pelo_mei ? 'Sim' : 'Não')),
                detailItem('Desde o MEI', formatLookupDate(data.data_opcao_pelo_mei)),
                detailItem('Histórico do Simples', (data.historico_simples || []).length ? `${data.historico_simples.length} registro(s)` : 'Nenhum histórico retornado'),
                detailItem('Histórico do MEI', (data.historico_mei || []).length ? `${data.historico_mei.length} registro(s)` : 'Nenhum histórico retornado'),
            ])),
            lookupSection('Atividades econômicas', lookupGrid([
                detailItem('CNAE principal', `${data.cnae_fiscal || ''}${data.cnae_fiscal_descricao ? ` — ${data.cnae_fiscal_descricao}` : ''}`),
                detailHtml('CNAEs secundários', secondaryActivities.length ? `<ul class="mb-0 ps-3">${secondaryActivities.join('')}</ul>` : '-'),
            ])),
            lookupSection('Quadro societário', members.length ? `<div class="row g-2"><div class="col-12 d-grid gap-2">${members.join('')}</div></div>` : '<div class="text-muted">Nenhum sócio retornado.</div>'),
            lookupSection('Fontes e atualização', `${providerHtml}${result.cache_hit ? '<div class="text-muted small mt-1">Resultado reutilizado do cache desta página.</div>' : ''}`),
            '<div class="alert alert-info mb-0" role="note">CNPJJá público: até 5 consultas por minuto por IP e possível defasagem de 45 dias. BrasilAPI: cota fixa não publicada, sujeita a bloqueio temporário. Confirme dados críticos no comprovante atual da Receita Federal.</div>',
        ].join('');
    }

    function companyAddress(company) {
        const parts = [
            company.address,
            company.number ? `nº ${company.number}` : '',
            company.complement,
            company.district,
            company.cidade ? `${company.cidade}${company.uf ? `/${company.uf}` : ''}` : '',
            company.zip_code ? `CEP ${company.zip_code}` : '',
        ].filter(Boolean);

        return parts.join(', ');
    }

    function companySecondaryActivities(company) {
        const ids = (company.secondary_activity_ids || []).map(Number);
        return (formData.activities || [])
            .filter((activity) => ids.includes(Number(activity.id)))
            .map((activity) => `${escapeHtml(activity.cnae_code)} - ${escapeHtml(activity.description)}`)
            .join('<br>');
    }

    function companyContributionTypes(company) {
        const ids = (company.contribution_type_ids || []).map(Number);
        return (formData.contribution_types || [])
            .filter((type) => ids.includes(Number(type.id)))
            .map((type) => escapeHtml(type.description || type.code || `Tipo ${type.id}`))
            .join('<br>');
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    const CNPJ_QUALITY_FLAGS = {
        cnpj_duplicate: {
            label: 'duplicado',
            fallbackTitle: 'CNPJ duplicado: este número já está em uso por outro contribuinte no sistema (ativo ou do histórico legado). Revise e corrija o CNPJ correto.',
            noteKeywords: ['duplicad', 'inativo(s) no legado', 'já pertence a um contribuinte ativo'],
        },
        cnpj_invalid_digit: {
            label: 'dígito inválido',
            fallbackTitle: 'CNPJ com dígito verificador inválido: o número não passa na validação oficial. Corrija o CNPJ com o valor correto.',
            noteKeywords: ['dígito verificador inválido'],
        },
        cnpj_missing: {
            label: 'ausente',
            fallbackTitle: 'CNPJ ausente: este contribuinte não tem um CNPJ real cadastrado (campo vazio/zerado no momento da migração). Preencha o CNPJ quando disponível.',
            noteKeywords: ['ausente/zerado', 'cnpj pendente'],
        },
        duplicate_paid_collision_no_merge: {
            label: 'pagamentos em ambos',
            fallbackTitle: 'Grupo mantido para conferência: há registros pagos em mais de um cadastro, então a união automática foi evitada para preservar o histórico financeiro.',
            noteKeywords: ['registros pagos em ambos', 'mantido sem mesclagem automática'],
        },
        bank_boleto_invalid: {
            label: 'boleto inválido',
            fallbackTitle: 'Cadastro inválido para registro bancário: corrija os campos destacados pelas demais flags antes de gerar boletos via API bancária.',
            noteKeywords: ['cadastro bancário inválido'],
        },
        bank_boleto_cnpj_invalid: {
            label: 'CNPJ boleto',
            fallbackTitle: 'CNPJ inválido para boleto via API bancária: o número não passa na validação oficial exigida no registro bancário.',
            noteKeywords: ['cnpj inválido para boleto'],
        },
        bank_boleto_zip_invalid: {
            label: 'CEP boleto',
            fallbackTitle: 'CEP inválido para boleto via API bancária: informe um CEP com 8 dígitos.',
            noteKeywords: ['cep inválido para boleto'],
        },
        bank_boleto_address_incomplete: {
            label: 'endereço boleto',
            fallbackTitle: 'Endereço incompleto para boleto via API bancária: confira razão social, logradouro/número, bairro, cidade e UF.',
            noteKeywords: ['endereço incompleto para boleto'],
        },
        sitcs_invalid: {
            label: 'SITCS inválido',
            fallbackTitle: 'Cadastro inválido para guia Caixa SITCS: corrija as pendências específicas antes de gerar nova guia ou remessa.',
            noteKeywords: ['sitcs', 'guia caixa'],
        },
        sitcs_cnpj_invalid: {
            label: 'CNPJ SITCS',
            fallbackTitle: 'CNPJ inválido para guia Caixa SITCS: o número não passa na validação local de dígito verificador.',
            noteKeywords: ['cnpj', 'sitcs'],
        },
        sitcs_address_invalid: {
            label: 'endereço SITCS',
            fallbackTitle: 'Endereço incompleto para guia Caixa SITCS: confira razão social, logradouro/número, bairro, CEP, cidade e UF.',
            noteKeywords: ['endereço', 'sitcs'],
        },
        sitcs_cnae_invalid: {
            label: 'CNAE SITCS',
            fallbackTitle: 'CNAE principal obrigatório para guia Caixa SITCS.',
            noteKeywords: ['cnae', 'sitcs'],
        },
        sitcs_capital_invalid: {
            label: 'capital SITCS',
            fallbackTitle: 'Capital social obrigatório e não negativo para guia Caixa SITCS.',
            noteKeywords: ['capital', 'sitcs'],
        },
        sitcs_value_invalid: {
            label: 'valor SITCS',
            fallbackTitle: 'Valor da guia fora das regras configuradas para a Caixa SITCS.',
            noteKeywords: ['valor', 'sitcs'],
        },
        sitcs_due_date_invalid: {
            label: 'vencimento SITCS',
            fallbackTitle: 'Vencimento ou competência inválida para guia Caixa SITCS.',
            noteKeywords: ['vencimento', 'sitcs'],
        },
    };

    // Acha, dentro de notes (vários parágrafos separados por linha em branco), o trecho
    // específico desta flag — assim o tooltip mostra exatamente qual registro foi mantido
    // com o CNPJ real, em vez de só uma explicação genérica.
    function findFlagNote(company, keywords) {
        const notes = String(company.notes || '');
        const lines = notes.split(/\n+/);
        const match = lines.find((line) => {
            const lower = line.toLowerCase();
            return keywords.some((keyword) => lower.includes(keyword));
        });
        return match ? match.trim() : '';
    }

    function cnpjQualityBadges(company) {
        const flags = Array.isArray(company.quality_flags) ? company.quality_flags : [];
        return Object.keys(CNPJ_QUALITY_FLAGS)
            .filter((flag) => flags.includes(flag))
            .map((flag) => {
                const {label, fallbackTitle, noteKeywords} = CNPJ_QUALITY_FLAGS[flag];
                const title = findFlagNote(company, noteKeywords) || fallbackTitle;
                return `<span class="badge bg-danger-lt ms-1" title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">${escapeHtml(label)}</span>`;
            })
            .join('');
    }

    function emailQualityBadge(company) {
        if (Number(company.email_matches_unlinked_accountant) !== 1) {
            return '';
        }

        const title = 'O e-mail cadastrado deste contribuinte é igual ao de um escritório diferente do que está vinculado a ele — confira se não foi copiado do escritório errado.';
        return `<span class="badge bg-yellow-lt ms-1" title="${escapeHtml(title)}" data-bs-toggle="tooltip" aria-label="${escapeHtml(title)}">e-mail de outro escritório</span>`;
    }

    function normalizedDocument(value) {
        return String(value || '').replace(/[^A-Z0-9]/gi, '').toUpperCase();
    }

    function findDuplicateCompanyByCnpj(value) {
        const clean = normalizedDocument(value);
        const currentId = Number(document.getElementById('company_id')?.value || 0);

        if (clean.length !== 14) {
            return null;
        }

        return companies.find((company) => {
            if (Number(company.id) === currentId) {
                return false;
            }

            return normalizedDocument(company.cnpj) === clean;
        }) || null;
    }

    function validateUniqueCnpj(showMessage = true) {
        const input = document.getElementById('cnpj');
        const feedback = document.getElementById('cnpjFeedback');
        const duplicate = findDuplicateCompanyByCnpj(input.value);

        if (duplicate) {
            input.classList.add('is-invalid');
            if (feedback) {
                feedback.textContent = `CNPJ já cadastrado para ${duplicate.razao_social || 'outro contribuinte'}.`;
            }
            if (showMessage) {
                showToast('CNPJ já cadastrado. Abra o contribuinte existente ou corrija o documento.');
            }
            return false;
        }

        if (feedback) {
            feedback.textContent = 'Campo obrigatório.';
        }
        return true;
    }

    function openCompanyDetails(company) {
        if (!companyDetailsModal || !company) {
            return;
        }

        const accountant = company.escritorio || company.escritorio_name || company.accountant_name || '-';
        const emails = [company.email_1, company.email_2, company.email_3].filter(Boolean).map(escapeHtml).join('<br>');
        const cancelled = Number(company.status) === 0
            ? `${dateLabel(company.cancelled_at)}${company.cancellation_reason ? ` - ${company.cancellation_reason}` : ''}`
            : '-';

        document.getElementById('companyDetailsTitle').textContent = 'Detalhes do Contribuinte';
        document.getElementById('companyDetailsSubtitle').innerHTML = `${escapeHtml(company.razao_social)} | ${documentInline(company.cnpj, 'CNPJ')}`;
        document.getElementById('companyDetailsBody').innerHTML = [
            detailHtml('CNPJ', documentInline(company.cnpj, 'CNPJ')),
            detailItem('Capital social', money(company.capital_social)),
            detailItem('Escritório', accountant),
            detailItem('Telefone', company.phone || '-'),
            detailHtml('E-mails', emails || '-'),
            detailItem('Data de cadastro', dateLabel(company.registered_at)),
            detailItem('Mala direta', yesNo(company.direct_mail_enabled)),
            detailItem('REPIS', Number(company.status_repis) === 1 ? 'Ativo' : 'Inativo'),
            detailHtml('CNAEs secundários', companySecondaryActivities(company) || '-'),
            detailItem('Endereço', companyAddress(company) || '-'),
            detailItem('IE', company.ie || '-'),
            detailItem('NIRE', company.nire || '-'),
            detailItem('Cancelamento', cancelled),
            detailItem('Observações', company.notes || '-'),
            detailHtml('Contribuições aplicáveis', companyContributionTypes(company) || '-'),
        ].join('');
        window.SindGCopy?.refresh(document.getElementById('companyDetailsSubtitle'));
        window.SindGCopy?.refresh(document.getElementById('companyDetailsBody'));
        companyDetailsModal.show();
    }

    function formatPhone(value) {
        const digits = value.replace(/\D/g, '').slice(0, 11);
        if (digits.length === 0) return '';
        if (digits.length <= 2) return `(${digits}`;
        if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
        if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
        return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
    }

    function initTooltips() {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
        window.SindGCopy?.refresh();
        window.SindGAction?.refresh();
    }

    function renderCompanies() {
        if (companies.length === 0) {
            companiesTableBody.innerHTML = '<tr><td colspan="7" class="text-muted">Nenhum contribuinte encontrado.</td></tr>';
            initTooltips();
            renderCompaniesPagination();
            return;
        }

        const groupedByDuplicate = ['cnpj_duplicate', 'cnpj_duplicate_all_active'].includes(companiesQualityFlagFilter?.value);
        let currentGroup = '';
        const rows = [];

        companies.forEach((company) => {
            if (groupedByDuplicate && company.cnpj_duplicate_group !== currentGroup) {
                currentGroup = company.cnpj_duplicate_group;
                rows.push(`
                    <tr class="cct-group-row">
                        <td colspan="7">
                            <div class="fw-semibold cct-group-title">Grupo de CNPJ duplicado — ${documentInline(currentGroup, 'CNPJ')}</div>
                            <div class="small cct-group-subtitle">Linhas abaixo compartilham este CNPJ no legado. A primeira é quem manteve o cadastro com o CNPJ real; as demais foram flagadas para revisão.</div>
                        </td>
                    </tr>`);
            }

            rows.push(`
            <tr>
                <td><div class="fw-semibold">${escapeHtml(company.razao_social)} ${Number(company.is_legacy_import) === 1 ? '<span class="badge bg-secondary-lt" title="Importado de sistema legado">legado</span>' : ''}${emailQualityBadge(company)}</div><div class="text-muted small">${escapeHtml(company.nome_fantasia || '')}</div></td>
                <td>${documentInline(company.cnpj, 'CNPJ')}${cnpjQualityBadges(company)}</td>
                <td class="d-none-until-1100">${escapeHtml(company.cidade || '-')}${company.uf ? `<div class="text-muted small">${escapeHtml(company.uf)}</div>` : ''}</td>
                <td class="d-none-until-1200">${escapeHtml(company.main_activity || '-')}</td>
                <td class="d-none-until-1300"><div>${escapeHtml(company.porte || '-')}</div><div class="text-muted small">${escapeHtml(company.regime_apuracao || '-')}</div></td>
                <td>${statusBadge(company.status)}</td>
                <td>
                    <div class="company-actions">
                        ${iconButton('details', company.id, 'i', 'Detalhes', 'btn-outline-secondary')}
                        ${canManageCompanies ? `
                            ${iconButton('edit', company.id, '✎', 'Editar', 'btn-outline-secondary')}
                            ${iconButton('status', company.id, Number(company.status) === 1 ? '⏸' : '▶', Number(company.status) === 1 ? 'Inativar' : 'Ativar', 'btn-outline-warning', `data-status="${Number(company.status) === 1 ? 0 : 1}"`)}
                            ${iconButton('delete', company.id, '×', 'Arquivar', 'btn-outline-danger')}
                        ` : ''}
                        ${canViewBoletoHistory ? iconButton('contributions', company.id, '$', 'Contribuições', 'btn-outline-teal') : ''}
                        ${iconButton('certificates', company.id, '✓', 'Certificados', 'btn-outline-secondary')}
                    </div>
                </td>
            </tr>
        `);
        });

        companiesTableBody.innerHTML = rows.join('');

        initTooltips();
        renderCompaniesPagination();
    }

    function renderCompaniesPagination() {
        companiesTablePager = window.SindGTablePager?.init(document.getElementById('companiesTable'), {
            serverSide: true,
            onPageChange: (state) => {
                companiesPagination.per_page = state.pageSize;
                loadCompanies(state.page);
            },
            onSortChange: (state, th) => {
                companiesSortKey = th.dataset.sortKey || '';
                companiesSortDir = state.sortDir;
                loadCompanies(1);
            },
        }) || companiesTablePager;
        companiesTablePager?.setServerData(companiesPagination);
    }

    function fillSelect(select, items, labelFactory, selectedValues = [], placeholder = '') {
        const selected = selectedValues.map(String);
        const placeholderOption = placeholder ? `<option value="">${escapeHtml(placeholder)}</option>` : '';
        select.innerHTML = placeholderOption + items.map((item) => {
            const value = String(item.id);
            const isSelected = selected.includes(value) ? ' selected' : '';
            return `<option value="${value}"${isSelected}>${escapeHtml(labelFactory(item))}</option>`;
        }).join('');
    }

    function selectedValues(select) {
        return Array.from(select.selectedOptions).map((option) => Number(option.value)).filter((value) => value > 0);
    }

    function normalizeSearch(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase();
    }

    function updateSearchableFromSelect(key) {
        if (searchableControls[key]) {
            searchableControls[key].refresh();
        }
    }

    function setCityLockedByZip(locked) {
        cityLockedByZip = Boolean(locked);
        const hint = document.getElementById('cityLockHint');
        const input = document.querySelector('#citySearch .searchable-input');

        if (hint) {
            hint.classList.toggle('d-none', !cityLockedByZip);
        }

        if (input) {
            input.disabled = cityLockedByZip;
            input.classList.toggle('bg-muted-lt', cityLockedByZip);
        }
    }

    function renderSearchableField(config) {
        const container = document.getElementById(config.containerId);
        const select = document.getElementById(config.selectId);

        if (!container || !select) {
            return;
        }

        const selectedIds = () => selectedValues(select).map(String);
        const isSelected = (id) => selectedIds().includes(String(id));
        const label = (item) => config.labelFactory(item);
        const searchText = (item) => normalizeSearch(config.searchFactory ? config.searchFactory(item) : label(item));

        container.innerHTML = `
            <div class="searchable-field">
                <input class="form-control searchable-input" type="search" autocomplete="off" placeholder="${escapeHtml(config.placeholder || 'Buscar...')}">
                <div class="searchable-options" hidden></div>
                ${config.multiple ? '<div class="searchable-chips"></div>' : ''}
            </div>
        `;

        const input = container.querySelector('.searchable-input');
        const options = container.querySelector('.searchable-options');
        const chips = container.querySelector('.searchable-chips');

        function selectedItems() {
            return (config.items || []).filter((item) => isSelected(item.id));
        }

        function syncInput() {
            if (config.multiple) {
                input.value = '';
                return;
            }

            const item = selectedItems()[0];
            input.value = item ? label(item) : '';
        }

        function syncSelect(values) {
            const selected = values.map(String);
            Array.from(select.options).forEach((option) => {
                option.selected = selected.includes(String(option.value));
            });
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }

        function renderChips() {
            if (!chips) {
                return;
            }

            const items = selectedItems();
            chips.innerHTML = items.map((item) => `
                <span class="searchable-chip">
                    <span>${escapeHtml(label(item))}</span>
                    <button type="button" aria-label="Remover ${escapeHtml(label(item))}" data-remove-id="${item.id}">&times;</button>
                </span>
            `).join('');
        }

        function renderOptions() {
            const term = normalizeSearch(input.value);
            const rows = (config.items || [])
                .filter((item) => !term || searchText(item).includes(term))
                .slice(0, 50);

            const clearButton = config.allowClear && selectedIds().length > 0
                ? '<button class="searchable-option text-muted" type="button" data-clear-selection="1">Limpar seleção</button>'
                : '';

            if (rows.length === 0) {
                options.innerHTML = clearButton + `<div class="p-2 text-muted small">${escapeHtml(config.emptyText || 'Nenhum resultado encontrado.')}</div>`;
            } else {
                options.innerHTML = clearButton + rows.map((item) => `
                    <button class="searchable-option${isSelected(item.id) ? ' active' : ''}" type="button" data-select-id="${item.id}">
                        ${escapeHtml(label(item))}
                    </button>
                `).join('');
            }

            options.hidden = false;
        }

        input.addEventListener('focus', renderOptions);
        input.addEventListener('input', renderOptions);

        options.addEventListener('click', (event) => {
            if (event.target.closest('[data-clear-selection]')) {
                syncSelect([]);
                syncInput();
                options.hidden = true;
                return;
            }

            const button = event.target.closest('[data-select-id]');

            if (!button) {
                return;
            }

            const value = String(button.dataset.selectId);

            if (config.multiple) {
                const next = Array.from(new Set([...selectedIds(), value]));
                syncSelect(next);
                input.value = '';
                renderChips();
                renderOptions();
                return;
            }

            syncSelect(value ? [value] : []);
            syncInput();
            options.hidden = true;
        });

        if (chips) {
            chips.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove-id]');

                if (!button) {
                    return;
                }

                syncSelect(selectedIds().filter((id) => id !== String(button.dataset.removeId)));
                renderChips();
                renderOptions();
            });
        }

        ensureSearchableCloseListener();

        syncInput();
        renderChips();
        searchableControls[config.key] = {
            refresh: () => {
                syncInput();
                renderChips();
            },
        };
    }

    function ensureSearchableCloseListener() {
        if (searchableCloseListenerAttached) {
            return;
        }

        searchableCloseListenerAttached = true;
        document.addEventListener('click', (event) => {
            const clickedInsideSearchable = event.target.closest('.searchable-field');
            document.querySelectorAll('.searchable-field').forEach((field) => {
                if (!field.contains(event.target)) {
                    const options = field.querySelector('.searchable-options');
                    if (options) {
                        options.hidden = true;
                    }
                }
            });
            if (!clickedInsideSearchable) {
                Object.values(searchableControls).forEach((control) => control.refresh());
            }
        });
    }

    function renderContributionCheckboxes() {
        const container = document.getElementById('contributionCheckboxes');
        const select = document.getElementById('contribution_type_ids');

        if (!container || !select) {
            return;
        }

        const selected = selectedValues(select).map(String);
        const items = formData.contribution_types || [];

        if (items.length === 0) {
            container.innerHTML = '<div class="text-muted small">Nenhum tipo de contribuição ativo.</div>';
            return;
        }

        container.innerHTML = items.map((type) => {
            const value = String(type.id);
            const checked = selected.includes(value) ? ' checked' : '';
            const label = type.description || type.code || `Tipo ${value}`;

            return `
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" value="${escapeHtml(value)}"${checked}>
                    <span class="form-check-label">${escapeHtml(label)}</span>
                </label>
            `;
        }).join('');
    }

    function syncContributionCheckboxesToSelect() {
        const container = document.getElementById('contributionCheckboxes');
        const select = document.getElementById('contribution_type_ids');

        if (!container || !select) {
            return;
        }

        const selected = Array.from(container.querySelectorAll('input[type="checkbox"]:checked')).map((input) => input.value);
        Array.from(select.options).forEach((option) => {
            option.selected = selected.includes(String(option.value));
        });
    }

    function renderEnhancedCompanyFields() {
        renderSearchableField({
            key: 'city',
            containerId: 'citySearch',
            selectId: 'city_id',
            items: formData.cities || [],
            placeholder: 'Buscar cidade por nome ou UF',
            emptyText: 'Cidade não encontrada na base territorial.',
            labelFactory: (city) => `${city.name}/${city.uf}`,
            searchFactory: (city) => `${city.name} ${city.uf} ${city.code_ibge || ''}`,
        });
        setCityLockedByZip(cityLockedByZip);
        renderSearchableField({
            key: 'mainActivity',
            containerId: 'mainActivitySearch',
            selectId: 'main_activity_id',
            items: formData.activities || [],
            placeholder: 'Buscar CNAE por código ou descrição',
            emptyText: 'CNAE não encontrado na base econômica.',
            labelFactory: (activity) => `${activity.cnae_code} - ${activity.description}`,
            searchFactory: (activity) => `${activity.cnae_code} ${activity.description}`,
        });
        renderSearchableField({
            key: 'secondaryActivities',
            containerId: 'secondaryActivitiesSearch',
            selectId: 'secondary_activity_ids',
            items: formData.activities || [],
            multiple: true,
            placeholder: 'Buscar e adicionar CNAEs secundários',
            emptyText: 'CNAE não encontrado na base econômica.',
            labelFactory: (activity) => `${activity.cnae_code} - ${activity.description}`,
            searchFactory: (activity) => `${activity.cnae_code} ${activity.description}`,
        });
        renderSearchableField({
            key: 'escritorio',
            containerId: 'escritorioSearch',
            selectId: 'escritorio_id',
            items: formData.escritorios || [],
            placeholder: 'Buscar escritório',
            emptyText: 'Escritório não encontrado.',
            allowClear: true,
            labelFactory: (escritorio) => escritorio.name,
            searchFactory: (escritorio) => `${escritorio.name || ''} ${escritorio.document || ''} ${escritorio.trade_name || ''}`,
        });
        renderContributionCheckboxes();
    }

    function selectedCity() {
        const id = Number(document.getElementById('city_id').value);
        return formData.cities.find((city) => Number(city.id) === id) || {};
    }

    function selectCityById(id) {
        const select = document.getElementById('city_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        updateSearchableFromSelect('city');
    }

    function selectActivityById(id) {
        const select = document.getElementById('main_activity_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        updateSearchableFromSelect('mainActivity');
    }

    function selectCompanySizeById(id) {
        const select = document.getElementById('company_size_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        window.SindGSearchableSelect?.refreshAll();
    }

    function selectRegimeById(id) {
        const select = document.getElementById('regime_id');
        select.value = String(id || '');
        select.dispatchEvent(new Event('change', {bubbles: true}));
        window.SindGSearchableSelect?.refreshAll();
    }

    function setApiHint(elementId, text) {
        const el = document.getElementById(elementId);
        if (!el) { return; }
        if (text) {
            el.textContent = `Receita Federal: ${text}`;
            el.classList.remove('d-none');
        } else {
            el.textContent = '';
            el.classList.add('d-none');
        }
    }

    function formatMoneyInput(value) {
        const raw = String(value || '').trim();

        if (raw === '') {
            return '';
        }

        let normalized = raw.replace(/[^\d,.-]/g, '');

        if (normalized.includes(',') && normalized.includes('.')) {
            normalized = normalized.replace(/\./g, '').replace(',', '.');
        } else if (normalized.includes(',')) {
            normalized = normalized.replace(',', '.');
        }
        const amount = Number(normalized);

        if (!Number.isFinite(amount)) {
            return '';
        }

        return amount.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function decimalFromMoney(value) {
        const raw = String(value || '').trim();

        if (raw === '') {
            return '';
        }

        let normalized = raw.replace(/[^\d,.-]/g, '');

        if (normalized.includes(',') && normalized.includes('.')) {
            normalized = normalized.replace(/\./g, '').replace(',', '.');
        } else if (normalized.includes(',')) {
            normalized = normalized.replace(',', '.');
        }

        return normalized;
    }

    function syncCityLabels() {
        const city = selectedCity();
        document.getElementById('city_lookup_text').value = city.name ? `${city.name}/${city.uf}` : '';
        document.getElementById('city_uf').value = city.uf || '';
    }

    function referenceConfirmModalElement() {
        const modalId = 'referenceConfirmModal';
        let modalElement = document.getElementById(modalId);

        if (!modalElement) {
            document.body.insertAdjacentHTML('beforeend', `
                <div class="modal modal-blur fade" id="${modalId}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="${modalId}Title"></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body" id="${modalId}Body"></div>
                            <div class="modal-footer">
                                <button type="button" class="btn" data-bs-dismiss="modal">Agora não</button>
                                <button type="button" class="btn btn-orange" id="${modalId}Confirm"></button>
                            </div>
                        </div>
                    </div>
                </div>
            `);
            modalElement = document.getElementById(modalId);
        }

        return modalElement;
    }

    function showNextReferencePrompt() {
        if (referencePromptShowing || referencePromptQueue.length === 0) {
            return;
        }

        const prompt = referencePromptQueue.shift();
        const modalId = 'referenceConfirmModal';
        const modalElement = referenceConfirmModalElement();

        referencePromptShowing = true;
        document.getElementById(`${modalId}Title`).textContent = prompt.title;
        document.getElementById(`${modalId}Body`).textContent = prompt.message;
        const confirmButton = document.getElementById(`${modalId}Confirm`);
        confirmButton.textContent = prompt.confirmLabel;
        confirmButton.onclick = () => {
            bootstrap.Modal.getOrCreateInstance(modalElement).hide();
            prompt.onConfirm();
        };

        modalElement.addEventListener('hidden.bs.modal', () => {
            referencePromptShowing = false;
            showNextReferencePrompt();
        }, {once: true});

        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    }

    function askCreateReference(title, message, confirmLabel, onConfirm) {
        referencePromptQueue.push({title, message, confirmLabel, onConfirm});
        showNextReferencePrompt();
    }

    function createSuggestedActivity(meta) {
        const cnaeCode = meta.cnae_code || '';
        const description = meta.description || 'Atividade retornada pela consulta CNPJ';

        return fetch('/api/master-data/activities/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({cnae_code: cnaeCode, description}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectActivityById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar o CNAE sugerido.'));
    }

    function createSuggestedCity(meta) {
        return fetch('/api/master-data/cities/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                name: meta.name || '',
                uf: meta.uf || '',
                code_ibge: meta.code_ibge || '',
                reference_zip_code: meta.reference_zip_code || document.getElementById('zip_code').value,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectCityById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar a cidade sugerida.'));
    }

    function createSuggestedCompanySize(meta) {
        const suggestion = meta.suggestion || {};

        return fetch('/api/master-data/company-sizes/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                acronym: suggestion.acronym || 'NOVO',
                name: suggestion.name || meta.descricao_porte || meta.porte || 'Porte retornado pela consulta CNPJ',
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);

                if (!payload.success) {
                    return;
                }

                return loadCompanyFormData().then(() => {
                    refreshCompanyFormSelects();
                    selectCompanySizeById(payload.data.id);
                });
            })
            .catch(() => showToast('Não foi possível cadastrar o porte sugerido.'));
    }

    function setWizardStep(step) {
        currentStep = Math.max(0, Math.min(2, step));
        document.querySelectorAll('.wizard-step').forEach((element) => {
            element.classList.toggle('active', Number(element.dataset.step) === currentStep);
        });
        document.querySelectorAll('[data-step-target]').forEach((element) => {
            element.classList.toggle('active', Number(element.dataset.stepTarget) === currentStep);
        });
        document.getElementById('wizardPrevButton').disabled = currentStep === 0;
        document.getElementById('wizardNextButton').classList.toggle('d-none', currentStep === 2);
        document.getElementById('saveCompanyButton').classList.toggle('d-none', currentStep !== 2);
    }

    function loadCompanyFormData() {
        return fetch('/api/contribuintes/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                Object.assign(formData, payload.data || {});
            })
            .catch(() => showToast('Não foi possível carregar dados do formulário.'));
    }

    function refreshCompanyFormSelects() {
        syncContributionCheckboxesToSelect();
        const selectedCity = document.getElementById('city_id').value;
        const selectedRegime = document.getElementById('regime_id').value;
        const selectedSize = document.getElementById('company_size_id').value;
        const selectedActivity = document.getElementById('main_activity_id').value;
        const selectedSecondary = selectedValues(document.getElementById('secondary_activity_ids'));
        const selectedEscritorio = document.getElementById('escritorio_id').value;
        const selectedContributions = selectedValues(document.getElementById('contribution_type_ids'));

        fillSelect(document.getElementById('city_id'), formData.cities || [], (city) => `${city.name}/${city.uf}`, selectedCity ? [selectedCity] : [], 'Selecione');
        fillSelect(document.getElementById('regime_id'), formData.regimes || [], (regime) => regime.name, selectedRegime ? [selectedRegime] : [], 'Selecione');
        fillSelect(document.getElementById('company_size_id'), formData.company_sizes || [], (size) => `${size.acronym} - ${size.name}`, selectedSize ? [selectedSize] : [], 'Selecione');
        fillSelect(document.getElementById('main_activity_id'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, selectedActivity ? [selectedActivity] : [], 'Selecione');
        fillSelect(document.getElementById('secondary_activity_ids'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, selectedSecondary);
        fillSelect(document.getElementById('escritorio_id'), formData.escritorios || [], (escritorio) => escritorio.name, selectedEscritorio ? [selectedEscritorio] : [], 'Sem escritório');
        fillSelect(document.getElementById('contribution_type_ids'), formData.contribution_types || [], (type) => type.description, selectedContributions);
        renderEnhancedCompanyFields();
        syncCityLabels();
    }

    function companiesQueryString(page = companiesPagination.page || 1) {
        const params = new URLSearchParams();
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(companiesPagination.per_page || 50));

        const query = (companiesListSearch?.value || '').trim();
        if (query !== '') {
            params.set('q', query);
        }

        const legacyImport = companiesLegacyImportFilter?.value || '';
        if (legacyImport !== '') {
            params.set('legacy_import', legacyImport);
        }

        const status = companiesStatusFilter?.value ?? '1';
        if (status !== '') {
            params.set('status', status);
        }

        const qualityFlag = companiesQualityFlagFilter?.value || '';
        if (qualityFlag !== '') {
            params.set('quality_flag', qualityFlag);
        }

        const emailStatus = companiesEmailStatusFilter?.value || '';
        if (emailStatus !== '') {
            params.set('email_status', emailStatus);
        }

        if (companiesSortKey !== '') {
            params.set('order_by', companiesSortKey);
            params.set('order_dir', companiesSortDir);
        }

        return params.toString();
    }

    function loadCompanies(page = companiesPagination.page || 1) {
        companiesTableBody.innerHTML = '<tr><td colspan="7" class="text-muted">Carregando contribuintes...</td></tr>';

        return fetch(`/api/contribuintes/?${companiesQueryString(page)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                companies = payload.data;
                companiesPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(companiesPagination.per_page || 50),
                    total: companies.length,
                    total_pages: 1,
                };
                renderCompanies();
            })
            .catch(() => showToast('Não foi possível carregar os contribuintes.'));
    }

    function currentContributionRows() {
        const year = document.getElementById('contributionFilterYear')?.value || '';
        const typeId = document.getElementById('contributionFilterType')?.value || '';
        const status = document.getElementById('contributionFilterStatus')?.value || '';

        return contributionHistory.filter((item) => {
            if (year && String(item.exercise_year) !== year) {
                return false;
            }

            if (typeId && String(item.contribution_type_id) !== typeId) {
                return false;
            }

            if (status && String(item.status) !== status) {
                return false;
            }

            return true;
        });
    }

    function renderContributionYears() {
        const select = document.getElementById('contributionFilterYear');

        if (!select) {
            return;
        }

        const years = Array.from(new Set(contributionHistory.map((item) => String(item.exercise_year || '')).filter(Boolean))).sort().reverse();
        select.innerHTML = '<option value="">Todos</option>' + years.map((year) => `<option value="${escapeHtml(year)}">${escapeHtml(year)}</option>`).join('');
    }

    function normalizeContributionTypeLabel(value) {
        return String(value ?? '')
            .trim()
            .toLocaleLowerCase('pt-BR')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '');
    }

    function renderContributionTypes() {
        const select = document.getElementById('contributionFilterType');

        if (!select) {
            return;
        }

        const preservedTypeId = contributionTypeDefaultPending ? '' : String(select.value || '');

        const types = new Map();
        contributionHistory.forEach((item) => {
            const id = String(item.contribution_type_id || '');

            if (id === '') {
                return;
            }

            types.set(id, item.contribution_type_description || `Tipo ${id}`);
        });

        const sortedTypes = Array.from(types.entries())
            .sort((a, b) => String(a[1]).localeCompare(String(b[1]), 'pt-BR'));

        select.innerHTML = '<option value="">Todos</option>' + sortedTypes
            .map(([id, label]) => `<option value="${escapeHtml(id)}">${escapeHtml(label)}</option>`)
            .join('');

        if (contributionTypeDefaultPending) {
            const patronal = sortedTypes.find(([, label]) => normalizeContributionTypeLabel(label) === 'contribuicao patronal');
            select.value = patronal ? String(patronal[0]) : '';
            contributionTypeDefaultPending = false;
        } else {
            select.value = preservedTypeId !== '' && sortedTypes.some(([id]) => String(id) === preservedTypeId)
                ? preservedTypeId
                : '';
        }

        window.SindGSearchableSelect?.refreshAll();
    }

    function renderContributionHistory() {
        const body = document.getElementById('contributionsTableBody');

        if (!body) {
            return;
        }

        const rows = currentContributionRows();
        const today = new Date().toISOString().slice(0, 10);
        const summary = rows.reduce((acc, item) => {
            const amountOriginal = Number(item.amount_original || 0);
            const amountPaid = Number(item.amount_paid || 0);
            const balance = Math.max(0, amountOriginal - amountPaid);
            const status = String(item.status || '');

            acc.counts[status] = (acc.counts[status] || 0) + 1;

            if (status !== 'cancelled') {
                acc.issued += amountOriginal;
            }

            if (['paid', 'partial'].includes(status)) {
                acc.received += amountPaid;
            }

            if (['open', 'partial'].includes(status)) {
                acc.open += balance;

                if (item.due_date && item.due_date < today) {
                    acc.overdue += balance;
                }
            }

            return acc;
        }, {issued: 0, received: 0, open: 0, overdue: 0, counts: {}});

        document.getElementById('summaryIssued').textContent = money(summary.issued);
        document.getElementById('summaryReceived').textContent = money(summary.received);
        document.getElementById('summaryOpen').textContent = money(summary.open);
        document.getElementById('summaryOverdue').textContent = money(summary.overdue);
        document.getElementById('summaryCounts').textContent = `Registros: ${rows.length} | Em aberto: ${summary.counts.open || 0} | Pagos: ${summary.counts.paid || 0} | Parciais: ${summary.counts.partial || 0} | Cancelados: ${summary.counts.cancelled || 0}`;

        if (rows.length === 0) {
            body.innerHTML = '<tr><td colspan="11" class="text-muted">Nenhuma contribuição encontrada para os filtros.</td></tr>';
            return;
        }

        body.innerHTML = rows.map((item) => `
            <tr>
                <td>${escapeHtml(item.protocol || '-')}</td>
                <td>${escapeHtml(item.nosso_numero || '-')}</td>
                <td>${escapeHtml(item.contribution_type_description || '-')}</td>
                <td>${escapeHtml(item.exercise_year || '-')}</td>
                <td>${dateLabel(item.created_at ? String(item.created_at).slice(0, 10) : '')}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${item.paid_at ? `${dateLabel(item.paid_at)}<div class="text-muted small">${money(item.amount_paid)}</div>` : '-'}</td>
                <td>${money(item.amount_original)}</td>
                <td>${boletoStatusBadge(item.status)}</td>
                <td>${escapeHtml(item.payment_source || '-')}</td>
                <td>
                    <div class="sindg-actions">
                        ${['open', 'partial'].includes(String(item.status || ''))
                            ? (window.SindGAction
                                ? window.SindGAction.button('print-boleto', item.id, '2ª', 'Imprimir ou salvar 2ª via')
                                : `<button class="btn btn-sm" type="button" data-action="print-boleto" data-id="${item.id}" title="Imprimir ou salvar 2ª via">2a via</button>`)
                            : '<span class="text-muted small">—</span>'}
                    </div>
                </td>
            </tr>
        `).join('');
        window.SindGAction?.refresh(body);
        contributionHistoryPager?.refresh();
    }

    function loadContributionHistoryForCompany(company) {
        if (!company) {
            return;
        }

        const loadPage = (page = 1, rows = []) => fetch(`/api/boletos/?company_id=${encodeURIComponent(company.id)}&include_caixa=1&per_page=200&page=${encodeURIComponent(page)}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return rows;
                }

                const nextRows = rows.concat(payload.data || []);
                const pagination = payload.meta?.pagination || {};
                const totalPages = Number(pagination.total_pages || 1);

                if (page < totalPages) {
                    return loadPage(page + 1, nextRows);
                }

                return nextRows;
            });

        loadPage()
            .then((rows) => {
                contributionHistory = rows || [];
                renderContributionYears();
                renderContributionTypes();
                renderContributionHistory();
            })
            .catch(() => {
                contributionHistory = [];
                renderContributionYears();
                renderContributionTypes();
                renderContributionHistory();
                showToast('Não foi possível carregar o histórico de contribuições.');
            });
    }

    function openContributionsModal(company) {
        if (!contributionsModal || !company) {
            return;
        }

        currentContributionCompany = company;
        contributionHistory = [];
        document.getElementById('contributionsModalTitle').textContent = 'Contribuições do Contribuinte';
        document.getElementById('contributionsModalSubtitle').innerHTML = `${escapeHtml(company.razao_social)} | ${documentInline(company.cnpj, 'CNPJ')}`;
        window.SindGCopy?.refresh(document.getElementById('contributionsModalSubtitle'));
        document.getElementById('openBoletosForCompanyButton').href = `/app/boletos/?company_id=${encodeURIComponent(company.id)}`;
        document.getElementById('openGuiasForCompanyButton')?.setAttribute('href', `/app/boletos/?tab=cnab&company_id=${encodeURIComponent(company.id)}`);
        document.getElementById('contributionFilterStatus').value = '';
        document.getElementById('contributionFilterYear').innerHTML = '<option value="">Todos</option>';
        document.getElementById('contributionFilterType').innerHTML = '<option value="">Todos</option>';
        document.getElementById('contributionsTableBody').innerHTML = '<tr><td colspan="11" class="text-muted">Carregando contribuições...</td></tr>';
        document.getElementById('summaryIssued').textContent = money(0);
        document.getElementById('summaryReceived').textContent = money(0);
        document.getElementById('summaryOpen').textContent = money(0);
        document.getElementById('summaryOverdue').textContent = money(0);
        document.getElementById('summaryCounts').textContent = 'Carregando histórico financeiro...';
        contributionsModal.show();
        contributionTypeDefaultPending = true;
        loadContributionHistoryForCompany(company);
    }

    function validateStep(step) {
        let valid = true;

        function checkRequired(id) {
            const el = document.getElementById(id);
            if (!el) return;
            const empty = !el.value.trim();
            el.classList.toggle('is-invalid', empty);
            if (empty) valid = false;
        }

        if (step === 0) {
            checkRequired('razao_social');
            checkRequired('cnpj');
            if (!validateUniqueCnpj(false)) valid = false;
            checkRequired('regime_id');
            checkRequired('company_size_id');
            const hasActivity = !!document.getElementById('main_activity_id').value;
            document.getElementById('mainActivityError').classList.toggle('d-none', hasActivity);
            if (!hasActivity) valid = false;
        }

        if (step === 2) {
            checkRequired('registered_at');
            checkRequired('capital_social');
        }

        return valid;
    }

    function openCompanyModal(company = null) {
        const form = document.getElementById('companyForm');
        form.reset();
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        document.getElementById('cnpjFeedback').textContent = 'Campo obrigatório.';
        document.getElementById('mainActivityError').classList.add('d-none');
        setCityLockedByZip(false);
        document.getElementById('company_id').value = company ? company.id : '';
        document.getElementById('companyModalTitle').textContent = company ? 'Editar contribuinte' : 'Novo contribuinte';

        fillSelect(document.getElementById('city_id'), formData.cities || [], (city) => `${city.name}/${city.uf}`, company ? [company.city_id] : [], 'Selecione');
        fillSelect(document.getElementById('regime_id'), formData.regimes || [], (regime) => regime.name, company ? [company.regime_id] : [], 'Selecione');
        fillSelect(document.getElementById('company_size_id'), formData.company_sizes || [], (size) => `${size.acronym} - ${size.name}`, company ? [company.company_size_id] : [], 'Selecione');
        fillSelect(document.getElementById('main_activity_id'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, company ? [company.main_activity_id] : [], 'Selecione');
        fillSelect(document.getElementById('secondary_activity_ids'), formData.activities || [], (activity) => `${activity.cnae_code} - ${activity.description}`, company ? company.secondary_activity_ids : []);
        fillSelect(document.getElementById('escritorio_id'), formData.escritorios || [], (escritorio) => escritorio.name, company && company.escritorio_id ? [company.escritorio_id] : [], 'Sem escritório');
        fillSelect(document.getElementById('contribution_type_ids'), formData.contribution_types || [], (type) => type.description, company ? company.contribution_type_ids : []);
        renderEnhancedCompanyFields();

        document.getElementById('registered_at').value = new Date().toISOString().slice(0, 10);
        document.getElementById('contribuinte_ativo').checked = true;

        if (company) {
            [
                'razao_social', 'nome_fantasia', 'cnpj', 'ie', 'nire', 'phone',
                'email_1', 'email_2', 'email_3', 'zip_code', 'address', 'number',
                'district', 'complement', 'registered_at', 'capital_social', 'notes',
            ].forEach((field) => {
                document.getElementById(field).value = company[field] || '';
            });
            document.getElementById('capital_social').value = formatMoneyInput(company.capital_social || '');
            document.getElementById('status_repis').checked = Number(company.status_repis) === 1;
            document.getElementById('direct_mail_enabled').checked = Number(company.direct_mail_enabled) === 1;
            document.getElementById('contribuinte_ativo').checked = Number(company.status) === 1;
        }

        syncCityLabels();
        setWizardStep(0);
        companyModal.show();
    }

    function companyPayload() {
        syncContributionCheckboxesToSelect();
        const city = selectedCity();

        return {
            razao_social: document.getElementById('razao_social').value,
            nome_fantasia: document.getElementById('nome_fantasia').value,
            cnpj: document.getElementById('cnpj').value,
            ie: document.getElementById('ie').value,
            nire: document.getElementById('nire').value,
            phone: document.getElementById('phone').value,
            email_1: document.getElementById('email_1').value,
            email_2: document.getElementById('email_2').value,
            email_3: document.getElementById('email_3').value,
            zip_code: document.getElementById('zip_code').value,
            address: document.getElementById('address').value,
            number: document.getElementById('number').value,
            district: document.getElementById('district').value,
            complement: document.getElementById('complement').value,
            city_id: Number(document.getElementById('city_id').value),
            cidade: city.name || '',
            uf: city.uf || '',
            regime_id: Number(document.getElementById('regime_id').value),
            company_size_id: Number(document.getElementById('company_size_id').value),
            main_activity_id: Number(document.getElementById('main_activity_id').value),
            secondary_activity_ids: selectedValues(document.getElementById('secondary_activity_ids')),
            registered_at: document.getElementById('registered_at').value,
            capital_social: decimalFromMoney(document.getElementById('capital_social').value),
            escritorio_id: Number(document.getElementById('escritorio_id').value),
            status_repis: document.getElementById('status_repis').checked ? 1 : 0,
            direct_mail_enabled: document.getElementById('direct_mail_enabled').checked ? 1 : 0,
            notes: document.getElementById('notes').value,
            contribution_type_ids: selectedValues(document.getElementById('contribution_type_ids')),
        };
    }

    if (canManageCompanies) {
        companyModal = new bootstrap.Modal(document.getElementById('companyModal'));
        statusModal = new bootstrap.Modal(document.getElementById('statusModal'));

        document.getElementById('newCompanyButton').addEventListener('click', () => openCompanyModal());
        document.getElementById('city_id').addEventListener('change', syncCityLabels);
        document.getElementById('wizardPrevButton').addEventListener('click', () => setWizardStep(currentStep - 1));
        document.getElementById('wizardNextButton').addEventListener('click', () => {
            if (!validateStep(currentStep)) return;
            setWizardStep(currentStep + 1);
        });
        document.querySelectorAll('[data-step-target]').forEach((button) => {
            button.addEventListener('click', () => {
                const target = Number(button.dataset.stepTarget);
                if (target > currentStep && !validateStep(currentStep)) return;
                setWizardStep(target);
            });
        });

        if (window.SindGCnpjLookup) {
            window.SindGCnpjLookup.bind({
                cnpjSelector: '#cnpj',
                resolveActivity: true,
                fields: {
                    razaoSocial: '#razao_social',
                    nomeFantasia: '#nome_fantasia',
                    capitalSocial: '#capital_social',
                    zipCode: '#zip_code',
                    address: '#address',
                    number: '#number',
                    district: '#district',
                    complement: '#complement',
                    phone: '#phone',
                    email: '#email_1',
                },
                onResolvedActivity: (activity) => {
                    if (!document.getElementById('main_activity_id').value) {
                        selectActivityById(activity.id);
                        cnpjAutoSelected.activity = true;
                    }
                },
                onActivityNotFound: (message, meta) => {
                    if (!document.getElementById('main_activity_id').value) {
                        selectActivityById('');
                    }
                    showToast(message);

                    if (canManageMasterData && meta && meta.cnae_code) {
                        askCreateReference(
                            'Cadastrar CNAE?',
                            `O CNPJ retornou o CNAE ${meta.cnae_code}, que não está na base econômica. Deseja cadastrá-lo agora?`,
                            'Cadastrar CNAE',
                            () => createSuggestedActivity(meta)
                        );
                    }
                },
                onFetched: (data, metadata) => {
                    // Situação cadastral
                    const situacao = Number(data.situacao_cadastral ?? 0);
                    const descSituacao = String(data.descricao_situacao_cadastral || '').trim();
                    const isAtiva = situacao === 2;
                    const hintEl = document.getElementById('cnpj_situacao_hint');
                    if (hintEl) {
                        hintEl.textContent = descSituacao || (isAtiva ? 'ATIVA' : 'Situação não disponível');
                        hintEl.className = `form-text ${isAtiva ? 'text-success' : 'text-danger fw-semibold'}`;
                    }
                    if (!isAtiva && descSituacao) {
                        showToast(`Atenção: empresa com situação cadastral "${descSituacao}" na Receita Federal.`);
                    }

                    // Regime — derived from opcao_pelo_simples / opcao_pelo_mei
                    const isMei = data.opcao_pelo_mei === true || String(data.opcao_pelo_mei || '').toUpperCase() === 'SIM';
                    const isSimples = isMei || data.opcao_pelo_simples === true || String(data.opcao_pelo_simples || '').toUpperCase() === 'SIM';
                    const regimeHint = isSimples ? 'Simples Nacional' : (data.opcao_pelo_simples === false ? 'Não optante pelo Simples' : null);

                    if (regimeHint) {
                        setApiHint('regime_api_hint', regimeHint);
                    }

                    if (isSimples && !document.getElementById('regime_id').value) {
                        const simplesRegime = (formData.regimes || []).find((r) =>
                            (r.name || '').toLowerCase().includes('simples')
                        );
                        if (simplesRegime) {
                            selectRegimeById(simplesRegime.id);
                            cnpjAutoSelected.regime = true;
                        }
                    } else if (data.opcao_pelo_simples === false
                               && formData.tenant_config?.regime_normal_auto_select
                               && !document.getElementById('regime_id').value) {
                        const normalRegime = (formData.regimes || []).find((r) =>
                            (r.name || '').toLowerCase().includes('normal')
                        ) || (formData.regimes || []).find((r) =>
                            (r.name || '').toLowerCase().includes('indefinido')
                        );
                        if (normalRegime) {
                            selectRegimeById(normalRegime.id);
                            cnpjAutoSelected.regime = true;
                        }
                    }

                    // Porte hint — always show what the RF returned for reference
                    const porteText = data.descricao_porte || data.porte || '';
                    const meiLabel = isMei ? ' (MEI: Sim)' : '';
                    if (porteText) {
                        setApiHint('company_size_api_hint', `${porteText}${meiLabel}`);
                    }

                    if (metadata && metadata.warnings && metadata.warnings.length) {
                        showToast(metadata.warnings[0]);
                    }
                },
                resolveCompanySize: true,
                onResolvedCompanySize: (size) => {
                    if (!document.getElementById('company_size_id').value) {
                        selectCompanySizeById(size.id);
                        cnpjAutoSelected.companySize = true;
                    }
                    setApiHint('company_size_api_hint', null);
                },
                onCompanySizeNotFound: (message, meta) => {
                    if (!document.getElementById('company_size_id').value) {
                        selectCompanySizeById('');
                    }
                    showToast(message);

                    if (canManageMasterData && meta) {
                        const suggestion = meta.suggestion || {};
                        askCreateReference(
                            'Cadastrar porte?',
                            `O CNPJ retornou o porte ${meta.descricao_porte || meta.porte || suggestion.name || ''}, que não está na base. Deseja cadastrá-lo agora?`,
                            'Cadastrar porte',
                            () => createSuggestedCompanySize(meta)
                        );
                    }
                },
                onAutoFillCleared: (clearedSelectors) => {
                    if (cnpjAutoSelected.activity) {
                        selectActivityById('');
                        cnpjAutoSelected.activity = false;
                    }

                    if (cnpjAutoSelected.companySize) {
                        selectCompanySizeById('');
                        cnpjAutoSelected.companySize = false;
                    }

                    if (cnpjAutoSelected.regime) {
                        selectRegimeById('');
                        cnpjAutoSelected.regime = false;
                    }

                    setApiHint('regime_api_hint', null);
                    setApiHint('company_size_api_hint', null);
                    const hintEl = document.getElementById('cnpj_situacao_hint');
                    if (hintEl) { hintEl.textContent = ''; hintEl.classList.add('d-none'); }

                    if ((clearedSelectors || []).includes('#zip_code')) {
                        selectCityById('');
                        setCityLockedByZip(false);
                        syncCityLabels();
                    }
                },
            });
        }

        if (window.SindGCepLookup) {
            window.SindGCepLookup.bind({
                zipSelector: '#zip_code',
                resolveCity: true,
                preserveCityOnNotFound: false,
                fields: {
                    zipCode: '#zip_code',
                    address: '#address',
                    district: '#district',
                    city: '#city_lookup_text',
                    uf: '#city_uf',
                },
                onResolvedCity: (city) => {
                    selectCityById(city.id);
                    setCityLockedByZip(true);
                },
                onCityNotFound: (message, meta) => {
                    selectCityById('');
                    setCityLockedByZip(false);
                    showToast(message);

                    if (canManageMasterData && meta && meta.name && meta.uf) {
                        askCreateReference(
                            'Cadastrar cidade?',
                            `O CEP retornou ${meta.name}/${meta.uf}, que não está na base territorial. Deseja cadastrá-la agora?`,
                            'Cadastrar cidade',
                            () => createSuggestedCity(meta)
                        );
                    }
                },
            });
        }

        ['razao_social', 'cnpj', 'regime_id', 'company_size_id', 'registered_at', 'capital_social'].forEach((id) => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', () => {
                    el.classList.remove('is-invalid');
                    if (id === 'cnpj') {
                        document.getElementById('cnpjFeedback').textContent = 'Campo obrigatório.';
                    }
                });
                el.addEventListener('change', () => {
                    el.classList.remove('is-invalid');
                    if (id === 'cnpj') {
                        validateUniqueCnpj(false);
                    }
                });
            }
        });

        document.getElementById('cnpj').addEventListener('blur', () => validateUniqueCnpj(true));

        document.getElementById('main_activity_id').addEventListener('change', () => {
            if (document.getElementById('main_activity_id').value) {
                document.getElementById('mainActivityError').classList.add('d-none');
            }
        });

        document.getElementById('companyForm').addEventListener('submit', (event) => {
            event.preventDefault();

            if (!validateStep(2)) return;

            const button = document.getElementById('saveCompanyButton');
            const id = document.getElementById('company_id').value;

            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/api/contribuintes/${id ? `?id=${id}` : ''}`, {
                method: id ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(companyPayload()),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        companyModal.hide();
                        loadCompanies(id ? companiesPagination.page : 1);
                    }
                })
                .catch(() => showToast('Não foi possível salvar o contribuinte.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });

        document.getElementById('phone').addEventListener('input', function () {
            this.value = formatPhone(this.value);
        });

        document.getElementById('zip_code').addEventListener('input', function () {
            if (this.value.replace(/\D/g, '').length < 8) {
                setCityLockedByZip(false);
            }
        });

        document.getElementById('unlockCityButton').addEventListener('click', () => {
            setCityLockedByZip(false);
            const input = document.querySelector('#citySearch .searchable-input');
            if (input) {
                input.focus();
            }
        });

        document.getElementById('capital_social').addEventListener('blur', function () {
            this.value = formatMoneyInput(this.value);
        });

        ['email_1', 'email_2', 'email_3'].forEach((id) => {
            document.getElementById(id).addEventListener('blur', function () {
                const v = this.value.trim();
                if (v && /[,\s]/.test(v)) {
                    showToast('Verifique o e-mail informado: pode conter vírgula ou espaço.');
                }
            });
        });

        document.getElementById('statusForm').addEventListener('submit', (event) => {
            event.preventDefault();
            const id = document.getElementById('status_company_id').value;
            const status = Number(document.getElementById('status_value').value);
            const payload = {status};

            if (status === 0) {
                payload.cancelled_at = document.getElementById('cancelled_at').value;
                payload.cancellation_reason = document.getElementById('cancellation_reason').value;
            }

            fetch(`/api/contribuintes/status/?id=${encodeURIComponent(id)}`, {
                method: 'PATCH',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
                .then((response) => response.json())
                .then((payload) => {
                    showToast(payload.message);
                    if (payload.success) {
                        statusModal.hide();
                        loadCompanies();
                    }
                })
                .catch(() => showToast('Não foi possível alterar o status.'));
        });

    }

    if (canViewBoletoHistory) {
        contributionsModal = new bootstrap.Modal(document.getElementById('contributionsModal'));
        contributionHistoryPager = window.SindGTablePager?.init(document.getElementById('contributionsHistoryTable'), {pageSize: 25, compact: true}) || null;
        document.getElementById('contributionFilterYear').addEventListener('change', renderContributionHistory);
        document.getElementById('contributionFilterType').addEventListener('change', renderContributionHistory);
        document.getElementById('contributionFilterStatus').addEventListener('change', renderContributionHistory);
        document.getElementById('generateBoletoForCompanyButton')?.addEventListener('click', () => {
            if (!currentContributionCompany || !window.SindGBoletoGenerator) {
                return;
            }

            window.SindGBoletoGenerator.open({
                companyId: currentContributionCompany.id,
                companyName: currentContributionCompany.razao_social || currentContributionCompany.nome_fantasia || 'contribuinte selecionado',
                lockCompany: true,
                onSuccess: () => loadContributionHistoryForCompany(currentContributionCompany),
            });
        });
        document.getElementById('generateGuiasForCompanyButton')?.addEventListener('click', () => {
            if (!currentContributionCompany || !window.SindGBoletoGenerator) {
                return;
            }

            window.SindGBoletoGenerator.open({
                mode: 'guias',
                autoRemittance: true,
                companyId: currentContributionCompany.id,
                companyName: currentContributionCompany.razao_social || currentContributionCompany.nome_fantasia || 'contribuinte selecionado',
                lockCompany: true,
                onSuccess: () => loadContributionHistoryForCompany(currentContributionCompany),
            });
        });
        document.getElementById('contributionsTableBody')?.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action="print-boleto"]');

            if (!button) {
                return;
            }

            const boletoId = Number(button.dataset.id || 0);
            const item = contributionHistory.find((boleto) => Number(boleto.id) === boletoId);

            if (!item || !['open', 'partial'].includes(String(item.status || ''))) {
                showToast('A 2ª via está disponível apenas para boletos em aberto ou parciais.');
                return;
            }

            const referenceDate = new Date().toISOString().slice(0, 10);
            window.open(
                `/app/boletos/segunda-via/?id=${encodeURIComponent(boletoId)}&reference_date=${encodeURIComponent(referenceDate)}`,
                '_blank',
                'noopener'
            );
        });
    }

    companyDetailsModal = new bootstrap.Modal(document.getElementById('companyDetailsModal'));
    let companiesCnpjLookupModal = new bootstrap.Modal(document.getElementById('companiesCnpjLookupModal'));
    initTooltips();

    document.getElementById('companiesCnpjLookupBtn')?.addEventListener('click', () => {
        const input = document.getElementById('companiesCnpjLookupInput');
        const body = document.getElementById('companiesCnpjLookupBody');
        const raw = input?.value || '';

        body.innerHTML = '<div class="text-muted">Consultando...</div>';
        companiesCnpjLookupModal.show();

        window.SindGCnpjLookup.lookupDetailed(raw)
            .then((result) => {
                body.innerHTML = renderCnpjLookup(result);
            })
            .catch((error) => {
                body.innerHTML = `<div class="text-danger">${escapeHtml(error.message || 'Não foi possível consultar este CNPJ.')}</div>`;
            });
    });

    companiesTableBody.addEventListener('click', (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button) {
                return;
            }

            const id = Number(button.dataset.id);
            const company = companies.find((item) => Number(item.id) === id);

            if (button.dataset.action === 'details' && company) {
                openCompanyDetails(company);
                return;
            }

            if (button.dataset.action === 'edit' && company) {
                openCompanyModal(company);
                return;
            }

            if (button.dataset.action === 'contributions' && company) {
                openContributionsModal(company);
                return;
            }

            if (button.dataset.action === 'certificates') {
                showToast('Histórico de certificados pertence ao sistema externo e está registrado no roadmap.');
                return;
            }

            if (button.dataset.action === 'status') {
                const status = Number(button.dataset.status);
                document.getElementById('status_company_id').value = String(id);
                document.getElementById('status_value').value = String(status);
                document.getElementById('statusModalTitle').textContent = status === 0 ? 'Inativar contribuinte' : 'Ativar contribuinte';
                document.getElementById('cancelFields').classList.toggle('d-none', status === 1);
                document.getElementById('reactivateMessage').classList.toggle('d-none', status === 0);
                document.getElementById('cancelled_at').value = new Date().toISOString().slice(0, 10);
                document.getElementById('cancellation_reason').value = '';
                statusModal.show();
                return;
            }

            if (button.dataset.action === 'delete') {
                const companyName = company?.razao_social ?? `#${id}`;
                askCreateReference(
                    'Arquivar contribuinte',
                    `Tem certeza que deseja arquivar "${companyName}"? O registro será removido da listagem e não poderá ser recuperado facilmente.`,
                    'Arquivar',
                    () => {
                        fetch(`/api/contribuintes/?id=${id}`, {method: 'DELETE'})
                            .then((response) => response.json())
                            .then((payload) => {
                                showToast(payload.message);
                                if (payload.success) {
                                    loadCompanies();
                                }
                            })
                            .catch(() => showToast('Não foi possível arquivar o contribuinte.'));
                    }
                );
            }
        });

    companiesListSearch?.addEventListener('input', () => {
        window.clearTimeout(companiesSearchTimer);
        companiesSearchTimer = window.setTimeout(() => loadCompanies(1), 350);
    });

    companiesLegacyImportFilter?.addEventListener('change', () => {
        loadCompanies(1);
    });

    companiesStatusFilter?.addEventListener('change', () => {
        loadCompanies(1);
    });

    companiesQualityFlagFilter?.addEventListener('change', () => {
        loadCompanies(1);
    });

    companiesEmailStatusFilter?.addEventListener('change', () => {
        loadCompanies(1);
    });

    function openCompanyFromQuery() {
        if (!canManageCompanies) {
            return;
        }

        const id = Number(new URLSearchParams(window.location.search).get('edit_company_id') || 0);
        if (id <= 0) {
            return;
        }

        const company = companies.find((item) => Number(item.id) === id);
        if (company) {
            openCompanyModal(company);
            return;
        }

        fetch(`/api/contribuintes/?id=${encodeURIComponent(id)}&per_page=1`)
            .then((response) => response.json())
            .then((payload) => {
                const selected = Array.isArray(payload.data) ? payload.data[0] : null;
                if (payload.success && selected) {
                    openCompanyModal(selected);
                    return;
                }

                showToast('Contribuinte indicado para saneamento não foi encontrado.');
            })
            .catch(() => showToast('Não foi possível carregar o contribuinte indicado para saneamento.'));
    }

    Promise.all([loadCompanyFormData(), loadCompanies()]).then(openCompanyFromQuery);
</script>
