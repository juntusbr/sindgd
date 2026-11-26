# Fundação de Remessa Sicoob CNAB 240

## Objetivo
Iniciar a camada bancária do SindG com geração de remessa Sicoob CNAB 240 em modo fundação validável, dentro de `/app/boletos/`.

## Entrega
- Migration `031_cnab_remittance_foundation.sql`.
- Tabelas `cnab_remittance_files` e `cnab_remittance_items`.
- Permissão `tenant.boletos.remittance`.
- Serviço `CnabSicoob240Service`.
- Endpoints `/api/boletos/remittances/*`.
- Seção "Remessas CNAB" na tela de Boletos.
- Gravação de arquivo em `storage/cnab/remessas/{tenant_id}/{ano}/`.

## Regras
- Apenas contas Sicoob/FEBRABAN `756`.
- Conta precisa ter convênio, carteira e sequenciais positivos.
- Entram apenas boletos `open`, sem `nosso_numero` e sem remessa anterior.
- A geração atribui `nosso_numero`, grava itens e incrementa sequenciais da conta.
- Retorno bancário, conciliação e instruções de baixa/cancelamento ficam para próximas fases.
- O arquivo é fundação validável, não garantia de homologação bancária final sem manual e dados reais do convênio.

## Arquivos Principais
- `app/Services/CnabSicoob240Service.php`
- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `public/index.php`
- `docs/roadmap/cnab-remessa-retorno-bancario.md`
