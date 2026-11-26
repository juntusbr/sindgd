# Sandbox API — Run 1 (2026-05-12)

**Executor:** tasks/test_banking_sandbox.php  
**APP_ENCRYPTION_KEY:** presente (`.env`)  
**Data/hora início:** 2026-05-12 16:29

---

## Sicoob (account_id=5)  `756 · sandbox · token_type=static`

| Passo | Resultado | Observação |
|---|---|---|
| 1. testConnection | ✅ OK | Token estático válido (expira 2026-06-11) |
| 2. registerBoleto | ⚠️ SANDBOX-LIMIT | `{"mensagem":"string","codigo":"string"}` — resposta placeholder do sandbox Sicoob; não é bug de código |
| 3. queryBoletoStatus | ✅ OK | Status `unknown` (sandbox retorna body mínimo); pipeline de parsing OK |
| 4. **alterarVencimento** | ✅ **OK** | PATCH aceito → 204 No Content; `newDueDate=2026-06-26` |
| 5. cancelBoleto | ⚠️ SANDBOX-LIMIT | Mesmo placeholder do sandbox; não é bug de código |

**Conclusão Sicoob:** autenticação, consulta e `alterarVencimento` funcionam contra o sandbox. Register/cancel retornam placeholder (limitação conhecida do sandbox Sicoob, não afeta produção).

---

## BB (account_id=6)  `001 · sandbox · token_type=oauth2`

### Bugs corrigidos durante esta run

| Erro encontrado | Correção |
|---|---|
| CNPJ `12345678000199` inválido (dígito verificador errado) | Trocado depois para CNPJ oficial de homologação BB: `74910037000193` |
| Data da multa = data de vencimento (BB rejeita) | `BBApiProvider::buildRegistrationPayload()` — multa agora usa `due_date + 1 day` |
| nosso_numero `1001` duplicado (BB sandbox guardou o boleto mesmo retornando erro de multa) | Script alterado para usar `50000 + date('His')` por run |

### Resultado final desta run (16:37)

| Passo | Resultado | Observação |
|---|---|---|
| 1. testConnection | ✅ OK | OAuth2 token renovado com sucesso |
| 2. registerBoleto | ✅ OK | `nossoNumero=00031285570000213706`; linha_digitável e código de barras gerados corretamente |
| 3. queryBoletoStatus | ✅ OK | Status `unknown` (sandbox BB retorna body vazio após registro recente) |
| 4. **alterarVencimento** | ⏳ PENDING | BB rejeita instrução em boleto registrado há < 30 min (regra de negócio, não bug) |
| 5. cancelBoleto | ⏳ PENDING | Mesma restrição de 30 min |

**nossoNumero para retry:** `00031285570000213706`  
**Retry liberado a partir de:** ~17:10

---

## Próximo passo

```bash
# Após 17:10 — alterar vencimento e cancelar o boleto BB já registrado
php tasks/test_banking_sandbox.php \
  --account 6 \
  --nosso-numero 00031285570000213706 \
  2>&1 | tee docs/test/run_20260512_bb_retry.txt
```
