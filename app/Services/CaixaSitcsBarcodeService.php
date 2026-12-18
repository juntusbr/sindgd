<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

final class CaixaSitcsBarcodeService
{
    /**
     * Calcula código de barras (44 dígitos) e linha digitável para guias SITCS (SIGCB Caixa).
     *
     * Spec: SIGCB — ESP_COD_BARRAS_SIGCB_COBRANCA_CAIXA.pdf (repo) e layout GRCSU Caixa
     * (docs/docCAIXA_webservice/layout-grcsu.pdf; espelho público layout-grcsu.pdf).
     *
     * @return array{codigo_barras: string, linha_digitavel: string}
     */
    public function calculate(
        string $agreementCode,
        string $nossoNumero,
        string $dueDate,
        float $amount,
    ): array {
        $agreementCode = preg_replace('/\D/', '', $agreementCode) ?? '';
        if (strlen($agreementCode) !== 7 || $dueDate === '' || $amount <= 0.0) {
            return ['codigo_barras' => '', 'linha_digitavel' => ''];
        }

        // 17-digit Nosso Número: Constante1(1) + Constante2(1) + identifier(15)
        // Constante1 = "1" (cobrança registrada), Constante2 = "4" (beneficiário emite)
        $identifier = str_pad(preg_replace('/\D/', '', $nossoNumero) ?? '', 15, '0', STR_PAD_LEFT);
        $nn17 = '14' . $identifier;

        // Campo livre (barcode positions 20–44, 25 chars total)
        $codBenef = substr($agreementCode, 0, 6);           // pos 20–25
        $dvBenef  = $agreementCode[6];                       // pos 26
        $seq1     = substr($nn17, 2, 3);                     // pos 27–29  (NN17 pos 3–5)
        $c1       = $nn17[0];                                // pos 30     (NN17 pos 1 = "1")
        $seq2     = substr($nn17, 5, 3);                     // pos 31–33  (NN17 pos 6–8)
        $c2       = $nn17[1];                                // pos 34     (NN17 pos 2 = "4")
        $seq3     = substr($nn17, 8, 9);                     // pos 35–43  (NN17 pos 9–17)

        $clSemDv    = $codBenef . $dvBenef . $seq1 . $c1 . $seq2 . $c2 . $seq3;  // 24 chars
        $dvCl       = $this->dvMod11($clSemDv, false);
        $campoLivre = $clSemDv . $dvCl;                      // 25 chars

        // Barcode without DV Geral (43 chars: pos 1-4 + pos 6-44)
        $fator  = $this->fatorVencimento($dueDate);
        $valor  = str_pad((string) (int) round($amount * 100), 10, '0', STR_PAD_LEFT);
        $semDv  = '104' . '9' . $fator . $valor . $campoLivre;  // 43 chars

        // Insert DV Geral at position 5
        $dvGeral  = $this->dvMod11($semDv, true);
        $barcode  = substr($semDv, 0, 4) . $dvGeral . substr($semDv, 4);  // 44 chars

        return [
            'codigo_barras'   => $barcode,
            'linha_digitavel' => $this->linhaDigitavel($barcode),
        ];
    }

    /**
     * Busca nosso números de homologação cujo DV geral do código de barras (posição 5) cobre 1–9 (SIGCB).
     *
     * @return array{
     *     samples: list<array{dv_geral: string, nosso_numero: string, codigo_barras: string, linha_digitavel: string}>,
     *     scanned: int,
     *     start_nosso_numero: string
     * }
     */
    public function findHomologationSamplesForDvGerais(
        string $agreementCode,
        string $dueDate,
        float $amount,
        string $startNossoNumero = '1',
        int $maxScan = 500000,
    ): array {
        $agreementCode = preg_replace('/\D/', '', $agreementCode) ?? '';
        if (strlen($agreementCode) !== 7 || $dueDate === '' || $amount <= 0.0 || $maxScan < 1) {
            throw new \InvalidArgumentException('Convênio, vencimento e valor são obrigatórios para montar amostras de homologação.');
        }

        $startDigits = preg_replace('/\D/', '', $startNossoNumero) ?? '';
        if ($startDigits === '') {
            $startDigits = '1';
        }
        if (strlen($startDigits) > 15) {
            throw new \InvalidArgumentException('Nosso número inicial deve ter até 15 dígitos.');
        }

        $startInt = (int) $startDigits;
        /** @var array<string, array{dv_geral: string, nosso_numero: string, codigo_barras: string, linha_digitavel: string}> $byDv */
        $byDv = [];
        $scanned = 0;

        for ($offset = 0; $offset < $maxScan && count($byDv) < 9; $offset++) {
            $candidateInt = $startInt + $offset;
            if ($candidateInt > 999999999999999) {
                break;
            }
            $scanned++;
            $candidate = (string) $candidateInt;
            $identifier15 = str_pad($candidate, 15, '0', STR_PAD_LEFT);
            $calculated = $this->calculate($agreementCode, $identifier15, $dueDate, $amount);
            if ($calculated['codigo_barras'] === '') {
                continue;
            }
            $dv = $calculated['codigo_barras'][4];
            if ($dv === '0' || isset($byDv[$dv])) {
                continue;
            }
            $display = ltrim($identifier15, '0');
            if ($display === '') {
                $display = '0';
            }
            $byDv[$dv] = [
                'dv_geral' => $dv,
                'nosso_numero' => $display,
                'codigo_barras' => $calculated['codigo_barras'],
                'linha_digitavel' => $calculated['linha_digitavel'],
            ];
        }

        if (count($byDv) < 9) {
            throw new \RuntimeException(
                'Não foi possível encontrar amostras para todos os DV gerais (1–9) após '
                . number_format($scanned, 0, '', '.')
                . ' tentativas a partir do nosso número '
                . ltrim($startDigits, '0')
                . '. Tente outro ponto de partida.'
            );
        }

        $samples = [];
        for ($d = 1; $d <= 9; $d++) {
            $key = (string) $d;
            if (!isset($byDv[$key])) {
                throw new \RuntimeException('Falha ao montar kit de homologação (DV ' . $key . ' ausente).');
            }
            $samples[] = $byDv[$key];
        }

        $startDisplay = ltrim(str_pad($startDigits, 15, '0', STR_PAD_LEFT), '0');
        if ($startDisplay === '') {
            $startDisplay = '0';
        }

        return [
            'samples' => $samples,
            'scanned' => $scanned,
            'start_nosso_numero' => $startDisplay,
        ];
    }

