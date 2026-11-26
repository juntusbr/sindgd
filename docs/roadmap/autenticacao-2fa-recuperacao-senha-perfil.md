# Autenticação: 2FA por e-mail, recuperação de senha e perfil do usuário

## Contexto
O login atual (`app/Controllers/AuthController.php`) só tem `login()` (exibe a tela), `authenticate()` (valida usuário/senha) e `logout()` — um único fator, sem nenhum fluxo de autoatendimento para o usuário recuperar acesso ou gerenciar a própria conta.

## Problema atual
- **Sem segundo fator**: login é só usuário + senha. Não há envio de código por e-mail nem qualquer outra verificação adicional.
- **Sem "esqueceu senha"**: confirmado em `UserController::resetPassword()` (linha ~627) e `masterResetPassword()` (linha ~1033) — ambos são fluxos **administrativos** (um admin/gestor reseta a senha de outro usuário, gerando uma senha temporária), exigindo permissão (`USERS_RESET_PASSWORD`). Não existe nenhum fluxo onde o próprio usuário, sem estar logado, solicite redefinição via token enviado por e-mail.
- **Sem página de perfil**: não há nenhuma view (`views/auth/`, `views/pages/`) onde o usuário logado possa alterar a própria senha, e-mail ou dados básicos. A única tela de gestão de usuários (`views/pages/users.php`) é administrativa (gerenciar outros usuários), não um perfil pessoal.

## Status

| Fase | Descrição | Status |
|------|-----------|--------|
| 31A | SMTP global SHZ Master | **Entregue — 2026-07-06** |
| 31B | Recuperação de senha + Perfil do usuário | **Entregue — 2026-07-06** |
| 31C | 2FA obrigatório por e-mail | **Entregue — 2026-07-06** |

## Proposta de evolução
1. **Recuperação de senha (esqueceu senha)** — prioridade mais alta das três, por ser a lacuna mais crítica de suporte ao usuário:
   - Link "Esqueceu sua senha?" na tela de login (`views/auth/login.php`).
   - Endpoint que recebe e-mail, gera um token de uso único com expiração curta (ex.: 30-60 min), envia por e-mail (reaproveitando a infraestrutura SMTP já existente — `TenantSmtpRepository`/serviços de envio já usados por Mala Direta e e-mail de boletos).
   - Tela de redefinição que valida o token e permite definir nova senha.
   - Auditoria do uso (mesma convenção de `auditLog()` já usada em `resetPassword()`).
2. **Página de Perfil** — pré-requisito natural para o usuário trocar a própria senha sem depender de um admin:
   - Nova view (ex.: `views/pages/perfil.php`) com formulário de troca de senha (senha atual + nova senha + confirmação) e, possivelmente, edição de nome/e-mail de contato.
   - Endpoint dedicado (ex.: `UserController::updateOwnProfile()`/`changeOwnPassword()`), distinto dos métodos administrativos já existentes — exige a senha atual como confirmação, sem necessidade de permissão especial (qualquer usuário logado edita a si mesmo).
3. **2FA por e-mail no login**:
   - Após validar usuário/senha em `authenticate()`, gerar um código numérico curto, enviar por e-mail, e exigir confirmação antes de completar o login (sessão fica num estado intermediário "pendente segundo fator").
   - Decisão a tomar: 2FA obrigatório para todos os papéis, só para `super_admin`/papéis sensíveis, ou opcional por usuário/tenant (configurável). Avaliar também "lembrar este dispositivo por N dias" para não pedir código a cada login.

Ordem sugerida de implementação: **recuperação de senha → perfil/troca de senha → 2FA** — os dois primeiros resolvem dores de suporte imediatas (usuário trancado fora da conta), o 2FA é reforço de segurança incremental sobre uma base já funcionando.

## Impacto esperado
- Reduz dependência de um admin/gestor para resets de senha rotineiros (hoje só geram senha temporária manualmente).
- Reduz risco de conta comprometida (2FA) sem exigir app externo (TOTP), reaproveitando e-mail que o sistema já envia para outras finalidades.
- Dá ao usuário final autonomia básica de conta, hoje inexistente.

## Critério de aceite
- Token de recuperação de senha é de uso único, expira, e invalida-se após uso (ou após gerar um novo).
- Troca de senha no perfil exige a senha atual; nunca aceita troca sem essa confirmação.
- Código de 2FA expira em poucos minutos e é de uso único; rate limit no reenvio para evitar abuso de envio de e-mail.
- Todas as ações (reset solicitado, reset concluído, 2FA validado/falhou, senha trocada no perfil) ficam auditadas, mesmo padrão de `auditLog()` já usado no projeto.
- Nenhum fluxo novo quebra o login administrativo existente (`resetPassword()`/`masterResetPassword()`), que continua válido para o caso de suporte assistido.
