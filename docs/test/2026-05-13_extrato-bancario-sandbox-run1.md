# 2026-05-13 — Extrato Bancário Sandbox Run 1

## Escopo
Validação técnica inicial da Fase 19/15L: infraestrutura de consulta de extrato BB/Sicoob em Arrecadação.

## Resultado Local
- `app/Database/Migrations/052_bank_statement_foundation.sql`: aplicada com sucesso no banco local.
- Tabelas criadas:
  - `bank_statement_queries`
  - `bank_statement_entries`
  - `bank_api_token_cache`
- Coluna criada:
  - `bank_api_credentials.statement_oauth_scope`
- Permissão criada:
  - `tenant.arrecadacao.bank_statement`

## Sintaxe PHP
Validado com `php -l`:
- `app/Contracts/BankStatementProvider.php`
- `app/Banking/BankApiTokenCache.php`
- `app/Banking/StatementProviderFactory.php`
- `app/Banking/BBStatementProvider.php`
- `app/Banking/SicoobStatementProvider.php`
- `app/Controllers/ArrecadacaoController.php`
- `app/Controllers/ConfiguracoesController.php`
- `app/Security/Permissions.php`
- `public/index.php`
- `views/pages/arrecadacao.php`
- `views/pages/configuracoes.php`
- rotas físicas de `/api/arrecadacao/bank-statements/*`

## Validação de UI/Rotas
- `node --check` no JS inline extraído de `views/pages/arrecadacao.php`: OK.
- `node --check` no JS inline extraído de `views/pages/configuracoes.php`: OK.
- Sem ocorrência de `window.alert()` nas páginas alteradas.
- Sem sessão autenticada, rotas `/api/arrecadacao/bank-statements/`, `/entries/` e `/query/` retornam `401`, sem erro 500.
- Login com `boleto@email.test`: OK.
- `GET /api/arrecadacao/bank-statements/accounts/`: OK, retornando contas Sicoob `756` e BB `001`, incluindo a conta separada de BB Extratos.
- `GET /api/arrecadacao/bank-statements/`: OK.

## Chamadas Sandbox
- Sicoob `bank_account_id=5`, período `2026-05-01` a `2026-05-12`: OK.
  - Criou `bank_statement_queries.id = 2`.
  - Persistiu 5 lançamentos em `bank_statement_entries`.
  - Retorno do sandbox veio com dados placeholder/lorem ipsum e valores zerados, mas validou contrato, persistência e UI.
- Exportação CSV do `query_id=2`: OK.
  - HTTP 200.
  - `Content-Type: text/csv; charset=utf-8`.
  - Separador `;`.
- BB `bank_account_id=6`, período `2026-05-01` a `2026-05-12`: API respondeu 500.
  - Criou `bank_statement_queries.id = 1` com `status = error`.
  - `bank_api_logs` registrou provider `bb_extratos_v1`, operação `fetchStatement`, HTTP 500.
  - Mensagem do BB: `codigo 5681411`, `Erro Interno do Servidor`.

## Reteste BB com Massa Oficial
Após revisão da documentação BB, foram ajustados:
- header sandbox `x-br-com-bb-ipa-mciteste` inferido automaticamente para as massas oficiais documentadas;
- formato de data BB para `DDMMAAAA` com remoção apenas de zero à esquerda do número inteiro.

Massas testadas temporariamente:
- `452/123873`, MCI `704950857`;
- `1505/1348`, MCI `178961031`;
- `551/5087`, MCI `26968930`.

Resultado:
- O erro de data inválida foi resolvido.
- As três massas retornaram HTTP `404` sem corpo para o período exemplo `2023-04-19` a `2023-04-23`.
- Conforme a documentação BB, `404` pode indicar conta errada ou inexistência de lançamentos no período.
- A conta local foi restaurada para `1234/123456` após o teste.

## Reteste BB com Massa Oficial e Período Atual
Massa oficial usada temporariamente:
- agência `452`;
- conta `123873`;
- MCI `704950857`;
- período `2026-05-01` a `2026-05-12`.

