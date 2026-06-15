<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use InvalidArgumentException;

final class CnabSicoob240ReturnService
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_SICOOB_CNAB240;

    /**
     * @return array{hash:string, items:array<int, array<string, mixed>>}
     */
    public function parse(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = array_values(array_filter(explode("\n", $content), static fn (string $line): bool => trim($line) !== ''));

        if ($lines === []) {
            throw new InvalidArgumentException('Arquivo de retorno vazio.');
        }

        foreach ($lines as $index => $line) {
            if (strlen($line) !== 240) {
                throw new InvalidArgumentException('Arquivo de retorno deve ter linhas com 240 posições.');
            }

            if (substr($line, 0, 3) !== BankProviderRegistry::FEBRABAN_SICOOB) {
                throw new InvalidArgumentException(sprintf(
                    'Arquivo de retorno não pertence ao banco %s.',
                    BankProviderRegistry::cnabValidationLabel(BankProviderRegistry::FEBRABAN_SICOOB)
                ));
            }
        }

        $items = [];
        $lastKey = null;

        foreach ($lines as $line) {
            if (substr($line, 7, 1) !== '3') {
                continue;
            }

            $segment = substr($line, 13, 1);

            if ($segment === 'T') {
                $item = $this->parseSegmentT($line);
                $items[] = $item;
                $lastKey = array_key_last($items);
                continue;
            }

            if ($segment === 'U' && $lastKey !== null) {
                $items[$lastKey] = array_merge($items[$lastKey], $this->parseSegmentU($line));
                continue;
            }

            if ($segment === 'P') {
                $items[] = $this->parseSegmentPAsReturn($line);
                $lastKey = array_key_last($items);
            }
        }

        $items = array_values(array_filter($items, static fn (array $item): bool => trim((string) ($item['nosso_numero'] ?? '')) !== ''));

        if ($items === []) {
            throw new InvalidArgumentException('Nenhum item de retorno foi identificado no arquivo.');
        }

        foreach ($items as $index => $item) {
            $items[$index]['occurrence_code'] = (string) ($item['occurrence_code'] ?? '06');
            $items[$index]['occurrence_description'] = $this->occurrenceDescription((string) $items[$index]['occurrence_code']);
            $items[$index]['paid_amount'] = round((float) ($item['paid_amount'] ?? 0), 2);
            $items[$index]['paid_at'] = (string) ($item['paid_at'] ?? date('Y-m-d'));
        }

        return [
            'hash' => hash('sha256', $content),
            'items' => $items,
        ];
    }

    /**
     * Segmento T de retorno CNAB 240. Posições usadas de forma conservadora para fundação validável.
     */
    private function parseSegmentT(string $line): array
    {
        return [
            'nosso_numero' => $this->digits(substr($line, 37, 20)),
            'protocol' => trim(substr($line, 57, 15)),
            'due_date' => $this->dateFromCnab(substr($line, 73, 8)),
            'amount_original' => $this->money(substr($line, 81, 15)),
            'occurrence_code' => $this->digits(substr($line, 15, 2)),
        ];
    }

    /**
     * Segmento U contém valores liquidados e data da ocorrência/liquidação.
     */
    private function parseSegmentU(string $line): array
    {
        $paidAt = $this->dateFromCnab(substr($line, 137, 8));

        return [
            'paid_amount' => $this->money(substr($line, 77, 15)),
            'paid_at' => $paidAt ?: date('Y-m-d'),
            'occurrence_code' => $this->digits(substr($line, 15, 2)),
        ];
    }

    /**
     * Fallback para arquivos de fundação gerados pelo próprio SindG, útil em homologação interna.
     */
    private function parseSegmentPAsReturn(string $line): array
    {
        return [
            'nosso_numero' => $this->digits(substr($line, 37, 20)),
            'protocol' => trim(substr($line, 61, 15)),
            'due_date' => $this->dateFromCnab(substr($line, 76, 8)),
            'paid_amount' => $this->money(substr($line, 84, 15)),
            'paid_at' => date('Y-m-d'),
            'occurrence_code' => $this->digits(substr($line, 15, 2)) ?: '06',
        ];
    }

    private function occurrenceDescription(string $code): string
    {
        return match ($code) {
            '06' => 'Liquidação normal',
            '09' => 'Baixa automática',
            '10' => 'Baixa solicitada',
            '17' => 'Liquidação após baixa',
            default => 'Ocorrência bancária ' . ($code !== '' ? $code : 'não informada'),
        };
    }

    private function money(string $value): float
    {
        $digits = $this->digits($value);
        return round(((int) $digits) / 100, 2);
    }

    private function dateFromCnab(string $value): ?string
    {
        $digits = $this->digits($value);

        if (strlen($digits) !== 8 || $digits === '00000000') {
            return null;
        }

        $day = (int) substr($digits, 0, 2);
        $month = (int) substr($digits, 2, 2);
        $year = (int) substr($digits, 4, 4);

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    private function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }
}
