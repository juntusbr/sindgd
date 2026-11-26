# 2026-06-22 - CSV Master Data Import Service Run 1

## Objetivo

Validar a extração da importação CSV de cadastros base (`cidades`, `cnaes`, `regimes`, `portes`) do `CsvImportController` para `App\Services\CsvMasterDataImportService`.

Essa fatia cobre preview/validação e aplicação dos cadastros base, sem alterar rotas públicas, payloads da UI ou o comportamento de importação.

## Arquivos

- `app/Services/CsvMasterDataImportService.php`
- `app/Controllers/CsvImportController.php`
- `tasks/test_csv_master_data_import_service.php`

## Comandos

```bash
php -l app/Services/CsvMasterDataImportService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_master_data_import_service.php
php tasks/test_csv_master_data_import_service.php --tenant 9
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test transacional com rollback confirmou:
  - cidade nova validada como `create`;
  - cidade sem nome rejeitada;
  - aplicação de cidades cria uma linha e ignora rejeitada;
  - cidade criada na mesma transação passa a validar como `update`;
  - CNAE novo validado como `create`;
  - CNAE sem código rejeitado;
  - aplicação de CNAEs cria uma linha e ignora rejeitada;
  - regime novo validado e aplicado;
  - porte novo validado e aplicado;
  - sigla de porte normalizada para maiúsculas.

## Observações

- O teste usa transação e rollback; não deixa registros persistidos.
- O controller continua responsável por sessão, permissão, token temporário e resposta HTTP.
- Próximo corte recomendado: extrair validações de vínculos/tipos/CCT ou iniciar service de importação de escritórios/contribuintes, que são mais sensíveis por saneamento e vínculos.
