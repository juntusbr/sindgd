# 2026-06-22 - CSV Export Preset Repository Run 1

## Objetivo

Validar o corte da Fase 28C que moveu a persistência de presets de exportação CSV do `CsvImportController` para `App\Repositories\CsvExportPresetRepository`.

## Comandos

```bash
php -l app/Controllers/CsvImportController.php
php -l app/Repositories/CsvExportPresetRepository.php
php -l tasks/test_csv_export_preset_repository.php
php tasks/test_csv_export_preset_repository.php --tenant 9
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test transacional confirmou:
  - listagem inicial;
  - criação de preset;
  - leitura das colunas por `preset_id`;
  - atualização de colunas;
  - inativação lógica;
  - rollback do preset temporário.

## Correção Encontrada

Durante o smoke test foi encontrado um erro real de PDO com placeholder nomeado repetido no `INSERT` (`:user_id` usado duas vezes). Com `PDO::ATTR_EMULATE_PREPARES = false`, isso gera `SQLSTATE[HY093]: Invalid parameter number`.

O repositório foi corrigido para usar placeholders distintos (`:created_by` e `:updated_by`).

## Observações

- Nenhuma rota pública foi alterada.
- A UI de presets continua usando os mesmos endpoints.
- A mudança reduz SQL direto no `CsvImportController` e prepara extrações futuras de importação/exportação.
