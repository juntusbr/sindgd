<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Core\Logger;
use App\Security\Permissions;
use OpenApi\Attributes as OA;
use PDO;
use PDOException;
use Throwable;

final class BankInfraController extends Controller
{
    #[OA\Get(
        path: '/api/master-data/banks',
        operationId: 'bankInfraBanksList',
        summary: 'Listar bancos cadastrados',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Bancos retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function banksList(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, code_febraban, name, logo_path, status
             FROM banks
             WHERE tenant_id = :tenant_id
             ORDER BY code_febraban ASC, name ASC'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user)]);

        $rows = array_map(static function (array $row): array {
            $row['logo_path'] = BankProviderRegistry::defaultLogoPath($row['code_febraban']);
            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));

        $this->respond(true, $rows, 'Bancos carregados.');
    }

    #[OA\Post(
        path: '/api/master-data/banks',
        operationId: 'bankInfraBanksStore',
        summary: 'Cadastrar novo banco',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code_febraban', 'name'],
                properties: [
                    new OA\Property(property: 'code_febraban', type: 'string', description: '3 digitos', example: '001'),
                    new OA\Property(property: 'name',          type: 'string', example: 'Banco do Brasil'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Banco criado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Codigo FEBRABAN invalido ou nome ausente.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function banksStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $code = $this->onlyDigits((string) ($payload['code_febraban'] ?? ''), 3);
        $name = trim((string) ($payload['name'] ?? ''));

        if (!$this->isValidFebraban($code) || $name === '') {
            $this->respond(false, [], 'Código FEBRABAN com 3 dígitos e nome são obrigatórios.', 422);
            return;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                'INSERT INTO banks (tenant_id, code_febraban, name, logo_path)
                 VALUES (:tenant_id, :code_febraban, :name, :logo_path)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'code_febraban' => $code,
                'name' => $name,
                'logo_path' => null,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar o banco. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $id = (int) Database::getInstance()->getConnection()->lastInsertId();
        $new = ['code_febraban' => $code, 'name' => $name];
        $this->auditLog('CREATE', 'banks', $id, [], $new, $tenantId);
        Logger::write('Banco criado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, ['id' => $id], 'Banco cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/banks',
        operationId: 'bankInfraBanksUpdate',
        summary: 'Atualizar banco',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code_febraban', 'name'],
                properties: [
                    new OA\Property(property: 'code_febraban', type: 'string'),
                    new OA\Property(property: 'name',          type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Banco atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Banco nao encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function banksUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $code = $this->onlyDigits((string) ($payload['code_febraban'] ?? ''), 3);
        $name = trim((string) ($payload['name'] ?? ''));

        if ($id === 0 || !$this->isValidFebraban($code) || $name === '') {
            $this->respond(false, [], 'ID, código FEBRABAN com 3 dígitos e nome são obrigatórios.', 422);
            return;
        }

        $old = $this->fetchOne('banks', $id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Banco não encontrado.', 404);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE banks
                 SET code_febraban = :code_febraban, name = :name
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'code_febraban' => $code,
                'name' => $name,
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível atualizar o banco. Verifique duplicidade.', 422);
            return;
        }

        $new = ['code_febraban' => $code, 'name' => $name];
        $this->auditLog('UPDATE', 'banks', $id, $old, $new, $tenantId);
        Logger::write('Banco atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Banco atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/banks/status',
        operationId: 'bankInfraBanksToggleStatus',
        summary: 'Ativar ou inativar banco',
        tags: ['Infraestrutura Bancaria'],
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
    public function banksToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('banks', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/banks',
        operationId: 'bankInfraBanksDestroy',
        summary: 'Inativar banco',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Banco inativado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Banco em uso por agencias.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function banksDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('banks', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Get(
        path: '/api/master-data/bank-branches',
        operationId: 'bankInfraBranchesList',
        summary: 'Listar agencias bancarias',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Agencias retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function branchesList(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT bank_branches.id, bank_branches.bank_id, bank_branches.code, bank_branches.digit,
                    bank_branches.name, bank_branches.contact_name, bank_branches.phone,
                    bank_branches.status,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
             FROM bank_branches
             INNER JOIN banks ON banks.id = bank_branches.bank_id AND banks.tenant_id = bank_branches.tenant_id
             WHERE bank_branches.tenant_id = :tenant_id
             ORDER BY banks.code_febraban ASC, bank_branches.code ASC'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user)]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Agências carregadas.');
    }

    #[OA\Post(
        path: '/api/master-data/bank-branches',
        operationId: 'bankInfraBranchesStore',
        summary: 'Cadastrar nova agencia bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_id', 'code'],
                properties: [
                    new OA\Property(property: 'bank_id',      type: 'integer'),
                    new OA\Property(property: 'code',         type: 'string', description: 'Codigo da agencia (somente digitos)'),
                    new OA\Property(property: 'digit',        type: 'string', nullable: true),
                    new OA\Property(property: 'name',         type: 'string', nullable: true),
                    new OA\Property(property: 'contact_name', type: 'string', nullable: true),
                    new OA\Property(property: 'phone',        type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Agencia criada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Banco ou codigo de agencia ausentes.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function branchesStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $bankId = (int) ($payload['bank_id'] ?? 0);
        $code = $this->onlyDigits((string) ($payload['code'] ?? ''), 20);
        $digit = $this->cleanBankText((string) ($payload['digit'] ?? ''), 5);
        $name = trim((string) ($payload['name'] ?? ''));
        $contactName = $this->cleanHumanText((string) ($payload['contact_name'] ?? ''), 120);
        $phone = $this->cleanPhone((string) ($payload['phone'] ?? ''), 30);

        if (!$this->bankBelongsToTenant($bankId, $tenantId)) {
            $this->respond(false, [], 'Banco inválido para este tenant.', 422);
            return;
        }

        if ($code === '' || $name === '') {
            $this->respond(false, [], 'Banco, código da agência e nome são obrigatórios.', 422);
            return;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                'INSERT INTO bank_branches (tenant_id, bank_id, code, digit, name, contact_name, phone)
                 VALUES (:tenant_id, :bank_id, :code, :digit, :name, :contact_name, :phone)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'bank_id' => $bankId,
                'code' => $code,
                'digit' => $digit,
                'name' => $name,
                'contact_name' => $contactName !== '' ? $contactName : null,
                'phone' => $phone !== '' ? $phone : null,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar a agência. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $id = (int) Database::getInstance()->getConnection()->lastInsertId();
        $new = [
            'bank_id' => $bankId,
            'code' => $code,
            'digit' => $digit,
            'name' => $name,
            'contact_name' => $contactName !== '' ? $contactName : null,
            'phone' => $phone !== '' ? $phone : null,
        ];
        $this->auditLog('CREATE', 'bank_branches', $id, [], $new, $tenantId);
        Logger::write('Agência criada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, ['id' => $id], 'Agência cadastrada com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/bank-branches',
        operationId: 'bankInfraBranchesUpdate',
        summary: 'Atualizar agencia bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_id', 'code'],
                properties: [
                    new OA\Property(property: 'bank_id',      type: 'integer'),
                    new OA\Property(property: 'code',         type: 'string'),
                    new OA\Property(property: 'digit',        type: 'string', nullable: true),
                    new OA\Property(property: 'name',         type: 'string', nullable: true),
                    new OA\Property(property: 'contact_name', type: 'string', nullable: true),
                    new OA\Property(property: 'phone',        type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Agencia atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Agencia nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function branchesUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $bankId = (int) ($payload['bank_id'] ?? 0);
        $code = $this->onlyDigits((string) ($payload['code'] ?? ''), 20);
        $digit = $this->cleanBankText((string) ($payload['digit'] ?? ''), 5);
        $name = trim((string) ($payload['name'] ?? ''));
        $contactName = $this->cleanHumanText((string) ($payload['contact_name'] ?? ''), 120);
        $phone = $this->cleanPhone((string) ($payload['phone'] ?? ''), 30);

        if ($id === 0 || !$this->bankBelongsToTenant($bankId, $tenantId) || $code === '' || $name === '') {
            $this->respond(false, [], 'ID, banco, código da agência e nome são obrigatórios.', 422);
            return;
        }

        $old = $this->fetchOne('bank_branches', $id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Agência não encontrada.', 404);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE bank_branches
                 SET bank_id = :bank_id, code = :code, digit = :digit, name = :name,
                     contact_name = :contact_name, phone = :phone
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'bank_id' => $bankId,
                'code' => $code,
                'digit' => $digit,
                'name' => $name,
                'contact_name' => $contactName !== '' ? $contactName : null,
                'phone' => $phone !== '' ? $phone : null,
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível atualizar a agência. Verifique duplicidade.', 422);
            return;
        }

        $new = [
            'bank_id' => $bankId,
            'code' => $code,
            'digit' => $digit,
            'name' => $name,
            'contact_name' => $contactName !== '' ? $contactName : null,
            'phone' => $phone !== '' ? $phone : null,
        ];
        $this->auditLog('UPDATE', 'bank_branches', $id, $old, $new, $tenantId);
        Logger::write('Agência atualizada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Agência atualizada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/bank-branches/status',
        operationId: 'bankInfraBranchesToggleStatus',
        summary: 'Ativar ou inativar agencia bancaria',
        tags: ['Infraestrutura Bancaria'],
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
    public function branchesToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('bank_branches', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/bank-branches',
        operationId: 'bankInfraBranchesDestroy',
        summary: 'Inativar agencia bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Agencia inativada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Agencia em uso por contas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function branchesDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('bank_branches', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Get(
        path: '/api/master-data/bank-accounts',
        operationId: 'bankInfraAccountsList',
        summary: 'Listar contas bancarias',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Contas retornadas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountsList(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT bank_accounts.id, bank_accounts.branch_id, bank_accounts.number, bank_accounts.digit,
                    bank_accounts.account_type, bank_accounts.agreement_code, bank_accounts.sicoob_contract, bank_accounts.purpose,
                    bank_accounts.wallet_code, bank_accounts.wallet_variation, bank_accounts.boleto_fee,
                    bank_accounts.boleto_registration_enabled,
                    bank_accounts.bolepix_enabled, bank_accounts.pix_key, bank_accounts.pix_key_type,
                    bank_accounts.pix_expiration_seconds,
                    bank_accounts.caixa_sitcs_enabled, bank_accounts.caixa_sitcs_entity_type,
                    bank_accounts.caixa_sitcs_union_code_5, bank_accounts.caixa_sitcs_union_digit,
                    bank_accounts.caixa_sitcs_payment_type,
                    bank_accounts.caixa_sitcs_min_amount, bank_accounts.caixa_sitcs_max_amount,
                    bank_accounts.next_batch_number, bank_accounts.next_boleto_number, bank_accounts.status,
                    bank_branches.bank_id, bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    bank_branches.name AS branch_name,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name
             FROM bank_accounts
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = bank_accounts.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = bank_accounts.tenant_id
             WHERE bank_accounts.tenant_id = :tenant_id
             ORDER BY banks.code_febraban ASC, bank_branches.code ASC, bank_accounts.number ASC'
        );
        $statement->execute(['tenant_id' => $this->tenantId($user)]);

        $this->respond(true, $statement->fetchAll(PDO::FETCH_ASSOC), 'Contas carregadas.');
    }

    #[OA\Post(
        path: '/api/master-data/bank-accounts',
        operationId: 'bankInfraAccountsStore',
        summary: 'Cadastrar nova conta bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['branch_id', 'number', 'account_type'],
                properties: [
                    new OA\Property(property: 'branch_id',                  type: 'integer'),
                    new OA\Property(property: 'number',                     type: 'string'),
                    new OA\Property(property: 'digit',                      type: 'string', nullable: true),
                    new OA\Property(property: 'account_type',               type: 'string', enum: ['checking', 'savings', 'unused']),
                    new OA\Property(property: 'agreement_code',             type: 'string', nullable: true),
                    new OA\Property(property: 'wallet_code',                type: 'string', nullable: true),
                    new OA\Property(property: 'wallet_variation',           type: 'string', nullable: true),
                    new OA\Property(property: 'purpose',                    type: 'string', nullable: true),
                    new OA\Property(property: 'boleto_fee',                 type: 'number', nullable: true),
                    new OA\Property(property: 'boleto_registration_enabled',type: 'boolean'),
                    new OA\Property(property: 'bolepix_enabled',            type: 'boolean'),
                    new OA\Property(property: 'pix_key_type',               type: 'string', nullable: true),
                    new OA\Property(property: 'pix_key',                    type: 'string', nullable: true),
                    new OA\Property(property: 'pix_expiration_seconds',     type: 'integer', nullable: true),
                    new OA\Property(property: 'next_batch_number',          type: 'integer', nullable: true),
                    new OA\Property(property: 'next_boleto_number',         type: 'integer', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Conta criada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados invalidos.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountsStore(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $number = $this->cleanBankText((string) ($payload['number'] ?? ''), 30);
        $digit = $this->cleanBankText((string) ($payload['digit'] ?? ''), 5);
        $accountType = (string) ($payload['account_type'] ?? 'checking');
        $agreementCode = $this->cleanBankText((string) ($payload['agreement_code'] ?? ''), 60);
        $sicoobContract = $this->cleanBankText((string) ($payload['sicoob_contract'] ?? ''), 30);
        $walletCode = $this->cleanBankText((string) ($payload['wallet_code'] ?? ''), 30);
        $walletVariation = $this->cleanBankText((string) ($payload['wallet_variation'] ?? ''), 30);
        $purpose = trim((string) ($payload['purpose'] ?? ''));
        $boletoFee = max(0.0, (float) ($payload['boleto_fee'] ?? 0));
        $boletoRegistrationEnabled = !empty($payload['boleto_registration_enabled']) ? 1 : 0;
        $bolepixEnabled = !empty($payload['bolepix_enabled']) ? 1 : 0;
        $pixKeyType = $this->normalizePixKeyType((string) ($payload['pix_key_type'] ?? ''));
        $pixKey = $this->normalizePixKey((string) ($payload['pix_key'] ?? ''), $pixKeyType);
        $pixExpirationSeconds = $this->positiveInt($payload['pix_expiration_seconds'] ?? 86400);
        $sitcs = $this->normalizeSitcsPayload($payload);
        $nextBatchNumber = $this->positiveInt($payload['next_batch_number'] ?? 1);
        $nextBoletoNumber = $this->positiveInt($payload['next_boleto_number'] ?? 1);

        if (!$this->branchBelongsToTenant($branchId, $tenantId)) {
            $this->respond(false, [], 'Agência inválida para este tenant.', 422);
            return;
        }

        if ($number === '' || !$this->isValidAccountType($accountType) || $purpose === '') {
            $this->respond(false, [], 'Agência, número, tipo e finalidade são obrigatórios.', 422);
            return;
        }

        if ($nextBatchNumber === 0 || $nextBoletoNumber === 0) {
            $this->respond(false, [], 'Próxima remessa/instrução bancária e próximo boleto devem ser inteiros positivos.', 422);
            return;
        }

        if (!$this->isValidPixConfiguration($bolepixEnabled, $pixKeyType, $pixKey)) {
            $this->respond(false, [], 'Informe uma chave Pix válida para ativar Bolepix nesta conta.', 422);
            return;
        }

        $branchFebraban = $this->branchFebrabanCode($branchId, $tenantId);
        if (!$this->isValidSitcsConfiguration($sitcs, $branchFebraban, $agreementCode)) {
            $this->respond(false, [], 'Guias SITCS só podem ser habilitadas em conta Caixa 104, com convênio/código beneficiário de 7 dígitos, tipo de entidade, código sindical de 5 dígitos e dígito do código sindical.', 422);
            return;
        }

        if ($pixExpirationSeconds === 0) {
            $pixExpirationSeconds = 86400;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                'INSERT INTO bank_accounts
                    (tenant_id, branch_id, number, digit, account_type, agreement_code, sicoob_contract, wallet_code,
                     wallet_variation, purpose, boleto_fee, boleto_registration_enabled, bolepix_enabled,
                     pix_key, pix_key_type, pix_expiration_seconds, caixa_sitcs_enabled,
                     caixa_sitcs_entity_type, caixa_sitcs_union_code_5, caixa_sitcs_union_digit, caixa_sitcs_payment_type,
                     caixa_sitcs_min_amount, caixa_sitcs_max_amount, next_batch_number, next_boleto_number)
                 VALUES
                    (:tenant_id, :branch_id, :number, :digit, :account_type, :agreement_code, :sicoob_contract, :wallet_code,
                     :wallet_variation, :purpose, :boleto_fee, :boleto_registration_enabled, :bolepix_enabled,
                     :pix_key, :pix_key_type, :pix_expiration_seconds, :caixa_sitcs_enabled,
                     :caixa_sitcs_entity_type, :caixa_sitcs_union_code_5, :caixa_sitcs_union_digit, :caixa_sitcs_payment_type,
                     :caixa_sitcs_min_amount, :caixa_sitcs_max_amount, :next_batch_number, :next_boleto_number)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'number' => $number,
                'digit' => $digit,
                'account_type' => $accountType,
                'agreement_code' => $agreementCode !== '' ? $agreementCode : null,
                'sicoob_contract' => $sicoobContract !== '' ? $sicoobContract : null,
                'wallet_code' => $walletCode !== '' ? $walletCode : null,
                'wallet_variation' => $walletVariation !== '' ? $walletVariation : null,
                'purpose' => $purpose,
                'boleto_fee' => $boletoFee,
                'boleto_registration_enabled' => $boletoRegistrationEnabled,
                'bolepix_enabled' => $bolepixEnabled,
                'pix_key' => $pixKey !== '' ? $pixKey : null,
                'pix_key_type' => $pixKeyType !== '' ? $pixKeyType : null,
                'pix_expiration_seconds' => $pixExpirationSeconds,
                'caixa_sitcs_enabled' => $sitcs['enabled'],
                'caixa_sitcs_entity_type' => $sitcs['entity_type'],
                'caixa_sitcs_union_code_5' => $sitcs['union_code_5'],
                'caixa_sitcs_union_digit' => $sitcs['union_digit'],
                'caixa_sitcs_payment_type' => $sitcs['payment_type'],
                'caixa_sitcs_min_amount' => $sitcs['min_amount'],
                'caixa_sitcs_max_amount' => $sitcs['max_amount'],
                'next_batch_number' => $nextBatchNumber,
                'next_boleto_number' => $nextBoletoNumber,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível salvar a conta. Verifique duplicidade e dados informados.', 422);
            return;
        }

        $id = (int) Database::getInstance()->getConnection()->lastInsertId();
        $new = [
            'branch_id' => $branchId,
            'number' => $number,
            'digit' => $digit,
            'account_type' => $accountType,
            'agreement_code' => $agreementCode !== '' ? $agreementCode : null,
            'sicoob_contract' => $sicoobContract !== '' ? $sicoobContract : null,
            'wallet_code' => $walletCode !== '' ? $walletCode : null,
            'wallet_variation' => $walletVariation !== '' ? $walletVariation : null,
            'purpose' => $purpose,
            'boleto_fee' => $boletoFee,
            'boleto_registration_enabled' => $boletoRegistrationEnabled,
            'bolepix_enabled' => $bolepixEnabled,
            'pix_key' => $pixKey !== '' ? $pixKey : null,
            'pix_key_type' => $pixKeyType !== '' ? $pixKeyType : null,
            'pix_expiration_seconds' => $pixExpirationSeconds,
            'caixa_sitcs_enabled' => $sitcs['enabled'],
            'caixa_sitcs_entity_type' => $sitcs['entity_type'],
            'caixa_sitcs_union_code_5' => $sitcs['union_code_5'],
            'caixa_sitcs_union_digit' => $sitcs['union_digit'],
            'caixa_sitcs_payment_type' => $sitcs['payment_type'],
            'caixa_sitcs_min_amount' => $sitcs['min_amount'],
            'caixa_sitcs_max_amount' => $sitcs['max_amount'],
            'next_batch_number' => $nextBatchNumber,
            'next_boleto_number' => $nextBoletoNumber,
        ];
        $this->auditLog('CREATE', 'bank_accounts', $id, [], $new, $tenantId);
        Logger::write('Conta bancária criada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, ['id' => $id], 'Conta cadastrada com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/master-data/bank-accounts',
        operationId: 'bankInfraAccountsUpdate',
        summary: 'Atualizar conta bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['branch_id', 'number', 'account_type'],
                properties: [
                    new OA\Property(property: 'branch_id',                  type: 'integer'),
                    new OA\Property(property: 'number',                     type: 'string'),
                    new OA\Property(property: 'digit',                      type: 'string', nullable: true),
                    new OA\Property(property: 'account_type',               type: 'string', enum: ['checking', 'savings', 'unused']),
                    new OA\Property(property: 'agreement_code',             type: 'string', nullable: true),
                    new OA\Property(property: 'wallet_code',                type: 'string', nullable: true),
                    new OA\Property(property: 'wallet_variation',           type: 'string', nullable: true),
                    new OA\Property(property: 'purpose',                    type: 'string', nullable: true),
                    new OA\Property(property: 'boleto_fee',                 type: 'number', nullable: true),
                    new OA\Property(property: 'boleto_registration_enabled',type: 'boolean'),
                    new OA\Property(property: 'bolepix_enabled',            type: 'boolean'),
                    new OA\Property(property: 'pix_key_type',               type: 'string', nullable: true),
                    new OA\Property(property: 'pix_key',                    type: 'string', nullable: true),
                    new OA\Property(property: 'pix_expiration_seconds',     type: 'integer', nullable: true),
                    new OA\Property(property: 'next_batch_number',          type: 'integer', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Conta atualizada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Conta nao encontrada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountsUpdate(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $id = $this->resolveId($params);
        $payload = $this->jsonPayload();
        $tenantId = $this->tenantId($user);
        $branchId = (int) ($payload['branch_id'] ?? 0);
        $number = $this->cleanBankText((string) ($payload['number'] ?? ''), 30);
        $digit = $this->cleanBankText((string) ($payload['digit'] ?? ''), 5);
        $accountType = (string) ($payload['account_type'] ?? 'checking');
        $agreementCode = $this->cleanBankText((string) ($payload['agreement_code'] ?? ''), 60);
        $sicoobContract = $this->cleanBankText((string) ($payload['sicoob_contract'] ?? ''), 30);
        $walletCode = $this->cleanBankText((string) ($payload['wallet_code'] ?? ''), 30);
        $walletVariation = $this->cleanBankText((string) ($payload['wallet_variation'] ?? ''), 30);
        $purpose = trim((string) ($payload['purpose'] ?? ''));
        $boletoFee = max(0.0, (float) ($payload['boleto_fee'] ?? 0));
        $boletoRegistrationEnabled = !empty($payload['boleto_registration_enabled']) ? 1 : 0;
        $bolepixEnabled = !empty($payload['bolepix_enabled']) ? 1 : 0;
        $pixKeyType = $this->normalizePixKeyType((string) ($payload['pix_key_type'] ?? ''));
        $pixKey = $this->normalizePixKey((string) ($payload['pix_key'] ?? ''), $pixKeyType);
        $pixExpirationSeconds = $this->positiveInt($payload['pix_expiration_seconds'] ?? 86400);
        $sitcs = $this->normalizeSitcsPayload($payload);
        $nextBatchNumber = $this->positiveInt($payload['next_batch_number'] ?? 1);
        $nextBoletoNumber = $this->positiveInt($payload['next_boleto_number'] ?? 1);

        if ($id === 0 || !$this->branchBelongsToTenant($branchId, $tenantId) || $number === '' || !$this->isValidAccountType($accountType) || $purpose === '') {
            $this->respond(false, [], 'ID, agência, número, tipo e finalidade são obrigatórios.', 422);
            return;
        }

        if ($nextBatchNumber === 0 || $nextBoletoNumber === 0) {
            $this->respond(false, [], 'Próxima remessa/instrução bancária e próximo boleto devem ser inteiros positivos.', 422);
            return;
        }

        if (!$this->isValidPixConfiguration($bolepixEnabled, $pixKeyType, $pixKey)) {
            $this->respond(false, [], 'Informe uma chave Pix válida para ativar Bolepix nesta conta.', 422);
            return;
        }

        $branchFebraban = $this->branchFebrabanCode($branchId, $tenantId);
        if (!$this->isValidSitcsConfiguration($sitcs, $branchFebraban, $agreementCode)) {
            $this->respond(false, [], 'Guias SITCS só podem ser habilitadas em conta Caixa 104, com convênio/código beneficiário de 7 dígitos, tipo de entidade, código sindical de 5 dígitos e dígito do código sindical.', 422);
            return;
        }

        if ($pixExpirationSeconds === 0) {
            $pixExpirationSeconds = 86400;
        }

        $old = $this->fetchOne('bank_accounts', $id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Conta não encontrada.', 404);
            return;
        }

        try {
            Database::getInstance()->getConnection()->prepare(
                'UPDATE bank_accounts
                 SET branch_id = :branch_id, number = :number, digit = :digit,
                     account_type = :account_type, agreement_code = :agreement_code,
                     sicoob_contract = :sicoob_contract,
                     wallet_code = :wallet_code, wallet_variation = :wallet_variation,
                     purpose = :purpose, boleto_fee = :boleto_fee,
                     boleto_registration_enabled = :boleto_registration_enabled,
                     bolepix_enabled = :bolepix_enabled,
                     pix_key = :pix_key, pix_key_type = :pix_key_type,
                     pix_expiration_seconds = :pix_expiration_seconds,
                     caixa_sitcs_enabled = :caixa_sitcs_enabled,
                     caixa_sitcs_entity_type = :caixa_sitcs_entity_type,
                     caixa_sitcs_union_code_5 = :caixa_sitcs_union_code_5,
                     caixa_sitcs_union_digit = :caixa_sitcs_union_digit,
                     caixa_sitcs_payment_type = :caixa_sitcs_payment_type,
                     caixa_sitcs_min_amount = :caixa_sitcs_min_amount,
                     caixa_sitcs_max_amount = :caixa_sitcs_max_amount,
                     next_batch_number = :next_batch_number, next_boleto_number = :next_boleto_number
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'branch_id' => $branchId,
                'number' => $number,
                'digit' => $digit,
                'account_type' => $accountType,
                'agreement_code' => $agreementCode !== '' ? $agreementCode : null,
                'sicoob_contract' => $sicoobContract !== '' ? $sicoobContract : null,
                'wallet_code' => $walletCode !== '' ? $walletCode : null,
                'wallet_variation' => $walletVariation !== '' ? $walletVariation : null,
                'purpose' => $purpose,
                'boleto_fee' => $boletoFee,
                'boleto_registration_enabled' => $boletoRegistrationEnabled,
                'bolepix_enabled' => $bolepixEnabled,
                'pix_key' => $pixKey !== '' ? $pixKey : null,
                'pix_key_type' => $pixKeyType !== '' ? $pixKeyType : null,
                'pix_expiration_seconds' => $pixExpirationSeconds,
                'caixa_sitcs_enabled' => $sitcs['enabled'],
                'caixa_sitcs_entity_type' => $sitcs['entity_type'],
                'caixa_sitcs_union_code_5' => $sitcs['union_code_5'],
                'caixa_sitcs_union_digit' => $sitcs['union_digit'],
                'caixa_sitcs_payment_type' => $sitcs['payment_type'],
                'caixa_sitcs_min_amount' => $sitcs['min_amount'],
                'caixa_sitcs_max_amount' => $sitcs['max_amount'],
                'next_batch_number' => $nextBatchNumber,
                'next_boleto_number' => $nextBoletoNumber,
                'id' => $id,
                'tenant_id' => $tenantId,
            ]);
        } catch (Throwable) {
            $this->respond(false, [], 'Não foi possível atualizar a conta. Verifique duplicidade.', 422);
            return;
        }

        $new = [
            'branch_id' => $branchId,
            'number' => $number,
            'digit' => $digit,
            'account_type' => $accountType,
            'agreement_code' => $agreementCode !== '' ? $agreementCode : null,
            'sicoob_contract' => $sicoobContract !== '' ? $sicoobContract : null,
            'wallet_code' => $walletCode !== '' ? $walletCode : null,
            'wallet_variation' => $walletVariation !== '' ? $walletVariation : null,
            'purpose' => $purpose,
            'boleto_fee' => $boletoFee,
            'boleto_registration_enabled' => $boletoRegistrationEnabled,
            'bolepix_enabled' => $bolepixEnabled,
            'pix_key' => $pixKey !== '' ? $pixKey : null,
            'pix_key_type' => $pixKeyType !== '' ? $pixKeyType : null,
            'pix_expiration_seconds' => $pixExpirationSeconds,
            'caixa_sitcs_enabled' => $sitcs['enabled'],
            'caixa_sitcs_entity_type' => $sitcs['entity_type'],
            'caixa_sitcs_union_code_5' => $sitcs['union_code_5'],
            'caixa_sitcs_union_digit' => $sitcs['union_digit'],
            'caixa_sitcs_payment_type' => $sitcs['payment_type'],
            'caixa_sitcs_min_amount' => $sitcs['min_amount'],
            'caixa_sitcs_max_amount' => $sitcs['max_amount'],
            'next_batch_number' => $nextBatchNumber,
            'next_boleto_number' => $nextBoletoNumber,
        ];
        $this->auditLog('UPDATE', 'bank_accounts', $id, $old, $new, $tenantId);
        Logger::write('Conta bancária atualizada', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Conta atualizada com sucesso.');
    }

    #[OA\Patch(
        path: '/api/master-data/bank-accounts/status',
        operationId: 'bankInfraAccountsToggleStatus',
        summary: 'Ativar ou inativar conta bancaria',
        tags: ['Infraestrutura Bancaria'],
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
    public function accountsToggleStatus(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->toggleStatus('bank_accounts', $this->resolveId($params), $this->tenantId($user));
    }

    #[OA\Delete(
        path: '/api/master-data/bank-accounts',
        operationId: 'bankInfraAccountsDestroy',
        summary: 'Inativar conta bancaria',
        tags: ['Infraestrutura Bancaria'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Conta inativada.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Conta em uso por boletos ou remessas.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountsDestroy(array $params): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $this->destroy('bank_accounts', $this->resolveId($params), $this->tenantId($user));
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

    private function fetchOne(string $table, int $id, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function toggleStatus(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $record = $this->fetchOne($table, $id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $status = isset($payload['status']) ? (int) (bool) $payload['status'] : null;

        if ($status === null) {
            $this->respond(false, [], 'Status inválido.', 422);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            "UPDATE {$table} SET status = :status WHERE id = :id AND tenant_id = :tenant_id"
        )->execute(['status' => $status, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->auditLog('STATUS_CHANGE', $table, $id, ['status' => (int) $record['status']], ['status' => $status], $tenantId);
        Logger::write('Status de infraestrutura bancária alterado', 'INFO', ['table' => $table, 'id' => $id, 'status' => $status, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Status atualizado.');
    }

    private function destroy(string $table, int $id, int $tenantId): void
    {
        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $record = $this->fetchOne($table, $id, $tenantId);

        if ($record === null) {
            $this->respond(false, [], 'Registro não encontrado.', 404);
            return;
        }

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                "UPDATE {$table} SET status = 0 WHERE id = :id AND tenant_id = :tenant_id"
            );
            $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        } catch (PDOException $e) {
            Logger::write('Erro ao inativar infraestrutura bancária', 'ERROR', ['table' => $table, 'id' => $id, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro ao inativar o registro.', 500);
            return;
        }

        $this->auditLog('INACTIVATE', $table, $id, $record, ['status' => 0], $tenantId);
        Logger::write('Registro de infraestrutura bancária inativado', 'INFO', ['table' => $table, 'id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Registro inativado com sucesso.');
    }

    private function bankBelongsToTenant(int $bankId, int $tenantId): bool
    {
        if ($bankId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM banks WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['id' => $bankId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function branchBelongsToTenant(int $branchId, int $tenantId): bool
    {
        if ($branchId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM bank_branches WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['id' => $branchId, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function branchFebrabanCode(int $branchId, int $tenantId): string
    {
        if ($branchId <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT banks.code_febraban
             FROM bank_branches
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = bank_branches.tenant_id
             WHERE bank_branches.id = :id
                AND bank_branches.tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $branchId, 'tenant_id' => $tenantId]);

        return (string) ($statement->fetchColumn() ?: '');
    }

    private function isValidFebraban(string $value): bool
    {
        return (bool) preg_match('/^\d{3}$/', $value);
    }

    private function isValidAccountType(string $value): bool
    {
        return in_array($value, ['checking', 'investment', 'unused'], true);
    }

    private function onlyDigits(string $value, int $maxLength): string
    {
        $cleaned = preg_replace('/\D+/', '', $value);

        return substr($cleaned ?? '', 0, $maxLength);
    }

    private function cleanBankText(string $value, int $maxLength): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9.\-\/]/', '', $value);

        return substr(trim($cleaned ?? ''), 0, $maxLength);
    }

    private function cleanHumanText(string $value, int $maxLength): string
    {
        return substr(trim(strip_tags($value)), 0, $maxLength);
    }

    private function cleanPhone(string $value, int $maxLength): string
    {
        $cleaned = preg_replace('/[^0-9()+\-\s]/', '', $value);

        return substr(trim($cleaned ?? ''), 0, $maxLength);
    }

    private function cleanLogoPath(mixed $value): ?string
    {
        $path = trim((string) ($value ?? ''));

        if ($path === '') {
            return null;
        }

        if (strlen($path) > 255 || preg_match('/[<>"\']/', $path) === 1) {
            return null;
        }

        if (preg_match('#^/assets/[A-Za-z0-9._/\-]+$#', $path) === 1) {
            return $path;
        }

        if (preg_match('#^https://[A-Za-z0-9._~:/?#\[\]@!$&()*+,;=%\-]+$#', $path) === 1) {
            return $path;
        }

        return null;
    }

    private function normalizePixKeyType(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === 'evp') {
            return 'random';
        }

        return in_array($value, ['cpf', 'cnpj', 'email', 'phone', 'random'], true) ? $value : '';
    }

    private function normalizePixKey(string $value, string $type): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (in_array($type, ['cpf', 'cnpj'], true)) {
            return substr(preg_replace('/\D+/', '', $value) ?? '', 0, $type === 'cpf' ? 11 : 14);
        }

        if ($type === 'phone') {
            return substr(preg_replace('/[^0-9+]/', '', $value) ?? '', 0, 20);
        }

        if ($type === 'email') {
            return substr(strtolower($value), 0, 140);
        }

        if ($type === 'random') {
            return substr(preg_replace('/[^A-Za-z0-9.\-]/', '', $value) ?? '', 0, 140);
        }

        return substr(strip_tags($value), 0, 140);
    }

    private function isValidPixConfiguration(int $enabled, string $type, string $key): bool
    {
        if ($enabled === 0) {
            return true;
        }

        if ($type === '' || $key === '') {
            return false;
        }

        return match ($type) {
            'cpf' => (bool) preg_match('/^\d{11}$/', $key),
            'cnpj' => (bool) preg_match('/^\d{14}$/', $key),
            'email' => filter_var($key, FILTER_VALIDATE_EMAIL) !== false,
            'phone' => (bool) preg_match('/^\+?\d{10,15}$/', $key),
            'random' => (bool) preg_match('/^[A-Za-z0-9.\-]{20,140}$/', $key),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{enabled:int, entity_type:?string, union_code_5:?string, union_digit:?string, payment_type:string, min_amount:?float, max_amount:?float}
     */
    private function normalizeSitcsPayload(array $payload): array
    {
        $enabled = !empty($payload['caixa_sitcs_enabled']) ? 1 : 0;
        $paymentType = (string) ($payload['caixa_sitcs_payment_type'] ?? 'fixed');
        if (!in_array($paymentType, ['fixed', 'any', 'range'], true)) {
            $paymentType = 'fixed';
        }

        if ($enabled === 0) {
            return [
                'enabled' => 0,
                'entity_type' => null,
                'union_code_5' => null,
                'union_digit' => null,
                'payment_type' => 'fixed',
                'min_amount' => null,
                'max_amount' => null,
            ];
        }

        $union = $this->normalizeSitcsUnionCode(
            (string) ($payload['caixa_sitcs_union_code_5'] ?? ''),
            (string) ($payload['caixa_sitcs_union_digit'] ?? '')
        );

        return [
            'enabled' => 1,
            'entity_type' => $this->onlyDigits((string) ($payload['caixa_sitcs_entity_type'] ?? ''), 1),
            'union_code_5' => $union['code'],
            'union_digit' => $union['digit'],
            'payment_type' => $paymentType,
            'min_amount' => $paymentType === 'range' ? max(0.0, (float) ($payload['caixa_sitcs_min_amount'] ?? 0)) : null,
            'max_amount' => $paymentType === 'range' ? max(0.0, (float) ($payload['caixa_sitcs_max_amount'] ?? 0)) : null,
        ];
    }

    /** @return array{code:string, digit:string} */
    private function normalizeSitcsUnionCode(string $codeValue, string $digitValue): array
    {
        $codeDigits = preg_replace('/\D+/', '', $codeValue) ?? '';
        $explicitDigit = $this->onlyDigits($digitValue, 1);

        if (strlen($codeDigits) > 5) {
            return [
                'code' => substr($codeDigits, -6, 5),
                'digit' => $explicitDigit !== '' ? $explicitDigit : substr($codeDigits, -1),
            ];
        }

        return [
            'code' => substr($codeDigits, 0, 5),
            'digit' => $explicitDigit,
        ];
    }

    /** @param array{enabled:int, entity_type:?string, union_code_5:?string, union_digit:?string, payment_type:string, min_amount:?float, max_amount:?float} $sitcs */
    private function isValidSitcsConfiguration(array $sitcs, string $branchFebraban, string $agreementCode): bool
    {
        if ($sitcs['enabled'] === 0) {
            return true;
        }

        if (BankProviderRegistry::normalizeFebraban($branchFebraban) !== BankProviderRegistry::FEBRABAN_CAIXA) {
            return false;
        }

        if (!preg_match('/^\d{7}$/', preg_replace('/\D+/', '', $agreementCode) ?? '')) {
            return false;
        }

        if (!preg_match('/^[1-5]$/', (string) $sitcs['entity_type'])) {
            return false;
        }

        if (!preg_match('/^\d{5}$/', (string) $sitcs['union_code_5'])) {
            return false;
        }

        if (!preg_match('/^\d$/', (string) $sitcs['union_digit'])) {
            return false;
        }

        if ($sitcs['payment_type'] === 'range') {
            return (float) $sitcs['min_amount'] > 0
                && (float) $sitcs['max_amount'] > 0
                && (float) $sitcs['max_amount'] >= (float) $sitcs['min_amount'];
        }

        return in_array($sitcs['payment_type'], ['fixed', 'any'], true);
    }

    private function positiveInt(mixed $value): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            return 0;
        }

        $number = (int) $value;

        return $number > 0 ? $number : 0;
    }
}
