<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Core\Session;
use App\Repositories\PublicBoletoPortalRepository;
use App\Services\AntiBotService;
use App\Services\PrivacyNoticeService;
use App\Services\BoletoPublicTokenService;
use App\Support\Cnpj;
use PDO;
use RuntimeException;

final class PublicController extends Controller
{
    private ?PublicBoletoPortalRepository $boletoPortalRepository = null;

    public function privacy(array $params = []): void
    {
        header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        $slug = $this->privacySlug($params);
        $tenant = $slug !== '' ? $this->tenantBySlug($slug) : null;

        if ($tenant === null) {
            http_response_code(404);
            $this->render('public/privacy_not_found.php', [
                'title' => 'Aviso de privacidade não encontrado',
                'slug' => $slug,
            ], 'public.php');
            return;
        }

        $contactEmail = (string) (($tenant['contribution_email'] ?? '') ?: ($tenant['email'] ?? ''));
        $privacyUrl = $this->privacyUrl((string) $tenant['subdominio']);
        $privacyNotice = new PrivacyNoticeService();
        $notice = $privacyNotice->noticeForTenant($tenant);

        $this->render('public/privacy.php', [
            'title' => 'Privacidade e LGPD',
            'tenant' => $tenant,
            'contactEmail' => $contactEmail,
            'privacyUrl' => $privacyUrl,
            'noticeTitle' => (string) ($notice['title'] ?? $privacyNotice->defaultTitle()),
            'noticeBodyHtml' => $privacyNotice->renderBody(
                (string) ($notice['body_html'] ?? $privacyNotice->defaultBodyHtml()),
                $tenant,
                $contactEmail,
                $privacyUrl
            ),
            'noticeSource' => (string) ($notice['source'] ?? 'default'),
            'documentLabel' => $privacyNotice->formatDocument((string) ($tenant['cnpj'] ?? '')),
        ], 'public.php');
    }

    public function boletoPortal(array $params = []): void
    {
        $slug = $this->portalSlug($params);
        $tenant = $slug !== '' ? $this->boletoPortalRepository()->tenantBySlug($slug) : null;

        if ($tenant === null) {
            http_response_code(404);
            $this->render('public/privacy_not_found.php', [
                'title' => 'Portal não encontrado',
                'slug' => $slug,
            ], 'public.php');
            return;
        }

        Session::start();
        $settings = $this->boletoPortalRepository()->settings((int) $tenant['id']);
        $antiBot = (new AntiBotService())->portalChallengeConfig(
            (string) ($settings['anti_bot_provider'] ?? 'global'),
            isset($settings['anti_bot_provider_id']) ? (int) $settings['anti_bot_provider_id'] : null
        );
        $captcha = (string) ($antiBot['provider'] ?? '') === AntiBotService::PROVIDER_SIMPLE
            ? $this->newCaptcha()
            : ['question' => ''];
        $contactEmail = (string) (($tenant['contribution_email'] ?? '') ?: ($tenant['email'] ?? ''));
        $privacyUrl = (int) ($settings['privacy_link_enabled'] ?? 0) === 1
            ? $this->privacyUrl((string) ($tenant['subdominio'] ?? ''))
            : '';

        $currentExerciseYear = $settings['current_exercise_year'] ?? null;
        $exerciseYearLocked = is_int($currentExerciseYear);

        $this->render('public/boleto_portal.php', [
            'title' => 'Portal do Contribuinte',
            'tenant' => $tenant,
            'settings' => $settings,
            'contactEmail' => $contactEmail,
            'captcha' => $captcha,
            'antiBot' => $antiBot,
            'privacyUrl' => $privacyUrl,
            'exerciseYearLocked' => $exerciseYearLocked,
            'exerciseYears' => $exerciseYearLocked
                ? [$currentExerciseYear]
                : $this->boletoPortalRepository()->availableExerciseYears((int) $tenant['id']),
        ], 'public.php');
    }

