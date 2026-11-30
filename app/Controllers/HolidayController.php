<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\Permissions;
use App\Services\CalendarService;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class HolidayController extends Controller
{
    #[OA\Get(
        path: '/api/master-data/holidays',
        operationId: 'holidaysList',
        summary: 'Lista feriados do tenant (nacionais, estaduais e municipais)',
        tags: ['Feriados'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'year',    in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'scope',   in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['national', 'state', 'municipal'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Feriados retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function holidaysList(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $year = (int) ($_GET['year'] ?? 0);
        $cityId = (int) ($_GET['city_id'] ?? 0);
        $scope = (string) ($_GET['scope'] ?? '');

        $filters = [];
        $params = ['tenant_id' => $tenantId];

        if ($year >= 2000 && $year <= 2100) {
            $filters[] = 'YEAR(holidays.holiday_date) = :year';
            $params['year'] = $year;
        }

        if ($cityId > 0) {
            if (!$this->cityBelongsToTenant($cityId, $tenantId)) {
                $this->respond(false, [], 'Cidade fora da base territorial do sindicato.', 422);
                return;
            }

            $filters[] = "(holidays.scope = 'national' OR holidays.city_id = :city_id)";
            $params['city_id'] = $cityId;
        }

        if (in_array($scope, ['national', 'municipal'], true)) {
            $filters[] = 'holidays.scope = :scope';
            $params['scope'] = $scope;
        }

        $filterSql = $filters !== [] ? ' AND ' . implode(' AND ', $filters) : '';
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT holidays.id, holidays.tenant_id, holidays.city_id, holidays.name,
                    holidays.holiday_date, holidays.scope, holidays.source,
                    cities.name AS city_name, cities.uf AS city_uf
             FROM holidays
             LEFT JOIN cities ON cities.id = holidays.city_id
             WHERE ((holidays.scope = 'national' AND holidays.tenant_id IS NULL)
                OR (holidays.scope = 'municipal' AND holidays.tenant_id = :tenant_id))
                {$filterSql}
             ORDER BY holidays.holiday_date ASC, holidays.name ASC"
        );
        $statement->execute($params);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Feriados carregados.');
    }

    #[OA\Post(
        path: '/api/master-data/holidays',
        operationId: 'holidaysStore',
        summary: 'Criar feriado municipal manual',
        tags: ['Feriados'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['city_id', 'name', 'holiday_date'],
                properties: [
                    new OA\Property(property: 'city_id',      type: 'integer'),
                    new OA\Property(property: 'name',         type: 'string'),
                    new OA\Property(property: 'holiday_date', type: 'string', format: 'date'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Feriado cadastrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos ou duplicidade.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function store(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $cityId = (int) ($payload['city_id'] ?? 0);
        $name = trim((string) ($payload['name'] ?? ''));
        $date = trim((string) ($payload['holiday_date'] ?? ''));

        if (!$this->validPayload($tenantId, $cityId, $name, $date)) {
            return;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                "INSERT INTO holidays (tenant_id, city_id, name, holiday_date, scope, source)
                 VALUES (:tenant_id, :city_id, :name, :holiday_date, 'municipal', 'manual')"
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'city_id' => $cityId,
                'name' => $name,
                'holiday_date' => $date,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar o feriado. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $id = (int) Database::getInstance()->getConnection()->lastInsertId();
        $new = ['city_id' => $cityId, 'name' => $name, 'holiday_date' => $date, 'scope' => 'municipal', 'source' => 'manual'];
        CalendarService::clearCache();
        $this->auditLog('CREATE', 'holidays', $id, [], $new, $tenantId);
        Logger::write('Feriado municipal criado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, ['id' => $id], 'Feriado cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/holidays',
        operationId: 'holidaysUpdate',
        summary: 'Atualizar feriado municipal manual',
        tags: ['Feriados'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['city_id', 'name', 'holiday_date'],
                properties: [
                    new OA\Property(property: 'city_id',      type: 'integer'),
                    new OA\Property(property: 'name',         type: 'string'),
                    new OA\Property(property: 'holiday_date', type: 'string', format: 'date'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Feriado atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Feriado nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function update(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $cityId = (int) ($payload['city_id'] ?? 0);
        $name = trim((string) ($payload['name'] ?? ''));
        $date = trim((string) ($payload['holiday_date'] ?? ''));

        if ($id <= 0) {
            $this->respond(false, [], 'ID do feriado é obrigatório.', 422);
            return;
        }

        $old = $this->fetchEditableMunicipal($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Feriado manual não encontrado.', 404);
            return;
        }

        if (!$this->validPayload($tenantId, $cityId, $name, $date)) {
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE holidays
                 SET city_id = :city_id, name = :name, holiday_date = :holiday_date, source = :source
                 WHERE id = :id AND tenant_id = :tenant_id AND scope = "municipal"'
            )->execute([
                'city_id' => $cityId,
                'name' => $name,
                'holiday_date' => $date,
                'source' => ($old['source'] ?? 'manual') === 'manual' ? 'manual' : 'manual_override',
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível atualizar o feriado. Verifique dados informados.', 422);
            return;
        }

        $new = [
            'city_id' => $cityId,
            'name' => $name,
            'holiday_date' => $date,
            'scope' => 'municipal',
            'source' => ($old['source'] ?? 'manual') === 'manual' ? 'manual' : 'manual_override',
        ];
        CalendarService::clearCache();
        $this->auditLog('UPDATE', 'holidays', $id, $old, $new, $tenantId);
        Logger::write('Feriado municipal atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Feriado atualizado com sucesso.');
    }

    #[OA\Delete(
        path: '/api/master-data/holidays',
        operationId: 'holidaysDestroy',
        summary: 'Excluir feriado municipal manual',
        tags: ['Feriados'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Feriado excluido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Feriado nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function destroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $old = $this->fetchEditableMunicipal($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Feriado manual não encontrado.', 404);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM holidays WHERE id = :id AND tenant_id = :tenant_id AND scope = "municipal"'
        )->execute(['id' => $id, 'tenant_id' => $tenantId]);

        CalendarService::clearCache();
        $this->auditLog('DELETE', 'holidays', $id, $old, [], $tenantId);
        Logger::write('Feriado municipal excluído', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Feriado excluído com sucesso.');
    }

    #[OA\Get(
        path: '/api/master-data/calendar-settings',
        operationId: 'calendarSettingsShow',
        summary: 'Consulta se o vencimento é prorrogado para o próximo dia útil',
        tags: ['Feriados'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Configuração retornada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function calendarSettings(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $enabled = (new CalendarService())->shiftsDueDateToBusinessDay($this->tenantId($user));

        $this->respond(true, [
            'shift_due_date_to_business_day' => $enabled ? 1 : 0,
        ], 'Configuração de vencimento carregada.');
    }

    #[OA\Put(
        path: '/api/master-data/calendar-settings',
        operationId: 'calendarSettingsSave',
        summary: 'Salva se o vencimento é prorrogado para o próximo dia útil',
        tags: ['Feriados'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['shift_due_date_to_business_day'],
                properties: [
                    new OA\Property(property: 'shift_due_date_to_business_day', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Configuração salva.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function saveCalendarSettings(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();

        if (!array_key_exists('shift_due_date_to_business_day', $payload)) {
            $this->respond(false, [], 'Informe se o vencimento deve ser prorrogado.', 422);
            return;
        }

        $tenantId = $this->tenantId($user);
        $calendar = new CalendarService();
        $before = $calendar->shiftsDueDateToBusinessDay($tenantId) ? 1 : 0;
        $after = $this->booleanFlag($payload['shift_due_date_to_business_day']) ? 1 : 0;
        $calendar->saveShiftDueDateToBusinessDay($tenantId, $after === 1);
        CalendarService::clearCache();

        $this->auditLog('UPDATE_SETTINGS', 'tenants', $tenantId, [
            'shift_due_date_to_business_day' => $before,
        ], [
            'shift_due_date_to_business_day' => $after,
        ], $tenantId);
        Logger::write('Prorrogação de vencimento atualizada', 'INFO', [
            'tenant_id' => $tenantId,
            'shift_due_date_to_business_day' => $after,
        ]);

        $this->respond(true, [
            'shift_due_date_to_business_day' => $after,
        ], 'Configuração de vencimento salva.');
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('master_data', $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_MASTER_DATA_VIEW, $json);
    }

    private function requireManage(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requireTenantFeature('master_data', $json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_MASTER_DATA_MANAGE, $json);
    }

    private function jsonPayload(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
    }

    private function resolveId(array $params): int
    {
        $id = (int) ($params['id'] ?? $_GET['id'] ?? 0);
        return $id > 0 ? $id : 0;
    }

    private function validPayload(int $tenantId, int $cityId, string $name, string $date): bool
    {
        if ($cityId <= 0 || $name === '' || !$this->validDate($date)) {
            $this->respond(false, [], 'Cidade, nome e data válida são obrigatórios.', 422);
            return false;
        }

        if (!$this->cityBelongsToTenant($cityId, $tenantId)) {
            $this->respond(false, [], 'Cidade fora da base territorial do sindicato.', 422);
            return false;
        }

        return true;
    }

    private function booleanFlag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'on', 'yes'], true);
    }

    private function validDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year);
    }

    private function cityBelongsToTenant(int $cityId, int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM cities WHERE id = :id AND tenant_id = :tenant_id AND status = 1'
        );
        $statement->execute(['id' => $cityId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function fetchEditableMunicipal(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM holidays
             WHERE id = :id AND tenant_id = :tenant_id AND scope = "municipal"
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
