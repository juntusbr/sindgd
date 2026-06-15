# Fase 15K — Retry BB após Janela Bancária (2026-05-12)

**Executor:** `tasks/test_banking_sandbox.php`  
**Banco:** Banco do Brasil S.A. (`001`)  
**Conta:** `account_id=6`  
**Ambiente:** sandbox  
**Data/hora:** 2026-05-12 17:40  

---

## Objetivo

Reexecutar as instruções pendentes do Run 1 após a janela operacional de 30 minutos exigida pelo Banco do Brasil para boletos recém-registrados.

**Nosso número testado:** `00031285570000220039`

---

## Comando

```bash
php tasks/test_banking_sandbox.php \
  --account 6 \
  --nosso-numero 00031285570000220039
```

---

## Resultado

| Passo | Resultado | Observação |
|---|---|---|
| 1. testConnection | OK | Token OAuth2 obtido |
| 2. registerBoleto | SKIP | Boleto já registrado no Run 1 |
| 3. queryBoletoStatus | OK | HTTP 200; status normalizado como `unknown` pela resposta mínima |
| 4. alterarVencimento | OK | Vencimento alterado para `2026-06-26` |
| 5. cancelBoleto | OK | Boleto cancelado/baixado |

---

## Evidência em `bank_api_logs`

| Operação | HTTP | Resultado |
|---|---:|---|
| `alterarVencimento` | 200 | OK |
| `cancelBoleto` | 200 | OK |
| `queryBoletoStatus` | 200 | OK |

---

## Conclusão

O fluxo Banco do Brasil API fica homologado pelo script de sandbox para:

- conexão OAuth2;
- registro de boleto;
- consulta de status;
- alteração de vencimento após janela bancária;
- cancelamento/baixa após janela bancária;
- registro das chamadas em `bank_api_logs`.

Próximos testes BB devem focar UI real em `/app/boletos/`, webhooks e retry queue.
