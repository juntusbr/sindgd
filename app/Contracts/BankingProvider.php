<?php

declare(strict_types=1);

namespace App\Contracts;

interface BankingProvider
{
    public function layout(): string;

    /**
     * @param array<string, mixed> $account
     */
    public function validateRemittanceAccount(array $account): void;

    /**
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $items
     */
    public function buildRemittance(array $account, array $items, int $batchNumber, string $generatedAt): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseReturn(string $content): array;

    /**
     * @param array<string, mixed> $account
     */
    public function validateInstructionAccount(array $account): void;

    /**
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $items
     */
    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string;

    // --- API methods (15F+) ---

    public function supportsApiRegistration(): bool;

    /**
     * Register a single boleto directly with the bank API.
     * Returns bank identifiers and, when available, Bolepix fields.
     *
     * @param array<string, mixed> $account
     * @param array<string, mixed> $boleto  Must include: protocol, due_date, amount_original, cnpj, razao_social
     * @return array<string, mixed>
     */
    public function registerBoleto(array $account, array $boleto): array;

    /**
     * Cancel a boleto by nosso_numero via API.
     *
     * @param array<string, mixed> $account
     */
    public function cancelBoleto(array $account, string $nossoNumero): void;

    /**
     * Query the bank for the current status of a boleto.
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    public function queryBoletoStatus(array $account, string $nossoNumero): array;

    /**
     * Normalize a raw bank API status response to a local status string.
     * Returns 'paid', 'cancelled', 'open', or 'unknown'.
     *
     * @param array<string, mixed> $bankResponse
     */
    public function parseBoletoStatus(array $bankResponse): string;

    /**
     * Test OAuth2 connectivity for this provider.
     * Throws BankingApiException on failure.
     * CNAB providers throw \BadMethodCallException (not applicable).
     */
    public function testConnection(): void;

    /**
     * Alter the due date of a registered boleto via bank API.
     * CNAB providers throw \BadMethodCallException (not applicable).
     *
     * @param array<string, mixed> $account
     * @param string $newDueDate ISO 8601 (YYYY-MM-DD)
     */
    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void;
}
