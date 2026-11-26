<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use App\Support\Cnpj;
use DateTimeImmutable;
use PDO;

final class BankingEligibilityService
{
    public const PROVIDER_SICOOB_API = 'sicoob_api';
    public const PROVIDER_CAIXA_SITCS = 'caixa_sitcs';

    public const FLAG_SITCS_INVALID = 'sitcs_invalid';
    public const FLAG_SITCS_CNPJ_INVALID = 'sitcs_cnpj_invalid';
    public const FLAG_SITCS_ADDRESS_INVALID = 'sitcs_address_invalid';
    public const FLAG_SITCS_CNAE_INVALID = 'sitcs_cnae_invalid';
    public const FLAG_SITCS_CAPITAL_INVALID = 'sitcs_capital_invalid';
    public const FLAG_SITCS_VALUE_INVALID = 'sitcs_value_invalid';
    public const FLAG_SITCS_DUE_DATE_INVALID = 'sitcs_due_date_invalid';

    /** @return list<string> */
    public static function sitcsFlagCodes(): array
    {
        return [
            self::FLAG_SITCS_INVALID,
            self::FLAG_SITCS_CNPJ_INVALID,
            self::FLAG_SITCS_ADDRESS_INVALID,
            self::FLAG_SITCS_CNAE_INVALID,
            self::FLAG_SITCS_CAPITAL_INVALID,
            self::FLAG_SITCS_VALUE_INVALID,
            self::FLAG_SITCS_DUE_DATE_INVALID,
        ];
    }

    /** @return list<string> */
    public static function allManagedFlagCodes(): array
    {
        return array_values(array_unique([
            ...CompanyBankingReadinessService::bankingFlagCodes(),
            ...self::sitcsFlagCodes(),
        ]));
    }

    /**
     * @param array<string, mixed> $company
     * @param array<string, mixed> $account
     * @param array<string, mixed>|null $calculation
     * @return list<array{code:string,label:string,field:string,flag:string,bank_code?:string}>
     */
    public function validate(
        string $provider,
        array $company,
        array $account = [],
        int $exerciseYear = 0,
        string $dueDate = '',
        ?array $calculation = null
    ): array {
        if ($provider === self::PROVIDER_SICOOB_API) {
            return $this->sicoobIssues($company);
        }

        if ($provider === self::PROVIDER_CAIXA_SITCS) {
            return $this->sitcsIssues($company, $account, $exerciseYear, $dueDate, $calculation);
        }

        return [];
    }

    /**
     * @param list<array<string, mixed>> $companies
     * @param array<int, list<array{code:string,label:string,field:string,flag:string,bank_code?:string}>> $issuesByCompany
     * @return list<array{company_id:int,razao_social:string,cnpj:string,issues:list<array{code:string,label:string,field:string,flag:string,bank_code?:string}>}>
     */
    public function invalidCompanies(array $companies, array $issuesByCompany): array
    {
        $invalid = [];
        foreach ($companies as $company) {
            $companyId = (int) ($company['id'] ?? $company['company_id'] ?? 0);
            $issues = $issuesByCompany[$companyId] ?? [];
            if ($issues === []) {
                continue;
            }

            $invalid[] = [
                'company_id' => $companyId,
                'razao_social' => (string) ($company['razao_social'] ?? ''),
                'cnpj' => (string) ($company['cnpj'] ?? ''),
                'issues' => $issues,
            ];
        }

        return $invalid;
    }

