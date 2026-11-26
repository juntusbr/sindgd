# Master Data Fase 2: Infraestrutura Bancária

## Objetivo
Implementar os cadastros bancários de suporte ao motor financeiro do SindG-SHZ: bancos, agências e contas correntes.

## Escopo entregue

| Cadastro | Tabela | Campos principais |
| --- | --- | --- |
| Bancos | `banks` | `code_febraban`, `name` |
| Agências | `bank_branches` | `bank_id`, `code`, `digit`, `name` |
| Contas | `bank_accounts` | `branch_id`, `number`, `digit`, `account_type`, `agreement_code`, `purpose` |

## Arquivos principais

| Arquivo | Status | Observação |
| --- | --- | --- |
| `app/Database/Migrations/011_master_data_banking.sql` | Novo | 3 tabelas tenant-scoped com FKs e unicidades. |
| `app/Controllers/BankInfraController.php` | Novo | CRUD completo, tenant isolation, auditoria e logs técnicos. |
| `views/pages/master_data.php` | Editado | Tabs Bancos, Agências e Contas com modais AJAX. |
| `public/index.php` | Editado | Rotas `/api/master-data/*` da Fase 2. |
| `public/api/master-data/*` | Novo | Diretórios físicos para compatibilidade Apache. |

## Rotas
- `GET|POST|PUT|DELETE /api/master-data/banks/?id={id}`
- `PATCH /api/master-data/banks/status/?id={id}`
- `GET|POST|PUT|DELETE /api/master-data/bank-branches/?id={id}`
- `PATCH /api/master-data/bank-branches/status/?id={id}`
- `GET|POST|PUT|DELETE /api/master-data/bank-accounts/?id={id}`
- `PATCH /api/master-data/bank-accounts/status/?id={id}`

## Regras
- Todos os registros pertencem ao tenant da sessão.
- Leitura usa `tenant.master_data.view`.
- Escrita usa `tenant.master_data.manage`.
- Banco com agência vinculada retorna `409` ao excluir.
- Agência com conta vinculada retorna `409` ao excluir.
- Conta aceita `account_type = checking` ou `investment`.
- Toda escrita registra `audit_logs` e espelho no log semanal.

## Próximos passos
- Fase 3: Tipos de Contribuição e Tabelas de Valores.
- Integrar `bank_accounts` aos tipos de contribuição para roteamento de arrecadação.
