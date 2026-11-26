<?php

declare(strict_types=1);

$host = (string) (getenv('DB_HOST') ?: 'localhost');
$database = (string) (getenv('DB_DATABASE') ?: '');
$username = (string) (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASSWORD');
$charset = (string) (getenv('DB_CHARSET') ?: 'utf8mb4');

if ($database === '' || $username === '' || $password === false) {
    throw new RuntimeException('Credenciais do banco de dados não configuradas (DB_DATABASE/DB_USERNAME/DB_PASSWORD em .env).');
}

return [
    'host' => $host,
    'database' => $database,
    'username' => $username,
    'password' => (string) $password,
    'charset' => $charset,
];
