<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Repositories\ShzAntiBotSettingsRepository;

final class AntiBotService
{
    public const PROVIDER_GLOBAL = 'global';
    public const PROVIDER_NONE = 'none';
    public const PROVIDER_SIMPLE = 'simple';
    public const PROVIDER_RECAPTCHA = 'recaptcha';
    public const PROVIDER_TURNSTILE = 'turnstile';

    public function __construct(private ?ShzAntiBotSettingsRepository $repository = null)
    {
        $this->repository ??= new ShzAntiBotSettingsRepository();
    }

    /** @return array<string, mixed> */
    public function portalChallengeConfig(string $tenantProvider, ?int $tenantProviderId = null): array
    {
        $configured = $tenantProviderId !== null && $tenantProviderId > 0
            ? $this->repository->findProvider($tenantProviderId, true)
            : null;

        if ($configured !== null && (int) ($configured['status'] ?? 0) === 1) {
            return $this->externalConfig($configured);
        }

        $global = $this->repository->settings(true);
        $provider = $this->effectiveProvider($tenantProvider, $global);

        if (in_array($provider, [self::PROVIDER_RECAPTCHA, self::PROVIDER_TURNSTILE], true)) {
            return $this->externalConfig($global);
        }

        return [
            'provider' => $provider,
            'site_key' => '',
            'fallback' => false,
            'message' => '',
        ];
    }

    /** @return array{valid:bool,message:string} */
    public function validateExternal(string $provider, string $token, string $remoteIp = '', ?int $providerId = null): array
    {
        if (!in_array($provider, [self::PROVIDER_RECAPTCHA, self::PROVIDER_TURNSTILE], true)) {
            return ['valid' => true, 'message' => 'Proteção não externa.'];
        }

        $settings = $providerId !== null && $providerId > 0
            ? ($this->repository->findProvider($providerId, true) ?? $this->repository->settings(true))
            : $this->repository->settings(true);
        $secret = trim((string) ($settings['secret_key'] ?? ''));
        if ($secret === '' || trim($token) === '') {
            return ['valid' => false, 'message' => 'Confirme o desafio de segurança antes de consultar.'];
        }

        try {
            if ($provider === self::PROVIDER_RECAPTCHA) {
                return $this->validateRecaptchaEnterprise($settings, $token, $remoteIp);
            }

            $response = $this->postForm('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $remoteIp,
            ], static fn (?string $value): bool => $value !== null && $value !== ''));

            $decoded = json_decode($response, true);
            if (!is_array($decoded) || empty($decoded['success'])) {
                return ['valid' => false, 'message' => 'Não foi possível validar o desafio de segurança.'];
            }

            $hostname = trim((string) ($decoded['hostname'] ?? ''));
            $allowed = array_map('strtolower', $settings['allowed_hostnames'] ?? []);
            if ($hostname !== '' && $allowed !== [] && !in_array(strtolower($hostname), $allowed, true)) {
                Logger::write('Anti-bot hostname mismatch', 'WARN', [
                    'provider' => $provider,
                    'hostname' => $hostname,
                ]);
                return ['valid' => false, 'message' => 'Desafio de segurança inválido para este domínio.'];
            }

