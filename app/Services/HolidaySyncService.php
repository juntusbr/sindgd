<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;
use Throwable;

final class HolidaySyncService
{
    public function __construct(private ?PDO $pdo = null)
    {
    }

    /**
     * @return array{success: bool, imported: int, message: string}
     */
    public function syncNational(int $year): array
    {
        if ($year < 2000 || $year > 2100) {
            return ['success' => false, 'imported' => 0, 'message' => 'Ano inválido para sincronização.'];
        }

        $url = sprintf('https://brasilapi.com.br/api/feriados/v1/%d', $year);

        try {
            $items = $this->fetchJson($url);
            $imported = 0;

            foreach ($items as $item) {
                $date = (string) ($item['date'] ?? $item['data'] ?? '');
                $name = trim((string) ($item['name'] ?? $item['nome'] ?? ''));

                if (!$this->validDate($date) || $name === '') {
                    continue;
                }

                $this->persistHoliday(null, null, $name, $date, 'national', 'brasilapi');
                $imported++;
            }

            CalendarService::clearCache();
            Logger::write('Feriados nacionais sincronizados', 'INFO', ['year' => $year, 'imported' => $imported]);

            return ['success' => true, 'imported' => $imported, 'message' => 'Feriados nacionais sincronizados.'];
        } catch (Throwable $exception) {
            Logger::write('Falha ao sincronizar feriados nacionais', 'ERROR', [
                'year' => $year,
                'error' => $exception->getMessage(),
            ]);

            return ['success' => false, 'imported' => 0, 'message' => 'Não foi possível sincronizar feriados nacionais.'];
        }
    }

    /**
     * @return array{success: bool, imported: int, message: string}
     */
    public function syncMunicipal(int $year, int $tenantId, int $cityId): array
    {
        $urlTemplate = trim((string) getenv('HOLIDAY_MUNICIPAL_API_URL'));

        if ($urlTemplate === '') {
            return ['success' => false, 'imported' => 0, 'message' => 'Provider municipal não configurado.'];
        }

        $city = $this->city($tenantId, $cityId);

        if ($city === null || empty($city['code_ibge'])) {
            return ['success' => false, 'imported' => 0, 'message' => 'Cidade sem código IBGE para consulta municipal.'];
        }

        $url = strtr($urlTemplate, [
            '{year}' => (string) $year,
            '{ibge}' => (string) $city['code_ibge'],
            '{city_id}' => (string) $cityId,
            '{tenant_id}' => (string) $tenantId,
        ]);

        try {
            $items = $this->fetchJson($url);
            $imported = 0;

            foreach ($items as $item) {
                $date = (string) ($item['date'] ?? $item['data'] ?? '');
                $name = trim((string) ($item['name'] ?? $item['nome'] ?? ''));

                if (!$this->validDate($date) || $name === '') {
                    continue;
                }

                $this->persistHoliday($tenantId, $cityId, $name, $date, 'municipal', 'municipal_api');
                $imported++;
            }

            CalendarService::clearCache();
            Logger::write('Feriados municipais sincronizados', 'INFO', [
                'year' => $year,
                'tenant_id' => $tenantId,
                'city_id' => $cityId,
                'imported' => $imported,
            ]);

            return ['success' => true, 'imported' => $imported, 'message' => 'Feriados municipais sincronizados.'];
        } catch (Throwable $exception) {
            Logger::write('Falha ao sincronizar feriados municipais', 'ERROR', [
                'year' => $year,
                'tenant_id' => $tenantId,
                'city_id' => $cityId,
                'error' => $exception->getMessage(),
            ]);

            return ['success' => false, 'imported' => 0, 'message' => 'Não foi possível sincronizar feriados municipais.'];
        }
    }

    private function persistHoliday(?int $tenantId, ?int $cityId, string $name, string $date, string $scope, string $source): void
    {
        $existing = $this->connection()->prepare(
            'SELECT id
             FROM holidays
             WHERE holiday_date = :holiday_date
                AND scope = :scope
                AND name = :name
                AND ' . ($tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = :tenant_id') . '
                AND ' . ($cityId === null ? 'city_id IS NULL' : 'city_id = :city_id') . '
             LIMIT 1'
        );
        $params = [
            'holiday_date' => $date,
            'scope' => $scope,
            'name' => $name,
        ];

        if ($tenantId !== null) {
            $params['tenant_id'] = $tenantId;
        }

        if ($cityId !== null) {
            $params['city_id'] = $cityId;
        }

        $existing->execute($params);
        $id = (int) ($existing->fetchColumn() ?: 0);

        if ($id > 0) {
            $this->connection()->prepare(
                'UPDATE holidays SET source = :source WHERE id = :id'
            )->execute(['source' => $source, 'id' => $id]);
            return;
        }

        $this->connection()->prepare(
            'INSERT INTO holidays (tenant_id, city_id, name, holiday_date, scope, source)
             VALUES (:tenant_id, :city_id, :name, :holiday_date, :scope, :source)'
        )->execute([
            'tenant_id' => $tenantId,
            'city_id' => $cityId,
            'name' => $name,
            'holiday_date' => $date,
            'scope' => $scope,
            'source' => $source,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchJson(string $url): array
    {
        $headers = ['Accept: application/json'];
        $token = trim((string) getenv('HOLIDAY_API_TOKEN'));

        if ($token !== '') {
            $headerName = trim((string) getenv('HOLIDAY_API_AUTH_HEADER')) ?: 'Authorization';
            $headers[] = $headerName === 'Authorization'
                ? 'Authorization: Bearer ' . $token
                : $headerName . ': ' . $token;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => 8,
                'ignore_errors' => true,
            ],
        ]);

        $body = file_get_contents($url, false, $context);

        if ($body === false) {
            throw new \RuntimeException('Resposta vazia do provider de feriados.');
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('JSON inválido retornado pelo provider de feriados.');
        }

        return array_is_list($decoded) ? $decoded : (array) ($decoded['data'] ?? $decoded['holidays'] ?? []);
    }

    private function city(int $tenantId, int $cityId): ?array
    {
        $statement = $this->connection()->prepare(
            'SELECT id, code_ibge FROM cities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $cityId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function validDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
    }

    private function connection(): PDO
    {
        return $this->pdo ?? Database::getInstance()->getConnection();
    }
}
