<style>
    .wizard-tabs .nav-link.active {
        border-bottom-color: #F97316;
        color: #F97316;
        font-weight: 600;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($user['tenant_name'] ?? 'Sindicato') ?></div>
                <h2 class="page-title">Configurações — Integrações</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php
            $tabBanking      = $canViewBanking ?? false;
            $tabCertificates = $canViewSindgCertificates ?? false;
            // Bancária tem prioridade quando as duas estão visíveis — mantém a
            // ordem que já existia na página antes das abas.
            $firstConfigTab  = $tabBanking ? 'bancaria' : 'certificados';
        ?>
        <div class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist" id="configuracoesTabs">
                    <?php if ($tabBanking): ?>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-config-bancaria"
                           class="nav-link<?= $firstConfigTab === 'bancaria' ? ' active' : '' ?>"
                           data-bs-toggle="tab" role="tab"
                           aria-selected="<?= $firstConfigTab === 'bancaria' ? 'true' : 'false' ?>">
                            Integração Bancária
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if ($tabCertificates): ?>
                    <li class="nav-item" role="presentation">
                        <a href="#tab-config-certificados"
                           class="nav-link<?= $firstConfigTab === 'certificados' ? ' active' : '' ?>"
                           data-bs-toggle="tab" role="tab"
                           aria-selected="<?= $firstConfigTab === 'certificados' ? 'true' : 'false' ?>">
                            Sistema de Certificados
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">

                    <?php if ($tabBanking): ?>
                    <div class="tab-pane<?= $firstConfigTab === 'bancaria' ? ' active show' : '' ?>" id="tab-config-bancaria" role="tabpanel">
                        <div id="certExpiryBanner" class="d-none mb-3"></div>

                        <div class="card mb-3">
                            <div class="card-header">
                                <h3 class="card-title">Contas com Integração Bancária</h3>
                                <div class="card-subtitle">Cada sindicato configura suas próprias credenciais no portal do banco. As chaves são criptografadas e nunca exibidas após o envio. Contas sem registro de boleto podem ser usadas para extrato.</div>
                            </div>
                            <div class="card-body p-0">
                                <div id="accountsContainer">
                                    <div class="p-4 text-muted">Carregando contas...</div>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">Logs de Comunicação com o Banco</h3>
                                <div class="card-options">
                                    <select class="form-select form-select-sm" id="logAccountFilter" style="min-width:180px">
                                        <option value="">Todas as contas</option>
                                    </select>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-vcenter table-nowrap card-table" data-sindg-paginated data-page-size="50">
                                        <thead>
                                            <tr>
                                                <th>Data</th>
                                                <th>Conta</th>
                                                <th>Operação</th>
                                                <th>HTTP</th>
                                                <th>ms</th>
                                                <th>Status</th>
                                                <th class="w-1"></th>
                                            </tr>
                                        </thead>
                                        <tbody id="logsTableBody">
                                            <tr><td colspan="7" class="text-muted p-3">Carregando...</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($tabCertificates): ?>
                    <div class="tab-pane<?= $firstConfigTab === 'certificados' ? ' active show' : '' ?>" id="tab-config-certificados" role="tabpanel">
                        <div class="card mb-3">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <div>
                                    <h3 class="card-title">Tokens técnicos — para o sistema de Certificados usar</h3>
                                    <div class="card-subtitle">Sentido oposto ao card abaixo: gere aqui um token para o sistema de Certificados usar ao consultar seus contribuintes/escritórios no SindG. Cole o token gerado na tela de Configurações do sistema de Certificados.</div>
                                </div>
                                <button type="button" class="btn btn-orange" id="sindgTokenNewBtn">+ Novo token</button>
                            </div>
                            <div class="card-body">
                                <div id="sindgTokenAlert" class="alert d-none mb-3" role="alert"></div>
                                <div id="sindgTokenRevealBox" class="alert alert-warning d-none mb-3">
                                    <div class="mb-2">Copie agora — este token não será exibido novamente.</div>
                                    <div class="input-group">
                                        <input type="text" class="form-control font-monospace" id="sindgTokenRevealField" readonly>
                                        <button type="button" class="btn btn-outline-secondary" id="sindgTokenCopyBtn">Copiar</button>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-link mt-1 p-0" id="sindgTokenRevealDismiss">Já copiei, esconder</button>
                                </div>
                                <div class="row g-2 align-items-end mb-3 d-none" id="sindgTokenNewForm">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label">Nome</label>
                                        <input type="text" class="form-control" id="sindgTokenName" value="Sistema de Certificados" maxlength="120">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label">Expiração (opcional)</label>
                                        <input type="datetime-local" class="form-control" id="sindgTokenExpiresAt">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label">Limite req/min (opcional)</label>
                                        <input type="number" class="form-control" id="sindgTokenRateLimit" min="1" placeholder="Padrão: 30">
                                    </div>
                                    <div class="col-12 col-md-2 d-flex gap-2">
                                        <button type="button" class="btn btn-orange flex-fill" id="sindgTokenCreateBtn">Criar</button>
                                        <button type="button" class="btn" id="sindgTokenCancelBtn">Cancelar</button>
                                    </div>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-vcenter">
                                        <thead>
                                        <tr>
                                            <th>Nome</th>
                                            <th>Status</th>
                                            <th>Prefixo</th>
                                            <th>Expiração</th>
                                            <th>Último uso</th>
                                            <th class="w-1">Ações</th>
                                        </tr>
                                        </thead>
                                        <tbody id="sindgTokenTableBody">
                                            <tr><td colspan="6" class="text-muted">Carregando...</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header">
                                <h3 class="card-title">Integração com o Sistema de Certificados</h3>
                                <div class="card-subtitle">O SindG consulta periodicamente o histórico de certificados emitidos para este sindicato. Informe a URL da instalação e o token técnico gerado lá — o token é armazenado criptografado e nunca é exibido novamente após o envio.</div>
                            </div>
                            <div class="card-body">
                                <div id="sindgCertAlert" class="alert d-none mb-3" role="alert"></div>
                                <div id="sindgCertStatusRow" class="d-flex align-items-center gap-2 mb-3 text-muted">
                                    <div class="spinner-border spinner-border-sm" role="status"></div>
                                    Carregando status...
                                </div>
                                <div class="row g-3">
                                    <div class="col-12 col-md-8">
                                        <label class="form-label required">URL da instalação</label>
                                        <input type="url" class="form-control" id="sindgCertBaseUrl" placeholder="https://certificados.exemplo.org.br">
                                        <div class="form-hint">Endereço base do sistema de certificados deste sindicato, sem barra final.</div>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label" id="sindgCertTokenLabel">Token</label>
                                        <input type="password" class="form-control" id="sindgCertToken" autocomplete="new-password" placeholder="Gerado no sistema de certificados">
                                        <div class="form-hint d-none" id="sindgCertTokenHint">Deixe em branco para manter o token atual.</div>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="sindgCertSyncDataConvencao">
                                            <span class="form-check-label">Sincronizar data da convenção (CCT)</span>
                                        </label>
                                        <div class="form-hint">Além do exercício, também envia a data da assembleia/CCT (`decision_date`) para o sistema de certificados.</div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-outline-danger d-none" id="sindgCertRemoveBtn">Remover</button>
                                <button type="button" class="btn btn-orange" id="sindgCertSaveBtn">Salvar</button>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($canViewBanking ?? false): ?>
<!-- Modal detalhe de log -->
<div class="modal modal-blur fade" id="logDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="logDetailTitle">Detalhe do Log</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="logDetailError" class="d-none alert alert-danger mb-3" role="alert">
                    <strong>Erro:</strong> <span id="logDetailErrorText"></span>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <div class="d-flex align-items-center mb-1">
                            <span class="fw-semibold small text-uppercase text-muted" style="letter-spacing:.05em">Request</span>
                            <button type="button" class="btn btn-sm btn-ghost-secondary ms-auto py-0" id="logDetailRequestToggle">Ver JSON</button>
                        </div>
                        <div id="logDetailRequest" class="border rounded p-2" style="max-height:340px;overflow:auto;font-size:.8125rem"></div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="d-flex align-items-center mb-1">
                            <span class="fw-semibold small text-uppercase text-muted" style="letter-spacing:.05em">Response</span>
                            <button type="button" class="btn btn-sm btn-ghost-secondary ms-auto py-0" id="logDetailResponseToggle">Ver JSON</button>
                        </div>
                        <div id="logDetailResponse" class="border rounded p-2" style="max-height:340px;overflow:auto;font-size:.8125rem"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal unificado de credenciais + certificado -->
<div class="modal modal-blur fade" id="credentialsModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Configurar Integração Bancária</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3">
                    As chaves devem ser geradas no portal do seu banco. O SindG apenas as armazena criptografadas — nunca as compartilha nem as exibe novamente.
                </div>
                <div class="alert alert-warning d-none mb-3" id="caixaSigcbHint">
                    Caixa SIGCB usa WebService SOAP/XML via SIBAR, sem OAuth2 e sem sandbox REST no SindG. Informe o Código do Beneficiário, o CNPJ do beneficiário e o certificado A1 quando o convênio exigir. A operação real depende de liberação formal do serviço pela Caixa.
                </div>
                <div class="alert alert-warning d-none mb-3" id="credNoApiAlert"></div>
                <input type="hidden" id="credBankAccountId">
                <div id="credWizardError" class="alert alert-danger d-none"></div>

                <ul class="nav nav-tabs wizard-tabs mb-3 banking-wizard" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link banking-wizard-tab active" data-wizard-target="1" role="tab">Conta</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link banking-wizard-tab" data-wizard-target="2" role="tab">Credenciais</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link banking-wizard-tab" data-wizard-target="3" role="tab">Segurança</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button type="button" class="nav-link banking-wizard-tab" data-wizard-target="4" role="tab">Revisão</button>
                    </li>
                </ul>

                <div class="banking-wizard-step" data-wizard-step="1">
                    <div class="alert alert-light border mb-3" id="credAccountSummary"></div>
                <div class="row g-3">
                    <div class="col-sm-6">
                        <label class="form-label required">Provider</label>
                        <select class="form-select" id="credProvider">
                            <?php foreach (\App\Banking\BankProviderRegistry::providerLabels() as $providerValue => $providerLabel): ?>
                                <?php if (empty(($providerSettings[$providerValue] ?? [])['enabled'])) { continue; } ?>
                                <option value="<?= htmlspecialchars($providerValue) ?>"><?= htmlspecialchars($providerLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-hint d-none" id="credProviderPortal"></div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label required">Ambiente</label>
                        <select class="form-select" id="credEnvironment">
                            <option value="production">Produção</option>
                            <option value="sandbox">Homologação / Sandbox</option>
                            <option value="testing" hidden>Testes (Caixa)</option>
                        </select>
                        <div class="form-hint text-warning d-none" id="sandboxHint">
                            Sandbox usa URLs de homologação do banco. Não conectar em produção.
                        </div>
                        <div class="form-hint text-warning d-none" id="testingHint">
                            Caixa: mesmas URLs de produção; o modo é controlado pelo convênio no banco.
                        </div>
                    </div>
                </div>
                </div>

                <div class="banking-wizard-step d-none" data-wizard-step="2">
                <div class="mt-3 mb-3">
                    <label class="form-label required" id="credClientIdLabel">Client ID</label>
                    <input type="text" class="form-control" id="credClientId" autocomplete="off" placeholder="Obtido no portal do banco">
                    <div class="form-hint d-none" id="credClientIdKeepHint">Deixe em branco para manter o identificador atual.</div>
                    <div class="form-hint d-none" id="credClientIdHintCaixa">
                        Código do Beneficiário de 7 dígitos informado pela Caixa ao convênio. Começa com 0 e é diferente do número da agência/conta.
                    </div>
                </div>
                <div class="mb-3" id="oauthScopeSection">
                    <label class="form-label">Escopo OAuth2 <span class="text-muted">(opcional)</span></label>
                    <input type="text" class="form-control" id="credOAuthScope" autocomplete="off" maxlength="255" placeholder="Deixe em branco para usar o padrão do provider">
                    <div class="form-hint d-none" id="oauthScopeHintBB">
                        BB padrão: <code>cobrancas.boletos-info cobrancas.boletos-requisicao</code>. Se o banco retornar "cliente não possui autorização", copie aqui exatamente o escopo liberado no portal do banco.
                    </div>
                </div>
                <div class="mb-3" id="statementOauthScopeSection">
                    <label class="form-label">Escopo OAuth2 para Extrato <span class="text-muted">(opcional)</span></label>
                    <input type="text" class="form-control" id="credStatementOAuthScope" autocomplete="off" maxlength="255" placeholder="Deixe em branco para usar o padrão do provider">
                    <div class="form-hint d-none" id="statementScopeHintBB">
                        BB padrão: <code>extrato-info</code>.
                    </div>
                    <div class="form-hint d-none" id="statementScopeHintSicoob">
                        Depende do escopo de conta corrente liberado no seu ambiente Sicoob.
                    </div>
                </div>
                <!-- Sandbox (ou Sicoob em qualquer ambiente): tipo de autenticação -->
                <div id="sandboxTokenTypeSection" class="d-none mb-3">
                    <label class="form-label">Tipo de Autenticação</label>
                    <div class="d-flex gap-4">
                        <label class="form-check">
                            <input class="form-check-input" type="radio" name="credTokenType" id="credTokenTypeOAuth2" value="oauth2" checked>
                            <span class="form-check-label">OAuth2 <span class="text-muted small">(Client ID + Secret)</span></span>
                        </label>
                        <label class="form-check">
                            <input class="form-check-input" type="radio" name="credTokenType" id="credTokenTypeStatic" value="static">
                            <span class="form-check-label">Token Estático <span class="text-muted small">(Bearer pré-emitido)</span></span>
                        </label>
                    </div>
                    <div class="form-hint">Use "Token Estático" quando o banco fornece um Bearer Token pronto, sem Client Secret para fluxo OAuth2.</div>
                    <div class="form-hint d-none" id="sicoobStaticHint">
                        Sicoob também fornece Access Token estático em produção, não só no sandbox — use esta opção se foi esse o token entregue pelo banco.
                    </div>
                </div>

                <!-- Client Secret (oculto quando token_type=static) -->
                <div class="mb-3" id="credClientSecretSection">
                    <label class="form-label" id="credClientSecretLabel">Client Secret <span class="text-muted" id="credClientSecretOptional"></span></label>
                    <input type="password" class="form-control" id="credClientSecret" autocomplete="new-password" placeholder="Obtido no portal do banco">
                    <div class="form-hint d-none" id="credClientSecretHint">Deixe em branco para manter o atual.</div>
                    <div class="form-hint d-none" id="credClientSecretHintCaixa">
                        CNPJ do sindicato (somente dígitos, 14 caracteres). Usado no cálculo de autenticação SIGCB por requisição.
                    </div>
                    <div class="form-hint d-none" id="credClientSecretHintSicoob">
                        O Sicoob não exige Client Secret — a autenticação OAuth2 usa apenas Client ID + certificado digital. Deixe em branco.
                    </div>
                </div>

                <!-- Token Estático (visível quando token_type=static) -->
                <div id="staticTokenSection" class="d-none">
                    <div class="mb-3">
                        <label class="form-label required">Access Token <span class="text-muted">(Bearer)</span></label>
                        <input type="password" class="form-control" id="credStaticToken" autocomplete="new-password" placeholder="eyJhbGciOiJSUzI1NiJ9…">
                        <div class="form-hint d-none" id="credStaticTokenHint">Deixe em branco para manter o atual.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Válido por</label>
                        <div class="input-group" style="max-width:180px">
                            <input type="number" class="form-control" id="credExpiresDays" value="30" min="1" max="365">
                            <span class="input-group-text">dias</span>
                        </div>
                        <div class="form-hint">Contado a partir de agora. Após expirar, atualize o token manualmente.</div>
                    </div>
                </div>

                <!-- BB: campos específicos -->
                <div id="bbSpecificFields" class="d-none">
                    <div class="mb-3">
                        <label class="form-label">App Key <span class="text-muted small">(gw-dev-app-key — opcional)</span></label>
                        <input type="password" class="form-control" id="credAppKey" autocomplete="new-password" placeholder="Chave de acionamento da API">
                        <div class="form-hint">No sandbox, pode ser diferente do Client ID. Em produção, geralmente são iguais — deixe em branco para usar o Client ID como App Key.</div>
                        <div class="form-hint d-none" id="credAppKeyHint">Deixe em branco para manter o atual.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Registration Access Token <span class="text-muted small">(opcional)</span></label>
                        <input type="password" class="form-control" id="credRegistrationToken" autocomplete="new-password" placeholder="Token para renovação de credenciais OAuth">
                        <div class="form-hint">Emitido pelo portal BB Developer. Necessário para gerar novas credenciais OAuth programaticamente.</div>
                        <div class="form-hint d-none" id="credRegTokenHint">Deixe em branco para manter o atual.</div>
                    </div>
                </div>

                <div class="mb-3" id="webhookSecretSection">
                    <label class="form-label">Webhook Secret <span class="text-muted">(opcional)</span></label>
                    <input type="password" class="form-control" id="credWebhookSecret" autocomplete="new-password" placeholder="Para validação HMAC dos eventos">
                    <div class="form-hint d-none" id="credWebhookHint">Deixe em branco para manter o atual.</div>
                </div>
                </div>

                <div class="banking-wizard-step d-none" data-wizard-step="3">
                <div class="alert alert-info d-none" id="partnerCertificateHint"></div>
                <div id="certSection">
                    <hr class="my-3">
                    <div class="mb-2 d-flex align-items-center gap-2">
                        <span class="fw-semibold">Certificado Digital</span>
                        <span class="text-muted small">(quando exigido pelo convênio)</span>
                    </div>

                    <!-- Cert existente -->
                    <div id="certExistingSection" class="d-none mb-3">
                        <div class="d-flex align-items-center gap-2 p-2 bg-green-lt rounded">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="#2fb344" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5l10 -10"></path></svg>
                            <span id="certExistingLabel" class="small"></span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="btnReplaceCert">Substituir ▾</button>
                        </div>
                    </div>

                    <!-- Upload cert -->
                    <div id="certUploadSection">
                        <div class="mb-3">
                            <label class="form-label">Arquivo de certificado (.pem ou .p12)</label>
                            <input type="file" class="form-control" id="credCertFile" accept=".pem,.p12">
                            <div class="form-hint">Armazenado fora do webroot (0600). Arquivos .p12 são convertidos automaticamente. Para Caixa SIGCB, informe apenas se a Caixa exigir certificado de cliente no convênio.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Senha do certificado <span class="text-muted">(para .p12)</span></label>
                            <input type="password" class="form-control" id="credCertPassword" autocomplete="new-password" placeholder="Deixe em branco se sem senha">
                        </div>
                    </div>
                </div>
                </div>

                <div class="banking-wizard-step d-none" data-wizard-step="4">
                    <div class="alert alert-light border mb-3" id="credReviewSummary"></div>
                <div id="credSaveError" class="alert alert-danger d-none"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-outline-secondary" id="credPrevBtn">Voltar</button>
                <button type="button" class="btn btn-orange" id="credNextBtn">Avançar</button>
                <button type="button" class="btn btn-outline-success d-none" id="credTestBtn" disabled>Testar Conexão</button>
                <button type="button" class="btn btn-orange d-none" id="credSaveBtn">Salvar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal confirmação de remoção -->
<div class="modal modal-blur fade" id="deleteCredentialsModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <svg xmlns="http://www.w3.org/2000/svg" class="icon mb-2 text-danger icon-lg" width="24" height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                    <path d="M4 7h16" />
                    <path d="M10 11v6" />
                    <path d="M14 11v6" />
                    <path d="M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2 -2l1 -12" />
                    <path d="M9 7v-3a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v3" />
                </svg>
                <h3>Remover credenciais?</h3>
                <div class="text-secondary">A integração API desta conta será desativada até que novas credenciais sejam configuradas.</div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancelar</button>
                        </div>
                        <div class="col">
                            <button type="button" class="btn btn-danger w-100" id="confirmDeleteCredentialsBtn">Remover</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canViewBanking ?? false): ?>
<script>
(function () {
    'use strict';

    const PROVIDER_SETTINGS = <?= json_encode($providerSettings ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const PROVIDER_LABELS = <?= json_encode(\App\Banking\BankProviderRegistry::providerLabels(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const FEBRABAN_PROVIDERS = <?= json_encode(\App\Banking\BankProviderRegistry::apiProviderMap(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const PROVIDER_KEYS = <?= json_encode([
        'bb' => \App\Banking\BankProviderRegistry::PROVIDER_BB_API,
        'sicoob' => \App\Banking\BankProviderRegistry::PROVIDER_SICOOB_API,
        'caixa' => \App\Banking\BankProviderRegistry::PROVIDER_CAIXA_SIGCB,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const STATUS_LABELS   = { configured: 'Configurado', testing: 'Testando', active: 'Ativo', error: 'Erro' };
    const STATUS_BADGE    = { configured: 'bg-blue-lt', testing: 'bg-yellow-lt', active: 'bg-green-lt', error: 'bg-red-lt' };
    const ENV_LABELS      = { production: 'Produção', sandbox: 'Sandbox', testing: 'Testes' };

    let accounts = [];
    let pendingDeleteBankAccountId = null;

    function escapeHtml(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function dateLabel(v) {
        if (!v) return '-';
        return String(v).slice(0, 10).split('-').reverse().join('/');
    }

    function expiryBadge(expiresAt) {
        if (!expiresAt) return '';
        const days = Math.ceil((new Date(expiresAt) - new Date()) / 86400000);
        if (days < 0)   return '<span class="badge bg-red-lt ms-1">Expirado</span>';
        if (days <= 30) return `<span class="badge bg-orange-lt ms-1">Expira em ${days}d</span>`;
        if (days <= 60) return `<span class="badge bg-yellow-lt ms-1">Expira em ${days}d</span>`;
        return `<span class="text-muted small ms-1">Válido até ${dateLabel(expiresAt)}</span>`;
    }

    function renderCertExpiryAlerts(accs) {
        const banner = document.getElementById('certExpiryBanner');
        const expiring = accs.filter((acc) => {
            if (!acc.certificate_expires_at) return false;
            return Math.ceil((new Date(acc.certificate_expires_at) - new Date()) / 86400000) <= 60;
        });
        if (!expiring.length) { banner.classList.add('d-none'); return; }
        banner.classList.remove('d-none');
        banner.innerHTML = expiring.map((acc) => {
            const days = Math.ceil((new Date(acc.certificate_expires_at) - new Date()) / 86400000);
            const cls  = days < 0 ? 'alert-danger' : days <= 30 ? 'alert-warning' : 'alert-info';
            const msg  = days < 0
                ? `Certificado <strong>${escapeHtml(acc.bank_name)}</strong> expirado em ${dateLabel(acc.certificate_expires_at)}. Atualize imediatamente.`
                : `Certificado <strong>${escapeHtml(acc.bank_name)}</strong> expira em ${days} dia(s) (${dateLabel(acc.certificate_expires_at)}).`;
            return `<div class="alert ${cls} mb-2">${msg} <button class="btn btn-sm btn-outline-secondary ms-2" onclick="openCredModal(${acc.id})">Renovar certificado</button></div>`;
        }).join('');
    }

    function renderAccounts(data) {
        accounts = data;
        renderCertExpiryAlerts(accounts);
        const container = document.getElementById('accountsContainer');

        if (!accounts.length) {
            container.innerHTML = '<div class="p-4 text-muted">Nenhuma conta bancária ativa para integração. Configure uma conta em Cadastros Base → Contas.</div>';
            return;
        }

        container.innerHTML = accounts.map((acc) => {
            const digit       = acc.account_digit ? `-${escapeHtml(acc.account_digit)}` : '';
            const wallet      = acc.wallet_code ? ` / Cart. ${escapeHtml(acc.wallet_code)}` : '';
            const accountLabel = `${escapeHtml(acc.bank_code_febraban)} ${escapeHtml(acc.bank_name)} / Ag. ${escapeHtml(acc.branch_code)} / Cc. ${escapeHtml(acc.account_number)}${digit}${wallet}`;
            const hasCred     = acc.has_credentials === true || acc.has_credentials === '1';
            const statusBadge = hasCred && acc.credential_status
                ? `<span class="badge ${STATUS_BADGE[acc.credential_status] || 'bg-secondary'} ms-2">${escapeHtml(STATUS_LABELS[acc.credential_status] || acc.credential_status)}</span>`
                : '';
            const envBadge = hasCred && acc.environment !== 'production' && acc.environment
                ? `<span class="badge bg-yellow-lt ms-1">${escapeHtml(ENV_LABELS[acc.environment] || acc.environment)}</span>`
                : '';

            return `
            <div class="p-3 border-bottom">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold">${accountLabel}${statusBadge}${envBadge}</div>
                        ${hasCred
                            ? `<div class="text-muted small">Provider: ${escapeHtml(PROVIDER_LABELS[acc.provider] || acc.provider)}${acc.certificate_expires_at ? ' ' + expiryBadge(acc.certificate_expires_at) : ''}</div>`
                            : '<div class="text-muted small">Sem credenciais configuradas</div>'
                        }
                        ${acc.last_error ? `<div class="text-danger small mt-1">${escapeHtml(acc.last_error)}</div>` : ''}
                    </div>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-sm btn-orange" type="button" onclick="openCredModal(${escapeHtml(acc.id)})">
                            ${hasCred ? 'Editar' : 'Configurar'}
                        </button>
                        ${hasCred ? `
                            <button class="btn btn-sm btn-success" type="button" onclick="testConnection(${escapeHtml(acc.id)}, this)">Testar conexão</button>
                            <button class="btn btn-sm btn-outline-danger" type="button" onclick="deleteCredentials(${escapeHtml(acc.id)})">Remover</button>
                        ` : ''}
                    </div>
                </div>
            </div>`;
        }).join('');
    }

    function loadAccounts() {
        fetch('/api/configuracoes/banking-accounts/')
            .then((r) => r.json())
            .then((payload) => {
                if (payload.success) {
                    renderAccounts(payload.data || []);
                    populateLogFilter();
                    loadLogs(1);
                } else {
                    document.getElementById('accountsContainer').innerHTML = '<div class="p-4 text-danger">Não foi possível carregar as contas.</div>';
                }
            })
            .catch(() => {
                document.getElementById('accountsContainer').innerHTML = '<div class="p-4 text-danger">Erro ao carregar contas.</div>';
            });
    }

    function notify(message) {
        if (typeof window.showToast === 'function') {
            window.showToast(message);
            return;
        }

        console.log(message);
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

    // --- Modal de credenciais ---

    const credModal          = document.getElementById('credentialsModal');
    const credProvider       = document.getElementById('credProvider');
    const credEnvironment    = document.getElementById('credEnvironment');
    const sandboxHint        = document.getElementById('sandboxHint');
    const certExisting       = document.getElementById('certExistingSection');
    const certUpload         = document.getElementById('certUploadSection');
    const certExistLabel     = document.getElementById('certExistingLabel');
    const credTestBtn        = document.getElementById('credTestBtn');
    const credSaveBtn        = document.getElementById('credSaveBtn');
    const credPrevBtn        = document.getElementById('credPrevBtn');
    const credNextBtn        = document.getElementById('credNextBtn');
    const sandboxTokenType   = document.getElementById('sandboxTokenTypeSection');
    const staticTokenSection = document.getElementById('staticTokenSection');
    const bbSpecificFields   = document.getElementById('bbSpecificFields');
    const credSecretSection  = document.getElementById('credClientSecretSection');
    let currentCredStep = 1;
    let activeCredentialIsEdit = false;
    let activeCredentialNoApi = false;

    function getTokenType() {
        return document.querySelector('input[name="credTokenType"]:checked')?.value ?? 'oauth2';
    }

    function setWizardStep(step) {
        currentCredStep = Math.min(4, Math.max(1, Number(step) || 1));
        document.querySelectorAll('[data-wizard-step]').forEach((section) => {
            section.classList.toggle('d-none', Number(section.dataset.wizardStep) !== currentCredStep);
        });
        document.querySelectorAll('.banking-wizard-tab').forEach((button) => {
            const active = Number(button.dataset.wizardTarget) === currentCredStep;
            button.classList.toggle('active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        credPrevBtn.classList.toggle('d-none', currentCredStep === 1);
        credNextBtn.classList.toggle('d-none', currentCredStep === 4);
        credTestBtn.classList.toggle('d-none', currentCredStep !== 4);
        credSaveBtn.classList.toggle('d-none', currentCredStep !== 4);

        if (currentCredStep === 4) {
            renderCredentialReview();
        }
    }

    function showCredentialError(message) {
        const wizardErrorEl = document.getElementById('credWizardError');
        const errorEl = document.getElementById('credSaveError');
        wizardErrorEl.textContent = message;
        wizardErrorEl.classList.remove('d-none');
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }

    function clearCredentialError() {
        const wizardErrorEl = document.getElementById('credWizardError');
        const errorEl = document.getElementById('credSaveError');
        wizardErrorEl.textContent = '';
        wizardErrorEl.classList.add('d-none');
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }

    function validateWizardStep(step) {
        clearCredentialError();
        const provider = credProvider.value;
        const isCaixa = provider === PROVIDER_KEYS.caixa;
        const isSicoob = provider === PROVIDER_KEYS.sicoob;
        const isStatic = (credEnvironment.value === 'sandbox' || isSicoob) && getTokenType() === 'static';

        if (step === 1 && (activeCredentialNoApi || !provider)) {
            showCredentialError('Não há provider habilitado para esta conta. Verifique o banco da conta ou habilite o provider no SHZ Master.');
            return false;
        }

        if (step === 2) {
            const clientId = document.getElementById('credClientId').value.trim();
            const clientSecret = document.getElementById('credClientSecret').value.trim();
            const staticToken = document.getElementById('credStaticToken').value.trim();

            if (!clientId && !activeCredentialIsEdit) {
                showCredentialError(isCaixa ? 'Código do Beneficiário é obrigatório.' : 'Client ID é obrigatório.');
                return false;
            }

            if (isCaixa && !activeCredentialIsEdit && !clientSecret) {
                showCredentialError('CNPJ do Beneficiário é obrigatório para Caixa SIGCB.');
                return false;
            }

            if (!activeCredentialIsEdit && !isStatic && !isCaixa && !isSicoob && !clientSecret) {
                showCredentialError('Client Secret é obrigatório para nova credencial OAuth2.');
                return false;
            }

            if (!activeCredentialIsEdit && isStatic && !staticToken) {
                showCredentialError('Access Token é obrigatório para nova credencial com token estático.');
                return false;
            }
        }

        return true;
    }

    function renderCredentialReview() {
        const provider = credProvider.value;
        const account = accounts.find((a) => String(a.id) === String(document.getElementById('credBankAccountId').value));
        const providerLabel = PROVIDER_LABELS[provider] || provider || 'Sem provider';
        const envLabel = credEnvironment.options[credEnvironment.selectedIndex]?.textContent || credEnvironment.value;
        const isCaixa = provider === PROVIDER_KEYS.caixa;
        const isSicoob = provider === PROVIDER_KEYS.sicoob;
        const allowsStaticReview = credEnvironment.value === 'sandbox' || isSicoob;
        const tokenLabel = isCaixa
            ? 'SOAP/XML SIGCB sem OAuth'
            : (allowsStaticReview && getTokenType() === 'static' ? 'Token estático' : 'OAuth2');
        const identifierLabel = document.getElementById('credClientId').value.trim() !== ''
            ? 'Novo valor informado'
            : (activeCredentialIsEdit ? 'Mantendo valor atual' : 'Não informado');
        const certFile = document.getElementById('credCertFile').files[0]?.name || '';
        const hasExistingCert = !certExisting.classList.contains('d-none');
        const certLabel = certFile || (hasExistingCert ? certExistLabel.textContent : 'Não informado');
        const providerSettings = PROVIDER_SETTINGS[provider] || {};
        const partnerCertLabel = providerSettings.certificate_mode === 'partner_with_tenant_fallback'
            ? (providerSettings.has_partner_certificate ? 'Parceria SHZ ativa; certificado do tenant é fallback.' : 'Parceria SHZ configurada sem certificado global; tenant será usado.')
            : 'Certificado gerenciado pelo sindicato.';

        document.getElementById('credReviewSummary').innerHTML = `
            <div class="row g-3">
                <div class="col-md-6"><div class="text-muted small">Conta</div><strong>${escapeHtml(account?.bank_name || 'Banco')}</strong><div class="small text-muted">Ag. ${escapeHtml(account?.branch_code || '—')} · Cc. ${escapeHtml(account?.account_number || '—')}-${escapeHtml(account?.account_digit || '')}</div></div>
                <div class="col-md-6"><div class="text-muted small">Provider</div><strong>${escapeHtml(providerLabel)}</strong><div class="small text-muted">${escapeHtml(envLabel)}</div></div>
                <div class="col-md-6"><div class="text-muted small">Autenticação</div><strong>${escapeHtml(tokenLabel)}</strong></div>
                <div class="col-md-6"><div class="text-muted small">${isCaixa ? 'Código Beneficiário' : 'Client ID'}</div><strong>${escapeHtml(identifierLabel)}</strong></div>
                <div class="col-md-6"><div class="text-muted small">Certificado</div><strong>${escapeHtml(certLabel)}</strong><div class="small text-muted">${escapeHtml(partnerCertLabel)}</div></div>
            </div>
            ${isCaixa ? '<div class="alert alert-warning mt-3 mb-0">Para Caixa, o teste confirma conectividade SIGCB, não a liberação do convênio para emissão.</div>' : ''}
        `;
    }

    function syncVisibility() {
        const provider   = credProvider.value;
        const isSandbox  = credEnvironment.value === 'sandbox';
        const isTesting  = credEnvironment.value === 'testing';
        const isBB       = provider === PROVIDER_KEYS.bb;
        const isSicoob   = provider === PROVIDER_KEYS.sicoob;
        const isCaixa    = provider === PROVIDER_KEYS.caixa;
        const allowsStatic = isSandbox || isSicoob;
        const isStatic   = allowsStatic && getTokenType() === 'static';

        // Ambiente 'testing' só existe para Caixa; ao trocar de provider, reverter
        const envTestingOpt = credEnvironment.querySelector('option[value="testing"]');
        if (envTestingOpt) envTestingOpt.hidden = !isCaixa;
        if (!isCaixa && isTesting) credEnvironment.value = 'production';

        sandboxHint.classList.toggle('d-none', !isSandbox);
        document.getElementById('caixaSigcbHint').classList.toggle('d-none', !isCaixa);
        document.getElementById('testingHint').classList.toggle('d-none', !(isCaixa && isTesting));
        sandboxTokenType.classList.toggle('d-none', !allowsStatic || isCaixa);
        document.getElementById('sicoobStaticHint').classList.toggle('d-none', !(isSicoob && !isSandbox));
        staticTokenSection.classList.toggle('d-none', !isStatic);
        credSecretSection.classList.toggle('d-none', isStatic);
        bbSpecificFields.classList.toggle('d-none', !isBB);

        // Seções OAuth2 scope irrelevantes para Caixa
        document.getElementById('oauthScopeSection').classList.toggle('d-none', isCaixa);
        document.getElementById('statementOauthScopeSection').classList.toggle('d-none', isCaixa);
        document.getElementById('oauthScopeHintBB').classList.toggle('d-none', !isBB);
        document.getElementById('statementScopeHintBB').classList.toggle('d-none', !isBB);
        document.getElementById('statementScopeHintSicoob').classList.toggle('d-none', !isSicoob);
        document.getElementById('webhookSecretSection').classList.toggle('d-none', isCaixa);

        // Certificado permanece disponível: alguns convênios/produtos podem exigir certificado de cliente.
        document.getElementById('certSection').classList.remove('d-none');
        renderPartnerCertificateHint(provider);

        // Labels específicos por provider
        const clientIdLabel = document.getElementById('credClientIdLabel');
        clientIdLabel.firstChild.textContent = isCaixa ? 'Código Beneficiário ' : 'Client ID';
        document.getElementById('credClientIdHintCaixa').classList.toggle('d-none', !isCaixa);

        const secretLabelNode = document.getElementById('credClientSecretLabel').firstChild;
        if (secretLabelNode) secretLabelNode.textContent = isCaixa ? 'CNPJ do Beneficiário ' : 'Client Secret ';
        document.getElementById('credClientSecretHintCaixa').classList.toggle('d-none', !isCaixa);
        document.getElementById('credClientSecretHintSicoob').classList.toggle('d-none', !isSicoob);
        document.getElementById('credClientSecretOptional').textContent = isSicoob ? '(opcional — não exigido pelo Sicoob)' : '';
        document.getElementById('credClientSecret').placeholder = isSicoob ? 'Deixe em branco se não foi fornecido' : 'Obtido no portal do banco';

        const portalEl = document.getElementById('credProviderPortal');
        const ps       = PROVIDER_SETTINGS[provider];
        if (ps?.portal_url && ps?.portal_label) {
            portalEl.innerHTML = `Não tem acesso? <a href="${ps.portal_url}" target="_blank" rel="noopener">${ps.portal_label}</a>${ps.docs_url ? ` · <a href="${ps.docs_url}" target="_blank" rel="noopener">Documentação</a>` : ''}`;
            portalEl.classList.remove('d-none');
        } else {
            portalEl.classList.add('d-none');
        }

        if (currentCredStep === 4) {
            renderCredentialReview();
        }
    }

    function renderPartnerCertificateHint(provider) {
        const hint = document.getElementById('partnerCertificateHint');
        const settings = PROVIDER_SETTINGS[provider] || {};
        const isPartnerMode = settings.certificate_mode === 'partner_with_tenant_fallback';

        if (!isPartnerMode) {
            hint.classList.add('d-none');
            hint.innerHTML = '';
            return;
        }

        const expires = settings.partner_certificate_expires_at
            ? ` Validade do certificado SHZ: <strong>${dateLabel(settings.partner_certificate_expires_at)}</strong>.`
            : '';
        hint.classList.remove('d-none');
        hint.innerHTML = settings.has_partner_certificate
            ? `Este provider usa certificado de parceria gerenciado pela SHZ. O certificado do sindicato é opcional e será usado como fallback se a parceria não estiver disponível.${expires}`
            : 'Este provider está marcado para parceria SHZ, mas ainda não possui certificado global cadastrado. Até regularizar, cadastre o certificado do sindicato quando o banco exigir mTLS.';
    }

    credEnvironment.addEventListener('change', syncVisibility);
    credProvider.addEventListener('change', syncVisibility);
    document.querySelectorAll('input[name="credTokenType"]').forEach((r) => r.addEventListener('change', syncVisibility));
    credPrevBtn.addEventListener('click', () => setWizardStep(currentCredStep - 1));
    credNextBtn.addEventListener('click', () => {
        if (validateWizardStep(currentCredStep)) {
            setWizardStep(currentCredStep + 1);
        }
    });
    document.querySelectorAll('.banking-wizard-tab').forEach((button) => {
        button.addEventListener('click', () => {
            const target = Number(button.dataset.wizardTarget || 1);
            for (let step = 1; step < target; step += 1) {
                if (!validateWizardStep(step)) {
                    setWizardStep(step);
                    return;
                }
            }
            setWizardStep(target);
        });
    });

    document.getElementById('btnReplaceCert').addEventListener('click', () => {
        certExisting.classList.add('d-none');
        certUpload.classList.remove('d-none');
    });

    window.openCredModal = function (bankAccountId) {
        const acc = accounts.find((a) => String(a.id) === String(bankAccountId));

        document.getElementById('credBankAccountId').value  = bankAccountId;
        credEnvironment.value                                = acc?.environment ?? 'production';
        document.getElementById('credClientId').value       = '';
        document.getElementById('credClientSecret').value   = '';
        document.getElementById('credOAuthScope').value     = acc?.oauth_scope ?? '';
        document.getElementById('credStatementOAuthScope').value = acc?.statement_oauth_scope ?? '';
        document.getElementById('credWebhookSecret').value  = '';
        document.getElementById('credAppKey').value         = '';
        document.getElementById('credRegistrationToken').value = '';
        document.getElementById('credStaticToken').value    = '';
        document.getElementById('credExpiresDays').value    = '30';
        document.getElementById('credCertFile').value       = '';
        document.getElementById('credCertPassword').value   = '';
        clearCredentialError();

        // Restaurar token_type salvo
        const savedTokenType = (acc?.token_type === 'static') ? 'static' : 'oauth2';
        document.getElementById('credTokenTypeOAuth2').checked = savedTokenType !== 'static';
        document.getElementById('credTokenTypeStatic').checked = savedTokenType === 'static';

        const isEdit = acc?.has_credentials === true || acc?.has_credentials === '1';
        activeCredentialIsEdit = isEdit;

        // Hints de "manter atual"
        const clientIdKeepHint = document.getElementById('credClientIdKeepHint');
        clientIdKeepHint.textContent = acc?.client_id_hint
            ? `Valor atual: ${acc.client_id_hint}. Deixe em branco para manter.`
            : 'Deixe em branco para manter o identificador atual.';
        clientIdKeepHint.classList.toggle('d-none', !isEdit);
        document.getElementById('credClientSecretHint').classList.toggle('d-none', !isEdit);
        document.getElementById('credWebhookHint').classList.toggle('d-none', !isEdit);
        document.getElementById('credStaticTokenHint').classList.toggle('d-none', !isEdit);
        document.getElementById('credAppKeyHint').classList.toggle('d-none', !isEdit || !(acc?.has_app_key == '1' || acc?.has_app_key === true));
        document.getElementById('credRegTokenHint').classList.toggle('d-none', !isEdit || !(acc?.has_registration_token == '1' || acc?.has_registration_token === true));
        document.getElementById('credClientSecretOptional').textContent = isEdit ? '(deixe em branco para manter)' : '';

        // Seção de certificado
        const hasCert = !!(acc?.certificate_filename);
        certExisting.classList.toggle('d-none', !hasCert);
        certUpload.classList.toggle('d-none', hasCert);
        if (hasCert) {
            certExistLabel.textContent = acc.certificate_filename
                + (acc.certificate_expires_at ? ' · expira ' + dateLabel(acc.certificate_expires_at) : '');
        }

        credTestBtn.disabled = !isEdit;

        // Filtrar providers compatíveis com o banco da conta. Recriamos as opções em vez
        // de só esconder, porque selects nativos podem expor opções ocultas em alguns contextos.
        const febraban       = String(acc?.bank_code_febraban ?? '').padStart(3, '0');
        const rawProvider    = FEBRABAN_PROVIDERS[febraban] ?? null;
        const compatProvider = rawProvider && PROVIDER_SETTINGS[rawProvider]?.enabled ? rawProvider : null;
        const noApi          = compatProvider === null;
        activeCredentialNoApi = noApi;

        credProvider.innerHTML = '';
        if (noApi) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = rawProvider && !PROVIDER_SETTINGS[rawProvider]?.enabled
                ? `${PROVIDER_LABELS[rawProvider] || rawProvider} desabilitado pela SHZ`
                : 'Sem provider API disponível';
            option.disabled = true;
            option.selected = true;
            credProvider.appendChild(option);
        } else {
            const option = document.createElement('option');
            option.value = compatProvider;
            option.textContent = PROVIDER_LABELS[compatProvider] || compatProvider;
            credProvider.appendChild(option);
        }

        const noApiAlert = document.getElementById('credNoApiAlert');
        noApiAlert.classList.toggle('d-none', !noApi);
        noApiAlert.textContent = noApi
            ? (rawProvider && !PROVIDER_SETTINGS[rawProvider]?.enabled
                ? `${PROVIDER_LABELS[rawProvider] || rawProvider} está desabilitado pela SHZ Master. A configuração não pode ser criada ou alterada enquanto o provider estiver inativo.`
                : 'Este banco não possui integração de API disponível no SindG. Entre em contato com o suporte de desenvolvimento para verificar disponibilidade.')
            : '';

        credSaveBtn.disabled = noApi;
        credProvider.value   = noApi ? '' : (acc?.provider ?? compatProvider);

        const providerLabel = noApi
            ? 'Indisponível'
            : (PROVIDER_LABELS[credProvider.value] || credProvider.value);
        document.getElementById('credAccountSummary').innerHTML = `
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="text-muted small">Conta selecionada</div>
                    <strong>${escapeHtml(acc?.bank_name || 'Banco')}</strong>
                    <div class="small text-muted">FEBRABAN ${escapeHtml(febraban)} · Ag. ${escapeHtml(acc?.branch_code || '—')} · Cc. ${escapeHtml(acc?.account_number || '—')}-${escapeHtml(acc?.account_digit || '')}</div>
                </div>
                <div class="col-md-6">
                    <div class="text-muted small">Provider compatível</div>
                    <strong>${escapeHtml(providerLabel)}</strong>
                    <div class="small text-muted">${noApi ? 'A configuração será bloqueada neste passo.' : 'Apenas providers habilitados pela SHZ aparecem para o tenant.'}</div>
                </div>
            </div>
        `;

        syncVisibility();
        setWizardStep(1);
        bootstrap.Modal.getOrCreateInstance(credModal).show();
    };

    credTestBtn.addEventListener('click', function () {
        const bankAccountId = Number(document.getElementById('credBankAccountId').value);
        testConnection(bankAccountId, this);
    });

    window.testConnection = function (bankAccountId, btn) {
        const original = btn.textContent;
        btn.disabled   = true;
        btn.textContent = 'Testando...';
        fetch('/api/configuracoes/banking-test/', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ bank_account_id: Number(bankAccountId) }),
        })
            .then((r) => r.json())
            .then((payload) => {
                btn.disabled    = false;
                btn.textContent = original;
                if (payload.success) {
                    notify(payload.message || 'Conexão OK. Status atualizado para Ativo.');
                    loadAccounts();
                } else {
                    notify(bankErrorMessage(payload, 'Não foi possível testar a conexão bancária.'));
                    loadAccounts();
                }
            })
            .catch(() => { btn.disabled = false; btn.textContent = original; notify('Erro ao testar conexão.'); });
    };

    window.deleteCredentials = function (bankAccountId) {
        pendingDeleteBankAccountId = Number(bankAccountId);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteCredentialsModal')).show();
    };

    document.getElementById('confirmDeleteCredentialsBtn')?.addEventListener('click', function () {
        if (!pendingDeleteBankAccountId) return;

        const bankAccountId = pendingDeleteBankAccountId;
        const btn = this;
        btn.disabled = true;
        btn.textContent = 'Removendo...';

        fetch('/api/configuracoes/banking-credentials/?id=' + encodeURIComponent(bankAccountId), { method: 'DELETE' })
            .then((r) => r.json())
            .then((payload) => {
                if (payload.success) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteCredentialsModal')).hide();
                    notify(payload.message || 'Credenciais removidas.');
                    loadAccounts();
                } else {
                    notify(payload.message || 'Não foi possível remover as credenciais.');
                }
            })
            .catch(() => notify('Não foi possível remover as credenciais.'))
            .finally(() => {
                pendingDeleteBankAccountId = null;
                btn.disabled = false;
                btn.textContent = 'Remover';
            });
    });

    credSaveBtn.addEventListener('click', async function () {
        const bankAccountId    = document.getElementById('credBankAccountId').value;
        const provider         = credProvider.value;
        const environment      = credEnvironment.value;
        const clientId         = document.getElementById('credClientId').value.trim();
        const clientSecret     = document.getElementById('credClientSecret').value.trim();
        const oauthScope       = document.getElementById('credOAuthScope').value.trim();
        const statementOAuthScope = document.getElementById('credStatementOAuthScope').value.trim();
        const webhookSecret    = document.getElementById('credWebhookSecret').value.trim();
        const appKey           = document.getElementById('credAppKey').value.trim();
        const registrationToken = document.getElementById('credRegistrationToken').value.trim();
        const tokenType        = getTokenType();
        const staticToken      = document.getElementById('credStaticToken').value.trim();
        const expiresDays      = Number(document.getElementById('credExpiresDays').value) || 30;
        const errorEl          = document.getElementById('credSaveError');

        for (let step = 1; step <= 3; step += 1) {
            if (!validateWizardStep(step)) {
                setWizardStep(step);
                return;
            }
        }

        if (!clientId && !activeCredentialIsEdit) {
            showCredentialError(provider === PROVIDER_KEYS.caixa
                ? 'Código do Beneficiário é obrigatório.'
                : 'Client ID é obrigatório.');
            return;
        }
        clearCredentialError();
        credSaveBtn.disabled = true;
        credSaveBtn.textContent = 'Salvando…';

        try {
            // 1. Salvar credenciais JSON
            const credRes = await fetch('/api/configuracoes/banking-credentials/', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    bank_account_id:    Number(bankAccountId),
                    provider,
                    environment,
                    client_id:          clientId,
                    client_secret:      clientSecret,
                    oauth_scope:        oauthScope,
                    statement_oauth_scope: statementOAuthScope,
                    webhook_secret:     webhookSecret,
                    app_key:            appKey,
                    registration_token: registrationToken,
                    token_type:         tokenType,
                    static_token:       staticToken,
                    expires_days:       expiresDays,
                }),
            });
            const credJson = await credRes.json();
            if (!credJson.success) {
                errorEl.textContent = credJson.message || 'Não foi possível salvar as credenciais.';
                errorEl.classList.remove('d-none');
                return;
            }

            // 2. Upload de certificado (se selecionado)
            const certFile = document.getElementById('credCertFile').files[0];
            if (certFile) {
                const form = new FormData();
                form.append('bank_account_id', bankAccountId);
                form.append('certificate', certFile);
                form.append('certificate_password', document.getElementById('credCertPassword').value);

                const certRes  = await fetch('/api/configuracoes/banking-certificate/', { method: 'POST', body: form });
                const certJson = await certRes.json();
                if (!certJson.success) {
                    errorEl.textContent = 'Credenciais salvas, mas erro no certificado: ' + (certJson.message || 'Erro desconhecido.');
                    errorEl.classList.remove('d-none');
                    loadAccounts();
                    return;
                }
            }

            bootstrap.Modal.getOrCreateInstance(credModal).hide();
            loadAccounts();
        } catch (e) {
            errorEl.textContent = 'Erro de comunicação com o servidor.';
            errorEl.classList.remove('d-none');
        } finally {
            credSaveBtn.disabled    = false;
            credSaveBtn.textContent = 'Salvar';
        }
    });

    loadAccounts();

    // ── Log Viewer ───────────────────────────────────────────────────────────
    const logsTableBody    = document.getElementById('logsTableBody');
    const logAccountFilter = document.getElementById('logAccountFilter');
    const logsPager        = window.SindGTablePager?.init(
        logsTableBody.closest('table'),
        {
            serverSide: true,
            onPageChange: (state) => loadLogs(state.page, state.pageSize),
        }
    );

    function operationLabel(op) {
        const map = {
            registerBoleto:    'Registrar boleto',
            cancelBoleto:      'Cancelar boleto',
            queryBoletoStatus: 'Consultar boleto',
            alterarVencimento: 'Alt. vencimento',
            testConnection:    'Teste de conexão',
            fetchStatement:    'Extrato',
        };
        return map[op] || op;
    }

    function formatJsonPrimitive(v) {
        if (v === null || v === undefined) return '<span class="text-muted">—</span>';
        if (v === true)  return '<span class="badge bg-success-lt text-success">true</span>';
        if (v === false) return '<span class="badge bg-secondary-lt text-secondary">false</span>';
        if (typeof v === 'number') return `<code>${v}</code>`;
        const s = String(v);
        return s.length > 120 ? `<span title="${escapeHtml(s)}">${escapeHtml(s.slice(0, 120))}…</span>` : escapeHtml(s);
    }

    function formatPayload(data, depth) {
        depth = depth || 0;
        if (data === null || data === undefined) return '<span class="text-muted">(vazio)</span>';
        if (typeof data !== 'object') return formatJsonPrimitive(data);

        if (Array.isArray(data)) {
            if (data.length === 0) return '<span class="text-muted">(lista vazia)</span>';
            return `<ul class="list-unstyled mb-0 ps-2">${data.map(item =>
                `<li class="mb-1 ps-2 border-start">${formatPayload(item, depth + 1)}</li>`
            ).join('')}</ul>`;
        }

        const entries = Object.entries(data);
        if (entries.length === 0) return '<span class="text-muted">(vazio)</span>';

        return `<table class="table table-sm table-borderless mb-0 align-top">${entries.map(([k, v]) => {
            const nested = typeof v === 'object' && v !== null;
            return `<tr>
                <td class="text-muted pe-2 align-top text-nowrap" style="width:1%;font-size:.75rem">${escapeHtml(k)}</td>
                <td class="align-top">${nested ? formatPayload(v, depth + 1) : formatJsonPrimitive(v)}</td>
            </tr>`;
        }).join('')}</table>`;
    }

    function renderPayloadSection(elId, toggleId, data) {
        const el     = document.getElementById(elId);
        const toggle = document.getElementById(toggleId);
        const rawJson = data !== null && data !== undefined ? JSON.stringify(data, null, 2) : null;
        let showRaw  = false;

        function draw() {
            if (!rawJson) {
                el.innerHTML = '<span class="text-muted">(vazio)</span>';
                toggle.classList.add('d-none');
                return;
            }
            toggle.classList.remove('d-none');
            if (showRaw) {
                el.innerHTML = `<pre class="mb-0" style="white-space:pre;font-size:.75rem">${escapeHtml(rawJson)}</pre>`;
                toggle.textContent = 'Ver estruturado';
            } else {
                el.innerHTML = formatPayload(data);
                toggle.textContent = 'Ver JSON';
            }
        }

        toggle.onclick = () => { showRaw = !showRaw; draw(); };
        draw();
    }

    function renderLogs(data) {
        const { logs, pagination } = data;

        if (!logs || logs.length === 0) {
            logsTableBody.innerHTML = '<tr><td colspan="7" class="text-muted p-3">Nenhum log registrado.</td></tr>';
            logsPager?.setServerData({ page: 1, per_page: pagination?.per_page || 50, total: 0, total_pages: 1 });
            return;
        }

        logsTableBody.innerHTML = logs.map(log => {
            const dt   = new Date(log.created_at).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'medium' });
            const http = log.http_status ?? '—';
            const ms   = log.duration_ms != null ? log.duration_ms + 'ms' : '—';
            const badge = log.success
                ? '<span class="badge bg-success-lt text-success">OK</span>'
                : '<span class="badge bg-danger-lt text-danger">Erro</span>';
            const acct = log.account_number ? `···${String(log.account_number).slice(-4)}` : `#${log.bank_account_id}`;
            return `<tr>
                <td class="text-muted small">${dt}</td>
                <td>${acct}</td>
                <td>${escapeHtml(operationLabel(log.operation))}</td>
                <td>${http}</td>
                <td class="text-muted small">${ms}</td>
                <td>${badge}</td>
                <td><button class="btn btn-sm btn-ghost-secondary" type="button" data-log="${escapeHtml(JSON.stringify(log))}">Ver</button></td>
            </tr>`;
        }).join('');

        logsPager?.setServerData({
            page: pagination.page,
            per_page: pagination.per_page,
            total: pagination.total,
            total_pages: pagination.pages,
        });
    }

    async function loadLogs(page, perPage) {
        page    = page    || 1;
        perPage = perPage || 50;
        const accountId = logAccountFilter.value;
        const qs = new URLSearchParams({ page, per_page: perPage });
        if (accountId) qs.set('bank_account_id', accountId);

        try {
            const res  = await fetch('/api/configuracoes/banking-logs/?' + qs.toString());
            const json = await res.json();
            if (json.success) renderLogs(json.data);
        } catch (e) {
            logsTableBody.innerHTML = '<tr><td colspan="7" class="text-danger p-3">Erro ao carregar logs.</td></tr>';
        }
    }

    function openLogDetail(logJson) {
        const log = JSON.parse(logJson);
        document.getElementById('logDetailTitle').textContent =
            `${operationLabel(log.operation)} — ${new Date(log.created_at).toLocaleString('pt-BR')}`;

        renderPayloadSection('logDetailRequest',  'logDetailRequestToggle',  log.request_payload);
        renderPayloadSection('logDetailResponse', 'logDetailResponseToggle', log.response_payload);

        const errEl = document.getElementById('logDetailError');
        if (log.error_message) {
            errEl.classList.remove('d-none');
            document.getElementById('logDetailErrorText').textContent = log.error_message;
        } else {
            errEl.classList.add('d-none');
        }

        new bootstrap.Modal(document.getElementById('logDetailModal')).show();
    }

    function populateLogFilter() {
        if (!accounts || accounts.length === 0) return;
        const existing = new Set(Array.from(logAccountFilter.options).map(o => o.value));
        accounts.forEach(a => {
            if (!existing.has(String(a.id))) {
                const opt = document.createElement('option');
                opt.value = a.id;
                opt.textContent = a.bank_name + ' ···' + String(a.account_number).slice(-4);
                logAccountFilter.appendChild(opt);
            }
        });
    }

    logAccountFilter.addEventListener('change', () => loadLogs(1));

    logsTableBody.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-log]');
        if (btn) openLogDetail(btn.getAttribute('data-log'));
    });

}());
</script>
<?php endif; ?>

