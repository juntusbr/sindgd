<?php

declare(strict_types=1);

use App\Core\Database;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}

$tenantId = 13;
$skipRfb  = false;
$outFile  = $basePath . '/storage/imports/duplicates_report.json';

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--tenant=')) {
        $tenantId = (int) substr($arg, 9);
    } elseif ($arg === '--no-rfb') {
        $skipRfb = true;
    } elseif (str_starts_with($arg, '--out=')) {
        $outFile = substr($arg, 6);
    }
}

$pdo = Database::getInstance()->getConnection();

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function normalizeCnpj(string $cnpj): string
{
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', $cnpj) ?? '');
}

function isPlaceholder(string $cnpj): bool
{
    $n = normalizeCnpj($cnpj);
    return str_starts_with($n, '99') || str_starts_with($n, '98');
}

function normalizeName(string $name): string
{
    $name = strtoupper($name);
    $suffixes = ['EIRELI', 'LTDA', 'EPP', 'S/A', 'SA', 'ME', 'MEI', 'CIA', 'COMERCIO', 'COM', 'IND'];
    foreach ($suffixes as $s) {
        $name = (string) preg_replace('/\b' . preg_quote($s, '/') . '\b\.?/', '', $name);
    }
    return (string) preg_replace('/\s+/', ' ', trim($name));
}

function nameSimilarity(string $a, string $b): float
{
    $a = normalizeName($a);
    $b = normalizeName($b);
    if ($a === '' || $b === '') {
        return 0.0;
    }
    $pct = 0;
    similar_text($a, $b, $pct);
    return $pct / 100.0;
}

/** @return array<string, mixed>|null */
function callBrasilApi(string $cnpj14, int &$callCount): ?array
{
    if ($callCount > 0) {
        usleep(300_000); // 300ms between requests
    }
    $callCount++;

    $url = 'https://brasilapi.com.br/api/cnpj/v1/' . $cnpj14;
    $ctx = stream_context_create(['http' => [
        'timeout'        => 10,
        'method'         => 'GET',
        'ignore_errors'  => true,
        'header'         => "User-Agent: sindG-analyzer/1.0\r\n",
    ]]);

    $response = @file_get_contents($url, false, $ctx);
    $status   = 0;

    if (isset($http_response_header) && is_array($http_response_header)) {
        preg_match('/HTTP\/\S+ (\d+)/', $http_response_header[0] ?? '', $m);
        $status = (int) ($m[1] ?? 0);
    }

    if ($response === false || $status === 0) {
        fwrite(STDERR, "  [RFB] ERRO na requisição para {$cnpj14}\n");
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null];
    }

    if ($status === 404) {
        return ['situacao' => 'NOT_FOUND', 'razao_social' => null, 'data_situacao' => null];
    }

    if ($status !== 200) {
        fwrite(STDERR, "  [RFB] HTTP {$status} para {$cnpj14}\n");
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null];
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null];
    }

    return [
        'situacao'       => $data['descricao_situacao_cadastral'] ?? $data['situacao'] ?? null,
        'razao_social'   => $data['razao_social'] ?? null,
        'data_situacao'  => $data['data_situacao_cadastral'] ?? null,
        'municipio'      => $data['municipio'] ?? null,
        'uf'             => $data['uf'] ?? null,
    ];
}

/**
 * @param array<string, mixed> $canonical
 * @param list<array<string, mixed>> $placeholders
 * @return array{action: string, confidence: string, categoria: string, reasons: list<string>, review_reasons: list<string>}
 */
