<?php

$_SERVER['REQUEST_URI'] = '/api/integrations/certificates/accountants'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 4) . '/index.php';
