<?php

declare(strict_types=1);

$tenantId = (int) ($tenant['id'] ?? 0);
$canResetTenantUserPassword = (bool) ($can_reset_tenant_user_password ?? false);
?>
<style>
    .tenant-permissions-category {
        border: 1px solid rgba(98, 105, 118, .16);
        border-radius: 8px;
        overflow: hidden;
        background: var(--tblr-bg-surface, #fff);
    }

    .tenant-permissions-category + .tenant-permissions-category {
        margin-top: .75rem;
    }

    .tenant-permissions-category-header {
        width: 100%;
        border: 0;
        background: var(--tblr-bg-surface-secondary, #f6f8fb);
        color: var(--tblr-body-color, #182433);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        padding: .75rem 1rem;
        text-align: left;
    }

    .tenant-permissions-category-header .tenant-permissions-chevron {
        transition: transform .15s ease;
    }

    .tenant-permissions-category-header[aria-expanded="true"] .tenant-permissions-chevron {
        transform: rotate(90deg);
    }

    .tenant-permissions-category-body {
        padding: .75rem;
    }

    .tenant-permissions-grid .form-check {
        border: 1px solid rgba(98, 105, 118, .16);
        border-radius: 6px;
        height: 100%;
        margin: 0;
        padding: .5rem .5rem .5rem 2rem;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">SHZ Master</div>
                <h2 class="page-title">Sindicato: <span id="tenantPageTitle"><?= htmlspecialchars((string) ($tenant['name'] ?? '')) ?></span></h2>
            </div>
            <div class="col-auto ms-auto d-flex gap-2">
                <button class="btn btn-primary js-quick-action" data-action="impersonate">Acessar em modo suporte</button>
                <button class="btn btn-outline-warning js-quick-action" data-action="reset_admin_password">Resetar Senha de Admin</button>
                <button class="btn btn-outline-danger js-quick-action" data-action="suspend">Suspender Sindicato</button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card master-card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist">
                    <li class="nav-item" role="presentation"><a href="#tabs-geral" class="nav-link active" data-bs-toggle="tab">Geral</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-usuarios" class="nav-link" data-bs-toggle="tab">Usuários</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-limites" class="nav-link" data-bs-toggle="tab">Limites & Módulos</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-exibicao" class="nav-link" data-bs-toggle="tab">Exibição</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-integracoes" class="nav-link" data-bs-toggle="tab">Integrações</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-portal-publico" class="nav-link" data-bs-toggle="tab">Portal Público</a></li>
                    <li class="nav-item" role="presentation"><a href="#tabs-auditoria" class="nav-link" data-bs-toggle="tab">Auditoria</a></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <div class="tab-pane active show" id="tabs-geral">
                        <form id="generalForm" class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="general_name">Nome do sindicato</label>
                                <input class="form-control" id="general_name" name="name" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="general_cnpj">CNPJ</label>
                                <input class="form-control" id="general_cnpj" name="cnpj" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="general_subdominio">Subdomínio</label>
                                <input class="form-control" id="general_subdominio" name="subdominio" required>
                                <div class="form-hint">Usado para identificar o acesso do sindicato no ambiente.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="general_status">Status</label>
                                <select class="form-select" id="general_status" name="status">
                                    <option value="1">Ativo</option>
                                    <option value="0">Suspenso</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="general_subscription_expires_at">Validade contratual</label>
                                <input class="form-control" id="general_subscription_expires_at" name="subscription_expires_at" type="datetime-local">
                                <div class="form-hint">Em branco = vitalício/sem vencimento comercial.</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Data de Contrato</div>
                                <div class="h3 mb-0" data-geral="data_contrato">-</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Resumo do Status</div>
                                <div class="h3 mb-0" data-geral="status_label">-</div>
                            </div>
                            <div class="col-md-4">
                                <div class="subheader">Resumo da Assinatura</div>
                                <div class="h3 mb-0" data-geral="subscription_expires_at">-</div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary" id="saveGeneralButton">Salvar Dados Gerais</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane" id="tabs-usuarios">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <div class="subheader mb-1">Usuários do sindicato</div>
                                <div class="text-secondary">Crie operadores, promova administradores e ajuste permissões finas do tenant.</div>
                            </div>
                            <button class="btn btn-primary" type="button" id="newTenantUserButton">+ Novo usuário</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th class="w-1">Ações</th>
                                </tr>
                                </thead>
                                <tbody id="tenantUsersBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="tab-pane" id="tabs-limites">
                        <form id="limitsForm" class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="max_users">Limite de usuários</label>
                                <input id="max_users" name="max_users" type="number" min="1" class="form-control" placeholder="Ilimitado">
                                <div class="form-hint">Deixe em branco para permitir usuários ilimitados.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="max_companies">Máx. Contribuintes</label>
                                <input id="max_companies" name="max_companies" type="number" min="1" class="form-control" placeholder="Ilimitado">
                                <div class="form-hint">Deixe em branco para permitir contribuintes ilimitados.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="subscription_expires_at">Validade contratual</label>
                                <input id="subscription_expires_at" name="subscription_expires_at" type="datetime-local" class="form-control">
                                <div class="form-hint">Deixe em branco para acesso vitalício/sem vencimento comercial.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="invitation_ttl_days">Prazo do convite (dias)</label>
                                <input id="invitation_ttl_days" name="invitation_ttl_days" type="number" min="1" max="30" class="form-control" placeholder="7">
                                <div class="form-hint">Validade de novos convites e reenvios. Redefinições de contas já ativadas continuam válidas por 30 minutos.</div>
                            </div>
                            <div class="col-12">
                                <div class="form-label">Módulos (features)</div>
                                <div class="alert alert-info py-2 mb-2">
                                    <div class="fw-semibold">Dependências entre módulos</div>
                                    <div class="small">Cadastros Base agrupa municípios/base, CNAEs e tipos de contribuição. Módulos dependentes não podem ser salvos sem a base necessária.</div>
                                </div>
                                <div class="d-flex flex-wrap gap-2" id="featuresCheckboxes"></div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary" id="saveLimitsButton">Salvar Configurações</button>
                            </div>
                        </form>
                    </div>

                    <div class="tab-pane" id="tabs-integracoes">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
                            <div>
                                <div class="subheader mb-1">Tokens técnicos</div>
                                <div class="text-secondary">Integrações read-only autorizadas pela SHZ para consultar dados mínimos do sindicato.</div>
                            </div>
                            <button class="btn btn-primary" type="button" id="newIntegrationTokenButton">+ Novo token</button>
                        </div>
                        <div class="alert alert-info py-2">
                            <div class="fw-semibold">Sistema de Certificados</div>
                            <div class="small">Use escopo <code>certificates.read</code>. O token é exibido apenas uma vez e deve ser armazenado no sistema externo, nunca no navegador do operador.</div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Escopo</th>
                                    <th>Status</th>
                                    <th>Prefixo</th>
                                    <th>Expiração</th>
                                    <th>Último uso</th>
                                    <th>Uso atual</th>
                                    <th class="w-1">Ações</th>
                                </tr>
                                </thead>
                                <tbody id="integrationTokensBody"></tbody>
                            </table>
                        </div>

                        <div class="mt-4">
                            <div class="subheader mb-2">Histórico de chamadas</div>
                            <div class="table-responsive">
                                <table class="table table-vcenter" id="integrationLogsTable" data-sindg-paginated data-page-size="25">
                                    <thead>
                                    <tr>
                                        <th>Data/Hora</th>
                                        <th>Token</th>
                                        <th>Endpoint</th>
                                        <th>Status</th>
                                        <th>IP</th>
                                        <th>Itens</th>
                                        <th>Duração (ms)</th>
                                    </tr>
                                    </thead>
                                    <tbody id="integrationLogsBody"></tbody>
                                </table>
                            </div>
                        </div>

                        <div class="mt-4">
                            <div class="subheader mb-1">Sistema de Certificados — credencial de saída</div>
                            <div class="text-secondary mb-2">Sentido oposto ao card acima: token que ESTE sindicato usa para autenticar as chamadas que o SindG faz para o sistema de Certificados dele. O próprio tenant configura isso em Configurações &gt; Integrações — este card espelha a mesma credencial, para o suporte configurar quando o tenant não souber fazer sozinho.</div>
                            <div class="card">
                                <div class="card-body">
                                    <div id="shzSindgCertAlert" class="alert d-none mb-3" role="alert"></div>
                                    <div id="shzSindgCertStatusRow" class="d-flex align-items-center gap-2 mb-3 text-muted">
                                        <div class="spinner-border spinner-border-sm" role="status"></div>
                                        Carregando status...
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-12 col-md-8">
                                            <label class="form-label required">URL da instalação</label>
                                            <input type="url" class="form-control" id="shzSindgCertBaseUrl" placeholder="https://certificados.exemplo.org.br">
                                            <div class="form-hint">Endereço base do sistema de certificados deste sindicato, sem barra final.</div>
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <label class="form-label" id="shzSindgCertTokenLabel">Token</label>
                                            <input type="password" class="form-control" id="shzSindgCertToken" autocomplete="new-password" placeholder="Gerado no sistema de certificados">
                                            <div class="form-hint d-none" id="shzSindgCertTokenHint">Deixe em branco para manter o token atual.</div>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="shzSindgCertSyncDataConvencao">
                                                <span class="form-check-label">Sincronizar data da convenção (CCT)</span>
                                            </label>
                                            <div class="form-hint">Além do exercício, também envia a data da assembleia/CCT (`decision_date`) para o sistema de certificados.</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer d-flex justify-content-end gap-2">
                                    <button type="button" class="btn btn-outline-danger d-none" id="shzSindgCertRemoveBtn">Remover</button>
                                    <button type="button" class="btn btn-primary" id="shzSindgCertSaveBtn">Salvar</button>
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="tab-pane" id="tabs-exibicao">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                            <div>
                                <div class="subheader mb-1">Preferências de interface</div>
                                <div class="text-secondary">Ajustes visuais por sindicato, controlados pela SHZ.</div>
                            </div>
                            <button class="btn btn-primary" type="button" id="saveUiPreferencesButton">Salvar Exibição</button>
                        </div>
                        <div class="border rounded p-3">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="uiReportsShowIndicators">
                                        <span class="form-check-label">Relatórios: exibir KPIs gerais</span>
                                    </label>
                                    <div class="form-hint">Controla apenas Emitidos, Pagos, Previsto, Recebido, Em aberto, Vencido, Inadimplência e Cancelados. O resumo de Contribuições pagas continua aparecendo quando aplicável.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" id="uiRegimeNormalAutoSelect">
                                        <span class="form-check-label">Contribuintes: auto-selecionar Regime Normal</span>
                                    </label>
                                    <div class="form-hint">Quando a consulta de CNPJ confirmar que a empresa não é optante pelo Simples, seleciona automaticamente o regime "Normal". Útil quando o sindicato trabalha apenas com Simples e Normal.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane" id="tabs-portal-publico">
                        <div class="d-flex align-items-start justify-content-between gap-2 mb-3">
                            <div>
                                <div class="subheader mb-1">Portal público de boletos</div>
                                <div class="text-secondary">Consulta pública por CNPJ, com publicação de tipos controlada pela SHZ.</div>
                            </div>
                            <button class="btn btn-primary" type="button" id="savePublicBoletoPortalButton">Salvar Portal</button>
                        </div>
                        <div class="alert alert-warning py-2">
                            <div class="fw-semibold">Publicação controlada pela SHZ</div>
                            <div class="small">Tipos não marcados não aparecem no portal. Para o Sincomércio Araraquara, publique Patronal e mantenha Sindical/SITCS oculto até liberação operacional.</div>
                        </div>
                        <div class="row g-3 align-items-end mb-3">
                            <div class="col-md-3">
                                <label class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="publicPortalEnabled">
                                    <span class="form-check-label">Portal habilitado</span>
                                </label>
                                <div class="form-hint">Sem habilitar, a página pública não exibe cobranças.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="publicPortalAntiBotProvider">Proteção anti-bot</label>
                                <select class="form-select" id="publicPortalAntiBotProvider">
                                    <option value="global">Usar padrão global SHZ</option>
                                    <option value="none">Nenhum</option>
                                    <option value="simple">Captcha simples</option>
                                </select>
                                <div class="form-hint">Providers externos aparecem depois de cadastrados no SHZ Master.</div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="publicPortalPrivacyLinkEnabled">
                                    <span class="form-check-label">Exibir Privacidade/LGPD</span>
                                </label>
                                <div class="form-hint">Mantenha desligado até aprovação jurídica.</div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-label">Link público</div>
                                <div class="d-flex flex-column gap-2">
                                    <a href="#" target="_blank" rel="noopener" id="publicPortalLink" class="text-break">-</a>
                                    <button class="btn btn-sm btn-outline-primary" type="button" id="copyPublicPortalLinkButton">Copiar link</button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="publicPortalCurrentExerciseYear">Exercício vigente</label>
                                <input class="form-control" id="publicPortalCurrentExerciseYear" type="number" inputmode="numeric" min="1990" max="2100" step="1" placeholder="Ex.: 2026">
                                <div class="form-hint">Preenchido, o portal lista somente este ano. Em branco, mantém todos os exercícios.</div>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th class="w-1">Publicar</th>
                                    <th>Tipo de contribuição</th>
                                    <th>Exibição pública</th>
                                    <th>Cobranças elegíveis</th>
                                </tr>
                                </thead>
                                <tbody id="publicPortalTypesBody"></tbody>
                            </table>
                        </div>
                        <div class="card mt-3">
                            <div class="card-header">
                                <div>
                                    <h3 class="card-title mb-0">Uso do portal</h3>
                                    <div class="card-subtitle">Consultas por CNPJ no link público (documento mascarado).</div>
                                </div>
                                <div class="card-options d-flex flex-wrap gap-2 align-items-center">
                                    <select class="form-select form-select-sm w-auto" id="shzPublicPortalUsageDays" aria-label="Período">
                                        <option value="7">Últimos 7 dias</option>
                                        <option value="30" selected>Últimos 30 dias</option>
                                        <option value="90">Últimos 90 dias</option>
                                    </select>
                                    <button class="btn btn-sm btn-outline-primary" type="button" id="refreshShzPublicPortalUsageButton">Atualizar</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="text-secondary small" id="shzPublicPortalUsageLoading">Abra esta aba ou clique em Atualizar.</div>
                                <div id="shzPublicPortalUsageContent" class="d-none">
                                    <div class="row g-3 mb-3">
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">Consultas</div>
                                            <div class="h2 mb-0" id="shzPublicPortalUsageTotal">0</div>
                                        </div>
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">CNPJs distintos</div>
                                            <div class="h2 mb-0" id="shzPublicPortalUsageDistinct">0</div>
                                        </div>
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">Com cobrança</div>
                                            <div class="h2 mb-0 text-green" id="shzPublicPortalUsageWithCharges">0</div>
                                        </div>
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">Sem cobrança</div>
                                            <div class="h2 mb-0" id="shzPublicPortalUsageWithoutCharges">0</div>
                                        </div>
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">Não cadastrado</div>
                                            <div class="h2 mb-0" id="shzPublicPortalUsageNotFound">0</div>
                                        </div>
                                        <div class="col-6 col-md-4 col-lg-2">
                                            <div class="subheader">Outros</div>
                                            <div class="h2 mb-0 text-muted" id="shzPublicPortalUsageOther">0</div>
                                        </div>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-vcenter mb-0">
                                            <thead>
                                            <tr>
                                                <th>Data/hora</th>
                                                <th>CNPJ</th>
                                                <th>Resultado</th>
                                                <th class="text-end">Cobranças</th>
                                            </tr>
                                            </thead>
                                            <tbody id="shzPublicPortalUsageRecentRows"></tbody>
                                        </table>
                                    </div>
                                    <div class="form-hint mt-2" id="shzPublicPortalUsageEmptyHint"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane" id="tabs-auditoria">
                        <div class="table-responsive">
                            <table class="table table-vcenter">
                                <thead>
                                <tr>
                                    <th>Evento</th>
                                    <th>Usuário</th>
                                    <th>Data/Hora</th>
                                </tr>
                                </thead>
                                <tbody id="tenantAuditBody"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="integrationTokenModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="integrationTokenForm">
            <div class="modal-header">
                <h5 class="modal-title">Novo token técnico</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="integrationTokenName">Nome</label>
                    <input class="form-control" id="integrationTokenName" value="Sistema de Certificados" maxlength="120" required>
                    <div class="form-hint">Identificação operacional para auditoria e rotação futura.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="integrationTokenExpiresAt">Expiração opcional</label>
                    <input class="form-control" id="integrationTokenExpiresAt" type="datetime-local">
                    <div class="form-hint">Em branco = token sem vencimento automático. Ainda pode ser revogado a qualquer momento.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="integrationTokenRateLimit">Limite de requisições por minuto</label>
                    <input class="form-control" id="integrationTokenRateLimit" type="number" min="1" placeholder="Padrão: 30">
                    <div class="form-hint">Use apenas quando o integrador precisar de limite diferente. Em branco usa o padrão seguro de 30 req/min.</div>
                </div>
                <div class="alert alert-warning mb-0">
                    O token completo será exibido apenas uma vez após salvar.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveIntegrationTokenButton">Criar token</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="integrationTokenRevealModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Token técnico gerado</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary">Copie agora e salve no sistema externo de certificados. Depois que este modal fechar, o SindG não exibirá o token novamente.</p>
                <div class="input-group">
                    <input class="form-control font-monospace" id="integrationTokenRevealField" readonly>
                    <button class="btn btn-outline-primary" type="button" id="copyIntegrationTokenButton">Copiar</button>
                </div>
                <div class="form-hint mt-2">Escopo: <code id="integrationTokenRevealScope">certificates.read</code>. Use no header <code>Authorization: Bearer {token}</code>.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Concluído</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="integrationTokenConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Revogar token?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary mb-0">A integração externa deixará de consultar o SindG imediatamente. Esta ação não apaga o histórico de auditoria.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="confirmRevokeIntegrationTokenButton">Revogar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserPermissionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form class="modal-content" id="tenantUserPermissionsForm">
            <div class="modal-header">
                <h5 class="modal-title">Editar Permissões do Usuário</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="permissionEditorUserId" value="">
                <div class="text-secondary mb-3" id="permissionEditorUserInfo">-</div>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="text-secondary small" id="permissionEditorSummary">Permissões gerenciáveis para este usuário.</div>
                    <div class="btn-list">
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="expandPermissionGroupsButton">Expandir tudo</button>
                        <button class="btn btn-sm btn-outline-secondary" type="button" id="collapsePermissionGroupsButton">Recolher tudo</button>
                    </div>
                </div>
                <div id="tenantUserPermissionsCheckboxes"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveTenantUserPermissionsButton">Salvar Permissões</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="tenantUserForm">
            <div class="modal-header">
                <h5 class="modal-title" id="tenantUserModalTitle">Novo usuário do sindicato</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="tenantUserId" value="">
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label" for="tenantUserName">Nome</label>
                        <input class="form-control" id="tenantUserName" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="tenantUserEmail">E-mail</label>
                        <input class="form-control" id="tenantUserEmail" type="email" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label" for="tenantUserRole">Perfil</label>
                        <select class="form-select" id="tenantUserRole">
                            <option value="operador_sindicato">Operador Sindicato</option>
                            <option value="admin_sindicato">Admin Sindicato</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="tenantUserStatus">Status</label>
                        <select class="form-select" id="tenantUserStatus">
                            <option value="1">Ativo</option>
                            <option value="0">Inativo</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-hint">Ao criar, o titular recebe um convite de uso único para definir a própria senha.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveTenantUserButton">Salvar usuário</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserResetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="tenantUserResetForm">
            <div class="modal-header">
                <h5 class="modal-title" id="tenantUserResetTitle">Confirmar redefinição de credencial</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2" id="tenantUserResetTarget"></p>
                <div class="alert alert-warning mb-3" id="tenantUserResetImpact"></div>
                <div class="alert alert-info mb-0">
                    Esta é uma operação sensível. Se sua autenticação completa tiver mais de 15 minutos,
                    o sistema pedirá sua senha e o código de segundo fator. Essa confirmação não reduz nem encerra
                    as 6 horas do login normal.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-warning" id="tenantUserResetSubmit">Confirmar e enviar</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="tenantUserPasswordModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Senha Temporária Gerada</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary mb-2">Esta senha é exibida apenas uma vez.</p>
                <input id="tenantGeneratedPasswordField" class="form-control" readonly>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Ok</button>
            </div>
        </div>
    </div>
</div>

<script>
    const tenantId = <?= $tenantId ?>;
    const canResetTenantUserPassword = <?= $canResetTenantUserPassword ? 'true' : 'false' ?>;
    const availableFeatures = [
        {slug: 'empresas', label: 'Contribuintes'},
        {slug: 'escritorios', label: 'Escritórios'},
        {slug: 'master_data', label: 'Cadastros Base'},
        {slug: 'mailing', label: 'Mala Direta'},
        {slug: 'arrecadacao', label: 'Arrecadação'},
        {slug: 'relatorios', label: 'Relatórios'},
        {slug: 'cct', label: 'CCT e Tabelas'},
        {slug: 'repis', label: 'REPIS'},
        {slug: 'boletos', label: 'Boletos'},
        {slug: 'documents', label: 'Documentos/Certificados'},
        {slug: 'audit', label: 'Auditoria'}
    ];
    const featureLabels = Object.fromEntries(availableFeatures.map((feature) => [feature.slug, feature.label]));
    const featureDependencies = {
        empresas: ['master_data'],
        escritorios: ['master_data'],
        mailing: ['empresas', 'master_data'],
        arrecadacao: ['boletos'],
        boletos: ['cct', 'master_data'],
        cct: ['master_data'],
        repis: ['empresas', 'master_data'],
        documents: ['empresas', 'master_data'],
    };
    const tenantUserPermissionsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserPermissionsModal'));
    const tenantUserModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserModal'));
    const tenantUserResetModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserResetModal'));
    const tenantUserPasswordModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('tenantUserPasswordModal'));
    const tenantGeneratedPasswordField = document.getElementById('tenantGeneratedPasswordField');
    const integrationTokenModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('integrationTokenModal'));
    const integrationTokenRevealModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('integrationTokenRevealModal'));
    const integrationTokenConfirmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('integrationTokenConfirmModal'));
    let tenantUsers = [];
    let tenantUserResetTarget = null;
    let integrationTokenToRevoke = 0;

    document.getElementById('tenantUserPasswordModal').addEventListener('hidden.bs.modal', () => {
        tenantGeneratedPasswordField.value = '';
    });

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function roleLabel(role) {
        if (role === 'admin_sindicato') return 'Admin Sindicato';
        if (role === 'operador_sindicato') return 'Operador Sindicato';
        return role || '-';
    }

    function formatDateLabel(value) {
        if (!value) return '-';
        return new Date(value).toLocaleString('pt-BR');
    }

    function toInputDateTime(value) {
        if (!value) return '';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        const yyyy = date.getFullYear();
        const mm = String(date.getMonth() + 1).padStart(2, '0');
        const dd = String(date.getDate()).padStart(2, '0');
        const hh = String(date.getHours()).padStart(2, '0');
        const ii = String(date.getMinutes()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}T${hh}:${ii}`;
    }

    function loadGeneral() {
        fetch(`/admin/shz/api/sindicato/geral/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const data = payload.data || {};
                document.getElementById('tenantPageTitle').textContent = data.name || '-';
                document.getElementById('general_name').value = data.name || '';
                document.getElementById('general_cnpj').value = data.cnpj || '';
                document.getElementById('general_subdominio').value = data.subdominio || '';
                document.getElementById('general_status').value = Number(data.status) === 1 ? '1' : '0';
                document.getElementById('general_subscription_expires_at').value = toInputDateTime(data.subscription_expires_at);
                document.querySelector('[data-geral="status_label"]').textContent = Number(data.status) === 1 ? 'Ativo' : 'Suspenso';
                document.querySelector('[data-geral="data_contrato"]').textContent = formatDateLabel(data.data_contrato);
                document.querySelector('[data-geral="subscription_expires_at"]').textContent = data.subscription_expires_at ? formatDateLabel(data.subscription_expires_at) : 'Vitalício';
            })
            .catch(() => showToast('Não foi possível carregar dados gerais.'));
    }

    function loadUsers() {
        fetch(`/admin/shz/api/sindicato/usuarios/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('tenantUsersBody');

                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                tenantUsers = Array.isArray(payload.data) ? payload.data : [];
                body.innerHTML = tenantUsers.map((user) => `
                    <tr>
                        <td>${escapeHtml(user.name)}</td>
                        <td>${escapeHtml(user.email)}</td>
                        <td>${escapeHtml(roleLabel(user.role))}</td>
                        <td>${user.credential_state === 'pending_invitation'
                            ? 'Convite pendente'
                            : (user.credential_state === 'expired_invitation'
                                ? 'Convite expirado'
                                : (Number(user.status) === 1 ? 'Ativo' : 'Inativo'))}</td>
                        <td>
                            <div class="sindg-actions">
                                <button class="btn btn-sm btn-icon sindg-action-btn js-tenant-user-edit" data-user-id="${user.id}" type="button" title="Editar usuário" data-bs-toggle="tooltip" aria-label="Editar usuário">✎</button>
                                ${canResetTenantUserPassword ? '<button class="btn btn-sm btn-icon sindg-action-btn js-tenant-user-reset-password" data-user-id="' + Number(user.id || 0) + '" type="button" title="' + (user.invitation_pending ? 'Reenviar convite' : 'Redefinir credencial') + '" data-bs-toggle="tooltip" aria-label="' + (user.invitation_pending ? 'Reenviar convite' : 'Redefinir credencial') + '">↻</button>' : ''}
                                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-primary js-tenant-user-edit-permissions" data-user-id="${user.id}" type="button" title="Editar permissões" data-bs-toggle="tooltip" aria-label="Editar permissões">☑</button>
                            </div>
                        </td>
                    </tr>
                `).join('');

                window.SindGAction?.refresh(body);
                bindTenantUserActions();
            })
            .catch(() => showToast('Não foi possível carregar usuários do sindicato.'));
    }

    function bindTenantUserActions() {
        document.querySelectorAll('.js-tenant-user-edit').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                const user = tenantUsers.find((item) => Number(item.id) === userId);
                if (!user) return;
                openTenantUserModal(user);
            });
        });

        document.querySelectorAll('.js-tenant-user-reset-password').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                const target = tenantUsers.find((item) => Number(item.id) === userId);

                if (!userId || !target) {
                    return;
                }

                tenantUserResetTarget = target;
                const invitation = target.credential_state === 'pending_invitation'
                    || target.credential_state === 'expired_invitation';
                document.getElementById('tenantUserResetTitle').textContent = invitation
                    ? 'Confirmar reenvio do convite'
                    : 'Confirmar redefinição de credencial';
                document.getElementById('tenantUserResetTarget').textContent = `Usuário: ${String(target.name || '')}`;
                document.getElementById('tenantUserResetImpact').textContent = invitation
                    ? 'Um novo convite será enviado e qualquer link anterior deixará de funcionar.'
                    : 'As sessões, recuperações e códigos de segundo fator atuais serão revogados. O titular receberá um link de redefinição válido por 30 minutos.'
                        + (Number(target.status) === 0 ? ' A conta continuará inativa após a redefinição.' : '');
                tenantUserResetModal.show();
            });
        });

        document.querySelectorAll('.js-tenant-user-edit-permissions').forEach((button) => {
            button.addEventListener('click', () => {
                const userId = Number(button.dataset.userId || 0);
                if (!userId) return;
                openTenantUserPermissionsEditor(userId);
            });
        });
    }

    async function executeTenantUserReset() {
        const target = tenantUserResetTarget;
        const submit = document.getElementById('tenantUserResetSubmit');
        if (!target || !Number(target.id || 0)) {
            showToast('Usuário inválido para redefinição.');
            return;
        }

        submit.classList.add('btn-loading');
        submit.disabled = true;
        try {
            const response = await fetch(`/admin/shz/api/sindicato/${tenantId}/usuarios/${Number(target.id)}/reset-password/`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({confirmed: true}),
            });
            const payload = await response.json();

            if (response.status === 428 && payload.data?.step_up_required) {
                if (!window.SindGRecentAuthentication) {
                    showToast('A confirmação segura não está disponível. Recarregue a página.');
                    return;
                }
                document.getElementById('tenantUserResetModal').addEventListener('hidden.bs.modal', () => {
                    window.SindGRecentAuthentication.request({
                        reason: `Para enviar uma nova credencial a ${String(target.name || 'este usuário')}, confirme senha e segundo fator.`,
                        onVerified: executeTenantUserReset,
                    });
                }, {once: true});
                tenantUserResetModal.hide();
                return;
            }

            if (!payload.success) {
                showToast(payload.message || 'Não foi possível redefinir a credencial.');
                return;
            }

            tenantUserResetModal.hide();
            showToast(payload.message || 'Convite seguro de redefinição enviado.');
            tenantUserResetTarget = null;
            loadUsers();
        } catch (error) {
            showToast('Não foi possível redefinir a credencial.');
        } finally {
            submit.classList.remove('btn-loading');
            submit.disabled = false;
        }
    }

    document.getElementById('tenantUserResetForm').addEventListener('submit', (event) => {
        event.preventDefault();
        executeTenantUserReset();
    });


    function openTenantUserPermissionsEditor(userId) {
        fetch(`/admin/shz/api/sindicato/usuario/permissoes/?id=${tenantId}&user_id=${userId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar permissões.');
                    return;
                }

                const data = payload.data || {};
                const selected = new Set(Array.isArray(data.selected_permissions) ? data.selected_permissions : []);
                const user = data.user || {};
                document.getElementById('permissionEditorUserId').value = String(user.id || '');
                document.getElementById('permissionEditorUserInfo').textContent = `${user.name || '-'} (${user.role || '-'})`;
                renderTenantUserPermissionGroups(data.available_permissions || [], selected);

                tenantUserPermissionsModal.show();
            })
            .catch(() => showToast('Não foi possível carregar permissões do usuário.'));
    }

    function tenantPermissionCategory(permission) {
        const slug = String(permission.slug || '');
        const name = String(permission.name || '');
        const categories = [
            {key: 'access', label: 'Acesso e painel', match: (s) => s.startsWith('panel.') || s === 'tenant.admin'},
            {key: 'users', label: 'Usuários e permissões', match: (s) => s.startsWith('users.') || s.includes('user.permissions')},
            {key: 'features', label: 'Módulos contratados', match: (s) => s.startsWith('tenant.feature.')},
            {key: 'settings', label: 'Institucional e configurações', match: (s) => s.startsWith('tenant.settings') || s.startsWith('tenant.configuracoes')},
            {key: 'base', label: 'Cadastros base', match: (s) => s.startsWith('tenant.master_data') || s.startsWith('tenant.cct') || s.includes('contribution')},
            {key: 'companies', label: 'Contribuintes e escritórios', match: (s) => s.startsWith('tenant.contribuintes') || s.startsWith('tenant.escritorios')},
            {key: 'billing', label: 'Boletos, guias e arrecadação', match: (s) => s.startsWith('tenant.boletos') || s.startsWith('tenant.arrecadacao')},
            {key: 'repis', label: 'REPIS', match: (s) => s.startsWith('tenant.repis')},
            {key: 'reports', label: 'Relatórios', match: (s) => s.startsWith('tenant.relatorios')},
            {key: 'mailing', label: 'Mala direta', match: (s) => s.startsWith('tenant.mailing')},
            {key: 'csv', label: 'Importação e exportação CSV', match: (s) => s.startsWith('tenant.csv') || name.includes('CSV')},
            {key: 'audit', label: 'Auditoria', match: (s) => s.includes('audit')},
            {key: 'platform', label: 'SHZ / Plataforma', match: (s) => s.startsWith('shz.') || s.startsWith('platform.')},
        ];

        return categories.find((category) => category.match(slug)) || {key: 'other', label: 'Outras permissões'};
    }

    function tenantPermissionHelp(slug) {
        const descriptions = {
            'tenant.admin': 'Libera visão administrativa ampla do sindicato. Use para quem precisa administrar módulos, equipe e operações sensíveis.',
            'tenant.dashboard.view': 'Página Dashboard: permite ver KPIs, arrecadação do período, contribuintes ativos/pagantes e gráficos de governança.',
            'tenant.settings.view': 'Configurações > Institucional: permite consultar perfil do sindicato, equipe, SMTP/e-mail e links públicos, conforme abas liberadas.',
            'tenant.settings.manage': 'Configurações > Institucional: permite salvar alterações no perfil, identidade visual, textos de boleto, equipe e SMTP quando a aba estiver disponível.',
            'tenant.configuracoes.api_banking': 'Configurações > Contas/Integrações Bancárias: permite configurar providers BB, Sicoob e Caixa, credenciais, ambiente e testes de conexão.',
            'tenant.master_data.view': 'Cadastros > Cadastros Base: permite consultar cidades/base, CNAEs, regimes, portes, feriados, bancos, agências, contas e tipos de contribuição.',
            'tenant.master_data.manage': 'Cadastros > Cadastros Base: permite criar, editar e inativar registros base que alimentam contribuintes, CCT, boletos, guias e relatórios.',
            'tenant.cct.view': 'Cadastros > CCT e Tabelas de Valores: permite consultar exercícios, versões, portes/faixas, valores e descrições usadas no cálculo/impressão.',
            'tenant.cct.create': 'Cadastros > CCT e Tabelas de Valores: permite criar e editar valores por tipo de contribuição, exercício, versão, porte/faixa e status.',
            'tenant.contribuintes.view': 'Cadastros > Contribuintes: permite pesquisar, abrir detalhes e consultar vínculos cadastrais, escritório, regime, porte, CNAE e boletos do contribuinte.',
            'tenant.contribuintes.manage': 'Cadastros > Contribuintes: permite cadastrar, editar, arquivar, ajustar e-mails, vínculos de contribuição e dados usados na emissão de boletos/guias.',
            'tenant.escritorios.view': 'Cadastros > Escritórios: permite pesquisar escritórios, ver carteira de contribuintes e consultar contatos/endereço.',
            'tenant.escritorios.manage': 'Cadastros > Escritórios: permite cadastrar, editar, arquivar escritórios e manter contatos usados em boleto por e-mail e mala direta.',
            'tenant.boletos.view': 'Financeiro > Boletos e Guias: permite consultar cobranças, filtros, status, segunda via, histórico e itens vinculados ao contribuinte.',
            'tenant.boletos.manage': 'Financeiro > Boletos e Guias: permite gerar cobranças, cancelar, preparar lote, imprimir e executar ações operacionais que alteram boletos/guias.',
            'tenant.boletos.payment': 'Financeiro > Boletos e Guias: permite registrar baixa manual ou ajuste de pagamento em cobrança quando o retorno bancário não resolver sozinho.',
            'tenant.boletos.remittance': 'Financeiro > Guias/Remessas: permite gerar e baixar arquivos de remessa CNAB/SITCS para transmissão no banco ou Conexão SITCS.',
            'tenant.boletos.return': 'Financeiro > Retornos: permite importar retorno bancário, LOG SITCS ou arquivo de confirmação para atualizar status/rejeições.',
            'tenant.boletos.reconcile': 'Financeiro > Arrecadação/Retornos: permite resolver divergências, itens sem vínculo e conciliações entre banco e cobranças do SindG.',
            'tenant.boletos.instructions': 'Financeiro > Boletos e Guias: permite gerar instruções bancárias, como baixa, alteração ou comandos CNAB quando o banco suportar.',
            'tenant.boletos.email': 'Financeiro > Boletos e Guias: permite enviar boletos por e-mail, inclusive em lote, e acompanhar histórico de disparos.',
            'tenant.arrecadacao.view': 'Financeiro > Arrecadação: permite ver KPIs financeiros, pagos/em aberto, inadimplência, rankings por cidade/escritório e análises de governança.',
            'tenant.arrecadacao.bank_statement': 'Financeiro > Arrecadação: permite consultar/importar/exportar extratos bancários usados na conciliação.',
            'tenant.arrecadacao.reconcile': 'Financeiro > Arrecadação: permite executar conciliação e resolver lançamentos sem vínculo, taxas, divergências ou pagamentos parciais.',
            'tenant.repis.view': 'Financeiro > REPIS Gatekeeper: permite consultar se um contribuinte está apto ao certificado com base em cadastro, porte e adimplência.',
            'tenant.repis.validate': 'Financeiro > REPIS Gatekeeper: permite rodar validação REPIS individual ou em massa para atualizar situação do exercício selecionado.',
            'tenant.repis.override': 'Financeiro > REPIS Gatekeeper: permite liberar/bloquear manualmente um caso REPIS quando o sindicato decidir fora da regra automática.',
            'tenant.relatorios.view': 'Relatórios: permite abrir a Central de Relatórios, aplicar filtros e visualizar relatórios cadastrais, financeiros, escritórios e resumos.',
            'tenant.relatorios.export': 'Relatórios: permite imprimir PDF ou exportar os relatórios filtrados para conferência, diretoria, auditoria ou operação externa.',
            'tenant.mailing.view': 'Comunicação > Etiquetas/Malling: permite abrir a área de comunicação, montar filtros e visualizar destinatários elegíveis. Não libera impressão, exportação nem envio.',
            'tenant.mailing.export': 'Comunicação > Etiquetas: permite imprimir etiquetas, exportar CSV e gerenciar modelos de etiqueta usando os filtros aplicados.',
            'tenant.mailing.email': 'Comunicação > Malling: permite criar campanhas, escolher templates de e-mail, visualizar fila e disparar comunicados pelo SMTP configurado.',
            'tenant.csv.import': 'Ferramentas > Importação CSV: permite importar, sanear, validar prévia, exportar colunas selecionadas e usar presets de CSV.',
            'tenant.audit.view': 'Configurações/Ferramentas > Auditoria: permite consultar ações registradas no tenant, com dados pessoais mascarados para controle interno.',
            'tenant.audit.export': 'Configurações/Ferramentas > Auditoria: permite exportar registros de auditoria para análise técnica, governança ou solicitação formal.',
        };
        const featureDescriptions = {
            'tenant.feature.relatorios': 'Menu Relatórios: habilita a Central de Relatórios. Para abrir e imprimir/exportar, o operador também precisa das permissões de relatório.',
            'tenant.feature.arrecadacao': 'Menu Financeiro > Arrecadação: habilita análises de recebimento, inadimplência, conciliação e indicadores financeiros.',
            'tenant.feature.cct': 'Menu Cadastros > CCT e Tabelas de Valores: habilita manutenção de valores por exercício, versão, porte/faixa e tipo de contribuição.',
            'tenant.feature.empresas': 'Menu Cadastros > Contribuintes: habilita o cadastro principal das empresas/contribuintes do sindicato.',
            'tenant.feature.repis': 'Menu Financeiro > REPIS Gatekeeper: habilita a tela que avalia se o contribuinte está apto ao certificado REPIS.',
            'tenant.feature.audit': 'Menu Auditoria: habilita consulta aos registros de ações do sistema, com mascaramento de dados sensíveis.',
            'tenant.feature.calculator': 'Módulo Calculadora Sindical: reserva/libera a calculadora quando a funcionalidade estiver disponível para o sindicato.',
            'tenant.feature.cnaes': 'Cadastros Base > CNAEs: habilita manutenção e uso de atividades econômicas nos contribuintes e relatórios.',
            'tenant.feature.documents': 'Módulo Documentos e Certificados: reserva/libera recursos de documentos quando esta entrega estiver disponível.',
            'tenant.feature.escritorios': 'Menu Cadastros > Escritórios: habilita cadastro de contadores, contatos e carteira de contribuintes por escritório.',
            'tenant.feature.boletos': 'Menu Financeiro > Boletos e Guias: habilita geração, consulta, impressão, envio por e-mail e retornos de cobranças.',
            'tenant.feature.mailing': 'Menu Comunicação: habilita as páginas Etiquetas e Malling. As ações de imprimir/exportar e enviar e-mail dependem das permissões específicas.',
            'tenant.feature.regions': 'Cadastros Base > Municípios/Base: habilita cidades/base territorial usadas em contribuintes, feriados, relatórios e boletos.',
            'tenant.feature.contribution_types': 'Cadastros Base > Tipos de Contribuição: habilita os tipos que controlam cálculo, CCT, conta bancária e obrigações REPIS.',
        };

        const normalized = String(slug || '');
        if (descriptions[normalized]) return descriptions[normalized];
        if (featureDescriptions[normalized]) return featureDescriptions[normalized];
        if (normalized.startsWith('tenant.feature.')) return 'Habilita um módulo na sidebar do sindicato. Ações internas continuam dependendo das permissões específicas da página.';
        if (normalized.endsWith('.view')) return 'Libera acesso de leitura à página correspondente na sidebar, sem permitir criação, edição, envio ou exclusão.';
        if (normalized.endsWith('.manage')) return 'Libera ações de manutenção na página correspondente, como criar, editar, arquivar, cancelar ou salvar alterações.';
        if (normalized.endsWith('.export')) return 'Libera botões de imprimir/exportar na página correspondente, respeitando os filtros aplicados pelo operador.';
        if (normalized.endsWith('.email')) return 'Libera botões de envio por e-mail na página correspondente, usando SMTP, templates e regras de destinatário configurados.';
        if (normalized.endsWith('.reconcile')) return 'Libera telas e ações de conciliação para tratar divergências entre banco, retorno e registros internos.';
        return 'Permissão operacional do sindicato. Use quando a SHZ orientar qual página ou ação esta permissão controla.';
    }

    function refreshTenantPermissionTooltips(container) {
        if (!container || !window.bootstrap) return;
        container.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
            bootstrap.Tooltip.getOrCreateInstance(element);
        });
    }

    function renderTenantUserPermissionGroups(permissions, selected) {
        const container = document.getElementById('tenantUserPermissionsCheckboxes');
        const groups = new Map();
        permissions.forEach((permission) => {
            const category = tenantPermissionCategory(permission);
            if (!groups.has(category.key)) {
                groups.set(category.key, {label: category.label, permissions: []});
            }
            groups.get(category.key).permissions.push(permission);
        });

        document.getElementById('permissionEditorSummary').textContent =
            `${permissions.length} permissão(ões) gerenciável(is). ${selected.size} marcada(s) para este usuário.`;

        if (permissions.length === 0) {
            container.innerHTML = '<div class="text-secondary">Nenhuma permissão gerenciável disponível para este contexto.</div>';
            return;
        }

        container.innerHTML = Array.from(groups.entries()).map(([key, group], index) => {
            const selectedCount = group.permissions.filter((permission) => selected.has(permission.slug)).length;
            const collapseId = `tenant-permission-group-${String(key).replace(/[^a-z0-9_-]/gi, '')}`;
            const expanded = index < 3;
            return `
                <section class="tenant-permissions-category">
                    <button class="tenant-permissions-category-header" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="${expanded ? 'true' : 'false'}" aria-controls="${collapseId}">
                        <span>
                            <span class="tenant-permissions-chevron d-inline-block me-2">›</span>
                            <span class="fw-semibold">${escapeHtml(group.label)}</span>
                        </span>
                        <span class="badge bg-secondary-lt text-secondary">${selectedCount}/${group.permissions.length}</span>
                    </button>
                    <div class="collapse ${expanded ? 'show' : ''}" id="${collapseId}">
                        <div class="tenant-permissions-category-body">
                            <div class="row g-2 tenant-permissions-grid">
                                ${group.permissions.map((permission) => `
                                    <div class="col-md-6 col-xl-4">
                                        <label class="form-check">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="${escapeHtml(permission.slug)}" ${selected.has(permission.slug) ? 'checked' : ''}>
                                            <span class="form-check-label">
                                                ${escapeHtml(permission.name)}
                                                <span class="badge bg-secondary-lt text-secondary ms-1" role="img" tabindex="0" style="cursor: help;" aria-label="${escapeHtml(tenantPermissionHelp(permission.slug))}" title="${escapeHtml(tenantPermissionHelp(permission.slug))}" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-trigger="hover focus">?</span>
                                            </span>
                                            <span class="form-check-description">${escapeHtml(permission.slug)}</span>
                                        </label>
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                    </div>
                </section>
            `;
        }).join('');

        refreshTenantPermissionTooltips(container);
    }

    function openTenantUserModal(user = null) {
        const isEdit = !!user;
        document.getElementById('tenantUserModalTitle').textContent = isEdit ? 'Editar usuário do sindicato' : 'Novo usuário do sindicato';
        document.getElementById('tenantUserId').value = isEdit ? String(user.id || '') : '';
        document.getElementById('tenantUserName').value = isEdit ? (user.name || '') : '';
        document.getElementById('tenantUserEmail').value = isEdit ? (user.email || '') : '';
        document.getElementById('tenantUserRole').value = isEdit ? (user.role || 'operador_sindicato') : 'operador_sindicato';
        document.getElementById('tenantUserStatus').value = isEdit && Number(user.status) === 0 ? '0' : '1';
        document.getElementById('tenantUserStatus').closest('.col-md-5')?.classList.toggle('d-none', !isEdit);
        tenantUserModal.show();
    }

    function buildFeatures(features) {
        const wrapper = document.getElementById('featuresCheckboxes');
        wrapper.innerHTML = availableFeatures.map((feature) => `
            <label class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" name="features[]" value="${feature.slug}" ${features.includes(feature.slug) ? 'checked' : ''}>
                <span class="form-check-label">${feature.label}</span>
            </label>
        `).join('');
    }

    function featureDependencyError(features) {
        const selected = new Set(features);

        for (const [feature, dependencies] of Object.entries(featureDependencies)) {
            if (!selected.has(feature)) {
                continue;
            }

            const missing = dependencies.filter((dependency) => !selected.has(dependency));
            if (missing.length > 0) {
                return `${featureLabels[feature]} depende de ${missing.map((dependency) => featureLabels[dependency] || dependency).join(', ')}. Marque os módulos necessários antes de salvar.`;
            }
        }

        return '';
    }

    function loadLimitsAndFeatures() {
        fetch(`/admin/shz/api/sindicato/limites-modulos/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                const data = payload.data || {};
                document.getElementById('max_users').value = data.max_users === null || data.max_users === undefined ? '' : data.max_users;
                document.getElementById('max_companies').value = data.max_companies === null || data.max_companies === undefined ? '' : data.max_companies;
                document.getElementById('subscription_expires_at').value = toInputDateTime(data.subscription_expires_at);
                document.getElementById('invitation_ttl_days').value = data.invitation_ttl_days ?? 7;
                buildFeatures(Array.isArray(data.features) ? data.features : []);
            })
            .catch(() => showToast('Não foi possível carregar limites e módulos.'));
    }

    function loadAudit() {
        fetch(`/admin/shz/api/sindicato/auditoria/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('tenantAuditBody');

                if (!payload.success) {
                    showToast(payload.message);
                    return;
                }

                body.innerHTML = (payload.data || []).map((item) => `
                    <tr>
                        <td>${item.evento}</td>
                        <td>${item.usuario || '-'}</td>
                        <td>${formatDateLabel(item.quando)}</td>
                    </tr>
                `).join('');
            })
            .catch(() => showToast('Não foi possível carregar auditoria.'));
    }

    function tokenStatusLabel(status) {
        return Number(status) === 1
            ? '<span class="badge bg-green-lt">Ativo</span>'
            : '<span class="badge bg-red-lt">Revogado</span>';
    }

    function rateLimitUsageBadge(requestsInWindow, rateLimitMax) {
        const usage = Number(requestsInWindow || 0);
        const max = Number(rateLimitMax || 30);
        const ratio = max > 0 ? usage / max : 0;
        const badgeClass = ratio >= 1 ? 'bg-danger' : ratio >= 0.7 ? 'bg-warning' : 'bg-secondary';
        return `<span class="badge ${badgeClass}">${usage}/${max} (60s)</span>`;
    }

    function statusBadgeClass(statusCode) {
        const code = Number(statusCode);
        if (code === 429) return 'bg-warning';
        if (code >= 500) return 'bg-danger';
        if (code >= 400) return 'bg-secondary';
        return 'bg-success';
    }

    let integrationLogsPager = null;

    function loadIntegrationLogs() {
        fetch(`/admin/shz/api/sindicato/integration-logs/?id=${tenantId}&limit=200`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('integrationLogsBody');

                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o histórico de chamadas.');
                    return;
                }

                const logs = Array.isArray(payload.data) ? payload.data : [];
                body.innerHTML = logs.length > 0 ? logs.map((log) => `
                    <tr>
                        <td>${formatDateLabel(log.created_at)}</td>
                        <td>${log.token_name ? escapeHtml(log.token_name) + ' <code>' + escapeHtml(log.token_prefix || '') + '</code>' : '<span class="text-secondary">token inválido</span>'}</td>
                        <td><code>${escapeHtml(log.endpoint)}</code></td>
                        <td><span class="badge ${statusBadgeClass(log.status_code)}">${log.status_code}</span></td>
                        <td>${escapeHtml(log.ip_address || '-')}</td>
                        <td>${log.response_count ?? '-'}</td>
                        <td>${log.duration_ms ?? '-'}</td>
                    </tr>
                `).join('') : '<tr><td colspan="7" class="text-secondary">Nenhuma chamada registrada.</td></tr>';

                integrationLogsPager = window.SindGTablePager?.init(document.getElementById('integrationLogsTable')) || integrationLogsPager;
                integrationLogsPager?.refresh();
            })
            .catch(() => showToast('Não foi possível carregar o histórico de chamadas.'));
    }

    function loadIntegrationTokens() {
        fetch(`/admin/shz/api/sindicato/integration-tokens/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('integrationTokensBody');

                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar tokens técnicos.');
                    return;
                }

                const tokens = Array.isArray(payload.data) ? payload.data : [];
                body.innerHTML = tokens.length > 0 ? tokens.map((token) => `
                    <tr>
                        <td>${escapeHtml(token.name)}</td>
                        <td><code>${escapeHtml(token.scope)}</code></td>
                        <td>${tokenStatusLabel(token.status)}</td>
                        <td><code>${escapeHtml(token.token_prefix || '-')}</code></td>
                        <td>${formatDateLabel(token.expires_at)}</td>
                        <td>${formatDateLabel(token.last_used_at)}</td>
                        <td>${rateLimitUsageBadge(token.requests_in_window, token.rate_limit_max)}</td>
                        <td>
                            <div class="sindg-actions">
                                <button class="btn btn-sm btn-icon sindg-action-btn js-token-rotate" data-token-id="${token.id}" type="button" title="Rotacionar token" data-bs-toggle="tooltip" aria-label="Rotacionar token">↻</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger js-token-revoke" data-token-id="${token.id}" type="button" title="Revogar token" data-bs-toggle="tooltip" aria-label="Revogar token" ${Number(token.status) === 1 ? '' : 'disabled'}>×</button>
                            </div>
                        </td>
                    </tr>
                `).join('') : '<tr><td colspan="8" class="text-secondary">Nenhum token técnico criado para este sindicato.</td></tr>';

                window.SindGAction?.refresh(body);
                bindIntegrationTokenActions();
            })
            .catch(() => showToast('Não foi possível carregar tokens técnicos.'));
    }

    // Credencial de saída (sentido oposto ao token acima): mesma tabela que
    // ConfiguracoesController::sindgCertificatesStatus()/Store()/Delete() já
    // expõem para o próprio tenant em Configurações > Integrações — aqui é a
    // mesma credencial, editável pelo suporte SHZ sem precisar impersonar.
    const SHZ_SINDG_CERT_STATUS_LABELS = { configured: 'Configurado', testing: 'Testando', active: 'Ativo', error: 'Erro' };
    const SHZ_SINDG_CERT_STATUS_BADGE  = { configured: 'bg-blue-lt', testing: 'bg-yellow-lt', active: 'bg-green-lt', error: 'bg-red-lt' };

    function renderShzSindgCertStatus(data) {
        const statusRow  = document.getElementById('shzSindgCertStatusRow');
        const tokenHint  = document.getElementById('shzSindgCertTokenHint');
        const tokenLabel = document.getElementById('shzSindgCertTokenLabel');
        const removeBtn  = document.getElementById('shzSindgCertRemoveBtn');
        const baseUrlInput = document.getElementById('shzSindgCertBaseUrl');
        const syncDataConvencaoInput = document.getElementById('shzSindgCertSyncDataConvencao');

        if (!data || !data.configured) {
            statusRow.innerHTML = '<span class="badge bg-secondary-lt">Não configurado</span> <span class="text-muted">Nenhuma credencial cadastrada ainda.</span>';
            tokenHint.classList.add('d-none');
            tokenLabel.innerHTML = 'Token <span class="text-danger">*</span>';
            removeBtn.classList.add('d-none');
            return;
        }

        const badge = SHZ_SINDG_CERT_STATUS_BADGE[data.status] || 'bg-secondary-lt';
        const label = SHZ_SINDG_CERT_STATUS_LABELS[data.status] || data.status;
        let extra = `Base URL: ${escapeHtml(data.base_url || '-')} · Última sincronização: ${formatDateLabel(data.last_run_at)}`;
        if (data.status === 'error' && data.last_error) {
            extra += `<br><span class="text-danger">${escapeHtml(data.last_error)}</span>`;
        }
        statusRow.innerHTML = `<span class="badge ${badge}">${escapeHtml(label)}</span> <span class="text-muted">${extra}</span>`;

        if (data.base_url) baseUrlInput.value = data.base_url;
        syncDataConvencaoInput.checked = !!data.sincronizar_data_convencao;
        tokenHint.classList.remove('d-none');
        tokenLabel.textContent = 'Token';
        removeBtn.classList.remove('d-none');
    }

    function loadShzSindgCert() {
        const statusRow = document.getElementById('shzSindgCertStatusRow');
        statusRow.innerHTML = '<div class="spinner-border spinner-border-sm" role="status"></div> Carregando status...';

        fetch(`/admin/shz/api/sindicato/sindg-certificates/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (payload.success) {
                    renderShzSindgCertStatus(payload.data);
                } else {
                    statusRow.innerHTML = '<span class="text-danger">Não foi possível carregar o status.</span>';
                }
            })
            .catch(() => {
                statusRow.innerHTML = '<span class="text-danger">Erro ao carregar status.</span>';
            });
    }

    function shzSindgCertShowAlert(kind, message) {
        const alertBox = document.getElementById('shzSindgCertAlert');
        alertBox.className = 'alert alert-' + kind + ' mb-3';
        alertBox.textContent = message;
    }

    function shzSindgCertHideAlert() {
        const alertBox = document.getElementById('shzSindgCertAlert');
        alertBox.className = 'alert d-none mb-3';
        alertBox.textContent = '';
    }

    function bindShzSindgCertActions() {
        const baseUrlInput = document.getElementById('shzSindgCertBaseUrl');
        const tokenInput   = document.getElementById('shzSindgCertToken');
        const syncDataConvencaoInput = document.getElementById('shzSindgCertSyncDataConvencao');
        const saveBtn      = document.getElementById('shzSindgCertSaveBtn');
        const removeBtn    = document.getElementById('shzSindgCertRemoveBtn');

        saveBtn.addEventListener('click', () => {
            shzSindgCertHideAlert();
            const baseUrl = baseUrlInput.value.trim();
            const token = tokenInput.value.trim();

            if (!baseUrl) {
                shzSindgCertShowAlert('danger', 'Informe a URL da instalação.');
                return;
            }

            saveBtn.disabled = true;
            saveBtn.classList.add('btn-loading');

            fetch(`/admin/shz/api/sindicato/sindg-certificates/?id=${tenantId}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ base_url: baseUrl, token: token, sincronizar_data_convencao: syncDataConvencaoInput.checked }),
            })
                .then((response) => response.json())
                .then((payload) => {
                    if (payload.success) {
                        tokenInput.value = '';
                        shzSindgCertShowAlert('success', payload.message || 'Credenciais salvas.');
                        loadShzSindgCert();
                    } else {
                        shzSindgCertShowAlert('danger', payload.message || 'Não foi possível salvar.');
                    }
                })
                .catch(() => shzSindgCertShowAlert('danger', 'Erro ao salvar credenciais.'))
                .finally(() => {
                    saveBtn.disabled = false;
                    saveBtn.classList.remove('btn-loading');
                });
        });

        removeBtn.addEventListener('click', () => {
            if (!confirm('Remover a integração com o sistema de certificados deste sindicato? A sincronização será interrompida até que novas credenciais sejam configuradas.')) {
                return;
            }
            shzSindgCertHideAlert();
            removeBtn.disabled = true;

            fetch(`/admin/shz/api/sindicato/sindg-certificates/?id=${tenantId}`, { method: 'DELETE' })
                .then((response) => response.json())
                .then((payload) => {
                    if (payload.success) {
                        baseUrlInput.value = '';
                        tokenInput.value = '';
                        syncDataConvencaoInput.checked = false;
                        shzSindgCertShowAlert('success', payload.message || 'Credenciais removidas.');
                        loadShzSindgCert();
                    } else {
                        shzSindgCertShowAlert('danger', payload.message || 'Não foi possível remover.');
                    }
                })
                .catch(() => shzSindgCertShowAlert('danger', 'Erro ao remover credenciais.'))
                .finally(() => {
                    removeBtn.disabled = false;
                });
        });
    }

    function publicPortalKindBadge(kind) {
        return kind === 'guide'
            ? '<span class="badge bg-orange-lt">Guia Caixa</span>'
            : '<span class="badge bg-blue-lt">Boleto</span>';
    }

    function antiBotProviderTypeLabel(provider) {
        return provider === 'recaptcha' ? 'reCAPTCHA' : 'Cloudflare Turnstile';
    }

    function renderPublicPortalAntiBotOptions(providers, settings) {
        const select = document.getElementById('publicPortalAntiBotProvider');
        const currentProviderId = Number(settings.anti_bot_provider_id || 0);
        const currentValue = currentProviderId > 0 ? `provider:${currentProviderId}` : (settings.anti_bot_provider || 'global');
        const activeProviders = Array.isArray(providers) ? providers.filter((provider) => Number(provider.status || 0) === 1) : [];

        select.innerHTML = [
            '<option value="global">Usar padrão global SHZ</option>',
            '<option value="none">Nenhum</option>',
            '<option value="simple">Captcha simples</option>',
            ...activeProviders.map((provider) => `<option value="provider:${provider.id}">${escapeHtml(provider.name)} (${antiBotProviderTypeLabel(provider.provider)})</option>`),
        ].join('');
        select.value = Array.from(select.options).some((option) => option.value === currentValue) ? currentValue : 'global';
    }

    function loadUiPreferences() {
        fetch(`/admin/shz/api/sindicato/ui-preferences/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar as preferências de exibição.');
                    return;
                }

                const settings = payload.data?.settings || {};
                document.getElementById('uiReportsShowIndicators').checked = Number(settings.reports_show_indicators ?? 1) === 1;
                document.getElementById('uiRegimeNormalAutoSelect').checked = Number(settings.regime_normal_auto_select ?? 0) === 1;
            })
            .catch(() => showToast('Não foi possível carregar as preferências de exibição.'));
    }

    function saveUiPreferences() {
        const button = document.getElementById('saveUiPreferencesButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        fetch(`/admin/shz/api/sindicato/ui-preferences/?id=${tenantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                reports_show_indicators:   document.getElementById('uiReportsShowIndicators').checked,
                regime_normal_auto_select: document.getElementById('uiRegimeNormalAutoSelect').checked,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Preferências de exibição atualizadas.');
                if (payload.success) {
                    loadUiPreferences();
                }
            })
            .catch(() => showToast('Não foi possível salvar as preferências de exibição.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    }

    function shzPortalUsageDateTime(value) {
        const raw = String(value || '').replace(' ', 'T');
        const date = new Date(raw);
        return Number.isNaN(date.getTime()) ? String(value || '—') : date.toLocaleString('pt-BR');
    }

    function shzPortalUsageOutcomeLabel(outcome) {
        const map = {
            with_charges: 'Cobranças encontradas',
            without_charges: 'Empresa ok, sem cobrança pública',
            not_found: 'CNPJ não cadastrado',
            duplicate_document: 'CNPJ duplicado no cadastro',
            invalid_document: 'CNPJ inválido',
            rate_limited: 'Muitas tentativas',
            other: 'Outro',
        };
        return map[outcome] || map.other;
    }

    function renderShzPublicPortalUsage(data) {
        const loading = document.getElementById('shzPublicPortalUsageLoading');
        const content = document.getElementById('shzPublicPortalUsageContent');
        const summary = data?.summary || {};
        const recent = Array.isArray(data?.recent) ? data.recent : [];
        const days = Number(data?.period_days || 30);

        loading?.classList.add('d-none');
        content?.classList.remove('d-none');

        const setCount = (id, value) => {
            const el = document.getElementById(id);
            if (el) {
                el.textContent = Number(value || 0).toLocaleString('pt-BR');
            }
        };

        setCount('shzPublicPortalUsageTotal', summary.total_searches);
        setCount('shzPublicPortalUsageDistinct', summary.distinct_documents);
        setCount('shzPublicPortalUsageWithCharges', summary.with_charges);
        setCount('shzPublicPortalUsageWithoutCharges', summary.without_charges);
        setCount('shzPublicPortalUsageNotFound', summary.not_found);
        setCount('shzPublicPortalUsageOther', Number(summary.other || 0) + Number(summary.duplicate_document || 0));

        const tbody = document.getElementById('shzPublicPortalUsageRecentRows');
        if (tbody) {
            tbody.innerHTML = recent.length === 0
                ? '<tr><td colspan="4" class="text-muted">Nenhuma consulta registrada no período.</td></tr>'
                : recent.map((row) => {
                    const count = Number(row.result_count || 0);
                    return `<tr>
                        <td class="text-nowrap">${escapeHtml(shzPortalUsageDateTime(row.created_at))}</td>
                        <td>${escapeHtml(row.document_masked || '—')}</td>
                        <td>${escapeHtml(shzPortalUsageOutcomeLabel(row.outcome))}</td>
                        <td class="text-end">${count > 0 ? count.toLocaleString('pt-BR') : '—'}</td>
                    </tr>`;
                }).join('');
        }

        const emptyHint = document.getElementById('shzPublicPortalUsageEmptyHint');
        if (emptyHint) {
            emptyHint.textContent = summary.total_searches > 0
                ? `Período: últimos ${days} dias. CNPJ completo não é armazenado nos logs.`
                : `Nenhuma busca no portal nos últimos ${days} dias.`;
        }
    }

    let shzPublicPortalUsageRequestId = 0;

    function loadShzPublicPortalUsage() {
        const requestId = ++shzPublicPortalUsageRequestId;
        const loading = document.getElementById('shzPublicPortalUsageLoading');
        const content = document.getElementById('shzPublicPortalUsageContent');
        const days = Number(document.getElementById('shzPublicPortalUsageDays')?.value || 30);
        if (loading) {
            loading.textContent = 'Carregando estatísticas...';
            loading.classList.remove('d-none');
        }
        content?.classList.add('d-none');

        fetch(`/admin/shz/api/sindicato/public-boleto-portal/usage/?id=${tenantId}&days=${encodeURIComponent(String(days))}`)
            .then((response) => response.json())
            .then((payload) => {
                if (requestId !== shzPublicPortalUsageRequestId) {
                    return;
                }
                if (!payload.success) {
                    if (loading) {
                        loading.textContent = payload.message || 'Não foi possível carregar as estatísticas.';
                        loading.classList.remove('d-none');
                    }
                    content?.classList.add('d-none');
                    return;
                }
                try {
                    renderShzPublicPortalUsage(payload.data || {});
                } catch (error) {
                    if (loading) {
                        loading.textContent = 'Não foi possível exibir as estatísticas.';
                        loading.classList.remove('d-none');
                    }
                    content?.classList.add('d-none');
                }
            })
            .catch(() => {
                if (requestId !== shzPublicPortalUsageRequestId) {
                    return;
                }
                if (loading) {
                    loading.textContent = 'Não foi possível carregar as estatísticas.';
                    loading.classList.remove('d-none');
                }
                content?.classList.add('d-none');
            });
    }

    function loadPublicBoletoPortal() {
        fetch(`/admin/shz/api/sindicato/public-boleto-portal/?id=${tenantId}`)
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('publicPortalTypesBody');
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar o portal público.');
                    return;
                }

                const data = payload.data || {};
                const settings = data.settings || {};
                const types = Array.isArray(data.contribution_types) ? data.contribution_types : [];
                const antiBotProviders = Array.isArray(data.anti_bot_providers) ? data.anti_bot_providers : [];
                document.getElementById('publicPortalEnabled').checked = Number(settings.enabled || 0) === 1;
                renderPublicPortalAntiBotOptions(antiBotProviders, settings);
                document.getElementById('publicPortalPrivacyLinkEnabled').checked = Number(settings.privacy_link_enabled || 0) === 1;
                document.getElementById('publicPortalCurrentExerciseYear').value = settings.current_exercise_year ? String(settings.current_exercise_year) : '';

                const link = document.getElementById('publicPortalLink');
                link.href = data.portal_url || data.pretty_portal_url || '#';
                link.textContent = data.portal_url || data.pretty_portal_url || '-';

                body.innerHTML = types.length > 0 ? types.map((type) => `
                    <tr>
                        <td>
                            <input class="form-check-input js-public-portal-type" type="checkbox" value="${type.id}" ${Number(type.published || 0) === 1 ? 'checked' : ''} aria-label="Publicar ${escapeHtml(type.description)}">
                        </td>
                        <td>
                            <div class="fw-semibold">${escapeHtml(type.description)}</div>
                            <div class="text-secondary small">ID interno oculto no portal público.</div>
                        </td>
                        <td>${publicPortalKindBadge(type.display_kind)}</td>
                        <td>${Number(type.boletos_count || 0)}</td>
                    </tr>
                `).join('') : '<tr><td colspan="4" class="text-secondary">Nenhum tipo de contribuição ativo encontrado para este sindicato.</td></tr>';
            })
            .catch(() => showToast('Não foi possível carregar o portal público.'));
    }

    function savePublicBoletoPortal() {
        const button = document.getElementById('savePublicBoletoPortalButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const contributionTypeIds = Array.from(document.querySelectorAll('.js-public-portal-type:checked'))
            .map((checkbox) => Number(checkbox.value || 0))
            .filter((id) => id > 0);
        const antiBotValue = document.getElementById('publicPortalAntiBotProvider').value;
        const currentExerciseYear = document.getElementById('publicPortalCurrentExerciseYear').value.trim();
        if (currentExerciseYear !== '' && (!/^\d{4}$/.test(currentExerciseYear) || Number(currentExerciseYear) < 1990 || Number(currentExerciseYear) > 2100)) {
            showToast('Informe um exercício vigente entre 1990 e 2100, ou deixe em branco para listar todos os anos.');
            button.classList.remove('btn-loading');
            button.disabled = false;
            return;
        }

        fetch(`/admin/shz/api/sindicato/public-boleto-portal/?id=${tenantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                enabled: document.getElementById('publicPortalEnabled').checked,
                anti_bot_provider: antiBotValue.startsWith('provider:') ? 'global' : antiBotValue,
                anti_bot_provider_id: antiBotValue.startsWith('provider:') ? Number(antiBotValue.replace('provider:', '')) : null,
                privacy_link_enabled: document.getElementById('publicPortalPrivacyLinkEnabled').checked,
                contribution_type_ids: contributionTypeIds,
                current_exercise_year: currentExerciseYear,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Portal público atualizado.');
                if (payload.success) {
                    loadPublicBoletoPortal();
                }
            })
            .catch(() => showToast('Não foi possível salvar o portal público.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    }

    function bindIntegrationTokenActions() {
        document.querySelectorAll('.js-token-rotate').forEach((button) => {
            button.addEventListener('click', () => {
                const tokenId = Number(button.dataset.tokenId || 0);
                if (!tokenId) return;
                button.classList.add('btn-loading');
                button.disabled = true;

                fetch(`/admin/shz/api/sindicato/integration-tokens/rotate/?id=${tenantId}&token_id=${tokenId}`, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({}),
                })
                    .then((response) => response.json())
                    .then((payload) => {
                        showToast(payload.message || 'Token rotacionado.');
                        if (payload.success) {
                            revealIntegrationToken(payload.data?.token || '', payload.data?.scope);
                            loadIntegrationTokens();
                        }
                    })
                    .catch(() => showToast('Não foi possível rotacionar token.'))
                    .finally(() => {
                        button.classList.remove('btn-loading');
                        button.disabled = false;
                    });
            });
        });

        document.querySelectorAll('.js-token-revoke').forEach((button) => {
            button.addEventListener('click', () => {
                integrationTokenToRevoke = Number(button.dataset.tokenId || 0);
                if (!integrationTokenToRevoke) return;
                integrationTokenConfirmModal.show();
            });
        });
    }

    function revealIntegrationToken(token, scope) {
        document.getElementById('integrationTokenRevealField').value = token;
        document.getElementById('integrationTokenRevealScope').textContent = scope || 'certificates.read';
        integrationTokenRevealModal.show();
    }

    document.getElementById('limitsForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const button = document.getElementById('saveLimitsButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const formData = new FormData(event.currentTarget);
        const features = formData.getAll('features[]');
        const dependencyError = featureDependencyError(features);
        if (dependencyError !== '') {
            showToast(dependencyError);
            button.classList.remove('btn-loading');
            button.disabled = false;
            return;
        }

        const payload = {
            max_users: formData.get('max_users') === '' ? null : Number(formData.get('max_users')),
            max_companies: formData.get('max_companies') === '' ? null : Number(formData.get('max_companies')),
            subscription_expires_at: formData.get('subscription_expires_at') || '',
            invitation_ttl_days: formData.get('invitation_ttl_days') === '' ? 7 : Number(formData.get('invitation_ttl_days')),
            features,
        };

        fetch(`/admin/shz/api/sindicato/limites-modulos/?id=${tenantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    loadLimitsAndFeatures();
                }
            })
            .catch(() => showToast('Não foi possível salvar as configurações.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('generalForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const button = document.getElementById('saveGeneralButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const formData = new FormData(event.currentTarget);
        const payload = {
            name: String(formData.get('name') || '').trim(),
            cnpj: String(formData.get('cnpj') || '').trim(),
            subdominio: String(formData.get('subdominio') || '').trim().toLowerCase(),
            status: Number(formData.get('status') || 0),
            subscription_expires_at: formData.get('subscription_expires_at') || '',
        };

        fetch(`/admin/shz/api/sindicato/geral/?id=${tenantId}`, {
            method: 'PUT',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message);
                if (payload.success) {
                    loadGeneral();
                    loadLimitsAndFeatures();
                }
            })
            .catch(() => showToast('Não foi possível salvar dados gerais.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('newTenantUserButton').addEventListener('click', () => openTenantUserModal());
    document.getElementById('saveUiPreferencesButton').addEventListener('click', saveUiPreferences);
    document.getElementById('savePublicBoletoPortalButton').addEventListener('click', savePublicBoletoPortal);
    document.getElementById('copyPublicPortalLinkButton')?.addEventListener('click', () => {
        const link = document.getElementById('publicPortalLink')?.href || '';
        if (!link || link.endsWith('#')) {
            showToast('Link do portal ainda não disponível.');
            return;
        }
        navigator.clipboard?.writeText(link)
            .then(() => showToast('Link do portal copiado.'))
            .catch(() => showToast('Não foi possível copiar o link.'));
    });
    document.getElementById('newIntegrationTokenButton').addEventListener('click', () => {
        document.getElementById('integrationTokenName').value = 'Sistema de Certificados';
        document.getElementById('integrationTokenExpiresAt').value = '';
        document.getElementById('integrationTokenRateLimit').value = '';
        integrationTokenModal.show();
    });

    document.getElementById('integrationTokenForm').addEventListener('submit', (event) => {
        event.preventDefault();
        const button = document.getElementById('saveIntegrationTokenButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        fetch(`/admin/shz/api/sindicato/integration-tokens/?id=${tenantId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                name: document.getElementById('integrationTokenName').value.trim(),
                expires_at: document.getElementById('integrationTokenExpiresAt').value,
                rate_limit_max_requests: document.getElementById('integrationTokenRateLimit').value,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Token técnico criado.');
                if (payload.success) {
                    integrationTokenModal.hide();
                    revealIntegrationToken(payload.data?.token || '', payload.data?.scope);
                    loadIntegrationTokens();
                }
            })
            .catch(() => showToast('Não foi possível criar token técnico.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('copyIntegrationTokenButton').addEventListener('click', () => {
        const token = document.getElementById('integrationTokenRevealField').value;
        navigator.clipboard?.writeText(token)
            .then(() => showToast('Token copiado.'))
            .catch(() => showToast('Não foi possível copiar automaticamente. Selecione o campo e copie manualmente.'));
    });

    document.getElementById('confirmRevokeIntegrationTokenButton').addEventListener('click', () => {
        if (!integrationTokenToRevoke) return;
        const button = document.getElementById('confirmRevokeIntegrationTokenButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        fetch(`/admin/shz/api/sindicato/integration-tokens/revoke/?id=${tenantId}&token_id=${integrationTokenToRevoke}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Token revogado.');
                if (payload.success) {
                    integrationTokenConfirmModal.hide();
                    integrationTokenToRevoke = 0;
                    loadIntegrationTokens();
                }
            })
            .catch(() => showToast('Não foi possível revogar token.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('tenantUserForm').addEventListener('submit', (event) => {
        event.preventDefault();

        const userId = Number(document.getElementById('tenantUserId').value || 0);
        const isEdit = userId > 0;
        const button = document.getElementById('saveTenantUserButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const payload = {
            name: document.getElementById('tenantUserName').value.trim(),
            email: document.getElementById('tenantUserEmail').value.trim(),
            role: document.getElementById('tenantUserRole').value,
            status: Number(document.getElementById('tenantUserStatus').value || 1),
        };

        fetch(isEdit
            ? `/admin/shz/api/sindicato/usuario?id=${tenantId}&user_id=${userId}`
            : `/admin/shz/api/sindicato/usuarios/?id=${tenantId}`,
            {
                method: isEdit ? 'PUT' : 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (isEdit ? 'Usuário atualizado.' : 'Usuário criado.'));

                if (!payload.success) {
                    return;
                }

                tenantUserModal.hide();
                loadUsers();
            })
            .catch(() => showToast(isEdit ? 'Não foi possível atualizar usuário.' : 'Não foi possível criar usuário.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.querySelectorAll('.js-quick-action').forEach((button) => {
        button.addEventListener('click', () => {
            const action = button.dataset.action;

            if (action === 'impersonate') {
                if (!window.SindGSupportMode) {
                    showToast('A confirmação segura do modo suporte não está disponível. Recarregue a página.');
                    return;
                }
                window.SindGSupportMode.open({
                    tenantId,
                    tenantName: document.getElementById('tenantPageTitle')?.textContent || '',
                });
                return;
            }

            button.classList.add('btn-loading');
            button.disabled = true;

            fetch(`/admin/shz/api/sindicato/quick-action/?id=${tenantId}`, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action}),
            })
                .then((response) => response.json())
                .then((payload) => {
                    if (!payload.success) {
                        showToast(payload.message || 'Ação não concluída.');
                        return;
                    }

                    if (action === 'reset_admin_password' && payload.data?.new_password) {
                        document.getElementById('tenantGeneratedPasswordField').value = payload.data.new_password;
                        tenantUserPasswordModal.show();
                        return;
                    }

                    showToast(payload.message || 'Ação executada com sucesso.');
                    if (action === 'suspend') {
                        loadGeneral();
                    }
                })
                .catch(() => showToast('Não foi possível executar ação rápida.'))
                .finally(() => {
                    button.classList.remove('btn-loading');
                    button.disabled = false;
                });
        });
    });

    document.getElementById('tenantUserPermissionsForm').addEventListener('submit', (event) => {
        event.preventDefault();

        const userId = Number(document.getElementById('permissionEditorUserId').value || 0);

        if (!userId) {
            showToast('Usuário inválido para edição de permissões.');
            return;
        }

        const button = document.getElementById('saveTenantUserPermissionsButton');
        button.classList.add('btn-loading');
        button.disabled = true;

        const selected = Array.from(document.querySelectorAll('#tenantUserPermissionsCheckboxes input[name="permissions[]"]:checked'))
            .map((checkbox) => checkbox.value);

        fetch(`/admin/shz/api/sindicato/usuario/permissoes/?id=${tenantId}&user_id=${userId}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({permissions: selected}),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Permissões atualizadas.');

                if (payload.success) {
                    tenantUserPermissionsModal.hide();
                }
            })
            .catch(() => showToast('Não foi possível salvar permissões do usuário.'))
            .finally(() => {
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });

    document.getElementById('expandPermissionGroupsButton')?.addEventListener('click', () => {
        document.querySelectorAll('#tenantUserPermissionsCheckboxes .collapse').forEach((el) => {
            bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).show();
        });
    });

    document.getElementById('collapsePermissionGroupsButton')?.addEventListener('click', () => {
        document.querySelectorAll('#tenantUserPermissionsCheckboxes .collapse').forEach((el) => {
            bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).hide();
        });
    });

    loadGeneral();
    loadUsers();
    loadLimitsAndFeatures();
    loadIntegrationTokens();
    loadIntegrationLogs();
    bindShzSindgCertActions();
    loadShzSindgCert();
    loadUiPreferences();
    loadPublicBoletoPortal();
    document.getElementById('refreshShzPublicPortalUsageButton')?.addEventListener('click', loadShzPublicPortalUsage);
    document.getElementById('shzPublicPortalUsageDays')?.addEventListener('change', loadShzPublicPortalUsage);
    document.querySelector('a[href="#tabs-portal-publico"]')?.addEventListener('shown.bs.tab', loadShzPublicPortalUsage);
    loadAudit();
</script>
