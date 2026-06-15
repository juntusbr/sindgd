# Setup de Sandbox — Tenant "Teste de Boleto" (boleto@email.test)

**Data:** 2026-05-12  
**Objetivo:** Registrar a estrutura de dados criada para testes de sandbox das APIs Sicoob v3 e BB v2.

---

## Tenant

| Campo | Valor |
|---|---|
| `tenants.id` | **9** |
| `tenants.name` | Teste de Boleto |
| `tenants.cnpj` | 02936835000183 |
| Usuário de teste | `boleto@email.test` (`users.id = 26`) |
| Senha de homologação | `Boleto@123456` |

---

## Bancos criados (`banks`)

```sql
INSERT INTO banks (tenant_id, code_febraban, name, status) VALUES
  (9, '756', 'Banco Cooperativo Sicoob', 1),  -- id = 5
  (9, '001', 'Banco do Brasil S.A.',     1);  -- id = 6
```

| `id` | `code_febraban` | `name` |
|---|---|---|
| 5 | 756 | Banco Cooperativo Sicoob |
| 6 | 001 | Banco do Brasil S.A. |

---

## Agências criadas (`bank_branches`)

```sql
INSERT INTO bank_branches (tenant_id, bank_id, code, digit, name, status) VALUES
  (9, 5, '3000', '0', 'Agência Sicoob Sandbox', 1),  -- id = 5
  (9, 6, '1234', '0', 'Agência BB Sandbox',     1);  -- id = 6
```

| `id` | `bank_id` | `code` | `name` |
|---|---|---|---|
| 5 | 5 (Sicoob) | 3000 | Agência Sicoob Sandbox |
| 6 | 6 (BB) | 1234 | Agência BB Sandbox |

---

## Contas criadas (`bank_accounts`)

```sql
INSERT INTO bank_accounts
  (tenant_id, branch_id, number, digit, account_type,
   agreement_code, wallet_code, wallet_variation,
   purpose, boleto_fee, boleto_registration_enabled,
   next_batch_number, next_boleto_number, status)
VALUES
  -- Sicoob sandbox (id = 5)
  (9, 5, '000001', '0', 'checking',
   '100001', '', '',
   'Conta cobrança Sicoob sandbox', 0.00, 1, 1, 1, 1),

  -- BB sandbox (id = 6)
  (9, 6, '123456', '7', 'checking',
   '3128557', '17', '35',
   'Conta cobrança BB sandbox', 0.00, 1, 1, 1, 1);
```

| `id` | Banco | `number` | `agreement_code` | `wallet_code` | `wallet_variation` | Observação |
|---|---|---|---|---|---|---|
| 5 | Sicoob (756) | 000001-0 | 100001 | — | — | Sicoob não usa wallet |
| 6 | BB (001) | 123456-7 | 3128557 | 17 | 35 | Convenio + carteira padrão BB |

### Conta separada para BB Extratos

Para não misturar a massa de Cobrança com a massa oficial de Extratos do BB, foi criada uma conta separada:

| `id` | Banco | Agência | Conta | Registro de boleto | Escopo de extrato | Uso |
|---|---|---|---|---|---|---|
| 7 | BB (001) | 452 | 123873 | Não (`boleto_registration_enabled = 0`) | `extrato-info` | Consulta de extrato sandbox |

Essa conta aparece nas configurações de API bancária e na aba Arrecadação → Extrato Bancário, mas não aparece em Tipos de Contribuição nem em fluxos de geração/registro de boletos.

---

## Credenciais API (`bank_api_credentials`)

As credenciais devem ser cadastradas preferencialmente pela interface de Configurações. Para automações controladas, também é possível usar CLI desde que `APP_ENCRYPTION_KEY` esteja definida no ambiente ou em `.env`.

**Ação necessária:** Acessar a interface de Configurações em `sindgd.shz.com.br` como `boleto@email.test` e adicionar as credenciais de sandbox para cada conta:

| `bank_account_id` | `provider` | `environment` | O que configurar |
|---|---|---|---|
| 5 (Sicoob) | `sicoob_api` | `sandbox` | `client_id` + `client_secret` do portal Sicoob Developers (sandbox) |
| 6 (BB) | `bb_api` | `sandbox` | `client_id` + `client_secret` do portal BB Developers (sandbox) |
| 7 (BB Extratos) | `bb_api` | `sandbox` | mesmas credenciais BB sandbox, com `statement_oauth_scope = extrato-info` |

> O campo `agreement_code` das contas pode precisar ser ajustado para o valor real do sandbox do banco. O valor atual (`100001` para Sicoob, `3128557` para BB) é um placeholder — substitua pelo número do contrato/convênio real fornecido pelo portal sandbox.

---

## Como atualizar `agreement_code` depois

```sql
-- Sicoob: trocar 100001 pelo numeroContrato real do sandbox
UPDATE bank_accounts SET agreement_code = 'SEU_CONTRATO_SANDBOX' WHERE id = 5 AND tenant_id = 9;

-- BB: trocar 3128557 pelo numeroConvenio real do sandbox
UPDATE bank_accounts SET agreement_code = 'SEU_CONVENIO_SANDBOX' WHERE id = 6 AND tenant_id = 9;
```

---

## Próximo passo: executar testes

Após configurar as credenciais via UI, executar:

```bash
# Verificar que as credenciais foram salvas
mysql -usindG -p'...' sindG -e "SELECT id, bank_account_id, provider, environment, status FROM bank_api_credentials WHERE bank_account_id IN (5,6);"

# Rodar o script de testes de sandbox
php tasks/test_banking_sandbox.php --account 5
php tasks/test_banking_sandbox.php --account 6
```

> Nunca registrar `APP_ENCRYPTION_KEY`, `client_secret`, tokens, certificados ou chaves reais em `docs/test`.

> Nota operacional: `tasks/test_boleto_ui_api.php` usa `Boleto@123456` por padrão ou `SINDG_BOLETO_TEST_PASSWORD` quando definida. O script não deve redefinir a senha do usuário automaticamente.

---

## Arquivos de referência

- [app/Banking/SicoobApiProvider.php](../../app/Banking/SicoobApiProvider.php)
- [app/Banking/BBApiProvider.php](../../app/Banking/BBApiProvider.php)
- [docs/docSICOOB_API/Cobranca_Bancaria.md](../docSICOOB_API/Cobranca_Bancaria.md)
- [docs/docBB_API/Cobrancas.md](../docBB_API/Cobrancas.md)
