# 2026-05-25 — SMTP Institucional por Tenant

## Resumo
Criada a fundação de configuração SMTP por sindicato em `/app/institucional/`, aba **E-mail e SMTP**. A configuração prepara envio digital futuro da Mala Direta sem misturar identidade de envio do sindicato com usuários do SindG ou configurações globais da SHZ.

## Entregue
- Migration `062_tenant_smtp_settings.sql`.
- Tabela `tenant_smtp_settings` tenant-scoped.
- Endpoints:
  - `GET /api/settings/smtp/`;
  - `POST /api/settings/smtp/`.
- Aba **E-mail e SMTP** na página Institucional.
- Senha SMTP criptografada com `CredentialService`.
- API retorna apenas `password_configured`, nunca a senha.
- Auditoria `UPDATE` em `tenant_smtp_settings`.
- Logs técnicos para atualização da configuração.

## Regras
- SMTP é do tenant/sindicato.
- SMTP não é credencial de usuário.
- SMTP não é configuração global SHZ.
- `contribution_email` continua sendo e-mail público/operacional exibido em boletos.
- POP/IMAP/caixa de entrada do legado ficam fora do escopo permanente; respostas são acompanhadas diretamente no provedor de e-mail do sindicato.
- O disparo digital é feito pelo motor da Mala Direta, em fase separada, usando templates, fila, logs e opt-out.

## Próximos passos
- Leitura POP/IMAP/caixa de entrada não será implementada. Bounces automáticos só podem ser reavaliados via webhook/API de provedor transacional; tracking de abertura e métricas avançadas seguem como evolução opcional.
- Operação real exige SMTP validado e worker/cron da fila ativo.
