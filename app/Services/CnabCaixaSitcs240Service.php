<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use InvalidArgumentException;

final class CnabCaixaSitcs240Service
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_CAIXA_SITCS_CNAB240;

    /** @param array<string, mixed> $account */
    public function validateAccount(array $account): void
    {
        if (BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) !== BankProviderRegistry::FEBRABAN_CAIXA) {
            throw new InvalidArgumentException(sprintf(
                'Guias SITCS aceitam apenas contas %s.',
                BankProviderRegistry::cnabValidationLabel(BankProviderRegistry::FEBRABAN_CAIXA)
            ));
        }

        if ((int) ($account['caixa_sitcs_enabled'] ?? 0) !== 1) {
            throw new InvalidArgumentException('Conta Caixa sem Guias SITCS habilitado.');
        }

        $required = [
            'agreement_code' => 'Convênio/código beneficiário Caixa SITCS é obrigatório.',
            'branch_code' => 'Agência Caixa é obrigatória.',
            'caixa_sitcs_entity_type' => 'Tipo de entidade sindical SITCS é obrigatório.',
            'caixa_sitcs_union_code_5' => 'Código sindical SITCS de 5 dígitos é obrigatório.',
            'caixa_sitcs_union_digit' => 'Dígito do código sindical SITCS é obrigatório.',
        ];

        foreach ($required as $field => $message) {
            if (trim((string) ($account[$field] ?? '')) === '') {
                throw new InvalidArgumentException($message);
            }
        }

        if (!preg_match('/^\d{7}$/', preg_replace('/\D+/', '', (string) ($account['agreement_code'] ?? '')) ?? '')) {
            throw new InvalidArgumentException('Convênio/código beneficiário Caixa SITCS deve conter exatamente 7 dígitos.');
        }

        if (!preg_match('/^[1-5]$/', (string) ($account['caixa_sitcs_entity_type'] ?? ''))) {
            throw new InvalidArgumentException('Tipo de entidade sindical SITCS deve ser 1 a 5.');
        }

        if (!preg_match('/^\d{5}$/', (string) ($account['caixa_sitcs_union_code_5'] ?? ''))) {
            throw new InvalidArgumentException('Código sindical SITCS deve conter exatamente 5 dígitos.');
        }

        if (!preg_match('/^\d$/', (string) ($account['caixa_sitcs_union_digit'] ?? ''))) {
            throw new InvalidArgumentException('Dígito do código sindical SITCS deve conter exatamente 1 dígito.');
        }

        $paymentType = (string) ($account['caixa_sitcs_payment_type'] ?? 'fixed');
        if (!in_array($paymentType, ['fixed', 'any', 'range'], true)) {
            throw new InvalidArgumentException('Tipo de pagamento divergente SITCS inválido.');
        }

        if ($paymentType === 'range') {
            $min = (float) ($account['caixa_sitcs_min_amount'] ?? 0);
            $max = (float) ($account['caixa_sitcs_max_amount'] ?? 0);
            if ($min <= 0 || $max <= 0 || $max < $min) {
                throw new InvalidArgumentException('Para SITCS com range, informe valores mínimo e máximo válidos.');
            }
        }

        if ((int) ($account['next_batch_number'] ?? 0) <= 0 || (int) ($account['next_boleto_number'] ?? 0) <= 0) {
            throw new InvalidArgumentException('Sequenciais de remessa e guia devem ser inteiros positivos.');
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
            throw new InvalidArgumentException('Nenhuma guia elegível para remessa SITCS.');
        }

        $lines = [
            $this->fileHeader($account, $batchNumber, $generatedAt),
        ];

        $lotNumber = 0;

        foreach ($items as $item) {
            $lotNumber++;
            $record = 0;
            $total = (float) ($item['amount_original'] ?? 0);

            $lines[] = $this->batchHeader($account, $batchNumber, $generatedAt, $lotNumber);
            $lines[] = $this->segmentP($account, $item, ++$record, $lotNumber);
            $lines[] = $this->segmentQ($account, $item, ++$record, $lotNumber);

            if ($this->requiresSegmentY53($account)) {
                $lines[] = $this->segmentY53($account, ++$record, $lotNumber);
            }

            $lines[] = $this->batchTrailer($record + 2, 1, $total, $lotNumber);
        }

        $lines[] = $this->fileTrailer(count($lines) + 1, $lotNumber);

        return implode("\r\n", $lines) . "\r\n";
    }

    /** @param array<string, mixed> $account */
    private function fileHeader(array $account, int $batchNumber, string $generatedAt): string
    {
        $agreementCode = $this->sitcsAgreementCode($account);
        $entityExclusiveCode = $this->entityExclusiveCode($account);

        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            '0000',
            '0',
            str_repeat(' ', 9),
            '2',
            $this->num((string) ($account['tenant_document'] ?? ''), 14),
            $this->num('0', 20),
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $agreementCode,
            $entityExclusiveCode,
            '0',
            $this->alpha((string) ($account['tenant_name'] ?? 'SINDICATO'), 30),
            $this->alpha(BankProviderRegistry::bankName(BankProviderRegistry::FEBRABAN_CAIXA), 30),
            str_repeat(' ', 10),
            '1',
            date('dmY', strtotime($generatedAt)),
            date('His', strtotime($generatedAt)),
            $this->num((string) $batchNumber, 6),
            '101',
            '00000',
            $this->num((string) ($account['caixa_sitcs_entity_type'] ?? ''), 1),
            $this->num((string) ($account['caixa_sitcs_union_code_5'] ?? ''), 5),
            $this->alpha($this->remittanceEnvironmentLiteral($account), 20),
            str_repeat(' ', 4),
            str_repeat(' ', 38),
        ]);
    }

    /** @param array<string, mixed> $account */
    private function batchHeader(array $account, int $batchNumber, string $generatedAt, int $lotNumber): string
    {
        $agreementCode = $this->sitcsAgreementCode($account);
        $entityExclusiveCode = $this->entityExclusiveCode($account);

        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            $this->num((string) $lotNumber, 4),
            '1',
            'R',
            '01',
            '00',
            '060',
            ' ',
            '2',
            $this->num((string) ($account['tenant_document'] ?? ''), 14),
            $agreementCode,
            $this->numRight($entityExclusiveCode, 15),
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $agreementCode,
            $this->num((string) ($account['caixa_sitcs_entity_type'] ?? ''), 1),
            $this->num((string) ($account['caixa_sitcs_union_code_5'] ?? ''), 5),
            '00',
            $this->alpha((string) ($account['tenant_name'] ?? 'SINDICATO'), 30),
            str_repeat(' ', 40),
            str_repeat(' ', 40),
            $this->num((string) $batchNumber, 12),
            date('dmY', strtotime($generatedAt)),
            str_repeat('0', 8),
            str_repeat(' ', 27),
        ]);
    }

    /**
     * Segmento P: usa campos CNAB de titulo/guia e registra o nosso numero interno.
     *
     * @param array<string, mixed> $account
     * @param array<string, mixed> $item
     */
    private function segmentP(array $account, array $item, int $record, int $lotNumber): string
    {
        $amount = (int) round((float) ($item['amount_original'] ?? 0) * 100);
        $documentNumber = $this->competenceDocument($item);
        $agreementCode = $this->sitcsAgreementCode($account);
        $entityExclusiveCode = $this->entityExclusiveCode($account);

        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            $this->num((string) $lotNumber, 4),
            '3',
            $this->num((string) $record, 5),
            'P',
            ' ',
            '01',
            $this->num((string) ($account['branch_code'] ?? ''), 5),
            $this->alpha((string) ($account['branch_digit'] ?? ''), 1),
            $agreementCode,
            $entityExclusiveCode,                                                                   // 31-37: Uso Exclusivo CAIXA
            str_repeat('0', 3),                                                                     // 38-40: Uso Exclusivo CAIXA
            '00',                                                                                    // 41-42: inclusao SITCS sem NN atribuido
            str_repeat('0', 15),                                                                     // 43-57: Nosso Numero zerado na inclusao
            '1',                                                                                     // 58: Codigo da Carteira
            '1',                                                                                     // 59: Forma de Cadastramento
            '2',                                                                                     // 60: Tipo de Documento = '2' Escritural
            '2',                                                                                     // 61: Emissao do Boleto C009 (cliente emite)
            '0',                                                                                     // 62: Entrega do Boleto C010 (postagem pelo beneficiario)
            $this->alpha($documentNumber, 11),                                                       // 63-73: Numero do Documento (0000MM/AAAA)
            str_repeat(' ', 4),                                                                      // 74-77: Uso Exclusivo CAIXA
            $this->date((string) ($item['due_date'] ?? '')),                                         // 78-85: Data de Vencimento
            $this->num((string) $amount, 15),                                                        // 86-100: Valor do Titulo
            str_repeat('0', 5),                                                                      // 101-105: Agencia Cobradora
            '0',                                                                                     // 106: DV Agencia Cobradora
            '99',                                                                                    // 107-108: Especie de Titulo
            'A',                                                                                     // 109: Aceite conforme critica SITCS C016
            date('dmY', strtotime((string) ($item['created_at'] ?? date('Y-m-d')))),                 // 110-117: Data de Emissao
            '3',                                                                                     // 118: Cod Juros Mora (3=Isento)
            str_repeat('0', 8),                                                                      // 119-126: Data Juros Mora
            str_repeat('0', 15),                                                                     // 127-141: Juros Mora Valor
            '0',                                                                                     // 142: Cod Desconto 1 (0=Sem Desconto)
            str_repeat('0', 8),                                                                      // 143-150: Data Desconto 1
            str_repeat('0', 15),                                                                     // 151-165: Desconto 1 Valor
            str_repeat('0', 15),                                                                     // 166-180: IOF
            str_repeat('0', 15),                                                                     // 181-195: Abatimento
            $this->alpha($this->companyTitleIdentifier($item), 25),                                  // 196-220: identificador unico da guia na empresa
            '3',                                                                                     // 221: Codigo para Protesto (3=Nao Protestar)
            '00',                                                                                    // 222-223: Prazo Protesto
            '1',                                                                                     // 224: Codigo Baixa (1=Baixar)
            $this->requiresSegmentY53($account) ? '001' : '090',                                     // 225-227: 01 parcial/range, 90 valor fixo
            '09',                                                                                    // 228-229: Codigo da Moeda
            str_repeat('0', 10),                                                                     // 230-239: Uso Exclusivo CAIXA
            $this->requiresSegmentY53($account) ? '2' : '1',                                        // 240: Autorizacao pgt parcial
        ]);
    }

    /**
     * Segmento Q SITCS: inclui capital social, CNAE, tipo de entidade e codigo sindical.
     *
     * @param array<string, mixed> $account
     * @param array<string, mixed> $item
     */
    private function segmentQ(array $account, array $item, int $record, int $lotNumber): string
    {
        $capital = (int) round((float) ($item['capital_social'] ?? 0) * 100);
        $cnae = $this->sitcsCnaeGroup((string) ($item['activity_code'] ?? $item['main_activity_code'] ?? ''));

        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            $this->num((string) $lotNumber, 4),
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
            $this->num((string) $capital, 13),
            $this->num((string) $capital, 13),
            $this->num('0', 9),
            $this->num('0', 13),
            $this->num('0', 9),
            $this->num($cnae, 5),
            $this->num((string) ($account['caixa_sitcs_entity_type'] ?? ''), 1),
            $this->num((string) ($account['caixa_sitcs_union_code_5'] ?? ''), 5),
            str_repeat(' ', 19),
        ]);
    }

    /** @param array<string, mixed> $account */
    private function segmentY53(array $account, int $record, int $lotNumber): string
    {
        $paymentType = (string) ($account['caixa_sitcs_payment_type'] ?? 'fixed');
        $code = $paymentType === 'range' ? '02' : '01';
        $tipoValor = $paymentType === 'range' ? '2' : '0'; // C095: '2'=range, '0'=any/fixed
        $min = $paymentType === 'range' ? (float) ($account['caixa_sitcs_min_amount'] ?? 0) : 0.0;
        $max = $paymentType === 'range' ? (float) ($account['caixa_sitcs_max_amount'] ?? 0) : 0.0;

        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),  // 1-3
            $this->num((string) $lotNumber, 4),                   // 4-7
            '3',                                                    // 8
            $this->num((string) $record, 5),                       // 9-13
            'Y',                                                    // 14
            ' ',                                                    // 15
            '01',                                                   // 16-17: movimento
            '53',                                                   // 18-19: Cod. Reg. Opcional
            $code,                                                  // 20-21: tipo pagamento C093
            '01',                                                   // 22-23: quantidades C094
            $tipoValor,                                            // 24: tipo valor maximo C095
            $this->num((string) round($max * 100), 15),            // 25-39: valor maximo C096
            $tipoValor,                                            // 40: tipo valor minimo C095
            $this->num((string) round($min * 100), 15),            // 41-55: valor minimo C097
            str_repeat(' ', 185),                                  // 56-240: brancos
        ]);
    }

    private function batchTrailer(int $record, int $totalItems, float $total, int $lotNumber): string
    {
        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            $this->num((string) $lotNumber, 4),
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
            str_repeat(' ', 148),
        ]);
    }

    private function fileTrailer(int $record, int $totalLots): string
    {
        return $this->line([
            $this->num(BankProviderRegistry::FEBRABAN_CAIXA, 3),
            '9999',
            '9',
            str_repeat(' ', 9),
            $this->num((string) $totalLots, 6),
            $this->num((string) $record, 6),
            str_repeat(' ', 211),
        ]);
    }

    /** @param array<string, mixed> $account */
    private function requiresSegmentY53(array $account): bool
    {
        return in_array((string) ($account['caixa_sitcs_payment_type'] ?? 'fixed'), ['any', 'range'], true);
    }

    /** @param array<string, mixed> $item */
    private function competenceDocument(array $item): string
    {
        $timestamp = strtotime((string) ($item['due_date'] ?? ''));
        if ($timestamp === false) {
            throw new InvalidArgumentException('Data de vencimento SITCS inválida para formar o número do documento.');
        }

        return '0000' . date('m/Y', $timestamp);
    }

    /** @param array<string, mixed> $item */
    private function companyTitleIdentifier(array $item): string
    {
        $boletoId = $this->digits((string) ($item['id'] ?? ''));
        $companyId = $this->digits((string) ($item['company_id'] ?? ''));
        $year = $this->digits((string) ($item['exercise_year'] ?? ''));

        return $this->num($boletoId, 7) . '/' . $this->num($companyId, 7) . '/' . $this->num($year, 7);
    }

    private function sitcsCnaeGroup(string $value): string
    {
        $digits = $this->digits($value);
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 5 && str_starts_with($digits, '00')) {
            return $digits;
        }

        return substr($digits, 0, min(3, strlen($digits)));
    }

    /** @param array<string, mixed> $account */
    private function remittanceEnvironmentLiteral(array $account): string
    {
        $environment = strtolower((string) ($account['caixa_sitcs_environment'] ?? 'production'));

        return in_array($environment, ['test', 'testing', 'homologation', 'homologacao'], true)
            ? 'REMESSA-TESTE'
            : 'REMESSA-PRODUCAO';
    }

    /** @param array<string, mixed> $account */
    private function sitcsAgreementCode(array $account): string
    {
        $agreement = $this->digits((string) ($account['agreement_code'] ?? ''));
        return $this->num(substr($agreement, 0, 6), 7);
    }

    /** @param array<string, mixed> $account */
    private function entityExclusiveCode(array $account): string
    {
        $unionCode = $this->digits((string) ($account['caixa_sitcs_union_code_5'] ?? ''));
        $unionDigit = $this->digits((string) ($account['caixa_sitcs_union_digit'] ?? ''));

        return $this->numRight(substr($unionCode, -4) . substr($unionDigit, 0, 1), 7);
    }

    /** @param array<int, string> $parts */
    private function line(array $parts): string
    {
        return substr(implode('', $parts) . str_repeat(' ', 240), 0, 240);
    }

    private function num(string $value, int $length): string
    {
        $digits = $this->digits($value);
        return substr(str_pad($digits, $length, '0', STR_PAD_LEFT), -$length);
    }

    private function numRight(string $value, int $length): string
    {
        $digits = $this->digits($value);
        return substr(str_pad($digits, $length, '0', STR_PAD_RIGHT), 0, $length);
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

    /** @param array<string, mixed> $item */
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

    private function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }
}
