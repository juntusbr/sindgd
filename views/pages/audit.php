<?php

declare(strict_types=1);
?>
<style>
    .audit-server-pager {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: .75rem 1rem;
        border-top: 1px solid var(--tblr-border-color, #dadfe5);
        background: var(--tblr-bg-surface, #fff);
    }

    .audit-server-pager .form-select {
        width: auto;
        min-width: 5rem;
    }

    .audit-server-pager-info {
        color: var(--tblr-secondary, #667085);
        font-size: .875rem;
    }

    .audit-server-pager-controls {
        display: flex;
        align-items: center;
        gap: .5rem;
    }

    .audit-server-pager-controls .pagination {
        margin: 0;
    }

    @media (max-width: 576px) {
        .audit-server-pager {
            align-items: flex-start;
        }

        .audit-server-pager-controls {
            width: 100%;
            justify-content: space-between;
        }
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
                        <label class="form-label" for="audit_action">Ação</label>
                        <select class="form-select" id="audit_action" name="action">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3 col-xl-2">
                        <label class="form-label" for="audit_entity">Entidade</label>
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
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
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
            <div class="audit-server-pager">
                <div class="d-flex align-items-center gap-2">
                    <span class="text-muted small">Mostrar</span>
                    <select class="form-select form-select-sm" id="auditPageSize">
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50" selected>50</option>
                        <option value="100">100</option>
                    </select>
                    <span class="text-muted small">registros</span>
                </div>
                <div class="audit-server-pager-controls">
                    <div class="audit-server-pager-info" id="auditPageInfo">-</div>
                    <ul class="pagination pagination-sm" id="auditPages"></ul>
                </div>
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
                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <div class="fw-semibold mb-2">Antes</div>
                        <pre class="border rounded p-3 bg-body-tertiary small text-wrap" id="auditOldValues">-</pre>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="fw-semibold mb-2">Depois</div>
                        <pre class="border rounded p-3 bg-body-tertiary small text-wrap" id="auditNewValues">-</pre>
                    </div>
                </div>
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
    const auditSummary = document.getElementById('auditSummary');
    const auditPageInfo = document.getElementById('auditPageInfo');
    const auditPageSize = document.getElementById('auditPageSize');
    const auditPages = document.getElementById('auditPages');
    const auditDetailsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('auditDetailsModal'));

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

    function auditEntityLabel(entity) {
        const labels = {
            companies: 'Contribuintes',
            accountants: 'Escritórios',
            boletos: 'Boletos',
            billing_batches: 'Lotes de boletos',
            users: 'Usuários',
            tenants: 'Sindicatos',
            tenant_profile: 'Perfil do sindicato',
            tenant_boleto_settings: 'Textos do boleto',
            tenant_smtp_settings: 'Configuração SMTP',
            tenant_boleto_email_settings: 'Destinatários de boletos',
            tenant_mailing_settings: 'Destinatários de mala direta',
            contribution_types: 'Tipos de contribuição',
            contribution_rates: 'Tabelas CCT',
            cities: 'Cidades/base',
            activities: 'CNAEs',
            regimes: 'Regimes',
            company_sizes: 'Portes',
            banks: 'Bancos',
            bank_branches: 'Agências',
            bank_accounts: 'Contas bancárias',
            bank_api_credentials: 'Credenciais bancárias',
            reports: 'Relatórios',
            mailing: 'Mala direta',
            holidays: 'Feriados',
            repis_authorizations: 'Autorizações REPIS',
            audit_logs: 'Auditoria',
        };

        return labels[entity] || String(entity || 'Registro').replace(/_/g, ' ');
    }

    function auditActionLabel(action) {
        const labels = {
            LOGIN: 'Login realizado',
            CREATE: 'Cadastro criado',
            UPDATE: 'Cadastro atualizado',
            DELETE: 'Registro excluído',
            STATUS: 'Status alterado',
            STATUS_CHANGE: 'Status alterado',
            BLOCK: 'Usuário bloqueado',
            RESET_PASSWORD: 'Senha redefinida',
            UPDATE_GENERAL: 'Dados gerais atualizados',
            UPDATE_PERMISSIONS: 'Permissões atualizadas',
            UPLOAD_LOGO: 'Logo atualizada',
            GENERATE: 'Boletos gerados',
            PAYMENT_MANUAL: 'Baixa manual registrada',
            STATUS_CHANGE_BATCH_CANCEL: 'Cancelamento em lote',
            SECOND_COPY_PRINT: 'Boleto impresso',
            BOLETO_BATCH_PRINT: 'Impressão em lote',
            BOLETO_EMAIL_SENT: 'Boleto enviado por e-mail',
            BOLETO_EMAIL_BATCH: 'Lote de e-mails de boletos',
            REPORT_EXPORT: 'Relatório exportado',
            REPORT_PRINT: 'Relatório impresso',
            MAILING_EXPORT: 'Mala direta exportada',
            MAILING_LABELS_PRINT: 'Etiquetas impressas',
            CCT_OLDER_VERSIONS_DEACTIVATED: 'Versões CCT anteriores inativadas',
            CSV_IMPORT: 'Importação CSV aplicada',
            VALIDATE: 'Validação executada',
            VALIDATE_BATCH: 'Validação em lote executada',
            OVERRIDE: 'Decisão manual registrada',
            SMTP_TEST: 'Teste SMTP executado',
            AUDIT_EXPORT: 'Auditoria exportada',
            IMPERSONATE_START: 'Modo suporte iniciado',
            IMPERSONATE_STOP: 'Modo suporte encerrado',
            SECURITY_DENIED: 'Ação bloqueada por segurança',
        };

        return labels[action] || String(action || 'Ação registrada').replace(/_/g, ' ').toLowerCase();
    }

    function auditVisiblePages(current, totalPages) {
        if (totalPages <= 5) {
            return Array.from({length: totalPages}, (_, index) => index + 1);
        }

        return Array.from(new Set([1, totalPages, current - 1, current, current + 1]))
            .filter((page) => page >= 1 && page <= totalPages)
            .sort((a, b) => a - b);
    }

    function auditPageItem(label, page, current, disabled, ariaLabel) {
        return `
            <li class="page-item${disabled ? ' disabled' : ''}${page === current && !disabled ? ' active' : ''}">
                <button class="page-link" type="button" data-audit-page="${page}"${disabled ? ' tabindex="-1" disabled' : ''} aria-label="${auditEscape(ariaLabel || label)}">${auditEscape(label)}</button>
            </li>
        `;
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

        (filters.actions || []).forEach((action) => {
            actionSelect.insertAdjacentHTML('beforeend', `<option value="${auditEscape(action)}">${auditEscape(auditActionLabel(action))}</option>`);
        });

        (filters.entities || []).forEach((entity) => {
            entitySelect.insertAdjacentHTML('beforeend', `<option value="${auditEscape(entity)}">${auditEscape(auditEntityLabel(entity))}</option>`);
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
        const from = total === 0 ? 0 : ((page - 1) * perPage) + 1;
        const to = Math.min(total, page * perPage);
        const totalPages = Math.max(1, Math.ceil(total / perPage));

        auditSummary.textContent = total === 1 ? '1 evento encontrado.' : `${total} eventos encontrados.`;
        auditPageInfo.textContent = total > 0 ? `Mostrando ${from} a ${to} de ${total} eventos` : 'Nenhum evento para os filtros atuais';
        auditPageSize.value = String(perPage);

        const pageItems = [];
        let previousPage = 0;
        auditVisiblePages(page, totalPages).forEach((visiblePage) => {
            if (previousPage && visiblePage - previousPage > 1) {
                pageItems.push('<li class="page-item disabled"><span class="page-link">...</span></li>');
            }
            pageItems.push(auditPageItem(String(visiblePage), visiblePage, page, false, `Página ${visiblePage}`));
            previousPage = visiblePage;
        });

        auditPages.innerHTML = [
            auditPageItem('‹', page - 1, page, page <= 1, 'Página anterior'),
            ...pageItems,
            auditPageItem('›', page + 1, page, page >= totalPages, 'Próxima página'),
        ].join('');

        if (rows.length === 0) {
            auditTableBody.innerHTML = '<tr><td colspan="6" class="text-secondary text-center py-4">Nenhum evento encontrado.</td></tr>';
            return;
        }

        auditTableBody.innerHTML = rows.map((event, index) => {
            const suporte = event.suporte_usuario || (Number(event.impersonated_by || 0) > 0 ? 'Sim' : 'Não');
            const entity = event.entity_label || auditEntityLabel(event.entity_type);
            const action = event.action_label || auditActionLabel(event.evento);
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
    }

    function auditOpenDetails(index) {
        const event = auditState.rows[index];
        if (!event) {
            return;
        }

        const entity = event.entity_label || auditEntityLabel(event.entity_type);
        const action = event.action_label || auditActionLabel(event.evento);
        const technicalReference = event.entity_id ? ` · referência técnica: ${event.entity_type || 'registro'} #${event.entity_id}` : '';
        document.getElementById('auditDetailsContext').textContent =
            `${action} em ${entity} por ${event.usuario || '-'}${technicalReference}`;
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

    auditPageSize.addEventListener('change', () => {
        auditState.perPage = Number(auditPageSize.value) || 50;
        auditState.page = 1;
        auditLoad();
    });

    auditPages.addEventListener('click', (event) => {
        const button = event.target.closest('[data-audit-page]');
        if (!button || button.disabled) {
            return;
        }

        auditState.page = Number(button.dataset.auditPage) || 1;
        auditLoad();
    });

    auditLoad();
</script>
