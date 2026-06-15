# Extrato Bancário BB/Sicoob

## Objetivo
Implementar consulta consultiva de extrato bancário na aba Arrecadação, usando APIs do Banco do Brasil e Sicoob, com snapshots persistidos, lançamentos normalizados e exportação CSV.

## Entrega
- Migration `052_bank_statement_foundation.sql`.
- Contrato `BankStatementProvider`.
- Providers `BBStatementProvider` e `SicoobStatementProvider`.
- Cache de token por produto em `bank_api_token_cache`, separando `extrato` de `cobranca`.
- Campo `bank_api_credentials.statement_oauth_scope`.
- Endpoints `/api/arrecadacao/bank-statements/*`.
- Aba “Extrato Bancário” em `/app/arrecadacao/`.

## Regras
- Extrato é conferência operacional e não altera boletos.
- Baixa continua por retorno bancário, webhook, conciliação ou baixa manual auditada.
- Período máximo de consulta: 31 dias.
- Sicoob deve ser consultado dentro do mesmo mês.
- Exportação CSV exige `tenant.arrecadacao.bank_statement`.

## Pendências
- Homologação real de extrato depende de escopos/produtos de conta corrente liberados no BB/Sicoob.
- Produção pode exigir certificado/mTLS e convênios reais.
- Conciliação automática por extrato fica fora desta fase.
- BB sandbox requer `x-br-com-bb-ipa-mciteste` para massas oficiais; o provider preenche automaticamente quando a conta bate com uma das massas documentadas.
- Sandbox validado:
  - Sicoob retornou 5 lançamentos placeholder.
  - BB retornou 90 lançamentos usando a massa `452/123873` e período `2026-05-01` a `2026-05-12`.
- A massa BB de Extratos foi separada da conta BB de Cobrança:
  - `bank_account_id=7`;
  - agência `452`;
  - conta `123873`;
  - `boleto_registration_enabled=0`;
  - `statement_oauth_scope=extrato-info`.
- Contas de extrato sem registro de boleto aparecem nas configurações bancárias e na aba Extrato Bancário, mas ficam fora dos vínculos de Tipos de Contribuição.
