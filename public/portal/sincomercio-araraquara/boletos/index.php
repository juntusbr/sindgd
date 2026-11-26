<?php

$_SERVER['REQUEST_URI'] = '/portal/sincomercio-araraquara/boletos'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 3) . '/index.php';
