# Impressão de Cheques do Legado

## Contexto
O sistema legado exibia campos para liberar impressão de cheques e controlar o número do próximo cheque na tela híbrida de agência/conta.

## Decisão Atual
No SindG, contas bancárias foram separadas de agências e concentram parâmetros de boleto/CNAB. A impressão de cheques não será implementada no fluxo operacional atual.

## Motivo
- O fluxo financeiro prioritário é boleto, remessa, retorno e conciliação bancária.
- Cheques não fazem parte do MVP de arrecadação e aumentariam superfície operacional sem demanda confirmada.
- Caso o sindicato ainda use cheque, o tema deve voltar como módulo específico, com trilha de auditoria e controle próprio.

## Critério Para Retomar
- Confirmação formal de uso atual de cheques.
- Regras de emissão, numeração, cancelamento e auditoria.
- Definição se o cheque é apenas registro administrativo ou impressão oficial.
