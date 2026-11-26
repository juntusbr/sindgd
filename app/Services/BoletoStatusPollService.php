<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Support\BankHistoryAmountParser;
use PDO;
use Throwable;

/**
 * Consulta o status de boletos abertos no banco (Sicoob API) e aplica pagamentos.
 * Usado pelo cron CLI e pelo endpoint de sincronização manual da UI.
 */
final class BoletoStatusPollService
{
    /**
     * @param int $tenantId    Tenant a processar (0 = todos os tenants)
     * @param int $accountId   Conta específica (0 = todas as contas elegíveis)
     * @param int $limit       Máximo de boletos por conta
     * @param int $windowDays  Janela de vencimento retroativa em dias
     * @param int $delayMs     Sleep entre chamadas à API (ms)
     *
     * @return array{queried:int, paid:int, cancelled:int, skipped:int, errors:int}
     */
    public function poll(
        int $tenantId  = 0,
        int $accountId = 0,
        int $limit      = 100,
        int $windowDays = 180,
        int $delayMs    = 300
    ): array {
        $pdo    = Database::getInstance()->getConnection();
        $result = ['queried' => 0, 'paid' => 0, 'cancelled' => 0, 'skipped' => 0, 'errors' => 0];

        $accounts = $this->loadAccounts($pdo, $tenantId, $accountId);
        if ($accounts === []) {
            return $result;
        }

        $windowDate     = date('Y-m-d', strtotime("-{$windowDays} days"));
        $paymentService = new BoletoPaymentService();

        foreach ($accounts as $account) {
            $acctId   = (int) $account['id'];
            $acctTenant = (int) $account['tenant_id'];

            $boletos = $this->loadOpenBoletos($pdo, $acctTenant, $acctId, $windowDate, $limit);
            if ($boletos === []) {
                continue;
            }

            $result['queried'] += count($boletos);

            try {
                $provider = ProviderFactory::for($account);
            } catch (Throwable $e) {
                Logger::write('BoletoStatusPollService: erro ao criar provider', 'ERROR', [
                    'account_id' => $acctId,
                    'error'      => $e->getMessage(),
                ]);
                $result['errors'] += count($boletos);
                continue;
            }

            foreach ($boletos as $boleto) {
                $nossoNumero = (string) $boleto['nosso_numero'];

                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }

                try {
                    $statusData = $provider->queryBoletoStatus($account, $nossoNumero);
                    $normalized = $provider->parseBoletoStatus($statusData);
                } catch (BankingApiException $e) {
                    Logger::write('BoletoStatusPollService: erro ao consultar status', 'WARN', [
                        'nosso_numero' => $nossoNumero,
                        'error'        => $e->getMessage(),
                    ]);
                    $result['errors']++;
                    continue;
                } catch (Throwable $e) {
                    $result['errors']++;
                    continue;
                }

                if ($normalized === 'paid') {
                    $valorPago   = BankHistoryAmountParser::extractPaidAmount($statusData) ?? round((float) $boleto['amount_original'], 2);
                    $dataCredito = $this->extractPaymentDate($statusData) ?? date('Y-m-d');
                    $bankFee     = BankHistoryAmountParser::extractBankFee($statusData);
                    $bankFeeBreakdown = BankHistoryAmountParser::extractBankFeeBreakdown($statusData);

                    try {
                        $applied = $paymentService->apply($acctTenant, $nossoNumero, $valorPago, $dataCredito, 'Sicoob-poll', $bankFee, $bankFeeBreakdown);
                        if ($applied === 'skipped') {
                            $result['skipped']++;
                        } else {
                            $result['paid']++;
                        }
                    } catch (Throwable $e) {
                        Logger::write('BoletoStatusPollService: erro ao aplicar pagamento', 'ERROR', [
                            'nosso_numero' => $nossoNumero,
                            'error'        => $e->getMessage(),
                        ]);
                        $result['errors']++;
                    }
                } elseif ($normalized === 'cancelled') {
                    $updated = $pdo->prepare(
                        'UPDATE boletos SET status = "cancelled"
                         WHERE nosso_numero = :nn AND tenant_id = :tid
                           AND deleted_at IS NULL
                           AND status IN ("open","partial")'
                    );
                    $updated->execute(['nn' => $nossoNumero, 'tid' => $acctTenant]);
                    if ($updated->rowCount() > 0) {
                        $result['cancelled']++;
                    } else {
                        $result['skipped']++;
                    }
                } else {
                    // open, unknown — sem alteração
                }
            }
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function loadAccounts(\PDO $pdo, int $tenantId, int $accountId): array
    {
        $where  = 'bac.provider = :provider AND bac.environment = :env AND ba.boleto_registration_enabled = 1';
        $params = ['provider' => 'sicoob_api', 'env' => 'production'];

        if ($accountId > 0) {
            $where            .= ' AND ba.id = :account_id';
            $params['account_id'] = $accountId;
        } elseif ($tenantId > 0) {
            $where                .= ' AND ba.tenant_id = :tenant_id';
            $params['tenant_id']   = $tenantId;
        }

        $stmt = $pdo->prepare("
            SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
                   ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.sicoob_contract,
                   ba.next_boleto_number, ba.boleto_registration_enabled,
                   bb.code AS branch_code, bb.digit AS branch_digit,
                   b.code_febraban AS bank_code_febraban, b.name AS bank_name,
                   t.name AS tenant_name,
                   bac.id AS cred_id, bac.provider, bac.environment,
                   bac.client_id_enc, bac.client_secret_enc, bac.certificate_path,
                   bac.certificate_password_enc, bac.oauth_scope, bac.token_type,
                   bac.access_token_enc, bac.token_expires_at
            FROM bank_accounts ba
            INNER JOIN bank_branches bb ON bb.id = ba.branch_id
            INNER JOIN banks b ON b.id = bb.bank_id
            INNER JOIN tenants t ON t.id = ba.tenant_id
            INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
            WHERE {$where}
            ORDER BY ba.tenant_id ASC, ba.id ASC
        ");
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    private function loadOpenBoletos(\PDO $pdo, int $tenantId, int $accountId, string $windowDate, int $limit): array
    {
        $stmt = $pdo->prepare('
            SELECT id, nosso_numero, amount_original, due_date, status, protocol
            FROM boletos
            WHERE tenant_id              = :tenant_id
              AND bank_account_id        = :account_id
              AND bank_registration_method = "api"
              AND nosso_numero           IS NOT NULL
              AND deleted_at              IS NULL
              AND status                 IN ("open", "partial")
              AND due_date               >= :window_date
            ORDER BY due_date DESC
            LIMIT :lim
        ');
        $stmt->bindValue(':tenant_id',   $tenantId,   PDO::PARAM_INT);
        $stmt->bindValue(':account_id',  $accountId,  PDO::PARAM_INT);
        $stmt->bindValue(':window_date', $windowDate, PDO::PARAM_STR);
        $stmt->bindValue(':lim',         $limit,      PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function parseDate(string $raw): string
    {
        return $this->parseDateOrNull($raw) ?? date('Y-m-d');
    }

    private function parseDateOrNull(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw;
        }

        return null;
    }

    /** @param array<string, mixed> $statusData */
    private function extractPaymentDate(array $statusData): ?string
    {
        foreach (['dataCredito', 'dataPagamento', 'dataLiquidacao', 'dataBaixa'] as $key) {
            $date = $this->parseDateOrNull((string) ($statusData[$key] ?? ''));
            if ($date !== null) {
                return $date;
            }
        }

        foreach (($statusData['listaHistorico'] ?? []) as $history) {
            if (!is_array($history) || !BankHistoryAmountParser::isLiquidationHistoryEntry($history)) {
                continue;
            }

            $date = $this->parseDateOrNull((string) ($history['dataHistorico'] ?? ''));
            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }
}
