<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\Roles;
use PDO;
use RuntimeException;
use Throwable;

final class InvitationSecondFactorService
{
    /** @var callable(string, string, string): void */
    private $codeSender;

    public function __construct(
        private ?PDO $pdo = null,
        private ?TwoFactorCodeService $codeService = null,
        ?callable $codeSender = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->codeService ??= new TwoFactorCodeService();
        $this->codeSender = $codeSender ?? static function (string $email, string $name, string $code): void {
            (new AuthMailerService())->send2faCode($email, $name, $code);
        };
    }

    /** @return array{delivery_failed: bool} */
    public function issue(int $userId, int $credentialVersion): array
    {
        $this->pdo->beginTransaction();

        try {
            $statement = $this->pdo->prepare(
                'SELECT users.id, users.tenant_id, users.name, users.email, users.role, users.status,
                        users.credential_version, users.credential_activated_at,
                        tenants.status AS tenant_status
                 FROM users
                 LEFT JOIN tenants ON tenants.id = users.tenant_id
                 WHERE users.id = :id
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute(['id' => $userId]);
            $user = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$this->isEligible($user, $credentialVersion)) {
                throw new RuntimeException('invitation_second_factor_target_ineligible');
            }

            $code = $this->codeService->generate();
            $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')
                ->execute(['user_id' => $userId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
                 VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
            );
            $insert->execute([
                'user_id' => $userId,
                'code_hash' => $this->codeService->digest($code),
            ]);
            $challengeId = (int) $this->pdo->lastInsertId();

            $audit = $this->pdo->prepare(
                'INSERT INTO audit_logs
                    (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
                 VALUES
                    (:tenant_id, :user_id, NULL, :action, :entity_type, :entity_id, NULL, :new_values)'
            );
            $audit->execute([
                'tenant_id' => $user['tenant_id'] === null ? null : (int) $user['tenant_id'],
                'user_id' => $userId,
                'action' => 'INVITATION_TWO_FACTOR_ISSUED',
                'entity_type' => 'user_2fa_codes',
                'entity_id' => $challengeId,
                'new_values' => json_encode([
                    'result' => 'challenge_issued',
                    'source' => 'invitation_acceptance',
                    'credential_version' => $credentialVersion,
                    'expires_in_seconds' => 600,
                ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        try {
            ($this->codeSender)((string) $user['email'], (string) $user['name'], $code);
            return ['delivery_failed' => false];
        } catch (Throwable $exception) {
            Logger::write('Invitation 2FA code email failed', 'ERROR', [
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'error_class' => $exception::class,
            ]);
            return ['delivery_failed' => true];
        }
    }

    /** @param array<string, mixed>|false $user */
    private function isEligible(array|false $user, int $credentialVersion): bool
    {
        if (
            !$user
            || (int) ($user['status'] ?? 0) !== 1
            || ($user['credential_activated_at'] ?? null) === null
            || (int) ($user['credential_version'] ?? -1) !== $credentialVersion
        ) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if ($role === Roles::SUPER_ADMIN) {
            return $user['tenant_id'] === null;
        }

        return in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true)
            && (int) ($user['tenant_id'] ?? 0) > 0
            && (int) ($user['tenant_status'] ?? 0) === 1;
    }
}
