<?php

declare(strict_types=1);

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Página não encontrada - SindG</title>
    <style>
        :root {
            color-scheme: light dark;
            --brand: #f97316;
            --text: #182433;
            --muted: #667382;
            --bg: #f6f8fb;
            --panel: #ffffff;
            --border: #dbe2ea;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --text: #eef2f7;
                --muted: #a8b3c1;
                --bg: #111827;
                --panel: #172033;
                --border: #2b3648;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            font-family: Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
        }

        main {
            width: min(520px, 100%);
            padding: 32px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--panel);
            box-shadow: 0 18px 48px rgba(249, 115, 22, 0.12);
            text-align: center;
        }

        .code {
            display: inline-flex;
            min-width: 86px;
            height: 52px;
            align-items: center;
            justify-content: center;
            margin-bottom: 16px;
            border-radius: 8px;
            background: rgba(249, 115, 22, 0.12);
            color: var(--brand);
            font-size: 28px;
            font-weight: 700;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 24px;
        }

        p {
            margin: 0 0 24px;
            color: var(--muted);
            line-height: 1.5;
        }

        a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 0 16px;
            border-radius: 6px;
            background: var(--brand);
            color: #ffffff;
            text-decoration: none;
            font-weight: 700;
        }
    </style>
</head>
<body>
<main>
    <div class="code">404</div>
    <h1>Página não encontrada</h1>
    <p>O endereço informado não existe ou não está disponível neste ambiente.</p>
    <a href="/login/">Ir para o SindG</a>
</main>
</body>
</html>
