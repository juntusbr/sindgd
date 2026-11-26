<?php

$_SERVER['REQUEST_URI'] = '/portal/boletos'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 2) . '/index.php';
