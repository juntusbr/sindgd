<?php

declare(strict_types=1);

namespace App\Services;

final class CsvImportParser
{
    /** @return list<list<string>> */
    public function parseContent(string $content): array
    {
        $lines = [];
        $handle = fopen('data://text/plain,' . rawurlencode($content), 'r');
        if ($handle === false) {
            return [];
        }

        $firstLine = fgets($handle);
        rewind($handle);
        $delimiter = ($firstLine !== false && substr_count($firstLine, ';') >= substr_count($firstLine, ',')) ? ';' : ',';

        while (($row = fgetcsv($handle, 4096, $delimiter)) !== false) {
            if ($row !== [null]) {
                $lines[] = array_map('trim', $row);
            }
        }
        fclose($handle);

        return $lines;
    }

    /**
     * @param list<string> $raw
     * @param array<string, string> $headerMap
     * @return list<string>
     */
    public function normalizeHeaders(array $raw, array $headerMap): array
    {
        return array_map(static function (string $col) use ($headerMap): string {
            $key = mb_strtolower(trim($col));
            return $headerMap[$key] ?? $key;
        }, $raw);
    }

    /**
     * @param list<list<string>> $rows
     * @param array<string, string> $headerMap
     */
    public function detectHeaderRowIndex(array $rows, array $headerMap, int $maxScanRows = 10): int
    {
        $canonicalHeaders = array_fill_keys(array_values($headerMap), true);
        $bestIndex = 0;
        $bestScore = -1;
        $limit = min(count($rows), max(1, $maxScanRows));

        for ($i = 0; $i < $limit; $i++) {
            $score = 0;
            foreach ($rows[$i] as $col) {
                $key = mb_strtolower(trim($col));
                if ($key === '') {
                    continue;
                }
                if (isset($headerMap[$key]) || isset($canonicalHeaders[$key])) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $i;
            }
        }

        return $bestScore > 0 ? $bestIndex : 0;
    }

    /**
     * @param list<list<string>> $rows
     * @param list<string> $headers
     * @return list<array<string, string>>
     */
    public function mapRows(array $rows, array $headers, int $firstDataLine = 2): array
    {
        $mapped = [];
        foreach ($rows as $i => $row) {
            $entry = [];
            foreach ($headers as $j => $key) {
                $entry[$key] = isset($row[$j]) ? trim($row[$j]) : '';
            }
            $entry['_line'] = (string) ($i + $firstDataLine);
            $mapped[] = $entry;
        }

        return $mapped;
    }
}
