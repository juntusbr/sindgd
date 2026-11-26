<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class ShzVisualCatalogRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBankLogos(): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT febraban_code, bank_name, logo_path, status, updated_at
             FROM bank_logo_catalog
             ORDER BY febraban_code ASC'
        );
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>
     */
    public function findBankLogo(string $febrabanCode): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT febraban_code, bank_name, logo_path, status
             FROM bank_logo_catalog
             WHERE febraban_code = :febraban_code
             LIMIT 1'
        );
        $statement->execute(['febraban_code' => $febrabanCode]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : [];
    }

    public function upsertBankLogo(string $febrabanCode, string $bankName, ?string $logoPath, int $status): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO bank_logo_catalog
                (febraban_code, bank_name, logo_path, status)
             VALUES
                (:febraban_code, :bank_name, :logo_path, :status)
             ON DUPLICATE KEY UPDATE
                bank_name = VALUES(bank_name),
                logo_path = VALUES(logo_path),
                status = VALUES(status)'
        )->execute([
            'febraban_code' => $febrabanCode,
            'bank_name' => $bankName,
            'logo_path' => $logoPath,
            'status' => $status,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBoletoTemplates(): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT template_key, name, description, view_path, is_default, status, updated_at
             FROM boleto_print_templates
             ORDER BY is_default DESC, status DESC, name ASC'
        );
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function upsertBoletoTemplate(
        string $templateKey,
        string $name,
        ?string $description,
        string $viewPath,
        int $isDefault,
        int $status
    ): void {
        $connection = Database::getInstance()->getConnection();
        $startedTransaction = !$connection->inTransaction();

        if ($startedTransaction) {
            $connection->beginTransaction();
        }

        try {
            if ($isDefault === 1) {
                $connection->prepare('UPDATE boleto_print_templates SET is_default = 0')->execute();
            }

            $connection->prepare(
                'INSERT INTO boleto_print_templates
                    (template_key, name, description, view_path, is_default, status)
                 VALUES
                    (:template_key, :name, :description, :view_path, :is_default, :status)
                 ON DUPLICATE KEY UPDATE
                    name = VALUES(name),
                    description = VALUES(description),
                    view_path = VALUES(view_path),
                    is_default = VALUES(is_default),
                    status = VALUES(status)'
            )->execute([
                'template_key' => $templateKey,
                'name' => $name,
                'description' => $description,
                'view_path' => $viewPath,
                'is_default' => $isDefault,
                'status' => $status,
            ]);

            if ($startedTransaction) {
                $connection->commit();
            }
        } catch (Throwable $exception) {
            if ($startedTransaction && $connection->inTransaction()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }
}
