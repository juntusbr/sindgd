<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Support\Cnpj;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Prospecção RF — confronta a base de contribuintes do sindicato com a base
 * da Receita Federal (API CNPJ) e busca empresas da categoria na base territorial.
 *
 * Fase 1: somente consulta e apontamento; nada é gravado em `companies`.
 * Configurações por tenant ficam em storage/prospeccao_rf/tenant_{id}.json;
 * a última conferência completa, em storage/prospeccao_rf/conferencia_tenant_{id}.json.
 */
final class ProspeccaoRfService
{
    public const CHUNK = CnpjRfApiClient::BATCH_MAX;
    public const RF_ATIVA = '02';
    public const PAGE_SIZE = 100;
    public const EXPORT_MAX = 10000;
    public const SEARCH_MAX = 50000;
    private const CACHE_TTL = 1800;
    // Repositório público dos dados abertos de CNPJ da Receita (WebDAV do compartilhamento Nextcloud).
    private const RF_WEBDAV = 'https://arquivos.receitafederal.gov.br/public.php/webdav';
    private const RF_SHARE_TOKEN = 'YggdBLfdninEJX9';
    public const STATUS_LABELS = [
        'contatado' => 'Contatado',
        'negociando' => 'Em negociação',
        'nao_interessa' => 'Não interessa',
        'virou_contribuinte' => 'Virou contribuinte',
    ];

    private CnpjRfApiClient $api;
    private string $storageDir;

    public function __construct(?CnpjRfApiClient $api = null, ?string $storageDir = null)
    {
        $this->api = $api ?? new CnpjRfApiClient();
        $this->storageDir = $storageDir ?? dirname(__DIR__, 2) . '/storage/prospeccao_rf';
    }

    // -------------------------------------------------------------------------
    // Configurações
    // -------------------------------------------------------------------------

    /**
     * @return array{configured: bool, cities: list<array{rf_code: string, name: string, uf: string}>, activity_ids: list<int>, cnae_mode: string, updated_at: ?string, updated_by: ?string}
     */
    public function settings(int $tenantId): array
    {
        $defaults = [
            'configured' => false,
            'cities' => [],
            'activity_ids' => [],
            'cnae_mode' => 'principal',
            'updated_at' => null,
            'updated_by' => null,
        ];

        $file = $this->settingsFile($tenantId);
        if (!is_file($file)) {
            return $defaults;
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            return $defaults;
        }

        return array_merge($defaults, array_intersect_key($data, $defaults), ['configured' => true]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveSettings(int $tenantId, array $input, string $updatedBy): array
    {
        $cities = [];
        foreach ((array) ($input['cities'] ?? []) as $city) {
            $code = (string) ($city['rf_code'] ?? '');
            $uf = strtoupper(trim((string) ($city['uf'] ?? '')));
            $name = trim((string) ($city['name'] ?? ''));

            if (!preg_match('/^\d{4}$/', $code) || !preg_match('/^[A-Z]{2}$/', $uf) || $name === '') {
                throw new RuntimeException('Cidade inválida na configuração.');
            }

            $cities[$code] = ['rf_code' => $code, 'name' => mb_strtoupper($name), 'uf' => $uf];
        }

        if ($cities === []) {
            throw new RuntimeException('Informe ao menos uma cidade atendida pelo sindicato.');
        }

        $validActivityIds = array_map('intval', array_column($this->tenantActivities($tenantId), 'id'));
        $activityIds = array_values(array_intersect(
            $validActivityIds,
            array_map('intval', (array) ($input['activity_ids'] ?? []))
        ));

        $cnaeMode = (string) ($input['cnae_mode'] ?? 'principal');
        if (!in_array($cnaeMode, ['principal', 'secundario'], true)) {
            $cnaeMode = 'principal';
        }

        $settings = [
            'cities' => array_values($cities),
            'activity_ids' => $activityIds,
            'cnae_mode' => $cnaeMode,
            'updated_at' => date('c'),
            'updated_by' => $updatedBy,
        ];

        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 0775, true) && !is_dir($this->storageDir)) {
            throw new RuntimeException('Não foi possível criar o diretório de configurações.');
        }

        if (file_put_contents($this->settingsFile($tenantId), json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível salvar as configurações.');
        }

        return $this->settings($tenantId);
    }

    /**
     * Sugere cidades a partir do endereço na RF dos contribuintes ativos
     * (resolve municípios homônimos em UFs diferentes).
     *
     * @return list<array{rf_code: string, name: string, uf: string, contribuintes: int}>
     */
    public function suggestCities(int $tenantId, int $sampleSize = 2000): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnpj FROM companies
             WHERE tenant_id = :tenant_id AND status = 1 AND deleted_at IS NULL
             ORDER BY id DESC
             LIMIT ' . max(1, $sampleSize)
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $cnpjs = $this->apiCnpjs($statement->fetchAll(PDO::FETCH_COLUMN));
        $counter = [];

        foreach (array_chunk($cnpjs, self::CHUNK) as $chunk) {
            foreach ((array) ($this->api->batch($chunk)['data']['found'] ?? []) as $item) {
                $code = (string) ($item['endereco']['municipio_codigo'] ?? '');
                if ($code === '') {
                    continue;
                }
                $counter[$code] ??= [
                    'rf_code' => $code,
                    'name' => (string) ($item['endereco']['municipio_nome'] ?? ''),
                    'uf' => (string) ($item['endereco']['uf'] ?? ''),
                    'contribuintes' => 0,
                ];
                $counter[$code]['contribuintes']++;
            }
        }

        usort($counter, static fn (array $a, array $b): int => $b['contribuintes'] <=> $a['contribuintes']);

        return array_values($counter);
    }

