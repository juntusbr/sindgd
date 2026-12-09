<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\BoletoEmailRepository;

/**
 * Cruza filtros de boletos em aberto com elegibilidade de e-mail patronal (Institucional).
 */
final class MailingBoletoScopeService
{
    private const SCAN_LIMIT = 10000;

    /**
     * @param array<string, mixed> $filters
     * @return array<int, int>
     */
    public function companyIdsForEmailDelivery(int $tenantId, array $filters, string $delivery): array
    {
        if (!in_array($delivery, ['without_email', 'with_email'], true)) {
            return [];
        }

        $boletoFilters = [
            'exercise_year' => $this->openExerciseYear($filters),
            'contribution_type_id' => $this->openContributionTypeId($filters),
            'company_id' => (int) ($filters['company_id'] ?? 0),
            'accountant_id' => (int) ($filters['accountant_id'] ?? 0),
            'city_id' => (int) ($filters['city_id'] ?? 0),
            'bank_febraban' => '',
        ];

        $rows = (new BoletoEmailRepository())->batchCandidates($tenantId, $boletoFilters, self::SCAN_LIMIT);
        $settings = (new BoletoEmailRepository())->settings($tenantId);
        $recipientService = new BoletoEmailRecipientService();
        $companyIds = [];

        foreach ($rows as $row) {
            $sendable = $recipientService->recipients($row, $settings) !== [];
            $matches = $delivery === 'with_email' ? $sendable : !$sendable;
            if ($matches) {
                $companyIds[(int) ($row['company_id'] ?? 0)] = true;
            }
        }

        return array_values(array_filter(array_map('intval', array_keys($companyIds)), static fn (int $id): bool => $id > 0));
    }

    /** @param array<string, mixed> $filters */
    private function openExerciseYear(array $filters): int
    {
        $year = (int) ($filters['open_boleto_exercise_year'] ?? 0);

        return $year > 0 ? $year : (int) ($filters['exercise_year'] ?? 0);
    }

    /** @param array<string, mixed> $filters */
    private function openContributionTypeId(array $filters): int
    {
        $typeId = (int) ($filters['open_boleto_contribution_type_id'] ?? 0);

        return $typeId > 0 ? $typeId : (int) ($filters['contribution_type_id'] ?? 0);
    }
}