<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Security\CredentialService;
use PDO;

final class ShzSmtpRepository
{
    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $row = $this->fetch();

        if ($row === null) {
            return [];
        }

        if (trim((string) ($row['smtp_password_enc'] ?? '')) !== '') {
            try {
                $row['smtp_password'] = (new CredentialService())->decrypt((string) $row['smtp_password_enc']);
            } catch (\Throwable) {
                $row['smtp_password'] = '';
            }
        } else {
            $row['smtp_password'] = '';
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        $row = $this->fetch();

        return [
            'smtp_host'           => (string) ($row['smtp_host'] ?? ''),
            'smtp_port'           => $row !== null ? (int) ($row['smtp_port'] ?? 587) : 587,
            'smtp_encryption'     => (string) (($row['smtp_encryption'] ?? '') ?: 'tls'),
            'smtp_user'           => (string) ($row['smtp_user'] ?? ''),
            'password_configured' => trim((string) ($row['smtp_password_enc'] ?? '')) !== '',
            'smtp_from_email'     => (string) ($row['smtp_from_email'] ?? ''),
            'smtp_from_name'      => (string) (($row['smtp_from_name'] ?? '') ?: 'SindG'),
            'last_test_status'    => (string) (($row['last_test_status'] ?? '') ?: 'not_tested'),
            'last_test_message'   => (string) ($row['last_test_message'] ?? ''),
            'last_tested_at'      => $row['last_tested_at'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $values  Must include: smtp_host, smtp_port, smtp_encryption,
     *                                      smtp_user, smtp_from_email, smtp_from_name.
     *                                      Optional: smtp_password (plain — omit to keep existing).
     */
    public function save(array $values): void
    {
        $current = $this->fetch();
        $passwordEnc = $current !== null ? (string) ($current['smtp_password_enc'] ?? '') : '';

        if (trim((string) ($values['smtp_password'] ?? '')) !== '') {
            $passwordEnc = (new CredentialService())->encrypt((string) $values['smtp_password']);
        }

        $connectionChanged = $current !== null && (
            (string) ($current['smtp_host'] ?? '') !== (string) ($values['smtp_host'] ?? '')
            || (int) ($current['smtp_port'] ?? 0) !== (int) ($values['smtp_port'] ?? 0)
            || (string) ($current['smtp_user'] ?? '') !== (string) ($values['smtp_user'] ?? '')
        );

        $lastTestStatus  = $connectionChanged ? 'not_tested' : (string) (($current['last_test_status'] ?? '') ?: 'not_tested');
        $lastTestMessage = $connectionChanged ? null : ($current['last_test_message'] ?? null);
        $lastTestedAt    = $connectionChanged ? null : ($current['last_tested_at'] ?? null);

        $db = Database::getInstance()->getConnection();

        if ($current === null) {
            $db->prepare(
                'INSERT INTO shz_smtp_settings
                    (smtp_host, smtp_port, smtp_encryption, smtp_user, smtp_password_enc,
                     smtp_from_email, smtp_from_name, last_test_status, last_test_message, last_tested_at)
                 VALUES
                    (:smtp_host, :smtp_port, :smtp_encryption, :smtp_user, :smtp_password_enc,
                     :smtp_from_email, :smtp_from_name, :last_test_status, :last_test_message, :last_tested_at)'
            )->execute([
                'smtp_host'         => $values['smtp_host'],
                'smtp_port'         => (int) $values['smtp_port'],
                'smtp_encryption'   => $values['smtp_encryption'],
                'smtp_user'         => $values['smtp_user'],
                'smtp_password_enc' => $passwordEnc,
                'smtp_from_email'   => $values['smtp_from_email'],
                'smtp_from_name'    => $values['smtp_from_name'],
                'last_test_status'  => $lastTestStatus,
                'last_test_message' => $lastTestMessage,
                'last_tested_at'    => $lastTestedAt,
            ]);

            return;
        }

        $db->prepare(
            'UPDATE shz_smtp_settings
             SET smtp_host = :smtp_host,
                 smtp_port = :smtp_port,
                 smtp_encryption = :smtp_encryption,
                 smtp_user = :smtp_user,
                 smtp_password_enc = :smtp_password_enc,
                 smtp_from_email = :smtp_from_email,
                 smtp_from_name = :smtp_from_name,
                 last_test_status = :last_test_status,
                 last_test_message = :last_test_message,
                 last_tested_at = :last_tested_at
             WHERE id = :id'
        )->execute([
            'smtp_host'         => $values['smtp_host'],
            'smtp_port'         => (int) $values['smtp_port'],
            'smtp_encryption'   => $values['smtp_encryption'],
            'smtp_user'         => $values['smtp_user'],
            'smtp_password_enc' => $passwordEnc,
            'smtp_from_email'   => $values['smtp_from_email'],
            'smtp_from_name'    => $values['smtp_from_name'],
            'last_test_status'  => $lastTestStatus,
            'last_test_message' => $lastTestMessage,
            'last_tested_at'    => $lastTestedAt,
            'id'                => (int) $current['id'],
        ]);
    }

    public function updateTestStatus(string $status, string $message): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE shz_smtp_settings
             SET last_test_status = :status,
                 last_test_message = :message,
                 last_tested_at = NOW()'
        )->execute(['status' => $status, 'message' => $message]);
    }

    public function isConfigured(): bool
    {
        $row = $this->fetch();

        return $row !== null
            && trim((string) ($row['smtp_host'] ?? '')) !== ''
            && trim((string) ($row['smtp_password_enc'] ?? '')) !== '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetch(): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM shz_smtp_settings ORDER BY id ASC LIMIT 1'
        );
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
