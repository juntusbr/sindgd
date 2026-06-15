# Fundação de Retorno Sicoob CNAB 240

## Objetivo
Adicionar importação de retorno bancário Sicoob CNAB 240 com baixa automática segura e registro de divergências.

## Entrega
- Migration `032_cnab_return_foundation.sql`.
- Tabelas `cnab_return_files` e `cnab_return_items`.
- Permissão `tenant.boletos.return`.
- Serviço `CnabSicoob240ReturnService`.
- Endpoints `/api/boletos/returns/*`.
- Seção "Retornos CNAB" em `/app/boletos/`.
- Arquivos armazenados em `storage/cnab/retornos/{tenant_id}/{ano}/`.

## Regras
- Aceita apenas retorno Sicoob/FEBRABAN `756` em modo fundação validável.
- Linhas precisam ter 240 posições.
- Boleto é localizado por `nosso_numero`; protocolo é fallback quando disponível e único.
- Pagamentos seguros atualizam `boletos.status`, `amount_paid`, `paid_at` e `payment_source = bank_return`.
- Boletos inexistentes, cancelados, de outra conta ou com dados inválidos viram divergência.
- Arquivo com mesmo hash por tenant/conta não é reprocessado.
- Conciliação detalhada fica para a Fase 15C.

## Arquivos Principais
- `app/Services/CnabSicoob240ReturnService.php`
- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `app/Database/Migrations/032_cnab_return_foundation.sql`
