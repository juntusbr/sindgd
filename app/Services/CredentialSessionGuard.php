<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

final class CredentialSessionGuard
{
    public function __construct(private ?PDO $pdo = null)
    {
        $this->pdo ??= Database::getInstance()->getConnection();
    }

    /** @param array<string, mixed> $sessionUser */
    public function isCurrent(array $sessionUser): bool
    {
        $userId = (int) ($sessionUser['id'] ?? 0);
        // Sessões emitidas antes da migration equivalem à versão inicial.
        $sessionVersion = array_key_exists('credential_version', $sessionUser)
            ? (int) $sessionUser['credential_version']
            : 1;

        if ($userId <= 0 || $sessionVersion <= 0) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'SELECT credential_version FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $userId]);
        $currentVersion = $statement->fetchColumn();

        return $currentVersion !== false && (int) $currentVersion === $sessionVersion;
    }
}
