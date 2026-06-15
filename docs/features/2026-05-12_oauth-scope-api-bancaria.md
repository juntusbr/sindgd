# 2026-05-12 — Escopo OAuth Configurável para APIs Bancárias

## Entrega
- Adicionada migration `051_bank_api_credentials_oauth_scope.sql`.
- `bank_api_credentials.oauth_scope` permite configurar escopos OAuth2 por conta bancária.
- `BBApiProvider` passa a enviar `scope` no token OAuth2, evitando erro `invalid_scope` por escopo vazio.
- `SicoobApiProvider` usa escopo configurável, com padrão `cobranca`.
- Falhas de token/rede nos providers agora retornam erro externo controlado para o teste de conexão.
- Tela de Configurações ganhou campo **Escopo OAuth2**.

## Regras
- Campo vazio usa padrão do provider.
- Banco do Brasil usa por padrão: `cobrancas.boletos-info cobrancas.boletos-requisicao`, conforme OpenAPI Cobranças v2.
- Sicoob usa por padrão: `cobranca`.
- Erros de OAuth/rede devem voltar como `502`, não como falha interna `500`.

## Observação
Erro DNS como `Could not resolve host` indica problema de resolução/rede/endpoint do ambiente. Para Sicoob sandbox, o SindG permite `token_type=static` e override de URL por env `SICOOB_AUTH_URL_SANDBOX`.
