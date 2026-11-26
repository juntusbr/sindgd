<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\DataMasker;
use PDO;

final class MailingOptOutService
{
    /** @return array<string, mixed> */
    public function process(string $token): array
    {
        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return [
                'http_status' => 422,
                'title' => 'Link de descadastro inválido',
                'message' => 'Não foi possível validar este link de descadastro.',
                'detail' => 'Confira se o endereço foi copiado completo ou solicite um novo contato ao sindicato.',
                'privacy_url' => '',
            ];
        }

        $pdo = Database::getInstance()->getConnection();
        $row = $this->queueRow($pdo, $token);
        if ($row === null) {
            return [
                'http_status' => 404,
                'title' => 'Link de descadastro não encontrado',
                'message' => 'Este link não foi localizado na fila de campanhas do sindicato.',
                'detail' => 'O link pode ter expirado, sido removido ou não pertencer a uma campanha válida.',
                'privacy_url' => '',
            ];
        }

        $startedTransaction = $this->beginTransaction($pdo);

        try {
            $email = strtolower(trim((string) $row['recipient_email']));
            $pdo->prepare(
                'INSERT INTO mailing_opt_outs
                    (tenant_id, company_id, email_hash, email_masked, reason, source)
                 VALUES
                    (:tenant_id, :company_id, :email_hash, :email_masked, :reason, "recipient")
                 ON DUPLICATE KEY UPDATE
                    company_id = VALUES(company_id),
                    reason = VALUES(reason),
                    source = VALUES(source),
                    opted_out_at = NOW()'
            )->execute([
                'tenant_id' => (int) $row['tenant_id'],
                'company_id' => $row['company_id'] !== null ? (int) $row['company_id'] : null,
                'email_hash' => hash('sha256', $email),
                'email_masked' => DataMasker::maskEmail($email),
                'reason' => 'Descadastro solicitado pelo link do e-mail.',
            ]);

            $pdo->prepare(
                'UPDATE mailing_email_queue
                    SET status = "opted_out"
                  WHERE opt_out_token = :token
                    AND status <> "sent"'
            )->execute(['token' => $token]);

            if ($startedTransaction) {
                $pdo->commit();
            }
        } catch (\Throwable $exception) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }

        return [
            'http_status' => 200,
            'title' => 'Descadastro concluído',
            'message' => 'Este e-mail foi removido das próximas campanhas digitais deste sindicato.',
            'detail' => 'Comunicações obrigatórias de cobrança, segurança, atendimento ou obrigações legais podem continuar ocorrendo quando aplicável.',
            'privacy_url' => $this->privacyUrlForTenant($pdo, (int) $row['tenant_id']),
        ];
    }

    /** @return array<string, mixed>|null */
    private function queueRow(PDO $pdo, string $token): ?array
    {
        $statement = $pdo->prepare(
            'SELECT id, tenant_id, company_id, recipient_email
               FROM mailing_email_queue
              WHERE opt_out_token = :token
              LIMIT 1'
        );
        $statement->execute(['token' => $token]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function privacyUrlForTenant(PDO $pdo, int $tenantId): string
    {
        $statement = $pdo->prepare(
            'SELECT subdominio
               FROM tenants
              WHERE id = :tenant_id
                AND status = 1
              LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $slug = (string) ($statement->fetchColumn() ?: '');
        $slug = strtolower(trim($slug));

        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $slug)) {
            return '';
        }

        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $path = '/privacidade/?tenant=' . rawurlencode($slug);

        return ($baseUrl !== '' ? $baseUrl : '') . $path;
    }

    private function beginTransaction(PDO $pdo): bool
    {
        if ($pdo->inTransaction()) {
            return false;
        }

        $pdo->beginTransaction();
        return true;
    }
}
