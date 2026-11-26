<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Services\CnabCaixa240InstructionService;
use App\Services\CnabCaixa240ReturnService;
use App\Services\CnabCaixa240Service;

final class CaixaCnabProvider implements BankingProvider
{
    private CnabCaixa240Service $remittanceService;
    private CnabCaixa240ReturnService $returnService;
    private CnabCaixa240InstructionService $instructionService;

    public function __construct()
    {
        $this->remittanceService  = new CnabCaixa240Service();
        $this->returnService      = new CnabCaixa240ReturnService();
        $this->instructionService = new CnabCaixa240InstructionService();
    }

    public function layout(): string
    {
        return CnabCaixa240Service::LAYOUT;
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
        throw new \BadMethodCallException('CaixaCnabProvider não suporta registro via API. Use remessa CNAB.');
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        throw new \BadMethodCallException('CaixaCnabProvider não suporta cancelamento via API. Use instrução CNAB.');
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        throw new \BadMethodCallException('CaixaCnabProvider não suporta consulta via API.');
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        throw new \BadMethodCallException('CaixaCnabProvider não suporta status via API.');
    }

    public function testConnection(): void
    {
        throw new \BadMethodCallException('CaixaCnabProvider não possui conexão API para testar.');
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        throw new \BadMethodCallException('CaixaCnabProvider não suporta alteração de vencimento via API. Use instrução CNAB.');
    }
}
