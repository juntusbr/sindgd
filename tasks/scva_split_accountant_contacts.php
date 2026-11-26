<?php

declare(strict_types=1);

// Uso: php tasks/scva_split_accountant_contacts.php --tenant-id=13 [--apply]
// Para cada escritório migrado do legado SCVA, separa email_2/email_3 (hoje só
// campos alternativos no registro do accountant) em contatos adicionais próprios
// em accountant_contacts, sem nome (legado não tem nome para esses e-mails),
// mantendo o contato principal (nome do responsável + e-mail principal) como está.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Core\Database;

$options = getopt('', ['tenant-id:', 'apply']);
$tenantId = (int) ($options['tenant-id'] ?? 0);
$apply = isset($options['apply']);

if ($tenantId <= 0) {
    fwrite(STDERR, "Informe --tenant-id=N\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();

$accountants = $pdo->prepare(
    'SELECT id, external_code, name, responsible_name, email, email_2, email_3, phone
     FROM accountants
     WHERE tenant_id = :tenant_id AND (email_2 IS NOT NULL AND email_2 != "" OR email_3 IS NOT NULL AND email_3 != "")'
);
$accountants->execute(['tenant_id' => $tenantId]);
$rows = $accountants->fetchAll(PDO::FETCH_ASSOC);

echo "Escritórios com email_2/email_3 a desdobrar em contatos: " . count($rows) . "\n";

$insertStmt = $pdo->prepare(
    'INSERT INTO accountant_contacts (tenant_id, accountant_id, name, email, phone, role, is_primary, status)
     VALUES (:tenant_id, :accountant_id, :name, :email, :phone, :role, :is_primary, 1)'
);

$created = 0;
foreach ($rows as $row) {
    $accountantId = (int) $row['id'];

    // Garante exatamente 1 contato primário existente (criado pelo import); não duplica.
    $primaryCheck = $pdo->prepare('SELECT id FROM accountant_contacts WHERE tenant_id = :t AND accountant_id = :a AND is_primary = 1 LIMIT 1');
    $primaryCheck->execute(['t' => $tenantId, 'a' => $accountantId]);
    $hasPrimary = $primaryCheck->fetchColumn() !== false;

    $extraContacts = [];
    if (trim((string) $row['email_2']) !== '') {
        $extraContacts[] = trim((string) $row['email_2']);
    }
    if (trim((string) $row['email_3']) !== '') {
        $extraContacts[] = trim((string) $row['email_3']);
    }

    foreach ($extraContacts as $email) {
        // Evita duplicar se o script for rodado de novo.
        $existsStmt = $pdo->prepare('SELECT id FROM accountant_contacts WHERE tenant_id = :t AND accountant_id = :a AND email = :email LIMIT 1');
        $existsStmt->execute(['t' => $tenantId, 'a' => $accountantId, 'email' => $email]);
        if ($existsStmt->fetchColumn() !== false) {
            continue;
        }

        if ($apply) {
            $insertStmt->execute([
                'tenant_id' => $tenantId,
                'accountant_id' => $accountantId,
                'name' => null,
                'email' => $email,
                'phone' => null,
                'role' => null,
                'is_primary' => 0,
            ]);
        }
        $created++;
    }

    if (!$hasPrimary) {
        echo "  AVISO: accountant id={$accountantId} (código legado {$row['external_code']}) não tinha contato primário.\n";
    }
}

echo ($apply ? "Criados" : "Seriam criados") . ": {$created} contatos adicionais.\n";
if (!$apply) {
    echo "Dry-run — rode com --apply para gravar.\n";
}
