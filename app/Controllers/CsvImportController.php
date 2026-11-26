<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Logger;
use App\Repositories\CsvExportRepository;
use App\Repositories\CsvExportPresetRepository;
use App\Security\Permissions;
use App\Services\CsvAccountantImportService;
use App\Services\CsvCompanyImportService;
use App\Services\CsvExportColumnSelectionService;
use App\Services\CsvImportBatchService;
use App\Services\CsvImportCatalog;
use App\Services\CsvContributionImportService;
use App\Services\CsvMasterDataImportService;
use App\Services\CsvImportParser;
use OpenApi\Attributes as OA;
use Throwable;

final class CsvImportController extends Controller
{
    private const MAX_ROWS    = 10000;
    private const MAX_FILE_MB = 15;

    public function page(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT);
        if ($user === null) {
            return;
        }

        $this->render('pages/importacao-csv.php', [
            'user'      => $user,
            'canImport' => true,
        ]);
    }

    #[OA\Get(
        path: '/api/csv-import/template',
        operationId: 'csvImportTemplate',
        summary: 'Baixar template CSV vazio para importacao',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'type', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['contribuintes_completo', 'contribuintes_legado', 'contribuintes_inativacao', 'escritorios_completo', 'escritorios_legado', 'cidades', 'cnaes', 'tipos_contribuicao', 'cct_tabelas'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV template.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    /** GET /api/csv-import/template?type=contribuintes */
    public function template(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) {
            return;
        }

        $catalog = new CsvImportCatalog();
        $typeInput = (string) ($_GET['type'] ?? 'contribuintes_completo');
        if (($message = $catalog->disabledTypeMessage($typeInput)) !== null) {
            $this->respond(false, [], $message, 422);
            return;
        }
        if (!$catalog->isValidType($typeInput)) {
            $this->respond(false, [], 'Tipo de importação inválido.', 422);
            return;
        }

        $type = $catalog->normalizeType($typeInput);
        [$filename, $headers] = $catalog->template($type);

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            if (!$catalog->isCertificateType($type)) {
                fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            }
            fputcsv($out, $headers, $catalog->delimiter($type));
            fclose($out);
        }
    }

    #[OA\Post(
        path: '/api/csv-import/preview',
        operationId: 'csvImportPreview',
        summary: 'Enviar CSV e obter preview de criacao/atualizacao/rejeicao antes de aplicar',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file', 'type'],
                    properties: [
                        new OA\Property(property: 'file',     type: 'string', format: 'binary'),
            new OA\Property(property: 'type',     type: 'string', enum: ['contribuintes_completo', 'contribuintes_legado', 'contribuintes_inativacao', 'escritorios_completo', 'escritorios_legado', 'cidades', 'cnaes', 'tipos_contribuicao', 'cct_tabelas']),
                        new OA\Property(property: 'encoding', type: 'string', example: 'UTF-8'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Preview da importacao gerado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Arquivo invalido ou formato incorreto.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    /** POST /api/csv-import/preview — multipart: file, type, encoding */
    public function preview(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $typeInput = (string) ($_POST['type'] ?? 'contribuintes_completo');
        $encoding = (string) ($_POST['encoding'] ?? 'UTF-8');
        $catalog = new CsvImportCatalog();
        if (($message = $catalog->disabledTypeMessage($typeInput)) !== null) {
            $this->respond(false, [], $message, 422);
            return;
        }
        if (!$catalog->isValidType($typeInput)) {
            $this->respond(false, [], 'Tipo de importação inválido.', 422);
            return;
        }
        $type = $catalog->normalizeType($typeInput);

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->respond(false, [], 'Arquivo não recebido ou com erro de upload.', 422);
            return;
        }

        $fileSize = (int) $_FILES['file']['size'];
        if ($fileSize > self::MAX_FILE_MB * 1024 * 1024) {
            $this->respond(false, [], 'Arquivo excede ' . self::MAX_FILE_MB . 'MB.', 422);
            return;
        }

        $originalName = (string) ($_FILES['file']['name'] ?? '');
        if (preg_match('/\.xlsx?$/i', $originalName) === 1) {
            $this->respond(false, [], 'Envie um arquivo CSV. Planilhas XLS/XLSX com múltiplas abas não são processadas por esta importação.', 422);
            return;
        }

        $content = file_get_contents($_FILES['file']['tmp_name']);
        if ($content === false || trim($content) === '') {
            $this->respond(false, [], 'Arquivo vazio ou ilegível.', 422);
            return;
        }

        // Normalizar encoding para UTF-8
        if ($encoding === 'latin1' || $encoding === 'ISO-8859-1') {
            $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        }
        // Remove BOM se presente
        $content = ltrim($content, "\xEF\xBB\xBF");

        $parser = new CsvImportParser();
        $rows = $parser->parseContent($content);

        if (count($rows) < 2) {
            $this->respond(false, [], 'Arquivo sem linhas de dados (apenas cabeçalho ou vazio).', 422);
            return;
        }

        if (count($rows) - 1 > self::MAX_ROWS) {
            $this->respond(false, [], 'Arquivo excede o limite de ' . self::MAX_ROWS . ' linhas por lote.', 422);
            return;
        }

        $headerMap = $catalog->headerMap($type);
        $headerRowIndex = $parser->detectHeaderRowIndex($rows, $headerMap);
        if ($headerRowIndex > 0) {
            $rows = array_slice($rows, $headerRowIndex);
        }

        $headers    = $parser->normalizeHeaders(array_shift($rows), $headerMap);
        $normalized = $parser->mapRows($rows, $headers, $headerRowIndex + 2);

        $validated = match ($type) {
            'contribuintes_completo', 'contribuintes_legado' => (new CsvCompanyImportService())->validate($normalized, $tenantId),
            'contribuintes_inativacao' => (new CsvCompanyImportService())->validateInactivation($normalized, $tenantId),
            'escritorios_completo', 'escritorios_legado' => (new CsvAccountantImportService())->validate($normalized, $tenantId),
            'cidades', 'cnaes' => (new CsvMasterDataImportService())->validate($type, $normalized, $tenantId),
            'tipos_contribuicao', 'cct_tabelas' => (new CsvContributionImportService())->validate($type, $normalized, $tenantId),
            default         => [],
        };

        $batchService = new CsvImportBatchService();
        $summary = $batchService->summarize($validated);
        $token = $batchService->save($tenantId, $type, $normalized, $validated);

        $this->respond(true, [
            'token'   => $token,
            'type'    => $type,
            'summary' => $summary,
            'rows'    => $validated,
        ], "Preview gerado: {$summary['to_create']} criar, {$summary['to_update']} atualizar, {$summary['rejected']} rejeitados.");
    }

    #[OA\Post(
        path: '/api/csv-import/revalidate',
        operationId: 'csvImportRevalidate',
        summary: 'Revalidar um lote de preview (mesmo token) apos cadastrar referencia faltante',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Preview revalidado com resumo atualizado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Token invalido ou expirado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    /**
     * POST /api/csv-import/revalidate — JSON: { token }
     * Reexecuta a validação sobre as linhas brutas já enviadas no preview
     * original (sem exigir novo upload), usada depois que o usuário cadastra
     * cidade/CNAE/regime faltantes na hora — só contribuintes_completo e
     * contribuintes_legado suportam revalidação hoje.
     */
    public function revalidate(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $body     = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $token    = (string) ($body['token'] ?? '');

        if ($token === '') {
            $this->respond(false, [], 'Token de importação ausente.', 422);
            return;
        }

        $batchService = new CsvImportBatchService();
        $batch = $batchService->load($tenantId, $token);

        if ($batch === null) {
            $this->respond(false, [], 'Token expirado ou inválido. Faça um novo preview.', 422);
            return;
        }

        $type    = (string) ($batch['type'] ?? '');
        $rawRows = (array) ($batch['raw_rows'] ?? []);

        $validated = match ($type) {
            'contribuintes_completo', 'contribuintes_legado' => (new CsvCompanyImportService())->validate($rawRows, $tenantId),
            default => (array) ($batch['rows'] ?? []),
        };

        $batchService->update($tenantId, $token, $validated);
        $summary = $batchService->summarize($validated);

        $this->respond(true, [
            'token'   => $token,
            'type'    => $type,
            'summary' => $summary,
            'rows'    => $validated,
        ], 'Preview atualizado.');
    }

    #[OA\Post(
        path: '/api/csv-import/apply',
        operationId: 'csvImportApply',
        summary: 'Aplicar importacao CSV aprovada (usar token do preview)',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token',             type: 'string'),
                    new OA\Property(property: 'inactivate_absent', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Importacao aplicada com resumo de resultados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Token invalido ou expirado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    /** POST /api/csv-import/apply — JSON: { token, inactivate_absent } */
    public function apply(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $body     = json_decode((string) file_get_contents('php://input'), true) ?? [];
        $token    = (string) ($body['token'] ?? '');
        $inactivateAbsent = (bool) ($body['inactivate_absent'] ?? false);
        $bulkRepis = isset($body['bulk_repis']) && $body['bulk_repis'] === true ? true : null;
        $bulkContributionTypeIds = (isset($body['bulk_contribution_type_ids']) && is_array($body['bulk_contribution_type_ids']) && $body['bulk_contribution_type_ids'] !== [])
            ? array_values(array_filter(array_map('intval', $body['bulk_contribution_type_ids'])))
            : null;
        $bulkAccountantId = isset($body['bulk_accountant_id']) ? ((int) $body['bulk_accountant_id'] ?: null) : null;
        $bulkCertificateBlocked = isset($body['bulk_certificate_blocked']) && $body['bulk_certificate_blocked'] === true ? true : null;
        $bulkDirectMail = isset($body['bulk_direct_mail']) && $body['bulk_direct_mail'] === true ? true : null;

        if ($token === '') {
            $this->respond(false, [], 'Token de importação ausente.', 422);
            return;
        }

        $batchService = new CsvImportBatchService();
        $batch = $batchService->load($tenantId, $token);

        if ($batch === null) {
            $this->respond(false, [], 'Token expirado ou inválido. Faça um novo preview.', 422);
            return;
        }

        $type = (string) ($batch['type'] ?? '');
        $rows = (array) ($batch['rows'] ?? []);
        $catalog = new CsvImportCatalog();
        if (($message = $catalog->disabledTypeMessage($type)) !== null) {
            $this->respond(false, [], $message, 422);
            return;
        }
        if (!$catalog->isValidType($type)) {
            $this->respond(false, [], 'Tipo de importação inválido no lote. Faça um novo preview.', 422);
            return;
        }
        $type = $catalog->normalizeType($type);

        if (in_array($type, ['contribuintes_completo', 'contribuintes_legado'], true)
            && ($bulkContributionTypeIds === null || $bulkContributionTypeIds === [])
            && ($missingLines = $this->missingContributionTypeLines($rows)) !== []
        ) {
            $this->respond(false, [
                'missing_lines' => $missingLines,
            ], 'Selecione ao menos um Tipo de Contribuição em lote ou preencha a coluna Tipos de Contribuição para todos os contribuintes novos.', 422);
            return;
        }

        if ($bulkAccountantId !== null && in_array($type, ['contribuintes_completo', 'contribuintes_legado'], true)) {
            $pdo = \App\Core\Database::getInstance()->getConnection();
            $chk = $pdo->prepare('SELECT COUNT(*) FROM accountants WHERE id = ? AND tenant_id = ? AND deleted_at IS NULL');
            $chk->execute([$bulkAccountantId, $tenantId]);
            if ((int) $chk->fetchColumn() === 0) {
                $this->respond(false, [], 'Escritório selecionado não encontrado.', 422);
                return;
            }
        }

        try {
            $result = match ($type) {
                'contribuintes_completo', 'contribuintes_legado' => (new CsvCompanyImportService())->apply($rows, $tenantId, $inactivateAbsent, $bulkRepis, $bulkContributionTypeIds, $bulkAccountantId, $bulkCertificateBlocked, $bulkDirectMail),
                'contribuintes_inativacao' => (new CsvCompanyImportService())->applyInactivation($rows, $tenantId),
                'escritorios_completo', 'escritorios_legado' => (new CsvAccountantImportService())->apply($rows, $tenantId, $inactivateAbsent),
                'cidades', 'cnaes' => (new CsvMasterDataImportService())->apply($type, $rows, $tenantId),
                'tipos_contribuicao', 'cct_tabelas' => (new CsvContributionImportService())->apply($type, $rows, $tenantId),
                default         => ['created' => 0, 'updated' => 0, 'skipped' => 0],
            };

            $batchService->delete($tenantId, $token);

            $this->auditLog('CSV_IMPORT', $type, null, [], array_merge($result, [
                'type'              => $type,
                'inactivate_absent' => $inactivateAbsent,
            ]), $tenantId);

            Logger::write('Importação CSV aplicada', 'INFO', array_merge($result, [
                'tenant_id' => $tenantId,
                'type'      => $type,
            ]));

            $this->respond(true, $result, "Importação concluída: {$result['created']} criados, {$result['updated']} atualizados, {$result['skipped']} ignorados.");
        } catch (Throwable $e) {
            Logger::write('Erro ao aplicar importação CSV', 'ERROR', [
                'tenant_id' => $tenantId,
                'type'      => $type,
                'error'     => $e->getMessage(),
            ]);
            $this->respond(false, [], 'Erro ao aplicar importação: ' . $e->getMessage(), 500);
        }
    }

    // -------------------------------------------------------------------------
    // Export
    // -------------------------------------------------------------------------


    /**
     * GET /api/csv-import/export/?type=contribuintes[&status=1&city_id=N&...]
     * Exporta dados em CSV pronto para reimportação.
     *
     * Tipos: contribuintes_completo | contribuintes_legado | escritorios_completo | escritorios_legado | cidades | cnaes | tipos_contribuicao | cct_tabelas
     */
    #[OA\Get(
        path: '/api/csv-import/export',
        operationId: 'csvImportExport',
        summary: 'Exportar dados cadastrais atuais em CSV (para backup antes de importar)',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'type', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['contribuintes_completo', 'contribuintes_legado', 'escritorios_completo', 'escritorios_legado', 'cidades', 'cnaes', 'tipos_contribuicao', 'cct_tabelas'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Arquivo CSV com dados atuais.',
                content: new OA\MediaType(mediaType: 'text/csv')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function export(): void
    {
        if ($this->requireTenantPanelContext(true) === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) {
            return;
        }

        $tenantId = $this->tenantId($user);
        $catalog  = new CsvImportCatalog();
        $typeInput = (string) ($_GET['type'] ?? 'contribuintes_completo');
        if (($message = $catalog->disabledTypeMessage($typeInput)) !== null) {
            $this->respond(false, [], $message, 422);
            return;
        }
        if (!$catalog->isValidType($typeInput)) {
            $this->respond(false, [], 'Tipo de exportação inválido.', 422);
            return;
        }
        $type = $catalog->normalizeType($typeInput);

        try {
            [$headers, $rows] = match ($type) {
                'contribuintes_completo' => (new CsvExportRepository())->companiesComplete($tenantId, $_GET),
                'contribuintes_legado' => (new CsvExportRepository())->companiesLegacy($tenantId, $_GET),
                'escritorios_completo' => (new CsvExportRepository())->accountantsComplete($tenantId, $_GET),
                'escritorios_legado' => (new CsvExportRepository())->accountantsLegacy($tenantId, $_GET),
                'cidades', 'cnaes' => (new CsvExportRepository())->masterData($tenantId, $type, (string) ($_GET['status'] ?? '')),
                'tipos_contribuicao' => (new CsvExportRepository())->contributionTypes($tenantId),
                'cct_tabelas' => (new CsvExportRepository())->contributionRates($tenantId),
                default         => throw new \InvalidArgumentException("Tipo de exportação inválido: {$type}"),
            };

            [$headers, $rows] = (new CsvExportColumnSelectionService())->apply($tenantId, $type, $headers, $rows, $_GET);

            Logger::write('Exportação CSV solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'type'      => $type,
                'row_count' => count($rows),
                'filters'   => $_GET,
            ]);

            $this->auditLog('CSV_EXPORT', $type, null, [], [
                'row_count' => count($rows),
                'filters'   => array_diff_key($_GET, array_flip(['type'])),
            ], $tenantId);

            $filename = 'export_' . $type . '_' . date('Ymd_His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            if (count($rows) >= 10000) {
                header('X-Csv-Truncated: 1');
            }

            $output = fopen('php://output', 'w');
            if ($output === false) {
                $this->respond(false, [], 'Não foi possível abrir o stream de saída.', 500);
                return;
            }

            $delimiter = $catalog->delimiter($type);
            if (!$catalog->isCertificateType($type)) {
                fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
            }
            fputcsv($output, $headers, $delimiter);
            foreach ($rows as $row) {
                fputcsv($output, $row, $delimiter);
            }

        } catch (\InvalidArgumentException $e) {
            $this->respond(false, [], $e->getMessage(), 422);
        } catch (\Throwable $e) {
            Logger::write('Erro na exportação CSV', 'ERROR', ['tenant_id' => $tenantId, 'type' => $type, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro interno ao exportar.', 500);
        }
    }

    public function exportPresetsIndex(): void
    {
        if ($this->requireTenantPanelContext(true) === null) { return; }
        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) { return; }
        $tenantId = $this->tenantId($user);
        $catalog = new CsvImportCatalog();
        $typeInput = (string) ($_GET['type'] ?? '');
        $type = $catalog->disabledTypeMessage($typeInput) === null && $catalog->isValidType($typeInput)
            ? $catalog->normalizeType($typeInput)
            : $typeInput;

        $this->respond(true, [
            'presets' => (new CsvExportPresetRepository())->list($tenantId, $type),
        ], 'Presets carregados.');
    }

    public function exportPresetsStore(): void
    {
        $this->saveExportPreset(null);
    }

    public function exportPresetsUpdate(array $params = []): void
    {
        $this->saveExportPreset((int) ($params['id'] ?? ($_GET['id'] ?? 0)));
    }

    public function exportPresetsDestroy(array $params = []): void
    {
        if ($this->requireTenantPanelContext(true) === null) { return; }
        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) { return; }
        $id = (int) ($params['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            $this->respond(false, [], 'Preset não informado.', 422);
            return;
        }

        (new CsvExportPresetRepository())->delete($this->tenantId($user), (int) $user['id'], $id);
        $this->respond(true, [], 'Preset removido.');
    }

    private function saveExportPreset(?int $id): void
    {
        if ($this->requireTenantPanelContext(true) === null) { return; }
        $user = $this->requirePermission(Permissions::TENANT_CSV_IMPORT, true);
        if ($user === null) { return; }
        $tenantId = $this->tenantId($user);
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $name = mb_substr(trim((string) ($payload['name'] ?? '')), 0, 120);
        $catalog = new CsvImportCatalog();
        $typeInput = trim((string) ($payload['type'] ?? ''));
        $type = $catalog->normalizeType($typeInput);
        $columns = $payload['columns'] ?? [];
        if ($name === '' || $catalog->disabledTypeMessage($typeInput) !== null || !$catalog->isValidType($typeInput) || !is_array($columns) || $columns === []) {
            $this->respond(false, [], 'Informe nome, tipo e colunas do preset.', 422);
            return;
        }
        $columns = array_values(array_filter(array_map('strval', $columns)));
        $sortOrder = max(0, (int) ($payload['sort_order'] ?? 0));

        (new CsvExportPresetRepository())->save($tenantId, (int) $user['id'], $id, $name, $type, $columns, $sortOrder);

        $this->respond(true, [], 'Preset salvo.');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private function missingContributionTypeLines(array $rows): array
    {
        $lines = [];
        foreach ($rows as $row) {
            if (($row['action'] ?? '') !== 'create') {
                continue;
            }
            $data = (array) ($row['data'] ?? []);
            if (trim((string) ($data['contribution_types'] ?? '')) === '') {
                $lines[] = (int) ($row['_line'] ?? 0);
            }
        }

        return array_values(array_filter($lines));
    }

}
