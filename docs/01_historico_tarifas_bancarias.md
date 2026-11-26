# Histórico de Tarifas Bancárias

Esta atualização implementou a preservação histórica do valor de tarifas de boletos, garantindo que relatórios e extratos de períodos passados não sofram alteração caso o banco mude a taxa de emissão no futuro.

## Problema Original
O sistema armazenava a tarifa do boleto como uma configuração global na tabela `bank_accounts`. Quando os relatórios financeiros de fechamento eram gerados, eles subtraíam esse valor global do Total Recebido. O risco contábil acontecia pois, ao atualizar o valor da tarifa no sistema para um novo ano, **todos os pagamentos antigos passavam a adotar o novo valor**, distorcendo os balanços anteriores.

## Solução Implementada
Foi adicionada a inteligência de **"Carimbo de Tarifa"** no momento da liquidação de um boleto.

### 1. Novo Campo no Banco de Dados
A tabela `boletos` recebeu a nova coluna `bank_fee`.
```sql
ALTER TABLE boletos ADD COLUMN bank_fee DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER amount_paid;
```

### 2. Retroatividade (Backfill)
Um script varreu todo o histórico de pagamentos e preencheu a nova coluna `bank_fee` com a tarifa configurada atualmente no banco, garantindo que a base antiga não fique corrompida.

### 3. Captura Automática no Pagamento
Todos os pontos críticos do sistema que registram o pagamento de um boleto foram atualizados para carimbar o valor da tarifa *daquele exato momento*:
- **Conciliação Bancária via Arquivo de Retorno (CNAB)**: `BankReconciliationService.php`
- **Registro via API Pix ou Sicoob Webhooks**: `WebhookController.php`
- **Baixa Manual e Administrativa**: `BoletoController.php`

> [!NOTE]
> A lógica implantada busca o valor atual no banco no momento do pagamento via `COALESCE(boletos.bank_fee, (SELECT boleto_fee FROM bank_accounts ba WHERE ba.id = boletos.bank_account_id LIMIT 1))`, o que significa que o valor se torna imutável após a baixa ser concretizada.

### 4. Relatórios Imunes a Mudanças
O motor de relatórios em `RelatoriosController.php` foi otimizado. Ele deixou de usar a subquery pesada e arriscada:
```diff
- SUM(COALESCE((SELECT ba.boleto_fee FROM bank_accounts ba WHERE ba.id = boletos.bank_account_id LIMIT 1), 0)) AS custo_tarifa_total
+ SUM(COALESCE(boletos.bank_fee, 0)) AS custo_tarifa_total
```
Dessa forma, o "Custo de Tarifa" e o "Total Líquido" visualizados na tela de Relatórios são 100% literais ao valor guardado individualmente em cada boleto.

## Impacto para o Usuário
O Sindicato agora pode alterar o campo "Tarifa por boleto" na página de **Infraestrutura Bancária > Contas** livremente e quantas vezes for necessário (ex: de R$ 1,30 para R$ 1,50). 
- **Boletos já pagos** permanecerão com o custo de R$ 1,30 inalterado no relatório de fechamento do ano anterior.
- **Boletos pagos a partir da alteração** passarão a descontar automaticamente R$ 1,50 do Lucro Líquido.

## Exceção Caixa SITCS
Guias de Contribuição Sindical Urbana da Caixa/SITCS podem trazer dois valores no retorno D+1: o valor pago pelo contribuinte e o valor que efetivamente pertence ao sindicato. A diferença é repasse/dedução SITCS, não tarifa bancária.

No tenant 13, os legados de Contribuição Sindical do banco 104 que haviam sido importados com `MOVIMENTACOES.TARIFA` em `boletos.bank_fee` foram reclassificados:
- `boletos.bank_fee` ficou reservado para tarifa bancária real.
- `boletos.sitcs_distribution_amount` passou a guardar o repasse/dedução SITCS.
- `boletos.sitcs_net_credit_amount` passou a guardar o "Valor do sindicato".

Na interface, o rótulo operacional é:
- **Valor pago**: total pago pelo contribuinte.
- **Valor do sindicato**: parte efetivamente pertencente ao sindicato.
- **Repasse SITCS**: diferença entre valor pago e valor do sindicato.