<?php if ($canViewSindgCertificates ?? false): ?>
<script>
(function () {
    'use strict';

    const STATUS_LABELS = { configured: 'Configurado', testing: 'Testando', active: 'Ativo', error: 'Erro' };
    const STATUS_BADGE  = { configured: 'bg-blue-lt', testing: 'bg-yellow-lt', active: 'bg-green-lt', error: 'bg-red-lt' };

    const alertBox    = document.getElementById('sindgCertAlert');
    const statusRow    = document.getElementById('sindgCertStatusRow');
    const baseUrlInput = document.getElementById('sindgCertBaseUrl');
    const tokenInput   = document.getElementById('sindgCertToken');
    const tokenHint    = document.getElementById('sindgCertTokenHint');
    const tokenLabel   = document.getElementById('sindgCertTokenLabel');
    const syncDataConvencaoInput = document.getElementById('sindgCertSyncDataConvencao');
    const saveBtn       = document.getElementById('sindgCertSaveBtn');
    const removeBtn     = document.getElementById('sindgCertRemoveBtn');

    function escapeHtml(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function dateLabel(v) {
        if (!v) return '-';
        const d = new Date(v.replace(' ', 'T'));
        return isNaN(d.getTime()) ? v : d.toLocaleString('pt-BR');
    }

    function showAlert(kind, message) {
        alertBox.className = 'alert alert-' + kind + ' mb-3';
        alertBox.textContent = message;
    }

    function hideAlert() {
        alertBox.className = 'alert d-none mb-3';
        alertBox.textContent = '';
    }

    function renderStatus(data) {
        if (!data || !data.configured) {
            statusRow.innerHTML = '<span class="badge bg-secondary-lt">Não configurado</span> <span class="text-muted">Nenhuma credencial cadastrada ainda.</span>';
            tokenHint.classList.add('d-none');
            tokenLabel.innerHTML = 'Token <span class="text-danger">*</span>';
            removeBtn.classList.add('d-none');
            return;
        }

        const badge = STATUS_BADGE[data.status] || 'bg-secondary-lt';
        const label = STATUS_LABELS[data.status] || data.status;

        let extra = `Base URL: ${escapeHtml(data.base_url || '-')} · Última sincronização: ${dateLabel(data.last_run_at)}`;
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

    async function loadStatus() {
        statusRow.innerHTML = '<div class="spinner-border spinner-border-sm" role="status"></div> Carregando status...';
        try {
            const res  = await fetch('/api/configuracoes/sindg-certificates/');
            const json = await res.json();
            if (json.success) {
                renderStatus(json.data);
            } else {
                statusRow.innerHTML = '<span class="text-danger">Não foi possível carregar o status.</span>';
            }
        } catch (e) {
            statusRow.innerHTML = '<span class="text-danger">Erro ao carregar status.</span>';
        }
    }

    saveBtn.addEventListener('click', async () => {
        hideAlert();
        const baseUrl = baseUrlInput.value.trim();
        const token = tokenInput.value.trim();

        if (!baseUrl) {
            showAlert('danger', 'Informe a URL da instalação.');
            return;
        }

        saveBtn.disabled = true;
        saveBtn.textContent = 'Salvando...';
        try {
            const res = await fetch('/api/configuracoes/sindg-certificates/', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ base_url: baseUrl, token: token, sincronizar_data_convencao: syncDataConvencaoInput.checked }),
            });
            const json = await res.json();
            if (json.success) {
                tokenInput.value = '';
                showAlert('success', json.message || 'Credenciais salvas.');
                await loadStatus();
            } else {
                showAlert('danger', json.message || 'Não foi possível salvar.');
            }
        } catch (e) {
            showAlert('danger', 'Erro ao salvar credenciais.');
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Salvar';
        }
    });

    removeBtn.addEventListener('click', async () => {
        if (!confirm('Remover a integração com o sistema de certificados? A sincronização será interrompida até que novas credenciais sejam configuradas.')) {
            return;
        }
        hideAlert();
        removeBtn.disabled = true;
        try {
            const res = await fetch('/api/configuracoes/sindg-certificates/', { method: 'DELETE' });
            const json = await res.json();
            if (json.success) {
                baseUrlInput.value = '';
                tokenInput.value = '';
                syncDataConvencaoInput.checked = false;
                showAlert('success', json.message || 'Credenciais removidas.');
                await loadStatus();
            } else {
                showAlert('danger', json.message || 'Não foi possível remover.');
            }
        } catch (e) {
            showAlert('danger', 'Erro ao remover credenciais.');
        } finally {
            removeBtn.disabled = false;
        }
    });

    loadStatus();

    // Tokens técnicos (sentido oposto ao card acima: token que o sistema
    // de Certificados usa para consultar ESTE tenant no SindG). Reaproveita
    // escapeHtml/dateLabel já definidos acima nesta mesma IIFE.
    const TOKEN_STATUS_BADGE = { 1: '<span class="badge bg-green-lt">Ativo</span>', 0: '<span class="badge bg-red-lt">Revogado</span>' };

    const tokenAlertBox   = document.getElementById('sindgTokenAlert');
    const tokenRevealBox  = document.getElementById('sindgTokenRevealBox');
    const tokenRevealField = document.getElementById('sindgTokenRevealField');
    const tokenNewBtn     = document.getElementById('sindgTokenNewBtn');
    const tokenNewForm    = document.getElementById('sindgTokenNewForm');
    const tokenNameInput  = document.getElementById('sindgTokenName');
    const tokenExpiresInput = document.getElementById('sindgTokenExpiresAt');
    const tokenRateLimitInput = document.getElementById('sindgTokenRateLimit');
    const tokenCreateBtn  = document.getElementById('sindgTokenCreateBtn');
    const tokenCancelBtn  = document.getElementById('sindgTokenCancelBtn');
    const tokenCopyBtn    = document.getElementById('sindgTokenCopyBtn');
    const tokenRevealDismissBtn = document.getElementById('sindgTokenRevealDismiss');
    const tokenTableBody  = document.getElementById('sindgTokenTableBody');

    function showTokenAlert(kind, message) {
        tokenAlertBox.className = 'alert alert-' + kind + ' mb-3';
        tokenAlertBox.textContent = message;
    }

    function hideTokenAlert() {
        tokenAlertBox.className = 'alert d-none mb-3';
        tokenAlertBox.textContent = '';
    }

    function revealToken(token) {
        tokenRevealField.value = token;
        tokenRevealBox.classList.remove('d-none');
    }

    async function loadTokens() {
        tokenTableBody.innerHTML = '<tr><td colspan="6" class="text-muted">Carregando...</td></tr>';
        try {
            const res = await fetch('/api/configuracoes/sindg-certificates/tokens');
            const json = await res.json();
            if (!json.success) {
                tokenTableBody.innerHTML = '<tr><td colspan="6" class="text-danger">Não foi possível carregar os tokens.</td></tr>';
                return;
            }
            const tokens = Array.isArray(json.data) ? json.data : [];
            tokenTableBody.innerHTML = tokens.length > 0 ? tokens.map((t) => `
                <tr>
                    <td>${escapeHtml(t.name)}</td>
                    <td>${TOKEN_STATUS_BADGE[Number(t.status)] || ''}</td>
                    <td><code>${escapeHtml(t.token_prefix || '-')}</code></td>
                    <td>${dateLabel(t.expires_at)}</td>
                    <td>${dateLabel(t.last_used_at)}</td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary sindg-token-rotate" data-id="${t.id}">Rotacionar</button>
                        <button type="button" class="btn btn-sm btn-outline-danger sindg-token-revoke" data-id="${t.id}" ${Number(t.status) === 1 ? '' : 'disabled'}>Revogar</button>
                    </td>
                </tr>
            `).join('') : '<tr><td colspan="6" class="text-muted">Nenhum token criado ainda.</td></tr>';
            bindTokenRowActions();
        } catch (e) {
            tokenTableBody.innerHTML = '<tr><td colspan="6" class="text-danger">Erro ao carregar os tokens.</td></tr>';
        }
    }

    function bindTokenRowActions() {
        tokenTableBody.querySelectorAll('.sindg-token-rotate').forEach((btn) => {
            btn.addEventListener('click', async () => {
                const id = btn.dataset.id;
                btn.disabled = true;
                try {
                    const res = await fetch(`/api/configuracoes/sindg-certificates/tokens/rotate?token_id=${id}`, { method: 'POST' });
                    const json = await res.json();
                    showTokenAlert(json.success ? 'success' : 'danger', json.message || (json.success ? 'Token rotacionado.' : 'Não foi possível rotacionar.'));
                    if (json.success) {
                        revealToken(json.data?.token || '');
                        await loadTokens();
                    }
                } catch (e) {
                    showTokenAlert('danger', 'Erro ao rotacionar token.');
                } finally {
                    btn.disabled = false;
                }
            });
        });

        tokenTableBody.querySelectorAll('.sindg-token-revoke').forEach((btn) => {
            btn.addEventListener('click', async () => {
                if (!confirm('Revogar este token? O sistema de Certificados deixará de conseguir consultar este sindicato imediatamente.')) {
                    return;
                }
                const id = btn.dataset.id;
                btn.disabled = true;
                try {
                    const res = await fetch(`/api/configuracoes/sindg-certificates/tokens/revoke?token_id=${id}`, { method: 'POST' });
                    const json = await res.json();
                    showTokenAlert(json.success ? 'success' : 'danger', json.message || (json.success ? 'Token revogado.' : 'Não foi possível revogar.'));
                    if (json.success) await loadTokens();
                } catch (e) {
                    showTokenAlert('danger', 'Erro ao revogar token.');
                } finally {
                    btn.disabled = false;
                }
            });
        });
    }

    tokenNewBtn.addEventListener('click', () => {
        hideTokenAlert();
        tokenRevealBox.classList.add('d-none');
        tokenNameInput.value = 'Sistema de Certificados';
        tokenExpiresInput.value = '';
        tokenRateLimitInput.value = '';
        tokenNewForm.classList.remove('d-none');
    });

    tokenCancelBtn.addEventListener('click', () => {
        tokenNewForm.classList.add('d-none');
    });

    tokenCreateBtn.addEventListener('click', async () => {
        hideTokenAlert();
        tokenCreateBtn.disabled = true;
        tokenCreateBtn.textContent = 'Criando...';
        try {
            const res = await fetch('/api/configuracoes/sindg-certificates/tokens', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    name: tokenNameInput.value.trim(),
                    expires_at: tokenExpiresInput.value,
                    rate_limit_max_requests: tokenRateLimitInput.value,
                }),
            });
            const json = await res.json();
            showTokenAlert(json.success ? 'success' : 'danger', json.message || (json.success ? 'Token criado.' : 'Não foi possível criar o token.'));
            if (json.success) {
                tokenNewForm.classList.add('d-none');
                revealToken(json.data?.token || '');
                await loadTokens();
            }
        } catch (e) {
            showTokenAlert('danger', 'Erro ao criar token.');
        } finally {
            tokenCreateBtn.disabled = false;
            tokenCreateBtn.textContent = 'Criar';
        }
    });

    tokenCopyBtn.addEventListener('click', () => {
        navigator.clipboard?.writeText(tokenRevealField.value)
            .then(() => showTokenAlert('success', 'Token copiado.'))
            .catch(() => showTokenAlert('danger', 'Não foi possível copiar automaticamente. Selecione o campo e copie manualmente.'));
    });

    tokenRevealDismissBtn.addEventListener('click', () => {
        tokenRevealBox.classList.add('d-none');
        tokenRevealField.value = '';
    });

    loadTokens();
}());
</script>
<?php endif; ?>
