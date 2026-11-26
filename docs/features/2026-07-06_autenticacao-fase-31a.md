# Fase 31A — SMTP Global SHZ Master

**Data:** 2026-07-06

## Objetivo

Criar a infraestrutura de e-mail da plataforma SindG: um SMTP global configurável pelo super_admin no painel SHZ Master, usado pelos fluxos de autenticação (recuperação de senha e 2FA das Fases 31B/31C). Tenants continuam usando seu próprio SMTP apenas para boletos e mala direta.

## O que foi entregue

- **Tabela `shz_smtp_settings`** (migration 096): armazena host, porta, criptografia, usuário, senha encriptada (AES-256-CBC via `CredentialService`), remetente e status do último teste de conexão.
- **`ShzSmtpRepository`** (`app/Repositories/ShzSmtpRepository.php`): leitura, gravação (upsert INSERT/UPDATE), status de teste, `isConfigured()` e `formData()` com senha mascarada.
- **`AuthMailerService`** (`app/Services/AuthMailerService.php`): wrapper sobre `SmtpMailerService` com SMTP do repositório SHZ; `sendPasswordReset()` e `send2faCode()` com template HTML inline (laranja #F97316, compatível com Outlook/Gmail); método `buildEmailHtml()` como base compartilhada.
- **Página `/admin/shz/email`**: card "Remetente" + card "Servidor SMTP" + badge de status de teste + botão salvar; JS carrega dados via `GET /api/admin/shz/smtp`, salva via `POST`, testa via `POST /api/admin/shz/smtp/test`.
- **Sidebar SHZ Master**: novo item "E-mail (SMTP)" com ícone `mail` no grupo Plataforma; `$isShzPlataforma` inclui `/admin/shz/email`.
- **Topbar dropdown**: item "Meu Perfil" adicionado acima do botão "Sair" (aponta para `/app/perfil/`, implementado na Fase 31B).

## Arquivos alterados

| Arquivo | Ação |
|---------|------|
| `app/Database/Migrations/096_shz_smtp_settings.sql` | Criado |
| `app/Repositories/ShzSmtpRepository.php` | Criado |
| `app/Services/AuthMailerService.php` | Criado |
| `app/Controllers/ShzAdminController.php` | Modificado (+4 métodos: `smtpPage`, `getSmtp`, `saveSmtp`, `testSmtp`) |
| `views/pages/shz_email.php` | Criado |
| `views/layouts/main.php` | Modificado (sidebar Plataforma + topbar dropdown) |
| `public/index.php` | Modificado (+4 rotas SMTP) |

## Rotas criadas

| Método | Rota | Controller |
|--------|------|-----------|
| GET  | `/admin/shz/email` | `ShzAdminController::smtpPage()` |
| GET  | `/api/admin/shz/smtp` | `ShzAdminController::getSmtp()` |
| POST | `/api/admin/shz/smtp` | `ShzAdminController::saveSmtp()` |
| POST | `/api/admin/shz/smtp/test` | `ShzAdminController::testSmtp()` |

## Critérios de aceite verificados

- [ ] Acessar `/admin/shz/email` → página carrega com os cards de configuração
- [ ] Preencher dados SMTP reais → "Testar conexão" retorna badge verde "Conexão OK"
- [ ] Salvar → recarregar → campos preenchidos (senha mascarada, hint "Senha configurada")
- [ ] `shz_smtp_settings` tem 1 linha no banco após salvar
- [ ] Item "E-mail (SMTP)" aparece na sidebar do SHZ Master, grupo Plataforma
- [ ] Item "Meu Perfil" aparece no dropdown do avatar no topbar

## Pendências

- Fase 31B implementará `sendPasswordReset()` e a rota `/app/perfil/` que o "Meu Perfil" aponta.
- Fase 31C usará `send2faCode()`.
