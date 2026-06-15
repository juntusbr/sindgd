# Solicitações de Alteração Cadastral

## Contexto
O sistema externo de certificados já possui workflow de solicitação de alteração cadastral. No SindG, essa responsabilidade pertence à camada de integração externa (Fase 20), não ao motor de arrecadação.

## Decisão
Esta funcionalidade não será implementada de forma autônoma no SindG. O fluxo de aprovação de alterações sensíveis (razão social, endereço, CNAE, regime, capital social etc.) é gerenciado pelo portal externo e refletido no SindG via integração.

## Escopo na Integração Externa (Fase 20)
- O portal externo envia a alteração aprovada via API para o SindG aplicar no cadastro.
- O SindG aplica a alteração e grava em `audit_logs` com `source = 'external_portal'`.
- Alterações originadas do portal não sobrescrevem cadastro diretamente sem o token de integração.

## Fora do Escopo do SindG Core
- Tela de solicitação interna.
- Workflow de aprovação/rejeição nativo.
- Painel de pendências para admin_sindicato.
