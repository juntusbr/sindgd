<?php

/**
 * Resume integration_api_logs (chamadas técnicas da integração de
 * certificados — companies/changes, accountants/changes, repis/eligibility
 * etc.) em entradas consolidadas na trilha de auditoria visível ao tenant
 * (audit_logs). No máximo 2 linhas por (tenant, endpoint, dia): uma para
 * atividade normal (status 200), outra para erros (qualquer outro status)
 * — a mesma linha do dia é atualizada por cima a cada execução, em vez de
 * inserir uma linha nova por chamada. Sem isso, um cron rodando a cada
 * poucos minutos ou várias sincronizações manuais no mesmo dia inundariam
 * a auditoria do tenant com centenas de linhas idênticas.
 *
 * Sem estado incremental de propósito: relê integration_api_logs de hoje
 * inteiro a cada execução e recalcula os totais — mais simples que manter
 * um cursor, autocorretivo se uma execução for perdida, e o volume de
 * linhas de hoje é pequeno o bastante pra isso ser barato.
 *
 * Requer o usuário "sistema" da migration 129 (audit_logs.user_id é
 * NOT NULL — não existe hoje um ator sem sessão humana nessa tabela).
 *
 * Uso: php tasks/sindg_integration_access_summary.php
 * Cron sugerido (a cada 15 min, alinhado ao consumidor da Direção 2):
 *   0,15,30,45 * * * * php /hdd1/apache-www/shzdev/sindG/tasks/sindg_integration_access_summary.php >> /var/log/sindg_integration_access_summary.log 2>&1
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute: composer install\n");
    exit(1);
}
require $autoload;
require BASE_PATH . '/app/Core/Database.php';

// Mesmo carregamento de .env que public/index.php faz — scripts de tasks/
// rodam fora do vhost/FPM (sem as env vars herdadas de lá), então precisam
// carregar por conta própria. Não sobrescreve o que já estiver definido.
$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $_parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if (is_array($_parsed)) {
        foreach ($_parsed as $_k => $_v) {
            if (getenv($_k) === false) {
                putenv("{$_k}={$_v}");
            }
        }
    }
}

use App\Core\Database;
use App\Security\DataMasker;

const SISTEMA_USER_EMAIL = 'integracao-sistema@sindg.internal';

function sindgResolverEntidade(string $endpoint): string
{
    if (str_contains($endpoint, 'accountants')) {
        return 'accountants';
    }
    if (str_contains($endpoint, 'companies')) {
        return 'companies';
    }
    if (str_contains($endpoint, 'repis')) {
        return 'repis_eligibility';
    }
    return 'integration_api_logs';
}

$pdo = Database::getInstance()->getConnection();

$sistemaUserId = (int) $pdo->query(
    'SELECT id FROM users WHERE email = ' . $pdo->quote(SISTEMA_USER_EMAIL) . ' LIMIT 1'
)->fetchColumn();

if ($sistemaUserId <= 0) {
    fwrite(STDERR, 'Usuário sistema (' . SISTEMA_USER_EMAIL . ") não encontrado — rode a migration 129 primeiro.\n");
    exit(1);
}

$grupos = $pdo->query(
    "SELECT tenant_id, endpoint,
            (status_code = 200) AS sucesso,
            COUNT(*) AS total,
            MIN(created_at) AS primeira,
            MAX(created_at) AS ultima,
            SUM(response_count) AS total_itens
     FROM integration_api_logs
     WHERE integration = 'certificates'
       AND tenant_id IS NOT NULL
       AND created_at >= CURDATE()
     GROUP BY tenant_id, endpoint, sucesso"
)->fetchAll(PDO::FETCH_ASSOC);

$processados = 0;

foreach ($grupos as $grupo) {
    $tenantId = (int) $grupo['tenant_id'];
    $endpoint = (string) $grupo['endpoint'];
    $sucesso = (bool) $grupo['sucesso'];
    $action = $sucesso ? 'SYNC_CONSULTA' : 'SYNC_ERRO';
    $entityType = sindgResolverEntidade($endpoint);

    $valores = [
        'endpoint' => $endpoint,
        'total_requisicoes' => (int) $grupo['total'],
        'primeira_consulta_em' => $grupo['primeira'],
        'ultima_consulta_em' => $grupo['ultima'],
    ];

    if ($sucesso) {
        $valores['total_itens_retornados'] = (int) $grupo['total_itens'];
    } else {
        $stmtErro = $pdo->prepare(
            "SELECT status_code FROM integration_api_logs
             WHERE integration = 'certificates' AND tenant_id = :tenant_id AND endpoint = :endpoint
               AND status_code <> 200 AND created_at >= CURDATE()
             ORDER BY created_at DESC LIMIT 1"
        );
        $stmtErro->execute(['tenant_id' => $tenantId, 'endpoint' => $endpoint]);
        $valores['ultimo_status_code'] = (int) $stmtErro->fetchColumn();
    }

    // entity_type é a categoria ampla (companies/accountants/...), não a
    // chave de consolidação — dois endpoints diferentes (ex.: /companies e
    // /companies/changes) podem cair no mesmo entity_type e não podem
    // dividir a mesma linha, senão um sobrescreve o total do outro. Como
    // endpoint só existe dentro do JSON (não é coluna própria), busca as
    // candidatas do dia e compara em PHP.
    $candidatas = $pdo->prepare(
        'SELECT id, new_values FROM audit_logs
         WHERE tenant_id = :tenant_id AND user_id = :user_id AND action = :action
           AND entity_type = :entity_type AND DATE(created_at) = CURDATE()'
    );
    $candidatas->execute([
        'tenant_id' => $tenantId,
        'user_id' => $sistemaUserId,
        'action' => $action,
        'entity_type' => $entityType,
    ]);
    $existenteId = null;
    foreach ($candidatas->fetchAll(PDO::FETCH_ASSOC) as $candidata) {
        $decodificado = json_decode((string) $candidata['new_values'], true);
        if (is_array($decodificado) && ($decodificado['endpoint'] ?? null) === $endpoint) {
            $existenteId = $candidata['id'];
            break;
        }
    }

    $novoValoresJson = json_encode(
        DataMasker::maskArray($valores, true),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($existenteId) {
        $pdo->prepare('UPDATE audit_logs SET new_values = :new_values WHERE id = :id')
            ->execute(['new_values' => $novoValoresJson, 'id' => (int) $existenteId]);
    } else {
        $pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, NULL, :action, :entity_type, NULL, NULL, :new_values)'
        )->execute([
            'tenant_id' => $tenantId,
            'user_id' => $sistemaUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'new_values' => $novoValoresJson,
        ]);
    }

    $processados++;
}

echo "Resumo de integração: {$processados} grupo(s) atualizados/criados em " . date('Y-m-d H:i:s') . "\n";