function classifyGroup(array $canonical, array $placeholders): array
{
    $reasons       = [];
    $reviewReasons = [];

    $canonStatus  = (int) $canonical['status'];
    $canonFlags   = (array) ($canonical['_flags'] ?? []);
    $canonPrimBol = $canonical['primeiro_boleto'] ?? null;
    $canonUltPag  = $canonical['ultimo_pagamento'] ?? null;
    $canonRfb     = $canonical['rfb'] ?? null;

    $allPhInactive       = true;
    $allPhInvalidCnpj    = true;
    $anyPhRecentPayment  = false;
    $allPhPaidBeforeCanon = true;

    foreach ($placeholders as $ph) {
        $phStatus  = (int) $ph['status'];
        $phFlags   = (array) ($ph['_flags'] ?? []);
        $phUltPag  = $ph['ultimo_pagamento'] ?? null;
        $phCidade  = $ph['cidade'] ?? null;

        if ($phStatus !== 0) {
            $allPhInactive = false;
        }

        if (!in_array('bank_boleto_cnpj_invalid', $phFlags, true)) {
            $allPhInvalidCnpj = false;
        }

        // Payment after 2020 = the placeholder was still being billed in the sindG era
        if ($phUltPag !== null && $phUltPag >= '2020-01-01') {
            $anyPhRecentPayment = true;
        }

        // Check payment handoff: placeholder's last payment before canonical's first boleto
        if ($canonPrimBol !== null && $phUltPag !== null && $phUltPag > $canonPrimBol) {
            $allPhPaidBeforeCanon = false;
        }

        // City mismatch
        if ($phCidade !== null && $phCidade !== '' && ($canonical['cidade'] ?? '') !== ''
            && strtoupper($phCidade) !== strtoupper((string) ($canonical['cidade'] ?? ''))) {
            $reviewReasons[] = "Cidades diferentes: canônico em {$canonical['cidade']}, placeholder em {$phCidade}";
        }
    }

    // --- Legacy flag ---
    if (in_array('legacy_inactive_duplicate', $canonFlags, true)) {
        $reasons[] = 'Canônico marcado legacy_inactive_duplicate (placeholder era inativo no legado)';
    }

    // --- Invalid CNPJ flag on placeholder ---
    if ($allPhInvalidCnpj) {
        $reasons[] = 'Placeholder(s) com CNPJ inválido para boletos (bank_boleto_cnpj_invalid)';
    }

    // --- Payment handoff ---
    if ($canonPrimBol !== null && $allPhPaidBeforeCanon) {
        $reasons[] = "Pagamentos do(s) placeholder(s) anteriores ao primeiro boleto do canônico ({$canonPrimBol})";
    }

    // --- Recent payments on placeholder ---
    if ($anyPhRecentPayment) {
        $reviewReasons[] = 'Placeholder tem pagamentos pós-2020 (possível uso simultâneo ou confusão de cadastro)';
    }

    // --- RFB validation ---
    if ($canonRfb !== null) {
        $rfbSituacao = strtoupper((string) ($canonRfb['situacao'] ?? ''));

        if ($rfbSituacao === 'ATIVA') {
            $reasons[] = 'Canônico ATIVO na Receita Federal';
        }

        // BAIXADA/INAPTA só é suspeito se o canônico ainda está ATIVO no sindG.
        // Se o canônico está inativo (status=0) é esperado que a RFB também indique encerramento.
        if ($canonStatus === 1 && in_array($rfbSituacao, ['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'], true)) {
            $reviewReasons[] = "Canônico ATIVO no sindG mas {$rfbSituacao} na Receita Federal (data: {$canonRfb['data_situacao']}) — verificar";
        }

        // NOT_FOUND: canônico numérico não existe na RFB — suspeito apenas se ativo
        if ($canonStatus === 1 && $rfbSituacao === 'NOT_FOUND') {
            $reviewReasons[] = 'Canônico ATIVO no sindG mas não encontrado na Receita Federal';
        }

        // Name similarity: só sinaliza se a diferença for substancial (>40%) e o canônico tiver
        // similaridade baixa com a RFB (< 30%) — indica que o CNPJ pertence a outra empresa
        if ($canonRfb['razao_social'] !== null) {
            $rfbName  = (string) $canonRfb['razao_social'];
            $canonSim = nameSimilarity((string) $canonical['razao_social'], $rfbName);

            if ($canonSim < 0.30) {
                $bestPhSim  = 0.0;
                $bestPhName = '';
                foreach ($placeholders as $ph) {
                    $s = nameSimilarity((string) $ph['razao_social'], $rfbName);
                    if ($s > $bestPhSim) {
                        $bestPhSim  = $s;
                        $bestPhName = (string) $ph['razao_social'];
                    }
                }
                if ($bestPhSim > $canonSim + 0.40) {
                    $phSimPct    = round($bestPhSim * 100);
                    $canonSimPct = round($canonSim * 100);
                    $reviewReasons[] = "Nome RFB \"{$rfbName}\" muito diferente do canônico ({$canonSimPct}%) e mais próximo do placeholder \"{$bestPhName}\" ({$phSimPct}%) — possível inversão de canônico";
                }
            }
        }
    }

    // --- Determine category ---
    $categoria = 'B'; // default: both inactive + placeholder
    if ($canonStatus === 1 && $allPhInactive) {
        $categoria = 'A';
    } elseif ($canonStatus === 1 && !$allPhInactive) {
        $categoria = 'D';
    }

    // --- Final decision ---
    if (!empty($reviewReasons)) {
        return [
            'action'         => 'review',
            'confidence'     => 'low',
            'categoria'      => $categoria,
            'reasons'        => $reasons,
            'review_reasons' => $reviewReasons,
        ];
    }

    return [
        'action'         => 'archive',
        'confidence'     => 'high',
        'categoria'      => $categoria,
        'reasons'        => $reasons,
        'review_reasons' => [],
    ];
}

