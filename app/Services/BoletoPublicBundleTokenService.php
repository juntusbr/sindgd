<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;

final class BoletoPublicBundleTokenService
{
    public const MAX_BOLETOS_PER_BUNDLE = 100;

    /**
     * @param array<int, int> $boletoIds
     */
    public function create(int $tenantId, array $boletoIds): string
    {
        $boletoIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $boletoIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($boletoIds === []) {
            throw new RuntimeException('Nenhum boleto para o link agrupado.');
        }

        if (count($boletoIds) > self::MAX_BOLETOS_PER_BUNDLE) {
            throw new RuntimeException('Pacote excede o limite de boletos por link.');
        }

        $token = bin2hex(random_bytes(32));
        $json = json_encode($boletoIds, JSON_THROW_ON_ERROR);

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO boleto_public_bundle_tokens (tenant_id, token, boleto_ids, expires_at)
             VALUES (:tenant_id, :token, :boleto_ids, DATE_ADD(NOW(), INTERVAL 60 DAY))'
        )->execute([
            'tenant_id' => $tenantId,
            'token' => $token,
            'boleto_ids' => $json,
        ]);

        return $token;
    }

    /**
     * @return array{id:int,tenant_id:int,boleto_ids:array<int,int>,access_count:int}|null
     */
    public function findValid(string $token): ?array
    {
        $token = preg_replace('/[^a-f0-9]/i', '', $token) ?? '';
        if (strlen($token) !== 64) {
            return null;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, tenant_id, boleto_ids, access_count
             FROM boleto_public_bundle_tokens
             WHERE token = :token AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $ids = json_decode((string) ($row['boleto_ids'] ?? '[]'), true);
        if (!is_array($ids)) {
            return null;
        }

        $boletoIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0
        )));

        return [
            'id' => (int) $row['id'],
            'tenant_id' => (int) $row['tenant_id'],
            'boleto_ids' => $boletoIds,
            'access_count' => (int) ($row['access_count'] ?? 0),
        ];
    }

    public function recordAccess(int $tokenId): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE boleto_public_bundle_tokens
             SET access_count = access_count + 1, last_accessed_at = NOW()
             WHERE id = :id'
        )->execute(['id' => $tokenId]);
    }
}