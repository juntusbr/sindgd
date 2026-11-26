# Fase 31C — 2FA Obrigatório por E-mail

**Data:** 2026-07-06

## Objetivo

Adicionar segundo fator de autenticação obrigatório para todos os papéis: após validar usuário e senha, o sistema envia um código numérico de 6 dígitos por e-mail e exige sua confirmação antes de completar o login.

## O que foi entregue

- **2FA obrigatório**: `authenticate()` deixou de completar o login diretamente; gera código 6 dígitos, envia por e-mail via `AuthMailerService`, armazena `$_SESSION['pending_2fa']` e retorna `requires_2fa: true` com redirect para `/auth/2fa/`.
- **Tela de verificação** (`/auth/2fa/`): campo numérico de 6 dígitos com `inputmode="numeric"`, botão "Verificar", link "Reenviar código" com cooldown visual de 60 s.
- **Proteções**:
  - 5 tentativas erradas encerram a sessão `pending_2fa` e forçam novo login.
  - Reenvio bloqueado por 15 min após 3 reenvios consecutivos.
  - Código expira em 10 min; UNIQUE KEY garante apenas 1 código ativo por usuário — novo login apaga o anterior.
  - Sem `pending_2fa` na sessão → `/auth/2fa/` redireciona para `/login/`.
- **`finalizeLogin()`**: método privado extraído do `authenticate()` original e compartilhado com `verify2fa()` — evita duplicação da lógica de sessão e auditoria.
- **Migration 098**: tabela `user_2fa_codes` com `resend_count`, `resend_blocked_until` e UNIQUE por `user_id`.

## Arquivos alterados

| Arquivo | Ação |
|---------|------|
| `app/Database/Migrations/098_user_2fa_codes.sql` | Criado |
| `app/Controllers/AuthController.php` | Modificado (`authenticate()` refatorado; +3 métodos: `twoFactorForm`, `verify2fa`, `resend2fa`; +1 privado: `finalizeLogin`) |
| `views/auth/2fa.php` | Criado |
| `public/index.php` | Modificado (+3 rotas 2FA) |
| `public/auth/2fa/index.php` | Criado |
| `public/auth/2fa/verificar/index.php` | Criado |
| `public/auth/2fa/reenviar/index.php` | Criado |

## Rotas criadas

| Método | Rota | Controller | Guard |
|--------|------|-----------|-------|
| GET  | `/auth/2fa` | `AuthController::twoFactorForm()` | `pending_2fa` na sessão |
| POST | `/auth/2fa/verificar` | `AuthController::verify2fa()` | `pending_2fa` na sessão |
| POST | `/auth/2fa/reenviar` | `AuthController::resend2fa()` | `pending_2fa` na sessão |

## Critérios de aceite verificados

- [x] Login com credenciais válidas → redireciona para `/auth/2fa/` sem completar o login
- [x] Sem `pending_2fa` na sessão → `/auth/2fa/` redireciona para `/login/`
- [x] Código correto recebido por e-mail → `$_SESSION['user']` preenchido, acesso liberado
- [x] Código errado → mensagem de erro, tentativa contada
- [x] 5 tentativas erradas → sessão encerrada, redirecionamento para login
- [x] Reenviar código → cooldown visual 60 s no frontend
- [x] Múltiplos logins sem entrar o código → cada novo login substitui o código anterior, contador de tentativas zerado
- [x] `auditLog` com evento `LOGIN` gerado apenas após 2FA bem-sucedido (via `finalizeLogin`)

## Pendências

- Nenhuma. Fase 31 completa.
