<?php
declare(strict_types=1);

use App\Security\Permissions;

$hasPerfil = $hasPermission(Permissions::TENANT_SETTINGS_VIEW) || $hasPermission(Permissions::TENANT_SETTINGS_MANAGE);
$hasEquipe = $hasPermission(Permissions::USERS_VIEW);
$firstTab  = $hasPerfil ? 'perfil' : 'equipe';
$canManageProfile = (bool) ($can_manage_profile ?? $hasPermission(Permissions::TENANT_SETTINGS_MANAGE));

// Variáveis de controle do painel de usuários (usadas pelo bloco JS da aba Equipe)
$canManageAllTenants    = false;
$canCreateSuperAdmin    = false;
$canCreateAdminSindicato = (bool) ($can_create_admin_sindicato ?? false);
$canUpdateUsers         = (bool) ($can_update_users ?? false);
$canToggleStatus        = (bool) ($can_toggle_status ?? false);
$canResetPassword       = (bool) ($can_reset_password ?? false);
$canBlockUsers          = (bool) ($can_block_users ?? false);
$canManageOperatorPermissions = (bool) ($can_manage_operator_permissions ?? false);
$usersApiBase           = rtrim((string) ($users_api_base ?? '/api/users/'), '/') . '/';
$usersScope             = (string) ($users_scope ?? 'tenant');
$showLicenseUsage       = (bool) ($show_license_usage ?? true);

$roleOptions = [];
if ($canCreateAdminSindicato) {
    $roleOptions[] = ['value' => 'admin_sindicato', 'label' => 'Admin Sindicato'];
}
$roleOptions[] = ['value' => 'operador_sindicato', 'label' => 'Operador Sindicato'];
?>

