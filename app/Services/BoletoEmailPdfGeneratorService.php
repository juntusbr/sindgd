<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

final class BoletoEmailPdfGeneratorService
{
    public function __construct(
        private BoletoSecondCopyDataService $dataService = new BoletoSecondCopyDataService(),
        private BoletoSecondCopyViewRenderer $renderer = new BoletoSecondCopyViewRenderer(),
    ) {
    }

    /**
     * @param array<int, int> $boletoIds
     */
    public function generateForBoletoIds(int $tenantId, array $boletoIds, string $referenceDate): string
    {
        $boletoIds = array_values(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));
        if ($boletoIds === []) {
            throw new RuntimeException('Nenhum boleto informado para gerar PDF.');
        }

        $style = '';
        $sheets = [];

        foreach ($boletoIds as $boletoId) {
            $data = $this->dataService->build($boletoId, $tenantId, $referenceDate);
            if ($data === null) {
                continue;
            }

            $html = $this->renderer->render($data, [], true);
            $html = $this->renderer->rewriteLocalAssetUrls($html);
            $parts = $this->renderer->extractStyleAndSheet($html);
            if ($style === '' && $parts['style'] !== '') {
                $style = $parts['style'];
            }
            if ($parts['sheet'] !== '') {
                $sheets[] = $parts['sheet'];
            }
        }

        if ($sheets === []) {
            throw new RuntimeException('Nenhuma segunda via válida para gerar PDF.');
        }

        $document = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>'
            . $style
            . "\nmain.sheet,.sheet{page-break-after:always;break-after:page}main.sheet:last-child,.sheet:last-child{page-break-after:auto;break-after:auto}"
            . '</style></head><body>' . implode('', $sheets) . '</body></html>';

        $projectRoot = dirname(__DIR__, 2);
        $document = $this->renderer->rewriteLocalAssetUrls($document, $projectRoot . '/public');

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('chroot', $projectRoot);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setDefaultMediaType('dompdf');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($document);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $output = $dompdf->output();
        if ($output === '') {
            Logger::write('PDF de boletos em lote veio vazio', 'ERROR', [
                'tenant_id' => $tenantId,
                'boleto_ids' => $boletoIds,
            ]);
            throw new RuntimeException('Falha ao renderizar PDF dos boletos.');
        }

        return $output;
    }
}