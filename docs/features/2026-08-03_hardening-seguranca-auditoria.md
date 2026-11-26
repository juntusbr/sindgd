# Hardening de Segurança — Correções da Auditoria Completa

**Data:** 2026-08-03

## Objetivo

Corrigir os 9 achados de uma auditoria de segurança completa do projeto (Controllers, Services,
Repositories, Banking, Core/Security), do mais grave ao mais leve: senha de banco commitada em
texto puro, session fixation, segredo de webhook logado sem máscara, ausência de proteção CSRF,
criptografia de credenciais sem autenticação e três lacunas pontuais de isolamento por
`tenant_id`.

## O que foi entregue

- **Credenciais do banco em `.env`**: `config/database.php` deixou de retornar valores fixos e
  passou a ler `DB_HOST`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`/`DB_CHARSET` via `getenv()`,
  lançando `RuntimeException` se algum estiver ausente — mesmo padrão de falha explícita que
  `CredentialService` já usa para `APP_ENCRYPTION_KEY`. `.env`/`.env.example` atualizados.
- **Correção de session fixation**: novo `Session::regenerate()` (`session_regenerate_id(true)`),
  chamado em `AuthController::finalizeLogin()` (cobre login + 2FA, já que `authenticate()` sempre
  passa por `verify2fa()`) e em `ShzAdminController::impersonate()`/`stopImpersonating()`.
- **Máscara de segredos de webhook**: `'hmac'` adicionado a `DataMasker::SECRET_KEY_PARTS` —
  cobre `hmacKey` (Sicoob) e variações futuras, evitando que a chave usada para autenticar
  callbacks bancários fique em texto puro em `bank_api_logs`.
- **Proteção CSRF**: novo `Session::csrfToken()` (token de sessão), meta tag
  `<meta name="csrf-token">` em `views/layouts/main.php`, e `public/assets/js/csrf_fetch.js`
  (sobrescreve `window.fetch` para injetar o header `X-CSRF-Token` em toda chamada same-origin
  não-GET, cobrindo os ~240 pontos de `fetch()` existentes sem editar cada um). Validação
  centralizada em `Controller::requireUser()`: métodos não-GET/HEAD sem token válido recebem 403
  imediatamente. `WebhookController` (autenticação por HMAC do banco) e `PublicController`
  (portal público por CNPJ+captcha) não passam por essa checagem — não usam sessão autenticada.
- **`CredentialService` migrado para AES-256-GCM**: `encrypt()` passou a gravar em GCM
  (autenticado, com tag de integridade); `decrypt()` tenta GCM primeiro e cai automaticamente
  para o formato legado AES-256-CBC se a autenticação falhar — sem quebrar credenciais bancárias
  e SMTP já persistidas, que são regravadas em GCM na próxima atualização.
- **Simetria de `tenant_id` em `Model::insert()`**: passou a sempre sobrescrever `tenant_id` a
  partir da sessão quando `shouldScopeByTenant()`, igual a `update()` já fazia — fecha a
  possibilidade teórica de um payload externo controlar o tenant no insert.
- **Filtro de tenant em `BoletoGenerationRepository::lastApiErrorsByBoletoIds()`** e em
  **`CalculationService::fetchBoletoFee()`**: ambos passaram a receber/filtrar por `tenant_id`,
  como os métodos irmãos já faziam.
- **`PublicController::publicHash()`**: removido o segredo hardcoded de fallback
  (`'sindg-public-portal'`); agora reaproveita `APP_ENCRYPTION_KEY` como última opção e lança
  `RuntimeException` se nenhuma chave estiver configurada.

## Arquivos alterados

| Arquivo | Ação |
|---------|------|
| `.env` / `.env.example` | Modificado (+`DB_*`) |
| `config/database.php` | Reescrito (lê de `getenv()`) |
| `app/Core/Session.php` | Modificado (+`regenerate()`, +`csrfToken()`) |
| `app/Controllers/AuthController.php` | Modificado (`finalizeLogin()`: +`Session::regenerate()`) |
| `app/Controllers/ShzAdminController.php` | Modificado (`impersonate()`/`stopImpersonating()`: +`Session::regenerate()`) |
| `app/Security/DataMasker.php` | Modificado (+`'hmac'` em `SECRET_KEY_PARTS`) |
| `app/Controllers/Controller.php` | Modificado (+`csrfTokenValid()`; `requireUser()` valida token) |
| `views/layouts/main.php` | Modificado (+meta `csrf-token`, +script `csrf_fetch.js`) |
| `public/assets/js/csrf_fetch.js` | Criado |
| `app/Security/CredentialService.php` | Reescrito (AES-256-GCM + fallback CBC legado) |
| `app/Models/Model.php` | Modificado (`insert()`: `tenant_id` sempre da sessão) |
| `app/Repositories/BoletoGenerationRepository.php` | Modificado (`lastApiErrorsByBoletoIds()`: +`tenant_id`) |
| `app/Controllers/BoletoController.php` | Modificado (call site atualizado) |
| `app/Services/CalculationService.php` | Modificado (`fetchBoletoFee()`: +`tenant_id`) |
| `app/Controllers/PublicController.php` | Modificado (`publicHash()`: sem fallback hardcoded) |
| `docs/database_schema.md` | Modificado (nota de criptografia AES-256-CBC → GCM) |
| `docs/architecture.md` | Modificado (sessão + CSRF na seção Autenticação) |
| `docs/architecture/lgpd_privacidade_dados.md` | Modificado (controles técnicos atualizados) |

## Critérios de aceite verificados

- [x] `php -l` sem erros em todos os arquivos alterados.
- [x] Round-trip `CredentialService::encrypt()`/`decrypt()` em GCM funciona.
- [x] `decrypt()` lê corretamente um blob simulado no formato legado CBC (fallback).
- [x] `decrypt()` rejeita (lança exceção) um blob adulterado/aleatório.
- [x] Login real em produção/dev (`ellen@shz.com.br`) completa o fluxo de senha + 2FA normalmente
      após a regeneração de sessão.
- [x] `config/database.php` conecta normalmente lendo `.env`, tanto via `public/index.php` quanto
      via scripts de `tasks/*.php` (mesmo padrão de bootstrap de `.env` em ambos).

## Pendências

- **Rotacionar a senha do MySQL** — ficou exposta no histórico do git mesmo após ser removida do
  arquivo atual; ação que só pode ser feita pelo responsável pela infraestrutura/banco.
- Opcional: script de re-criptografia em massa para converter credenciais legadas de CBC para GCM
  proativamente (hoje a migração é só lazy/automática a cada gravação — decisão deliberada, sem
  risco).
