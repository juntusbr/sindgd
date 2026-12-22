<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Agrupa linhas de boleto_email_logs para relatório imprimível (mesma lógica do modal: message_id).
 */
final class BoletoEmailHistoryReportService
{
    public function isOwnWritingAccountantName(string $name): bool
    {
        $normalized = $this->normalizeAccountantName($name);

        return preg_match('/escrita\s*propria/', $normalized) === 1;
    }

    /**
     * @param array<int, array<string, mixed>> $logRows
     * @return array{
     *     groups: array<int, array<string, mixed>>,
     *     summary: array<string, int>,
     *     log_line_count: int
     * }
     */
    public function build(array $logRows): array
    {
        $byKey = [];
        foreach ($logRows as $row) {
            $msgId = trim((string) ($row['message_id'] ?? ''));
            $key = $msgId !== '' ? 'm:' . $msgId : 'l:' . (int) ($row['id'] ?? 0);
            if (!isset($byKey[$key])) {
                $byKey[$key] = [];
            }
            $byKey[$key][] = $row;
        }

        $groups = [];
        $summary = [
            'emails_total' => 0,
            'emails_accountants' => 0,
            'emails_own_writing' => 0,
            'emails_company' => 0,
            'boletos_in_emails' => 0,
            'emails_sent' => 0,
            'emails_failed' => 0,
        ];

        foreach ($byKey as $rows) {
            usort($rows, static fn (array $a, array $b): int => strcmp(
                (string) ($a['protocol'] ?? ''),
                (string) ($b['protocol'] ?? '')
            ));
            $head = $rows[0];
            $category = $this->emailCategory($rows);
            $boletoCount = count($rows);
            $status = (string) ($head['status'] ?? '');

            $summary['emails_total']++;
            $summary['boletos_in_emails'] += $boletoCount;
            if ($status === 'sent') {
                $summary['emails_sent']++;
            } elseif ($status === 'failed') {
                $summary['emails_failed']++;
            }

            match ($category) {
                'own_writing' => $summary['emails_own_writing']++,
                'accountants' => $summary['emails_accountants']++,
                default => $summary['emails_company']++,
            };

            $protocols = array_values(array_filter(array_map(
                static fn (array $r): string => trim((string) ($r['protocol'] ?? '')),
                $rows
            )));
            $companies = array_values(array_unique(array_filter(array_map(
                static fn (array $r): string => trim((string) ($r['razao_social'] ?? '')),
                $rows
            ))));

            $accountantNames = array_values(array_unique(array_filter(array_map(
                static fn (array $r): string => trim((string) ($r['accountant_name'] ?? '')),
                $rows
            ))));

            $groups[] = [
                'created_at' => (string) ($head['created_at'] ?? ''),
                'recipient_email_masked' => (string) ($head['recipient_email_masked'] ?? ''),
                'recipient_name' => (string) ($head['recipient_name'] ?? ''),
                'subject' => (string) ($head['subject'] ?? ''),
                'status' => $status,
                'error_message' => (string) ($head['error_message'] ?? ''),
                'accountant_label' => $accountantNames !== [] ? implode(', ', $accountantNames) : '—',
                'boleto_count' => $boletoCount,
                'protocols_label' => implode(', ', array_slice($protocols, 0, 12))
                    . (count($protocols) > 12 ? '… (+' . (count($protocols) - 12) . ')' : ''),
                'companies_label' => implode('; ', array_slice($companies, 0, 3))
                    . (count($companies) > 3 ? '…' : ''),
                'category' => $category,
                'category_label' => match ($category) {
                    'own_writing' => 'Escrita própria',
                    'accountants' => 'Escritório',
                    default => 'Contribuinte / outro',
                },
            ];
        }

        usort($groups, static function (array $a, array $b): int {
            $cmp = strcmp((string) $b['created_at'], (string) $a['created_at']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['subject'], (string) $b['subject']);
        });

        return [
            'groups' => $groups,
            'summary' => $summary,
            'log_line_count' => count($logRows),
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function emailCategory(array $rows): string
    {
        $hasOwnWriting = false;
        $hasAccountant = false;

        foreach ($rows as $row) {
            $name = trim((string) ($row['accountant_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            if ($this->isOwnWritingAccountantName($name)) {
                $hasOwnWriting = true;
            } else {
                $hasAccountant = true;
            }
        }

        if ($hasOwnWriting) {
            return 'own_writing';
        }
        if ($hasAccountant) {
            return 'accountants';
        }

        return 'company';
    }

    private function normalizeAccountantName(string $value): string
    {
        if (class_exists(\Normalizer::class)) {
            $value = (string) \Normalizer::normalize($value, \Normalizer::FORM_D);
        }

        return strtolower((string) preg_replace('/[\x{0300}-\x{036f}]/u', '', $value));
    }
}