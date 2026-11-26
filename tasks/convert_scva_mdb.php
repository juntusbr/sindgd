<?php

declare(strict_types=1);

// Uso: php tasks/convert_scva_mdb.php --step=cidades
// Lê os CSVs brutos exportados do SCVA.mdb (storage/imports/scva/raw/*.csv, via mdb-export)
// e gera os CSVs no layout que CsvImportController espera (storage/imports/scva/*.csv).
// Cada --step é independente e documentado no plano de migração.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Support\Cnpj;

$rawDir = $basePath . '/storage/imports/scva/raw';
$outDir = $basePath . '/storage/imports/scva';

$options = getopt('', ['step:']);
$step = (string) ($options['step'] ?? '');

function readCsv(string $path): array
{
    $rows = [];
    $fh = fopen($path, 'r');
    if ($fh === false) {
        fwrite(STDERR, "Não foi possível abrir {$path}\n");
        exit(1);
    }
    $header = fgetcsv($fh);
    while (($row = fgetcsv($fh)) !== false) {
        if ($row === [null] || $row === false) {
            continue;
        }
        $rows[] = array_combine($header, array_pad($row, count($header), null));
    }
    fclose($fh);
    return $rows;
}

function writeCsv(string $path, array $header, array $rows): void
{
    $fh = fopen($path, 'w');
    fputcsv($fh, $header);
    foreach ($rows as $row) {
        fputcsv($fh, $row);
    }
    fclose($fh);
}

/** @return array<string, string> código de cidade legado => UF resolvida */
function buildCityUfMap(string $rawDir): array
{
    $counts = [];
    foreach (['CONTRIBUINTES.csv', 'ESCRITORIOS.csv'] as $file) {
        foreach (readCsv($rawDir . '/' . $file) as $row) {
            $city = trim((string) ($row['CIDADE'] ?? ''));
            $uf = strtoupper(trim((string) ($row['UF'] ?? '')));
            if ($city === '' || !preg_match('/^[A-Z]{2}$/', $uf)) {
                continue;
            }
            $counts[$city][$uf] = ($counts[$city][$uf] ?? 0) + 1;
        }
    }

    $resolved = [];
    foreach ($counts as $city => $ufCounts) {
        arsort($ufCounts);
        $resolved[$city] = array_key_first($ufCounts);
    }

    return $resolved;
}

if ($step === 'cidades') {
    $cityUfMap = buildCityUfMap($rawDir);
    $cidades = readCsv($rawDir . '/CIDADES.csv');

    $rows = [];
    $defaulted = [];
    foreach ($cidades as $row) {
        $code = trim((string) $row['CODIGO']);
        $name = trim((string) $row['NOME']);
        $uf = $cityUfMap[$code] ?? null;
        if ($uf === null) {
            $uf = 'SP';
            $defaulted[] = "{$code} - {$name}";
        }
        $rows[] = [$name, $uf, '', 1];
    }

    writeCsv($outDir . '/cidades.csv', ['Cidade', 'UF', 'IBGE', 'Status'], $rows);

    echo "Gerado: storage/imports/scva/cidades.csv (" . count($rows) . " linhas)\n";
    echo "Cidades sem UF nos dados de origem (default SP aplicado, " . count($defaulted) . "):\n";
    foreach ($defaulted as $d) {
        echo "  - {$d}\n";
    }
    exit(0);
}

function parseLegacyDate(string $value): string
{
    // Formato legado: "MM/DD/YY HH:MM:SS" (ex.: "12/15/10 00:00:00")
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $datePart = explode(' ', $value)[0];
    [$month, $day, $year] = array_pad(explode('/', $datePart), 3, '');
    if ($month === '' || $day === '' || $year === '') {
        return '';
    }
    $fullYear = strlen($year) === 2 ? '20' . $year : $year;
    return sprintf('%04d-%02d-%02d', (int) $fullYear, (int) $month, (int) $day);
}

