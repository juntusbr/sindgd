# CNAB Contingência Sicoob — Run 1 (2026-05-22)

## Objetivo
Registrar evidência formal da contingência CNAB Sicoob 240 do SindG, separando:

- **fundação técnica validada internamente**: geração/parsing/estrutura de arquivos e tabelas;
- **homologação bancária externa**: validação final com manual, convênio e canal real do banco.

Este run não chama API externa e não envia arquivo ao banco. Ele valida a base de contingência que sustenta remessa, retorno e instruções no SindG.

## Escopo Testado
- Resolução explícita `ProviderFactory::forCnab()` separada de `ProviderFactory::for()` da API.
- Conta Sicoob/FEBRABAN `756` resolve para `SicoobCnabProvider`, mesmo que a conta possa ter provider API em outro fluxo.
- Banco do Brasil/FEBRABAN `001` e Caixa/FEBRABAN `104` são bloqueados para CNAB até provider próprio/homologado.
- Geração de remessa Sicoob CNAB 240.
- Linhas CNAB com 240 posições.
- Header Sicoob/FEBRABAN `756`.
- Segmentos `P` e `Q` de registro.
- Parser de retorno em modo fundação.
- Preservação de `nosso_numero` com padding CNAB.
- Valor nominal lido como valor pago em fixture de fundação.
- Geração de instrução CNAB de baixa/cancelamento.
- Rejeição de banco diferente de Sicoob.
- Rejeição de retorno com linha fora de 240 posições.
- Rejeição de retorno de banco diferente de `756`.
- Existência das tabelas reais:
  - `cnab_remittance_files`;
  - `cnab_remittance_items`;
  - `cnab_return_files`;
  - `cnab_return_items`;
  - `cnab_instruction_files`;
  - `cnab_instruction_items`.

## Comando
```bash
php tasks/test_cnab_contingency.php
```

## Resultado
```text
# CNAB contingencia Sicoob 240
Data: 2026-05-22 21:16:20

[OK] ProviderFactory::forCnab resolve Sicoob CNAB para FEBRABAN 756
[OK] ProviderFactory::forCnab bloqueia CNAB BB ainda nao homologado - CNAB 240 Banco do Brasil ainda não foi implementado/homologado no SindG. Use a API BB para cobrança ou planeje o provider CNAB BB.
[OK] ProviderFactory::forCnab resolve Caixa CNAB para FEBRABAN 104
[OK] Remessa gera 6 linhas para 1 boleto - 6
[OK] Todas as linhas da remessa tem 240 posicoes
[OK] Header de arquivo Sicoob 756 presente
[OK] Segmentos P/Q de registro presentes
[OK] Protocolo do boleto consta na remessa
[OK] Parser de retorno em modo fundacao identifica item da remessa
[OK] Parser preserva nosso numero com padding CNAB - 00000000000005061724
[OK] Parser le valor nominal como valor pago em fixture fundacao
[OK] Instrucao gera 6 linhas para 1 boleto - 6
[OK] Todas as linhas da instrucao tem 240 posicoes
[OK] Segmento P da instrucao usa codigo de baixa/cancelamento 02
[OK] Remessa rejeita banco diferente de Sicoob 756 - A remessa desta fase aceita apenas contas BANCO COOPERATIVO SICOOB/FEBRABAN 756.
[OK] Retorno rejeita linha fora de 240 posicoes - Arquivo de retorno deve ter linhas com 240 posições.
[OK] Retorno rejeita banco diferente de 756 - Arquivo de retorno não pertence ao banco BANCO COOPERATIVO SICOOB/FEBRABAN 756.
[OK] Tabela existe: cnab_remittance_files
[OK] Tabela existe: cnab_remittance_items
[OK] Tabela existe: cnab_return_files
[OK] Tabela existe: cnab_return_items
[OK] Tabela existe: cnab_instruction_files
[OK] Tabela existe: cnab_instruction_items

Resultado: 23/23 OK
```

## Conclusão
A contingência CNAB Sicoob 240 está **implementada, documentada e validada internamente** como fundação operacional:

- remessa gera arquivo posicional coerente;
- retorno rejeita estruturas inválidas;
- instrução gera arquivo posicional coerente;
- tabelas de persistência existem no banco.
- resolução CNAB está separada da resolução API, evitando que credenciais API Sicoob impeçam a contingência por arquivo.

## Pendências Fora Deste Run
- Homologação bancária externa com arquivo `.rem` enviado no canal real do Sicoob.
- Retorno `.ret` real do banco após processamento de remessa.
- Conferência fina com manual/convênio real do sindicato.
- CNAB Caixa 240 foi validado separadamente em `2026-05-22_cnab-contingencia-caixa-run1.md`.
- CNAB BB, fora do foco atual porque BB opera via API no SindG.
