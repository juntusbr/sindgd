<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Services\BoletoPaymentService;
use App\Support\BankHistoryAmountParser;
use PDO;
use Throwable;

/**
 * Reconcilia em lote todos os boletos open/partial registrados via API.
 * Invocado pelo cron via tasks/sync_api_boletos.php.
 *
 * Uso: php tasks/sync_api_boletos.php [--dry-run] [--limit N]
 */
final class SyncApiBoletos
{
    private const DEFAULT_LIMIT = 100;

    private PDO $pdo;
    private bool $dryRun;
    private int $limit;

    /** Contadores de resultado */
    private int $paid      = 0;
    private int $cancelled = 0;
    private int $unchanged = 0;
    private int $errors    = 0;

    public function __construct(bool $dryRun = false, int $limit = self::DEFAULT_LIMIT)
    {
        $this->pdo    = Database::getInstance()->getConnection();
        $this->dryRun = $dryRun;
        $this->limit  = max(1, $limit);
    }

    public function run(): void
    {
        $started = microtime(true);
        $this->log("Início" . ($this->dryRun ? ' [DRY-RUN]' : '') . " — limite {$this->limit} boletos");

        $boletos = $this->fetchPendingBoletos();

        if ($boletos === []) {
            $this->log('Nenhum boleto aberto via API encontrado.');
            return;
        }

        $this->log(count($boletos) . " boleto(s) para verificar.");

        foreach ($boletos as $row) {
            $this->reconcile($row);
        }

        $elapsed = round(microtime(true) - $started, 2);
        $total   = $this->paid + $this->cancelled + $this->unchanged + $this->errors;
        $this->log("Concluído em {$elapsed}s — {$total} verificados: {$this->paid} pagos, {$this->cancelled} baixados, {$this->unchanged} sem alteração, {$this->errors} erros.");
    }

    /** @return list<array<string, mixed>> */
    private function fetchPendingBoletos(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                b.id              AS boleto_id,
                b.nosso_numero,
                b.status          AS current_status,
                b.amount_original,
                b.tenant_id,
                b.bank_account_id,
                ba.number         AS account_number,
                ba.agreement_code,
                ba.wallet_code,
                ba.wallet_variation,
                ba.sicoob_contract,
                ba.account_type,
                ba.boleto_registration_enabled,
                bb2.code_febraban AS bank_code_febraban,
                bb2.name          AS bank_name,
                br.code           AS branch_code,
                br.digit          AS branch_digit,
                ba.digit          AS account_digit,
                t.name            AS tenant_name,
                t.cnpj            AS tenant_document
             FROM boletos b
             INNER JOIN bank_accounts ba  ON ba.id = b.bank_account_id
             INNER JOIN bank_branches br  ON br.id = ba.branch_id
             INNER JOIN banks bb2         ON bb2.id = br.bank_id
             INNER JOIN tenants t         ON t.id  = b.tenant_id
             WHERE b.deleted_at IS NULL
               AND b.status IN ("open", "partial")
               AND b.bank_registration_method = "api"
               AND b.nosso_numero IS NOT NULL
               AND b.nosso_numero <> ""
               AND ba.status = 1
               AND br.status = 1
               AND bb2.status = 1
             ORDER BY b.id ASC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $this->limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed> $row */
    private function reconcile(array $row): void
    {
        $boletoId    = (int) $row['boleto_id'];
        $nossoNumero = (string) $row['nosso_numero'];
        $tenantId    = (int) $row['tenant_id'];

        // account array compatible with ProviderFactory and the providers
        $account = $row;
        $account['id'] = (int) $row['bank_account_id'];

        try {
            $provider   = ProviderFactory::for($account);
            $bankStatus = $provider->queryBoletoStatus($account, $nossoNumero);
            $normalized = $provider->parseBoletoStatus($bankStatus);

            if ($normalized === 'unknown') {
                $this->unchanged++;
                return;
            }

            $currentStatus = (string) $row['current_status'];

            if ($normalized === 'paid' && in_array($currentStatus, ['open', 'partial'], true)) {
                if (!$this->dryRun) {
                    $valorPago = BankHistoryAmountParser::extractPaidAmount($bankStatus)
                        ?? round((float) $row['amount_original'], 2);
                    $paidAt = $this->parseDate((string) ($bankStatus['dataCredito'] ?? $bankStatus['dataPagamento'] ?? ''));
                    (new BoletoPaymentService())->apply(
                        $tenantId,
                        $nossoNumero,
                        $valorPago,
                        $paidAt,
                        'SyncApiBoletos',
                        BankHistoryAmountParser::extractBankFee($bankStatus),
                        BankHistoryAmountParser::extractBankFeeBreakdown($bankStatus)
                    );
                }
                $this->paid++;
                $this->log("  PAGO    boleto #{$boletoId} nosso:{$nossoNumero} tenant:{$tenantId}" . ($this->dryRun ? ' [dry]' : ''));

            } elseif ($normalized === 'cancelled' && $currentStatus === 'open') {
                if (!$this->dryRun) {
                    $this->pdo->prepare(
                        'UPDATE boletos SET status = "cancelled"
                         WHERE id = :id AND tenant_id = :tid AND status = "open" AND deleted_at IS NULL'
                    )->execute(['id' => $boletoId, 'tid' => $tenantId]);
                }
                $this->cancelled++;
                $this->log("  BAIXADO boleto #{$boletoId} nosso:{$nossoNumero} tenant:{$tenantId}" . ($this->dryRun ? ' [dry]' : ''));

            } else {
                $this->unchanged++;
            }

        } catch (BankingApiException $e) {
            $this->errors++;
            Logger::write('SyncApiBoletos: erro de API', 'ERROR', [
                'boleto_id'    => $boletoId,
                'nosso_numero' => $nossoNumero,
                'tenant_id'    => $tenantId,
                'error'        => $e->getMessage(),
            ]);
            $this->log("  ERRO    boleto #{$boletoId} — " . $e->getMessage());

        } catch (Throwable $e) {
            $this->errors++;
            Logger::write('SyncApiBoletos: erro inesperado', 'ERROR', [
                'boleto_id' => $boletoId,
                'error'     => $e->getMessage(),
            ]);
            $this->log("  ERRO    boleto #{$boletoId} — " . $e->getMessage());
        }
    }

    private function log(string $message): void
    {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    }

    private function parseDate(string $raw): string
    {
        $raw = trim($raw);
        if ($raw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw;
        }

        return date('Y-m-d');
    }
}
