# 2026-06-22 - CSV Import Parser e Catalog Run 1

## Objetivo

Validar os primeiros cortes da importação CSV na Fase 28C:

- parsing, normalização de cabeçalhos e mapeamento de linhas extraídos para `App\Services\CsvImportParser`;
- catálogo de tipos, templates, aliases de cabeçalho e delimitadores extraído para `App\Services\CsvImportCatalog`.

Esse corte não altera contratos de rota, preview, aplicação ou layout da página. Ele apenas remove responsabilidade técnica do controller e cria uma unidade testável sem dependência de banco.

## Arquivos

- `app/Services/CsvImportCatalog.php`
- `app/Services/CsvImportParser.php`
- `tasks/test_csv_import_catalog.php`
- `tasks/test_csv_import_parser.php`
- `app/Controllers/CsvImportController.php`

## Comandos

```bash
php -l app/Services/CsvImportCatalog.php
php -l app/Services/CsvImportParser.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_import_catalog.php
php -l tasks/test_csv_import_parser.php
php tasks/test_csv_import_catalog.php
php tasks/test_csv_import_parser.php
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test do parser sem banco confirmou:
  - leitura de CSV separado por ponto e vírgula;
  - leitura de CSV separado por vírgula;
  - preservação de campos entre aspas com vírgula interna;
  - normalização de cabeçalhos por alias case-insensitive;
  - mapeamento de linhas com `_line` iniciando em `2`;
  - preenchimento de coluna ausente com string vazia.
- Smoke test do catálogo sem banco confirmou:
  - tipos válidos e inválidos;
  - templates completos e certificados;
  - aliases legados como `CGC`, `ESCRIT_NOME` e `email2`;
  - delimitador `,` para exportação de certificados;
  - delimitador `;` para exportação padrão.

## Observações

- Nenhuma rota pública foi alterada.
- `CsvImportController` continua responsável por permissão, upload, validações de negócio, token temporário e resposta HTTP.
- Próximo corte recomendado: extrair validações de preview por tipo (`contribuintes`, `escritórios`, cadastros base, vínculos, tipos e CCT) para services/repositories pequenos.
