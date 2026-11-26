# 2026-07-20 - Caixa SITCS D+1 Retorno Líquido Run 1

## Objetivo
Validar em produção controlada, no tenant 13, o fluxo de retorno D+1 da Caixa/SITCS para guia de Contribuição Sindical Urbana com valor baixo, garantindo leitura correta de valor pago bruto, valor do sindicato e repasse SITCS.

## Arquivos
- Pré-crítica/aceite usada no teste: `docs/docCAIXA_webservice/ret/1784131787071_SUPE1E64W26071539E.RET.bin`
- Retorno D+1 de pagamento usado no teste: `docs/docCAIXA_webservice/ret/1784550534217_SUPE1E64W260720232.RET.bin`

## Resultado Validado
O retorno D+1 foi importado com sucesso e baixou a guia teste.

Valores interpretados do Segmento U SITCS:

| Campo | Valor |
| --- | ---: |
| Valor pago pelo contribuinte | R$ 2,00 |
| Valor do sindicato | R$ 1,20 |
| Repasse SITCS | R$ 0,80 |
| Tarifa bancária | R$ 0,00 |
| Ocorrência | 06 - Liquidação normal |
| Data de crédito | 20/07/2026 |

Foi validado também que, após reversão do retorno D+1, o mesmo arquivo pôde ser reenviado e processado novamente, confirmando que a trava por hash não fica presa quando a remessa de teste é removida.

## Ajustes Confirmados
- `amount_paid` representa o valor bruto pago pelo contribuinte.
- `sitcs_net_credit_amount` guarda o valor do sindicato.
- `sitcs_distribution_amount` guarda o repasse/dedução SITCS.
- `bank_fee` permanece reservado apenas para tarifa bancária real.
- Relatórios e impressões exibem `Repasse SITCS` separado de `Tarifas`.
- O card `Total Líquido` desconta tarifa e repasse SITCS.

## Limpeza
Após o teste bem-sucedido, a guia teste foi removida do banco operacional para não afetar conformidade e relatórios do tenant.

Registros removidos:
- guia teste `TESTE-D1-20260715105414`;
- lote interno `53`;
- remessa CNAB `19` e item `24`;
- retornos `15` e `17`, com itens `17` e `19`;
- auditorias ligadas à guia teste;
- arquivos operacionais em `storage/cnab`.

Os arquivos de referência em `docs/docCAIXA_webservice/ret/` foram preservados como evidência documental.
