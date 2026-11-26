<?php

declare(strict_types=1);

$basePath = dirname(__DIR__, 4);
define('BASE_PATH', $basePath);

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv((string) $key . '=' . (string) $value);
            }
        }
    }
}
require $basePath . '/vendor/autoload.php';

\App\Core\Session::start();
$user = $_SESSION['user'] ?? null;
if ($user === null || ($user['role'] ?? '') !== 'super_admin') {
    header('Location: /auth/login/', true, 302);
    exit;
}

$openapi = (new \OpenApi\Generator())->generate(new \ArrayIterator([$basePath . '/app']));
$spec    = $openapi->toJson();

?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SindG API v2.0 — Documentação</title>
    <style>body { margin: 0; }</style>
</head>
<body>
    <script id="api-reference" type="application/json"><?= $spec ?></script>
    <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
</body>
</html>
