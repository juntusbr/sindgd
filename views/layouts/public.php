<?php

declare(strict_types=1);

$title = $title ?? 'SindG-SHZ';
$view = $view ?? '';
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> - SindG-SHZ</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/css/tabler.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        body.sindg-public-page {
            background: #f6f8fb;
        }
        .sindg-public-shell {
            max-width: 980px;
            margin: 0 auto;
        }
        .sindg-public-card {
            border: 1px solid rgba(20, 32, 48, .08);
            border-radius: 10px;
            box-shadow: 0 18px 45px rgba(31, 41, 55, .08);
        }
        .sindg-public-logo {
            max-width: 220px;
            max-height: 72px;
            object-fit: contain;
        }
        .sindg-public-section + .sindg-public-section {
            border-top: 1px solid rgba(20, 32, 48, .08);
        }
    </style>
</head>
<body class="sindg-public-page">
    <?php require VIEW_PATH . '/' . $view; ?>
    <script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0-beta20/dist/js/tabler.min.js"></script>
    <script src="/assets/js/table_pager.js"></script>
</body>
</html>