    /**
     * @param list<array<string, mixed>> $companies
     * @param array<int, list<array{code:string,label:string,field:string,flag:string,bank_code?:string}>> $issuesByCompany
     */
    public function syncQualityFlags(PDO $pdo, int $tenantId, string $provider, array $companies, array $issuesByCompany): void
    {
        $managedFlags = $provider === self::PROVIDER_CAIXA_SITCS
            ? self::sitcsFlagCodes()
            : CompanyBankingReadinessService::bankingFlagCodes();
        $select = $pdo->prepare('SELECT quality_flags FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
        $update = $pdo->prepare('UPDATE companies SET quality_flags = :quality_flags WHERE id = :id AND tenant_id = :tenant_id');

        foreach ($companies as $company) {
            $companyId = (int) ($company['id'] ?? $company['company_id'] ?? 0);
            if ($companyId <= 0) {
                continue;
            }

            $select->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
            $current = $select->fetchColumn();
            $flags = is_string($current) ? json_decode($current, true) : [];
            $flags = $this->normalizeFlags(is_array($flags) ? $flags : []);
            $flags = array_values(array_diff($flags, $managedFlags));

            foreach (($issuesByCompany[$companyId] ?? []) as $issue) {
                $flag = (string) ($issue['flag'] ?? '');
                if ($flag !== '') {
                    $flags[] = $flag;
                }
            }

            if (($issuesByCompany[$companyId] ?? []) !== []) {
                $flags[] = $provider === self::PROVIDER_CAIXA_SITCS
                    ? self::FLAG_SITCS_INVALID
                    : CompanyBankingReadinessService::FLAG_BANK_BOLETO_INVALID;
            }

            $flags = array_values(array_unique($flags));
            $update->execute([
                'quality_flags' => json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'id' => $companyId,
                'tenant_id' => $tenantId,
            ]);
        }
    }

    /** @param array<mixed> $flags */
    private function normalizeFlags(array $flags): array
    {
        if (array_is_list($flags)) {
            return array_values(array_filter(array_map('strval', $flags), static fn (string $flag): bool => $flag !== ''));
        }

        $normalized = [];
        foreach ($flags as $flag => $enabled) {
            if ($enabled) {
                $normalized[] = (string) $flag;
            }
        }

        return array_values(array_filter($normalized, static fn (string $flag): bool => $flag !== ''));
    }

    /**
     * @param array<string, mixed> $company
     * @return list<array{code:string,label:string,field:string,flag:string}>
     */
    private function sicoobIssues(array $company): array
    {
        $readiness = new CompanyBankingReadinessService();
        $issues = [];

        foreach ($readiness->validateSicoobBoletoPayer($company) as $issue) {
            $code = (string) ($issue['code'] ?? '');
            $flag = match ($code) {
                'cnpj_invalid' => CompanyBankingReadinessService::FLAG_BANK_BOLETO_CNPJ_INVALID,
                'zip_invalid' => CompanyBankingReadinessService::FLAG_BANK_BOLETO_ZIP_INVALID,
                default => CompanyBankingReadinessService::FLAG_BANK_BOLETO_ADDRESS_INCOMPLETE,
            };
            $issues[] = [
                'code' => $code,
                'label' => (string) ($issue['label'] ?? 'Cadastro inválido para registro bancário'),
                'field' => (string) ($issue['field'] ?? ''),
                'flag' => $flag,
            ];
        }

        return $issues;
    }

    /**
     * @param array<string, mixed> $company
     * @param array<string, mixed> $account
     * @param array<string, mixed>|null $calculation
     * @return list<array{code:string,label:string,field:string,flag:string,bank_code?:string}>
     */
    private function sitcsIssues(array $company, array $account, int $exerciseYear, string $dueDate, ?array $calculation): array
    {
        $issues = [];
        $common = $this->sicoobIssues($company);
        foreach ($common as $issue) {
            $code = (string) ($issue['code'] ?? '');
            $issues[] = [
                'code' => 'sitcs_' . $code,
                'label' => str_replace(['registro bancario', 'registro bancário'], 'guia SITCS', (string) $issue['label']),
                'field' => (string) ($issue['field'] ?? ''),
                'flag' => $code === 'cnpj_invalid' ? self::FLAG_SITCS_CNPJ_INVALID : self::FLAG_SITCS_ADDRESS_INVALID,
                'bank_code' => $code === 'cnpj_invalid' ? '025' : null,
            ];
        }

        $cnae = preg_replace('/\D+/', '', (string) ($company['activity_code'] ?? $company['main_activity_code'] ?? '')) ?? '';
        if ($cnae === '') {
            $issues[] = [
                'code' => 'sitcs_cnae_missing',
                'label' => 'CNAE principal obrigatório para guia SITCS',
                'field' => 'main_activity_id',
                'flag' => self::FLAG_SITCS_CNAE_INVALID,
                'bank_code' => '713',
            ];
        }

        if (!array_key_exists('capital_social', $company) || $company['capital_social'] === null || (float) $company['capital_social'] < 0) {
            $issues[] = [
                'code' => 'sitcs_capital_invalid',
                'label' => 'Capital social obrigatório e não negativo para guia SITCS',
                'field' => 'capital_social',
                'flag' => self::FLAG_SITCS_CAPITAL_INVALID,
                'bank_code' => '660',
            ];
        }

        $amount = $calculation !== null ? (float) ($calculation['amount'] ?? 0) : 0.0;
        if ($amount <= 0) {
            $issues[] = [
                'code' => 'sitcs_amount_invalid',
                'label' => 'Valor da guia SITCS deve ser maior que zero',
                'field' => 'amount',
                'flag' => self::FLAG_SITCS_VALUE_INVALID,
                'bank_code' => '218',
            ];
        }

        $paymentType = (string) ($account['caixa_sitcs_payment_type'] ?? 'fixed');
        $min = ($account['caixa_sitcs_min_amount'] ?? null) !== null ? (float) $account['caixa_sitcs_min_amount'] : null;
        $max = ($account['caixa_sitcs_max_amount'] ?? null) !== null ? (float) $account['caixa_sitcs_max_amount'] : null;
        if ($paymentType === 'range' && $amount > 0) {
            if ($min !== null && $min > 0 && $amount < $min) {
                $issues[] = [
                    'code' => 'sitcs_amount_below_min',
                    'label' => 'Valor da guia inferior ao mínimo configurado na Caixa SITCS',
                    'field' => 'amount',
                    'flag' => self::FLAG_SITCS_VALUE_INVALID,
                    'bank_code' => '848',
                ];
            }
            if ($max !== null && $max > 0 && $amount > $max) {
                $issues[] = [
                    'code' => 'sitcs_amount_above_max',
                    'label' => 'Valor da guia superior ao máximo configurado na Caixa SITCS',
                    'field' => 'amount',
                    'flag' => self::FLAG_SITCS_VALUE_INVALID,
                    'bank_code' => '913',
                ];
            }
        }

        $date = DateTimeImmutable::createFromFormat('Y-m-d', $dueDate);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
            $issues[] = [
                'code' => 'sitcs_due_date_invalid',
                'label' => 'Vencimento inválido para guia SITCS',
                'field' => 'due_date',
                'flag' => self::FLAG_SITCS_DUE_DATE_INVALID,
                'bank_code' => '521',
            ];
        } else {
            $today = new DateTimeImmutable(date('Y-m-d'));
            if ($date < $today) {
                $issues[] = [
                    'code' => 'sitcs_due_date_past',
                    'label' => 'Vencimento SITCS não pode ser anterior à data atual',
                    'field' => 'due_date',
                    'flag' => self::FLAG_SITCS_DUE_DATE_INVALID,
                    'bank_code' => '954',
                ];
            }
        }

        if (BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? '')) !== BankProviderRegistry::FEBRABAN_CAIXA) {
            $issues[] = [
                'code' => 'sitcs_account_not_caixa',
                'label' => 'Conta da guia SITCS deve ser Caixa FEBRABAN 104',
                'field' => 'bank_account_id',
                'flag' => self::FLAG_SITCS_INVALID,
                'bank_code' => '563',
            ];
        }

        return array_values(array_map(static function (array $issue): array {
            return array_filter($issue, static fn ($value): bool => $value !== null);
        }, $issues));
    }
}
