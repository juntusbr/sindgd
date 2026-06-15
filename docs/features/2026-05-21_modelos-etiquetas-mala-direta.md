# 2026-05-21 - Modelos Configuráveis de Etiquetas

## Objetivo
Permitir que cada sindicato configure o formato de impressão da Mala Direta conforme seu padrão físico de folha adesiva, envelope ou malote.

## Entrega
- Migration `061_mailing_label_templates.sql` com modelos tenant-scoped.
- Endpoints `/api/mailing/templates/` para listar, criar, editar e inativar modelos.
- UI em `/app/mala-direta/` com modal "Modelos de etiqueta".
- Impressão `/app/mala-direta/etiquetas/` usando `template_id` ou o modelo padrão.

## Regras
- A elegibilidade continua vindo de contribuintes ativos com `direct_mail_enabled = 1`.
- O modelo muda apenas a apresentação da impressão, não altera dados cadastrais.
- Suporta folha adesiva por grade de colunas/linhas, envelope e malote.
- Campos opcionais: remetente, CNPJ, contato, informação de contribuição e texto adicional.

## Fora de Escopo
- PDF nativo.
- Campanhas e fila de disparo.
- Envio postal automático.
