# 2026-06-22 — CSV Export Column Selection Service Run 1

## Escopo

Validação da extração da seleção de colunas de exportação CSV para `App\Services\CsvExportColumnSelectionService`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Comandos Executados

```bash
php -l app/Services/CsvExportColumnSelectionService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_export_column_selection_service.php
php tasks/test_csv_export_column_selection_service.php
```

## Resultado

Status: `OK`

- Seleção por array preservou headers e valores correspondentes.
- Seleção por string separada por vírgula preservou headers e valores correspondentes.
- Coluna inexistente manteve a exportação original.
- Ausência de seleção manteve a exportação original.

## Observações

O controller segue orquestrando a exportação, mas a transformação de colunas e a resolução de preset por `preset_id` passaram a ficar em service dedicado.
