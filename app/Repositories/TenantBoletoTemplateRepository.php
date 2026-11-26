<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class TenantBoletoTemplateRepository
{
    /**
     * @return array<string, mixed>
     */
    public function data(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $settingsStatement = $pdo->prepare(
            'SELECT tenant_id, COALESCE(template_key, "legacy_a4") AS template_key, primary_color, header_note, footer_text,
                    show_logo, show_union_code, show_contribution_email
             FROM tenant_boleto_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $settingsStatement->execute(['tenant_id' => $tenantId]);
        $settings = $settingsStatement->fetch(PDO::FETCH_ASSOC) ?: [
            'tenant_id' => $tenantId,
            'template_key' => 'legacy_a4',
            'primary_color' => '#F97316',
            'header_note' => '',
            'footer_text' => '',
            'show_logo' => 1,
            'show_union_code' => 1,
            'show_contribution_email' => 1,
        ];

        $typesStatement = $pdo->prepare(
            'SELECT contribution_types.id, contribution_types.description,
                    contribution_type_boleto_settings.intro_text,
                    contribution_type_boleto_settings.late_payment_text,
                    contribution_type_boleto_settings.after_table_text,
                    COALESCE(
                        contribution_type_boleto_settings.bank_instruction_table_text,
                        "SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO"
                    ) AS bank_instruction_table_text,
                    COALESCE(contribution_type_boleto_settings.show_rates_table, 1) AS show_rates_table
             FROM contribution_types
             LEFT JOIN contribution_type_boleto_settings
                ON contribution_type_boleto_settings.contribution_type_id = contribution_types.id
               AND contribution_type_boleto_settings.tenant_id = contribution_types.tenant_id
             WHERE contribution_types.tenant_id = :tenant_id
               AND contribution_types.status = 1
             ORDER BY contribution_types.description ASC'
        );
        $typesStatement->execute(['tenant_id' => $tenantId]);

        $templatesStatement = $pdo->prepare(
            'SELECT template_key, name, description, is_default
             FROM boleto_print_templates
             WHERE status = 1
             ORDER BY is_default DESC, name ASC'
        );
        $templatesStatement->execute();

        return [
            'settings' => $settings,
            'templates' => $templatesStatement->fetchAll(PDO::FETCH_ASSOC),
            'contribution_types' => $typesStatement->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $settings = $pdo->prepare(
            'SELECT *
             FROM tenant_boleto_settings
             WHERE tenant_id = :tenant_id'
        );
        $settings->execute(['tenant_id' => $tenantId]);

        $texts = $pdo->prepare(
            'SELECT contribution_type_id, intro_text, late_payment_text, after_table_text,
                    bank_instruction_table_text, show_rates_table
             FROM contribution_type_boleto_settings
             WHERE tenant_id = :tenant_id
             ORDER BY contribution_type_id ASC'
        );
        $texts->execute(['tenant_id' => $tenantId]);

        return [
            'settings' => $settings->fetch(PDO::FETCH_ASSOC) ?: [],
            'contribution_texts' => $texts->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    public function activeTemplateKey(string $templateKey): string
    {
        $templateKey = preg_replace('/[^a-z0-9_\-]/i', '', $templateKey) ?: 'legacy_a4';
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT template_key
             FROM boleto_print_templates
             WHERE template_key = :template_key AND status = 1
             LIMIT 1'
        );
        $statement->execute(['template_key' => $templateKey]);

        return (string) ($statement->fetchColumn() ?: 'legacy_a4');
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<int, array<string, mixed>> $texts
     */
    public function save(int $tenantId, array $settings, array $texts): void
    {
        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $pdo->prepare(
                'INSERT INTO tenant_boleto_settings
                    (tenant_id, template_key, primary_color, header_note, footer_text, show_logo, show_union_code, show_contribution_email)
                 VALUES
                    (:tenant_id, :template_key, :primary_color, :header_note, :footer_text, :show_logo, :show_union_code, :show_contribution_email)
                 ON DUPLICATE KEY UPDATE
                    template_key = VALUES(template_key),
                    primary_color = VALUES(primary_color),
                    header_note = VALUES(header_note),
                    footer_text = VALUES(footer_text),
                    show_logo = VALUES(show_logo),
                    show_union_code = VALUES(show_union_code),
                    show_contribution_email = VALUES(show_contribution_email)'
            )->execute([
                'tenant_id' => $tenantId,
                'template_key' => $settings['template_key'],
                'primary_color' => $settings['primary_color'],
                'header_note' => $settings['header_note'],
                'footer_text' => $settings['footer_text'],
                'show_logo' => $settings['show_logo'],
                'show_union_code' => $settings['show_union_code'],
                'show_contribution_email' => $settings['show_contribution_email'],
            ]);

            $typeCheck = $pdo->prepare(
                'SELECT COUNT(*)
                 FROM contribution_types
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $upsert = $pdo->prepare(
                'INSERT INTO contribution_type_boleto_settings
                    (tenant_id, contribution_type_id, intro_text, late_payment_text, after_table_text, bank_instruction_table_text, show_rates_table)
                 VALUES
                    (:tenant_id, :contribution_type_id, :intro_text, :late_payment_text, :after_table_text, :bank_instruction_table_text, :show_rates_table)
                 ON DUPLICATE KEY UPDATE
                    intro_text = VALUES(intro_text),
                    late_payment_text = VALUES(late_payment_text),
                    after_table_text = VALUES(after_table_text),
                    bank_instruction_table_text = VALUES(bank_instruction_table_text),
                    show_rates_table = VALUES(show_rates_table)'
            );

            foreach ($texts as $row) {
                $typeId = (int) ($row['contribution_type_id'] ?? 0);
                if ($typeId <= 0) {
                    continue;
                }

                $typeCheck->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
                if ((int) $typeCheck->fetchColumn() === 0) {
                    continue;
                }

                $upsert->execute([
                    'tenant_id' => $tenantId,
                    'contribution_type_id' => $typeId,
                    'intro_text' => $row['intro_text'],
                    'late_payment_text' => $row['late_payment_text'],
                    'after_table_text' => $row['after_table_text'],
                    'bank_instruction_table_text' => $row['bank_instruction_table_text'],
                    'show_rates_table' => $row['show_rates_table'],
                ]);
            }

            if ($startedTransaction) {
                $pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
