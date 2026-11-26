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

final class BBStatementProvider implements BankStatementProvider
{
    public const LAYOUT = 'bb_extratos_v1';

    private const AUTH_URL = 'https://oauth.bb.com.br/oauth/token';
    private const AUTH_URL_SANDBOX = 'https://oauth.hm.bb.com.br/oauth/token';
    private const API_BASE = 'https://api-extratos.bb.com.br/extratos/v1/';
    private const API_BASE_SANDBOX = 'https://api.hm.bb.com.br/extratos/v1/';
    private const API_BASE_SANDBOX_MTLS = 'https://api-extratos.hm.bb.com.br/extratos/v1/';
    private const DEFAULT_SCOPE = 'extrato-info';

    /** @var array<string, mixed> */
    private array $credentials;
    private CredentialService $credentialService;
    private BankApiTokenCache $tokenCache;
    private ApiLogger $apiLogger;

    /** @param array<string, mixed> $credentials */
    public function __construct(array $credentials)
    {
        $this->credentials = (new ProviderCertificateResolver())
            ->applyPartnerFallback($credentials, BankProviderRegistry::PROVIDER_BB_API);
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
        $tenantId = (int) ($account['tenant_id'] ?? 0);
        $accountId = (int) ($account['id'] ?? 0);
        $token = $this->resolveToken();
        $client = $this->buildHttpClient();
        $queryBase = [
            'gw-dev-app-key' => $this->resolveAppKey(),
            'dataInicioSolicitacao' => $this->bbDate($dateFrom),
            'dataFimSolicitacao' => $this->bbDate($dateTo),
            'quantidadeRegistroPaginaSolicitacao' => 200,
        ];
        $headers = ['Authorization' => "Bearer {$token}", 'Content-Type' => 'application/json'];
        $sandboxHeader = trim((string) getenv('BB_EXTRATO_SANDBOX_MCI_TESTE'));
        if ($sandboxHeader === '') {
            $sandboxHeader = $this->sandboxMciHeader(
                (string) ($account['branch_code'] ?? ''),
                (string) ($account['account_number'] ?? '')
            );
        }
        if (($this->credentials['environment'] ?? 'production') === 'sandbox' && $sandboxHeader !== '') {
            $headers['x-br-com-bb-ipa-mciteste'] = $sandboxHeader;
        }

        $entries = [];
        $rawPages = [];
        $page = 1;
        $lastStatus = null;
        $start = hrtime(true);

        try {
            do {
                $query = $queryBase + ['numeroPaginaSolicitacao' => $page];
                $response = $client->get(
                    sprintf(
                        'conta-corrente/agencia/%s/conta/%s',
                        $this->numericNoLeadingZeros((string) ($account['branch_code'] ?? '')),
                        $this->numericNoLeadingZeros((string) ($account['account_number'] ?? ''))
                    ),
                    [RequestOptions::HEADERS => $headers, RequestOptions::QUERY => $query]
                );
                $lastStatus = $response->getStatusCode();
                $body = json_decode((string) $response->getBody(), true);
                $body = is_array($body) ? $body : [];
                $rawPages[] = $body;

                foreach (($body['listaLancamento'] ?? []) as $entry) {
                    if (is_array($entry)) {
                        $entries[] = $this->normalizeEntry($entry);
                    }
                }

                $next = (int) ($body['numeroPaginaProximo'] ?? 0);
                $page = $next > 0 ? $next : 0;
            } while ($page > 0);

            $ms = (int) ((hrtime(true) - $start) / 1e6);
            $requestLog = $queryBase + ['agencia' => $account['branch_code'] ?? '', 'conta' => $account['account_number'] ?? ''];
            $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'fetchStatement', null, $requestLog, ['pages' => count($rawPages), 'entries' => count($entries)], $lastStatus, $ms, true);

            return [
                'balances' => $this->balances($entries),
                'entries' => $entries,
                'raw' => ['pages' => $rawPages],
            ];
        } catch (ClientException $e) {
            $statusCode = $e->getResponse()->getStatusCode();
            $body = trim((string) $e->getResponse()->getBody());
            $message = $body !== ''
                ? $body
                : ($statusCode === 404
                    ? 'Conta/período sem lançamentos ou massa de homologação indisponível.'
                    : 'BB Extratos erro ao consultar extrato.');
            $this->logFailure($tenantId, $accountId, $queryBase, $start, $statusCode, $message);
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', $statusCode, $message, 'BB Extratos recusou a consulta de extrato.', $e);
        } catch (ServerException $e) {
            $this->logFailure($tenantId, $accountId, $queryBase, $start, $e->getResponse()->getStatusCode(), $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', $e->getResponse()->getStatusCode(), $e->getMessage(), 'BB Extratos está temporariamente indisponível.', $e);
        } catch (TransferException $e) {
            $this->logFailure($tenantId, $accountId, $queryBase, $start, null, $e->getMessage());
            throw BankingApiException::fromBankError(self::LAYOUT, 'fetchStatement', 0, $e->getMessage(), 'Não foi possível conectar ao BB Extratos.', $e);
        }
    }

