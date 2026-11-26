# Coleções Postman Sicoob — Índice de Uso no SindG

Este índice registra as coleções Postman oficiais anexadas em `docs/docSICOOB_API/` e como elas se relacionam com o SindG.

## Coleções Usadas no SindG

| Coleção | Uso no SindG | Provider/Fluxo |
| --- | --- | --- |
| `386bf6bc7598c289e2011e2f31c0d31b-API-Cobranca-Bancaria-Sicoob-V3-3.postman_collection` | Registro, consulta, alteração de vencimento e baixa/cancelamento de boletos. | `SicoobApiProvider` |
| `c13e59f30aaf6c95d7b88d8e18c7c1d7-API-Conta-Corrente-Sicoob.postman_collection` | Consulta de extrato bancário. | `SicoobStatementProvider` |
| `Pix.postman_collection` | Referência para Pix completo; hoje o SindG usa Bolepix via Cobrança quando `codigoCadastrarPIX=1`. | Roadmap Pix completo |

## Coleções Fora do Escopo Atual

| Coleção | Motivo |
| --- | --- |
| `2c040b7b6f66b3a023e56c2f30fbe553-API-Cobranca-Bancaria-Pagamentos-3.postman_collection` | API para pagar boletos, não para emitir/receber boletos sindicais. |
| `91d4408f020070992311e808993c5cd2-pix-pagamentos.postman_collection` | Transferência/Pagamento Pix, fora do escopo de cobrança recebida. |
| `9f6be05c563b3404d37769372c069ce2-API-Convenios-Pagamentos.postman_collection` | Pagamentos de convênios/arrecadação, não usado no fluxo de contribuições SindG. |
| `ee55c278b3f70d17ee7e7cf129895bd5-poupanca.postman_collection` | Poupança, fora do escopo de arrecadação sindical atual. |

## Escopos OAuth Confirmados nas Coleções

| Produto | Escopo da coleção | Decisão SindG |
| --- | --- | --- |
| Cobrança Bancária V3 | `boletos_inclusao boletos_consulta boletos_alteracao` | Default do `SicoobApiProvider`. Pode ser sobrescrito em `oauth_scope` quando a cooperativa liberar escopo diferente. |
| Conta Corrente | `cco_transferencias cco_consulta openid` na coleção ampla | Default do SindG é `cco_consulta`, pois a fase atual usa apenas consulta de extrato/saldo. Pode ser sobrescrito em `statement_oauth_scope`. |
| Pix API V2 | `cob.read cob.write cobv.write cobv.read lotecobv.write lotecobv.read pix.write pix.read webhook.read webhook.write payloadlocation.write payloadlocation.read` | Roadmap para módulo Pix completo. Bolepix atual permanece via Cobrança. |

## Headers Confirmados

As coleções confirmam o padrão:

- `Authorization: Bearer {token}`;
- `client_id: {client_id}`;
- `Content-Type: application/json`;
- `Accept: application/json`.

O token OAuth usa `grant_type=client_credentials`, `client_id` e `scope`. Conforme `docPortal.md`, o certificado digital do cooperado deve ser usado também na geração do token quando o modelo de integração exigir certificado.

## Observações

- A coleção de Cobrança V3 inclui endpoints de negativação/protesto. Eles permanecem fora do escopo por decisão operacional do SindG.
- A baixa de boleto por API usa `POST /boletos/{nossoNumero}/baixar`.
- A alteração de vencimento usa `PATCH /boletos/{nossoNumero}` com `prorrogacaoVencimento.dataVencimento`.
- A inclusão de Bolepix via Cobrança usa `codigoCadastrarPIX=1`.