if ($step === 'cct') {
    $rows = [];

    // Contribuição Sindical — progressive, faixas por ano (tabela SINDICAL).
    foreach (readCsv($rawDir . '/SINDICAL.csv') as $row) {
        $year = trim((string) $row['ANO']);
        $aliquotPercent = (float) str_replace(',', '.', (string) $row['ALIQUOTA']);
        $rows[] = [
            'Contribuição Sindical',
            $year,
            1,
            '', // Porte — progressiva não segmenta por porte
            (string) $row['VLRMIN'],
            (string) $row['VLRMAX'],
            (string) ($aliquotPercent / 100), // legado guarda pontos percentuais; SindG guarda fração
            (string) $row['VLRPARCELA'],
            '',
            '',
            '',
            '',
            (string) $row['DESCRICAO'],
            1,
        ];
    }

    // Contribuição Patronal — fixed_by_size, um valor fixo por porte e ano (tabela ASSISTENCIAL).
    // VLR{PORTE}2 (segunda via/atualizado) e PREFMUN são pulados nesta migração (decisão registrada no plano).
    $sizeColumns = ['ME' => 'VLRME', 'EPP' => 'VLREPP', 'DEMAIS' => 'VLRDEMAIS', 'MEI' => 'VLRMEI'];
    foreach (readCsv($rawDir . '/ASSISTENCIAL.csv') as $row) {
        $year = trim((string) $row['ANO']);
        $decisionDate = parseLegacyDate((string) ($row['DTDECISAO'] ?? ''));
        $dueDate = parseLegacyDate((string) ($row['DTVENCIMENTO'] ?? ''));
        foreach ($sizeColumns as $acronym => $column) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value === '' || $value === '0') {
                continue;
            }
            $rows[] = [
                'Contribuição Patronal',
                $year,
                1,
                $acronym,
                0,
                '',
                0,
                $value,
                '',
                '',
                $decisionDate,
                $dueDate,
                (string) $row['DESCRICAO'],
                1,
            ];
        }
    }

    writeCsv($outDir . '/cct_tabelas.csv', [
        'Tipo de Contribuição', 'Exercício', 'Versão', 'Porte', 'Faixa Inicial', 'Faixa Final',
        'Alíquota %', 'Parcela Adicional', 'Valor Mínimo', 'Valor Máximo',
        'Data Decisão', 'Vencimento Padrão', 'Descrição Impressa', 'Status',
    ], $rows);

    echo "Gerado: storage/imports/scva/cct_tabelas.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

