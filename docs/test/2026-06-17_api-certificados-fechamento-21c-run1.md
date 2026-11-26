# 2026-06-17 — API Certificados Fechamento 21C Run 1

## Escopo

Validação complementar da Fase 21C da API consultiva SindG para o sistema externo de certificados.

Esta rodada cobre:
- endpoints pontuais de contribuinte e escritório;
- wrappers físicos para ambientes sem rewrite;
- rate limit configurável por token;
- OpenAPI atualizado;
- documentação de schema e roadmap.

## Ambiente

- Projeto: SindG-SHZ
- Data: 2026-06-17
- Servidor local usado para wrappers físicos: `php -S 127.0.0.1:8897 -t public`
- Tenant usado para teste controlado: `Sincomercio Araraquara`
- Token técnico: temporário, criado apenas para validação e removido ao final.

## Validações Executadas

### Sintaxe PHP

Comandos executados:

```bash
php -l app/Controllers/CertificateIntegrationController.php
php -l app/Core/OpenApiSchemas.php
php -l app/Services/BoletoPublicTokenService.php
php -l views/pages/shz_sindicato_details.php
php -l public/api/integrations/certificates/companies/index.php
php -l public/api/integrations/certificates/accountants/index.php
```

Resultado: todos sem erro de sintaxe.

### OpenAPI

Confirmado em `docs/api/openapi.yaml`:

- `/api/integrations/certificates/companies`
- `/api/integrations/certificates/accountants`
- `operationId: certificateCompaniesDetail`
- `operationId: certificateAccountantsDetail`
- schema `CertificateDetailItem`

### Endpoints Pontuais

Token temporário criado com `rate_limit_max_requests = 2`.

Chamadas realizadas:

```http
GET /api/integrations/certificates/companies/?external_code=1
Authorization: Bearer {token_temporario}
```

Resultado: `200 OK`, contribuinte retornado com documento mascarado e dados mínimos.

```http
GET /api/integrations/certificates/accountants/?external_code=1
Authorization: Bearer {token_temporario}
```

Resultado: `200 OK`, escritório retornado com dados mínimos.

### Rate Limit Configurável

Terceira chamada dentro da janela de 60 segundos:

```http
GET /api/integrations/certificates/companies/?external_code=1
Authorization: Bearer {token_temporario}
```

Resultado:

- `429 Too Many Requests`
- Header `Retry-After`
- Mensagem amigável: limite de requisições excedido para o token.

### Limpeza

Ao final do teste:

- logs criados pelo token temporário removidos de `integration_api_logs`;
- token temporário removido de `tenant_integration_tokens`.

## Resultado

A Fase 21C está validada para:

- detalhe pontual de contribuinte/escritório;
- autenticação técnica por Bearer token;
- isolamento por tenant via token;
- wrappers físicos sem 404;
- rate limit configurável por token;
- documentação OpenAPI e roadmap alinhados.

## Observações

O sistema externo de certificados ainda não foi alterado para consumir esses endpoints. Esta rodada valida o lado SindG e prepara a homologação futura de consumo real.
