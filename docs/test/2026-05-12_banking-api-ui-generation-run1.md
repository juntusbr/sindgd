# Fase 15K — Geração Real pela UI/API de Boletos (2026-05-12)

**Executor:** `tasks/test_boleto_ui_api.php`  
**Seed auxiliar:** `tasks/seed_banking_homologation.php`  
**Ambiente:** sandbox  
**Tenant:** `9` — Teste de Boleto  
**Usuário:** `boleto@email.test`  

---

## Objetivo

Validar o fluxo usado pela tela `/app/boletos/`, passando por autenticação HTTP, `GET /api/boletos/form-data/` e `POST /api/boletos/generate/`.

Este teste cobre um caminho diferente do provider isolado: ele passa pelo `BoletoController::generate()`, cálculo, criação de lote, persistência local e registro bancário pós-commit.

---

## Massa de Teste

Criada de forma idempotente por:

```bash
php tasks/seed_banking_homologation.php 2033
```

Itens criados/garantidos:

- contribuinte de homologação com CNPJ oficial do sandbox BB: `TECIDOS FARIA DUARTE` (`74910037000193`);
- tipo `HOMOLOGACAO API SICOOB` vinculado à conta Sicoob `account_id=5`;
- tipo `HOMOLOGACAO API BB` vinculado à conta BB `account_id=6`;
- tabela de valores `fixed_by_size` para exercício `2032`;
- vínculo em `company_contribution_types`.

> Observação posterior: este run validou a geração real com `fixed_by_size`. Os testes complementares do motor `progressive`, mínimo, máximo, gaps, taxa bancária e encargos estão registrados em [2026-05-13_motor-calculo-cct-run1.md](2026-05-13_motor-calculo-cct-run1.md).

---

## Comando

```bash
php tasks/test_boleto_ui_api.php 2032
```

---

## Resultado

| Banco | HTTP | Boleto local | Tentativa API | Registro API | Resultado |
|---|---:|---:|---:|---:|---|
| Sicoob (`756`) | 201 | 1 | 1 | 0 | `SANDBOX-LIMIT` por placeholder |
| Banco do Brasil (`001`) | 201 | 1 | 1 | 1 | OK |

### Sicoob

O endpoint real gerou o boleto local, tentou registrar via API e recebeu o placeholder conhecido do sandbox:

```json
{"mensagens":[{"mensagem":"string","codigo":"string"}]}
```

Classificação: `SANDBOX-LIMIT`.

### Banco do Brasil

O endpoint real gerou o boleto local e registrou com sucesso no banco.

Persistência confirmada:

| Campo | Valor |
|---|---|
| `boletos.id` | `22` |
| `protocol` | `BOL-9-2033-6FFCC035` |
| `nosso_numero` | `00031285570000883525` |
| `bank_registration_method` | `api` |
| `linha_digitavel` | presente |
| `codigo_barras` | presente |

---

## Correções Aplicadas Durante o Teste

### 1. Payload do pagador incompleto

O fluxo real não selecionava `cnpj`, endereço e cidade em `companiesForGeneration()`. O provider recebia pagador sem documento/endereço, gerando erro do BB.

Correção:

- `BoletoController::companiesForGeneration()` agora seleciona `cnpj`, endereço, CEP, bairro, cidade e UF.

### 2. Sequência de Nosso Número

O fluxo incrementava `bank_accounts.next_boleto_number` apenas quando o registro API tinha sucesso. Em bancos que podem persistir parcialmente uma tentativa ou rejeitar por duplicidade, isso reutiliza Nosso Número.

Correção:

- `BoletoController::generate()` agora incrementa a sequência por tentativa API (`api_attempted`), não apenas por sucesso (`api_registered`).

### 3. Diagnóstico da geração

A resposta de geração não informava quantos registros API foram tentados/sucedidos.

Correção:

- `POST /api/boletos/generate/` passa a retornar:
  - `api_attempted`;
  - `api_registered`;
  - `api_errors[]`.

### 4. Massa oficial BB

O CNPJ da massa de homologação foi ajustado para um dos documentos oficiais do sandbox BB em `docs/docBB_API/Cobrancas.md`: `74910037000193` (`TECIDOS FARIA DUARTE`). O provider BB também passa a remover zeros à esquerda do documento do pagador, conforme orientação do manual.

---

## Status

| Item | Status |
|---|---|
| Login HTTP do usuário de sandbox | OK |
| `GET /api/boletos/form-data/` | OK |
| Geração local via `/api/boletos/generate/` | OK |
| Registro BB via fluxo real | OK |
| Registro Sicoob via fluxo real | `SANDBOX-LIMIT` |

## Próximos Testes

- Sincronizar status do boleto BB `id=20` via `/api/boletos/sync-bank-status/`.
- Testar alteração/cancelamento via UI/API para o boleto BB registrado.
- Simular webhooks Sicoob e BB com HMAC válido, inválido e duplicado.
- Testar `api_retry_queue` com falha transitória controlada.
- Gerar boleto end-to-end com tipo `progressive`, confirmando `boletos.amount_original` e envio ao provider bancário.
