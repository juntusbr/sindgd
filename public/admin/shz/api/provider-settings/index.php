<?php

$_SERVER['REQUEST_URI'] = '/admin/shz/api/provider-settings'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 4) . '/index.php';