if ($step === 'escritorios') {
    $cityNames = [];
    foreach (readCsv($rawDir . '/CIDADES.csv') as $row) {
        $cityNames[trim((string) $row['CODIGO'])] = trim((string) $row['NOME']);
    }

    $rows = [];
    foreach (readCsv($rawDir . '/ESCRITORIOS.csv') as $row) {
        $cityCode = trim((string) ($row['CIDADE'] ?? ''));
        $cityName = $cityNames[$cityCode] ?? '';
        $status = strtoupper(trim((string) ($row['CKATIVO'] ?? ''))) === 'S' ? 1 : 0;

        $rows[] = [
            trim((string) $row['CODIGO']),
            trim((string) $row['NOME']),
            trim((string) ($row['FANTASIA'] ?? '')),
            '', // Documento — não existe no legado
            '', // CRC
            '', // Status CRC
            trim((string) ($row['RESP'] ?? '')),
            trim((string) ($row['RESPONSAVELRH'] ?? '')),
            trim((string) ($row['CEP'] ?? '')),
            trim((string) ($row['ENDERECO'] ?? '')),
            '', // Número — não existe no legado
            trim((string) ($row['BAIRRO'] ?? '')),
            '', // Complemento — não existe no legado
            $cityName,
            strtoupper(trim((string) ($row['UF'] ?? ''))),
            $status,
            trim((string) ($row['EMAIL'] ?? '')),
            trim((string) ($row['EMAIL2'] ?? '')),
            trim((string) ($row['EMAIL3'] ?? '')),
            trim((string) ($row['FONE'] ?? '')),
            trim((string) ($row['FAX'] ?? '')),
            '', // Contato Principal
            '', // Cargo Contato
            trim((string) ($row['OBS'] ?? '')),
        ];
    }

    writeCsv($outDir . '/escritorios_completo.csv', [
        'Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável',
        'Responsável RH', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento',
        'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax',
        'Contato Principal', 'Cargo Contato', 'Observações',
    ], $rows);

    echo "Gerado: storage/imports/scva/escritorios_completo.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

function onlyDigits(string $value): string
{
    return preg_replace('/\D/', '', $value) ?? '';
}

if ($step === 'companies_dataset') {
    $activitiesNames = [];
    foreach (readCsv($rawDir . '/ATIVIDADES.csv') as $row) {
        $activitiesNames[trim((string) $row['CODIGO'])] = trim((string) $row['NOME']);
    }

    $active = [];
    foreach (readCsv($rawDir . '/CONTRIBUINTES.csv') as $row) {
        if (strtoupper(trim((string) ($row['ATIVO'] ?? ''))) === 'S') {
            $active[] = $row;
        }
    }

    // Agrupa por CNPJ normalizado (ignora vazios/zerados, tratados separadamente).
    $groups = [];
    $zeroOrEmpty = [];
    foreach ($active as $row) {
        $digits = onlyDigits((string) ($row['CGC'] ?? ''));
        if ($digits === '' || $digits === str_repeat('0', strlen($digits))) {
            $zeroOrEmpty[] = $row;
            continue;
        }
        $groups[$digits][] = $row;
    }

    $records = [];

    foreach ($groups as $cnpj => $rowsForCnpj) {
        if (count($rowsForCnpj) === 1) {
            $records[] = buildCompanyRecord($rowsForCnpj[0], (string) $cnpj, false, null, $activitiesNames);
            continue;
        }

        // Múltiplos registros com o mesmo CNPJ: o de CADASTRADO mais recente fica com o CNPJ real;
        // os demais recebem CNPJ placeholder + nota explícita (decisão do usuário: não descartar nenhum).
        usort($rowsForCnpj, static function (array $a, array $b): int {
            return strtotime((string) $a['CADASTRADO']) <=> strtotime((string) $b['CADASTRADO']);
        });
        $newest = array_pop($rowsForCnpj);
        $records[] = buildCompanyRecord($newest, (string) $cnpj, false, null, $activitiesNames);

        foreach ($rowsForCnpj as $older) {
            $placeholder = '99' . str_pad(trim((string) $older['CODIGO']), 12, '0', STR_PAD_LEFT);
            $note = "ATENÇÃO: CNPJ real é {$cnpj} (formatado), duplicado do código legado {$newest['CODIGO']} ({$newest['NOME']}), que manteve o cadastro com o CNPJ real. Revisar e mesclar/corrigir manualmente.";
            $records[] = buildCompanyRecord($older, $placeholder, true, $note, $activitiesNames);
        }
    }

    foreach ($zeroOrEmpty as $row) {
        $placeholder = '99' . str_pad(trim((string) $row['CODIGO']), 12, '0', STR_PAD_LEFT);
        $note = 'CNPJ pendente — empresa nova, aguardando emissão pela Receita. Atualizar quando disponível.';
        $records[] = buildCompanyRecord($row, $placeholder, true, $note, $activitiesNames);
    }

    file_put_contents($outDir . '/companies_final.json', json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "Gerado: storage/imports/scva/companies_final.json (" . count($records) . " registros)\n";
    echo "  - CNPJ real: " . count(array_filter($records, static fn ($r) => !$r['is_placeholder'])) . "\n";
    echo "  - CNPJ placeholder (duplicado/zerado, flagado): " . count(array_filter($records, static fn ($r) => $r['is_placeholder'])) . "\n";
    exit(0);
}

/** @return array<string, mixed> */
function buildCompanyRecord(array $row, string $cnpj, bool $isPlaceholder, ?string $flagNote, array $activitiesNames): array
{
    return [
        'codigo' => trim((string) $row['CODIGO']),
        'nome' => trim((string) $row['NOME']),
        'cnpj' => $cnpj,
        'is_placeholder' => $isPlaceholder,
        'flag_note' => $flagNote,
        'cidade_codigo' => trim((string) ($row['CIDADE'] ?? '')),
        'escritorio_codigo' => trim((string) ($row['ESCRITORIO'] ?? '')),
        'endereco' => trim((string) ($row['ENDERECO'] ?? '')),
        'numero' => trim((string) ($row['NUMERO'] ?? '')),
        'complemento' => trim((string) ($row['COMPLEMENTO'] ?? '')),
        'bairro' => trim((string) ($row['BAIRRO'] ?? '')),
        'cep' => trim((string) ($row['CEP'] ?? '')),
        'telefone' => trim((string) ($row['TELEFONE'] ?? '')),
        'email' => trim((string) ($row['EMAIL'] ?? '')),
        'email2' => trim((string) ($row['EMAIL2'] ?? '')),
        'email3' => trim((string) ($row['EMAIL3'] ?? '')),
        'nire' => trim((string) ($row['NIRE'] ?? '')),
        'capital' => trim((string) ($row['CAPITAL'] ?? '')),
        'cadastrado' => trim((string) ($row['CADASTRADO'] ?? '')),
        'cancelado' => trim((string) ($row['CANCELADO'] ?? '')),
        'motivo' => trim((string) ($row['MOTIVO'] ?? '')),
        'maladireta' => trim((string) ($row['MALADIRETA'] ?? '')),
        'tpempresa' => trim((string) ($row['TPEMPRESA'] ?? '')),
        'porte' => trim((string) ($row['PORTE'] ?? '')),
        'ckassistencial' => trim((string) ($row['CKASSISTENCIAL'] ?? '')),
        'cksindical' => trim((string) ($row['CKSINDICAL'] ?? '')),
        'atividade_legado' => $activitiesNames[trim((string) ($row['ATIVIDADE'] ?? ''))] ?? '',
    ];
}

function formatCnaeCode(string $raw): string
{
    $digits = preg_replace('/\D/', '', $raw) ?? '';
    $digits = str_pad($digits, 7, '0', STR_PAD_LEFT);
    return substr($digits, 0, 2) . '.' . substr($digits, 2, 2) . '-' . substr($digits, 4, 1) . '-' . substr($digits, 5, 2);
}

if ($step === 'cnaes') {
    $cache = json_decode(file_get_contents($outDir . '/cnae_cache.json'), true) ?: [];
    $distinct = [];
    foreach ($cache as $entry) {
        if (isset($entry['cnae_fiscal'])) {
            $distinct[$entry['cnae_fiscal']] = $entry['cnae_fiscal_descricao'];
        }
    }

    $rows = [];
    foreach ($distinct as $code => $description) {
        $rows[] = [formatCnaeCode((string) $code), $description, 1];
    }

    writeCsv($outDir . '/cnaes.csv', ['CNAE', 'Descrição', 'Status'], $rows);
    echo "Gerado: storage/imports/scva/cnaes.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

/** @param array<int, array<string, mixed>> $companies @return array<int, array<int, mixed>> */
function buildContribuintesRows(array $companies, string $rawDir, string $outDir, int $statusValue): array
{
    $cnaeCache = json_decode(file_get_contents($outDir . '/cnae_cache.json'), true) ?: [];

    $cityNames = [];
    foreach (readCsv($rawDir . '/CIDADES.csv') as $row) {
        $cityNames[trim((string) $row['CODIGO'])] = trim((string) $row['NOME']);
    }
    $cityUfMap = buildCityUfMap($rawDir);

    $accountantExternalCodes = [];
    foreach (readCsv($rawDir . '/ESCRITORIOS.csv') as $row) {
        $accountantExternalCodes[trim((string) $row['CODIGO'])] = trim((string) $row['CODIGO']);
    }

    $regimeNames = ['0' => 'Indefinido', '1' => 'Normal', '2' => 'Simples Nacional'];
    $sizeAcronyms = ['0' => 'INDEF', '1' => 'ME', '2' => 'EPP', '3' => 'MEI', '4' => 'DEMAIS'];

    $rows = [];
    foreach ($companies as $company) {
        $cityCode = $company['cidade_codigo'];
        $cityName = $cityNames[$cityCode] ?? '';
        $cityUf = $cityUfMap[$cityCode] ?? 'SP';

        $accountantCode = $company['escritorio_codigo'];
        $accountantCodeOut = isset($accountantExternalCodes[$accountantCode]) ? $accountantCode : '';

        $cnaeEntry = $cnaeCache[$company['cnpj']] ?? null;
        $cnaeCode = isset($cnaeEntry['cnae_fiscal']) ? formatCnaeCode((string) $cnaeEntry['cnae_fiscal']) : '';

        $regimeName = $regimeNames[$company['tpempresa']] ?? '';
        $sizeAcronym = $sizeAcronyms[$company['porte']] ?? '';

        $notes = trim((string) $company['flag_note']);

        $rows[] = [
            $company['codigo'],
            $company['nome'],
            '', // Fantasia — não existe no legado
            $company['cnpj'],
            '', // Inscrição Estadual — não existe no legado de contribuintes
            $company['nire'],
            $company['telefone'],
            $company['email'],
            $company['email2'],
            $company['email3'],
            $company['cep'],
            $company['endereco'],
            $company['numero'],
            $company['bairro'],
            $company['complemento'],
            $cityName,
            $cityUf,
            $cnaeCode,
            $regimeName,
            $sizeAcronym,
            $accountantCodeOut,
            parseLegacyDate($company['cadastrado']) ?: '',
            $company['capital'],
            0, // REPIS — não inferido do legado nesta migração
            strtoupper($company['maladireta']) === 'S' ? 1 : 0,
            0, // Certificado bloqueado
            $notes,
            '', // Tipos de contribuição — tratado no passo de vínculos
            $statusValue,
        ];
    }

    return $rows;
}

const CONTRIBUINTES_COMPLETO_HEADER = [
    'Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone',
    'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro',
    'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório',
    'Data Cadastro', 'Capital Social', 'REPIS', 'Mala Direta', 'Certificado Bloqueado',
    'Observações', 'Tipos de Contribuição', 'Status',
];

if ($step === 'contribuintes') {
    $companies = json_decode(file_get_contents($outDir . '/companies_final.json'), true);
    $rows = buildContribuintesRows($companies, $rawDir, $outDir, 1);

    writeCsv($outDir . '/contribuintes_completo.csv', CONTRIBUINTES_COMPLETO_HEADER, $rows);

    echo "Gerado: storage/imports/scva/contribuintes_completo.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

if ($step === 'inactive_companies_dataset') {
    $activeCompanies = json_decode(file_get_contents($outDir . '/companies_final.json'), true);
    $activeRealCnpjs = [];
    foreach ($activeCompanies as $company) {
        if (!$company['is_placeholder']) {
            $activeRealCnpjs[$company['cnpj']] = $company['codigo'];
        }
    }

    $activitiesNames = [];
    foreach (readCsv($rawDir . '/ATIVIDADES.csv') as $row) {
        $activitiesNames[trim((string) $row['CODIGO'])] = trim((string) $row['NOME']);
    }

    $inactiveRows = [];
    foreach (readCsv($rawDir . '/CONTRIBUINTES.csv') as $row) {
        if (strtoupper(trim((string) ($row['ATIVO'] ?? ''))) !== 'S') {
            $inactiveRows[] = $row;
        }
    }

    $groups = [];
    $zeroOrEmpty = [];
    foreach ($inactiveRows as $row) {
        $digits = onlyDigits((string) ($row['CGC'] ?? ''));
        if ($digits === '' || $digits === str_repeat('0', strlen($digits))) {
            $zeroOrEmpty[] = $row;
            continue;
        }
        $groups[$digits][] = $row;
    }

    $fieldsToCompare = ['NOME', 'ENDERECO', 'NUMERO', 'COMPLEMENTO', 'BAIRRO', 'CIDADE', 'CEP', 'UF', 'TELEFONE', 'EMAIL', 'ESCRITORIO', 'NIRE', 'CAPITAL', 'TPEMPRESA', 'PORTE'];
    $rowSignature = static function (array $row) use ($fieldsToCompare): string {
        $parts = [];
        foreach ($fieldsToCompare as $field) {
            $parts[] = mb_strtoupper(trim((string) ($row[$field] ?? '')));
        }
        return implode('|', $parts);
    };

    $records = [];
    $skippedIdentical = 0;

    foreach ($groups as $cnpj => $rowsForCnpj) {
        $cnpj = (string) $cnpj;
        // Caso 1: CNPJ já pertence a um contribuinte ATIVO já migrado — nunca usa o CNPJ real,
        // todas as linhas inativas desse CNPJ recebem placeholder (protege o cadastro ativo).
        if (isset($activeRealCnpjs[$cnpj])) {
            $activeCodigo = $activeRealCnpjs[$cnpj];
            foreach ($rowsForCnpj as $row) {
                $placeholder = '98' . str_pad(trim((string) $row['CODIGO']), 12, '0', STR_PAD_LEFT);
                $note = "ATENÇÃO (migração legado): este é um registro INATIVO histórico cujo CNPJ real ({$cnpj}) já pertence a um contribuinte ATIVO já migrado (código legado {$activeCodigo}). Mantido como cadastro inativo/histórico separado, sem tocar no contribuinte ativo. Não mesclar automaticamente.";
                $records[] = buildCompanyRecord($row, $placeholder, true, $note, $activitiesNames);
            }
            continue;
        }

        if (count($rowsForCnpj) === 1) {
            $records[] = buildCompanyRecord($rowsForCnpj[0], $cnpj, false, null, $activitiesNames);
            continue;
        }

        // Caso 2: duplicado só entre inativos. Se 100% idêntico em todos os campos relevantes,
        // mantém só 1 (decisão do usuário: não criar cópia flagada de algo realmente redundante).
        $signatures = array_unique(array_map($rowSignature, $rowsForCnpj));
        if (count($signatures) === 1) {
            $records[] = buildCompanyRecord($rowsForCnpj[0], $cnpj, false, null, $activitiesNames);
            $skippedIdentical += count($rowsForCnpj) - 1;
            continue;
        }

        // Diferente em algum campo: mais recente (CADASTRADO) fica com o CNPJ real;
        // os demais recebem placeholder + nota (distinguindo mesmo endereço vs endereço diferente).
        usort($rowsForCnpj, static function (array $a, array $b): int {
            return strtotime((string) $a['CADASTRADO']) <=> strtotime((string) $b['CADASTRADO']);
        });
        $newest = array_pop($rowsForCnpj);
        $records[] = buildCompanyRecord($newest, $cnpj, false, null, $activitiesNames);

        $newestCep = trim((string) ($newest['CEP'] ?? ''));
        foreach ($rowsForCnpj as $older) {
            $placeholder = '99' . str_pad(trim((string) $older['CODIGO']), 12, '0', STR_PAD_LEFT);
            $sameAddress = $newestCep !== '' && $newestCep === trim((string) ($older['CEP'] ?? ''));
            $note = $sameAddress
                ? "Aviso (migração legado): CNPJ real é {$cnpj} (formatado), duplicado do código legado {$newest['CODIGO']} ({$newest['NOME']}) — mesmo endereço, provável reabertura/reestruturação da mesma empresa, ambos hoje inativos."
                : "ATENÇÃO (migração legado): CNPJ real é {$cnpj} (formatado), duplicado do código legado {$newest['CODIGO']} ({$newest['NOME']}) — endereço DIFERENTE, possível erro de digitação no legado, não confirmado que seja a mesma empresa. Revisar manualmente.";
            $records[] = buildCompanyRecord($older, $placeholder, true, $note, $activitiesNames);
        }
    }

    foreach ($zeroOrEmpty as $row) {
        $placeholder = '97' . str_pad(trim((string) $row['CODIGO']), 12, '0', STR_PAD_LEFT);
        $note = 'CNPJ ausente/zerado no legado (contribuinte inativo/histórico). Sem dado suficiente para identificar a empresa real.';
        $records[] = buildCompanyRecord($row, $placeholder, true, $note, $activitiesNames);
    }

    file_put_contents($outDir . '/companies_inactive_final.json', json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "Gerado: storage/imports/scva/companies_inactive_final.json (" . count($records) . " registros)\n";
    echo "  - CNPJ real: " . count(array_filter($records, static fn ($r) => !$r['is_placeholder'])) . "\n";
    echo "  - CNPJ placeholder (flagado): " . count(array_filter($records, static fn ($r) => $r['is_placeholder'])) . "\n";
    echo "  - Duplicados 100% idênticos descartados (sem placeholder): {$skippedIdentical}\n";
    exit(0);
}

if ($step === 'contribuintes_inactive') {
    $companies = json_decode(file_get_contents($outDir . '/companies_inactive_final.json'), true);
    $rows = buildContribuintesRows($companies, $rawDir, $outDir, 0);

    writeCsv($outDir . '/contribuintes_inactive_completo.csv', CONTRIBUINTES_COMPLETO_HEADER, $rows);

    echo "Gerado: storage/imports/scva/contribuintes_inactive_completo.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

if ($step === 'vinculos_inactive') {
    $companies = json_decode(file_get_contents($outDir . '/companies_inactive_final.json'), true);

    $rows = [];
    foreach ($companies as $company) {
        if (strtoupper(trim((string) $company['ckassistencial'])) === 'S') {
            $rows[] = [$company['cnpj'], $company['nome'], 'Contribuição Patronal', 1];
        }
        if (strtoupper(trim((string) $company['cksindical'])) === 'S') {
            $rows[] = [$company['cnpj'], $company['nome'], 'Contribuição Sindical', 1];
        }
    }

    writeCsv($outDir . '/vinculos_contribuicao_inactive.csv', ['CNPJ', 'Contribuinte', 'Tipo de Contribuição', 'Status'], $rows);
    echo "Gerado: storage/imports/scva/vinculos_contribuicao_inactive.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

if ($step === 'vinculos') {
    $companies = json_decode(file_get_contents($outDir . '/companies_final.json'), true);

    $rows = [];
    foreach ($companies as $company) {
        if (strtoupper(trim((string) $company['ckassistencial'])) === 'S') {
            $rows[] = [$company['cnpj'], $company['nome'], 'Contribuição Patronal', 1];
        }
        if (strtoupper(trim((string) $company['cksindical'])) === 'S') {
            $rows[] = [$company['cnpj'], $company['nome'], 'Contribuição Sindical', 1];
        }
    }

    writeCsv($outDir . '/vinculos_contribuicao.csv', ['CNPJ', 'Contribuinte', 'Tipo de Contribuição', 'Status'], $rows);
    echo "Gerado: storage/imports/scva/vinculos_contribuicao.csv (" . count($rows) . " linhas)\n";
    exit(0);
}

fwrite(STDERR, "Step desconhecido ou não informado: '{$step}'. Use --step=cidades|cct|escritorios|companies_dataset|cnaes|contribuintes|vinculos|inactive_companies_dataset|contribuintes_inactive|vinculos_inactive\n");
exit(1);