<style>
    .sindg-logo-preview {
        align-items: center;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 8px;
        display: flex;
        height: 88px;
        justify-content: center;
        overflow: hidden;
    }
    .sindg-logo-preview img {
        max-height: 72px;
        max-width: 100%;
        object-fit: contain;
    }
    .institutional-tab-toolbar {
        align-items: center;
        background: var(--tblr-bg-surface);
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        display: flex;
        gap: .75rem;
        justify-content: space-between;
        margin-bottom: 1rem;
        padding: .75rem 1rem;
    }
    .institutional-section-toggle {
        min-width: 5.75rem;
    }
    .boleto-text-map {
        display: grid;
        gap: .75rem;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    }
    .boleto-text-panel {
        background: var(--tblr-bg-surface-secondary, #f8fafc);
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        padding: .75rem;
    }
    .boleto-text-panel-title {
        font-weight: 600;
        margin-bottom: .5rem;
    }
    .boleto-text-panel dl {
        display: grid;
        gap: .35rem .75rem;
        grid-template-columns: minmax(92px, auto) 1fr;
        margin: 0;
    }
    .boleto-text-panel dt {
        color: var(--tblr-secondary);
        font-size: .75rem;
        font-weight: 600;
    }
    .boleto-text-panel dd {
        font-size: .8125rem;
        margin: 0;
    }
    .boleto-field-group {
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        padding: 1rem;
    }
    .boleto-field-group-title {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        margin-bottom: .75rem;
    }
    .operator-permissions-category {
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        overflow: hidden;
    }
    .operator-permissions-category + .operator-permissions-category {
        margin-top: .75rem;
    }
    .operator-permissions-category-header {
        align-items: center;
        background: var(--tblr-bg-surface-secondary, #f8fafc);
        border: 0;
        display: flex;
        justify-content: space-between;
        padding: .75rem 1rem;
        width: 100%;
    }
    .operator-permissions-category-header[aria-expanded="true"] .operator-permissions-chevron {
        transform: rotate(90deg);
    }
    .operator-permissions-category-body {
        padding: 1rem;
    }
    .operator-permissions-grid .form-check {
        border: 1px solid var(--tblr-border-color);
        border-radius: 8px;
        height: 100%;
        padding: .75rem .75rem .75rem 2.25rem;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Institucional</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist" id="institucionalTabs">
                    <?php if ($hasPerfil): ?>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-perfil"
                           class="nav-link<?= $firstTab === 'perfil' ? ' active' : '' ?>"
                           data-bs-toggle="tab"
                           role="tab"
                           aria-selected="<?= $firstTab === 'perfil' ? 'true' : 'false' ?>">
                            Perfil do Sindicato
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-portal"
                           class="nav-link"
                           data-bs-toggle="tab"
                           role="tab"
                           aria-selected="false">
                            Portal Público
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($hasEquipe): ?>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-equipe"
                           class="nav-link<?= $firstTab === 'equipe' ? ' active' : '' ?>"
                           data-bs-toggle="tab"
                           role="tab"
                           aria-selected="<?= $firstTab === 'equipe' ? 'true' : 'false' ?>">
                            Equipe do Sindicato
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($hasPerfil): ?>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-boletos"
                           class="nav-link"
                           data-bs-toggle="tab"
                           role="tab"
                           aria-selected="false">
                            Boletos e Textos
                        </a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-email"
                           class="nav-link"
                           data-bs-toggle="tab"
                           role="tab"
                           aria-selected="false">
                            E-mail e SMTP
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">

                    <?php if ($hasPerfil): ?>
                    <!-- ── ABA: Perfil do Sindicato ─────────────────────────────────── -->
                    <div class="tab-pane<?= $firstTab === 'perfil' ? ' active show' : '' ?>"
                         id="tab-perfil" role="tabpanel">

                        <div id="profileAlert" class="alert d-none mb-3" role="alert"></div>

                        <div class="institutional-tab-toolbar">
                            <div>
                                <div class="fw-semibold">Perfil institucional</div>
                                <div class="text-secondary small">Salva identificação, endereço, contato e identidade visual.</div>
                            </div>
                            <?php if ($canManageProfile): ?>
                            <button class="btn btn-primary btn-sm" id="saveProfileBtn" type="button">Salvar perfil</button>
                            <?php endif; ?>
                        </div>

                        <div class="row row-cards">

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Identificação</h3>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="true">Recolher</button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-5">
                                                <label class="form-label required" for="p_name">Nome</label>
                                                <input class="form-control" id="p_name" type="text" maxlength="150">
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label" for="p_nome_fantasia">Nome Fantasia</label>
                                                <input class="form-control" id="p_nome_fantasia" type="text" maxlength="180">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="p_inscricao_estadual">Inscrição Estadual</label>
                                                <input class="form-control" id="p_inscricao_estadual" type="text" maxlength="30">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_codigo_sindical">Código sindical</label>
                                                <input class="form-control" id="p_codigo_sindical" type="text" maxlength="19" placeholder="000.000.000.00000-0">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_grcsu_category">Categoria GRCSU</label>
                                                <select class="form-select" id="p_grcsu_category">
                                                    <option value="">Inferir pelo tipo</option>
                                                    <option value="patronal">Patronal/Empregador</option>
                                                    <option value="empregados">Empregados</option>
                                                    <option value="prof_liberal">Prof. Liberal</option>
                                                    <option value="autonomos">Autônomos</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">CNPJ</label>
                                                <input class="form-control" id="p_cnpj" type="text" readonly tabindex="-1">
                                                <div class="form-hint">Alteração controlada pela SHZ.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Endereço</h3>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-md-2">
                                                <label class="form-label" for="p_zip_code">CEP</label>
                                                <input class="form-control" id="p_zip_code" type="text" maxlength="9" placeholder="00000-000">
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label" for="p_address">Logradouro</label>
                                                <input class="form-control" id="p_address" type="text" maxlength="255">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="p_address_number">Número</label>
                                                <input class="form-control" id="p_address_number" type="text" maxlength="20">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_address_complement">Complemento</label>
                                                <input class="form-control" id="p_address_complement" type="text" maxlength="100">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="p_district">Bairro</label>
                                                <input class="form-control" id="p_district" type="text" maxlength="100">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="p_city">Cidade</label>
                                                <input class="form-control" id="p_city" type="text" maxlength="100">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="p_state">UF</label>
                                                <input class="form-control text-uppercase" id="p_state" type="text" maxlength="2" placeholder="SP">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <div>
                                            <h3 class="card-title">Contato</h3>
                                            <div class="card-subtitle">
                                                Dados públicos do sindicato. Podem aparecer em boletos, relatórios, mala direta e documentos institucionais. A aba E-mail/SMTP controla apenas o servidor de envio.
                                            </div>
                                        </div>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_phone">Telefone</label>
                                                <input class="form-control" id="p_phone" type="text" maxlength="30" placeholder="(00) 00000-0000">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_fax">Celular</label>
                                                <input class="form-control" id="p_fax" type="text" maxlength="30" placeholder="(00) 00000-0000">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_email">E-mail institucional</label>
                                                <input class="form-control" id="p_email" type="email" maxlength="180">
                                                <div class="form-hint">Contato geral do sindicato. Usado como fallback quando não houver e-mail específico de contribuições.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_contribution_email">E-mail de contribuições</label>
                                                <input class="form-control" id="p_contribution_email" type="email" maxlength="180">
                                                <div class="form-hint">Prioritário no boleto e nas comunicações financeiras.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="p_site">Site</label>
                                                <input class="form-control" id="p_site" type="text" maxlength="255" placeholder="www.sindicato.org.br">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Identidade visual</h3>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <label class="form-label">Uso da logo</label>
                                                <div class="form-selectgroup">
                                                    <label class="form-selectgroup-item">
                                                        <input class="form-selectgroup-input" type="radio" name="p_logo_mode" id="p_logo_mode_single" value="single" checked>
                                                        <span class="form-selectgroup-label">Usar a mesma logo em todo o sistema</span>
                                                    </label>
                                                    <label class="form-selectgroup-item">
                                                        <input class="form-selectgroup-input" type="radio" name="p_logo_mode" id="p_logo_mode_custom" value="custom">
                                                        <span class="form-selectgroup-label">Usar logos diferentes</span>
                                                    </label>
                                                </div>
                                                <div class="form-hint">Se usar a mesma logo, relatórios e boletos reaproveitam a logo do sistema sem salvar imagens duplicadas.</div>
                                            </div>
                                            <div class="col-md-4" data-logo-scope="system">
                                                <label class="form-label" for="p_logo_file">Logo do sistema</label>
                                                <div class="sindg-logo-preview mb-2"><img id="p_logo_preview" alt="Logo do sistema" class="d-none"></div>
                                                <input type="hidden" id="p_logo">
                                                <input class="form-control" id="p_logo_file" type="file" accept="image/png,image/jpeg,image/webp">
                                                <div class="form-hint">Usada na interface do SindG.</div>
                                            </div>
                                            <div class="col-md-4" data-logo-scope="custom">
                                                <label class="form-label" for="p_logo_report_file">Logo de relatórios</label>
                                                <div class="sindg-logo-preview mb-2"><img id="p_logo_report_preview" alt="Logo de relatórios" class="d-none"></div>
                                                <input type="hidden" id="p_logo_report">
                                                <input class="form-control" id="p_logo_report_file" type="file" accept="image/png,image/jpeg,image/webp">
                                                <div class="form-hint">Usada em relatórios e documentos formais.</div>
                                            </div>
                                            <div class="col-md-4" data-logo-scope="custom">
                                                <label class="form-label" for="p_logo_boleto_file">Logo de boletos</label>
                                                <div class="sindg-logo-preview mb-2"><img id="p_logo_boleto_preview" alt="Logo de boletos" class="d-none"></div>
                                                <input type="hidden" id="p_logo_boleto">
                                                <input class="form-control" id="p_logo_boleto_file" type="file" accept="image/png,image/jpeg,image/webp">
                                                <div class="form-hint">Se vazio, o boleto usa a logo de relatórios ou a logo do sistema.</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasPerfil): ?>
                    <!-- ── ABA: Portal Público ──────────────────────────────────────── -->
                    <div class="tab-pane" id="tab-portal" role="tabpanel">
                        <div id="publicPortalAlert" class="alert d-none mb-3" role="alert"></div>

                        <div class="institutional-tab-toolbar">
                            <div>
                                <div class="fw-semibold">Portal público de boletos</div>
                                <div class="text-secondary small">Esse ano é o único exercício exibido no portal público de boletos; em branco, o portal mostra todos.</div>
                            </div>
                            <?php if ($canManageProfile): ?>
                            <button class="btn btn-primary btn-sm" id="savePublicPortalDisplaySettingsButton" type="button">Salvar portal</button>
                            <?php endif; ?>
                        </div>

                        <div class="row row-cards">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <div>
                                            <h3 class="card-title">Link e exibição</h3>
                                            <div class="card-subtitle">Link público para consulta de boletos disponibilizados pela SHZ.</div>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="d-flex flex-column flex-md-row gap-3 align-items-md-center justify-content-between mb-3">
                                            <div>
                                                <div class="text-secondary small mb-1" id="publicPortalStatusLabel">Carregando status do portal...</div>
                                                <a href="#" id="tenantPublicPortalLink" target="_blank" rel="noopener" class="text-break d-none"></a>
                                            </div>
                                            <div class="d-flex gap-2">
                                                <button class="btn btn-outline-primary btn-sm d-none" type="button" id="copyTenantPublicPortalLinkButton">Copiar link</button>
                                                <a class="btn btn-primary btn-sm d-none" href="#" target="_blank" rel="noopener" id="openTenantPublicPortalLinkButton">Abrir portal</a>
                                            </div>
                                        </div>
                                        <div class="row g-3 align-items-end">
                                            <div class="col-md-4">
                                                <label class="form-label" for="publicPortalContactEmailMode">E-mails exibidos no portal</label>
                                                <select class="form-select" id="publicPortalContactEmailMode">
                                                    <option value="none">Não exibir e-mails</option>
                                                    <option value="institutional">Apenas e-mail institucional</option>
                                                    <option value="contribution">Apenas e-mail de contribuições</option>
                                                    <option value="both">Exibir os dois e-mails</option>
                                                </select>
                                                <div class="form-hint">Não altera SMTP/remetente de envio.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="publicPortalCurrentExerciseYear">Exercício vigente</label>
                                                <input class="form-control" id="publicPortalCurrentExerciseYear" type="number" inputmode="numeric" min="1990" max="2100" step="1" placeholder="Ex.: 2026">
                                                <div class="form-hint">De 1990 a 2100. Deixe vazio para limpar.</div>
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label">Dados de contato exibidos no rodapé</label>
                                                <div class="d-flex flex-wrap gap-3">
                                                    <label class="form-check mb-0">
                                                        <input class="form-check-input" id="publicPortalShowAddress" type="checkbox">
                                                        <span class="form-check-label">Endereço</span>
                                                    </label>
                                                    <label class="form-check mb-0">
                                                        <input class="form-check-input" id="publicPortalShowPhone" type="checkbox">
                                                        <span class="form-check-label">Telefone</span>
                                                    </label>
                                                    <label class="form-check mb-0">
                                                        <input class="form-check-input" id="publicPortalShowMobile" type="checkbox">
                                                        <span class="form-check-label">Celular</span>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <div>
                                            <h3 class="card-title">Uso do portal</h3>
                                            <div class="card-subtitle">Consultas por CNPJ no link público de boletos (documento mascarado).</div>
                                        </div>
                                        <div class="card-options d-flex flex-wrap gap-2 align-items-center">
                                            <select class="form-select form-select-sm w-auto" id="publicPortalUsageDays" aria-label="Período das estatísticas">
                                                <option value="7">Últimos 7 dias</option>
                                                <option value="30" selected>Últimos 30 dias</option>
                                                <option value="90">Últimos 90 dias</option>
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary" type="button" id="publicPortalNotFoundPrintButton" title="Lista o CNPJ completo; na primeira vez pode levar cerca de 1 minuto enquanto recupera consultas antigas">Relatório não cadastrados</button>
                                            <button class="btn btn-sm btn-outline-primary" type="button" id="refreshPublicPortalUsageButton">Atualizar</button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="text-secondary small" id="publicPortalUsageLoading">Carregando estatísticas...</div>
                                        <div id="publicPortalUsageContent" class="d-none">
                                            <div class="row g-3 mb-3">
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">Consultas</div>
                                                    <div class="h2 mb-0" id="publicPortalUsageTotal">0</div>
                                                </div>
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">CNPJs distintos</div>
                                                    <div class="h2 mb-0" id="publicPortalUsageDistinct">0</div>
                                                </div>
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">Com cobrança</div>
                                                    <div class="h2 mb-0 text-green" id="publicPortalUsageWithCharges">0</div>
                                                </div>
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">Sem cobrança</div>
                                                    <div class="h2 mb-0" id="publicPortalUsageWithoutCharges">0</div>
                                                </div>
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">Não cadastrado</div>
                                                    <div class="h2 mb-0" id="publicPortalUsageNotFound">0</div>
                                                </div>
                                                <div class="col-6 col-md-4 col-lg-2">
                                                    <div class="subheader">Outros</div>
                                                    <div class="h2 mb-0 text-muted" id="publicPortalUsageOther">0</div>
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
                                                    <tbody id="publicPortalUsageRecentRows"></tbody>
                                                </table>
                                            </div>
                                            <div class="form-hint mt-2" id="publicPortalUsageEmptyHint"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasPerfil): ?>
                    <div class="tab-pane" id="tab-boletos" role="tabpanel">
                        <div id="boletoTemplateAlert" class="alert d-none mb-3" role="alert"></div>

                        <div class="institutional-tab-toolbar">
                            <div>
                                <div class="fw-semibold">Configuração de boletos</div>
                                <div class="text-secondary small">Salva identidade de impressão e textos institucionais do boleto.</div>
                            </div>
                            <?php if ($canManageProfile): ?>
                            <button class="btn btn-primary btn-sm" id="saveBoletoTemplateBtn" type="button">Salvar textos</button>
                            <?php endif; ?>
                        </div>

                        <div class="row row-cards">
                            <div class="col-12">
                                <div class="alert alert-info">
                                    <strong>Textos institucionais do boleto.</strong>
                                    As instruções curtas em Tipos de Contribuição continuam sendo instruções de cedente/banco. Use esta aba para a carta/informativo que aparece antes da ficha bancária.
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Configuração geral</h3>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="true">Recolher</button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-md-5">
                                                <label class="form-label" for="bt_template_key">Template global de impressão</label>
                                                <select class="form-select" id="bt_template_key"></select>
                                                <div class="form-hint">Templates estruturais são aprovados pela SHZ. O sindicato edita identidade e textos.</div>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="bt_primary_color">Cor principal</label>
                                                <input class="form-control form-control-color" id="bt_primary_color" type="color" value="#F97316">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Exibição</label>
                                                <div class="form-selectgroup">
                                                    <label class="form-selectgroup-item">
                                                        <input class="form-selectgroup-input" id="bt_show_logo" type="checkbox" checked>
                                                        <span class="form-selectgroup-label">Logo no boleto</span>
                                                    </label>
                                                    <label class="form-selectgroup-item">
                                                        <input class="form-selectgroup-input" id="bt_show_union_code" type="checkbox" checked>
                                                        <span class="form-selectgroup-label">Código sindical</span>
                                                    </label>
                                                    <label class="form-selectgroup-item">
                                                        <input class="form-selectgroup-input" id="bt_show_contribution_email" type="checkbox" checked>
                                                        <span class="form-selectgroup-label">Exibir e-mail de contribuições no boleto</span>
                                                    </label>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="bt_header_note">Texto institucional do cabeçalho</label>
                                                <textarea class="form-control" id="bt_header_note" rows="4" placeholder="Ex.: Aprovado pelo Ministério do Trabalho em carta sindical..."></textarea>
                                                <div class="form-hint">Complementa os dados estruturados do Perfil do Sindicato.</div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="bt_footer_text">Rodapé institucional</label>
                                                <textarea class="form-control" id="bt_footer_text" rows="3"></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Textos por tipo de contribuição</h3>
                                        <div class="card-options">
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <div class="boleto-text-map">
                                                    <div class="boleto-text-panel">
                                                        <div class="boleto-text-panel-title">Boleto comum</div>
                                                        <dl>
                                                            <dt>Antes</dt>
                                                            <dd>Texto antes da tabela</dd>
                                                            <dt>Correção</dt>
                                                            <dd>Texto de multa/juros após vencimento</dd>
                                                            <dt>Depois</dt>
                                                            <dd>Texto após a tabela</dd>
                                                            <dt>Banco</dt>
                                                            <dd>Chamada da tabela nas instruções bancárias</dd>
                                                        </dl>
                                                    </div>
                                                    <div class="boleto-text-panel">
                                                        <div class="boleto-text-panel-title">Guia Caixa/GRCSU</div>
                                                        <dl>
                                                            <dt>Mensagem</dt>
                                                            <dd>Texto antes da tabela + Texto após a tabela + Chamada da tabela</dd>
                                                            <dt>Instruções</dt>
                                                            <dd>Texto de multa/juros após vencimento</dd>
                                                        </dl>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label" for="bt_contribution_type">Tipo de contribuição</label>
                                                <select class="form-select" id="bt_contribution_type"></select>
                                            </div>
                                            <div class="col-md-7 d-flex align-items-end">
                                                <label class="form-check mb-2">
                                                    <input class="form-check-input" id="bt_show_rates_table" type="checkbox" checked>
                                                    <span class="form-check-label">Preparar exibição da tabela CCT no boleto</span>
                                                </label>
                                                <div class="form-hint ms-2 mb-2">A tabela visual entra no template Araraquara; os textos já são usados na segunda via.</div>
                                            </div>
                                            <div class="col-12">
                                                <div class="boleto-field-group">
                                                    <div class="boleto-field-group-title">
                                                        <div class="fw-semibold">Mensagem da guia Caixa/GRCSU</div>
                                                        <span class="badge bg-blue-lt text-blue">Mensagem destinada ao contribuinte</span>
                                                    </div>
                                                    <div class="row g-3">
                                                        <div class="col-12">
                                                            <label class="form-label" for="bt_intro_text">Texto antes da tabela</label>
                                                            <textarea class="form-control" id="bt_intro_text" rows="5" placeholder="Encaminhamos abaixo a tabela com os valores da {contribution_type}, referente exercício {exercise_year}..."></textarea>
                                                            <div class="form-hint">No boleto comum, aparece antes da tabela. Na guia Caixa/GRCSU, é a primeira parte da mensagem ao contribuinte.</div>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label" for="bt_after_table_text">Texto após a tabela</label>
                                                            <textarea class="form-control" id="bt_after_table_text" rows="7"></textarea>
                                                            <div class="form-hint">No boleto comum, aparece após a tabela. Na guia Caixa/GRCSU, entra na mensagem ao contribuinte.</div>
                                                        </div>
                                                        <div class="col-12">
                                                            <label class="form-label" for="bt_bank_instruction_table_text">Chamada da tabela</label>
                                                            <input class="form-control" id="bt_bank_instruction_table_text" maxlength="160" placeholder="SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO">
                                                            <div class="form-hint">No boleto comum, aparece nas instruções bancárias. Na guia Caixa/GRCSU, fecha a mensagem ao contribuinte.</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <div class="boleto-field-group">
                                                    <div class="boleto-field-group-title">
                                                        <div class="fw-semibold">Instruções da guia Caixa/GRCSU</div>
                                                        <span class="badge bg-orange-lt text-orange">Ficha de compensação</span>
                                                    </div>
                                                    <label class="form-label" for="bt_late_payment_text">Texto de multa/juros após vencimento</label>
                                                    <textarea class="form-control" id="bt_late_payment_text" rows="3"></textarea>
                                                    <div class="form-hint">No boleto comum, orienta multa e juros após o vencimento. Na guia Caixa/GRCSU, preenche o bloco Instruções.</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasPerfil): ?>
                    <div class="tab-pane" id="tab-email" role="tabpanel">
                        <div id="smtpSettingsAlert" class="alert d-none mb-3" role="alert"></div>

                        <div class="institutional-tab-toolbar">
                            <div>
                                <div class="fw-semibold">E-mail institucional</div>
                                <div class="text-secondary small">Configura SMTP, templates e destinatários de comunicações.</div>
                            </div>
                        </div>

                        <div class="row row-cards">
                            <div class="col-12">
                                <div class="alert alert-info">
                                    <strong>Configuração de envio por tenant.</strong>
                                    Use esta aba para definir a conta de saída do sindicato. O SMTP será usado por comunicações futuras da Mala Direta; e-mails de login e infraestrutura SHZ não usam esta configuração.
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Conta de envio</h3>
                                        <div class="card-options">
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-primary btn-sm js-save-smtp" id="saveSmtpSettingsBtn" type="button">Salvar SMTP</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="true">Recolher</button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row g-3">
                                            <div class="col-12 d-flex flex-wrap gap-4">
                                                <div>
                                                    <label class="form-check mb-0">
                                                        <input class="form-check-input" id="smtp_enabled" type="checkbox">
                                                        <span class="form-check-label">Liberar esta conta para enviar e-mail</span>
                                                    </label>
                                                    <div class="form-hint">Controla envios transacionais (boletos, notificações). Desabilitado = nenhum e-mail é enviado.</div>
                                                </div>
                                                <div>
                                                    <label class="form-check mb-0">
                                                        <input class="form-check-input" id="smtp_allow_mailing" type="checkbox">
                                                        <span class="form-check-label">Permitir uso pela Mala Direta</span>
                                                    </label>
                                                    <div class="form-hint">Autoriza campanhas de Mala Direta. Envios de boleto não exigem esta opção.</div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="smtp_from_name">Nome da conta de e-mail</label>
                                                <input class="form-control" id="smtp_from_name" maxlength="150" placeholder="Ex.: Contribuições Sindicato">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="smtp_from_email">Endereço de e-mail da conta de envio</label>
                                                <input class="form-control" id="smtp_from_email" type="email" maxlength="180" placeholder="contribuicoes@sindicato.org.br">
                                                <div class="form-hint">Use o <strong>mesmo domínio do usuário SMTP</strong> — domínios diferentes causam rejeição ou spam.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="smtp_reply_to_email">Responder para</label>
                                                <input class="form-control" id="smtp_reply_to_email" type="email" maxlength="180">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Servidor SMTP</h3>
                                        <div class="card-options">
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-sm" id="testSmtpSettingsBtn" type="button">Testar conexão</button>
                                            <?php endif; ?>
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-primary btn-sm js-save-smtp" type="button">Salvar SMTP</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-md-5">
                                                <label class="form-label" for="smtp_host">Servidor de saída (SMTP)</label>
                                                <input class="form-control" id="smtp_host" maxlength="255" placeholder="mail.sindicato.org.br">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="smtp_port">Porta</label>
                                                <input class="form-control" id="smtp_port" type="number" min="1" max="65535" value="587">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="smtp_encryption">Conexão</label>
                                                <select class="form-select" id="smtp_encryption">
                                                    <option value="tls">TLS</option>
                                                    <option value="ssl">SSL</option>
                                                    <option value="none">Sem criptografia</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3 d-flex align-items-end">
                                                <label class="form-check mb-2">
                                                    <input class="form-check-input" id="smtp_auth_required" type="checkbox" checked>
                                                    <span class="form-check-label">Exigir autenticação</span>
                                                </label>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="smtp_username">Usuário SMTP</label>
                                                <input class="form-control" id="smtp_username" maxlength="180" autocomplete="off">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="smtp_password">Senha SMTP</label>
                                                <input class="form-control" id="smtp_password" type="password" maxlength="255" autocomplete="new-password" placeholder="Deixe em branco para manter a senha atual">
                                                <div class="form-hint" id="smtpPasswordHint">Nenhuma senha configurada.</div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-check">
                                                    <input class="form-check-input" id="smtp_clear_password" type="checkbox">
                                                    <span class="form-check-label">Remover senha SMTP salva</span>
                                                </label>
                                            </div>
                                            <div class="col-12">
                                                <div class="alert alert-secondary mb-0">
                                                    POP/IMAP e caixa de entrada não fazem parte do SindG. Respostas devem ser acompanhadas no provedor de e-mail do sindicato; aqui configuramos apenas o SMTP de saída para campanhas, fila, logs e opt-out.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Limites de envio</h3>
                                        <div class="card-options">
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-primary btn-sm js-save-smtp" type="button">Salvar SMTP</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="smtp_mailing_process_limit">Mala Direta: e-mails por processamento</label>
                                                <input class="form-control" id="smtp_mailing_process_limit" type="number" min="1" max="500" value="20">
                                                <div class="form-hint">Define quantos itens da fila serão tentados por clique em "Processar fila" ou execução do worker. Ajuste conforme o limite do provedor.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="smtp_boleto_email_batch_limit">Boletos: limite por envio em lote</label>
                                                <input class="form-control" id="smtp_boleto_email_batch_limit" type="number" min="1" max="2000" value="300">
                                                <div class="form-hint">Controla quantos boletos em aberto/parciais entram em cada envio em lote. Se o provedor retornar limite excedido, reduza este número.</div>
                                            </div>
                                            <div class="col-12">
                                                <div class="alert alert-warning mb-0">
                                                    O SindG registra tentativas aceitas e erros retornados pelo SMTP, mas não garante entrega na caixa de entrada. Limites por hora/dia continuam sendo regra do provedor de e-mail.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body d-flex flex-wrap gap-2 align-items-center">
                                        <span class="badge bg-secondary-lt text-secondary" id="smtpTestStatus">Não testado</span>
                                        <span class="text-secondary" id="smtpTestMessage">Salve a configuração SMTP e use "Testar conexão" para validar o envio.</span>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Template de E-mail de Boleto</h3>
                                        <div class="card-options">
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-outline-secondary btn-sm d-none" id="resetBoletoEmailTypeTemplateBtn" type="button">Usar padrão</button>
                                            <button class="btn btn-primary btn-sm" id="saveBoletoEmailSettingsBtn" type="button">Salvar template</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <p class="text-muted small mb-3">Personalize o e-mail enviado com cada boleto. O padrão cobre qualquer tipo sem texto próprio. Variáveis disponíveis: <span id="boletoEmailVarsList"></span></p>
                                        <div id="boletoEmailSettingsAlert" class="alert d-none mb-3" role="alert"></div>
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <label class="form-label" for="be_template_scope">Texto do e-mail</label>
                                                <select class="form-select" id="be_template_scope">
                                                    <option value="0">Padrão (todos os tipos)</option>
                                                </select>
                                                <div class="form-hint">Cada tipo de contribuição pode ter assunto, texto, botão e assinatura próprios. Tipos sem texto continuam neste padrão. Destinatário e agrupamento não mudam por tipo.</div>
                                                <div class="d-flex flex-wrap gap-1 mt-2" id="be_type_template_badges"></div>
                                            </div>
                                            <div class="col-12 d-none" id="be_type_scope_hint">
                                                <div class="alert alert-info mb-0">Destinatário, políticas de e-mail, cópia ao contribuinte e agrupamento valem para todos os tipos. Eles são editados em “Padrão (todos os tipos)”.</div>
                                            </div>
                                            <div class="col-12 d-none" id="be_type_inherit_hint">
                                                <div class="alert alert-light border mb-0" id="be_type_inherit_hint_text">Este tipo ainda usa o texto padrão. Salvar grava um texto só para ele.</div>
                                            </div>
                                            <div class="col-md-8">
                                                <label class="form-label" for="be_default_subject" id="be_subject_label">Assunto padrão</label>
                                                <input class="form-control" id="be_default_subject" maxlength="255" placeholder="Boleto de Contribuição — Vcto {vencimento}">
                                                <div class="form-hint" id="be_subject_hint">Pré-preenchido no envio individual. No lote, cada boleto usa o próprio tipo, salvo se o operador escrever outro assunto.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="be_button_label">Label do botão</label>
                                                <input class="form-control" id="be_button_label" maxlength="100" placeholder="Visualizar / Imprimir Boleto">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="be_intro_text">Texto introdutório</label>
                                                <textarea class="form-control" id="be_intro_text" rows="3" placeholder="Ex.: Prezados {contribuinte}, segue seu boleto para pagamento."></textarea>
                                                <div class="form-hint">Exibido após a saudação, antes dos dados do boleto. No envio individual, uma mensagem digitada substitui só aquele disparo.</div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="be_signature_text">Assinatura</label>
                                                <textarea class="form-control" id="be_signature_text" rows="2" placeholder="Ex.: Atenciosamente, {sindicato}."></textarea>
                                            </div>
                                            <div class="col-12 be-global-field">
                                                <label class="form-label" for="be_email_recipient">Destinatário dos boletos por e-mail</label>
                                                <select class="form-select" id="be_email_recipient">
                                                    <option value="company">E-mail do contribuinte</option>
                                                    <option value="accountant">E-mail do escritório de contabilidade (fallback: contribuinte)</option>
                                                </select>
                                                <div class="form-hint">Define qual endereço recebe boletos individuais e em lote. Quando "escritório" e o escritório não tem e-mail, usa o e-mail do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4 be-global-field">
                                                <label class="form-label" for="be_company_email_policy">E-mails do contribuinte</label>
                                                <select class="form-select" id="be_company_email_policy">
                                                    <option value="email_1">Apenas e-mail 1</option>
                                                    <option value="email_2">Apenas e-mail 2</option>
                                                    <option value="email_3">Apenas e-mail 3</option>
                                                    <option value="all">Todos os e-mails válidos</option>
                                                </select>
                                                <div class="form-hint">Usa os 3 campos do cadastro do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4 be-global-field">
                                                <label class="form-label" for="be_accountant_email_policy">Contatos do escritório</label>
                                                <select class="form-select" id="be_accountant_email_policy">
                                                    <option value="primary">Contato principal</option>
                                                    <option value="general">Campo geral do cadastro</option>
                                                    <option value="all">Todos os contatos válidos</option>
                                                </select>
                                                <div class="form-hint">Usa o contato principal, o campo geral do cadastro ou todos os contatos válidos do escritório.</div>
                                            </div>
                                            <div class="col-md-4 d-flex align-items-end be-global-field">
                                                <label class="form-check mb-2">
                                                    <input class="form-check-input" id="be_include_company_copy" type="checkbox">
                                                    <span class="form-check-label">Copiar contribuinte quando enviar ao escritório</span>
                                                </label>
                                            </div>
                                            <div class="col-12 be-global-field">
                                                <label class="form-check">
                                                    <input class="form-check-input" id="be_send_grouped_pdf" type="checkbox">
                                                    <span class="form-check-label">Agrupar boletos ao escritório</span>
                                                </label>
                                                <div class="form-hint">
                                                    Disponível com destinatário &quot;escritório&quot;. Envia <strong>um link por pacote</strong> com até 100 boletos na mesma página (impressão no navegador). Acima de 100, divide em partes (assunto 1/2, 2/2). Cópias ao contribuinte continuam com link individual por boleto.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header">
                                        <h3 class="card-title">Mala Direta — Destinatário</h3>
                                        <div class="card-options">
                                            <?php if ($canManageProfile): ?>
                                            <button class="btn btn-primary btn-sm" id="saveMailingSettingsBtn" type="button">Salvar preferência</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <div id="mailingSettingsAlert" class="alert d-none mb-3" role="alert"></div>
                                        <div class="row g-3">
                                            <div class="col-12">
                                                <label class="form-label" for="ml_email_recipient">Destinatário das campanhas de e-mail</label>
                                                <select class="form-select" id="ml_email_recipient">
                                                    <option value="company">E-mail do contribuinte</option>
                                                    <option value="accountant">E-mail do escritório de contabilidade (fallback: contribuinte)</option>
                                                </select>
                                                <div class="form-hint">Define o destinatário ao criar campanhas de Mala Direta. Quando "escritório" e o escritório não tem e-mail, usa o e-mail do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="ml_company_email_policy">E-mails do contribuinte</label>
                                                <select class="form-select" id="ml_company_email_policy">
                                                    <option value="email_1">Apenas e-mail 1</option>
                                                    <option value="email_2">Apenas e-mail 2</option>
                                                    <option value="email_3">Apenas e-mail 3</option>
                                                    <option value="all">Todos os e-mails válidos</option>
                                                </select>
                                                <div class="form-hint">Usa os 3 campos do cadastro do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="ml_accountant_email_policy">Contatos do escritório</label>
                                                <select class="form-select" id="ml_accountant_email_policy">
                                                    <option value="primary">Contato principal</option>
                                                    <option value="general">Campo geral do cadastro</option>
                                                    <option value="all">Todos os contatos válidos</option>
                                                </select>
                                                <div class="form-hint">Usa o contato principal, o campo geral do cadastro ou todos os contatos válidos do escritório.</div>
                                            </div>
                                            <div class="col-md-4 d-flex align-items-end">
                                                <label class="form-check mb-2">
                                                    <input class="form-check-input" id="ml_include_company_copy" type="checkbox">
                                                    <span class="form-check-label">Copiar contribuinte quando enviar ao escritório</span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($hasEquipe): ?>
                    <!-- ── ABA: Equipe do Sindicato ────────────────────────────────── -->
                    <div class="tab-pane<?= $firstTab === 'equipe' ? ' active show' : '' ?>"
                         id="tab-equipe" role="tabpanel">

                        <div class="row g-2 align-items-center mb-3">
                            <div class="col">
                                <h3 class="card-title mb-0">Identity Hub — Usuários do Sindicato</h3>
                            </div>
                            <div class="col-auto">
                                <button class="btn btn-primary" id="openCreateUserModalButton">+ Novo Usuário</button>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-5">
                                        <label class="form-label" for="usersSearch">Busca rápida</label>
                                        <input id="usersSearch" class="form-control" type="search" placeholder="Nome ou e-mail">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="usersRoleFilter">Perfil</label>
                                        <select id="usersRoleFilter" class="form-select">
                                            <option value="">Todos</option>
                                            <option value="admin_sindicato">Admin Sindicato</option>
                                            <option value="operador_sindicato">Operador Sindicato</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4 text-md-end">
                                        <span class="text-secondary fs-5" id="usersCountLabel">0 usuários</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card">
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table" data-sindg-paginated>
                                    <thead>
                                    <tr>
                                        <th>Nome</th>
                                        <th>E-mail</th>
                                        <th>Perfil</th>
                                        <th>Status</th>
                                        <th class="w-1">Ações</th>
                                    </tr>
                                    </thead>
                                    <tbody id="usersTableBody"></tbody>
                                </table>
                            </div>
                        </div>

                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($hasEquipe): ?>
