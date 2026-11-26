<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use PDO;
use Throwable;

/**
 * Consumidor da Direção 2 da integração com o sistema de certificados —
 * para cada tenant com credencial configurada, busca o que mudou no
 * histórico de certificados dele (endpoint incremental próprio) e, só para
 * itens de categoria REPIS (TIPO_PROCESSO_INTERESSE — o SindG não tem
 * interesse nas outras categorias que o sistema de Certificados processa),
 * atualiza localmente (1) contagens agregadas por tenant/tipo_processo/
 * exercise_year/status, para o "Balanço REPIS", e (2) um marcador mínimo
 * por contribuinte quando um item vem com revogado=true. Nunca guarda uma
 * cópia por linha do histórico de certificados (decisão revisada — a
 * primeira versão deste job espelhava tudo em
 * sindg_certificates_history_mirror; ver
 * docs/integrations/certificados-historico.md para o histórico da mudança).
 * Nunca consulta sob demanda por linha (risco 8 do plano de integração).
 *
 * Diferente de SyncApiBoletos (resolve credencial por linha de dado),
 * este job itera tenants diretamente — cada um é uma instalação própria
 * do sistema de certificados, com seu próprio token/URL/cursor.
 *
 * Uso: php tasks/sindg_certificates_sync.php [--dry-run] [--limit N]
 */
final class SindgCertificatesSync
{
    private const DEFAULT_LIMIT = 200;
    // Guarda de segurança contra loop infinito — ver comentário em syncTenant().
    // 500 páginas x DEFAULT_LIMIT (200) = 100k itens por tenant por execução,
    // folga generosa acima de qualquer volume real esperado.
    private const MAX_PAGINAS_POR_TENANT = 500;
    // O SindG só tem interesse em certificados REPIS — das 6 categorias que
    // o sistema de Certificados processa (ver
    // docs/integrations/certificados-historico.md, 2026-09-02), só esta tem
    // "REPIS" no catálogo (as outras são Jornadas Especiais, Trabalho
    // Domingo/Feriado, Compensação de Horas, Informa Domingo, Trabalho
    // Feriado Supermercado). Itens de outras categorias são ignorados antes
    // de qualquer leitura/escrita — nunca entram em contagem, marcador ou
    // tracking.
    private const TIPO_PROCESSO_INTERESSE = 'ADESAO_REPIS';

    private PDO $pdo;
    private bool $dryRun;
    private int $limit;

    private int $tenantsProcessed = 0;
    private int $itemsSynced = 0;
    private int $errors = 0;

