# Tipos de Contribuição com Abas e Detalhes

## Objetivo
Melhorar a leitura operacional da aba **Tipos de Contribuição** em Cadastros Base, deixando claro quais regimes, portes, conta bancária, cálculo e instruções estão vinculados a cada tipo.

## Entrega
- O modal de criação/edição de Tipo de Contribuição passa a usar abas internas:
  - Básico & Financeiro;
  - Enquadramento;
  - Boleto.
- A tabela ganhou ação **Detalhes**, disponível também para usuários somente leitura.
- O modal de detalhes exibe:
  - descrição;
  - conta bancária;
  - periodicidade;
  - estratégia de cálculo;
  - obrigatoriedade para certificado/REPIS;
  - multa e juros;
  - regimes aplicáveis;
  - portes aplicáveis;
  - instruções curtas do boleto.
- A seção **Valores CCT cadastrados** mostra os portes/faixas que já possuem linha em `contribution_rates`, com exercício, versão, descrição impressa, valor/fórmula, vencimento e status.
- O modal reforça que faixas, valores, alíquotas, vencimentos e versões jurídicas ficam em **Financeiro > CCT e Tabelas de Valores**.
- Quando regimes ou portes ficam sem seleção, a UI passa a comunicar **sem restrição**, e não "todos" de forma solta. Isso significa que registros ativos atuais e futuros ficam elegíveis, mas a cobrança/impressão ainda depende de linhas correspondentes na CCT.

## Arquivo
- `views/pages/master_data.php`
