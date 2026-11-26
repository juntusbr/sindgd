<?php

$_SERVER['REQUEST_URI'] = '/admin/shz/api/security/antibot'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 5) . '/index.php';
