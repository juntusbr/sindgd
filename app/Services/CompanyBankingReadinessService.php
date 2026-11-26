<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Cnpj;

final class CompanyBankingReadinessService
{
    public const FLAG_BANK_BOLETO_INVALID = 'bank_boleto_invalid';
    public const FLAG_BANK_BOLETO_CNPJ_INVALID = 'bank_boleto_cnpj_invalid';
    public const FLAG_BANK_BOLETO_ZIP_INVALID = 'bank_boleto_zip_invalid';
    public const FLAG_BANK_BOLETO_ADDRESS_INCOMPLETE = 'bank_boleto_address_incomplete';

    /** @return list<string> */
    public static function bankingFlagCodes(): array
    {
        return [
            self::FLAG_BANK_BOLETO_INVALID,
            self::FLAG_BANK_BOLETO_CNPJ_INVALID,
            self::FLAG_BANK_BOLETO_ZIP_INVALID,
            self::FLAG_BANK_BOLETO_ADDRESS_INCOMPLETE,
        ];
    }

    /**
     * @param array<string, mixed> $company
     * @return list<array{code:string, label:string, field:string}>
     */
    public function validateSicoobBoletoPayer(array $company): array
    {
        $issues = [];

        if (!Cnpj::validate((string) ($company['cnpj'] ?? ''))) {
            $issues[] = [
                'code' => 'cnpj_invalid',
                'label' => 'CNPJ invalido para registro bancario',
                'field' => 'cnpj',
            ];
        }

        if (trim((string) ($company['razao_social'] ?? '')) === '') {
            $issues[] = [
                'code' => 'name_missing',
                'label' => 'Razao social obrigatoria',
                'field' => 'razao_social',
            ];
        }

        $address = trim(trim((string) ($company['address'] ?? '')) . ' ' . trim((string) ($company['number'] ?? '')));
        if ($address === '') {
            $issues[] = [
                'code' => 'address_missing',
                'label' => 'Endereco obrigatorio',
                'field' => 'address',
            ];
        }

        if (trim((string) ($company['district'] ?? '')) === '') {
            $issues[] = [
                'code' => 'district_missing',
                'label' => 'Bairro obrigatorio',
                'field' => 'district',
            ];
        }

        $zip = preg_replace('/\D/', '', (string) ($company['zip_code'] ?? '')) ?? '';
        if (strlen($zip) !== 8) {
            $issues[] = [
                'code' => 'zip_invalid',
                'label' => 'CEP deve conter 8 digitos',
                'field' => 'zip_code',
            ];
        }

        $cityName = trim((string) ($company['city_name'] ?? ''));
        $cityId = (int) ($company['city_id'] ?? 0);
        if ($cityName === '' && $cityId <= 0) {
            $issues[] = [
                'code' => 'city_missing',
                'label' => 'Cidade obrigatoria',
                'field' => 'city_id',
            ];
        }

        $uf = strtoupper(trim((string) ($company['city_uf'] ?? ($company['uf'] ?? ''))));
        if ($uf !== '' && !preg_match('/^[A-Z]{2}$/', $uf)) {
            $issues[] = [
                'code' => 'uf_invalid',
                'label' => 'UF invalida',
                'field' => 'city_uf',
            ];
        }

        return $issues;
    }

    /**
     * @param list<array{code:string, label:string, field:string}> $issues
     * @return list<string>
     */
    public function flagsForIssues(array $issues): array
    {
        if ($issues === []) {
            return [];
        }

        $flags = [self::FLAG_BANK_BOLETO_INVALID];
        foreach ($issues as $issue) {
            $code = (string) ($issue['code'] ?? '');
            if ($code === 'cnpj_invalid') {
                $flags[] = self::FLAG_BANK_BOLETO_CNPJ_INVALID;
            } elseif ($code === 'zip_invalid') {
                $flags[] = self::FLAG_BANK_BOLETO_ZIP_INVALID;
            } elseif (in_array($code, ['name_missing', 'address_missing', 'district_missing', 'city_missing', 'uf_invalid'], true)) {
                $flags[] = self::FLAG_BANK_BOLETO_ADDRESS_INCOMPLETE;
            }
        }

        return array_values(array_unique($flags));
    }

    /**
     * @param array<string, mixed> $company
     * @return array{company_id:int,razao_social:string,cnpj:string,issues:list<array{code:string,label:string,field:string}>}
     */
    public function invalidSummary(array $company): array
    {
        return [
            'company_id' => (int) ($company['id'] ?? 0),
            'razao_social' => (string) ($company['razao_social'] ?? ''),
            'cnpj' => (string) ($company['cnpj'] ?? ''),
            'issues' => $this->validateSicoobBoletoPayer($company),
        ];
    }

    /** @param list<array{code:string,label:string,field:string}> $issues */
    public function issueText(array $issues): string
    {
        return implode('; ', array_map(
            static fn (array $issue): string => (string) $issue['label'],
            $issues
        ));
    }
}
