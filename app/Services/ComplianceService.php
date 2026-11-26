<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

final class ComplianceService
{
    public function evaluateRepis(int $tenantId, int $companyId, int $exerciseYear): array
    {
        $company = $this->company($tenantId, $companyId);
        $pending = [];

        if ($company === null) {
            return [
                'status' => 'ineligible',
                'checked_values' => [
                    'tenant_id' => $tenantId,
                    'company_id' => $companyId,
                    'exercise_year' => $exerciseYear,
                ],
                'pending_items' => [
                    ['code' => 'company_not_found', 'message' => 'Contribuinte não encontrado no tenant.'],
                ],
            ];
        }

        if ((int) $company['status'] !== 1) {
            $pending[] = ['code' => 'company_inactive', 'message' => 'Contribuinte inativo.'];
        }

        if ((int) $company['certificate_blocked'] === 1) {
            $pending[] = ['code' => 'certificate_blocked', 'message' => 'Contribuinte com certificado bloqueado por pendência cadastral.'];
        }

        foreach ([
            'city_id' => 'Cidade territorial obrigatória não informada.',
            'main_activity_id' => 'CNAE principal obrigatório não informado.',
            'regime_id' => 'Regime obrigatório não informado.',
            'company_size_id' => 'Porte obrigatório não informado.',
            'capital_social' => 'Capital social obrigatório não informado.',
        ] as $field => $message) {
            $isMissing = $company[$field] === null || $company[$field] === '';

            if ($field === 'capital_social') {
                $isMissing = $isMissing || (float) $company[$field] <= 0;
            } else {
                $isMissing = $isMissing || (int) $company[$field] <= 0;
            }

            if ($isMissing) {
                $pending[] = ['code' => 'missing_' . $field, 'message' => $message];
            }
        }

        $allowedSizes = $this->allowedCompanySizes($tenantId);
        $companySizeId = (int) ($company['company_size_id'] ?? 0);

        if ($allowedSizes === []) {
            $pending[] = ['code' => 'repis_sizes_not_configured', 'message' => 'Nenhum porte elegível foi configurado para REPIS.'];
        } elseif (!in_array($companySizeId, $allowedSizes, true)) {
            $pending[] = [
                'code' => 'company_size_not_allowed',
                'message' => 'Porte do contribuinte não está configurado como elegível para REPIS.',
            ];
        }

        $requiredTypes = $this->requiredContributionTypes($tenantId, $companyId);

        if ($requiredTypes === []) {
            $pending[] = [
                'code' => 'required_contributions_not_configured',
                'message' => 'Nenhuma contribuição REPIS obrigatória foi encontrada para este contribuinte. Verifique se o tipo de contribuição está marcado como obrigatório para certificado/REPIS e se está vinculado ao contribuinte.',
            ];
        }

        $financialChecks = [];
        foreach ($requiredTypes as $type) {
            $boletoStatus = $this->boletoStatus($tenantId, $companyId, (int) $type['id'], $exerciseYear);
            $financialChecks[] = [
                'contribution_type_id' => (int) $type['id'],
                'description' => (string) $type['description'],
                'boleto' => $boletoStatus,
            ];

            if ($boletoStatus['paid'] === true) {
                continue;
            }

            $pending[] = [
                'code' => 'required_boleto_not_paid',
                'message' => sprintf(
                    'Contribuição obrigatória %s sem boleto pago no exercício %d.',
                    (string) $type['description'],
                    $exerciseYear
                ),
                'contribution_type_id' => (int) $type['id'],
                'boleto_status' => $boletoStatus['status'],
            ];
        }

        return [
            'status' => $pending === [] ? 'eligible' : 'ineligible',
            'checked_values' => [
                'tenant_id' => $tenantId,
                'company_id' => (int) $company['id'],
                'exercise_year' => $exerciseYear,
                'cnpj' => (string) $company['cnpj'],
                'razao_social' => (string) $company['razao_social'],
                'city' => $company['city_name'] !== null ? (string) $company['city_name'] . '/' . (string) $company['city_uf'] : null,
                'main_activity' => $company['activity_code'] !== null ? (string) $company['activity_code'] : null,
                'regime' => $company['regime_name'],
                'company_size' => $company['company_size_acronym'] !== null
                    ? trim((string) $company['company_size_acronym'] . ' - ' . (string) $company['company_size_name'])
                    : null,
                'capital_social' => $company['capital_social'] !== null ? (float) $company['capital_social'] : null,
                'allowed_company_size_ids' => $allowedSizes,
                'required_contributions' => $financialChecks,
            ],
            'pending_items' => $pending,
        ];
    }