    private function fatorVencimento(string $dueDate): string
    {
        try {
            $base = new DateTimeImmutable('1997-10-07');
            $due  = new DateTimeImmutable($dueDate);
            $days = (int) $base->diff($due)->days;

            if ($days > 9999) {
                // From 2025-02-22 the counter resets to 1000
                $base2 = new DateTimeImmutable('2025-02-22');
                $days  = 1000 + (int) $base2->diff($due)->days;
            }

            return str_pad((string) $days, 4, '0', STR_PAD_LEFT);
        } catch (\Throwable) {
            return '0000';
        }
    }

    /**
     * Módulo 11, weights 2-9 right-to-left.
     * geral=false  → if result > 9: DV = 0  (campo livre / beneficiário)
     * geral=true   → if result > 9: DV = 1  (DV Geral)
     */
    private function dvMod11(string $str, bool $geral): string
    {
        $sum    = 0;
        $weight = 2;
        for ($i = strlen($str) - 1; $i >= 0; $i--) {
            $sum   += (int) $str[$i] * $weight;
            $weight = $weight >= 9 ? 2 : $weight + 1;
        }
        $dv = 11 - ($sum % 11);  // range 1..11
        if ($geral) {
            return (string) ($dv > 9 ? 1 : $dv);
        }
        return (string) ($dv > 9 ? 0 : $dv);
    }

    private function linhaDigitavel(string $barcode): string
    {
        $cl = substr($barcode, 19, 25);  // campo livre (barcode pos 20-44)

        // Campo 1: banco(3)+moeda(1) + cl[0..4]  →  9 data + 1 DV → XXXXX.XXXXX
        $c1    = substr($barcode, 0, 4) . substr($cl, 0, 5);
        $campo1 = substr($c1, 0, 5) . '.' . substr($c1, 5) . $this->dvMod10($c1);

        // Campo 2: cl[5..14]  →  10 data + 1 DV → XXXXX.XXXXXX
        $c2    = substr($cl, 5, 10);
        $campo2 = substr($c2, 0, 5) . '.' . substr($c2, 5) . $this->dvMod10($c2);

        // Campo 3: cl[15..24]  →  10 data + 1 DV → XXXXX.XXXXXX
        $c3    = substr($cl, 15, 10);
        $campo3 = substr($c3, 0, 5) . '.' . substr($c3, 5) . $this->dvMod10($c3);

        // Campo 4: DV Geral (barcode pos 5)
        $campo4 = $barcode[4];

        // Campo 5: fator(4) + valor(10) (barcode pos 6-19)
        $campo5 = substr($barcode, 5, 14);

        return "$campo1 $campo2 $campo3 $campo4 $campo5";
    }

    private function dvMod10(string $str): string
    {
        $sum  = 0;
        $mult = 2;
        for ($i = strlen($str) - 1; $i >= 0; $i--) {
            $prod = (int) $str[$i] * $mult;
            $sum += $prod >= 10 ? $prod - 9 : $prod;
            $mult = $mult === 2 ? 1 : 2;
        }
        $rem = $sum % 10;
        return (string) ($rem === 0 ? 0 : 10 - $rem);
    }
}
