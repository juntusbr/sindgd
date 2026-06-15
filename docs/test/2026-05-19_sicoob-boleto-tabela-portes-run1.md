# Sicoob — Boleto com Tabela de Portes na Segunda Via (2026-05-19)

## Objetivo

Validar que o boleto imprimível exibe a tabela CCT completa do tipo de contribuição, e não apenas a linha usada para calcular o contribuinte.

## Massa de Teste

- Tenant: `9` — Teste de Boleto.
- Conta Sicoob: `bank_account_id = 5`.
- Tipo: `HOMOLOGACAO API SICOOB` (`contribution_type_id = 5`).
- Exercício: `2034`.
- Contribuinte: `TECIDOS FARIA DUARTE`.

Foram garantidos os portes ativos de teste:

| Porte | Valor CCT | Descrição impressa |
|---|---:|---|
| ME | 514,00 | Faturamento bruto até 360.000,00 |
| EPP | 1.024,00 | Faturamento bruto de 360.000,00 até 4.800.000,00 |
| DEMAIS | 2.190,00 | Faturamento bruto acima de 4.800.000,00 |
| MEI | 259,00 | Faturamento bruto até 81.000,00 |

## Geração Sicoob

Foi chamado o fluxo real de `/api/boletos/generate/` para o tipo Sicoob:

| Campo | Resultado |
|---|---|
| HTTP | 201 |
| Boleto local | `id = 28` |
| Protocolo | `BOL-9-2034-A20F03A7` |
| Valor calculado | 2.190,00 |
| Tentativa API | 1 |
| Registro API | 0 |
| Resultado bancário | `SANDBOX-LIMIT` |

O sandbox Sicoob retornou novamente o placeholder conhecido de registro. A mensagem amigável classifica corretamente como limitação de sandbox, sem tratar como falha de código.

## Segunda Via

Foi renderizada a rota:

```text
/app/boletos/segunda-via/?id=28&reference_date=2034-05-19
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
| Logo local do Sicoob aparece | OK |
| PDF Chrome Headless A4 | 1 página |

## Correção Aplicada

O template imprimível estava preferindo `min_amount = 0.00` antes de `add_amount`, fazendo linhas `fixed_by_size` aparecerem com valor `0,00`.

Correção:

- `views/boletos/templates/legacy_a4.php` agora usa o primeiro valor positivo entre `add_amount`, `max_amount` e `min_amount`.

## Código de Barras

O banco não “posiciona” o código de barras no HTML/PDF. Ele retorna os dados bancários (`linha_digitavel` e `codigo_barras`) quando o registro é efetivado. O SindG decide onde esses dados aparecem no layout.

Neste run, como o registro Sicoob ficou em `SANDBOX-LIMIT`, o boleto local não recebeu `linha_digitavel` nem `codigo_barras`. Em registro real/homologação plena, esses campos serão renderizados na posição definida pelo template.

## Ajuste Visual Bancário

O template passou a usar asset local de logo bancária por código FEBRABAN. Para Sicoob, o bloco bancário usa `/assets/img/banks/sicoob.svg`; para bancos sem asset mapeado, permanece o fallback textual.

## Ajuste de Espaçamento

Após comparar com o boleto legado, o template A4 foi compactado em margens, fonte, tabela de portes, textos institucionais e ficha bancária. A impressão em Chrome Headless confirmou `Pages: 1` para o boleto Sicoob.

O comprovante de entrega também foi refinado: a área de motivos de não entrega passou para duas colunas compactas, com itens sem quebra de linha, evitando que opções como “Endereço Insuficiente” e “Não existe n. indicado” ocupem duas linhas.

Refinamento posterior: a ficha de compensação deixou de ser renderizada como dois blocos independentes e passou a usar uma grade única, alinhando `Local de Pagamento` com `Vencimento`, `Cedente` com `CNPJ/Agência`, dados do documento com `Nosso Número` e valores na coluna direita, mais próximo do layout legado.

Correção de impressão: o código de barras deixou de depender de `background: #000` e passou a desenhar barras por borda CSS, evitando sumiço quando o navegador imprime sem fundos. Os providers passaram a ignorar arrays vazios no retorno Bolepix.

## Reteste Provider Sicoob

```bash
php tasks/test_banking_sandbox.php --account 5
```

Resultado:

| Passo | Status |
|---|---|
| OAuth2 | OK |
| Registro | SANDBOX-LIMIT |
| Consulta | OK |
| Alterar vencimento | OK |
| Baixa/cancelamento | OK |

Total: 4 OK, 1 SANDBOX-LIMIT, 0 FAIL.