            return ['valid' => true, 'message' => 'Desafio validado.'];
        } catch (\Throwable $exception) {
            Logger::write('Anti-bot validation failed', 'WARN', [
                'provider' => $provider,
                'error' => $exception->getMessage(),
            ]);

            return (string) ($settings['fail_mode'] ?? 'fail_closed') === 'fail_open'
                ? ['valid' => true, 'message' => 'Validação anti-bot indisponível; fail-open aplicado.']
                : ['valid' => false, 'message' => 'Serviço de segurança indisponível. Tente novamente em instantes.'];
        }
    }

    /** @param array<string, mixed> $settings @return array{valid:bool,message:string} */
    private function validateRecaptchaEnterprise(array $settings, string $token, string $remoteIp = ''): array
    {
        $providerSettings = is_array($settings['settings'] ?? null) ? $settings['settings'] : [];
        $projectId = trim((string) ($providerSettings['project_id'] ?? ''));
        $siteKey = trim((string) ($settings['site_key'] ?? ''));
        $credentialMode = (string) ($providerSettings['credential_mode'] ?? 'service_account_json');
        $expectedAction = trim((string) ($providerSettings['expected_action'] ?? 'public_boleto_search'));
        $minScore = (float) ($providerSettings['min_score'] ?? 0.5);

        if ($projectId === '' || $siteKey === '') {
            return ['valid' => false, 'message' => 'reCAPTCHA Enterprise não configurado corretamente.'];
        }

        $assessmentUrl = 'https://recaptchaenterprise.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/assessments';
        $headers = ['Content-Type: application/json; charset=utf-8'];

        if ($credentialMode === 'api_key') {
            $apiKey = trim((string) ($settings['secret_key'] ?? ''));
            if ($apiKey === '') {
                return ['valid' => false, 'message' => 'Chave de API do reCAPTCHA Enterprise não configurada.'];
            }
            $assessmentUrl .= '?key=' . rawurlencode($apiKey);
        } else {
            $accessToken = $this->googleAccessTokenFromServiceAccount((string) ($settings['secret_key'] ?? ''));
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }

        $event = array_filter([
            'token' => $token,
            'siteKey' => $siteKey,
            'expectedAction' => $expectedAction,
            'userAgent' => (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'userIpAddress' => $remoteIp,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        $response = $this->postJson($assessmentUrl, ['event' => $event], $headers);
        $decoded = json_decode($response, true);
        if (!is_array($decoded)) {
            return ['valid' => false, 'message' => 'Resposta inválida do reCAPTCHA Enterprise.'];
        }

        $tokenProperties = is_array($decoded['tokenProperties'] ?? null) ? $decoded['tokenProperties'] : [];
        if (empty($tokenProperties['valid'])) {
            return ['valid' => false, 'message' => 'Desafio de segurança inválido ou expirado.'];
        }

        $action = (string) ($tokenProperties['action'] ?? '');
        if ($expectedAction !== '' && $action !== '' && $action !== $expectedAction) {
            Logger::write('reCAPTCHA Enterprise action mismatch', 'WARN', [
                'expected_action' => $expectedAction,
                'action' => $action,
            ]);
            return ['valid' => false, 'message' => 'Desafio de segurança inválido para esta ação.'];
        }

        $hostname = trim((string) ($tokenProperties['hostname'] ?? ''));
        $allowed = array_map('strtolower', $settings['allowed_hostnames'] ?? []);
        if ($hostname !== '' && $allowed !== [] && !in_array(strtolower($hostname), $allowed, true)) {
            Logger::write('reCAPTCHA Enterprise hostname mismatch', 'WARN', [
                'hostname' => $hostname,
            ]);
            return ['valid' => false, 'message' => 'Desafio de segurança inválido para este domínio.'];
        }

        $riskAnalysis = is_array($decoded['riskAnalysis'] ?? null) ? $decoded['riskAnalysis'] : [];
        $score = isset($riskAnalysis['score']) ? (float) $riskAnalysis['score'] : 1.0;
        if ($score < $minScore) {
            Logger::write('reCAPTCHA Enterprise low score', 'WARN', [
                'score' => $score,
                'min_score' => $minScore,
                'reasons' => $riskAnalysis['reasons'] ?? [],
            ]);
            return ['valid' => false, 'message' => 'Não foi possível validar a consulta automaticamente. Tente novamente.'];
        }

        return ['valid' => true, 'message' => 'Desafio validado.'];
    }

    /** @param array<string, mixed> $settings @return array<string, mixed> */
    private function externalConfig(array $settings): array
    {
        $provider = (string) ($settings['provider'] ?? '');
        $siteKey = trim((string) ($settings['site_key'] ?? ''));
        $secret = trim((string) ($settings['secret_key'] ?? ''));
        $surfaceEnabled = in_array('public_boleto_portal', $settings['enabled_surfaces'] ?? [], true);

        if ($siteKey === '' || $secret === '' || !$surfaceEnabled) {
            return [
                'provider' => self::PROVIDER_SIMPLE,
                'provider_id' => null,
                'site_key' => '',
                'fallback' => true,
                'message' => 'Proteção externa não configurada. Usando captcha simples.',
            ];
        }

        return [
            'provider' => $provider,
            'provider_id' => isset($settings['id']) ? (int) $settings['id'] : ((isset($settings['default_provider_id']) && $settings['default_provider_id'] !== null) ? (int) $settings['default_provider_id'] : null),
            'site_key' => $siteKey,
            'fallback' => false,
            'message' => '',
        ];
    }

    /** @param array<string, mixed> $global */
    private function effectiveProvider(string $tenantProvider, array $global): string
    {
        if (in_array($tenantProvider, [self::PROVIDER_NONE, self::PROVIDER_SIMPLE, self::PROVIDER_RECAPTCHA, self::PROVIDER_TURNSTILE], true)) {
            return $tenantProvider;
        }

        $provider = (string) (($global['provider'] ?? '') ?: self::PROVIDER_SIMPLE);

        return in_array($provider, [self::PROVIDER_NONE, self::PROVIDER_SIMPLE, self::PROVIDER_RECAPTCHA, self::PROVIDER_TURNSTILE], true)
            ? $provider
            : self::PROVIDER_SIMPLE;
    }

    /** @param array<string, string> $fields */
    private function postForm(string $url, array $fields): string
    {
        $body = http_build_query($fields);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new \RuntimeException('Não foi possível iniciar cURL.');
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            ]);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if (!is_string($response) || $response === '' || $status >= 500) {
                throw new \RuntimeException($error !== '' ? $error : 'Resposta externa inválida.');
            }

            return $response;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $body,
                'timeout' => 8,
            ],
        ]);

        $response = file_get_contents($url, false, $context);
        if (!is_string($response) || $response === '') {
            throw new \RuntimeException('Resposta externa inválida.');
        }

        return $response;
    }

    /** @param array<string, mixed> $payload @param list<string> $headers */
    private function postJson(string $url, array $payload, array $headers): string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if (!is_string($body)) {
            throw new \RuntimeException('Payload JSON inválido.');
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new \RuntimeException('Não foi possível iniciar cURL.');
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => $headers,
            ]);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if (!is_string($response) || $response === '' || $status >= 500) {
                throw new \RuntimeException($error !== '' ? $error : 'Resposta externa inválida.');
            }

            return $response;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers) . "\r\n",
                'content' => $body,
                'timeout' => 8,
            ],
        ]);

        $response = file_get_contents($url, false, $context);
        if (!is_string($response) || $response === '') {
            throw new \RuntimeException('Resposta externa inválida.');
        }

        return $response;
    }

    private function googleAccessTokenFromServiceAccount(string $serviceAccountJson): string
    {
        $credentials = json_decode($serviceAccountJson, true);
        if (!is_array($credentials)) {
            throw new \RuntimeException('Credencial JSON da conta de serviço inválida.');
        }

        $clientEmail = trim((string) ($credentials['client_email'] ?? ''));
        $privateKey = (string) ($credentials['private_key'] ?? '');
        $tokenUri = trim((string) ($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token'));
        if ($clientEmail === '' || $privateKey === '') {
            throw new \RuntimeException('Conta de serviço sem client_email ou private_key.');
        }

        $now = time();
        $assertion = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']) ?: '{}')
            . '.'
            . $this->base64UrlEncode(json_encode([
                'iss' => $clientEmail,
                'scope' => 'https://www.googleapis.com/auth/cloud-platform',
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ]) ?: '{}');

        $signature = '';
        $ok = openssl_sign($assertion, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new \RuntimeException('Falha ao assinar JWT da conta de serviço.');
        }

        $response = $this->postForm($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion . '.' . $this->base64UrlEncode($signature),
        ]);
        $decoded = json_decode($response, true);
        $accessToken = is_array($decoded) ? trim((string) ($decoded['access_token'] ?? '')) : '';
        if ($accessToken === '') {
            throw new \RuntimeException('Google não retornou access_token para a conta de serviço.');
        }

        return $accessToken;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
