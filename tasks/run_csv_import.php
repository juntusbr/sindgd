<?php

declare(strict_types=1);

// Uso: php tasks/run_csv_import.php --type=cidades --file=storage/imports/scva/cidades.csv --tenant-id=13 [--apply]
// Roda o fluxo real de CsvImportController::preview()/apply() via CLI, simulando uma sessão
// de modo suporte (super_admin impersonando o tenant), sem precisar de senha/login real.
// Sem --apply: só mostra o resumo do preview (criar/atualizar/rejeitar/avisos).

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Controllers\CsvImportController;

$options = getopt('', ['type:', 'file:', 'tenant-id:', 'apply', 'inactivate-absent']);
$type = (string) ($options['type'] ?? '');
$file = (string) ($options['file'] ?? '');
$tenantId = (int) ($options['tenant-id'] ?? 0);
$apply = isset($options['apply']);
$inactivateAbsent = isset($options['inactivate-absent']);

if ($type === '' || $file === '' || $tenantId <= 0) {
    fwrite(STDERR, "Uso: php tasks/run_csv_import.php --type=<tipo> --file=<csv> --tenant-id=<id> [--apply]\n");
    exit(1);
}

if (!is_file($file)) {
    fwrite(STDERR, "Arquivo não encontrado: {$file}\n");
    exit(1);
}

session_start();
$_SESSION['user'] = [
    'id' => 1,
    'role' => 'super_admin',
    'tenant_id' => $tenantId,
    'features' => [],
];
$_SESSION['is_impersonating'] = true;

$_POST['type'] = $type;
$_POST['encoding'] = 'UTF-8';
$_FILES['file'] = [
    'name' => basename($file),
    'type' => 'text/csv',
    'tmp_name' => $file,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($file),
];

// CsvImportController::preview() valida tmp_name via is_uploaded_file implicitamente?
// Não — ele só usa file_get_contents($_FILES['file']['tmp_name']), então funciona com qualquer path legível.

ob_start();
$controller = new CsvImportController();
$controller->preview();
$json = ob_get_clean();
$payload = json_decode($json, true);

if (!is_array($payload) || !($payload['success'] ?? false)) {
    fwrite(STDERR, "Preview falhou: " . ($payload['message'] ?? $json) . "\n");
    exit(1);
}

$summary = $payload['data']['summary'];
$token = $payload['data']['token'];
echo "Preview ({$type}): {$summary['to_create']} criar, {$summary['to_update']} atualizar, {$summary['rejected']} rejeitados, {$summary['warnings']} avisos.\n";

if (($summary['rejected'] ?? 0) > 0) {
    echo "Linhas rejeitadas:\n";
    foreach ($payload['data']['rows'] as $row) {
        if (($row['errors'] ?? []) !== []) {
            echo "  linha {$row['_line']}: " . implode('; ', $row['errors']) . "\n";
        }
    }
}

if (!$apply) {
    echo "\nDry-run (sem --apply). Token gerado: {$token} (válido por tempo limitado). Nenhuma gravação feita.\n";
    exit(0);
}

// apply() lê php://input — em CLI isso lê de STDIN real, então rodamos um subprocesso
// separado e alimentamos o corpo JSON via pipe (evita simular/sobrescrever stream wrappers).
$rawApplyBody = json_encode(['token' => $token, 'inactivate_absent' => $inactivateAbsent]);

$applyScript = __DIR__ . '/_csv_import_apply_worker.php';
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$process = proc_open(
    ['php', $applyScript, (string) $tenantId],
    $descriptors,
    $pipes
);

fwrite($pipes[0], $rawApplyBody);
fclose($pipes[0]);
$json2 = stream_get_contents($pipes[1]);
$err2 = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($process);

if (trim($err2) !== '') {
    fwrite(STDERR, "STDERR do apply: {$err2}\n");
}

$payload2 = json_decode($json2, true);
if (!is_array($payload2)) {
    fwrite(STDERR, "Apply retornou resposta inesperada: {$json2}\n");
    exit(1);
}

echo "\nApply: " . ($payload2['message'] ?? '') . "\n";
print_r($payload2['data'] ?? []);
