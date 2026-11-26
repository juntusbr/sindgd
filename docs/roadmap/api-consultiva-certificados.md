# Fase 21B/21C: API Consultiva para Sistema de Certificados

## Status
Milestones 1, 2 e 3 entregues em 2026-06-17. A versão implementada cobre token técnico por tenant, rate limit configurável por token, auditoria de chamadas externas, consulta read-only de elegibilidade REPIS/adimplência, geração/reuso de link público para boletos pendentes, sincronização incremental e detalhe pontual de contribuintes e escritórios, com documentação completa no OpenAPI da Fase 25.

## Contexto
O SindG passa a ser a fonte de verdade para cadastro, arrecadação, boletos, adimplência e elegibilidade REPIS. O sistema externo de certificados continua responsável por login externo, requerimentos, emissão, PDF, QR Code e verificação pública.

A integração de curto prazo é CSV compatível. A evolução correta é o sistema de certificados consultar o SindG por API read-only, sem acessar banco diretamente e sem duplicar regra financeira.

## Objetivos
- Permitir que o sistema de certificados consulte contribuintes e escritórios atualizados.
- Permitir validação de elegibilidade REPIS/adimplência por exercício.
- Reduzir dependência de exportação/importação manual de CSV.
- Manter auditoria por tenant, origem técnica e volume de consultas.
- Expor apenas dados mínimos necessários para a emissão externa.

## Fora de Escopo
- Emitir certificado dentro do SindG.
- Alterar workflow, templates, PDF, QR Code ou verificação pública do sistema de certificados.
- Expor boletos completos, credenciais bancárias, logs internos ou dados sensíveis desnecessários.
- Permitir escrita externa no SindG.
- Criar usuários do SindG para contribuintes ou escritórios.

## Autenticação Técnica
Endpoints da Fase 21B não devem usar sessão de usuário comum.

Modelo implementado:
- token técnico por tenant e sistema consumidor;
- header `Authorization: Bearer {token}`;
- token armazenado apenas como hash SHA-256 no SindG;
- escopo mínimo, por exemplo `certificates.read`;
- status ativo/inativo;
- expiração opcional;
- rotação manual pelo SHZ Master;
- auditoria de toda consulta.

Tabela `tenant_integration_tokens`:
- `tenant_integration_tokens.id`;
- `tenant_id`;
- `name`;
- `scope`;
- `token_hash`;
- `token_prefix`;
- `status`;
- `expires_at`;
- `last_used_at`;
- `revoked_at`;
- `created_by`;
- timestamps.

Tabela `integration_api_logs`:
- tenant;
- token/integrador;
- endpoint;
- IP;
- parâmetros mascarados;
- HTTP status;
- total retornado;
- tempo de execução.

## Regras de Segurança
- Toda resposta deve ser tenant-scoped.
- Todo endpoint deve ser read-only.
- Dados pessoais devem ser mínimos e proporcionais ao uso do certificado.
- CNPJ/CPF pode ser retornado ao integrador técnico, mas logs devem mascarar.
- Respostas não devem incluir tokens, senhas, certificados, dados bancários ou payloads internos.
- Consultas devem registrar IP, tenant, endpoint, parâmetros principais e quantidade de registros retornados.
- Listagens devem ter paginação obrigatória.
- Rate limit deve ser aplicado por token (implementado: padrão 30 requisições/60s por token, global entre endpoints, contado via `integration_api_logs`; a SHZ Master pode configurar limite específico por token; excedente retorna `429` com header `Retry-After`).

## Endpoints

### 1. Consultar contribuinte por código externo

Implementado na Fase 21C.

`GET /api/integrations/certificates/companies?external_code={external_code}`

Uso: localizar contribuinte no SindG a partir do `codigoCliente` legado.

Resposta esperada:

```json
{
  "success": true,
  "data": {
    "external_code": "234",
    "name": "A. BELINELLI DE JESUS LTDA",
    "document": "01.379.960/0001-77",
    "status": "active",
    "email": "empresa@exemplo.com.br",
    "city": "Araraquara",
    "uf": "SP",
    "accountant": {
      "external_code": "1",
      "name": "ZZ- ESCRITA PROPRIA"
    },
    "updated_at": "2026-06-17T10:00:00-03:00"
  },
  "message": "Contribuinte encontrado."
}
```

### 2. Consultar contribuinte por documento

Implementado na Fase 21C.

`GET /api/integrations/certificates/companies?document={cnpj}`

Uso: permitir que o sistema de certificados consulte por CNPJ quando não tiver o código legado.

