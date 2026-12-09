<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Router;
use App\Security\CredentialService;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\BoletoPublicTokenService;
use App\Services\ComplianceService;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class CertificateIntegrationController extends Controller
{
    private const SCOPE = 'certificates.read';
    /**
     * Escopo elevado: mesmas consultas de `certificates.read`, mas com o campo
     * `document` (CNPJ) retornado sem máscara. Reservado ao consumidor que
     * precisa do documento completo para fins legais/documentais (emissão do
     * certificado impresso) — não é o padrão, é uma exceção justificada e
     * registrada (LGPD: minimização de dados). Nunca aplicado a documento de
     * escritório (`accountants`) — só contribuintes aparecem em documento
     * impresso.
     */
    private const SCOPE_PII = 'certificates.read.pii';
    private const RATE_LIMIT_WINDOW_SECONDS = 60;
    private const RATE_LIMIT_MAX_REQUESTS = 30;

    #[OA\Get(
        path: '/api/integrations/certificates/repis/eligibility',
        operationId: 'certificateRepisEligibility',
        summary: 'Elegibilidade REPIS de um contribuinte',
        description: 'Consulta técnica usada pelo sistema externo de certificados para verificar se um contribuinte '
            . 'está apto ao REPIS em um exercício. Não emite certificado — apenas valida elegibilidade financeira e cadastral.',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        parameters: [
            new OA\Parameter(name: 'year', in: 'query', required: true, schema: new OA\Schema(type: 'integer', example: 2026)),
            new OA\Parameter(name: 'external_code', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'document', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Elegibilidade verificada',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 400, description: 'Parâmetros inválidos',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Contribuinte não encontrado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Documento duplicado no tenant',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Contribuinte com pendência de saneamento cadastral',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 500, description: 'Erro interno',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function repisEligibility(): void
    {
        $startedAt = microtime(true);
        $endpoint = '/api/integrations/certificates/repis/eligibility';
        $auth = $this->authenticateTechnicalToken([self::SCOPE, self::SCOPE_PII]);

        if (!$auth['success']) {
            $this->respondAuthFailure($auth, $endpoint, $startedAt);
            return;
        }

        $tenantId = (int) $auth['tenant_id'];
        $tokenId = (int) $auth['token_id'];
        $unmaskDocument = ($auth['scope'] ?? '') === self::SCOPE_PII;
        $year = (int) ($_GET['year'] ?? 0);
        $externalCode = trim((string) ($_GET['external_code'] ?? ''));
        $document = trim((string) ($_GET['document'] ?? ''));

        if ($year < 2000 || $year > 2100) {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 400, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe um exercício válido no parâmetro year.',
            ], 400);
            return;
        }

        if ($externalCode === '' && $document === '') {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 400, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe external_code ou document para localizar o contribuinte.',
            ], 400);
            return;
        }

        try {
            $companyLookup = $externalCode !== ''
                ? $this->findCompanyByExternalCode($tenantId, $externalCode)
                : $this->findCompanyByDocument($tenantId, $document);

            if ($companyLookup['duplicate'] === true) {
                $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 409, null, $startedAt);
                Router::json([
                    'success' => false,
                    'data' => [],
                    'message' => 'Há mais de um contribuinte com o identificador informado neste sindicato. Corrija o cadastro antes da consulta automática.',
                ], 409);
                return;
            }

            $company = $companyLookup['company'];
            if ($company === null) {
                $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 404, null, $startedAt);
                Router::json([
                    'success' => false,
                    'data' => [],
                    'message' => 'Contribuinte não encontrado para o identificador informado.',
                ], 404);
                return;
            }

            if ($this->hasBlockingQualityFlags($company['quality_flags'] ?? null)) {
                $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 422, 1, $startedAt);
                Router::json([
                    'success' => false,
                    'data' => [
                        'year' => $year,
                        'company' => $this->companyPayload($company),
                        'checked_at' => date('c'),
                    ],
                    'message' => 'Contribuinte encontrado, mas possui pendência de saneamento cadastral que impede resposta automática.',
                ], 422);
                return;
            }

            $result = (new ComplianceService())->evaluateRepis($tenantId, (int) $company['id'], $year);
            $payload = $this->eligibilityPayload($tenantId, $company, $year, $result);

            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 200, 1, $startedAt);
            Router::json([
                'success' => true,
                'data' => $payload,
                'message' => $payload['eligible']
                    ? 'Contribuinte apto para REPIS no exercício informado.'
                    : 'Contribuinte não apto para REPIS no exercício informado.',
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha na API consultiva de certificados', 'ERROR', [
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'message' => $exception->getMessage(),
            ]);
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 500, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Erro interno ao consultar elegibilidade. O suporte técnico já recebeu o diagnóstico.',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/integrations/certificates/exercise/current',
        operationId: 'certificateExerciseCurrent',
        summary: 'Exercício (CCT) mais recente do tenant',
        description: 'Retorna o exercício financeiro mais recente conhecido para o tenant do token, usado pelo '
            . 'sistema externo de certificados para carimbar novos requerimentos com a configuração anual '
            . 'correspondente. `decision_date` (data da assembleia/CCT) só é retornado quando o tenant optou por '
            . 'sincronizar esse dado (`sindg_certificates_credentials.sincronizar_data_convencao`).',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Exercício retornado',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function exerciseCurrent(): void
    {
        $startedAt = microtime(true);
        $endpoint = '/api/integrations/certificates/exercise/current';
        $auth = $this->authenticateTechnicalToken([self::SCOPE, self::SCOPE_PII]);

        if (!$auth['success']) {
            $this->respondAuthFailure($auth, $endpoint, $startedAt);
            return;
        }

        $tenantId = (int) $auth['tenant_id'];
        $tokenId = (int) $auth['token_id'];

        try {
            $pdo = Database::getInstance()->getConnection();

            $stmtRepis = $pdo->prepare('SELECT default_exercise_year FROM repis_settings WHERE tenant_id = :tenant_id LIMIT 1');
            $stmtRepis->execute(['tenant_id' => $tenantId]);
            $repisValue = $stmtRepis->fetchColumn();
            $repisYear = $repisValue !== false && $repisValue !== null ? (int) $repisValue : null;

            $stmtRates = $pdo->prepare('SELECT MAX(exercise_year) FROM contribution_rates WHERE tenant_id = :tenant_id AND status = 1');
            $stmtRates->execute(['tenant_id' => $tenantId]);
            $ratesValue = $stmtRates->fetchColumn();
            $ratesYear = $ratesValue !== false && $ratesValue !== null ? (int) $ratesValue : null;

            if ($repisYear !== null && $ratesYear !== null && abs($repisYear - $ratesYear) > 1) {
                // Não decide sozinho qual fonte está certa — só torna a divergência
                // visível. repis_settings.default_exercise_year é a fonte primária
                // (configurável por tela); MAX(contribution_rates.exercise_year) é só
                // cross-check, porque pode conter dado de teste/borda sem relação com
                // o exercício real vigente (confirmado ao vivo: tenant de homologação
                // tinha linhas sintéticas até 2036).
                Logger::write('Divergência entre repis_settings.default_exercise_year e MAX(contribution_rates.exercise_year)', 'WARN', [
                    'tenant_id' => $tenantId,
                    'repis_default_exercise_year' => $repisYear,
                    'max_contribution_rates_exercise_year' => $ratesYear,
                ]);
            }

            $exerciseYear = $repisYear ?? $ratesYear ?? (int) date('Y');

            $decisionDate = null;
            $stmtOptIn = $pdo->prepare('SELECT sincronizar_data_convencao FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id LIMIT 1');
            $stmtOptIn->execute(['tenant_id' => $tenantId]);
            $optIn = (bool) $stmtOptIn->fetchColumn();

            if ($optIn) {
                $stmtDecision = $pdo->prepare(
                    'SELECT decision_date FROM contribution_rates
                      WHERE tenant_id = :tenant_id AND exercise_year = :exercise_year AND status = 1
                        AND decision_date IS NOT NULL
                      LIMIT 1'
                );
                $stmtDecision->execute(['tenant_id' => $tenantId, 'exercise_year' => $exerciseYear]);
                $decisionValue = $stmtDecision->fetchColumn();
                $decisionDate = $decisionValue !== false ? (string) $decisionValue : null;
            }

            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 200, 1, $startedAt);
            Router::json([
                'success' => true,
                'data' => [
                    'exercise_year' => $exerciseYear,
                    'decision_date' => $decisionDate,
                ],
                'message' => 'Exercício atual retornado.',
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha ao consultar exercício atual', 'ERROR', [
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'message' => $exception->getMessage(),
            ]);
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 500, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Erro interno ao consultar exercício atual.',
            ], 500);
        }
    }

    #[OA\Get(
        path: '/api/integrations/certificates/companies/changes',
        operationId: 'certificateCompaniesChanges',
        summary: 'Sincronização incremental de contribuintes',
        description: 'Retorna contribuintes alterados desde `updated_since`, em ordem estável, para o sistema externo '
            . 'de certificados sincronizar sem precisar consultar registro por registro. `status: 0` representa contribuinte inativado. '
            . '`email` e `accountant_external_code` (código externo do escritório vinculado, se houver) são incluídos para permitir '
            . 'propagar troca de e-mail e reatribuição de carteira sem uma chamada de detalhe por item.',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        parameters: [
            new OA\Parameter(name: 'updated_since', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date-time')),
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 200)),
            new OA\Parameter(name: 'after_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 0)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Página de alterações retornada',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 400, description: 'updated_since ausente ou inválido',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companiesChanges(): void
    {
        $this->changesFeed('companies', '/api/integrations/certificates/companies/changes', [$this, 'companyChangePayload']);
    }

    #[OA\Get(
        path: '/api/integrations/certificates/accountants/changes',
        operationId: 'certificateAccountantsChanges',
        summary: 'Sincronização incremental de escritórios de contabilidade',
        description: 'Retorna escritórios alterados desde `updated_since`, mesmo contrato de paginação de '
            . '`companies/changes`. `status: 0` representa escritório inativado. `emails` traz os e-mails de '
            . 'contato ativos (accountant_contacts), principal primeiro, para permitir propagar troca de '
            . 'contato sem uma chamada de detalhe por item.',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        parameters: [
            new OA\Parameter(name: 'updated_since', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date-time')),
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 200)),
            new OA\Parameter(name: 'after_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer', example: 0)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Página de alterações retornada',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 400, description: 'updated_since ausente ou inválido',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountantsChanges(): void
    {
        $this->changesFeed('accountants', '/api/integrations/certificates/accountants/changes', [$this, 'accountantChangePayload']);
    }

    /** @param callable(array<string, mixed>, bool): array<string, mixed> $payloadBuilder */
    private function changesFeed(string $table, string $endpoint, callable $payloadBuilder): void
    {
        $startedAt = microtime(true);
        $auth = $this->authenticateTechnicalToken([self::SCOPE, self::SCOPE_PII]);

        if (!$auth['success']) {
            $this->respondAuthFailure($auth, $endpoint, $startedAt);
            return;
        }

        $tenantId = (int) $auth['tenant_id'];
        $tokenId = (int) $auth['token_id'];
        $unmaskDocument = ($auth['scope'] ?? '') === self::SCOPE_PII;
        $updatedSinceRaw = trim((string) ($_GET['updated_since'] ?? ''));
        $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
        $limit = (int) ($_GET['limit'] ?? 200);
        $limit = max(1, min(500, $limit ?: 200));

        if ($updatedSinceRaw === '' || strtotime($updatedSinceRaw) === false) {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 400, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe um updated_since válido para sincronizar as alterações.',
            ], 400);
            return;
        }

        $updatedSince = date('Y-m-d H:i:s', strtotime($updatedSinceRaw));

        try {
            $rows = $this->buildChangesQuery($table, $tenantId, $updatedSince, $afterId, $limit);

            $hasMore = count($rows) > $limit;
            if ($hasMore) {
                array_pop($rows);
            }

            $items = array_map(
                static fn (array $row): array => $payloadBuilder($row, $unmaskDocument),
                $rows
            );
            $lastRow = $rows[count($rows) - 1] ?? null;
            $nextCursor = $lastRow !== null
                ? ['updated_at' => (string) $lastRow['updated_at'], 'id' => (int) $lastRow['id']]
                : null;

            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 200, count($items), $startedAt);
            Router::json([
                'success' => true,
                'data' => [
                    'items' => $items,
                    'has_more' => $hasMore,
                    'next_cursor' => $nextCursor,
                ],
                'message' => 'Alterações retornadas.',
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha na sincronização incremental da API de certificados', 'ERROR', [
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'table' => $table,
                'message' => $exception->getMessage(),
            ]);
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 500, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Erro interno ao sincronizar alterações. O suporte técnico já recebeu o diagnóstico.',
            ], 500);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function buildChangesQuery(string $table, int $tenantId, string $updatedSince, int $afterId, int $limit): array
    {
        $allowedTables = ['companies', 'accountants'];
        if (!in_array($table, $allowedTables, true)) {
            return [];
        }

        // 'companies' ganha um LEFT JOIN com o escritório vinculado (accountant_external_code)
        // para que o consumidor de sincronização (sindg_sync.php no sistema de certificados)
        // consiga propagar reatribuição de escritório sem uma chamada de detalhe por item —
        // gap identificado em docs/integrations/certificados-plano.md, seção 3(b).
        if ($table === 'companies') {
            $stmt = Database::getInstance()->getConnection()->prepare(
                "SELECT companies.*, accountants.external_code AS accountant_external_code,
                    activities.cnae_code AS main_activity_cnae,
                    activities.description AS main_activity_description,
                    cities.name AS city_name,
                    cities.uf AS city_uf
                 FROM companies
                 LEFT JOIN accountants
                    ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                    AND accountants.deleted_at IS NULL
                 LEFT JOIN activities
                    ON activities.id = companies.main_activity_id
                    AND activities.tenant_id = companies.tenant_id
                 LEFT JOIN cities
                    ON cities.id = companies.city_id
                    AND cities.tenant_id = companies.tenant_id
                 WHERE companies.tenant_id = :tenant_id
                    AND (companies.updated_at > :updated_since_a OR (companies.updated_at = :updated_since_b AND companies.id > :after_id))
                 ORDER BY companies.updated_at ASC, companies.id ASC
                 LIMIT :limit"
            );
        } elseif ($table === 'accountants') {
            // 'accountants' ganha uma subquery correlacionada trazendo os e-mails de
            // contato ativos (accountant_contacts), principal primeiro. Um escritório
            // tem N contatos no SindG (tabela própria, não confundir com a coluna legada
            // accountants.email) — GROUP_CONCAT numa subquery preserva "uma linha por
            // escritório" (necessário para a paginação por id), diferente de um JOIN
            // direto, que multiplicaria linhas por contato.
            $stmt = Database::getInstance()->getConnection()->prepare(
                "SELECT accountants.*,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR '|')
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = accountants.id
                        AND ac.tenant_id = accountants.tenant_id
                        AND ac.status = 1
                        AND ac.email IS NOT NULL AND ac.email != ''
                    ) AS contact_emails
                 FROM accountants
                 WHERE accountants.tenant_id = :tenant_id
                    AND (accountants.updated_at > :updated_since_a OR (accountants.updated_at = :updated_since_b AND accountants.id > :after_id))
                 ORDER BY accountants.updated_at ASC, accountants.id ASC
                 LIMIT :limit"
            );
        } else {
            $stmt = Database::getInstance()->getConnection()->prepare(
                "SELECT * FROM {$table}
                 WHERE tenant_id = :tenant_id
                    AND (updated_at > :updated_since_a OR (updated_at = :updated_since_b AND id > :after_id))
                 ORDER BY updated_at ASC, id ASC
                 LIMIT :limit"
            );
        }

        $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $stmt->bindValue(':updated_since_a', $updatedSince);
        $stmt->bindValue(':updated_since_b', $updatedSince);
        $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed> $row */
    private function companyChangePayload(array $row): array
    {
        $status = ($row['deleted_at'] ?? null) !== null && ($row['deleted_at'] ?? '') !== ''
            ? 0
            : (int) ($row['status'] ?? 0);

        return [
            'external_code' => $row['external_code'] !== null ? (string) $row['external_code'] : null,
            // CNPJ de contribuinte é dado público (Receita Federal, Consulta CNPJ
            // gratuita e sem autenticação) — nunca mascarado, mesmo escopo básico.
            // Nome/razão social já saía sem máscara aqui de qualquer forma, então
            // mascarar só o CNPJ não protegia nada de fato (ver docs/integrations/
            // certificados-plano.md, decisão de 2026-08-25). CPF de escritório
            // (accountantChangePayload) continua sempre mascarado — é dado pessoal
            // de verdade, decisão não relacionada a esta.
            'document' => (string) ($row['cnpj'] ?? ''),
            'name' => (string) ($row['razao_social'] ?? ''),
            // email/accountant_external_code: adicionados para o consumidor de sincronização
            // conseguir propagar troca de e-mail e reatribuição de escritório sem chamada de
            // detalhe por item (mesmo nível de exposição do endpoint de detalhe, companyDetailPayload,
            // já retornado sob o mesmo escopo de token — não é elevação de PII).
            'email' => !empty($row['email_1']) ? (string) $row['email_1'] : null,
            'accountant_external_code' => !empty($row['accountant_external_code']) ? (string) $row['accountant_external_code'] : null,
            // cnae_principal/ramo_comercio (2026-09-08): mesmo motivo do
            // companyDetailPayload — pré-preenchimento do form de Adesão
            // ao REPIS no Certificados.
            'cnae_principal' => !empty($row['main_activity_cnae']) ? (string) $row['main_activity_cnae'] : null,
            'ramo_comercio' => !empty($row['main_activity_description']) ? (string) $row['main_activity_description'] : null,
            // city/uf/phone/zip_code/address (2026-09-10): o formulário de
            // requerimento do Certificados (qualquer tipo, não só REPIS) já
            // pré-preenche estes campos a partir do cadastro local — faltavam
            // aqui, então nenhum contribuinte criado automaticamente por este
            // feed (auto_criar=1) nascia com eles. phone/zip_code/address já
            // vêm em companies.* (sem JOIN); city/uf exigem o LEFT JOIN cities
            // acima, mesmo padrão do companyDetailPayload.
            'city' => !empty($row['city_name']) ? (string) $row['city_name'] : null,
            'uf' => !empty($row['city_uf']) ? (string) $row['city_uf'] : null,
            'phone' => !empty($row['phone']) ? (string) $row['phone'] : null,
            'zip_code' => !empty($row['zip_code']) ? (string) $row['zip_code'] : null,
            'address' => !empty($row['address']) ? (string) $row['address'] : null,
            'status' => $status,
            // Motivo/data de cancelamento (2026-08-26) — o consumidor loga isso ao
            // aplicar um status=0, em vez de só saber "foi desativado" sem saber por quê.
            'cancellation_reason' => !empty($row['cancellation_reason']) ? (string) $row['cancellation_reason'] : null,
            'cancelled_at' => !empty($row['cancelled_at']) ? date('c', strtotime((string) $row['cancelled_at'])) : null,
            'updated_at' => $row['updated_at'] !== null ? date('c', strtotime((string) $row['updated_at'])) : null,
        ];
    }

    /** @param array<string, mixed> $row */
    private function accountantChangePayload(array $row): array
    {
        $status = ($row['deleted_at'] ?? null) !== null && ($row['deleted_at'] ?? '') !== ''
            ? 0
            : (int) ($row['status'] ?? 0);

        return [
            'external_code' => $row['external_code'] !== null ? (string) $row['external_code'] : null,
            // Documento (CPF de contador autônomo, em geral) removido do payload
            // (2026-08-26) — o consumidor de certificados nunca teve coluna pra
            // guardar isso (a máscara não protegia nada de fato, só trafegava um
            // dado pessoal que ninguém usava do outro lado).
            'name' => (string) ($row['name'] ?? ''),
            // Lista de e-mails de contato ativos (accountant_contacts), principal
            // primeiro — substitui o antigo campo `email` único (que só lia a coluna
            // legada accountants.email). Um escritório pode ter N contatos reais no
            // SindG; quantos deles o consumidor usa é decisão do lado consumidor, não
            // truncado aqui.
            'emails' => $this->contactEmailsFromConcat($row['contact_emails'] ?? null),
            'status' => $status,
            'updated_at' => $row['updated_at'] !== null ? date('c', strtotime((string) $row['updated_at'])) : null,
        ];
    }

    /** @return list<string> */
    private function contactEmailsFromConcat(mixed $concat): array
    {
        if (!is_string($concat) || $concat === '') {
            return [];
        }

        $emails = array_map('trim', explode('|', $concat));

        return array_values(array_filter($emails, static fn (string $email): bool => $email !== ''));
    }

    #[OA\Get(
        path: '/api/integrations/certificates/companies',
        operationId: 'certificateCompaniesDetail',
        summary: 'Detalhe pontual de contribuinte',
        description: 'Consulta cadastral pontual por código externo ou documento, sem o contexto de elegibilidade REPIS.',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        parameters: [
            new OA\Parameter(name: 'external_code', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'document', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Contribuinte encontrado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/CertificateDetailItem'),
                        new OA\Property(property: 'message', type: 'string', example: 'Registro encontrado.'),
                    ],
                    type: 'object'
                )),
            new OA\Response(response: 400, description: 'Nenhum identificador informado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Contribuinte não encontrado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Documento duplicado no tenant',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companiesDetail(): void
    {
        $this->detailLookup(
            '/api/integrations/certificates/companies',
            fn (int $tenantId, string $externalCode) => $this->findCompanyByExternalCode($tenantId, $externalCode),
            fn (int $tenantId, string $document) => $this->findCompanyByDocument($tenantId, $document),
            fn (array $row) => $this->companyDetailPayload($row),
        );
    }

    #[OA\Get(
        path: '/api/integrations/certificates/accountants',
        operationId: 'certificateAccountantsDetail',
        summary: 'Detalhe pontual de escritório de contabilidade',
        description: 'Consulta cadastral pontual de escritório por código externo ou documento.',
        tags: ['Integração Certificados'],
        security: [['certificateBearerToken' => []]],
        parameters: [
            new OA\Parameter(name: 'external_code', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'document', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Escritório encontrado',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/CertificateDetailItem'),
                        new OA\Property(property: 'message', type: 'string', example: 'Registro encontrado.'),
                    ],
                    type: 'object'
                )),
            new OA\Response(response: 400, description: 'Nenhum identificador informado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Token ausente, inválido ou expirado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Token sem escopo, revogado ou tenant inativo',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Escritório não encontrado',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Documento duplicado no tenant',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 429, description: 'Limite de requisições excedido para este token. Verifique o header Retry-After.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function accountantsDetail(): void
    {
        $this->detailLookup(
            '/api/integrations/certificates/accountants',
            fn (int $tenantId, string $externalCode) => $this->findAccountantByExternalCode($tenantId, $externalCode),
            fn (int $tenantId, string $document) => $this->findAccountantByDocument($tenantId, $document),
            fn (array $row) => $this->accountantDetailPayload($row),
        );
    }

    /**
     * @param callable(int, string): array{duplicate: bool, company?: ?array<string, mixed>, accountant?: ?array<string, mixed>} $byExternalCode
     * @param callable(int, string): array{duplicate: bool, company?: ?array<string, mixed>, accountant?: ?array<string, mixed>} $byDocument
     * @param callable(array<string, mixed>, bool): array<string, mixed> $payloadBuilder
     */
    private function detailLookup(string $endpoint, callable $byExternalCode, callable $byDocument, callable $payloadBuilder): void
    {
        $startedAt = microtime(true);
        $auth = $this->authenticateTechnicalToken([self::SCOPE, self::SCOPE_PII]);

        if (!$auth['success']) {
            $this->respondAuthFailure($auth, $endpoint, $startedAt);
            return;
        }

        $tenantId = (int) $auth['tenant_id'];
        $tokenId = (int) $auth['token_id'];
        $unmaskDocument = ($auth['scope'] ?? '') === self::SCOPE_PII;
        $externalCode = trim((string) ($_GET['external_code'] ?? ''));
        $document = trim((string) ($_GET['document'] ?? ''));

        if ($externalCode === '' && $document === '') {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 400, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Informe external_code ou document para localizar o registro.',
            ], 400);
            return;
        }

        $lookup = $externalCode !== '' ? $byExternalCode($tenantId, $externalCode) : $byDocument($tenantId, $document);

        if ($lookup['duplicate'] === true) {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 409, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Há mais de um registro com o identificador informado neste sindicato. Corrija o cadastro antes da consulta automática.',
            ], 409);
            return;
        }

        $row = $lookup['company'] ?? $lookup['accountant'] ?? null;
        if ($row === null) {
            $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 404, null, $startedAt);
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Registro não encontrado para o identificador informado.',
            ], 404);
            return;
        }

        $this->logIntegrationCall($endpoint, $tenantId, $tokenId, 200, 1, $startedAt);
        Router::json([
            'success' => true,
            'data' => $payloadBuilder($row, $unmaskDocument),
            'message' => 'Registro encontrado.',
        ]);
    }

    public function tokensList(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato inválido para listar tokens.', 400);
            return;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, scope, rate_limit_max_requests, token_prefix, status, expires_at, last_used_at, revoked_at, created_at, updated_at
             FROM tenant_integration_tokens
             WHERE tenant_id = :tenant_id
             ORDER BY status DESC, created_at DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(true, $this->withRateLimitUsage($rows), 'Tokens técnicos carregados.');
    }

    /**
     * @param array<int, array<string, mixed>> $tokens
     * @return array<int, array<string, mixed>>
     */
    private function withRateLimitUsage(array $tokens): array
    {
        $tokenIds = array_column($tokens, 'id');
        $usageByToken = [];

        if ($tokenIds !== []) {
            $placeholders = implode(',', array_fill(0, count($tokenIds), '?'));
            $usageStmt = Database::getInstance()->getConnection()->prepare(
                "SELECT token_id, COUNT(*) AS total
                 FROM integration_api_logs
                 WHERE token_id IN ({$placeholders}) AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
                 GROUP BY token_id"
            );
            $usageStmt->execute([...$tokenIds, self::RATE_LIMIT_WINDOW_SECONDS]);
            foreach ($usageStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $usageByToken[(int) $row['token_id']] = (int) $row['total'];
            }
        }

        foreach ($tokens as &$token) {
            $token['requests_in_window'] = $usageByToken[(int) $token['id']] ?? 0;
            $token['rate_limit_max'] = $token['rate_limit_max_requests'] !== null
                ? (int) $token['rate_limit_max_requests']
                : self::RATE_LIMIT_MAX_REQUESTS;
        }

        return $tokens;
    }

    public function integrationLogsList(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato inválido para listar histórico de chamadas.', 400);
            return;
        }

        $limit = (int) ($_GET['limit'] ?? 200);
        $limit = max(1, min(500, $limit ?: 200));

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT l.created_at, l.endpoint, l.status_code, l.ip_address, l.response_count, l.duration_ms,
                    t.name AS token_name, t.token_prefix
             FROM integration_api_logs l
             LEFT JOIN tenant_integration_tokens t ON t.id = l.token_id
             WHERE l.tenant_id = :tenant_id
             ORDER BY l.created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $this->respond(true, $stmt->fetchAll(PDO::FETCH_ASSOC), 'Histórico de chamadas carregado.');
    }

    public function tokensStore(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0 || !$this->tenantExists($tenantId)) {
            $this->respond(false, [], 'Sindicato inválido para criar token.', 400);
            return;
        }

        $payload = $this->jsonBody();
        $name = trim((string) ($payload['name'] ?? 'Sistema de Certificados'));
        $expiresAt = trim((string) ($payload['expires_at'] ?? ''));
        $rateLimitMaxRequests = isset($payload['rate_limit_max_requests']) && $payload['rate_limit_max_requests'] !== ''
            ? (int) $payload['rate_limit_max_requests']
            : null;
        // Escopo padrão (mascarado) a menos que explicitamente pedido o elevado (CNPJ completo,
        // exceção justificada — ver SCOPE_PII). Nunca aceitar valor livre do cliente.
        $allowedScopes = [self::SCOPE, self::SCOPE_PII];
        $scope = trim((string) ($payload['scope'] ?? self::SCOPE));
        if (!in_array($scope, $allowedScopes, true)) {
            $this->respond(false, [], 'Escopo de token inválido.', 400);
            return;
        }

        if ($name === '') {
            $name = 'Sistema de Certificados';
        }

        if ($expiresAt !== '' && strtotime($expiresAt) === false) {
            $this->respond(false, [], 'Validade do token inválida.', 400);
            return;
        }

        if ($rateLimitMaxRequests !== null && $rateLimitMaxRequests <= 0) {
            $this->respond(false, [], 'Limite de requisições por minuto deve ser maior que zero.', 400);
            return;
        }

        $plainToken = $this->generatePlainToken();
        $hash = hash('sha256', $plainToken);
        $prefix = substr($plainToken, 0, 12);

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_integration_tokens
                (tenant_id, name, scope, rate_limit_max_requests, token_hash, token_prefix, status, expires_at, created_by)
             VALUES
                (:tenant_id, :name, :scope, :rate_limit_max_requests, :token_hash, :token_prefix, 1, :expires_at, :created_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'name' => mb_substr($name, 0, 120),
            'scope' => $scope,
            'rate_limit_max_requests' => $rateLimitMaxRequests,
            'token_hash' => $hash,
            'token_prefix' => $prefix,
            'expires_at' => $expiresAt !== '' ? date('Y-m-d H:i:s', strtotime($expiresAt)) : null,
            'created_by' => (int) ($user['id'] ?? 0) ?: null,
        ]);

        $this->auditLog('create', 'tenant_integration_token', null, [], [
            'tenant_id' => $tenantId,
            'name' => $name,
            'scope' => $scope,
        ], $tenantId);

        $this->respond(true, [
            'token' => $plainToken,
            'token_prefix' => $prefix,
            'scope' => $scope,
        ], 'Token técnico criado. Copie agora; ele não será exibido novamente.');
    }

    public function tokensRevoke(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        $tokenId = (int) ($params['token_id'] ?? ($_GET['token_id'] ?? 0));

        if ($tenantId <= 0 || $tokenId <= 0) {
            $this->respond(false, [], 'Token inválido para revogação.', 400);
            return;
        }

        $updated = Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_integration_tokens
             SET status = 0, revoked_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $updated->execute(['id' => $tokenId, 'tenant_id' => $tenantId]);

        if ($updated->rowCount() < 1) {
            $this->respond(false, [], 'Token não encontrado para este sindicato.', 404);
            return;
        }

        $this->auditLog('revoke', 'tenant_integration_token', $tokenId, [], ['tenant_id' => $tenantId], $tenantId);
        $this->respond(true, [], 'Token técnico revogado.');
    }

    public function tokensRotate(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        $tokenId = (int) ($params['token_id'] ?? ($_GET['token_id'] ?? 0));

        if ($tenantId <= 0 || $tokenId <= 0) {
            $this->respond(false, [], 'Token inválido para rotação.', 400);
            return;
        }

        $plainToken = $this->generatePlainToken();
        $prefix = substr($plainToken, 0, 12);
        $stmt = Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_integration_tokens
             SET token_hash = :token_hash,
                 token_prefix = :token_prefix,
                 status = 1,
                 revoked_at = NULL,
                 last_used_at = NULL
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'token_hash' => hash('sha256', $plainToken),
            'token_prefix' => $prefix,
            'id' => $tokenId,
            'tenant_id' => $tenantId,
        ]);

        if ($stmt->rowCount() < 1) {
            $this->respond(false, [], 'Token não encontrado para este sindicato.', 404);
            return;
        }

        // Rotação nunca muda o escopo do token — busca o valor real gravado para
        // devolver corretamente na resposta (antes retornava self::SCOPE fixo, o que
        // mentia para tokens com escopo elevado).
        $scopeStmt = Database::getInstance()->getConnection()->prepare(
            'SELECT scope FROM tenant_integration_tokens WHERE id = :id AND tenant_id = :tenant_id'
        );
        $scopeStmt->execute(['id' => $tokenId, 'tenant_id' => $tenantId]);
        $scope = (string) ($scopeStmt->fetchColumn() ?: self::SCOPE);

        $this->auditLog('rotate', 'tenant_integration_token', $tokenId, [], ['tenant_id' => $tenantId], $tenantId);
        $this->respond(true, [
            'token' => $plainToken,
            'token_prefix' => $prefix,
            'scope' => $scope,
        ], 'Token técnico rotacionado. Copie agora; ele não será exibido novamente.');
    }

    /**
     * Autosserviço do tenant (Configurações > Integrações): mesmo CRUD de
     * tokensList()/Store()/Revoke()/Rotate() acima, só que tenant_id vem da
     * sessão (nunca de parâmetro de URL) e o escopo é sempre o padrão
     * mascarado — autosserviço nunca emite o escopo elevado
     * (self::SCOPE_PII), só a SHZ Master pode, pela tela interna, quando
     * justificado. Até aqui só a SHZ Master conseguia gerar esse token
     * técnico (o tenant só configurava a credencial de saída, sentido
     * oposto); o tenant precisa poder gerar o próprio token sem depender
     * do suporte.
     */
    private function requireSindgTokensAccess(bool $json = false): ?array
    {
        $user = $this->requireTenantPanelContext($json);
        if ($user === null) {
            return null;
        }

        $isSupportMode = (string) ($user['role'] ?? '') === Roles::SUPER_ADMIN
            && !empty($_SESSION['is_impersonating']);

        if ($isSupportMode || $this->hasPermission(Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES, $user)) {
            return $user;
        }

        $this->forbid($json);
        return null;
    }

    public function tenantTokensList(): void
    {
        $user = $this->requireSindgTokensAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, scope, rate_limit_max_requests, token_prefix, status, expires_at, last_used_at, revoked_at, created_at, updated_at
             FROM tenant_integration_tokens
             WHERE tenant_id = :tenant_id
             ORDER BY status DESC, created_at DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(true, $this->withRateLimitUsage($rows), 'Tokens técnicos carregados.');
    }

    public function tenantTokensStore(): void
    {
        $user = $this->requireSindgTokensAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $payload = $this->jsonBody();
        $name = trim((string) ($payload['name'] ?? 'Sistema de Certificados'));
        $expiresAt = trim((string) ($payload['expires_at'] ?? ''));
        $rateLimitMaxRequests = isset($payload['rate_limit_max_requests']) && $payload['rate_limit_max_requests'] !== ''
            ? (int) $payload['rate_limit_max_requests']
            : null;

        if ($name === '') {
            $name = 'Sistema de Certificados';
        }

        if ($expiresAt !== '' && strtotime($expiresAt) === false) {
            $this->respond(false, [], 'Validade do token inválida.', 400);
            return;
        }

        if ($rateLimitMaxRequests !== null && $rateLimitMaxRequests <= 0) {
            $this->respond(false, [], 'Limite de requisições por minuto deve ser maior que zero.', 400);
            return;
        }

        $plainToken = $this->generatePlainToken();
        $hash = hash('sha256', $plainToken);
        $prefix = substr($plainToken, 0, 12);

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_integration_tokens
                (tenant_id, name, scope, rate_limit_max_requests, token_hash, token_prefix, status, expires_at, created_by)
             VALUES
                (:tenant_id, :name, :scope, :rate_limit_max_requests, :token_hash, :token_prefix, 1, :expires_at, :created_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'name' => mb_substr($name, 0, 120),
            'scope' => self::SCOPE,
            'rate_limit_max_requests' => $rateLimitMaxRequests,
            'token_hash' => $hash,
            'token_prefix' => $prefix,
            'expires_at' => $expiresAt !== '' ? date('Y-m-d H:i:s', strtotime($expiresAt)) : null,
            'created_by' => (int) ($user['id'] ?? 0) ?: null,
        ]);

        $this->auditLog('create', 'tenant_integration_token', null, [], [
            'tenant_id' => $tenantId,
            'name' => $name,
            'scope' => self::SCOPE,
        ], $tenantId);

        $this->respond(true, [
            'token' => $plainToken,
            'token_prefix' => $prefix,
            'scope' => self::SCOPE,
        ], 'Token técnico criado. Copie agora; ele não será exibido novamente.');
    }

    public function tenantTokensRevoke(): void
    {
        $user = $this->requireSindgTokensAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $tokenId = (int) ($_GET['token_id'] ?? 0);

        if ($tokenId <= 0) {
            $this->respond(false, [], 'Token inválido para revogação.', 400);
            return;
        }

        $updated = Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_integration_tokens
             SET status = 0, revoked_at = NOW()
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $updated->execute(['id' => $tokenId, 'tenant_id' => $tenantId]);

        if ($updated->rowCount() < 1) {
            $this->respond(false, [], 'Token não encontrado.', 404);
            return;
        }

        $this->auditLog('revoke', 'tenant_integration_token', $tokenId, [], ['tenant_id' => $tenantId], $tenantId);
        $this->respond(true, [], 'Token técnico revogado.');
    }

    public function tenantTokensRotate(): void
    {
        $user = $this->requireSindgTokensAccess(true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $tokenId = (int) ($_GET['token_id'] ?? 0);

        if ($tokenId <= 0) {
            $this->respond(false, [], 'Token inválido para rotação.', 400);
            return;
        }

        $plainToken = $this->generatePlainToken();
        $prefix = substr($plainToken, 0, 12);
        $stmt = Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_integration_tokens
             SET token_hash = :token_hash,
                 token_prefix = :token_prefix,
                 status = 1,
                 revoked_at = NULL,
                 last_used_at = NULL
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $stmt->execute([
            'token_hash' => hash('sha256', $plainToken),
            'token_prefix' => $prefix,
            'id' => $tokenId,
            'tenant_id' => $tenantId,
        ]);

        if ($stmt->rowCount() < 1) {
            $this->respond(false, [], 'Token não encontrado.', 404);
            return;
        }

        $scopeStmt = Database::getInstance()->getConnection()->prepare(
            'SELECT scope FROM tenant_integration_tokens WHERE id = :id AND tenant_id = :tenant_id'
        );
        $scopeStmt->execute(['id' => $tokenId, 'tenant_id' => $tenantId]);
        $scope = (string) ($scopeStmt->fetchColumn() ?: self::SCOPE);

        $this->auditLog('rotate', 'tenant_integration_token', $tokenId, [], ['tenant_id' => $tenantId], $tenantId);
        $this->respond(true, [
            'token' => $plainToken,
            'token_prefix' => $prefix,
            'scope' => $scope,
        ], 'Token técnico rotacionado. Copie agora; ele não será exibido novamente.');
    }

    /**
     * GET /admin/shz/api/sindicato/{tenant_id}/sindg-certificates
     *
     * Espelha ConfiguracoesController::sindgCertificatesStatus() (self-service
     * do tenant) para o lado SHZ master — mesma tabela
     * (sindg_certificates_credentials), mesmo formato de resposta, só que o
     * tenant vem do parâmetro da rota em vez da sessão do usuário logado.
     * Suporte pode configurar esta credencial pelo tenant quando ele não
     * souber fazer sozinho, sem precisar entrar em modo impersonation.
     */
    public function sindgCertificatesStatus(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato inválido para consultar credencial.', 400);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare(
            'SELECT base_url, status, last_error, updated_at, sincronizar_data_convencao
             FROM sindg_certificates_credentials
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        $cursorStatement = $pdo->prepare(
            'SELECT last_run_at, last_run_status FROM sindg_certificates_sync_cursor WHERE tenant_id = :tenant_id LIMIT 1'
        );
        $cursorStatement->execute(['tenant_id' => $tenantId]);
        $cursor = $cursorStatement->fetch(PDO::FETCH_ASSOC);

        $this->respond(true, [
            'configured' => $row !== false,
            'base_url' => $row['base_url'] ?? null,
            'status' => $row['status'] ?? null,
            'last_error' => $row['last_error'] ?? null,
            'last_run_at' => $cursor['last_run_at'] ?? null,
            'last_run_status' => $cursor['last_run_status'] ?? null,
            'sincronizar_data_convencao' => (bool) ($row['sincronizar_data_convencao'] ?? false),
        ], 'Status carregado.');
    }

    /**
     * POST /admin/shz/api/sindicato/{tenant_id}/sindg-certificates
     *
     * Espelha ConfiguracoesController::sindgCertificatesStore() — token
     * write-only (em branco preserva o já salvo), cifrado via
     * CredentialService. Mesma tabela que a versão self-service do tenant;
     * qualquer uma das duas telas edita a mesma credencial.
     */
    public function sindgCertificatesStore(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0 || !$this->tenantExists($tenantId)) {
            $this->respond(false, [], 'Sindicato inválido para salvar credencial.', 400);
            return;
        }

        $payload = $this->jsonBody();
        $baseUrl = trim((string) ($payload['base_url'] ?? ''));
        $token = trim((string) ($payload['token'] ?? ''));
        $sincronizarDataConvencao = !empty($payload['sincronizar_data_convencao']) ? 1 : 0;

        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            $this->respond(false, [], 'Informe uma URL base válida (ex.: https://sindicato.exemplo.com.br).', 422);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $existingStatement = $pdo->prepare('SELECT id, token_enc FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id LIMIT 1');
        $existingStatement->execute(['tenant_id' => $tenantId]);
        $existing = $existingStatement->fetch(PDO::FETCH_ASSOC);

        if ($existing === false && $token === '') {
            $this->respond(false, [], 'Token é obrigatório na primeira configuração.', 422);
            return;
        }

        try {
            $credentialService = new CredentialService();
            $tokenEnc = $token !== ''
                ? $credentialService->encrypt($token)
                : (string) ($existing['token_enc'] ?? '');

            $pdo->prepare(
                'INSERT INTO sindg_certificates_credentials (tenant_id, base_url, token_enc, status, sincronizar_data_convencao)
                 VALUES (:tenant_id, :base_url, :token_enc, "configured", :sincronizar_data_convencao)
                 ON DUPLICATE KEY UPDATE
                    base_url = VALUES(base_url),
                    token_enc = VALUES(token_enc),
                    status = "configured",
                    last_error = NULL,
                    sincronizar_data_convencao = VALUES(sincronizar_data_convencao)'
            )->execute([
                'tenant_id' => $tenantId,
                'base_url' => $baseUrl,
                'token_enc' => $tokenEnc,
                'sincronizar_data_convencao' => $sincronizarDataConvencao,
            ]);

            $this->auditLog('SINDG_CERTIFICATES_CREDENTIALS_SAVE', 'sindg_certificates_credentials', $tenantId, [], [
                'base_url' => $baseUrl,
                'token_rotacionado' => $token !== '',
                'sincronizar_data_convencao' => (bool) $sincronizarDataConvencao,
                'via_suporte_shz' => true,
            ], $tenantId);
            Logger::write('Credencial de integração com o sistema de certificados salva (suporte SHZ)', 'INFO', [
                'tenant_id' => $tenantId,
                'shz_user_id' => (int) ($user['id'] ?? 0),
                'token_rotacionado' => $token !== '',
            ]);

            $this->respond(true, [], 'Credencial salva com sucesso.');
        } catch (Throwable $exception) {
            Logger::write('Falha ao salvar credencial do sistema de certificados (suporte SHZ)', 'ERROR', [
                'tenant_id' => $tenantId,
                'message' => $exception->getMessage(),
            ]);
            $this->respond(false, [], 'Erro ao salvar credencial.', 500);
        }
    }

    /**
     * DELETE /admin/shz/api/sindicato/{tenant_id}/sindg-certificates
     *
     * Espelha ConfiguracoesController::sindgCertificatesDelete().
     */
    public function sindgCertificatesDelete(array $params = []): void
    {
        $user = $this->requirePermission(Permissions::PANEL_SHZ_ACCESS, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantIdFromParams($params);
        if ($tenantId <= 0) {
            $this->respond(false, [], 'Sindicato inválido para remover credencial.', 400);
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM sindg_certificates_credentials WHERE tenant_id = :tenant_id'
        )->execute(['tenant_id' => $tenantId]);

        $this->auditLog('SINDG_CERTIFICATES_CREDENTIALS_DELETE', 'sindg_certificates_credentials', $tenantId, [], [
            'via_suporte_shz' => true,
        ], $tenantId);
        Logger::write('Credencial de integração com o sistema de certificados removida (suporte SHZ)', 'INFO', [
            'tenant_id' => $tenantId,
            'shz_user_id' => (int) ($user['id'] ?? 0),
        ]);

        $this->respond(true, [], 'Credencial removida.');
    }

    /** @return array{success: bool, status: int, message: string, tenant_id: ?int, token_id: ?int, scope?: string} */
    /** @param list<string> $scopes Escopos aceitos para esta chamada — o token precisa ter exatamente um deles. */
    private function authenticateTechnicalToken(array $scopes): array
    {
        $authorization = $this->authorizationHeader();

        if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Token técnico ausente. Envie Authorization: Bearer {token}.',
                'tenant_id' => null,
                'token_id' => null,
                'retry_after' => null,
            ];
        }

        $plainToken = trim((string) $matches[1]);
        if ($plainToken === '') {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Token técnico inválido.',
                'tenant_id' => null,
                'token_id' => null,
                'retry_after' => null,
            ];
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT tenant_integration_tokens.*, tenants.status AS tenant_status
             FROM tenant_integration_tokens
             INNER JOIN tenants ON tenants.id = tenant_integration_tokens.tenant_id
             WHERE tenant_integration_tokens.token_hash = :hash
             LIMIT 1'
        );
        $stmt->execute(['hash' => hash('sha256', $plainToken)]);
        $token = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($token === false) {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Token técnico inválido.',
                'tenant_id' => null,
                'token_id' => null,
                'retry_after' => null,
            ];
        }

        $tenantId = (int) $token['tenant_id'];
        $tokenId = (int) $token['id'];

        if ((int) $token['status'] !== 1) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Token técnico revogado ou inativo.',
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'retry_after' => null,
            ];
        }

        if ((int) $token['tenant_status'] !== 1) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Sindicato inativo para integrações técnicas.',
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'retry_after' => null,
            ];
        }

        if (!empty($token['expires_at']) && strtotime((string) $token['expires_at']) < time()) {
            return [
                'success' => false,
                'status' => 401,
                'message' => 'Token técnico expirado.',
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'retry_after' => null,
            ];
        }

        if (!in_array((string) $token['scope'], $scopes, true)) {
            return [
                'success' => false,
                'status' => 403,
                'message' => 'Token técnico sem escopo para esta consulta.',
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'retry_after' => null,
            ];
        }

        $customMax = $token['rate_limit_max_requests'] !== null ? (int) $token['rate_limit_max_requests'] : null;
        $rateLimit = $this->checkRateLimit($tokenId, $customMax);
        if (!$rateLimit['allowed']) {
            return [
                'success' => false,
                'status' => 429,
                'message' => 'Limite de requisições excedido para este token. Tente novamente em alguns segundos.',
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'retry_after' => $rateLimit['retry_after'],
            ];
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_integration_tokens SET last_used_at = NOW() WHERE id = :id'
        )->execute(['id' => $tokenId]);

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Autenticado.',
            'tenant_id' => $tenantId,
            'token_id' => $tokenId,
            'retry_after' => null,
            'scope' => (string) $token['scope'],
        ];
    }

    /** @return array{allowed: bool, retry_after: int} */
    private function checkRateLimit(int $tokenId, ?int $customMax = null): array
    {
        $max = $customMax !== null && $customMax > 0 ? $customMax : self::RATE_LIMIT_MAX_REQUESTS;
        $connection = Database::getInstance()->getConnection();
        $stmt = $connection->prepare(
            'SELECT COUNT(*) AS total, MIN(created_at) AS oldest
             FROM integration_api_logs
             WHERE token_id = :token_id
                AND created_at > DATE_SUB(NOW(), INTERVAL :window SECOND)'
        );
        $stmt->bindValue(':token_id', $tokenId, PDO::PARAM_INT);
        $stmt->bindValue(':window', self::RATE_LIMIT_WINDOW_SECONDS, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($row['total'] ?? 0);
        if ($total < $max) {
            return ['allowed' => true, 'retry_after' => 0];
        }

        $oldest = isset($row['oldest']) ? strtotime((string) $row['oldest']) : false;
        $elapsed = $oldest !== false ? (time() - $oldest) : 0;
        $retryAfter = max(1, self::RATE_LIMIT_WINDOW_SECONDS - $elapsed);

        return ['allowed' => false, 'retry_after' => $retryAfter];
    }

    /** @param array{success: bool, status: int, message: string, tenant_id: ?int, token_id: ?int, retry_after: ?int} $auth */
    private function respondAuthFailure(array $auth, string $endpoint, float $startedAt): void
    {
        $this->logIntegrationCall($endpoint, $auth['tenant_id'], $auth['token_id'], (int) $auth['status'], null, $startedAt);

        if (!empty($auth['retry_after'])) {
            header('Retry-After: ' . (int) $auth['retry_after']);
        }

        Router::json([
            'success' => false,
            'data' => [],
            'message' => (string) $auth['message'],
        ], (int) $auth['status']);
    }

    private function authorizationHeader(): string
    {
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            return (string) $_SERVER['HTTP_AUTHORIZATION'];
        }

        if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            foreach ($headers as $name => $value) {
                if (strtolower((string) $name) === 'authorization') {
                    return (string) $value;
                }
            }
        }

        return '';
    }

    /** @return array{duplicate: bool, company: ?array<string, mixed>} */
    private function findCompanyByExternalCode(int $tenantId, string $externalCode): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM companies
             WHERE tenant_id = :tenant_id
                AND external_code = :external_code
                AND deleted_at IS NULL
             LIMIT 2'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'external_code' => $externalCode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'duplicate' => count($rows) > 1,
            'company' => $rows[0] ?? null,
        ];
    }

    /** @return array{duplicate: bool, company: ?array<string, mixed>} */
    private function findCompanyByDocument(int $tenantId, string $document): array
    {
        $normalized = Cnpj::normalize($document);
        if ($normalized === '') {
            return ['duplicate' => false, 'company' => null];
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT *
             FROM companies
             WHERE tenant_id = :tenant_id
                AND deleted_at IS NULL
                AND REPLACE(REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', ''), ' ', '') = :document
             LIMIT 2"
        );
        $stmt->execute(['tenant_id' => $tenantId, 'document' => $normalized]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'duplicate' => count($rows) > 1,
            'company' => $rows[0] ?? null,
        ];
    }

    private function hasBlockingQualityFlags(mixed $flags): bool
    {
        $decoded = $this->toArrayValue($flags);

        foreach ($decoded as $flag) {
            $code = is_array($flag) ? (string) ($flag['code'] ?? '') : (string) $flag;
            if (in_array($code, ['invalid_document', 'zero_document', 'duplicated_document'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $company */
    private function companyPayload(array $company): array
    {
        return [
            'external_code' => $company['external_code'] !== null ? (string) $company['external_code'] : null,
            'name' => (string) ($company['razao_social'] ?? ''),
            // CNPJ nunca mascarado aqui — dado público, ver companyChangePayload().
            'document' => (string) ($company['cnpj'] ?? ''),
        ];
    }

    /** @return array{duplicate: bool, accountant: ?array<string, mixed>} */
    private function findAccountantByExternalCode(int $tenantId, string $externalCode): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM accountants
             WHERE tenant_id = :tenant_id
                AND external_code = :external_code
                AND deleted_at IS NULL
             LIMIT 2'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'external_code' => $externalCode]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'duplicate' => count($rows) > 1,
            'accountant' => $rows[0] ?? null,
        ];
    }

    /** @return array{duplicate: bool, accountant: ?array<string, mixed>} */
    private function findAccountantByDocument(int $tenantId, string $document): array
    {
        $normalized = Cnpj::normalize($document);
        if ($normalized === '') {
            return ['duplicate' => false, 'accountant' => null];
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT *
             FROM accountants
             WHERE tenant_id = :tenant_id
                AND deleted_at IS NULL
                AND REPLACE(REPLACE(REPLACE(REPLACE(document, '.', ''), '/', ''), '-', ''), ' ', '') = :document
             LIMIT 2"
        );
        $stmt->execute(['tenant_id' => $tenantId, 'document' => $normalized]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'duplicate' => count($rows) > 1,
            'accountant' => $rows[0] ?? null,
        ];
    }

    /** @param array<string, mixed> $company */
    private function companyDetailPayload(array $company): array
    {
        $tenantId = (int) ($company['tenant_id'] ?? 0);
        $city = null;
        $cityUf = null;

        if (!empty($company['city_id'])) {
            $cityStmt = Database::getInstance()->getConnection()->prepare(
                'SELECT name, uf FROM cities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
            );
            $cityStmt->execute(['id' => (int) $company['city_id'], 'tenant_id' => $tenantId]);
            $cityRow = $cityStmt->fetch(PDO::FETCH_ASSOC);
            $city = $cityRow['name'] ?? null;
            $cityUf = $cityRow['uf'] ?? null;
        }

        $accountant = null;
        if (!empty($company['id_contador'])) {
            $accountantStmt = Database::getInstance()->getConnection()->prepare(
                'SELECT id, external_code, name, crc_number, phone, responsible_name
                 FROM accountants
                 WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL
                 LIMIT 1'
            );
            $accountantStmt->execute(['id' => (int) $company['id_contador'], 'tenant_id' => $tenantId]);
            $accountantRow = $accountantStmt->fetch(PDO::FETCH_ASSOC);
            if ($accountantRow !== false) {
                $accountantId = (int) ($accountantRow['id'] ?? 0);
                $accountant = [
                    'external_code' => $accountantRow['external_code'] !== null ? (string) $accountantRow['external_code'] : null,
                    'name' => (string) $accountantRow['name'],
                    'crc_number' => $accountantRow['crc_number'] !== null && $accountantRow['crc_number'] !== ''
                        ? (string) $accountantRow['crc_number']
                        : null,
                    'phone' => !empty($accountantRow['phone']) ? (string) $accountantRow['phone'] : null,
                    'responsible_name' => $accountantRow['responsible_name'] !== null && $accountantRow['responsible_name'] !== ''
                        ? (string) $accountantRow['responsible_name']
                        : null,
                    'emails' => $this->activeContactEmails($accountantId, $tenantId),
                ];
            }
        }

        // cnae_principal/ramo_comercio (2026-09-08): expõe a atividade
        // econômica principal da empresa para o consumidor de certificados
        // pré-preencher o formulário de Adesão ao REPIS, que hoje pede os
        // mesmos dados de novo sem nenhum aproveitamento do cadastro.
        $cnaePrincipal = null;
        $ramoComercio = null;
        if (!empty($company['main_activity_id'])) {
            $activityStmt = Database::getInstance()->getConnection()->prepare(
                'SELECT cnae_code, description FROM activities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
            );
            $activityStmt->execute(['id' => (int) $company['main_activity_id'], 'tenant_id' => $tenantId]);
            $activityRow = $activityStmt->fetch(PDO::FETCH_ASSOC);
            if ($activityRow !== false) {
                $cnaePrincipal = $activityRow['cnae_code'] !== null ? (string) $activityRow['cnae_code'] : null;
                $ramoComercio = $activityRow['description'] !== null ? (string) $activityRow['description'] : null;
            }
        }

        return [
            'external_code' => $company['external_code'] !== null ? (string) $company['external_code'] : null,
            'name' => (string) ($company['razao_social'] ?? ''),
            'document' => (string) ($company['cnpj'] ?? ''),
            'email' => $company['email_1'] ?? null,
            'city' => $city,
            'uf' => $cityUf,
            'phone' => !empty($company['phone']) ? (string) $company['phone'] : null,
            'zip_code' => !empty($company['zip_code']) ? (string) $company['zip_code'] : null,
            'address' => !empty($company['address']) ? (string) $company['address'] : null,
            'accountant' => $accountant,
            'cnae_principal' => $cnaePrincipal,
            'ramo_comercio' => $ramoComercio,
            'status' => (int) ($company['status'] ?? 0),
            'cancellation_reason' => !empty($company['cancellation_reason']) ? (string) $company['cancellation_reason'] : null,
            'cancelled_at' => !empty($company['cancelled_at']) ? date('c', strtotime((string) $company['cancelled_at'])) : null,
            'updated_at' => $company['updated_at'] !== null ? date('c', strtotime((string) $company['updated_at'])) : null,
        ];
    }

    /** @param array<string, mixed> $accountant */
    private function accountantDetailPayload(array $accountant): array
    {
        return [
            'external_code' => $accountant['external_code'] !== null ? (string) $accountant['external_code'] : null,
            'name' => (string) ($accountant['name'] ?? ''),
            // Documento removido do payload (2026-08-26) — ver accountantChangePayload().
            'emails' => $this->activeContactEmails((int) ($accountant['id'] ?? 0), (int) ($accountant['tenant_id'] ?? 0)),
            'city' => $accountant['city'] ?? null,
            'uf' => $accountant['uf'] ?? null,
            'status' => (int) ($accountant['status'] ?? 0),
            'updated_at' => $accountant['updated_at'] !== null ? date('c', strtotime((string) $accountant['updated_at'])) : null,
        ];
    }

    /** @return list<string> Consulta pontual (single row) — sem custo de N+1 aqui, ao contrário do changes feed. */
    private function activeContactEmails(int $accountantId, int $tenantId): array
    {
        if ($accountantId <= 0) {
            return [];
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT email FROM accountant_contacts
             WHERE accountant_id = :accountant_id AND tenant_id = :tenant_id
                AND status = 1 AND email IS NOT NULL AND email != ''
             ORDER BY is_primary DESC, id ASC"
        );
        $stmt->execute(['accountant_id' => $accountantId, 'tenant_id' => $tenantId]);

        return array_values(array_filter(
            $stmt->fetchAll(PDO::FETCH_COLUMN),
            static fn ($email): bool => is_string($email) && $email !== ''
        ));
    }

    /** @param array<string, mixed> $company @param array<string, mixed> $result */
    private function eligibilityPayload(int $tenantId, array $company, int $year, array $result): array
    {
        $pendingItems = is_array($result['pending_items'] ?? null) ? $result['pending_items'] : [];
        $required = $result['checked_values']['required_contributions'] ?? [];
        $requiredContributions = [];

        if (is_array($required)) {
            foreach ($required as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $boleto = is_array($item['boleto'] ?? null) ? $item['boleto'] : [];
                $publicUrl = $this->publicBoletoUrlForPendency($tenantId, $boleto);

                $requiredContributions[] = [
                    'contribution_type_id' => (int) ($item['contribution_type_id'] ?? 0),
                    'description' => (string) ($item['description'] ?? ''),
                    'paid' => (bool) ($boleto['paid'] ?? false),
                    'status' => (string) ($boleto['status'] ?? 'missing'),
                    'protocol' => $boleto['protocol'] ?? null,
                    'due_date' => $boleto['due_date'] ?? null,
                    'amount_original' => isset($boleto['amount_original']) ? (float) $boleto['amount_original'] : null,
                    'total_due_amount' => isset($boleto['total_due_amount']) ? (float) $boleto['total_due_amount'] : null,
                    'amount_paid' => isset($boleto['amount_paid']) ? (float) $boleto['amount_paid'] : null,
                    'paid_at' => $boleto['paid_at'] ?? null,
                    'public_second_copy_url' => $publicUrl,
                ];
            }
        }

        $eligible = (string) ($result['status'] ?? '') === 'eligible';
        $reason = $eligible
            ? 'Contribuinte apto para certificado REPIS no exercício informado.'
            : (string) ($pendingItems[0]['message'] ?? 'Contribuinte não atende aos critérios REPIS no exercício informado.');

        return [
            'year' => $year,
            'eligible' => $eligible,
            'status' => $eligible ? 'eligible' : 'ineligible',
            'reason' => $reason,
            'company' => $this->companyPayload($company),
            'required_contributions' => $requiredContributions,
            'pending_items' => $this->pendingItemsPayload($pendingItems),
            'checked_at' => date('c'),
        ];
    }

    /** @param array<int, mixed> $pendingItems */
    private function pendingItemsPayload(array $pendingItems): array
    {
        $items = [];

        foreach ($pendingItems as $item) {
            if (!is_array($item)) {
                continue;
            }

            $items[] = [
                'code' => (string) ($item['code'] ?? ''),
                'message' => (string) ($item['message'] ?? ''),
            ];
        }

        return $items;
    }

    /** @param array<string, mixed> $boleto */
    private function publicBoletoUrlForPendency(int $tenantId, array $boleto): ?string
    {
        $boletoId = (int) ($boleto['id'] ?? 0);
        $paid = (bool) ($boleto['paid'] ?? false);
        $status = (string) ($boleto['status'] ?? '');

        if ($boletoId <= 0 || $paid || $status === 'cancelled') {
            return null;
        }

        $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, $boletoId);
        $baseUrl = defined('BASE_URL') && BASE_URL !== '' ? BASE_URL : '';

        return $baseUrl . '/boleto/?token=' . rawurlencode($token);
    }

    private function logIntegrationCall(
        string $endpoint,
        ?int $tenantId,
        ?int $tokenId,
        int $statusCode,
        ?int $responseCount,
        float $startedAt
    ): void {
        try {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            Database::getInstance()->getConnection()->prepare(
                'INSERT INTO integration_api_logs
                    (tenant_id, token_id, integration, endpoint, ip_address, params_json, status_code, response_count, duration_ms)
                 VALUES
                    (:tenant_id, :token_id, "certificates", :endpoint, :ip_address, :params_json, :status_code, :response_count, :duration_ms)'
            )->execute([
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'endpoint' => $endpoint,
                'ip_address' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                'params_json' => json_encode(DataMasker::maskArray($_GET), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status_code' => $statusCode,
                'response_count' => $responseCount,
                'duration_ms' => $durationMs,
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha ao registrar log da integração de certificados', 'WARN', [
                'endpoint' => $endpoint,
                'tenant_id' => $tenantId,
                'token_id' => $tokenId,
                'status' => $statusCode,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function tenantIdFromParams(array $params): int
    {
        return (int) ($params['tenant_id'] ?? $params['id'] ?? $_GET['id'] ?? $_GET['tenant_id'] ?? 0);
    }

    private function tenantExists(int $tenantId): bool
    {
        $stmt = Database::getInstance()->getConnection()->prepare('SELECT id FROM tenants WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $tenantId]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string, mixed> */
    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function generatePlainToken(): string
    {
        return 'sit_' . bin2hex(random_bytes(32));
    }
}
