# Proteção e versionamento de tabelas CCT usadas

## Contexto
`contribution_rates` é a fonte correta das faixas, valores, alíquotas, parcelas e vencimentos usados na geração de boletos. Quando uma faixa já gerou boletos, ela passa a ter valor histórico e jurídico.

## Estado Atual
A proteção base foi implementada: `isRateInUse()` consulta `boletos.contribution_rate_id`, bloqueia edição/exclusão física de faixas usadas e orienta criação de nova versão manual na interface CCT.

## Decisão Oficial
- Faixa usada por boleto é histórico financeiro-jurídico.
- Edição e exclusão física são bloqueadas com `409`.
- Inativação controlada permanece permitida.
- Correções devem ser feitas por nova versão manual, criada conscientemente pelo operador.

## Impacto
- Preservação do histórico financeiro e jurídico.
- Evita divergência entre boletos emitidos e regras de cálculo originais.
- Reduz risco de auditoria em CCT e arrecadação.

## Critério de Aceite Entregue
- Faixa usada por boleto retorna 409 em exclusão.
- Edição de campos de cálculo de faixa usada é bloqueada.
- Nova versão pode ser criada sem alterar boletos já gerados.

## Evoluções Futuras
- Auto-versionamento assistido, caso a operação peça mais fluidez.
- Relatório de impacto antes de inativar uma faixa usada.
- Validação de gaps entre faixas continua registrada em `validacao-gaps-faixas-cct.md`.