Regras:
- aceitar documento com ou sem máscara;
- suportar preparação para CNPJ alfanumérico quando o schema bancário/fiscal estiver confirmado;
- se houver duplicidade, retornar `409` com orientação para saneamento, não escolher automaticamente.

### 3. Consultar escritório por código externo ou documento

Implementado na Fase 21C.

`GET /api/integrations/certificates/accountants?external_code={external_code}`

Alternativa:

`GET /api/integrations/certificates/accountants?document={documento}`

Uso: permitir que o sistema de certificados resolva o escritório responsável por código legado ou documento quando necessário.

Regras:
- `external_code` tem prioridade sobre `document` quando ambos forem enviados;
- documento duplicado retorna `409`, sem escolha automática;
- resposta retorna somente dados cadastrais mínimos, sem usuários, permissões ou informações internas do SindG.

### 4. Sincronização incremental de contribuintes e escritórios

Implementado na Fase 21C.

`GET /api/integrations/certificates/companies/changes?updated_since={datetime}&limit={n}&after_id={id}`

`GET /api/integrations/certificates/accountants/changes?updated_since={datetime}&limit={n}&after_id={id}`

Uso: descobrir o que mudou em `companies`/`accountants` desde `updated_since`, sem consultar registro por registro.

Decisões de implementação:
- Fonte de dados: `updated_at` direto nas tabelas (não `audit_logs`) — `companies.updated_at`/`accountants.updated_at` já têm `ON UPDATE CURRENT_TIMESTAMP` confiável, e o caso de uso é "estado atual", não diff histórico.
- `status: 0` é o sinal de contribuinte/escritório inativado — não há exclusão física nem coluna `deleted_at`.
- Paginação estável por cursor composto `(updated_at, id)` com `limit` (default 200, máx 500) e `after_id`; resposta inclui `has_more` e `next_cursor`.
- Mesmo escopo `certificates.read` dos demais endpoints; tenant sempre vem do token, nunca de query string.

