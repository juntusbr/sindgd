<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankStatementProvider;
use App\Core\Database;
use InvalidArgumentException;
use PDO;

final class StatementProviderFactory
{
    /**
     * @param array<string, mixed> $account
     */
    public static function for(array $account): BankStatementProvider
    {
        $febraban = BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? ''));
        $bankAccountId = (int) ($account['id'] ?? 0);

        if ($bankAccountId <= 0) {
            throw new InvalidArgumentException('Conta bancária inválida para extrato.');
        }

        $credentials = self::fetchCredentials($bankAccountId);
        if ($credentials === null) {
            throw new InvalidArgumentException('Conta sem credenciais API configuradas para extrato.');
        }

        return match ($febraban) {
            BankProviderRegistry::FEBRABAN_BB => new BBStatementProvider($credentials),
            BankProviderRegistry::FEBRABAN_SICOOB => new SicoobStatementProvider($credentials),
            default => throw new InvalidArgumentException("Extrato bancário não disponível para FEBRABAN {$febraban}."),
        };
    }

    /** @return array<string, mixed>|null */
    private static function fetchCredentials(int $bankAccountId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM bank_api_credentials WHERE bank_account_id = :id LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