// ---------------------------------------------------------------------------
// Main query
// ---------------------------------------------------------------------------

fwrite(STDERR, "Consultando grupos de duplicatas (tenant {$tenantId})...\n");

$stmt = $pdo->prepare("
    SELECT
        c.cnpj_duplicate_group AS grupo,
        c.id,
        c.razao_social,
        c.cnpj,
        c.external_code,
        c.status,
        c.is_legacy_import,
        JSON_UNQUOTE(c.quality_flags) AS flags_raw,
        ci.name AS cidade,
        cs.acronym AS porte,
        DATE(c.created_at) AS importado_em,
        COUNT(b.id) AS total_boletos,
        COALESCE(SUM(b.status = 'paid'), 0) AS boletos_pagos,
        MIN(DATE(b.created_at)) AS primeiro_boleto,
        MAX(DATE(b.paid_at)) AS ultimo_pagamento,
        MAX(DATE(b.due_date)) AS ultimo_vencimento,
        MAX(b.exercise_year) AS ultimo_exercicio
    FROM companies c
    LEFT JOIN cities ci ON ci.id = c.city_id AND ci.tenant_id = c.tenant_id
    LEFT JOIN company_sizes cs ON cs.id = c.company_size_id AND cs.tenant_id = c.tenant_id
    LEFT JOIN boletos b ON b.company_id = c.id AND b.tenant_id = c.tenant_id
    WHERE c.cnpj_duplicate_group IS NOT NULL
      AND c.deleted_at IS NULL
      AND c.tenant_id = :tenant_id
    GROUP BY c.cnpj_duplicate_group, c.id, c.razao_social, c.cnpj, c.external_code,
             c.status, c.is_legacy_import, c.quality_flags, ci.name, cs.acronym, c.created_at
    ORDER BY c.cnpj_duplicate_group,
        (REPLACE(REPLACE(REPLACE(c.cnpj,'.',''),'/',''),'-','')
         = REPLACE(REPLACE(REPLACE(c.cnpj_duplicate_group,'.',''),'/',''),'-','')) DESC,
        c.id ASC
");
$stmt->execute([':tenant_id' => $tenantId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

fwrite(STDERR, count($rows) . " registros carregados. Agrupando...\n");

// ---------------------------------------------------------------------------
// Group by cnpj_duplicate_group
// ---------------------------------------------------------------------------

/** @var array<string, list<array<string, mixed>>> $byGroup */
$byGroup = [];
foreach ($rows as $row) {
    $grupo = (string) $row['grupo'];
    if (!isset($byGroup[$grupo])) {
        $byGroup[$grupo] = [];
    }
    $flags = json_decode((string) ($row['flags_raw'] ?? '[]'), true);
    $row['_flags'] = is_array($flags) ? $flags : [];
    unset($row['flags_raw']);
    $byGroup[$grupo][] = $row;
}

// ---------------------------------------------------------------------------
// Classify each group + BrasilAPI lookup
// ---------------------------------------------------------------------------

$rfbCache  = [];
$callCount = 0;
$groups    = [];

$totalGroups = count($byGroup);
$processed   = 0;

foreach ($byGroup as $grupo => $members) {
    $processed++;
    fwrite(STDERR, "\r[{$processed}/{$totalGroups}] {$grupo}          ");

    // Identify canonical
    $grupNorm  = normalizeCnpj($grupo);
    $canonical = null;
    $placeholders = [];

    foreach ($members as $m) {
        if (normalizeCnpj((string) $m['cnpj']) === $grupNorm) {
            $canonical = $m;
        } else {
            $placeholders[] = $m;
        }
    }

    // Orphan group: no canonical found, or canonical found but no placeholders
    if ($canonical === null || count($placeholders) === 0) {
        $sole = $canonical ?? ($members[0] ?? null);
        $reason = $canonical === null
            ? 'Grupo órfão — nenhum membro tem CNPJ igual à chave do grupo'
            : 'Grupo órfão — canônico sem placeholders (cnpj_duplicate_group residual)';
        $groups[] = [
            'cnpj'           => $grupo,
            'action'         => 'clear_group',
            'confidence'     => 'high',
            'categoria'      => 'C',
            'reasons'        => [$reason],
            'review_reasons' => [],
            'canonical'      => $sole,
            'placeholders'   => [],
        ];
        continue;
    }

    // BrasilAPI lookup for canonical with numeric CNPJ
    $canonCnpj14 = normalizeCnpj((string) $canonical['cnpj']);
    $rfb = null;

    if (!$skipRfb && !isPlaceholder((string) $canonical['cnpj']) && preg_match('/^\d{14}$/', $canonCnpj14)) {
        if (isset($rfbCache[$canonCnpj14])) {
            $rfb = $rfbCache[$canonCnpj14];
        } else {
            $rfb = callBrasilApi($canonCnpj14, $callCount);
            $rfbCache[$canonCnpj14] = $rfb;
        }
        $canonical['rfb'] = $rfb;
    }

    $classification = classifyGroup($canonical, $placeholders);

    $groups[] = array_merge([
        'cnpj'        => $grupo,
        'canonical'   => $canonical,
        'placeholders' => $placeholders,
    ], $classification);
}

fwrite(STDERR, "\nClassificação concluída. Gerando relatório...\n");

// ---------------------------------------------------------------------------
// Summary statistics
// ---------------------------------------------------------------------------

$stats = [
    'total_groups'   => 0,
    'total_companies' => count($rows),
    'high_confidence' => 0,
    'needs_review'   => 0,
    'categoria_a'    => 0,
    'categoria_b'    => 0,
    'categoria_c'    => 0,
    'categoria_d'    => 0,
    'action_archive' => 0,
    'action_review'  => 0,
    'action_clear'   => 0,
    'rfb_ativa'      => 0,
    'rfb_baixada'    => 0,
    'rfb_inapta'     => 0,
    'rfb_not_found'  => 0,
    'rfb_skipped'    => 0,
];

foreach ($groups as $g) {
    $stats['total_groups']++;

    if ($g['confidence'] === 'high') {
        $stats['high_confidence']++;
    } else {
        $stats['needs_review']++;
    }

    $cat = strtolower($g['categoria']);
    if (isset($stats["categoria_{$cat}"])) {
        $stats["categoria_{$cat}"]++;
    }

    match ($g['action']) {
        'archive'     => $stats['action_archive']++,
        'review'      => $stats['action_review']++,
        'clear_group' => $stats['action_clear']++,
        default       => null,
    };

    $rfbSit = strtoupper((string) (($g['canonical']['rfb']['situacao'] ?? null) ?? ''));
    if ($rfbSit === '') {
        $stats['rfb_skipped']++;
    } elseif ($rfbSit === 'ATIVA') {
        $stats['rfb_ativa']++;
    } elseif ($rfbSit === 'BAIXADA' || $rfbSit === 'BAIXADA VOLUNTARIAMENTE') {
        $stats['rfb_baixada']++;
    } elseif ($rfbSit === 'INAPTA') {
        $stats['rfb_inapta']++;
    } elseif ($rfbSit === 'NOT_FOUND') {
        $stats['rfb_not_found']++;
    }
}

// ---------------------------------------------------------------------------
// Output
// ---------------------------------------------------------------------------

$report = [
    'generated_at' => date('c'),
    'tenant_id'    => $tenantId,
    'skip_rfb'     => $skipRfb,
    'summary'      => $stats,
    'groups'       => $groups,
];

$json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
assert(is_string($json));

file_put_contents($outFile, $json);
fwrite(STDERR, "Relatório salvo em: {$outFile}\n");
fwrite(STDERR, "Total grupos: {$stats['total_groups']} | Alta confiança: {$stats['high_confidence']} | Revisão: {$stats['needs_review']}\n");
