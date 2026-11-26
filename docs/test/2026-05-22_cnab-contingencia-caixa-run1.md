# CNAB Contingência Caixa — Run 1 (2026-05-22)

## Objetivo

Registrar evidência formal da fundação CNAB Caixa 240 no SindG. Este run valida geração/parsing/estrutura de arquivos e integração com a matriz `ProviderFactory::forCnab()`.

O teste não envia arquivo para a Caixa, não substitui homologação SIGCB/CNAB com convênio real e não valida todas as variações finas do manual bancário. Ele confirma que o SindG já possui um segundo provider CNAB funcional em modo fundação.

## Escopo Testado

- `ProviderFactory::forCnab()` resolve Caixa/FEBRABAN `104` para `CaixaCnabProvider`.
- Banco do Brasil/FEBRABAN `001` segue bloqueado para CNAB até provider próprio/homologado.
- Geração de remessa Caixa CNAB 240.
- Linhas CNAB com 240 posições.
- Header Caixa/FEBRABAN `104`.
- Segmentos `P` e `Q` de registro.
- Parser de retorno em modo fundação.
- Preservação de `nosso_numero` com padding CNAB.
- Geração de instrução CNAB de baixa/cancelamento.
- Rejeição de conta que não seja Caixa `104`.
- Rejeição de retorno com linha fora de 240 posições.
- Rejeição de retorno de banco diferente de `104`.
- Existência das tabelas reais CNAB.

## Comando

```bash
php tasks/test_cnab_caixa_contingency.php
```

## Resultado

```text
# CNAB contingencia Caixa 240
Data: 2026-05-22 21:16:22

[OK] ProviderFactory::forCnab resolve Caixa CNAB para FEBRABAN 104
[OK] ProviderFactory::forCnab bloqueia CNAB BB ainda nao homologado - CNAB 240 Banco do Brasil ainda não foi implementado/homologado no SindG. Use a API BB para cobrança ou planeje o provider CNAB BB.
[OK] Remessa gera 6 linhas para 1 boleto - 6
[OK] Todas as linhas da remessa tem 240 posicoes
[OK] Header de arquivo Caixa 104 presente
[OK] Segmentos P/Q de registro presentes
[OK] Protocolo do boleto consta na remessa
[OK] Parser de retorno em modo fundacao identifica item da remessa
[OK] Parser preserva nosso numero com padding CNAB - 00000000000005061724
[OK] Parser le valor nominal como valor pago em fixture fundacao
[OK] Instrucao gera 6 linhas para 1 boleto - 6
[OK] Todas as linhas da instrucao tem 240 posicoes
[OK] Segmento P da instrucao usa codigo de baixa/cancelamento 02
[OK] Remessa rejeita banco diferente de Caixa 104 - A remessa desta fase aceita apenas contas CAIXA ECONOMICA FEDERAL/FEBRABAN 104.
[OK] Retorno rejeita linha fora de 240 posicoes - Arquivo de retorno deve ter linhas com 240 posições.
[OK] Retorno rejeita banco diferente de 104 - Arquivo de retorno não pertence ao banco CAIXA ECONOMICA FEDERAL/FEBRABAN 104.
[OK] Tabela existe: cnab_remittance_files
[OK] Tabela existe: cnab_remittance_items
[OK] Tabela existe: cnab_return_files
[OK] Tabela existe: cnab_return_items
[OK] Tabela existe: cnab_instruction_files
[OK] Tabela existe: cnab_instruction_items

Resultado: 22/22 OK
```

## Conclusão

A fundação CNAB Caixa 240 está funcional internamente:

- remessa gera arquivo posicional com FEBRABAN `104`;
- retorno rejeita estruturas incompatíveis;
- instrução gera arquivo posicional coerente;
- provider é selecionado pela matriz FEBRABAN.

## Pendências

- Homologação externa com arquivo `.rem` enviado pelo canal Caixa.
- Retorno `.ret` real gerado pela Caixa após processamento.
- Conferência fina com manual, convênio, carteira, código do beneficiário e contrato real.
- Integração WebService SIGCB SOAP/XML segue em fase própria.
