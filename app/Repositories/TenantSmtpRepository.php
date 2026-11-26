<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TenantSmtpRepository
{
    /**
     * @return array<string, mixed>
     */
    public function settings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function mailingProcessLimit(int $tenantId, int $defaultLimit = 20): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT mailing_process_limit
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $limit = (int) ($statement->fetchColumn() ?: $defaultLimit);

        return max(1, min(500, $limit));
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT tenant_smtp_settings.enabled,
                    tenant_smtp_settings.allow_mailing,
                    tenant_smtp_settings.from_name,
                    tenant_smtp_settings.from_email,
                    tenant_smtp_settings.reply_to_email,
                    tenant_smtp_settings.smtp_host,
                    tenant_smtp_settings.smtp_port,
                    tenant_smtp_settings.smtp_username,
                    tenant_smtp_settings.smtp_password_enc,
                    tenant_smtp_settings.encryption,
                    tenant_smtp_settings.auth_required,
                    tenant_smtp_settings.mailing_process_limit,
                    tenant_smtp_settings.boleto_email_batch_limit,
                    tenant_smtp_settings.last_test_status,
                    tenant_smtp_settings.last_test_message,
                    tenant_smtp_settings.last_tested_at,
                    tenants.name AS tenant_name,
                    tenants.email AS tenant_email,
                    tenants.contribution_email
             FROM tenants
             LEFT JOIN tenant_smtp_settings
                ON tenant_smtp_settings.tenant_id = tenants.id
             WHERE tenants.id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $fromEmail = (string) (($row['from_email'] ?? '') ?: ($row['contribution_email'] ?? '') ?: ($row['tenant_email'] ?? ''));

        return [
            'enabled' => (int) ($row['enabled'] ?? 0),
            'allow_mailing' => (int) ($row['allow_mailing'] ?? 0),
            'from_name' => (string) (($row['from_name'] ?? '') ?: ($row['tenant_name'] ?? '')),
            'from_email' => $fromEmail,
            'reply_to_email' => (string) (($row['reply_to_email'] ?? '') ?: $fromEmail),
            'smtp_host' => (string) ($row['smtp_host'] ?? ''),
            'smtp_port' => $row['smtp_port'] !== null ? (int) $row['smtp_port'] : 587,
            'smtp_username' => (string) ($row['smtp_username'] ?? ''),
            'password_configured' => trim((string) ($row['smtp_password_enc'] ?? '')) !== '',
            'encryption' => (string) (($row['encryption'] ?? '') ?: 'tls'),
            'auth_required' => (int) ($row['auth_required'] ?? 1),
            'mailing_process_limit' => $this->intClamp($row['mailing_process_limit'] ?? 20, 1, 500),
            'boleto_email_batch_limit' => $this->intClamp($row['boleto_email_batch_limit'] ?? 300, 1, 2000),
            'last_test_status' => (string) (($row['last_test_status'] ?? '') ?: 'not_tested'),
            'last_test_message' => (string) ($row['last_test_message'] ?? ''),
            'last_tested_at' => $row['last_tested_at'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function save(int $tenantId, array $values): void
    {
        $current = $this->settings($tenantId);
        $connectionChanged = $current !== [] && (
            (string) ($current['smtp_host'] ?? '') !== (string) ($values['smtp_host'] ?? '')
            || (int) ($current['smtp_port'] ?? 0) !== (int) ($values['smtp_port'] ?? 0)
            || (string) ($current['smtp_username'] ?? '') !== (string) ($values['smtp_username'] ?? '')
        );

        $lastTestStatus = $connectionChanged ? 'not_tested' : (string) (($current['last_test_status'] ?? '') ?: 'not_tested');
        $lastTestMessage = $connectionChanged ? null : ($current['last_test_message'] ?? null);
        $lastTestedAt = $connectionChanged ? null : ($current['last_tested_at'] ?? null);

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_smtp_settings
                (tenant_id, enabled, allow_mailing, from_name, from_email, reply_to_email,
                 smtp_host, smtp_port, smtp_username, smtp_password_enc, encryption,
                 auth_required, mailing_process_limit, boleto_email_batch_limit,
                 last_test_status, last_test_message, last_tested_at, updated_by)
             VALUES
                (:tenant_id, :enabled, :allow_mailing, :from_name, :from_email, :reply_to_email,
                 :smtp_host, :smtp_port, :smtp_username, :smtp_password_enc, :encryption,
                 :auth_required, :mailing_process_limit, :boleto_email_batch_limit,
                 :last_test_status, :last_test_message, :last_tested_at, :updated_by)
             ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                allow_mailing = VALUES(allow_mailing),
                from_name = VALUES(from_name),
                from_email = VALUES(from_email),
                reply_to_email = VALUES(reply_to_email),
                smtp_host = VALUES(smtp_host),
                smtp_port = VALUES(smtp_port),
                smtp_username = VALUES(smtp_username),
                smtp_password_enc = VALUES(smtp_password_enc),
                encryption = VALUES(encryption),
                auth_required = VALUES(auth_required),
                mailing_process_limit = VALUES(mailing_process_limit),
                boleto_email_batch_limit = VALUES(boleto_email_batch_limit),
                last_test_status = VALUES(last_test_status),
                last_test_message = VALUES(last_test_message),
                last_tested_at = VALUES(last_tested_at),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'enabled' => $values['enabled'],
            'allow_mailing' => $values['allow_mailing'],
            'from_name' => $values['from_name'],
            'from_email' => $values['from_email'],
            'reply_to_email' => $values['reply_to_email'],
            'smtp_host' => $values['smtp_host'],
            'smtp_port' => $values['smtp_port'],
            'smtp_username' => $values['smtp_username'],
            'smtp_password_enc' => $values['smtp_password_enc'],
            'encryption' => $values['encryption'],
            'auth_required' => $values['auth_required'],
            'mailing_process_limit' => $values['mailing_process_limit'],
            'boleto_email_batch_limit' => $values['boleto_email_batch_limit'],
            'last_test_status' => $lastTestStatus,
            'last_test_message' => $lastTestMessage,
            'last_tested_at' => $lastTestedAt,
            'updated_by' => $values['updated_by'],
        ]);
    }

    public function updateTestStatus(int $tenantId, int $userId, string $status, string $message): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE tenant_smtp_settings
             SET last_test_status = :status,
                 last_test_message = :message,
                 last_tested_at = NOW(),
                 updated_by = :user_id
             WHERE tenant_id = :tenant_id'
        )->execute([
            'status' => $status,
            'message' => $message,
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return array<string, mixed>
     */
    public function safeAuditSnapshot(array $snapshot): array
    {
        if (isset($snapshot['smtp_password_enc'])) {
            $snapshot['smtp_password_enc'] = trim((string) $snapshot['smtp_password_enc']) !== '' ? '[configured]' : null;
        }

        return $snapshot;
    }

    private function intClamp(mixed $value, int $min, int $max): int
    {
        $number = (int) $value;

        return max($min, min($max, $number));
    }
}
