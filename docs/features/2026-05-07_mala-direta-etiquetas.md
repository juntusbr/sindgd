# 2026-05-07 - Mala Direta e Etiquetas

## Objetivo
Criar o módulo `/app/mala-direta/` para consultar contribuintes elegíveis à comunicação física, exportar CSV segmentado e imprimir etiquetas HTML.

## Entrega
- Migration `036_mailing_foundation.sql` com permissões `tenant.feature.mailing`, `tenant.mailing.view` e `tenant.mailing.export`.
- `MailingController` com listagem, form data, exportação CSV e etiquetas imprimíveis.
- View `/app/mala-direta/` com filtros, cards e grid de destinatários.
- Página `/app/mala-direta/etiquetas/` em HTML imprimível A4, 2 colunas por 5 linhas.
- Filtro de etiquetas de contribuintes pagantes em um período, por exercício, tipo de contribuição e data de pagamento, para paridade com o fluxo do legado.
- Sidebar com item Mala Direta quando feature e permissão estão ativas.

## Regras
- Destinatário elegível: contribuinte ativo com `direct_mail_enabled = 1`.
- Todos os dados são filtrados pelo tenant da sessão.
- Exportação CSV e etiquetas exigem `tenant.mailing.export`.
- Operador com apenas visualização não exporta nem imprime.
- Escritórios não entram como destinatários nesta fase.
- E-mails são apenas dados de contato; não há envio digital.

## Auditoria
- CSV registra `MAILING_EXPORT` em `audit_logs` e log técnico semanal.
- Etiquetas registram `MAILING_LABELS_PRINT` em `audit_logs` e log técnico semanal.

## Fora de Escopo
- PDF nativo.
- SMTP.
- Campanhas digitais.
- Fila de disparo.
- `mailing_logs` por campanha.
