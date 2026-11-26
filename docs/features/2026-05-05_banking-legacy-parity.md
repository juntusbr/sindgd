# 2026-05-05 - Paridade Bancária com Legado

## Objetivo
Alinhar a infraestrutura bancária do SindG v2.0 com os dados observados no legado, mantendo a arquitetura normalizada entre agência física e conta/contrato bancário.

## Entrega
- Agências (`bank_branches`) passaram a guardar contato e telefone da unidade bancária.
- Contas (`bank_accounts`) passaram a guardar carteira, variação, próximo lote e próximo boleto.
- Convênio continua em Contas como código de cedente/beneficiário.
- A interface de Cadastros Base separa dados físicos da agência e dados de integração bancária da conta.

## Decisão Técnica
No legado, a tela de agência misturava agência, conta e parâmetros de boleto. No v2.0:
- Agência = unidade física/comercial.
- Conta = contrato financeiro e parâmetros de integração.

Essa separação permite múltiplas contas na mesma agência sem duplicar dados físicos.

## Fora de Escopo
- CNAB/remessa/retorno bancário.
- Consumo automático dos sequenciais por geração bancária.
