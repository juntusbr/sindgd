<?php

declare(strict_types=1);

namespace App\Banking;

use App\Contracts\BankingProvider;
use App\Core\Database;
use PDO;

final class ProviderFactory
{
    private const ACTIVE_CREDENTIAL_STATUSES = ['configured', 'testing', 'active', 'error'];

    /**
     * Resolve o provider correto para uma conta bancária.
     * Contas com credenciais API configuradas e ativas recebem o ApiProvider.
     * Demais contas usam o CnabProvider (comportamento legado intacto).
     *
     * @param array<string, mixed> $account
     */
    public static function for(array $account): BankingProvider
    {
        $febraban       = BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? ''));
        $bankAccountId  = (int) ($account['id'] ?? 0);

        if ($febraban === BankProviderRegistry::FEBRABAN_SICOOB) {
            if ($bankAccountId > 0) {
                $credentials = self::fetchCredentials($bankAccountId);
                if ($credentials !== null && self::hasUsableCredentials($credentials)) {
                    self::assertCredentialProvider($credentials, BankProviderRegistry::PROVIDER_SICOOB_API, $febraban);
                    return new SicoobApiProvider($credentials);
                }
            }
            return new SicoobCnabProvider();
        }

        if ($febraban === BankProviderRegistry::FEBRABAN_BB) {
            if ($bankAccountId > 0) {
                $credentials = self::fetchCredentials($bankAccountId);
                if ($credentials !== null && self::hasUsableCredentials($credentials)) {
                    self::assertCredentialProvider($credentials, BankProviderRegistry::PROVIDER_BB_API, $febraban);
                    return new BBApiProvider($credentials);
                }
            }
            throw new \InvalidArgumentException(
                'Banco do Brasil requer credenciais API configuradas (febraban 001). Configure as credenciais em Configurações > Integrações Bancárias.'
            );
        }

        if ($febraban === BankProviderRegistry::FEBRABAN_CAIXA) {
            if ($bankAccountId > 0) {
                $credentials = self::fetchCredentials($bankAccountId);
                if ($credentials !== null && self::hasUsableCredentials($credentials)) {
                    self::assertCredentialProvider($credentials, BankProviderRegistry::PROVIDER_CAIXA_SIGCB, $febraban);
                    return new CaixaSigcbProvider($credentials);
                }
            }
            throw new \InvalidArgumentException(
                'Caixa SIGCB requer credenciais API configuradas (febraban 104). Configure as credenciais em Configurações > Integrações Bancárias.'
            );
        }

        throw new \InvalidArgumentException(
            "Nenhum provider disponível para o banco FEBRABAN {$febraban}."
        );
    }

    /**
     * Resolve provider de arquivo CNAB para remessa/retorno de contingência.
     *
     * A resolução CNAB é separada da resolução API: uma conta com API ativa
     * ainda pode usar CNAB em contingência quando houver provider de arquivo
     * para o FEBRABAN da conta.
     *
     * @param array<string, mixed> $account
     */
    public static function forCnab(array $account): BankingProvider
    {
        $febraban = BankProviderRegistry::normalizeFebraban((string) ($account['bank_code_febraban'] ?? ''));

        return match ($febraban) {
            BankProviderRegistry::FEBRABAN_SICOOB => new SicoobCnabProvider(),
            BankProviderRegistry::FEBRABAN_CAIXA => !empty($account['caixa_sitcs_enabled'])
                ? new CaixaSitcsCnabProvider()
                : throw new \InvalidArgumentException('Conta Caixa 104 sem Guias SITCS habilitado. Configure a seção Guias SITCS em Cadastros Base > Contas Bancárias.'),
            BankProviderRegistry::FEBRABAN_BB => throw new \InvalidArgumentException('CNAB 240 Banco do Brasil ainda não foi implementado/homologado no SindG. Use a API BB para cobrança ou planeje o provider CNAB BB.'),
            default => throw new \InvalidArgumentException("Nenhum provider CNAB disponível para o banco FEBRABAN {$febraban}."),
        };
    }

    /** @return array<string, mixed>|null */
    private static function fetchCredentials(int $bankAccountId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM bank_api_credentials WHERE bank_account_id = :id LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /** @param array<string, mixed> $credentials */
    private static function hasUsableCredentials(array $credentials): bool
    {
        return in_array((string) ($credentials['status'] ?? ''), self::ACTIVE_CREDENTIAL_STATUSES, true);
    }

    /** @param array<string, mixed> $credentials */
    private static function assertCredentialProvider(array $credentials, string $expectedProvider, string $febraban): void
    {
        $actualProvider = (string) ($credentials['provider'] ?? '');

        if ($actualProvider === $expectedProvider) {
            return;
        }

        throw new \InvalidArgumentException(sprintf(
            'Credencial bancária incompatível: banco FEBRABAN %s exige provider %s, mas a conta está configurada como %s.',
            $febraban,
            $expectedProvider,
            $actualProvider !== '' ? $actualProvider : 'não informado'
        ));
    }
}
