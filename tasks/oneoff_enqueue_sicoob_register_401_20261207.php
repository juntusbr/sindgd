<?php

/**
 * Enfileira, uma vez, os boletos do incidente de 2026-12-07 (tenant 13,
 * conta 14, jobs 111–113) que ficaram sem registro porque o HTTP 401 do
 * Sicoob foi tratado como falha definitiva.
 *
 * Só insere em api_retry_queue. Não chama a API nem process().
 *
 * Uso:
 *   php tasks/oneoff_enqueue_sicoob_register_401_20261207.php
 */

declare(strict_types=1);

use App\Core\Database;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $parsed = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$selectSql = <<<'SQL'
SELECT b.id AS boleto_id, b.bank_account_id, i.job_id, i.error_message
FROM boletos b
INNER JOIN boleto_generation_job_items i
    ON i.boleto_id = b.id
   AND i.tenant_id = b.tenant_id
   AND i.job_id IN (111, 112, 113)
   AND i.status = 'error'
   AND (
        i.error_message LIKE '%autenticação da API%'
        OR i.error_message LIKE '%autenticacao da API%'
        OR i.error_message LIKE '%401%'
        OR i.error_message LIKE '%403%'
        OR i.error_message LIKE '%security checks%'
   )
   AND i.id = (
        SELECT MAX(i2.id)
        FROM boleto_generation_job_items i2
        WHERE i2.boleto_id = b.id
          AND i2.tenant_id = b.tenant_id
          AND i2.job_id IN (111, 112, 113)
          AND i2.status = 'error'
   )
WHERE b.tenant_id = 13
  AND b.bank_account_id = 14
  AND b.status IN ('open', 'partial')
  AND b.deleted_at IS NULL
  AND (b.nosso_numero IS NULL OR TRIM(b.nosso_numero) = '')
  AND (b.codigo_barras IS NULL OR TRIM(b.codigo_barras) = '')
  AND NOT EXISTS (
      SELECT 1
      FROM api_retry_queue q
      WHERE q.boleto_id = b.id
        AND q.tenant_id = b.tenant_id
        AND q.status IN ('pending', 'processing')
  )
ORDER BY b.id
SQL;

$candidates = $pdo->query($selectSql)->fetchAll(PDO::FETCH_ASSOC);
echo 'Candidatos: ' . count($candidates) . PHP_EOL;
foreach ($candidates as $row) {
    echo json_encode([
        'boleto_id' => (int) $row['boleto_id'],
        'job_id' => (int) $row['job_id'],
        'bank_account_id' => (int) $row['bank_account_id'],
    ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
}

if ($candidates === []) {
    echo "Nada a enfileirar.\n";
    exit(0);
}

$insertSql = <<<'SQL'
INSERT INTO api_retry_queue (
    tenant_id, boleto_id, bank_account_id, operation, attempt_count, next_attempt_at, last_error
)
SELECT
    b.tenant_id,
    b.id,
    b.bank_account_id,
    'register',
    0,
    NOW(),
    LEFT(i.error_message, 1000)
FROM boletos b
INNER JOIN boleto_generation_job_items i
    ON i.boleto_id = b.id
   AND i.tenant_id = b.tenant_id
   AND i.job_id IN (111, 112, 113)
   AND i.status = 'error'
   AND (
        i.error_message LIKE '%autenticação da API%'
        OR i.error_message LIKE '%autenticacao da API%'
        OR i.error_message LIKE '%401%'
        OR i.error_message LIKE '%403%'
        OR i.error_message LIKE '%security checks%'
   )
   AND i.id = (
        SELECT MAX(i2.id)
        FROM boleto_generation_job_items i2
        WHERE i2.boleto_id = b.id
          AND i2.tenant_id = b.tenant_id
          AND i2.job_id IN (111, 112, 113)
          AND i2.status = 'error'
   )
WHERE b.tenant_id = 13
  AND b.bank_account_id = 14
  AND b.status IN ('open', 'partial')
  AND b.deleted_at IS NULL
  AND (b.nosso_numero IS NULL OR TRIM(b.nosso_numero) = '')
  AND (b.codigo_barras IS NULL OR TRIM(b.codigo_barras) = '')
  AND NOT EXISTS (
      SELECT 1
      FROM api_retry_queue q
      WHERE q.boleto_id = b.id
        AND q.tenant_id = b.tenant_id
        AND q.status IN ('pending', 'processing')
  )
SQL;

$pdo->beginTransaction();
$inserted = $pdo->exec($insertSql);
$pdo->commit();

echo 'Inseridos: ' . (int) $inserted . PHP_EOL;

$check = $pdo->query(
    'SELECT status, COUNT(*) AS c
     FROM api_retry_queue
     WHERE tenant_id = 13
       AND boleto_id BETWEEN 210394 AND 210410
     GROUP BY status'
)->fetchAll(PDO::FETCH_ASSOC);

echo 'Fila agora: ' . json_encode($check, JSON_UNESCAPED_UNICODE) . PHP_EOL;
