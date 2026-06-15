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
                                                <input class="form-control" id="p_codigo_sindical" type="text" maxlength="40">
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
                                                <label class="form-label" for="p_fax">Fax</label>
                                                <input class="form-control" id="p_fax" type="text" maxlength="30" placeholder="(00) 0000-0000">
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
                                                <label class="form-label" for="bt_intro_text">Texto antes da tabela</label>
                                                <textarea class="form-control" id="bt_intro_text" rows="5" placeholder="Encaminhamos abaixo a tabela com os valores da {contribution_type}, referente exercício {exercise_year}..."></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="bt_late_payment_text">Texto de multa/juros após vencimento</label>
                                                <textarea class="form-control" id="bt_late_payment_text" rows="3"></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="bt_after_table_text">Texto após a tabela</label>
                                                <textarea class="form-control" id="bt_after_table_text" rows="7"></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="bt_bank_instruction_table_text">Chamada da tabela nas instruções bancárias</label>
                                                <input class="form-control" id="bt_bank_instruction_table_text" maxlength="160" placeholder="SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO">
                                                <div class="form-hint">Informe apenas a chamada. O escritório é preenchido automaticamente pelo vínculo do contribuinte.</div>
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
                                            <button class="btn btn-primary btn-sm" id="saveSmtpSettingsBtn" type="button">Salvar SMTP</button>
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
                                            <button class="btn btn-primary btn-sm" id="saveBoletoEmailSettingsBtn" type="button">Salvar template</button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm institutional-section-toggle" type="button" data-sindg-section-toggle aria-expanded="false">Expandir</button>
                                        </div>
                                    </div>
                                    <div class="card-body d-none">
                                        <p class="text-muted small mb-3">Personalize o e-mail enviado com cada boleto. Variáveis disponíveis: <span id="boletoEmailVarsList"></span></p>
                                        <div id="boletoEmailSettingsAlert" class="alert d-none mb-3" role="alert"></div>
                                        <div class="row g-3">
                                            <div class="col-md-8">
                                                <label class="form-label" for="be_default_subject">Assunto padrão</label>
                                                <input class="form-control" id="be_default_subject" maxlength="255" placeholder="Boleto de Contribuição — Vcto {vencimento}">
                                                <div class="form-hint">Pré-preenchido no modal de envio individual; substituído por boleto no lote.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="be_button_label">Label do botão</label>
                                                <input class="form-control" id="be_button_label" maxlength="100" placeholder="Visualizar / Imprimir Boleto">
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="be_intro_text">Texto introdutório</label>
                                                <textarea class="form-control" id="be_intro_text" rows="3" placeholder="Ex.: Prezados {contribuinte}, segue seu boleto para pagamento."></textarea>
                                                <div class="form-hint">Exibido após a saudação, antes dos dados do boleto. Substituível por mensagem personalizada no envio individual.</div>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="be_signature_text">Assinatura</label>
                                                <textarea class="form-control" id="be_signature_text" rows="2" placeholder="Ex.: Atenciosamente, {sindicato}."></textarea>
                                            </div>
                                            <div class="col-12">
                                                <label class="form-label" for="be_email_recipient">Destinatário dos boletos por e-mail</label>
                                                <select class="form-select" id="be_email_recipient">
                                                    <option value="company">E-mail do contribuinte</option>
                                                    <option value="accountant">E-mail do escritório de contabilidade (fallback: contribuinte)</option>
                                                </select>
                                                <div class="form-hint">Define qual endereço recebe boletos individuais e em lote. Quando "escritório" e o escritório não tem e-mail, usa o e-mail do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="be_company_email_policy">E-mails do contribuinte</label>
                                                <select class="form-select" id="be_company_email_policy">
                                                    <option value="email_1">Apenas e-mail 1</option>
                                                    <option value="email_2">Apenas e-mail 2</option>
                                                    <option value="email_3">Apenas e-mail 3</option>
                                                    <option value="all">Todos os e-mails válidos</option>
                                                </select>
                                                <div class="form-hint">Usa os 3 campos do cadastro do contribuinte.</div>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label" for="be_accountant_email_policy">Contatos do escritório</label>
                                                <select class="form-select" id="be_accountant_email_policy">
                                                    <option value="primary">Contato principal</option>
                                                    <option value="general">Campo geral do cadastro</option>
                                                    <option value="all">Todos os contatos válidos</option>
                                                </select>
                                                <div class="form-hint">Usa o contato principal, o campo geral do cadastro ou todos os contatos válidos do escritório.</div>
                                            </div>
                                            <div class="col-md-4 d-flex align-items-end">
                                                <label class="form-check mb-2">
                                                    <input class="form-check-input" id="be_include_company_copy" type="checkbox">
                                                    <span class="form-check-label">Copiar contribuinte quando enviar ao escritório</span>
                                                </label>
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
                    <div class="col-md-6" id="passwordFieldWrapper">
                        <label class="form-label" for="password">Senha</label>
                        <input class="form-control" id="password" name="password" type="password" minlength="8">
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

        function dateTimeLabel(value) {
            if (!value) return 'Sem vencimento';
            const raw = String(value).replace(' ', 'T');
            const date = new Date(raw);
            if (Number.isNaN(date.getTime())) return String(value);
            return date.toLocaleDateString('pt-BR');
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
            const btn = document.getElementById('saveSmtpSettingsBtn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Salvando…';
            }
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
                    if (btn) {
                        btn.disabled = false;
                        btn.textContent = 'Salvar SMTP';
                    }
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

        function loadBoletoEmailSettings() {
            fetch('/api/settings/boleto-email/')
                .then((r) => r.json())
                .then((payload) => {
                    if (!payload.success) { return; }
                    const s = payload.data?.settings || {};
                    fill('be_default_subject', s.default_subject || '');
                    fill('be_intro_text', s.intro_text || '');
                    fill('be_button_label', s.button_label || '');
                    fill('be_signature_text', s.signature_text || '');
                    const sel = document.getElementById('be_email_recipient');
                    if (sel) sel.value = s.email_recipient || 'company';
                    const companyPolicy = document.getElementById('be_company_email_policy');
                    if (companyPolicy) companyPolicy.value = s.company_email_policy || 'email_1';
                    const accountantPolicy = document.getElementById('be_accountant_email_policy');
                    if (accountantPolicy) accountantPolicy.value = s.accountant_email_policy || 'primary';
                    const includeCopy = document.getElementById('be_include_company_copy');
                    if (includeCopy) includeCopy.checked = Number(s.include_company_copy || 0) === 1;
                    const varsList = document.getElementById('boletoEmailVarsList');
                    if (varsList && payload.data?.variables) {
                        varsList.textContent = 'Variáveis: ' + payload.data.variables.join('  ');
                    }
                })
                .catch(() => {});
        }

        function saveBoletoEmailSettings() {
            const btn = document.getElementById('saveBoletoEmailSettingsBtn');
            const alert = document.getElementById('boletoEmailSettingsAlert');
            if (btn) { btn.disabled = true; btn.textContent = 'Salvando…'; }
            if (alert) { alert.classList.add('d-none'); }

            fetch('/api/settings/boleto-email/', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    default_subject: val('be_default_subject'),
                    intro_text: val('be_intro_text'),
                    button_label: val('be_button_label'),
                    signature_text: val('be_signature_text'),
                    email_recipient: document.getElementById('be_email_recipient')?.value || 'company',
                    company_email_policy: document.getElementById('be_company_email_policy')?.value || 'email_1',
                    accountant_email_policy: document.getElementById('be_accountant_email_policy')?.value || 'primary',
                    include_company_copy: document.getElementById('be_include_company_copy')?.checked ? 1 : 0,
                }),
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
                    if (btn) { btn.disabled = false; btn.textContent = 'Salvar template'; }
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
                    fill('p_cnpj', t.cnpj);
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
                })
                .catch(() => showProfileAlert('Não foi possível carregar o perfil.', 'danger'));
        }

        document.querySelectorAll('#tab-perfil input, #tab-perfil select, #tab-perfil textarea, #tab-boletos input, #tab-boletos select, #tab-boletos textarea, #tab-email input, #tab-email select, #tab-email textarea').forEach((field) => {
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
        document.getElementById('saveSmtpSettingsBtn')?.addEventListener('click', saveSmtpSettings);
        document.getElementById('testSmtpSettingsBtn')?.addEventListener('click', testSmtpSettings);
        document.getElementById('saveBoletoEmailSettingsBtn')?.addEventListener('click', saveBoletoEmailSettings);
        document.getElementById('saveMailingSettingsBtn')?.addEventListener('click', saveMailingSettings);
        document.querySelectorAll('input[name="p_logo_mode"]').forEach((input) => {
            input.addEventListener('change', () => setLogoMode(logoMode()));
        });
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
        const canCreateSuperAdmin = false;
        const usersApiBase     = <?= json_encode($usersApiBase) ?>;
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
        const passwordFieldWrapper   = document.getElementById('passwordFieldWrapper');
        const passwordField          = document.getElementById('password');
        const saveUserButton         = document.getElementById('saveUserButton');
        const generatedPasswordField = document.getElementById('generatedPasswordField');
        const passwordResultModal    = bootstrap.Modal.getOrCreateInstance(document.getElementById('passwordResultModal'));
        const licenseUsageText       = document.getElementById('licenseUsageText');
        const licenseUsageBadge      = document.getElementById('licenseUsageBadge');

        function roleBadge(role) {
            if (role === 'super_admin')      return '<span class="badge bg-blue text-blue-fg">Super Admin</span>';
            if (role === 'admin_sindicato')  return '<span class="badge bg-azure text-azure-fg">Admin Sindicato</span>';
            return '<span class="badge bg-green text-green-fg">Operador Sindicato</span>';
        }

        function canManageTarget(user) {
            if (canCreateSuperAdmin) return true;
            return user.role === 'operador_sindicato';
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
                const resetDisabled  = !canResetPassword || !manageable;
                const blockDisabled  = !canBlockUsers || !manageable;

                return `
                    <tr>
                        <td>${user.name}</td>
                        <td>${user.email}</td>
                        <td>${roleBadge(user.role)}</td>
                        <td>
                            <label class="form-check form-switch m-0">
                                <input class="form-check-input js-status-toggle" type="checkbox" data-user-id="${user.id}" ${isActive ? 'checked' : ''} ${switchDisabled ? 'disabled' : ''}>
                                <span class="form-check-label">${isActive ? 'Ativo' : 'Inativo'}</span>
                            </label>
                        </td>
                        <td>
                            <div class="sindg-actions">
                                <button class="btn btn-sm btn-icon sindg-action-btn js-action-edit" type="button" data-user-id="${user.id}" title="Editar" data-bs-toggle="tooltip" aria-label="Editar" ${editDisabled ? 'disabled' : ''}>✎</button>
                                <button class="btn btn-sm btn-icon sindg-action-btn js-action-reset-password" type="button" data-user-id="${user.id}" title="Redefinir senha" data-bs-toggle="tooltip" aria-label="Redefinir senha" ${resetDisabled ? 'disabled' : ''}>↻</button>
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
            passwordFieldWrapper.style.display = '';
            passwordField.required = true;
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
            passwordField.value    = '';
            passwordField.required = false;
            passwordFieldWrapper.style.display = 'none';
            createBlockedByLimit = false;
            updateSaveState();
            userModal.show();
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

            document.querySelectorAll('.js-action-reset-password').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const userId = Number(btn.dataset.userId || 0);
                    if (!userId) return;
                    fetch(`${usersApiBase}reset-password/?id=${userId}`, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json'},
                        body: JSON.stringify({}),
                    })
                        .then((r) => r.json())
                        .then((payload) => {
                            if (!payload.success) {
                                showToast(payload.message || 'Não foi possível resetar a senha.');
                                return;
                            }
                            generatedPasswordField.value = payload.data?.new_password || '';
                            passwordResultModal.show();
                            showToast(payload.message || 'Senha resetada com sucesso.');
                        })
                        .catch(() => showToast('Não foi possível resetar a senha.'));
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

            if (isEdit) {
                delete payload.password;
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
