# Regeneração após boleto cancelado ou removido da plataforma

## Problema

Contribuinte com boleto **cancelado** e **removido da lista** (`deleted_at` preenchido) continuava aparecendo no diagnóstico como “Já gerado” e a geração falhava com “boleto já gerado”, embora o operador não visse o título em Boletos.

Caso real (tenant 13): empresa teste `EMPRESA TESTE SINCOMERCIO`, patronal 2027, protocolo cancelado com soft delete.

## Comportamento após o ajuste

| Situação | Diagnóstico | Nova geração | Histórico no banco |
|----------|-------------|--------------|--------------------|
| Boleto em aberto/parcial/pago visível | Com boleto | Bloqueada | — |
| Boleto em aberto removido da plataforma (`deleted_at`, status não cancelado) | Sem boleto ativo | Permitida (índice `generation_guard_active`) | Linha antiga mantida; título no banco pode seguir vigente |
| Cancelado/anulado (com ou sem `deleted_at`) | Sem boleto ativo | Permitida | **Todas** as gerações anteriores permanecem |
| Outro vigente na mesma faixa | Com boleto | Bloqueada | — |

A migration `138_boletos_generation_guard_active.sql` altera o índice único: só um boleto **vigente** (`deleted_at` nulo e status não cancelado/anulado) por faixa CCT. Várias linhas canceladas/removidas na mesma faixa são permitidas.

## Arquivos

- `app/Database/Migrations/138_boletos_generation_guard_active.sql`
- `BoletoGenerationRepository::hasExistingBoleto()`
- `BoletoGenerationRepository::purgeUnregisteredCancelledBoletos()` (no-op; sem DELETE)
- `BoletoGenerationRepository::existingBoletosByCompany()` (diagnóstico)