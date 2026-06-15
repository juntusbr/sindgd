# Fase 15K — Geração UI/API com CCT Progressiva (2026-05-13)

**Executor:** `tasks/test_boleto_progressive_ui_api.php`  
**Ambiente:** sandbox  
**Tenant:** `9` — Teste de Boleto  
**Usuário:** `boleto@email.test`  
**Banco:** Banco do Brasil (`001`)  

---

## Objetivo

Validar o fluxo end-to-end de geração de boleto pela mesma API usada por `/app/boletos/`, mas usando uma tabela CCT com `calculation_strategy = progressive`.

Este teste complementa:

- [2026-05-12_banking-api-ui-generation-run1.md](2026-05-12_banking-api-ui-generation-run1.md), que usou `fixed_by_size`;
- [2026-05-13_motor-calculo-cct-run1.md](2026-05-13_motor-calculo-cct-run1.md), que validou o motor de cálculo sem chamada bancária.

---

## Comando

```bash
php tasks/test_boleto_progressive_ui_api.php 2035
```

---

## Massa de Teste

O script garante:

- tipo `HOMOLOGACAO API BB PROGRESSIVA`;
- vínculo com a conta BB sandbox `bank_account_id = 6`;
- faixas progressivas para o exercício informado;
- vínculo do contribuinte oficial de homologação BB.

Contribuinte usado:

| Campo | Valor |
|---|---|
| Razão social | `TECIDOS FARIA DUARTE` |
| CNPJ | `74.910.037/0001-93` |
| Capital social | `7.200.000,00` |

Faixa aplicada:

| Campo | Valor |
|---|---|
| `row_description` | `Progressiva teto` |
| `range_start` | `100.000,01` |
| `range_end` | `NULL` |
| `aliquot` | `0.020000` |
| `add_amount` | `100,00` |
| `max_amount` | `1.000,00` |

Resultado esperado: cálculo bruto acima de `1.000,00`, limitado por `max_amount = 1.000,00`.

---

## Resultado

```text
Generate HTTP 201 — Boletos gerados com sucesso.

[OK] Valor progressivo persistido: 1000.00 esperado 1000
[OK] Tentativa API: 1
[OK] Registro API BB: 1/1
```

Persistência confirmada:

| Campo | Valor |
|---|---|
| `boletos.id` | `23` |
| `protocol` | `BOL-9-2035-56BA6972` |
| `amount_original` | `1000.00` |
| `total_due_amount` | `1000.00` |
| `contribution_rate_id` | `30` |
| `bank_registration_method` | `api` |
| `nosso_numero` | `00031285570000883526` |
| `linha_digitavel` | presente |
| `codigo_barras` | presente |

Resposta resumida:

```json
{
  "batch_id": 22,
  "generated": [
    {
      "id": 23,
      "company_id": 37,
      "protocol": "BOL-9-2035-56BA6972",
      "amount_original": 1000,
      "due_date": "2035-07-02",
      "razao_social": "TECIDOS FARIA DUARTE",
      "cnpj": "74.910.037/0001-93",
      "nosso_numero": "0000883526"
    }
  ],
  "skipped": [],
  "api_registered": 1,
  "api_attempted": 1,
  "api_errors": []
}
```

> Nota: a resposta de geração mostra o `nosso_numero` local temporário antes da normalização final do provider. A linha persistida ficou com o número retornado pelo BB: `00031285570000883526`.

---

## Conclusão

O fluxo end-to-end fica validado para:

- seleção de tabela `progressive`;
- cálculo por capital social;
- aplicação de teto máximo;
- gravação em `boletos.amount_original` e `boletos.total_due_amount`;
- registro API BB com linha digitável e código de barras.

Próximos testes recomendados:

- segunda via para boleto progressivo vencido;
- alteração de vencimento pela UI para o boleto `id=23`;
- webhook BB de liquidação para o boleto registrado.
