# 2026-06-23 — SHZ Visual Catalog Repository Run 1

## Contexto

Fase 28 — Arquitetura Modular Progressiva.

Segunda fatia do `ShzAdminController` movida para `App\Repositories\ShzVisualCatalogRepository`, cobrindo logos bancárias globais e templates globais de impressão de boleto.

## Escopo Validado

- listagem de logos bancárias;
- upsert de logo bancária por FEBRABAN;
- listagem de templates de boleto;
- upsert de template de boleto;
- controle transacional ao alterar template padrão.

## Comandos

```bash
php -l app/Controllers/ShzAdminController.php
php -l app/Repositories/ShzVisualCatalogRepository.php
php -l tasks/test_shz_visual_catalog_repository.php
php tasks/test_shz_visual_catalog_repository.php
```

## Resultado

Todos os lints passaram.

O smoke test transacional passou com rollback:

- logo bancária temporária criada e atualizada;
- listagem retornou a logo criada;
- template físico existente localizado;
- template global atualizado como padrão dentro de transação;
- rollback preservou o catálogo real.

## Observações

- Nenhuma rota pública foi alterada.
- O controller continua validando formato/caminho de logo e existência do arquivo físico do template antes de chamar o repositório.
- O fallback técnico de logos bancárias permanece no controller para preservar o comportamento quando o catálogo físico ainda não estiver migrado.