    /**
     * @return list<array{codigo: string, descricao: string}>
     */
    public function searchMunicipios(string $query): array
    {
        $query = trim($this->normalizeText($query));
        if (mb_strlen($query) < 3) {
            return [];
        }

        return array_values((array) ($this->api->lookup('municipios', ['q' => $query, 'page_size' => 50])['data'] ?? []));
    }

    /**
     * @return list<array{id: int, cnae_code: string, description: string, digits: string}>
     */
    public function tenantActivities(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnae_code, description FROM activities
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY cnae_code'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $items = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $digits = preg_replace('/\D/', '', (string) $row['cnae_code']);
            if (strlen((string) $digits) !== 7) {
                continue;
            }
            $items[] = [
                'id' => (int) $row['id'],
                'cnae_code' => (string) $row['cnae_code'],
                'description' => (string) $row['description'],
                'digits' => (string) $digits,
            ];
        }

        return $items;
    }

    // -------------------------------------------------------------------------
    // Conferência da base (situação cadastral + dados atualizados)
    // -------------------------------------------------------------------------

    /**
     * Confere um bloco de contribuintes contra a RF. O front chama em sequência
     * (offset 0, 500, 1000...) até `next_offset` vir null.
     *
     * @return array<string, mixed>
     */
    /**
     * Última conferência completa salva (ou null se nunca rodou).
     *
     * @return array<string, mixed>|null
     */
    public function savedConferencia(int $tenantId): ?array
    {
        $file = $this->storageDir . '/conferencia_tenant_' . $tenantId . '.json';
        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /**
     * Cada bloco é gravado em disco; no último, os blocos viram a conferência salva.
     *
     * @param list<array<string, mixed>> $rows
     */
    private function storeConferenciaChunk(int $tenantId, int $offset, int $total, array $rows, string $by): void
    {
        $dir = $this->storageDir . '/conferencia_tenant_' . $tenantId;
        if (!is_dir($dir) && !mkdir($dir, 02775, true) && !is_dir($dir)) {
            return;
        }
        file_put_contents($dir . '/part_' . $offset . '.json', json_encode($rows, JSON_UNESCAPED_UNICODE));

        if ($offset + self::CHUNK < $total) {
            return;
        }

        $all = [];
        for ($part = 0; $part < $total; $part += self::CHUNK) {
            $chunk = json_decode((string) @file_get_contents($dir . '/part_' . $part . '.json'), true);
            if (!is_array($chunk)) {
                return; // conferência incompleta: mantém a última salva
            }
            array_push($all, ...$chunk);
        }

        $target = $this->storageDir . '/conferencia_tenant_' . $tenantId . '.json';
        file_put_contents($target . '.tmp', json_encode([
            'gerado_em' => date('c'),
            'gerado_por' => $by,
            'competencia' => $this->competencia(),
            'total' => $total,
            'rows' => $all,
        ], JSON_UNESCAPED_UNICODE));
        rename($target . '.tmp', $target);
        array_map('unlink', glob($dir . '/part_*.json') ?: []);
    }

    public function conferenciaChunk(int $tenantId, int $offset, string $by = ''): array
    {
        $connection = Database::getInstance()->getConnection();

        $countStatement = $connection->prepare('SELECT COUNT(*) FROM companies WHERE tenant_id = :tenant_id AND deleted_at IS NULL');
        $countStatement->execute(['tenant_id' => $tenantId]);
        $total = (int) $countStatement->fetchColumn();

        $statement = $connection->prepare(
            'SELECT companies.id, companies.cnpj, companies.razao_social, companies.status, companies.zip_code,
                    cities.name AS city_name, cities.uf AS city_uf, activities.cnae_code
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
             WHERE companies.tenant_id = :tenant_id AND companies.deleted_at IS NULL
             ORDER BY companies.id
             LIMIT ' . self::CHUNK . ' OFFSET ' . max(0, $offset)
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $companies = $statement->fetchAll(PDO::FETCH_ASSOC);

        $byCnpj = [];
        $rows = [];

        foreach ($companies as $company) {
            $cnpj = $this->apiCnpj((string) $company['cnpj']);
            if ($cnpj === null) {
                $rows[] = $this->conferenciaRow($company, null, ['cnpj_invalido'], []);
                continue;
            }
            $byCnpj[$cnpj][] = $company;
        }

        $found = [];
        if ($byCnpj !== []) {
            $response = $this->api->batch(array_keys($byCnpj));
            foreach ((array) ($response['data']['found'] ?? []) as $item) {
                $found[(string) $item['cnpj']] = $item;
            }
        }

        $servedCodes = array_column($this->settings($tenantId)['cities'], 'rf_code');

        foreach ($byCnpj as $cnpj => $group) {
            foreach ($group as $company) {
                $rf = $found[$cnpj] ?? null;

                if ($rf === null) {
                    $rows[] = $this->conferenciaRow($company, null, ['nao_encontrado'], []);
                    continue;
                }

                [$issues, $changes] = $this->compare($company, $rf, $servedCodes);
                if ($issues !== []) {
                    $rows[] = $this->conferenciaRow($company, $rf, $issues, $changes);
                }
            }
        }

        $next = $offset + self::CHUNK;
        $this->storeConferenciaChunk($tenantId, $offset, $total, $rows, $by);

        return [
            'total' => $total,
            'offset' => $offset,
            'processed' => min($next, $total),
            'next_offset' => $next < $total ? $next : null,
            'rows' => $rows,
        ];
    }

    /**
     * @param array<string, mixed> $company
     * @param array<string, mixed> $rf
     * @param list<string> $servedCodes
     * @return array{0: list<string>, 1: list<array{campo: string, sindg: string, rf: string}>}
     */
    private function compare(array $company, array $rf, array $servedCodes): array
    {
        $issues = [];
        $changes = [];
        $active = (int) $company['status'] === 1;
        $rfActive = (string) ($rf['situacao_cadastral'] ?? '') === self::RF_ATIVA;

        if ($active && !$rfActive) {
            $issues[] = 'encerrada_na_rf';
        } elseif (!$active && $rfActive) {
            $issues[] = 'ativa_na_rf';
        }

        $rfCode = (string) ($rf['endereco']['municipio_codigo'] ?? '');
        if ($active && $servedCodes !== [] && $rfCode !== '' && !in_array($rfCode, $servedCodes, true)) {
            $issues[] = 'fora_da_base';
        }

        $fields = [
            'Razão social' => [(string) $company['razao_social'], (string) ($rf['razao_social'] ?? '')],
            'CNAE principal' => [(string) ($company['cnae_code'] ?? ''), (string) ($rf['cnae_fiscal_principal'] ?? '')],
            'CEP' => [(string) ($company['zip_code'] ?? ''), (string) ($rf['endereco']['cep'] ?? '')],
            'Cidade' => [
                trim((string) ($company['city_name'] ?? '') . '/' . (string) ($company['city_uf'] ?? ''), '/'),
                trim((string) ($rf['endereco']['municipio_nome'] ?? '') . '/' . (string) ($rf['endereco']['uf'] ?? ''), '/'),
            ],
        ];

        foreach ($fields as $label => [$local, $remote]) {
            [$a, $b] = match ($label) {
                'CNAE principal', 'CEP' => [preg_replace('/\D/', '', $local), preg_replace('/\D/', '', $remote)],
                'Razão social' => [$this->normalizeName($local), $this->normalizeName($remote)],
                default => [$this->normalizeText($local), $this->normalizeText($remote)],
            };

            if ($b !== '' && $a !== $b) {
                $changes[] = ['campo' => $label, 'sindg' => $local, 'rf' => $remote];
            }
        }

        if ($changes !== []) {
            $issues[] = 'dados_divergentes';
        }

        return [$issues, $changes];
    }

    /**
     * @param array<string, mixed> $company
     * @param array<string, mixed>|null $rf
     * @param list<string> $issues
     * @param list<array{campo: string, sindg: string, rf: string}> $changes
     * @return array<string, mixed>
     */
    private function conferenciaRow(array $company, ?array $rf, array $issues, array $changes): array
    {
        return [
            'id' => (int) $company['id'],
            'cnpj' => (string) $company['cnpj'],
            'razao_social' => (string) $company['razao_social'],
            'status' => (int) $company['status'],
            'issues' => $issues,
            'changes' => $changes,
            'rf' => $rf === null ? null : [
                'situacao' => (string) ($rf['situacao_cadastral'] ?? ''),
                'situacao_desc' => (string) ($rf['situacao_cadastral_desc'] ?? ''),
                'data_situacao' => (string) ($rf['data_situacao_cadastral'] ?? ''),
                'motivo' => (string) ($rf['motivo_situacao_desc'] ?? ''),
                'municipio' => (string) ($rf['endereco']['municipio_nome'] ?? ''),
                'uf' => (string) ($rf['endereco']['uf'] ?? ''),
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Busca de empresas na base territorial
    // -------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function search(int $tenantId, array $filters, bool $export = false): array
    {
        $settings = $this->settings($tenantId);
        $servedCodes = array_column($settings['cities'], 'rf_code');

        if ($servedCodes === []) {
            throw new RuntimeException('Configure as cidades atendidas pelo sindicato antes de buscar.');
        }

        $cities = array_values(array_intersect($servedCodes, array_map('strval', (array) ($filters['cities'] ?? []))));
        if ($cities === []) {
            $cities = $servedCodes;
        }
        if (count($cities) > CnpjRfApiClient::LIST_MAX) {
            throw new RuntimeException('Selecione no máximo ' . CnpjRfApiClient::LIST_MAX . ' cidades por busca.');
        }

        $activities = [];
        foreach ($this->tenantActivities($tenantId) as $activity) {
            $activities[$activity['id']] = $activity['digits'];
        }
        $cnaes = array_values(array_unique(array_filter(array_map(
            static fn ($id): ?string => $activities[(int) $id] ?? null,
            (array) ($filters['activity_ids'] ?? [])
        ))));

        // Busca sempre pelo CNAE principal: a tabela de CNAE secundário da API está vazia.
        if ($cnaes === []) {
            throw new RuntimeException('Selecione ao menos um CNAE.');
        }
        // A API aceita até 20 CNAEs por consulta: acima disso, consulta em grupos e junta.
        $cnaeGroups = array_map(static fn (array $group): string => implode(',', $group), array_chunk($cnaes, CnpjRfApiClient::LIST_MAX));
        $query = ['municipio' => implode(',', $cities)];

        $situacao = (string) ($filters['situacao'] ?? self::RF_ATIVA);
        if (preg_match('/^\d{2}$/', $situacao)) {
            $query['situacao'] = $situacao;
        }

        $origem = ($filters['origem'] ?? '') === 'novas_mes' ? 'novas_mes' : 'base';
        if ($origem === 'base') {
            foreach ([
                'abertura_de' => 'data_abertura_de',
                'abertura_ate' => 'data_abertura_ate',
                'alteracao_de' => 'data_ultima_alteracao_de',
                'alteracao_ate' => 'data_ultima_alteracao_ate',
            ] as $input => $param) {
                $value = (string) ($filters[$input] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $query[$param] = $value;
                }
            }
        }

        $local = $this->localFilters($filters);
        $items = $origem === 'base'
            ? $this->byCnaeGroup($tenantId, 'base', $query + $local['api'], $cnaeGroups, fn (array $q): array => $this->slimList(
                $this->api->allPages('/estabelecimentos', $q, self::SEARCH_MAX)
            ))
            : array_values(array_filter(
                $this->byCnaeGroup($tenantId, 'novas', $query, $cnaeGroups, fn (array $q): array => $this->novasDoMes($q)),
                fn (array $item): bool => $this->matchesLocal($item, $local['api'])
            ));

        $mei = (string) ($filters['mei'] ?? 'incluir');
        if ($mei === 'excluir' || $mei === 'somente') {
            $meiSet = array_flip(array_column($this->byCnaeGroup(
                $tenantId,
                'mei',
                $query + $local['api'] + ['opcao_mei' => 'S'],
                $cnaeGroups,
                fn (array $q): array => array_map(
                    static fn (array $item): array => ['cnpj' => (string) $item['cnpj']],
                    $this->api->allPages('/estabelecimentos', $q, self::SEARCH_MAX)
                )
            ), 'cnpj'));
            $items = array_values(array_filter(
                $items,
                static fn (array $item): bool => isset($meiSet[$item['cnpj']]) === ($mei === 'somente')
            ));
        }

        [$known, $knownBasico] = $this->tenantCnpjIndex($tenantId);
        $statuses = $this->statuses($tenantId);
        $counts = ['total' => 0, 'contribuintes' => 0, 'filiais' => 0, 'novos' => 0];
        $mostrar = (string) ($filters['mostrar'] ?? 'todas');
        $statusFilter = (string) ($filters['status'] ?? '');
        $result = [];

        foreach ($items as $item) {
            $item['na_base'] = isset($known[$item['cnpj']]);
            $item['filial_de_contribuinte'] = !$item['na_base'] && isset($knownBasico[$item['cnpj_basico']]);
            $item['prospeccao'] = $statuses[$item['cnpj']] ?? null;

            $kind = $item['na_base'] ? 'contribuintes' : ($item['filial_de_contribuinte'] ? 'filiais' : 'novos');
            $counts['total']++;
            $counts[$kind]++;

            $show = match ($mostrar) {
                'fora_base' => $kind !== 'contribuintes',
                'novos', 'filiais', 'contribuintes' => $kind === $mostrar,
                default => true,
            };
            $status = (string) ($item['prospeccao']['status'] ?? '');
            if ($statusFilter === 'sem') {
                $show = $show && $status === '';
            } elseif ($statusFilter !== '') {
                $show = $show && $status === $statusFilter;
            }

            if ($show) {
                $result[] = $item;
            }
        }

        // Mais recentes primeiro.
        usort($result, static fn (array $a, array $b): int => [$b['data_inicio_atividade'], $a['cnpj']] <=> [$a['data_inicio_atividade'], $b['cnpj']]);

        $total = count($result);
        if ($export) {
            return [
                'items' => $this->withImportacao($tenantId, array_slice($result, 0, self::EXPORT_MAX)),
                'total' => $total,
                'truncated' => $total > self::EXPORT_MAX,
            ];
        }

        $totalPages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $totalPages);

        return [
            'items' => $this->withContato(array_slice($result, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE)),
            'pagination' => ['page' => $page, 'page_size' => self::PAGE_SIZE, 'total' => $total, 'total_pages' => $totalPages],
            'counts' => $counts,
            'origem' => $origem,
            'competencia' => $this->competencia(),
        ];
    }

    /**
     * Uma consulta por grupo de até 20 CNAEs (limite da API), cada uma em cache; junta sem repetir CNPJ.
     *
     * @param array<string, string> $query sem `cnae`
     * @param list<string> $cnaeGroups
     * @param callable(array<string, string>): list<array<string, mixed>> $load
     * @return list<array<string, mixed>>
     */
    private function byCnaeGroup(int $tenantId, string $kind, array $query, array $cnaeGroups, callable $load): array
    {
        $all = [];
        foreach ($cnaeGroups as $group) {
            $groupQuery = $query + ['cnae' => $group];
            foreach ($this->cached($tenantId, $kind, $groupQuery, fn (): array => $load($groupQuery)) as $item) {
                $all[$item['cnpj']] = $item;
            }
            if (count($all) > self::SEARCH_MAX) {
                throw new RuntimeException('A busca passou de ' . number_format(self::SEARCH_MAX, 0, ',', '.') . ' empresas. Refine os filtros.');
            }
        }

        return array_values($all);
    }

    /**
     * Filtros opcionais da busca (porte, matriz/filial, bairro, capital), no formato da API.
     *
     * @param array<string, mixed> $filters
     * @return array{api: array<string, string>}
     */
    private function localFilters(array $filters): array
    {
        $api = [];
        $porte = (string) ($filters['porte'] ?? '');
        if (in_array($porte, ['00', '01', '03', '05'], true)) {
            $api['porte'] = $porte;
        }
        $matriz = (string) ($filters['matriz_filial'] ?? '');
        if ($matriz === '1' || $matriz === '2') {
            $api['matriz_filial'] = $matriz;
        }
        $bairro = trim((string) ($filters['bairro'] ?? ''));
        if (mb_strlen($bairro) >= 3) {
            $api['bairro'] = mb_strtoupper($bairro);
        }
        $capital = (string) ($filters['capital_min'] ?? '');
        if (preg_match('/^\d+$/', $capital) && (int) $capital > 0) {
            $api['capital_social_min'] = $capital;
        }

        return ['api' => $api];
    }

    /**
     * Mesmos filtros opcionais aplicados em memória (origem "novas no mês", que não passa por /estabelecimentos).
     *
     * @param array<string, mixed> $item
     * @param array<string, string> $api
     */
    private function matchesLocal(array $item, array $api): bool
    {
        if (isset($api['porte']) && $item['porte_empresa'] !== $api['porte']) {
            return false;
        }
        if (isset($api['matriz_filial']) && $item['matriz_filial'] !== $api['matriz_filial']) {
            return false;
        }
        if (isset($api['bairro']) && !str_starts_with($this->normalizeText((string) $item['bairro']), $this->normalizeText($api['bairro']))) {
            return false;
        }
        if (isset($api['capital_social_min']) && (float) $item['capital_social'] < (float) $api['capital_social_min']) {
            return false;
        }

        return true;
    }

    /**
     * Estabelecimentos que entraram na última carga mensal da RF (GET /alteracoes?tipo=novo).
     *
     * @param array<string, string> $query municipio, cnae e situacao
     * @return list<array<string, mixed>>
     */
    private function novasDoMes(array $query): array
    {
        $novas = $this->api->allPages('/alteracoes', ['tipo' => 'novo', 'municipio' => $query['municipio'], 'cnae' => $query['cnae']], self::SEARCH_MAX);
        $situacao = $query['situacao'] ?? null;
        $items = [];

        foreach (array_chunk(array_values(array_unique(array_column($novas, 'cnpj'))), CnpjRfApiClient::BATCH_MAX) as $chunk) {
            foreach ((array) ($this->api->batch($chunk)['data']['found'] ?? []) as $rf) {
                if ($situacao !== null && (string) ($rf['situacao_cadastral'] ?? '') !== $situacao) {
                    continue;
                }
                $items[] = $this->slimItem($rf);
            }
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $list
     * @return list<array<string, mixed>>
     */
    private function slimList(array $list): array
    {
        return array_map(fn (array $item): array => $this->slimItem($item), $list);
    }

    /**
     * Só os campos usados na tela (aceita item de /estabelecimentos ou do lote).
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function slimItem(array $item): array
    {
        $cnpj = (string) ($item['cnpj'] ?? '');

        return [
            'cnpj' => $cnpj,
            'cnpj_basico' => substr($cnpj, 0, 8),
            'razao_social' => (string) ($item['razao_social'] ?? ''),
            'nome_fantasia' => (string) ($item['nome_fantasia'] ?? ''),
            'matriz_filial' => (string) ($item['identificador_matriz_filial'] ?? ''),
            'situacao_cadastral' => (string) ($item['situacao_cadastral'] ?? ''),
            'situacao_cadastral_desc' => (string) ($item['situacao_cadastral_desc'] ?? ''),
            'data_inicio_atividade' => (string) ($item['data_inicio_atividade'] ?? ''),
            'porte_empresa' => (string) ($item['porte_empresa'] ?? ''),
            'porte_empresa_desc' => (string) ($item['porte_empresa_desc'] ?? ''),
            'capital_social' => (float) ($item['capital_social'] ?? 0),
            'cnae_fiscal_principal' => (string) ($item['cnae_fiscal_principal'] ?? ''),
            'cnae_fiscal_principal_desc' => (string) ($item['cnae_fiscal_principal_desc'] ?? ''),
            'municipio_nome' => (string) ($item['municipio_nome'] ?? $item['endereco']['municipio_nome'] ?? ''),
            'uf' => (string) ($item['uf'] ?? $item['endereco']['uf'] ?? ''),
            'bairro' => (string) ($item['endereco']['bairro'] ?? ''),
        ];
    }

    /**
     * Telefone, e-mail e endereço completo via POST /cnpj/batch.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function withContato(array $items): array
    {
        $found = [];
        foreach (array_chunk(array_column($items, 'cnpj'), CnpjRfApiClient::BATCH_MAX) as $chunk) {
            foreach ((array) ($this->api->batch($chunk)['data']['found'] ?? []) as $rf) {
                $found[(string) $rf['cnpj']] = $rf;
            }
        }

        foreach ($items as &$item) {
            $rf = $found[$item['cnpj']] ?? [];
            $contato = (array) ($rf['contato'] ?? []);
            $end = (array) ($rf['endereco'] ?? []);
            $phones = [];
            foreach ([['ddd_1', 'telefone_1'], ['ddd_2', 'telefone_2']] as [$ddd, $tel]) {
                $number = preg_replace('/\D/', '', (string) ($contato[$tel] ?? ''));
                if ($number !== '') {
                    $phones[] = '(' . preg_replace('/\D/', '', (string) ($contato[$ddd] ?? '')) . ') '
                        . (strlen($number) > 8 ? substr($number, 0, 5) . '-' . substr($number, 5) : substr($number, 0, 4) . '-' . substr($number, 4));
                }
            }
            $cep = preg_replace('/\D/', '', (string) ($end['cep'] ?? ''));
            $item['telefones'] = implode(' / ', array_unique($phones));
            $item['email'] = mb_strtolower((string) ($contato['email'] ?? ''));
            $item['bairro'] = (string) ($end['bairro'] ?? $item['bairro']);
            $item['endereco'] = trim(implode(' ', array_filter([
                (string) ($end['tipo_logradouro'] ?? ''),
                (string) ($end['logradouro'] ?? ''),
            ])) . (($end['numero'] ?? '') !== '' ? ', ' . $end['numero'] : '') . (($end['complemento'] ?? '') ? ' ' . $end['complemento'] : ''));
            $item['cep'] = strlen($cep) === 8 ? substr($cep, 0, 5) . '-' . substr($cep, 5) : $cep;
        }
        unset($item);

        return $items;
    }

    /**
     * Linha no layout da Importação CSV de contribuintes (template "contribuintes_completo")
     * com a ficha completa da Receita; colunas extras no fim são ignoradas pela importação.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function withImportacao(int $tenantId, array $items): array
    {
        $cidades = $this->tenantCityNames($tenantId);
        $fichas = $this->api->fichas(array_values(array_map('strval', array_column($items, 'cnpj'))));
        $portes = ['01' => 'ME', '03' => 'EPP', '05' => 'DEMAIS'];
        $date = static fn (?string $d): string => $d ? implode('/', array_reverse(explode('-', $d))) : '';
        $phone = static function (?string $ddd, ?string $number): string {
            $n = preg_replace('/\D/', '', (string) $number) ?? '';
            if ($n === '') {
                return '';
            }
            return '(' . preg_replace('/\D/', '', (string) $ddd) . ') ' . (strlen($n) > 8 ? substr($n, 0, 5) . '-' . substr($n, 5) : substr($n, 0, 4) . '-' . substr($n, 4));
        };
        $cnae = static fn (string $c): string => strlen($c) === 7 ? substr($c, 0, 2) . '.' . substr($c, 2, 2) . '-' . substr($c, 4, 1) . '-' . substr($c, 5, 2) : $c;

        foreach ($items as &$item) {
            $ficha = $fichas[$item['cnpj']] ?? ['empresa' => [], 'socios' => []];
            $e = $ficha['empresa'];
            $end = (array) ($e['endereco'] ?? []);
            $ct = (array) ($e['contato'] ?? []);
            $simples = (array) ($e['simples'] ?? []);
            $mei = ($simples['opcao_mei'] ?? '') === 'S';
            $cep = preg_replace('/\D/', '', (string) ($end['cep'] ?? '')) ?? '';
            $socios = implode('; ', array_map(
                static fn (array $s): string => trim((string) ($s['nome_socio'] ?? '')) . ' (' . ($s['qualificacao_socio_desc'] ?? '') . ')',
                $ficha['socios']
            ));

            $item['importacao'] = [
                // Layout da Importação CSV (contribuintes_completo)
                'Razão Social' => (string) ($e['razao_social'] ?? $item['razao_social']),
                'Fantasia' => (string) ($e['nome_fantasia'] ?? ''),
                'CNPJ' => Cnpj::format((string) $item['cnpj']),
                'Inscrição Estadual' => '',
                'NIRE' => '',
                'Telefone' => $phone($ct['ddd_1'] ?? null, $ct['telefone_1'] ?? null),
                'Email Principal' => mb_strtolower((string) ($ct['email'] ?? '')),
                'Email 2' => '',
                'Email 3' => '',
                'CEP' => strlen($cep) === 8 ? substr($cep, 0, 5) . '-' . substr($cep, 5) : $cep,
                'Logradouro' => trim(($end['tipo_logradouro'] ?? '') . ' ' . ($end['logradouro'] ?? '')),
                'Número' => (string) ($end['numero'] ?? ''),
                'Bairro' => (string) ($end['bairro'] ?? ''),
                'Complemento' => (string) ($end['complemento'] ?? ''),
                'Cidade' => $cidades[$this->normalizeText((string) ($end['municipio_nome'] ?? $item['municipio_nome'])) . '|' . ($end['uf'] ?? $item['uf'])] ?? (string) ($end['municipio_nome'] ?? $item['municipio_nome']),
                'UF' => (string) ($end['uf'] ?? $item['uf']),
                'CNAE' => $cnae((string) ($e['cnae_fiscal_principal'] ?? $item['cnae_fiscal_principal'])),
                'Regime' => $mei || ($simples['opcao_simples'] ?? '') === 'S' ? 'Simples Nacional' : 'Normal',
                'Porte' => $mei ? 'MEI' : ($portes[(string) ($e['porte_empresa'] ?? '')] ?? 'INDEF'),
                'Data Cadastro' => '',
                'Capital Social' => isset($e['capital_social']) ? number_format((float) $e['capital_social'], 2, ',', '.') : '',
                'Observações' => 'Origem: Prospecção RF (base Receita ' . ($this->competencia() ?? '') . '). Abertura ' . $date($e['data_inicio_atividade'] ?? null) . '.',
                // Informativas (a importação ignora)
                'Matriz/Filial' => (string) ($e['matriz_filial_desc'] ?? ''),
                'Situação RF' => trim(($e['situacao_cadastral_desc'] ?? '') . ' ' . $date($e['data_situacao_cadastral'] ?? null)),
                'Abertura' => $date($e['data_inicio_atividade'] ?? null),
                'Natureza Jurídica' => (string) ($e['natureza_juridica_desc'] ?? ''),
                'Descrição CNAE' => (string) ($e['cnae_fiscal_principal_desc'] ?? ''),
                'CNAEs Secundários' => implode(', ', array_map($cnae, array_filter(array_map('trim', explode(',', (string) ($e['cnae_fiscal_secundaria'] ?? '')))))),
                'Simples desde' => $date($simples['data_opcao_simples'] ?? null),
                'MEI desde' => $date($simples['data_opcao_mei'] ?? null),
                'Telefone 2' => $phone($ct['ddd_2'] ?? null, $ct['telefone_2'] ?? null),
                'Sócios' => mb_substr($socios, 0, 1500),
                'Na base' => $item['na_base'] ? 'Contribuinte' : ($item['filial_de_contribuinte'] ? 'Filial de contribuinte' : 'Novo'),
            ];
        }
        unset($item);

        return $items;
    }

    /**
     * Nome exato das cidades do tenant (a Receita grava sem acento: "AMERICO BRASILIENSE" → "Américo Brasiliense").
     *
     * @return array<string, string> "NOME SEM ACENTO|UF" => nome no SindG
     */
    private function tenantCityNames(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare('SELECT name, uf FROM cities WHERE tenant_id = ? AND status = 1 ORDER BY id');
        $statement->execute([$tenantId]);
        $map = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[$this->normalizeText((string) $row['name']) . '|' . mb_strtoupper((string) $row['uf'])] ??= (string) $row['name'];
        }

        return $map;
    }

    /**
     * Resultado completo de uma consulta à API guardado por 30 min (as páginas da tela e a exportação reaproveitam).
     *
     * @param array<string, string> $query
     * @param callable(): list<mixed> $load
     * @return list<mixed>
     */
    private function cached(int $tenantId, string $kind, array $query, callable $load): array
    {
        ksort($query);
        $dir = $this->storageDir . '/cache';
        $file = $dir . '/' . $tenantId . '_' . $kind . '_' . md5((string) json_encode($query)) . '.json';

        if (is_file($file) && filemtime($file) > time() - self::CACHE_TTL) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data)) {
                return $data;
            }
        }

        $data = $load();
        if (is_dir($dir) || mkdir($dir, 02775, true) || is_dir($dir)) {
            foreach (glob($dir . '/*.json') ?: [] as $old) {
                if (filemtime($old) < time() - 2 * self::CACHE_TTL) {
                    @unlink($old);
                }
            }
            file_put_contents($file . '.tmp', json_encode($data, JSON_UNESCAPED_UNICODE));
            rename($file . '.tmp', $file);
        }

        return $data;
    }

    // -------------------------------------------------------------------------
    // Status de prospecção (contatado, em negociação...) — arquivo por tenant
    // -------------------------------------------------------------------------

    /**
     * @return array<string, array{status: string, by: string, at: string}>
     */
    public function statuses(int $tenantId): array
    {
        $file = $this->statusFile($tenantId);
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        return is_array($data) ? $data : [];
    }

    /**
     * @return array{cnpj: string, old: ?array<string, string>, new: ?array<string, string>}
     */
    public function saveStatus(int $tenantId, string $cnpj, string $status, string $by): array
    {
        $cnpj = preg_replace('/\D/', '', $cnpj) ?? '';
        if (!preg_match('/^\d{14}$/', $cnpj)) {
            throw new RuntimeException('CNPJ inválido.');
        }
        if ($status !== '' && !isset(self::STATUS_LABELS[$status])) {
            throw new RuntimeException('Status inválido.');
        }

        $file = $this->statusFile($tenantId);
        if (!is_dir($this->storageDir) && !mkdir($this->storageDir, 02775, true) && !is_dir($this->storageDir)) {
            throw new RuntimeException('Não foi possível salvar o status.');
        }

        $handle = fopen($file, 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Não foi possível salvar o status.');
        }

        try {
            $data = json_decode((string) stream_get_contents($handle), true);
            $data = is_array($data) ? $data : [];
            $old = $data[$cnpj] ?? null;

            if ($status === '') {
                unset($data[$cnpj]);
                $new = null;
            } else {
                $new = ['status' => $status, 'by' => $by, 'at' => date('c')];
                $data[$cnpj] = $new;
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($data, JSON_UNESCAPED_UNICODE));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return ['cnpj' => $cnpj, 'old' => $old, 'new' => $new];
    }

    private function statusFile(int $tenantId): string
    {
        return $this->storageDir . '/status_tenant_' . $tenantId . '.json';
    }

    /**
     * @return array{0: array<string, true>, 1: array<string, true>}
     */
    private function tenantCnpjIndex(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cnpj FROM companies WHERE tenant_id = :tenant_id AND deleted_at IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $known = [];
        $basico = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $raw) {
            $cnpj = Cnpj::normalize((string) $raw);
            if ($cnpj !== '') {
                $known[$cnpj] = true;
                $basico[substr($cnpj, 0, 8)] = true;
            }
        }

        return [$known, $basico];
    }

    // -------------------------------------------------------------------------
    // Utilitários
    // -------------------------------------------------------------------------

    /**
     * Ficha da empresa na base da Receita (dados cadastrais, regime tributário e sócios) para o botão "Ver".
     *
     * @return array{empresa: array<string, mixed>, socios: list<array<string, mixed>>}
     */
    public function empresa(string $cnpj): array
    {
        $digits = preg_replace('/\D/', '', $cnpj) ?? '';
        if (strlen($digits) !== 14) {
            throw new RuntimeException('CNPJ inválido.');
        }

        $empresa = (array) ($this->api->cnpj($digits)['data'] ?? []);
        if ($empresa === []) {
            throw new RuntimeException('CNPJ não encontrado na base da Receita Federal.');
        }

        return [
            'empresa' => $empresa,
            'socios' => array_values((array) ($this->api->socios($digits)['data'] ?? [])),
        ];
    }

    public function competencia(): ?string
    {
        return $this->api->competencia()['data']['competencia'] ?? null;
    }

    /**
     * @return array{competencia: ?string, publicado_em: ?string, extraido_em: ?string}
     */
    public function competenciaInfo(): array
    {
        $data = $this->api->competencia()['data'] ?? [];
        $competencia = $data['competencia'] ?? null;

        return [
            'competencia' => $competencia,
            'publicado_em' => $data['publicado_em'] ?? null,
            'extraido_em' => is_string($competencia) ? $this->extraidoEm($competencia) : null,
        ];
    }

    /**
     * Data em que a Receita extraiu a base da competência. Fica gravada em `rf_base_extracao`;
     * na primeira vez é lida do nome do arquivo publicado pela Receita (ex.: ...D61010.CNAECSV).
     */
    private function extraidoEm(string $competencia): ?string
    {
        if (!preg_match('/^(\d{4})-\d{2}$/', $competencia, $match)) {
            return null;
        }

        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare('SELECT extraido_em FROM rf_base_extracao WHERE competencia = ?');
        $statement->execute([$competencia]);
        $saved = $statement->fetchColumn();
        if ($saved !== false) {
            return (string) $saved;
        }

        try {
            $arquivo = $this->rfArquivoCnaes($competencia);
        } catch (Throwable $exception) {
            Logger::write('Prospecção RF: data de extração indisponível', 'WARNING', ['competencia' => $competencia, 'error' => $exception->getMessage()]);
            return null;
        }

        // O nome traz D + último dígito do ano + mês + dia.
        if ($arquivo === null || !preg_match('/\.D(\d)(\d{2})(\d{2})\./', $arquivo, $code)) {
            return null;
        }
        $year = intdiv((int) $match[1], 10) * 10 + (int) $code[1];
        if ($year > (int) $match[1]) {
            $year -= 10;
        }
        if (!checkdate((int) $code[2], (int) $code[3], $year)) {
            return null;
        }
        $date = sprintf('%04d-%02d-%02d', $year, (int) $code[2], (int) $code[3]);

        $connection->prepare('INSERT IGNORE INTO rf_base_extracao (competencia, extraido_em, arquivo) VALUES (?, ?, ?)')
            ->execute([$competencia, $date, $arquivo]);

        return $date;
    }

    /**
     * Nome do arquivo dentro de Cnaes.zip da competência, no repositório público da Receita.
     */
    private function rfArquivoCnaes(string $competencia): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rfcnae');
        $file = fopen($tmp, 'wb');
        $curl = curl_init(self::RF_WEBDAV . '/' . $competencia . '/Cnaes.zip');
        curl_setopt_array($curl, [
            CURLOPT_FILE => $file,
            CURLOPT_USERPWD => self::RF_SHARE_TOKEN . ':',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_FAILONERROR => true,
        ]);
        $ok = curl_exec($curl);
        $error = curl_error($curl);
        curl_close($curl);
        fclose($file);

        try {
            if ($ok === false) {
                throw new RuntimeException($error);
            }
            $zip = new \ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('Cnaes.zip inválido.');
            }
            $name = $zip->getNameIndex(0);
            $zip->close();

            return $name === false ? null : $name;
        } finally {
            @unlink($tmp);
        }
    }

    private function settingsFile(int $tenantId): string
    {
        return $this->storageDir . '/tenant_' . $tenantId . '.json';
    }

    /**
     * A API aceita somente CNPJ de 14 dígitos.
     */
    private function apiCnpj(string $raw): ?string
    {
        $cnpj = Cnpj::normalize($raw);

        return preg_match('/^\d{14}$/', $cnpj) ? $cnpj : null;
    }

    /**
     * @param list<mixed> $raw
     * @return list<string>
     */
    private function apiCnpjs(array $raw): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($cnpj): ?string => $this->apiCnpj((string) $cnpj),
            $raw
        ))));
    }

    /**
     * Razão social sem pontuação nem sufixos de porte/natureza ("A.B.C. LTDA ME" = "ABC").
     */
    private function normalizeName(string $value): string
    {
        $value = $this->normalizeText(str_replace(['S/A', 'S.A.', 'S/S'], ' SA ', mb_strtoupper($value)));
        $suffixes = '(LTDA|LIMITADA|ME|EPP|EIRELI|MEI|SA|SLU|SS|CIA)';

        do {
            $previous = $value;
            $value = trim((string) preg_replace('/(\s|\/)' . $suffixes . '$/', '', $value));
        } while ($value !== $previous);

        return (string) preg_replace('/[^A-Z0-9]/', '', $value);
    }

    private function normalizeText(string $value): string
    {
        $value = mb_strtoupper(trim($value));
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $value = $ascii === false ? $value : $ascii;
        $value = preg_replace('/[^A-Z0-9\/ ]/', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }
}
