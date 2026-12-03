# Envio de boletos ao escritório — pacote em link agrupado

## Configuração

**Institucional → E-mail e SMTP → Template de e-mail de boleto**

- Checkbox **Agrupar boletos ao escritório** (`send_grouped_pdf` — nome legado no banco)
- Só tem efeito com **Destinatário = escritório de contabilidade**

## Comportamento

| Regra | Valor |
|--------|--------|
| Boletos por link | Até **100** por pacote |
| Mais de um e-mail ao mesmo escritório | Assunto ganha sufixo **` — 1/2`**, **` — 2/2`**, etc. |
| Conteúdo do link | HTML com todas as segundas vias (mesmo template do link individual) + botão **Imprimir todos** |
| Validade do link | **60 dias** (`boleto_public_bundle_tokens`) |
| Rota pública | `GET /boleto/pacote/?token=…` |
| Cópia ao contribuinte | Continua **1 e-mail por boleto** com link individual |
| Fallback contribuinte (sem e-mail do escritório) | Link individual |

Não há mais anexo PDF neste modo (evita divergência Dompdf vs navegador).

## API / código

- `BoletoEmailSendService::sendGroupedAccountantBatch`
- `BoletoPublicBundleTokenService`, `BoletoEmailBundleShipmentPlanner`
- Migração `140_boleto_public_bundle_tokens.sql`
- Coluna `send_grouped_pdf` em `tenant_boleto_email_settings` (mantida por compatibilidade)

## Histórico

Versão anterior gerava PDF via Dompdf; substituída por link agrupado em dez/2026.