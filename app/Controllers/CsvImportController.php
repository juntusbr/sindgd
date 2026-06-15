<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\Permissions;
use App\Support\Cnpj;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class CsvImportController extends Controller
{
    private const MAX_ROWS    = 2000;
    private const TOKEN_TTL   = 3600;   // 1 hora
    private const MAX_FILE_MB = 5;

    // Mapeamento de cabeçalhos aceitos → chave interna (case-insensitive)
    private const HEADER_MAP_CONTRIBUINTES = [
        'contribuinte' => 'razao_social', 'razao social' => 'razao_social', 'razão social' => 'razao_social', 'razao_social' => 'razao_social',
        'fantasia' => 'nome_fantasia', 'nome fantasia' => 'nome_fantasia', 'nome_fantasia' => 'nome_fantasia',
        'cnpj' => 'cnpj',
        'telefone' => 'phone', 'fone' => 'phone', 'phone' => 'phone',
        'email principal' => 'email_1', 'email' => 'email_1', 'e-mail' => 'email_1', 'email_1' => 'email_1',
        'cidade' => 'city_name', 'city_name' => 'city_name', 'city' => 'city_name',
        'uf' => 'city_uf', 'city_uf' => 'city_uf', 'estado' => 'city_uf',
        'cnae' => 'cnae_code', 'cnae_code' => 'cnae_code',
        'regime' => 'regime_name', 'regime_name' => 'regime_name',
        'porte' => 'size_acronym', 'company_size_acronym' => 'size_acronym',
        'escritório' => 'accountant', 'escritorio' => 'accountant', 'accountant_name' => 'accountant', 'contador' => 'accountant',
        'status' => 'status',
    ];

    private const HEADER_MAP_ESCRITORIOS = [
        'escritório' => 'name', 'escritorio' => 'name', 'nome' => 'name', 'name' => 'name',
        'fantasia' => 'trade_name', 'trade_name' => 'trade_name',
        'documento' => 'document', 'cnpj' => 'document', 'cpf' => 'document', 'document' => 'document',
        'crc' => 'crc_number', 'crc_number' => 'crc_number',
        'status crc' => 'crc_status', 'crc_status' => 'crc_status',
        'responsável' => 'responsible_name', 'responsavel' => 'responsible_name', 'responsible_name' => 'responsible_name',
        'cidade' => 'city', 'city' => 'city',
        'uf' => 'uf',
        'status' => 'status',
        'email principal' => 'email', 'email' => 'email',
        'telefone principal' => 'phone', 'fone' => 'phone', 'telefone' => 'phone', 'phone' => 'phone',
    ];

    private const HEADER_MAP_CIDADES = [
        'cidade' => 'name', 'nome' => 'name', 'name' => 'name',
        'uf' => 'uf',
        'ibge' => 'ibge_code', 'código ibge' => 'ibge_code', 'ibge_code' => 'ibge_code',
        'status' => 'status',
    ];

    private const HEADER_MAP_CNAES = [
        'cnae' => 'cnae_code', 'código' => 'cnae_code', 'codigo' => 'cnae_code', 'cnae_code' => 'cnae_code',
        'descrição' => 'description', 'descricao' => 'description', 'description' => 'description',
        'status' => 'status',
    ];

    private const HEADER_MAP_REGIMES = [
        'regime' => 'name', 'nome' => 'name', 'name' => 'name',
        'código' => 'code', 'codigo' => 'code', 'code' => 'code',
        'status' => 'status',
    ];

    private const HEADER_MAP_PORTES = [
        'porte' => 'name', 'nome' => 'name', 'name' => 'name',
        'sigla' => 'acronym', 'acronym' => 'acronym',
        'status' => 'status',
    ];

    // -------------------------------------------------------------------------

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
                schema: new OA\Schema(type: 'string', enum: ['contribuintes', 'escritorios', 'cidades', 'cnaes', 'regimes', 'portes'])),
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

        $type = (string) ($_GET['type'] ?? 'contribuintes');

        [$filename, $headers] = match ($type) {
            'contribuintes' => ['template_contribuintes.csv', ['Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Status']],
            'escritorios'   => ['template_escritorios.csv', ['Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Cidade', 'UF', 'Status', 'Email Principal', 'Telefone Principal']],
            'cidades'       => ['template_cidades.csv', ['Cidade', 'UF', 'IBGE', 'Status']],
            'cnaes'         => ['template_cnaes.csv', ['CNAE', 'Descrição', 'Status']],
            'regimes'       => ['template_regimes.csv', ['Regime', 'Código', 'Status']],
            'portes'        => ['template_portes.csv', ['Porte', 'Sigla', 'Status']],
            default         => ['template_contribuintes.csv', ['Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Status']],
        };

        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8
            fputcsv($out, $headers, ';');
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
                        new OA\Property(property: 'type',     type: 'string', enum: ['contribuintes', 'escritorios', 'cidades', 'cnaes', 'regimes', 'portes']),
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
        $type     = (string) ($_POST['type'] ?? 'contribuintes');
        $encoding = (string) ($_POST['encoding'] ?? 'UTF-8');

        if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $this->respond(false, [], 'Arquivo não recebido ou com erro de upload.', 422);
            return;
        }

        $fileSize = (int) $_FILES['file']['size'];
        if ($fileSize > self::MAX_FILE_MB * 1024 * 1024) {
            $this->respond(false, [], 'Arquivo excede ' . self::MAX_FILE_MB . 'MB.', 422);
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

        $rows = $this->parseCsvContent($content);

        if (count($rows) < 2) {
            $this->respond(false, [], 'Arquivo sem linhas de dados (apenas cabeçalho ou vazio).', 422);
            return;
        }

        if (count($rows) - 1 > self::MAX_ROWS) {
            $this->respond(false, [], 'Arquivo excede o limite de ' . self::MAX_ROWS . ' linhas por lote.', 422);
            return;
        }

        $headerMap = match ($type) {
            'contribuintes' => self::HEADER_MAP_CONTRIBUINTES,
            'escritorios'   => self::HEADER_MAP_ESCRITORIOS,
            'cidades'       => self::HEADER_MAP_CIDADES,
            'cnaes'         => self::HEADER_MAP_CNAES,
            'regimes'       => self::HEADER_MAP_REGIMES,
            'portes'        => self::HEADER_MAP_PORTES,
            default         => self::HEADER_MAP_CONTRIBUINTES,
        };

        $headers    = $this->normalizeHeaders(array_shift($rows), $headerMap);
        $normalized = $this->mapRows($rows, $headers);

        $validated = match ($type) {
            'contribuintes' => $this->validateContribuintes($normalized, $tenantId),
            'escritorios'   => $this->validateEscritorios($normalized, $tenantId),
            'cidades'       => $this->validateCidades($normalized, $tenantId),
            'cnaes'         => $this->validateCnaes($normalized, $tenantId),
            'regimes'       => $this->validateRegimes($normalized, $tenantId),
            'portes'        => $this->validatePortes($normalized, $tenantId),
            default         => [],
        };

        $summary = $this->summarize($validated);
        $token   = $this->saveToken($tenantId, $type, $validated);

        $this->respond(true, [
            'token'   => $token,
            'type'    => $type,
            'summary' => $summary,
            'rows'    => $validated,
        ], "Preview gerado: {$summary['to_create']} criar, {$summary['to_update']} atualizar, {$summary['rejected']} rejeitados.");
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

        if ($token === '') {
            $this->respond(false, [], 'Token de importação ausente.', 422);
            return;
        }

        $batch = $this->loadToken($tenantId, $token);

        if ($batch === null) {
            $this->respond(false, [], 'Token expirado ou inválido. Faça um novo preview.', 422);
            return;
        }

        $type = (string) ($batch['type'] ?? '');
        $rows = (array) ($batch['rows'] ?? []);

        try {
            $result = match ($type) {
                'contribuintes' => $this->applyContribuintes($rows, $tenantId, $inactivateAbsent),
                'escritorios'   => $this->applyEscritorios($rows, $tenantId, $inactivateAbsent),
                'cidades'       => $this->applyMasterData($rows, $tenantId, 'cities', ['name', 'uf'], ['ibge_code']),
                'cnaes'         => $this->applyMasterData($rows, $tenantId, 'activities', ['cnae_code'], ['description']),
                'regimes'       => $this->applyMasterData($rows, $tenantId, 'regimes', ['name'], ['code']),
                'portes'        => $this->applyMasterData($rows, $tenantId, 'company_sizes', ['name'], ['acronym']),
                default         => ['created' => 0, 'updated' => 0, 'skipped' => 0],
            };

            $this->deleteToken($tenantId, $token);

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
    // Parsing
    // -------------------------------------------------------------------------

    /** @return list<list<string>> */
    private function parseCsvContent(string $content): array
    {
        $lines = [];
        $handle = fopen('data://text/plain,' . rawurlencode($content), 'r');
        if ($handle === false) {
            return [];
        }

        // Detectar delimitador: preferir ';', fallback ','
        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = ($firstLine !== false && substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';

        while (($row = fgetcsv($handle, 4096, $delimiter)) !== false) {
            if ($row !== [null]) {
                $lines[] = array_map('trim', $row);
            }
        }
        fclose($handle);

        return $lines;
    }

    /** @param array<string, string> $headerMap @return list<string> internal keys */
    private function normalizeHeaders(array $raw, array $headerMap): array
    {
        return array_map(static function (string $col) use ($headerMap): string {
            $key = mb_strtolower(trim($col));
            return $headerMap[$key] ?? $key;
        }, $raw);
    }

    /**
     * @param list<list<string>> $rows
     * @param list<string> $headers
     * @return list<array<string, string>>
     */
    private function mapRows(array $rows, array $headers): array
    {
        $mapped = [];
        foreach ($rows as $i => $row) {
            $entry = [];
            foreach ($headers as $j => $key) {
                $entry[$key] = isset($row[$j]) ? trim($row[$j]) : '';
            }
            $entry['_line'] = (string) ($i + 2); // +2: header=1, data starts at 2
            $mapped[] = $entry;
        }
        return $mapped;
    }

    // -------------------------------------------------------------------------
    // Validation — Contribuintes
    // -------------------------------------------------------------------------

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateContribuintes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $cnpjOccurrences = [];
        foreach ($rows as $row) {
            $normalizedCnpj = Cnpj::normalize($row['cnpj'] ?? '');
            if ($normalizedCnpj !== '') {
                $cnpjOccurrences[$normalizedCnpj] = ($cnpjOccurrences[$normalizedCnpj] ?? 0) + 1;
            }
        }

        // Lookups bulk
        $allCnpjs         = array_keys($cnpjOccurrences);
        $allCityNames     = array_unique(array_filter(array_column($rows, 'city_name')));
        $allCityUfs       = array_unique(array_filter(array_column($rows, 'city_uf')));
        $allCnaes         = array_unique(array_filter(array_column($rows, 'cnae_code')));
        $allRegimes       = array_unique(array_filter(array_column($rows, 'regime_name')));
        $allSizes         = array_unique(array_filter(array_column($rows, 'size_acronym')));
        $allAccountants   = array_unique(array_filter(array_column($rows, 'accountant')));

        // Existing companies by CNPJ
        $existingMap = $this->fetchExistingCompanies($pdo, $allCnpjs, $tenantId);

        // City lookup: name+uf → id
        $cityMap = $this->fetchCitiesMap($pdo, $allCityNames, $allCityUfs, $tenantId);

        // CNAE lookup: code → id
        $cnaeMap = $this->fetchMapByField($pdo, 'activities', 'cnae_code', $allCnaes, $tenantId);

        // Regime lookup: name → id
        $regimeMap = $this->fetchMapByField($pdo, 'regimes', 'name', $allRegimes, $tenantId);

        // Size lookup: acronym → id
        $sizeMap = $this->fetchMapByField($pdo, 'company_sizes', 'acronym', $allSizes, $tenantId);

        // Accountant lookup: name or document → id
        $accountantMap = $this->fetchAccountantsMap($pdo, $allAccountants, $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $errors   = [];
            $warnings = [];
            $flags    = [];

            $cnpj = Cnpj::normalize($row['cnpj'] ?? '');
            if ($cnpj === '' || strlen($cnpj) !== 14) {
                $errors[] = 'CNPJ inválido ou ausente';
            } elseif (!Cnpj::validate($cnpj)) {
                $errors[] = 'CNPJ com dígitos verificadores inválidos';
            } elseif (($cnpjOccurrences[$cnpj] ?? 0) > 1) {
                $errors[] = 'CNPJ duplicado no arquivo de importação';
            }

            $razaoSocial = mb_substr(trim($row['razao_social'] ?? ''), 0, 180);
            if ($razaoSocial === '') {
                $errors[] = 'Razão Social obrigatória';
            }

            // City lookup
            $cityId = null;
            if (($row['city_name'] ?? '') !== '') {
                $cityKey = mb_strtolower(trim($row['city_name'])) . '|' . mb_strtoupper(trim($row['city_uf'] ?? ''));
                $cityId  = $cityMap[$cityKey] ?? ($cityMap[mb_strtolower(trim($row['city_name']))] ?? null);
                if ($cityId === null) {
                    $warnings[] = 'Cidade não encontrada na base';
                    $flags[]    = 'city_not_found';
                }
            }

            // CNAE lookup
            $cnaeId = null;
            if (($row['cnae_code'] ?? '') !== '') {
                $cnaeId = $cnaeMap[trim($row['cnae_code'])] ?? null;
                if ($cnaeId === null) {
                    $warnings[] = 'CNAE não encontrado na base';
                    $flags[]    = 'cnae_not_found';
                }
            }

            // Regime lookup
            $regimeId = null;
            if (($row['regime_name'] ?? '') !== '') {
                $regimeId = $regimeMap[mb_strtolower(trim($row['regime_name']))] ?? null;
                if ($regimeId === null) {
                    $warnings[] = 'Regime não encontrado na base';
                    $flags[]    = 'regime_not_found';
                }
            }

            // Size lookup
            $sizeId = null;
            if (($row['size_acronym'] ?? '') !== '') {
                $sizeId = $sizeMap[mb_strtoupper(trim($row['size_acronym']))] ?? null;
                if ($sizeId === null) {
                    $warnings[] = 'Porte não encontrado na base';
                    $flags[]    = 'size_not_found';
                }
            }

            // Accountant lookup
            $accountantId = null;
            if (($row['accountant'] ?? '') !== '') {
                $accountantId = $accountantMap[mb_strtolower(trim($row['accountant']))] ?? null;
                if ($accountantId === null) {
                    $warnings[] = 'Escritório não encontrado — será ignorado';
                    $flags[]    = 'accountant_not_found';
                }
            }

            $action     = 'reject';
            $companyId  = null;
            if ($errors === []) {
                $existing  = $existingMap[$cnpj] ?? null;
                $action    = $existing !== null ? 'update' : 'create';
                $companyId = $existing !== null ? (int) $existing['id'] : null;
            }

            $validated[] = [
                '_line'         => (int) ($row['_line'] ?? 0),
                'action'        => $action,
                'errors'        => $errors,
                'warnings'      => $warnings,
                'quality_flags' => $flags,
                'company_id'    => $companyId,
                'data'          => [
                    'cnpj'            => $cnpj,
                    'razao_social'    => $razaoSocial,
                    'nome_fantasia'   => mb_substr(trim($row['nome_fantasia'] ?? ''), 0, 180),
                    'phone'           => mb_substr(trim($row['phone'] ?? ''), 0, 30),
                    'email_1'         => mb_substr(trim($row['email_1'] ?? ''), 0, 180),
                    'city_id'         => $cityId,
                    'main_activity_id'=> $cnaeId,
                    'regime_id'       => $regimeId,
                    'company_size_id' => $sizeId,
                    'id_contador'     => $accountantId,
                    'status'          => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    // -------------------------------------------------------------------------
    // Validation — Escritórios
    // -------------------------------------------------------------------------

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateEscritorios(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $allDocs = array_unique(array_filter(array_map(
            static fn (array $r): string => preg_replace('/\D/', '', $r['document'] ?? '') ?: '',
            $rows
        )));

        // Existing accountants by document
        $existingMap = [];
        if ($allDocs !== []) {
            $in   = implode(',', array_fill(0, count($allDocs), '?'));
            $stmt = $pdo->prepare("SELECT id, document FROM accountants WHERE tenant_id = ? AND document IN ({$in})");
            $stmt->execute([$tenantId, ...$allDocs]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[preg_replace('/\D/', '', (string) $row['document'])] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $errors   = [];
            $warnings = [];

            $document = preg_replace('/\D/', '', $row['document'] ?? '');
            $name     = mb_substr(trim($row['name'] ?? ''), 0, 150);

            if ($document === '' || (strlen($document) !== 11 && strlen($document) !== 14)) {
                $errors[] = 'Documento (CPF/CNPJ) inválido ou ausente';
            }
            if ($name === '') {
                $errors[] = 'Nome obrigatório';
            }

            $action       = 'reject';
            $accountantId = null;
            if ($errors === []) {
                $existing     = $existingMap[$document] ?? null;
                $action       = $existing !== null ? 'update' : 'create';
                $accountantId = $existing;
            }

            $crcStatus = (string) ($row['crc_status'] ?? '');
            if (!in_array($crcStatus, ['active', 'inactive', 'unknown'], true)) {
                $crcStatus = 'unknown';
            }

            $validated[] = [
                '_line'        => (int) ($row['_line'] ?? 0),
                'action'       => $action,
                'errors'       => $errors,
                'warnings'     => $warnings,
                'accountant_id'=> $accountantId,
                'data'         => [
                    'document'         => $document,
                    'document_type'    => strlen($document) === 11 ? 'cpf' : 'cnpj',
                    'name'             => $name,
                    'trade_name'       => mb_substr(trim($row['trade_name'] ?? ''), 0, 180),
                    'crc_number'       => mb_substr(trim($row['crc_number'] ?? ''), 0, 40),
                    'crc_status'       => $crcStatus,
                    'responsible_name' => mb_substr(trim($row['responsible_name'] ?? ''), 0, 150),
                    'city'             => mb_substr(trim($row['city'] ?? ''), 0, 100),
                    'uf'               => mb_strtoupper(mb_substr(trim($row['uf'] ?? ''), 0, 2)),
                    'email'            => mb_substr(trim($row['email'] ?? ''), 0, 180),
                    'phone'            => mb_substr(trim($row['phone'] ?? ''), 0, 30),
                    'status'           => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    // -------------------------------------------------------------------------
    // Validation — Cadastros Base (Cidades, CNAEs, Regimes, Portes)
    // -------------------------------------------------------------------------

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateCidades(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = [];
        if ($allNames !== []) {
            $in   = implode(',', array_fill(0, count($allNames), '?'));
            $stmt = $pdo->prepare("SELECT id, name FROM cities WHERE tenant_id = ? AND LOWER(name) IN ({$in})");
            $stmt->execute([$tenantId, ...$allNames]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[mb_strtolower((string) $row['name'])] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $name   = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $uf     = mb_strtoupper(mb_substr(trim($row['uf'] ?? ''), 0, 2));
            $errors = [];
            if ($name === '') { $errors[] = 'Nome obrigatório'; }
            if ($uf === '' || strlen($uf) !== 2) { $errors[] = 'UF obrigatória (2 letras)'; }

            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line'   => (int) ($row['_line'] ?? 0),
                'action'  => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors'  => $errors,
                'warnings'=> [],
                'item_id' => $existing,
                'data'    => ['name' => $name, 'uf' => $uf, 'ibge_code' => mb_substr(trim($row['ibge_code'] ?? ''), 0, 20), 'status' => ($row['status'] ?? '1') === '0' ? 0 : 1],
            ];
        }
        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateCnaes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allCodes = array_unique(array_filter(array_column($rows, 'cnae_code')));
        $existingMap = [];
        if ($allCodes !== []) {
            $in   = implode(',', array_fill(0, count($allCodes), '?'));
            $stmt = $pdo->prepare("SELECT id, cnae_code FROM activities WHERE tenant_id = ? AND cnae_code IN ({$in})");
            $stmt->execute([$tenantId, ...$allCodes]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[(string) $row['cnae_code']] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $code   = mb_substr(trim($row['cnae_code'] ?? ''), 0, 20);
            $errors = $code === '' ? ['Código CNAE obrigatório'] : [];
            $existing = $existingMap[$code] ?? null;
            $validated[] = [
                '_line'   => (int) ($row['_line'] ?? 0),
                'action'  => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors'  => $errors, 'warnings' => [],
                'item_id' => $existing,
                'data'    => ['cnae_code' => $code, 'description' => mb_substr(trim($row['description'] ?? ''), 0, 200), 'status' => ($row['status'] ?? '1') === '0' ? 0 : 1],
            ];
        }
        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateRegimes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = [];
        if ($allNames !== []) {
            $in   = implode(',', array_fill(0, count($allNames), '?'));
            $stmt = $pdo->prepare("SELECT id, name FROM regimes WHERE tenant_id = ? AND LOWER(name) IN ({$in})");
            $stmt->execute([$tenantId, ...$allNames]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[mb_strtolower((string) $row['name'])] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $name   = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $errors = $name === '' ? ['Nome obrigatório'] : [];
            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line'   => (int) ($row['_line'] ?? 0),
                'action'  => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors'  => $errors, 'warnings' => [],
                'item_id' => $existing,
                'data'    => ['name' => $name, 'code' => mb_substr(trim($row['code'] ?? ''), 0, 20), 'status' => ($row['status'] ?? '1') === '0' ? 0 : 1],
            ];
        }
        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validatePortes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = [];
        if ($allNames !== []) {
            $in   = implode(',', array_fill(0, count($allNames), '?'));
            $stmt = $pdo->prepare("SELECT id, name FROM company_sizes WHERE tenant_id = ? AND LOWER(name) IN ({$in})");
            $stmt->execute([$tenantId, ...$allNames]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[mb_strtolower((string) $row['name'])] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $name   = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $errors = $name === '' ? ['Nome obrigatório'] : [];
            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line'   => (int) ($row['_line'] ?? 0),
                'action'  => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors'  => $errors, 'warnings' => [],
                'item_id' => $existing,
                'data'    => ['name' => $name, 'acronym' => mb_strtoupper(mb_substr(trim($row['acronym'] ?? ''), 0, 20)), 'status' => ($row['status'] ?? '1') === '0' ? 0 : 1],
            ];
        }
        return $validated;
    }

    // -------------------------------------------------------------------------
    // Apply — Contribuintes
    // -------------------------------------------------------------------------

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function applyContribuintes(array $rows, int $tenantId, bool $inactivateAbsent): array
    {
        $pdo     = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $appliedCnpjs = [];

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }

            $d     = (array) $row['data'];
            $flags = json_encode($row['quality_flags'] ?? [], JSON_UNESCAPED_UNICODE);

            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO companies (tenant_id, cnpj, razao_social, nome_fantasia, phone, email_1,
                     city_id, main_activity_id, regime_id, company_size_id, id_contador,
                     status, quality_flags, registered_at, status_repis, direct_mail_enabled)
                     VALUES (:tenant_id, :cnpj, :razao_social, :nome_fantasia, :phone, :email_1,
                     :city_id, :main_activity_id, :regime_id, :company_size_id, :id_contador,
                     :status, :quality_flags, CURDATE(), 0, 1)'
                )->execute([
                    'tenant_id'        => $tenantId,
                    'cnpj'             => $d['cnpj'],
                    'razao_social'     => $d['razao_social'],
                    'nome_fantasia'    => $d['nome_fantasia'] ?: null,
                    'phone'            => $d['phone'] ?: null,
                    'email_1'          => $d['email_1'] ?: null,
                    'city_id'          => $d['city_id'],
                    'main_activity_id' => $d['main_activity_id'],
                    'regime_id'        => $d['regime_id'],
                    'company_size_id'  => $d['company_size_id'],
                    'id_contador'      => $d['id_contador'],
                    'status'           => $d['status'],
                    'quality_flags'    => $flags,
                ]);
                $created++;
            } else {
                $pdo->prepare(
                    'UPDATE companies SET razao_social = :razao_social, nome_fantasia = :nome_fantasia,
                     phone = :phone, email_1 = :email_1, city_id = :city_id,
                     main_activity_id = :main_activity_id, regime_id = :regime_id,
                     company_size_id = :company_size_id, id_contador = :id_contador,
                     status = :status, quality_flags = :quality_flags
                     WHERE id = :id AND tenant_id = :tenant_id'
                )->execute([
                    'razao_social'     => $d['razao_social'],
                    'nome_fantasia'    => $d['nome_fantasia'] ?: null,
                    'phone'            => $d['phone'] ?: null,
                    'email_1'          => $d['email_1'] ?: null,
                    'city_id'          => $d['city_id'],
                    'main_activity_id' => $d['main_activity_id'],
                    'regime_id'        => $d['regime_id'],
                    'company_size_id'  => $d['company_size_id'],
                    'id_contador'      => $d['id_contador'],
                    'status'           => $d['status'],
                    'quality_flags'    => $flags,
                    'id'               => (int) $row['company_id'],
                    'tenant_id'        => $tenantId,
                ]);
                $updated++;
            }

            $appliedCnpjs[] = $d['cnpj'];
        }

        if ($inactivateAbsent && $appliedCnpjs !== []) {
            $in   = implode(',', array_fill(0, count($appliedCnpjs), '?'));
            $pdo->prepare("UPDATE companies SET status = 0 WHERE tenant_id = ? AND cnpj NOT IN ({$in}) AND status = 1")
                ->execute([$tenantId, ...$appliedCnpjs]);
        }

        return compact('created', 'updated', 'skipped');
    }

    // -------------------------------------------------------------------------
    // Apply — Escritórios
    // -------------------------------------------------------------------------

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function applyEscritorios(array $rows, int $tenantId, bool $inactivateAbsent): array
    {
        $pdo     = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $appliedDocs = [];

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }

            $d = (array) $row['data'];

            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO accountants (tenant_id, document, document_type, name, trade_name, crc_number, crc_status,
                     responsible_name, city, uf, email, phone, status)
                     VALUES (:tenant_id, :document, :document_type, :name, :trade_name, :crc_number, :crc_status,
                     :responsible_name, :city, :uf, :email, :phone, :status)'
                )->execute([
                    'tenant_id'        => $tenantId,
                    'document'         => $d['document'],
                    'document_type'    => $d['document_type'],
                    'name'             => $d['name'],
                    'trade_name'       => $d['trade_name'] ?: null,
                    'crc_number'       => $d['crc_number'] ?: null,
                    'crc_status'       => $d['crc_status'],
                    'responsible_name' => $d['responsible_name'] ?: null,
                    'city'             => $d['city'] ?: null,
                    'uf'               => $d['uf'] ?: null,
                    'email'            => $d['email'] ?: null,
                    'phone'            => $d['phone'] ?: null,
                    'status'           => $d['status'],
                ]);
                $created++;
            } else {
                $pdo->prepare(
                    'UPDATE accountants SET name = :name, trade_name = :trade_name,
                     crc_number = :crc_number, crc_status = :crc_status, responsible_name = :responsible_name,
                     city = :city, uf = :uf, email = :email, phone = :phone, status = :status
                     WHERE id = :id AND tenant_id = :tenant_id'
                )->execute([
                    'name'             => $d['name'],
                    'trade_name'       => $d['trade_name'] ?: null,
                    'crc_number'       => $d['crc_number'] ?: null,
                    'crc_status'       => $d['crc_status'],
                    'responsible_name' => $d['responsible_name'] ?: null,
                    'city'             => $d['city'] ?: null,
                    'uf'               => $d['uf'] ?: null,
                    'email'            => $d['email'] ?: null,
                    'phone'            => $d['phone'] ?: null,
                    'status'           => $d['status'],
                    'id'               => (int) $row['accountant_id'],
                    'tenant_id'        => $tenantId,
                ]);
                $updated++;
            }

            $appliedDocs[] = $d['document'];
        }

        if ($inactivateAbsent && $appliedDocs !== []) {
            $in   = implode(',', array_fill(0, count($appliedDocs), '?'));
            $pdo->prepare("UPDATE accountants SET status = 0 WHERE tenant_id = ? AND document NOT IN ({$in}) AND status = 1")
                ->execute([$tenantId, ...$appliedDocs]);
        }

        return compact('created', 'updated', 'skipped');
    }

    // -------------------------------------------------------------------------
    // Apply — Cadastros Base genérico (cidades, cnaes, regimes, portes)
    // -------------------------------------------------------------------------

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $matchFields  Fields used for UPDATE (in addition to tenant_id + item_id)
     * @param list<string> $updateFields Additional fields to update
     * @return array<string, int>
     */
    private function applyMasterData(array $rows, int $tenantId, string $table, array $matchFields, array $updateFields): array
    {
        $pdo     = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $allFields = array_merge($matchFields, $updateFields, ['status']);

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') { $skipped++; continue; }
            $d = (array) $row['data'];

            if ($row['action'] === 'create') {
                $cols   = implode(', ', array_merge(['tenant_id'], $allFields));
                $params = implode(', ', array_merge([':tenant_id'], array_map(static fn (string $f): string => ":{$f}", $allFields)));
                $values = ['tenant_id' => $tenantId];
                foreach ($allFields as $f) {
                    $values[$f] = $d[$f] ?? null;
                }
                $pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$params})")->execute($values);
                $created++;
            } else {
                $sets   = implode(', ', array_map(static fn (string $f): string => "{$f} = :{$f}", array_merge($updateFields, ['status'])));
                $values = ['id' => (int) $row['item_id'], 'tenant_id' => $tenantId];
                foreach (array_merge($updateFields, ['status']) as $f) {
                    $values[$f] = $d[$f] ?? null;
                }
                $pdo->prepare("UPDATE {$table} SET {$sets} WHERE id = :id AND tenant_id = :tenant_id")->execute($values);
                $updated++;
            }
        }

        return compact('created', 'updated', 'skipped');
    }

    // -------------------------------------------------------------------------
    // Helpers de lookup
    // -------------------------------------------------------------------------

    /** @return array<string, array<string, mixed>> keyed by stripped CNPJ */
    private function fetchExistingCompanies(\PDO $pdo, array $cnpjs, int $tenantId): array
    {
        if ($cnpjs === []) {
            return [];
        }
        $cleanCnpjs = array_map(static fn (string $c): string => Cnpj::normalize($c), $cnpjs);
        $cleanCnpjs = array_values(array_filter($cleanCnpjs));
        if ($cleanCnpjs === []) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($cleanCnpjs), '?'));
        $stmt = $pdo->prepare("SELECT id, cnpj FROM companies WHERE tenant_id = ? AND cnpj IN ({$in})");
        $stmt->execute([$tenantId, ...$cleanCnpjs]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[Cnpj::normalize((string) $row['cnpj'])] = $row;
        }
        return $map;
    }

    /** @return array<string, int> "lowercase_name|UF" → id */
    private function fetchCitiesMap(\PDO $pdo, array $names, array $ufs, int $tenantId): array
    {
        if ($names === []) {
            return [];
        }
        $lowerNames = array_map('mb_strtolower', $names);
        $in         = implode(',', array_fill(0, count($lowerNames), '?'));
        $stmt       = $pdo->prepare("SELECT id, name, uf FROM cities WHERE tenant_id = ? AND LOWER(name) IN ({$in})");
        $stmt->execute([$tenantId, ...$lowerNames]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nameKey = mb_strtolower((string) $row['name']);
            $map[$nameKey . '|' . mb_strtoupper((string) $row['uf'])] = (int) $row['id'];
            $map[$nameKey] = (int) $row['id']; // fallback sem UF
        }
        return $map;
    }

    /** @return array<string, int> keyed by normalized field value → id */
    private function fetchMapByField(\PDO $pdo, string $table, string $field, array $values, int $tenantId): array
    {
        if ($values === []) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($values), '?'));
        $stmt = $pdo->prepare("SELECT id, {$field} FROM {$table} WHERE tenant_id = ? AND {$field} IN ({$in})");
        $stmt->execute([$tenantId, ...$values]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[mb_strtolower((string) $row[$field])] = (int) $row['id'];
            $map[mb_strtoupper((string) $row[$field])] = (int) $row['id'];
            $map[(string) $row[$field]] = (int) $row['id'];
        }
        return $map;
    }

    /** @return array<string, int> keyed by lowercase name or document → id */
    private function fetchAccountantsMap(\PDO $pdo, array $values, int $tenantId): array
    {
        if ($values === []) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($values), '?'));
        $stmt = $pdo->prepare("SELECT id, name, document FROM accountants WHERE tenant_id = ? AND (LOWER(name) IN ({$in}) OR document IN ({$in}))");
        $stmt->execute([$tenantId, ...array_values($values), ...array_values($values)]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[mb_strtolower((string) $row['name'])] = (int) $row['id'];
            $map[preg_replace('/\D/', '', (string) $row['document'])] = (int) $row['id'];
        }
        return $map;
    }

    // -------------------------------------------------------------------------
    // Token / temp file
    // -------------------------------------------------------------------------

    private function tempDir(int $tenantId): string
    {
        return dirname(__DIR__, 2) . '/storage/csv_imports/' . $tenantId . '/';
    }

    private function saveToken(int $tenantId, string $type, array $rows): string
    {
        $token = bin2hex(random_bytes(16));
        $dir   = $this->tempDir($tenantId);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        file_put_contents($dir . $token . '.json', json_encode([
            'type'       => $type,
            'tenant_id'  => $tenantId,
            'created_at' => time(),
            'rows'       => $rows,
        ]));
        return $token;
    }

    private function loadToken(int $tenantId, string $token): ?array
    {
        // Sanitize token (hex only)
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $path = $this->tempDir($tenantId) . $token . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || (int) ($data['tenant_id'] ?? 0) !== $tenantId) {
            return null;
        }
        if (time() - (int) ($data['created_at'] ?? 0) > self::TOKEN_TTL) {
            unlink($path);
            return null;
        }
        return $data;
    }

    private function deleteToken(int $tenantId, string $token): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return;
        }
        $path = $this->tempDir($tenantId) . $token . '.json';
        if (is_file($path)) {
            unlink($path);
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function summarize(array $rows): array
    {
        $summary = ['total' => count($rows), 'to_create' => 0, 'to_update' => 0, 'rejected' => 0, 'warnings' => 0];
        foreach ($rows as $row) {
            match ($row['action']) {
                'create' => $summary['to_create']++,
                'update' => $summary['to_update']++,
                default  => $summary['rejected']++,
            };
            if ($row['warnings'] !== []) {
                $summary['warnings']++;
            }
        }
        return $summary;
    }

    // -------------------------------------------------------------------------
    // Export
    // -------------------------------------------------------------------------


    /**
     * GET /api/csv-import/export/?type=contribuintes[&status=1&city_id=N&...]
     * Exporta dados em CSV pronto para reimportação.
     *
     * Tipos: contribuintes | escritorios | cidades | cnaes | regimes | portes
     */
    #[OA\Get(
        path: '/api/csv-import/export',
        operationId: 'csvImportExport',
        summary: 'Exportar dados cadastrais atuais em CSV (para backup antes de importar)',
        tags: ['Importacao CSV'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'type', in: 'query', required: false,
                schema: new OA\Schema(type: 'string', enum: ['contribuintes', 'escritorios', 'cidades', 'cnaes', 'regimes', 'portes'])),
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
        $type     = (string) ($_GET['type'] ?? 'contribuintes');

        try {
            [$headers, $rows] = match ($type) {
                'contribuintes' => $this->exportContribuintes($tenantId),
                'escritorios'   => $this->exportEscritorios($tenantId),
                'cidades'       => $this->exportCadastro($tenantId, 'cities',        'name',      ['Cidade', 'UF', 'IBGE', 'Status'],       static fn (array $r): array => [$r['name'], $r['uf'], $r['ibge_code'], (int) $r['status']]),
                'cnaes'         => $this->exportCadastro($tenantId, 'activities',    'cnae_code', ['CNAE', 'Descrição', 'Status'],           static fn (array $r): array => [$r['cnae_code'], $r['description'], (int) $r['status']]),
                'regimes'       => $this->exportCadastro($tenantId, 'regimes',       'name',      ['Regime', 'Código', 'Status'],            static fn (array $r): array => [$r['name'], $r['code'], (int) $r['status']]),
                'portes'        => $this->exportCadastro($tenantId, 'company_sizes', 'name',      ['Porte', 'Sigla', 'Status'],              static fn (array $r): array => [$r['name'], $r['acronym'], (int) $r['status']]),
                default         => throw new \InvalidArgumentException("Tipo de exportação inválido: {$type}"),
            };

            Logger::write('Exportação CSV solicitada', 'INFO', [
                'tenant_id' => $tenantId,
                'type'      => $type,
                'row_count' => count($rows),
                'filters'   => $_GET,
            ]);

            $filename = 'export_' . $type . '_' . date('Ymd_His') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $output = fopen('php://output', 'w');
            if ($output === false) {
                $this->respond(false, [], 'Não foi possível abrir o stream de saída.', 500);
                return;
            }

            fputcsv($output, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($output, $row, ';');
            }

        } catch (\InvalidArgumentException $e) {
            $this->respond(false, [], $e->getMessage(), 422);
        } catch (\Throwable $e) {
            Logger::write('Erro na exportação CSV', 'ERROR', ['tenant_id' => $tenantId, 'type' => $type, 'error' => $e->getMessage()]);
            $this->respond(false, [], 'Erro interno ao exportar.', 500);
        }
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    private function exportContribuintes(int $tenantId): array
    {
        $where  = 'WHERE companies.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        // status: 1=ativo, 0=inativo
        $status = $_GET['status'] ?? '';
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND companies.status = :status';
            $params['status'] = (int) $status;
        }

        // filtros por FK
        foreach ([
            'city_id'         => 'companies.city_id',
            'regime_id'       => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
            'accountant_id'   => 'companies.id_contador',
            'activity_id'     => 'companies.main_activity_id',
        ] as $param => $column) {
            $val = (int) ($_GET[$param] ?? 0);
            if ($val > 0) {
                $where .= " AND {$column} = :{$param}";
                $params[$param] = $val;
            }
        }

        // adimplência: em_dia | inadimplente
        $adimplencia = (string) ($_GET['adimplencia'] ?? '');
        if ($adimplencia === 'em_dia') {
            $where .= ' AND NOT EXISTS (SELECT 1 FROM boletos b WHERE b.company_id = companies.id AND b.tenant_id = companies.tenant_id AND b.status = "open" AND b.due_date < CURDATE())';
        } elseif ($adimplencia === 'inadimplente') {
            $where .= ' AND EXISTS (SELECT 1 FROM boletos b WHERE b.company_id = companies.id AND b.tenant_id = companies.tenant_id AND b.status = "open" AND b.due_date < CURDATE())';
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.razao_social, companies.nome_fantasia, companies.cnpj,
                    companies.phone, companies.email_1,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code, regimes.name AS regime_name,
                    company_sizes.acronym AS size_acronym,
                    accountants.name AS accountant_name,
                    companies.status
             FROM companies
             LEFT JOIN cities        ON cities.id        = companies.city_id        AND cities.tenant_id        = companies.tenant_id
             LEFT JOIN activities    ON activities.id    = companies.main_activity_id AND activities.tenant_id  = companies.tenant_id
             LEFT JOIN regimes       ON regimes.id       = companies.regime_id      AND regimes.tenant_id       = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN accountants   ON accountants.id   = companies.id_contador    AND accountants.tenant_id   = companies.tenant_id
             {$where}
             ORDER BY companies.razao_social ASC
             LIMIT 10000"
        );
        $stmt->execute($params);

        $headers = ['Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Status'];
        $rows    = array_map(static fn (array $r): array => [
            $r['razao_social'],
            $r['nome_fantasia'],
            $r['cnpj'],
            $r['phone'],
            $r['email_1'],
            $r['city_name'],
            $r['city_uf'],
            $r['cnae_code'],
            $r['regime_name'],
            $r['size_acronym'],
            $r['accountant_name'],
            (int) $r['status'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [$headers, $rows];
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    private function exportEscritorios(int $tenantId): array
    {
        $where  = 'WHERE accountants.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        $status = $_GET['status'] ?? '';
        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND accountants.status = :status';
            $params['status'] = (int) $status;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT accountants.name, accountants.trade_name, accountants.document,
                    accountants.crc_number, accountants.crc_status, accountants.responsible_name,
                    accountants.city, accountants.uf, accountants.status,
                    accountants.email, accountants.phone
             FROM accountants
             {$where}
             ORDER BY accountants.name ASC
             LIMIT 10000"
        );
        $stmt->execute($params);

        $headers = ['Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Cidade', 'UF', 'Status', 'Email Principal', 'Telefone Principal'];
        $rows    = array_map(static fn (array $r): array => [
            $r['name'],
            $r['trade_name'],
            $r['document'],
            $r['crc_number'],
            $r['crc_status'],
            $r['responsible_name'],
            $r['city'],
            $r['uf'],
            (int) $r['status'],
            $r['email'],
            $r['phone'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));

        return [$headers, $rows];
    }

    /**
     * Exportação genérica de cadastros base (cities, activities, regimes, company_sizes).
     *
     * @param callable(array<string,mixed>): list<mixed> $rowFn
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    private function exportCadastro(int $tenantId, string $table, string $orderBy, array $headers, callable $rowFn): array
    {
        $status = $_GET['status'] ?? '';
        $where  = 'WHERE tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if (in_array($status, ['0', '1'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = (int) $status;
        }

        $tableEscaped = preg_replace('/[^a-z_]/', '', $table);
        $orderEscaped = preg_replace('/[^a-z_]/', '', $orderBy);

        $stmt = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM `{$tableEscaped}` {$where} ORDER BY `{$orderEscaped}` ASC LIMIT 10000"
        );
        $stmt->execute($params);

        return [$headers, array_map($rowFn, $stmt->fetchAll(PDO::FETCH_ASSOC))];
    }
}
