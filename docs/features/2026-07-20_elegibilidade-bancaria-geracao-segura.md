# Elegibilidade Bancária e Geração Segura

Em 2026-07-20 foi adicionada uma camada preventiva para reduzir remessas/boletos bancários rejeitados por cadastro incompleto.

## Objetivo

Padronizar a validação local antes de gerar boletos Sicoob API e guias Caixa SITCS, com motivos rastreáveis no cadastro do contribuinte e retorno claro para o operador.

## Provedores cobertos

- `sicoob_api`
- `caixa_sitcs`

As validações são locais. Não há consulta à API Brasil, CNPJá ou Receita Federal durante a geração.

## Validações locais

Para Sicoob API:

- CNPJ por dígito verificador;
- razão social;
- endereço e número;
- bairro;
- CEP com 8 dígitos;
- cidade;
- UF.

Para Caixa SITCS:

- mesmas validações cadastrais básicas;
- CNAE principal;
- capital social;
- valor maior que zero;
- faixa mínima/máxima quando a conta SITCS estiver configurada como faixa;
- vencimento válido e não anterior à data atual;
- conta Caixa FEBRABAN `104`.

## Flags de qualidade

A validação grava/remova automaticamente flags temporárias em `companies.quality_flags`.

Sicoob:

- `bank_boleto_invalid`
- `bank_boleto_cnpj_invalid`
- `bank_boleto_zip_invalid`
- `bank_boleto_address_incomplete`

SITCS:

- `sitcs_invalid`
- `sitcs_cnpj_invalid`
- `sitcs_address_invalid`
- `sitcs_cnae_invalid`
- `sitcs_capital_invalid`
- `sitcs_value_invalid`
- `sitcs_due_date_invalid`

As flags são recalculadas antes da geração. Corrigiu o cadastro, a próxima validação remove a inelegibilidade correspondente.

## Sicoob API assíncrono

A geração por API deixou de registrar todos os boletos dentro do mesmo request HTTP.

Fluxo atual:

1. valida todos os contribuintes candidatos;
2. se houver inválido, bloqueia a geração e retorna `invalid_companies`;
3. se todos estiverem válidos, cria os boletos locais;
4. cria uma tarefa em `boleto_generation_jobs`;
5. registra boleto por boleto em segundo plano;
6. atualiza progresso por `boleto_generation_job_items`;
7. erros retryable continuam indo para `api_retry_queue`.

Endpoints:

- `GET /api/boletos/generation-jobs/status?id={id}`
- `POST /api/boletos/generation-jobs/process`

Worker:

```bash
php tasks/process_boleto_generation_job.php {job_id}
```

## Caixa SITCS

Na geração de guias:

- contribuintes válidos e inválidos são separados antes de criar as guias;
- se todos forem inválidos, nada é criado;
- se houver mistura, a UI mostra os excluídos e permite gerar somente os válidos.

Na remessa:

- as guias são revalidadas antes de gravar o arquivo;
- se nenhuma guia válida restar, a remessa não é criada e o número não é consumido;
- se houver mistura, a UI confirma a exclusão dos inválidos antes de gravar a remessa.

## UI

- Modal de geração mostra motivos de inelegibilidade.
- Sicoob API mostra modal de progresso com total, registrados, erros e pendentes.
- A tarefa continua no servidor mesmo se o operador fechar o modal.
- A aba de remessas SITCS exibe guias não elegíveis da página carregada com motivo.
- O cadastro de contribuintes ganhou filtros e badges para pendências SITCS.

## Tabelas

- `boleto_generation_jobs`
- `boleto_generation_job_items`

Migration:

```bash
app/Database/Migrations/105_boleto_generation_jobs.sql
```

## Teste automatizado local

Smoke test não destrutivo:

```bash
php tasks/test_banking_eligibility_safe_generation.php --tenant 9
```

Esse teste usa transação com rollback, não chama APIs bancárias externas e valida:

- Sicoob válido/inválido;
- SITCS válido/inválido;
- persistência temporária de `quality_flags`;
- estrutura de status do job assíncrono;
- contadores de `registered`, `errors` e `pending`.
