<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\ProviderFactory;
use App\Banking\SicoobApiProvider;
use App\Core\Database;
use App\Core\Logger;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Lê o arquivo de liquidações da API Sicoob (tipo 5) por período e aplica a
 * baixa dos boletos encontrados. A tarifa real do mesmo arquivo continua
 * sendo gravada em bank_fee.
 *
 * A API aceita no máximo 2 dias por solicitação; períodos maiores são
 * fatiados automaticamente.
 */
final class SicoobMovementReconciliationService
{
    private const TIPO_MOVIMENTO_LIQUIDACAO = 5;

    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::getInstance()->getConnection();
    }

    /**
     * @return array{accounts:int, requests:int, files:int, items:int, matched:int, updated:int, paid:int, skipped:int, pending:int, missing:int, errors:int}
     */
    public function reconcileLiquidations(
        int $tenantId,
        int $accountId,
        string $from,
        string $to,
        bool $dryRun = false,
        int $waitSeconds = 30,
        int $pollSeconds = 5
    ): array {
        $result = [
            'accounts' => 0,
            'requests' => 0,
            'files' => 0,
            'items' => 0,
            'matched' => 0,
            'updated' => 0,
            'paid' => 0,
            'skipped' => 0,
            'pending' => 0,
            'missing' => 0,
            'errors' => 0,
        ];

        $accounts = $this->loadAccounts($tenantId, $accountId);
        $result['accounts'] = count($accounts);

        foreach ($accounts as $account) {
            try {
                $provider = ProviderFactory::for($account);
                if (!$provider instanceof SicoobApiProvider) {
                    continue;
                }

                foreach ($this->dateChunks($from, $to) as $chunk) {
                    $codigo = $provider->requestMovements(
                        $account,
                        self::TIPO_MOVIMENTO_LIQUIDACAO,
                        $chunk['from'],
                        $chunk['to']
                    );
                    $result['requests']++;

                    $fileIds = $this->waitForFiles($provider, $account, $codigo, $waitSeconds, $pollSeconds);
                    if ($fileIds === []) {
                        $result['pending']++;
                        continue;
                    }

                    foreach ($fileIds as $fileId) {
                        $items = $provider->downloadMovementItems($account, $codigo, $fileId);
                        $result['files']++;
                        $result['items'] += count($items);

                        foreach ($items as $item) {
                            $this->applyMovementItem($account, $item, $dryRun, $result);
                        }
                    }
                }
            } catch (Throwable $e) {
                $result['errors']++;
                Logger::write('SicoobMovementReconciliationService: erro ao reconciliar movimentações', 'ERROR', [
                    'tenant_id' => (int) ($account['tenant_id'] ?? 0),
                    'account_id' => (int) ($account['id'] ?? 0),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function loadAccounts(int $tenantId, int $accountId): array
    {
        $where = 'bac.provider = :provider AND bac.environment = :environment AND ba.boleto_registration_enabled = 1';
        $params = ['provider' => 'sicoob_api', 'environment' => 'production'];

        if ($accountId > 0) {
            $where .= ' AND ba.id = :account_id';
            $params['account_id'] = $accountId;
        } elseif ($tenantId > 0) {
            $where .= ' AND ba.tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        $stmt = $this->pdo->prepare("
            SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
                   ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.sicoob_contract,
                   ba.next_boleto_number, ba.boleto_registration_enabled,
                   bb.code AS branch_code, bb.digit AS branch_digit,
                   b.code_febraban AS bank_code_febraban, b.name AS bank_name,
                   t.name AS tenant_name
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

    /**
     * @return list<array{from:string, to:string}>
     */
    private function dateChunks(string $from, string $to): array
    {
        $start = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        if ($end < $start) {
            return [];
        }

        $chunks = [];
        $period = new DatePeriod($start, new DateInterval('P2D'), $end->modify('+1 day'));
        foreach ($period as $chunkStart) {
            $chunkEnd = $chunkStart->modify('+1 day');
            if ($chunkEnd > $end) {
                $chunkEnd = $end;
            }

            $chunks[] = [
                'from' => $chunkStart->format('Y-m-d'),
                'to' => $chunkEnd->format('Y-m-d'),
            ];
        }

        return $chunks;
    }

    /**
     * @param array<string, mixed> $account
     * @return list<int>
     */
    private function waitForFiles(
        SicoobApiProvider $provider,
        array $account,
        int $codigoSolicitacao,
        int $waitSeconds,
        int $pollSeconds
    ): array {
        $deadline = time() + max(0, $waitSeconds);
        $pollSeconds = max(1, $pollSeconds);

        do {
            $fileIds = $provider->listMovementFiles($account, $codigoSolicitacao);
            if ($fileIds !== [] || time() >= $deadline) {
                return $fileIds;
            }

            sleep($pollSeconds);
        } while (true);
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $item
     * @param array{accounts:int, requests:int, files:int, items:int, matched:int, updated:int, paid:int, skipped:int, pending:int, missing:int, errors:int} $result
     */
    private function applyMovementItem(array $account, array $item, bool $dryRun, array &$result): void
    {
        $numeroTitulo = $this->numericString($item['numeroTitulo'] ?? null);
        if ($numeroTitulo === '' || (int) $numeroTitulo === 0) {
            return;
        }

        $boleto = $this->findBoleto((int) $account['tenant_id'], (int) $account['id'], $numeroTitulo);
        if ($boleto === null) {
            $result['missing']++;
            return;
        }

        if (($boleto['deleted_at'] ?? null) !== null && (string) $boleto['deleted_at'] !== '') {
            return;
        }

        $result['matched']++;

        $fee = $this->moneyOrNull($item['valorTarifaMovimento'] ?? null);
        $paidAmount = $this->paidAmount($item);
        $status = (string) ($boleto['status'] ?? '');
        $canSettle = $paidAmount !== null
            && $paidAmount > 0
            && in_array($status, ['open', 'partial'], true);

        $paymentApplied = false;
        if ($canSettle) {
            if ($dryRun) {
                $result['paid']++;
                $paymentApplied = true;
            } else {
                try {
                    $breakdown = $fee !== null ? $this->feeBreakdown($fee) : null;
                    $applied = (new BoletoPaymentService())->apply(
                        (int) $account['tenant_id'],
                        (string) $boleto['nosso_numero'],
                        $paidAmount,
                        $this->movementDate($item),
                        'Sicoob-movimentacao',
                        $fee,
                        $breakdown
                    );
                    if ($applied === 'skipped') {
                        $result['skipped']++;
                    } else {
                        $result['paid']++;
                        $paymentApplied = true;
                    }
                } catch (Throwable $e) {
                    $result['errors']++;
                    Logger::write('SicoobMovementReconciliationService: erro ao aplicar baixa', 'ERROR', [
                        'tenant_id' => (int) ($account['tenant_id'] ?? 0),
                        'account_id' => (int) ($account['id'] ?? 0),
                        'nosso_numero' => (string) $boleto['nosso_numero'],
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        } elseif ($paidAmount !== null && $paidAmount > 0) {
            $result['skipped']++;
        }

        if ($fee === null) {
            return;
        }

        $current = round((float) ($boleto['bank_fee'] ?? 0), 2);
        if (abs($current - $fee) <= 0.001) {
            return;
        }

        // O arquivo de liquidação não traz descrição por item. A baixa já grava
        // a tarifa quando o pagamento é aplicado agora.
        if ($paymentApplied) {
            $result['updated']++;
            return;
        }

        if (!$dryRun) {
            $stmt = $this->pdo->prepare(
                'UPDATE boletos
                    SET bank_fee = :fee,
                        bank_fee_breakdown = :breakdown
                  WHERE id = :id AND tenant_id = :tenant_id'
            );
            $stmt->execute([
                'fee' => $fee,
                'breakdown' => json_encode($this->feeBreakdown($fee), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'id' => (int) $boleto['id'],
                'tenant_id' => (int) $account['tenant_id'],
            ]);
        }

        $result['updated']++;
    }

    /**
     * Valor pago pelo sacado. valorTitulo + mora - desconto - abatimento é o
     * bruto. valorLiquido é o crédito na conta, já sem a tarifa.
     *
     * @param array<string, mixed> $item
     */
    private function paidAmount(array $item): ?float
    {
        $titulo = $this->moneyOrNull($item['valorTitulo'] ?? null);
        if ($titulo !== null && $titulo > 0) {
            $mora = $this->moneyOrNull($item['valorMora'] ?? null) ?? 0.0;
            $desconto = $this->moneyOrNull($item['valorDesconto'] ?? null) ?? 0.0;
            $abatimento = $this->moneyOrNull($item['valorAbatimento'] ?? null) ?? 0.0;

            return round(max(0.0, $titulo + $mora - $desconto - $abatimento), 2);
        }

        $liquido = $this->moneyOrNull($item['valorLiquido'] ?? null);
        if ($liquido === null || $liquido <= 0) {
            return null;
        }

        $fee = $this->moneyOrNull($item['valorTarifaMovimento'] ?? null) ?? 0.0;

        return round($liquido + $fee, 2);
    }

    /** @param array<string, mixed> $item */
    private function movementDate(array $item): string
    {
        foreach (['dataLiquidacao', 'dataMovimentoLiquidacao', 'dataPrevisaoCredito', 'dataInicioMovimento'] as $key) {
            $raw = trim((string) ($item[$key] ?? ''));
            if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $match) === 1) {
                return $match[1];
            }
        }

        return date('Y-m-d');
    }

    /** @return list<array{descricao: string, valor: float, data: null}> */
    private function feeBreakdown(float $fee): array
    {
        return [[
            'descricao' => 'Tarifa de liquidação (movimentação Sicoob)',
            'valor' => $fee,
            'data' => null,
        ]];
    }

    /** @return array<string, mixed>|null */
    private function findBoleto(int $tenantId, int $accountId, string $numeroTitulo): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nosso_numero, status, bank_fee, deleted_at
               FROM boletos
              WHERE tenant_id = :tenant_id
                AND bank_account_id = :account_id
                AND bank_registration_method = "api"
                AND (nosso_numero = :nosso_numero OR CAST(nosso_numero AS UNSIGNED) = :nosso_numero_int)
              ORDER BY id DESC
              LIMIT 1'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'account_id' => $accountId,
            'nosso_numero' => $numeroTitulo,
            'nosso_numero_int' => (int) $numeroTitulo,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    private function numericString(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        return $digits ?? '';
    }

    private function moneyOrNull(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return round(max(0.0, (float) $value), 2);
        }

        $normalized = str_replace(',', '.', trim((string) $value));
        return is_numeric($normalized) ? round(max(0.0, (float) $normalized), 2) : null;
    }
}
