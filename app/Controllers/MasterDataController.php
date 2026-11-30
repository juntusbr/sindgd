<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Logger;
use App\Repositories\MasterDataRepository;
use App\Security\Permissions;
use App\Services\CalendarService;
use OpenApi\Attributes as OA;
use PDOException;
use Throwable;

final class MasterDataController extends Controller
{
    public function __construct(
        private ?MasterDataRepository $masterDataRepository = null
    ) {
    }

    // -------------------------------------------------------------------------
    // Página unificada
    // -------------------------------------------------------------------------

    public function index(): void
    {
        $user = $this->requireAdmin();

        if ($user === null) {
            return;
        }

        $canManage = $this->hasPermission(Permissions::TENANT_MASTER_DATA_MANAGE, $user);
        $shiftDueDate = (new CalendarService())->shiftsDueDateToBusinessDay($this->tenantId($user));

        $this->render('pages/master_data.php', [
            'title'      => 'Cadastros Base',
            'user'       => $user,
            'panel'      => 'tenant',
            'theme'      => 'light',
            'can_manage' => $canManage,
            'shift_due_date_to_business_day' => $shiftDueDate,
        ]);
    }

    // -------------------------------------------------------------------------
    // Cidades
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/master-data/cities',
        operationId: 'masterDataCitiesList',
        summary: 'Listar cidades da base territorial do sindicato',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Cidades retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesList(): void
    {
        $user = $this->requireAdmin(true);

        if ($user === null) {
            return;
        }

        $this->respond(true, $this->masterDataRepository()->listCities($this->tenantId($user)), 'Cidades carregadas.');
    }

