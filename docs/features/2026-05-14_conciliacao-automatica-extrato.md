# Conciliação Automática por Extrato Bancário

## Objetivo
Fechar o ciclo financeiro do SindG cruzando lançamentos reais de extrato BB/Sicoob com boletos, sem substituir webhook, retorno CNAB ou baixa manual auditada.

## Entrega
- Migration `054_bank_reconciliation_foundation.sql`.
- Permissão `tenant.arrecadacao.reconcile`.
- Tabelas:
  - `bank_reconciliation_runs`;
  - `bank_reconciliation_items`.
- Service `BankReconciliationService`.
- Endpoints `/api/arrecadacao/reconciliation/*`.
- Aba “Conciliação” em `/app/arrecadacao/`.

## Regras
- Match forte por `pix_txid`, EndToEndId, nosso número ou protocolo pode aplicar baixa automática.
- Match por valor/data sem identificador forte vira `possible_match`.
- Débitos com taxa/tarifa viram `fee`.
- Débitos de estorno/devolução viram `refund`.
- Créditos sem boleto viram `direct_deposit`.
- Resolução manual exige justificativa e auditoria.

## Fora do Escopo
- Estorno de baixa já aplicada.
- Aprovação dupla.
- Conciliação contábil completa.
- Tratamento avançado de tarifas por contrato bancário.

## Validação
- Migration aplicada.
- Sintaxe PHP validada.
- UI segue o padrão sem reload e sem `window.alert()`.
