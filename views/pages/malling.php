<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];

if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}

$canEmailMailing = in_array('tenant.mailing.email', is_array($permissions) ? $permissions : [], true);

$smtpReady   = ((int) ($smtpInfo['enabled'] ?? 0)) === 1 && ((int) ($smtpInfo['allow_mailing'] ?? 0)) === 1;
$smtpEnabled = ((int) ($smtpInfo['enabled'] ?? 0)) === 1;
$smtpHost    = ($smtpInfo['host'] ?? '') !== '' ? htmlspecialchars($smtpInfo['host'] . ':' . ($smtpInfo['port'] ?? 587)) : '';
$smtpFrom    = htmlspecialchars($smtpInfo['from_name'] ?? '');
$smtpEmail   = htmlspecialchars($smtpInfo['from_email'] ?? '');

$mlRecipient = (string) ($mailingConfig['email_recipient'] ?? 'company');
$mlCompanyPolicy = (string) ($mailingConfig['company_email_policy'] ?? 'email_1');
$mlAccountantPolicy = (string) ($mailingConfig['accountant_email_policy'] ?? 'primary');
$mlCopy = (int) ($mailingConfig['include_company_copy'] ?? 0) === 1;

$mlRecipientLabel = match ($mlRecipient) {
    'accountant' => 'Escritório',
    default      => 'Contribuinte',
};
$mlCompanyPolicyLabel = match ($mlCompanyPolicy) {
    'email_2' => 'E-mail 2',
    'email_3' => 'E-mail 3',
    'all'     => 'Todos os e-mails',
    default   => 'E-mail 1',
};
$mlAccountantPolicyLabel = match ($mlAccountantPolicy) {
    'general' => 'Campo geral',
    'all'     => 'Todos os contatos',
    default   => 'Contato principal',
};
?>

