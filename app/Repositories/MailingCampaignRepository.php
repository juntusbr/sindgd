<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Security\DataMasker;
use PDO;

final class MailingCampaignRepository
{
    /** @return array<int, array<string, mixed>> */
    public function list(int $tenantId, int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT mailing_email_campaigns.id, mailing_email_campaigns.name, mailing_email_campaigns.subject,
                    mailing_email_campaigns.status, mailing_email_campaigns.queued_count,
                    mailing_email_campaigns.sent_count, mailing_email_campaigns.failed_count,
                    mailing_email_campaigns.skipped_count, mailing_email_campaigns.created_at,
                    users.name AS created_by_name
             FROM mailing_email_campaigns
             LEFT JOIN users ON users.id = mailing_email_campaigns.created_by
             WHERE mailing_email_campaigns.tenant_id = :tenant_id
             ORDER BY mailing_email_campaigns.id DESC
             LIMIT {$limit}"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array<string, mixed>> */
    public function queue(int $tenantId, int $campaignId, int $limit = 500): array
    {
        if ($campaignId <= 0) {
            return [];
        }

        $limit = max(1, min(1000, $limit));
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, recipient_name, recipient_email, status, attempts, last_error, sent_at, created_at
             FROM mailing_email_queue
             WHERE tenant_id = :tenant_id AND campaign_id = :campaign_id
             ORDER BY id ASC
             LIMIT {$limit}"
        );
        $statement->execute(['tenant_id' => $tenantId, 'campaign_id' => $campaignId]);

        return array_map(static function (array $row): array {
            $row['recipient_email'] = DataMasker::maskEmail((string) $row['recipient_email']);
            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
