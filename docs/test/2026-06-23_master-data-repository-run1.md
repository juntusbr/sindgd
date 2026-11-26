# 2026-06-23 — MasterData Repository Run 1

## Contexto

Fase 28 — Arquitetura Modular Progressiva.

Fatia do `MasterDataController` movida para `App\Repositories\MasterDataRepository`, cobrindo cidades, CNAEs, regimes, portes e helpers genéricos whitelistados de leitura, status e exclusão para cadastros base.

## Escopo Validado

- `listCities()`;
- `createCity()`;
- `updateCity()`;
- `resolveCity()`;
- `find()` com whitelist de tabelas;
- `setStatus()` sem atravessar tenant;
- `delete()` em tabela permitida.
- `listActivities()`, `createActivity()`, `updateActivity()`, `resolveActivity()`;
- `listRegimes()`, `createRegime()`, `updateRegime()`;
- `listCompanySizes()`, `createCompanySize()`, `updateCompanySize()`, `resolveCompanySize()`.

## Comandos

```bash
php -l app/Controllers/MasterDataController.php
php -l app/Repositories/MasterDataRepository.php
php -l tasks/test_master_data_repository.php
php tasks/test_master_data_repository.php --tenant 9
```

## Resultado

Todos os lints passaram.

O smoke test transacional passou com rollback:

- cidade temporária criada e listada;
- cidade resolvida apenas enquanto ativa;
- atualização de nome e CEP validada;
- mudança de status validada;
- isolamento por tenant validado;
- whitelist bloqueou tabela não permitida;
- exclusão validada dentro da transação;
- CNAE criado, resolvido, editado e listado;
- regime criado, editado e listado;
- porte criado, resolvido, editado e listado.

## Observações

- Nenhuma rota pública foi alterada.
- O controller ainda mantém validação, permissões, auditoria e respostas HTTP.
- `MasterDataController` ficou sem SQL direto (`Database::getConnection()`/`prepare()`), seguindo o mesmo critério usado para fechar a fatia de `TenantModuleController`.
