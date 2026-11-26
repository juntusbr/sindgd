<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankingApiException;
use App\Banking\BankProviderRegistry;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use App\Security\Permissions;
use App\Security\Roles;
use OpenApi\Attributes as OA;
use PDO;
use RuntimeException;
use Throwable;

final class ConfiguracoesController extends Controller
{
    public function index(): void
    {
        $user = $this->requireTenantPanelContext();
        if ($user === null) {
            return;
        }

        $isSupportMode = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN
            && !empty($_SESSION['is_impersonating']);

        $canViewBanking = $isSupportMode || $this->hasPermission(Permissions::TENANT_CONFIGURACOES_API_BANKING, $user);
        $canViewSindgCertificates = $isSupportMode || $this->hasPermission(Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES, $user);

        if (!$canViewBanking && !$canViewSindgCertificates) {
            $this->forbid();
            return;
        }

        $providerSettings = [];
        if ($canViewBanking) {
            foreach ($this->providerSettingsRows() as $row) {
                $providerSettings[$row['provider']] = [
                    'enabled'                        => (bool) $row['enabled'],
                    'portal_url'                     => $row['portal_url'],
                    'portal_label'                   => $row['portal_label'],
                    'docs_url'                       => $row['docs_url'],
                    'certificate_mode'               => $row['certificate_mode'] ?? 'tenant',
                    'has_partner_certificate'        => !empty($row['partner_certificate_path']),
                    'partner_certificate_expires_at' => $row['partner_certificate_expires_at'] ?? null,
                ];
            }
        }

        $this->render('pages/configuracoes.php', [
            'title'                    => 'Configurações — Integrações',
            'user'                     => $user,
            'panel'                    => 'tenant',
            'theme'                    => 'light',
            'providerSettings'         => $providerSettings,
            'canViewBanking'           => $canViewBanking,
            'canViewSindgCertificates' => $canViewSindgCertificates,
        ]);
    }

