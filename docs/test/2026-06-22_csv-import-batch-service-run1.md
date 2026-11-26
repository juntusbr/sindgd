# 2026-06-22 — CSV Import Batch Service Run 1

## Escopo

Validação da extração do armazenamento temporário de preview CSV para `App\Services\CsvImportBatchService`, dentro da Fase 28C de Arquitetura Modular Progressiva.

## Comandos Executados

```bash
php -l app/Services/CsvImportBatchService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_import_batch_service.php
php tasks/test_csv_import_batch_service.php
```

## Resultado

Status: `OK`

- Resumo do batch preservou contadores de criação, atualização, rejeição, avisos e pendências.
- Token temporário foi gerado no formato esperado.
- Batch salvo pôde ser carregado pelo mesmo tenant.
- Token não carregou em tenant diferente.
- Token removido deixou de carregar.

## Observações

O `CsvImportController` não guarda mais diretamente regras de diretório, TTL e serialização do preview. Ele apenas chama o service para salvar, carregar, excluir e resumir o lote.
