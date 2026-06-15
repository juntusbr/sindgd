# Extrato Bancário BB/Sicoob

## Contexto
Cobrança bancária já cobre registro/manutenção de boletos e eventos de pagamento. O extrato bancário é uma camada diferente: serve para conferência de tesouraria, auditoria operacional e validação de movimentos da conta corrente.

## Decisão
Extrato fica em `/app/arrecadacao/`, aba “Extrato Bancário”, por ser uma leitura operacional financeira. Não fica em Boletos porque não altera títulos e não fica em Relatórios porque envolve consulta online ao banco.

## Entregue
- Providers BB/Sicoob dedicados para extrato.
- Tokens separados por produto (`cobranca` vs `extrato`).
- Snapshots em `bank_statement_queries`.
- Lançamentos em `bank_statement_entries`.
- CSV auditado.
- Permissão `tenant.arrecadacao.bank_statement`.
- Homologação sandbox BB e Sicoob concluída em 2026-05-13.

## Atenção
- Extrato não substitui retorno bancário.
- Extrato não baixa boleto nesta fase.
- Extrato não faz conciliação automática.
- Produção depende de escopos/produtos bancários liberados e, se exigido pelo banco, mTLS real.
- BB sandbox pode retornar `404` quando a massa/período não tem lançamentos; isso deve ser tratado como pendência de massa de teste, não erro de infraestrutura do SindG.
- BB Extratos usa massas próprias, diferentes da massa de Cobrança. A massa recorrente ficou em conta sandbox separada (`bank_account_id=7`, agência `452`, conta `123873`, MCI `704950857`, `boleto_registration_enabled=0`).
- Contas dedicadas a extrato podem ter registro de boleto desabilitado. Elas aparecem em Configurações/Extrato, mas não em Tipos de Contribuição nem em geração de boletos.

## Evolução Futura
- Conciliação assistida entre extrato e boletos quando retorno/webhook não estiver disponível.
- Agendamento de consultas por conta.
- Alertas de divergência por saldo/movimento.
