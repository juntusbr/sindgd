<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankStatementProvider;
use App\Security\CredentialService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\RequestOptions;

final class SicoobStatementProvider implements BankStatementProvider
{
    public const LAYOUT = 'sicoob_conta_corrente_v4';

    private const AUTH_URL = 'https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token';
    private const AUTH_URL_SANDBOX = 'https://auth.hm.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token';
    private const API_BASE = 'https://api.sicoob.com.br/conta-corrente/v4/';
    private const API_BASE_SANDBOX = 'https://sandbox.sicoob.com.br/sicoob/sandbox/conta-corrente/v4/';
    private const DEFAULT_SCOPE = 'cco_consulta';

    /** @var array<string, mixed> */
    private array $credentials;
    private CredentialService $credentialService;
    private BankApiTokenCache $tokenCache;
    private ApiLogger $apiLogger;

    /** @param array<string, mixed> $credentials */
    public function __construct(array $credentials)
    {
        $this->credentials = (new ProviderCertificateResolver())
            ->applyPartnerFallback($credentials, BankProviderRegistry::PROVIDER_SICOOB_API);
        $this->credentialService = new CredentialService();
        $this->tokenCache = new BankApiTokenCache($this->credentialService);
        $this->apiLogger = new ApiLogger();
    }

    public function layout(): string
    {
        return self::LAYOUT;
    }

    public function fetchStatement(array $account, string $dateFrom, string $dateTo): array
    {
        $fromTs = strtotime($dateFrom);
        $toTs = strtotime($dateTo);
        if ($fromTs === false || $toTs === false) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', 422, 'Período inválido para extrato Sicoob.', 'Período inválido para extrato Sicoob.');
        }

        $tenantId = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $token = $this->resolveToken();
        $clientId = $this->credentialService->decrypt((string) $this->credentials['client_id_enc']);
        $query = [
            'diaInicial' => (int) date('j', $fromTs),
            'diaFinal' => (int) date('j', $toTs),
            'agruparCNAB' => 'true',
            'numeroContaCorrente' => (int) preg_replace('/\D/', '', (string) ($account['account_number'] ?? '0')),
        ];

        $start = hrtime(true);
        try {
            $response = $this->buildHttpClient()->get(
                sprintf('extrato/%d/%d', (int) date('n', $fromTs), (int) date('Y', $fromTs)),
                [
                    RequestOptions::HEADERS => [
                        'Authorization' => "Bearer {$token}",
                        'client_id' => $clientId,
                    ],
                    RequestOptions::QUERY => $query,
                ]
            );

            $body = json_decode((string) $response->getBody(), true);
            $body = is_array($body) ? $body : [];
            $entries = [];
            foreach (($body['transacoes'] ?? []) as $entry) {
                if (is_array($entry)) {
                    $entries[] = $this->normalizeEntry($entry);
                }
            }

            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'fetchStatement', null, $query, ['entries' => count($entries)], $response->getStatusCode(), $ms, true);

