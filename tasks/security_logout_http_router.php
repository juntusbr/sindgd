<?php

declare(strict_types=1);

// Simula a terminação HTTPS no servidor CLI usado somente pelo teste de logout.
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';

require dirname(__DIR__) . '/public/index.php';
