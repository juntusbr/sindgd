<?php

declare(strict_types=1);

// Re-chama BrasilAPI apenas para grupos onde rfb.situacao === 'ERROR',
// reavalia a classificação e atualiza os três arquivos gerados.

$basePath   = dirname(__DIR__);
$reportPath = $basePath . '/storage/imports/duplicates_report.json';
$slimPath   = $basePath . '/storage/imports/duplicates_slim.json';
$htmlPath   = $basePath . '/storage/imports/duplicates_report.html';

// ---------------------------------------------------------------------------
// Helpers (copiados de analyze_duplicates.php)
// ---------------------------------------------------------------------------

function normCnpj(string $cnpj): string
{
    return strtoupper(preg_replace('/[^A-Z0-9]/', '', $cnpj) ?? '');
}

function normName(string $name): string
{
    $name = strtoupper($name);
    foreach (['EIRELI', 'LTDA', 'EPP', 'S/A', 'SA', 'ME', 'MEI', 'CIA', 'COMERCIO', 'COM', 'IND'] as $s) {
        $name = (string) preg_replace('/\b' . preg_quote($s, '/') . '\b\.?/', '', $name);
    }
    return (string) preg_replace('/\s+/', ' ', trim($name));
}

function nameSim(string $a, string $b): float
{
    similar_text(normName($a), normName($b), $pct);
    return $pct / 100;
}

function callRfb(string $cnpj14, int &$n): array
{
    if ($n > 0) {
        usleep(350_000);
    }
    $n++;

    $ctx  = stream_context_create(['http' => [
        'timeout'       => 12,
        'ignore_errors' => true,
        'header'        => "User-Agent: sindG-retry/1.0\r\nAccept: application/json\r\n",
    ]]);
    $url  = 'https://brasilapi.com.br/api/cnpj/v1/' . $cnpj14;
    $body = @file_get_contents($url, false, $ctx);

    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#HTTP/[\d.]+ (\d+)#', $h, $m)) {
            $status = (int) $m[1];
        }
    }

    if ($body === false || $status === 0) {
        fwrite(STDERR, "  ERR rede\n");
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null, 'municipio' => null, 'uf' => null];
    }
    if ($status === 404) {
        return ['situacao' => 'NOT_FOUND', 'razao_social' => null, 'data_situacao' => null, 'municipio' => null, 'uf' => null];
    }
    if ($status !== 200) {
        fwrite(STDERR, "  ERR HTTP {$status}\n");
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null, 'municipio' => null, 'uf' => null];
    }

    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return ['situacao' => 'ERROR', 'razao_social' => null, 'data_situacao' => null, 'municipio' => null, 'uf' => null];
    }

    return [
        'situacao'      => $data['descricao_situacao_cadastral'] ?? $data['situacao'] ?? null,
        'razao_social'  => $data['razao_social'] ?? null,
        'data_situacao' => $data['data_situacao_cadastral'] ?? null,
        'municipio'     => $data['municipio'] ?? null,
        'uf'            => $data['uf'] ?? null,
    ];
}

