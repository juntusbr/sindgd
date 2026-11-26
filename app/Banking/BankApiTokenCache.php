<?php

declare(strict_types=1);

namespace App\Banking;

use App\Core\Database;
use App\Security\CredentialService;
use PDO;

final class BankApiTokenCache
{
    private const TOKEN_TTL_BUFFER = 60;

    public function __construct(private readonly CredentialService $credentialService)
    {
    }

    public function get(int $credentialId, string $product, string $scope): ?string
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT access_token_enc, token_expires_at
             FROM bank_api_token_cache
             WHERE credential_id = :credential_id
               AND product = :product
               AND COALESCE(scope, "") = :scope
             LIMIT 1'
        );
        $statement->execute([
            'credential_id' => $credentialId,
            'product' => $product,
            'scope' => $scope,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $expiresTs = strtotime((string) $row['token_expires_at']);
        if ($expiresTs === false || $expiresTs <= time() + self::TOKEN_TTL_BUFFER) {
            return null;
        }

        return $this->credentialService->decrypt((string) $row['access_token_enc']);
    }

    public function put(int $credentialId, string $product, string $scope, string $token, int $expiresIn): void
    {
        $expiresAt = date('Y-m-d H:i:s', time() + max(60, $expiresIn));
        $tokenEnc = $this->credentialService->encrypt($token);

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO bank_api_token_cache
                (credential_id, product, scope, access_token_enc, token_expires_at)
             VALUES
                (:credential_id, :product, :scope, :token, :expires)
             ON DUPLICATE KEY UPDATE
                access_token_enc = VALUES(access_token_enc),
                token_expires_at = VALUES(token_expires_at),
                updated_at = CURRENT_TIMESTAMP'
        )->execute([
            'credential_id' => $credentialId,
            'product' => $product,
            'scope' => $scope !== '' ? $scope : null,
            'token' => $tokenEnc,
            'expires' => $expiresAt,
        ]);
    }
}

