<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Services\BoletoRemittanceScope;

class HomeController extends Controller
{
    public function index(): void
    {
        $user = $this->requireTenantPanelContext();

        if ($user === null) {
            return;
        }

        $this->render('pages/home.php', [
            'pageTitle'    => 'Home',
            'user'         => $user,
            'pendingItems' => $this->pendingItems($user),
        ]);
    }

    /**
     * @param array<string, mixed> $user
     * @return list<array{label: string, count: int, href: string, severity: string}>
     */
    private function pendingItems(array $user): array
    {
        $tenantId    = (int) ($user['tenant_id'] ?? 0);
        $rawPerms    = $user['permissions'] ?? [];
        $permissions = is_string($rawPerms) ? (json_decode($rawPerms, true) ?: []) : (array) $rawPerms;
        $can         = static fn (string $p): bool => in_array($p, $permissions, true);

        $pdo   = Database::getInstance()->getConnection();
        $items = [];

        $yearStmt = $pdo->prepare(
            'SELECT COALESCE(
                (SELECT MAX(exercise_year) FROM boletos        WHERE tenant_id = :tid1 AND deleted_at IS NULL),
                (SELECT MAX(exercise_year) FROM contribution_rates WHERE tenant_id = :tid2 AND status = 1),
                YEAR(NOW())
             )'
        );
        $yearStmt->execute([':tid1' => $tenantId, ':tid2' => $tenantId]);
        $exerciseYear = (int) ($yearStmt->fetchColumn() ?: (int) date('Y'));

