<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use PDOException;
use Throwable;

final class EscritorioController extends Controller
{
    private const CRC_STATUSES = ['active', 'inactive', 'unknown'];
    private const FORBIDDEN_IDENTITY_KEYS = ['user_id', 'permission', 'permissions', 'role', 'cl'];

    public function index(): void
    {
        $user = $this->requireView();

        if ($user === null) {
            return;
        }

        $this->render('pages/escritorios.php', [
            'title' => 'Escritórios de Contabilidade',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    #[OA\Get(
        path: '/api/escritorios',
        operationId: 'escritoriosList',
        summary: 'Listar escritórios de contabilidade',
        description: 'Sem `?id=`: retorna lista de escritórios do tenant. Com `?id=`: retorna detalhe de um escritório (accountant + contacts + metrics + portfolio).',
        tags: ['Escritórios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: false,
                schema: new OA\Schema(type: 'integer'), description: 'Se informado, retorna detalhe do escritório.'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lista ou detalhe retornado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/EscritorioSummary')),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Escritório não encontrado (quando ?id= informado).',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function list(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId([]);
        $tenantId = $this->tenantId($user);

        if ($id > 0) {
            $this->detail($id, $tenantId);
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT accountants.id, accountants.name, accountants.trade_name, accountants.document, accountants.document_type,
                    accountants.crc_number, accountants.crc_status, accountants.responsible_name,
                    accountants.email, accountants.phone, accountants.city, accountants.uf,
                    accountants.status, accountants.is_legacy_import,
                    (
                        SELECT COUNT(*)
                        FROM companies
                        WHERE companies.tenant_id = accountants.tenant_id
                          AND companies.id_contador = accountants.id
                          AND companies.deleted_at IS NULL
                    ) AS total_contribuintes,
                    (
                        SELECT COUNT(*)
                        FROM companies
                        WHERE companies.tenant_id = accountants.tenant_id
                          AND companies.id_contador = accountants.id
                          AND companies.status = 1
                          AND companies.deleted_at IS NULL
                    ) AS contribuintes_ativos,
                    (
                        SELECT COUNT(*)
                        FROM companies
                        WHERE companies.tenant_id = accountants.tenant_id
                          AND companies.id_contador = accountants.id
                          AND companies.certificate_blocked = 1
                          AND companies.deleted_at IS NULL
                    ) AS certificados_bloqueados,
                    (
                        SELECT COUNT(*)
                        FROM companies
                        WHERE companies.tenant_id = accountants.tenant_id
                          AND companies.id_contador = accountants.id
                          AND companies.status_repis = 1
                          AND companies.deleted_at IS NULL
                    ) AS repis_ativos,
                    (
                        SELECT email
                        FROM accountant_contacts
                        WHERE accountant_contacts.tenant_id = accountants.tenant_id
                          AND accountant_contacts.accountant_id = accountants.id
                          AND accountant_contacts.status = 1
                        ORDER BY accountant_contacts.is_primary DESC, accountant_contacts.id ASC
                        LIMIT 1
                    ) AS primary_email,
                    (
                        SELECT phone
                        FROM accountant_contacts
                        WHERE accountant_contacts.tenant_id = accountants.tenant_id
                          AND accountant_contacts.accountant_id = accountants.id
                          AND accountant_contacts.status = 1
                        ORDER BY accountant_contacts.is_primary DESC, accountant_contacts.id ASC
                        LIMIT 1
                    ) AS primary_phone
             FROM accountants
             WHERE accountants.tenant_id = :tenant_id
                AND accountants.deleted_at IS NULL
             ORDER BY accountants.name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Escritórios carregados.');
    }

    #[OA\Post(
        path: '/api/escritorios',
        operationId: 'escritoriosStore',
        summary: 'Cadastrar escritório de contabilidade',
        tags: ['Escritórios'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name',             type: 'string', example: 'Escritório Alfa Contabilidade'),
                    new OA\Property(property: 'trade_name',       type: 'string', nullable: true),
                    new OA\Property(property: 'document_type',    type: 'string', enum: ['cnpj', 'cpf', 'unknown'], example: 'cnpj'),
                    new OA\Property(property: 'document',         type: 'string', nullable: true, example: '12.345.678/0001-90'),
                    new OA\Property(property: 'crc_number',       type: 'string', nullable: true, example: 'SP-123456/O-1'),
                    new OA\Property(property: 'crc_status',       type: 'string', enum: ['active', 'inactive', 'unknown'], example: 'active'),
                    new OA\Property(property: 'responsible_name', type: 'string', nullable: true),
                    new OA\Property(property: 'responsavel_rh',   type: 'string', nullable: true),
                    new OA\Property(property: 'zip_code',         type: 'string', nullable: true),
                    new OA\Property(property: 'address',          type: 'string', nullable: true),
                    new OA\Property(property: 'number',           type: 'string', nullable: true),
                    new OA\Property(property: 'complement',       type: 'string', nullable: true),
                    new OA\Property(property: 'district',         type: 'string', nullable: true),
                    new OA\Property(property: 'city',             type: 'string', nullable: true),
                    new OA\Property(property: 'uf',               type: 'string', nullable: true, example: 'SP'),
                    new OA\Property(property: 'notes',            type: 'string', nullable: true),
                    new OA\Property(
                        property: 'contacts',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'name',         type: 'string', nullable: true),
                                new OA\Property(property: 'email',        type: 'string', format: 'email', nullable: true),
                                new OA\Property(property: 'phone',        type: 'string', nullable: true),
                                new OA\Property(property: 'contact_role', type: 'string', nullable: true),
                                new OA\Property(property: 'is_primary',   type: 'integer', enum: [0, 1]),
                                new OA\Property(property: 'status',       type: 'integer', enum: [0, 1]),
                            ], type: 'object'
                        )
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Escritório cadastrado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [new OA\Property(property: 'id', type: 'integer', example: 3)],
                            type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos ou duplicidade.',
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

        if ($this->containsForbiddenIdentityKeys($payload)) {
            $this->respond(false, [], 'Escritório é entidade operacional; não envie dados de usuário, permissão ou acesso.', 422);
            return;
        }

        $data = $this->normalizePayload($payload);

        if (!$this->validateData($data)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'INSERT INTO accountants
                    (tenant_id, name, trade_name, document, document_type, crc, crc_number, crc_status,
                     responsible_name, responsavel_rh, email, phone, zip_code, address, number, complement,
                     district, city, uf, status, notes)
                 VALUES
                    (:tenant_id, :name, :trade_name, :document, :document_type, :crc, :crc_number, :crc_status,
                     :responsible_name, :responsavel_rh, :email, :phone, :zip_code, :address, :number, :complement,
                     :district, :city, :uf, 1, :notes)'
            );
            $statement->execute($this->accountantParams($data, $tenantId));
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE accountants SET external_code = :external_code WHERE id = :id AND tenant_id = :tenant_id AND (external_code IS NULL OR external_code = "")')
                ->execute(['external_code' => $this->nextExternalCode($pdo, 'accountants', $tenantId), 'id' => $id, 'tenant_id' => $tenantId]);
            $this->syncContacts($id, $tenantId, $data['contacts']);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao criar escritório', 'ERROR', ['tenant_id' => $tenantId, 'error' => $exception->getMessage()]);
            $this->respond(false, [], 'Não foi possível cadastrar o escritório. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $new = $data;
        unset($new['contacts']);
        $this->auditLog('CREATE', 'accountants', $id, [], $new, $tenantId);
        Logger::write('Escritório criado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId, 'crc_number' => $data['crc_number']]);

        $this->respond(true, ['id' => $id], 'Escritório cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/escritorios',
        operationId: 'escritoriosUpdate',
        summary: 'Atualizar escritório de contabilidade',
        tags: ['Escritórios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do escritório.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name',             type: 'string'),
                    new OA\Property(property: 'trade_name',       type: 'string',  nullable: true),
                    new OA\Property(property: 'document_type',    type: 'string',  enum: ['cnpj', 'cpf', 'unknown']),
                    new OA\Property(property: 'document',         type: 'string',  nullable: true),
                    new OA\Property(property: 'crc_number',       type: 'string',  nullable: true),
                    new OA\Property(property: 'crc_status',       type: 'string',  enum: ['active', 'inactive', 'unknown']),
                    new OA\Property(property: 'responsible_name', type: 'string',  nullable: true),
                    new OA\Property(property: 'responsavel_rh',   type: 'string',  nullable: true),
                    new OA\Property(property: 'zip_code',         type: 'string',  nullable: true),
                    new OA\Property(property: 'address',          type: 'string',  nullable: true),
                    new OA\Property(property: 'number',           type: 'string',  nullable: true),
                    new OA\Property(property: 'complement',       type: 'string',  nullable: true),
                    new OA\Property(property: 'district',         type: 'string',  nullable: true),
                    new OA\Property(property: 'city',             type: 'string',  nullable: true),
                    new OA\Property(property: 'uf',               type: 'string',  nullable: true),
                    new OA\Property(property: 'notes',            type: 'string',  nullable: true),
                    new OA\Property(property: 'contacts',         type: 'array',
                        items: new OA\Items(type: 'object')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Escritório atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Escritório não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos.',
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

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        if ($this->containsForbiddenIdentityKeys($payload)) {
            $this->respond(false, [], 'Escritório é entidade operacional; não envie dados de usuário, permissão ou acesso.', 422);
            return;
        }

        $old = $this->fetchOne($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Escritório não encontrado.', 404);
            return;
        }

        $data = $this->normalizePayload($payload);

        if (!$this->validateData($data)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'UPDATE accountants
                 SET name = :name, trade_name = :trade_name, document = :document, document_type = :document_type,
                     crc = :crc, crc_number = :crc_number, crc_status = :crc_status,
                     responsible_name = :responsible_name, responsavel_rh = :responsavel_rh,
                     email = :email, phone = :phone,
                     zip_code = :zip_code, address = :address, number = :number,
                     complement = :complement, district = :district, city = :city,
                     uf = :uf, notes = :notes
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $params = $this->accountantParams($data, $tenantId);
            $params['id'] = $id;
            $statement->execute($params);
            $this->syncContacts($id, $tenantId, $data['contacts']);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Logger::write('Erro ao atualizar escritório', 'ERROR', ['id' => $id, 'tenant_id' => $tenantId, 'error' => $exception->getMessage()]);
            $this->respond(false, [], 'Não foi possível atualizar o escritório. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $new = $data;
        unset($new['contacts']);
        $this->auditLog('UPDATE', 'accountants', $id, $old, $new, $tenantId);
        Logger::write('Escritório atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId, 'crc_number' => $data['crc_number']]);

        $this->respond(true, [], 'Escritório atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/escritorios/status',
        operationId: 'escritoriosToggleStatus',
        summary: 'Ativar / inativar escritório',
        tags: ['Escritórios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do escritório.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'integer', enum: [0, 1], example: 0),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Status atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Escritório não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function toggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $record = $this->fetchOne($id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Escritório não encontrado.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $status = isset($payload['status']) ? (int) (bool) $payload['status'] : null;

        if ($status === null) {
            $this->respond(false, [], 'Status inválido.', 422);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE accountants SET status = :status WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['status' => $status, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->auditLog('STATUS_CHANGE', 'accountants', $id, ['status' => (int) $record['status']], ['status' => $status], $tenantId);
        Logger::write('Status de escritório alterado', 'INFO', ['id' => $id, 'status' => $status, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Status atualizado.');
    }

    #[OA\Delete(
        path: '/api/escritorios',
        operationId: 'escritoriosDestroy',
        summary: 'Arquivar escritório de contabilidade',
        description: 'Arquiva o escritório por soft delete. Falha com 409 se possuir contribuintes ativos vinculados.',
        tags: ['Escritórios'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do escritório.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Escritório arquivado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Escritório não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Escritório com contribuintes ativos vinculados.',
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
        $record = $this->fetchOne($id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Escritório não encontrado.', 404);
            return;
        }

        if ($this->linkedCompaniesCount($id, $tenantId) > 0) {
            $this->respond(false, [], 'Não é possível arquivar: escritório possui contribuintes ativos vinculados.', 409);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE accountants
                 SET deleted_at = NOW(), status = 0
                 WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
            )->execute(['id' => $id, 'tenant_id' => $tenantId]);
        } catch (PDOException $exception) {
            Logger::write('Erro ao arquivar escritório', 'ERROR', ['id' => $id, 'tenant_id' => $tenantId, 'error' => $exception->getMessage()]);
            $this->respond(false, [], 'Erro ao arquivar o escritório.', 500);
            return;
        }

        $this->auditLog('ARCHIVE', 'accountants', $id, $record, ['deleted_at' => date('c'), 'status' => 0], $tenantId);
        Logger::write('Escritório arquivado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Escritório arquivado com sucesso.');
    }

    public function activeCompanies(array $params): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $record = $this->fetchOne($id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Escritório não encontrado.', 404);
            return;
        }

        $companies = $this->activeCompaniesForAccountant($id, $tenantId);

        $this->respond(true, [
            'accountant' => ['id' => $record['id'], 'name' => $record['name'], 'status' => $record['status']],
            'companies' => $companies,
            'count' => count($companies),
        ], 'Contribuintes ativos carregados.');
    }

    public function reassignCompanies(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $tenantId = $this->tenantId($user);
        $source = $this->fetchOne($id, $tenantId);

        if ($source === null) {
            $this->respond(false, [], 'Escritório de origem não encontrado.', 404);
            return;
        }

        $destinationId = (int) ($this->jsonPayload()['destination_accountant_id'] ?? 0);

        if ($destinationId <= 0) {
            $this->respond(false, [], 'Selecione o escritório de destino.', 422);
            return;
        }

        if ($destinationId === $id) {
            $this->respond(false, [], 'O escritório de destino não pode ser o mesmo de origem.', 422);
            return;
        }

        $destination = $this->fetchOne($destinationId, $tenantId);

        if ($destination === null || (int) $destination['status'] !== 1) {
            $this->respond(false, [], 'Escritório de destino inválido, inativo ou de outro tenant.', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();

        try {
            $statement = $pdo->prepare(
                'UPDATE companies
                 SET id_contador = :destination_id
                 WHERE tenant_id = :tenant_id AND id_contador = :source_id
                    AND status = 1 AND deleted_at IS NULL'
            );
            $statement->execute([
                'destination_id' => $destinationId,
                'tenant_id' => $tenantId,
                'source_id' => $id,
            ]);
            $affected = $statement->rowCount();
        } catch (PDOException $exception) {
            Logger::write('Erro ao reatribuir contribuintes em massa', 'ERROR', [
                'tenant_id' => $tenantId,
                'source_accountant_id' => $id,
                'destination_accountant_id' => $destinationId,
                'error' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Não foi possível reatribuir os contribuintes.', 500);
            return;
        }

        $this->auditLog(
            'REASSIGN_COMPANIES',
            'accountants',
            $id,
            ['source_accountant_id' => $id],
            ['destination_accountant_id' => $destinationId, 'affected' => $affected],
            $tenantId
        );
        Logger::write('Contribuintes reatribuídos em massa entre escritórios', 'INFO', [
            'tenant_id' => $tenantId,
            'source_accountant_id' => $id,
            'destination_accountant_id' => $destinationId,
            'affected' => $affected,
        ]);

        $this->respond(
            true,
            ['affected' => $affected, 'destination_accountant_id' => $destinationId],
            sprintf('%d contribuinte(s) reatribuído(s) para o escritório selecionado.', $affected)
        );
    }

    private function activeCompaniesForAccountant(int $accountantId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnpj, razao_social, nome_fantasia
             FROM companies
             WHERE tenant_id = :tenant_id AND id_contador = :accountant_id
                AND status = 1 AND deleted_at IS NULL
             ORDER BY razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId, 'accountant_id' => $accountantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function detail(int $id, int $tenantId): void
    {
        $accountant = $this->fetchOne($id, $tenantId);

        if ($accountant === null) {
            $this->respond(false, [], 'Escritório não encontrado.', 404);
            return;
        }

        $this->respond(true, [
            'accountant' => $accountant,
            'contacts' => $this->contacts($id, $tenantId),
            'metrics' => $this->metrics($id, $tenantId),
            'companies' => $this->portfolio($id, $tenantId),
        ], 'Escritório carregado.');
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_ESCRITORIOS, $json) === null) {
            return null;
        }

        $user = $this->requirePermission(Permissions::TENANT_ESCRITORIOS_VIEW, $json);

        if ($user === null) {
            return null;
        }

        return $this->ensureTenantFeatureEnabled($user, 'escritorios', $json) ? $user : null;
    }

    private function requireManage(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_ESCRITORIOS_MANAGE, $json);
    }

    private function ensureTenantFeatureEnabled(array $user, string $feature, bool $json = false): bool
    {
        $features = $this->toArrayValue($user['features'] ?? []);

        if (in_array($feature, $features, true)) {
            return true;
        }

        $this->forbid($json, 'Módulo indisponível para este tenant.');
        return false;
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

    private function normalizePayload(array $payload): array
    {
        $contacts = is_array($payload['contacts'] ?? null) ? $payload['contacts'] : [];

        return [
            'name' => $this->text($payload['name'] ?? '', 150),
            'trade_name' => $this->nullableText($payload['trade_name'] ?? '', 180),
            'document_type' => $this->normalizeDocumentType($payload['document_type'] ?? 'unknown'),
            'document' => $this->normalizeDocument($payload['document'] ?? '', $payload['document_type'] ?? 'unknown'),
            'crc_number' => $this->normalizeCrc($payload['crc_number'] ?? ($payload['crc'] ?? '')),
            'crc_status' => in_array((string) ($payload['crc_status'] ?? 'unknown'), self::CRC_STATUSES, true)
                ? (string) ($payload['crc_status'] ?? 'unknown')
                : 'unknown',
            'responsible_name' => $this->nullableText($payload['responsible_name'] ?? '', 150),
            'responsavel_rh' => $this->nullableText($payload['responsavel_rh'] ?? '', 100),
            'zip_code' => $this->nullableText($payload['zip_code'] ?? '', 12),
            'address' => $this->nullableText($payload['address'] ?? '', 180),
            'number' => $this->nullableText($payload['number'] ?? '', 20),
            'complement' => $this->nullableText($payload['complement'] ?? '', 80),
            'district' => $this->nullableText($payload['district'] ?? '', 100),
            'city' => $this->nullableText($payload['city'] ?? '', 100),
            'uf' => $this->uf($payload['uf'] ?? ''),
            'notes' => $this->privacySafeText($payload['notes'] ?? '', 2000),
            'contacts' => $this->normalizeContacts($contacts),
        ];
    }

    private function validateData(array $data): bool
    {
        if ($data['name'] === '') {
            $this->respond(false, [], 'Nome do escritório é obrigatório.', 422);
            return false;
        }

        if ($data['document'] !== null && !$this->isValidDocument($data['document'], $data['document_type'])) {
            $this->respond(false, [], 'Informe um CPF ou CNPJ válido para o tipo de documento selecionado.', 422);
            return false;
        }

        foreach ($data['contacts'] as $contact) {
            if ($contact['email'] !== null && !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
                $this->respond(false, [], 'Informe e-mails válidos nos contatos.', 422);
                return false;
            }

            if ($contact['phone'] !== null) {
                $phoneDigits = strlen(preg_replace('/\D/', '', $contact['phone']));
                if ($phoneDigits > 0 && ($phoneDigits < 10 || $phoneDigits > 11)) {
                    $this->respond(false, [], 'Telefone nos contatos deve ter DDD + número (10 ou 11 dígitos).', 422);
                    return false;
                }
            }
        }

        return true;
    }

    private function accountantParams(array $data, int $tenantId): array
    {
        $primary = $this->primaryContact($data['contacts']);

        return [
            'tenant_id' => $tenantId,
            'name' => $data['name'],
            'trade_name' => $data['trade_name'],
            'document' => $data['document'],
            'document_type' => $data['document_type'],
            'crc' => $data['crc_number'],
            'crc_number' => $data['crc_number'],
            'crc_status' => $data['crc_status'],
            'responsible_name' => $data['responsible_name'],
            'responsavel_rh' => $data['responsavel_rh'],
            'email' => $primary['email'] ?? null,
            'phone' => $primary['phone'] ?? null,
            'zip_code' => $data['zip_code'],
            'address' => $data['address'],
            'number' => $data['number'],
            'complement' => $data['complement'],
            'district' => $data['district'],
            'city' => $data['city'],
            'uf' => $data['uf'],
            'notes' => $data['notes'],
        ];
    }

    private function normalizeContacts(array $contacts): array
    {
        $normalized = [];
        $hasPrimary = false;

        foreach ($contacts as $contact) {
            if (!is_array($contact)) {
                continue;
            }

            $name = $this->nullableText($contact['name'] ?? '', 150);
            $email = $this->nullableText($contact['email'] ?? '', 180);
            $phone = $this->nullableText($contact['phone'] ?? '', 30);
            $role = $this->nullableText($contact['contact_role'] ?? '', 80);
            $isPrimary = !empty($contact['is_primary']) && !$hasPrimary;
            $hasPrimary = $hasPrimary || $isPrimary;

            if ($name === null && $email === null && $phone === null) {
                continue;
            }

            $normalized[] = [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'role' => $role,
                'is_primary' => $isPrimary ? 1 : 0,
                'status' => isset($contact['status']) ? (int) (bool) $contact['status'] : 1,
            ];
        }

        if ($normalized !== [] && array_sum(array_column($normalized, 'is_primary')) === 0) {
            $normalized[0]['is_primary'] = 1;
        }

        return $normalized;
    }

    private function syncContacts(int $accountantId, int $tenantId, array $contacts): void
    {
        $pdo = Database::getInstance()->getConnection();
        $pdo->prepare('DELETE FROM accountant_contacts WHERE accountant_id = :accountant_id AND tenant_id = :tenant_id')
            ->execute(['accountant_id' => $accountantId, 'tenant_id' => $tenantId]);

        if ($contacts === []) {
            return;
        }

        $statement = $pdo->prepare(
            'INSERT INTO accountant_contacts
                (tenant_id, accountant_id, name, email, phone, role, is_primary, status)
             VALUES
                (:tenant_id, :accountant_id, :name, :email, :phone, :role, :is_primary, :status)'
        );

        foreach ($contacts as $contact) {
            $statement->execute([
                'tenant_id' => $tenantId,
                'accountant_id' => $accountantId,
                'name' => $contact['name'],
                'email' => $contact['email'],
                'phone' => $contact['phone'],
                'role' => $contact['role'],
                'is_primary' => $contact['is_primary'],
                'status' => $contact['status'],
            ]);
        }
    }

    private function fetchOne(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM accountants
             WHERE id = :id AND tenant_id = :tenant_id
                AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function contacts(int $accountantId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, email, phone, role AS contact_role, is_primary, status
             FROM accountant_contacts
             WHERE accountant_id = :accountant_id AND tenant_id = :tenant_id
             ORDER BY is_primary DESC, id ASC'
        );
        $statement->execute(['accountant_id' => $accountantId, 'tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function metrics(int $accountantId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT
                COUNT(*) AS total_contribuintes,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS contribuintes_ativos,
                SUM(CASE WHEN certificate_blocked = 1 THEN 1 ELSE 0 END) AS certificados_bloqueados,
                SUM(CASE WHEN status_repis = 1 THEN 1 ELSE 0 END) AS repis_ativos
             FROM companies
             WHERE tenant_id = :tenant_id
                AND id_contador = :accountant_id
                AND deleted_at IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId, 'accountant_id' => $accountantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_contribuintes' => (int) ($row['total_contribuintes'] ?? 0),
            'contribuintes_ativos' => (int) ($row['contribuintes_ativos'] ?? 0),
            'certificados_bloqueados' => (int) ($row['certificados_bloqueados'] ?? 0),
            'repis_ativos' => (int) ($row['repis_ativos'] ?? 0),
        ];
    }

    private function portfolio(int $accountantId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnpj, razao_social, nome_fantasia, status, status_repis, certificate_blocked
             FROM companies
             WHERE tenant_id = :tenant_id
                AND id_contador = :accountant_id
                AND deleted_at IS NULL
             ORDER BY razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId, 'accountant_id' => $accountantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function linkedCompaniesCount(int $accountantId, int $tenantId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM companies
             WHERE tenant_id = :tenant_id
                AND id_contador = :accountant_id
                AND deleted_at IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId, 'accountant_id' => $accountantId]);

        return (int) $statement->fetchColumn();
    }

    private function nextExternalCode(PDO $pdo, string $table, int $tenantId): string
    {
        if (!in_array($table, ['companies', 'accountants'], true)) {
            throw new \InvalidArgumentException('Tabela inválida para código externo.');
        }

        $statement = $pdo->prepare(
            "SELECT MAX(CAST(external_code AS UNSIGNED))
             FROM {$table}
             WHERE tenant_id = :tenant_id
               AND external_code REGEXP '^[0-9]+$'"
        );
        $statement->execute(['tenant_id' => $tenantId]);
        return (string) (((int) $statement->fetchColumn()) + 1);
    }

    private function primaryContact(array $contacts): ?array
    {
        foreach ($contacts as $contact) {
            if ((int) $contact['is_primary'] === 1) {
                return $contact;
            }
        }

        return $contacts[0] ?? null;
    }

    private function containsForbiddenIdentityKeys(array $payload): bool
    {
        foreach ($payload as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN_IDENTITY_KEYS, true)) {
                return true;
            }

            if (is_array($value) && $this->containsForbiddenIdentityKeys($value)) {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $value, int $maxLength): string
    {
        return mb_substr(trim((string) $value), 0, $maxLength);
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $text = $this->text($value, $maxLength);

        return $text !== '' ? $text : null;
    }

    private function privacySafeText(mixed $value, int $maxLength): ?string
    {
        $text = $this->nullableText($value, $maxLength);

        return $text !== null ? DataMasker::maskText($text) : null;
    }

    private function normalizeCrc(mixed $value): ?string
    {
        $crc = mb_strtoupper(trim((string) $value));
        $crc = preg_replace('/[^A-Z0-9 .\/-]/u', '', $crc) ?? '';
        $crc = preg_replace('/\s+/', ' ', $crc) ?? '';
        $crc = mb_substr(trim($crc), 0, 40);

        return $crc !== '' ? $crc : null;
    }

    private function normalizeDocumentType(mixed $value): string
    {
        $type = strtolower(trim((string) $value));

        return in_array($type, ['cnpj', 'cpf', 'unknown'], true) ? $type : 'unknown';
    }

    private function normalizeDocument(mixed $value, mixed $type): ?string
    {
        $document = strtoupper(trim((string) $value));

        if ($document === '') {
            return null;
        }

        $documentType = $this->normalizeDocumentType($type);

        if ($documentType === 'cpf') {
            $digits = preg_replace('/\D+/', '', $document) ?? '';

            return strlen($digits) === 11
                ? sprintf('%s.%s.%s-%s', substr($digits, 0, 3), substr($digits, 3, 3), substr($digits, 6, 3), substr($digits, 9, 2))
                : mb_substr($document, 0, 20);
        }

        if ($documentType === 'cnpj') {
            $clean = preg_replace('/[^A-Z0-9]+/', '', $document) ?? '';
            $clean = mb_substr($clean, 0, 14);

            if (strlen($clean) === 14) {
                return sprintf(
                    '%s.%s.%s/%s-%s',
                    substr($clean, 0, 2),
                    substr($clean, 2, 3),
                    substr($clean, 5, 3),
                    substr($clean, 8, 4),
                    substr($clean, 12, 2)
                );
            }
        }

        return mb_substr($document, 0, 20);
    }

    private function isValidDocument(string $document, string $type): bool
    {
        if ($type === 'cpf') {
            $digits = preg_replace('/\D+/', '', $document) ?? '';

            return strlen($digits) === 11 && count(array_unique(str_split($digits))) > 1;
        }

        if ($type === 'cnpj') {
            return Cnpj::validate($document);
        }

        return false;
    }

    private function uf(mixed $value): ?string
    {
        $uf = strtoupper(preg_replace('/[^A-Z]/i', '', (string) $value) ?? '');

        return strlen($uf) === 2 ? $uf : null;
    }
}
