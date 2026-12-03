<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Divide boletos do escritório em pacotes (até 100) para links agrupados.
 */
final class BoletoEmailBundleShipmentPlanner
{
    public const BOLETOS_PER_BUNDLE = BoletoPublicBundleTokenService::MAX_BOLETOS_PER_BUNDLE;

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, array{part:int,total_parts:int,boleto_ids:array<int,int>}>
     */
    public function plan(array $boletoIds): array
    {
        $boletoIds = array_values(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));
        if ($boletoIds === []) {
            return [];
        }

        $chunks = array_chunk($boletoIds, self::BOLETOS_PER_BUNDLE);
        $totalParts = count($chunks);
        $shipments = [];

        foreach ($chunks as $index => $ids) {
            $shipments[] = [
                'part' => $index + 1,
                'total_parts' => $totalParts,
                'boleto_ids' => $ids,
            ];
        }

        return $shipments;
    }

    /**
     * @param array<int, int> $boletoIds
     */
    public function estimateEmailCount(array $boletoIds): int
    {
        $count = count(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));

        return $count > 0 ? (int) ceil($count / self::BOLETOS_PER_BUNDLE) : 0;
    }
}