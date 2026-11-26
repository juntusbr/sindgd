<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Services\BankingEligibilityService;
use App\Services\CompanyBankingReadinessService;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use PDOException;
use Throwable;

final class CompanyController extends Controller
{
    #[OA\Get(
        path: '/api/contribuintes',
        operationId: 'contribuintesList',
        summary: 'Listar contribuintes do tenant',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Lista retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/ContribuinteSummary')),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function list(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $pdo = Database::getInstance()->getConnection();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(10, min(100, (int) ($_GET['per_page'] ?? 50)));
        $offset = ($page - 1) * $perPage;
        $query = trim((string) ($_GET['q'] ?? ''));
        $id = (int) ($_GET['id'] ?? 0);

        $fromSql = ' FROM companies
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id
                AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
             WHERE companies.tenant_id = :tenant_id AND companies.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        if ($id > 0) {
            $fromSql .= ' AND companies.id = :id';
            $params['id'] = $id;
        }

        if (($_GET['legacy_import'] ?? '') !== '') {
            $fromSql .= ' AND companies.is_legacy_import = :legacy_import';
            $params['legacy_import'] = ((string) $_GET['legacy_import'] === '1') ? 1 : 0;
        }

        $qualityFlagAllowlist = [
            'cnpj_duplicate',
            'cnpj_duplicate_all_active',
            'cnpj_invalid_digit',
            'cnpj_missing',
            'duplicate_paid_collision_no_merge',
            CompanyBankingReadinessService::FLAG_BANK_BOLETO_INVALID,
            CompanyBankingReadinessService::FLAG_BANK_BOLETO_CNPJ_INVALID,
            CompanyBankingReadinessService::FLAG_BANK_BOLETO_ZIP_INVALID,
            CompanyBankingReadinessService::FLAG_BANK_BOLETO_ADDRESS_INCOMPLETE,
            ...BankingEligibilityService::sitcsFlagCodes(),
        ];
        $qualityFlag = (string) ($_GET['quality_flag'] ?? '');
        $groupedByDuplicate = in_array($qualityFlag, ['cnpj_duplicate', 'cnpj_duplicate_all_active'], true);
        $duplicateAllActive = $qualityFlag === 'cnpj_duplicate_all_active';

