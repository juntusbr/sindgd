# 2026-06-22 — CSV Accountant Import Service Run 1

## Escopo

Validação da extração da importação CSV de escritórios para `App\Services\CsvAccountantImportService`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Objetivo

Confirmar que o `CsvImportController` preserva o contrato de preview/apply para escritórios, enquanto a regra de validação e aplicação passa a ficar em service dedicado.

## Comandos Executados

```bash
php -l app/Services/CsvAccountantImportService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_accountant_import_service.php
php tasks/test_csv_accountant_import_service.php --tenant 9
php tasks/test_csv_import_catalog.php
php tasks/test_csv_import_parser.php
```

## Resultado

Status: `OK`

- Escritório novo validou como `create`.
- Linha sem nome e sem identificador validou como `reject`.
- Documento inválido com código legado válido entrou como criação saneável, com aviso operacional.
- `apply()` criou escritórios válidos e ignorou rejeitados.
- Contato principal foi criado a partir dos campos de contato/e-mail.
- Reprocessamento do mesmo código/documento validou como `update`.
- Contato principal foi atualizado no reprocessamento.
- Teste rodou em transação e executou rollback ao final.
- Parser e catálogo CSV seguiram sem regressão.

## Observações

O controller CSV foi reduzido ao delegar os tipos `escritorios`, `escritorios_completo`, `escritorios_legado` e `escritorios_certificados` para o novo service. A importação de contribuintes ainda permanece como próximo corte maior por concentrar saneamento cadastral, vínculos de contribuição e referências a cadastros base.
