<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class MailingEmailTemplateRepository
{
    /** @return array<int, array<string, mixed>> */
    public function list(int $tenantId, int $userId = 0): array
    {
        $this->ensureDefault($tenantId, $userId);

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, subject, body_html, body_text, is_default, status, created_at, updated_at
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id
             ORDER BY is_default DESC, status DESC, name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function fetch(int $tenantId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id AND id = :id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId, 'id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /** @param array<string, mixed> $data */
    public function create(int $tenantId, int $userId, array $data): int
    {
        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = $this->beginTransaction($pdo);

        try {
            if ((int) ($data['is_default'] ?? 0) === 1) {
                $this->clearDefault($pdo, $tenantId);
            }

            $pdo->prepare(
                'INSERT INTO mailing_email_templates
                    (tenant_id, name, subject, body_html, body_text, is_default, status, created_by, updated_by)
                 VALUES
                    (:tenant_id, :name, :subject, :body_html, :body_text, :is_default, 1, :created_by, :updated_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'created_by' => $userId > 0 ? $userId : null,
                'updated_by' => $userId > 0 ? $userId : null,
            ] + $data);

            $id = (int) $pdo->lastInsertId();
            $this->commit($pdo, $startedTransaction);

            return $id;
        } catch (Throwable $exception) {
            $this->rollBack($pdo, $startedTransaction);
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data */
    public function update(int $tenantId, int $id, int $userId, array $data): void
    {
        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = $this->beginTransaction($pdo);

        try {
            if ((int) ($data['is_default'] ?? 0) === 1) {
                $this->clearDefault($pdo, $tenantId);
            }

            $pdo->prepare(
                'UPDATE mailing_email_templates
                 SET name = :name, subject = :subject, body_html = :body_html, body_text = :body_text,
                     is_default = :is_default, updated_by = :user_id
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'id' => $id,
                'tenant_id' => $tenantId,
                'user_id' => $userId > 0 ? $userId : null,
            ] + $data);

            $this->commit($pdo, $startedTransaction);
        } catch (Throwable $exception) {
            $this->rollBack($pdo, $startedTransaction);
            throw $exception;
        }
    }

    public function delete(int $tenantId, int $id): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE mailing_email_templates
             SET status = 0, is_default = 0
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['id' => $id, 'tenant_id' => $tenantId]);
    }

    public function defaultId(int $tenantId, int $userId): int
    {
        $this->ensureDefault($tenantId, $userId);

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id
             FROM mailing_email_templates
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY is_default DESC, id ASC
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return (int) $statement->fetchColumn();
    }

    public function ensureDefault(int $tenantId, int $userId = 0): void
    {
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_templates WHERE tenant_id = :tenant_id');
        $statement->execute(['tenant_id' => $tenantId]);
        if ((int) $statement->fetchColumn() > 0) {
            return;
        }

        $pdo->prepare(
            'INSERT INTO mailing_email_templates
                (tenant_id, name, subject, body_html, body_text, is_default, status, created_by, updated_by)
             VALUES
                (:tenant_id, "Comunicado padrão", "Comunicado do sindicato",
                 :body_html, :body_text, 1, 1, :created_by, :updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'created_by' => $userId > 0 ? $userId : null,
            'updated_by' => $userId > 0 ? $userId : null,
            'body_html' => '<p>Olá, {contribuinte}.</p>{mensagem}<p>Atenciosamente,<br>{sindicato}</p><p><a href="{opt_out_url}">Não desejo mais receber estes e-mails</a><br><a href="{privacy_url}">Privacidade e LGPD</a></p>',
            'body_text' => "Olá, {contribuinte}.\n\n{mensagem}\n\nAtenciosamente,\n{sindicato}\n\nDescadastro: {opt_out_url}\nPrivacidade e LGPD: {privacy_url}",
        ]);
    }

    private function clearDefault(PDO $pdo, int $tenantId): void
    {
        $pdo->prepare('UPDATE mailing_email_templates SET is_default = 0 WHERE tenant_id = :tenant_id')
            ->execute(['tenant_id' => $tenantId]);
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