<style>
    .btn-orange {
        --tblr-btn-bg: #F97316;
        --tblr-btn-border-color: #F97316;
        --tblr-btn-hover-bg: #EA580C;
        --tblr-btn-hover-border-color: #EA580C;
        color: #fff;
    }

    .mailing-advanced-toolbar {
        border-top: 1px solid rgba(98, 105, 118, .16);
        margin-top: 1rem;
        padding-top: 1rem;
    }

    .mailing-card-value {
        color: #F97316;
        font-size: 1.25rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .mailing-actions {
        grid-column: 1 / -1;
        border-top: 1px solid rgba(98, 105, 118, .16);
        margin-top: 1rem;
        padding-top: .75rem;
    }

    .template-list {
        max-height: 320px;
        overflow: auto;
    }

    .email-editor-toolbar {
        background: var(--tblr-bg-surface-secondary, #f4f6fb);
        border: 1px solid var(--tblr-border-color, rgba(98,105,118,.16));
        border-bottom: none;
        border-radius: var(--tblr-border-radius, 4px) var(--tblr-border-radius, 4px) 0 0;
        padding: .25rem .375rem;
        display: flex;
        flex-wrap: wrap;
        gap: .2rem;
        align-items: center;
    }

    .email-editor-toolbar .btn-editor {
        padding: .1875rem .5rem;
        font-size: .8125rem;
        line-height: 1.4;
        border: 1px solid transparent;
        border-radius: var(--tblr-border-radius-sm, 3px);
        background: transparent;
        cursor: pointer;
        color: inherit;
    }

    .email-editor-toolbar .btn-editor:hover,
    .email-editor-toolbar .btn-editor.active {
        background: var(--tblr-bg-surface, #fff);
        border-color: var(--tblr-border-color, rgba(98,105,118,.16));
    }

    .email-editor-toolbar .editor-sep {
        width: 1px;
        height: 1.25rem;
        background: var(--tblr-border-color, rgba(98,105,118,.16));
        margin: 0 .125rem;
    }

    #emailEditorVisual {
        border: 1px solid var(--tblr-border-color, rgba(98,105,118,.16));
        border-top: none;
        border-radius: 0 0 var(--tblr-border-radius, 4px) var(--tblr-border-radius, 4px);
        min-height: 210px;
        padding: .5rem .75rem;
        font-size: .875rem;
        line-height: 1.6;
        outline: none;
        overflow-y: auto;
    }

    #emailEditorVisual:focus {
        border-color: #206bc4;
        box-shadow: 0 0 0 .25rem rgba(32,107,196,.2);
    }

    #emailEditorVisual p { margin: 0 0 .75rem; }
    #emailEditorVisual p:last-child { margin-bottom: 0; }
    #emailEditorVisual a { color: #206bc4; }

    .var-chip {
        font-family: ui-monospace, 'Cascadia Code', 'Source Code Pro', Menlo, Consolas, monospace;
        font-size: 0.75rem;
        padding: .1875rem .4375rem;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Malling</h2>
            </div>
            <div class="col-auto ms-auto btn-list">
                <a class="btn" href="/app/contribuintes/">Contribuintes</a>
                <?php if ($canEmailMailing): ?>
                    <button class="btn" type="button" id="emailTemplatesButton">Templates de e-mail</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="card mb-3">
            <div class="card-body py-2 px-3">
                <div class="d-flex align-items-center gap-3 flex-wrap small">
                    <span class="text-muted fw-medium" style="min-width:4.5rem">SMTP</span>
                    <?php if ($smtpReady): ?>
                        <span class="badge bg-green-lt">Ativo</span>
                        <?php if ($smtpFrom !== ''): ?>
                            <span><?= $smtpFrom ?><?php if ($smtpEmail !== ''): ?> <span class="text-muted">&lt;<?= $smtpEmail ?>&gt;</span><?php endif; ?></span>
                        <?php elseif ($smtpEmail !== ''): ?>
                            <span><?= $smtpEmail ?></span>
                        <?php endif; ?>
                        <?php if ($smtpHost !== ''): ?>
                            <span class="text-muted"><?= $smtpHost ?></span>
                        <?php endif; ?>
                    <?php elseif ($smtpEnabled): ?>
                        <span class="badge bg-yellow-lt">Malling nao habilitado nas configuracoes SMTP</span>
                    <?php else: ?>
                        <span class="badge bg-red-lt">Nao configurado</span>
                    <?php endif; ?>
                    <a class="btn btn-sm ms-auto" href="/app/institucional/">Configurar</a>
                </div>
                <hr class="my-2">
                <div class="d-flex align-items-center gap-3 flex-wrap small">
                    <span class="text-muted fw-medium" style="min-width:4.5rem">Destinatario</span>
                    <span class="badge bg-blue-lt"><?= htmlspecialchars($mlRecipientLabel) ?></span>
                    <?php if ($mlRecipient === 'accountant'): ?>
                        <span class="text-muted"><?= htmlspecialchars($mlAccountantPolicyLabel) ?></span>
                        <?php if ($mlCopy): ?>
                            <span class="text-muted">+ copia para contribuinte</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted"><?= htmlspecialchars($mlCompanyPolicyLabel) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="mailing-toolbar sindg-filter-grid">
                    <div>
                        <label class="form-label" for="filterDestination">Destino</label>
                        <select class="form-select" id="filterDestination">
                            <option value="contribuinte">Contribuinte</option>
                            <option value="escritorio">Escritório</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="filterEmailTemplate">Template de e-mail</label>
                        <select class="form-select" id="filterEmailTemplate">
                            <option value="">Selecionar...</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="filterCity">Cidade</label>
                        <select class="form-select" id="filterCity"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterActivity">CNAE</label>
                        <select class="form-select" id="filterActivity"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterAccountant">Escritório</label>
                        <select class="form-select" id="filterAccountant"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterCompany">Contribuinte</label>
                        <select class="form-select" id="filterCompany"></select>
                    </div>
                    <label class="form-check mb-2 align-self-end">
                        <input class="form-check-input" type="checkbox" id="filterEmailOnly">
                        <span class="form-check-label">Apenas com e-mail</span>
                    </label>
                    <div class="btn-list">
                        <button class="btn" type="button" id="toggleAdvancedFiltersButton" data-bs-toggle="collapse" data-bs-target="#mailingAdvancedFilters" aria-expanded="false" aria-controls="mailingAdvancedFilters">Filtros avançados</button>
                    </div>
                </div>
                <div class="collapse" id="mailingAdvancedFilters">
                    <div class="mailing-advanced-toolbar sindg-filter-grid">
                        <div>
                            <label class="form-label" for="filterRegime">Regime</label>
                            <select class="form-select" id="filterRegime"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterSize">Porte</label>
                            <select class="form-select" id="filterSize"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterRepis">REPIS</label>
                            <select class="form-select" id="filterRepis">
                                <option value="">Todos</option>
                                <option value="1">Sim</option>
                                <option value="0">Não</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="filterYear">Exercício pago</label>
                            <select class="form-select" id="filterYear"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterType">Tipo pago</label>
                            <select class="form-select" id="filterType"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidFrom">Pagamento de</label>
                            <input class="form-control" id="filterPaidFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterPaidTo">Pagamento até</label>
                            <input class="form-control" id="filterPaidTo" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterRegisteredFrom">Cadastro de</label>
                            <input class="form-control" id="filterRegisteredFrom" type="date">
                        </div>
                        <div>
                            <label class="form-label" for="filterRegisteredTo">Cadastro até</label>
                            <input class="form-control" id="filterRegisteredTo" type="date">
                        </div>
                        <label class="form-check mb-2 align-self-end">
                            <input class="form-check-input" type="checkbox" id="filterIncomplete">
                            <span class="form-check-label">Incluir endereços pendentes</span>
                        </label>
                        <label class="form-check mb-2 align-self-end">
                            <input class="form-check-input" type="checkbox" id="filterPaidOnly">
                            <span class="form-check-label">Apenas contribuintes pagantes no período</span>
                        </label>
                    </div>
                </div>
                <div class="mailing-actions">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="subheader">Ações com os filtros atuais</div>
                            <div class="text-muted small">Campanhas usam exatamente a segmentação exibida na lista.</div>
                        </div>
                        <div class="btn-list">
                            <button class="btn btn-orange" type="button" id="applyFiltersButton">Filtrar</button>
                            <button class="btn" type="button" id="clearFiltersButton">Limpar</button>
                            <?php if ($canEmailMailing): ?>
                                <button class="btn btn-orange" type="button" id="emailCampaignButton">Criar campanha</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards mb-3">
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Elegíveis</div><div class="mailing-card-value" data-card="eligible">0</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Com e-mail</div><div class="mailing-card-value" data-card="with_email">0</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Sem e-mail</div><div class="mailing-card-value" data-card="without_email">0</div></div></div></div>
            <div class="col-sm-6 col-lg-3"><div class="card"><div class="card-body"><div class="subheader">Endereço saneado</div><div class="mailing-card-value" data-card="address_complete">0</div></div></div></div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Destinatários</h3>
            </div>
            <div class="table-responsive sindg-table-card">
                <table class="table table-vcenter card-table" id="recipientsTable" data-page-size="50" data-sindg-sort="false">
                    <thead>
                        <tr>
                            <th>Contribuinte</th>
                            <th>E-mails</th>
                            <th>Escritório</th>
                            <th>Enquadramento</th>
                            <th>Status e-mail</th>
                        </tr>
                    </thead>
                    <tbody id="recipientsBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canEmailMailing): ?>
<div class="modal modal-blur fade" id="emailTemplateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Templates de e-mail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-4">
                        <button class="btn btn-sm mb-2" type="button" id="newEmailTemplateButton">Novo template</button>
                        <div class="list-group template-list" id="emailTemplateList"></div>
                    </div>
                    <div class="col-lg-8">
                        <input type="hidden" id="email_template_id">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="email_template_name">Nome</label>
                                <input class="form-control" id="email_template_name" maxlength="120">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="email_template_subject">Assunto</label>
                                <input class="form-control" id="email_template_subject" maxlength="180">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Modelo visual do e-mail</label>
                                <div class="email-editor-toolbar" id="emailEditorToolbar">
                                    <button class="btn-editor" type="button" data-editor-cmd="bold" title="Negrito (Ctrl+B)"><strong>N</strong></button>
                                    <button class="btn-editor" type="button" data-editor-cmd="italic" title="Itálico (Ctrl+I)"><em>I</em></button>
                                    <button class="btn-editor" type="button" data-editor-cmd="underline" title="Sublinhado"><u>S</u></button>
                                    <div class="editor-sep"></div>
                                    <button class="btn-editor" type="button" data-editor-cmd="justifyLeft" title="Alinhar à esquerda">&#8676;</button>
                                    <button class="btn-editor" type="button" data-editor-cmd="justifyCenter" title="Centralizar">&#8677;</button>
                                    <button class="btn-editor" type="button" data-editor-cmd="justifyFull" title="Justificado">&#8644;</button>
                                    <div class="editor-sep"></div>
                                    <button class="btn-editor" type="button" data-editor-cmd="insertUnorderedList" title="Lista com marcadores">&#8226; Lista</button>
                                    <button class="btn-editor" type="button" data-editor-cmd="insertOrderedList" title="Lista numerada">1. Lista</button>
                                    <div class="editor-sep"></div>
                                    <button class="btn-editor" type="button" id="emailEditorLinkBtn" title="Inserir link">&#128279; Link</button>
                                    <button class="btn-editor" type="button" data-editor-cmd="removeFormat" title="Remover formatação">&#10006; Limpar</button>
                                    <div class="editor-sep"></div>
                                    <button class="btn-editor" type="button" id="emailEditorHtmlBtn" title="Ver/editar HTML bruto">&#8249;/&#8250;</button>
                                </div>
                                <div id="emailEditorVisual" contenteditable="true" lang="pt-BR" spellcheck="true"></div>
                                <textarea class="form-control d-none" id="email_template_body_html"></textarea>
                                <div class="form-hint mt-1">Clique em uma variável para inserir no cursor.</div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{logo}" data-bs-toggle="tooltip" title="Logo do sindicato como imagem HTML (vazio no modo texto simples)">{logo}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{logo_assinatura}" data-bs-toggle="tooltip" title="Logo menor (max 40x120px) para usar em assinatura de e-mail (vazio no modo texto simples)">{logo_assinatura}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{mensagem}" data-bs-toggle="tooltip" title="Mensagem personalizada da campanha">{mensagem}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{contribuinte}" data-bs-toggle="tooltip" title="Razao social do contribuinte (modo empresa) ou nome do escritorio (modo escritorio)">{contribuinte}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{fantasia}" data-bs-toggle="tooltip" title="Nome fantasia do contribuinte (vazio em modo escritorio)">{fantasia}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{cnpj}" data-bs-toggle="tooltip" title="CNPJ do contribuinte (vazio em modo escritorio)">{cnpj}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{cidade}" data-bs-toggle="tooltip" title="Cidade do contribuinte (vazio em modo escritorio)">{cidade}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{uf}" data-bs-toggle="tooltip" title="UF do contribuinte (vazio em modo escritorio)">{uf}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{escritorio}" data-bs-toggle="tooltip" title="Nome do escritorio contabil responsavel">{escritorio}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{quantidade_contribuintes}" data-bs-toggle="tooltip" title="Quantidade de contribuintes na carteira (modo escritorio)">{quantidade_contribuintes}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{contribuintes_lista}" data-bs-toggle="tooltip" title="Lista de contribuintes da carteira com CNPJ e cidade (modo escritorio)">{contribuintes_lista}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{sindicato}" data-bs-toggle="tooltip" title="Nome do sindicato remetente">{sindicato}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{opt_out_url}" data-bs-toggle="tooltip" title="Link de descadastramento obrigatorio por lei">{opt_out_url}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{privacy_url}" data-bs-toggle="tooltip" title="Link para a politica de privacidade do sindicato">{privacy_url}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto}" data-bs-toggle="tooltip" title="Link publico do boleto em aberto mais recente.">{link_boleto}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto_sindical}" data-bs-toggle="tooltip" title="Link publico do boleto sindical em aberto mais recente">{link_boleto_sindical}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto_patronal}" data-bs-toggle="tooltip" title="Link publico do boleto patronal em aberto mais recente">{link_boleto_patronal}</button>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="email_template_body_text">Versao texto simples (fallback)</label>
                                <textarea class="form-control" id="email_template_body_text" rows="5"></textarea>
                                <div class="form-hint">
                                    Usada por clientes de e-mail que bloqueiam HTML ou por acessibilidade. Nao precisa de tags; mantenha {mensagem} uma vez, como no modelo visual.
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="email_template_default">
                                    <span class="form-check-label">Template padrao</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn me-auto" type="button" id="deleteEmailTemplateButton">Inativar</button>
                <button class="btn" type="button" data-bs-dismiss="modal">Fechar</button>
                <button class="btn" type="button" id="previewEmailTemplateButton">Pre-visualizar</button>
                <button class="btn btn-orange" type="button" id="saveEmailTemplateButton">Salvar template</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailCampaignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Criar campanha de e-mail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" id="campaignPreviewInfo">
                    A campanha usa os filtros atuais da tela. Verificando destinatarios...
                </div>
                <div class="alert alert-light border">
                    Campanhas ficam em fila. Cada clique em <strong>Processar fila</strong> usa o limite configurado em Institucional &gt; E-mail e SMTP; repita o processamento ou use o worker para concluir filas maiores. O provedor SMTP pode ter limites proprios de envio.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="card card-sm">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between gap-3">
                                    <div>
                                        <div class="subheader">Destinatarios que receberao</div>
                                        <div class="h2 mb-0" id="campaignSendableCount">0</div>
                                        <div class="text-muted small" id="campaignRecipientCount">0 e-mails</div>
                                    </div>
                                    <button class="btn btn-outline-primary btn-sm" type="button" id="campaignSendableDetailsBtn" disabled>Ver detalhes</button>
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
                                        <div class="h2 mb-0" id="campaignIgnoredCount">0</div>
                                        <div class="text-muted small">Sem e-mail valido, opt-out ou fora da regra</div>
                                    </div>
                                    <button class="btn btn-outline-secondary btn-sm" type="button" id="campaignIgnoredDetailsBtn" disabled>Ver motivos</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="campaign_name">Nome da campanha</label>
                        <input class="form-control" id="campaign_name" maxlength="150">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="campaign_template">Template</label>
                        <select class="form-select" id="campaign_template"></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="campaign_message">Mensagem da campanha</label>
                        <textarea class="form-control" id="campaign_message" rows="5" placeholder="Ex.: Informamos que o vencimento das convencoes sera em 30/06/2026."></textarea>
                        <div class="form-hint">
                            Este e um unico texto. Ele substitui todos os pontos {mensagem} do template selecionado; por isso o ideal e usar {mensagem} apenas uma vez no template.
                        </div>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="fw-bold mb-2">Ultimas campanhas</div>
                    <div class="table-responsive">
                        <table class="table table-sm" id="campaignsTable" data-sindg-paginated data-page-size="5">
                            <thead><tr><th>Campanha</th><th>Status</th><th>Fila</th><th>Enviados</th><th>Falhas</th><th></th></tr></thead>
                            <tbody id="campaignsBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn" type="button" id="processEmailQueueButton">Processar fila</button>
                <button class="btn" type="button" data-bs-dismiss="modal">Fechar</button>
                <button class="btn btn-orange" type="button" id="createCampaignButton">Criar campanha</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailCampaignDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailCampaignDetailsTitle">Detalhes da campanha</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive" style="max-height: 560px;">
                    <table class="table table-sm table-vcenter" id="emailCampaignDetailsTable" data-sindg-paginated data-page-size="10">
                        <thead id="emailCampaignDetailsHead"></thead>
                        <tbody id="emailCampaignDetailsRows"></tbody>
                    </table>
                </div>
                <div class="text-muted small mt-2">Use a paginacao para navegar em listas grandes sem ocupar o modal inteiro.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="campaignQueueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="campaignQueueTitle">Fila da campanha</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive" style="max-height: 480px;">
                    <table class="table table-sm table-vcenter" id="campaignQueueTable" data-sindg-paginated data-page-size="15">
                        <thead>
                            <tr>
                                <th>Destinatario</th>
                                <th>E-mail</th>
                                <th>Status</th>
                                <th>Tentativas</th>
                                <th>Enviado em</th>
                                <th>Erro</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="campaignQueueBody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Previa do template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="emailPreviewFrame" style="width:100%;height:520px;border:0;display:block;"></iframe>
            </div>
            <div class="modal-footer">
                <span class="text-muted small me-auto">Dados de exemplo — nao representa um destinatario real.</span>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
    const canEmailMalling = <?= json_encode($canEmailMailing) ?>;
    let recipientsPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let recipientsPager = null;
    let currentDestination = 'contribuinte';
    let emailTemplates = [];
    let emailTemplateModal = null;
    let emailCampaignModal = null;
    let emailCampaignDetailsModal = null;
    let campaignQueueModal = null;
    let emailPreviewModal = null;
    let campaignSendablePreview = [];
    let campaignIgnoredPreview = [];
    let emailEditorRawMode = false;

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function dateLabel(value) {
        return value ? String(value).split('-').reverse().join('/') : '-';
    }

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

    function fillSelect(id, rows, placeholder = 'Todos') {
        const select = document.getElementById(id);

        if (!select) return;

        select.innerHTML = `<option value="">${placeholder}</option>` + (rows || []).map((row) => (
            `<option value="${escapeHtml(row.id)}">${escapeHtml(row.label)}</option>`
        )).join('');
    }

    function fillCampaignTemplateSelect() {
        const select = document.getElementById('campaign_template');
        if (!select) return;
        const active = emailTemplates.filter((template) => Number(template.status) === 1);
        select.innerHTML = active.map((template) => `<option value="${escapeHtml(template.id)}">${escapeHtml(template.name)}${Number(template.is_default) === 1 ? ' (padrao)' : ''}</option>`).join('');
    }

    function fillFilterTemplateSelect() {
        const select = document.getElementById('filterEmailTemplate');
        if (!select) return;
        const currentVal = select.value;
        const active = emailTemplates.filter((t) => Number(t.status) === 1);
        select.innerHTML = '<option value="">Selecionar...</option>' + active.map((t) => `<option value="${escapeHtml(t.id)}">${escapeHtml(t.name)}${Number(t.is_default) === 1 ? ' (padrao)' : ''}</option>`).join('');
        if (currentVal) select.value = currentVal;
    }

    function queryParams() {
        const params = new URLSearchParams();
        const map = {
            city_id: 'filterCity',
            activity_id: 'filterActivity',
            regime_id: 'filterRegime',
            company_size_id: 'filterSize',
            accountant_id: 'filterAccountant',
            company_id: 'filterCompany',
            status_repis: 'filterRepis',
            exercise_year: 'filterYear',
            contribution_type_id: 'filterType',
            paid_from: 'filterPaidFrom',
            paid_to: 'filterPaidTo',
            registered_from: 'filterRegisteredFrom',
            registered_to: 'filterRegisteredTo',
        };

        Object.entries(map).forEach(([key, id]) => {
            const element = document.getElementById(id);
            const value = element ? element.value : '';
            if (value !== '') params.set(key, value);
        });

        const dest = document.getElementById('filterDestination')?.value || 'contribuinte';
        if (dest !== 'contribuinte') params.set('destination', dest);

        if (document.getElementById('filterIncomplete')?.checked) {
            params.set('include_incomplete_address', '1');
        }
        if (document.getElementById('filterPaidOnly')?.checked) {
            params.set('paid_only', '1');
        }
        if (document.getElementById('filterEmailOnly')?.checked) {
            params.set('email_only', '1');
        }

        return params;
    }

    function apiUrl(path) {
        const params = queryParams();
        return params.toString() ? `${path}?${params.toString()}` : path;
    }

    function setCards(cards) {
        const computed = Object.assign({}, cards, {
            without_email: Math.max(0, Number(cards.eligible ?? 0) - Number(cards.with_email ?? 0)),
        });
        document.querySelectorAll('[data-card]').forEach((element) => {
            element.textContent = String(computed[element.dataset.card] ?? 0);
        });
    }

    function emailStatusBadge(row) {
        const isEscritorio = currentDestination === 'escritorio';
        const hasEmail = isEscritorio ? !!row.accountant_email : !!row.email_1;
        const subject = isEscritorio ? 'escritorio' : 'contribuinte';
        if (hasEmail) {
            return '<span class="badge bg-green-lt">Com e-mail</span>';
        }
        return `<span class="badge bg-yellow-lt" data-bs-toggle="tooltip" title="${escapeHtml(isEscritorio ? 'Escritorio sem e-mail cadastrado' : 'Contribuinte sem e-mail cadastrado')}">Sem e-mail</span>`;
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function emailsInline(row) {
        if (currentDestination === 'escritorio') {
            const email = row.accountant_email || '';
            return email ? `<div>${escapeHtml(email)}</div>` : '<span class="text-muted">-</span>';
        }
        const emails = [row.email_1, row.email_2, row.email_3].filter(Boolean);
        if (!emails.length) return '<span class="text-muted">-</span>';
        return emails.map((e) => `<div>${escapeHtml(e)}</div>`).join('');
    }

    function renderRecipients(payload) {
        setCards(payload.cards || {});
        const rows = payload.rows || [];
        const body = document.getElementById('recipientsBody');
        const head = document.querySelector('#recipientsTable thead tr');
        const isEscritorio = currentDestination === 'escritorio';

        if (head) {
            head.innerHTML = isEscritorio
                ? '<th>Escritório</th><th>E-mail</th><th>CNPJ</th><th>Cidade / UF</th><th>Status e-mail</th>'
                : '<th>Contribuinte</th><th>E-mails</th><th>Escritório</th><th>Enquadramento</th><th>Status e-mail</th>';
        }

        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="5" class="text-muted">Nenhum destinatario encontrado.</td></tr>';
        } else if (isEscritorio) {
            body.innerHTML = rows.map((row) => `
                <tr>
                    <td data-sort-value="${escapeHtml(row.accountant_name || '')}"><strong>${escapeHtml(row.accountant_name || '-')}</strong></td>
                    <td>${emailsInline(row)}</td>
                    <td>${escapeHtml(row.accountant_document || '-')}</td>
                    <td>${escapeHtml(row.accountant_city_line || '-')}</td>
                    <td data-sort-value="${row.accountant_email ? 'com-email' : 'sem-email'}">${emailStatusBadge(row)}</td>
                </tr>
            `).join('');
        } else {
            body.innerHTML = rows.map((row) => `
                <tr>
                    <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                    <td>${emailsInline(row)}</td>
                    <td data-sort-value="${escapeHtml(row.accountant_name || '')}">${escapeHtml(row.accountant_name || '-')}</td>
                    <td data-sort-value="${escapeHtml(row.company_size_acronym || '')}">${escapeHtml(row.company_size_acronym || '-')}<div class="text-muted">${escapeHtml(row.regime_name || '')}</div></td>
                    <td data-sort-value="${row.email_1 ? 'com-email' : 'sem-email'}">${emailStatusBadge(row)}<div class="text-muted">${dateLabel(row.registered_at)}</div></td>
                </tr>
            `).join('');
            window.SindGCopy?.refresh(body);
        }

        body.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
            bootstrap.Tooltip.getOrCreateInstance(el);
        });
        renderRecipientsPagination();
    }

    function renderRecipientsPagination() {
        recipientsPager = window.SindGTablePager?.init(document.getElementById('recipientsTable'), {
            serverSide: true,
            onPageChange: (state) => {
                recipientsPagination.per_page = state.pageSize;
                loadRecipients(state.page);
            },
        }) || recipientsPager;
        recipientsPager?.setServerData(recipientsPagination);
    }

    function requestJson(path, callback) {
        return fetch(apiUrl(path), {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Nao foi possivel carregar o malling.');
                    return;
                }

                callback(payload.data);
            })
            .catch(() => showToast('Nao foi possivel carregar o malling.'));
    }

    function loadRecipients(page = recipientsPagination.page || 1) {
        currentDestination = document.getElementById('filterDestination')?.value || 'contribuinte';
        const params = queryParams();
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(recipientsPagination.per_page || 50));

        return fetch(`/api/mailing/recipients/?${params.toString()}`, {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Nao foi possivel carregar o malling.');
                    return;
                }

                recipientsPagination = payload.meta?.pagination || {
                    page: Number(page || 1),
                    per_page: Number(recipientsPagination.per_page || 50),
                    total: (payload.data?.rows || []).length,
                    total_pages: 1,
                };
                renderRecipients(payload.data);
            })
            .catch(() => showToast('Nao foi possivel carregar o malling.'));
    }

    function loadFormData() {
        fetch('/api/mailing/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Nao foi possivel carregar filtros.');
                    return;
                }

                const data = payload.data;
                fillSelect('filterCity', data.cities || []);
                fillSelect('filterActivity', data.activities || []);
                fillSelect('filterRegime', data.regimes || []);
                fillSelect('filterSize', data.company_sizes || []);
                fillSelect('filterAccountant', data.accountants || []);
                fillSelect('filterCompany', data.companies || []);
                fillSelect('filterYear', (data.years || []).map((year) => ({id: year, label: year})));
                fillSelect('filterType', data.contribution_types || []);
                if (window.SindGSearchableSelect) {
                    [
                        ['filterYear', 'Buscar exercicio'],
                        ['filterCity', 'Buscar cidade'],
                        ['filterActivity', 'Buscar CNAE'],
                        ['filterAccountant', 'Buscar escritorio'],
                        ['filterCompany', 'Buscar contribuinte'],
                    ].forEach(([id, placeholder]) => {
                        window.SindGSearchableSelect.enhance(document.getElementById(id), {
                            placeholder,
                            emptyText: 'Nenhum resultado encontrado.',
                            allowClear: true,
                        });
                    });
                }
                loadRecipients(1);
            })
            .catch(() => showToast('Nao foi possivel carregar filtros.'));
    }

    function clearFilters() {
        document.querySelectorAll('.mailing-toolbar input, .mailing-toolbar select').forEach((element) => {
            if (element.type === 'checkbox') {
                element.checked = false;
                return;
            }

            element.value = '';
        });
        window.SindGSearchableSelect?.refreshAll();
        loadRecipients(1);
    }

    function loadEmailTemplates(callback) {
        fetch('/api/mailing/email-templates/', {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Nao foi possivel carregar templates.');
                    return;
                }
                emailTemplates = payload.data?.templates || [];
                fillCampaignTemplateSelect();
                fillFilterTemplateSelect();
                renderEmailTemplateList();
                if (typeof callback === 'function') callback();
            })
            .catch(() => showToast('Nao foi possivel carregar templates.'));
    }

    function renderEmailTemplateList() {
        const list = document.getElementById('emailTemplateList');
        if (!list) return;

        if (!emailTemplates.length) {
            list.innerHTML = '<div class="text-muted small p-2">Nenhum template cadastrado.</div>';
            return;
        }

        list.innerHTML = emailTemplates.map((template) => `
            <button class="list-group-item list-group-item-action" type="button" data-email-template-id="${escapeHtml(template.id)}">
                <div class="fw-bold">${escapeHtml(template.name)}</div>
                <div class="text-muted small">
                    ${Number(template.is_default) === 1 ? 'padrao' : ''}
                    ${Number(template.status) === 0 ? ' · inativo' : ''}
                </div>
            </button>
        `).join('');
    }

    function fillEmailTemplateForm(template = null) {
        const data = template || {
            id: '',
            name: '',
            subject: '',
            body_html: '<p>Ola, {contribuinte}.</p>{mensagem}<p>Atenciosamente,<br>{sindicato}</p><p><a href="{opt_out_url}">Nao desejo mais receber estes e-mails</a><br><a href="{privacy_url}">Privacidade e LGPD</a></p>',
            body_text: 'Ola, {contribuinte}.\n\n{mensagem}\n\nAtenciosamente,\n{sindicato}\n\nDescadastro: {opt_out_url}\nPrivacidade e LGPD: {privacy_url}',
            is_default: 0,
        };
        document.getElementById('email_template_id').value = data.id || '';
        document.getElementById('email_template_name').value = data.name || '';
        document.getElementById('email_template_subject').value = data.subject || '';
        document.getElementById('email_template_body_text').value = data.body_text || '';
        document.getElementById('email_template_default').checked = Number(data.is_default || 0) === 1;
        document.getElementById('deleteEmailTemplateButton').disabled = !data.id;
        setEditorContent(data.body_html || '');
    }

    function saveEmailTemplate() {
        syncEditorToTextarea();
        const id = document.getElementById('email_template_id').value;
        const method = id ? 'PUT' : 'POST';
        const url = id ? `/api/mailing/email-templates/?id=${encodeURIComponent(id)}` : '/api/mailing/email-templates/';
        return runWithLoading(() => fetch(url, {
            method,
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify({
                name: document.getElementById('email_template_name').value.trim(),
                subject: document.getElementById('email_template_subject').value.trim(),
                body_html: document.getElementById('email_template_body_html').value,
                body_text: document.getElementById('email_template_body_text').value,
                is_default: document.getElementById('email_template_default').checked ? 1 : 0,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Template salvo.');
                if (payload.success) loadEmailTemplates();
            })
            .catch(() => showToast('Nao foi possivel salvar template.')), 'Salvando template...');
    }

    function deleteEmailTemplate() {
        const id = document.getElementById('email_template_id').value;
        if (!id) return;
        fetch(`/api/mailing/email-templates/?id=${encodeURIComponent(id)}`, {
            method: 'DELETE',
            headers: {'Accept': 'application/json'},
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Template inativado.');
                if (payload.success) {
                    fillEmailTemplateForm();
                    loadEmailTemplates();
                }
            })
            .catch(() => showToast('Nao foi possivel inativar template.'));
    }

    function campaignStatusBadge(status) {
        const map = {
            queued:     ['bg-azure-lt',     'Na fila'],
            processing: ['bg-orange-lt',    'Processando'],
            sent:       ['bg-green-lt',     'Enviado'],
            partial:    ['bg-yellow-lt',    'Parcial'],
            failed:     ['bg-red-lt',       'Falha'],
            cancelled:  ['bg-secondary-lt', 'Cancelado'],
            draft:      ['bg-secondary-lt', 'Rascunho'],
        };
        const [cls, label] = map[status] || ['bg-secondary-lt', status];
        return `<span class="badge ${cls}">${label}</span>`;
    }

    function queueStatusBadge(status) {
        const map = {
            queued:    ['bg-azure-lt',     'Na fila'],
            sending:   ['bg-orange-lt',    'Enviando'],
            sent:      ['bg-green-lt',     'Enviado'],
            failed:    ['bg-red-lt',       'Falha'],
            skipped:   ['bg-secondary-lt', 'Ignorado'],
            opted_out: ['bg-secondary-lt', 'Opt-out'],
        };
        const [cls, label] = map[status] || ['bg-secondary-lt', status];
        return `<span class="badge ${cls}">${label}</span>`;
    }

    const RETRYABLE_ERROR_PREFIXES = [
        'O provedor SMTP recusou ou adiou',
        'O servidor SMTP não respondeu dentro do tempo limite',
        'Falha ao conectar ao servidor SMTP',
    ];

    function queueRetryCell(row, campaignId) {
        if (row.status !== 'failed' || !RETRYABLE_ERROR_PREFIXES.some((prefix) => String(row.last_error || '').startsWith(prefix))) return '';
        const failedAt = new Date(String(row.updated_at || '').replace(' ', 'T'));
        const releaseAt = new Date(failedAt.getTime() + 3600 * 1000);
        if (isNaN(releaseAt.getTime()) || releaseAt > new Date()) {
            const hhmm = isNaN(releaseAt.getTime()) ? '' : ` às ${releaseAt.toLocaleTimeString('pt-BR', {hour: '2-digit', minute: '2-digit'})}`;
            return `<button type="button" class="btn btn-sm" disabled title="Disponível${hhmm}">Tentar de novo${hhmm ? ` (${hhmm.trim()})` : ''}</button>`;
        }
        return `<button type="button" class="btn btn-sm btn-primary" data-retry-campaign-id="${Number(campaignId)}" data-retry-queue-id="${Number(row.id)}">Tentar de novo</button>`;
    }

    function retryQueueItem(campaignId, queueId, button) {
        if (button) button.disabled = true;
        fetch(`/api/mailing/queue/retry/?campaign_id=${encodeURIComponent(campaignId)}&id=${encodeURIComponent(queueId)}`, {
            method: 'POST',
            headers: {'Accept': 'application/json'},
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Concluído.');
                if (payload.success) {
                    openCampaignQueue(campaignId, document.getElementById('campaignQueueTitle').textContent.replace(/^Fila — /, ''));
                    loadCampaigns();
                } else if (button) button.disabled = false;
            })
            .catch(() => {
                if (button) button.disabled = false;
                showToast('Nao foi possivel reenfileirar.');
            });
    }

    function openCampaignQueue(campaignId, campaignName) {
        if (!campaignQueueModal) return;
        document.getElementById('campaignQueueTitle').textContent = `Fila — ${campaignName}`;
        const body = document.getElementById('campaignQueueBody');
        body.innerHTML = '<tr><td colspan="7" class="text-muted">Carregando...</td></tr>';
        campaignQueueModal.show();
        fetch(`/api/mailing/queue/?campaign_id=${encodeURIComponent(campaignId)}`, {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    body.innerHTML = `<tr><td colspan="7" class="text-muted">${escapeHtml(payload.message || 'Nao foi possivel carregar a fila.')}</td></tr>`;
                    return;
                }
                const rows = payload.data?.queue || [];
                body.innerHTML = rows.length ? rows.map((row) => `
                    <tr>
                        <td>${escapeHtml(row.recipient_name)}</td>
                        <td>${escapeHtml(row.recipient_email)}</td>
                        <td>${queueStatusBadge(row.status)}</td>
                        <td>${escapeHtml(row.attempts)}</td>
                        <td>${row.sent_at ? dateLabel(String(row.sent_at).substring(0, 10)) : '-'}</td>
                        <td class="text-muted small">${escapeHtml(row.last_error || '')}</td>
                        <td>${queueRetryCell(row, campaignId)}</td>
                    </tr>
                `).join('') : '<tr><td colspan="7" class="text-muted">Nenhum item na fila.</td></tr>';
                const pager = window.SindGTablePager?.init(document.getElementById('campaignQueueTable'));
                pager?.setPage(1);
                pager?.refresh();
            })
            .catch(() => {
                body.innerHTML = '<tr><td colspan="7" class="text-muted">Nao foi possivel carregar a fila.</td></tr>';
            });
    }

    function cancelCampaign(campaignId) {
        if (!confirm('Cancelar esta campanha? Os e-mails ainda nao enviados serao marcados como ignorados.')) return;
        fetch(`/api/mailing/campaigns/?id=${encodeURIComponent(campaignId)}`, {
            method: 'DELETE',
            headers: {'Accept': 'application/json'},
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Campanha cancelada.' : 'Nao foi possivel cancelar.'));
                if (payload.success) loadCampaigns();
            })
            .catch(() => showToast('Nao foi possivel cancelar a campanha.'));
    }

    function autoResizeTextarea(ta) {
        ta.style.height = 'auto';
        ta.style.height = (ta.scrollHeight + 2) + 'px';
    }

    function syncEditorToTextarea() {
        if (emailEditorRawMode) return;
        const visual = document.getElementById('emailEditorVisual');
        const ta = document.getElementById('email_template_body_html');
        if (visual && ta) ta.value = visual.innerHTML;
    }

    function setEditorContent(html) {
        const visual = document.getElementById('emailEditorVisual');
        const ta = document.getElementById('email_template_body_html');
        if (!visual || !ta) return;
        ta.value = html;
        visual.innerHTML = html;
        if (emailEditorRawMode) {
            emailEditorRawMode = false;
            ta.classList.add('d-none');
            visual.classList.remove('d-none');
            document.getElementById('emailEditorHtmlBtn')?.classList.remove('active');
            document.getElementById('emailEditorToolbar')?.querySelectorAll('[data-editor-cmd], #emailEditorLinkBtn').forEach((b) => { b.disabled = false; });
        }
    }

    function execEditorCmd(cmd) {
        const visual = document.getElementById('emailEditorVisual');
        if (!visual) return;
        visual.focus();
        document.execCommand(cmd, false, null);
        syncEditorToTextarea();
    }

    function toggleEmailEditorMode() {
        const visual = document.getElementById('emailEditorVisual');
        const ta = document.getElementById('email_template_body_html');
        const btn = document.getElementById('emailEditorHtmlBtn');
        if (!visual || !ta) return;
        emailEditorRawMode = !emailEditorRawMode;
        if (emailEditorRawMode) {
            ta.value = visual.innerHTML;
            visual.classList.add('d-none');
            ta.classList.remove('d-none');
            ta.style.borderTopLeftRadius = '0';
            ta.style.borderTopRightRadius = '0';
            autoResizeTextarea(ta);
            btn?.classList.add('active');
            document.getElementById('emailEditorToolbar')?.querySelectorAll('[data-editor-cmd], #emailEditorLinkBtn').forEach((b) => { b.disabled = true; });
        } else {
            visual.innerHTML = ta.value;
            ta.classList.add('d-none');
            visual.classList.remove('d-none');
            btn?.classList.remove('active');
            document.getElementById('emailEditorToolbar')?.querySelectorAll('[data-editor-cmd], #emailEditorLinkBtn').forEach((b) => { b.disabled = false; });
        }
    }

    function previewEmailTemplate() {
        syncEditorToTextarea();
        const html = document.getElementById('email_template_body_html').value;
        if (!html.trim()) {
            showToast('O template esta vazio.');
            return;
        }
        fetch('/api/mailing/email-templates/preview/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify({body_html: html}),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Nao foi possivel gerar a previa.');
                    return;
                }
                const frame = document.getElementById('emailPreviewFrame');
                frame.srcdoc = payload.data?.html || '';
                emailPreviewModal?.show();
            })
            .catch(() => showToast('Nao foi possivel gerar a previa.'));
    }

    function loadCampaigns() {
        return fetch('/api/mailing/campaigns/')
            .then((response) => response.json())
            .then((payload) => {
                const body = document.getElementById('campaignsBody');
                if (!body) return;
                if (!payload.success) {
                    body.innerHTML = '<tr><td colspan="5" class="text-muted">Nao foi possivel carregar campanhas.</td></tr>';
                    return;
                }
                const rows = payload.data?.campaigns || [];
                body.innerHTML = rows.length ? rows.map((campaign) => `
                    <tr>
                        <td>${escapeHtml(campaign.name)}<div class="text-muted">${escapeHtml(campaign.subject)}</div></td>
                        <td>${campaignStatusBadge(campaign.status)}</td>
                        <td>${escapeHtml(campaign.queued_count)}</td>
                        <td>${escapeHtml(campaign.sent_count)}</td>
                        <td>${escapeHtml(campaign.failed_count)}</td>
                        <td class="text-nowrap">
                            <button class="btn btn-sm" type="button" data-queue-campaign-id="${Number(campaign.id)}" data-campaign-name="${escapeHtml(campaign.name)}">Ver fila</button>
                            ${['queued', 'processing'].includes(campaign.status) ? `<button class="btn btn-sm btn-outline-danger ms-1" type="button" data-cancel-campaign-id="${Number(campaign.id)}">Cancelar</button>` : ''}
                        </td>
                    </tr>
                `).join('') : '<tr><td colspan="7" class="text-muted">Nenhuma campanha criada.</td></tr>';
                const pager = window.SindGTablePager?.init(document.getElementById('campaignsTable'));
                pager?.setPage(1);
                pager?.refresh();
            })
            .catch(() => showToast('Nao foi possivel carregar campanhas.'));
    }

    function setCampaignPreview(data, sendable, ignored) {
        campaignSendablePreview = sendable || [];
        campaignIgnoredPreview = ignored || [];
        const sendableCount = Number(data.will_send || campaignSendablePreview.length || 0);
        const recipientCount = Number(data.recipient_count || 0);
        const ignoredCount = Number(data.ignored_count || campaignIgnoredPreview.length || 0);
        document.getElementById('campaignSendableCount').textContent = String(sendableCount);
        document.getElementById('campaignRecipientCount').textContent = `${recipientCount} e-mail${recipientCount === 1 ? '' : 's'}`;
        document.getElementById('campaignIgnoredCount').textContent = String(ignoredCount);
        document.getElementById('campaignSendableDetailsBtn').disabled = campaignSendablePreview.length === 0;
        document.getElementById('campaignIgnoredDetailsBtn').disabled = campaignIgnoredPreview.length === 0;
    }

    function loadCampaignPreview() {
        const info = document.getElementById('campaignPreviewInfo');
        const createButton = document.getElementById('createCampaignButton');
        info.className = 'alert alert-info';
        info.textContent = 'Verificando destinatarios pelos filtros atuais...';
        createButton.disabled = true;
        setCampaignPreview({will_send: 0, recipient_count: 0, ignored_count: 0}, [], []);

        return runWithLoading(() => fetch(apiUrl('/api/mailing/campaigns/preview/'), {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    info.className = 'alert alert-warning';
                    info.textContent = payload.message || 'Nao foi possivel verificar destinatarios.';
                    return;
                }

                const data = payload.data || {};
                const toSend = Number(data.will_send || 0);
                const recipientCount = Number(data.recipient_count || 0);
                const ignored = Number(data.ignored_count || 0);
                setCampaignPreview(data, data.sendable_preview || [], data.ignored_preview || []);

                if (toSend === 0) {
                    info.className = 'alert alert-warning';
                    info.textContent = 'Nenhum destinatario com e-mail elegivel e consentimento valido nos filtros atuais.';
                    return;
                }

                info.className = 'alert alert-info';
                info.textContent = `${toSend} destinatario(s), ${recipientCount} e-mail(s) elegivel(is).${ignored > 0 ? ` ${ignored} contribuinte(s) serao ignorados; veja os motivos.` : ''}`;
                createButton.disabled = false;
            })
            .catch(() => {
                info.className = 'alert alert-warning';
                info.textContent = 'Nao foi possivel verificar destinatarios.';
            }), 'Verificando destinatários da campanha...');
    }

    function openCampaignDetails(kind) {
        if (!emailCampaignDetailsModal) return;
        const isIgnored = kind === 'ignored';
        const data = isIgnored ? campaignIgnoredPreview : campaignSendablePreview;
        const title = document.getElementById('emailCampaignDetailsTitle');
        const head = document.getElementById('emailCampaignDetailsHead');
        const rows = document.getElementById('emailCampaignDetailsRows');

        title.textContent = isIgnored ? 'Destinatarios ignorados na campanha' : 'Destinatarios que receberao';
        head.innerHTML = isIgnored
            ? '<tr><th>Contribuinte</th><th>Cidade</th><th>Motivo</th><th>Acao</th></tr>'
            : '<tr><th>Contribuinte</th><th>Cidade</th><th>E-mails</th></tr>';
        rows.innerHTML = data.length ? data.map((row) => {
            if (isIgnored) {
                return `<tr>
                    <td>${escapeHtml(row.contribuinte || '-')}<div class="text-muted">${escapeHtml(row.cnpj || '')}</div></td>
                    <td>${escapeHtml(row.cidade || '-')}</td>
                    <td>${escapeHtml(row.reason || '-')}</td>
                    <td class="text-nowrap">
                        ${row.company_id ? `<a class="btn btn-sm btn-outline-primary" href="/app/contribuintes/?edit_company_id=${encodeURIComponent(row.company_id)}">Contribuinte</a>` : ''}
                        ${row.accountant_id ? `<a class="btn btn-sm btn-outline-secondary ms-1" href="/app/escritorios/?edit_accountant_id=${encodeURIComponent(row.accountant_id)}">Escritorio</a>` : ''}
                    </td>
                </tr>`;
            }

            return `<tr>
                <td>${escapeHtml(row.contribuinte || '-')}<div class="text-muted">${escapeHtml(row.cnpj || '')}</div></td>
                <td>${escapeHtml(row.cidade || '-')}</td>
                <td>${(row.recipients || []).map((recipient) => `<div>${escapeHtml(recipient.email || '')}</div>`).join('')}</td>
            </tr>`;
        }).join('') : '<tr><td colspan="4" class="text-muted">Nenhum item para exibir.</td></tr>';
        const pager = window.SindGTablePager?.init(document.getElementById('emailCampaignDetailsTable'));
        pager?.setPage(1);
        pager?.refresh();
        emailCampaignDetailsModal.show();
    }

    function createCampaign() {
        const filters = Object.fromEntries(queryParams().entries());
        const button = document.getElementById('createCampaignButton');
        return runButtonLoading(button, () => fetch('/api/mailing/campaigns/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify({
                name: document.getElementById('campaign_name').value.trim(),
                template_id: Number(document.getElementById('campaign_template').value || 0),
                campaign_message: document.getElementById('campaign_message').value.trim(),
                filters,
            }),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Campanha criada.');
                if (payload.success) {
                    document.getElementById('campaign_message').value = '';
                    return Promise.all([loadCampaigns(), loadCampaignPreview()]);
                }
                if (button) button.disabled = false;
            })
            .catch(() => {
                if (button) button.disabled = false;
                showToast('Nao foi possivel criar campanha.');
            }), 'Criando campanha...');
    }

    function processEmailQueue() {
        const button = document.getElementById('processEmailQueueButton');
        return runButtonLoading(button, () => fetch('/api/mailing/process/', {
            method: 'POST',
            headers: {'Accept': 'application/json'},
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || 'Fila processada.');
                return loadCampaigns();
            })
            .catch(() => showToast('Nao foi possivel processar fila.')), 'Processando fila de e-mails...');
    }

    document.getElementById('campaignQueueBody')?.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-retry-queue-id]');
        if (btn && !btn.disabled) retryQueueItem(Number(btn.dataset.retryCampaignId), Number(btn.dataset.retryQueueId), btn);
    });

    if (canEmailMalling && document.getElementById('emailTemplateModal')) {
        emailTemplateModal = new bootstrap.Modal(document.getElementById('emailTemplateModal'));
        emailCampaignModal = new bootstrap.Modal(document.getElementById('emailCampaignModal'));
        emailCampaignDetailsModal = new bootstrap.Modal(document.getElementById('emailCampaignDetailsModal'));
        campaignQueueModal = new bootstrap.Modal(document.getElementById('campaignQueueModal'));
        emailPreviewModal = new bootstrap.Modal(document.getElementById('emailPreviewModal'));

        document.getElementById('emailTemplatesButton')?.addEventListener('click', () => {
            loadEmailTemplates(() => {
                fillEmailTemplateForm(emailTemplates.find((template) => Number(template.is_default) === 1) || emailTemplates[0] || null);
                emailTemplateModal.show();
            });
        });
        document.getElementById('emailCampaignButton')?.addEventListener('click', () => {
            loadEmailTemplates(() => {
                const preselected = document.getElementById('filterEmailTemplate')?.value;
                if (preselected) {
                    const tplSelect = document.getElementById('campaign_template');
                    if (tplSelect) tplSelect.value = preselected;
                }
                document.getElementById('campaign_name').value = `Malling ${new Date().toLocaleDateString('pt-BR')}`;
                loadCampaigns();
                loadCampaignPreview();
                emailCampaignModal.show();
            });
        });
        document.getElementById('newEmailTemplateButton')?.addEventListener('click', () => fillEmailTemplateForm());
        document.getElementById('saveEmailTemplateButton')?.addEventListener('click', (event) => {
            runButtonLoading(event.currentTarget, saveEmailTemplate, 'Salvando template...');
        });
        document.getElementById('deleteEmailTemplateButton')?.addEventListener('click', deleteEmailTemplate);
        document.getElementById('previewEmailTemplateButton')?.addEventListener('click', previewEmailTemplate);
        document.getElementById('createCampaignButton')?.addEventListener('click', createCampaign);
        document.getElementById('campaignSendableDetailsBtn')?.addEventListener('click', () => openCampaignDetails('sendable'));
        document.getElementById('campaignIgnoredDetailsBtn')?.addEventListener('click', () => openCampaignDetails('ignored'));
        document.getElementById('processEmailQueueButton')?.addEventListener('click', processEmailQueue);

        document.getElementById('emailTemplateList')?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-email-template-id]');
            if (!button) return;
            const template = emailTemplates.find((item) => String(item.id) === String(button.dataset.emailTemplateId));
            if (template) fillEmailTemplateForm(template);
        });

        document.getElementById('campaignsBody')?.addEventListener('click', (event) => {
            const queueBtn = event.target.closest('[data-queue-campaign-id]');
            if (queueBtn) {
                openCampaignQueue(Number(queueBtn.dataset.queueCampaignId), queueBtn.dataset.campaignName);
                return;
            }
            const cancelBtn = event.target.closest('[data-cancel-campaign-id]');
            if (cancelBtn) cancelCampaign(Number(cancelBtn.dataset.cancelCampaignId));
        });

        document.getElementById('emailEditorVisual')?.addEventListener('input', syncEditorToTextarea);

        document.getElementById('emailEditorToolbar')?.addEventListener('mousedown', (event) => {
            const cmdBtn = event.target.closest('[data-editor-cmd]');
            if (cmdBtn) {
                event.preventDefault();
                execEditorCmd(cmdBtn.dataset.editorCmd);
                return;
            }
            if (event.target.closest('#emailEditorLinkBtn')) {
                event.preventDefault();
                const url = prompt('URL do link (ex: https://www.exemplo.com.br):');
                if (!url) return;
                document.getElementById('emailEditorVisual')?.focus();
                document.execCommand('createLink', false, url.trim());
                syncEditorToTextarea();
                return;
            }
            if (event.target.closest('#emailEditorHtmlBtn')) {
                event.preventDefault();
                toggleEmailEditorMode();
            }
        });

        document.getElementById('email_template_body_html')?.addEventListener('input', (e) => autoResizeTextarea(e.target));
        document.getElementById('email_template_body_html')?.addEventListener('keydown', (e) => {
            if (e.key !== 'Tab') return;
            e.preventDefault();
            const start = e.target.selectionStart;
            const end = e.target.selectionEnd;
            e.target.value = e.target.value.substring(0, start) + '    ' + e.target.value.substring(end);
            e.target.selectionStart = e.target.selectionEnd = start + 4;
        });

        document.getElementById('emailTemplateModal')?.addEventListener('click', (event) => {
            const chip = event.target.closest('[data-insert-var]');
            if (!chip) return;
            const token = chip.dataset.insertVar;
            if (emailEditorRawMode) {
                const ta = document.getElementById('email_template_body_html');
                if (!ta) return;
                const start = ta.selectionStart ?? ta.value.length;
                const end = ta.selectionEnd ?? ta.value.length;
                ta.value = ta.value.substring(0, start) + token + ta.value.substring(end);
                ta.selectionStart = ta.selectionEnd = start + token.length;
                ta.focus();
                autoResizeTextarea(ta);
            } else {
                const visual = document.getElementById('emailEditorVisual');
                if (!visual) return;
                visual.focus();
                document.execCommand('insertText', false, token);
                syncEditorToTextarea();
            }
        });
    }

    document.getElementById('applyFiltersButton').addEventListener('click', (event) => {
        runButtonLoading(event.currentTarget, () => loadRecipients(1), 'Carregando destinatários...');
    });
    document.getElementById('clearFiltersButton').addEventListener('click', clearFilters);
    document.getElementById('mailingAdvancedFilters')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Ocultar filtros';
    });
    document.getElementById('mailingAdvancedFilters')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Filtros avancados';
    });

    loadFormData();

    if (canEmailMalling) {
        loadEmailTemplates();
    }

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });
</script>