            return [
                'balances' => [
                    'saldo_atual' => $this->money($body['saldoAtual'] ?? null),
                    'saldo_anterior' => $this->money($body['saldoAnterior'] ?? null),
                    'saldo_bloqueado' => $this->money($body['saldoBloqueado'] ?? null),
                    'total_credit' => $this->sum($entries, 'credit'),
                    'total_debit' => $this->sum($entries, 'debit'),
                ],
                'entries' => $entries,
                'raw' => $body,
            ];
        } catch (ClientException $e) {
            $body = (string) $e->getResponse()->getBody();
            $this->logFailure($tenantId, $accountId, $query, $start, $e->getResponse()->getStatusCode(), $body);
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', $e->getResponse()->getStatusCode(), $body, 'Sicoob recusou a consulta de extrato.', $e);
        } catch (ServerException $e) {
            $this->logFailure($tenantId, $accountId, $query, $start, $e->getResponse()->getStatusCode(), $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', $e->getResponse()->getStatusCode(), $e->getMessage(), 'Sicoob Extrato está temporariamente indisponível.', $e);
        } catch (TransferException $e) {
            $this->logFailure($tenantId, $accountId, $query, $start, null, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', 0, $e->getMessage(), 'Não foi possível conectar ao Sicoob Extrato.', $e);
        }
    }

    /** @return array<string, mixed> */
    private function normalizeEntry(array $entry): array
    {
        $type = strtolower((string) ($entry['tipo'] ?? ''));
        $direction = str_contains($type, 'cr') || str_contains($type, 'cred')
            ? 'credit'
            : (str_contains($type, 'd') || str_contains($type, 'deb') ? 'debit' : 'unknown');

        return [
            'transaction_id' => $this->entryId($entry),
            'posted_at' => $this->parseDate($entry['data'] ?? null),
            'movement_at' => $this->parseDate($entry['dataLote'] ?? null),
            'description' => trim((string) ($entry['descricao'] ?? '')),
            'document_number' => (string) ($entry['numeroDocumento'] ?? ''),
            'direction' => $direction,
            'raw_type' => (string) ($entry['tipo'] ?? ''),
            'amount' => $this->money($entry['valor'] ?? 0.0) ?? 0.0,
            'counterparty_document' => (string) ($entry['cpfCnpj'] ?? ''),
            'complement' => trim((string) ($entry['descInfComplementar'] ?? '')),
            'payload' => $entry,
        ];
    }

    /** @param array<string, mixed> $entry */
    private function entryId(array $entry): string
    {
        $id = trim((string) ($entry['transactionId'] ?? ''));
        if ($id !== '') {
            return $id;
        }

        $parts = [
            $entry['data'] ?? '',
            $entry['dataLote'] ?? '',
            $entry['numeroDocumento'] ?? '',
            $entry['tipo'] ?? '',
            $entry['valor'] ?? '',
            $entry['descricao'] ?? '',
        ];

        return 'sicoob_' . hash('sha256', implode('|', array_map(static fn (mixed $value): string => (string) $value, $parts)));
    }

    private function resolveToken(): string
    {
        $expiresAt = $this->credentials['token_expires_at'] ?? null;
        $tokenEnc = $this->credentials['access_token_enc'] ?? null;
        $isStatic = ((string) ($this->credentials['token_type'] ?? 'oauth2')) === 'static';
        if ($isStatic && $tokenEnc !== null && $expiresAt !== null) {
            $expiresTs = strtotime((string) $expiresAt);
            if ($expiresTs !== false && $expiresTs > time() + 60) {
                return $this->credentialService->decrypt((string) $tokenEnc);
            }

            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 401, 'Token estático Sicoob expirado ou não configurado para extrato.', 'Token estático Sicoob expirado ou não configurado para extrato.');
        }

        $scope = $this->statementScope();
        $credentialId = (int) ($this->credentials['id'] ?? 0);
        $cached = $this->tokenCache->get($credentialId, 'extrato', $scope);
        if ($cached !== null) {
            return $cached;
        }

        $clientId = $this->credentialService->decrypt((string) $this->credentials['client_id_enc']);

        try {
            // Sicoob não exige client_secret no fluxo OAuth2 — autenticação do client é feita
            // pelo certificado mTLS da requisição (confirmado no Postman collection oficial da
            // API Conta Corrente e diretamente pelo banco).
            $response = (new Client($this->withCertificateOptions(['timeout' => 10])))->post($this->authUrl(), [
                RequestOptions::FORM_PARAMS => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'scope' => $scope,
                ],
            ]);
        } catch (\Throwable $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 0, $e->getMessage(), 'Falha ao obter token OAuth2 Sicoob Extrato.', $e);
        }

        $body = json_decode((string) $response->getBody(), true);
        $token = (string) ($body['access_token'] ?? '');
        $expiresIn = (int) ($body['expires_in'] ?? 300);
        if ($token === '') {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 502, 'Token OAuth2 Sicoob Extrato vazio na resposta.', 'Token OAuth2 Sicoob Extrato vazio na resposta.');
        }

        $this->tokenCache->put($credentialId, 'extrato', $scope, $token, $expiresIn);

        return $token;
    }

    private function statementScope(): string
    {
        $scope = trim((string) ($this->credentials['statement_oauth_scope'] ?? ''));

        return $scope !== '' ? $scope : self::DEFAULT_SCOPE;
    }

    private function authUrl(): string
    {
        if (($this->credentials['environment'] ?? 'production') !== 'sandbox') {
            return getenv('SICOOB_AUTH_URL') ?: self::AUTH_URL;
        }

        return getenv('SICOOB_AUTH_URL_SANDBOX') ?: self::AUTH_URL_SANDBOX;
    }

    private function buildHttpClient(): Client
    {
        return new Client($this->withCertificateOptions([
            'base_uri' => ($this->credentials['environment'] ?? 'production') === 'sandbox' ? self::API_BASE_SANDBOX : self::API_BASE,
            'timeout' => 30,
        ]));
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function withCertificateOptions(array $options): array
    {
        $certPath = (string) ($this->credentials['certificate_path'] ?? '');
        if ($certPath !== '') {
            $basePath = dirname(__DIR__, 2) . '/storage/';
            $certAbs = $basePath . $certPath;
            $keyAbs = dirname($certAbs) . '/key.pem';
            $certPasswordEnc = (string) ($this->credentials['certificate_password_enc'] ?? '');
            $certPassword = $certPasswordEnc !== '' ? $this->credentialService->decrypt($certPasswordEnc) : '';
            if (is_file($certAbs) && is_file($keyAbs) && filesize($keyAbs) > 0) {
                $options[RequestOptions::CERT] = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
                $options[RequestOptions::SSL_KEY] = $keyAbs;
            } elseif (is_file($certAbs)) {
                $options[RequestOptions::CERT] = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
            }
        }

        return $options;
    }

    private function parseDate(mixed $value): ?string
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        $timestamp = strtotime($raw);
        return $timestamp !== false ? date('Y-m-d', $timestamp) : null;
    }

    private function money(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        $normalized = trim((string) $value);
        $normalized = preg_replace('/[^\d,\.\-]/', '', $normalized) ?? '';
        if ($normalized === '') {
            return null;
        }

        if (str_contains($normalized, ',') && str_contains($normalized, '.')) {
            $normalized = str_replace('.', '', $normalized);
            $normalized = str_replace(',', '.', $normalized);
        } elseif (str_contains($normalized, ',')) {
            $normalized = str_replace(',', '.', $normalized);
        }

        return is_numeric($normalized) ? round((float) $normalized, 2) : null;
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function sum(array $entries, string $direction): float
    {
        $total = 0.0;
        foreach ($entries as $entry) {
            if (($entry['direction'] ?? '') === $direction) {
                $total += (float) ($entry['amount'] ?? 0);
            }
        }

        return round($total, 2);
    }

    /** @param array<string, mixed> $request */
    private function logFailure(int $tenantId, int $accountId, array $request, int $start, ?int $status, string $error): void
    {
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'fetchStatement', null, $request, null, $status, $ms, false, $error);
    }
}