Resultado:
- HTTP 200.
- Criou `bank_statement_queries.id = 8`.
- `provider = bb_extratos_v1`.
- `entry_count = 90`.
- `total_credit = 716200.36`.
- `total_debit = 417158.30`.
- Exportação CSV do `query_id=8`: OK.
- Auditoria `bank_api_logs`: 65 registros auditados, 0 achados.
- A conta local de cobrança foi restaurada para `1234/123456` após o reteste.

Observação: para novos retestes recorrentes, o ideal é criar uma conta sandbox separada para BB Extratos com a massa `452/123873`, sem reutilizar a conta BB de Cobrança.

## Conta Separada Para BB Extratos
Foi criada uma conta sandbox separada para extratos, sem reutilizar a conta BB de Cobrança:

| Campo | Valor |
|---|---|
| `bank_accounts.id` | 7 |
| Banco | Banco do Brasil S.A. (`001`) |
| Agência | `452` |
| Conta | `123873` |
| MCI sandbox inferido | `704950857` |
| `boleto_registration_enabled` | `0` |
| `statement_oauth_scope` | `extrato-info` |
| Finalidade | Conta BB Extratos sandbox |

Validações após a criação:
- `GET /api/configuracoes/banking-accounts/`: OK, retorna a conta 7 para configuração bancária/API.
- `GET /api/contribution-types/form-data/`: OK, não retorna a conta 7, porque Tipos de Contribuição só usam contas com registro de boleto habilitado.
- Conta 6 permaneceu como conta BB de Cobrança (`1234/123456-7`) e conta 7 ficou dedicada ao produto Extratos.

## Reteste Com Conta Separada
- BB `bank_account_id=7`, período `2026-05-01` a `2026-05-12`: OK.
  - Criou `bank_statement_queries.id = 9`.
  - `provider = bb_extratos_v1`.
  - `entry_count = 90`.
  - `total_credit = 716200.36`.
  - `total_debit = 417158.30`.
  - Persistiu 90 lançamentos em `bank_statement_entries`.
- Exportação CSV do `query_id=9`: OK.
  - HTTP 200.
  - `Content-Type: text/csv; charset=utf-8`.
  - Cabeçalhos em português e separador `;`.
- Sicoob `bank_account_id=5`, período `2026-05-01` a `2026-05-12`: OK.
  - Criou `bank_statement_queries.id = 10`.
  - `provider = sicoob_conta_corrente_v4`.
  - `entry_count = 1`.
  - Retorno sandbox com dados placeholder, validando contrato e persistência.
- Auditoria `bank_api_logs`: 66 registros auditados, 0 achados.

### Reteste após revisão de URLs BB Extratos

O `BBStatementProvider` foi ajustado para selecionar automaticamente a URL de homologação com mTLS (`https://api-extratos.hm.bb.com.br/extratos/v1/`) quando uma credencial sandbox tiver certificado configurado. Sem certificado, permanece usando a URL de homologação sem mTLS (`https://api.hm.bb.com.br/extratos/v1/`), conforme documentação BB.

Reteste com conta 7, sem certificado configurado:
- período `2026-05-01` a `2026-05-12`: OK.
- criou `bank_statement_queries.id = 11`.
- `entry_count = 90`.
- `total_credit = 716200.36`.
- `total_debit = 417158.30`.
- Auditoria `bank_api_logs`: 71 registros auditados, 0 achados.

## Pendência de Sandbox Real
BB e Sicoob passaram no fluxo de extrato sandbox. A pendência agora é operacional: em homologação formal/produção, configurar as contas reais e garantir a liberação bancária dos produtos/escopos de Extrato.

## Critério Para Fechar Homologação
- Aba Arrecadação → Extrato Bancário consulta uma conta BB e uma conta Sicoob. OK.
- `bank_statement_queries` registra sucesso e falha.
- `bank_statement_entries` persiste lançamentos sem duplicar `transaction_id`. OK.
- `bank_api_logs` não expõe tokens, CPF/CNPJ completo, Client Secret ou Authorization. OK.
- CSV exporta com `;` e cabeçalhos em português. OK.
