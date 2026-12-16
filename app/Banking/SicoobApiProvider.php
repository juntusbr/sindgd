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
use InvalidArgumentException;
use RuntimeException;

/**
 * Provider para integração direta com a API de Cobrança Bancária Sicoob v3.
 *
 * URLs base (Sicoob Developers — portal.developers.sicoob.com.br):
 *   Auth prod:    https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token
 *   Auth sandbox: configurável por SICOOB_AUTH_URL_SANDBOX; em muitos sandboxes o uso recomendado é token_type=static.
 *   API prod:     https://api.sicoob.com.br/cobranca-bancaria/v3/
 *   API sandbox:  https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3/
 *
 * Certificado mTLS obrigatório para produção.
 * Em sandbox, certificado não é necessário.
 *
 * PENDÊNCIA: validar nomes de campos do payload de registro e scope OAuth2 contra
 * a documentação v3 antes de ativar em produção.
 */
final class SicoobApiProvider implements BankingProvider
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_SICOOB_API;

    private const AUTH_URL         = 'https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token';
    private const AUTH_URL_SANDBOX = 'https://auth.hm.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token';
    private const API_BASE         = 'https://api.sicoob.com.br/cobranca-bancaria/v3/';
    private const API_BASE_SANDBOX = 'https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3/';
    private const TOKEN_TTL_BUFFER = 60; // renovar se expira em menos de 60s

    /** @var array<string, mixed> */
    private array $credentials;
    private CredentialService $credService;
    private ApiLogger $apiLogger;

    /** @param array<string, mixed> $credentials Row from bank_api_credentials */
    public function __construct(array $credentials)
    {
        $this->credentials = (new ProviderCertificateResolver())
            ->applyPartnerFallback($credentials, BankProviderRegistry::PROVIDER_SICOOB_API);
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
        throw new \BadMethodCallException('SicoobApiProvider não usa remessa CNAB. Use registerBoleto().');
    }

    public function buildRemittance(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('SicoobApiProvider não gera arquivo de remessa.');
    }

    public function parseReturn(string $content): array
    {
        throw new \BadMethodCallException('SicoobApiProvider não processa arquivo de retorno. Use webhooks.');
    }

    public function validateInstructionAccount(array $account): void
    {
        // Validação feita no cancelBoleto via API.
    }

    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('SicoobApiProvider não gera arquivo de instrução. Use cancelBoleto().');
    }

    // --- API methods ---

    public function registerBoleto(array $account, array $boleto): array
    {
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $payload  = $this->buildRegistrationPayload($account, $boleto);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $boletoId  = (int) ($boleto['id'] ?? 0) ?: null;

        $start = hrtime(true);
        try {
            $token = $this->resolveToken();
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        }

        // Uma única renovação no 401/403: o gateway pode recusar o token gravado
        // antes de token_expires_at. O segundo 401/403 segue para a fila.
        $attempt = 0;
        while (true) {
            $logPayload = $attempt > 0 ? $payload + ['auth_retry' => true] : $payload;
            try {
                $response = $client->post('boletos', [
                    RequestOptions::HEADERS => [
                        'Authorization' => "Bearer {$token}",
                        'client_id'     => $clientId,
                        'Content-Type'  => 'application/json',
                    ],
                    RequestOptions::JSON => $payload,
                ]);

                $body   = json_decode((string) $response->getBody(), true);
                $result = $body['resultado'][0] ?? $body['resultado'] ?? [];
                $ms     = (int) ((hrtime(true) - $start) / 1e6);

                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logPayload, (array) $result, $response->getStatusCode(), $ms, true);

                return [
                    'nosso_numero'    => (string) ($result['nossoNumero'] ?? $boleto['nosso_numero'] ?? ''),
                    'linha_digitavel' => (string) ($result['linhaDigitavel'] ?? ''),
                    'codigo_barras'   => (string) ($result['codigoBarras'] ?? ''),
                ] + $this->pixResult($result);
            } catch (ClientException $e) {
                $body = (string) $e->getResponse()->getBody();
                $code = $e->getResponse()->getStatusCode();

                if ($attempt === 0 && in_array($code, [401, 403], true)) {
                    $attempt++;
                    $this->clearStoredToken();
                    try {
                        $token = $this->fetchAndStoreToken();
                        continue;
                    } catch (BankingApiException $tokenError) {
                        $ms = (int) ((hrtime(true) - $start) / 1e6);
                        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $payload + ['auth_retry' => true], null, $tokenError->getHttpStatus(), $ms, false, $tokenError->getTechnicalMessage());
                        throw $tokenError;
                    }
                }

                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logPayload, null, $code, $ms, false, $body);
                throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $body, 'O Sicoob recusou o registro do boleto.', $e);
            } catch (ServerException $e) {
                $ms   = (int) ((hrtime(true) - $start) / 1e6);
                $code = $e->getResponse()->getStatusCode();
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logPayload, null, $code, $ms, false, $e->getMessage());
                throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária no Sicoob.', $e);
            } catch (TransferException $e) {
                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerBoleto', $boletoId, $logPayload, null, null, $ms, false, $e->getMessage());
                throw BankingApiException::fromBankError(self::LAYOUT, 'registerBoleto', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
            }
        }
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $payload  = [
            'numeroCliente' => $this->numeroCliente($account),
            'codigoModalidade' => $this->codigoModalidade($account),
            'numeroContratoCobranca' => $this->numeroContratoCobranca($account),
        ];

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);

        $start = hrtime(true);
        try {
            // v3: cancelamento via POST /boletos/{nossoNumero}/baixar (v2 usava DELETE)
            $client->post("boletos/{$nossoNumero}/baixar", [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id'     => $clientId,
                    'Content-Type'  => 'application/json',
                ],
                RequestOptions::JSON => $payload,
            ]);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero] + $payload, null, 200, $ms, true);
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero] + $payload, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $body, 'O Sicoob recusou o cancelamento do boleto.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero] + $payload, null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', $code, $e->getMessage(), 'Indisponibilidade temporária no Sicoob.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'cancelBoleto', null, ['nossoNumero' => $nossoNumero] + $payload, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'cancelBoleto', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $query = [
            'numeroCliente' => $this->numeroCliente($account),
            'codigoModalidade' => $this->codigoModalidade($account),
            'nossoNumero' => (int) ltrim($nossoNumero, '0'),
            'numeroContratoCobranca' => $this->numeroContratoCobranca($account),
        ];

        $start = hrtime(true);
        try {
            $token = $this->resolveToken();
        } catch (BankingApiException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $query, null, $e->getHttpStatus(), $ms, false, $e->getTechnicalMessage());
            throw $e;
        }

        $attempt = 0;
        while (true) {
            try {
                $response = $client->get('boletos', [
                    RequestOptions::HEADERS => [
                        'Authorization' => "Bearer {$token}",
                        'client_id'     => $clientId,
                    ],
                    RequestOptions::QUERY => $query,
                ]);

                $body   = json_decode((string) $response->getBody(), true);
                $result = $body['resultado'] ?? [];
                $ms     = (int) ((hrtime(true) - $start) / 1e6);
                $logQuery = $attempt > 0 ? $query + ['auth_retry' => true] : $query;
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $logQuery, (array) $result, $response->getStatusCode(), $ms, true);

                return $result;
            } catch (ClientException $e) {
                $body = (string) $e->getResponse()->getBody();
                $code = $e->getResponse()->getStatusCode();

                if ($attempt === 0 && in_array($code, [401, 403], true)) {
                    $attempt++;
                    $this->clearStoredToken();
                    try {
                        $token = $this->fetchAndStoreToken();
                        continue;
                    } catch (BankingApiException $tokenError) {
                        $ms = (int) ((hrtime(true) - $start) / 1e6);
                        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $query + ['auth_retry' => true], null, $tokenError->getHttpStatus(), $ms, false, $tokenError->getTechnicalMessage());
                        throw $tokenError;
                    }
                }

                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $query, null, $code, $ms, false, $body);
                throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', $code, $body, 'O Sicoob recusou a consulta do boleto.', $e);
            } catch (TransferException $e) {
                $ms = (int) ((hrtime(true) - $start) / 1e6);
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'queryBoletoStatus', null, $query, null, null, $ms, false, $e->getMessage());
                throw BankingApiException::fromBankError(self::LAYOUT, 'queryBoletoStatus', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
            }
        }
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        foreach (['codigoSituacao', 'codigoSituacaoBoleto'] as $key) {
            if (isset($bankResponse[$key]) && is_numeric($bankResponse[$key])) {
                $codigo = (int) $bankResponse[$key];
                $normalized = match ($codigo) {
                    4       => 'paid',
                    5       => 'cancelled',
                    1, 2, 3 => 'open',
                    default => null,
                };

                if ($normalized !== null) {
                    return $normalized;
                }
            }
        }

        $statusText = $this->firstStatusText($bankResponse);
        if ($statusText !== '') {
            return $this->parseStatusText($statusText);
        }

        foreach (($bankResponse['listaHistorico'] ?? []) as $history) {
            if (!is_array($history)) {
                continue;
            }
            $normalized = $this->parseStatusText((string) ($history['descricaoHistorico'] ?? ''));
            if ($normalized !== 'unknown') {
                return $normalized;
            }
        }

        return 'unknown';
    }

    /** @param array<string, mixed> $bankResponse */
    private function firstStatusText(array $bankResponse): string
    {
        foreach (['situacaoBoleto', 'descricaoSituacao', 'situacao', 'status'] as $key) {
            $value = trim((string) ($bankResponse[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function parseStatusText(string $raw): string
    {
        $text = $this->normalizeText($raw);

        if ($text === '') {
            return 'unknown';
        }

        if (str_contains($text, 'liquid') || str_contains($text, 'pago') || str_contains($text, 'pagamento')) {
            return 'paid';
        }

        if (str_contains($text, 'baixad') || str_contains($text, 'cancelad') || str_contains($text, 'excluid')) {
            return 'cancelled';
        }

        if (str_contains($text, 'aberto') || str_contains($text, 'registrad') || str_contains($text, 'entrada')) {
            return 'open';
        }

        return 'unknown';
    }

    private function normalizeText(string $raw): string
    {
        $text = mb_strtolower(trim($raw), 'UTF-8');
        return strtr($text, [
            'á' => 'a',
            'à' => 'a',
            'â' => 'a',
            'ã' => 'a',
            'ä' => 'a',
            'é' => 'e',
            'è' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'í' => 'i',
            'ì' => 'i',
            'î' => 'i',
            'ï' => 'i',
            'ó' => 'o',
            'ò' => 'o',
            'ô' => 'o',
            'õ' => 'o',
            'ö' => 'o',
            'ú' => 'u',
            'ù' => 'u',
            'û' => 'u',
            'ü' => 'u',
            'ç' => 'c',
        ]);
    }

    private function clearStoredToken(): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE bank_api_credentials
             SET access_token_enc = NULL, token_expires_at = NULL
             WHERE id = :id'
        )->execute(['id' => (int) $this->credentials['id']]);

        $this->credentials['access_token_enc'] = null;
        $this->credentials['token_expires_at'] = null;
    }

    private function tokenExceptionFromClientError(ClientException $e): BankingApiException
    {
        $status = $e->getResponse()->getStatusCode();
        $body = (string) $e->getResponse()->getBody();

        return BankingApiException::fromBankError(
            self::LAYOUT,
            'oauthToken',
            $status,
            $body,
            'Falha ao obter token OAuth2 Sicoob.',
            $e
        );
    }

    public function testConnection(): void
    {
        $this->resolveToken();
    }

    // --- Webhook management ---

    /**
     * Registra (ou atualiza) a URL de webhook para notificações de pagamento no Sicoob.
     *
     * O Sicoob enviará um POST para a URL informada com HMAC-SHA256 no header
     * X-Sicoob-Hmac-SHA256. Armazene a chave retornada em bank_api_credentials.webhook_secret_enc.
     *
     * Endpoint: POST /cobranca-bancaria/v3/notificacoes/webhook
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed> Resposta bruta do Sicoob (inclui hmacKey se gerado pelo banco)
     */
    public function registerWebhook(array $account, string $webhookUrl): array
    {
        $token     = $this->resolveToken();
        $client    = $this->buildHttpClient($account);
        $clientId  = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $payload   = ['webhookUrl' => $webhookUrl];

        $start = hrtime(true);
        try {
            $response = $client->post('notificacoes/webhook', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id'     => $clientId,
                    'Content-Type'  => 'application/json',
                ],
                RequestOptions::JSON => $payload,
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $body = is_array($body) ? $body : [];
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerWebhook', null,
                ['webhookUrl' => $webhookUrl], $body, $response->getStatusCode(), $ms, true);

            return $body;
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerWebhook', null,
                ['webhookUrl' => $webhookUrl], null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerWebhook', $code, $body, 'O Sicoob recusou o registro do webhook.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerWebhook', null,
                ['webhookUrl' => $webhookUrl], null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerWebhook', $code, $e->getMessage(), 'Indisponibilidade temporária no Sicoob.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'registerWebhook', null,
                ['webhookUrl' => $webhookUrl], null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'registerWebhook', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    /**
     * Consulta o webhook atualmente registrado no Sicoob para este client_id.
     *
     * Endpoint: GET /cobranca-bancaria/v3/notificacoes/webhook
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public function getWebhook(array $account): array
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);

        $start = hrtime(true);
        try {
            $response = $client->get('notificacoes/webhook', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id'     => $clientId,
                ],
            ]);

            $body = json_decode((string) $response->getBody(), true);
            return is_array($body) ? $body : [];
        } catch (ClientException $e) {
            $code = $e->getResponse()->getStatusCode();
            throw BankingApiException::fromBankError(self::LAYOUT, 'getWebhook', $code,
                (string) $e->getResponse()->getBody(), 'O Sicoob recusou a consulta do webhook.', $e);
        } catch (TransferException $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'getWebhook', 0,
                $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    /**
     * Remove o webhook registrado no Sicoob para este client_id.
     *
     * Endpoint: DELETE /cobranca-bancaria/v3/notificacoes/webhook
     *
     * @param array<string, mixed> $account
     */
    public function deleteWebhook(array $account): void
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);

        try {
            $client->delete('notificacoes/webhook', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id'     => $clientId,
                ],
            ]);
        } catch (ClientException $e) {
            $code = $e->getResponse()->getStatusCode();
            throw BankingApiException::fromBankError(self::LAYOUT, 'deleteWebhook', $code,
                (string) $e->getResponse()->getBody(), 'O Sicoob recusou a remoção do webhook.', $e);
        } catch (TransferException $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'deleteWebhook', 0,
                $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        $token    = $this->resolveToken();
        $client   = $this->buildHttpClient($account);
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $payload  = [
            'numeroCliente'         => $this->numeroCliente($account),
            'codigoModalidade'      => $this->codigoModalidade($account),
            'numeroContratoCobranca'=> $this->numeroContratoCobranca($account),
            'prorrogacaoVencimento' => ['dataVencimento' => $newDueDate],
        ];

        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);

        $start = hrtime(true);
        try {
            // 204 No Content on success
            $client->patch("boletos/{$nossoNumero}", [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id'     => $clientId,
                    'Content-Type'  => 'application/json',
                ],
                RequestOptions::JSON => $payload,
            ]);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero, 'newDueDate' => $newDueDate], null, 204, $ms, true);
        } catch (ClientException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $body, 'O Sicoob recusou a alteração de vencimento.', $e);
        } catch (ServerException $e) {
            $ms   = (int) ((hrtime(true) - $start) / 1e6);
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, $code, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', $code, $e->getMessage(), 'Indisponibilidade temporária no Sicoob.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'alterarVencimento', null,
                ['nossoNumero' => $nossoNumero], null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'alterarVencimento', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    /**
     * Solicita geração assíncrona do arquivo de movimentações Sicoob.
     *
     * tipoMovimento conforme documentação v3:
     * 1 Entrada, 2 Prorrogação, 3 A Vencer, 4 Vencido, 5 Liquidação, 6 Baixa.
     *
     * @param array<string, mixed> $account
     */
    public function requestMovements(array $account, int $tipoMovimento, string $dataInicial, string $dataFinal): int
    {
        $token     = $this->resolveToken();
        $client    = $this->buildHttpClient($account);
        $clientId  = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $payload   = [
            'numeroCliente' => $this->numeroCliente($account),
            'tipoMovimento' => $tipoMovimento,
            'dataInicial' => $dataInicial,
            'dataFinal' => $dataFinal,
        ];

        $start = hrtime(true);
        try {
            $response = $client->post('boletos/movimentacoes', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id' => $clientId,
                    'Content-Type' => 'application/json',
                ],
                RequestOptions::JSON => $payload,
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $body = is_array($body) ? $body : [];
            $codigo = (int) ($body['resultado']['codigoSolicitacao'] ?? $body['codigoSolicitacao'] ?? 0);
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'requestMovements', null, $payload, $body, $response->getStatusCode(), $ms, true);

            if ($codigo <= 0) {
                throw new RuntimeException('Sicoob não retornou codigoSolicitacao para movimentações.');
            }

            return $codigo;
        } catch (ClientException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'requestMovements', null, $payload, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'requestMovements', $code, $body, 'O Sicoob recusou a solicitação de movimentações.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'requestMovements', null, $payload, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'requestMovements', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    /**
     * Consulta uma solicitação de movimentações e retorna os IDs de arquivos prontos.
     *
     * @param array<string, mixed> $account
     * @return list<int>
     */
    public function listMovementFiles(array $account, int $codigoSolicitacao): array
    {
        $token     = $this->resolveToken();
        $client    = $this->buildHttpClient($account);
        $clientId  = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $query     = [
            'numeroCliente' => $this->numeroCliente($account),
            'codigoSolicitacao' => $codigoSolicitacao,
        ];

        $start = hrtime(true);
        try {
            $response = $client->get('boletos/movimentacoes', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id' => $clientId,
                ],
                RequestOptions::QUERY => $query,
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $body = is_array($body) ? $body : [];
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'listMovementFiles', null, $query, $body, $response->getStatusCode(), $ms, true);

            return $this->extractMovementFileIds($body);
        } catch (ClientException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            if ($this->movementStillProcessing($body)) {
                $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'listMovementFiles', null, $query, ['processing' => true], $code, $ms, true);
                return [];
            }
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'listMovementFiles', null, $query, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'listMovementFiles', $code, $body, 'O Sicoob recusou a consulta de movimentações.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'listMovementFiles', null, $query, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'listMovementFiles', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    /**
     * Baixa e decodifica um arquivo ZIP/base64 de movimentações.
     *
     * @param array<string, mixed> $account
     * @return list<array<string, mixed>>
     */
    public function downloadMovementItems(array $account, int $codigoSolicitacao, int $idArquivo): array
    {
        $token     = $this->resolveToken();
        $client    = $this->buildHttpClient($account);
        $clientId  = $this->credService->decrypt((string) $this->credentials['client_id_enc']);
        $tenantId  = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $query     = [
            'numeroCliente' => $this->numeroCliente($account),
            'codigoSolicitacao' => $codigoSolicitacao,
            'idArquivo' => $idArquivo,
        ];

        $start = hrtime(true);
        try {
            $response = $client->get('boletos/movimentacoes/download', [
                RequestOptions::HEADERS => [
                    'Authorization' => "Bearer {$token}",
                    'client_id' => $clientId,
                ],
                RequestOptions::QUERY => $query,
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $body = is_array($body) ? $body : [];
            $items = $this->decodeMovementArchive((string) ($body['resultado']['arquivo'] ?? $body['arquivo'] ?? ''));
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'downloadMovementItems', null, $query, ['items' => count($items)], $response->getStatusCode(), $ms, true);

            return $items;
        } catch (ClientException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $body = (string) $e->getResponse()->getBody();
            $code = $e->getResponse()->getStatusCode();
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'downloadMovementItems', null, $query, null, $code, $ms, false, $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'downloadMovementItems', $code, $body, 'O Sicoob recusou o download de movimentações.', $e);
        } catch (TransferException $e) {
            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'downloadMovementItems', null, $query, null, null, $ms, false, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'downloadMovementItems', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob.', $e);
        }
    }

    // --- internals ---

    private function authUrl(): string
    {
        if (($this->credentials['environment'] ?? 'production') !== 'sandbox') {
            return getenv('SICOOB_AUTH_URL') ?: self::AUTH_URL;
        }

        return getenv('SICOOB_AUTH_URL_SANDBOX') ?: self::AUTH_URL_SANDBOX;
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
        $isStatic  = ((string) ($this->credentials['token_type'] ?? 'oauth2')) === 'static';

        if ($tokenEnc !== null && $expiresAt !== null) {
            $expiresTs = strtotime((string) $expiresAt);
            if ($expiresTs !== false && $expiresTs > time() + self::TOKEN_TTL_BUFFER) {
                return $this->credService->decrypt((string) $tokenEnc);
            }
        }

        if ($isStatic) {
            throw BankingApiException::fromBankError(
                self::LAYOUT,
                'oauthToken',
                401,
                'Token estático Sicoob expirado ou não configurado.',
                'Token estático Sicoob expirado ou não configurado.'
            );
        }

        return $this->fetchAndStoreToken();
    }

    private function fetchAndStoreToken(): string
    {
        $clientId = $this->credService->decrypt((string) $this->credentials['client_id_enc']);

        $client = new Client($this->withCertificateOptions(['timeout' => 10]));

        try {
            // Sicoob não exige client_secret no fluxo OAuth2 — autenticação do client é feita
            // pelo certificado mTLS da requisição; só client_id + escopo vão no corpo do POST
            // (confirmado no Postman collection oficial e diretamente pelo banco).
            $response = $client->post($this->authUrl(), [
                RequestOptions::FORM_PARAMS => [
                    'grant_type' => 'client_credentials',
                    'client_id'  => $clientId,
                    'scope'      => $this->oauthScope(),
                ],
            ]);
        } catch (ClientException $e) {
            throw $this->tokenExceptionFromClientError($e);
        } catch (\Throwable $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 0, $e->getMessage(), 'Não foi possível autenticar no Sicoob.', $e);
        }

        $body      = json_decode((string) $response->getBody(), true);
        $token     = (string) ($body['access_token'] ?? '');
        $expiresIn = (int) ($body['expires_in'] ?? 300);

        if ($token === '') {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 502, 'Token OAuth2 Sicoob vazio na resposta.', 'Token OAuth2 Sicoob vazio na resposta.');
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

        // Update in-memory cache so subsequent calls in the same request don't re-fetch
        $this->credentials['access_token_enc'] = $tokenEnc;
        $this->credentials['token_expires_at'] = $expiresAt;

        return $token;
    }

    private function oauthScope(): string
    {
        $scope = trim((string) ($this->credentials['oauth_scope'] ?? ''));

        return $scope !== '' ? $scope : 'boletos_inclusao boletos_consulta boletos_alteracao';
    }

    private function buildHttpClient(array $account): Client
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

            if (is_file($certAbs) && is_file($keyAbs) && filesize($keyAbs) > 0) {
                $options[RequestOptions::CERT]    = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
                $options[RequestOptions::SSL_KEY] = $keyAbs;
            } elseif (is_file($certAbs)) {
                $options[RequestOptions::CERT] = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
            }
        }

        return $options;
    }

    /** @param array<string, mixed> $account @param array<string, mixed> $boleto @return array<string, mixed> */
    private function buildRegistrationPayload(array $account, array $boleto): array
    {
        $cnpj = Cnpj::normalize((string) ($boleto['cnpj'] ?? ''));
        $dueDate = (string) ($boleto['due_date'] ?? '');
        $finePercent = round((float) ($boleto['fine_percent'] ?? 0), 2);
        $monthlyInterest = round((float) ($boleto['monthly_interest_percent'] ?? 0), 4);

        $payload = [
            'numeroCliente' => $this->numeroCliente($account),
            'codigoModalidade' => $this->codigoModalidade($account),
            'numeroContaCorrente' => (int) preg_replace('/\D/', '', (string) ($account['account_number'] ?? '0') . (string) ($account['account_digit'] ?? '')),
            'codigoEspecieDocumento' => 'DM',
            'dataEmissao' => $dueDate !== '' && $dueDate < date('Y-m-d') ? $dueDate : date('Y-m-d'),
            'nossoNumero' => (int) ($boleto['nosso_numero'] ?? 0),
            'seuNumero' => mb_substr((string) ($boleto['protocol'] ?? ''), 0, 18),
            'identificacaoBoletoEmpresa' => mb_substr((string) ($boleto['protocol'] ?? ''), 0, 20),
            'identificacaoEmissaoBoleto' => 1,
            'identificacaoDistribuicaoBoleto' => 1,
            'valor' => round((float) ($boleto['amount_original'] ?? 0), 2),
            'dataVencimento' => $dueDate,
            'tipoDesconto' => 0,
            'numeroParcela' => max(1, min(99, (int) ($boleto['installment_number'] ?? 1))),
            'aceite' => false,
            'pagador' => [
                'numeroCpfCnpj' => $cnpj,
                'nome' => mb_substr((string) ($boleto['razao_social'] ?? ''), 0, 50),
                'endereco' => mb_substr(trim(((string) ($boleto['address'] ?? '')) . ' ' . ((string) ($boleto['number'] ?? ''))), 0, 50),
                'bairro' => mb_substr((string) ($boleto['district'] ?? ''), 0, 30),
                'cidade' => mb_substr((string) ($boleto['city_name'] ?? ''), 0, 30),
                'cep' => preg_replace('/\D/', '', (string) ($boleto['zip_code'] ?? '')),
                'uf' => (string) ($boleto['city_uf'] ?? ''),
                'email' => (string) ($boleto['email_1'] ?? ''),
            ],
            'gerarPdf' => false,
            'codigoCadastrarPIX' => !empty($account['bolepix_enabled']) ? 1 : 0,
            'numeroContratoCobranca' => $this->numeroContratoCobranca($account),
        ];

        if ($finePercent > 0 && $dueDate !== '') {
            $payload['tipoMulta'] = 2;
            $payload['dataMulta'] = $this->dateAfter($dueDate);
            $payload['valorMulta'] = $finePercent;
        } else {
            $payload['tipoMulta'] = 0;
        }

        if ($monthlyInterest > 0 && $dueDate !== '') {
            $payload['tipoJurosMora'] = 2;
            $payload['dataJurosMora'] = $this->dateAfter($dueDate);
            $payload['valorJurosMora'] = $monthlyInterest;
        } else {
            $payload['tipoJurosMora'] = 0;
        }

        return $payload;
    }

    /** @param array<string, mixed> $result @return array<string, mixed> */
    private function pixResult(array $result): array
    {
        $pix = is_array($result['pix'] ?? null) ? $result['pix'] : [];
        $qrCodeData = is_array($result['qrCode'] ?? null) ? $result['qrCode'] : (is_array($pix['qrCode'] ?? null) ? $pix['qrCode'] : []);
        $copyPaste = $this->pixScalar([
            $result['pixCopiaECola'] ?? null,
            $result['emv'] ?? null,
            $pix['pixCopiaECola'] ?? null,
            $pix['emv'] ?? null,
            $qrCodeData['emv'] ?? null,
            $result['qrCode'] ?? null,
            $pix['qrCode'] ?? null,
        ]);
        $qrCode = $this->pixScalar([
            $qrCodeData['imagem'] ?? null,
            $qrCodeData['imagemQRCode'] ?? null,
            $qrCodeData['url'] ?? null,
            $result['qrCode'] ?? null,
            $pix['qrCode'] ?? null,
            $copyPaste,
        ]);
        $txid = $this->pixScalar([$result['txid'] ?? null, $result['txId'] ?? null, $pix['txid'] ?? null, $qrCodeData['txid'] ?? null, $qrCodeData['txId'] ?? null]);
        $loc = is_array($result['loc'] ?? null) ? $result['loc'] : [];
        $location = $this->pixScalar([$result['idLocationPix'] ?? null, $result['location'] ?? null, $loc['id'] ?? null]);
        $rejection = trim((string) ($result['descricaoRejeicaoPix'] ?? ''));

        return [
            'pix_txid' => $txid,
            'pix_qr_code' => $qrCode,
            'pix_copy_paste' => $copyPaste,
            'pix_location_id' => $location,
            'pix_status' => $qrCode !== '' || $copyPaste !== '' || $txid !== '' ? 'active' : ($rejection !== '' ? 'error' : 'none'),
            'pix_error' => $rejection !== '' ? [
                'message' => 'Boleto registrado, mas o Sicoob recusou a geração do Pix.',
                'bank_error' => [
                    'provider' => self::LAYOUT,
                    'operation' => 'registerBoleto.pix',
                    'category' => 'validation',
                    'retryable' => false,
                    'action_hint' => $rejection,
                ],
            ] : null,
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

    private function numeroCliente(array $account): int
    {
        return (int) preg_replace('/\D/', '', (string) ($account['agreement_code'] ?? '0'));
    }

    private function numeroContratoCobranca(array $account): int
    {
        $contract = (int) preg_replace('/\D/', '', (string) ($account['sicoob_contract'] ?? ''));
        return $contract > 0 ? $contract : $this->numeroCliente($account);
    }

    private function codigoModalidade(array $account): int
    {
        $raw = preg_replace('/\D/', '', (string) ($account['wallet_variation'] ?? ''));
        $value = $raw !== '' ? (int) $raw : 0;

        return $value > 0 ? $value : 1;
    }

    private function dateAfter(string $date): string
    {
        $timestamp = strtotime($date . ' +1 day');

        return $timestamp !== false ? date('Y-m-d', $timestamp) : $date;
    }

    private function movementStillProcessing(string $body): bool
    {
        $decoded = json_decode($body, true);
        $messages = is_array($decoded) ? ($decoded['mensagens'] ?? []) : [];
        if (is_array($messages)) {
            foreach ($messages as $message) {
                if (!is_array($message)) {
                    continue;
                }
                if ((string) ($message['codigo'] ?? '') === '5002') {
                    return true;
                }
                $text = mb_strtolower((string) ($message['mensagem'] ?? ''), 'UTF-8');
                if (str_contains($text, 'em processamento')) {
                    return true;
                }
            }
        }

        return str_contains(mb_strtolower($body, 'UTF-8'), 'em processamento');
    }

    /** @param array<string, mixed> $body @return list<int> */
    private function extractMovementFileIds(array $body): array
    {
        $raw = $body['resultado']['idArquivos'] ?? $body['resultado']['arquivos'] ?? $body['idArquivos'] ?? [];
        if (is_numeric($raw)) {
            return [(int) $raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $item) {
            if (is_numeric($item)) {
                $ids[] = (int) $item;
            } elseif (is_array($item) && is_numeric($item['idArquivo'] ?? null)) {
                $ids[] = (int) $item['idArquivo'];
            }
        }

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /** @return list<array<string, mixed>> */
    private function decodeMovementArchive(string $base64Zip): array
    {
        $base64Zip = trim($base64Zip);
        if ($base64Zip === '') {
            return [];
        }

        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('Extensão ZipArchive não disponível para ler movimentações Sicoob.');
        }

        $binary = base64_decode($base64Zip, true);
        if ($binary === false) {
            throw new RuntimeException('Arquivo de movimentações Sicoob não está em base64 válido.');
        }

        $path = tempnam(sys_get_temp_dir(), 'sicoob_mov_');
        if ($path === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário para movimentações Sicoob.');
        }

        file_put_contents($path, $binary);

        $zip = new \ZipArchive();
        $opened = $zip->open($path);
        if ($opened !== true) {
            @unlink($path);
            throw new RuntimeException('Não foi possível abrir ZIP de movimentações Sicoob.');
        }

        $items = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $content = $zip->getFromIndex($i);
            if ($content === false || trim($content) === '') {
                continue;
            }

            $decoded = json_decode($content, true);
            if (is_array($decoded)) {
                $items = array_merge($items, $this->normalizeMovementDecoded($decoded));
            }
        }

        $zip->close();
        @unlink($path);

        return $items;
    }

    /** @param array<mixed> $decoded @return list<array<string, mixed>> */
    private function normalizeMovementDecoded(array $decoded): array
    {
        $rows = array_is_list($decoded) ? $decoded : ($decoded['resultado'] ?? $decoded['movimentacoes'] ?? []);
        if (!is_array($rows)) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $items[] = $row;
            }
        }

        return $items;
    }
}
