# 2026-04-28 - Logs técnicos semanais

## Objetivo
- Facilitar diagnóstico operacional sem depender apenas da auditoria de banco.
- Registrar entradas sanitizadas, logins, erros de API e espelhos de eventos auditados.

## Entregas
- Criado `App\Core\Logger`.
- Criado `storage/logs/` para arquivos semanais.
- Criado `storage/.htaccess` com `Deny from all`.
- Bootstrap registra rotas operacionais `POST`, `PUT`, `PATCH` e `DELETE`.
- `AuthController` registra login válido, tentativa inválida e logout.
- `AuditService` espelha eventos de `audit_logs` em arquivo.
- `Controller::respond()` registra respostas `4xx` e `5xx`.
- Seeder registra início, fim, falha e uso de `SINDG_SEED_RESET_PASSWORDS`.

## Segurança
- Falha ao escrever logs não interrompe a aplicação.
- Campos sensíveis como `password`, `token`, `secret`, `authorization` e `cookie` são mascarados.
- Os arquivos são rotacionados por semana no formato `sindg_week_{W}_{Y}.log`.
