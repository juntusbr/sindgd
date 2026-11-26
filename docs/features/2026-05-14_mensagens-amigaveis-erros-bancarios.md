# Mensagens Amigáveis para Erros Bancários BB/Sicoob

## Objetivo

Padronizar a experiência de erro das integrações bancárias do SindG. Cobrança e Extrato continuam usando os providers BB/Sicoob existentes, mas respostas cruas do banco deixam de chegar ao operador.

## Entrega

- Criado tradutor central `BankApiErrorTranslator`.
- `BankingApiException` passa a carregar `provider`, `operation`, `category`, `bank_code`, `retryable` e `action_hint`.
- Controllers de Configurações, Boletos e Arrecadação devolvem `data.bank_error` estruturado.
- UI passa a exibir mensagem curta, código bancário quando houver e dica de ação.
- Logs técnicos continuam preservando diagnóstico em `bank_api_logs`, com dados sensíveis mascarados.

## Categorias

- `credential`
- `permission_scope`
- `processing_window`
- `validation`
- `not_found`
- `sandbox_limit`
- `bank_unavailable`
- `network`
- `unknown`

## Decisões

- Usuário final não vê JSON bruto do banco, stack, cURL ou token.
- Payloads técnicos ficam nos logs de integração para suporte.
- PIX/Bolepix e conciliação automática por extrato ficam como próximos pilares bancários.
- Protesto, negativação, alteração de valor nominal e desconto/abatimento por API permanecem fora de escopo.
