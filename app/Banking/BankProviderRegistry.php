<?php

declare(strict_types=1);

namespace App\Banking;

use App\Core\Database;
use Throwable;

final class BankProviderRegistry
{
    public const FEBRABAN_BB = '001';
    public const FEBRABAN_CAIXA = '104';
    public const FEBRABAN_SICOOB = '756';

    public const PROVIDER_BB_API = 'bb_api';
    public const PROVIDER_CAIXA_SIGCB = 'caixa_sigcb';
    public const PROVIDER_CAIXA_SITCS_CNAB240 = 'caixa_sitcs_cnab240';
    public const PROVIDER_SICOOB_API = 'sicoob_api';

    public const LAYOUT_BB_API = 'bb_api_v2';
    public const LAYOUT_SICOOB_API = 'sicoob_api_v3';
    public const LAYOUT_CAIXA_SIGCB = 'caixa_sigcb';
    public const LAYOUT_CAIXA_CNAB240 = 'caixa_cnab240';
    public const LAYOUT_CAIXA_SITCS_CNAB240 = 'caixa_sitcs_cnab240';
    public const LAYOUT_CAIXA_SITCS_LOG = 'caixa_sitcs_cnab240_log';
    public const LAYOUT_SICOOB_CNAB240 = 'sicoob_cnab240';

    public static function normalizeFebraban(string $febraban): string
    {
        return str_pad(preg_replace('/\D+/', '', $febraban) ?? '', 3, '0', STR_PAD_LEFT);
    }

    /** @return array<string, string> */
    public static function apiProviderMap(): array
    {
        return [
            self::FEBRABAN_BB => self::PROVIDER_BB_API,
            self::FEBRABAN_CAIXA => self::PROVIDER_CAIXA_SIGCB,
            self::FEBRABAN_SICOOB => self::PROVIDER_SICOOB_API,
        ];
    }

    public static function apiProviderForFebraban(string $febraban): ?string
    {
        return self::apiProviderMap()[self::normalizeFebraban($febraban)] ?? null;
    }

    /** @return array<string, string> */
    public static function providerLabels(): array
    {
        return [
            self::PROVIDER_BB_API => 'Banco do Brasil API',
            self::PROVIDER_CAIXA_SIGCB => 'Caixa WebService SIGCB',
            self::PROVIDER_CAIXA_SITCS_CNAB240 => 'Caixa Guias SITCS CNAB240',
            self::PROVIDER_SICOOB_API => 'Sicoob API',
        ];
    }

    public static function providerLabel(string $provider): string
    {
        return self::providerLabels()[$provider] ?? $provider;
    }

    /** @return list<string> */
    public static function apiProviders(): array
    {
        return array_values(self::apiProviderMap());
    }

    /** @return list<string> */
    public static function cnabSupportedFebrabanCodes(): array
    {
        return [
            self::FEBRABAN_CAIXA,
            self::FEBRABAN_SICOOB,
        ];
    }

    public static function supportsCnab(string $febraban): bool
    {
        return in_array(self::normalizeFebraban($febraban), self::cnabSupportedFebrabanCodes(), true);
    }

    public static function bankName(string $febraban): string
    {
        return match (self::normalizeFebraban($febraban)) {
            self::FEBRABAN_BB => 'BANCO DO BRASIL',
            self::FEBRABAN_CAIXA => 'CAIXA ECONOMICA FEDERAL',
            self::FEBRABAN_SICOOB => 'BANCO COOPERATIVO SICOOB',
            default => 'BANCO',
        };
    }

    public static function cnabValidationLabel(string $febraban): string
    {
        return sprintf('%s/FEBRABAN %s', self::bankName($febraban), self::normalizeFebraban($febraban));
    }

    public static function boletoCheckDigit(string $febraban): string
    {
        return match (self::normalizeFebraban($febraban)) {
            self::FEBRABAN_BB => '9',
            self::FEBRABAN_CAIXA,
            self::FEBRABAN_SICOOB => '0',
            default => '',
        };
    }

    public static function defaultLogoPath(string $febraban): string
    {
        $code = self::normalizeFebraban($febraban);
        $catalogPath = self::catalogLogoPath($code);

        if ($catalogPath !== null) {
            return $catalogPath;
        }

        return match ($code) {
            self::FEBRABAN_BB => '/assets/img/banks/bb.svg',
            self::FEBRABAN_SICOOB => '/assets/img/banks/sicoob.svg',
            default => '',
        };
    }

    private static function catalogLogoPath(string $febraban): ?string
    {
        static $cache = null;

        if ($cache === null) {
            $cache = [];

            try {
                $statement = Database::getInstance()->getConnection()->query(
                    'SELECT febraban_code, logo_path
                     FROM bank_logo_catalog
                     WHERE status = 1'
                );

                foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                    $path = trim((string) ($row['logo_path'] ?? ''));
                    $cache[self::normalizeFebraban((string) ($row['febraban_code'] ?? ''))] = $path !== '' ? $path : '';
                }
            } catch (Throwable) {
                $cache = [];
            }
        }

        if (!array_key_exists($febraban, $cache)) {
            return null;
        }

        return $cache[$febraban] !== '' ? $cache[$febraban] : '';
    }
}
