<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use DateTimeImmutable;
use DateTimeInterface;
use PDO;

final class CalendarService
{
    /** @var array<string, array<string, string>> */
    private static array $holidayCache = [];

    /** @var array<int, bool> */
    private static array $shiftDueDateCache = [];

    public function __construct(private ?PDO $pdo = null)
    {
    }

    public static function clearCache(): void
    {
        self::$holidayCache = [];
        self::$shiftDueDateCache = [];
    }

    public function isBusinessDay(DateTimeInterface $date, ?int $cityId, int $tenantId): bool
    {
        $day = DateTimeImmutable::createFromInterface($date);
        $weekday = (int) $day->format('N');

        if ($weekday >= 6) {
            return false;
        }

        return !$this->isHoliday($day, $cityId, $tenantId);
    }

    public function shiftsDueDateToBusinessDay(int $tenantId): bool
    {
        if (array_key_exists($tenantId, self::$shiftDueDateCache)) {
            return self::$shiftDueDateCache[$tenantId];
        }

        $statement = $this->connection()->prepare(
            'SELECT shift_due_date_to_business_day
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $enabled = (int) $statement->fetchColumn() === 1;
        self::$shiftDueDateCache[$tenantId] = $enabled;

        return $enabled;
    }

    public function saveShiftDueDateToBusinessDay(int $tenantId, bool $enabled): void
    {
        $this->connection()->prepare(
            'UPDATE tenants
             SET shift_due_date_to_business_day = :enabled
             WHERE id = :tenant_id'
        )->execute([
            'enabled' => $enabled ? 1 : 0,
            'tenant_id' => $tenantId,
        ]);

        unset(self::$shiftDueDateCache[$tenantId]);
    }

    public function getEffectiveDueDate(DateTimeInterface $date, ?int $cityId, int $tenantId): DateTimeImmutable
    {
        $original = DateTimeImmutable::createFromInterface($date);

        if (!$this->shiftsDueDateToBusinessDay($tenantId)) {
            return $original;
        }

        $effective = $original;
        $guard = 0;

        while (!$this->isBusinessDay($effective, $cityId, $tenantId) && $guard < 31) {
            $effective = $effective->modify('+1 day');
            $guard++;
        }

        if ($effective->format('Y-m-d') !== $original->format('Y-m-d')) {
            Logger::write('Vencimento prorrogado para próximo dia útil', 'INFO', [
                'tenant_id' => $tenantId,
                'city_id' => $cityId,
                'original_due_date' => $original->format('Y-m-d'),
                'effective_due_date' => $effective->format('Y-m-d'),
            ]);
        }

        return $effective;
    }

    private function isHoliday(DateTimeImmutable $date, ?int $cityId, int $tenantId): bool
    {
        $holidays = $this->holidaysFor((int) $date->format('Y'), $cityId, $tenantId);

        return isset($holidays[$date->format('Y-m-d')]);
    }

    /**
     * @return array<string, string>
     */
    private function holidaysFor(int $year, ?int $cityId, int $tenantId): array
    {
        $cacheKey = implode(':', [$tenantId, $cityId ?? 0, $year]);

        if (isset(self::$holidayCache[$cacheKey])) {
            return self::$holidayCache[$cacheKey];
        }

        $params = [
            'start_date' => sprintf('%d-01-01', $year),
            'end_date' => sprintf('%d-12-31', $year),
        ];

        $municipalClause = '';

        if ($cityId !== null && $cityId > 0) {
            $municipalClause = " OR (scope = 'municipal' AND tenant_id = :tenant_id AND city_id = :city_id)";
            $params['tenant_id'] = $tenantId;
            $params['city_id'] = $cityId;
        }

        $statement = $this->connection()->prepare(
            "SELECT holiday_date, name
             FROM holidays
             WHERE holiday_date BETWEEN :start_date AND :end_date
                AND ((scope = 'national' AND tenant_id IS NULL){$municipalClause})"
        );
        $statement->execute($params);

        $holidays = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $holiday) {
            $holidays[(string) $holiday['holiday_date']] = (string) $holiday['name'];
        }

        self::$holidayCache[$cacheKey] = $holidays;

        return $holidays;
    }

    private function connection(): PDO
    {
        return $this->pdo ?? Database::getInstance()->getConnection();
    }
}
