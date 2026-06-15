<?php

/**
 * Auditoria local de mascaramento em bank_api_logs.
 *
 * Uso:
 *   php tasks/audit_bank_api_logs.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$cfg = require BASE_PATH . '/config/database.php';
$pdo = new PDO(
    "mysql:host={$cfg['host']};dbname={$cfg['database']};charset={$cfg['charset']}",
    $cfg['username'],
    $cfg['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$rows = $pdo->query(
    'SELECT id, provider, operation, request_payload, response_payload, error_message, created_at
     FROM bank_api_logs
     ORDER BY id DESC
     LIMIT 500'
)->fetchAll(PDO::FETCH_ASSOC);

$findings = [];
$secretPatterns = [
    'client_secret',
    'access_token',
    'Authorization',
    'Bearer ',
    'Basic ',
];

function scanValue(mixed $value, string $path, array &$findings, array $row, array $secretPatterns): void
{
    if (is_array($value)) {
        foreach ($value as $key => $child) {
            scanValue($child, $path . '.' . (string) $key, $findings, $row, $secretPatterns);
        }
        return;
    }

    if ($value === null || is_bool($value)) {
        return;
    }

    $string = is_scalar($value) ? (string) $value : json_encode($value);
    if ($string === false || $string === '***') {
        return;
    }

    $digits = preg_replace('/\D/', '', $string) ?? '';
    if (strlen($digits) === 11 || strlen($digits) === 14) {
        $findings[] = [
            'id' => $row['id'],
            'provider' => $row['provider'],
            'operation' => $row['operation'],
            'created_at' => $row['created_at'],
            'path' => $path,
            'issue' => 'cpf_cnpj_unmasked',
            'sample' => substr($string, 0, 24),
        ];
    }

    foreach ($secretPatterns as $pattern) {
        if (stripos($string, $pattern) !== false) {
            $findings[] = [
                'id' => $row['id'],
                'provider' => $row['provider'],
                'operation' => $row['operation'],
                'created_at' => $row['created_at'],
                'path' => $path,
                'issue' => 'secret_term',
                'sample' => $pattern,
            ];
        }
    }
}

foreach ($rows as $row) {
    foreach (['request_payload', 'response_payload'] as $column) {
        $payload = $row[$column] !== null ? json_decode((string) $row[$column], true) : null;
        if (is_array($payload)) {
            scanValue($payload, $column, $findings, $row, $secretPatterns);
            continue;
        }

        if (is_string($row[$column]) && $row[$column] !== '') {
            scanValue($row[$column], $column, $findings, $row, $secretPatterns);
        }
    }
}

echo 'Registros auditados: ' . count($rows) . PHP_EOL;
echo 'Achados: ' . count($findings) . PHP_EOL;

foreach (array_slice($findings, 0, 20) as $finding) {
    echo sprintf(
        '- #%s %s %s %s %s sample=%s' . PHP_EOL,
        $finding['id'],
        $finding['provider'],
        $finding['operation'],
        $finding['issue'],
        $finding['path'],
        $finding['sample']
    );
}

exit(count($findings) === 0 ? 0 : 2);