Resposta:

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "external_code": "234",
        "document": "01.379.***/0001-77",
        "name": "A. BELINELLI DE JESUS LTDA",
        "status": 1,
        "updated_at": "2026-06-17T10:00:00-03:00"
      }
    ],
    "has_more": false,
    "next_cursor": { "updated_at": "2026-06-17T10:00:00-03:00", "id": 234 }
  },
  "message": "Alterações retornadas."
}
```

### 5. Consultar elegibilidade REPIS/adimplência

Implementado na Fase 21B.

`GET /api/integrations/certificates/repis/eligibility?external_code={codigo}&year={ano}`

Alternativa:

`GET /api/integrations/certificates/repis/eligibility?document={cnpj}&year={ano}`

Uso: permitir que o sistema de certificados confirme se o contribuinte está apto antes de liberar emissão.

Resposta esperada:

```json
{
  "success": true,
  "data": {
    "year": 2026,
    "eligible": false,
    "status": "ineligible",
    "reason": "Existe boleto obrigatório em aberto para o exercício.",
    "company": {
      "external_code": "234",
      "name": "A. BELINELLI DE JESUS LTDA",
      "document": "01.379.960/0001-77"
    },
    "required_contributions": [
      {
        "type": "CONTRIBUICAO PATRONAL",
        "required_for_certificate": true,
        "status": "paid",
        "paid_at": "2026-03-10"
      },
      {
        "type": "CONTRIBUICAO SINDICAL",
        "required_for_certificate": true,
        "status": "open",
        "due_date": "2026-04-30",
        "amount_due": 514.00,
        "boleto_public_url": "/app/boletos/segunda-via/?token=..."
      }
    ],
    "checked_at": "2026-06-17T10:00:00-03:00"
  },
  "message": "Elegibilidade calculada."
}
```

Regras implementadas:
- usar apenas tipos de contribuição com `is_required_for_certificate = 1`;
- reutilizar `ComplianceService::evaluateRepis()`, a mesma base do REPIS Gatekeeper;
- considerar boleto pago conforme regra atual do REPIS Gatekeeper;
- contribuinte com `certificate_blocked = 1` deve retornar inapto;
- contribuinte sem porte/regra REPIS configurada deve retornar inapto com motivo claro;
- boleto pendente deve aparecer resumido, sem payload bancário interno.
- para boleto pendente, o endpoint gera ou reaproveita token público seguro de segunda via e retorna URL pública resumida; boletos pagos ou cancelados nunca recebem link nessa resposta.
- `external_code` tem prioridade sobre `document`.
- documento duplicado retorna `409`; pendência cadastral crítica retorna `422`.

### 6. Consultar mudanças desde uma data (índice genérico, multi-entidade)

Avaliar necessidade após uso real de `companies/changes`/`accountants/changes` — pode ser redundante se dois endpoints por entidade já forem suficientes para o sistema de certificados. Planejado para milestone posterior, se necessário.

`GET /api/integrations/certificates/changes?since={datetime}&page=1&per_page=100`

Uso: um índice genérico de mudanças para o consumidor decidir quais entidades buscar.

Resposta deve conter:
- tipo de entidade: `company`, `accountant`, `repis`;
- código externo;
- documento quando aplicável;
- tipo de mudança: `created`, `updated`, `status_changed`, `eligibility_changed`;
- `changed_at`.

## Códigos de Resposta
- `200`: consulta realizada.
- `400`: parâmetros inválidos.
- `401`: token ausente/inválido.
- `403`: token sem escopo ou tenant inativo.
- `404`: contribuinte/escritório não encontrado.
- `409`: duplicidade ou saneamento necessário.
- `422`: regra de negócio impede resposta conclusiva.
- `429`: limite de requisições excedido.
- `500`: erro interno com mensagem genérica e log técnico.

## Auditoria
Cada chamada deve registrar:
- tenant;
- token/integrador;
- endpoint;
- IP de origem;
- parâmetros principais mascarados quando necessário;
- total retornado;
- status HTTP;
- tempo de execução;
- data/hora.

Não registrar:
- token em claro;
- CPF/CNPJ completo em logs técnicos;
- payload completo de boletos;
- links públicos sensíveis sem mascaramento.

## Milestones de Implementação

### Milestone 1: Fundação de Token Técnico
- [x] Criar tabela de tokens técnicos por tenant.
- [x] Criar tela SHZ Master no detalhe do sindicato, aba **Integrações**, para emissão/rotação/revogação.
- [x] Guard para `Authorization: Bearer`.
- [x] Auditoria básica de consulta.

### Milestone 2: Consulta de Elegibilidade REPIS
- [x] Implementar primeiro endpoint `repis/eligibility`.
- [x] Reaproveitar a lógica do REPIS Gatekeeper.
- [x] Retornar motivos claros e boletos pendentes resumidos.
- [x] Documentar no OpenAPI da Fase 25.

### Milestone 3: Sincronização Cadastral (Fase 21C)
- [x] Implementar `companies/changes` e `accountants/changes` (`updated_since` + paginação por cursor `(updated_at, id)`).
- [x] Implementar rate limit por token (padrão 30 req/60s, configurável por token pela SHZ Master, global entre endpoints, baseado em `integration_api_logs`).
- [x] Documentar no OpenAPI da Fase 25, com `SecurityScheme` Bearer dedicado (`certificateBearerToken`).
- [x] Implementar contribuinte/escritório por código ou documento avulso (endpoint de detalhe pontual).
- [x] Retornar/gerar link público de segunda via apenas para boletos pendentes na elegibilidade REPIS.

### Milestone 4: Índice de Mudanças
- Avaliar necessidade de `/changes` genérico multi-entidade após uso real de `companies/changes`/`accountants/changes` em homologação com o sistema de certificados.
- Se necessário: definir origem de `changed_at` e eventos relevantes (`created`, `updated`, `status_changed`).

## Critérios de Aceite
- Nenhum endpoint exige login de usuário web.
- Token técnico inválido retorna `401`.
- Token sem escopo retorna `403`.
- Todas as consultas ficam auditadas.
- Elegibilidade REPIS bate com a tela REPIS do SindG.
- Respostas não expõem dados bancários ou segredos.
- OpenAPI documenta paths, parâmetros, respostas e erros — feito, tag "Integração Certificados" e `securityScheme` `certificateBearerToken`.
- Sistema de certificados consegue consultar ao menos uma empresa por `external_code` ou documento em ambiente de homologação.
- Token excedendo o limite configurado em 60s recebe `429` com `Retry-After`, sem afetar outros tokens.
- `companies/changes`/`accountants/changes` refletem inativação via `status: 0` e nunca retornam dados de outro tenant.

## Dependências
- REPIS Gatekeeper estável.
- `external_code` preservado em contribuintes e escritórios.
- Política de retenção/logs LGPD definida para consultas externas.
- Fase 25 OpenAPI, ou ao menos spec parcial dos endpoints externos.
