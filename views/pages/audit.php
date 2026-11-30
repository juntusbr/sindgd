<?php

declare(strict_types=1);
?>
<style>
    .audit-help-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1rem;
        height: 1rem;
        margin-left: .25rem;
        border-radius: 50%;
        border: 1px solid var(--tblr-border-color, #dadfe5);
        color: var(--tblr-secondary, #667085);
        font-size: .7rem;
        cursor: help;
    }

    .audit-details-summary {
        border: 1px solid var(--tblr-border-color, #dadfe5);
        border-radius: .5rem;
        background: var(--tblr-bg-surface-secondary, #f6f8fb);
        color: var(--tblr-body-color, #182433);
    }

    .audit-change-table {
        border: 1px solid var(--tblr-border-color, #dadfe5);
        border-radius: .5rem;
        overflow: hidden;
    }

    .audit-change-table table {
        margin-bottom: 0;
    }

    .audit-raw-json {
        max-height: 22rem;
        overflow: auto;
        white-space: pre-wrap;
        word-break: break-word;
        background: var(--tblr-bg-surface-secondary, #f6f8fb);
        color: var(--tblr-body-color, #182433);
        border-color: var(--tblr-border-color, #dadfe5) !important;
    }

    [data-bs-theme="dark"] .audit-details-summary,
    [data-bs-theme="dark"] .audit-raw-json {
        background: var(--tblr-bg-surface, #1f2937);
        color: var(--tblr-body-color, #f8fafc);
    }
</style>
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <h2 class="page-title">Auditoria</h2>
                <div class="text-muted mt-1">Trilha de eventos operacionais do sindicato, com dados sensíveis protegidos.</div>
            </div>
            <div class="col-auto ms-auto">
                <div class="btn-list">
                    <button class="btn btn-outline-secondary" type="button" id="auditClearBtn">Limpar filtros</button>
                    <button class="btn btn-orange" type="button" id="auditExportBtn">Exportar CSV</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body">
                <form id="auditFiltersForm" class="row g-3 align-items-end">
                    <div class="col-12 col-md-3 col-xl-2">
                        <label class="form-label" for="audit_from">De</label>
                        <input class="form-control" type="date" id="audit_from" name="from">
                    </div>
                    <div class="col-12 col-md-3 col-xl-2">
                        <label class="form-label" for="audit_to">Até</label>
                        <input class="form-control" type="date" id="audit_to" name="to">
                    </div>
                    <div class="col-12 col-md-3 col-xl-2">
                        <label class="form-label" for="audit_action">
                            Ação
                            <span class="audit-help-icon" id="auditActionHelp" data-bs-toggle="tooltip" title="Tipo de operação registrada na auditoria, como baixa manual, geração de cobrança, exportação ou alteração cadastral.">?</span>
                        </label>
                        <select class="form-select" id="audit_action" name="action">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 col-xl-2">
                        <label class="form-label" for="audit_entity">
                            Entidade
                            <span class="audit-help-icon" id="auditEntityHelp" data-bs-toggle="tooltip" title="Área ou cadastro afetado pelo evento, como contribuintes, boletos/guias, usuários, relatórios ou configurações.">?</span>
                        </label>
                        <select class="form-select" id="audit_entity" name="entity_type">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-2">
                        <label class="form-label" for="audit_user">Usuário</label>
                        <select class="form-select" id="audit_user" name="user_id">
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-5 col-xl-2">
                        <label class="form-label" for="audit_q">Busca</label>
                        <input class="form-control" type="search" id="audit_q" name="q" placeholder="Ação, entidade ou usuário">
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit">Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Eventos registrados</h3>
                    <div class="card-subtitle" id="auditSummary">Carregando...</div>
                </div>
            </div>
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" id="auditTable" data-page-size="50">
                    <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Ação</th>
                        <th>Entidade</th>
                        <th>Usuário</th>
                        <th>Suporte</th>
                        <th class="text-end">Detalhes</th>
                    </tr>
                    </thead>
                    <tbody id="auditTableBody">
                    <tr>
                        <td colspan="6" class="text-secondary text-center py-4">Carregando...</td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="auditDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Detalhes do evento</h5>
                    <div class="text-muted small" id="auditDetailsContext"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="audit-details-summary p-3 mb-3">
                    <div class="fw-semibold" id="auditDetailsSummaryTitle">Evento registrado</div>
                    <div class="text-secondary small mt-1" id="auditDetailsSummaryText"></div>
                </div>
                <div class="fw-semibold mb-2" id="auditDetailsSectionTitle">Dados do evento</div>
                <div class="audit-change-table table-responsive mb-3">
                    <table class="table table-vcenter">
                        <thead>
                        <tr id="auditChangesHeadRow">
                            <th>Campo</th>
                            <th>Antes</th>
                            <th>Depois</th>
                        </tr>
                        </thead>
                        <tbody id="auditChangesBody">
                        <tr><td colspan="3" class="text-secondary">Nenhuma mudança de campo registrada.</td></tr>
                        </tbody>
                    </table>
                </div>
                <details>
                    <summary class="text-secondary small">Ver dados técnicos do evento</summary>
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-lg-6">
                            <div class="fw-semibold mb-2">Antes técnico</div>
                            <pre class="border rounded p-3 small audit-raw-json" id="auditOldValues">-</pre>
                        </div>
                        <div class="col-12 col-lg-6">
                            <div class="fw-semibold mb-2">Depois técnico</div>
                            <pre class="border rounded p-3 small audit-raw-json" id="auditNewValues">-</pre>
                        </div>
                    </div>
                </details>
            </div>
        </div>
    </div>
</div>

<script>
    const auditState = {
        page: 1,
        perPage: 50,
        rows: [],
        pagination: {page: 1, per_page: 50, total: 0},
        optionsLoaded: false,
    };

    const auditForm = document.getElementById('auditFiltersForm');
    const auditTableBody = document.getElementById('auditTableBody');
    const auditTable = document.getElementById('auditTable');
    const auditSummary = document.getElementById('auditSummary');
    const auditDetailsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('auditDetailsModal'));
    let auditTablePager = null;

    function auditEscape(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function auditToast(message) {
        if (typeof showToast === 'function') {
            showToast(message);
            return;
        }

        console.info(message);
    }

    function auditFormatDate(value) {
        if (!value) return '-';
        const date = new Date(String(value).replace(' ', 'T'));
        return Number.isNaN(date.getTime()) ? value : date.toLocaleString('pt-BR');
    }

    function auditJson(value) {
        if (!value || (Array.isArray(value) && value.length === 0)) {
            return '-';
        }

        return JSON.stringify(value, null, 2);
    }

    const auditEntityMeta = {
        companies: ['Contribuintes', 'Empresas e profissionais cadastrados na base do sindicato.'],
        accountants: ['Escritórios', 'Escritórios contábeis e contatos vinculados aos contribuintes.'],
        boletos: ['Boletos e guias', 'Cobranças, guias Caixa, pagamentos, cancelamentos e segunda via.'],
        billing_batches: ['Lotes de cobrança', 'Lotes internos usados para gerar boletos ou guias.'],
        users: ['Usuários', 'Contas de acesso, permissões, bloqueios e redefinições de senha.'],
        tenants: ['Sindicatos', 'Cadastro administrativo do sindicato na plataforma.'],
        tenant_profile: ['Perfil do sindicato', 'Dados institucionais, contatos, endereço, site, IE e logos.'],
        tenant_boleto_settings: ['Textos de boleto/guia', 'Textos usados na impressão de boletos, guias e instruções.'],
        tenant_smtp_settings: ['Configuração SMTP', 'Servidor de e-mail usado nos envios do sindicato.'],
        tenant_boleto_email_settings: ['E-mails de boleto', 'Destinatários e textos de envio de boletos por e-mail.'],
        tenant_mailing_settings: ['Mala direta', 'Configurações de destinatários e envio de mala direta.'],
        contribution_types: ['Tipos de contribuição', 'Produtos de arrecadação, conta bancária e regras de vínculo.'],
        contribution_rates: ['CCT / Tabelas de valores', 'Faixas, exercícios, versões e valores usados nos cálculos.'],
        cities: ['Cidades/base', 'Municípios e base territorial usados nos cadastros.'],
        activities: ['CNAEs', 'Atividades econômicas usadas para enquadramento.'],
        regimes: ['Regimes', 'Regimes jurídicos ou tributários de referência.'],
        company_sizes: ['Portes', 'Portes de contribuinte usados em filtros e cálculos.'],
        banks: ['Bancos', 'Cadastro de bancos disponíveis para contas.'],
        bank_branches: ['Agências', 'Agências bancárias configuradas para arrecadação.'],
        bank_accounts: ['Contas bancárias', 'Contas usadas para boletos, guias, API e CNAB.'],
        bank_api_credentials: ['Credenciais bancárias', 'Configurações sensíveis para integração com bancos.'],
        bank_statement_queries: ['Consultas de extrato', 'Consultas feitas na API de extrato bancário.'],
        bank_reconciliation_runs: ['Conciliações bancárias', 'Execuções automáticas ou manuais de conciliação.'],
        bank_reconciliation_items: ['Itens de conciliação', 'Itens individuais analisados na conciliação bancária.'],
        cnab_remittance_files: ['Remessas CNAB', 'Arquivos de remessa enviados ao banco ou SITCS.'],
        cnab_return_files: ['Retornos CNAB', 'Arquivos de retorno importados para baixa ou confirmação.'],
        cnab_return_items: ['Itens de retorno CNAB', 'Linhas individuais lidas em retornos bancários.'],
        cnab_instruction_files: ['Instruções bancárias', 'Arquivos de instrução enviados ao banco.'],
        cnab_instruction_items: ['Itens de instrução bancária', 'Linhas individuais de instruções bancárias.'],
        reports: ['Relatórios', 'Impressões e exportações de relatórios.'],
        mailing: ['Mala direta', 'Exportações, etiquetas e campanhas de comunicação.'],
        mailing_label_templates: ['Modelos de etiqueta', 'Modelos usados na impressão de etiquetas.'],
        mailing_email_templates: ['Templates de e-mail', 'Modelos de texto usados nas campanhas.'],
        mailing_email_campaigns: ['Campanhas de e-mail', 'Campanhas criadas para comunicação em massa.'],
        holidays: ['Feriados', 'Calendário consultado quando a prorrogação de vencimento está ligada.'],
        repis_authorizations: ['REPIS', 'Validações, autorizações e decisões manuais de REPIS.'],
        repis_settings: ['Configurações REPIS', 'Critérios usados para análise de elegibilidade REPIS.'],
        repis_eligibility: ['Elegibilidade REPIS', 'Consultas de elegibilidade REPIS feitas pela integração de certificados.'],
        audit_logs: ['Auditoria', 'Consulta ou exportação da própria trilha de auditoria.'],
        integration_api_logs: ['Integração (outros)', 'Chamadas técnicas da integração de certificados fora das categorias acima.'],
    };

    const auditActionMeta = {
        LOGIN: ['Login realizado', 'Usuário acessou o sistema.'],
        CREATE: ['Cadastro criado', 'Um novo registro foi criado.'],
        create: ['Certificado criado', 'Registro criado pela integração externa de certificados.'],
        UPDATE: ['Cadastro atualizado', 'Dados de um registro existente foram alterados.'],
        DELETE: ['Registro excluído', 'Um registro foi removido quando permitido.'],
        ARCHIVE: ['Registro arquivado', 'Um registro foi arquivado sem apagar o histórico.'],
        SOFT_DELETE: ['Registro arquivado', 'Um registro foi arquivado sem apagar o histórico.'],
        INACTIVATE: ['Registro inativado', 'Um registro foi marcado como inativo.'],
        STATUS: ['Status alterado', 'Status operacional do registro foi alterado.'],
        STATUS_CHANGE: ['Status alterado', 'Status operacional do registro foi alterado.'],
        BLOCK: ['Usuário bloqueado', 'Acesso de um usuário foi bloqueado.'],
        RESET_PASSWORD: ['Senha redefinida', 'Foi emitida uma nova senha temporária ou redefinição.'],
        PASSWORD_RESET_REQUESTED: ['Redefinição de senha solicitada', 'Foi solicitada recuperação de senha.'],
        PASSWORD_RESET_DONE: ['Senha redefinida', 'Recuperação de senha foi concluída.'],
        OWN_PASSWORD_CHANGED: ['Própria senha alterada', 'Usuário alterou a própria senha.'],
        OWN_PROFILE_UPDATED: ['Próprio perfil atualizado', 'Usuário alterou dados do próprio perfil.'],
        UPDATE_GENERAL: ['Dados gerais atualizados', 'Informações gerais da área foram alteradas.'],
        UPDATE_PERMISSIONS: ['Permissões atualizadas', 'Permissões de acesso de usuário ou papel foram alteradas.'],
        UPDATE_SETTINGS: ['Configurações atualizadas', 'Parâmetros de funcionamento do módulo foram alterados.'],
        UPLOAD_LOGO: ['Logo atualizada', 'Uma logo institucional foi enviada ou substituída.'],
        UPLOAD_PARTNER_CERTIFICATE: ['Certificado de parceiro enviado', 'Certificado global de parceiro bancário foi enviado.'],
        GENERATE: ['Cobranças geradas', 'Boletos ou guias foram gerados em lote.'],
        PAYMENT_MANUAL: ['Baixa manual registrada', 'Operador registrou pagamento manualmente.'],
        BOLETO_PAYMENT_VOIDED: ['Baixa desconsiderada', 'Uma baixa manual foi retirada dos totais, mantendo histórico.'],
        BOLETO_PAYMENT_VOID_RESTORED: ['Baixa restaurada', 'Uma baixa desconsiderada voltou a valer.'],
        STATUS_CHANGE_BATCH_CANCEL: ['Cancelamento em lote', 'Mais de uma cobrança foi cancelada por filtro.'],
        GUIAS_SITCS_FILTER_HARD_DELETED: ['Guias SITCS apagadas do filtro', 'Guias Caixa SITCS do filtro foram apagadas de verdade. A remessa local foi desfeita e a faixa liberada. Título já transmitido no SITCS não é cancelado.'],
        API_UPDATE_DUE_DATE: ['Vencimento alterado no banco', 'Alteração de vencimento foi aceita pela API bancária.'],
        API_CANCEL_BOLETO: ['Boleto cancelado no banco', 'Cancelamento foi enviado e aceito pela API bancária.'],
        API_CANCEL_BOLETOS: ['Cancelamento via banco', 'Cancelamento bancário em lote foi solicitado.'],
        API_CANCEL_AFTER_MANUAL_PAYMENT: ['Cancelamento após baixa manual', 'Boleto API foi cancelado para evitar cobrança duplicada após baixa manual.'],
        SECOND_COPY_PREVIEW: ['Segunda via visualizada', 'Operador abriu prévia de segunda via.'],
        SECOND_COPY_PRINT: ['Boleto/guia impresso', 'Segunda via foi aberta para impressão.'],
        BOLETO_BATCH_PRINT: ['Impressão em lote', 'Um lote filtrado de cobranças foi enviado para impressão.'],
        BOLETO_BATCH_PRINT_LIST: ['Lista de impressão em lote', 'Lista de cobranças para impressão foi consultada.'],
        BOLETO_EMAIL_SENT: ['Cobrança enviada por e-mail', 'Um boleto ou guia foi enviado por e-mail.'],
        BOLETO_EMAIL_BATCH: ['Lote de e-mails enviado', 'Envio filtrado de cobranças por e-mail foi executado.'],
        CNAB_REMITTANCE_GENERATE: ['Remessa CNAB gerada', 'Arquivo de remessa foi criado para envio ao banco ou SITCS.'],
        CNAB_REMITTANCE_DOWNLOAD: ['Remessa CNAB baixada', 'Arquivo de remessa foi baixado pelo operador.'],
        CNAB_REMITTANCE_ITEMS_EXPORT: ['Itens de remessa exportados', 'Lista de itens de uma remessa foi exportada.'],
        CNAB_RETURN_IMPORT: ['Retorno CNAB importado', 'Arquivo de retorno bancário foi importado.'],
        CNAB_RETURN_PAYMENT_APPLIED: ['Baixa por retorno CNAB', 'Pagamento foi aplicado com base no retorno bancário.'],
        CNAB_RETURN_DIVERGENCE: ['Divergência de retorno CNAB', 'Retorno bancário não pôde ser conciliado automaticamente.'],
        CNAB_RETURN_RECONCILE_IGNORE: ['Divergência ignorada', 'Operador justificou ignorar uma divergência de retorno.'],
        CNAB_RETURN_RECONCILE_APPLY: ['Divergência conciliada', 'Operador vinculou uma divergência ao registro correto.'],
        CNAB_INSTRUCTION_GENERATE: ['Instrução bancária gerada', 'Arquivo de instrução foi criado para o banco.'],
        CNAB_INSTRUCTION_DOWNLOAD: ['Instrução bancária baixada', 'Arquivo de instrução foi baixado pelo operador.'],
        CNAB_INSTRUCTION_CONFIRMED: ['Instrução confirmada', 'Banco confirmou uma instrução enviada.'],
        CNAB_INSTRUCTION_REJECTED: ['Instrução rejeitada', 'Banco rejeitou uma instrução enviada.'],
        CAIXA_SITCS_LOG_IMPORT: ['Confirmação SITCS importada', 'Pré-crítica/retorno de confirmação SITCS foi importado.'],
        BANK_STATEMENT_QUERY: ['Extrato consultado', 'Extrato bancário foi consultado via integração.'],
        BANK_STATEMENT_EXPORT: ['Extrato exportado', 'Extrato bancário foi exportado.'],
        RECONCILIATION_RUN: ['Conciliação executada', 'Rotina de conciliação bancária foi executada.'],
        RECONCILIATION_MANUAL_MATCH: ['Conciliação manual aplicada', 'Operador conciliou manualmente um item bancário.'],
        RECONCILIATION_RESOLVE: ['Item de conciliação resolvido', 'Divergência de conciliação foi resolvida ou ignorada.'],
        REPORT_EXPORT: ['Relatório exportado', 'Relatório foi exportado.'],
        REPORT_PRINT: ['Relatório impresso', 'Relatório foi aberto para impressão.'],
        ARRECADACAO_EXPORT: ['Arrecadação exportada', 'Dados da arrecadação foram exportados.'],
        MAILING_EXPORT: ['Mala direta exportada', 'Lista de mala direta foi exportada.'],
        MAILING_LABELS_PRINT: ['Etiquetas impressas', 'Etiquetas de mala direta foram geradas.'],
        MAILING_LABEL_TEMPLATE_CREATE: ['Modelo de etiqueta criado', 'Novo modelo de etiqueta foi criado.'],
        MAILING_LABEL_TEMPLATE_UPDATE: ['Modelo de etiqueta atualizado', 'Modelo de etiqueta existente foi alterado.'],
        MAILING_LABEL_TEMPLATE_DELETE: ['Modelo de etiqueta removido', 'Modelo de etiqueta foi removido.'],
        MAILING_EMAIL_TEMPLATE_CREATE: ['Template de e-mail criado', 'Novo template de e-mail foi criado.'],
        MAILING_EMAIL_TEMPLATE_UPDATE: ['Template de e-mail atualizado', 'Template de e-mail existente foi alterado.'],
        MAILING_EMAIL_TEMPLATE_DELETE: ['Template de e-mail removido', 'Template de e-mail foi removido.'],
        MAILING_EMAIL_CAMPAIGN_CREATE: ['Campanha de e-mail criada', 'Campanha de e-mail foi criada.'],
        CCT_OLDER_VERSIONS_DEACTIVATED: ['Versões CCT anteriores inativadas', 'Ao criar nova versão da tabela, versões antigas foram inativadas.'],
        CSV_IMPORT: ['Importação CSV aplicada', 'Dados de um arquivo CSV foram importados.'],
        CSV_EXPORT: ['CSV exportado', 'Dados foram exportados em CSV.'],
        VALIDATE: ['Validação executada', 'Uma validação individual foi executada.'],
        VALIDATE_BATCH: ['Validação em lote executada', 'Validação foi executada para vários contribuintes.'],
        OVERRIDE: ['Decisão manual registrada', 'Operador registrou uma decisão manual com justificativa.'],
        revoke: ['Certificado revogado', 'Certificado foi revogado pela integração externa.'],
        rotate: ['Certificado rotacionado', 'Certificado foi substituído/rotacionado pela integração externa.'],
        SYNC_CONSULTA: ['Sincronização consultada', 'Resumo diário das chamadas que o sistema de Certificados fez para buscar contribuintes/escritórios/outros dados alterados.'],
        SYNC_ERRO: ['Falha ao consultar sincronização', 'O sistema de Certificados tentou consultar esta integração e recebeu erro (token revogado, expirado, sem escopo ou limite excedido).'],
        SMTP_TEST: ['Teste SMTP executado', 'Foi enviado teste para validar configuração de e-mail.'],
        AUDIT_EXPORT: ['Auditoria exportada', 'A própria trilha de auditoria foi exportada.'],
        IMPERSONATE_START: ['Modo suporte iniciado', 'Suporte acessou o tenant com contexto auditado.'],
        IMPERSONATE_STOP: ['Modo suporte encerrado', 'Sessão de suporte no tenant foi encerrada.'],
        SUSPEND: ['Sindicato suspenso', 'Acesso operacional do sindicato foi suspenso.'],
        SECURITY_DENIED: ['Ação bloqueada por segurança', 'O sistema impediu ação sem permissão ou fora da regra.'],
    };

    function auditEntityInfo(entity) {
        const fallback = String(entity || 'Registro').replace(/_/g, ' ');
        const meta = auditEntityMeta[entity] || [fallback, 'Área técnica registrada na auditoria.'];
        return {label: meta[0], description: meta[1]};
    }

    function auditActionInfo(action) {
        const technical = String(action || 'Ação registrada').replace(/_/g, ' ').toLowerCase();
        const fallback = technical.charAt(0).toUpperCase() + technical.slice(1);
        const meta = auditActionMeta[action] || [fallback, 'Evento registrado pelo sistema para rastreabilidade.'];
        return {label: meta[0], description: meta[1]};
    }

    function auditEntityLabel(entity) {
        return auditEntityInfo(entity).label;
    }

    function auditActionLabel(action) {
        return auditActionInfo(action).label;
    }

    function auditQueryParams() {
        const params = new URLSearchParams(new FormData(auditForm));
        params.set('page', auditState.page);
        params.set('per_page', auditState.perPage);

        Array.from(params.keys()).forEach((key) => {
            if (!params.get(key)) {
                params.delete(key);
            }
        });

        return params;
    }

    function auditFillOptions(filters) {
        if (auditState.optionsLoaded || !filters) {
            return;
        }

        const actionSelect = document.getElementById('audit_action');
        const entitySelect = document.getElementById('audit_entity');
        const userSelect = document.getElementById('audit_user');

        (filters.actions || [])
            .slice()
            .sort((a, b) => auditActionLabel(a).localeCompare(auditActionLabel(b), 'pt-BR', {sensitivity: 'base'}))
            .forEach((action) => {
            const info = auditActionInfo(action);
            actionSelect.insertAdjacentHTML(
                'beforeend',
                `<option value="${auditEscape(action)}" title="${auditEscape(info.description)}">${auditEscape(info.label)}</option>`
            );
        });

        (filters.entities || [])
            .slice()
            .sort((a, b) => auditEntityLabel(a).localeCompare(auditEntityLabel(b), 'pt-BR', {sensitivity: 'base'}))
            .forEach((entity) => {
            const info = auditEntityInfo(entity);
            entitySelect.insertAdjacentHTML(
                'beforeend',
                `<option value="${auditEscape(entity)}" title="${auditEscape(info.description)}">${auditEscape(info.label)}</option>`
            );
        });

        (filters.users || []).forEach((user) => {
            const email = user.email_masked || '';
            const label = `${user.name || 'Usuário'}${email ? ` (${email})` : ''}`;
            userSelect.insertAdjacentHTML('beforeend', `<option value="${Number(user.id || 0)}">${auditEscape(label)}</option>`);
        });

        auditState.optionsLoaded = true;
    }

    function auditRender() {
        const rows = auditState.rows;
        const pagination = auditState.pagination;
        const total = Number(pagination.total || 0);
        const page = Number(pagination.page || 1);
        const perPage = Number(pagination.per_page || auditState.perPage);

        auditSummary.textContent = total === 1 ? '1 evento encontrado.' : `${total} eventos encontrados.`;
        auditState.perPage = perPage;
        auditState.page = page;

        if (rows.length === 0) {
            auditTableBody.innerHTML = '<tr><td colspan="6" class="text-secondary text-center py-4">Nenhum evento encontrado.</td></tr>';
            auditTablePager?.setServerData(pagination);
            return;
        }

        auditTableBody.innerHTML = rows.map((event, index) => {
            const suporte = event.suporte_usuario || (Number(event.impersonated_by || 0) > 0 ? 'Sim' : 'Não');
            const entity = auditEntityLabel(event.entity_type) || event.entity_label;
            const action = auditActionLabel(event.evento) || event.action_label;
            const email = event.user_email_masked || event.user_email || '';

            return `
                <tr>
                    <td class="text-nowrap">${auditEscape(auditFormatDate(event.quando))}</td>
                    <td><span class="badge bg-blue-lt" title="${auditEscape(event.evento || '')}">${auditEscape(action)}</span></td>
                    <td>${auditEscape(entity)}</td>
                    <td>
                        <div>${auditEscape(event.usuario || '-')}</div>
                        <div class="text-muted small">${auditEscape(email)}</div>
                    </td>
                    <td>${auditEscape(suporte)}</td>
                    <td class="text-end">
                        <button class="btn btn-icon btn-sm" type="button" data-audit-details="${index}" title="Ver detalhes" data-bs-toggle="tooltip">i</button>
                    </td>
                </tr>
            `;
        }).join('');

        document.querySelectorAll('[data-audit-details]').forEach((button) => {
            button.addEventListener('click', () => auditOpenDetails(Number(button.dataset.auditDetails || 0)));
            bootstrap.Tooltip.getOrCreateInstance(button);
        });
        auditTablePager?.setServerData(pagination);
    }

    function auditFieldLabel(field) {
        const labels = {
            status: 'Status',
            reason: 'Justificativa',
            due_date: 'Vencimento',
            amount_paid: 'Valor pago',
            paid_at: 'Data de pagamento',
            payment_source: 'Origem do pagamento',
            payment_notes: 'Observações do pagamento',
            email: 'E-mail',
            name: 'Nome',
            razao_social: 'Razão social',
            cnpj: 'CNPJ',
            document: 'Documento',
            report: 'Relatório',
            exercise_year: 'Exercício',
            contribution_type_id: 'Tipo de contribuição',
            bank_account_id: 'Conta bancária',
            company_id: 'Contribuinte',
            city_id: 'Cidade do contribuinte',
            accountant_city: 'Cidade do escritório',
            activity_id: 'CNAE',
            regime_id: 'Regime',
            company_size_id: 'Porte',
            accountant_id: 'Escritório',
            registration_status: 'Status do cadastro',
            status_repis: 'REPIS',
            direct_mail_enabled: 'Mala direta',
            registered_from: 'Cadastro de',
            registered_to: 'Cadastro até',
            payment_mode: 'Visão de pagos',
            open_mode: 'Visão de abertos',
            company_order: 'Ordenação de contribuintes',
            filters: 'Filtros usados',
            quantity: 'Quantidade',
            boleto_ids: 'Guias apagadas',
            remittance_ids: 'Remessas removidas',
            remittance_filenames: 'Arquivos .REM removidos',
            deleted_paths: 'Arquivos apagados do disco',
            missing_paths: 'Arquivos de remessa já ausentes',
            billing_batch_ids: 'Lotes recalculados',
            billing_batch_id: 'Lote interno',
            sort: 'Ordenação',
            column: 'Coluna',
            index: 'Índice da coluna',
            direction: 'Direção',
            source: 'Origem da ordenação',
            file_name: 'Arquivo',
            filename: 'Arquivo',
            row_count: 'Quantidade de linhas',
            total: 'Total',
            count: 'Quantidade',
            created: 'Criados',
            updated: 'Atualizados',
            skipped: 'Ignorados',
            errors: 'Erros',
            endpoint: 'Endpoint consultado',
            total_requisicoes: 'Total de requisições',
            primeira_consulta_em: 'Primeira consulta',
            ultima_consulta_em: 'Última consulta',
            total_itens_retornados: 'Itens retornados',
            ultimo_status_code: 'Último código de erro HTTP',
        };

        return labels[field] || String(field || 'Campo').replace(/_/g, ' ');
    }

    function auditReportName(value) {
        const labels = {
            financial: 'Financeiro',
            payments: 'Contribuições pagas',
            open: 'Contribuições em aberto',
            overdue: 'Contribuições vencidas',
            by_dimension: 'Resumo por dimensão',
            company_summary: 'Resumo de contribuintes',
            contribuintes: 'Contribuintes',
            escritorios: 'Escritórios',
            repis_protocols: 'Protocolos REPIS',
        };
        return labels[value] || auditHumanValue(value);
    }

    function auditStatusValue(value) {
        const labels = {
            open: 'Em aberto',
            paid: 'Pago',
            partial: 'Parcial',
            cancelled: 'Cancelado',
            voided: 'Desconsiderado',
        };
        return labels[value] || auditHumanValue(value);
    }

    function auditBooleanFilterValue(value, field = '') {
        if (field === 'registration_status') {
            if (String(value) === '1') return 'Ativo';
            if (String(value) === '0') return 'Inativo';
        }
        if (String(value) === '1') return 'Sim';
        if (String(value) === '0') return 'Não';
        return auditHumanValue(value);
    }

    function auditModeValue(value) {
        const labels = {
            analytic: 'Analítico',
            general: 'Geral',
            day: 'Por dia',
            city: 'Por cidade',
            activity: 'Por CNAE',
            accountant: 'Por escritório',
        };
        return labels[value] || auditHumanValue(value);
    }

    function auditOrderValue(value) {
        const labels = {
            active: 'Ativos primeiro',
            cancelled: 'Cancelados/Inativos',
            city: 'Cidade',
            accountant: 'Escritório',
            name: 'Nome',
        };
        return labels[value] || auditHumanValue(value);
    }

    function auditSortSourceValue(value) {
        const labels = {
            table: 'Ordenação escolhida na tabela',
            default_accountants_city: 'Padrão: escritórios por cidade',
            default_payments_contributor: 'Padrão: pagos por contribuinte',
            none: 'Sem ordenação adicional',
        };
        return labels[value] || auditHumanValue(value);
    }

    function auditSortSummary(value) {
        if (!value || typeof value !== 'object' || Array.isArray(value)) return '—';
        const source = String(value.source || '');
        if (source === 'none') return 'Sem ordenação adicional';
        const column = String(value.column || '').trim();
        const direction = auditHumanValue(value.direction || 'asc', 'direction');
        const sourceText = auditSortSourceValue(source);
        if (column !== '') {
            return `${column} (${direction.toLowerCase()}) · ${sourceText}`;
        }
        return sourceText;
    }

    function auditHumanValue(value, field = '') {
        if (value === null || value === undefined || value === '') return '—';
        if ((field === 'exercise_year' || field.endsWith('_id')) && Number(value) <= 0) return '—';
        if (field === 'report') return auditReportName(String(value));
        if (field === 'status') return auditStatusValue(String(value));
        if (['registration_status', 'status_repis', 'direct_mail_enabled'].includes(field)) return auditBooleanFilterValue(value, field);
        if (['payment_mode', 'open_mode'].includes(field)) return auditModeValue(String(value));
        if (field === 'company_order') return auditOrderValue(String(value));
        if (field === 'sort') return auditSortSummary(value);
        if (field === 'direction') return String(value) === 'desc' ? 'Decrescente' : 'Crescente';
        if (field === 'source') return auditSortSourceValue(String(value));
        if (typeof value === 'boolean') return value ? 'Sim' : 'Não';
        if (typeof value === 'number') return String(value);
        if (Array.isArray(value)) {
            if (value.length === 0) return '—';
            return value.map((item) => auditHumanValue(item)).join(', ');
        }
        if (typeof value === 'object') {
            return auditObjectRows(value)
                .filter((row) => row.value !== '—')
                .map((row) => `${row.field}: ${row.value}`)
                .join('; ') || '—';
        }
        return String(value);
    }

    function auditChangeRows(oldValues, newValues) {
        const before = oldValues && typeof oldValues === 'object' && !Array.isArray(oldValues) ? oldValues : {};
        const after = newValues && typeof newValues === 'object' && !Array.isArray(newValues) ? newValues : {};
        return [...new Set([...Object.keys(before), ...Object.keys(after)])]
            .filter((key) => auditHumanValue(before[key], key) !== auditHumanValue(after[key], key))
            .map((key) => ({
                field: auditFieldLabel(key),
                before: auditHumanValue(before[key], key),
                after: auditHumanValue(after[key], key),
            }));
    }

    function auditObjectRows(value) {
        const object = value && typeof value === 'object' && !Array.isArray(value) ? value : {};
        return Object.keys(object).map((key) => ({
            field: auditFieldLabel(key),
            value: auditHumanValue(object[key], key),
        }));
    }

    function auditHasObjectValues(value) {
        return Boolean(value && typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length);
    }

    function auditActionNature(event) {
        const action = String(event.evento || '');
        if (action === 'GUIAS_SITCS_FILTER_HARD_DELETED') {
            return {
                label: 'Remoção',
                sectionTitle: 'Guias apagadas do filtro',
                mode: 'values',
                values: auditHasObjectValues(event.new_values) ? event.new_values : event.old_values,
                emptyText: 'Guias Caixa SITCS do filtro foram apagadas. A faixa foi liberada. Título já transmitido no SITCS não é cancelado.',
            };
        }
        const hasChanges = auditChangeRows(event.old_values, event.new_values).length > 0;
        const readActions = new Set([
            'LOGIN',
            'SECOND_COPY_PREVIEW',
            'SECOND_COPY_PRINT',
            'BOLETO_BATCH_PRINT',
            'BOLETO_BATCH_PRINT_LIST',
            'REPORT_PRINT',
            'REPORT_EXPORT',
            'ARRECADACAO_EXPORT',
            'MAILING_EXPORT',
            'MAILING_LABELS_PRINT',
            'CSV_EXPORT',
            'AUDIT_EXPORT',
            'CNAB_REMITTANCE_DOWNLOAD',
            'CNAB_REMITTANCE_ITEMS_EXPORT',
            'CNAB_INSTRUCTION_DOWNLOAD',
            'BANK_STATEMENT_QUERY',
            'BANK_STATEMENT_EXPORT',
        ]);
        const changeActions = new Set([
            'UPDATE',
            'UPDATE_GENERAL',
            'UPDATE_PERMISSIONS',
            'UPDATE_SETTINGS',
            'STATUS',
            'STATUS_CHANGE',
            'PAYMENT_MANUAL',
            'BOLETO_PAYMENT_VOIDED',
            'BOLETO_PAYMENT_VOID_RESTORED',
            'API_UPDATE_DUE_DATE',
            'API_CANCEL_BOLETO',
            'API_CANCEL_BOLETOS',
            'API_CANCEL_AFTER_MANUAL_PAYMENT',
            'CNAB_RETURN_PAYMENT_APPLIED',
            'CNAB_RETURN_RECONCILE_APPLY',
            'RECONCILIATION_MANUAL_MATCH',
            'RECONCILIATION_RESOLVE',
            'OVERRIDE',
            'BLOCK',
            'RESET_PASSWORD',
            'PASSWORD_RESET_DONE',
            'OWN_PASSWORD_CHANGED',
            'OWN_PROFILE_UPDATED',
        ]);
        const createActions = new Set([
            'CREATE',
            'create',
            'GENERATE',
            'MAILING_LABEL_TEMPLATE_CREATE',
            'MAILING_EMAIL_TEMPLATE_CREATE',
            'MAILING_EMAIL_CAMPAIGN_CREATE',
            'CNAB_REMITTANCE_GENERATE',
            'CNAB_INSTRUCTION_GENERATE',
        ]);
        const removeActions = new Set([
            'DELETE',
            'ARCHIVE',
            'SOFT_DELETE',
            'INACTIVATE',
            'revoke',
        ]);

        if (readActions.has(action)) {
            return {
                label: 'Consulta/saída',
                sectionTitle: 'Dados registrados',
                mode: 'values',
                values: auditHasObjectValues(event.new_values) ? event.new_values : event.old_values,
                emptyText: 'Este evento registra uma visualização, impressão, consulta ou exportação. Não houve alteração de cadastro.',
            };
        }

        if (createActions.has(action)) {
            return {
                label: 'Criação',
                sectionTitle: 'Dados criados',
                mode: 'values',
                values: auditHasObjectValues(event.new_values) ? event.new_values : event.old_values,
                emptyText: 'Este evento registra uma criação, mas não há dados simplificados disponíveis para exibição.',
            };
        }

        if (changeActions.has(action) || hasChanges) {
            return {
                label: 'Alteração',
                sectionTitle: 'Alterações registradas',
                mode: 'changes',
                emptyText: 'Este evento indica alteração, mas não há diferença campo a campo disponível para exibição simplificada.',
            };
        }

        if (removeActions.has(action)) {
            return {
                label: 'Remoção/arquivamento',
                sectionTitle: 'Registro removido ou arquivado',
                mode: 'values',
                values: auditHasObjectValues(event.old_values) ? event.old_values : event.new_values,
                emptyText: 'Este evento registra remoção, arquivamento ou inativação. Não houve novos valores para comparar.',
            };
        }

        return {
            label: 'Execução',
            sectionTitle: 'Dados da execução',
            mode: 'values',
            values: auditHasObjectValues(event.new_values) ? event.new_values : event.old_values,
            emptyText: 'Este evento registra uma ação executada pelo sistema. Não houve alteração direta de cadastro para comparar.',
        };
    }

    function auditRenderChanges(event) {
        const nature = auditActionNature(event);
        const body = document.getElementById('auditChangesBody');
        const head = document.getElementById('auditChangesHeadRow');
        document.getElementById('auditDetailsSectionTitle').textContent = nature.sectionTitle;

        if (nature.mode === 'changes') {
            const rows = auditChangeRows(event.old_values, event.new_values);
            head.innerHTML = '<th>Campo</th><th>Antes</th><th>Depois</th>';
            if (!rows.length) {
                body.innerHTML = `<tr><td colspan="3" class="text-secondary">${auditEscape(nature.emptyText)}</td></tr>`;
                return;
            }

            body.innerHTML = rows.map((row) => `
                <tr>
                    <td class="fw-semibold">${auditEscape(row.field)}</td>
                    <td>${auditEscape(row.before)}</td>
                    <td>${auditEscape(row.after)}</td>
                </tr>
            `).join('');
            return;
        }

        const rows = auditObjectRows(nature.values);
        head.innerHTML = '<th>Informação</th><th colspan="2">Valor registrado</th>';
        if (!rows.length) {
            body.innerHTML = `<tr><td colspan="3" class="text-secondary">${auditEscape(nature.emptyText)}</td></tr>`;
            return;
        }

        body.innerHTML = rows.map((row) => `
            <tr>
                <td class="fw-semibold">${auditEscape(row.field)}</td>
                <td colspan="2">${auditEscape(row.value)}</td>
            </tr>
        `).join('');
    }

    function auditOpenDetails(index) {
        const event = auditState.rows[index];
        if (!event) {
            return;
        }

        const entity = auditEntityLabel(event.entity_type) || event.entity_label;
        const action = auditActionLabel(event.evento) || event.action_label;
        const actionDescription = auditActionInfo(event.evento).description;
        const entityDescription = auditEntityInfo(event.entity_type).description;
        const nature = auditActionNature(event);
        const technicalReference = event.entity_id ? ` · referência técnica: ${event.entity_type || 'registro'} #${event.entity_id}` : '';
        document.getElementById('auditDetailsContext').textContent =
            `${action} em ${entity} por ${event.usuario || '-'}${technicalReference}`;
        document.getElementById('auditDetailsSummaryTitle').textContent = `${action} em ${entity}`;
        document.getElementById('auditDetailsSummaryText').textContent =
            `Tipo: ${nature.label}. ${actionDescription} Área afetada: ${entityDescription} Evento registrado em ${auditFormatDate(event.quando)} por ${event.usuario || 'usuário não identificado'}.`;
        auditRenderChanges(event);
        document.getElementById('auditOldValues').textContent = auditJson(event.old_values);
        document.getElementById('auditNewValues').textContent = auditJson(event.new_values);
        auditDetailsModal.show();
    }

    function auditLoad() {
        auditTableBody.innerHTML = '<tr><td colspan="6" class="text-secondary text-center py-4">Carregando...</td></tr>';
        fetch(`/api/audit/?${auditQueryParams().toString()}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    auditToast(payload.message || 'Não foi possível carregar auditoria.');
                    auditState.rows = [];
                    auditRender();
                    return;
                }

                auditFillOptions(payload.data.filters || {});
                auditState.rows = payload.data.rows || [];
                auditState.pagination = payload.data.pagination || auditState.pagination;
                auditRender();
            })
            .catch(() => {
                auditState.rows = [];
                auditRender();
                auditToast('Erro de rede ao carregar auditoria.');
            });
    }

    auditForm.addEventListener('submit', (event) => {
        event.preventDefault();
        auditState.page = 1;
        auditLoad();
    });

    document.getElementById('auditClearBtn').addEventListener('click', () => {
        auditForm.reset();
        auditState.page = 1;
        auditLoad();
    });

    document.getElementById('auditExportBtn').addEventListener('click', () => {
        const params = auditQueryParams();
        params.delete('page');
        params.delete('per_page');
        window.open(`/api/audit/export/?${params.toString()}`, '_blank', 'noopener');
    });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.audit-help-icon[data-bs-toggle="tooltip"]').forEach((el) => bootstrap.Tooltip.getOrCreateInstance(el));
        auditTablePager = window.SindGTablePager?.init(auditTable, {
            serverSide: true,
            onPageChange: (state) => {
                auditState.page = state.page;
                auditState.perPage = state.pageSize;
                auditLoad();
            },
        }) || auditTablePager;
        auditLoad();
    });
</script>