    #[OA\Get(
        path: '/api/configuracoes/banking-accounts',
        operationId: 'configuracoesBankingAccounts',
        summary: 'Contas bancarias com status de credencial de API',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Contas e credenciais retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankingAccounts(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();

        $statement = $pdo->prepare(
            "SELECT
                ba.id,
                ba.number AS account_number,
                ba.digit AS account_digit,
                ba.account_type,
                ba.wallet_code,
                ba.agreement_code,
                ba.boleto_registration_enabled,
                b.code_febraban AS bank_code_febraban,
                b.name AS bank_name,
                bb.code AS branch_code,
                bac.id AS credential_id,
                bac.provider,
                bac.environment,
                bac.token_type,
                bac.client_id_enc,
                bac.oauth_scope,
                bac.statement_oauth_scope,
                bac.status AS credential_status,
                bac.certificate_path,
                bac.certificate_expires_at,
                bac.last_error,
                (bac.app_key_enc IS NOT NULL) AS has_app_key,
                (bac.registration_token_enc IS NOT NULL) AS has_registration_token
             FROM bank_accounts ba
             INNER JOIN bank_branches bb ON bb.id = ba.branch_id
             INNER JOIN banks b ON b.id = bb.bank_id
             LEFT JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
             WHERE ba.tenant_id = :tenant_id
               AND ba.status = 1
               AND ba.account_type <> 'unused'
             ORDER BY b.name, bb.code, ba.number"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $credential = new CredentialService();
        $providerSettings = [];
        foreach ($this->providerSettingsRows() as $providerRow) {
            $providerSettings[(string) $providerRow['provider']] = $providerRow;
        }

        $accounts = array_map(function (array $row) use ($credential, $providerSettings): array {
            $row['has_credentials']      = $row['credential_id'] !== null;
            $row['has_client_id']        = !empty($row['client_id_enc']);
            $row['client_id_hint']       = null;
            if (!empty($row['client_id_enc'])) {
                try {
                    $row['client_id_hint'] = $this->maskedCredentialHint(
                        $credential->decrypt((string) $row['client_id_enc'])
                    );
                } catch (Throwable) {
                    $row['client_id_hint'] = 'valor protegido';
                }
            }
            $row['environment']          = $row['environment'] ?? 'production';
            $providerSetting = $providerSettings[(string) ($row['provider'] ?? '')] ?? [];
            $row['provider_certificate_mode'] = $providerSetting['certificate_mode'] ?? 'tenant';
            $row['has_partner_certificate'] = !empty($providerSetting['partner_certificate_path']);
            $row['partner_certificate_expires_at'] = $providerSetting['partner_certificate_expires_at'] ?? null;
            $row['certificate_filename'] = $row['certificate_path'] !== null
                ? basename((string) $row['certificate_path']) : null;
            unset($row['certificate_path']); // nunca expor caminho real
            unset($row['client_id_enc']); // nunca expor credencial real
            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));

        $this->respond(true, $accounts, 'Contas carregadas.');
    }

    #[OA\Post(
        path: '/api/configuracoes/banking-credentials',
        operationId: 'configuracoesSaveCredentials',
        summary: 'Salvar credenciais de API bancaria para uma conta',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id', 'provider', 'client_id'],
                properties: [
                    new OA\Property(property: 'bank_account_id',       type: 'integer'),
                    new OA\Property(property: 'provider',              type: 'string'),
                    new OA\Property(property: 'environment',           type: 'string', enum: ['production', 'sandbox', 'testing']),
                    new OA\Property(property: 'client_id',             type: 'string'),
                    new OA\Property(property: 'client_secret',         type: 'string', nullable: true),
                    new OA\Property(property: 'webhook_secret',        type: 'string', nullable: true),
                    new OA\Property(property: 'app_key',               type: 'string', nullable: true),
                    new OA\Property(property: 'registration_token',    type: 'string', nullable: true),
                    new OA\Property(property: 'token_type',            type: 'string', enum: ['oauth2', 'static']),
                    new OA\Property(property: 'oauth_scope',           type: 'string', nullable: true),
                    new OA\Property(property: 'statement_oauth_scope', type: 'string', nullable: true),
                    new OA\Property(property: 'static_token',          type: 'string', nullable: true),
                    new OA\Property(property: 'expires_days',          type: 'integer', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Credenciais salvas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta bancaria nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Provider invalido ou campos ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function saveCredentials(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $bankAccountId     = (int) ($payload['bank_account_id'] ?? 0);
        $provider          = (string) ($payload['provider'] ?? '');
        $environment       = (string) ($payload['environment'] ?? 'production');
        $clientId          = trim((string) ($payload['client_id'] ?? ''));
        $clientSecret      = trim((string) ($payload['client_secret'] ?? ''));
        $webhookSecret     = trim((string) ($payload['webhook_secret'] ?? ''));
        $appKey            = trim((string) ($payload['app_key'] ?? ''));
        $registrationToken = trim((string) ($payload['registration_token'] ?? ''));
        $tokenType         = in_array($payload['token_type'] ?? '', ['oauth2', 'static'], true)
            ? (string) $payload['token_type'] : 'oauth2';
        $oauthScope        = $this->sanitizeOAuthScope((string) ($payload['oauth_scope'] ?? ''));
        $statementOAuthScope = $this->sanitizeOAuthScope((string) ($payload['statement_oauth_scope'] ?? ''));
        $staticToken       = trim((string) ($payload['static_token'] ?? ''));
        $expiresDays       = max(1, (int) ($payload['expires_days'] ?? 30));

        // Caixa SIGCB usa ambiente 'testing' (mesmas URLs de produção; modo controlado pelo convênio)
        $allowedEnvs = ($provider === BankProviderRegistry::PROVIDER_CAIXA_SIGCB)
            ? ['production', 'testing']
            : ['production', 'sandbox'];
        if (!in_array($environment, $allowedEnvs, true)) {
            $environment = 'production';
        }
        // token_type=static normalmente só faz sentido no sandbox; Sicoob é exceção — o banco também
        // emite Access Token estático em produção, não só no sandbox. Caixa não usa OAuth2, mas
        // armazenamos 'oauth2' por padrão de coluna.
        $allowsStaticToken = $environment === 'sandbox' || $provider === BankProviderRegistry::PROVIDER_SICOOB_API;
        if (!$allowsStaticToken) {
            $tokenType = 'oauth2';
        }

        $validProviders = BankProviderRegistry::apiProviders();
        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        if (!in_array($provider, $validProviders, true)) {
            $this->respond(false, [], 'Provider inválido.', 422);
            return;
        }

        $accountContext = $this->bankAccountProviderContext($bankAccountId, $tenantId);
        if ($accountContext === null) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        if (!$this->providerEnabled($provider)) {
            $this->respond(false, [], 'Este provider está desabilitado pela SHZ. Entre em contato com o suporte.', 422);
            return;
        }

        $expectedProvider = $this->expectedProviderForFebraban((string) $accountContext['bank_code_febraban']);
        if ($expectedProvider === null) {
            $this->respond(false, [], 'Este banco ainda não possui provider API configurável no SindG.', 422);
            return;
        }

        if ($provider !== $expectedProvider) {
            $this->respond(false, [], sprintf(
                'A conta selecionada pertence ao banco FEBRABAN %s. Use o provider %s para esta conta.',
                $accountContext['bank_code_febraban'],
                $this->providerLabel($expectedProvider)
            ), 422);
            return;
        }

        try {
            $pdo = Database::getInstance()->getConnection();
            $existingStmt = $pdo->prepare(
                'SELECT client_id_enc, client_secret_enc, webhook_secret_enc, app_key_enc,
                        registration_token_enc, access_token_enc, token_expires_at
                 FROM bank_api_credentials WHERE bank_account_id = :id LIMIT 1'
            );
            $existingStmt->execute(['id' => $bankAccountId]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
            $isNew = ($existing === false);
        } catch (Throwable $exception) {
            Logger::write('Erro ao consultar credenciais API existentes', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível validar as credenciais existentes.', 500);
            return;
        }

        if ($provider === BankProviderRegistry::PROVIDER_CAIXA_SIGCB) {
            $beneficiaryCode = preg_replace('/\D+/', '', $clientId) ?? '';
            $beneficiaryCnpj = preg_replace('/\D+/', '', $clientSecret) ?? '';

            if ($isNew && (strlen($beneficiaryCode) !== 7 || preg_match('/^0{7}$/', $beneficiaryCode))) {
                $this->respond(false, [], 'Código do Beneficiário Caixa deve ter 7 dígitos e ser informado pelo convênio.', 422);
                return;
            }

            if (!$isNew && $beneficiaryCode !== '' && (strlen($beneficiaryCode) !== 7 || preg_match('/^0{7}$/', $beneficiaryCode))) {
                $this->respond(false, [], 'Código do Beneficiário Caixa deve ter 7 dígitos ou ficar em branco para manter o atual.', 422);
                return;
            }

            if ($isNew && (strlen($beneficiaryCnpj) !== 14 || preg_match('/^0{14}$/', $beneficiaryCnpj))) {
                $this->respond(false, [], 'CNPJ do Beneficiário Caixa deve ter 14 dígitos.', 422);
                return;
            }

            if (!$isNew && $beneficiaryCnpj !== '' && (strlen($beneficiaryCnpj) !== 14 || preg_match('/^0{14}$/', $beneficiaryCnpj))) {
                $this->respond(false, [], 'CNPJ do Beneficiário Caixa deve ter 14 dígitos ou ficar em branco para manter o atual.', 422);
                return;
            }

            $clientId = $beneficiaryCode !== '' ? $beneficiaryCode : '';
            $clientSecret = $beneficiaryCnpj !== '' ? $beneficiaryCnpj : '';
            $tokenType = 'oauth2';
            $oauthScope = '';
            $statementOAuthScope = '';
            $staticToken = '';
            $webhookSecret = '';
        }

        try {
            $credential = new CredentialService();

            if ($isNew && $clientId === '') {
                $this->respond(false, [], $provider === BankProviderRegistry::PROVIDER_CAIXA_SIGCB
                    ? 'Código do Beneficiário é obrigatório para Caixa SIGCB.'
                    : 'Client ID é obrigatório.', 422);
                return;
            }

            if ($isNew && $tokenType === 'oauth2' && $provider !== BankProviderRegistry::PROVIDER_SICOOB_API && $clientSecret === '') {
                $this->respond(false, [], 'Client Secret é obrigatório para o fluxo OAuth2.', 422);
                return;
            }
            if ($isNew && $tokenType === 'static' && $staticToken === '') {
                $this->respond(false, [], 'Access Token é obrigatório para o tipo Token Estático.', 422);
                return;
            }

            $encId = $clientId !== ''
                ? $credential->encrypt($clientId)
                : (string) ($existing['client_id_enc'] ?? '');

            // client_secret: usa placeholder (client_id) quando token_type=static para satisfazer NOT NULL
            $encSecret = match(true) {
                $clientSecret !== ''    => $credential->encrypt($clientSecret),
                $tokenType === 'static' && $clientId !== '' => $credential->encrypt($clientId),
                $existing !== false     => (string) ($existing['client_secret_enc'] ?? ''),
                default                 => $credential->encrypt($clientId),
            };

            $encWebhook = $webhookSecret !== ''
                ? $credential->encrypt($webhookSecret)
                : ($existing !== false ? ($existing['webhook_secret_enc'] ?? null) : null);

            $encAppKey = match(true) {
                $appKey !== ''      => $credential->encrypt($appKey),
                $existing !== false => ($existing['app_key_enc'] ?? null),
                default             => null,
            };

            $encRegistrationToken = match(true) {
                $registrationToken !== '' => $credential->encrypt($registrationToken),
                $existing !== false       => ($existing['registration_token_enc'] ?? null),
                default                   => null,
            };

            // static token: preservar existente se não foi reenviado
            $encAccessToken = null;
            $tokenExpiresAt = null;
            if ($tokenType === 'static') {
                if ($staticToken !== '') {
                    $encAccessToken = $credential->encrypt($staticToken);
                    $tokenExpiresAt = date('Y-m-d H:i:s', time() + $expiresDays * 86400);
                } elseif ($existing !== false) {
                    $encAccessToken = $existing['access_token_enc'] ?? null;
                    $tokenExpiresAt = $existing['token_expires_at'] ?? null;
                }
            }

            $pdo->prepare(
                'INSERT INTO bank_api_credentials
                    (bank_account_id, provider, environment,
                     client_id_enc, client_secret_enc, webhook_secret_enc,
                     app_key_enc, registration_token_enc,
                     token_type, oauth_scope, statement_oauth_scope, access_token_enc, token_expires_at, status)
                 VALUES
                    (:bank_account_id, :provider, :environment,
                     :client_id_enc, :client_secret_enc, :webhook_secret_enc,
                     :app_key_enc, :registration_token_enc,
                     :token_type, :oauth_scope, :statement_oauth_scope, :access_token_enc, :token_expires_at, :status)
                 ON DUPLICATE KEY UPDATE
                    provider               = VALUES(provider),
                    environment            = VALUES(environment),
                    client_id_enc          = VALUES(client_id_enc),
                    client_secret_enc      = VALUES(client_secret_enc),
                    webhook_secret_enc     = VALUES(webhook_secret_enc),
                    app_key_enc            = VALUES(app_key_enc),
                    registration_token_enc = VALUES(registration_token_enc),
                    token_type             = VALUES(token_type),
                    oauth_scope            = VALUES(oauth_scope),
                    statement_oauth_scope  = VALUES(statement_oauth_scope),
                    access_token_enc       = VALUES(access_token_enc),
                    token_expires_at       = VALUES(token_expires_at),
                    status                 = VALUES(status),
                    last_error             = NULL,
                    updated_at             = CURRENT_TIMESTAMP'
            )->execute([
                'bank_account_id'        => $bankAccountId,
                'provider'               => $provider,
                'environment'            => $environment,
                'client_id_enc'          => $encId,
                'client_secret_enc'      => $encSecret,
                'webhook_secret_enc'     => $encWebhook,
                'app_key_enc'            => $encAppKey,
                'registration_token_enc' => $encRegistrationToken,
                'token_type'             => $tokenType,
                'oauth_scope'            => $oauthScope !== '' ? $oauthScope : null,
                'statement_oauth_scope'  => $statementOAuthScope !== '' ? $statementOAuthScope : null,
                'access_token_enc'       => $encAccessToken,
                'token_expires_at'       => $tokenExpiresAt,
                'status'                 => 'configured',
            ]);

            $this->auditLog('API_BANKING_CREDENTIALS_SAVE', 'bank_api_credentials', $bankAccountId, [], [
                'bank_account_id' => $bankAccountId,
                'provider' => $provider,
                'statement_oauth_scope_configured' => $statementOAuthScope !== '',
            ], $tenantId);

            Logger::write('Credenciais API bancárias salvas', 'INFO', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'provider' => $provider,
                'statement_oauth_scope_configured' => $statementOAuthScope !== '',
            ]);

            $this->respond(true, [], 'Credenciais salvas com sucesso.');
        } catch (Throwable $exception) {
            Logger::write('Erro ao salvar credenciais API', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível salvar as credenciais.', 500);
        }
    }

    #[OA\Post(
        path: '/api/configuracoes/banking-certificate',
        operationId: 'configuracoesUploadCertificate',
        summary: 'Upload de certificado digital (.pem ou .p12) para integracao bancaria',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['bank_account_id', 'certificate'],
                    properties: [
                        new OA\Property(property: 'bank_account_id',       type: 'integer'),
                        new OA\Property(property: 'certificate',           type: 'string', format: 'binary'),
                        new OA\Property(property: 'certificate_password',  type: 'string', nullable: true),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Certificado salvo.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Formato de arquivo invalido ou conta ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function uploadCertificate(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = (int) ($_POST['bank_account_id'] ?? 0);
        $certPassword = (string) ($_POST['certificate_password'] ?? '');

        if ($bankAccountId <= 0) {
            $this->respond(false, [], 'Conta bancária é obrigatória.', 422);
            return;
        }

        if (!$this->accountBelongsToTenant($bankAccountId, $tenantId)) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        if (empty($_FILES['certificate']) || (int) ($_FILES['certificate']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->respond(false, [], 'Arquivo de certificado é obrigatório.', 422);
            return;
        }

        $upload = $_FILES['certificate'];
        $originalName = (string) ($upload['name'] ?? '');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['pem', 'p12'], true)) {
            $this->respond(false, [], 'Apenas certificados .pem ou .p12 são aceitos.', 422);
            return;
        }

        $tmpPath = (string) ($upload['tmp_name'] ?? '');
        if (!is_uploaded_file($tmpPath)) {
            $this->respond(false, [], 'Arquivo de certificado inválido.', 422);
            return;
        }

        try {
            $credential = new CredentialService();
            $certDir = BASE_PATH . "/storage/certs/{$tenantId}/{$bankAccountId}";

            if (!is_dir($certDir) && !mkdir($certDir, 0700, true)) {
                throw new RuntimeException('Não foi possível criar o diretório de certificados.');
            }

            if ($ext === 'p12') {
                $p12Content = file_get_contents($tmpPath);
                if ($p12Content === false) {
                    throw new RuntimeException('Não foi possível ler o arquivo .p12.');
                }
                $certs = [];
                if (!openssl_pkcs12_read($p12Content, $certs, $certPassword)) {
                    $this->respond(false, [], 'Senha do certificado .p12 incorreta ou arquivo inválido.', 422);
                    return;
                }
                $certPemPath = $certDir . '/cert.pem';
                $keyPemPath = $certDir . '/key.pem';
                file_put_contents($certPemPath, $certs['cert']);
                file_put_contents($keyPemPath, $certs['pkey']);
                chmod($certPemPath, 0600);
                chmod($keyPemPath, 0600);
                $relativePath = "certs/{$tenantId}/{$bankAccountId}/cert.pem";
                $certForParse = $certs['cert'];
            } else {
                $pemContent = file_get_contents($tmpPath);
                if ($pemContent === false) {
                    throw new RuntimeException('Não foi possível ler o arquivo .pem.');
                }

                // mTLS exige certificado + chave privada juntos. Um .pem com só a chave pública
                // (ex.: exportado de um .cer) é aceito aqui sem erro, mas falha de forma confusa
                // só na hora da requisição à API do banco — por isso a validação explícita.
                if (openssl_x509_read($pemContent) === false) {
                    $this->respond(false, [], 'O arquivo .pem não contém um certificado válido.', 422);
                    return;
                }
                if (openssl_pkey_get_private($pemContent, $certPassword) === false) {
                    $this->respond(false, [], 'O arquivo .pem não contém a chave privada (ou a senha informada não corresponde a ela). Recebemos só a chave pública? Peça o arquivo .pfx/.p12 original (com senha) de quem emitiu o certificado — um .cer isolado nunca tem a chave privada.', 422);
                    return;
                }

                $destPath = $certDir . '/cert.pem';
                file_put_contents($destPath, $pemContent);
                chmod($destPath, 0600);
                $relativePath = "certs/{$tenantId}/{$bankAccountId}/cert.pem";
                $certForParse = $pemContent;
            }

            $expiresAt = null;
            $parsed = openssl_x509_parse($certForParse);
            if (is_array($parsed) && isset($parsed['validTo_time_t'])) {
                $expiresAt = date('Y-m-d H:i:s', (int) $parsed['validTo_time_t']);
            }

            $encPassword = $certPassword !== '' ? $credential->encrypt($certPassword) : null;
            $pdo = Database::getInstance()->getConnection();
            $pdo->prepare(
                'UPDATE bank_api_credentials
                 SET certificate_path = :path,
                     certificate_expires_at = :expires_at,
                     certificate_password_enc = :password_enc,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE bank_account_id = :bank_account_id'
            )->execute([
                'path' => $relativePath,
                'expires_at' => $expiresAt,
                'password_enc' => $encPassword,
                'bank_account_id' => $bankAccountId,
            ]);

            $this->auditLog('API_BANKING_CERTIFICATE_UPLOAD', 'bank_api_credentials', $bankAccountId, [], [
                'bank_account_id' => $bankAccountId,
                'certificate_path' => $relativePath,
                'expires_at' => $expiresAt,
            ], $tenantId);

            Logger::write('Certificado bancário enviado', 'INFO', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'expires_at' => $expiresAt,
            ]);

            $this->respond(true, ['certificate_expires_at' => $expiresAt], 'Certificado enviado com sucesso.');
        } catch (Throwable $exception) {
            Logger::write('Erro ao processar certificado', 'ERROR', [
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível processar o certificado.', 500);
        }
    }

    #[OA\Delete(
        path: '/api/configuracoes/banking-credentials',
        operationId: 'configuracoesDeleteCredentials',
        summary: 'Remover credenciais de API bancaria de uma conta',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer'),
                description: 'ID da conta bancaria (bank_account_id)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Credenciais removidas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function deleteCredentials(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $bankAccountId = $this->resolveId([]);

        if ($bankAccountId <= 0 || !$this->accountBelongsToTenant($bankAccountId, $tenantId)) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM bank_api_credentials WHERE bank_account_id = :id'
        )->execute(['id' => $bankAccountId]);

        $this->auditLog('API_BANKING_CREDENTIALS_DELETE', 'bank_api_credentials', $bankAccountId, [], [], $tenantId);
        Logger::write('Credenciais API bancárias removidas', 'INFO', [
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
        ]);

        $this->respond(true, [], 'Credenciais removidas.');
    }

    private function requireSindgCertificatesAccess(bool $json = false): ?array
    {
        $user = $this->requireTenantPanelContext($json);

        if ($user === null) {
            return null;
        }

        $isSupportMode = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN
            && !empty($_SESSION['is_impersonating']);

        if ($isSupportMode || $this->hasPermission(Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES, $user)) {
            return $user;
        }

        $this->forbid($json);
        return null;
    }

    /**
     * GET /api/configuracoes/sindg-certificates/
     * Status da integração (Direção 2 — SindG consulta o histórico de
     * certificados no sistema de certificados deste tenant). Nunca
     * retorna o token, só se está configurado.
     */
    #[OA\Get(
        path: '/api/configuracoes/sindg-certificates',
        operationId: 'configuracoesSindgCertificatesStatus',
        summary: 'Status da credencial de integracao com o sistema de certificados',
        tags: ['Configuracoes Integracao Certificados'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Status retornado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindgCertificatesStatus(): void
    {
        $user = $this->requireSindgCertificatesAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT base_url, status, last_error, updated_at, sincronizar_data_convencao
             FROM sindg_certificates_credentials
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        $cursorStatement = Database::getInstance()->getConnection()->prepare(
            'SELECT last_run_at, last_run_status FROM sindg_certificates_sync_cursor WHERE tenant_id = :tenant_id LIMIT 1'
        );
        $cursorStatement->execute(['tenant_id' => $tenantId]);
        $cursor = $cursorStatement->fetch(PDO::FETCH_ASSOC);

        $this->respond(true, [
            'configured' => $row !== false,
            'base_url' => $row['base_url'] ?? null,
            'status' => $row['status'] ?? null,
            'last_error' => $row['last_error'] ?? null,
            'last_run_at' => $cursor['last_run_at'] ?? null,
            'last_run_status' => $cursor['last_run_status'] ?? null,
            'sincronizar_data_convencao' => (bool) ($row['sincronizar_data_convencao'] ?? false),
        ], 'Status carregado.');
    }

    /**
     * POST /api/configuracoes/sindg-certificates/
     * Salva (ou atualiza) a credencial de saída para o sistema de
     * certificados deste tenant — token write-only (em branco preserva o
     * já salvo), cifrado via CredentialService.
     */
    #[OA\Post(
        path: '/api/configuracoes/sindg-certificates',
        operationId: 'configuracoesSindgCertificatesStore',
        summary: 'Salvar credencial de integracao com o sistema de certificados',
        tags: ['Configuracoes Integracao Certificados'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['base_url'],
                properties: [
                    new OA\Property(property: 'base_url', type: 'string'),
                    new OA\Property(property: 'token', type: 'string', nullable: true, description: 'Em branco preserva o token já salvo'),
                    new OA\Property(property: 'sincronizar_data_convencao', type: 'boolean', description: 'Quando true, o endpoint de exercício atual também retorna a data da assembleia/CCT'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Credencial salva.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Campos invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindgCertificatesStore(): void
    {
        $user = $this->requireSindgCertificatesAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonPayload();
        $baseUrl = trim((string) ($payload['base_url'] ?? ''));
        $token = trim((string) ($payload['token'] ?? ''));
        $sincronizarDataConvencao = !empty($payload['sincronizar_data_convencao']) ? 1 : 0;

        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            $this->respond(false, [], 'Informe uma URL base válida (ex.: https://sindicato.exemplo.com.br).', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $existingStatement = $pdo->prepare('SELECT id, token_enc FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id LIMIT 1');
        $existingStatement->execute(['tenant_id' => $tenantId]);
        $existing = $existingStatement->fetch(PDO::FETCH_ASSOC);

        if ($existing === false && $token === '') {
            $this->respond(false, [], 'Token é obrigatório na primeira configuração.', 422);
            return;
        }

        try {
            $credentialService = new CredentialService();
            $tokenEnc = $token !== ''
                ? $credentialService->encrypt($token)
                : (string) ($existing['token_enc'] ?? '');

            $pdo->prepare(
                'INSERT INTO sindg_certificates_credentials (tenant_id, base_url, token_enc, status, sincronizar_data_convencao)
                 VALUES (:tenant_id, :base_url, :token_enc, "configured", :sincronizar_data_convencao)
                 ON DUPLICATE KEY UPDATE
                    base_url = VALUES(base_url),
                    token_enc = VALUES(token_enc),
                    status = "configured",
                    last_error = NULL,
                    sincronizar_data_convencao = VALUES(sincronizar_data_convencao)'
            )->execute([
                'tenant_id' => $tenantId,
                'base_url' => $baseUrl,
                'token_enc' => $tokenEnc,
                'sincronizar_data_convencao' => $sincronizarDataConvencao,
            ]);

            $this->auditLog('SINDG_CERTIFICATES_CREDENTIALS_SAVE', 'sindg_certificates_credentials', $tenantId, [], [
                'base_url' => $baseUrl,
                'token_rotacionado' => $token !== '',
                'sincronizar_data_convencao' => (bool) $sincronizarDataConvencao,
            ], $tenantId);
            Logger::write('Credencial de integração com o sistema de certificados salva', 'INFO', [
                'tenant_id' => $tenantId,
                'token_rotacionado' => $token !== '',
            ]);

            $this->respond(true, [], 'Credencial salva com sucesso.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao salvar credencial do sistema de certificados', 'ERROR', [
                'tenant_id' => $tenantId,
                'message' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Erro ao salvar credencial.', 500);
        }
    }

    /**
     * DELETE /api/configuracoes/sindg-certificates/
     * Remove a credencial deste tenant — a sincronização para de rodar
     * para ele (o job consumidor pula tenants sem credencial configurada).
     */
    #[OA\Delete(
        path: '/api/configuracoes/sindg-certificates',
        operationId: 'configuracoesSindgCertificatesDelete',
        summary: 'Remover credencial de integracao com o sistema de certificados',
        tags: ['Configuracoes Integracao Certificados'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Credencial removida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function sindgCertificatesDelete(): void
    {
        $user = $this->requireSindgCertificatesAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);

        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id'
        )->execute(['tenant_id' => $tenantId]);

        $this->auditLog('SINDG_CERTIFICATES_CREDENTIALS_DELETE', 'sindg_certificates_credentials', $tenantId, [], [], $tenantId);
        Logger::write('Credencial de integração com o sistema de certificados removida', 'INFO', ['tenant_id' => $tenantId]);

        $this->respond(true, [], 'Credencial removida.');
    }

    private function jsonPayload(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    }

    private function resolveId(array $params): int
    {
        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);
        return $id > 0 ? $id : 0;
    }

    private function accountBelongsToTenant(int $bankAccountId, int $tenantId): bool
    {
        return $this->bankAccountProviderContext($bankAccountId, $tenantId) !== null;
    }

    /** @return array<string, mixed>|null */
    private function bankAccountProviderContext(int $bankAccountId, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT ba.id, b.code_febraban AS bank_code_febraban, b.name AS bank_name
             FROM bank_accounts ba
             INNER JOIN bank_branches bb ON bb.id = ba.branch_id AND bb.tenant_id = ba.tenant_id
             INNER JOIN banks b ON b.id = bb.bank_id AND b.tenant_id = ba.tenant_id
             WHERE ba.id = :id
               AND ba.tenant_id = :tenant_id
               AND ba.status = 1
               AND ba.account_type <> "unused"
             LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function providerEnabled(string $provider): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT enabled FROM provider_settings WHERE provider = :provider LIMIT 1'
        );
        $statement->execute(['provider' => $provider]);
        $enabled = $statement->fetchColumn();

        return $enabled !== false && (int) $enabled === 1;
    }

    private function expectedProviderForFebraban(string $febraban): ?string
    {
        return BankProviderRegistry::apiProviderForFebraban($febraban);
    }

    private function providerLabel(string $provider): string
    {
        return BankProviderRegistry::providerLabel($provider);
    }

    #[OA\Post(
        path: '/api/configuracoes/banking-test',
        operationId: 'configuracoesTestConnection',
        summary: 'Testar conexao OAuth2 com API bancaria e atualizar status da credencial',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_account_id'],
                properties: [
                    new OA\Property(property: 'bank_account_id', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Conexao testada. Status da credencial atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Conta invalida ou sem credenciais API.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Falha na API bancaria.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function testConnection(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId     = $this->tenantId($user);
        $body         = $this->jsonPayload();
        $bankAccountId = (int) ($body['bank_account_id'] ?? 0);

        if ($bankAccountId <= 0 || !$this->accountBelongsToTenant($bankAccountId, $tenantId)) {
            $this->respond(false, [], 'Conta bancária inválida.', 422);
            return;
        }

        $pdo  = Database::getInstance()->getConnection();

        $stmt = $pdo->prepare(
            'SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
                    ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.next_batch_number,
                    ba.next_boleto_number, ba.status, ba.account_type, ba.boleto_registration_enabled,
                    bb.code AS branch_code, bb.digit AS branch_digit,
                    b.code_febraban AS bank_code_febraban, b.name AS bank_name,
                    t.name AS tenant_name, t.cnpj AS tenant_document
             FROM bank_accounts ba
             INNER JOIN bank_branches bb ON bb.id = ba.branch_id AND bb.tenant_id = ba.tenant_id
             INNER JOIN banks b ON b.id = bb.bank_id AND b.tenant_id = ba.tenant_id
             INNER JOIN tenants t ON t.id = ba.tenant_id
             WHERE ba.id = :id AND ba.tenant_id = :tenant_id AND ba.status = 1
             LIMIT 1'
        );
        $stmt->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($account === false) {
            $this->respond(false, [], 'Conta bancária não encontrada.', 404);
            return;
        }

        try {
            $provider = ProviderFactory::for($account);
            $isCaixaSigcb = $provider->layout() === BankProviderRegistry::LAYOUT_CAIXA_SIGCB;

            if (!$provider->supportsApiRegistration()) {
                $this->respond(false, [], 'Conta não possui credenciais API configuradas.', 422);
                return;
            }

            $provider->testConnection();

            $pdo->prepare(
                'UPDATE bank_api_credentials SET status = "active", last_error = NULL WHERE bank_account_id = :id'
            )->execute(['id' => $bankAccountId]);

            $this->respond(
                true,
                [
                    'status' => 'active',
                    'connection_scope' => $isCaixaSigcb ? 'sigcb_connectivity' : 'api_credentials',
                ],
                $isCaixaSigcb
                    ? 'Conectividade SIGCB testada. O SIBAR respondeu, mas isso não confirma liberação de emissão no convênio Caixa.'
                    : 'Conexão testada com sucesso. Status atualizado para Ativo.'
            );
        } catch (BankingApiException $e) {
            $pdo->prepare(
                'UPDATE bank_api_credentials SET status = "error", last_error = :error WHERE bank_account_id = :id'
            )->execute(['id' => $bankAccountId, 'error' => substr($e->getTechnicalMessage(), 0, 65535)]);
            Logger::write('testConnection: erro bancário', 'WARN', [
                'bank_account_id' => $bankAccountId,
                'provider' => $e->getProvider(),
                'operation' => $e->getOperation(),
                'category' => $e->getCategory(),
                'bank_code' => $e->getBankCode(),
                'http_status' => $e->getHttpStatus(),
            ]);
            $this->respond(false, ['status' => 'error', 'bank_error' => $e->toUserPayload()], $e->getMessage(), 502);
        } catch (RuntimeException $e) {
            $pdo->prepare(
                'UPDATE bank_api_credentials SET status = "error", last_error = :error WHERE bank_account_id = :id'
            )->execute(['id' => $bankAccountId, 'error' => substr($e->getMessage(), 0, 65535)]);
            $this->respond(false, ['status' => 'error'], 'Falha ao inicializar a conexão bancária. Verifique as credenciais configuradas e o certificado, quando aplicável.', 502);
        } catch (\InvalidArgumentException $e) {
            $this->respond(false, [], $e->getMessage(), 422);
        } catch (Throwable $e) {
            Logger::write('testConnection: erro inesperado', 'ERROR', ['bank_account_id' => $bankAccountId, 'error' => $e->getMessage()]);
            $pdo->prepare(
                'UPDATE bank_api_credentials SET status = "error", last_error = :error WHERE bank_account_id = :id'
            )->execute(['id' => $bankAccountId, 'error' => substr($e->getMessage(), 0, 65535)]);
            $this->respond(false, [], 'Erro interno ao testar conexão bancária.', 500);
        }
    }

    private function sanitizeOAuthScope(string $scope): string
    {
        $scope = trim(preg_replace('/\s+/', ' ', $scope) ?? '');

        return substr(preg_replace('/[^A-Za-z0-9:._\-\s]/', '', $scope) ?? '', 0, 255);
    }

    private function maskedCredentialHint(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('•', $length);
        }

        if (ctype_digit($value)) {
            return str_repeat('•', max(4, $length - 3)) . substr($value, -3);
        }

        if ($length <= 10) {
            return substr($value, 0, 2) . '…' . substr($value, -2);
        }

        return substr($value, 0, 4) . '…' . substr($value, -4);
    }

    private function requireBankingSettingsAccess(bool $json = false): ?array
    {
        $user = $this->requireTenantPanelContext($json);

        if ($user === null) {
            return null;
        }

        $isSupportMode = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN
            && !empty($_SESSION['is_impersonating']);

        if ($isSupportMode || $this->hasPermission(Permissions::TENANT_CONFIGURACOES_API_BANKING, $user)) {
            return $user;
        }

        $this->forbid($json);
        return null;
    }

    /**
     * GET /api/configuracoes/banking-logs/
     * Retorna logs paginados de bank_api_logs para o tenant autenticado.
     * Query params: page (default 1), per_page (default 50, max 200), bank_account_id (opcional)
     */
    #[OA\Get(
        path: '/api/configuracoes/banking-logs',
        operationId: 'configuracoesBankingLogs',
        summary: 'Logs de comunicacao bancaria via API',
        tags: ['Configuracoes Bancarias'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'bank_account_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Logs retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function bankingLogs(): void
    {
        $user = $this->requireBankingSettingsAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId      = $this->tenantId($user);
        $page          = max(1, (int) ($_GET['page'] ?? 1));
        $perPage       = min(200, max(10, (int) ($_GET['per_page'] ?? 50)));
        $bankAccountId = isset($_GET['bank_account_id']) ? (int) $_GET['bank_account_id'] : null;
        $offset        = ($page - 1) * $perPage;

        $pdo    = Database::getInstance()->getConnection();
        $where  = 'WHERE l.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($bankAccountId !== null && $bankAccountId > 0) {
            $where .= ' AND l.bank_account_id = :bank_account_id';
            $params['bank_account_id'] = $bankAccountId;
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM bank_api_logs l {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $params['limit']  = $perPage;
        $params['offset'] = $offset;

        $stmt = $pdo->prepare(
            "SELECT l.id, l.bank_account_id, l.provider, l.operation, l.boleto_id,
                    l.http_status, l.duration_ms, l.success, l.error_message, l.created_at,
                    l.request_payload, l.response_payload,
                    ba.number AS account_number
             FROM bank_api_logs l
             LEFT JOIN bank_accounts ba ON ba.id = l.bank_account_id
             {$where}
             ORDER BY l.id DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            if ($k !== 'limit' && $k !== 'offset') {
                $stmt->bindValue(':' . $k, $v);
            }
        }
        $stmt->execute();
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // decode JSON payloads for readability (already masked at write time)
        foreach ($logs as &$log) {
            $log['success'] = (bool) $log['success'];
            if ($log['request_payload'] !== null) {
                $decoded = json_decode((string) $log['request_payload'], true);
                $log['request_payload'] = $decoded ?? $log['request_payload'];
            }
            if ($log['response_payload'] !== null) {
                $decoded = json_decode((string) $log['response_payload'], true);
                $log['response_payload'] = $decoded ?? $log['response_payload'];
            }
        }
        unset($log);

        $this->respond(true, [
            'logs'       => $logs,
            'pagination' => [
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $total,
                'pages'    => (int) ceil($total / $perPage),
            ],
        ], 'Logs carregados.');
    }

    /** @return list<array<string, mixed>> */
    private function providerSettingsRows(): array
    {
        $pdo = Database::getInstance()->getConnection();
        $hasCertificateColumns = $this->providerPartnerCertificateColumnsExist($pdo);
        $columns = $hasCertificateColumns
            ? 'provider, enabled, portal_url, portal_label, docs_url,
               certificate_mode, partner_certificate_path, partner_certificate_expires_at'
            : 'provider, enabled, portal_url, portal_label, docs_url';

        $rows = $pdo->query("SELECT {$columns} FROM provider_settings")
            ->fetchAll(PDO::FETCH_ASSOC);

        return array_map(static function (array $row): array {
            $row['certificate_mode'] = $row['certificate_mode'] ?? 'tenant';
            $row['partner_certificate_path'] = $row['partner_certificate_path'] ?? null;
            $row['partner_certificate_expires_at'] = $row['partner_certificate_expires_at'] ?? null;
            return $row;
        }, $rows);
    }

    private function providerPartnerCertificateColumnsExist(PDO $pdo): bool
    {
        try {
            $statement = $pdo->query("SHOW COLUMNS FROM provider_settings LIKE 'certificate_mode'");
            return $statement !== false && $statement->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (Throwable) {
            return false;
        }
    }
}
