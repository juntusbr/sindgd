# Validação de gaps entre faixas CCT

## Status
Entregue como validação consultiva na Fase 13.

## Contexto
O sistema já bloqueia sobreposição de faixas em `contribution_rates`, mas ainda não valida se as faixas cobrem todo o intervalo esperado de capital social sem lacunas.

## Problema Atual
O sistema precisava indicar quando faixas não sobrepostas ainda deixavam lacunas de cobertura. Sem esse alerta, contribuintes com capital social dentro de uma lacuna podem ficar sem tabela de valores aplicável na geração de boletos.

## Proposta de Evolução
- Validação por tipo de contribuição, exercício, versão e porte.
- Identificação de lacunas entre `range_start` e `range_end`.
- Exibição de alerta em `/app/cct/`.
- Política atual: alertar apenas, sem bloquear salvamento ou geração.

## Impacto Esperado
- Reduz falhas de geração de boletos.
- Aumenta confiança no motor financeiro.
- Facilita conferência visual da CCT antes de iniciar arrecadação.

## Critério de Aceite
- Faixas progressivas sem teto final são aceitas quando cobrem o intervalo esperado.
- Gaps retornam alerta claro informando intervalo descoberto.
- Validação considera versões separadamente.

## Evolução Futura
- Bloquear geração de boletos quando houver gaps, caso a operação peça mais rigidez.
- Permitir exceções explícitas documentadas por exercício/tipo.
