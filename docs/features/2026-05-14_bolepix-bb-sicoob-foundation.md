# Fundação Bolepix BB/Sicoob

## Objetivo
Entregar boleto híbrido sobre o fluxo de Cobrança já existente: o boleto continua sendo a entidade operacional principal do SindG, mas contas habilitadas podem solicitar QR Code Pix/copia-e-cola ao registrar boletos via API BB/Sicoob.

## Entrega
- Migration `053_bolepix_foundation.sql`.
- Contas bancárias com `bolepix_enabled`, `pix_key`, `pix_key_type` e `pix_expiration_seconds`.
- Boletos com `pix_txid`, QR/copia-e-cola, location, status Pix, confirmação Pix e EndToEndId.
- `SicoobApiProvider` envia `codigoCadastrarPIX=1` quando Bolepix estiver ativo.
- `BBApiProvider` envia `indicadorPix=S` e tenta gerar Pix do boleto quando o registro não retornar dados Pix diretamente.
- `/app/boletos/` indica boletos com Bolepix e o preview de segunda via permite copiar o Pix.
- Segunda via HTML exibe Pix copia-e-cola/QR payload quando disponível.
- Webhook reconhece eventos Pix por `txid`/EndToEndId e baixa boleto por `pix_txid`, com fallback por nosso número quando único no evento.

## Atualização 2026-07-07 — Sicoob Produção / Tenant 13

- Bolepix Sicoob foi validado em produção no tenant 13 após liberação do produto Pix pelo banco.
- Para Sicoob, o SindG **não envia uma chave Pix avulsa** no registro do boleto. O payload usa `codigoCadastrarPIX=1`; a chave/conta recebedora é resolvida e validada pelo próprio Sicoob conforme a configuração do convênio/beneficiário.
- Portanto, habilitar Bolepix no SindG depende de:
  - conta Sicoob via API ativa;
  - produto Pix/Bolepix liberado pelo Sicoob para o beneficiário;
  - `bolepix_enabled = 1` na conta bancária do tenant.
- O último teste retornou `pix_copy_paste` em formato EMV copia-e-cola. A impressão/segunda via agora gera o QR Code localmente quando o banco devolve apenas o payload texto, preservando suporte a imagem/base64/URL quando algum provider devolver nesse formato.
- O boleto de teste usado para validar o QR Code foi cancelado no banco quando possível e removido localmente para não afetar relatórios de conformidade.

## Regras
- Conta sem Bolepix ativo segue exatamente no fluxo tradicional.
- Falha na geração Pix não desfaz boleto já registrado; fica visível como erro bancário da tentativa.
- Bolepix não cria módulo Pix completo; Pix é forma de pagamento vinculada ao boleto.
- Devolução Pix, consulta Pix recebidos, QR estático, Pix recorrente e conciliação Pix avançada ficam para fase posterior.
- Envio de boleto por e-mail via banco permanece fora do escopo.

## Validação
- Sintaxe PHP validada para controllers, providers e views alteradas.
- Homologação real depende de credenciais/convênio BB/Sicoob com produto Bolepix/Pix liberado.
