<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class BoletoPublicTokenService
{
    public function getOrCreate(int $tenantId, int $boletoId): string
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT token
             FROM boleto_public_tokens
             WHERE tenant_id = :tenant_id AND boleto_id = :boleto_id AND expires_at > NOW()
             ORDER BY created_at DESC
             LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'boleto_id' => $boletoId]);
        $existing = $stmt->fetchColumn();

        if ($existing !== false) {
            return (string) $existing;
        }

        $token = bin2hex(random_bytes(32));
        $pdo->prepare(
            'INSERT INTO boleto_public_tokens (tenant_id, boleto_id, token, expires_at)
             VALUES (:tenant_id, :boleto_id, :token, DATE_ADD(NOW(), INTERVAL 60 DAY))'
        )->execute([
            'tenant_id' => $tenantId,
            'boleto_id' => $boletoId,
            'token'     => $token,
        ]);

        return $token;
    }
}