        if ($can('tenant.boletos.view')) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM boletos
                 INNER JOIN bank_accounts ba ON ba.id = boletos.bank_account_id AND ba.tenant_id = boletos.tenant_id
                 INNER JOIN bank_branches bb ON bb.id = ba.branch_id AND bb.tenant_id = boletos.tenant_id
                 INNER JOIN banks bk ON bk.id = bb.bank_id AND bk.tenant_id = boletos.tenant_id
                 WHERE boletos.tenant_id = :tid AND boletos.deleted_at IS NULL AND boletos.status = :st
                   AND boletos.exercise_year = :yr AND boletos.due_date < CURDATE()
                   AND bk.code_febraban != :caixa'
            );
            $stmt->execute([':tid' => $tenantId, ':st' => 'open', ':yr' => $exerciseYear, ':caixa' => '104']);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1 ? "1 boleto vencido em {$exerciseYear} sem pagamento" : "{$count} boletos vencidos em {$exerciseYear} sem pagamento",
                    'count'    => $count,
                    'href'     => "/app/boletos/?overdue=1&exercise_year={$exerciseYear}",
                    'severity' => 'danger',
                ];
            }

            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM boletos
                 INNER JOIN bank_accounts ba ON ba.id = boletos.bank_account_id AND ba.tenant_id = boletos.tenant_id
                 INNER JOIN bank_branches bb ON bb.id = ba.branch_id AND bb.tenant_id = boletos.tenant_id
                 INNER JOIN banks bk ON bk.id = bb.bank_id AND bk.tenant_id = boletos.tenant_id
                 WHERE boletos.tenant_id = :tid AND boletos.deleted_at IS NULL AND boletos.status = :st
                   AND boletos.exercise_year = :yr AND boletos.due_date < CURDATE()
                   AND bk.code_febraban = :caixa'
            );
            $stmt->execute([':tid' => $tenantId, ':st' => 'open', ':yr' => $exerciseYear, ':caixa' => '104']);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1 ? "1 guia SITCS vencida em {$exerciseYear} sem pagamento" : "{$count} guias SITCS vencidas em {$exerciseYear} sem pagamento",
                    'count'    => $count,
                    'href'     => "/app/boletos/?tab=cnab&overdue=1&exercise_year={$exerciseYear}",
                    'severity' => 'danger',
                ];
            }
        }

        if ($can('tenant.boletos.remittance')) {
            $minExerciseYear = (new BoletoRemittanceScope())->minExerciseYear($tenantId);
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM boletos b
                 INNER JOIN bank_accounts ba ON ba.id = b.bank_account_id AND ba.tenant_id = b.tenant_id
                 LEFT JOIN cnab_remittance_items ri
                     ON ri.boleto_id = b.id AND ri.tenant_id = b.tenant_id
                 WHERE b.tenant_id = :tid AND b.deleted_at IS NULL AND b.status = :st
                   AND b.exercise_year = :yr
                   AND b.exercise_year >= :min_exercise_year
                   AND b.nosso_numero IS NULL AND ri.id IS NULL
                   AND ba.caixa_sitcs_enabled = 1
                   AND ba.boleto_registration_enabled = 1
                   AND COALESCE(ba.account_type, "") <> :unused'
            );
            $stmt->execute([
                ':tid' => $tenantId,
                ':st' => 'open',
                ':yr' => $exerciseYear,
                ':min_exercise_year' => $minExerciseYear,
                ':unused' => 'unused',
            ]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1
                        ? "1 guia SITCS aguardando remessa CNAB em {$exerciseYear}"
                        : "{$count} guias SITCS aguardando remessa CNAB em {$exerciseYear}",
                    'count'    => $count,
                    'href'     => "/app/boletos/?tab=cnab&remittance=1&exercise_year={$exerciseYear}",
                    'severity' => 'warning',
                ];
            }

            $legacyStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM boletos b
                 INNER JOIN bank_accounts ba ON ba.id = b.bank_account_id AND ba.tenant_id = b.tenant_id
                 LEFT JOIN cnab_remittance_items ri
                     ON ri.boleto_id = b.id AND ri.tenant_id = b.tenant_id
                 WHERE b.tenant_id = :tid AND b.deleted_at IS NULL AND b.status = :st
                   AND b.exercise_year < :yr
                   AND b.exercise_year >= :min_exercise_year
                   AND b.nosso_numero IS NULL AND ri.id IS NULL
                   AND ba.caixa_sitcs_enabled = 1
                   AND ba.boleto_registration_enabled = 1
                   AND COALESCE(ba.account_type, "") <> :unused'
            );
            $legacyStmt->execute([
                ':tid' => $tenantId,
                ':st' => 'open',
                ':yr' => $exerciseYear,
                ':min_exercise_year' => $minExerciseYear,
                ':unused' => 'unused',
            ]);
            $legacyCount = (int) $legacyStmt->fetchColumn();
            if ($legacyCount > 0) {
                $items[] = [
                    'label'    => $legacyCount === 1
                        ? '1 guia SITCS antiga (exercício anterior) aguardando remessa'
                        : "{$legacyCount} guias SITCS antigas (exercícios anteriores) aguardando remessa",
                    'count'    => $legacyCount,
                    'href'     => '/app/boletos/?tab=cnab&remittance=1',
                    'severity' => 'warning',
                ];
            }
        }

        if ($can('tenant.boletos.return')) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM cnab_return_items
                 WHERE tenant_id = :tid AND status = :st AND resolution_status = :rs'
            );
            $stmt->execute([':tid' => $tenantId, ':st' => 'divergent', ':rs' => 'pending']);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1 ? '1 retorno bancário com divergência pendente' : "{$count} retornos bancários com divergência pendente",
                    'count'    => $count,
                    'href'     => '/app/boletos/',
                    'severity' => 'warning',
                ];
            }
        }

        if ($can('tenant.boletos.view')) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM api_retry_queue arq
                 INNER JOIN boletos b ON b.id = arq.boleto_id
                 WHERE arq.tenant_id = :tid AND arq.status = :st
                   AND b.deleted_at IS NULL
                   AND b.exercise_year = :yr'
            );
            $stmt->execute([':tid' => $tenantId, ':st' => 'exhausted', ':yr' => $exerciseYear]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1 ? '1 registro com falha definitiva de registro bancário' : "{$count} registros com falha definitiva de registro bancário",
                    'count'    => $count,
                    'href'     => '/app/boletos/',
                    'severity' => 'danger',
                ];
            }
        }

        if ($can('tenant.cct.view')) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM contribution_types ct
                 WHERE ct.tenant_id = :tid AND ct.status = 1
                   AND NOT EXISTS (
                       SELECT 1 FROM contribution_rates cr
                       WHERE cr.contribution_type_id = ct.id
                         AND cr.tenant_id = ct.tenant_id
                         AND cr.exercise_year = :yr
                         AND cr.status = 1
                   )'
            );
            $stmt->execute([':tid' => $tenantId, ':yr' => $exerciseYear]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $items[] = [
                    'label'    => $count === 1 ? "1 tipo de contribuição sem tabela CCT para {$exerciseYear}" : "{$count} tipos de contribuição sem tabela CCT para {$exerciseYear}",
                    'count'    => $count,
                    'href'     => '/app/cct/',
                    'severity' => 'warning',
                ];
            }
        }

        return $items;
    }
}
