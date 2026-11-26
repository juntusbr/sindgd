<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = $root . '/docs/test/2026-05-25_roteiro-homologacao-funcionalidades.md';
$targetDir = $root . '/public/roteiro';
$target = $targetDir . '/index.html';

if (!is_file($source)) {
    fwrite(STDERR, "Arquivo fonte nao encontrado: {$source}\n");
    exit(1);
}

if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
    fwrite(STDERR, "Nao foi possivel criar diretorio: {$targetDir}\n");
    exit(1);
}

$markdown = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($source));
$lines = explode("\n", $markdown);
$headings = [];
$usedIds = [];

$inline = static function (string $text): string {
    $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $escaped) ?? $escaped;
    $escaped = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '<a href="$2">$1</a>', $escaped) ?? $escaped;

    return $escaped;
};

$slugify = static function (string $text) use (&$usedIds): string {
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
    $slug = strtolower((string) $ascii);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    $slug = $slug !== '' ? $slug : 'secao';
    $base = $slug;
    $i = 2;

    while (isset($usedIds[$slug])) {
        $slug = $base . '-' . $i;
        $i++;
    }

    $usedIds[$slug] = true;
    return $slug;
};

$renderTable = static function (array $rows) use ($inline): string {
    $parsed = [];
    foreach ($rows as $row) {
        $row = trim($row);
        $row = trim($row, '|');
        $parsed[] = array_map('trim', explode('|', $row));
    }

    if (count($parsed) < 2) {
        return '';
    }

    $headers = $parsed[0];
    $bodyRows = array_slice($parsed, 2);
    $html = "<div class=\"table-wrap\"><table>\n<thead><tr>";
    foreach ($headers as $cell) {
        $html .= '<th>' . $inline($cell) . '</th>';
    }
    $html .= "</tr></thead>\n<tbody>";

    foreach ($bodyRows as $row) {
        $html .= '<tr>';
        foreach ($row as $cell) {
            $html .= '<td>' . $inline($cell) . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . "</tbody>\n</table></div>\n";
};

$htmlParts = [];
$inCode = false;
$code = [];
$listType = null;
$table = [];

$closeList = static function () use (&$htmlParts, &$listType): void {
    if ($listType !== null) {
        $htmlParts[] = '</' . $listType . '>';
        $listType = null;
    }
};

$flushTable = static function () use (&$table, &$htmlParts, $renderTable): void {
    if ($table !== []) {
        $htmlParts[] = $renderTable($table);
        $table = [];
    }
};

foreach ($lines as $line) {
    if (preg_match('/^```/', $line) === 1) {
        $flushTable();
        $closeList();
        if ($inCode) {
            $htmlParts[] = '<pre><code>' . htmlspecialchars(implode("\n", $code), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></pre>';
            $code = [];
            $inCode = false;
            continue;
        }
        $inCode = true;
        continue;
    }

    if ($inCode) {
        $code[] = $line;
        continue;
    }

    if (preg_match('/^\s*\|.+\|\s*$/', $line) === 1) {
        $closeList();
        $table[] = $line;
        continue;
    }

    $flushTable();

    if (trim($line) === '') {
        $closeList();
        continue;
    }

    if (preg_match('/^(#{1,6})\s+(.+)$/', $line, $m) === 1) {
        $closeList();
        $level = strlen($m[1]);
        $text = trim($m[2]);
        $id = $slugify($text);
        $headings[] = ['level' => $level, 'text' => $text, 'id' => $id];
        $htmlParts[] = sprintf('<h%d id="%s">%s</h%d>', $level, $id, $inline($text), $level);
        continue;
    }

    if (preg_match('/^\s*>\s?(.*)$/', $line, $m) === 1) {
        $closeList();
        $htmlParts[] = '<blockquote><p>' . $inline($m[1]) . '</p></blockquote>';
        continue;
    }

    if (preg_match('/^\s*-\s+(.+)$/', $line, $m) === 1) {
        if ($listType !== 'ul') {
            $closeList();
            $htmlParts[] = '<ul>';
            $listType = 'ul';
        }
        $htmlParts[] = '<li>' . $inline($m[1]) . '</li>';
        continue;
    }

    if (preg_match('/^\s*\d+\.\s+(.+)$/', $line, $m) === 1) {
        if ($listType !== 'ol') {
            $closeList();
            $htmlParts[] = '<ol>';
            $listType = 'ol';
        }
        $htmlParts[] = '<li>' . $inline($m[1]) . '</li>';
        continue;
    }

    $closeList();
    $htmlParts[] = '<p>' . $inline($line) . '</p>';
}

$flushTable();
$closeList();

$toc = '';
foreach ($headings as $heading) {
    if ($heading['level'] > 3) {
        continue;
    }
    $toc .= sprintf(
        '<a class="toc-level-%d" href="#%s">%s</a>',
        $heading['level'],
        $heading['id'],
        htmlspecialchars($heading['text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    );
}

$generatedAt = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y H:i');
$content = implode("\n", $htmlParts);

$document = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Roteiro de Testes e Homologação — SindG</title>
    <style>
        :root {
            color-scheme: light;
            --bg: #f5f7fb;
            --paper: #ffffff;
            --ink: #1f2937;
            --muted: #64748b;
            --line: #d8dee9;
            --soft: #eef2f7;
            --accent: #f97316;
            --accent-soft: #fff0e6;
        }

        * { box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: Arial, Helvetica, sans-serif;
            font-size: 14px;
            line-height: 1.55;
        }

        .page-shell {
            display: grid;
            grid-template-columns: minmax(220px, 300px) minmax(0, 1fr);
            gap: 24px;
            max-width: 1480px;
            margin: 0 auto;
            padding: 24px;
        }

        .toc {
            position: sticky;
            top: 16px;
            align-self: start;
            max-height: calc(100vh - 32px);
            overflow: auto;
            padding: 16px;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: var(--paper);
            box-shadow: 0 14px 32px rgba(15, 23, 42, .08);
        }

        .toc-title {
            margin: 0 0 12px;
            color: #0f172a;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .toc a {
            display: block;
            padding: 5px 0;
            color: #334155;
            text-decoration: none;
            border-bottom: 1px solid transparent;
        }

        .toc a:hover { color: var(--accent); }
        .toc-level-2 { padding-left: 10px !important; font-size: 13px; }
        .toc-level-3 { padding-left: 20px !important; font-size: 12px; color: var(--muted) !important; }

        main {
            min-width: 0;
            padding: 34px 42px;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: var(--paper);
            box-shadow: 0 18px 48px rgba(15, 23, 42, .08);
        }

        .doc-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 0 0 24px;
            padding: 10px 12px;
            border: 1px solid #fed7aa;
            border-radius: 6px;
            background: var(--accent-soft);
            color: #9a3412;
            font-size: 12px;
        }

        h1, h2, h3, h4, h5, h6 {
            color: #0f172a;
            line-height: 1.18;
            page-break-after: avoid;
        }

        h1 {
            margin: 0 0 10px;
            padding-bottom: 14px;
            border-bottom: 3px solid var(--accent);
            font-size: 30px;
        }

        h2 {
            margin-top: 34px;
            padding-top: 20px;
            border-top: 1px solid var(--line);
            font-size: 22px;
        }

        h3 { margin-top: 26px; font-size: 18px; }
        h4 { margin-top: 22px; font-size: 15px; }

        p { margin: 10px 0; }
        a { color: #2563eb; }

        blockquote {
            margin: 14px 0;
            padding: 10px 14px;
            border-left: 4px solid var(--accent);
            background: var(--accent-soft);
            color: #7c2d12;
        }

        ul, ol { margin: 8px 0 12px 24px; padding: 0; }
        li { margin: 4px 0; }

        code {
            padding: 1px 5px;
            border-radius: 4px;
            background: #eef2f7;
            color: #111827;
            font-family: "SFMono-Regular", Consolas, "Liberation Mono", monospace;
            font-size: .92em;
        }

        pre {
            overflow: auto;
            padding: 14px;
            border: 1px solid var(--line);
            border-radius: 6px;
            background: #0f172a;
            color: #e2e8f0;
        }

        pre code {
            padding: 0;
            background: transparent;
            color: inherit;
        }

        .table-wrap {
            overflow-x: auto;
            margin: 14px 0 20px;
            border: 1px solid var(--line);
            border-radius: 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }

        th, td {
            padding: 8px 10px;
            border-bottom: 1px solid var(--line);
            border-right: 1px solid var(--line);
            vertical-align: top;
            text-align: left;
        }

        th {
            background: #f1f5f9;
            color: #111827;
            font-weight: 700;
        }

        tr:nth-child(even) td { background: #fafafa; }
        tr:last-child td { border-bottom: 0; }
        th:last-child, td:last-child { border-right: 0; }

        @media (max-width: 980px) {
            .page-shell { grid-template-columns: 1fr; padding: 12px; }
            .toc { position: static; max-height: none; }
            main { padding: 22px 18px; }
        }

        @media print {
            @page { margin: 10mm; }
            body { background: #fff; color: #000; font-size: 10.5px; }
            .page-shell { display: block; max-width: none; padding: 0; }
            .toc { display: none; }
            main { padding: 0; border: 0; box-shadow: none; }
            .doc-meta { border: 1px solid #ccc; background: #fff; color: #333; }
            h1 { font-size: 20px; }
            h2 { font-size: 15px; margin-top: 18px; padding-top: 12px; }
            h3 { font-size: 13px; margin-top: 14px; }
            h4 { font-size: 11px; }
            table { font-size: 8.5px; page-break-inside: auto; }
            tr { page-break-inside: avoid; page-break-after: auto; }
            th, td { padding: 4px 5px; }
            a { color: #000; text-decoration: none; }
            pre, blockquote { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="page-shell">
        <nav class="toc" aria-label="Indice do roteiro">
            <p class="toc-title">Indice</p>
            {$toc}
        </nav>
        <main>
            <div class="doc-meta">
                <span><strong>Fonte:</strong> docs/test/2026-05-25_roteiro-homologacao-funcionalidades.md</span>
                <span><strong>Gerado em:</strong> {$generatedAt}</span>
                <span><strong>Uso:</strong> QA manual, homologacao e impressao/PDF</span>
            </div>
            {$content}
        </main>
    </div>
</body>
</html>
HTML;

file_put_contents($target, $document);
echo "HTML gerado em {$target}\n";
