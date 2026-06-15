# Evidências de Teste

Esta pasta registra execuções manuais ou semi-automatizadas que comprovam comportamento técnico do SindG em integrações, sandboxes e fluxos críticos.

## Roteiro Manual de Homologação

- [2026-05-25 - Roteiro de Testes e Homologação de Funcionalidades](2026-05-25_roteiro-homologacao-funcionalidades.md)
- Versão HTML navegável: `/roteiro/` no ambiente publicado, gerada a partir do Markdown com `php tasks/generate_roteiro_html.php`.

## Convenção

- `YYYY-MM-DD_<tema>-setup.md`: preparação de ambiente, massa de dados e pré-requisitos.
- `YYYY-MM-DD_<tema>-runN.md`: resultado de uma execução, incluindo data, executor, passos e conclusão.
- `run_*.txt`: saída bruta opcional de comandos, quando necessário para auditoria.

## Regras

- Não registrar `APP_ENCRYPTION_KEY`, `client_secret`, tokens, certificados, senhas ou chaves reais.
- Preferir evidências resumidas em Markdown; anexar saída bruta apenas quando ela ajudar na reprodução.
- Separar bug de código, limitação de sandbox e regra operacional do banco.
- Usar `PENDING` para passos que dependem de janela de banco ou retry posterior.
- Quando uma execução corrigir bug, registrar a correção aplicada e repetir o passo.

## Testes Bancários

O script principal é:

```bash
php tasks/test_banking_sandbox.php --account {bank_account_id}
```

Ele carrega `.env` automaticamente quando existir. Também é possível definir `APP_ENCRYPTION_KEY` no ambiente, sem escrevê-la nos arquivos de teste.

Para retomar testes que dependem de um boleto já registrado:

```bash
php tasks/test_banking_sandbox.php --account {bank_account_id} --nosso-numero {numero}
```

## Testes de Geração pela UI/API

Para exercitar o mesmo fluxo usado por `/app/boletos/`:

```bash
php tasks/seed_banking_homologation.php {exercise_year}
php tasks/test_boleto_ui_api.php {exercise_year}
```

O usuário padrão é `boleto@email.test`. O script usa `Boleto@123456` por padrão ou `SINDG_BOLETO_TEST_PASSWORD`, quando definida. Ele não deve redefinir senha automaticamente.

Para exercitar geração end-to-end com tabela CCT progressiva:

```bash
php tasks/test_boleto_progressive_ui_api.php {exercise_year}
```

Esse teste usa o Banco do Brasil sandbox e valida cálculo progressivo, persistência em `boletos` e registro API.

Evidências relacionadas:

- [Sicoob — boleto com tabela de portes na segunda via](2026-05-19_sicoob-boleto-tabela-portes-run1.md)
- [Banco do Brasil — boleto com tabela de portes na segunda via](2026-05-19_bb-boleto-tabela-portes-run1.md)

## Testes do Motor de Cálculo

Para validar estratégias CCT sem chamar bancos:

```bash
php tasks/test_calculation_strategies.php --tenant 9 --year 2034
```

Esse teste é transacional e executa `ROLLBACK` no final. Ele cobre `progressive`, `fixed_by_size`, mínimo, máximo, gaps, taxa bancária e encargos de mora.

## Testes de Webhook

Para simular webhooks bancários com HMAC:

```bash
php tasks/test_webhook.php --provider bb --tenant 9
php tasks/test_webhook.php --provider sicoob --tenant 9
```

Pré-requisito: `webhook_secret_enc` configurado em `bank_api_credentials`. O script aceita credenciais salvas como `bb_api`/`sicoob_api` e chama os endpoints canônicos `/webhook/bb/?tenant_id=...` e `/webhook/sicoob/?tenant_id=...`.

## Testes de Resiliência e Logs

Para validar a fila de retry de API bancária com falha transitória controlada:

```bash
php tasks/test_api_retry_queue.php --tenant 9 --bank-account 5
```

O teste é transacional e faz `ROLLBACK` ao final. Ele força falha de rede no OAuth Sicoob sandbox e confirma que `api_retry_queue` reagenda a tentativa.

Para auditar mascaramento em `bank_api_logs`:

```bash
php tasks/audit_bank_api_logs.php
```

O script verifica os registros recentes em busca de CPF/CNPJ não mascarado e termos de segredo como `client_secret`, `access_token`, `Authorization`, `Bearer` e `Basic`.

## Testes de Contingência CNAB

Para validar a fundação CNAB Sicoob 240 sem banco externo:

```bash
php tasks/test_cnab_contingency.php
```

Para validar a fundação CNAB Caixa 240 sem banco externo:

```bash
php tasks/test_cnab_caixa_contingency.php
```

Evidência registrada:

- [2026-05-22 - CNAB Contingência Sicoob Run 1](2026-05-22_cnab-contingencia-sicoob-run1.md)
- [2026-05-22 - CNAB Contingência Caixa Run 1](2026-05-22_cnab-contingencia-caixa-run1.md)

Esses testes validam remessa, retorno em modo fundação, instrução de baixa/cancelamento, rejeições estruturais, resolução `ProviderFactory::forCnab()` e existência das tabelas CNAB. Eles não substituem homologação externa com arquivo real enviado ao banco.

## Testes de Extrato Bancário

Registro inicial da entrega: [2026-05-13 - Extrato Bancário Sandbox Run 1](2026-05-13_extrato-bancario-sandbox-run1.md).

Critério mínimo:
- migration 052 aplicada;
- usuário admin com `tenant.arrecadacao.bank_statement`;
- conta BB ou Sicoob com credenciais de extrato liberadas no banco;
- para BB sandbox recorrente, usar a conta separada de Extratos (`bank_account_id=7`, agência `452`, conta `123873`), sem registro de boleto habilitado;
- consulta de período até 31 dias pela aba Arrecadação → Extrato Bancário;
- `bank_statement_queries`, `bank_statement_entries` e `bank_api_logs` preenchidos sem dados sensíveis expostos.

## Interpretação

- `OK`: comportamento confirmado.
- `PENDING`: execução válida, mas dependente de janela/retry externo.
- `SKIP`: passo ignorado por decisão do teste.
- `SANDBOX-LIMIT`: limitação conhecida do sandbox, sem evidência de bug no código.
- `FAIL`: falha técnica que precisa investigação.