        $statusParam = (string) ($_GET['status'] ?? '');
        if ($statusParam !== '') {
            if ($duplicateAllActive) {
                // Grupos onde NENHUM membro é inativo — logo todos os membros são ativos.
                $fromSql .= ' AND companies.cnpj_duplicate_group NOT IN (
                    SELECT c2.cnpj_duplicate_group
                    FROM companies c2
                    WHERE c2.tenant_id = :tenant_id_dup
                      AND c2.deleted_at IS NULL
                      AND c2.cnpj_duplicate_group IS NOT NULL
                      AND c2.status = 0
                )';
                $params['tenant_id_dup'] = $tenantId;
            } elseif ($groupedByDuplicate) {
                // No modo agrupado filtra ao nível do grupo: inclui grupos com pelo menos 1 membro
                // no status pedido. Os demais membros (status oposto) ainda aparecem para comparação.
                $fromSql .= ' AND companies.cnpj_duplicate_group IN (
                    SELECT c2.cnpj_duplicate_group
                    FROM companies c2
                    WHERE c2.tenant_id = :tenant_id_dup
                      AND c2.deleted_at IS NULL
                      AND c2.cnpj_duplicate_group IS NOT NULL
                      AND c2.status = :status_dup
                )';
                $params['tenant_id_dup'] = $tenantId;
                $params['status_dup'] = $statusParam === '1' ? 1 : 0;
            } else {
                $fromSql .= ' AND companies.status = :status';
                $params['status'] = $statusParam === '1' ? 1 : 0;
            }
        }

        if ($groupedByDuplicate) {
            // Agrupado: traz também quem manteve o CNPJ real (sem flag), para comparação lado a lado.
            $fromSql .= ' AND companies.cnpj_duplicate_group IS NOT NULL';
        } elseif ($qualityFlag !== '' && in_array($qualityFlag, $qualityFlagAllowlist, true)) {
            $fromSql .= ' AND JSON_CONTAINS(companies.quality_flags, JSON_QUOTE(:quality_flag))';
            $params['quality_flag'] = $qualityFlag;
        }

        // E-mail do escritório vinculado: só conta se o escritório estiver ativo e tiver e-mail
        // resolvido (contato primário > geral) — mesma regra já usada no envio de boletos/mala
        // direta (escritório inativo nunca conta como "tem e-mail").
        $accountantEmailExpr = "(CASE WHEN accountants.status = 1 THEN COALESCE(
            (SELECT ac.email FROM accountant_contacts ac
             WHERE ac.accountant_id = companies.id_contador AND ac.tenant_id = companies.tenant_id AND ac.status = 1
             ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
            accountants.email
        ) ELSE NULL END)";
        $companyHasEmailExpr = "COALESCE(companies.email_1, '') <> ''";
        $accountantHasEmailExpr = "COALESCE({$accountantEmailExpr}, '') <> ''";
        // Contribuinte cujo e-mail bate com o de outro escritório (não o vinculado a ele) —
        // sinal de e-mail trocado/copiado errado, ou contribuinte que usa o e-mail de um
        // escritório diferente do que está formalmente registrado no cadastro.
        $unlinkedMatchExpr = "EXISTS (
            SELECT 1 FROM accountants other_acc
            LEFT JOIN accountant_contacts other_contact ON other_contact.accountant_id = other_acc.id
                AND other_contact.tenant_id = other_acc.tenant_id AND other_contact.status = 1
            WHERE other_acc.tenant_id = companies.tenant_id
                AND other_acc.deleted_at IS NULL
                AND other_acc.id <> COALESCE(companies.id_contador, 0)
                AND {$companyHasEmailExpr}
                AND (
                    LOWER(other_acc.email) = LOWER(companies.email_1)
                    OR LOWER(other_contact.email) = LOWER(companies.email_1)
                )
        )";

        $emailStatusAllowlist = ['incomunicavel', 'company_only', 'accountant_only', 'shared_with_unlinked_accountant'];
        $emailStatus = (string) ($_GET['email_status'] ?? '');

        if (in_array($emailStatus, $emailStatusAllowlist, true)) {
            if ($emailStatus === 'incomunicavel') {
                $fromSql .= " AND NOT ({$companyHasEmailExpr}) AND NOT ({$accountantHasEmailExpr})";
            } elseif ($emailStatus === 'company_only') {
                $fromSql .= " AND ({$companyHasEmailExpr}) AND NOT ({$accountantHasEmailExpr})";
            } elseif ($emailStatus === 'accountant_only') {
                $fromSql .= " AND NOT ({$companyHasEmailExpr}) AND ({$accountantHasEmailExpr})";
            } else {
                $fromSql .= " AND ({$unlinkedMatchExpr})";
            }
        }

        if ($query !== '') {
            $searchColumns = [
                'companies.razao_social',
                'companies.nome_fantasia',
                'companies.cnpj',
                'companies.external_code',
                'companies.phone',
                'companies.email_1',
                'companies.email_2',
                'companies.email_3',
                'accountants.name',
                'cities.name',
                'cities.uf',
                'regimes.name',
                'company_sizes.acronym',
                'company_sizes.name',
                'activities.cnae_code',
                'activities.description',
            ];
            $searchParts = [];
            foreach ($searchColumns as $index => $column) {
                $param = 'q' . $index;
                $searchParts[] = "{$column} LIKE :{$param}";
                $params[$param] = '%' . $query . '%';
            }

            $normalizedDocumentQuery = preg_replace('/[^A-Za-z0-9]/', '', $query) ?? '';
            if (mb_strlen($normalizedDocumentQuery) >= 3) {
                $searchParts[] = 'REPLACE(REPLACE(REPLACE(REPLACE(UPPER(companies.cnpj), ".", ""), "/", ""), "-", ""), " ", "") LIKE :q_document_digits';
                $params['q_document_digits'] = '%' . mb_strtoupper($normalizedDocumentQuery) . '%';
            }

            $fromSql .= ' AND (
                ' . implode(' OR ', $searchParts) . '
            )';
        }

        $sortableColumns = [
            'razao_social' => 'companies.razao_social',
            'cnpj' => 'companies.cnpj',
            'city_name' => 'cities.name',
            'main_activity_code' => 'activities.cnae_code',
            'status' => 'companies.status',
        ];
        $orderBy = $sortableColumns[(string) ($_GET['order_by'] ?? '')] ?? 'companies.id';
        $orderDir = mb_strtoupper((string) ($_GET['order_dir'] ?? '')) === 'ASC' ? 'ASC' : 'DESC';

        if ($groupedByDuplicate) {
            // Ordenação por grupo é obrigatória para a tela conseguir bandar (cabeçalho por grupo);
            // ignora qualquer order_by pedido e traz tudo numa página só (poucas centenas de linhas).
            $orderBy = 'companies.cnpj_duplicate_group';
            $orderDir = 'ASC';
            $page = 1;
            $perPage = 5000;
            $offset = 0;
        }

        $countStatement = $pdo->prepare('SELECT COUNT(*)' . $fromSql);
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $statement = $pdo->prepare(
            'SELECT companies.id, companies.cnpj, companies.ie, companies.nire,
                    companies.razao_social, companies.nome_fantasia, companies.address_data,
                    companies.phone, companies.email_1, companies.email_2, companies.email_3,
                    companies.zip_code, companies.address, companies.number,
                    companies.district, companies.complement, companies.registered_at,
                    companies.cancelled_at, companies.cancellation_reason, companies.notes,
                    companies.direct_mail_enabled, companies.cnpj_duplicate_group,
                    companies.id_contador AS escritorio_id, companies.status_repis, companies.city_id,
                    companies.regime_id, companies.company_size_id, companies.main_activity_id,
                    companies.capital_social, companies.quality_flags, companies.is_legacy_import,
                    companies.certificate_blocked, companies.status,
                    accountants.name AS escritorio_nome,
                    cities.name AS city_name, cities.uf AS city_uf,
                    regimes.name AS regime_name,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    activities.cnae_code AS main_activity_code,
                    activities.description AS main_activity_description,
                    ' . $unlinkedMatchExpr . ' AS email_matches_unlinked_accountant
             ' . $fromSql . "
             ORDER BY {$orderBy} {$orderDir}"
             . ($groupedByDuplicate ? ', (REPLACE(REPLACE(REPLACE(companies.cnpj,\'.\',\'\'),\'/\',\'\'),\'-\',\'\') = REPLACE(REPLACE(REPLACE(companies.cnpj_duplicate_group,\'.\',\'\'),\'/\',\'\'),\'-\',\'\')) DESC, companies.id ASC' : ', companies.id DESC') . '
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        $companies = $statement->fetchAll(PDO::FETCH_ASSOC);

        $this->appendRelationsAndFallbacks($companies, $tenantId);

        \App\Core\Router::json([
            'success' => true,
            'data' => $companies,
            'meta' => [
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                ],
            ],
            'message' => 'Contribuintes carregados.',
        ]);
    }

    #[OA\Get(
        path: '/api/contribuintes/form-data',
        operationId: 'contribuintesFormData',
        summary: 'Metadata de formulário de contribuinte',
        description: 'Retorna listas de escritórios, cidades, atividades CNAE, regimes, portes e tipos de contribuição ativos do tenant.',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Metadata retornada.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'escritorios',        type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'cities',             type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'activities',         type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'regimes',            type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'company_sizes',      type: 'array', items: new OA\Items(type: 'object')),
                                new OA\Property(property: 'contribution_types', type: 'array', items: new OA\Items(type: 'object')),
                            ], type: 'object'
                        ),
                        new OA\Property(property: 'message', type: 'string'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function formData(): void
    {
        $user = $this->requireView(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $uiPrefs  = (new \App\Repositories\TenantUiPreferencesRepository())->settings($tenantId);
        $this->respond(true, [
            'escritorios'        => $this->activeRows('accountants', $tenantId, 'name', 'id, name'),
            'cities'             => $this->activeRows('cities', $tenantId, 'name ASC, uf ASC', 'id, name, uf'),
            'activities'         => $this->activeRows('activities', $tenantId, 'cnae_code ASC', 'id, cnae_code, description'),
            'regimes'            => $this->activeRows('regimes', $tenantId, 'name ASC', 'id, name'),
            'company_sizes'      => $this->activeRows('company_sizes', $tenantId, 'display_order ASC, acronym ASC, name ASC', 'id, acronym, name, display_order'),
            'contribution_types' => $this->activeRows('contribution_types', $tenantId, 'description ASC', 'id, description'),
            'tenant_config'      => [
                'regime_normal_auto_select' => (bool) $uiPrefs['regime_normal_auto_select'],
            ],
        ], 'Dados do formulário carregados.');
    }

    #[OA\Post(
        path: '/api/contribuintes',
        operationId: 'contribuintesStore',
        summary: 'Cadastrar contribuinte',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cnpj', 'razao_social', 'registered_at', 'city_id', 'regime_id', 'company_size_id', 'main_activity_id', 'capital_social'],
                properties: [
                    new OA\Property(property: 'cnpj',                    type: 'string',  example: '12.345.678/0001-90'),
                    new OA\Property(property: 'razao_social',             type: 'string',  example: 'EMPRESA LTDA'),
                    new OA\Property(property: 'registered_at',            type: 'string',  format: 'date', example: '2020-01-15'),
                    new OA\Property(property: 'city_id',                  type: 'integer', example: 1),
                    new OA\Property(property: 'regime_id',                type: 'integer', example: 2),
                    new OA\Property(property: 'company_size_id',          type: 'integer', example: 1),
                    new OA\Property(property: 'main_activity_id',         type: 'integer', example: 5),
                    new OA\Property(property: 'capital_social',           type: 'number',  format: 'float', example: 10000.00),
                    new OA\Property(property: 'nome_fantasia',            type: 'string',  nullable: true),
                    new OA\Property(property: 'ie',                       type: 'string',  nullable: true),
                    new OA\Property(property: 'nire',                     type: 'string',  nullable: true),
                    new OA\Property(property: 'phone',                    type: 'string',  nullable: true, example: '11912345678'),
                    new OA\Property(property: 'email_1',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'email_2',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'email_3',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'zip_code',                 type: 'string',  nullable: true, example: '01310100'),
                    new OA\Property(property: 'address',                  type: 'string',  nullable: true),
                    new OA\Property(property: 'number',                   type: 'string',  nullable: true),
                    new OA\Property(property: 'district',                 type: 'string',  nullable: true),
                    new OA\Property(property: 'complement',               type: 'string',  nullable: true),
                    new OA\Property(property: 'cidade',                   type: 'string',  nullable: true),
                    new OA\Property(property: 'uf',                       type: 'string',  nullable: true, example: 'SP'),
                    new OA\Property(property: 'escritorio_id',            type: 'integer', nullable: true),
                    new OA\Property(property: 'status_repis',             type: 'integer', enum: [0, 1], example: 0),
                    new OA\Property(property: 'direct_mail_enabled',      type: 'integer', enum: [0, 1], example: 1),
                    new OA\Property(property: 'notes',                    type: 'string',  nullable: true),
                    new OA\Property(property: 'secondary_activity_ids',   type: 'array',   items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'contribution_type_ids',    type: 'array',   items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Contribuinte cadastrado.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data',
                            properties: [new OA\Property(property: 'id', type: 'integer', example: 42)],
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
            new OA\Response(response: 409, description: 'Limite de contribuintes atingido.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Dados inválidos ou CNPJ duplicado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function store(): void
    {
        $user = $this->requireManage(true);

        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);

        if (!$this->withinCompanyLimit($tenantId)) {
            $this->respond(false, [], 'Limite de contribuintes do tenant atingido.', 409);
            return;
        }

        $payload = $this->jsonPayload();
        $data = $this->normalizeCompanyPayload($payload);

        if (!$this->validateCompanyPayload($tenantId, $data)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'INSERT INTO companies
                    (tenant_id, cnpj, ie, nire, razao_social, nome_fantasia, phone,
                     email_1, email_2, email_3, zip_code, address, number, district,
                     complement, address_data, id_contador, status_repis, registered_at,
                     cancelled_at, cancellation_reason, notes, direct_mail_enabled,
                     city_id, regime_id, company_size_id,
                     main_activity_id, capital_social, quality_flags, certificate_blocked, status)
                 VALUES
                    (:tenant_id, :cnpj, :ie, :nire, :razao_social, :nome_fantasia, :phone,
                     :email_1, :email_2, :email_3, :zip_code, :address, :number, :district,
                     :complement, :address_data, :id_contador, :status_repis, :registered_at,
                     :cancelled_at, :cancellation_reason, :notes, :direct_mail_enabled,
                     :city_id, :regime_id, :company_size_id,
                     :main_activity_id, :capital_social, :quality_flags, :certificate_blocked, :status)'
            );
            $statement->execute(['tenant_id' => $tenantId] + $this->databaseCompanyData($data));
            $id = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE companies SET external_code = :external_code WHERE id = :id AND tenant_id = :tenant_id AND (external_code IS NULL OR external_code = "")')
                ->execute(['external_code' => $this->nextExternalCode($pdo, 'companies', $tenantId), 'id' => $id, 'tenant_id' => $tenantId]);
            $this->syncRelations($pdo, $id, $tenantId, $data['secondary_activity_ids'], $data['contribution_type_ids']);
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível salvar o contribuinte. Verifique CNPJ duplicado e dados informados.', 422);
            return;
        }

        $new = ['tenant_id' => $tenantId] + $this->auditCompanyData($data);
        $this->auditLog('CREATE', 'companies', $id, [], $new, $tenantId);
        Logger::write('Contribuinte criado', 'INFO', ['id' => $id] + $new);

        $this->respond(true, ['id' => $id], 'Contribuinte cadastrado com sucesso.', 201);
    }

    #[OA\Put(
        path: '/api/contribuintes',
        operationId: 'contribuintesUpdate',
        summary: 'Atualizar contribuinte',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do contribuinte.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['cnpj', 'razao_social', 'registered_at', 'city_id', 'regime_id', 'company_size_id', 'main_activity_id', 'capital_social'],
                properties: [
                    new OA\Property(property: 'cnpj',                    type: 'string',  example: '12.345.678/0001-90'),
                    new OA\Property(property: 'razao_social',             type: 'string',  example: 'EMPRESA LTDA'),
                    new OA\Property(property: 'registered_at',            type: 'string',  format: 'date'),
                    new OA\Property(property: 'city_id',                  type: 'integer'),
                    new OA\Property(property: 'regime_id',                type: 'integer'),
                    new OA\Property(property: 'company_size_id',          type: 'integer'),
                    new OA\Property(property: 'main_activity_id',         type: 'integer'),
                    new OA\Property(property: 'capital_social',           type: 'number',  format: 'float'),
                    new OA\Property(property: 'nome_fantasia',            type: 'string',  nullable: true),
                    new OA\Property(property: 'ie',                       type: 'string',  nullable: true),
                    new OA\Property(property: 'nire',                     type: 'string',  nullable: true),
                    new OA\Property(property: 'phone',                    type: 'string',  nullable: true),
                    new OA\Property(property: 'email_1',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'email_2',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'email_3',                  type: 'string',  format: 'email', nullable: true),
                    new OA\Property(property: 'zip_code',                 type: 'string',  nullable: true),
                    new OA\Property(property: 'address',                  type: 'string',  nullable: true),
                    new OA\Property(property: 'number',                   type: 'string',  nullable: true),
                    new OA\Property(property: 'district',                 type: 'string',  nullable: true),
                    new OA\Property(property: 'complement',               type: 'string',  nullable: true),
                    new OA\Property(property: 'escritorio_id',            type: 'integer', nullable: true),
                    new OA\Property(property: 'status_repis',             type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'direct_mail_enabled',      type: 'integer', enum: [0, 1]),
                    new OA\Property(property: 'notes',                    type: 'string',  nullable: true),
                    new OA\Property(property: 'secondary_activity_ids',   type: 'array',   items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'contribution_type_ids',    type: 'array',   items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Contribuinte atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Contribuinte não encontrado.',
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
        $tenantId = $this->tenantId($user);

        if ($id === 0) {
            $this->respond(false, [], 'ID inválido.', 422);
            return;
        }

        $old = $this->fetchCompanyWithRelations($id, $tenantId);

        if ($old === null) {
            $this->respond(false, [], 'Contribuinte não encontrado.', 404);
            return;
        }

        $data = $this->normalizeCompanyPayload($this->jsonPayload());

        if (!$this->validateCompanyPayload($tenantId, $data)) {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $databaseData = $this->databaseCompanyData($data, false);
            unset($databaseData['cancelled_at'], $databaseData['cancellation_reason']);
            $pdo->prepare(
                'UPDATE companies
                 SET cnpj = :cnpj, ie = :ie, nire = :nire, razao_social = :razao_social,
                     nome_fantasia = :nome_fantasia, phone = :phone, email_1 = :email_1,
                     email_2 = :email_2, email_3 = :email_3, zip_code = :zip_code,
                     address = :address, number = :number, district = :district,
                     complement = :complement, address_data = :address_data,
                     id_contador = :id_contador, status_repis = :status_repis,
                     registered_at = :registered_at, notes = :notes,
                     direct_mail_enabled = :direct_mail_enabled,
                     city_id = :city_id, regime_id = :regime_id,
                     company_size_id = :company_size_id, main_activity_id = :main_activity_id,
                     capital_social = :capital_social, quality_flags = :quality_flags,
                     certificate_blocked = :certificate_blocked
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => $id, 'tenant_id' => $tenantId] + $databaseData);
            $this->syncRelations($pdo, $id, $tenantId, $data['secondary_activity_ids'], $data['contribution_type_ids']);
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            $this->respond(false, [], 'Não foi possível atualizar o contribuinte. Verifique CNPJ duplicado e dados informados.', 422);
            return;
        }

        $new = $this->auditCompanyData($data);
        $this->auditLog('UPDATE', 'companies', $id, $old, $new, $tenantId);
        Logger::write('Contribuinte atualizado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Contribuinte atualizado com sucesso.');
    }

    #[OA\Patch(
        path: '/api/contribuintes/status',
        operationId: 'contribuintesToggleStatus',
        summary: 'Ativar / inativar contribuinte',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do contribuinte.'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status',              type: 'integer', enum: [0, 1], example: 0),
                    new OA\Property(property: 'cancellation_reason', type: 'string',  nullable: true,
                        description: 'Obrigatório quando status=0 (inativar).'),
                    new OA\Property(property: 'cancelled_at',        type: 'string',  format: 'date', nullable: true,
                        description: 'Data de cancelamento (padrão: hoje). Obrigatório quando status=0.'),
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
            new OA\Response(response: 404, description: 'Contribuinte não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Motivo de cancelamento obrigatório ao inativar.',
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
        $company = $this->fetchOne($id, $tenantId);

        if ($id === 0 || $company === null) {
            $this->respond(false, [], 'Contribuinte não encontrado.', 404);
            return;
        }

        $payload = $this->jsonPayload();
        $status = isset($payload['status']) ? (int) (bool) $payload['status'] : null;

        if ($status === null) {
            $this->respond(false, [], 'Status inválido.', 422);
            return;
        }

        $cancelledAt = null;
        $reason = null;

        if ($status === 0) {
            $reason = $this->privacySafeText($payload['cancellation_reason'] ?? '', 1000);
            $cancelledAt = trim((string) ($payload['cancelled_at'] ?? date('Y-m-d')));

            if ($reason === '') {
                $this->respond(false, [], 'Motivo de cancelamento é obrigatório para inativar o contribuinte.', 422);
                return;
            }

            if (!$this->validDate($cancelledAt)) {
                $this->respond(false, [], 'Data de cancelamento inválida.', 422);
                return;
            }
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE companies
             SET status = :status, cancelled_at = :cancelled_at, cancellation_reason = :cancellation_reason,
                 status_repis = CASE WHEN :status2 = 0 THEN 0 ELSE status_repis END
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'status' => $status,
            'status2' => $status,
            'cancelled_at' => $status === 0 ? $cancelledAt : null,
            'cancellation_reason' => $status === 0 ? $reason : null,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        $old = [
            'status' => (int) $company['status'],
            'cancelled_at' => $company['cancelled_at'] ?? null,
            'cancellation_reason' => $company['cancellation_reason'] ?? null,
            'status_repis' => (int) ($company['status_repis'] ?? 0),
        ];
        $new = [
            'status' => $status,
            'cancelled_at' => $status === 0 ? $cancelledAt : null,
            'cancellation_reason' => $status === 0 ? $reason : null,
            'status_repis' => $status === 0 ? 0 : (int) ($company['status_repis'] ?? 0),
        ];
        $this->auditLog('STATUS_CHANGE', 'companies', $id, $old, $new, $tenantId);
        Logger::write('Status de contribuinte alterado', 'INFO', ['id' => $id, 'tenant_id' => $tenantId] + $new);

        $this->respond(true, [], 'Status atualizado.');
    }

    #[OA\Delete(
        path: '/api/contribuintes',
        operationId: 'contribuintesDestroy',
        summary: 'Excluir contribuinte',
        tags: ['Contribuintes'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'query', required: true,
                schema: new OA\Schema(type: 'integer'), description: 'ID do contribuinte.'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Contribuinte excluído.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Não autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissão.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Contribuinte não encontrado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Contribuinte vinculado a outros registros — exclusão bloqueada.',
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
        $company = $this->fetchCompanyWithRelations($id, $tenantId);

        if ($id === 0 || $company === null) {
            $this->respond(false, [], 'Contribuinte não encontrado.', 404);
            return;
        }

        $pdo = Database::getInstance()->getConnection();

        try {
            $pdo->prepare(
                'UPDATE companies SET deleted_at = NOW() WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
            )->execute(['id' => $id, 'tenant_id' => $tenantId]);
        } catch (PDOException $e) {
            Logger::write('Erro ao excluir contribuinte', 'ERROR', ['id' => $id, 'tenant_id' => $tenantId, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro ao excluir o contribuinte.', 500);
            return;
        }

        $this->cleanupDuplicateGroupAfterRemoval($tenantId, $company['cnpj_duplicate_group'] ?? null);

        $this->auditLog('SOFT_DELETE', 'companies', $id, $company, ['deleted_at' => date('Y-m-d H:i:s')], $tenantId);
        Logger::write('Contribuinte excluído (soft delete)', 'INFO', ['id' => $id, 'tenant_id' => $tenantId]);

        $this->respond(true, [], 'Contribuinte excluído com sucesso.');
    }

    private function requireView(bool $json = false): ?array
    {
        if ($this->requireTenantPanelContext($json) === null) {
            return null;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_EMPRESAS, $json) === null) {
            return null;
        }

        $user = $this->requirePermission(Permissions::TENANT_CONTRIBUINTES_VIEW, $json);

        if ($user === null) {
            return null;
        }

        return $this->ensureTenantFeatureEnabled($user, 'empresas', $json) ? $user : null;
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

    private function requireManage(bool $json = false): ?array
    {
        if ($this->requireView($json) === null) {
            return null;
        }

        return $this->requirePermission(Permissions::TENANT_CONTRIBUINTES_MANAGE, $json);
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

    private function normalizeCompanyPayload(array $payload): array
    {
        $capitalSocial = $payload['capital_social'] ?? null;
        $registeredAt = trim((string) ($payload['registered_at'] ?? date('Y-m-d')));
        $zipCode = $this->digitsOnly((string) ($payload['zip_code'] ?? ''));

        return [
            'cnpj' => $this->formatCnpj((string) ($payload['cnpj'] ?? '')),
            'ie' => trim((string) ($payload['ie'] ?? '')),
            'nire' => trim((string) ($payload['nire'] ?? '')),
            'razao_social' => trim((string) ($payload['razao_social'] ?? '')),
            'nome_fantasia' => trim((string) ($payload['nome_fantasia'] ?? '')),
            'phone' => $this->nullableText($payload['phone'] ?? '', 30),
            'email_1' => $this->nullableText($payload['email_1'] ?? '', 180),
            'email_2' => $this->nullableText($payload['email_2'] ?? '', 180),
            'email_3' => $this->nullableText($payload['email_3'] ?? '', 180),
            'zip_code' => $zipCode !== '' ? $this->formatZipCode($zipCode) : null,
            'address' => $this->nullableText($payload['address'] ?? '', 180),
            'number' => $this->nullableText($payload['number'] ?? '', 20),
            'district' => $this->nullableText($payload['district'] ?? '', 120),
            'complement' => $this->nullableText($payload['complement'] ?? '', 80),
            'escritorio_id' => (int) ($payload['escritorio_id'] ?? 0),
            'status_repis' => !empty($payload['status_repis']) ? 1 : 0,
            'registered_at' => $registeredAt,
            'cancelled_at' => null,
            'cancellation_reason' => null,
            'notes' => $this->privacySafeText($payload['notes'] ?? '', 5000),
            'direct_mail_enabled' => !empty($payload['direct_mail_enabled']) ? 1 : 0,
            'city_id' => (int) ($payload['city_id'] ?? 0),
            'regime_id' => (int) ($payload['regime_id'] ?? 0),
            'company_size_id' => (int) ($payload['company_size_id'] ?? 0),
            'main_activity_id' => (int) ($payload['main_activity_id'] ?? 0),
            'secondary_activity_ids' => $this->normalizeIntList($payload['secondary_activity_ids'] ?? []),
            'contribution_type_ids' => $this->normalizeIntList($payload['contribution_type_ids'] ?? []),
            'capital_social' => ($capitalSocial === '' || $capitalSocial === null) ? null : $this->decimalValue($capitalSocial),
            'address_data' => [
                'cidade' => trim((string) ($payload['cidade'] ?? '')),
                'uf' => strtoupper(trim((string) ($payload['uf'] ?? ''))),
            ],
        ];
    }

    private function validateCompanyPayload(int $tenantId, array &$data): bool
    {
        if ($data['cnpj'] === '' || $data['razao_social'] === '') {
            $this->respond(false, [], 'CNPJ e razão social são obrigatórios.', 422);
            return false;
        }

        if (!$this->isValidCnpjFormat($data['cnpj'])) {
            $this->respond(false, [], 'CNPJ inválido. Use 14 posições, com os 2 últimos caracteres numéricos.', 422);
            return false;
        }

        if (!$this->validDate($data['registered_at'])) {
            $this->respond(false, [], 'Data de cadastro é obrigatória e deve ser válida.', 422);
            return false;
        }

        if ($data['zip_code'] !== null && strlen($this->digitsOnly($data['zip_code'])) !== 8) {
            $this->respond(false, [], 'CEP deve conter 8 dígitos.', 422);
            return false;
        }

        if ($data['phone'] !== null) {
            $phoneDigits = strlen($this->digitsOnly($data['phone']));
            if ($phoneDigits < 10 || $phoneDigits > 11) {
                $this->respond(false, [], 'Telefone deve ter DDD + número (10 ou 11 dígitos).', 422);
                return false;
            }
        }

        foreach (['email_1', 'email_2', 'email_3'] as $field) {
            if ($data[$field] !== null && !filter_var($data[$field], FILTER_VALIDATE_EMAIL)) {
                $this->respond(false, [], 'Informe e-mails válidos para o contribuinte.', 422);
                return false;
            }
        }

        if (!$this->recordBelongsToTenant('cities', $data['city_id'], $tenantId, true)) {
            $this->respond(false, [], 'Cidade ativa é obrigatória para este tenant.', 422);
            return false;
        }

        if (!$this->recordBelongsToTenant('regimes', $data['regime_id'], $tenantId, true)) {
            $this->respond(false, [], 'Regime ativo é obrigatório para este tenant.', 422);
            return false;
        }

        if (!$this->recordBelongsToTenant('company_sizes', $data['company_size_id'], $tenantId, true)) {
            $this->respond(false, [], 'Porte ativo é obrigatório para este tenant.', 422);
            return false;
        }

        if (!$this->recordBelongsToTenant('activities', $data['main_activity_id'], $tenantId, true)) {
            $this->respond(false, [], 'CNAE principal ativo é obrigatório para este tenant.', 422);
            return false;
        }

        if ($data['capital_social'] === null || $data['capital_social'] < 0) {
            $this->respond(false, [], 'Capital social é obrigatório e não pode ser negativo.', 422);
            return false;
        }

        if ($data['escritorio_id'] > 0 && !$this->recordBelongsToTenant('accountants', $data['escritorio_id'], $tenantId, true)) {
            $this->respond(false, [], 'Escritório inválido para este tenant.', 422);
            return false;
        }

        $data['secondary_activity_ids'] = array_values(array_diff($data['secondary_activity_ids'], [$data['main_activity_id']]));

        if (!$this->idsBelongToTenant('activities', $data['secondary_activity_ids'], $tenantId, true)) {
            $this->respond(false, [], 'CNAE secundário inválido para este tenant.', 422);
            return false;
        }

        if (!$this->idsBelongToTenant('contribution_types', $data['contribution_type_ids'], $tenantId, true)) {
            $this->respond(false, [], 'Tipo de contribuição inválido para este tenant.', 422);
            return false;
        }

        return true;
    }

    private function databaseCompanyData(array $data, bool $includeStatus = true): array
    {
        $readiness = new CompanyBankingReadinessService();
        $qualityFlags = $readiness->flagsForIssues($readiness->validateSicoobBoletoPayer([
            'cnpj' => $data['cnpj'],
            'razao_social' => $data['razao_social'],
            'address' => $data['address'],
            'number' => $data['number'],
            'district' => $data['district'],
            'zip_code' => $data['zip_code'],
            'city_id' => $data['city_id'],
            'uf' => (string) ($data['address_data']['uf'] ?? ''),
        ]));
        if (!Cnpj::validate((string) $data['cnpj'])) {
            $qualityFlags[] = 'cnpj_invalid_digit';
        }
        $qualityFlags = array_values(array_unique($qualityFlags));
        $databaseData = [
            'cnpj' => $data['cnpj'],
            'ie' => $data['ie'] !== '' ? $data['ie'] : null,
            'nire' => $data['nire'] !== '' ? $data['nire'] : null,
            'razao_social' => $data['razao_social'],
            'nome_fantasia' => $data['nome_fantasia'] !== '' ? $data['nome_fantasia'] : null,
            'phone' => $data['phone'],
            'email_1' => $data['email_1'],
            'email_2' => $data['email_2'],
            'email_3' => $data['email_3'],
            'zip_code' => $data['zip_code'],
            'address' => $data['address'],
            'number' => $data['number'],
            'district' => $data['district'],
            'complement' => $data['complement'],
            'address_data' => json_encode($data['address_data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'id_contador' => $data['escritorio_id'] > 0 ? $data['escritorio_id'] : null,
            'status_repis' => $data['status_repis'],
            'registered_at' => $data['registered_at'],
            'cancelled_at' => $data['cancelled_at'],
            'cancellation_reason' => $data['cancellation_reason'],
            'notes' => $data['notes'],
            'direct_mail_enabled' => $data['direct_mail_enabled'],
            'city_id' => $data['city_id'],
            'regime_id' => $data['regime_id'],
            'company_size_id' => $data['company_size_id'],
            'main_activity_id' => $data['main_activity_id'],
            'capital_social' => $data['capital_social'],
            'quality_flags' => json_encode($qualityFlags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'certificate_blocked' => 0,
        ];

        if ($includeStatus) {
            $databaseData['status'] = 1;
        }

        return $databaseData;
    }

    private function auditCompanyData(array $data): array
    {
        return [
            'cnpj' => $data['cnpj'],
            'razao_social' => $data['razao_social'],
            'phone' => $data['phone'],
            'email_1' => $data['email_1'],
            'email_2' => $data['email_2'],
            'email_3' => $data['email_3'],
            'zip_code' => $data['zip_code'],
            'address' => $data['address'],
            'number' => $data['number'],
            'district' => $data['district'],
            'complement' => $data['complement'],
            'escritorio_id' => $data['escritorio_id'] > 0 ? $data['escritorio_id'] : null,
            'status_repis' => $data['status_repis'],
            'registered_at' => $data['registered_at'],
            'notes' => $data['notes'],
            'direct_mail_enabled' => $data['direct_mail_enabled'],
            'city_id' => $data['city_id'],
            'regime_id' => $data['regime_id'],
            'company_size_id' => $data['company_size_id'],
            'main_activity_id' => $data['main_activity_id'],
            'capital_social' => $data['capital_social'],
            'secondary_activity_ids' => $data['secondary_activity_ids'],
            'contribution_type_ids' => $data['contribution_type_ids'],
        ];
    }

    private function syncRelations(PDO $pdo, int $companyId, int $tenantId, array $secondaryActivityIds, array $contributionTypeIds): void
    {
        $pdo->prepare('DELETE FROM company_activities WHERE company_id = :company_id AND tenant_id = :tenant_id')
            ->execute(['company_id' => $companyId, 'tenant_id' => $tenantId]);
        $pdo->prepare('DELETE FROM company_contribution_types WHERE company_id = :company_id AND tenant_id = :tenant_id')
            ->execute(['company_id' => $companyId, 'tenant_id' => $tenantId]);

        $activityStatement = $pdo->prepare(
            'INSERT INTO company_activities (company_id, activity_id, tenant_id)
             VALUES (:company_id, :activity_id, :tenant_id)'
        );
        foreach ($secondaryActivityIds as $activityId) {
            $activityStatement->execute([
                'company_id' => $companyId,
                'activity_id' => $activityId,
                'tenant_id' => $tenantId,
            ]);
        }

        $typeStatement = $pdo->prepare(
            'INSERT INTO company_contribution_types (company_id, contribution_type_id, tenant_id)
             VALUES (:company_id, :contribution_type_id, :tenant_id)'
        );
        foreach ($contributionTypeIds as $typeId) {
            $typeStatement->execute([
                'company_id' => $companyId,
                'contribution_type_id' => $typeId,
                'tenant_id' => $tenantId,
            ]);
        }
    }

    private function appendRelationsAndFallbacks(array &$companies, int $tenantId): void
    {
        foreach ($companies as &$company) {
            $addressData = $this->toArrayValue($company['address_data'] ?? []);
            $company['cidade'] = $company['city_name'] !== null
                ? trim((string) $company['city_name'] . '/' . (string) $company['city_uf'])
                : (string) ($addressData['cidade'] ?? '-');
            $company['regime_apuracao'] = $company['regime_name'] !== null
                ? (string) $company['regime_name']
                : (string) ($addressData['regime_apuracao'] ?? '-');
            $company['porte'] = $company['company_size_acronym'] !== null
                ? trim((string) $company['company_size_acronym'] . ' - ' . (string) $company['company_size_name'])
                : '-';
            $company['main_activity'] = $company['main_activity_code'] !== null
                ? trim((string) $company['main_activity_code'] . ' - ' . (string) $company['main_activity_description'])
                : '-';
            $company['secondary_activity_ids'] = $this->relationIds('company_activities', 'activity_id', (int) $company['id'], $tenantId);
            $company['contribution_type_ids'] = $this->relationIds('company_contribution_types', 'contribution_type_id', (int) $company['id'], $tenantId);
            $company['quality_flags'] = $this->toArrayValue($company['quality_flags'] ?? []);
            unset($company['address_data']);
        }
        unset($company);
    }

    private function fetchCompanyWithRelations(int $id, int $tenantId): ?array
    {
        $company = $this->fetchOne($id, $tenantId);

        if ($company === null) {
            return null;
        }

        $company['secondary_activity_ids'] = $this->relationIds('company_activities', 'activity_id', $id, $tenantId);
        $company['contribution_type_ids'] = $this->relationIds('company_contribution_types', 'contribution_type_id', $id, $tenantId);
        $company['quality_flags'] = $this->toArrayValue($company['quality_flags'] ?? []);

        return $company;
    }

    // Quando um membro de um grupo de CNPJ duplicado é removido, recalcula quem ainda resta
    // (não deletado) no grupo. Se sobra só 1 (ou 0), não há mais duplicidade para comparar —
    // limpa o agrupamento e as flags de duplicidade do remanescente, para não sobrar flag órfã.
    private function cleanupDuplicateGroupAfterRemoval(int $tenantId, ?string $group): void
    {
        if ($group === null || $group === '') {
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $remaining = $pdo->prepare(
            'SELECT id, quality_flags FROM companies
             WHERE tenant_id = :tenant_id AND cnpj_duplicate_group = :grp AND deleted_at IS NULL'
        );
        $remaining->execute(['tenant_id' => $tenantId, 'grp' => $group]);
        $rows = $remaining->fetchAll(PDO::FETCH_ASSOC);

        if (count($rows) > 1) {
            return;
        }

        foreach ($rows as $row) {
            $flags = array_values(array_diff(
                $this->toArrayValue($row['quality_flags'] ?? []),
                ['cnpj_duplicate', 'legacy_inactive_duplicate']
            ));
            $pdo->prepare('UPDATE companies SET cnpj_duplicate_group = NULL, quality_flags = :flags WHERE id = :id')
                ->execute(['flags' => json_encode($flags, JSON_UNESCAPED_UNICODE), 'id' => $row['id']]);
        }
    }

    private function fetchOne(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM companies WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function relationIds(string $table, string $column, int $companyId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$column} FROM {$table} WHERE company_id = :company_id AND tenant_id = :tenant_id ORDER BY {$column} ASC"
        );
        $statement->execute(['company_id' => $companyId, 'tenant_id' => $tenantId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function activeRows(string $table, int $tenantId, string $orderBy, string $columns): array
    {
        $statusClause = $this->tableHasStatus($table) ? ' AND status = 1' : '';
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT {$columns} FROM {$table} WHERE tenant_id = :tenant_id{$statusClause} ORDER BY {$orderBy}"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function tableHasStatus(string $table): bool
    {
        return in_array($table, ['cities', 'activities', 'regimes', 'company_sizes', 'contribution_types', 'accountants'], true);
    }

    private function recordBelongsToTenant(string $table, int $id, int $tenantId, bool $activeOnly): bool
    {
        if ($id <= 0) {
            return false;
        }

        $statusClause = $activeOnly && $this->tableHasStatus($table) ? ' AND status = 1' : '';
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE id = :id AND tenant_id = :tenant_id{$statusClause}"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function idsBelongToTenant(string $table, array $ids, int $tenantId, bool $activeOnly): bool
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return true;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statusClause = $activeOnly && $this->tableHasStatus($table) ? ' AND status = 1' : '';
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE tenant_id = ? AND id IN ({$placeholders}){$statusClause}"
        );
        $statement->execute([$tenantId, ...$ids]);

        return (int) $statement->fetchColumn() === count($ids);
    }

    private function nextExternalCode(PDO $pdo, string $table, int $tenantId): string
    {
        if (!in_array($table, ['companies', 'accountants'], true)) {
            throw new \InvalidArgumentException('Tabela inválida para código externo.');
        }

        // Propositalmente NÃO filtra deleted_at: o próximo código não deve colidir com o de
        // um contribuinte já excluído (soft delete), que ainda é referenciado em histórico/auditoria.
        $statement = $pdo->prepare(
            "SELECT MAX(CAST(external_code AS UNSIGNED))
             FROM {$table}
             WHERE tenant_id = :tenant_id
               AND external_code REGEXP '^[0-9]+$'"
        );
        $statement->execute(['tenant_id' => $tenantId]);
        return (string) (((int) $statement->fetchColumn()) + 1);
    }

    private function withinCompanyLimit(int $tenantId): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT max_companies FROM tenant_limits WHERE tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $limit = $statement->fetchColumn();

        if ($limit === false || $limit === null || (int) $limit <= 0) {
            return true;
        }

        $countStatement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM companies WHERE tenant_id = :tenant_id AND status = 1 AND deleted_at IS NULL'
        );
        $countStatement->execute(['tenant_id' => $tenantId]);

        return (int) $countStatement->fetchColumn() < (int) $limit;
    }

    private function normalizeIntList(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : explode(',', $value);
        }

        if (!is_array($value)) {
            return [];
        }

        $ids = array_map(static fn (mixed $item): int => (int) $item, $value);
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }

    private function decimalValue(mixed $value): float
    {
        if (is_string($value)) {
            $value = trim($value);
            $value = preg_replace('/[^\d,.-]+/', '', $value) ?? '';

            if (str_contains($value, ',') && str_contains($value, '.')) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } elseif (str_contains($value, ',')) {
                $value = str_replace(',', '.', $value);
            }
        }

        return round((float) $value, 2);
    }

    private function nullableText(mixed $value, int $maxLength): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength);
    }

    private function privacySafeText(mixed $value, int $maxLength): ?string
    {
        $text = $this->nullableText($value, $maxLength);

        return $text !== null ? DataMasker::maskText($text) : null;
    }

    private function digitsOnly(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private function normalizeCnpj(string $value): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]+/i', '', $value) ?? '');
    }

    private function formatCnpj(string $value): string
    {
        return Cnpj::format($value);
    }

    private function isValidCnpjFormat(string $value): bool
    {
        return Cnpj::validate($value);
    }

    private function formatZipCode(string $digits): string
    {
        $digits = substr($this->digitsOnly($digits), 0, 8);

        return strlen($digits) === 8 ? substr($digits, 0, 5) . '-' . substr($digits, 5) : $digits;
    }

    private function validDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }
}
