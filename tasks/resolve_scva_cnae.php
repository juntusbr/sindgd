<?php

declare(strict_types=1);

// Uso: php tasks/resolve_scva_cnae.php [--limit=N] [--delay-ms=300] [--dataset=arquivo.json]
// Para cada contribuinte com CNPJ real no dataset informado (default: companies_final.json),
// consulta a BrasilAPI para obter o CNAE oficial e a descrição. Salva incrementalmente em
// cnae_cache.json (resumível — pula CNPJs já resolvidos em execuções anteriores, mesmo de
// outro dataset, já que a chave do cache é o próprio CNPJ).

$basePath = dirname(__DIR__);
$outDir = $basePath . '/storage/imports/scva';

$options = getopt('', ['limit:', 'delay-ms:', 'dataset:']);
$limit = (int) ($options['limit'] ?? 0);
$delayMs = (int) ($options['delay-ms'] ?? 300);
$datasetFile = (string) ($options['dataset'] ?? ($outDir . '/companies_final.json'));

$companies = json_decode(file_get_contents($datasetFile), true);

$cacheFile = $outDir . '/cnae_cache.json';
$cache = is_file($cacheFile) ? (json_decode(file_get_contents($cacheFile), true) ?: []) : [];

$toResolve = [];
foreach ($companies as $company) {
    if ($company['is_placeholder']) {
        continue;
    }
    $cnpj = $company['cnpj'];
    if (isset($cache[$cnpj])) {
        continue;
    }
    $toResolve[$cnpj] = true;
}
$toResolve = array_keys($toResolve);

if ($limit > 0) {
    $toResolve = array_slice($toResolve, 0, $limit);
}

$total = count($toResolve);
echo "Já resolvidos (cache): " . count($cache) . "\n";
echo "A resolver nesta execução: {$total}\n";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_USERAGENT => 'SindG-Migration/1.0',
]);

$done = 0;
$ok = 0;
$notFound = 0;
$failed = 0;
$retries = [];
$attemptCounts = [];
const MAX_ATTEMPTS = 5;

while ($toResolve !== [] || $retries !== []) {
    if ($toResolve === []) {
        $toResolve = $retries;
        $retries = [];
    }
    $cnpj = array_shift($toResolve);
    $attemptCounts[$cnpj] = ($attemptCounts[$cnpj] ?? 0) + 1;

    curl_setopt($ch, CURLOPT_URL, "https://brasilapi.com.br/api/cnpj/v1/{$cnpj}");
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($httpCode === 200 && $response !== false) {
        $data = json_decode($response, true);
        if (is_array($data) && isset($data['cnae_fiscal'])) {
            $cache[$cnpj] = [
                'cnae_fiscal' => (string) $data['cnae_fiscal'],
                'cnae_fiscal_descricao' => (string) ($data['cnae_fiscal_descricao'] ?? ''),
                'razao_social' => (string) ($data['razao_social'] ?? ''),
                'resolved_at' => date('c'),
            ];
            $ok++;
        } else {
            $cache[$cnpj] = ['error' => 'unexpected_response', 'resolved_at' => date('c')];
            $failed++;
        }
    } elseif ($httpCode === 404) {
        $cache[$cnpj] = ['error' => 'not_found', 'resolved_at' => date('c')];
        $notFound++;
    } elseif ($httpCode === 429) {
        $failed++;
        if ($attemptCounts[$cnpj] >= MAX_ATTEMPTS) {
            $cache[$cnpj] = ['error' => 'rate_limited_after_retries', 'resolved_at' => date('c')];
        } else {
            // Rate limit — NÃO cacheia, reenfileira pra tentar de novo depois de um respiro maior.
            $retries[] = $cnpj;
            sleep(5);
            continue;
        }
    } else {
        $failed++;
        if ($attemptCounts[$cnpj] >= MAX_ATTEMPTS) {
            $cache[$cnpj] = ['error' => "failed_after_retries_http_{$httpCode}", 'resolved_at' => date('c')];
        } else {
            // Falha transitória (timeout, 5xx, curl error) — também não cacheia, reenfileira.
            $retries[] = $cnpj;
            continue;
        }
    }

    $done++;
    if ($done % 25 === 0) {
        file_put_contents($cacheFile, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $remaining = count($toResolve) + count($retries);
        echo "Progresso: {$done}/{$total} concluídos, {$remaining} restantes na fila (ok={$ok}, not_found={$notFound}, falhas_transitorias={$failed})\n";
    }

    usleep($delayMs * 1000);
}

curl_close($ch);
file_put_contents($cacheFile, json_encode($cache, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

echo "\nConcluído. Total cache: " . count($cache) . "\n";
echo "Nesta execução: ok={$ok}, not_found={$notFound}, failed={$failed}\n";
