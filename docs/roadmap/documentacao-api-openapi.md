# Roadmap: Documentação da API — OpenAPI 3.x

## Objetivo

Formalizar o contrato da API interna do SindG em um spec OpenAPI 3.x legível por máquina, substituindo a tabela markdown de `docs/api_endpoints.md` como fonte de verdade sobre endpoints, payloads e permissões — e preparar o terreno para integrações externas futuras.

## Estado Atual

- `docs/api_endpoints.md`: tabela markdown mantida à mão, com rota, método, descrição e permissão mínima por endpoint.
- Sem spec OpenAPI/Swagger para a API do SindG.
- Os arquivos OpenAPI no repositório (`docs/docBB_API/OpenAPI_BB_*.json`) são documentação de terceiros (Banco do Brasil), não do SindG.
- Sem validação de contrato: um endpoint pode mudar sem que a doc reflita.
- Sem renderização interativa para consulta ou teste rápido.

## Proposta

### Milestone 1 — Spec YAML manual para os endpoints core

Criar `docs/api/openapi.yaml` com OpenAPI 3.x cobrindo os módulos operacionais principais:

- Contribuintes (`/api/contribuintes/`)
- Escritórios (`/api/escritorios/`)
- Boletos (`/api/boletos/`)
- Arrecadação (`/api/arrecadacao/`)
- CCT / Tabelas de Valores (`/api/contribution-rates/`)
- Relatórios (`/api/relatorios/`)
- Mala Direta (`/api/mailing/`)
- Usuários (`/api/users/`)
- Auditoria (`/api/audit/`)
- Cadastros Base (`/api/master-data/`, `/api/contribution-types/`)
- Institucional e configurações (`/api/settings/`)

Para cada endpoint documentar:
- Método HTTP e path
- Parâmetros de query (tipos, obrigatório/opcional, exemplo)
- Request body (JSON schema com campos, tipos e exemplos)
- Responses: `200` com envelope `{success, data, message}`, `401`, `403`, `404`, `422`
- Security scheme: cookie de sessão (atual) e futuramente Bearer token para integrações externas
- Tag de permissão mínima como `x-permission` (extensão customizada)

O `docs/api_endpoints.md` passa a ser gerado ou mantido como resumo derivado do YAML, não mais como fonte primária.

### Milestone 2 — Renderização interativa no painel SHZ

Servir o spec via rota no painel SHZ admin:

- `GET /admin/shz/api-docs/` — página com **Scalar** (leve, sem dependências externas, ~120KB) renderizando o YAML
- Acesso restrito a `panel.shz.access`
- Útil para o time durante desenvolvimento e suporte
- Não exposto no painel tenant nem publicamente

Alternativa aceitável: Swagger UI servido via CDN com CSP adequada; Scalar é preferível por ser mais moderno e não exigir iframes.

### Milestone 3 — Validação de contrato (CI ou lint)

- Adicionar `redocly lint docs/api/openapi.yaml` ou `spectral lint` ao processo de revisão
- Garante que qualquer endpoint novo ou alterado atualize o spec antes de ir para produção
- Pode ser um script local (`composer run lint-api`) sem necessidade de CI completo no primeiro momento

### Milestone 4 — Bearer token para integrações externas (Futuro)

Quando as fases de integração externa chegarem (Fase 22 — solicitações cadastrais, Fase 21 — certificados):

- Adicionar autenticação por API Key ou Bearer JWT para chamadas máquina-a-máquina
- O spec OpenAPI já será o contrato formal entregue ao integrador externo
- Gerar SDK client básico (PHP ou TS) a partir do spec com `openapi-generator`

## Não Inclui

- Auto-geração via anotações PHP (`zircote/swagger-php`) — adiciona ruído ao código fonte por benefício marginal dado o volume de endpoints
- Documentação pública / developer portal — API é interna; escopo externo fica para Fase 21/22
- Versionamento de API (`/v1/`, `/v2/`) — não necessário enquanto frontend e backend são deployados juntos
- Mock server automático a partir do spec — útil no futuro para testes de integração externos

## Dependências

- Nenhuma biblioteca nova para o Milestone 1 (YAML puro)
- Milestone 2: Scalar via CDN ou bundle estático em `public/assets/vendor/scalar/`
- Milestone 3: `npm install -g @redocly/cli` ou `spectral` como ferramenta de desenvolvimento local

## Critério de Aceite

- `docs/api/openapi.yaml` válido (lint sem erros) cobrindo todos os endpoints do Milestone 1
- Renderização acessível em `/admin/shz/api-docs/` retornando a UI interativa
- `docs/api_endpoints.md` marcado como derivado/resumo, com link para o YAML como fonte de verdade
- Qualquer endpoint novo documentado no YAML como parte do critério de definição de pronto
