<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Core\Database;
use App\Security\CredentialService;
use App\Support\Cnpj;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\RequestOptions;

/**
 * Provider para integração direta com a API de Cobrança BB v2.
 *
 * URLs base (BB Developers):
 *   Auth prod: https://oauth.bb.com.br/oauth/token
 *   Auth hm:   https://oauth.hm.bb.com.br/oauth/token
 *   API prod:  https://api.bb.com.br/cobrancas/v2/
 *   API hm:    https://api.hm.bb.com.br/cobrancas/v2/
 *
 * Autenticação: OAuth2 Client Credentials com Basic Auth (base64 client_id:client_secret).
 * Certificado mTLS obrigatório para produção.
 */
final class BBApiProvider implements BankingProvider
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_BB_API;

    private const AUTH_URL         = 'https://oauth.bb.com.br/oauth/token';
    private const AUTH_URL_SANDBOX = 'https://oauth.hm.bb.com.br/oauth/token';
    private const API_BASE         = 'https://api.bb.com.br/cobrancas/v2/';
    private const API_BASE_SANDBOX = 'https://api.hm.bb.com.br/cobrancas/v2/';
    private const TOKEN_TTL_BUFFER = 60;
    private const DEFAULT_SCOPE    = 'cobrancas.boletos-info cobrancas.boletos-requisicao';

    /** @var array<string, mixed> */
    private array $credentials;
    private CredentialService $credService;
    private ApiLogger $apiLogger;

    /** @param array<string, mixed> $credentials Row from bank_api_credentials */
    public function __construct(array $credentials)
    {
        $this->credentials = (new ProviderCertificateResolver())
            ->applyPartnerFallback($credentials, BankProviderRegistry::PROVIDER_BB_API);
        $this->credService = new CredentialService();
        $this->apiLogger   = new ApiLogger();
    }

    public function layout(): string
    {
        return self::LAYOUT;
    }

    public function supportsApiRegistration(): bool
    {
        return true;
    }

    // --- CNAB methods — não suportados neste provider ---

    public function validateRemittanceAccount(array $account): void
    {
        throw new \BadMethodCallException('BBApiProvider não usa remessa CNAB. Use registerBoleto().');
    }

    public function buildRemittance(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('BBApiProvider não gera arquivo de remessa.');
    }

    public function parseReturn(string $content): array
    {
        throw new \BadMethodCallException('BBApiProvider não processa arquivo de retorno. Use webhooks.');
    }

    public function validateInstructionAccount(array $account): void
    {
        // Validação feita no cancelBoleto via API.
    }

    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('BBApiProvider não gera arquivo de instrução. Use cancelBoleto().');
    }

    // --- API methods ---

    public function registerBoleto(array $account, array $boleto): array
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient();
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $payload  = $this->buildRegistrationPayload($account, $boleto);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $boletoId  = (int) ($boleto['id'] ?? 0) ?: null;

        $start = hrtime(true);
        try {
            $response = $client->post('boletos', [
                RequestOptions::HEADERS => [
                    'Authorization'  => "Bearer {$token}",
                    'Content-Type'   => 'application/json',
                ],
                RequestOptions::QUERY => $this->appKeyQuery(),
                RequestOptions::JSON => $payload,
            ]);

            $body  = json_decode((string) $response->getBody(), true);
            $nosso = (string) ($body['numeroBoletoBB'] ?? (string) ($body['numero'] ?? ''));
            $ms    = (int) ((hrtime(true) - $start) / 1e6);

            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload, (array) $body, $response->getStatusCode(), $ms, true);

            $pix = $this->pixResult((array) $body);
            if (!empty($account['bolepix_enabled']) && $pix['pix_status'] === 'none' && $nosso !== '') {
                $pix = $this->generatePixForBoleto($client, $token, $account, $nosso, $tenantId, $accountId, $boletoId);
            }

            return [
                'nosso_numero'    => $nosso,
                'linha_digitavel' => (string) ($body['linhaDigitavel'] ?? ''),
                'codigo_barras'   => (string) ($body['codigoBarraNumerico'] ?? ''),
            ] + $pix;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $body, 'O Banco do Brasil recusou o registro do boleto.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload, null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária no Banco do Brasil.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', 0, $e->getMessage(), 'Não foi possível conectar ao Banco do Brasil.', $e);
        }
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient();
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $convenio = (string) ($account['agreement_code'] ?? '');

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);

        $start = hrtime(true);
        try {
            $client->post("boletos/{$nossoNumero}/baixar", [
                RequestOptions::HEADERS => [
                    'Authorization'  => "Bearer {$token}",
                    'Content-Type'   => 'application/json',
                ],
                RequestOptions::QUERY => $this->appKeyQuery(),
                RequestOptions::JSON => ['numeroConvenio' => (int) $convenio],
            ]);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero], null, 200, $ms, true);
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $body, 'O Banco do Brasil recusou o cancelamento do boleto.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária no Banco do Brasil.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', 0, $e->getMessage(), 'Não foi possível conectar ao Banco do Brasil.', $e);
        }
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient();
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $convenio = (int) ($account['agreement_code'] ?? 0);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);

        $start = hrtime(true);
        try {
            $response = $client->get("boletos/{$nossoNumero}", [
                RequestOptions::HEADERS => [
                    'Authorization'  => "Bearer {$token}",
                ],
                RequestOptions::QUERY => $this->appKeyQuery(['numeroConvenio' => $convenio]),
            ]);

            $body = json_decode((string) $response->getBody(), true) ?? [];
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, ['nossoNumero' => $nossoNumero], (array) $body, $response->getStatusCode(), $ms, true);

            return $body;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', $code, $body, 'O Banco do Brasil recusou a consulta do boleto.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', 0, $e->getMessage(), 'Não foi possível conectar ao Banco do Brasil.', $e);
        }
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        // BB codigoSituacaoBoleto: 4, 6, 7 = pago; 5, 9 = baixado
        $codigo = (int) ($bankResponse['codigoSituacaoBoleto'] ?? 0);
        return match ($codigo) {
            4, 6, 7 => 'paid',
            5, 9    => 'cancelled',
            1, 2, 3 => 'open',
            default => 'unknown',
        };
    }

    public function testConnection(): void
    {
        $this->resolveToken();
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient();
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $convenio = (int) ($account['agreement_code'] ?? 0);
        $payload  = [
            'numeroConvenio'              => $convenio,
            'indicadorNovaDataVencimento' => 'S',
            'alteracaoData'               => ['novaDataVencimento' => $this->formatDateBB($newDueDate)],
        ];

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);

        $start = hrtime(true);
        try {
            $client->patch("boletos/{$nossoNumero}", [
                RequestOptions::HEADERS => [
                    'Authorization'  => "Bearer {$token}",
                    'Content-Type'   => 'application/json',
                ],
                RequestOptions::QUERY => $this->appKeyQuery(),
                RequestOptions::JSON => $payload,
            ]);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero, 'newDueDate' => $newDueDate], null, 200, $ms, true);
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $body, 'O Banco do Brasil recusou a alteração de vencimento.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $e->getMessage(), 'Indisponibilidade temporária no Banco do Brasil.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', 0, $e->getMessage(), 'Não foi possível conectar ao Banco do Brasil.', $e);
        }
    }

    // --- internals ---

    /** gw-dev-app-key: usa app_key_enc se configurado, senão fallback para client_id_enc (produção = são iguais) */
    private function resolveAppKey(): string
    {
        $enc = (string) ($this->credentials['app_key_enc'] ?? '');
        if ($enc !== '') {
            return $this->credService->decrypt($enc);
        }
        return $this->credService->decrypt((string) $this->credentials['client_id_enc']);
    }

    /** @param array<string, mixed> $extra */
    private function appKeyQuery(array $extra = []): array
    {
        return ['gw-dev-app-key' => $this->resolveAppKey()] + $extra;
    }

    private function authUrl(): string
    {
        $isSandbox = ($this->credentials['environment'] ?? 'production') === 'sandbox';
        $base      = $isSandbox ? self::AUTH_URL_SANDBOX : self::AUTH_URL;

        // BB homologação exige gw-dev-app-key como query param no endpoint OAuth
        if ($isSandbox) {
            $appKey = $this->resolveAppKey();
            $base  .= '?' . http_build_query(['gw-dev-app-key' => $appKey]);
        }

        return $base;
    }

    private function apiBase(): string
    {
        return ($this->credentials['environment'] ?? 'production') === 'sandbox'
            ? self::API_BASE_SANDBOX : self::API_BASE;
    }

    private function resolveToken(): string
    {
        $expiresAt = $this->credentials['token_expires_at'] ?? null;
        $tokenEnc  = $this->credentials['access_token_enc'] ?? null;

        if ($tokenEnc !== null && $expiresAt !== null) {
            $expiresTs = strtotime((string) $expiresAt);
            if ($expiresTs !== false && $expiresTs > time() + self::TOKEN_TTL_BUFFER) {
                return $this->credService->decrypt((string) $tokenEnc);
            }
        }

        return $this->fetchAndStoreToken();
    }

    private function fetchAndStoreToken(): string
    {
        $clientId     = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $clientSecret = $this->credService->decrypt((string) $this->credentials['client_secret_enc']);

        // BB usa Basic Auth no header, não form params
        $basicAuth = base64_encode("{$clientId}:{$clientSecret}");
        $client    = new Client($this->withCertificateOptions(['timeout' => 10]));

        try {
            $response = $client->post($this->authUrl(), [
                RequestOptions::HEADERS => [
                    'Authorization' => "Basic {$basicAuth}",
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                ],
                RequestOptions::FORM_PARAMS => [
                    'grant_type' => 'client_credentials',
                    'scope'      => $this->oauthScope(),
                ],
            ]);
        } catch (ClientException $e) {
            throw $this->tokenExceptionFromClientError($e);
        } catch (\Throwable $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 0, $e->getMessage(), 'Falha ao obter token OAuth2 BB.', $e);
        }

        $body      = json_decode((string) $response->getBody(), true);
        $token     = (string) ($body['access_token'] ?? '');
        $expiresIn = (int) ($body['expires_in'] ?? 300);

        if ($token === '') {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 502, 'Token OAuth2 BB vazio na resposta.', 'Token OAuth2 BB vazio na resposta.');
        }

        $expiresAt = date('Y-m-d H:i:s', time() + $expiresIn);
        $tokenEnc  = $this->credService->encrypt($token);

        Database::getInstance()->getConnection()->prepare(
            'UPDATE bank_api_credentials
             SET access_token_enc = :token, token_expires_at = :expires
             WHERE bank_account_id = :id'
        )->execute([
            'token'   => $tokenEnc,
            'expires' => $expiresAt,
            'id'      => (int) $this->credentials['bank_account_id'],
        ]);

        $this->credentials['access_token_enc'] = $tokenEnc;
        $this->credentials['token_expires_at'] = $expiresAt;

        return $token;
    }

    private function oauthScope(): string
    {
        $scope = trim((string) ($this->credentials['oauth_scope'] ?? ''));

        return $scope !== ''
            ? $scope
            : self::DEFAULT_SCOPE;
    }

    private function tokenExceptionFromClientError(ClientException $e): BankingApiException
    {
        $status = $e->getResponse()->getStatusCode();
        $body   = (string) $e->getResponse()->getBody();
        $json   = json_decode($body, true);
        $error  = is_array($json) ? (string) ($json['error'] ?? '') : '';
        $detail = is_array($json) ? (string) ($json['error_description'] ?? $body) : $body;

        if ($error === 'invalid_scope') {
            $scope = $this->oauthScope();

            return BankingApiException::fromBankError(
                self::LAYOUT,
                'oauthToken',
                $status,
                json_encode(['error' => $error, 'error_description' => $detail], JSON_UNESCAPED_UNICODE) ?: $detail,
                'Banco do Brasil recusou o escopo OAuth2 configurado.',
                $e
            );
        }

        return BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', $status, $detail, 'Falha ao obter token OAuth2 BB.', $e);
    }

    private function buildHttpClient(): Client
    {
        return new Client($this->withCertificateOptions([
            'base_uri' => $this->apiBase(),
            'timeout'  => 30,
        ]));
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function withCertificateOptions(array $options): array
    {
        $certPath = (string) ($this->credentials['certificate_path'] ?? '');
        if ($certPath !== '') {
            $basePath = dirname(__DIR__, 2) . '/storage/';
            $certAbs  = $basePath . $certPath;
            $keyAbs   = dirname($certAbs) . '/key.pem';
            $certPasswordEnc = (string) ($this->credentials['certificate_password_enc'] ?? '');
            $certPassword    = $certPasswordEnc !== '' ? $this->credService->decrypt($certPasswordEnc) : '';

            if (is_file($certAbs) && is_file($keyAbs)) {
                $options[RequestOptions::CERT]    = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
                $options[RequestOptions::SSL_KEY] = $keyAbs;
            }
        }

        return $options;
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $boleto @return array<string, mixed> */
    private function buildRegistrationPayload(array $account, array $boleto): array
    {
        $document = $this->normalizePayerDocument((string) ($boleto['cnpj'] ?? ''));
        $convenio = (string) ($account['agreement_code'] ?? '');

        // nossoNumero vem como inteiro limpo (sem zeros à esquerda)
        $nossoInt = (int) ltrim((string) ($boleto['nosso_numero'] ?? '0'), '0') ?: 0;

        // numeroTituloCliente: '000' + convenio(7) + nossoNumero(10) = 20 dígitos
        $numeroTituloCliente = '000'
            . str_pad($convenio, 7, '0', STR_PAD_LEFT)
            . str_pad((string) $nossoInt, 10, '0', STR_PAD_LEFT);

        $dueDate  = (string) ($boleto['due_date'] ?? date('Y-m-d'));
        $dueFmt   = $this->formatDateBB($dueDate);
        $today    = $this->formatDateBB(date('Y-m-d'));

        // Juros diário = mensal / 30 (tipo 2 = percentual ao dia)
        $jurosDiario = round((float) ($boleto['monthly_interest_percent'] ?? 0) / 30, 6);
        $multa       = round((float) ($boleto['fine_percent'] ?? 0), 2);

        // BB exige data da multa estritamente posterior ao vencimento
        $multaDate = $this->formatDateBB(date('Y-m-d', strtotime($dueDate . ' +1 day')));

        return [
            'numeroConvenio'                     => (int) $convenio,
            'numeroCarteira'                     => (int) ($account['wallet_code'] ?? 0),
            'numeroVariacaoCarteira'             => (int) ($account['wallet_variation'] ?? 0),
            'codigoModalidade'                   => 1,
            'dataEmissao'                        => $today,
            'dataVencimento'                     => $dueFmt,
            'valorOriginal'                      => round((float) ($boleto['amount_original'] ?? 0), 2),
            'codigoAceite'                       => 'N',
            'codigoTipoTitulo'                   => 2,
            'indicadorPermissaoRecebimentoParcial' => 'N',
            'numeroTituloBeneficiario'           => mb_substr((string) ($boleto['protocol'] ?? ''), 0, 15),
            'numeroTituloCliente'                => $numeroTituloCliente,
            'desconto'                           => ['tipo' => 0, 'dataExpiracao' => '', 'porcentagem' => 0, 'valor' => 0],
            'segundoDesconto'                    => ['dataExpiracao' => '', 'porcentagem' => 0, 'valor' => 0],
            'terceirDesconto'                    => ['dataExpiracao' => '', 'porcentagem' => 0, 'valor' => 0],
            'jurosMora'                          => ['tipo' => $jurosDiario > 0 ? 2 : 0, 'porcentagem' => $jurosDiario],
            'multa'                              => ['tipo' => $multa > 0 ? 2 : 0, 'data' => $multa > 0 ? $multaDate : '', 'porcentagem' => $multa],
            'pagador'                            => [
                'tipoInscricao'  => strlen($document) === 11 ? 1 : 2,
                'numeroInscricao'=> $document,
                'nome'           => mb_substr((string) ($boleto['razao_social'] ?? ''), 0, 60),
                'endereco'       => mb_substr(trim(((string) ($boleto['address'] ?? '')) . ' ' . ((string) ($boleto['number'] ?? ''))), 0, 40),
                'cep'            => preg_replace('/\D/', '', (string) ($boleto['zip_code'] ?? '')),
                'cidade'         => mb_substr((string) ($boleto['city_name'] ?? ''), 0, 20),
                'bairro'         => mb_substr((string) ($boleto['district'] ?? ''), 0, 30),
                'uf'             => (string) ($boleto['city_uf'] ?? ''),
                'telefone'       => '',
            ],
            'beneficiarioFinal'                  => ['tipoInscricao' => 0, 'numeroInscricao' => 0, 'nome' => ''],
            'indicadorPix'                       => !empty($account['bolepix_enabled']) ? 'S' : 'N',
        ];
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function pixResult(array $body): array
    {
        $pix = is_array($body['pix'] ?? null) ? $body['pix'] : $body;
        $qrCodeData = is_array($pix['qrCode'] ?? null) ? $pix['qrCode'] : [];
        $copyPaste = $this->pixScalar([
            $pix['pixCopiaECola'] ?? null,
            $pix['textoImagemQRcode'] ?? null,
            $qrCodeData['emv'] ?? null,
            $pix['emv'] ?? null,
            $pix['qrCode'] ?? null,
        ]);
        $qrCode = $this->pixScalar([
            $qrCodeData['imagem'] ?? null,
            $qrCodeData['imagemQRCode'] ?? null,
            $qrCodeData['url'] ?? null,
            $pix['textoImagemQRcode'] ?? null,
            $pix['qrCode'] ?? null,
            $copyPaste,
        ]);
        $txid = $this->pixScalar([$pix['txid'] ?? null, $pix['txId'] ?? null, $qrCodeData['txId'] ?? null, $qrCodeData['txid'] ?? null]);
        $loc = is_array($pix['loc'] ?? null) ? $pix['loc'] : [];
        $location = $this->pixScalar([$pix['idLocationPix'] ?? null, $pix['location'] ?? null, $loc['id'] ?? null]);

        return [
            'pix_txid' => $txid,
            'pix_qr_code' => $qrCode,
            'pix_copy_paste' => $copyPaste,
            'pix_location_id' => $location,
            'pix_status' => $copyPaste !== '' || $qrCode !== '' || $txid !== '' ? 'active' : 'none',
            'pix_error' => null,
        ];
    }

    /** @param array<int, mixed> $values */
    private function pixScalar(array $values): string
    {
        foreach ($values as $value) {
            if (is_scalar($value)) {
                $text = trim((string) $value);
                if ($text !== '' && $text !== 'Array') {
                    return $text;
                }
            }

            if (is_array($value)) {
                $nested = $this->pixScalar([
                    $value['emv'] ?? null,
                    $value['pixCopiaECola'] ?? null,
                    $value['textoImagemQRcode'] ?? null,
                    $value['imagemQRCode'] ?? null,
                    $value['imagem'] ?? null,
                    $value['url'] ?? null,
                    $value['txId'] ?? null,
                    $value['txid'] ?? null,
                ]);

                if ($nested !== '') {
                    return $nested;
                }
            }
        }

        return '';
    }

    /** @return array<string, mixed> */
    private function generatePixForBoleto(Client $client, string $token, array $account, string $nossoNumero, int $tenantId, int $accountId, ?int $boletoId): array
    {
        $payload = ['numeroConvenio' => (int) ($account['agreement_code'] ?? 0)];
        $start = hrtime(true);

        try {
            $response = $client->post("boletos/{$nossoNumero}/gerar-pix", [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'Content-Type' => 'application/json',
                ],
                RequestOptions::QUERY => $this->appKeyQuery(),
                RequestOptions::JSON => $payload,
            ]);
            $body = json_decode((string) $response->getBody(), true);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'generateBolepix', $boletoId, ['nosso_numero' => $nossoNumero] + $payload, (array) $body, $response->getStatusCode(), $ms, true);

            return $this->pixResult((array) $body);
        } catch (ClientException $e) {
            return $this->pixFailure($tenantId, $accountId, $boletoId, $nossoNumero, $payload, $e->getResponse()->getStatusCode(), (string) $e->getResponse()->getBody(), $e);
        } catch (ServerException $e) {
            return $this->pixFailure($tenantId, $accountId, $boletoId, $nossoNumero, $payload, $e->getResponse()->getStatusCode(), $e->getMessage(), $e);
        } catch (TransferException $e) {
            return $this->pixFailure($tenantId, $accountId, $boletoId, $nossoNumero, $payload, 0, $e->getMessage(), $e);
        }
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function pixFailure(int $tenantId, int $accountId, ?int $boletoId, string $nossoNumero, array $payload, int $httpStatus, string $raw, \Throwable $e): array
    {
        $ms = 0;
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'generateBolepix', $boletoId, ['nosso_numero' => $nossoNumero] + $payload, null, $httpStatus > 0 ? $httpStatus : null, $ms, false, $raw);
        $translated = BankingApiException::fromBankError(self::LAYOUT, 'generateBolepix', $httpStatus, $raw, 'Boleto registrado, mas o Banco do Brasil não gerou o Pix.', $e);

        return [
            'pix_txid' => '',
            'pix_qr_code' => '',
            'pix_copy_paste' => '',
            'pix_location_id' => '',
            'pix_status' => 'error',
            'pix_error' => [
                'message' => $translated->getMessage(),
                'bank_error' => $translated->toUserPayload(),
            ],
        ];
    }

    private function normalizePayerDocument(string $raw): string
    {
        $clean = Cnpj::normalize($raw);

        // Manual BB Cobranças v2: CPF/CNPJ do pagador sem pontuação e sem zeros à esquerda.
        $withoutLeadingZeros = ltrim($clean, '0');
        return $withoutLeadingZeros !== '' ? $withoutLeadingZeros : '0';
    }

    /** Converte YYYY-MM-DD para DD.MM.YYYY (formato exigido pelo BB) */
    private function formatDateBB(string $isoDate): string
    {
        $parts = explode('-', $isoDate);
        if (count($parts) === 3) {
            return "{$parts[2]}.{$parts[1]}.{$parts[0]}";
        }
        return $isoDate;
    }
}
