<?php
/**
 * Script para registrar boletos pendentes na API do Sicoob.
 * 
 * Uso:
 *   php tasks/register_pending_api_boletos.php --tenant 13 --limit 1
 *   php tasks/register_pending_api_boletos.php --tenant 13 --batch 39
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $_parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if ($_parsed !== false) {
        foreach ($_parsed as $_k => $_v) {
            if (getenv($_k) === false) {
                putenv("{$_k}={$_v}");
                $_ENV[$_k] = $_v;
                $_SERVER[$_k] = $_v;
            }
        }
    }
}

use App\Core\Database;
use App\Services\BoletoBankRegistrationService;

$tenantId = 13;
$limit = null;
$batch = null;

// Argument parsing
for ($i = 1; $i < count($argv); $i++) {
    if ($argv[$i] === '--tenant' && isset($argv[$i+1])) {
        $tenantId = (int) $argv[++$i];
    } elseif ($argv[$i] === '--limit' && isset($argv[$i+1])) {
        $limit = (int) $argv[++$i];
    } elseif ($argv[$i] === '--batch' && isset($argv[$i+1])) {
        $batch = (int) $argv[++$i];
    }
}

$pdo = Database::getInstance()->getConnection();

// Buscar boletos pendentes
$query = "SELECT b.*, c.cnpj, c.razao_social, c.address, c.district, c.zip_code, c.city_id, ci.name as city_name, ci.uf as city_uf, c.email_1 as email
          FROM boletos b 
          JOIN companies c ON c.id = b.company_id
          LEFT JOIN cities ci ON ci.id = c.city_id
          WHERE b.tenant_id = $tenantId 
            AND b.status = 'open' 
            AND (b.nosso_numero IS NULL OR b.nosso_numero = '') 
            AND (b.bank_registration_method IS NULL OR b.bank_registration_method = '')";

if ($batch) {
    $query .= " AND b.billing_batch_id = $batch";
}

$query .= " ORDER BY b.id ASC";

if ($limit) {
    $query .= " LIMIT $limit";
}

$stmt = $pdo->query($query);
$boletos = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$boletos) {
    echo "Nenhum boleto pendente de registro encontrado.\n";
    exit(0);
}

echo "Encontrados " . count($boletos) . " boletos pendentes. Iniciando registro...\n";

// Agrupar por conta e tipo para enviar em lote para o service
$grouped = [];
foreach ($boletos as $b) {
    $acc = $b['bank_account_id'];
    $type = $b['contribution_type_id'];
    $grouped[$acc][$type][] = $b;
}

$service = new BoletoBankRegistrationService();
$totalRegistered = 0;
$totalErrors = 0;

foreach ($grouped as $accId => $types) {
    foreach ($types as $typeId => $ids) {
        // Enviar boletos em chunks para respeitar rate limits (se necessário, o service faz isso)
        // A API Sicoob suporta array de boletos
        echo "Registrando " . count($ids) . " boletos para a conta $accId e tipo $typeId...\n";
        
        try {
            // O serviço registerGeneratedBoletos atualiza os boletos no banco.
            $result = $service->registerGeneratedBoletos($tenantId, (int) $accId, (int) $typeId, $ids);
            
            echo "Resultado do registro:\n";
            echo "- Registrados com sucesso: " . $result['api_registered'] . "\n";
            echo "- Erros: " . count($result['api_errors']) . "\n";
            
            $totalRegistered += $result['api_registered'];
            $totalErrors += count($result['api_errors']);
            
            if (!empty($result['api_errors'])) {
                echo "Alguns erros ocorreram:\n";
                foreach (array_slice($result['api_errors'], 0, 5) as $err) {
                    echo "  Boleto {$err['boleto_id']}: {$err['message']}\n";
                }
                if (count($result['api_errors']) > 5) {
                    echo "  ... e mais " . (count($result['api_errors']) - 5) . " erros.\n";
                }
            }
        } catch (Exception $e) {
            echo "Falha crítica ao registrar boletos da conta $accId: " . $e->getMessage() . "\n";
        }
        
        // Pequena pausa entre lotes para não estourar rate limit
        sleep(1);
    }
}

echo "\nProcesso concluido.\n";
echo "Sucesso: $totalRegistered | Erros: $totalErrors\n";
