# 2026-06-22 — CSV Company Import Service Run 1

## Escopo

Validação da extração da importação CSV de contribuintes para `App\Services\CsvCompanyImportService`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Objetivo

Confirmar que o `CsvImportController` preserva o contrato de preview/apply para contribuintes, enquanto a regra de saneamento, lookups e vínculos passa para service dedicado.

## Comandos Executados

```bash
php -l app/Services/CsvCompanyImportService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_company_import_service.php
php tasks/test_csv_company_import_service.php --tenant 9
```

## Resultado

Status: `OK`

- CNPJ duplicado no arquivo rejeitou ambas as linhas.
- CNPJ inválido entrou em modo saneamento com `document_pending_review`.
- Contribuinte novo validou como `create`.
- Linha sem CNPJ e sem razão social validou como `reject`.
- Cidade, CNAE, regime, porte e escritório foram resolvidos por lookups tenant-scoped.
- Data `DD/MM/AAAA` foi normalizada para ISO.
- `apply()` criou contribuinte válido e ignorou rejeitado.
- Capital social foi normalizado.
- Vínculo com tipo de contribuição foi criado em `company_contribution_types`.
- Reprocessamento do mesmo CNPJ validou como `update`.
- E-mail principal foi atualizado no reprocessamento.
- Teste rodou em transação e executou rollback ao final.

## Observações

Durante o teste foi confirmado que o schema real de `contribution_types` neste ambiente usa `description` como chave operacional e não possui mais a coluna legada `code`. O smoke test foi ajustado para seguir o schema efetivo e o comportamento atual da importação CSV.

Com a extração de contribuintes e escritórios, o `CsvImportController` passa a concentrar principalmente HTTP, token temporário, exportação/presets e orquestração de services.
