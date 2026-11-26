# 2026-06-23 — SHZ Provider Settings Repository Run 1

## Contexto

Fase 28 — Arquitetura Modular Progressiva.

Primeira fatia do `ShzAdminController` movida para `App\Repositories\ShzProviderSettingsRepository`, cobrindo a tela SHZ Master de Integrações Bancárias — Providers.

## Escopo Validado

- listagem de `provider_settings`;
- busca de provider por identificador;
- atualização de status, URLs, label, modo de certificado e observações;
- atualização dos metadados de certificado de parceria;
- sanitização da listagem para não expor caminho interno de certificado.

## Comandos

```bash
php -l app/Controllers/ShzAdminController.php
php -l app/Repositories/ShzProviderSettingsRepository.php
php -l tasks/test_shz_provider_settings_repository.php
php tasks/test_shz_provider_settings_repository.php
```

## Resultado

Todos os lints passaram.

O smoke test transacional passou com rollback:

- providers listados;
- provider de API localizado;
- atualização de status/portal/docs validada;
- modo e observações de certificado de parceria validados;
- metadados de certificado validados;
- listagem expôs apenas flag/nome do certificado, sem caminho interno.

## Observações

- Nenhuma rota pública foi alterada.
- O upload físico do certificado continua no controller por enquanto; o repositório persiste apenas os metadados e o caminho relativo já decidido pelo controller.
- `ShzAdminController` ainda possui outras áreas com SQL direto: tenants, usuários/permissões, LGPD global, logos bancárias e templates de boleto.