<!-- Modais fora do card para evitar problemas de z-index/overflow -->
<div class="modal modal-blur fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="userForm">
            <input type="hidden" id="editing_user_id" name="editing_user_id" value="">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle">Novo Usuário</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Nome</label>
                        <input class="form-control" id="name" name="name" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">E-mail</label>
                        <input class="form-control" id="email" name="email" type="email" required>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-info mb-0" role="status">
                            O titular receberá um convite de uso único e curta duração para definir a própria senha.
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="role">Perfil</label>
                        <select class="form-select" id="role" name="role">
                            <?php foreach ($roleOptions as $option): ?>
                                <option value="<?= htmlspecialchars($option['value']) ?>"><?= htmlspecialchars($option['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php if ($showLicenseUsage): ?>
                    <div class="alert alert-secondary mt-3 py-2 mb-0 d-flex align-items-center justify-content-between">
                        <span id="licenseUsageText">Você possui 0 de 0 licenças de usuário utilizadas.</span>
                        <span class="badge bg-secondary-lt text-secondary" id="licenseUsageBadge">Plano</span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveUserButton">Salvar</button>
            </div>
        </form>
    </div>
</div>

<div class="modal modal-blur fade" id="passwordResultModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Senha Temporária Gerada</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-secondary mb-2">Esta senha é exibida apenas uma vez.</p>
                <input class="form-control" id="generatedPasswordField" readonly>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Ok</button>
            </div>
        </div>
    </div>
</div>

<?php if ($canManageOperatorPermissions): ?>
<div class="modal modal-blur fade" id="operatorPermissionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" id="operatorPermissionsForm">
            <div class="modal-header">
                <h5 class="modal-title">Permissões do Operador</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="operatorPermissionUserId" value="">
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
                    <div>
                        <div class="fw-semibold" id="operatorPermissionUserInfo">-</div>
                        <div class="text-secondary small" id="operatorPermissionSummary">Permissões disponíveis para este operador.</div>
                    </div>
                    <div class="btn-list">
                        <button type="button" class="btn btn-sm" id="expandOperatorPermissionGroupsButton">Expandir</button>
                        <button type="button" class="btn btn-sm" id="collapseOperatorPermissionGroupsButton">Recolher</button>
                    </div>
                </div>
                <div id="operatorPermissionCheckboxes"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="saveOperatorPermissionsButton">Salvar permissões</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($hasPerfil): ?>
<script>
    (function () {
        const canManageProfile = <?= $canManageProfile ? 'true' : 'false' ?>;
        const profileAlert = document.getElementById('profileAlert');
        const boletoTemplateAlert = document.getElementById('boletoTemplateAlert');
        const smtpSettingsAlert = document.getElementById('smtpSettingsAlert');
        const boletoTemplateState = {settings: {}, templates: [], contribution_types: [], currentTypeId: ''};

        function showProfileAlert(message, type) {
            if (typeof showToast === 'function') {
                showToast(message);
                return;
            }

            profileAlert.className = `alert alert-${type} mb-3`;
            profileAlert.textContent = message;
            profileAlert.classList.remove('d-none');
            profileAlert.scrollIntoView({behavior: 'smooth', block: 'nearest'});
        }

        function showProfileToast(message, type = 'info') {
            if (typeof showToast === 'function') {
                showToast(message);
                return;
            }

            showProfileAlert(message, type === 'danger' ? 'danger' : 'success');
        }

        function showBoletoTemplateAlert(message, type) {
            if (typeof showToast === 'function') {
                showToast(message);
                return;
            }

            if (!boletoTemplateAlert) return;
            boletoTemplateAlert.className = `alert alert-${type} mb-3`;
            boletoTemplateAlert.textContent = message;
            boletoTemplateAlert.classList.remove('d-none');
            boletoTemplateAlert.scrollIntoView({behavior: 'smooth', block: 'nearest'});
        }

        function showSmtpAlert(message, type) {
            if (typeof showToast === 'function') {
                showToast(message);
                return;
            }

            if (!smtpSettingsAlert) return;
            smtpSettingsAlert.className = `alert alert-${type} mb-3`;
            smtpSettingsAlert.textContent = message;
            smtpSettingsAlert.classList.remove('d-none');
            smtpSettingsAlert.scrollIntoView({behavior: 'smooth', block: 'nearest'});
        }

        function showPublicPortalNotice(message, type) {
            showSettingsToast(message, document.getElementById('publicPortalAlert'), type);
        }

        function showSettingsToast(message, fallbackAlert, type = 'info') {
            if (typeof showToast === 'function') {
                showToast(message);
                return;
            }

            if (!fallbackAlert) return;
            fallbackAlert.className = 'alert mb-3 alert-' + (type === 'danger' ? 'danger' : 'success');
            fallbackAlert.textContent = message;
            fallbackAlert.classList.remove('d-none');
        }

        function fill(id, value) {
            const el = document.getElementById(id);
            if (el) el.value = value ?? '';
        }

        function val(id) {
            return (document.getElementById(id)?.value ?? '').trim();
        }

        function formatPhone(value) {
            const digits = value.replace(/\D/g, '').slice(0, 11);
            if (digits.length === 0) return '';
            if (digits.length <= 2) return `(${digits}`;
            if (digits.length <= 6) return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
            if (digits.length <= 10) return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
            return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7)}`;
        }

        function formatCodigoSindical(value) {
            const digits = value.replace(/\D/g, '').slice(0, 15);
            if (digits.length === 0) return '';
            if (digits.length <= 3) return digits;
            if (digits.length <= 6) return `${digits.slice(0, 3)}.${digits.slice(3)}`;
            if (digits.length <= 9) return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6)}`;
            if (digits.length <= 14) return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}.${digits.slice(9)}`;
            return `${digits.slice(0, 3)}.${digits.slice(3, 6)}.${digits.slice(6, 9)}.${digits.slice(9, 14)}-${digits.slice(14)}`;
        }

        function dateTimeLabel(value) {
            if (!value) return 'Sem vencimento';
            const raw = String(value).replace(' ', 'T');
            const date = new Date(raw);
            if (Number.isNaN(date.getTime())) return String(value);
            return date.toLocaleDateString('pt-BR');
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

        let publicPortalUsageRequestId = 0;

        function portalUsageDateTime(value) {
            const raw = String(value || '').replace(' ', 'T');
            const date = new Date(raw);
            if (Number.isNaN(date.getTime())) {
                return String(value || '—');
            }
            return date.toLocaleString('pt-BR');
        }

        function portalUsageOutcomeLabel(outcome) {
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

        function renderPublicPortalUsage(data) {
            const loading = document.getElementById('publicPortalUsageLoading');
            const content = document.getElementById('publicPortalUsageContent');
            const summary = data?.summary || {};
            const recent = Array.isArray(data?.recent) ? data.recent : [];
            const days = Number(data?.period_days || 30);

            if (loading) {
                loading.classList.add('d-none');
            }
            if (content) {
                content.classList.remove('d-none');
            }

            const setCount = (id, value) => {
                const el = document.getElementById(id);
                if (el) {
                    el.textContent = Number(value || 0).toLocaleString('pt-BR');
                }
            };

            setCount('publicPortalUsageTotal', summary.total_searches);
            setCount('publicPortalUsageDistinct', summary.distinct_documents);
            setCount('publicPortalUsageWithCharges', summary.with_charges);
            setCount('publicPortalUsageWithoutCharges', summary.without_charges);
            setCount('publicPortalUsageNotFound', summary.not_found);
            const other = Number(summary.other || 0)
                + Number(summary.duplicate_document || 0);
            setCount('publicPortalUsageOther', other);

            const tbody = document.getElementById('publicPortalUsageRecentRows');
            const emptyHint = document.getElementById('publicPortalUsageEmptyHint');
            if (tbody) {
                if (recent.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-muted">Nenhuma consulta registrada no período.</td></tr>';
                } else {
                    tbody.innerHTML = recent.map((row) => {
                        const doc = escapeHtml(row.document_masked || '—');
                        const outcome = escapeHtml(portalUsageOutcomeLabel(row.outcome));
                        const count = Number(row.result_count || 0);
                        return `<tr>
                            <td class="text-nowrap">${escapeHtml(portalUsageDateTime(row.created_at))}</td>
                            <td>${doc}</td>
                            <td>${outcome}</td>
                            <td class="text-end">${count > 0 ? count.toLocaleString('pt-BR') : '—'}</td>
                        </tr>`;
                    }).join('');
                }
            }
            if (emptyHint) {
                const notFound = Number(summary.not_found || 0);
                emptyHint.textContent = summary.total_searches > 0
                    ? (notFound > 0
                        ? `Período: últimos ${days} dias. Use «Relatório não cadastrados» para o CNPJ completo (a primeira geração pode demorar um pouco).`
                        : `Período: últimos ${days} dias.`)
                    : `Nenhuma busca no portal nos últimos ${days} dias.`;
            }
        }

        function loadPublicPortalUsage() {
            const requestId = ++publicPortalUsageRequestId;
            const loading = document.getElementById('publicPortalUsageLoading');
            const content = document.getElementById('publicPortalUsageContent');
            const days = Number(document.getElementById('publicPortalUsageDays')?.value || 30);
            if (loading) {
                loading.textContent = 'Carregando estatísticas...';
                loading.classList.remove('d-none');
            }
            if (content) {
                content.classList.add('d-none');
            }

            fetch(`/api/settings/public-portal/usage/?days=${encodeURIComponent(String(days))}`)
                .then((response) => response.json())
                .then((payload) => {
                    if (requestId !== publicPortalUsageRequestId) {
                        return;
                    }
                    if (!payload.success) {
                        if (loading) {
                            loading.textContent = payload.message || 'Não foi possível carregar as estatísticas.';
                            loading.classList.remove('d-none');
                        }
                        if (content) {
                            content.classList.add('d-none');
                        }
                        return;
                    }
                    try {
                        renderPublicPortalUsage(payload.data || {});
                    } catch (error) {
                        if (loading) {
                            loading.textContent = 'Não foi possível exibir as estatísticas.';
                            loading.classList.remove('d-none');
                        }
                        if (content) {
                            content.classList.add('d-none');
                        }
                    }
                })
                .catch(() => {
                    if (requestId !== publicPortalUsageRequestId) {
                        return;
                    }
                    if (loading) {
                        loading.textContent = 'Não foi possível carregar as estatísticas.';
                        loading.classList.remove('d-none');
                    }
                    if (content) {
                        content.classList.add('d-none');
                    }
                });
        }

        function renderPublicPortal(portal) {
            const status = document.getElementById('publicPortalStatusLabel');
            const link = document.getElementById('tenantPublicPortalLink');
            const copyButton = document.getElementById('copyTenantPublicPortalLinkButton');
            const openButton = document.getElementById('openTenantPublicPortalLinkButton');
            const url = String(portal?.url || '');
            const enabled = Number(portal?.enabled || 0) === 1 && url !== '';

            if (status) {
                status.textContent = enabled
                    ? 'Portal público habilitado para este sindicato.'
                    : 'Portal público ainda não habilitado pela SHZ.';
            }
            if (link) {
                link.href = enabled ? url : '#';
                link.textContent = enabled ? url : '';
                link.classList.toggle('d-none', !enabled);
            }
            if (copyButton) {
                copyButton.classList.toggle('d-none', !enabled);
                copyButton.dataset.portalUrl = enabled ? url : '';
            }
            if (openButton) {
                openButton.classList.toggle('d-none', !enabled);
                openButton.href = enabled ? url : '#';
            }
            fill('publicPortalContactEmailMode', portal?.contact_email_mode || 'contribution');
            fill('publicPortalCurrentExerciseYear', portal?.current_exercise_year || '');
            setChecked('publicPortalShowAddress', portal?.show_address || 0);
            setChecked('publicPortalShowPhone', portal?.show_phone || 0);
            setChecked('publicPortalShowMobile', portal?.show_mobile || 0);
        }

        function savePublicPortalDisplaySettings() {
            const btn = document.getElementById('savePublicPortalDisplaySettingsButton');
            if (!btn) return;
            btn.disabled = true;
            btn.textContent = 'Salvando...';

            const currentExerciseYear = val('publicPortalCurrentExerciseYear');
            if (currentExerciseYear !== '' && (!/^\d{4}$/.test(currentExerciseYear) || Number(currentExerciseYear) < 1990 || Number(currentExerciseYear) > 2100)) {
                showPublicPortalNotice('Informe um exercício vigente entre 1990 e 2100, ou deixe em branco para listar todos os anos.', 'danger');
                btn.disabled = false;
                btn.textContent = 'Salvar portal';
                return;
            }

            fetch('/api/settings/public-portal/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    contact_email_mode: val('publicPortalContactEmailMode') || 'contribution',
                    show_address: checked('publicPortalShowAddress'),
                    show_phone: checked('publicPortalShowPhone'),
                    show_mobile: checked('publicPortalShowMobile'),
                    current_exercise_year: currentExerciseYear,
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    if (payload.success) {
                        showPublicPortalNotice(payload.message || 'Preferências do portal salvas.', 'success');
                        const current = payload.data || {};
                        fill('publicPortalContactEmailMode', current.contact_email_mode || 'contribution');
                        fill('publicPortalCurrentExerciseYear', current.current_exercise_year || '');
                        setChecked('publicPortalShowAddress', current.show_address || 0);
                        setChecked('publicPortalShowPhone', current.show_phone || 0);
                        setChecked('publicPortalShowMobile', current.show_mobile || 0);
                    } else {
                        showPublicPortalNotice(payload.message || 'Não foi possível salvar as preferências do portal.', 'danger');
                    }
                })
                .catch(() => showPublicPortalNotice('Falha na comunicação com o servidor.', 'danger'))
                .finally(() => {
                    btn.disabled = false;
                    btn.textContent = 'Salvar portal';
                });
        }

        function setLogo(slot, path) {
            fill(`p_${slot}`, path || '');
            const preview = document.getElementById(`p_${slot}_preview`);
            if (!preview) return;
            preview.src = path || '';
            preview.classList.toggle('d-none', !path);
        }

        function logoMode() {
            return document.querySelector('input[name="p_logo_mode"]:checked')?.value || 'single';
        }

        function setLogoMode(mode) {
            const normalized = mode === 'custom' ? 'custom' : 'single';
            const input = document.getElementById(`p_logo_mode_${normalized}`);
            if (input) input.checked = true;

            document.querySelectorAll('[data-logo-scope="custom"]').forEach((el) => {
                el.classList.toggle('d-none', normalized !== 'custom');
            });

            if (normalized === 'single') {
                setLogo('logo_report', '');
                setLogo('logo_boleto', '');
            }
        }

        function uploadLogo(slot, file) {
            const form = new FormData();
            form.append('slot', slot);
            form.append('logo', file);

            return fetch('/api/settings/profile-logo/', {
                method: 'POST',
                body: form,
            })
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showProfileToast(payload.message || 'Não foi possível enviar a logo.', 'danger');
                        return;
                    }

                    setLogo(slot, payload.data?.path || '');
                    profileAlert?.classList.add('d-none');
                    showProfileToast(payload.message || 'Logo enviada com sucesso.', 'success');
                })
                .catch(() => showProfileToast('Falha ao enviar a logo.', 'danger'));
        }

        function bindLogoUpload(slot) {
            const input = document.getElementById(`p_${slot}_file`);
            if (!input) return;

            input.addEventListener('change', () => {
                const file = input.files && input.files[0] ? input.files[0] : null;
                if (!file) return;
                uploadLogo(slot, file).finally(() => {
                    input.value = '';
                });
            });
        }

        function checked(id) {
            return document.getElementById(id)?.checked ? 1 : 0;
        }

        function setChecked(id, value) {
            const el = document.getElementById(id);
            if (el) el.checked = Number(value) === 1;
        }

        function currentBoletoType() {
            return boletoTemplateState.contribution_types.find((item) => String(item.id) === String(boletoTemplateState.currentTypeId)) || null;
        }

        function syncCurrentBoletoType() {
            const item = currentBoletoType();
            if (!item) return;

            item.intro_text = val('bt_intro_text');
            item.late_payment_text = val('bt_late_payment_text');
            item.after_table_text = val('bt_after_table_text');
            item.bank_instruction_table_text = cleanBankInstructionTableText(val('bt_bank_instruction_table_text')) || 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO';
            item.show_rates_table = checked('bt_show_rates_table');
        }

        function fillBoletoType(typeId) {
            boletoTemplateState.currentTypeId = String(typeId || '');
            const item = currentBoletoType();
            fill('bt_intro_text', item?.intro_text || '');
            fill('bt_late_payment_text', item?.late_payment_text || '');
            fill('bt_after_table_text', item?.after_table_text || '');
            fill('bt_bank_instruction_table_text', item?.bank_instruction_table_text || 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO');
            setChecked('bt_show_rates_table', item ? item.show_rates_table : 1);
        }

        function renderBoletoTemplate() {
            const settings = boletoTemplateState.settings || {};
            const templateSelect = document.getElementById('bt_template_key');
            if (templateSelect) {
                const templates = boletoTemplateState.templates || [];
                templateSelect.innerHTML = templates.length
                    ? templates.map((item) => `<option value="${String(item.template_key || '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]))}">${String(item.name || item.template_key || '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]))}${Number(item.is_default) === 1 ? ' (padrão)' : ''}</option>`).join('')
                    : '<option value="legacy_a4">Boleto A4 com carta institucional</option>';
                fill('bt_template_key', settings.template_key || 'legacy_a4');
            }
            fill('bt_primary_color', settings.primary_color || '#F97316');
            fill('bt_header_note', settings.header_note || '');
            fill('bt_footer_text', settings.footer_text || '');
            setChecked('bt_show_logo', settings.show_logo ?? 1);
            setChecked('bt_show_union_code', settings.show_union_code ?? 1);
            setChecked('bt_show_contribution_email', settings.show_contribution_email ?? 1);

            const select = document.getElementById('bt_contribution_type');
            if (!select) return;

            const items = boletoTemplateState.contribution_types || [];
            select.innerHTML = items.length
                ? items.map((item) => `<option value="${item.id}">${String(item.description || '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]))}</option>`).join('')
                : '<option value="">Nenhum tipo ativo</option>';

            fillBoletoType(items[0]?.id || '');
        }

        function loadBoletoTemplate() {
            fetch('/api/settings/boleto-template/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showBoletoTemplateAlert(payload.message || 'Erro ao carregar textos do boleto.', 'danger');
                        return;
                    }

                    boletoTemplateState.settings = payload.data?.settings || {};
                    boletoTemplateState.templates = payload.data?.templates || [];
                    boletoTemplateState.contribution_types = payload.data?.contribution_types || [];
                    renderBoletoTemplate();
                })
                .catch(() => showBoletoTemplateAlert('Não foi possível carregar textos do boleto.', 'danger'));
        }

        function renderSmtpSettings(settings) {
            setChecked('smtp_enabled', settings.enabled ?? 0);
            setChecked('smtp_allow_mailing', settings.allow_mailing ?? 0);
            setChecked('smtp_auth_required', settings.auth_required ?? 1);
            fill('smtp_from_name', settings.from_name || '');
            fill('smtp_from_email', settings.from_email || '');
            fill('smtp_reply_to_email', settings.reply_to_email || '');
            fill('smtp_host', settings.smtp_host || '');
            fill('smtp_port', settings.smtp_port || 587);
            fill('smtp_username', settings.smtp_username || '');
            fill('smtp_password', '');
            setChecked('smtp_clear_password', 0);
            fill('smtp_encryption', settings.encryption || 'tls');
            fill('smtp_mailing_process_limit', settings.mailing_process_limit || 20);
            fill('smtp_boleto_email_batch_limit', settings.boleto_email_batch_limit || 300);

            const hint = document.getElementById('smtpPasswordHint');
            if (hint) {
                hint.textContent = settings.password_configured
                    ? 'Senha configurada. Deixe em branco para manter a senha atual.'
                    : 'Nenhuma senha configurada.';
            }

            const status = document.getElementById('smtpTestStatus');
            const message = document.getElementById('smtpTestMessage');
            const testStatus = settings.last_test_status || 'not_tested';
            if (status) {
                status.className = testStatus === 'success'
                    ? 'badge bg-green-lt text-green'
                    : (testStatus === 'error' ? 'badge bg-red-lt text-red' : 'badge bg-secondary-lt text-secondary');
                status.textContent = testStatus === 'success' ? 'Teste OK' : (testStatus === 'error' ? 'Erro no teste' : 'Não testado');
            }
            if (message) {
                message.textContent = settings.last_test_message || 'Salve a configuração SMTP e use "Testar conexão" para validar o envio.';
            }
        }

        function loadSmtpSettings() {
            fetch('/api/settings/smtp/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showSmtpAlert(payload.message || 'Erro ao carregar SMTP.', 'danger');
                        return;
                    }
                    renderSmtpSettings(payload.data || {});
                })
                .catch(() => showSmtpAlert('Não foi possível carregar SMTP.', 'danger'));
        }

        function saveSmtpSettings() {
            const btns = document.querySelectorAll('.js-save-smtp');
            btns.forEach((btn) => {
                btn.disabled = true;
                btn.textContent = 'Salvando…';
            });
            smtpSettingsAlert?.classList.add('d-none');

            fetch('/api/settings/smtp/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    enabled: checked('smtp_enabled'),
                    allow_mailing: checked('smtp_allow_mailing'),
                    from_name: val('smtp_from_name'),
                    from_email: val('smtp_from_email'),
                    reply_to_email: val('smtp_reply_to_email'),
                    smtp_host: val('smtp_host'),
                    smtp_port: Number(val('smtp_port') || 0),
                    smtp_username: val('smtp_username'),
                    smtp_password: document.getElementById('smtp_password')?.value || '',
                    clear_password: checked('smtp_clear_password'),
                    encryption: val('smtp_encryption') || 'tls',
                    auth_required: checked('smtp_auth_required'),
                    mailing_process_limit: Number(val('smtp_mailing_process_limit') || 20),
                    boleto_email_batch_limit: Number(val('smtp_boleto_email_batch_limit') || 300),
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showSmtpAlert(payload.message || (payload.success ? 'SMTP salvo.' : 'Erro ao salvar SMTP.'), payload.success ? 'success' : 'danger');
                    if (payload.success) {
                        loadSmtpSettings();
                    }
                })
                .catch(() => showSmtpAlert('Falha na comunicação com o servidor.', 'danger'))
                .finally(() => {
                    btns.forEach((btn) => {
                        btn.disabled = false;
                        btn.textContent = 'Salvar SMTP';
                    });
                });
        }

        function testSmtpSettings() {
            const btn = document.getElementById('testSmtpSettingsBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Testando…';
            }
            smtpSettingsAlert?.classList.add('d-none');

            fetch('/api/settings/smtp/test/', {
                method: 'POST',
                headers: {'Accept': 'application/json'},
            })
                .then((r) => r.json())
                .then((payload) => {
                    showSmtpAlert(payload.message || (payload.success ? 'SMTP testado.' : 'Falha no teste SMTP.'), payload.success ? 'success' : 'danger');
                    loadSmtpSettings();
                })
                .catch(() => showSmtpAlert('Falha na comunicação com o servidor.', 'danger'))
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Testar conexão';
                    }
                });
        }

        const boletoEmailState = {settings: {}, typeTemplates: []};

        function boletoEmailCategoryLabel(category) {
            if (category === 'sindical') return 'Sindical';
            if (category === 'patronal') return 'Patronal';
            if (category === 'outro') return 'Outro';
            return '';
        }

        function selectedBoletoEmailTypeId() {
            return Number(document.getElementById('be_template_scope')?.value || 0);
        }

        function boletoEmailTypeById(typeId) {
            return boletoEmailState.typeTemplates.find((item) => Number(item.contribution_type_id) === Number(typeId)) || null;
        }

        function renderBoletoEmailScope() {
            const select = document.getElementById('be_template_scope');
            if (!select) return;
            const current = select.value || '0';
            const options = ['<option value="0">Padrão (todos os tipos)</option>'];
            boletoEmailState.typeTemplates.forEach((item) => {
                const category = boletoEmailCategoryLabel(item.category);
                const marks = [];
                if (category) marks.push(category);
                if (Number(item.has_template) === 1) marks.push('texto próprio');
                if (Number(item.status) !== 1) marks.push('inativo');
                const suffix = marks.length ? ` — ${marks.join(' · ')}` : '';
                options.push(`<option value="${Number(item.contribution_type_id)}">${escapeHtml(item.description || 'Tipo')}${escapeHtml(suffix)}</option>`);
            });
            select.innerHTML = options.join('');
            const stillThere = Array.from(select.options).some((option) => option.value === current);
            select.value = stillThere ? current : '0';

            const badges = document.getElementById('be_type_template_badges');
            if (badges) {
                const own = boletoEmailState.typeTemplates.filter((item) => Number(item.has_template) === 1);
                badges.innerHTML = own.length
                    ? own.map((item) => `<span class="badge bg-blue-lt text-blue">${escapeHtml(item.description || 'Tipo')}</span>`).join('')
                    : '<span class="text-muted small">Nenhum tipo com texto próprio. Todos usam o padrão.</span>';
            }
        }

        function fillBoletoEmailFields() {
            const typeId = selectedBoletoEmailTypeId();
            const settings = boletoEmailState.settings || {};
            const type = typeId > 0 ? boletoEmailTypeById(typeId) : null;
            const own = type && Number(type.has_template) === 1;
            const source = own ? type : settings;
            fill('be_default_subject', source.default_subject || '');
            fill('be_intro_text', source.intro_text || '');
            fill('be_button_label', source.button_label || '');
            fill('be_signature_text', source.signature_text || '');

            const subjectLabel = document.getElementById('be_subject_label');
            if (subjectLabel) subjectLabel.textContent = typeId > 0 ? 'Assunto deste tipo' : 'Assunto padrão';
            const subjectHint = document.getElementById('be_subject_hint');
            if (subjectHint) {
                subjectHint.textContent = typeId > 0
                    ? 'Usado nos boletos deste tipo. Variáveis como {vencimento} continuam iguais às do padrão.'
                    : 'Vale para tipos sem texto próprio. No lote, cada boleto usa o próprio tipo, salvo se o operador escrever outro assunto.';
            }

            document.querySelectorAll('.be-global-field').forEach((field) => {
                field.classList.toggle('d-none', typeId > 0);
            });
            document.getElementById('be_type_scope_hint')?.classList.toggle('d-none', typeId <= 0);
            const inherit = document.getElementById('be_type_inherit_hint');
            const inheritText = document.getElementById('be_type_inherit_hint_text');
            if (inherit) inherit.classList.toggle('d-none', typeId <= 0 || own);
            if (inheritText && type && !own) {
                inheritText.textContent = `${type.description || 'Este tipo'} ainda usa o texto padrão. Os campos mostram esse texto para você editar. Salvar grava um texto só deste tipo.`;
            }
            const resetBtn = document.getElementById('resetBoletoEmailTypeTemplateBtn');
            if (resetBtn) resetBtn.classList.toggle('d-none', !own);
            const saveBtn = document.getElementById('saveBoletoEmailSettingsBtn');
            if (saveBtn && saveBtn.textContent !== 'Salvando…') {
                saveBtn.textContent = typeId > 0 ? 'Salvar texto deste tipo' : 'Salvar template';
            }
        }

        function loadBoletoEmailSettings() {
            const scope = document.getElementById('be_template_scope');
            const keep = scope?.value || '0';
            fetch('/api/settings/boleto-email/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) { return; }
                    boletoEmailState.settings = payload.data?.settings || {};
                    boletoEmailState.typeTemplates = Array.isArray(payload.data?.type_templates) ? payload.data.type_templates : [];
                    const s = boletoEmailState.settings;
                    const sel = document.getElementById('be_email_recipient');
                    if (sel) sel.value = s.email_recipient || 'company';
                    const companyPolicy = document.getElementById('be_company_email_policy');
                    if (companyPolicy) companyPolicy.value = s.company_email_policy || 'email_1';
                    const accountantPolicy = document.getElementById('be_accountant_email_policy');
                    if (accountantPolicy) accountantPolicy.value = s.accountant_email_policy || 'primary';
                    const includeCopy = document.getElementById('be_include_company_copy');
                    if (includeCopy) includeCopy.checked = Number(s.include_company_copy || 0) === 1;
                    const groupedPdf = document.getElementById('be_send_grouped_pdf');
                    if (groupedPdf) groupedPdf.checked = Number(s.send_grouped_pdf || 0) === 1;
                    const varsList = document.getElementById('boletoEmailVarsList');
                    if (varsList && payload.data?.variables) {
                        varsList.textContent = payload.data.variables.join('  ');
                    }
                    renderBoletoEmailScope();
                    if (scope) scope.value = keep;
                    if (scope && scope.value !== keep) scope.value = '0';
                    fillBoletoEmailFields();
                })
                .catch(() => {});
        }

        function saveBoletoEmailSettings() {
            const btn = document.getElementById('saveBoletoEmailSettingsBtn');
            const alert = document.getElementById('boletoEmailSettingsAlert');
            const typeId = selectedBoletoEmailTypeId();
            if (btn) { btn.disabled = true; btn.textContent = 'Salvando…'; }
            if (alert) { alert.classList.add('d-none'); }

            const body = {
                default_subject: val('be_default_subject'),
                intro_text: val('be_intro_text'),
                button_label: val('be_button_label'),
                signature_text: val('be_signature_text'),
            };
            if (typeId > 0) {
                body.contribution_type_id = typeId;
            } else {
                body.email_recipient = document.getElementById('be_email_recipient')?.value || 'company';
                body.company_email_policy = document.getElementById('be_company_email_policy')?.value || 'email_1';
                body.accountant_email_policy = document.getElementById('be_accountant_email_policy')?.value || 'primary';
                body.include_company_copy = document.getElementById('be_include_company_copy')?.checked ? 1 : 0;
                body.send_grouped_pdf = document.getElementById('be_send_grouped_pdf')?.checked ? 1 : 0;
            }

            fetch('/api/settings/boleto-email/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(body),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showSettingsToast(
                        payload.message || (payload.success ? 'Salvo.' : 'Erro ao salvar.'),
                        alert,
                        payload.success ? 'success' : 'danger'
                    );
                    if (payload.success) { loadBoletoEmailSettings(); }
                })
                .catch(() => {
                    showSettingsToast('Falha na comunicação com o servidor.', alert, 'danger');
                })
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = typeId > 0 ? 'Salvar texto deste tipo' : 'Salvar template';
                    }
                });
        }

        function resetBoletoEmailTypeTemplate() {
            const typeId = selectedBoletoEmailTypeId();
            const type = boletoEmailTypeById(typeId);
            if (typeId <= 0 || !type || Number(type.has_template) !== 1) return;
            const alert = document.getElementById('boletoEmailSettingsAlert');
            const btn = document.getElementById('resetBoletoEmailTypeTemplateBtn');
            if (btn) btn.disabled = true;
            fetch('/api/settings/boleto-email/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    contribution_type_id: typeId,
                    delete_template: 1,
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showSettingsToast(
                        payload.message || (payload.success ? 'Tipo voltou ao padrão.' : 'Erro ao remover.'),
                        alert,
                        payload.success ? 'success' : 'danger'
                    );
                    if (payload.success) loadBoletoEmailSettings();
                })
                .catch(() => showSettingsToast('Falha na comunicação com o servidor.', alert, 'danger'))
                .finally(() => {
                    if (btn) btn.disabled = false;
                });
        }

        function loadMailingSettings() {
            fetch('/api/settings/mailing/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) { return; }
                    const s = payload.data?.settings || {};
                    const sel = document.getElementById('ml_email_recipient');
                    if (sel) sel.value = s.email_recipient || 'company';
                    const companyPolicy = document.getElementById('ml_company_email_policy');
                    if (companyPolicy) companyPolicy.value = s.company_email_policy || 'email_1';
                    const accountantPolicy = document.getElementById('ml_accountant_email_policy');
                    if (accountantPolicy) accountantPolicy.value = s.accountant_email_policy || 'primary';
                    const includeCopy = document.getElementById('ml_include_company_copy');
                    if (includeCopy) includeCopy.checked = Number(s.include_company_copy || 0) === 1;
                })
                .catch(() => {});
        }

        function saveMailingSettings() {
            const btn = document.getElementById('saveMailingSettingsBtn');
            const alert = document.getElementById('mailingSettingsAlert');
            if (btn) { btn.disabled = true; btn.textContent = 'Salvando…'; }
            if (alert) { alert.classList.add('d-none'); }

            fetch('/api/settings/mailing/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    email_recipient: document.getElementById('ml_email_recipient')?.value || 'company',
                    company_email_policy: document.getElementById('ml_company_email_policy')?.value || 'email_1',
                    accountant_email_policy: document.getElementById('ml_accountant_email_policy')?.value || 'primary',
                    include_company_copy: document.getElementById('ml_include_company_copy')?.checked ? 1 : 0,
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showSettingsToast(
                        payload.message || (payload.success ? 'Salvo.' : 'Erro ao salvar.'),
                        alert,
                        payload.success ? 'success' : 'danger'
                    );
                    if (payload.success) { loadMailingSettings(); }
                })
                .catch(() => {
                    showSettingsToast('Falha na comunicação com o servidor.', alert, 'danger');
                })
                .finally(() => {
                    if (btn) { btn.disabled = false; btn.textContent = 'Salvar preferência'; }
                });
        }

        function saveBoletoTemplate() {
            syncCurrentBoletoType();
            const btn = document.getElementById('saveBoletoTemplateBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Salvando…';
            }
            boletoTemplateAlert?.classList.add('d-none');

            fetch('/api/settings/boleto-template/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    settings: {
                        template_key: val('bt_template_key') || 'legacy_a4',
                        primary_color: val('bt_primary_color') || '#F97316',
                        header_note: val('bt_header_note'),
                        footer_text: val('bt_footer_text'),
                        show_logo: checked('bt_show_logo'),
                        show_union_code: checked('bt_show_union_code'),
                        show_contribution_email: checked('bt_show_contribution_email'),
                    },
                    contribution_texts: boletoTemplateState.contribution_types.map((item) => ({
                        contribution_type_id: Number(item.id),
                        intro_text: item.intro_text || '',
                        late_payment_text: item.late_payment_text || '',
                        after_table_text: item.after_table_text || '',
                        bank_instruction_table_text: cleanBankInstructionTableText(item.bank_instruction_table_text || 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO'),
                        show_rates_table: Number(item.show_rates_table ?? 1),
                    })),
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showBoletoTemplateAlert(payload.message || (payload.success ? 'Textos salvos.' : 'Erro ao salvar.'), payload.success ? 'success' : 'danger');
                })
                .catch(() => showBoletoTemplateAlert('Falha na comunicação com o servidor.', 'danger'))
                .finally(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Salvar textos';
                    }
                });
        }

        function loadProfile() {
            fetch('/api/settings/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showProfileAlert(payload.message || 'Erro ao carregar perfil.', 'danger');
                        return;
                    }
                    const t = payload.data || {};
                    fill('p_name', t.name);
                    fill('p_nome_fantasia', t.nome_fantasia);
                    fill('p_inscricao_estadual', t.inscricao_estadual);
                    fill('p_codigo_sindical', t.codigo_sindical);
                    fill('p_grcsu_category', t.grcsu_category);
                    fill('p_cnpj', window.SindGCnpjLookup?.formatCnpj(t.cnpj) || t.cnpj);
                    fill('p_zip_code', t.zip_code);
                    fill('p_address', t.address);
                    fill('p_address_number', t.address_number);
                    fill('p_address_complement', t.address_complement);
                    fill('p_district', t.district);
                    fill('p_city', t.city);
                    fill('p_state', t.state);
                    fill('p_phone', t.phone);
                    fill('p_fax', t.fax);
                    fill('p_email', t.email);
                    fill('p_contribution_email', t.contribution_email);
                    fill('p_site', t.site);
                    setLogo('logo', t.logo);
                    setLogo('logo_report', t.logo_report);
                    setLogo('logo_boleto', t.logo_boleto);
                    setLogoMode((t.logo_report || t.logo_boleto) ? 'custom' : 'single');
                    renderPublicPortal(t.public_boleto_portal || {});
                })
                .catch(() => showProfileAlert('Não foi possível carregar o perfil.', 'danger'));
        }

        document.querySelectorAll('#tab-perfil input, #tab-perfil select, #tab-perfil textarea, #tab-portal input, #tab-portal select, #tab-portal textarea, #tab-boletos input, #tab-boletos select, #tab-boletos textarea, #tab-email input, #tab-email select, #tab-email textarea').forEach((field) => {
            if (!canManageProfile) {
                field.disabled = true;
            }
        });

        ['logo', 'logo_report', 'logo_boleto'].forEach(bindLogoUpload);
        document.getElementById('bt_contribution_type')?.addEventListener('change', (event) => {
            syncCurrentBoletoType();
            fillBoletoType(event.target.value);
        });
        ['bt_intro_text', 'bt_late_payment_text', 'bt_after_table_text', 'bt_bank_instruction_table_text'].forEach((id) => {
            document.getElementById(id)?.addEventListener('input', syncCurrentBoletoType);
        });
        document.getElementById('bt_show_rates_table')?.addEventListener('change', syncCurrentBoletoType);
        document.getElementById('saveBoletoTemplateBtn')?.addEventListener('click', saveBoletoTemplate);
        document.getElementById('savePublicPortalDisplaySettingsButton')?.addEventListener('click', savePublicPortalDisplaySettings);
        document.getElementById('refreshPublicPortalUsageButton')?.addEventListener('click', loadPublicPortalUsage);
        function openPublicPortalNotFoundPrint() {
            const days = Number(document.getElementById('publicPortalUsageDays')?.value || 30);
            const url = `/app/institucional/portal-cnpjs-nao-cadastrados-impressao/?days=${encodeURIComponent(String(days))}`;
            window.open(url, '_blank', 'noopener');
        }

        document.getElementById('publicPortalNotFoundPrintButton')?.addEventListener('click', openPublicPortalNotFoundPrint);
        document.getElementById('publicPortalUsageDays')?.addEventListener('change', loadPublicPortalUsage);
        document.querySelector('a[href="#tab-portal"]')?.addEventListener('shown.bs.tab', loadPublicPortalUsage);
        document.querySelectorAll('.js-save-smtp').forEach((btn) => btn.addEventListener('click', saveSmtpSettings));
        document.getElementById('testSmtpSettingsBtn')?.addEventListener('click', testSmtpSettings);
        document.getElementById('saveBoletoEmailSettingsBtn')?.addEventListener('click', saveBoletoEmailSettings);
        document.getElementById('resetBoletoEmailTypeTemplateBtn')?.addEventListener('click', resetBoletoEmailTypeTemplate);
        document.getElementById('be_template_scope')?.addEventListener('change', fillBoletoEmailFields);
        document.getElementById('saveMailingSettingsBtn')?.addEventListener('click', saveMailingSettings);
        document.getElementById('copyTenantPublicPortalLinkButton')?.addEventListener('click', () => {
            const url = document.getElementById('copyTenantPublicPortalLinkButton')?.dataset.portalUrl || '';
            if (!url) {
                showProfileToast('Portal público ainda não habilitado pela SHZ.');
                return;
            }
            navigator.clipboard?.writeText(url)
                .then(() => showProfileToast('Link do portal copiado.'))
                .catch(() => showProfileToast('Não foi possível copiar o link.'));
        });
        document.querySelectorAll('input[name="p_logo_mode"]').forEach((input) => {
            input.addEventListener('change', () => setLogoMode(logoMode()));
        });

        document.getElementById('p_phone')?.addEventListener('input', function () {
            this.value = formatPhone(this.value);
        });
        document.getElementById('p_fax')?.addEventListener('input', function () {
            this.value = formatPhone(this.value);
        });
        document.getElementById('p_codigo_sindical')?.addEventListener('input', function () {
            this.value = formatCodigoSindical(this.value);
        });

        if (window.SindGCepLookup) {
            window.SindGCepLookup.bind({
                zipSelector: '#p_zip_code',
                fields: {
                    zipCode: '#p_zip_code',
                    address: '#p_address',
                    district: '#p_district',
                    city: '#p_city',
                    uf: '#p_state',
                },
            });
        }
        document.querySelectorAll('[data-sindg-section-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const card = button.closest('.card');
                const body = card?.querySelector(':scope > .card-body');
                if (!body) return;

                const willExpand = body.classList.contains('d-none');
                body.classList.toggle('d-none', !willExpand);
                button.textContent = willExpand ? 'Recolher' : 'Expandir';
                button.setAttribute('aria-expanded', willExpand ? 'true' : 'false');
            });
        });

        function cleanBankInstructionTableText(value) {
            return String(value || '')
                .split(/\r?\n/)
                .map((line) => line.trim())
                .filter((line) => line && !/^Escrit[oó]rio\s*:/i.test(line))
                .join(' ')
                .trim();
        }

        document.getElementById('saveProfileBtn')?.addEventListener('click', () => {
            const btn = document.getElementById('saveProfileBtn');
            btn.disabled = true;
            btn.textContent = 'Salvando…';
            profileAlert.classList.add('d-none');

            fetch('/api/settings/profile/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    name:                     val('p_name'),
                    nome_fantasia:            val('p_nome_fantasia'),
                    inscricao_estadual:       val('p_inscricao_estadual'),
                    codigo_sindical:          val('p_codigo_sindical'),
                    grcsu_category:           val('p_grcsu_category'),
                    logo:                     val('p_logo'),
                    logo_report:              logoMode() === 'custom' ? val('p_logo_report') : '',
                    logo_boleto:              logoMode() === 'custom' ? val('p_logo_boleto') : '',
                    address:                  val('p_address'),
                    address_number:           val('p_address_number'),
                    address_complement:       val('p_address_complement'),
                    district:                 val('p_district'),
                    city:                     val('p_city'),
                    state:                    val('p_state'),
                    zip_code:                 val('p_zip_code'),
                    phone:                    val('p_phone'),
                    fax:                      val('p_fax'),
                    email:                    val('p_email'),
                    contribution_email:       val('p_contribution_email'),
                    site:                     val('p_site'),
                }),
            })
                .then((r) => r.json())
                .then((payload) => {
                    if (payload.success) {
                        showProfileAlert('Perfil salvo com sucesso.', 'success');
                    } else {
                        showProfileAlert(payload.message || 'Erro ao salvar.', 'danger');
                    }
                })
                .catch(() => showProfileAlert('Falha na comunicação com o servidor.', 'danger'))
                .finally(() => {
                    btn.disabled = false;
                    btn.textContent = 'Salvar';
                });
        });

        loadProfile();
        loadBoletoTemplate();
        loadSmtpSettings();
        loadBoletoEmailSettings();
        loadMailingSettings();
    })();
