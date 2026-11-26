# 2026-06-17 — API Certificados Rate Limit e Sincronização Incremental Run 1

## Escopo
Validação da Fase 21C: rate limit por token nos endpoints técnicos da API de certificados e os dois novos endpoints de sincronização incremental (`companies/changes`, `accountants/changes`). Cobre também a anotação OpenAPI dos três endpoints (`repisEligibility`, `companiesChanges`, `accountantsChanges`).

## Ambiente
- Projeto: SindG SHZ dev (`https://sindgd.shz.com.br`), sem migration nova (índice e colunas já existiam).
- Tenant usado no teste: `Sincomercio Araraquara` (`tenant_id=1`).
- Dois tokens técnicos temporários criados via CLI (`tenant_integration_tokens`, escopo `certificates.read`), removidos ao final junto com seus logs em `integration_api_logs`.

## Comandos/Validações

### Sintaxe PHP
- `php -l app/Controllers/CertificateIntegrationController.php`: OK.
- `php -l public/index.php`: OK.
- `php -l app/Core/OpenApiSpec.php`: OK.
- `php -l app/Core/OpenApiSchemas.php`: OK.
- `php -l public/api/integrations/certificates/companies/changes/index.php`: OK.
- `php -l public/api/integrations/certificates/accountants/changes/index.php`: OK.

### Bug encontrado e corrigido durante o teste
Primeira execução de `companies/changes` retornou `500`. Causa: a query usava o mesmo placeholder nomeado (`:updated_since`) duas vezes — com `PDO::ATTR_EMULATE_PREPARES => false` (driver nativo MySQL), placeholders nomeados repetidos não são suportados e geram `PDOException: SQLSTATE[HY093]: Invalid parameter number`. Corrigido usando `:updated_since_a`/`:updated_since_b` distintos, cada um vinculado ao mesmo valor. Também foi adicionado `try/catch` em `changesFeed()` (faltava, diferente de `repisEligibility()`) para não expor stack trace em produção.

### Sincronização incremental

| Cenário | Resultado |
| --- | --- |
| `GET /api/integrations/certificates/companies/changes/?updated_since=2020-01-01 00:00:00&limit=2` | `200`, 2 itens, `has_more=true`, `next_cursor` com `updated_at`/`id` do último item. |
| Repetir com `after_id` do `next_cursor` | `200`, próximos itens sem repetir nem pular registros (paginação estável por cursor composto `(updated_at, id)`). |
| `GET /api/integrations/certificates/accountants/changes/?updated_since=2020-01-01 00:00:00&limit=5` | `200`, escritórios retornados com `document=null` (campo `document` ainda não populado nos registros de teste) e `status=1`. |
| `updated_since` ausente/inválido | `400` com mensagem "Informe um updated_since válido...". |
| Inativar `companies.id=1` (`status=0`) e repetir consulta com `updated_since` anterior | Registro aparece no fim da lista com `status: 0` e `updated_at` atualizado — confirma que inativação é o sinal de "removido", sem exclusão física. |
| Documento mascarado na resposta | Confirmado (`DataMasker::maskDocument`), ex.: `45.***.***/****-10`. |

### Rate limit

| Cenário | Resultado |
| --- | --- |
| 30 requisições com o mesmo token dentro de 60s | Todas `200` (contando também chamadas anteriores de teste dentro da mesma janela — confirma que o contador é cumulativo por `token_id` na janela, não por chamada isolada). |
| Requisição seguinte (31ª+) | `429` com header `Retry-After: 1` e corpo padrão de erro. |
| `integration_api_logs` após o teste | 30 registros `status_code=200`, 1 `status_code=400` (teste de `updated_since` inválido) e 7 `status_code=429` para o token bloqueado. |
| `tenant_integration_tokens.last_used_at` do token bloqueado | Parou de avançar durante o bloqueio (refletindo o horário da última chamada aceita, não das chamadas 429). |
| Segundo token (mesmo tenant) durante o bloqueio do primeiro | `200` normalmente — confirma que o limite é por `token_id`, não por tenant nem global. |

### OpenAPI (Fase 25)
- `php tasks/generate_openapi.php` gerou `docs/api/openapi.yaml`/`.json` sem erros.
- Spec confirmada via script Python: os 3 endpoints (`certificateRepisEligibility`, `certificateCompaniesChanges`, `certificateAccountantsChanges`) aparecem com `security: [{'certificateBearerToken': []}]`, distinto do `session` usado pelos demais controllers.
- `components.securitySchemes` contém `session` e `certificateBearerToken`.
- `components.schemas` contém `ChangesFeedItem`.

## Observações de Segurança
- Token segue armazenado apenas como hash SHA-256; nenhuma chamada de teste expôs token em claro nos logs.
- `integration_api_logs.params_json` mascara documentos via `DataMasker::maskArray`.
- Isolamento multi-tenant mantido: `tenant_id` sempre vem do token autenticado, nunca de query string, em `companiesChanges`/`accountantsChanges`.
- Rate limit reaproveita `integration_api_logs` (sem nova tabela), usando o índice `idx_integration_api_logs_token_created` já existente.

## Pendências Futuras
- Endpoint de detalhe pontual (contribuinte/escritório por código ou documento avulso), se necessário além de `companies/changes`/`accountants/changes`.
- Avaliar necessidade de um índice genérico `/changes` multi-entidade após uso real pelo sistema de certificados em homologação.
- Configuração de limite de rate limit por token/tenant (hoje fixo em código: 30 req/60s).
