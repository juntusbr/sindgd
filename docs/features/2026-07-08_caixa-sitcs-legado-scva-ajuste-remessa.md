# Caixa SITCS - ajuste por remessa legado SCVA

Em 2026-07-08, o tenant 13 confirmou os dados Caixa:

- Agência `0282-8`;
- conta corrente `404522-9`;
- convênio `0990965`;
- código da entidade sindical `002127.02447-2` / `02447-2`.

No leiaute CNAB240 SITCS, o código completo `002127.02447-2` não é enviado em um único campo. A documentação usa:

- C105 / tipo de entidade sindical: `1` para Sindicato;
- C106 / código sindical: `02447`, 5 dígitos;
- dígito `2` combinado ao código sindical para formar o campo exclusivo CAIXA `2447200`, conforme observado na remessa SCVA.

O prefixo `002127` não aparece em campo próprio no leiaute SITCS nem na remessa SCVA recebida.

Também foi disponibilizada uma remessa gerada pelo SCVA:

`docs/docCAIXA_webservice/sitcs/1783521020443_CB080701.REM.bin`

## Diferenças encontradas

A remessa legado usa, nos campos CNAB SITCS:

- G007/convênio CNAB como `0099096`, derivado dos 6 primeiros dígitos de `0990965` com preenchimento à esquerda;
- campos exclusivos CAIXA como `2447200`, derivado de `02447-2`;
- movimento `01` de inclusão com modalidade/carteira `00`;
- Nosso Número zerado (`000000000000000`) na inclusão;
- primeiro segmento do lote com sequência `00001`.

O SindG estava enviando o convênio completo `0990965`, campos exclusivos zerados, modalidade `14` e Nosso Número local já na inclusão. Isso deixava a guia com aparência de boleto pagável antes da Caixa cadastrar o título, o que explica os testes com `0009 TITULO NAO CADASTRADO`.

## Ajustes aplicados

- `bank_accounts` ganhou `caixa_sitcs_union_digit`.
- A tela/API de contas bancárias passa a capturar o dígito do código sindical.
- A UI passa a chamar o arquivo Caixa/SITCS de remessa, reservando "lote" para agrupamentos internos do SindG.
- `CnabCaixaSitcs240Service` passou a montar `0099096` e `2447200` conforme o legado.
- Segmento P SITCS de inclusão passou a sair com modalidade `00` e Nosso Número zerado.
- Segmento P SITCS passou a preencher `Aceite = A`, conforme a validação C016 da tabela de pré-crítica SITCS. A remessa legado SCVA enviada para comparação usa `N`, mas a documentação oficial lista rejeição quando o campo não confere com `A`.
- O campo G072 / Uso da Empresa do Segmento P passa a sair com identificador único da guia, no padrão `boleto/contribuinte/exercicio`, alinhado ao arquivo SCVA. A competência `0000MM/AAAA` permanece no C011.
- A geração de remessa SITCS deixou de preencher `boletos.nosso_numero`, `codigo_barras` e `linha_digitavel` antes da pré-crítica/retorno Caixa.
- O backfill automático de código de barras no importador de LOG SITCS foi removido.
- As remessas SITCS passam a ser gravadas/baixadas com extensão `.REM.bin`, alinhando o comportamento operacional ao arquivo legado SCVA. O conteúdo permanece texto CNAB240 posicional com CRLF.

## Testes tenant 13

Em 2026-07-08 foi gerada a remessa `000063` com duas guias:

- valor normal `R$ 338,50`;
- valor baixo `R$ 2,50`.

Arquivo gerado:

`storage/cnab/remessas/13/2026/sindg_remessa_caixa_sitcs_cnab240_13_000063_20260708_162828.rem`

Após a geração, o log `SM-EDI.1.32.log` mostrou que a Caixa já havia recebido remessas anteriores até `000064`. Portanto, a `000063` deve ser tratada como teste duplicado/obsoleto para efeito operacional, e a próxima remessa válida do tenant 13 deve usar o sequencial `000065`.

Em seguida, foi obtido o arquivo `docs/docCAIXA_webservice/SUPE1E63G260708REM.RET` pelo botão "salvar" ao lado da remessa. A comparação byte a byte mostrou que ele é idêntico à remessa `000063`, apenas com extensão `.RET`; não contém os códigos de pré-crítica descritos no manual ao final das linhas. O importador SITCS foi ajustado para rejeitar esse tipo de espelho e pedir o LOG real de pré-crítica do Portal da Entidade.

Observação: a remessa `000063` foi gerada antes do ajuste de `Aceite = A`. Qualquer validação desse campo deve ser feita em uma nova remessa, preferencialmente a `000065`.

Em 2026-07-10, como não houve retorno/pre-crítica real das remessas anteriores, a massa de teste foi limpa:

- removidos os boletos `205680` e `205681`;
- removida a remessa `000063` (`cnab_remittance_files.id=13`);
- removido o LOG SITCS antigo importado (`cnab_return_files.id=13`);
- removidos os arquivos físicos correspondentes em `storage/cnab`.

Foi criada nova remessa de teste:

`storage/cnab/remessas/13/2026/sindg_remessa_caixa_sitcs_cnab240_13_000065_20260710_172619.REM.bin`

Guias da remessa `000065`:

- boleto `205682`, valor normal `R$ 338,50`, contribuinte `09570525000137`;
- boleto `205683`, valor baixo `R$ 2,50`, contribuinte `43197396000383`.

Validação local da remessa `000065`: 8 linhas, CRLF, segmentos P/Q com 240 posições, `Aceite=A`, modalidade `00`, Nosso Número zerado, convênio `0099096`, campo exclusivo CAIXA `2447200`, G072 único por guia. Após a geração, `bank_accounts.next_batch_number` da conta SITCS tenant 13 ficou em `66`.
