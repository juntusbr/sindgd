<?php

$_SERVER['REQUEST_URI'] = '/api/integrations/certificates/accountants/changes'
    . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');

require dirname(__DIR__, 5) . '/index.php';
