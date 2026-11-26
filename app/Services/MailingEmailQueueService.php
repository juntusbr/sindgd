<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use PDO;
use Throwable;

final class MailingEmailQueueService
{
    private const TENANT_AUDIT_BCC_EMAIL = 'ellen@shz.com.br';

    public function process(?int $tenantId = null, int $limit = 20): array
    {
        $limit = max(1, min(500, $limit));
        $pdo = Database::getInstance()->getConnection();
        $where = "mailing_email_queue.status IN ('queued', 'failed')
            AND (mailing_email_queue.next_attempt_at IS NULL OR mailing_email_queue.next_attempt_at <= NOW())
            AND mailing_email_queue.attempts < 3";
        $params = [];
        if ($tenantId !== null && $tenantId > 0) {
            $where .= ' AND mailing_email_queue.tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        $statement = $pdo->prepare(
            "SELECT mailing_email_queue.*, tenant_smtp_settings.enabled, tenant_smtp_settings.allow_mailing,
                    tenant_smtp_settings.from_name, tenant_smtp_settings.from_email,
                    tenant_smtp_settings.reply_to_email, tenant_smtp_settings.smtp_host,
                    tenant_smtp_settings.smtp_port, tenant_smtp_settings.smtp_username,
                    tenant_smtp_settings.smtp_password_enc, tenant_smtp_settings.encryption,
                    tenant_smtp_settings.auth_required
             FROM mailing_email_queue
             INNER JOIN tenant_smtp_settings ON tenant_smtp_settings.tenant_id = mailing_email_queue.tenant_id
             WHERE {$where}
             ORDER BY mailing_email_queue.id ASC
             LIMIT {$limit}"
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $result = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        foreach ($rows as $row) {
            $result['processed']++;
            $status = $this->processRow($pdo, $row);
            if (isset($result[$status])) {
                $result[$status]++;
            }
        }

        return $result;
    }

    private function processRow(PDO $pdo, array $row): string
    {
        $queueId = (int) $row['id'];
        $tenantId = (int) $row['tenant_id'];
        $campaignId = (int) $row['campaign_id'];
        $email = strtolower(trim((string) $row['recipient_email']));

        $pdo->prepare('UPDATE mailing_email_queue SET status = "sending", attempts = attempts + 1 WHERE id = :id')
            ->execute(['id' => $queueId]);

        if ((int) ($row['enabled'] ?? 0) !== 1 || (int) ($row['allow_mailing'] ?? 0) !== 1) {
            $this->mark($pdo, $row, 'skipped', 'SMTP não habilitado para Mala Direta.');
            return 'skipped';
        }

        if ($this->isOptedOut($pdo, $tenantId, $email)) {
            $this->mark($pdo, $row, 'opted_out', 'Destinatário descadastrado.');
            return 'skipped';
        }

        try {
            $messageId = (new SmtpMailerService($this->smtpWithAuditBcc($row)))->send(
                $email,
                (string) $row['recipient_name'],
                (string) $row['subject'],
                (string) $row['body_html'],
                $row['body_text'] !== null ? (string) $row['body_text'] : null
            );

            $pdo->prepare(
                'UPDATE mailing_email_queue
                 SET status = "sent", message_id = :message_id, sent_at = NOW(), last_error = NULL
                 WHERE id = :id'
            )->execute(['message_id' => $messageId, 'id' => $queueId]);
            $this->log($pdo, $row, 'sent', 'success', 'E-mail enviado.');
            $this->refreshCampaignCounters($pdo, $campaignId);
            return 'sent';
        } catch (Throwable $exception) {
            $attempts = (int) $row['attempts'] + 1;
            $technicalMessage = mb_substr($exception->getMessage(), 0, 240);
            $message = mb_substr(SmtpMailerService::friendlyError($exception), 0, 240);
            $final = $attempts >= 3;
            $pdo->prepare(
                'UPDATE mailing_email_queue
                 SET status = :status, last_error = :error,
                     next_attempt_at = CASE WHEN :final = 1 THEN NULL ELSE DATE_ADD(NOW(), INTERVAL 15 MINUTE) END
                 WHERE id = :id'
            )->execute([
                'status' => $final ? 'failed' : 'queued',
                'error' => $message,
                'final' => $final ? 1 : 0,
                'id' => $queueId,
            ]);
            $this->log($pdo, $row, 'failed', $final ? 'failed' : 'retry', $message);
            Logger::write('Mailing email send failed', 'WARN', [
                'tenant_id' => $tenantId,
                'campaign_id' => $campaignId,
                'queue_id' => $queueId,
                'final' => $final,
                'error' => $technicalMessage,
                'friendly_error' => $message,
            ]);
            $this->refreshCampaignCounters($pdo, $campaignId);
            return 'failed';
        }
    }

    private function mark(PDO $pdo, array $row, string $status, string $message): void
    {
        $pdo->prepare('UPDATE mailing_email_queue SET status = :status, last_error = :message WHERE id = :id')
            ->execute(['status' => $status, 'message' => $message, 'id' => (int) $row['id']]);
        $this->log($pdo, $row, $status === 'opted_out' ? 'opted_out' : 'skipped', $status, $message);
        $this->refreshCampaignCounters($pdo, (int) $row['campaign_id']);
    }

    /**
     * @param array<string, mixed> $smtp
     * @return array<string, mixed>
     */
    private function smtpWithAuditBcc(array $smtp): array
    {
        $smtp['audit_bcc_email'] = self::TENANT_AUDIT_BCC_EMAIL;

        return $smtp;
    }

    private function log(PDO $pdo, array $row, string $event, string $status, string $message): void
    {
        $pdo->prepare(
            'INSERT INTO mailing_email_logs
                (tenant_id, campaign_id, queue_id, company_id, event, status, recipient_email_masked, message)
             VALUES
                (:tenant_id, :campaign_id, :queue_id, :company_id, :event, :status, :recipient_email_masked, :message)'
        )->execute([
            'tenant_id' => (int) $row['tenant_id'],
            'campaign_id' => (int) $row['campaign_id'],
            'queue_id' => (int) $row['id'],
            'company_id' => $row['company_id'] !== null ? (int) $row['company_id'] : null,
            'event' => $event,
            'status' => $status,
            'recipient_email_masked' => DataMasker::maskEmail((string) $row['recipient_email']),
            'message' => mb_substr($message, 0, 255),
        ]);
    }

    private function refreshCampaignCounters(PDO $pdo, int $campaignId): void
    {
        $statement = $pdo->prepare(
            "SELECT
                SUM(status = 'sent') AS sent_count,
                SUM(status = 'failed') AS failed_count,
                SUM(status IN ('skipped', 'opted_out')) AS skipped_count,
                SUM(status IN ('queued', 'sending')) AS pending_count
             FROM mailing_email_queue
             WHERE campaign_id = :campaign_id"
        );
        $statement->execute(['campaign_id' => $campaignId]);
        $counts = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        $pending = (int) ($counts['pending_count'] ?? 0);
        $failed = (int) ($counts['failed_count'] ?? 0);
        $status = $pending > 0 ? 'processing' : ($failed > 0 ? 'partial' : 'sent');

        $pdo->prepare(
            'UPDATE mailing_email_campaigns
             SET sent_count = :sent_count, failed_count = :failed_count, skipped_count = :skipped_count,
                 status = :status, processed_at = CASE WHEN :pending = 0 THEN NOW() ELSE processed_at END
             WHERE id = :campaign_id'
        )->execute([
            'sent_count' => (int) ($counts['sent_count'] ?? 0),
            'failed_count' => $failed,
            'skipped_count' => (int) ($counts['skipped_count'] ?? 0),
            'status' => $status,
            'pending' => $pending,
            'campaign_id' => $campaignId,
        ]);
    }

    private function isOptedOut(PDO $pdo, int $tenantId, string $email): bool
    {
        $statement = $pdo->prepare('SELECT 1 FROM mailing_opt_outs WHERE tenant_id = :tenant_id AND email_hash = :hash LIMIT 1');
        $statement->execute(['tenant_id' => $tenantId, 'hash' => hash('sha256', $email)]);
        return (bool) $statement->fetchColumn();
    }
}
