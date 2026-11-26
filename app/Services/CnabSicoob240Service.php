<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use InvalidArgumentException;

final class CnabSicoob240Service
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_SICOOB_CNAB240;

    /**
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $items
     */
    public function validateAccount(array $account): void
    {
        if (BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) !== BankProviderRegistry::FEBRABAN_SICOOB) {
            throw new InvalidArgumentException(sprintf(
                'A remessa desta fase aceita apenas contas %s.',
                BankProviderRegistry::cnabValidationLabel(BankProviderRegistry::FEBRABAN_SICOOB)
            ));
        }

        $required = [
            'agreement_code' => 'Convênio/código beneficiário é obrigatório.',
            'wallet_code' => 'Carteira é obrigatória.',
            'branch_code' => 'Agência é obrigatória.',
            'account_number' => 'Conta é obrigatória.',
        ];

        foreach ($required as $field => $message) {
            if (trim((string) ($account[$field] ?? '')) === '') {
                throw new InvalidArgumentException($message);
            }
        }

        if ((int) ($account['next_batch_number'] ?? 0) <= 0 || (int) ($account['next_boleto_number'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Sequenciais de remessa e boleto devem ser inteiros positivos.');
        }
    }

    /**
     * @param array<string, mixed> $account
     * @param array<int, array<string, mixed>> $items
     */
    public function build(array $account, array $items, int $batchNumber, string $generatedAt): string
    {
        $this->validateAccount($account);

        if ($items === []) {
            throw new InvalidArgumentException('Nenhum boleto elegível para remessa.');
        }

        $lines = [];
        $lines[] = $this->fileHeader($account, $batchNumber, $generatedAt);
        $lines[] = $this->batchHeader($account, $batchNumber);

        $record = 1;
        $total = 0.0;

        foreach ($items as $item) {
            $total += (float) $item['amount_original'];
            $lines[] = $this->segmentP($account, $item, ++$record);
            $lines[] = $this->segmentQ($account, $item, ++$record);
        }

        $lines[] = $this->batchTrailer(count($lines) + 1, count($items), $total);
        $lines[] = $this->fileTrailer(count($lines) + 1);

        return implode("\r\n", $lines) . "\r\n";
    }

    private function fileHeader(array $account, int $batchNumber, string $generatedAt): string
    {
        $date = date('dmY', strtotime($generatedAt));
        $time = date('His', strtotime($generatedAt));
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '0000',
            '0',
            str_repeat(' ', 9),
            '2',
            $this->num((string) ($account['tenant_document'] ?? ''), 14),
            $this->alpha((string) ($account['agreement_code'] ?? ''), 20),
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $this->num((string) ($account['account_number'] ?? ''), 12),
            $this->alpha((string) ($account['account_digit'] ?? ''), 1),
            ' ',
            $this->alpha((string) ($account['tenant_name'] ?? 'SINDICATO'), 30),
            $this->alpha(BankProviderRegistry::bankName(BankProviderRegistry::FEBRABAN_SICOOB), 30),
            str_repeat(' ', 10),
            '1',
            $date,
            $time,
            $this->num((string) $batchNumber, 6),
            '087',
            '01600',
            str_repeat(' ', 69),
        ];

        return $this->line($parts);
    }

    private function batchHeader(array $account, int $batchNumber): string
    {
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '0001',
            '1',
            'R',
            '01',
            '00',
            '030',
            str_repeat(' ', 1),
            '2',
            $this->num((string) ($account['tenant_document'] ?? ''), 15),
            $this->alpha((string) ($account['agreement_code'] ?? ''), 20),
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $this->num((string) ($account['account_number'] ?? ''), 12),
            $this->alpha((string) ($account['account_digit'] ?? ''), 1),
            ' ',
            $this->alpha((string) ($account['tenant_name'] ?? 'SINDICATO'), 30),
            $this->alpha('REMESSA SINDG ' . $batchNumber, 40),
            str_repeat(' ', 40),
            $this->num((string) $batchNumber, 8),
            date('dmY'),
            str_repeat('0', 8),
            str_repeat(' ', 33),
        ];

        return $this->line($parts);
    }

    private function segmentP(array $account, array $item, int $record): string
    {
        $amount = (int) round((float) $item['amount_original'] * 100);
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '0001',
            '3',
            $this->num((string) $record, 5),
            'P',
            ' ',
            '01',
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $this->num((string) ($account['account_number'] ?? ''), 12),
            $this->alpha((string) ($account['account_digit'] ?? ''), 1),
            ' ',
            $this->num((string) $item['nosso_numero'], 20),
            $this->num((string) ($account['wallet_code'] ?? ''), 1),
            '1',
            '1',
            '2',
            $this->alpha((string) $item['protocol'], 15),
            $this->date((string) $item['due_date']),
            $this->num((string) $amount, 15),
            str_repeat('0', 5),
            ' ',
            '01',
            date('dmY', strtotime((string) ($item['created_at'] ?? date('Y-m-d')))),
            '1',
            str_repeat('0', 8),
            str_repeat('0', 15),
            '0',
            str_repeat('0', 8),
            str_repeat('0', 15),
            str_repeat('0', 15),
            str_repeat('0', 15),
            $this->alpha((string) $item['id'], 25),
            '1',
            '0',
            '0',
            str_repeat(' ', 11),
        ];

        return $this->line($parts);
    }

    private function segmentQ(array $account, array $item, int $record): string
    {
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '0001',
            '3',
            $this->num((string) $record, 5),
            'Q',
            ' ',
            '01',
            '2',
            $this->num((string) ($item['cnpj'] ?? ''), 15),
            $this->alpha((string) ($item['razao_social'] ?? ''), 40),
            $this->alpha($this->address($item), 40),
            $this->alpha((string) ($item['district'] ?? ''), 15),
            $this->num((string) ($item['zip_code'] ?? ''), 8),
            $this->alpha((string) ($item['city_name'] ?? ''), 15),
            $this->alpha((string) ($item['city_uf'] ?? ''), 2),
            '0',
            str_repeat('0', 15),
            str_repeat(' ', 40),
            str_repeat(' ', 3),
            str_repeat(' ', 20),
            str_repeat(' ', 8),
        ];

        return $this->line($parts);
    }

    private function batchTrailer(int $record, int $totalItems, float $total): string
    {
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '0001',
            '5',
            str_repeat(' ', 9),
            $this->num((string) $record, 6),
            $this->num((string) $totalItems, 6),
            $this->num((string) round($total * 100), 17),
            str_repeat('0', 6),
            str_repeat('0', 17),
            str_repeat('0', 6),
            str_repeat('0', 17),
            str_repeat('0', 6),
            str_repeat('0', 17),
            str_repeat('0', 8),
            str_repeat(' ', 117),
        ];

        return $this->line($parts);
    }

    private function fileTrailer(int $record): string
    {
        $parts = [
            $this->num(BankProviderRegistry::FEBRABAN_SICOOB, 3),
            '9999',
            '9',
            str_repeat(' ', 9),
            $this->num('1', 6),
            $this->num((string) $record, 6),
            str_repeat('0', 6),
            str_repeat(' ', 205),
        ];

        return $this->line($parts);
    }

    private function line(array $parts): string
    {
        $line = implode('', $parts);
        return substr($line . str_repeat(' ', 240), 0, 240);
    }

    private function num(string $value, int $length): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        return substr(str_pad($digits, $length, '0', STR_PAD_LEFT), -$length);
    }

    private function alpha(string $value, int $length): string
    {
        $value = $this->clean($value);
        return substr(str_pad($value, $length, ' ', STR_PAD_RIGHT), 0, $length);
    }

    private function date(string $value): string
    {
        $timestamp = strtotime($value);
        return $timestamp !== false ? date('dmY', $timestamp) : str_repeat('0', 8);
    }

    private function address(array $item): string
    {
        return trim(implode(' ', array_filter([
            (string) ($item['address'] ?? ''),
            (string) ($item['number'] ?? ''),
            (string) ($item['complement'] ?? ''),
        ])));
    }

    private function clean(string $value): string
    {
        $value = strtoupper(trim($value));
        $converted = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $value = $converted !== false ? $converted : $value;
        $value = preg_replace('/[^A-Z0-9 .,\-\/]/', ' ', $value) ?? '';
        return preg_replace('/\s+/', ' ', $value) ?? '';
    }
}
