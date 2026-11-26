# Banco do Brasil — Boleto com Tabela de Portes na Segunda Via (2026-05-19)

## Objetivo

Validar o mesmo cenário do Sicoob usando Banco do Brasil: tabela CCT com múltiplos portes, geração pela API real do SindG e segunda via com linha digitável/código de barras retornados pelo banco.

## Massa de Teste

- Tenant: `9` — Teste de Boleto.
- Conta BB: `bank_account_id = 6`.
- Tipo: `HOMOLOGACAO API BB` (`contribution_type_id = 6`).
- Exercício: `2034`.
- Contribuinte: `TECIDOS FARIA DUARTE`.

Foram garantidas linhas CCT para os portes:

| Porte | Valor CCT | Descrição impressa |
|---|---:|---|
| ME | 514,00 | Faturamento bruto até 360.000,00 |
| EPP | 1.024,00 | Faturamento bruto de 360.000,00 até 4.800.000,00 |
| DEMAIS | 2.190,00 | Faturamento bruto acima de 4.800.000,00 |
| MEI | 259,00 | Faturamento bruto até 81.000,00 |

## Geração BB

Foi chamado o fluxo real de `/api/boletos/generate/` para o tipo BB.

Resultado:

| Campo | Resultado |
|---|---|
| HTTP | 201 |
| Boleto local | `id = 29` |
| Protocolo | `BOL-9-2034-73D87F7D` |
| Valor calculado | 2.190,00 |
| Tentativa API | 1 |
| Registro API | 1 |
| Erros API | nenhum |

Campos bancários persistidos:

| Campo | Valor |
|---|---|
| `bank_registration_method` | `api` |
| `nosso_numero` | `00031285570000883528` |
| `linha_digitavel` | `00190000090312855700000883528176144150000219000` |
| `codigo_barras` | `00191441500002190000000003128557000088352817` |

## Segunda Via

Foi renderizada a rota:

```text
/app/boletos/segunda-via/?id=29&reference_date=2034-05-19
```

Resultado:

| Verificação | Status |
|---|---|
| HTTP 200 | OK |
| ME aparece | OK |
| EPP aparece | OK |
| DEMAIS aparece | OK |
| MEI aparece | OK |
| Valores 514,00 / 1.024,00 / 2.190,00 / 259,00 aparecem | OK |
| Banco `001-9` aparece | OK |
| Logo local do BB aparece | OK |
| Autenticação mecânica aparece | OK |
| PDF Chrome Headless A4 | 1 página |

## Código de Barras

O Banco do Brasil retornou `linha_digitavel` e `codigo_barras`. O SindG renderizou esses dados na posição definida pelo template A4, confirmando que o layout controla a posição e o banco fornece apenas os dados bancários.

## Ajuste Visual Bancário

O template passou a usar asset local de logo bancária por código FEBRABAN. Para BB, o bloco bancário usa `/assets/img/banks/bb.svg`; para bancos sem asset mapeado, permanece o fallback textual.

## Ajuste de Espaçamento

Após comparar com o boleto legado, o template A4 foi compactado em margens, fonte, tabela de portes, textos institucionais e ficha bancária. A impressão em Chrome Headless confirmou `Pages: 1` para o boleto BB.

O comprovante de entrega também foi refinado: a área de motivos de não entrega passou para duas colunas compactas, com itens sem quebra de linha, evitando que opções como “Endereço Insuficiente” e “Não existe n. indicado” ocupem duas linhas.

Refinamento posterior: a ficha de compensação deixou de ser renderizada como dois blocos independentes e passou a usar uma grade única, alinhando `Local de Pagamento` com `Vencimento`, `Cedente` com `CNPJ/Agência`, dados do documento com `Nosso Número` e valores na coluna direita, mais próximo do layout legado.

Correção de impressão: o código de barras deixou de depender de `background: #000` e passou a desenhar barras por borda CSS, evitando sumiço quando o navegador imprime sem fundos. O Pix gravado como `Array` na massa de teste foi limpo, e os providers passaram a ignorar arrays vazios no retorno Bolepix.
