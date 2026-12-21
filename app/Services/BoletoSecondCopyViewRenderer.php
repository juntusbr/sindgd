<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use App\Core\Logger;

/**
 * Contexto ($this) usado pelos templates em views/boletos/templates/*.php.
 */
final class BoletoSecondCopyViewRenderer
{
  /**
   * @return array<string, string>
   */
    public function extractStyleAndSheet(string $html): array
    {
        $style = '';
        if (preg_match('/<style>(.*?)<\/style>/is', $html, $matches) === 1) {
            $style = (string) $matches[1];
        }

        $sheet = '';
        if (preg_match('/<main class="sheet">.*?<\/main>/is', $html, $matches) === 1) {
            $sheet = (string) $matches[0];
        }

        return ['style' => $style, 'sheet' => $sheet];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(array $data, array $user = [], bool $forDompdf = false): string
    {
        if ($forDompdf) {
            $data['render'] = ['dompdf' => true];
        }
        ob_start();
        require $this->templatePath($data);
        return (string) ob_get_clean();
    }

  /** Converte caminhos web (/uploads, /assets) em arquivos locais legíveis pelo Dompdf. */
    public function rewriteLocalAssetUrls(string $html, ?string $publicRoot = null): string
    {
        $publicRoot = $publicRoot ?? dirname(__DIR__, 2) . '/public';
        $publicRoot = rtrim(str_replace('\\', '/', $publicRoot), '/');

        return (string) preg_replace_callback(
            '/\s(src|href)=(["\'])(\/[^"\']+)\2/i',
            static function (array $matches) use ($publicRoot): string {
                $attribute = $matches[1];
                $quote = $matches[2];
                $webPath = $matches[3];
                if (str_starts_with($webPath, '//')) {
                    return $matches[0];
                }
                $localPath = $publicRoot . $webPath;
                if (!is_file($localPath)) {
                    return $matches[0];
                }
                $resolved = str_replace('\\', '/', realpath($localPath) ?: $localPath);

                return ' ' . $attribute . '=' . $quote . $resolved . $quote;
            },
            $html
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function templatePath(array $data): string
    {
        $method = (string) ($data['boleto']['bank_registration_method'] ?? '');
        $bankCode = preg_replace('/\D+/', '', (string) ($data['boleto']['bank_code_febraban'] ?? '')) ?? '';
        if ($method === 'caixa_sitcs' || $bankCode === '104') {
            $path = dirname(__DIR__, 2) . '/views/boletos/templates/caixa_sitcs_grcsu.php';
            if (is_file($path)) {
                return $path;
            }
        }

        $templateKey = preg_replace('/[^a-z0-9_\-]/i', '', (string) ($data['boleto']['boleto_template_key'] ?? 'legacy_a4'));
        $templateKey = $templateKey !== '' ? $templateKey : 'legacy_a4';
        $path = dirname(__DIR__, 2) . '/views/boletos/templates/' . $templateKey . '.php';

        if (!is_file($path)) {
            Logger::write('Template de boleto não encontrado; usando fallback legacy_a4', 'WARN', [
                'template_key' => $templateKey,
                'boleto_id' => (int) ($data['boleto']['id'] ?? 0),
            ]);

            return dirname(__DIR__, 2) . '/views/boletos/templates/legacy_a4.php';
        }

        return $path;
    }

    public function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    public function moneyPt(float $value): string
    {
        return 'R$ ' . number_format($value, 2, ',', '.');
    }

    public function datePt(string $date): string
    {
        return $date !== '' ? implode('/', array_reverse(explode('-', $date))) : '-';
    }

    /**
     * @param array<string, mixed> $boleto
     * @param array<string, mixed> $data
     */
    public function interpolateBoletoText(string $text, array $boleto, array $data): string
    {
        $replacements = [
            '{contribution_type}' => (string) ($boleto['contribution_type_description'] ?? ''),
            '{exercise_year}' => (string) ($boleto['exercise_year'] ?? ''),
            '{due_date}' => $this->datePt((string) ($boleto['due_date'] ?? '')),
            '{reference_date}' => $this->datePt((string) ($data['reference_date'] ?? '')),
            '{company_name}' => (string) ($boleto['razao_social'] ?? ''),
            '{company_document}' => (string) ($boleto['cnpj'] ?? ''),
            '{tenant_name}' => (string) ($boleto['tenant_name'] ?? ''),
            '{tenant_document}' => (string) ($boleto['tenant_document'] ?? ''),
            '{amount_original}' => $this->moneyPt((float) ($boleto['amount_original'] ?? 0)),
            '{balance_due}' => $this->moneyPt((float) ($data['balance_due'] ?? 0)),
        ];

        return strtr($text, $replacements);
    }

    /**
     * @param array<string, mixed> $boleto
     */
    public function tenantAddressLine(array $boleto): string
    {
        $street = trim(implode(', ', array_filter([
            (string) ($boleto['tenant_address'] ?? ''),
            (string) ($boleto['tenant_address_number'] ?? ''),
        ])));
        $complement = trim((string) ($boleto['tenant_address_complement'] ?? ''));
        $zip = trim((string) ($boleto['tenant_zip_code'] ?? ''));
        $city = trim(implode(' - ', array_filter([
            (string) ($boleto['tenant_city'] ?? ''),
            (string) ($boleto['tenant_state'] ?? ''),
        ])));

        return trim(implode('  ', array_filter([
            $street . ($complement !== '' ? ' - ' . $complement : ''),
            $zip !== '' ? 'Cep ' . $zip : '',
            $city,
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    public function companyAddressLine(array $boleto): string
    {
        return trim(implode(', ', array_filter([
            (string) ($boleto['address'] ?? ''),
            (string) ($boleto['number'] ?? ''),
            (string) ($boleto['complement'] ?? ''),
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    public function companyCityLine(array $boleto): string
    {
        return trim(implode('    ', array_filter([
            (string) ($boleto['zip_code'] ?? ''),
            (string) ($boleto['district'] ?? ''),
            (string) ($boleto['city_name'] ?? ''),
            (string) ($boleto['city_uf'] ?? ''),
        ])));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    public function beneficiaryCode(array $boleto): string
    {
        $branch = trim((string) ($boleto['branch_code'] ?? ''));
        $agreement = trim((string) ($boleto['agreement_code'] ?? ''));

        return trim($branch . ($agreement !== '' ? '/' . $agreement : ''));
    }

    /**
     * @param array<string, mixed> $boleto
     */
    public function documentNumber(array $boleto): string
    {
        $protocol = trim((string) ($boleto['protocol'] ?? ''));

        return $protocol !== '' ? $protocol : (string) ($boleto['id'] ?? '');
    }

    public function barcodeHtml(string $codigoBarras): string
    {
        $digits = preg_replace('/\D+/', '', $codigoBarras) ?? '';

        if ($digits === '' || strlen($digits) % 2 !== 0) {
            return '';
        }

        $patterns = [
            '0' => 'nnwwn', '1' => 'wnnnw', '2' => 'nwnnw', '3' => 'wwnnn', '4' => 'nnwnw',
            '5' => 'wnwnn', '6' => 'nwwnn', '7' => 'nnnww', '8' => 'wnnwn', '9' => 'nwnwn',
        ];
        $html = '<span class="barcode-bar n"></span><span class="barcode-space n"></span><span class="barcode-bar n"></span><span class="barcode-space n"></span>';

        for ($index = 0, $length = strlen($digits); $index < $length; $index += 2) {
            $bars = $patterns[$digits[$index]];
            $spaces = $patterns[$digits[$index + 1]];

            for ($slot = 0; $slot < 5; $slot++) {
                $html .= '<span class="barcode-bar ' . $bars[$slot] . '"></span>';
                $html .= '<span class="barcode-space ' . $spaces[$slot] . '"></span>';
            }
        }

        return $html . '<span class="barcode-bar w"></span><span class="barcode-space n"></span><span class="barcode-bar n"></span>';
    }

    public function bankCodeLabel(string $code): string
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        if ($code === '') {
            return '';
        }

        $digit = BankProviderRegistry::boletoCheckDigit($code);

        return $digit !== '' ? $code . '-' . $digit : $code;
    }

    public function formatUnionCode(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{3}\.\d{3}\.\d{3}\.\d{5}-\d$/', $value) === 1) {
            return $value;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return $value;
        }

        // Alinhado à máscara Institucional (XXX.YYY.ZZZ.SSSSS-S — 15 dígitos).
        if (strlen($digits) > 15) {
            $digits = substr($digits, -15);
        } elseif (strlen($digits) < 15) {
            $digits = str_pad($digits, 15, '0', STR_PAD_LEFT);
        }

        return substr($digits, 0, 3) . '.'
            . substr($digits, 3, 3) . '.'
            . substr($digits, 6, 3) . '.'
            . substr($digits, 9, 5) . '-'
            . substr($digits, 14, 1);
    }
}