    public function boletoPortalSearch(): void
    {
        Session::start();

        $payload = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $slug = $this->portalSlug(['subdominio' => $payload['tenant'] ?? '']);
        $tenant = $slug !== '' ? $this->boletoPortalRepository()->tenantBySlug($slug) : null;

        if ($tenant === null) {
            $this->publicPortalResponse(404, 'Portal não encontrado.', 0, null, '', '');
            return;
        }

        $tenantId = (int) $tenant['id'];
        $settings = $this->boletoPortalRepository()->settings($tenantId);
        $document = Cnpj::normalize((string) ($payload['cnpj'] ?? ''));
        $documentHash = $document !== '' ? $this->publicHash($document) : null;
        $documentMasked = $document !== '' ? $this->maskDocument($document) : null;
        $ipHash = $this->publicHash((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));

        if ((int) $settings['enabled'] !== 1) {
            $this->publicPortalResponse(403, 'Portal de boletos indisponível para este sindicato.', $tenantId, $documentHash, $documentMasked, $ipHash);
            return;
        }

        if (!Cnpj::validate($document)) {
            $this->publicPortalResponse(422, 'Informe um CNPJ válido para consultar.', $tenantId, $documentHash, $documentMasked, $ipHash);
            return;
        }

        $antiBot = (new AntiBotService())->portalChallengeConfig(
            (string) ($settings['anti_bot_provider'] ?? (((int) $settings['captcha_enabled'] === 1) ? 'global' : 'none')),
            isset($settings['anti_bot_provider_id']) ? (int) $settings['anti_bot_provider_id'] : null
        );
        $antiBotProvider = (string) ($antiBot['provider'] ?? AntiBotService::PROVIDER_SIMPLE);
        if ($antiBotProvider === AntiBotService::PROVIDER_SIMPLE) {
            if (!$this->validCaptcha((string) ($payload['captcha'] ?? ''))) {
                $this->publicPortalResponse(400, 'Confirme o desafio de segurança antes de consultar.', $tenantId, $documentHash, $documentMasked, $ipHash);
                return;
            }
        } elseif (in_array($antiBotProvider, [AntiBotService::PROVIDER_RECAPTCHA, AntiBotService::PROVIDER_TURNSTILE], true)) {
            $validation = (new AntiBotService())->validateExternal(
                $antiBotProvider,
                (string) ($payload['anti_bot_token'] ?? ''),
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                isset($antiBot['provider_id']) && $antiBot['provider_id'] !== null ? (int) $antiBot['provider_id'] : null
            );
            if (!$validation['valid']) {
                $this->publicPortalResponse(400, $validation['message'], $tenantId, $documentHash, $documentMasked, $ipHash);
                return;
            }
        }

        if ($this->boletoPortalRepository()->countRecentRequests($tenantId, $ipHash, $documentHash) >= 10) {
            $this->publicPortalResponse(429, 'Muitas consultas em sequência. Aguarde um instante e tente novamente.', $tenantId, $documentHash, $documentMasked, $ipHash);
            return;
        }

        $companyResult = $this->boletoPortalRepository()->findCompanyByDocument($tenantId, $document);
        if ($companyResult['status'] !== 'found') {
            $statusCode = $companyResult['status'] === 'duplicate' ? 409 : 404;
            $this->publicPortalResponse(
                $statusCode,
                $companyResult['message'],
                $tenantId,
                $documentHash,
                $documentMasked,
                $ipHash,
                $statusCode === 404 ? $document : null
            );
            return;
        }

        $publishedTypeIds = $this->boletoPortalRepository()->publishedTypeIds($tenantId);
        $configuredExerciseYear = $settings['current_exercise_year'] ?? null;
        $exerciseYear = is_int($configuredExerciseYear)
            ? $configuredExerciseYear
            : $this->normalizeExerciseYear($payload['exercise_year'] ?? null);
        $rows = $this->boletoPortalRepository()->boletosForCompany(
            $tenantId,
            (int) ($companyResult['company']['id'] ?? 0),
            $publishedTypeIds,
            $exerciseYear
        );

        $boletos = [];
        $guias = [];
        foreach ($rows as $row) {
            $item = $this->publicBoletoItem($tenantId, $row);
            if ((string) ($row['bank_registration_method'] ?? '') === 'caixa_sitcs') {
                $guias[] = $item;
            } else {
                $boletos[] = $item;
            }
        }

        $resultCount = count($boletos) + count($guias);
        $this->boletoPortalRepository()->logAccess($tenantId, $ipHash, $documentHash, $documentMasked, 200, 'Consulta pública realizada.', $resultCount);

        Router::json([
            'success' => true,
            'data' => [
                'company' => [
                    'name' => (string) ($companyResult['company']['razao_social'] ?? ''),
                    'document' => $this->maskDocument((string) ($companyResult['company']['cnpj'] ?? '')),
                    'city' => trim((string) ($companyResult['company']['city_name'] ?? '') . '/' . (string) ($companyResult['company']['city_uf'] ?? ''), '/'),
                    'accountant' => (string) ($companyResult['company']['accountant_name'] ?? ''),
                ],
                'boletos' => $boletos,
                'guias' => $guias,
                'available_tabs' => [
                    'boletos' => $boletos !== [],
                    'guias' => $guias !== [],
                ],
            ],
            'message' => $resultCount > 0
                ? 'Cobranças encontradas.'
                : 'Nenhuma cobrança pública encontrada para os filtros informados.',
        ]);
    }

