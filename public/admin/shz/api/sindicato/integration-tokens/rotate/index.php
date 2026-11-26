<?php

$_SERVER['REQUEST_URI'] = '/admin/shz/api/sindicato/integration-tokens/rotate'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 6) . '/index.php';