</script>
<?php endif; ?>

<?php if ($hasEquipe): ?>
<script>
    (function () {
        const canUpdateUsers   = <?= $canUpdateUsers ? 'true' : 'false' ?>;
        const canToggleStatus  = <?= $canToggleStatus ? 'true' : 'false' ?>;
        const canResetPassword = <?= $canResetPassword ? 'true' : 'false' ?>;
        const canBlockUsers    = <?= $canBlockUsers ? 'true' : 'false' ?>;
        const canManageOperatorPermissions = <?= $canManageOperatorPermissions ? 'true' : 'false' ?>;
        const canCreateSuperAdmin = false;
        const usersApiBase     = <?= json_encode($usersApiBase) ?>;
        const operatorPermissionsApi = '/api/settings/operator-permissions/';
        const showLicenseUsage = <?= $showLicenseUsage ? 'true' : 'false' ?>;
        const tableColumns     = 5;
        const usersState       = {all: [], filtered: []};
        let createBlockedByLimit = false;
        let currentFormMode = 'create';

        const usersTableBody         = document.getElementById('usersTableBody');
        const usersSearchInput       = document.getElementById('usersSearch');
        const usersRoleFilter        = document.getElementById('usersRoleFilter');
        const usersCountLabel        = document.getElementById('usersCountLabel');
        const openCreateUserModalBtn = document.getElementById('openCreateUserModalButton');
        const userForm               = document.getElementById('userForm');
        const userModal              = bootstrap.Modal.getOrCreateInstance(document.getElementById('userModal'));
        const userModalTitle         = document.getElementById('userModalTitle');
        const editingUserIdInput     = document.getElementById('editing_user_id');
        const saveUserButton         = document.getElementById('saveUserButton');
        const generatedPasswordField = document.getElementById('generatedPasswordField');
        const passwordResultModal    = bootstrap.Modal.getOrCreateInstance(document.getElementById('passwordResultModal'));
        const licenseUsageText       = document.getElementById('licenseUsageText');
        const licenseUsageBadge      = document.getElementById('licenseUsageBadge');
        const operatorPermissionsModalEl = document.getElementById('operatorPermissionsModal');
        const operatorPermissionsModal = operatorPermissionsModalEl ? bootstrap.Modal.getOrCreateInstance(operatorPermissionsModalEl) : null;
        const operatorPermissionsForm = document.getElementById('operatorPermissionsForm');
        const saveOperatorPermissionsButton = document.getElementById('saveOperatorPermissionsButton');

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, (char) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            }[char]));
        }

        function roleBadge(role) {
            if (role === 'super_admin')      return '<span class="badge bg-blue text-blue-fg">Super Admin</span>';
            if (role === 'admin_sindicato')  return '<span class="badge bg-azure text-azure-fg">Admin Sindicato</span>';
            return '<span class="badge bg-green text-green-fg">Operador Sindicato</span>';
        }

        function canManageTarget(user) {
            if (canCreateSuperAdmin) return true;
            return user.role === 'operador_sindicato';
        }

        function canResendPendingInvitation(user) {
            return user.role === 'admin_sindicato' && Boolean(user.invitation_pending);
        }

        function credentialStateLabel(user) {
            if (user.credential_state === 'pending_invitation') return 'Convite pendente';
            if (user.credential_state === 'expired_invitation') return 'Convite expirado';
            return Number(user.status) === 1 ? 'Ativo' : 'Inativo';
        }

        function renderUsers(users) {
            if (!users.length) {
                usersTableBody.innerHTML = `<tr><td colspan="${tableColumns}" class="text-secondary text-center py-4">Nenhum usuário encontrado.</td></tr>`;
                usersCountLabel.textContent = '0 usuários';
                return;
            }

            usersTableBody.innerHTML = users.map((user) => {
                const isActive     = Number(user.status) === 1;
                const manageable   = canManageTarget(user);
                const switchDisabled = !canToggleStatus || !manageable;
                const editDisabled   = !canUpdateUsers || !manageable;
                const resetDisabled  = !canResetPassword || (!manageable && !canResendPendingInvitation(user));
                const resetLabel     = user.invitation_pending ? 'Reenviar convite' : 'Redefinir senha';
                const blockDisabled  = !canBlockUsers || !manageable;
                const permissionsDisabled = !canManageOperatorPermissions || user.role !== 'operador_sindicato';

                return `
                    <tr>
                        <td>${escapeHtml(user.name)}</td>
                        <td>${escapeHtml(user.email)}</td>
                        <td>${roleBadge(user.role)}</td>
                        <td>
                            <label class="form-check form-switch m-0">
                                <input class="form-check-input js-status-toggle" type="checkbox" data-user-id="${user.id}" ${isActive ? 'checked' : ''} ${switchDisabled ? 'disabled' : ''}>
                                <span class="form-check-label">${credentialStateLabel(user)}</span>
                            </label>
                        </td>
                        <td>
                            <div class="sindg-actions">
                                <button class="btn btn-sm btn-icon sindg-action-btn js-action-edit" type="button" data-user-id="${user.id}" title="Editar" data-bs-toggle="tooltip" aria-label="Editar" ${editDisabled ? 'disabled' : ''}>✎</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn js-action-permissions" type="button" data-user-id="${user.id}" title="Permissões" data-bs-toggle="tooltip" aria-label="Permissões" ${permissionsDisabled ? 'disabled' : ''}>☑</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn js-action-reset-password" type="button" data-user-id="${user.id}" title="${resetLabel}" data-bs-toggle="tooltip" aria-label="${resetLabel}" ${resetDisabled ? 'disabled' : ''}>↻</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn btn-outline-danger js-action-block" type="button" data-user-id="${user.id}" title="Bloquear" data-bs-toggle="tooltip" aria-label="Bloquear" ${blockDisabled ? 'disabled' : ''}>×</button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');

            usersCountLabel.textContent = `${users.length} usuário(s)`;
            bindRowEvents();
            window.SindGAction?.refresh(usersTableBody);
        }

        function applyFilters() {
            const search     = (usersSearchInput.value || '').trim().toLowerCase();
            const roleFilter = usersRoleFilter.value;
            usersState.filtered = usersState.all.filter((user) => {
                const matchesRole = roleFilter === '' || user.role === roleFilter;
                const haystack    = `${user.name} ${user.email}`.toLowerCase();
                return matchesRole && (search === '' || haystack.includes(search));
            });
            renderUsers(usersState.filtered);
        }

        function loadUsers() {
            fetch(usersApiBase)
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showToast(payload.message || 'Não foi possível carregar usuários.');
                        return;
                    }
                    usersState.all = Array.isArray(payload.data) ? payload.data : [];
                    applyFilters();
                })
                .catch(() => showToast('Não foi possível carregar usuários.'));
        }

        function refreshUsageHint() {
            if (!showLicenseUsage || !licenseUsageText || !licenseUsageBadge) {
                createBlockedByLimit = false;
                updateSaveState();
                return Promise.resolve();
            }

            return fetch(`${usersApiBase}usage/`)
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        licenseUsageText.textContent = 'Não foi possível calcular licenças.';
                        licenseUsageBadge.textContent = 'Indisponível';
                        createBlockedByLimit = false;
                        updateSaveState();
                        return;
                    }
                    const usage   = payload.data || {};
                    const used    = Number(usage.active_users || 0);
                    const max     = usage.max_users === null || usage.max_users === undefined ? 'Ilimitado' : Number(usage.max_users);
                    const reached = Boolean(usage.limit_reached);
                    licenseUsageText.textContent = `Você possui ${used} de ${max} licenças de usuário utilizadas.`;
                    licenseUsageBadge.textContent = reached ? 'Limite Atingido' : 'Disponível';
                    licenseUsageBadge.className   = reached ? 'badge bg-red-lt text-red' : 'badge bg-green-lt text-green';
                    createBlockedByLimit = reached;
                    updateSaveState();
                })
                .catch(() => {
                    licenseUsageText.textContent = 'Não foi possível calcular licenças.';
                    licenseUsageBadge.textContent = 'Indisponível';
                    createBlockedByLimit = false;
                    updateSaveState();
                });
        }

        function updateSaveState() {
            const blocked = currentFormMode === 'create' && createBlockedByLimit;
            saveUserButton.disabled = blocked;
            saveUserButton.title    = blocked ? 'Limite de usuários atingido para este tenant.' : '';
        }

        function openCreateModal() {
            currentFormMode = 'create';
            userModalTitle.textContent = 'Novo Usuário';
            userForm.reset();
            editingUserIdInput.value = '';
            updateSaveState();
            refreshUsageHint();
            userModal.show();
        }

        function openEditModal(userId) {
            const user = usersState.all.find((item) => Number(item.id) === Number(userId));
            if (!user) {
                showToast('Usuário não encontrado na listagem atual.');
                return;
            }
            currentFormMode = 'edit';
            userModalTitle.textContent = 'Editar Usuário';
            editingUserIdInput.value = String(user.id);
            document.getElementById('name').value  = user.name || '';
            document.getElementById('email').value = user.email || '';
            document.getElementById('role').value  = user.role || 'operador_sindicato';
            createBlockedByLimit = false;
            updateSaveState();
            userModal.show();
        }

        function operatorPermissionCategory(permission) {
            const slug = String(permission.slug || '');
            const name = String(permission.name || '');
            const categories = [
                {key: 'features', label: 'Módulos', match: (s) => s.startsWith('tenant.feature.')},
                {key: 'settings', label: 'Institucional e configurações', match: (s) => s.startsWith('tenant.settings') || s.startsWith('tenant.configuracoes')},
                {key: 'base', label: 'Cadastros base', match: (s) => s.startsWith('tenant.master_data') || s.startsWith('tenant.cct') || s.includes('contribution')},
                {key: 'companies', label: 'Contribuintes e escritórios', match: (s) => s.startsWith('tenant.contribuintes') || s.startsWith('tenant.escritorios')},
                {key: 'billing', label: 'Boletos, guias e arrecadação', match: (s) => s.startsWith('tenant.boletos') || s.startsWith('tenant.arrecadacao')},
                {key: 'repis', label: 'REPIS', match: (s) => s.startsWith('tenant.repis')},
                {key: 'reports', label: 'Relatórios', match: (s) => s.startsWith('tenant.relatorios')},
                {key: 'mailing', label: 'Mala direta', match: (s) => s.startsWith('tenant.mailing')},
                {key: 'csv', label: 'Importação e exportação CSV', match: (s) => s.startsWith('tenant.csv') || name.includes('CSV')},
                {key: 'audit', label: 'Auditoria', match: (s) => s.includes('audit')},
            ];

            return categories.find((category) => category.match(slug)) || {key: 'other', label: 'Outras permissões'};
        }

        function operatorPermissionHelp(slug) {
            const descriptions = {
                'tenant.admin': 'Libera visão administrativa ampla do sindicato. Use para quem precisa administrar módulos, equipe e operações sensíveis.',
                'tenant.dashboard.view': 'Página Dashboard: permite ver KPIs, arrecadação do período, contribuintes ativos/pagantes e gráficos de governança.',
                'tenant.settings.view': 'Configurações > Institucional: permite consultar perfil do sindicato, portal público, equipe, SMTP/e-mail e links públicos, conforme abas liberadas.',
                'tenant.settings.manage': 'Configurações > Institucional: permite salvar alterações no perfil, portal público, identidade visual, textos de boleto, equipe e SMTP quando a aba estiver disponível.',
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

        function operatorPermissionLabel(permission) {
            const slug = String(permission.slug || '');
            const featureLabels = {
                'tenant.feature.relatorios': 'Módulo Relatórios',
                'tenant.feature.arrecadacao': 'Módulo Arrecadação',
                'tenant.feature.cct': 'Módulo CCT e Tabelas de Valores',
                'tenant.feature.empresas': 'Módulo Contribuintes',
                'tenant.feature.repis': 'Módulo REPIS',
                'tenant.feature.audit': 'Módulo Auditoria',
                'tenant.feature.calculator': 'Módulo Calculadora Sindical',
                'tenant.feature.cnaes': 'Módulo CNAEs',
                'tenant.feature.documents': 'Módulo Documentos e Certificados',
                'tenant.feature.escritorios': 'Módulo Escritórios',
                'tenant.feature.boletos': 'Módulo Boletos e Guias',
                'tenant.feature.mailing': 'Módulo Comunicação',
                'tenant.feature.regions': 'Módulo Municípios/Base',
                'tenant.feature.contribution_types': 'Módulo Tipos de Contribuição',
            };
            const fallbackLabels = {
                'tenant.admin': 'Administrador do sindicato',
                'tenant.dashboard.view': 'Visualizar dashboard',
                'tenant.settings.view': 'Visualizar institucional',
                'tenant.settings.manage': 'Editar institucional',
                'tenant.configuracoes.api_banking': 'Configurar integrações bancárias',
                'tenant.master_data.view': 'Visualizar cadastros base',
                'tenant.master_data.manage': 'Gerenciar cadastros base',
                'tenant.cct.view': 'Visualizar CCT e tabelas',
                'tenant.cct.create': 'Gerenciar CCT e tabelas',
                'tenant.contribuintes.view': 'Visualizar contribuintes',
                'tenant.contribuintes.manage': 'Gerenciar contribuintes',
                'tenant.escritorios.view': 'Visualizar escritórios',
                'tenant.escritorios.manage': 'Gerenciar escritórios',
                'tenant.boletos.view': 'Visualizar boletos e guias',
                'tenant.boletos.manage': 'Gerenciar boletos e guias',
                'tenant.boletos.payment': 'Registrar pagamentos',
                'tenant.boletos.remittance': 'Gerar remessas',
                'tenant.boletos.return': 'Importar retornos',
                'tenant.boletos.reconcile': 'Conciliar retornos',
                'tenant.boletos.instructions': 'Gerar instruções bancárias',
                'tenant.boletos.email': 'Enviar boletos por e-mail',
                'tenant.arrecadacao.view': 'Visualizar arrecadação',
                'tenant.arrecadacao.bank_statement': 'Consultar extrato bancário',
                'tenant.arrecadacao.reconcile': 'Conciliar arrecadação',
                'tenant.repis.view': 'Visualizar REPIS',
                'tenant.repis.validate': 'Validar REPIS',
                'tenant.repis.override': 'Aplicar decisão manual REPIS',
                'tenant.relatorios.view': 'Visualizar relatórios',
                'tenant.relatorios.export': 'Exportar relatórios',
                'tenant.mailing.view': 'Visualizar destinatários',
                'tenant.mailing.export': 'Imprimir/exportar etiquetas',
                'tenant.mailing.email': 'Gerenciar Malling',
                'tenant.csv.import': 'Importar e exportar CSV',
                'tenant.audit.view': 'Visualizar auditoria',
                'tenant.audit.export': 'Exportar auditoria',
            };
            const rawName = String(permission.name || '').trim();

            if (featureLabels[slug]) return featureLabels[slug];
            if (fallbackLabels[slug]) return fallbackLabels[slug];
            if (rawName && !rawName.includes('tenant.')) return rawName.replace(/\bfeature\b/gi, 'módulo');
            if (slug.endsWith('.view')) return 'Visualizar módulo';
            if (slug.endsWith('.manage')) return 'Gerenciar módulo';
            if (slug.endsWith('.export')) return 'Exportar informações';
            if (slug.endsWith('.email')) return 'Enviar e-mails';
            return 'Permissão operacional';
        }

        function refreshPermissionTooltips(container) {
            if (!container || !window.bootstrap) return;
            container.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((element) => {
                bootstrap.Tooltip.getOrCreateInstance(element);
            });
        }

        function renderOperatorPermissionGroups(permissions, selected) {
            const container = document.getElementById('operatorPermissionCheckboxes');
            const summary = document.getElementById('operatorPermissionSummary');
            if (!container || !summary) return;

            const groups = new Map();
            permissions.forEach((permission) => {
                const category = operatorPermissionCategory(permission);
                if (!groups.has(category.key)) {
                    groups.set(category.key, {label: category.label, permissions: []});
                }
                groups.get(category.key).permissions.push(permission);
            });

            summary.textContent = `${permissions.length} permissão(ões) disponível(is). ${selected.size} marcada(s) para este operador.`;

            if (!permissions.length) {
                container.innerHTML = '<div class="text-secondary">Nenhuma permissão disponível para este contexto.</div>';
                return;
            }

            container.innerHTML = Array.from(groups.entries()).map(([key, group], index) => {
                const selectedCount = group.permissions.filter((permission) => selected.has(permission.slug)).length;
                const collapseId = `operator-permission-group-${String(key).replace(/[^a-z0-9_-]/gi, '')}`;
                const expanded = index < 3;
                return `
                    <section class="operator-permissions-category">
                        <button class="operator-permissions-category-header" type="button" data-bs-toggle="collapse" data-bs-target="#${collapseId}" aria-expanded="${expanded ? 'true' : 'false'}" aria-controls="${collapseId}">
                            <span>
                                <span class="operator-permissions-chevron d-inline-block me-2">›</span>
                                <span class="fw-semibold">${escapeHtml(group.label)}</span>
                            </span>
                            <span class="badge bg-secondary-lt text-secondary">${selectedCount}/${group.permissions.length}</span>
                        </button>
                        <div class="collapse ${expanded ? 'show' : ''}" id="${collapseId}">
                            <div class="operator-permissions-category-body">
                                <div class="row g-2 operator-permissions-grid">
                                    ${group.permissions.map((permission) => `
                                        <div class="col-md-6 col-xl-4">
                                            <label class="form-check">
                                                <input class="form-check-input" type="checkbox" name="permissions[]" value="${escapeHtml(permission.slug)}" ${selected.has(permission.slug) ? 'checked' : ''}>
                                                <span class="form-check-label">
                                                    ${escapeHtml(operatorPermissionLabel(permission))}
                                                    <span class="badge bg-secondary-lt text-secondary ms-1" role="img" tabindex="0" style="cursor: help;" aria-label="${escapeHtml(operatorPermissionHelp(permission.slug))}" title="${escapeHtml(operatorPermissionHelp(permission.slug))}" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-trigger="hover focus">?</span>
                                                </span>
                                            </label>
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        </div>
                    </section>
                `;
            }).join('');

            refreshPermissionTooltips(container);
        }

        function openOperatorPermissionsModal(userId) {
            if (!operatorPermissionsModal) return;
            const user = usersState.all.find((item) => Number(item.id) === Number(userId));
            if (!user || user.role !== 'operador_sindicato') {
                showToast('Permissões finas estão disponíveis apenas para operadores.');
                return;
            }

            fetch(`${operatorPermissionsApi}?user_id=${Number(userId)}`)
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) {
                        showToast(payload.message || 'Não foi possível carregar permissões.');
                        return;
                    }

                    const data = payload.data || {};
                    const target = data.user || user;
                    const selected = new Set(Array.isArray(data.selected_permissions) ? data.selected_permissions : []);
                    document.getElementById('operatorPermissionUserId').value = String(target.id || userId);
                    document.getElementById('operatorPermissionUserInfo').textContent = `${target.name || '-'} (${target.email || '-'})`;
                    renderOperatorPermissionGroups(data.available_permissions || [], selected);
                    operatorPermissionsModal.show();
                })
                .catch(() => showToast('Não foi possível carregar permissões.'));
        }

        function bindRowEvents() {
            document.querySelectorAll('.js-status-toggle').forEach((toggle) => {
                toggle.addEventListener('change', () => {
                    const userId = Number(toggle.dataset.userId || 0);
                    const status = toggle.checked;
                    fetch(`${usersApiBase}status/?id=${userId}`, {
                        method: 'PATCH',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({status}),
                    })
                        .then((r) => r.json())
                        .then((payload) => {
                            showToast(payload.message || 'Status atualizado.');
                            if (!payload.success) {
                                toggle.checked = !status;
                                return;
                            }
                            loadUsers();
                        })
                        .catch(() => {
                            toggle.checked = !status;
                            showToast('Não foi possível atualizar status do usuário.');
                        });
                });
            });

            document.querySelectorAll('.js-action-edit').forEach((btn) => {
                btn.addEventListener('click', () => openEditModal(btn.dataset.userId));
            });

            document.querySelectorAll('.js-action-permissions').forEach((btn) => {
                btn.addEventListener('click', () => openOperatorPermissionsModal(btn.dataset.userId));
            });

            document.querySelectorAll('.js-action-reset-password').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const userId = Number(btn.dataset.userId || 0);
                    if (!userId) return;
                    const target = usersState.all.find((user) => Number(user.id) === userId);
                    if (!target || !window.SindGCredentialReset) {
                        showToast('A confirmação segura não está disponível. Recarregue a página.');
                        return;
                    }

                    window.SindGCredentialReset.request({
                        endpoint: `${usersApiBase}${userId}/reset-password/`,
                        targetName: target.name,
                        invitation: target.credential_state === 'pending_invitation'
                            || target.credential_state === 'expired_invitation',
                        inactive: Number(target.status) === 0,
                        recentAuthenticationReason: `Para enviar uma nova credencial a ${String(target.name || 'este usuário')}, confirme sua senha e o segundo fator.`,
                        onCompleted(payload) {
                            showToast(payload.message || 'Convite seguro de redefinição enviado.');
                            loadUsers();
                        },
                    });
                });
            });

            document.querySelectorAll('.js-action-block').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const userId = Number(btn.dataset.userId || 0);
                    if (!userId) return;
                    fetch(`${usersApiBase}block/?id=${userId}`, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({}),
                    })
                        .then((r) => r.json())
                        .then((payload) => {
                            showToast(payload.message || 'Usuário bloqueado.');
                            if (payload.success) loadUsers();
                        })
                        .catch(() => showToast('Não foi possível bloquear o usuário.'));
                });
            });
        }

        userForm.addEventListener('submit', (event) => {
            event.preventDefault();
            if (currentFormMode === 'create' && createBlockedByLimit) {
                showToast('Limite de usuários atingido para este plano.');
                return;
            }
            const payload  = Object.fromEntries(new FormData(userForm).entries());
            const userId   = Number(editingUserIdInput.value || 0);
            const isEdit   = currentFormMode === 'edit' && userId > 0;
            const endpoint = isEdit ? `${usersApiBase}?id=${userId}` : usersApiBase;
            const method   = isEdit ? 'PUT' : 'POST';

            delete payload.password;

            if (isEdit) {
                delete payload.editing_user_id;
            }

            fetch(endpoint, {
                method,
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify(payload),
            })
                .then((r) => r.json())
                .then((payloadResponse) => {
                    showToast(payloadResponse.message || 'Operação concluída.');
                    if (payloadResponse.success) {
                        userModal.hide();
                        loadUsers();
                    }
                })
                .catch(() => showToast('Não foi possível salvar o usuário.'))
                .finally(() => updateSaveState());
        });

        operatorPermissionsForm?.addEventListener('submit', (event) => {
            event.preventDefault();
            const userId = Number(document.getElementById('operatorPermissionUserId')?.value || 0);
            if (!userId) {
                showToast('Operador inválido para edição de permissões.');
                return;
            }

            const selected = Array.from(document.querySelectorAll('#operatorPermissionCheckboxes input[name="permissions[]"]:checked'))
                .map((input) => input.value);

            saveOperatorPermissionsButton?.classList.add('btn-loading');
            if (saveOperatorPermissionsButton) saveOperatorPermissionsButton.disabled = true;

            fetch(operatorPermissionsApi, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({user_id: userId, permissions: selected}),
            })
                .then((r) => r.json())
                .then((payload) => {
                    showToast(payload.message || 'Permissões salvas.');
                    if (payload.success) {
                        operatorPermissionsModal?.hide();
                    }
                })
                .catch(() => showToast('Não foi possível salvar permissões do operador.'))
                .finally(() => {
                    saveOperatorPermissionsButton?.classList.remove('btn-loading');
                    if (saveOperatorPermissionsButton) saveOperatorPermissionsButton.disabled = false;
                });
        });

        document.getElementById('expandOperatorPermissionGroupsButton')?.addEventListener('click', () => {
            document.querySelectorAll('#operatorPermissionCheckboxes .collapse').forEach((el) => {
                bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).show();
            });
        });

        document.getElementById('collapseOperatorPermissionGroupsButton')?.addEventListener('click', () => {
            document.querySelectorAll('#operatorPermissionCheckboxes .collapse').forEach((el) => {
                bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).hide();
            });
        });

        usersSearchInput.addEventListener('input', applyFilters);
        usersRoleFilter.addEventListener('change', applyFilters);
        openCreateUserModalBtn.addEventListener('click', openCreateModal);

        // Só carrega usuários quando a aba Equipe estiver visível
        const tabEquipeLink = document.querySelector('[href="#tab-equipe"]');
        if (tabEquipeLink) {
            tabEquipeLink.addEventListener('shown.bs.tab', () => {
                if (!usersState.all.length) {
                    loadUsers();
                    refreshUsageHint();
                }
            });
            // Se a aba Equipe for a primeira ativa, carrega imediatamente
            if (tabEquipeLink.classList.contains('active')) {
                loadUsers();
                refreshUsageHint();
            }
        }
    })();
</script>
<?php endif; ?>
