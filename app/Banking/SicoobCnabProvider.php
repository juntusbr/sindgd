<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Services\CnabSicoob240InstructionService;
use App\Services\CnabSicoob240ReturnService;
use App\Services\CnabSicoob240Service;

final class SicoobCnabProvider implements BankingProvider
{
    private CnabSicoob240Service $remittanceService;
    private CnabSicoob240ReturnService $returnService;
    private CnabSicoob240InstructionService $instructionService;

    public function __construct()
    {
        $this->remittanceService  = new CnabSicoob240Service();
        $this->returnService      = new CnabSicoob240ReturnService();
        $this->instructionService = new CnabSicoob240InstructionService();
    }

    public function layout(): string
    {
        return CnabSicoob240Service::LAYOUT;
    }

    public function validateRemittanceAccount(array $account): void
    {
        $this->remittanceService->validateAccount($account);
    }

    public function buildRemittance(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        return $this->remittanceService->build($account, $items, $batchNumber, $generatedAt);
    }

    public function parseReturn(string $content): array
    {
        return $this->returnService->parse($content);
    }

    public function validateInstructionAccount(array $account): void
    {
        $this->instructionService->validateAccount($account);
    }

    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        return $this->instructionService->build($account, $items, $batchNumber, $generatedAt);
    }

    public function supportsApiRegistration(): bool
    {
        return false;
    }

    public function registerBoleto(array $account, array $boleto): array
    {
        throw new \BadMethodCallException('SicoobCnabProvider não suporta registro via API. Use remessa CNAB.');
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        throw new \BadMethodCallException('SicoobCnabProvider não suporta cancelamento via API. Use instrução CNAB.');
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        throw new \BadMethodCallException('SicoobCnabProvider não suporta consulta via API.');
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        throw new \BadMethodCallException('SicoobCnabProvider não suporta status via API.');
    }

    public function testConnection(): void
    {
        throw new \BadMethodCallException('SicoobCnabProvider não possui conexão API para testar.');
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        throw new \BadMethodCallException('SicoobCnabProvider não suporta alteração de vencimento via API. Use instrução CNAB.');
    }
}
