<?php

declare(strict_types=1);

// Uso: php tasks/generate_openapi.php
// Gera docs/api/openapi.yaml e docs/api/openapi.json a partir das anotações #[OA\...] nos controllers.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

echo "Escaneando app/ ...\n";
$openapi = (new \OpenApi\Generator())->generate(new \ArrayIterator([$basePath . '/app']));

$outDir = $basePath . '/docs/api';
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

file_put_contents($outDir . '/openapi.yaml', $openapi->toYaml());
file_put_contents($outDir . '/openapi.json', $openapi->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo "Gerado: docs/api/openapi.yaml\n";
echo "Gerado: docs/api/openapi.json\n";