    #[OA\Post(
        path: '/api/master-data/cities',
        operationId: 'masterDataCitiesStore',
        summary: 'Cadastrar nova cidade',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'uf'],
                properties: [
                    new OA\Property(property: 'name',               type: 'string'),
                    new OA\Property(property: 'uf',                 type: 'string', minLength: 2, maxLength: 2),
                    new OA\Property(property: 'code_ibge',          type: 'string', nullable: true),
                    new OA\Property(property: 'reference_zip_code', type: 'string', nullable: true, description: '8 digitos'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Cidade criada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Campos obrigatorios ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload   = $this->jsonPayload();
        $tenantId  = $this->tenantId($user);
        $name      = trim((string) ($payload['name'] ?? ''));
        $uf        = strtoupper(trim((string) ($payload['uf'] ?? '')));
        $codeIbge  = trim((string) ($payload['code_ibge'] ?? '')) ?: null;
        $referenceZipCode = $this->normalizeZipCode($payload['reference_zip_code'] ?? null);

        if ($name === '' || strlen($uf) !== 2) {
            $this->respond(false, [], 'Nome e UF (2 letras) são obrigatórios.', 422);
            return;
        }

        if ($referenceZipCode === false) {
            $this->respond(false, [], 'CEP de referência deve conter 8 dígitos.', 422);
            return;
        }

        try {
            $id = $this->masterDataRepository()->createCity($tenantId, $name, $uf, $codeIbge, $referenceZipCode);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar a cidade.', 422);
            return;
        }

        $this->auditLog('CREATE', 'cities', $id, [], [
            'name' => $name,
            'uf' => $uf,
            'code_ibge' => $codeIbge,
            'reference_zip_code' => $referenceZipCode,
        ], $tenantId);
        Logger::write('Cidade criada', 'INFO', [
            'id' => $id,
            'name' => $name,
            'tenant_id' => $tenantId,
            'reference_zip_code' => $referenceZipCode,
        ]);

        $this->respond(true, ['id' => $id], 'Cidade cadastrada com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/cities',
        operationId: 'masterDataCitiesUpdate',
        summary: 'Atualizar cidade',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'uf'],
                properties: [
                    new OA\Property(property: 'name',               type: 'string'),
                    new OA\Property(property: 'uf',                 type: 'string', minLength: 2, maxLength: 2),
                    new OA\Property(property: 'code_ibge',          type: 'string', nullable: true),
                    new OA\Property(property: 'reference_zip_code', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Cidade atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Cidade nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id       = $this->resolveId($params);
        $payload  = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $name     = trim((string) ($payload['name'] ?? ''));
        $uf       = strtoupper(trim((string) ($payload['uf'] ?? '')));
        $codeIbge = trim((string) ($payload['code_ibge'] ?? '')) ?: null;
        $referenceZipCode = $this->normalizeZipCode($payload['reference_zip_code'] ?? null);

        if ($id === 0 || $name === '' || strlen($uf) !== 2) {
            $this->respond(false, [], 'ID, nome e UF são obrigatórios.', 422);
            return;
        }

        if ($referenceZipCode === false) {
            $this->respond(false, [], 'CEP de referência deve conter 8 dígitos.', 422);
            return;
        }

        $old = $this->masterDataRepository()->find('cities', $tenantId, $id);

        if ($old === null) {
            $this->respond(false, [], 'Cidade não encontrada.', 404);
            return;
        }

        $this->masterDataRepository()->updateCity($tenantId, $id, $name, $uf, $codeIbge, $referenceZipCode);

        $this->auditLog('UPDATE', 'cities', $id, $old, [
            'name' => $name,
            'uf' => $uf,
            'code_ibge' => $codeIbge,
            'reference_zip_code' => $referenceZipCode,
        ], $tenantId);
        Logger::write('Cidade atualizada', 'INFO', [
            'id' => $id,
            'tenant_id' => $tenantId,
            'reference_zip_code' => $referenceZipCode,
            'reference_zip_code_changed' => (string) ($old['reference_zip_code'] ?? '') !== (string) ($referenceZipCode ?? ''),
        ]);

        $this->respond(true, [], 'Cidade atualizada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/cities/status',
        operationId: 'masterDataCitiesToggleStatus',
        summary: 'Ativar ou inativar cidade',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Cidade nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('cities', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/cities',
        operationId: 'masterDataCitiesDestroy',
        summary: 'Excluir cidade',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Cidade excluida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Cidade vinculada a contribuintes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('cities', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Post(
        path: '/api/master-data/cities/resolve',
        operationId: 'masterDataCitiesResolve',
        summary: 'Resolver nome+UF de cidade para ID na base territorial',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'uf'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'uf',   type: 'string', minLength: 2, maxLength: 2),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Cidade localizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'Cidade fora da base territorial.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Nome ou UF ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function citiesResolve(): void
    {
        $user = $this->requireCityResolver(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $name = trim((string) ($payload['name'] ?? ''));
        $uf = strtoupper(trim((string) ($payload['uf'] ?? '')));

        if ($name === '' || strlen($uf) !== 2) {
            $this->respond(false, [], 'Nome da cidade e UF são obrigatórios.', 422);
            return;
        }

        $city = $this->masterDataRepository()->resolveCity($tenantId, $name, $uf);

        if ($city === null) {
            Logger::write('Cidade fora da base territorial via CEP', 'WARN', [
                'tenant_id' => $tenantId,
                'name' => $name,
                'uf' => $uf,
            ]);
            $this->respond(false, [], 'Cidade fora da base territorial do sindicato', 404);
            return;
        }

        $this->respond(true, $city, 'Cidade localizada na base territorial.');
    }

    // -------------------------------------------------------------------------
    // Atividades (CNAE)
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/master-data/activities',
        operationId: 'masterDataActivitiesList',
        summary: 'Listar atividades (CNAEs) do sindicato',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Atividades retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesList(): void
    {
        $user = $this->requireAdmin(true);

        if ($user === null) {
            return;
        }

        $this->respond(true, $this->masterDataRepository()->listActivities($this->tenantId($user)), 'Atividades carregadas.');
    }

    #[OA\Post(
        path: '/api/master-data/activities',
        operationId: 'masterDataActivitiesStore',
        summary: 'Cadastrar nova atividade (CNAE)',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cnae_code', 'description'],
                properties: [
                    new OA\Property(property: 'cnae_code',    type: 'string', example: '00.00-0-00'),
                    new OA\Property(property: 'description',  type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Atividade criada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'CNAE invalido ou descricao ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload     = $this->jsonPayload();
        $tenantId    = $this->tenantId($user);
        $cnaeCode    = trim((string) ($payload['cnae_code'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));

        if (!$this->isValidCnae($cnaeCode) || $description === '') {
            $this->respond(false, [], 'Código CNAE (formato 00.00-0-00) e descrição são obrigatórios.', 422);
            return;
        }

        try {
            $id = $this->masterDataRepository()->createActivity($tenantId, $cnaeCode, $description);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar a atividade.', 422);
            return;
        }

        $this->auditLog('CREATE', 'activities', $id, [], ['cnae_code' => $cnaeCode, 'description' => $description], $tenantId);
        Logger::write('Atividade CNAE criada', 'INFO', ['id' => $id, 'cnae_code' => $cnaeCode, 'tenant_id' => $tenantId]);

        $this->respond(true, ['id' => $id], 'Atividade cadastrada com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/activities',
        operationId: 'masterDataActivitiesUpdate',
        summary: 'Atualizar atividade (CNAE)',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cnae_code', 'description'],
                properties: [
                    new OA\Property(property: 'cnae_code',   type: 'string'),
                    new OA\Property(property: 'description', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Atividade atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Atividade nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id          = $this->resolveId($params);
        $payload     = $this->jsonPayload();
        $tenantId    = $this->tenantId($user);
        $cnaeCode    = trim((string) ($payload['cnae_code'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));

        if ($id === 0 || !$this->isValidCnae($cnaeCode) || $description === '') {
            $this->respond(false, [], 'ID, código CNAE e descrição são obrigatórios.', 422);
            return;
        }

        $old = $this->masterDataRepository()->find('activities', $tenantId, $id);

        if ($old === null) {
            $this->respond(false, [], 'Atividade não encontrada.', 404);
            return;
        }

        $this->masterDataRepository()->updateActivity($tenantId, $id, $cnaeCode, $description);

        $this->auditLog('UPDATE', 'activities', $id, $old, ['cnae_code' => $cnaeCode, 'description' => $description], $tenantId);
        Logger::write('Atividade CNAE atualizada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Atividade atualizada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/activities/status',
        operationId: 'masterDataActivitiesToggleStatus',
        summary: 'Ativar ou inativar atividade (CNAE)',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('activities', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/activities',
        operationId: 'masterDataActivitiesDestroy',
        summary: 'Excluir atividade (CNAE)',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Atividade excluida.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Atividade em uso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('activities', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Post(
        path: '/api/master-data/activities/resolve',
        operationId: 'masterDataActivitiesResolve',
        summary: 'Resolver codigo CNAE para ID na base do sindicato',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'cnae_code', type: 'string', example: '00.00-0-00'),
                    new OA\Property(property: 'cnae',      type: 'string', description: 'Alias alternativo para cnae_code'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Atividade localizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'CNAE fora da base do sindicato.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function activitiesResolve(): void
    {
        $user = $this->requireReferenceResolver(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $cnaeCode = $this->normalizeCnaeCode($payload['cnae_code'] ?? '');

        if ($cnaeCode === null) {
            $this->respond(false, [], 'Código CNAE é obrigatório.', 422);
            return;
        }

        if ($cnaeCode === false) {
            $this->respond(false, [], 'Código CNAE inválido.', 422);
            return;
        }

        $activity = $this->masterDataRepository()->resolveActivity($tenantId, $cnaeCode);

        if ($activity === null) {
            Logger::write('CNAE fora da base econômica via CNPJ', 'WARN', [
                'tenant_id' => $tenantId,
                'cnae_code' => $cnaeCode,
            ]);
            $this->respond(false, [], 'CNAE fora da base econômica do sindicato', 404);
            return;
        }

        $this->respond(true, $activity, 'CNAE localizado na base econômica.');
    }

    // -------------------------------------------------------------------------
    // Regimes de apuração
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/master-data/regimes',
        operationId: 'masterDataRegimesList',
        summary: 'Listar regimes tributarios',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Regimes retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regimesList(): void
    {
        $user = $this->requireAdmin(true);

        if ($user === null) {
            return;
        }

        $this->respond(true, $this->masterDataRepository()->listRegimes($this->tenantId($user)), 'Regimes carregados.');
    }

    #[OA\Post(
        path: '/api/master-data/regimes',
        operationId: 'masterDataRegimesStore',
        summary: 'Cadastrar novo regime tributario',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Regime criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Nome ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regimesStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload  = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $name     = trim((string) ($payload['name'] ?? ''));

        if ($name === '') {
            $this->respond(false, [], 'Nome é obrigatório.', 422);
            return;
        }

        try {
            $id = $this->masterDataRepository()->createRegime($tenantId, $name);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar o regime.', 422);
            return;
        }

        $this->auditLog('CREATE', 'regimes', $id, [], ['name' => $name], $tenantId);
        Logger::write('Regime criado', 'INFO', ['id' => $id, 'name' => $name, 'tenant_id' => $tenantId]);

        $this->respond(true, ['id' => $id], 'Regime cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/regimes',
        operationId: 'masterDataRegimesUpdate',
        summary: 'Atualizar regime tributario',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Regime atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Regime nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regimesUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id       = $this->resolveId($params);
        $payload  = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $name     = trim((string) ($payload['name'] ?? ''));

        if ($id === 0 || $name === '') {
            $this->respond(false, [], 'ID e nome são obrigatórios.', 422);
            return;
        }

        $old = $this->masterDataRepository()->find('regimes', $tenantId, $id);

        if ($old === null) {
            $this->respond(false, [], 'Regime não encontrado.', 404);
            return;
        }

        $this->masterDataRepository()->updateRegime($tenantId, $id, $name);

        $this->auditLog('UPDATE', 'regimes', $id, $old, ['name' => $name], $tenantId);
        Logger::write('Regime atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Regime atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/regimes/status',
        operationId: 'masterDataRegimesToggleStatus',
        summary: 'Ativar ou inativar regime tributario',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regimesToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('regimes', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/regimes',
        operationId: 'masterDataRegimesDestroy',
        summary: 'Excluir regime tributario',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Regime excluido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Regime em uso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function regimesDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('regimes', $this->resolveId($params), $this->tenantId($user));
    }

    // -------------------------------------------------------------------------
    // Portes do contribuinte
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/master-data/company-sizes',
        operationId: 'masterDataCompanySizesList',
        summary: 'Listar portes de empresa',
        tags: ['Master Data'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Portes retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesList(): void
    {
        $user = $this->requireAdmin(true);

        if ($user === null) {
            return;
        }

        $this->respond(true, $this->masterDataRepository()->listCompanySizes($this->tenantId($user)), 'Portes carregados.');
    }

    #[OA\Post(
        path: '/api/master-data/company-sizes',
        operationId: 'masterDataCompanySizesStore',
        summary: 'Cadastrar novo porte de empresa',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['acronym', 'name'],
                properties: [
                    new OA\Property(property: 'acronym', type: 'string', example: 'ME'),
                    new OA\Property(property: 'name',    type: 'string', example: 'Microempresa'),
                    new OA\Property(property: 'display_order', type: 'integer', example: 20),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Porte criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Sigla ou nome ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload  = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $acronym  = strtoupper(trim((string) ($payload['acronym'] ?? '')));
        $name     = trim((string) ($payload['name'] ?? ''));
        $displayOrder = $this->normalizeDisplayOrder($payload['display_order'] ?? 500);

        if ($acronym === '' || $name === '') {
            $this->respond(false, [], 'Sigla e nome são obrigatórios.', 422);
            return;
        }

        try {
            $id = $this->masterDataRepository()->createCompanySize($tenantId, $acronym, $name, $displayOrder);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar o porte.', 422);
            return;
        }

        $newData = ['acronym' => $acronym, 'name' => $name, 'display_order' => $displayOrder];
        $this->auditLog('CREATE', 'company_sizes', $id, [], $newData, $tenantId);
        Logger::write('Porte criado', 'INFO', ['id' => $id, 'acronym' => $acronym, 'display_order' => $displayOrder, 'tenant_id' => $tenantId]);

        $this->respond(true, ['id' => $id], 'Porte cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/company-sizes',
        operationId: 'masterDataCompanySizesUpdate',
        summary: 'Atualizar porte de empresa',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['acronym', 'name'],
                properties: [
                    new OA\Property(property: 'acronym', type: 'string'),
                    new OA\Property(property: 'name',    type: 'string'),
                    new OA\Property(property: 'display_order', type: 'integer'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Porte atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Porte nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id       = $this->resolveId($params);
        $payload  = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $acronym  = strtoupper(trim((string) ($payload['acronym'] ?? '')));
        $name     = trim((string) ($payload['name'] ?? ''));
        $displayOrder = $this->normalizeDisplayOrder($payload['display_order'] ?? 500);

        if ($id === 0 || $acronym === '' || $name === '') {
            $this->respond(false, [], 'ID, sigla e nome são obrigatórios.', 422);
            return;
        }

        $old = $this->masterDataRepository()->find('company_sizes', $tenantId, $id);

        if ($old === null) {
            $this->respond(false, [], 'Porte não encontrado.', 404);
            return;
        }

        $this->masterDataRepository()->updateCompanySize($tenantId, $id, $acronym, $name, $displayOrder);

        $this->auditLog('UPDATE', 'company_sizes', $id, $old, ['acronym' => $acronym, 'name' => $name, 'display_order' => $displayOrder], $tenantId);
        Logger::write('Porte atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Porte atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/company-sizes/status',
        operationId: 'masterDataCompanySizesToggleStatus',
        summary: 'Ativar ou inativar porte de empresa',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Status alterado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('company_sizes', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/company-sizes',
        operationId: 'masterDataCompanySizesDestroy',
        summary: 'Excluir porte de empresa',
        tags: ['Master Data'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Porte excluido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Porte em uso.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('company_sizes', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Post(
        path: '/api/master-data/company-sizes/resolve',
        operationId: 'masterDataCompanySizesResolve',
        summary: 'Resolver porte de empresa (por sigla/nome da Receita Federal) para ID na base',
        tags: ['Master Data'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'codigo_porte',    type: 'string', nullable: true),
                    new OA\Property(property: 'porte',           type: 'string', nullable: true),
                    new OA\Property(property: 'descricao_porte', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Porte localizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 404, description: 'Porte fora da base do sindicato.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Nenhum termo de porte informado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companySizesResolve(): void
    {
        $user = $this->requireReferenceResolver(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $terms = $this->companySizeTerms($payload);

        if ($terms === []) {
            $this->respond(false, [], 'Porte é obrigatório.', 422);
            return;
        }

        $size = $this->masterDataRepository()->resolveCompanySize($tenantId, $terms);

        if ($size === null) {
            Logger::write('Porte fora da base via CNPJ', 'WARN', [
                'tenant_id' => $tenantId,
                'terms' => $terms,
                'source' => [
                    'codigo_porte' => $payload['codigo_porte'] ?? null,
                    'porte' => $payload['porte'] ?? null,
                    'descricao_porte' => $payload['descricao_porte'] ?? null,
                ],
            ]);
            $this->respond(false, [
                'suggestion' => $this->companySizeSuggestion($payload),
            ], 'Porte fora da base do sindicato', 404);
            return;
        }

        $this->respond(true, $size, 'Porte localizado na base.');
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    private function requireAdmin(bool $json = false): ?array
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

    private function requireCityResolver(bool $json = false): ?array
    {
        return $this->requireReferenceResolver($json);
    }

    private function requireReferenceResolver(bool $json = false): ?array
    {
        $user = $this->requireTenantPanelContext($json);

        if ($user === null) {
            return null;
        }

        foreach ([
            Permissions::TENANT_MASTER_DATA_VIEW,
            Permissions::TENANT_ESCRITORIOS_VIEW,
            Permissions::TENANT_CONTRIBUINTES_VIEW,
        ] as $permission) {
            if ($this->hasPermission($permission, $user)) {
                return $user;
            }
        }

        $this->forbid($json);
        return null;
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

    private function toggleStatus(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $payload = $this->jsonPayload();
        $status  = isset($payload['status']) ? (int) (bool) $payload['status'] : null;

        if ($status === null) {
            $this->respond(false, [], 'Status inválido.', 422);
            return;
        }

        $record = $this->masterDataRepository()->find($table, $tenantId, $id);

        if (!$this->masterDataRepository()->setStatus($table, $tenantId, $id, $status)) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        $this->auditLog('STATUS_CHANGE', $table, $id, ['status' => (int) ($record['status'] ?? 1)], ['status' => $status], $tenantId);
        Logger::write('Status alterado', 'INFO', ['table' => $table, 'id' => $id, 'status' => $status, 'tenant_id' => $tenantId]);
        $this->respond(true, [], 'Status atualizado.');
    }

    private function destroy(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $record = $this->masterDataRepository()->find($table, $tenantId, $id);

        if ($record === null) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        try {
            $this->masterDataRepository()->delete($table, $tenantId, $id);
        } catch (PDOException $e) {
            // FK violation — registro está vinculado a outra entidade
            if (str_starts_with($e->getCode(), '23')) {
                $this->respond(false, [], 'Não é possível inativar: registro está vinculado a outros cadastros.', 409);
                return;
            }

            Logger::write('Erro ao inativar registro', 'ERROR', ['table' => $table, 'id' => $id, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro ao inativar o registro.', 500);
            return;
        }

        $this->auditLog('STATUS_CHANGE', $table, $id, ['status' => (int) ($record['status'] ?? 1)], ['status' => 0], $tenantId);
        Logger::write('Registro inativado', 'INFO', ['table' => $table, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Registro inativado com sucesso.');
    }

    private function masterDataRepository(): MasterDataRepository
    {
        if ($this->masterDataRepository === null) {
            $this->masterDataRepository = new MasterDataRepository();
        }

        return $this->masterDataRepository;
    }

    private function isValidCnae(string $value): bool
    {
        return (bool) preg_match('/^\d{2}\.\d{2}-\d-\d{2}$/', $value);
    }

    private function normalizeCnaeCode(mixed $value): string|false|null
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) !== 7) {
            return false;
        }

        return substr($digits, 0, 2)
            . '.'
            . substr($digits, 2, 2)
            . '-'
            . substr($digits, 4, 1)
            . '-'
            . substr($digits, 5, 2);
    }

    private function normalizeZipCode(mixed $value): string|false|null
    {
        $raw = trim((string) ($value ?? ''));

        if ($raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) !== 8) {
            return false;
        }

        return substr($digits, 0, 5) . '-' . substr($digits, 5, 3);
    }

    private function companySizeTerms(array $payload): array
    {
        // opcao_pelo_mei from BrasilAPI is the only reliable MEI signal —
        // the RF sends porte="MICRO EMPRESA" for both ME and MEI.
        $isMei = filter_var($payload['opcao_pelo_mei'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($isMei === true) {
            return ['MEI', 'MICROEMPREENDEDOR INDIVIDUAL'];
        }

        $rawValues = [
            $payload['acronym'] ?? null,
            $payload['name'] ?? null,
            $payload['porte'] ?? null,
            $payload['descricao_porte'] ?? null,
        ];

        $terms = [];

        foreach ($rawValues as $value) {
            $normalized = $this->normalizeLookupText((string) ($value ?? ''));

            if ($normalized === '') {
                continue;
            }

            $terms[] = $normalized;

            if (str_contains($normalized, 'MICRO EMPRESA') || str_contains($normalized, 'MICROEMPRESA')) {
                $terms[] = 'ME';
                $terms[] = 'MICROEMPRESA';
            }

            if (str_contains($normalized, 'PEQUENO PORTE')) {
                $terms[] = 'EPP';
                $terms[] = 'EMPRESA DE PEQUENO PORTE';
            }

            if (str_contains($normalized, 'MICROEMPREENDEDOR') || $normalized === 'MEI') {
                $terms[] = 'MEI';
                $terms[] = 'MICROEMPREENDEDOR INDIVIDUAL';
            }

            if (str_contains($normalized, 'DEMAIS')) {
                $terms[] = 'DEMAIS';
            }
        }

        return array_values(array_unique(array_filter($terms)));
    }

    private function companySizeSuggestion(array $payload): array
    {
        $isMei = filter_var($payload['opcao_pelo_mei'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($isMei === true) {
            return ['acronym' => 'MEI', 'name' => 'Microempreendedor Individual'];
        }

        $description = trim((string) ($payload['descricao_porte'] ?? $payload['porte'] ?? ''));
        $normalized = $this->normalizeLookupText($description);

        if (str_contains($normalized, 'PEQUENO PORTE')) {
            return ['acronym' => 'EPP', 'name' => 'Empresa de Pequeno Porte'];
        }

        if (str_contains($normalized, 'MICROEMPREENDEDOR')) {
            return ['acronym' => 'MEI', 'name' => 'Microempreendedor Individual'];
        }

        if (str_contains($normalized, 'MICRO EMPRESA') || str_contains($normalized, 'MICROEMPRESA')) {
            return ['acronym' => 'ME', 'name' => 'Microempresa'];
        }

        if (str_contains($normalized, 'DEMAIS')) {
            return ['acronym' => 'DEMAIS', 'name' => 'Demais'];
        }

        return [
            'acronym' => mb_substr($normalized !== '' ? preg_replace('/[^A-Z0-9]+/', '', $normalized) ?? '' : 'NOVO', 0, 20),
            'name' => $description !== '' ? $description : 'Porte informado pela consulta CNPJ',
        ];
    }

    private function normalizeDisplayOrder(mixed $value): int
    {
        $order = filter_var($value, FILTER_VALIDATE_INT);

        if ($order === false) {
            return 500;
        }

        return max(0, min(9999, $order));
    }

    private function normalizeLookupText(string $value): string
    {
        $value = trim(mb_strtoupper($value));
        $value = strtr($value, [
            'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A',
            'É' => 'E', 'Ê' => 'E',
            'Í' => 'I',
            'Ó' => 'O', 'Õ' => 'O', 'Ô' => 'O',
            'Ú' => 'U',
            'Ç' => 'C',
        ]);

        return preg_replace('/\s+/', ' ', $value) ?? '';
    }
}
