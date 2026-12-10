<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BoletoEmailRepository;

/**
 * Filtra contribuintes na geração de boletos/guias pela mesma elegibilidade de e-mail do envio patronal.
 */
final class BoletoGenerationEmailScopeService
{
    /**
     * @param array<int, array<string, mixed>> $companies
     * @return array<int, array<string, mixed>>
     */
    public function filterCompanies(int $tenantId, array $companies, string $delivery): array
    {
        if (!in_array($delivery, ['with_email', 'without_email'], true) || $companies === []) {
            return $companies;
        }

        $settings = (new BoletoEmailRepository())->settings($tenantId);
        $recipientService = new BoletoEmailRecipientService();

        return array_values(array_filter(
            $companies,
            static function (array $company) use ($delivery, $settings, $recipientService): bool {
                $sendable = $recipientService->recipients($company, $settings) !== [];

                return $delivery === 'with_email' ? $sendable : !$sendable;
            }
        ));
    }
}