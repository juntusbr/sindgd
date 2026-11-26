<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class MailingLabelTemplateRepository
{
    /** @return array<int, array<string, mixed>> */
    public function list(int $tenantId, bool $activeOnly = true): array
    {
        $this->ensureDefault($tenantId);
        $where = 'WHERE tenant_id = :tenant_id';
        if ($activeOnly) {
            $where .= ' AND status = 1';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT *
             FROM mailing_label_templates
             {$where}
             ORDER BY is_default DESC, status DESC, name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map([$this, 'numericTemplate'], $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed>|null */
    public function fetch(int $tenantId, int $id, bool $activeOnly = false): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $where = 'id = :id AND tenant_id = :tenant_id';
        if ($activeOnly) {
            $where .= ' AND status = 1';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM mailing_label_templates WHERE {$where} LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /** @return array<string, mixed> */
    public function forPrint(int $tenantId, int $templateId): array
    {
        $this->ensureDefault($tenantId);
        $template = $templateId > 0 ? $this->fetch($tenantId, $templateId, true) : null;
        if ($template !== null) {
            return $this->numericTemplate($template);
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM mailing_label_templates
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY is_default DESC, id ASC
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $this->numericTemplate($row !== false ? $row : $this->fallbackTemplate($tenantId));
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, array $data): int
    {
        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = $this->beginTransaction($pdo);

        try {
            if ((int) ($data['is_default'] ?? 0) === 1) {
                $this->clearDefault($tenantId, $pdo);
            }

            $statement = $pdo->prepare(
                'INSERT INTO mailing_label_templates
                    (tenant_id, name, template_type, paper_size, orientation, columns_count, rows_count,
                     margin_top_mm, margin_right_mm, margin_bottom_mm, margin_left_mm,
                     label_width_mm, label_height_mm, gap_x_mm, gap_y_mm,
                     padding_inside_y_mm, padding_inside_x_mm, font_size_pt,
                     show_sender, show_document, show_contact, show_contribution_info,
                     uppercase_name, extra_text, is_default, status)
                 VALUES
                    (:tenant_id, :name, :template_type, :paper_size, :orientation, :columns_count, :rows_count,
                     :margin_top_mm, :margin_right_mm, :margin_bottom_mm, :margin_left_mm,
                     :label_width_mm, :label_height_mm, :gap_x_mm, :gap_y_mm,
                     :padding_inside_y_mm, :padding_inside_x_mm, :font_size_pt,
                     :show_sender, :show_document, :show_contact, :show_contribution_info,
                     :uppercase_name, :extra_text, :is_default, 1)'
            );
            $statement->execute(['tenant_id' => $tenantId] + $data);
            $id = (int) $pdo->lastInsertId();
            $this->commit($pdo, $startedTransaction);

            return $id;
        } catch (Throwable $exception) {
            $this->rollBack($pdo, $startedTransaction);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, array $data): void
    {
        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = $this->beginTransaction($pdo);

        try {
            if ((int) ($data['is_default'] ?? 0) === 1) {
                $this->clearDefault($tenantId, $pdo);
            }

            $statement = $pdo->prepare(
                'UPDATE mailing_label_templates
                 SET name = :name, template_type = :template_type, paper_size = :paper_size,
                     orientation = :orientation, columns_count = :columns_count, rows_count = :rows_count,
                     margin_top_mm = :margin_top_mm, margin_right_mm = :margin_right_mm,
                     margin_bottom_mm = :margin_bottom_mm, margin_left_mm = :margin_left_mm,
                     label_width_mm = :label_width_mm, label_height_mm = :label_height_mm,
                     gap_x_mm = :gap_x_mm, gap_y_mm = :gap_y_mm,
                     padding_inside_y_mm = :padding_inside_y_mm, padding_inside_x_mm = :padding_inside_x_mm,
                     font_size_pt = :font_size_pt,
                     show_sender = :show_sender, show_document = :show_document,
                     show_contact = :show_contact, show_contribution_info = :show_contribution_info,
                     uppercase_name = :uppercase_name, extra_text = :extra_text,
                     is_default = :is_default
                 WHERE id = :id AND tenant_id = :tenant_id'
            );
            $statement->execute(['id' => $id, 'tenant_id' => $tenantId] + $data);
            $this->commit($pdo, $startedTransaction);
        } catch (Throwable $exception) {
            $this->rollBack($pdo, $startedTransaction);
            throw $exception;
        }
    }

    public function delete(int $tenantId, int $id): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE mailing_label_templates
             SET status = 0, is_default = 0
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['id' => $id, 'tenant_id' => $tenantId]);
    }

    public function ensureDefault(int $tenantId): void
    {
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_label_templates WHERE tenant_id = :tenant_id');
        $statement->execute(['tenant_id' => $tenantId]);
        if ((int) $statement->fetchColumn() > 0) {
            return;
        }

        $insert = $pdo->prepare(
            'INSERT INTO mailing_label_templates
                (tenant_id, name, template_type, paper_size, orientation, columns_count, rows_count,
                 margin_top_mm, margin_right_mm, margin_bottom_mm, margin_left_mm,
                 label_width_mm, label_height_mm, gap_x_mm, gap_y_mm,
                 padding_inside_y_mm, padding_inside_x_mm, font_size_pt,
                 show_sender, show_document, show_contact, show_contribution_info,
                 uppercase_name, extra_text, is_default, status)
             VALUES
                (:tenant_id, :name, :template_type, :paper_size, :orientation, :columns_count, :rows_count,
                 :margin_top_mm, :margin_right_mm, :margin_bottom_mm, :margin_left_mm,
                 :label_width_mm, :label_height_mm, :gap_x_mm, :gap_y_mm,
                 :padding_inside_y_mm, :padding_inside_x_mm, :font_size_pt,
                 :show_sender, :show_document, :show_contact, :show_contribution_info,
                 :uppercase_name, :extra_text, :is_default, 1)'
        );

        foreach ($this->defaultTemplateRows($tenantId) as $template) {
            $insert->execute($template);
        }
    }

    private function clearDefault(int $tenantId, PDO $pdo): void
    {
        $pdo->prepare('UPDATE mailing_label_templates SET is_default = 0 WHERE tenant_id = :tenant_id')
            ->execute(['tenant_id' => $tenantId]);
    }

    /** @return array<string, mixed> */
    private function fallbackTemplate(int $tenantId): array
    {
        return $this->defaultTemplateRows($tenantId)[0] + ['id' => 0, 'status' => 1];
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultTemplateRows(int $tenantId): array
    {
        return [
            [
                'tenant_id' => $tenantId,
                'name' => 'A4 2x5 - Destinatário',
                'template_type' => 'adhesive',
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'columns_count' => 2,
                'rows_count' => 5,
                'margin_top_mm' => 12,
                'margin_right_mm' => 10,
                'margin_bottom_mm' => 12,
                'margin_left_mm' => 10,
                'label_width_mm' => 92,
                'label_height_mm' => 52,
                'gap_x_mm' => 4,
                'gap_y_mm' => 2,
                'padding_inside_y_mm' => 7,
                'padding_inside_x_mm' => 6,
                'font_size_pt' => 9,
                'show_sender' => 0,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 1,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'A4 3x8 - Destinatário',
                'template_type' => 'adhesive',
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'columns_count' => 3,
                'rows_count' => 8,
                'margin_top_mm' => 10,
                'margin_right_mm' => 7,
                'margin_bottom_mm' => 10,
                'margin_left_mm' => 7,
                'label_width_mm' => 63,
                'label_height_mm' => 33,
                'gap_x_mm' => 2,
                'gap_y_mm' => 1.5,
                'padding_inside_y_mm' => 7,
                'padding_inside_x_mm' => 6,
                'font_size_pt' => 7.5,
                'show_sender' => 0,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 0,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'Envelope - Remetente e Destinatário',
                'template_type' => 'envelope',
                'paper_size' => 'A4',
                'orientation' => 'landscape',
                'columns_count' => 1,
                'rows_count' => 1,
                'margin_top_mm' => 15,
                'margin_right_mm' => 15,
                'margin_bottom_mm' => 15,
                'margin_left_mm' => 15,
                'label_width_mm' => 260,
                'label_height_mm' => 180,
                'gap_x_mm' => 0,
                'gap_y_mm' => 0,
                'padding_inside_y_mm' => 7,
                'padding_inside_x_mm' => 6,
                'font_size_pt' => 11,
                'show_sender' => 1,
                'show_document' => 0,
                'show_contact' => 0,
                'show_contribution_info' => 0,
                'uppercase_name' => 1,
                'extra_text' => null,
                'is_default' => 0,
            ],
        ];
    }

    private function numericTemplate(array $template): array
    {
        foreach ([
            'id', 'tenant_id', 'columns_count', 'rows_count', 'show_sender', 'show_document',
            'show_contact', 'show_contribution_info', 'uppercase_name', 'is_default', 'status',
        ] as $key) {
            if (array_key_exists($key, $template)) {
                $template[$key] = (int) $template[$key];
            }
        }

        foreach ([
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
            'label_width_mm', 'label_height_mm', 'gap_x_mm', 'gap_y_mm',
            'padding_inside_y_mm', 'padding_inside_x_mm', 'font_size_pt',
        ] as $key) {
            if (array_key_exists($key, $template)) {
                $template[$key] = (float) $template[$key];
            }
        }

        return $template;
    }

    private function beginTransaction(PDO $pdo): bool
    {
        if ($pdo->inTransaction()) {
            return false;
        }

        $pdo->beginTransaction();

        return true;
    }

    private function commit(PDO $pdo, bool $startedTransaction): void
    {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
    }

    private function rollBack(PDO $pdo, bool $startedTransaction): void
    {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
