<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use InvalidArgumentException;

final class CnabCaixaSitcs240ReturnService
{
    public const LAYOUT = BankProviderRegistry::LAYOUT_CAIXA_SITCS_CNAB240;

    /**
     * @return array{hash:string, items:array<int, array<string, mixed>>}
     */
    public function parse(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = array_values(array_filter(explode("\n", $content), static fn (string $line): bool => trim($line) !== ''));

        if ($lines === []) {
            throw new InvalidArgumentException('Arquivo de retorno SITCS vazio.');
        }

        foreach ($lines as $line) {
            if (strlen($line) !== 240) {
                throw new InvalidArgumentException('Retorno SITCS deve ter linhas com 240 posições.');
            }

            if (substr($line, 0, 3) !== BankProviderRegistry::FEBRABAN_CAIXA) {
                throw new InvalidArgumentException('Retorno SITCS deve pertencer à Caixa FEBRABAN 104.');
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
                $items[] = $this->parseSegmentT($line);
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

        $items = array_values(array_filter($items, static function (array $item): bool {
            return trim((string) ($item['nosso_numero'] ?? '')) !== ''
                || trim((string) ($item['protocol'] ?? '')) !== ''
                || trim((string) ($item['company_identifier'] ?? '')) !== '';
        }));

        if ($items === []) {
            throw new InvalidArgumentException('Nenhuma guia SITCS foi identificada no retorno.');
        }

        foreach ($items as $index => $item) {
            $code = (string) ($item['occurrence_code'] ?? '06');
            $items[$index]['occurrence_code'] = $code !== '' ? $code : '06';
            $reasonCodes = $items[$index]['occurrence_reason_codes'] ?? [];
            $reasonCode = (string) ($items[$index]['occurrence_reason_code'] ?? '');
            if (!is_array($reasonCodes)) {
                $reasonCodes = $reasonCode !== '' ? [$reasonCode] : [];
            }
            $items[$index]['occurrence_description'] = $this->occurrenceDescription(
                (string) $items[$index]['occurrence_code'],
                $reasonCodes
            );
            if (in_array((string) $items[$index]['occurrence_code'], ['02', '03'], true)) {
                $items[$index]['paid_amount'] = 0.0;
                $items[$index]['gross_paid_amount'] = 0.0;
                $items[$index]['net_credit_amount'] = null;
                $items[$index]['distribution_amount'] = 0.0;
                $items[$index]['paid_at'] = null;
            } else {
                $items[$index]['paid_amount'] = round((float) ($item['paid_amount'] ?? 0), 2);
                $items[$index]['gross_paid_amount'] = round((float) ($item['gross_paid_amount'] ?? $items[$index]['paid_amount']), 2);
                $netCreditAmount = array_key_exists('net_credit_amount', $item)
                    ? round((float) $item['net_credit_amount'], 2)
                    : null;
                $items[$index]['net_credit_amount'] = $netCreditAmount;
                $items[$index]['distribution_amount'] = $netCreditAmount !== null
                    ? round(max(0.0, (float) $items[$index]['gross_paid_amount'] - $netCreditAmount), 2)
                    : round((float) ($item['distribution_amount'] ?? 0), 2);
                $items[$index]['paid_at'] = (string) ($item['paid_at'] ?? date('Y-m-d'));
            }
        }

        return [
            'hash' => hash('sha256', $content),
            'items' => $items,
        ];
    }

    private function parseSegmentT(string $line): array
    {
        return [
            'nosso_numero' => $this->normalizeNossoNumero(substr($line, 42, 15)), // pos 43-57
            'protocol' => trim(substr($line, 59, 11)),                 // pos 60-70
            'due_date' => $this->dateFromCnab(substr($line, 74, 8)),  // pos 75-82
            'amount_original' => $this->money(substr($line, 82, 15)), // pos 83-97
            'company_identifier' => trim(substr($line, 106, 25)),     // pos 107-131
            'occurrence_code' => $this->digits(substr($line, 15, 2)),
            'occurrence_reason_codes' => $this->parseOccurrenceReasonCodes(substr($line, 214, 10)), // pos 215-224
        ];
    }

    private function parseSegmentU(string $line): array
    {
        $grossPaidAmount = $this->money(substr($line, 86, 15)); // pos 87-101: valor pago pelo pagador
        $netCreditAmount = $this->money(substr($line, 101, 15)); // pos 102-116: valor líquido a creditar
        $paidAt = $this->dateFromCnab(substr($line, 154, 8)) // pos 155-162: data do crédito
            ?: $this->dateFromCnab(substr($line, 146, 8));   // pos 147-154: data da ocorrência

        return [
            'paid_amount' => $grossPaidAmount,
            'gross_paid_amount' => $grossPaidAmount,
            'net_credit_amount' => $netCreditAmount,
            'distribution_amount' => round(max(0.0, $grossPaidAmount - $netCreditAmount), 2),
            'paid_at' => $paidAt ?: date('Y-m-d'),
            'occurrence_code' => $this->digits(substr($line, 15, 2)),
        ];
    }

    private function parseSegmentPAsReturn(string $line): array
    {
        return [
            'nosso_numero' => $this->normalizeNossoNumero(substr($line, 42, 15)),
            'protocol' => trim(substr($line, 62, 11)),
            'due_date' => $this->dateFromCnab(substr($line, 77, 8)),
            'paid_amount' => $this->money(substr($line, 85, 15)),
            'paid_at' => date('Y-m-d'),
            'company_identifier' => trim(substr($line, 195, 25)),
            'occurrence_code' => $this->digits(substr($line, 15, 2)) ?: '06',
        ];
    }

    /**
     * @param list<string> $reasonCodes
     */
    private function occurrenceDescription(string $code, array $reasonCodes = []): string
    {
        $description = match ($code) {
            '01' => 'Solicitação de impressão confirmada',
            '02' => 'Entrada confirmada',
            '03' => 'Entrada rejeitada',
            '06' => 'Liquidação normal',
            '09' => 'Baixa automática',
            '10' => 'Baixa solicitada',
            '17' => 'Liquidação após baixa',
            '26' => 'Instrução rejeitada',
            '27' => 'Alteração confirmada',
            '28' => 'Débito de tarifa/custas',
            '30' => 'Alteração de dados rejeitada',
            '39' => 'Manutenção de pagador rejeitada',
            '40' => 'Entrada via banco de pagador rejeitada',
            '41' => 'Manutenção de banco de pagador rejeitada',
            default => 'Ocorrência SITCS ' . ($code !== '' ? $code : 'não informada'),
        };

        $reasons = [];
        foreach ($reasonCodes as $reasonCode) {
            $reasonDescription = $this->occurrenceReasonDescription($code, $reasonCode);
            if ($reasonDescription === '') {
                $reasonDescription = 'Motivo informado pela Caixa sem descrição cadastrada';
            }
            $reasons[] = $reasonDescription . ' (' . $reasonCode . ')';
        }

        if ($reasons !== []) {
            return $description . ': ' . implode('; ', $reasons);
        }

        return $description;
    }

    /**
     * O CNAB240 informa até cinco motivos em 10 posições. Para SITCS, a Caixa
     * também pode devolver códigos de pré-crítica com 3 dígitos preenchidos com
     * zero à esquerda (ex.: "0025" = 025, CNPJ inválido).
     *
     * @return list<string>
     */
    private function parseOccurrenceReasonCodes(string $value): array
    {
        $value = strtoupper(trim($value));
        if ($value === '') {
            return [];
        }

        $precritica = self::sitcsPrecriticaReasonDescriptions();

        if (preg_match('/^[0-9 ]+$/', $value) === 1) {
            $codes = [];
            $digits = $this->digits($value);

            for ($offset = 0; $offset + 4 <= strlen($digits); $offset += 4) {
                $chunk = substr($digits, $offset, 4);
                if ($chunk === '0000') {
                    continue;
                }
                $candidate = str_pad(ltrim($chunk, '0') ?: '0', 3, '0', STR_PAD_LEFT);
                if (isset($precritica[$candidate])) {
                    $codes[] = $candidate;
                }
            }

            if ($codes !== []) {
                return array_values(array_unique($codes));
            }

            for ($offset = 0; $offset + 2 <= strlen($digits); $offset += 2) {
                $chunk = substr($digits, $offset, 2);
                if ($chunk !== '00') {
                    $codes[] = $chunk;
                }
            }

            return array_values(array_unique($codes));
        }

        $clean = preg_replace('/[^A-Z0-9]+/', '', $value) ?? '';
        $codes = [];
        for ($offset = 0; $offset + 2 <= strlen($clean); $offset += 2) {
            $chunk = substr($clean, $offset, 2);
            if ($chunk !== '00') {
                $codes[] = $chunk;
            }
        }

        return array_values(array_unique($codes));
    }

    private function occurrenceReasonDescription(string $movementCode, string $code): string
    {
        if (in_array($movementCode, ['06', '09', '17'], true)) {
            return self::liquidationReasonDescriptions()[$code] ?? '';
        }

        if ($movementCode === '28') {
            return self::tariffReasonDescriptions()[$code] ?? '';
        }

        return self::sitcsPrecriticaReasonDescriptions()[$code]
            ?? self::cnabRejectionReasonDescriptions()[$code]
            ?? '';
    }

    /**
     * @return array<string, string>
     */
    private static function liquidationReasonDescriptions(): array
    {
        return [
            '02' => 'Liquidação em casa lotérica',
            '03' => 'Liquidação em agência Caixa',
            '04' => 'Liquidação por compensação eletrônica',
            '05' => 'Liquidação por compensação convencional',
            '06' => 'Liquidação por internet banking',
            '07' => 'Liquidação por correspondente bancário',
            '08' => 'Liquidação em cartório',
            '09' => 'Baixa comandada pelo banco',
            '10' => 'Baixa comandada pelo cliente via arquivo',
            '11' => 'Baixa comandada pelo cliente on-line',
            '12' => 'Baixa por decurso de prazo pelo cliente',
            '13' => 'Baixa por decurso de prazo pelo banco',
            '14' => 'Baixa por protesto',
            '15' => 'Baixa/liquidação informada pela Caixa',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function tariffReasonDescriptions(): array
    {
        return [
            '01' => 'Tarifa de emissão de extrato de posição',
            '02' => 'Tarifa de manutenção de título vencido',
            '03' => 'Tarifa de sustação',
            '04' => 'Tarifa de protesto',
            '05' => 'Tarifa de outras instruções',
            '06' => 'Tarifa de outras ocorrências',
            '07' => 'Tarifa de envio de duplicata ao pagador',
            '08' => 'Custas de protesto',
            '09' => 'Custas de sustação de protesto',
            '10' => 'Custas de cartório distribuidor',
            '11' => 'Custas de edital',
            '12' => 'Redisponibilização de arquivo retorno eletrônico',
            '13' => 'Tarifa sobre registro cobrada na baixa/liquidação',
            '14' => 'Tarifa sobre reapresentação automática',
            '15' => 'Banco de pagadores',
            '16' => 'Tarifa sobre informações via fax',
            '17' => 'Entrega de aviso de boleto por e-mail ao pagador',
            '18' => 'Emissão de boleto pré-impresso Caixa matricial',
            '19' => 'Emissão de boleto pré-impresso Caixa A4',
            '20' => 'Emissão de boleto padrão Caixa',
            '21' => 'Emissão de boleto/carnê',
            '31' => 'Emissão de aviso de vencido',
            '42' => 'Alteração cadastral de dados do título sem emissão de aviso',
            '45' => 'Emissão de segunda via de boleto cobrança registrada',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function cnabRejectionReasonDescriptions(): array
    {
        return [
            '01' => 'Código do banco inválido',
            '02' => 'Código do registro inválido',
            '03' => 'Código do segmento inválido',
            '04' => 'Código do movimento não permitido para a carteira',
            '05' => 'Código do movimento inválido',
            '06' => 'Tipo/número de inscrição do beneficiário inválido',
            '07' => 'Agência/conta/DV inválidos',
            '08' => 'Nosso Número inválido',
            '09' => 'Nosso Número duplicado',
            '10' => 'Carteira inválida',
            '11' => 'Data de geração inválida',
            '12' => 'Tipo de documento inválido',
            '13' => 'Identificação da emissão do boleto inválida',
            '14' => 'Identificação da distribuição do boleto inválida',
            '15' => 'Características da cobrança incompatíveis',
            '16' => 'Data de vencimento inválida',
            '17' => 'Data de vencimento anterior à data de emissão',
            '18' => 'Vencimento fora do prazo de operação',
            '19' => 'Título de banco correspondente com vencimento inferior ao prazo permitido',
            '20' => 'Valor do título inválido',
            '21' => 'Espécie do título inválida',
            '22' => 'Espécie do título não permitida para a carteira',
            '23' => 'Aceite inválido',
            '24' => 'Data da emissão inválida',
            '25' => 'Data da emissão posterior à data de entrada',
            '26' => 'Código de juros de mora inválido',
            '27' => 'Valor/taxa de juros de mora inválido',
            '28' => 'Código do desconto inválido',
            '29' => 'Valor do desconto maior ou igual ao valor do título',
            '30' => 'Desconto a conceder não confere',
            '31' => 'Concessão de desconto já possui desconto anterior',
            '32' => 'Valor do IOF inválido',
            '33' => 'Valor do abatimento inválido',
            '34' => 'Valor do abatimento maior ou igual ao valor do título',
            '35' => 'Valor de abatimento a conceder não confere',
            '36' => 'Concessão de abatimento já possui abatimento anterior',
            '37' => 'Código para protesto inválido',
            '38' => 'Prazo para protesto inválido',
            '39' => 'Pedido de protesto não permitido para o título',
            '40' => 'Título com ordem de protesto emitida',
            '41' => 'Pedido de cancelamento/sustação para título sem instrução de protesto',
            '42' => 'Código para baixa/devolução inválido',
            '43' => 'Prazo para baixa/devolução inválido',
            '44' => 'Código da moeda inválido',
            '45' => 'Nome do pagador não informado',
            '46' => 'Tipo/número de inscrição do pagador inválidos',
            '47' => 'Endereço do pagador não informado',
            '48' => 'CEP inválido',
            '49' => 'CEP sem praça de cobrança localizada',
            '50' => 'CEP referente a banco correspondente',
            '51' => 'CEP incompatível com a UF',
            '52' => 'UF inválida',
            '53' => 'Tipo/número de inscrição do sacador/avalista inválidos',
            '54' => 'Sacador/avalista não informado',
            '55' => 'Nosso Número no banco correspondente não informado',
            '56' => 'Código do banco correspondente não informado',
            '57' => 'Código da multa inválido',
            '58' => 'Data da multa inválida',
            '59' => 'Valor/percentual da multa inválido',
            '60' => 'Movimento para título não cadastrado',
            '61' => 'Alteração da agência cobradora/DV inválida',
            '62' => 'Tipo de impressão inválido',
            '63' => 'Entrada para título já cadastrado',
            '64' => 'Entrada inválida para cobrança caucionada',
            '65' => 'CEP do pagador não encontrado',
            '66' => 'Agência cobradora não encontrada',
            '67' => 'Agência do beneficiário não encontrada',
            '68' => 'Movimentação inválida para título',
            '69' => 'Alteração de dados inválida',
            '70' => 'Apelido do cliente não cadastrado',
            '71' => 'Erro na composição do arquivo',
            '72' => 'Lote de serviço inválido',
            '73' => 'Código do beneficiário inválido',
            '74' => 'Beneficiário não pertence à cobrança eletrônica',
            '75' => 'Nome da empresa inválido',
            '76' => 'Nome do banco inválido',
            '77' => 'Código da remessa inválido',
            '78' => 'Data/hora de geração do arquivo inválida',
            '79' => 'Número sequencial do arquivo inválido',
            '80' => 'Versão do layout do arquivo inválida',
            '81' => 'Literal REMESSA-TESTE válida somente na fase de testes',
            '82' => 'Literal REMESSA-TESTE obrigatória na fase de testes',
            '83' => 'Tipo/número de inscrição da empresa inválido',
            '84' => 'Tipo de operação inválido',
            '85' => 'Tipo de serviço inválido',
            '86' => 'Forma de lançamento inválida',
            '87' => 'Número da remessa inválido',
            '88' => 'Número da remessa menor ou igual à remessa anterior',
            '89' => 'Lote de serviço divergente',
            '90' => 'Número sequencial do registro inválido',
            '91' => 'Erro na sequência de segmento do registro detalhe',
            '92' => 'Código de movimento divergente entre segmentos',
            '93' => 'Quantidade de registros no lote inválida',
            '94' => 'Quantidade de registros no lote divergente',
            '95' => 'Quantidade de lotes no arquivo inválida',
            '96' => 'Quantidade de lotes no arquivo divergente',
            '97' => 'Quantidade de registros no arquivo inválida',
            '98' => 'Quantidade de registros no arquivo divergente',
            '99' => 'Código de DDD inválido',
            'AA' => 'Código de desconto preenchido exige data e valor/percentual',
            'AB' => 'Código de desconto obrigatório para o movimento informado',
            'AC' => 'Forma de cadastramento inválida',
            'AD' => 'Datas de desconto devem estar em ordem crescente',
            'AE' => 'Data de desconto posterior à data de vencimento',
            'AF' => 'Título não está em aberto',
            'AG' => 'Título já está vencido ou vencendo',
            'AH' => 'Não existe desconto a cancelar',
            'AI' => 'Data solicitada para protesto/devolução anterior à data atual',
            'AJ' => 'Código do pagador inválido',
            'AK' => 'Número da parcela inválido ou fora de sequência',
            'AL' => 'Estorno de envio não permitido',
            'AM' => 'Nosso Número fora de sequência',
            'A4' => 'Pagador DDA',
            'B2' => 'Valor nominal do título conflitante',
            'VA' => 'Arquivo de retorno indisponível para redisponibilização nessa data/número',
            'VB' => 'Registro duplicado',
            'VC' => 'Beneficiário deve ser padrão CNAB240',
            'VD' => 'Identificação do banco pagador inválida',
            'VE' => 'Número do documento de cobrança inválido',
            'VF' => 'Valor/percentual a conceder inválido',
            'VG' => 'Data de inscrição inválida',
            'VH' => 'Data de movimento inválida',
            'VI' => 'Data inicial inválida',
            'VJ' => 'Data final inválida',
            'VK' => 'Banco de pagador já cadastrado',
            'VL' => 'Beneficiário não cadastrado',
            'VM' => 'Número de lote duplicado',
            'VN' => 'Forma de emissão de boleto inválida',
            'VO' => 'Forma de entrega do boleto inválida para emissão via banco',
            'VP' => 'Forma de entrega do boleto inválida para emissão via beneficiário',
            'VQ' => 'Opção para endosso inválida',
            'VR' => 'Tipo de juros ao mês inválido',
            'VS' => 'Percentual de juros ao mês inválido',
            'VT' => 'Percentual/valor de desconto inválido',
            'VU' => 'Prazo de desconto inválido',
            'VV' => 'Preencher somente percentual ou valor',
            'VW' => 'Prazo de multa inválido',
            'VX' => 'Percentual de desconto deve estar em ordem decrescente',
            'VY' => 'Valor de desconto deve estar em ordem decrescente',
            'VZ' => 'Dias/data de desconto devem estar em ordem decrescente',
            'WA' => 'Valor de contribuição para aquisição de bens inválido',
            'WB' => 'Valor de contribuição para fundo de reserva inválido',
            'WC' => 'Valor de rendimentos de aplicações financeiras inválido',
            'WD' => 'Valor de multa/juros monetários inválido',
            'WE' => 'Valor de prêmios de seguro inválido',
            'WF' => 'Valor de custas judiciais inválido',
            'WG' => 'Valor de reembolso de despesas inválido',
            'WH' => 'Valor de outros inválido',
            'WI' => 'Valor de aquisição de bens inválido',
            'WJ' => 'Valor devolvido ao consorciado inválido',
            'WK' => 'Valor de despesas de registro de contrato inválido',
            'WL' => 'Valor de rendimentos pagos inválido',
            'WM' => 'Data de descrição inválida',
            'WN' => 'Valor do seguro inválido',
            'WO' => 'Data de vencimento inválida',
            'WP' => 'Data de nascimento inválida',
            'WQ' => 'CPF/CNPJ do aluno inválido',
            'WR' => 'Data de avaliação inválida',
            'WS' => 'CPF/CNPJ do locatário inválido',
            'WT' => 'Literal da remessa inválida',
            'WU' => 'Tipo de registro inválido',
            'WV' => 'Modelo inválido',
            'WW' => 'Código do banco de pagadores inválido',
            'WX' => 'Banco de pagadores não cadastrado',
            'WY' => 'Quantidade de dias para protesto deve estar entre 2 e 90',
            'WZ' => 'Não existem pagadores para este banco',
            'XA' => 'Preço unitário do produto inválido',
            'XB' => 'Preço total do produto inválido',
            'XC' => 'Valor atual do bem inválido',
            'XD' => 'Quantidade de bens entregues inválida',
            'XE' => 'Quantidade de bens distribuídos inválida',
            'XF' => 'Quantidade de bens não distribuídos inválida',
            'XG' => 'Número da próxima assembleia inválido',
            'XH' => 'Horário da próxima assembleia inválido',
            'XI' => 'Data da próxima assembleia inválida',
            'XJ' => 'Número de ativos inválido',
            'XK' => 'Número de desistentes excluídos inválido',
            'XL' => 'Número de quitados inválido',
            'XM' => 'Número de contemplados inválido',
            'XN' => 'Número de não contemplados inválido',
            'XO' => 'Data da última assembleia inválida',
            'XP' => 'Quantidade de prestações inválida',
            'XQ' => 'Data de vencimento da parcela inválida',
            'XR' => 'Valor da amortização inválido',
            'XS' => 'Código do personalizado inválido',
            'XT' => 'Valor da contribuição inválida',
            'XU' => 'Percentual da contribuição inválido',
            'XV' => 'Valor do fundo de reserva inválido',
            'XW' => 'Número da parcela inválido ou fora de sequência',
            'XX' => 'Percentual do fundo de reserva inválido',
            'XY' => 'Prazo de desconto/multa preenchido exige percentual ou valor',
            'XZ' => 'Valor da taxa de administração inválida',
            'YA' => 'Data de juros inválida ou não informada',
            'YB' => 'Data de desconto inválida ou não informada',
            'YC' => 'E-mail inválido',
            'YD' => 'Código de ocorrência inválido',
            'YE' => 'Pagador já cadastrado no banco de pagadores',
            'YF' => 'Pagador não cadastrado no banco de pagadores',
            'YG' => 'Remessa sem registro tipo 9',
            'YH' => 'Identificação da solicitação inválida',
            'YI' => 'Quantidade de boletos solicitada inválida',
            'YJ' => 'Trailer do arquivo não encontrado',
            'YK' => 'Tipo de inscrição do responsável inválido',
            'YL' => 'Número de inscrição do responsável inválido',
            'YM' => 'Ajuste de vencimento inválido',
            'YN' => 'Ajuste de emissão inválido',
            'YO' => 'Código de modelo inválido',
            'YP' => 'Via de entrega inválida',
            'YQ' => 'Espécie do banco de pagador inválida',
            'YR' => 'Aceite do banco de pagador inválido',
            'YS' => 'Pagador já cadastrado',
            'YT' => 'Pagador não cadastrado',
            'YU' => 'Número do telefone inválido',
            'YV' => 'CNPJ do condomínio inválido',
            'YW' => 'Indicador de registro de título inválido',
            'YX' => 'Valor da nota inválido',
            'YY' => 'Quantidade de dias para devolução deve estar entre 5 e 120',
            'YZ' => 'Quantidade de produtos inválida',
            'ZA' => 'Percentual da taxa de administração inválido',
            'ZB' => 'Valor do seguro inválido',
            'ZC' => 'Percentual do seguro inválido',
            'ZD' => 'Valor da diferença da parcela inválido',
            'ZE' => 'Percentual da diferença da parcela inválido',
            'ZF' => 'Valor de reajuste do saldo de caixa inválido',
            'ZG' => 'Percentual de reajuste do saldo de caixa inválido',
            'ZH' => 'Valor total a pagar inválido',
            'ZI' => 'Percentual ao total a pagar inválido',
            'ZJ' => 'Valor de outros acréscimos inválido',
            'ZK' => 'Percentual de outros acréscimos inválido',
            'ZL' => 'Valor de outras deduções inválido',
            'ZM' => 'Percentual de outras deduções inválido',
            'ZN' => 'Valor da contribuição inválida',
            'ZO' => 'Percentual da contribuição inválida',
            'ZP' => 'Valor de juros/multa inválido',
            'ZQ' => 'Percentual de juros/multa inválido',
            'ZR' => 'Valor cobrado inválido',
            'ZS' => 'Percentual cobrado inválido',
            'ZT' => 'Valor disponibilizado em Caixa inválido',
            'ZU' => 'Valor de depósito bancário inválido',
            'ZV' => 'Valor de aplicações financeiras inválido',
            'ZW' => 'Data/valor preenchidos exigem código de desconto',
            'ZX' => 'Valor de cheques em cobrança inválido',
            'ZY' => 'Desconto com valor fixo exige valor do título',
            'ZZ' => 'Código de movimento inválido para segmento Y8',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function sitcsPrecriticaReasonDescriptions(): array
    {
        return [
            '000' => 'Processamento efetuado com sucesso',
            '011' => 'Erro de acesso à tabela DB2 da Caixa',
            '020' => 'Tipo de entidade sindical não cadastrada',
            '025' => 'CNPJ inválido',
            '037' => 'Tipo de entidade sindical inválido',
            '076' => 'Entidade sindical não cadastrada',
            '108' => 'Código da entidade sindical inválido',
            '136' => 'Entidade sindical em processo de migração',
            '140' => 'Erro no acesso à rotina da Caixa',
            '172' => 'Data de emissão inválida',
            '196' => 'Erro na validação do CPF',
            '199' => 'CPF inválido',
            '207' => 'Tipo do contribuinte inválido',
            '208' => 'Número do contribuinte inválido',
            '209' => 'Dígito verificador do CPF inválido',
            '210' => 'Entidade sindical não está ativa',
            '218' => 'Valor original inválido',
            '256' => 'Hora da recepção inválida',
            '257' => 'Tipo de registro inválido',
            '259' => 'Tipo de pessoa inválido',
            '265' => 'Código da agência inválido',
            '298' => 'Data do movimento inválida',
            '366' => 'Sigla da UF não informada',
            '370' => 'Tipo de central sindical inválido',
            '401' => 'Categoria de entidade sindical inválida',
            '404' => 'Erro de acesso na validação de dígito verificador',
            '464' => 'Nome do contribuinte deve ser preenchido',
            '469' => 'CEP não localizado',
            '470' => 'CNAE inexistente',
            '471' => 'CNAE inativo',
            '488' => 'Sigla da UF inválida',
            '521' => 'Data de vencimento inválida',
            '551' => 'Endereço não foi localizado',
            '563' => 'Banco diferente de 104',
            '564' => 'Moeda diferente de Real',
            '567' => 'Fator de vencimento inválido',
            '579' => 'Código do convênio não numérico ou zerado',
            '637' => 'CNPJ não encontrado',
            '654' => 'Bairro deve ser preenchido',
            '656' => 'CEP inválido',
            '657' => 'Complemento do CEP inválido',
            '658' => 'Código DDD informado inválido',
            '659' => 'Número do telefone inválido',
            '660' => 'Capital social da empresa inválido',
            '661' => 'Capital social do estabelecimento inválido',
            '662' => 'Quantidade de empregados do estabelecimento inválida',
            '684' => 'Entidade sindical com cadastro pendente ou incompleto',
            '685' => 'Tipo de origem não cadastrado',
            '713' => 'CNAE inválido',
            '720' => 'Instrução de pagamento inválida',
            '759' => 'CNPJ do contribuinte não pode ser igual ao CNPJ da entidade sindical',
            '760' => 'Categoria sindical não cadastrada',
            '834' => 'Entidade sindical inativa',
            '837' => 'Valor mínimo inválido',
            '838' => 'Valor mínimo zerado',
            '842' => 'Valor fixo inválido',
            '848' => 'Valor da guia inferior ao valor mínimo',
            '860' => 'Valor de desconto inválido',
            '871' => 'Tipo de documento de barras inválido',
            '872' => 'Valor de juros inválido',
            '877' => 'Valor máximo inválido',
            '878' => 'Valor máximo zerado',
            '882' => 'Convênio não cadastrado',
            '883' => 'Convênio não confere',
            '884' => 'Carteira inválida',
            '885' => 'Nosso Número inválido',
            '886' => 'Forma de cadastramento inválida',
            '887' => 'Emissão do boleto inválida',
            '888' => 'Documento de cobrança inválido',
            '889' => 'Ano da obrigação tributária inválido',
            '890' => 'Mês da obrigação tributária inválido',
            '891' => 'Espécie do título inválida',
            '892' => 'Identificação de título inválida',
            '893' => 'Código de juros inválido',
            '894' => 'Data do juros inválida',
            '895' => 'Código de desconto inválido',
            '896' => 'Data de desconto inválida',
            '897' => 'Valor de IOF inválido',
            '898' => 'Valor de abatimento inválido',
            '899' => 'Código para protesto inválido',
            '901' => 'Número de dias para protesto inválido',
            '902' => 'Código para baixa inválido',
            '903' => 'Número de dias para baixa inválido',
            '904' => 'Pagamento parcial inválido',
            '905' => 'Código de movimento inválido',
            '906' => 'Cidade não informada',
            '907' => 'Valor de remuneração inválido',
            '908' => 'Tipo de pagamento inválido',
            '909' => 'Quantidade de pagamento inválida',
            '911' => 'Quantidade de empregados contribuintes inválida',
            '912' => 'Valor original diverge do valor único fixo',
            '913' => 'Valor da guia superior ao valor máximo',
            '915' => 'Dígito verificador do CNPJ inválido',
            '916' => 'CNPJ divergente',
            '917' => 'Dígito verificador inválido',
            '918' => 'Código da carteira inválido',
            '919' => 'Identificação da entrega inválida',
            '920' => 'Tipo mínimo inválido',
            '921' => 'Tipo máximo inválido',
            '923' => 'Densidade inválida',
            '925' => 'Nome da empresa inválido',
            '926' => 'Nome do banco inválido',
            '954' => 'Data de vencimento não pode ser inferior à data atual',
            '955' => 'Para guia vencida, a data de emissão deve ser a data atual',
            '956' => 'Tipo de pagamento não permitido para guia vencida',
            '957' => 'Data de vencimento deve estar no mês da competência informada',
            '995' => 'Problemas no acesso a subrotina da Caixa',
            '998' => 'Problemas de comunicação no CICS ABCODE',
            '999' => 'Problemas de comunicação no CICS EIBRESP',
        ];
    }

    private function money(string $value): float
    {
        return round(((int) $this->digits($value)) / 100, 2);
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

    private function normalizeNossoNumero(string $value): string
    {
        $digits = $this->digits($value);
        $normalized = ltrim($digits, '0');

        return $normalized !== '' ? $normalized : '';
    }
}
