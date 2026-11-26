# 2026-06-17 — API Certificados REPIS Run 1

## Escopo
Validação inicial da Fase 21B: token técnico por tenant e endpoint read-only de elegibilidade REPIS/adimplência para o sistema externo de certificados.

## Ambiente
- Projeto: SindG SHZ dev.
- Migration aplicada: `083_certificate_integration_tokens.sql`.
- Tenant usado no teste: `Sincomercio Araraquara` (`tenant_id=1`).
- Contribuinte usado no teste: `external_code=1`.
- Token técnico temporário criado apenas para o teste e removido ao final.

## Comandos/Validações

### Sintaxe PHP
- `php -l app/Controllers/CertificateIntegrationController.php`: OK.
- `php -l public/index.php`: OK.
- `php -l views/pages/shz_sindicato_details.php`: OK.

### Endpoint
Endpoint testado:

```text
GET /api/integrations/certificates/repis/eligibility?external_code=1&year=2026
```

Resultados:

| Cenário | Resultado |
| --- | --- |
| Sem header `Authorization` | `401` com mensagem de token ausente. |
| Token inválido | `401` com mensagem de token inválido. |
| Token válido + `external_code=1&year=2026` | `200`, `eligible=true`, resposta com contribuinte mascarado e contribuições obrigatórias. |
| Token válido sem `year` | `400` com orientação de exercício válido. |
| Token válido com `external_code` inexistente | `404` com contribuinte não encontrado. |
| Token revogado | `403` com mensagem de token revogado/inativo. |
| Entry point físico `/api/integrations/certificates/repis/eligibility/` sem roteador frontal | `401` JSON sem token, confirmando que não cai em 404 HTML do Apache/PHP embutido. |

## Observações de Segurança
- O token é armazenado apenas como hash SHA-256 em `tenant_integration_tokens`.
- Logs externos são gravados em `integration_api_logs`.
- A resposta mascara documento do contribuinte.
- A resposta não expõe credenciais bancárias, payload bancário nem token público novo.
- A URL pública de segunda via só é retornada se já existir token público válido para o boleto; a consulta não cria token de boleto.

## Pendências Futuras
- Adicionar rate limit por token.
- Documentar no OpenAPI da Fase 25.
- Implementar endpoints `updated-since`, `/changes` e consultas cadastrais completas.