    /** @param array<string, mixed> $params */
    private function privacySlug(array $params): string
    {
        $slug = trim((string) ($params['subdominio'] ?? ($_GET['tenant'] ?? '')));
        $slug = strtolower($slug);

        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $slug) ? $slug : '';
    }

    /** @return array<string, mixed>|null */
    private function tenantBySlug(string $slug): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, nome_fantasia, cnpj, codigo_sindical, logo, logo_report,
                    subdominio, email, contribution_email, address, address_number,
                    address_complement, district, city, state, zip_code, phone, site
               FROM tenants
              WHERE subdominio = :subdominio
                AND status = 1
              LIMIT 1'
        );
        $statement->execute(['subdominio' => $slug]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function privacyUrl(string $slug): string
    {
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $path = '/privacidade/?tenant=' . rawurlencode($slug);

        return ($baseUrl !== '' ? $baseUrl : '') . $path;
    }

    private function boletoPortalRepository(): PublicBoletoPortalRepository
    {
        return $this->boletoPortalRepository ??= new PublicBoletoPortalRepository();
    }

    /** @param array<string, mixed> $params */
    private function portalSlug(array $params): string
    {
        $slug = trim((string) ($params['subdominio'] ?? ($_GET['tenant'] ?? '')));
        $slug = strtolower($slug);

        return preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $slug) ? $slug : '';
    }

    /** @return array{question:string} */
    private function newCaptcha(): array
    {
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $_SESSION['public_boleto_captcha_answer'] = $a + $b;

        return [
            'question' => "{$a} + {$b}",
        ];
    }

    private function validCaptcha(string $answer): bool
    {
        $expected = (int) ($_SESSION['public_boleto_captcha_answer'] ?? -1);

        return $expected >= 0 && (int) trim($answer) === $expected;
    }

    private function normalizeExerciseYear(mixed $value): ?int
    {
        $year = (int) $value;

        return $year >= 2000 && $year <= 2100 ? $year : null;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function publicBoletoItem(int $tenantId, array $row): array
    {
        $status = (string) ($row['status'] ?? '');
        $actionUrl = '';

        if (in_array($status, ['open', 'partial'], true)) {
            $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, (int) $row['id']);
            $actionUrl = $this->baseUrl() . '/boleto/?token=' . rawurlencode($token);
        }

        return [
            'protocol' => (string) ($row['protocol'] ?? ''),
            'type' => (string) ($row['contribution_type_description'] ?? ''),
            'exercise_year' => (int) ($row['exercise_year'] ?? 0),
            'due_date' => (string) ($row['due_date'] ?? ''),
            'amount_original' => (float) ($row['amount_original'] ?? 0),
            'amount_paid' => (float) ($row['amount_paid'] ?? 0),
            'total_due_amount' => (float) ($row['total_due_amount'] ?? $row['amount_original'] ?? 0),
            'paid_at' => (string) ($row['paid_at'] ?? ''),
            'status' => $status,
            'status_label' => $this->publicStatusLabel($status),
            'second_copy_url' => $actionUrl,
        ];
    }

    private function publicStatusLabel(string $status): string
    {
        return match ($status) {
            'open' => 'Em aberto',
            'partial' => 'Parcial',
            'paid' => 'Pago',
            default => 'Indisponível',
        };
    }

    private function publicPortalResponse(
        int $statusCode,
        string $message,
        int $tenantId,
        ?string $documentHash,
        ?string $documentMasked,
        string $ipHash,
        ?string $documentNormalized = null
    ): void
    {
        if ($tenantId > 0 && $ipHash !== '') {
            try {
                $this->boletoPortalRepository()->logAccess(
                    $tenantId,
                    $ipHash,
                    $documentHash,
                    $documentMasked,
                    $statusCode,
                    $message,
                    0,
                    $documentNormalized
                );
            } catch (\Throwable $exception) {
                Logger::write('Falha ao registrar log do portal público de boletos', 'WARN', [
                    'tenant_id' => $tenantId,
                    'status' => $statusCode,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        Router::json([
            'success' => false,
            'data' => [],
            'message' => $message,
        ], $statusCode);
    }

    private function publicHash(string $value): string
    {
        $secret = (string) (getenv('APP_KEY') ?: getenv('APP_SECRET') ?: getenv('APP_ENCRYPTION_KEY'));

        if ($secret === '') {
            throw new RuntimeException('Nenhuma chave de aplicação configurada (APP_KEY/APP_SECRET/APP_ENCRYPTION_KEY).');
        }

        return hash_hmac('sha256', $value, $secret);
    }

    private function maskDocument(string $document): string
    {
        $clean = Cnpj::normalize($document);
        if (strlen($clean) < 14) {
            return '***';
        }

        return substr($clean, 0, 2) . '.***.***/****-' . substr($clean, -2);
    }

    private function baseUrl(): string
    {
        return rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
    }
}
