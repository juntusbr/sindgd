<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Cruzamento de faixas CCT. O teto aberto é NULL e o sentinela é o mesmo de CalculationService.
 * 0 não é teto aberto.
 */
final class ContributionRateOverlapService
{
    public const OPEN_END = 999999999999.99;

    private const OPEN_END_CENTS = 99999999999999;

    /**
     * @param array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    public function findActiveOverlaps(PDO $pdo, int $tenantId, array $data, int $ignoreId = 0): array
    {
        $end = $data['range_end'] ?? null;
        $companySizeId = $data['company_size_id'] ?? null;
        if ($companySizeId === '') {
            $companySizeId = null;
        }

        $statement = $pdo->prepare(
            'SELECT contribution_rates.id,
                    contribution_rates.range_start,
                    contribution_rates.range_end,
                    contribution_rates.contribution_type_id,
                    contribution_types.description AS contribution_type_description,
                    contribution_rates.exercise_year,
                    contribution_rates.version,
                    contribution_rates.company_size_id,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    contribution_rates.status
             FROM contribution_rates
             INNER JOIN contribution_types ON contribution_types.id = contribution_rates.contribution_type_id
                AND contribution_types.tenant_id = contribution_rates.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :contribution_type_id
                AND contribution_rates.exercise_year = :exercise_year
                AND contribution_rates.version = :version
                AND contribution_rates.status = 1
                AND contribution_rates.id <> :ignore_id
                AND (contribution_rates.company_size_id <=> :company_size_id)
                AND contribution_rates.range_start <= :new_end
                AND COALESCE(contribution_rates.range_end, 999999999999.99) >= :new_start
             ORDER BY contribution_rates.range_start ASC, contribution_rates.id ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => (int) ($data['contribution_type_id'] ?? 0),
            'exercise_year' => (int) ($data['exercise_year'] ?? 0),
            'version' => (int) ($data['version'] ?? 0),
            'ignore_id' => $ignoreId,
            'company_size_id' => $companySizeId,
            'new_start' => $data['range_start'] ?? 0,
            'new_end' => ($end === null || $end === '') ? self::OPEN_END : $end,
        ]);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = $this->present($row);
        }

        return $rows;
    }

    /**
     * Irmãs já conhecidas (cópia em memória). Não olha status: a coorte já veio filtrada.
     *
     * @param array<string, mixed> $candidate
     * @param list<array<string, mixed>> $siblings
     * @return list<array<string, mixed>>
     */
    public function overlapsAmong(array $candidate, array $siblings): array
    {
        $hits = [];
        foreach ($siblings as $sibling) {
            if (!$this->sameSizeId($candidate['company_size_id'] ?? null, $sibling['company_size_id'] ?? null)) {
                continue;
            }
            if (!$this->intervalsOverlap(
                $candidate['range_start'] ?? 0,
                $candidate['range_end'] ?? null,
                $sibling['range_start'] ?? 0,
                $sibling['range_end'] ?? null
            )) {
                continue;
            }
            $hits[] = $this->present($sibling);
        }

        return $hits;
    }

    public function intervalsOverlap(mixed $startA, mixed $endA, mixed $startB, mixed $endB): bool
    {
        $aEnd = $this->toCentsOrOpen($endA);
        $bEnd = $this->toCentsOrOpen($endB);

        return $this->toCents($startA) <= $bEnd && $this->toCents($startB) <= $aEnd;
    }

    public function startsAfterEnd(mixed $start, mixed $end): bool
    {
        if ($end === null || $end === '') {
            return false;
        }

        return $this->toCents($start) > $this->toCents($end);
    }

    /**
     * @param array<string, mixed> $left
     * @param array<string, mixed> $right
     */
    public function sameOverlapKey(array $left, array $right): bool
    {
        return (int) ($left['contribution_type_id'] ?? 0) === (int) ($right['contribution_type_id'] ?? 0)
            && (int) ($left['exercise_year'] ?? 0) === (int) ($right['exercise_year'] ?? 0)
            && (int) ($left['version'] ?? 0) === (int) ($right['version'] ?? 0)
            && $this->sameSizeId($left['company_size_id'] ?? null, $right['company_size_id'] ?? null);
    }

