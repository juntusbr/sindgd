# 2026-06-23 — Tenant SMTP Repository Run 1

## Escopo

Validação da expansão do `App\Repositories\TenantSmtpRepository`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Comandos Executados

```bash
php -l app/Repositories/TenantSmtpRepository.php
php -l app/Controllers/TenantModuleController.php
php -l tasks/test_tenant_smtp_repository.php
php tasks/test_tenant_smtp_repository.php --tenant 9
```

## Resultado

Status: `OK`

- `settings()` preservou a senha criptografada para uso interno de envio/teste.
- `formData()` não expôs `smtp_password_enc` e retornou apenas `password_configured`.
- Limites de processamento foram normalizados para os tetos da UI.
- `safeAuditSnapshot()` mascarou senha configurada como `[configured]`.
- `updateTestStatus()` gravou sucesso e mensagem do teste SMTP.
- Alteração de host/porta/usuário resetou `last_test_status` para `not_tested`.
- Alteração de host/porta/usuário limpou `last_test_message`.
- Teste rodou em transação e executou rollback ao final.

## Correção Encontrada

O smoke test encontrou que o reset de status do teste SMTP não ocorria de forma confiável quando host/porta/usuário eram alterados. A lógica antiga comparava os campos dentro do `ON DUPLICATE KEY UPDATE` depois de já atualizar os valores. O reset agora é calculado previamente no repository e persistido explicitamente.

## Observações

`TenantModuleController` continua responsável por permissões, validação de payload, criptografia da senha, auditoria e resposta HTTP. O acesso a dados, form-data seguro, persistência e status de teste ficam concentrados no repository.
