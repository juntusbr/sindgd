<?php

declare(strict_types=1);

namespace App\Services;

final class CsvImportBatchService
{
    private const TOKEN_TTL = 3600;

    public function __construct(
        private readonly string $baseDir = ''
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rawRows
     * @param list<array<string, mixed>> $validatedRows
     */
    public function save(int $tenantId, string $type, array $rawRows, array $validatedRows): string
    {
        $token = bin2hex(random_bytes(16));
        $dir = $this->tenantDir($tenantId);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($dir . $token . '.json', json_encode([
            'type' => $type,
            'tenant_id' => $tenantId,
            'created_at' => time(),
            'raw_rows' => $rawRows,
            'rows' => $validatedRows,
        ], JSON_UNESCAPED_UNICODE));

        return $token;
    }

    /**
     * Sobrescreve as linhas validadas de um lote já existente (mesmo token),
     * preservando `raw_rows`/`type` e renovando o TTL — usado após criar
     * cidade/CNAE/regime faltantes na hora, para revalidar sem exigir novo
     * upload nem invalidar o token que a tela já está usando.
     *
     * @param list<array<string, mixed>> $validatedRows
     */
    public function update(int $tenantId, string $token, array $validatedRows): bool
    {
        if (!$this->isValidToken($token)) {
            return false;
        }

        $path = $this->tenantDir($tenantId) . $token . '.json';
        if (!is_file($path)) {
            return false;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data) || (int) ($data['tenant_id'] ?? 0) !== $tenantId) {
            return false;
        }

        $data['rows'] = $validatedRows;
        $data['created_at'] = time();

        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE));

        return true;
    }

    /** @return array<string, mixed>|null */
    public function load(int $tenantId, string $token): ?array
    {
        if (!$this->isValidToken($token)) {
            return null;
        }

        $path = $this->tenantDir($tenantId) . $token . '.json';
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

    public function delete(int $tenantId, string $token): void
    {
        if (!$this->isValidToken($token)) {
            return;
        }

        $path = $this->tenantDir($tenantId) . $token . '.json';
        if (is_file($path)) {
            unlink($path);
        }
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function summarize(array $rows): array
    {
        $summary = ['total' => count($rows), 'to_create' => 0, 'to_update' => 0, 'rejected' => 0, 'warnings' => 0, 'pending' => 0];
        foreach ($rows as $row) {
            match ($row['action']) {
                'create' => $summary['to_create']++,
                'update', 'restore' => $summary['to_update']++,
                default => $summary['rejected']++,
            };
            if (($row['warnings'] ?? []) !== []) {
                $summary['warnings']++;
            }
            if (($row['quality_flags'] ?? []) !== []) {
                $summary['pending']++;
            }
        }
        return $summary;
    }

    private function tenantDir(int $tenantId): string
    {
        $baseDir = $this->baseDir !== '' ? rtrim($this->baseDir, '/') : dirname(__DIR__, 2) . '/storage/csv_imports';
        return $baseDir . '/' . $tenantId . '/';
    }

    private function isValidToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $token) === 1;
    }
}
