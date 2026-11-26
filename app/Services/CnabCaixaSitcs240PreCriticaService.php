<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use InvalidArgumentException;

final class CnabCaixaSitcs240PreCriticaService
{
    /**
     * @return array{hash:string, items:array<int, array<string, mixed>>}
     */
    public function parse(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = array_values(array_filter(explode("\n", $content), static fn (string $line): bool => trim($line) !== ''));

        if ($lines === []) {
            throw new InvalidArgumentException('Arquivo LOG SITCS vazio.');
        }

        $items = [];
        $detailSegmentsWithoutPreCriticaCode = 0;

        foreach ($lines as $line) {
            if (strlen($line) < 240) {
                continue;
            }

            $cnab = substr($line, 0, 240);

            if (substr($cnab, 0, 3) !== BankProviderRegistry::FEBRABAN_CAIXA || substr($cnab, 7, 1) !== '3') {
                continue;
            }

            if (substr($cnab, 13, 1) !== 'P') {
                continue;
            }

            $returnCode = $this->preCriticaCode(substr($line, 240));
            if ($returnCode === '') {
                $detailSegmentsWithoutPreCriticaCode++;
                continue;
            }

            $accepted = $returnCode === '000';
            $occurrenceCode = $returnCode;

            $items[] = [
                'nosso_numero' => $this->normalizeNossoNumero(substr($cnab, 42, 15)),
                'protocol' => trim(substr($cnab, 62, 11)),
                'company_identifier' => trim(substr($cnab, 195, 25)),
                'paid_amount' => 0.0,
                'paid_at' => null,
                'occurrence_code' => $occurrenceCode,
                'occurrence_description' => $this->preCriticaDescription($occurrenceCode),
                'accepted' => $accepted,
            ];
        }

        if ($items === [] && $detailSegmentsWithoutPreCriticaCode > 0) {
            throw new InvalidArgumentException('Arquivo informado parece ser apenas o espelho da remessa SITCS, sem códigos de pré-crítica da CAIXA ao final das linhas. Use o LOG de pré-crítica baixado no Portal da Entidade.');
        }

        if ($items === []) {
            throw new InvalidArgumentException('Nenhuma guia SITCS foi identificada no LOG de pré-crítica.');
        }

        return [
            'hash' => hash('sha256', $content),
            'items' => $items,
        ];
    }

    private function preCriticaDescription(string $code): string
    {
        return match ($code) {
            '000'      => 'CAIXA PROCESSAMENTO EFETUADO COM SUCESSO',
            '0009',
            '009'      => 'TITULO NAO CADASTRADO',
            '01', '02' => 'ENTRADA CONFIRMADA',
            '03'       => 'ENTRADA REJEITADA',
            '020'      => 'TIPO DE ENTIDADE NAO CADASTRADA',
            '025'      => 'CNPJ INVALIDO',
            '037'      => 'TIPO DE ENTIDADE INVALIDO',
            '076'      => 'ENTIDADE SINDICAL NAO CADASTRADA',
            '108'      => 'CODIGO DA ENTIDADE SINDICAL INVALIDO',
            '172'      => 'DATA DE EMISSAO INVALIDA',
            '207'      => 'TIPO DO CONTRIBUINTE INVALIDO',
            '208'      => 'NUMERO DO CONTRIBUINTE INVALIDO',
            '218'      => 'VALOR ORIGINAL INVALIDO',
            '521'      => 'DATA DE VENCIMENTO INVALIDA',
            '654'      => 'BAIRRO DEVE SER PREENCHIDO',
            '656'      => 'CEP INVALIDO',
            '660'      => 'VALOR CAPITAL SOCIAL DA EMPRESA INVALIDO',
            '661'      => 'VALOR CAPITAL SOCIAL DO ESTABELECIMENTO INVALIDO',
            '713'      => 'CNAE INVALIDO',
            '837'      => 'VALOR MINIMO INVALIDO',
            '842'      => 'VALOR FIXO INVALIDO',
            '848'      => 'VALOR DA GUIA INFERIOR AO VALOR MINIMO',
            '872'      => 'VALOR JUROS INVALIDO',
            '877'      => 'VALOR MAXIMO INVALIDO',
            '882'      => 'CONVENIO NAO CADASTRADO',
            '883'      => 'CONVENIO NAO CONFERE',
            '887'      => 'EMISSAO BOLETO NAO VALIDO',
            '888'      => 'DOCUMENTO DE COBRANCA NAO VALIDO',
            '889'      => 'ANO DA OBRIGACAO TRIBUTARIA NAO VALIDO',
            '890'      => 'MES DA OBRIGACAO TRIBUTARIA NAO VALIDO',
            '893'      => 'CODIGO DO JUROS NAO VALIDO',
            '894'      => 'DATA DO JUROS NAO VALIDO',
            '903'      => 'NUMERO DIAS PARA BAIXA NAO VALIDO',
            '904'      => 'PAGAMENTO PARCIAL NAO VALIDO',
            '917'      => 'DIGITO VERIFICADOR INVALIDO',
            '919'      => 'IDENTIFICACAO DA ENTREGA NAO VALIDO',
            '920'      => 'TIPO MINIMO NAO VALIDO',
            '921'      => 'TIPO MAXIMO NAO VALIDO',
            default    => 'Código SITCS ' . ($code !== '' ? $code : 'não informado'),
        };
    }

    private function preCriticaCode(string $suffix): string
    {
        $digits = $this->digits($suffix);
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 4 && str_starts_with($digits, '0')) {
            return $digits;
        }

        return strlen($digits) > 3 ? substr($digits, -3) : str_pad($digits, 3, '0', STR_PAD_LEFT);
    }

    private function normalizeNossoNumero(string $value): string
    {
        $digits = $this->digits($value);
        $normalized = ltrim($digits, '0');

        return $normalized !== '' ? $normalized : ($digits !== '' ? '0' : '');
    }

    private function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }
}
