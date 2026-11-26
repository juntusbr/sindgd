<?php

declare(strict_types=1);

namespace App\Contracts;

interface BankStatementProvider
{
    public function layout(): string;

    /**
     * Consulta e normaliza extrato bancário.
     *
     * @param array<string, mixed> $account
     * @return array{
     *     balances: array<string, float|null>,
     *     entries: array<int, array<string, mixed>>,
     *     raw?: array<string, mixed>
     * }
     */
    public function fetchStatement(array $account, string $dateFrom, string $dateTo): array;
}