    private function sandboxMciHeader(string $branch, string $account): string
    {
        if (($this->credentials['environment'] ?? 'production') !== 'sandbox') {
            return '';
        }

        $key = $this->numericNoLeadingZeros($branch) . '/' . $this->numericNoLeadingZeros($account);
        $documentedMass = [
            '551/5087' => '26968930',
            '1505/1348' => '178961031',
            '452/123873' => '704950857',
        ];

        return $documentedMass[$key] ?? '';
    }

    /** @return array<string, mixed> */
    private function normalizeEntry(array $entry): array
    {
        $signal = strtoupper((string) ($entry['indicadorSinalLancamento'] ?? ''));
        $amount = round((float) ($entry['valorLancamento'] ?? 0), 2);

        return [
            'transaction_id' => $this->entryId($entry),
            'posted_at' => $this->parseBbDate($entry['dataLancamento'] ?? null),
            'movement_at' => $this->parseBbDate($entry['dataMovimento'] ?? null),
            'description' => trim((string) ($entry['textoDescricaoHistorico'] ?? '')),
            'document_number' => (string) ($entry['numeroDocumento'] ?? ''),
            'direction' => $signal === 'C' ? 'credit' : ($signal === 'D' ? 'debit' : 'unknown'),
            'raw_type' => (string) ($entry['indicadorTipoLancamento'] ?? ''),
            'amount' => $amount,
            'counterparty_document' => (string) ($entry['numeroCpfCnpjContrapartida'] ?? ''),
            'complement' => trim((string) ($entry['textoInformacaoComplementar'] ?? '')),
            'payload' => $entry,
        ];
    }

    /** @param array<string, mixed> $entry */
    private function entryId(array $entry): string
    {
        $parts = [
            $entry['dataLancamento'] ?? '',
            $entry['dataMovimento'] ?? '',
            $entry['numeroDocumento'] ?? '',
            $entry['indicadorSinalLancamento'] ?? '',
            $entry['valorLancamento'] ?? '',
            $entry['textoDescricaoHistorico'] ?? '',
        ];

        return 'bb_' . hash('sha256', implode('|', array_map(static fn (mixed $value): string => (string) $value, $parts)));
    }

    private function resolveToken(): string
    {
        $scope = $this->statementScope();
        $credentialId = (int) ($this->credentials['id'] ?? 0);
        $cached = $this->tokenCache->get($credentialId, 'extrato', $scope);
        if ($cached !== null) {
            return $cached;
        }

        $clientId = $this->credentialService->decrypt((string) $this->credentials['client_id_enc']);
        $clientSecret = $this->credentialService->decrypt((string) $this->credentials['client_secret_enc']);
        $basicAuth = base64_encode("{$clientId}:{$clientSecret}");

        try {
            $response = (new Client($this->withCertificateOptions(['timeout' => 10])))->post($this->authUrl(), [
                RequestOptions::HEADERS => [
                    'Authorization' => "Basic {$basicAuth}",
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                RequestOptions::FORM_PARAMS => [
                    'grant_type' => 'client_credentials',
                    'scope' => $scope,
                ],
            ]);
        } catch (ClientException $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', $e->getResponse()->getStatusCode(), (string) $e->getResponse()->getBody(), 'Falha ao obter token OAuth2 BB Extratos.', $e);
        } catch (\Throwable $e) {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 0, $e->getMessage(), 'Falha ao obter token OAuth2 BB Extratos.', $e);
        }

        $body = json_decode((string) $response->getBody(), true);
        $token = (string) ($body['access_token'] ?? '');
        $expiresIn = (int) ($body['expires_in'] ?? 300);

        if ($token === '') {
            throw BankingApiException::fromBankError(self::LAYOUT, 'oauthToken', 502, 'Token OAuth2 BB Extratos vazio na resposta.', 'Token OAuth2 BB Extratos vazio na resposta.');
        }

        $this->tokenCache->put($credentialId, 'extrato', $scope, $token, $expiresIn);

        return $token;
    }