    public function __construct(bool $dryRun = false, int $limit = self::DEFAULT_LIMIT)
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->dryRun = $dryRun;
        $this->limit = max(1, $limit);
    }

    public function run(): void
    {
        $started = microtime(true);
        $this->log('Início' . ($this->dryRun ? ' [DRY-RUN]' : ''));

        $tenants = $this->fetchConfiguredTenants();

        if ($tenants === []) {
            $this->log('Nenhum tenant com credencial configurada.');
            return;
        }

        $this->log(count($tenants) . ' tenant(s) com credencial configurada.');

        foreach ($tenants as $tenant) {
            $this->syncTenant($tenant);
        }

        $elapsed = round(microtime(true) - $started, 2);
        $this->log("Concluído em {$elapsed}s — {$this->tenantsProcessed} tenant(s) sincronizados, {$this->itemsSynced} certificado(s), {$this->errors} erro(s).");
    }

    /** @return list<array<string, mixed>> */
    private function fetchConfiguredTenants(): array
    {
        $stmt = $this->pdo->query(
            "SELECT c.tenant_id, c.base_url, c.token_enc
             FROM sindg_certificates_credentials c
             INNER JOIN tenants t ON t.id = c.tenant_id AND t.status = 1
             WHERE c.status IN ('configured', 'active')"
        );

        return $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    /** @param array<string, mixed> $tenant */
    private function syncTenant(array $tenant): void
    {
        $tenantId = (int) $tenant['tenant_id'];
        $baseUrl = rtrim((string) $tenant['base_url'], '/');

        try {
            $credentialService = new CredentialService();
            $token = $credentialService->decrypt((string) $tenant['token_enc']);
        } catch (Throwable $e) {
            $this->errors++;
            $this->markTenantError($tenantId, 'Falha ao decifrar credencial: ' . $e->getMessage());
            $this->log("  ERRO tenant:{$tenantId} — falha ao decifrar credencial");
            return;
        }

        $cursor = $this->fetchCursor($tenantId);
        $updatedSince = $cursor['cursor_updated_at'] ?? '1970-01-01 00:00:00';
        $afterId = (int) ($cursor['cursor_last_id'] ?? 0);

        $itemsThisTenant = 0;
        $paginas = 0;

        try {
            do {
                if ($paginas >= self::MAX_PAGINAS_POR_TENANT) {
                    // Guarda contra loop infinito: o contrato do endpoint promete
                    // next_cursor sempre que has_more=true, mas esse endpoint roda
                    // numa instalação externa, fora do nosso controle — uma resposta
                    // malformada (has_more=true sem next_cursor) travaria o cursor no
                    // mesmo lugar para sempre, sem essa saída.
                    throw new \RuntimeException("Limite de {$paginas} página(s) atingido sem esgotar has_more — abortando para evitar loop infinito.");
                }

                $response = $this->callChangesFeed($baseUrl, $token, $updatedSince, $afterId);
                $paginas++;

                if ($response === null) {
                    throw new \RuntimeException('Falha ao chamar a API do sistema de certificados.');
                }

                $items = $response['data']['items'] ?? [];
                foreach ($items as $item) {
                    $this->recordBalanceEvent($tenantId, $item);
                    $itemsThisTenant++;
                }

                $nextCursor = $response['data']['next_cursor'] ?? null;
                $hasMore = (bool) ($response['data']['has_more'] ?? false);

                // Avança o cursor local sempre (senão o loop nunca sai do lugar em
                // --dry-run, já que a mesma página seria repetida indefinidamente) —
                // só a PERSISTÊNCIA em banco é condicionada a não ser dry-run.
                if ($nextCursor !== null) {
                    $updatedSince = (string) $nextCursor['updated_at'];
                    $afterId = (int) $nextCursor['id'];
                    if (!$this->dryRun) {
                        $this->saveCursor($tenantId, $updatedSince, $afterId, null, null);
                    }
                }
            } while ($hasMore);

            if (!$this->dryRun) {
                $this->saveCursor($tenantId, null, null, date('Y-m-d H:i:s'), 'ok');
                $this->markTenantActive($tenantId);
            }

            $this->tenantsProcessed++;
            $this->itemsSynced += $itemsThisTenant;
            $this->log("  OK   tenant:{$tenantId} — {$paginas} página(s), {$itemsThisTenant} certificado(s)" . ($this->dryRun ? ' [dry]' : ''));
        } catch (Throwable $e) {
            $this->errors++;
            if (!$this->dryRun) {
                $this->saveCursor($tenantId, null, null, date('Y-m-d H:i:s'), 'erro');
                $this->markTenantError($tenantId, $e->getMessage());
            }
            Logger::write('SindgCertificatesSync: erro ao sincronizar tenant', 'ERROR', [
                'tenant_id' => $tenantId,
                'message' => $e->getMessage(),
            ]);
            $this->log("  ERRO tenant:{$tenantId} — " . $e->getMessage());
        }
    }

    /** @return array{cursor_updated_at: ?string, cursor_last_id: ?int} */
    private function fetchCursor(int $tenantId): array
    {
        $stmt = $this->pdo->prepare('SELECT cursor_updated_at, cursor_last_id FROM sindg_certificates_sync_cursor WHERE tenant_id = :tenant_id');
        $stmt->execute(['tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : ['cursor_updated_at' => null, 'cursor_last_id' => null];
    }

    private function saveCursor(int $tenantId, ?string $updatedAt, ?int $lastId, ?string $lastRunAt, ?string $lastRunStatus): void
    {
        $sets = [];
        $params = ['tenant_id' => $tenantId];

        if ($updatedAt !== null) {
            $sets[] = 'cursor_updated_at = :updated_at';
            $params['updated_at'] = $updatedAt;
        }
        if ($lastId !== null) {
            $sets[] = 'cursor_last_id = :last_id';
            $params['last_id'] = $lastId;
        }
        if ($lastRunAt !== null) {
            $sets[] = 'last_run_at = :last_run_at';
            $params['last_run_at'] = $lastRunAt;
        }
        if ($lastRunStatus !== null) {
            $sets[] = 'last_run_status = :last_run_status';
            $params['last_run_status'] = $lastRunStatus;
        }

        if ($sets === []) {
            return;
        }

        $this->pdo->prepare(
            'INSERT INTO sindg_certificates_sync_cursor (tenant_id) VALUES (:tenant_id)
             ON DUPLICATE KEY UPDATE ' . implode(', ', $sets)
        )->execute($params);
    }

    private function markTenantActive(int $tenantId): void
    {
        $this->pdo->prepare(
            "UPDATE sindg_certificates_credentials SET status = 'active', last_error = NULL WHERE tenant_id = :tenant_id"
        )->execute(['tenant_id' => $tenantId]);
    }

    private function markTenantError(int $tenantId, string $message): void
    {
        $this->pdo->prepare(
            "UPDATE sindg_certificates_credentials SET status = 'error', last_error = :error WHERE tenant_id = :tenant_id"
        )->execute(['tenant_id' => $tenantId, 'error' => substr($message, 0, 2000)]);
    }

    /** @return array<string, mixed>|null */
    private function callChangesFeed(string $baseUrl, string $token, string $updatedSince, int $afterId): ?array
    {
        $url = $baseUrl . '/sindg-certificates-history-changes.php?' . http_build_query([
            'updated_since' => $updatedSince,
            'after_id' => $afterId,
            'limit' => $this->limit,
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            Logger::write('SindgCertificatesSync: falha de conexão', 'WARN', ['url' => $url, 'error' => $curlError]);
            return null;
        }

        if ($httpCode !== 200) {
            Logger::write('SindgCertificatesSync: HTTP inesperado', 'WARN', ['url' => $url, 'http_code' => $httpCode, 'body' => substr((string) $response, 0, 500)]);
            return null;
        }

        $decoded = json_decode($response, true);
        if (!is_array($decoded) || ($decoded['success'] ?? false) !== true) {
            Logger::write('SindgCertificatesSync: resposta inesperada', 'WARN', ['url' => $url, 'body' => substr((string) $response, 0, 500)]);
            return null;
        }

        return $decoded;
    }

    /**
     * Aplica um item do changes feed às contagens agregadas e, se
     * aplicável, ao marcador de revogação — nunca grava o item em si.
     *
     * @param array<string, mixed> $item
     */
    private function recordBalanceEvent(int $tenantId, array $item): void
    {
        if ($this->dryRun) {
            return;
        }

        $tipoProcesso = (string) ($item['tipo_processo'] ?? '');
        if ($tipoProcesso !== self::TIPO_PROCESSO_INTERESSE) {
            return;
        }

        $itemKey = $this->resolveItemKey($tenantId, $item);
        if ($itemKey === null) {
            return;
        }
        $status = (string) ($item['status'] ?? '');
        $exerciseYear = $this->resolveExerciseYear($item);

        $externalCode = $item['external_code'] ?? null;
        $externalCode = $externalCode === '' ? null : $externalCode;
        $revogado = !empty($item['revogado']);

        $this->pdo->beginTransaction();
        try {
            $tracking = $this->fetchTracking($tenantId, $itemKey);

            if ($tracking === null) {
                $this->incrementBucket($tenantId, $tipoProcesso, $exerciseYear, $status);
            } elseif (
                $tracking['last_status'] !== $status
                || (int) $tracking['last_exercise_year'] !== $exerciseYear
            ) {
                // Balde mudou desde a última leitura deste item (ex.: status
                // mudou, ou o exercício calculado migrou porque data_aprovacao
                // ainda era nula e o updated_at avançou) — decrementa o
                // balde antigo, incrementa o novo. Se nada mudou, não toca
                // nas contagens.
                $this->decrementBucket($tenantId, $tipoProcesso, (int) $tracking['last_exercise_year'], $tracking['last_status']);
                $this->incrementBucket($tenantId, $tipoProcesso, $exerciseYear, $status);
            }

            $this->saveTracking($tenantId, $itemKey, $status, $exerciseYear);

            if ($revogado && $externalCode !== null) {
                $this->markRevocation($tenantId, (string) $externalCode, $tipoProcesso, $exerciseYear);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Identidade técnica mínima do item, normalizada num único valor —
     * prioriza codigo_verificacao; cai para (external_code, protocolo)
     * quando ausente (dado legado confirmado existir no sistema de
     * Certificados). Normalizar numa string só permite uma UNIQUE/PRIMARY
     * KEY de verdade em sindg_certificates_sync_tracking, diferente do
     * espelho antigo, que precisava de um SELECT manual antes de decidir
     * INSERT/UPDATE porque MySQL nunca trata dois NULL como iguais numa
     * unique key composta.
     *
     * @param array<string, mixed> $item
     */
    private function resolveItemKey(int $tenantId, array $item): ?string
    {
        $codigoVerificacao = $item['codigo_verificacao'] ?? null;
        $codigoVerificacao = $codigoVerificacao === '' ? null : $codigoVerificacao;
        if ($codigoVerificacao !== null) {
            return 'cv:' . $codigoVerificacao;
        }

        $externalCode = (string) ($item['external_code'] ?? '');
        $protocolo = (string) ($item['protocolo'] ?? '');
        if ($externalCode === '' && $protocolo === '') {
            // Nunca observado nos dados reais (tenant 9: 0/207 com os três
            // identificadores nulos ao mesmo tempo), mas sem nenhum
            // identificador utilizável não há como rastrear a transição de
            // balde com segurança — ignora defensivamente em vez de
            // arriscar um item_key colidente ('ep:|') com outro item.
            Logger::write(
                'SindgCertificatesSync: item sem identificador utilizável (codigo_verificacao/external_code/protocolo todos vazios), ignorado',
                'WARN',
                ['tenant_id' => $tenantId]
            );
            return null;
        }

        return 'ep:' . $externalCode . '|' . $protocolo;
    }

    /**
     * Ano de referência do item para a dimensão exercise_year — prioriza
     * data_aprovacao (mais correto semanticamente: "a que ano este
     * certificado pertence"); cai para o updated_at remoto quando
     * data_aprovacao é nula (28% dos itens reais no tenant 9 — dado legado
     * incompleto, não bug do endpoint). updated_at nunca é nulo nos dados
     * reais (é o próprio campo que sustenta o cursor incremental).
     *
     * @param array<string, mixed> $item
     */
    private function resolveExerciseYear(array $item): int
    {
        $reference = $item['data_aprovacao'] ?? null;
        if (empty($reference)) {
            $reference = $item['updated_at'] ?? null;
        }
        if (empty($reference)) {
            // Nunca observado, mas sem nenhuma data utilizável o ano
            // corrente é o fallback menos arbitrário disponível.
            return (int) date('Y');
        }

        return (int) date('Y', strtotime((string) $reference));
    }

    /** @return array{last_status: string, last_exercise_year: int}|null */
    private function fetchTracking(int $tenantId, string $itemKey): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT last_status, last_exercise_year
             FROM sindg_certificates_sync_tracking
             WHERE tenant_id = :tenant_id AND item_key = :item_key'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'item_key' => $itemKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function saveTracking(int $tenantId, string $itemKey, string $status, int $exerciseYear): void
    {
        $this->pdo->prepare(
            'INSERT INTO sindg_certificates_sync_tracking (tenant_id, item_key, last_status, last_exercise_year)
             VALUES (:tenant_id, :item_key, :status, :exercise_year)
             ON DUPLICATE KEY UPDATE
                last_status = VALUES(last_status),
                last_exercise_year = VALUES(last_exercise_year)'
        )->execute([
            'tenant_id' => $tenantId,
            'item_key' => $itemKey,
            'status' => $status,
            'exercise_year' => $exerciseYear,
        ]);
    }

    private function incrementBucket(int $tenantId, string $tipoProcesso, int $exerciseYear, string $status): void
    {
        $this->pdo->prepare(
            'INSERT INTO sindg_certificates_balance_counts (tenant_id, tipo_processo, exercise_year, status, quantidade)
             VALUES (:tenant_id, :tipo_processo, :exercise_year, :status, 1)
             ON DUPLICATE KEY UPDATE quantidade = quantidade + 1'
        )->execute([
            'tenant_id' => $tenantId,
            'tipo_processo' => $tipoProcesso,
            'exercise_year' => $exerciseYear,
            'status' => $status,
        ]);
    }

    private function decrementBucket(int $tenantId, string $tipoProcesso, int $exerciseYear, string $status): void
    {
        $this->pdo->prepare(
            'UPDATE sindg_certificates_balance_counts
             SET quantidade = GREATEST(quantidade - 1, 0)
             WHERE tenant_id = :tenant_id
               AND tipo_processo = :tipo_processo
               AND exercise_year = :exercise_year
               AND status = :status'
        )->execute([
            'tenant_id' => $tenantId,
            'tipo_processo' => $tipoProcesso,
            'exercise_year' => $exerciseYear,
            'status' => $status,
        ]);
    }

    private function markRevocation(int $tenantId, string $externalCode, string $tipoProcesso, int $exerciseYear): void
    {
        $this->pdo->prepare(
            'INSERT IGNORE INTO sindg_certificates_revocation_markers
                (tenant_id, external_code, tipo_processo, exercise_year)
             VALUES (:tenant_id, :external_code, :tipo_processo, :exercise_year)'
        )->execute([
            'tenant_id' => $tenantId,
            'external_code' => $externalCode,
            'tipo_processo' => $tipoProcesso,
            'exercise_year' => $exerciseYear,
        ]);
    }

    private function log(string $message): void
    {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    }
}
