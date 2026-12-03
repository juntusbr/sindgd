<?php

declare(strict_types=1);

namespace App\Services;

final class BoletoDispatchBatchService
{
    /**
     * Agrupa itens na ordem recebida: um lote não mistura escritórios e respeita o tamanho máximo.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array{batch_index:int, label:string, accountant_id:int, accountant_name:string, item_count:int}>
     */
    public function planByAccountant(array $rows, int $chunkSize = 100): array
    {
        $chunkSize = max(1, $chunkSize);
        if ($rows === []) {
            return [];
        }

        $batches = [];
        $chunk = [];
        $chunkAccountantId = 0;
        $chunkAccountantName = 'Sem escritório';

        $flush = function () use (&$batches, &$chunk, &$chunkAccountantId, &$chunkAccountantName): void {
            if ($chunk === []) {
                return;
            }

            $batches[] = [
                'accountant_id' => $chunkAccountantId,
                'accountant_name' => $chunkAccountantName,
                'item_count' => count($chunk),
            ];
            $chunk = [];
        };

        foreach ($rows as $row) {
            $accountantId = (int) ($row['accountant_id'] ?? 0);
            $accountantName = $this->accountantLabel($row);
            if ($chunk !== [] && ($accountantId !== $chunkAccountantId || count($chunk) >= $chunkSize)) {
                $flush();
            }

            if ($chunk === []) {
                $chunkAccountantId = $accountantId;
                $chunkAccountantName = $accountantName;
            }

            $chunk[] = $row;
            if (count($chunk) >= $chunkSize) {
                $flush();
            }
        }

        $flush();

        $total = count($batches);
        foreach ($batches as $index => &$batch) {
            $batch['batch_index'] = $index;
            $batch['label'] = sprintf('%d / %d', $index + 1, $total);
        }
        unset($batch);

        return $batches;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{accountant_id:int, accountant_name:string, accountant_mixed:bool}
     */
    public function summarizeAccountantSlice(array $items): array
    {
        if ($items === []) {
            return [
                'accountant_id' => 0,
                'accountant_name' => '—',
                'accountant_mixed' => false,
            ];
        }

        $firstId = (int) ($items[0]['accountant_id'] ?? 0);
        $firstName = $this->accountantLabel($items[0]);
        $last = $items[array_key_last($items)];
        $lastId = (int) ($last['accountant_id'] ?? 0);

        if ($firstId !== $lastId) {
            return [
                'accountant_id' => 0,
                'accountant_name' => 'Vários escritórios',
                'accountant_mixed' => true,
            ];
        }

        return [
            'accountant_id' => $firstId,
            'accountant_name' => $firstName,
            'accountant_mixed' => false,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function accountantLabel(array $row): string
    {
        $name = trim((string) ($row['accountant_name'] ?? ''));

        return $name !== '' ? $name : 'Sem escritório';
    }
}