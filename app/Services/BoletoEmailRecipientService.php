<?php

declare(strict_types=1);

namespace App\Services;

use App\Security\DataMasker;

final class BoletoEmailRecipientService
{
    /**
     * @return array<int, array{email:string, source:string, source_group:string}>
     */
    public function recipients(array $row, array $settings): array
    {
        $recipients = [];
        $preference = (string) ($settings['email_recipient'] ?? 'company');

        if ($preference === 'accountant') {
            foreach ($this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary')) as $email) {
                $recipients[] = ['email' => $email, 'source' => 'Escritório', 'source_group' => 'accountant'];
            }
            if ((int) ($settings['include_company_copy'] ?? 0) === 1) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $recipients[] = ['email' => $email, 'source' => 'Cópia contribuinte', 'source_group' => 'company_copy'];
                }
            }
            if ($recipients === []) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $recipients[] = ['email' => $email, 'source' => 'Contribuinte (fallback)', 'source_group' => 'company'];
                }
            }
        } else {
            foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                $recipients[] = ['email' => $email, 'source' => 'Contribuinte', 'source_group' => 'company'];
            }
        }

        $seen = [];
        return array_values(array_filter($recipients, static function (array $recipient) use (&$seen): bool {
            $email = mb_strtolower(trim((string) $recipient['email']));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
                return false;
            }
            $seen[$email] = true;
            return true;
        }));
    }

    public function buildPreview(
        array $rows,
        array $settings,
        int $limit,
        bool $consolidateByAccountant = false,
        bool $sendGroupedPdf = false
    ): array {
        $sendable = [];
        $ignored = [];
        $usingAccountant = 0;
        $usingCompany = 0;
        $usingCompanyCopy = 0;
        $recipientKeys = [];
        $accountantBoletosByEmail = [];
        $accountantEmailSends = 0;

        foreach ($rows as $row) {
            $recipients = $this->recipients($row, $settings);
            if ($recipients === []) {
                $ignored[] = [
                    'boleto_id' => (int) $row['id'],
                    'company_id' => (int) ($row['company_id'] ?? 0),
                    'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                    'protocol' => (string) ($row['protocol'] ?? ''),
                    'contribuinte' => (string) ($row['razao_social'] ?? ''),
                    'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')) ?? '',
                    'reason' => $this->skipReason($row, $settings),
                ];
                continue;
            }

            foreach ($recipients as $recipient) {
                $sourceGroup = (string) ($recipient['source_group'] ?? '');
                $email = mb_strtolower(trim((string) ($recipient['email'] ?? '')));
                $consolidateKey = ($consolidateByAccountant || $sendGroupedPdf) && $sourceGroup === 'accountant';
                $recipientKey = $consolidateKey
                    ? 'accountant|' . $email
                    : 'single|' . (int) $row['id'] . '|' . $email;
                if (isset($recipientKeys[$recipientKey])) {
                    continue;
                }
                $recipientKeys[$recipientKey] = true;

                if ($sourceGroup === 'accountant') {
                    $usingAccountant++;
                    if ($sendGroupedPdf) {
                        $accountantBoletosByEmail[$email] = ($accountantBoletosByEmail[$email] ?? 0) + 1;
                    }
                } elseif ($sourceGroup === 'company_copy') {
                    $usingCompanyCopy++;
                } else {
                    $usingCompany++;
                }
            }

            $sendable[] = [
                'boleto_id' => (int) $row['id'],
                'company_id' => (int) ($row['company_id'] ?? 0),
                'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                'accountant_name' => trim((string) ($row['accountant_name'] ?? '')) !== ''
                    ? (string) $row['accountant_name']
                    : 'Sem escritório',
                'protocol' => (string) ($row['protocol'] ?? ''),
                'contribuinte' => (string) ($row['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')) ?? '',
                'due_date' => (string) ($row['due_date'] ?? ''),
                'amount_original' => $row['amount_original'] ?? 0,
                'exercise_year' => (string) ($row['exercise_year'] ?? ''),
                'contribution_type_description' => (string) ($row['contribution_type_description'] ?? ''),
                'recipients' => array_map(static fn (array $recipient): array => [
                    'email' => DataMasker::maskEmail((string) $recipient['email']) ?? '',
                    'source' => (string) $recipient['source'],
                ], $recipients),
            ];
        }

        $uniqueAccountantInboxes = count($accountantBoletosByEmail);
        if ($sendGroupedPdf && $accountantBoletosByEmail !== []) {
            $planner = new BoletoEmailBundleShipmentPlanner();
            foreach ($accountantBoletosByEmail as $count) {
                $accountantEmailSends += $planner->estimateEmailCount(range(1, max(1, $count)));
            }
        }

        $recipientCount = $usingAccountant + $usingCompany + $usingCompanyCopy;
        if ($sendGroupedPdf) {
            $recipientCount = max($accountantEmailSends, $uniqueAccountantInboxes) + $usingCompany + $usingCompanyCopy;
        } elseif ($consolidateByAccountant) {
            $recipientCount = count(array_filter(
                array_keys($recipientKeys),
                static fn (string $key): bool => str_starts_with($key, 'accountant|')
            )) + $usingCompany + $usingCompanyCopy;
        }

        return [
            'total_open_partial' => count($rows),
            'will_send' => count($sendable),
            'recipient_count' => $recipientCount,
            'using_accountant' => $usingAccountant,
            'using_company' => $usingCompany,
            'using_company_copy' => $usingCompanyCopy,
            'consolidate_by_accountant' => $consolidateByAccountant ? 1 : 0,
            'send_grouped_pdf' => $sendGroupedPdf ? 1 : 0,
            'estimated_accountant_emails' => $accountantEmailSends,
            'unique_accountant_inboxes' => $uniqueAccountantInboxes,
            'emails_estimated' => $sendGroupedPdf ? $recipientCount : ($consolidateByAccountant ? $recipientCount : null),
            'ignored_count' => count($ignored),
            'without_any_email' => count($ignored),
            'capped_at' => $limit,
            'sendable_preview' => array_slice($sendable, 0, 30),
            'ignored_preview' => array_slice($ignored, 0, 30),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function parseEmailList(string $value): array
    {
        return $this->uniqueValidEmails(preg_split('/[;,]+/', $value) ?: []);
    }

    /**
     * @return array<int, string>
     */
    private function companyEmails(array $row, string $policy): array
    {
        $fields = $policy === 'all' ? ['email_1', 'email_2', 'email_3'] : [$policy];
        return $this->validEmailsFromFields($row, $fields);
    }

    /**
     * @return array<int, string>
     */
    private function accountantEmails(array $row, string $policy): array
    {
        // Escritório inativo nunca é usado como destinatário, mesmo com e-mail cadastrado —
        // trata como "sem e-mail de escritório", acionando o fallback pro contribuinte já existente.
        if ((int) ($row['accountant_status'] ?? 1) !== 1) {
            return [];
        }

        $contacts = array_filter(array_map('trim', explode(',', (string) ($row['accountant_contact_emails'] ?? ''))));
        $general = trim((string) ($row['accountant_general_email'] ?? $row['accountant_email'] ?? ''));
        if ($policy === 'general') {
            return $this->uniqueValidEmails([$general]);
        }
        if ($policy === 'all') {
            return $this->uniqueValidEmails([...$contacts, $general]);
        }
        return $this->uniqueValidEmails([$contacts[0] ?? $general]);
    }

    /**
     * @param array<int, string> $fields
     * @return array<int, string>
     */
    private function validEmailsFromFields(array $row, array $fields): array
    {
        $emails = [];
        foreach ($fields as $field) {
            $emails[] = (string) ($row[$field] ?? '');
        }
        return $this->uniqueValidEmails($emails);
    }

    /**
     * @param array<int, string> $emails
     * @return array<int, string>
     */
    private function uniqueValidEmails(array $emails): array
    {
        $result = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = $email;
            }
        }
        return array_values($result);
    }

    private function skipReason(array $row, array $settings): string
    {
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            $accountant = $this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary'));
            $company = $this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1'));
            if ($accountant === [] && $company === []) {
                $accountantInactive = (int) ($row['accountant_status'] ?? 1) !== 1;
                return $accountantInactive
                    ? 'Escritório inativo (e-mail ignorado) e sem e-mail válido no contribuinte.'
                    : 'Sem e-mail válido no escritório e no contribuinte.';
            }
            return 'E-mails encontrados são inválidos ou duplicados.';
        }

        return 'Sem e-mail válido no contribuinte conforme a política selecionada.';
    }
}