    private function company(int $tenantId, int $companyId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT companies.*,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code AS activity_code,
                    regimes.name AS regime_name,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id
                AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             WHERE companies.id = :id
                AND companies.tenant_id = :tenant_id
                AND companies.deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function allowedCompanySizes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT company_size_id
             FROM repis_allowed_company_sizes
             WHERE tenant_id = :tenant_id
             ORDER BY company_size_id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    private function requiredContributionTypes(int $tenantId, int $companyId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id, contribution_types.description
             FROM company_contribution_types
             INNER JOIN contribution_types ON contribution_types.id = company_contribution_types.contribution_type_id
                AND contribution_types.tenant_id = company_contribution_types.tenant_id
             WHERE company_contribution_types.tenant_id = :tenant_id
                AND company_contribution_types.company_id = :company_id
                AND company_contribution_types.status = 1
                AND contribution_types.status = 1
                AND contribution_types.is_required_for_certificate = 1
             ORDER BY contribution_types.description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId, 'company_id' => $companyId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function boletoStatus(int $tenantId, int $companyId, int $typeId, int $exerciseYear): array
    {
        $paid = Database::getInstance()->getConnection()->prepare(
            'SELECT id, protocol, amount_original, total_due_amount, amount_paid, due_date, paid_at, status
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND company_id = :company_id
                AND contribution_type_id = :type_id
                AND exercise_year = :exercise_year
                AND deleted_at IS NULL
                AND status = "paid"
             ORDER BY paid_at DESC, id DESC
             LIMIT 1'
        );
        $paid->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ]);
        $paidRow = $paid->fetch(PDO::FETCH_ASSOC);

        if ($paidRow !== false) {
            return [
                'paid' => true,
                'status' => 'paid',
                'id' => (int) $paidRow['id'],
                'protocol' => (string) $paidRow['protocol'],
                'amount_original' => (float) $paidRow['amount_original'],
                'total_due_amount' => $paidRow['total_due_amount'] !== null ? (float) $paidRow['total_due_amount'] : null,
                'amount_paid' => (float) $paidRow['amount_paid'],
                'due_date' => (string) $paidRow['due_date'],
                'paid_at' => (string) $paidRow['paid_at'],
            ];
        }

        $latest = Database::getInstance()->getConnection()->prepare(
            'SELECT id, protocol, amount_original, total_due_amount, amount_paid, due_date, paid_at, status
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND company_id = :company_id
                AND contribution_type_id = :type_id
                AND exercise_year = :exercise_year
                AND deleted_at IS NULL
             ORDER BY id DESC
             LIMIT 1'
        );
        $latest->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ]);
        $row = $latest->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return ['paid' => false, 'status' => 'missing'];
        }

        return [
            'paid' => false,
            'status' => (string) $row['status'],
            'id' => (int) $row['id'],
            'protocol' => (string) $row['protocol'],
            'amount_original' => (float) $row['amount_original'],
            'total_due_amount' => $row['total_due_amount'] !== null ? (float) $row['total_due_amount'] : null,
            'amount_paid' => $row['amount_paid'] !== null ? (float) $row['amount_paid'] : null,
            'due_date' => (string) $row['due_date'],
            'paid_at' => $row['paid_at'] !== null ? (string) $row['paid_at'] : null,
        ];
    }
}
