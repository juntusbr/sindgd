<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Extrai valor pago e tarifa bancária de respostas de consulta de status de
 * boleto (queryBoletoStatus) das APIs de banco (Sicoob, BB, Caixa...).
 *
 * As respostas nem sempre trazem campos estruturados (valorPago,
 * valorTarifaMovimento, valorTarifa) no nível raiz ou em cada item de
 * listaHistorico — confirmado ao vivo no Sicoob (boleto 205675/tenant 13):
 * o único lugar onde o valor aparece é no texto livre de
 * descricaoHistorico, ex.: "LIQUIDAÇÃO - LIQUIDAÇÃO - VIA COMPENSAÇÃO -
 * R$1.044,48". Esta classe centraliza a extração — sempre priorizando
 * campos estruturados e caindo para parsing textual só quando eles não
 * existem — para evitar cópias divergentes da mesma lógica entre
 * App\Tasks\SyncApiBoletos, App\Services\BoletoStatusPollService e
 * App\Controllers\BoletoController::syncBankStatus.
 */
final class BankHistoryAmountParser
{
    // Nota: 'valor' foi deliberadamente excluído desta lista. Confirmado ao
    // vivo (boleto 205675/tenant 13) que a Sicoob sempre retorna 'valor' no
    // nível raiz da resposta como o VALOR NOMINAL do título (idêntico a
    // amount_original), presente mesmo em boletos já liquidados — nunca é
    // o valor efetivamente pago. Tratá-lo como campo estruturado de valor
    // pago faz o parser parar aí e nunca cair no fallback textual de
    // listaHistorico, mascarando juros/multa reais (o mesmo bug estava
    // presente, sem nunca se manifestar, no código anterior que esta
    // classe substitui — só não aparecia porque pagamentos em dia têm
    // valor == valor pago por coincidência).
    private const PAID_AMOUNT_KEYS = ['valorPago', 'valorLiquidacao', 'valorRecebido'];
    private const FEE_KEYS = ['valorTarifaMovimento', 'valorTarifa'];

    /**
     * Valor efetivamente pago/liquidado. Prioriza campos estruturados no
     * nível raiz da resposta, depois em itens de listaHistorico
     * identificados como liquidação (isLiquidationHistoryEntry), por fim
     * parsing textual de descricaoHistorico do primeiro item de liquidação
     * encontrado. Retorna null se nada for localizado — o caller decide o
     * fallback (ex.: amount_original do boleto).
     *
     * @param array<string, mixed> $statusData
     */
    public static function extractPaidAmount(array $statusData): ?float
    {
        foreach (self::PAID_AMOUNT_KEYS as $key) {
            if (isset($statusData[$key]) && is_numeric($statusData[$key])) {
                return round(max(0.0, (float) $statusData[$key]), 2);
            }
        }

        foreach (self::historyList($statusData) as $history) {
            if (!self::isLiquidationHistoryEntry($history)) {
                continue;
            }

            foreach (self::PAID_AMOUNT_KEYS as $key) {
                if (isset($history[$key]) && is_numeric($history[$key])) {
                    return round(max(0.0, (float) $history[$key]), 2);
                }
            }

            $amount = self::moneyFromDescription((string) ($history['descricaoHistorico'] ?? ''));
            if ($amount !== null) {
                return $amount;
            }
        }

        return null;
    }

    /**
     * Soma de tarifa(s) bancária(s) lançadas contra o boleto. Se o nível
     * raiz da resposta trouxer um campo estruturado (valorTarifaMovimento/
     * valorTarifa), confia nele como valor agregado e não soma linhas de
     * listaHistorico por cima. Caso contrário, percorre TODO o histórico e
     * SOMA cada item identificado como tarifa (campo estruturado do item,
     * senão parsing textual) — um boleto pode ter mais de uma tarifa
     * lançada (confirmado ao vivo no Sicoob: "TAR. MANUTENÇÃO DE TÍTULO
     * VENCIDO" R$0,20 + "TAR. LIQUIDAÇÃO TIT. REGISTRADO" R$1,30 =
     * R$1,50), então usar só a primeira ocorrência subavalia o total.
     *
     * Retorna null (não 0.0) quando nenhuma tarifa é encontrada, para o
     * caller distinguir "sem tarifa" de "tarifa zero".
     *
     * @param array<string, mixed> $statusData
     */
    public static function extractBankFee(array $statusData): ?float
    {
        foreach (self::FEE_KEYS as $key) {
            if (isset($statusData[$key]) && is_numeric($statusData[$key])) {
                return round(max(0.0, (float) $statusData[$key]), 2);
            }
        }

        $total = 0.0;
        $found = false;

        foreach (self::historyList($statusData) as $history) {
            $fee = self::feeFromHistoryEntry($history);
            if ($fee !== null) {
                $total += $fee;
                $found  = true;
            }
        }

        return $found ? round(max(0.0, $total), 2) : null;
    }

