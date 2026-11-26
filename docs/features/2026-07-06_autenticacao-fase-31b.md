# Fase 31B — Recuperação de Senha + Perfil do Usuário

**Data:** 2026-07-06

## Objetivo

Dar ao usuário autonomia básica de conta: recuperar o acesso sem depender de um admin e alterar seus próprios dados via página de perfil.

## O que foi entregue

- **Recuperação de senha por e-mail**: link "Esqueceu sua senha?" na tela de login → formulário de solicitação → token SHA-256 de uso único (expira em 30 min) enviado por e-mail via `AuthMailerService` → tela de redefinição valida o token e salva nova senha.
- **Página de perfil** (`/app/perfil/`): edição de nome; troca de senha exigindo a senha atual como confirmação; e-mail e papel read-only. Acessível para qualquer papel (super_admin, admin_sindicato, operador_sindicato) — layout auto-detectado.
- **Toggle mostrar/ocultar senha** em todos os campos de senha: login, redefinir senha e perfil.
- **Proteção contra enumeração de e-mails**: resposta genérica em `requestReset()` independente de o e-mail existir ou não.
- **Migration 097**: tabela `user_password_reset_tokens` com UNIQUE por `user_id` (reemissão invalida token anterior automaticamente).

## Arquivos alterados

| Arquivo | Ação |
|---------|------|
| `app/Database/Migrations/097_user_password_reset_tokens.sql` | Criado |
| `app/Controllers/AuthController.php` | Modificado (+4 métodos: `forgotPasswordForm`, `requestReset`, `resetForm`, `doReset`) |
| `app/Controllers/UserController.php` | Modificado (+3 métodos: `profilePage`, `changeOwnPassword`, `updateOwnProfile`) |
| `views/auth/recuperar_senha.php` | Criado |
| `views/auth/redefinir_senha.php` | Criado |
| `views/pages/perfil.php` | Criado |
| `views/auth/login.php` | Modificado (link "Esqueceu sua senha?" + toggle senha) |
| `public/index.php` | Modificado (+7 rotas) |
| `public/senha/recuperar/index.php` | Criado |
| `public/senha/redefinir/index.php` | Criado |
| `public/auth/senha/recuperar/index.php` | Criado |
| `public/auth/senha/redefinir/index.php` | Criado |
| `public/app/perfil/index.php` | Criado |
| `public/api/perfil/index.php` | Criado |
| `public/api/perfil/senha/index.php` | Criado |

## Rotas criadas

| Método | Rota | Controller | Guard |
|--------|------|-----------|-------|
| GET  | `/senha/recuperar` | `AuthController::forgotPasswordForm()` | público |
| POST | `/auth/senha/recuperar` | `AuthController::requestReset()` | público |
| GET  | `/senha/redefinir` | `AuthController::resetForm()` | público |
| POST | `/auth/senha/redefinir` | `AuthController::doReset()` | público |
| GET  | `/app/perfil` | `UserController::profilePage()` | `requireUser()` |
| POST | `/api/perfil` | `UserController::updateOwnProfile()` | `requireUser()` |
| POST | `/api/perfil/senha` | `UserController::changeOwnPassword()` | `requireUser()` |

## Critérios de aceite verificados

- [x] Link "Esqueceu sua senha?" visível na tela de login
- [x] Submeter e-mail existente → e-mail recebido com link de recuperação
- [x] Clicar no link → formulário de nova senha carrega
- [x] Definir nova senha → redireciona para `/login/` → login com nova senha funciona
- [x] Reutilizar o mesmo link → "Link inválido ou expirado"
- [x] `/app/perfil/` carrega para qualquer usuário logado
- [x] Alterar nome → `$_SESSION['user']['name']` atualizado
- [x] Trocar senha com senha atual errada → erro 401
- [x] Trocar senha correta → nova senha funciona no login seguinte
- [x] Toggle mostrar/ocultar senha funciona em todos os campos

## Pendências

- Nenhuma. Fase 31C (2FA) entregue na mesma data.
