<?php

declare(strict_types=1);

$permissions = $user['permissions'] ?? [];

if (is_string($permissions)) {
    $permissions = json_decode($permissions, true) ?: [];
}

$canExportMailing = in_array('tenant.mailing.export', is_array($permissions) ? $permissions : [], true);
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

    .template-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .75rem;
    }

    .template-grid .full {
        grid-column: 1 / -1;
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

    @media (max-width: 768px) {
        .template-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Etiquetas</h2>
            </div>
            <div class="col-auto ms-auto btn-list">
                <a class="btn" href="/app/contribuintes/">Contribuintes</a>
                <?php if ($canExportMailing): ?>
                    <button class="btn" type="button" id="templatesButton">Modelos de etiqueta</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="alert alert-info">
            Por padrão, entram apenas contribuintes ativos com "Emitir mala direta". Com o filtro <strong>sem e-mail elegível (boleto em aberto)</strong>, a lista segue quem tem boleto em aberto/parcial sem destinatário de envio patronal — alinhado à impressão postal dos boletos. Etiquetas e CSV usam os filtros da tela; campanhas digitais usam fila e SMTP em Institucional.
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <div class="mailing-toolbar sindg-filter-grid">
                    <?php if ($canExportMailing): ?>
                    <div>
                        <label class="form-label" for="filterTemplate">Modelo de impressão</label>
                        <select class="form-select" id="filterTemplate"></select>
                    </div>
                    <div>
                        <label class="form-label" for="filterDestination">Destino das etiquetas</label>
                        <select class="form-select" id="filterDestination">
                            <option value="contribuinte">Contribuinte</option>
                            <option value="escritorio">Escritório</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="labelStartRow">1ª etiqueta na folha (linha)</label>
                        <input class="form-control" type="number" id="labelStartRow" min="1" max="20" value="1" title="Folha parcial Pimaco: linha onde começa a primeira etiqueta">
                    </div>
                    <div>
                        <label class="form-label" for="labelStartCol">1ª etiqueta na folha (coluna)</label>
                        <input class="form-control" type="number" id="labelStartCol" min="1" max="10" value="1" title="Folha parcial Pimaco: coluna onde começa a primeira etiqueta">
                    </div>
                    <?php endif; ?>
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
                            <label class="form-label" for="filterBoletoYear">Exercício do boleto em aberto</label>
                            <select class="form-select" id="filterBoletoYear"></select>
                        </div>
                        <div>
                            <label class="form-label" for="filterBoletoType">Tipo do boleto em aberto</label>
                            <select class="form-select" id="filterBoletoType"></select>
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
                            <span class="form-check-label">Etiquetas de contribuintes pagantes no período</span>
                        </label>
                        <label class="form-check mb-2 align-self-end">
                            <input class="form-check-input" type="checkbox" id="filterBoletoWithoutEmail">
                            <span class="form-check-label">Somente boleto em aberto sem e-mail elegível (envio patronal)</span>
                        </label>
                    </div>
                </div>
                <div class="mailing-actions">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="subheader">Ações com os filtros atuais</div>
                            <div class="text-muted small">CSV, etiquetas e campanhas usam exatamente a segmentação exibida na lista.</div>
                        </div>
                        <div class="btn-list">
                            <button class="btn btn-orange" type="button" id="applyFiltersButton">Filtrar</button>
                            <button class="btn" type="button" id="clearFiltersButton">Limpar</button>
                            <?php if ($canExportMailing): ?>
                                <button class="btn" type="button" id="labelsButton">Imprimir etiquetas</button>
                                <button class="btn" type="button" id="exportButton">Exportar CSV</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row row-cards mb-3">
            <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Elegíveis</div><div class="mailing-card-value" data-card="eligible">0</div></div></div></div>
            <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Endereço completo</div><div class="mailing-card-value" data-card="address_complete">0</div></div></div></div>
            <div class="col-sm-4"><div class="card"><div class="card-body"><div class="subheader">Endereço pendente</div><div class="mailing-card-value" data-card="address_incomplete">0</div></div></div></div>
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
                            <th>Endereço</th>
                            <th>Cidade / CEP</th>
                            <th>Contato</th>
                            <th>Enquadramento</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="recipientsBody"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($canExportMailing): ?>
<div class="modal modal-blur fade" id="templateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Modelos de etiquetas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-lg-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-bold">Modelos salvos</div>
                            <button class="btn btn-sm" type="button" id="newTemplateButton">Novo</button>
                        </div>
                        <div class="list-group template-list" id="templateList"></div>
                    </div>
                    <div class="col-lg-8">
                        <form id="templateForm">
                            <input type="hidden" id="template_id">
                            <div class="template-grid">
                                <div class="full">
                                    <label class="form-label" for="template_name">Nome do modelo</label>
                                    <input class="form-control" id="template_name" maxlength="120" required>
                                </div>
                                <div>
                                    <label class="form-label" for="template_type">Tipo</label>
                                    <select class="form-select" id="template_type">
                                        <option value="adhesive">Folha adesiva</option>
                                        <option value="envelope">Envelope</option>
                                        <option value="malote">Malote</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="template_paper_size">Papel</label>
                                    <select class="form-select" id="template_paper_size">
                                        <option value="A4">A4</option>
                                        <option value="LETTER">Carta</option>
                                        <option value="CUSTOM">Personalizado</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="template_orientation">Orientação</label>
                                    <select class="form-select" id="template_orientation">
                                        <option value="portrait">Retrato</option>
                                        <option value="landscape">Paisagem</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label" for="template_font_size">Fonte (pt)</label>
                                    <input class="form-control" id="template_font_size" type="number" min="6" max="18" step="0.5">
                                </div>
                                <div>
                                    <label class="form-label" for="template_columns">Colunas</label>
                                    <input class="form-control" id="template_columns" type="number" min="1" max="5">
                                </div>
                                <div>
                                    <label class="form-label" for="template_rows">Linhas</label>
                                    <input class="form-control" id="template_rows" type="number" min="1" max="12">
                                </div>
                                <div>
                                    <label class="form-label" for="template_width">Largura etiqueta (mm)</label>
                                    <input class="form-control" id="template_width" type="number" min="20" max="300" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_height">Altura etiqueta (mm)</label>
                                    <input class="form-control" id="template_height" type="number" min="10" max="250" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_gap_x">Espaço horizontal (mm)</label>
                                    <input class="form-control" id="template_gap_x" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_gap_y">Espaço vertical (mm)</label>
                                    <input class="form-control" id="template_gap_y" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_padding_y">Recuo interno vertical (mm)</label>
                                    <input class="form-control" id="template_padding_y" type="number" min="0" max="30" step="0.5">
                                </div>
                                <div>
                                    <label class="form-label" for="template_padding_x">Recuo interno horizontal (mm)</label>
                                    <input class="form-control" id="template_padding_x" type="number" min="0" max="30" step="0.5">
                                </div>
                                <div>
                                    <label class="form-label" for="template_margin_top">Margem superior (mm)</label>
                                    <input class="form-control" id="template_margin_top" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_margin_right">Margem direita (mm)</label>
                                    <input class="form-control" id="template_margin_right" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_margin_bottom">Margem inferior (mm)</label>
                                    <input class="form-control" id="template_margin_bottom" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div>
                                    <label class="form-label" for="template_margin_left">Margem esquerda (mm)</label>
                                    <input class="form-control" id="template_margin_left" type="number" min="0" max="50" step="0.1">
                                </div>
                                <div class="full">
                                    <label class="form-label" for="template_extra_text">Texto adicional</label>
                                    <textarea class="form-control" id="template_extra_text" rows="2" maxlength="500"></textarea>
                                </div>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_show_sender">
                                    <span class="form-check-label">Exibir remetente</span>
                                </label>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_show_document">
                                    <span class="form-check-label">Exibir CNPJ</span>
                                </label>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_show_contact">
                                    <span class="form-check-label">Exibir telefone/e-mail</span>
                                </label>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_show_contribution">
                                    <span class="form-check-label">Exibir filtro de contribuição</span>
                                </label>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_uppercase">
                                    <span class="form-check-label">Nome em maiúsculas</span>
                                </label>
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="template_default">
                                    <span class="form-check-label">Modelo padrão</span>
                                </label>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn me-auto" type="button" id="deleteTemplateButton">Inativar</button>
                <button class="btn" type="button" data-bs-dismiss="modal">Fechar</button>
                <button class="btn btn-orange" type="button" id="saveTemplateButton">Salvar modelo</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (false): // email campaign modals moved to /app/malling ?>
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
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{logo_assinatura}" data-bs-toggle="tooltip" title="Logo menor (max 40×120px) para usar em assinatura de e-mail (vazio no modo texto simples)">{logo_assinatura}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{mensagem}" data-bs-toggle="tooltip" title="Mensagem personalizada da campanha">{mensagem}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{contribuinte}" data-bs-toggle="tooltip" title="Razão social do contribuinte (modo empresa) ou nome do escritório (modo escritório)">{contribuinte}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{fantasia}" data-bs-toggle="tooltip" title="Nome fantasia do contribuinte (vazio em modo escritório)">{fantasia}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{cnpj}" data-bs-toggle="tooltip" title="CNPJ do contribuinte (vazio em modo escritório)">{cnpj}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{cidade}" data-bs-toggle="tooltip" title="Cidade do contribuinte (vazio em modo escritório)">{cidade}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{uf}" data-bs-toggle="tooltip" title="UF do contribuinte (vazio em modo escritório)">{uf}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{escritorio}" data-bs-toggle="tooltip" title="Nome do escritório contábil responsável">{escritorio}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{quantidade_contribuintes}" data-bs-toggle="tooltip" title="Quantidade de contribuintes na carteira (modo escritório)">{quantidade_contribuintes}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{contribuintes_lista}" data-bs-toggle="tooltip" title="Lista de contribuintes da carteira com CNPJ e cidade (modo escritório)">{contribuintes_lista}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{sindicato}" data-bs-toggle="tooltip" title="Nome do sindicato remetente">{sindicato}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{opt_out_url}" data-bs-toggle="tooltip" title="Link de descadastramento obrigatório por lei">{opt_out_url}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{privacy_url}" data-bs-toggle="tooltip" title="Link para a política de privacidade do sindicato">{privacy_url}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto}" data-bs-toggle="tooltip" title="Link público do boleto em aberto mais recente. Em modo empresa: URL direta. Em modo escritório: lista HTML com um link por contribuinte.">{link_boleto}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto_sindical}" data-bs-toggle="tooltip" title="Link público do boleto sindical em aberto mais recente (tipos de contribuição com categoria = Sindical)">{link_boleto_sindical}</button>
                                    <button class="btn btn-sm btn-outline-secondary var-chip" type="button" data-insert-var="{link_boleto_patronal}" data-bs-toggle="tooltip" title="Link público do boleto patronal em aberto mais recente (tipos de contribuição com categoria = Patronal)">{link_boleto_patronal}</button>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="email_template_body_text">Versão texto simples (fallback)</label>
                                <textarea class="form-control" id="email_template_body_text" rows="5"></textarea>
                                <div class="form-hint">
                                    Usada por clientes de e-mail que bloqueiam HTML ou por acessibilidade. Não precisa de tags; mantenha {mensagem} uma vez, como no modelo visual.
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" id="email_template_default">
                                    <span class="form-check-label">Template padrão</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn me-auto" type="button" id="deleteEmailTemplateButton">Inativar</button>
                <button class="btn" type="button" data-bs-dismiss="modal">Fechar</button>
                <button class="btn" type="button" id="previewEmailTemplateButton">Pré-visualizar</button>
                <button class="btn btn-orange" type="button" id="saveEmailTemplateButton">Salvar template</button>
            </div>
        </div>
    </div>
</div>

<div class="modal modal-blur fade" id="emailCampaignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Criar campanha de e-mail</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info" id="campaignPreviewInfo">
                    A campanha usa os filtros atuais da tela. Verificando destinatários...
                </div>
                <div class="alert alert-light border">
                    Campanhas ficam em fila. Cada clique em <strong>Processar fila</strong> usa o limite configurado em Institucional > E-mail e SMTP; repita o processamento ou use o worker para concluir filas maiores. O provedor SMTP pode ter limites próprios de envio.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="card card-sm">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between gap-3">
                                    <div>
                                        <div class="subheader">Destinatários que receberão</div>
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
                                        <div class="text-muted small">Sem e-mail válido, opt-out ou fora da regra</div>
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
                        <textarea class="form-control" id="campaign_message" rows="5" placeholder="Ex.: Informamos que o vencimento das convenções será em 30/06/2026."></textarea>
                        <div class="form-hint">
                            Este é um único texto. Ele substitui todos os pontos {mensagem} do template selecionado; por isso o ideal é usar {mensagem} apenas uma vez no template.
                        </div>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="fw-bold mb-2">Últimas campanhas</div>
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
                <div class="text-muted small mt-2">Use a paginação para navegar em listas grandes sem ocupar o modal inteiro.</div>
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
                                <th>Destinatário</th>
                                <th>E-mail</th>
                                <th>Status</th>
                                <th>Tentativas</th>
                                <th>Enviado em</th>
                                <th>Erro</th>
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
                <h5 class="modal-title">Prévia do template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body p-0">
                <iframe id="emailPreviewFrame" style="width:100%;height:520px;border:0;display:block;"></iframe>
            </div>
            <div class="modal-footer">
                <span class="text-muted small me-auto">Dados de exemplo — não representa um destinatário real.</span>
                <button type="button" class="btn" data-bs-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
    const canExportMailing = <?= json_encode($canExportMailing) ?>;
    let recipientsPagination = {page: 1, per_page: 50, total: 0, total_pages: 1};
    let recipientsPager = null;
    let labelTemplates = [];
    let templateModal = null;
    let companyCities = [];
    let accountantCities = [];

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

    function fillSelect(id, rows, placeholder = 'Todos') {
        const select = document.getElementById(id);

        if (!select) return;

        select.innerHTML = `<option value="">${placeholder}</option>` + (rows || []).map((row) => (
            `<option value="${escapeHtml(row.id)}">${escapeHtml(row.label)}</option>`
        )).join('');
    }

    function fillTemplateSelect() {
        const select = document.getElementById('filterTemplate');
        if (!select) return;

        const active = labelTemplates.filter((template) => Number(template.status ?? 1) === 1);
        select.innerHTML = active.map((template) => (
            `<option value="${escapeHtml(template.id)}">${escapeHtml(template.name)}${Number(template.is_default) === 1 ? ' (padrão)' : ''}</option>`
        )).join('');
        const defaultTemplate = active.find((t) => Number(t.is_default) === 1);
        if (defaultTemplate) select.value = defaultTemplate.id;
    }

    function queryParams() {
        const params = new URLSearchParams();
        const isEscritorio = (document.getElementById('filterDestination')?.value || 'contribuinte') === 'escritorio';
        const map = {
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
            template_id: 'filterTemplate',
        };

        Object.entries(map).forEach(([key, id]) => {
            const element = document.getElementById(id);
            const value = element ? element.value : '';
            if (value !== '') params.set(key, value);
        });

        const cityValue = document.getElementById('filterCity')?.value || '';
        if (cityValue !== '') {
            params.set(isEscritorio ? 'accountant_city' : 'city_id', cityValue);
        }

        if (document.getElementById('filterIncomplete').checked) {
            params.set('include_incomplete_address', '1');
        }
        if (document.getElementById('filterPaidOnly').checked) {
            params.set('paid_only', '1');
        }
        if (document.getElementById('filterBoletoWithoutEmail')?.checked) {
            params.set('boleto_email_delivery', 'without_email');
            const boletoYear = document.getElementById('filterBoletoYear')?.value || '';
            const boletoType = document.getElementById('filterBoletoType')?.value || '';
            if (boletoYear !== '') params.set('open_boleto_exercise_year', boletoYear);
            if (boletoType !== '') params.set('open_boleto_contribution_type_id', boletoType);
        }

        return params;
    }

    function apiUrl(path) {
        const params = queryParams();
        return params.toString() ? `${path}?${params.toString()}` : path;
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

    function setCards(cards) {
        document.querySelectorAll('[data-card]').forEach((element) => {
            element.textContent = String(cards[element.dataset.card] ?? 0);
        });
    }

    function statusBadge(row) {
        if (row.address_complete) {
            return '<span class="badge bg-green-lt">Saneado</span>';
        }

        return '<span class="badge bg-yellow-lt">Endereço pendente</span>';
    }

    function documentInline(value, label = 'CNPJ') {
        return window.SindGCopy ? window.SindGCopy.inlineDocument(value, label) : escapeHtml(value || '-');
    }

    function renderRecipients(payload) {
        setCards(payload.cards || {});
        const rows = payload.rows || [];
        const body = document.getElementById('recipientsBody');

        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="6" class="text-muted">Nenhum destinatário encontrado.</td></tr>';
        } else {
            body.innerHTML = rows.map((row) => `
                <tr>
                    <td data-sort-value="${escapeHtml(row.razao_social)}"><strong>${escapeHtml(row.razao_social)}</strong><div class="text-muted">${documentInline(row.cnpj, 'CNPJ')}</div></td>
                    <td data-sort-value="${escapeHtml(row.address_line || '')}">${escapeHtml(row.address_line || '-')}<div class="text-muted">${escapeHtml(row.district || '')}${row.complement ? ` · ${escapeHtml(row.complement)}` : ''}</div></td>
                    <td data-sort-value="${escapeHtml(row.city_line || '')}">${escapeHtml(row.city_line || '-')}<div class="text-muted">CEP ${escapeHtml(row.zip_code || '-')}</div></td>
                    <td data-sort-value="${escapeHtml(row.phone || '')}">${escapeHtml(row.phone || '-')}<div class="text-muted">${escapeHtml(row.email_1 || '')}</div></td>
                    <td data-sort-value="${escapeHtml(row.company_size_acronym || '')}">${escapeHtml(row.company_size_acronym || '-')}<div class="text-muted">${escapeHtml(row.regime_name || '')}</div></td>
                    <td data-sort-value="${row.address_complete ? 'saneado' : 'pendente'}">${statusBadge(row)}<div class="text-muted">${dateLabel(row.registered_at)}</div></td>
                </tr>
            `).join('');
            window.SindGCopy?.refresh(body);
        }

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
                    showToast(payload.message || 'Não foi possível carregar a mala direta.');
                    return;
                }

                callback(payload.data);
            })
            .catch(() => showToast('Não foi possível carregar a mala direta.'));
    }

    function loadRecipients(page = recipientsPagination.page || 1) {
        const params = queryParams();
        params.set('page', String(Math.max(1, Number(page || 1))));
        params.set('per_page', String(recipientsPagination.per_page || 50));
        const dest = document.getElementById('filterDestination')?.value || 'contribuinte';
        if (dest !== 'contribuinte') params.set('destination', dest);

        return fetch(`/api/mailing/recipients/?${params.toString()}`, {headers: {'Accept': 'application/json'}})
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar a mala direta.');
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
            .catch(() => showToast('Não foi possível carregar a mala direta.'));
    }

    function refreshTemplatesFromPayload(data) {
        labelTemplates = data.label_templates || [];
        fillTemplateSelect();
        renderTemplateList();
    }

    function loadFormData() {
        fetch('/api/mailing/form-data/')
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    showToast(payload.message || 'Não foi possível carregar filtros.');
                    return;
                }

                const data = payload.data;
                companyCities = data.cities || [];
                accountantCities = data.accountant_cities || [];
                fillSelect('filterCity', companyCities);
                fillSelect('filterActivity', data.activities || []);
                fillSelect('filterRegime', data.regimes || []);
                fillSelect('filterSize', data.company_sizes || []);
                fillSelect('filterAccountant', data.accountants || []);
                fillSelect('filterCompany', data.companies || []);
                const yearOptions = (data.years || []).map((year) => ({id: year, label: year}));
                fillSelect('filterYear', yearOptions);
                fillSelect('filterType', data.contribution_types || []);
                fillSelect('filterBoletoYear', yearOptions);
                fillSelect('filterBoletoType', data.contribution_types || []);
                refreshTemplatesFromPayload(data);
                if (window.SindGSearchableSelect) {
                    [
                        ['filterYear', 'Buscar exercício'],
                        ['filterBoletoYear', 'Buscar exercício'],
                        ['filterBoletoType', 'Buscar tipo'],
                        ['filterCity', 'Buscar cidade'],
                        ['filterActivity', 'Buscar CNAE'],
                        ['filterAccountant', 'Buscar escritório'],
                        ['filterCompany', 'Buscar contribuinte'],
                    ].forEach(([id, placeholder]) => {
                        window.SindGSearchableSelect.enhance(document.getElementById(id), {
                            placeholder,
                            emptyText: 'Nenhum resultado encontrado.',
                            allowClear: true,
                        });
                    });
                }

                document.getElementById('filterDestination')?.addEventListener('change', function () {
                    const isEsc = this.value === 'escritorio';
                    fillSelect('filterCity', isEsc ? accountantCities : companyCities);
                    if (window.SindGSearchableSelect) {
                        window.SindGSearchableSelect.enhance(document.getElementById('filterCity'), {
                            placeholder: 'Buscar cidade',
                            emptyText: 'Nenhum resultado encontrado.',
                            allowClear: true,
                        });
                    }
                    loadRecipients(1);
                });

                loadRecipients(1);
            })
            .catch(() => showToast('Não foi possível carregar filtros.'));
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

    function exportCsv() {
        if (!canExportMailing) {
            showToast('Seu perfil não possui permissão de exportação.');
            return;
        }

        const params = queryParams();
        const dest = document.getElementById('filterDestination')?.value || 'contribuinte';
        if (dest !== 'contribuinte') params.set('destination', dest);
        window.location.href = `/api/mailing/export/?${params.toString()}`;
    }

    function printLabels() {
        if (!canExportMailing) {
            showToast('Seu perfil não possui permissão de impressão.');
            return;
        }

        const params = queryParams();
        const sortedTh = document.querySelector('table[data-sindg-paginated] th[data-sort-dir]');
        if (sortedTh) {
            params.set('sort_col_name', sortedTh.textContent.trim());
            params.set('sort_dir', sortedTh.dataset.sortDir);
        }

        const dest = document.getElementById('filterDestination')?.value || 'contribuinte';
        if (dest !== 'contribuinte') params.set('destination', dest);

        const startRow = Number(document.getElementById('labelStartRow')?.value || 1);
        const startCol = Number(document.getElementById('labelStartCol')?.value || 1);
        if (startRow > 1) params.set('start_row', String(startRow));
        if (startCol > 1) params.set('start_col', String(startCol));

        const url = '/app/mala-direta/etiquetas/';
        window.open(params.toString() ? `${url}?${params.toString()}` : url, '_blank', 'noopener');
    }



    function templateValue(id, fallback = '') {
        const element = document.getElementById(id);
        return element ? element.value : fallback;
    }

    function templateChecked(id) {
        return document.getElementById(id)?.checked ? 1 : 0;
    }

    function templatePayload() {
        return {
            name: templateValue('template_name').trim(),
            template_type: templateValue('template_type', 'adhesive'),
            paper_size: templateValue('template_paper_size', 'A4'),
            orientation: templateValue('template_orientation', 'portrait'),
            columns_count: templateValue('template_columns', '2'),
            rows_count: templateValue('template_rows', '5'),
            label_width_mm: templateValue('template_width', '99'),
            label_height_mm: templateValue('template_height', '50'),
            gap_x_mm: templateValue('template_gap_x', '0'),
            gap_y_mm: templateValue('template_gap_y', '0'),
            padding_inside_y_mm: templateValue('template_padding_y', '7'),
            padding_inside_x_mm: templateValue('template_padding_x', '6'),
            margin_top_mm: templateValue('template_margin_top', '10'),
            margin_right_mm: templateValue('template_margin_right', '6'),
            margin_bottom_mm: templateValue('template_margin_bottom', '10'),
            margin_left_mm: templateValue('template_margin_left', '6'),
            font_size_pt: templateValue('template_font_size', '8.5'),
            extra_text: templateValue('template_extra_text').trim(),
            show_sender: templateChecked('template_show_sender'),
            show_document: templateChecked('template_show_document'),
            show_contact: templateChecked('template_show_contact'),
            show_contribution_info: templateChecked('template_show_contribution'),
            uppercase_name: templateChecked('template_uppercase'),
            is_default: templateChecked('template_default'),
        };
    }

    function fillTemplateForm(template = null) {
        const data = template || {
            id: '',
            name: '',
            template_type: 'adhesive',
            paper_size: 'A4',
            orientation: 'portrait',
            columns_count: 2,
            rows_count: 5,
            label_width_mm: 99,
            label_height_mm: 50,
            gap_x_mm: 0,
            gap_y_mm: 0,
            padding_inside_y_mm: 7,
            padding_inside_x_mm: 6,
            margin_top_mm: 10,
            margin_right_mm: 6,
            margin_bottom_mm: 10,
            margin_left_mm: 6,
            font_size_pt: 8.5,
            extra_text: '',
            show_sender: 0,
            show_document: 0,
            show_contact: 0,
            show_contribution_info: 0,
            uppercase_name: 1,
            is_default: 0,
        };

        document.getElementById('template_id').value = data.id || '';
        document.getElementById('template_name').value = data.name || '';
        document.getElementById('template_type').value = data.template_type || 'adhesive';
        document.getElementById('template_paper_size').value = data.paper_size || 'A4';
        document.getElementById('template_orientation').value = data.orientation || 'portrait';
        document.getElementById('template_columns').value = data.columns_count ?? 2;
        document.getElementById('template_rows').value = data.rows_count ?? 5;
        document.getElementById('template_width').value = data.label_width_mm ?? 99;
        document.getElementById('template_height').value = data.label_height_mm ?? 50;
        document.getElementById('template_gap_x').value = data.gap_x_mm ?? 0;
        document.getElementById('template_gap_y').value = data.gap_y_mm ?? 0;
        document.getElementById('template_padding_y').value = data.padding_inside_y_mm ?? 7;
        document.getElementById('template_padding_x').value = data.padding_inside_x_mm ?? 6;
        document.getElementById('template_margin_top').value = data.margin_top_mm ?? 10;
        document.getElementById('template_margin_right').value = data.margin_right_mm ?? 6;
        document.getElementById('template_margin_bottom').value = data.margin_bottom_mm ?? 10;
        document.getElementById('template_margin_left').value = data.margin_left_mm ?? 6;
        document.getElementById('template_font_size').value = data.font_size_pt ?? 8.5;
        document.getElementById('template_extra_text').value = data.extra_text || '';
        document.getElementById('template_show_sender').checked = Number(data.show_sender || 0) === 1;
        document.getElementById('template_show_document').checked = Number(data.show_document || 0) === 1;
        document.getElementById('template_show_contact').checked = Number(data.show_contact || 0) === 1;
        document.getElementById('template_show_contribution').checked = Number(data.show_contribution_info || 0) === 1;
        document.getElementById('template_uppercase').checked = Number(data.uppercase_name ?? 1) === 1;
        document.getElementById('template_default').checked = Number(data.is_default || 0) === 1;
        document.getElementById('deleteTemplateButton').disabled = !data.id;
    }

    function renderTemplateList() {
        const list = document.getElementById('templateList');
        if (!list) return;

        if (!labelTemplates.length) {
            list.innerHTML = '<div class="text-muted small p-2">Nenhum modelo cadastrado.</div>';
            return;
        }

        list.innerHTML = labelTemplates.map((template) => `
            <button class="list-group-item list-group-item-action" type="button" data-template-id="${escapeHtml(template.id)}">
                <div class="fw-bold">${escapeHtml(template.name)}</div>
                <div class="text-muted small">
                    ${escapeHtml(template.template_type_label || template.template_type)}
                    ${Number(template.is_default) === 1 ? ' · padrão' : ''}
                    ${Number(template.status) === 0 ? ' · inativo' : ''}
                </div>
            </button>
        `).join('');
    }

    function openTemplatesModal() {
        if (!canExportMailing) return;
        renderTemplateList();
        fillTemplateForm(labelTemplates.find((template) => Number(template.is_default) === 1) || labelTemplates[0] || null);
        templateModal?.show();
    }

    function saveTemplate() {
        const id = document.getElementById('template_id').value;
        const method = id ? 'PUT' : 'POST';
        const url = id ? `/api/mailing/templates/?id=${encodeURIComponent(id)}` : '/api/mailing/templates/';

        return runWithLoading(() => fetch(url, {
            method,
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
            body: JSON.stringify(templatePayload()),
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Modelo salvo.' : 'Não foi possível salvar.'));
                if (!payload.success) return;
                refreshTemplatesFromPayload(payload.data || {});
                fillTemplateForm(payload.data?.template || null);
            })
            .catch(() => showToast('Não foi possível salvar o modelo.')), 'Salvando modelo de etiqueta...');
    }

    function deleteTemplate() {
        const id = document.getElementById('template_id').value;
        if (!id) return;

        fetch(`/api/mailing/templates/?id=${encodeURIComponent(id)}`, {
            method: 'DELETE',
            headers: {'Accept': 'application/json'},
        })
            .then((response) => response.json())
            .then((payload) => {
                showToast(payload.message || (payload.success ? 'Modelo inativado.' : 'Não foi possível inativar.'));
                if (!payload.success) return;
                refreshTemplatesFromPayload(payload.data || {});
                fillTemplateForm(labelTemplates.find((template) => Number(template.is_default) === 1) || labelTemplates[0] || null);
            })
            .catch(() => showToast('Não foi possível inativar o modelo.'));
    }

    if (canExportMailing && document.getElementById('templateModal')) {
        templateModal = new bootstrap.Modal(document.getElementById('templateModal'));
        document.getElementById('templatesButton')?.addEventListener('click', openTemplatesModal);
        document.getElementById('newTemplateButton')?.addEventListener('click', () => fillTemplateForm());
        document.getElementById('saveTemplateButton')?.addEventListener('click', (event) => {
            runButtonLoading(event.currentTarget, saveTemplate, 'Salvando modelo de etiqueta...');
        });
        document.getElementById('deleteTemplateButton')?.addEventListener('click', deleteTemplate);
        document.getElementById('templateList')?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-template-id]');
            if (!button) return;
            const template = labelTemplates.find((item) => String(item.id) === String(button.dataset.templateId));
            if (template) fillTemplateForm(template);
        });
    }

    document.getElementById('applyFiltersButton').addEventListener('click', (event) => {
        runButtonLoading(event.currentTarget, () => loadRecipients(1), 'Carregando destinatários...');
    });
    document.getElementById('clearFiltersButton').addEventListener('click', clearFilters);
    document.getElementById('exportButton')?.addEventListener('click', exportCsv);
    document.getElementById('labelsButton')?.addEventListener('click', printLabels);
    document.getElementById('mailingAdvancedFilters')?.addEventListener('shown.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Ocultar filtros';
    });
    document.getElementById('mailingAdvancedFilters')?.addEventListener('hidden.bs.collapse', () => {
        document.getElementById('toggleAdvancedFiltersButton').textContent = 'Filtros avançados';
    });

    loadFormData();

    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });
</script>
