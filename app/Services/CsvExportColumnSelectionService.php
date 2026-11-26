<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CsvExportPresetRepository;

final class CsvExportColumnSelectionService
{
    /**
     * @param list<string> $headers
     * @param list<list<mixed>> $rows
     * @param array<string, mixed> $query
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public function apply(int $tenantId, string $type, array $headers, array $rows, array $query): array
    {
        $columns = $this->requestedColumns($tenantId, $type, $query);
        if ($columns === []) {
            return [$headers, $rows];
        }

        $indexes = [];
        foreach ($headers as $index => $header) {
            if (in_array($header, $columns, true)) {
                $indexes[] = $index;
            }
        }
        if ($indexes === []) {
            return [$headers, $rows];
        }

        $filteredHeaders = array_map(static fn (int $index): string => $headers[$index], $indexes);
        $filteredRows = array_map(
            static fn (array $row): array => array_map(static fn (int $index): mixed => $row[$index] ?? '', $indexes),
            $rows
        );

        return [$filteredHeaders, $filteredRows];
    }

    /** @param array<string, mixed> $query @return list<string> */
    private function requestedColumns(int $tenantId, string $type, array $query): array
    {
        $presetId = (int) ($query['preset_id'] ?? 0);
        if ($presetId > 0) {
            return (new CsvExportPresetRepository())->columnsForPreset($tenantId, $presetId, $type);
        }

        $raw = $query['columns'] ?? [];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $raw
        )));
    }
}