    /**
     * @param list<array<string, mixed>> $overlaps
     */
    public function message(array $overlaps, mixed $newStart, mixed $newEnd): string
    {
        $incoming = $this->formatInterval($newStart, $newEnd);
        $parts = [];
        foreach ($overlaps as $row) {
            $presented = $this->present($row);
            $who = $presented['id'] > 0 ? 'linha ' . $presented['id'] : 'outra linha deste arquivo';
            $porte = $this->porteLabel($presented);
            if ($porte !== '') {
                $who .= ', porte ' . $porte;
            }
            if ($presented['contribution_type_description'] !== '') {
                $who .= ', ' . $presented['contribution_type_description'];
            }
            if ($presented['exercise_year'] > 0) {
                $who .= ', exercício ' . $presented['exercise_year'];
            }
            $parts[] = sprintf(
                'A faixa %s (%s) cruza %s.',
                $this->formatInterval($presented['range_start'], $presented['range_end']),
                $who,
                $incoming
            );
        }

        return implode(' ', $parts);
    }

    /**
     * @param list<array<string, mixed>> $overlaps
     */
    public function boundaryWarning(array $overlaps): string
    {
        $parts = [];
        foreach ($overlaps as $row) {
            $presented = $this->present($row);
            $porte = $this->porteLabel($presented);
            $extra = $porte !== '' ? ', porte ' . $porte : '';
            $who = $presented['id'] > 0 ? 'linha ' . $presented['id'] : 'outra linha deste arquivo';
            $parts[] = sprintf(
                '%s (%s%s)',
                $this->formatInterval($presented['range_start'], $presented['range_end']),
                $who,
                $extra
            );
        }

        return 'A fronteira desta faixa continua cruzada com ' . implode('; ', $parts) . '.';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function present(array $row): array
    {
        $sizeId = $row['company_size_id'] ?? null;
        if ($sizeId === '') {
            $sizeId = null;
        }
        $end = $row['range_end'] ?? null;
        if ($end === '') {
            $end = null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'range_start' => $row['range_start'] ?? 0,
            'range_end' => $end,
            'contribution_type_id' => (int) ($row['contribution_type_id'] ?? 0),
            'contribution_type_description' => (string) ($row['contribution_type_description'] ?? ''),
            'exercise_year' => (int) ($row['exercise_year'] ?? 0),
            'version' => (int) ($row['version'] ?? 0),
            'company_size_id' => $sizeId === null ? null : (int) $sizeId,
            'company_size_acronym' => isset($row['company_size_acronym']) && $row['company_size_acronym'] !== ''
                ? (string) $row['company_size_acronym']
                : null,
            'company_size_name' => isset($row['company_size_name']) && $row['company_size_name'] !== ''
                ? (string) $row['company_size_name']
                : null,
            'status' => (int) ($row['status'] ?? 1),
        ];
    }

    public function formatInterval(mixed $start, mixed $end): string
    {
        $endLabel = ($end === null || $end === '')
            ? 'sem teto'
            : number_format((float) $end, 2, ',', '.');

        return number_format((float) $start, 2, ',', '.') . ' – ' . $endLabel;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function porteLabel(array $row): string
    {
        if (($row['company_size_id'] ?? null) === null) {
            return '';
        }
        $acronym = trim((string) ($row['company_size_acronym'] ?? ''));
        if ($acronym !== '') {
            return $acronym;
        }
        $name = trim((string) ($row['company_size_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        return '#' . (int) $row['company_size_id'];
    }

    private function sameSizeId(mixed $left, mixed $right): bool
    {
        $normalize = static function (mixed $value): ?int {
            if ($value === null || $value === '') {
                return null;
            }

            return (int) $value;
        };

        return $normalize($left) === $normalize($right);
    }

    private function toCents(mixed $value): int
    {
        return (int) round(((float) $value) * 100);
    }

    private function toCentsOrOpen(mixed $value): int
    {
        if ($value === null || $value === '') {
            return self::OPEN_END_CENTS;
        }

        return $this->toCents($value);
    }
}