// Re-avalia apenas as razões ligadas à RFB e recalcula confidence/action.
function reapplyRfb(array &$group): void
{
    $canonical  = &$group['canonical'];
    $rfb        = $canonical['rfb'] ?? null;
    $placeholders = $group['placeholders'] ?? [];

    if ($rfb === null) {
        return;
    }

    $canonStatus = (int) $canonical['status'];
    $rfbSit      = strtoupper((string) ($rfb['situacao'] ?? ''));

    // Remove razões antigas ligadas à RFB
    $group['reasons'] = array_values(array_filter(
        $group['reasons'] ?? [],
        static fn (string $r): bool => !str_contains($r, 'Receita Federal') && !str_contains($r, 'RFB')
    ));
    $group['review_reasons'] = array_values(array_filter(
        $group['review_reasons'] ?? [],
        static fn (string $r): bool => !str_contains($r, 'Receita Federal') && !str_contains($r, 'RFB')
    ));

    // Adiciona razões novas
    if ($rfbSit === 'ATIVA') {
        $group['reasons'][] = 'Canônico ATIVO na Receita Federal';
    }

    if ($canonStatus === 1 && in_array($rfbSit, ['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'], true)) {
        $group['review_reasons'][] = "Canônico ATIVO no sindG mas {$rfbSit} na Receita Federal (data: {$rfb['data_situacao']}) — verificar";
    }

    if ($canonStatus === 1 && $rfbSit === 'NOT_FOUND') {
        $group['review_reasons'][] = 'Canônico ATIVO no sindG mas não encontrado na Receita Federal';
    }

    // Similaridade de nome com RFB
    if ($rfb['razao_social'] !== null) {
        $rfbName  = (string) $rfb['razao_social'];
        $canonSim = nameSim((string) $canonical['razao_social'], $rfbName);

        if ($canonSim < 0.30) {
            $bestPhSim  = 0.0;
            $bestPhName = '';
            foreach ($placeholders as $ph) {
                $s = nameSim((string) $ph['razao_social'], $rfbName);
                if ($s > $bestPhSim) {
                    $bestPhSim  = $s;
                    $bestPhName = (string) $ph['razao_social'];
                }
            }
            if ($bestPhSim > $canonSim + 0.40) {
                $canonSimPct = round($canonSim * 100);
                $phSimPct    = round($bestPhSim * 100);
                $group['review_reasons'][] = "Nome RFB \"{$rfbName}\" muito diferente do canônico ({$canonSimPct}%) e mais próximo do placeholder \"{$bestPhName}\" ({$phSimPct}%) — possível inversão de canônico";
            }
        }
    }

    // Reclassifica
    $group['confidence'] = empty($group['review_reasons']) ? 'high' : 'low';
    $group['action']     = empty($group['review_reasons']) ? 'archive' : 'review';
}

// ---------------------------------------------------------------------------
// Carregar relatório
// ---------------------------------------------------------------------------

fwrite(STDERR, "Carregando {$reportPath}...\n");
$raw = file_get_contents($reportPath);
if ($raw === false) {
    fwrite(STDERR, "ERRO: não foi possível ler o arquivo.\n");
    exit(1);
}

$report = json_decode($raw, true);
if (!is_array($report)) {
    fwrite(STDERR, "ERRO: JSON inválido.\n");
    exit(1);
}

$groups = &$report['groups'];

// ---------------------------------------------------------------------------
// Retry
// ---------------------------------------------------------------------------

$callCount = 0;
$retried   = 0;
$resolved  = 0;

foreach ($groups as &$group) {
    $canonical = &$group['canonical'];
    $rfb = $canonical['rfb'] ?? null;

    if ($rfb === null || strtoupper((string) ($rfb['situacao'] ?? '')) !== 'ERROR') {
        continue;
    }

    $cnpj14 = normCnpj((string) ($canonical['cnpj'] ?? ''));
    if (!preg_match('/^\d{14}$/', $cnpj14)) {
        continue;
    }

    $retried++;
    fwrite(STDERR, "[{$retried}] {$cnpj14} — {$canonical['razao_social']}\n");

    $newRfb = callRfb($cnpj14, $callCount);
    $canonical['rfb'] = $newRfb;

    if (strtoupper((string) ($newRfb['situacao'] ?? '')) !== 'ERROR') {
        $resolved++;
        fwrite(STDERR, "  → {$newRfb['situacao']}\n");
        reapplyRfb($group);
    } else {
        fwrite(STDERR, "  → ainda ERROR\n");
    }
}
unset($group, $canonical);

fwrite(STDERR, "\nRetentativas: {$retried} | Resolvidos: {$resolved}\n\n");

// ---------------------------------------------------------------------------
// Recalcular estatísticas
// ---------------------------------------------------------------------------

$stats = array_fill_keys([
    'total_groups', 'total_companies', 'high_confidence', 'needs_review',
    'categoria_a', 'categoria_b', 'categoria_c', 'categoria_d',
    'action_archive', 'action_review', 'action_clear',
    'rfb_ativa', 'rfb_baixada', 'rfb_inapta', 'rfb_not_found', 'rfb_skipped',
], 0);

$stats['total_companies'] = (int) ($report['summary']['total_companies'] ?? 0);