    private function statementScope(): string
    {
        $scope = trim((string) ($this->credentials['statement_oauth_scope'] ?? ''));

        return $scope !== '' ? $scope : self::DEFAULT_SCOPE;
    }

    private function resolveAppKey(): string
    {
        $enc = (string) ($this->credentials['app_key_enc'] ?? '');
        return $enc !== ''
            ? $this->credentialService->decrypt($enc)
            : $this->credentialService->decrypt((string) $this->credentials['client_id_enc']);
    }

    private function authUrl(): string
    {
        $url = ($this->credentials['environment'] ?? 'production') === 'sandbox'
            ? self::AUTH_URL_SANDBOX : self::AUTH_URL;

        if (($this->credentials['environment'] ?? 'production') === 'sandbox') {
            $url .= '?' . http_build_query(['gw-dev-app-key' => $this->resolveAppKey()]);
        }

        return $url;
    }

    private function buildHttpClient(): Client
    {
        return new Client($this->withCertificateOptions([
            'base_uri' => $this->apiBase(),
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
            if (is_file($certAbs) && is_file($keyAbs)) {
                $options[RequestOptions::CERT] = $certPassword !== '' ? [$certAbs, $certPassword] : $certAbs;
                $options[RequestOptions::SSL_KEY] = $keyAbs;
            }
        }

        return $options;
    }

    private function apiBase(): string
    {
        if (($this->credentials['environment'] ?? 'production') !== 'sandbox') {
            return self::API_BASE;
        }

        return trim((string) ($this->credentials['certificate_path'] ?? '')) !== ''
            ? self::API_BASE_SANDBOX_MTLS
            : self::API_BASE_SANDBOX;
    }

    private function bbDate(string $date): int
    {
        $timestamp = strtotime($date);
        return $timestamp !== false ? (int) date('dmY', $timestamp) : 0;
    }

    private function parseBbDate(mixed $value): ?string
    {
        $raw = preg_replace('/\D/', '', (string) $value);
        if ($raw === null || $raw === '' || (int) $raw === 0) {
            return null;
        }
        $raw = str_pad($raw, 8, '0', STR_PAD_LEFT);
        $day = substr($raw, 0, 2);
        $month = substr($raw, 2, 2);
        $year = substr($raw, 4, 4);

        return checkdate((int) $month, (int) $day, (int) $year) ? "{$year}-{$month}-{$day}" : null;
    }

    private function numericNoLeadingZeros(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';
        return (string) ((int) $digits);
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function balances(array $entries): array
    {
        $credit = 0.0;
        $debit = 0.0;
        foreach ($entries as $entry) {
            if (($entry['direction'] ?? '') === 'credit') {
                $credit += (float) ($entry['amount'] ?? 0);
            } elseif (($entry['direction'] ?? '') === 'debit') {
                $debit += (float) ($entry['amount'] ?? 0);
            }
        }

        return [
            'saldo_atual' => null,
            'saldo_anterior' => null,
            'saldo_bloqueado' => null,
            'total_credit' => round($credit, 2),
            'total_debit' => round($debit, 2),
        ];
    }

    /** @param array<string, mixed> $request */
    private function logFailure(int $tenantId, int $accountId, array $request, int $start, ?int $status, string $error): void
    {
        $ms = (int) ((hrtime(true) - $start) / 1e6);
        $this->apiLogger->log($tenantId, $accountId, self::LAYOUT, 'fetchStatement', null, $request, null, $status, $ms, false, $error);
    }
}
