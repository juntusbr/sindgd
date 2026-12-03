<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Agrupa boletos em anexos PDF (100 por padrão, 50 se necessário)
 * e em disparos SMTP respeitando 20 MB de anexos por e-mail.
 */
final class BoletoEmailPdfShipmentPlanner
{
    public const MAX_ATTACHMENT_BYTES_PER_EMAIL = 20_971_520; // 20 MiB
    public const BOLETOS_PER_PDF_DEFAULT = 100;
    public const BOLETOS_PER_PDF_SMALL = 50;

    public function __construct(
        private BoletoEmailPdfGeneratorService $pdfGenerator = new BoletoEmailPdfGeneratorService(),
    ) {
    }

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, array{
     *     part:int,
     *     total_parts:int,
     *     attachments:array<int, array{filename:string, content:string, boleto_ids:array<int,int>}>,
     *     total_bytes:int
     * }>
     */
    public function plan(int $tenantId, array $boletoIds, string $referenceDate): array
    {
        $boletoIds = array_values(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));
        if ($boletoIds === []) {
            return [];
        }

        $pdfChunks = $this->buildPdfChunks($tenantId, $boletoIds, $referenceDate, self::BOLETOS_PER_PDF_DEFAULT);
        $shipments = $this->packIntoEmails($pdfChunks);

        return $this->withPartLabels($shipments);
    }

    /**
     * Estimativa de e-mails ao escritório (prévia), assumindo ~90 KB por boleto.
     *
     * @param array<int, int> $boletoIds
     */
    public function estimateEmailCount(array $boletoIds, int $avgBytesPerBoleto = 90_000): int
    {
        $count = count(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));
        if ($count === 0) {
            return 0;
        }

        $bytesPerPdf = min(self::MAX_ATTACHMENT_BYTES_PER_EMAIL, self::BOLETOS_PER_PDF_DEFAULT * max(1, $avgBytesPerBoleto));
        $pdfCount = (int) ceil($count / self::BOLETOS_PER_PDF_DEFAULT);
        $totalBytes = $count * max(1, $avgBytesPerBoleto);
        $pdfsPerEmail = max(1, (int) floor(self::MAX_ATTACHMENT_BYTES_PER_EMAIL / max(1, $bytesPerPdf)));

        return (int) ceil($pdfCount / $pdfsPerEmail) ?: (int) ceil($totalBytes / self::MAX_ATTACHMENT_BYTES_PER_EMAIL) ?: 1;
    }

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, array{filename:string, content:string, boleto_ids:array<int,int>, bytes:int}>
     */
    private function buildPdfChunks(int $tenantId, array $boletoIds, string $referenceDate, int $chunkSize): array
    {
        $chunkSize = max(1, $chunkSize);
        $chunks = [];

        foreach (array_chunk($boletoIds, $chunkSize) as $ids) {
            $chunks = [...$chunks, ...$this->buildPdfChunk($tenantId, $ids, $referenceDate, $chunkSize)];
        }

        return $chunks;
    }

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, array{filename:string, content:string, boleto_ids:array<int,int>, bytes:int}>
     */
    private function buildPdfChunk(int $tenantId, array $boletoIds, string $referenceDate, int $chunkSize): array
    {
        if ($boletoIds === []) {
            return [];
        }

        try {
            $content = $this->pdfGenerator->generateForBoletoIds($tenantId, $boletoIds, $referenceDate);
        } catch (RuntimeException $e) {
            if (count($boletoIds) > 1 && $chunkSize > 1) {
                $nextSize = $chunkSize > self::BOLETOS_PER_PDF_SMALL ? self::BOLETOS_PER_PDF_SMALL : max(1, (int) floor($chunkSize / 2));

                return array_merge(
                    $this->buildPdfChunk($tenantId, array_slice($boletoIds, 0, (int) ceil(count($boletoIds) / 2)), $referenceDate, $nextSize),
                    $this->buildPdfChunk($tenantId, array_slice($boletoIds, (int) ceil(count($boletoIds) / 2)) ?: [], $referenceDate, $nextSize)
                );
            }

            throw $e;
        }

        $bytes = strlen($content);
        if ($bytes > self::MAX_ATTACHMENT_BYTES_PER_EMAIL && count($boletoIds) > 1) {
            $nextSize = $chunkSize > self::BOLETOS_PER_PDF_SMALL ? self::BOLETOS_PER_PDF_SMALL : max(1, (int) floor($chunkSize / 2));
            $mid = (int) ceil(count($boletoIds) / 2);

            return array_merge(
                $this->buildPdfChunk($tenantId, array_slice($boletoIds, 0, $mid), $referenceDate, $nextSize),
                $this->buildPdfChunk($tenantId, array_slice($boletoIds, $mid), $referenceDate, $nextSize)
            );
        }

        if ($bytes > self::MAX_ATTACHMENT_BYTES_PER_EMAIL) {
            throw new RuntimeException('Um único PDF de boletos ultrapassou 20 MB. Reduza o lote ou use impressão avulsa.');
        }

        $first = $boletoIds[0];
        $last = $boletoIds[array_key_last($boletoIds)];

        return [[
            'filename' => sprintf('boletos_%05d-%05d.pdf', $first, $last),
            'content' => $content,
            'boleto_ids' => $boletoIds,
            'bytes' => $bytes,
        ]];
    }

    /**
     * @param array<int, array{filename:string, content:string, boleto_ids:array<int,int>, bytes:int}> $pdfChunks
     * @return array<int, array{attachments:array<int, array{filename:string, content:string, boleto_ids:array<int,int>}>, total_bytes:int}>
     */
    private function packIntoEmails(array $pdfChunks): array
    {
        if ($pdfChunks === []) {
            return [];
        }

        $shipments = [];
        $current = ['attachments' => [], 'total_bytes' => 0];

        foreach ($pdfChunks as $chunk) {
            $wouldExceed = $current['attachments'] !== []
                && ($current['total_bytes'] + $chunk['bytes']) > self::MAX_ATTACHMENT_BYTES_PER_EMAIL;

            if ($wouldExceed) {
                $shipments[] = $current;
                $current = ['attachments' => [], 'total_bytes' => 0];
            }

            $current['attachments'][] = [
                'filename' => $chunk['filename'],
                'content' => $chunk['content'],
                'boleto_ids' => $chunk['boleto_ids'],
            ];
            $current['total_bytes'] += $chunk['bytes'];
        }

        if ($current['attachments'] !== []) {
            $shipments[] = $current;
        }

        return $shipments;
    }

    /**
     * @param array<int, array{attachments:array<int, array{filename:string, content:string, boleto_ids:array<int,int>}>, total_bytes:int}> $shipments
     * @return array<int, array{
     *     part:int,
     *     total_parts:int,
     *     attachments:array<int, array{filename:string, content:string, boleto_ids:array<int,int>}>,
     *     total_bytes:int
     * }>
     */
    private function withPartLabels(array $shipments): array
    {
        $totalParts = count($shipments);
        $labeled = [];

        foreach ($shipments as $index => $shipment) {
            $labeled[] = [
                'part' => $index + 1,
                'total_parts' => $totalParts,
                'attachments' => $shipment['attachments'],
                'total_bytes' => $shipment['total_bytes'],
            ];
        }

        return $labeled;
    }
}