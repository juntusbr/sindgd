# CCT com Linhas Agrupadas por Tabela

## Objetivo
Corrigir a leitura operacional da tela `/app/cct/`: uma tabela CCT completa é o conjunto de várias linhas com o mesmo tipo de contribuição, exercício e versão. Cada linha representa um porte ou faixa.

## Entrega
- Botão principal renomeado para **Adicionar linha CCT**.
- Modal renomeado para **Nova/Editar linha CCT**.
- A listagem passou a agrupar visualmente as linhas por tipo de contribuição, exercício e versão.
- A tela exibe alerta explicando que, para tipos fixos por porte, ME, EPP, DEMAIS, MEI etc. devem ser cadastrados como linhas separadas dentro da mesma tabela.
- O campo `row_description` foi renomeado na UI para **Descrição impressa da linha**, deixando claro que esse texto aparece na tabela do boleto.

## Decisão
- A modelagem permanece normalizada: `contribution_rates` continua sendo uma linha de CCT.
- O boleto pode exibir a tabela completa do legado quando existirem múltiplas linhas CCT para o mesmo tipo/exercício/versão.