foreach ($groups as $g) {
    $stats['total_groups']++;

    $stats[$g['confidence'] === 'high' ? 'high_confidence' : 'needs_review']++;

    $cat = 'categoria_' . strtolower((string) ($g['categoria'] ?? ''));
    if (isset($stats[$cat])) {
        $stats[$cat]++;
    }

    match ($g['action'] ?? '') {
        'archive'     => $stats['action_archive']++,
        'review'      => $stats['action_review']++,
        'clear_group' => $stats['action_clear']++,
        default       => null,
    };

    $rfbSit = strtoupper((string) (($g['canonical']['rfb']['situacao'] ?? '') ?? ''));
    if ($rfbSit === '')                                              $stats['rfb_skipped']++;
    elseif ($rfbSit === 'ATIVA')                                    $stats['rfb_ativa']++;
    elseif (in_array($rfbSit, ['BAIXADA', 'BAIXADA VOLUNTARIAMENTE'], true)) $stats['rfb_baixada']++;
    elseif ($rfbSit === 'INAPTA')                                   $stats['rfb_inapta']++;
    elseif ($rfbSit === 'NOT_FOUND')                                $stats['rfb_not_found']++;
}

$report['summary']      = $stats;
$report['generated_at'] = date('c');

// ---------------------------------------------------------------------------
// Salvar duplicates_report.json
// ---------------------------------------------------------------------------

$fullJson = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
assert(is_string($fullJson));
file_put_contents($reportPath, $fullJson);
fwrite(STDERR, "Salvo: {$reportPath}\n");

// ---------------------------------------------------------------------------
// Gerar duplicates_slim.json
// ---------------------------------------------------------------------------

$slim = ['sum' => $stats, 'gen' => $report['generated_at'], 'grp' => []];

foreach ($groups as $g) {
    $can = $g['canonical'];

    $slimCan = [
        'id'   => $can['id'],
        'rs'   => $can['razao_social'],
        'cnpj' => $can['cnpj'],
        'ext'  => $can['external_code'],
        'st'   => $can['status'],
        'cid'  => $can['cidade'],
        'prt'  => $can['porte'],
        'bol'  => $can['total_boletos'],
        'pag'  => $can['boletos_pagos'],
        'p1'   => $can['primeiro_boleto'],
        'up'   => $can['ultimo_pagamento'],
        'ue'   => $can['ultimo_exercicio'],
        'fl'   => $can['_flags'],
        'rfb'  => $can['rfb'] ?? null,
    ];

    $slimPhs = [];
    foreach ($g['placeholders'] as $ph) {
        $slimPhs[] = [
            'id'   => $ph['id'],
            'rs'   => $ph['razao_social'],
            'cnpj' => $ph['cnpj'],
            'ext'  => $ph['external_code'],
            'st'   => $ph['status'],
            'cid'  => $ph['cidade'],
            'prt'  => $ph['porte'],
            'bol'  => $ph['total_boletos'],
            'pag'  => $ph['boletos_pagos'],
            'p1'   => $ph['primeiro_boleto'],
            'up'   => $ph['ultimo_pagamento'],
            'ue'   => $ph['ultimo_exercicio'],
            'fl'   => $ph['_flags'],
        ];
    }

    $slim['grp'][] = [
        'cnpj' => $g['cnpj'],
        'cat'  => $g['categoria'],
        'act'  => $g['action'],
        'conf' => $g['confidence'],
        'can'  => $slimCan,
        'phs'  => $slimPhs,
        'rsn'  => $g['reasons'],
        'rev'  => $g['review_reasons'],
    ];
}

$slimJson = json_encode($slim, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
assert(is_string($slimJson));
file_put_contents($slimPath, $slimJson);
fwrite(STDERR, "Salvo: {$slimPath}\n");

// ---------------------------------------------------------------------------
// Atualizar JSON embutido no HTML
// ---------------------------------------------------------------------------

if (is_file($htmlPath)) {
    $html = file_get_contents($htmlPath);
    if ($html !== false) {
        $inlineJson = json_encode($slim, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        assert(is_string($inlineJson));
        $updated = preg_replace(
            '#(<script id="inlineData" type="application/json">).*?(</script>)#s',
            '$1' . $inlineJson . '$2',
            $html
        );
        if ($updated !== null) {
            file_put_contents($htmlPath, $updated);
            fwrite(STDERR, "HTML atualizado: {$htmlPath}\n");
        }
    }
}

fwrite(STDERR, "\nConcluído. Alta confiança: {$stats['high_confidence']} | Revisão: {$stats['needs_review']}\n");
fwrite(STDERR, "RFB → Ativa: {$stats['rfb_ativa']} | Baixada: {$stats['rfb_baixada']} | Inapta: {$stats['rfb_inapta']} | Não encontrado: {$stats['rfb_not_found']}\n");
