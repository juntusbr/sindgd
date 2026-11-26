<?php

declare(strict_types=1);

$title = $title ?? 'SindG';
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title) ?></title>
</head>
<body>
<?php require VIEW_PATH . '/' . $view; ?>
</body>
</html>
