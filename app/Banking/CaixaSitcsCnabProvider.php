<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Services\CnabCaixaSitcs240ReturnService;
use App\Services\CnabCaixaSitcs240Service;

final class CaixaSitcsCnabProvider implements BankingProvider
{
    private CnabCaixaSitcs240Service $remittanceService;
    private CnabCaixaSitcs240ReturnService $returnService;

    public function __construct()
    {
        $this->remittanceService = new CnabCaixaSitcs240Service();
        $this->returnService = new CnabCaixaSitcs240ReturnService();
    }

    public function layout(): string
    {
        return CnabCaixaSitcs240Service::LAYOUT;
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
        throw new \BadMethodCallException('Guias SITCS não suportam instruções CNAB nesta fase. Use novo arquivo remessa conforme orientação Caixa.');
    }

    public function buildInstruction(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        throw new \BadMethodCallException('Guias SITCS não suportam instruções CNAB nesta fase. Use novo arquivo remessa conforme orientação Caixa.');
    }

    public function supportsApiRegistration(): bool
    {
        return false;
    }

    public function registerBoleto(array $account, array $boleto): array
    {
        throw new \BadMethodCallException('Caixa SITCS é operado por arquivo CNAB240 manual, não por API.');
    }

    public function cancelBoleto(array $account, string $nossoNumero): void
    {
        throw new \BadMethodCallException('Caixa SITCS não suporta cancelamento via API nesta fase.');
    }

    public function queryBoletoStatus(array $account, string $nossoNumero): array
    {
        throw new \BadMethodCallException('Caixa SITCS não possui consulta API nesta fase. Importe o retorno D+1 do Portal da Entidade.');
    }

    public function parseBoletoStatus(array $bankResponse): string
    {
        throw new \BadMethodCallException('Caixa SITCS não possui status API nesta fase.');
    }

    public function testConnection(): void
    {
        throw new \BadMethodCallException('Caixa SITCS é transmitido manualmente pelo Conexão SITCS/Portal da Entidade; não há conexão API para testar.');
    }

    public function alterarVencimento(array $account, string $nossoNumero, string $newDueDate): void
    {
        throw new \BadMethodCallException('Caixa SITCS não suporta alteração de vencimento via API nesta fase.');
    }
}