    /**
     * Mesmo critério de identificação/valor de extractBankFee() (via
     * feeFromHistoryEntry()), mas devolve o detalhe item a item em vez da
     * soma — usado para persistir bank_fee_breakdown e exibi-lo na tela de
     * detalhes do boleto.
     *
     * Retorna [] quando não há detalhe item a item disponível — isso inclui
     * o caso em que só existe um campo agregado no nível raiz da resposta
     * (valorTarifaMovimento/valorTarifa): nesse caso extractBankFee() ainda
     * devolve o total (prioriza o campo agregado sobre listaHistorico), mas
     * não há como saber a composição, então NÃO fabricamos um item sintético
     * — o caller deve tratar [] como "sem detalhe conhecido", mostrando só o
     * total (mesmo comportamento de hoje), nunca como "sem tarifa".
     *
     * Quando não-vazio, a soma de 'valor' de todos os itens é sempre igual ao
     * retorno de extractBankFee() para a mesma resposta (mesma fonte de
     * verdade via feeFromHistoryEntry(), nunca deve divergir).
     *
     * 'descricao' é o texto bruto de descricaoHistorico do item quando
     * disponível; cai para 'Tarifa bancária' quando o item só tem campo
     * estruturado (valorTarifaMovimento/valorTarifa) sem texto. 'data' é
     * dataHistorico do item, ou null quando não disponível.
     *
     * @param array<string, mixed> $statusData
     * @return list<array{descricao: string, valor: float, data: ?string}>
     */
    public static function extractBankFeeBreakdown(array $statusData): array
    {
        foreach (self::FEE_KEYS as $key) {
            if (isset($statusData[$key]) && is_numeric($statusData[$key])) {
                return []; // só total agregado conhecido, sem composição — ver docblock
            }
        }

        $breakdown = [];

        foreach (self::historyList($statusData) as $history) {
            $fee = self::feeFromHistoryEntry($history);
            if ($fee === null) {
                continue;
            }

            $description = trim((string) ($history['descricaoHistorico'] ?? ''));

            $breakdown[] = [
                'descricao' => $description !== '' ? $description : 'Tarifa bancária',
                'valor'     => $fee,
                'data'      => isset($history['dataHistorico']) ? (string) $history['dataHistorico'] : null,
            ];
        }

        return $breakdown;
    }

    /**
     * Item de listaHistorico é uma linha de liquidação/pagamento do
     * boleto. Público porque BoletoStatusPollService::extractPaymentDate()
     * também precisa dessa classificação (mesma fonte de verdade — evita
     * duplicar a heurística e ela divergir de novo no futuro).
     *
     * @param array<string, mixed> $history
     */
    public static function isLiquidationHistoryEntry(array $history): bool
    {
        $type = trim((string) ($history['tipoHistorico'] ?? ''));

        // Uma linha de TARIFA (tipo 4) nunca é liquidação, mesmo que sua
        // descrição contenha a palavra "liquidação" — a própria Sicoob
        // nomeia uma tarifa como "TAR. LIQUIDAÇÃO TIT. REGISTRADO"
        // (confirmado ao vivo, boleto 205675). Sem esse guard, a
        // heurística textual abaixo colide com a linha de tarifa e extrai
        // o valor dela (R$1,30) como se fosse o valor pago do boleto
        // inteiro, ANTES de chegar na linha real de liquidação (tipo 6).
        if ($type === '4') {
            return false;
        }

        $description = self::normalizeText((string) ($history['descricaoHistorico'] ?? ''));

        return $type === '6'
            || str_contains($description, 'liquidacao')
            || str_contains($description, 'liquidado')
            || str_contains($description, 'pagamento');
    }

    /** @param array<string, mixed> $history */
    private static function feeFromHistoryEntry(array $history): ?float
    {
        foreach (self::FEE_KEYS as $key) {
            if (isset($history[$key]) && is_numeric($history[$key])) {
                return round(max(0.0, (float) $history[$key]), 2);
            }
        }

        if (self::isFeeHistoryEntry($history)) {
            return self::moneyFromDescription((string) ($history['descricaoHistorico'] ?? ''));
        }

        return null;
    }

    /** @param array<string, mixed> $history */
    private static function isFeeHistoryEntry(array $history): bool
    {
        $type = trim((string) ($history['tipoHistorico'] ?? ''));

        // Simetria com isLiquidationHistoryEntry(): uma linha de
        // LIQUIDAÇÃO (tipo 6) nunca é tarifa, mesmo que o texto viesse a
        // mencionar "tarifa" por algum motivo. Não observado nos dados
        // reais até agora, mas barato de garantir.
        if ($type === '6') {
            return false;
        }

        $description = self::normalizeText((string) ($history['descricaoHistorico'] ?? ''));

        return $type === '4'
            || str_contains($description, 'tarifa')
            || str_contains($description, 'tar ');
    }

    private static function moneyFromDescription(string $description): ?float
    {
        if (!preg_match_all('/R\\$\\s*([0-9.]+(?:,[0-9]{2})?)/i', $description, $matches)) {
            return null;
        }

        $raw = end($matches[1]);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $normalized = str_replace('.', '', $raw);
        $normalized = str_replace(',', '.', $normalized);

        return is_numeric($normalized) ? round(max(0.0, (float) $normalized), 2) : null;
    }

    private static function normalizeText(string $value): string
    {
        $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $text = $text === false ? $value : $text;
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9 ]+/', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    /**
     * @param array<string, mixed> $statusData
     * @return list<array<string, mixed>>
     */
    private static function historyList(array $statusData): array
    {
        $list = $statusData['listaHistorico'] ?? [];
        if (!is_array($list)) {
            return [];
        }

        return array_values(array_filter($list, static fn (mixed $item): bool => is_array($item)));
    }
}
