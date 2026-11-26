# 2026-06-23 — Tenant Email Preferences Repository Run 1

## Escopo

Validação da extração das preferências de envio de boleto por e-mail e Mala Direta dentro da Fase 28C de Arquitetura Modular Progressiva.

## Comandos Executados

```bash
php -l app/Repositories/BoletoEmailRepository.php
php -l app/Repositories/TenantMailingSettingsRepository.php
php -l app/Controllers/TenantModuleController.php
php -l tasks/test_tenant_email_preferences_repository.php
php tasks/test_tenant_email_preferences_repository.php --tenant 9
```

## Resultado

Status: `OK`

- Variáveis disponíveis para e-mail de boleto incluem `{link_segunda_via}`.
- Configurações de boleto por e-mail salvaram assunto, label do botão, destinatário, políticas de e-mail e cópia ao contribuinte.
- Configurações de Mala Direta salvaram destinatário, políticas de e-mail e cópia ao contribuinte.
- Teste rodou em transação e executou rollback ao final.

## Observações

`TenantModuleController` continua responsável por permissões, validação/normalização do payload, auditoria e resposta HTTP. A leitura e persistência das preferências ficam em `BoletoEmailRepository` e `TenantMailingSettingsRepository`.
