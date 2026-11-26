# 2026-06-26 — Caixa SITCS Guias CNAB240 — Run 1

## Objetivo

Validar a primeira entrega técnica da Fase 29: Guias Caixa SITCS como fluxo principal Caixa 104 para Contribuição Sindical Urbana.

## Escopo Validado

- Migration `092_caixa_sitcs_guides.sql`.
- Campos SITCS em `bank_accounts`.
- Enum `boletos.bank_registration_method` com `caixa_sitcs`.
- Provider `CaixaSitcsCnabProvider`.
- Remessa `CnabCaixaSitcs240Service`.
- Retorno `CnabCaixaSitcs240ReturnService`.
- Parser de LOG `CnabCaixaSitcs240PreCriticaService`.
- Rota `POST /api/boletos/returns/sitcs-log/`.
- UI em Cadastros Base > Contas Bancárias e Boletos > Retornos CNAB.

## Evidências

### Migration

- Migration aplicada no ambiente dev.
- Confirmado:
  - `bank_accounts.caixa_sitcs_enabled` existe;
  - `boletos.bank_registration_method` aceita `caixa_sitcs`.

### Smoke de Remessa

Foi gerada remessa SITCS com uma guia fictícia em modo isolado:

- total de linhas: 7;
- todas as linhas com 240 caracteres;
- header de arquivo com banco `104`;
- lote com versão `060`;
- segmentos `P`, `Q` e `Y-53` gerados;
- `Y-53` apareceu apenas em configuração de pagamento divergente por range.

### Lint

Arquivos PHP validados com `php -l`:

- `app/Services/CnabCaixaSitcs240Service.php`;
- `app/Services/CnabCaixaSitcs240ReturnService.php`;
- `app/Services/CnabCaixaSitcs240PreCriticaService.php`;
- `app/Banking/CaixaSitcsCnabProvider.php`;
- `app/Banking/ProviderFactory.php`;
- `app/Banking/BankProviderRegistry.php`;
- `app/Controllers/BoletoController.php`;
- `app/Controllers/BankInfraController.php`;
- `app/Repositories/BoletoFormDataRepository.php`;
- `public/index.php`;
- `public/api/boletos/returns/sitcs-log/index.php`.

Scripts inline de `views/pages/master_data.php` e `views/pages/boletos.php` foram checados com `node --check` após sanitização dos blocos PHP do template.

## Pendências

- Homologar arquivo real no Conexão SITCS Caixa/Portal da Entidade.
- Validar LOG real de pré-crítica com códigos Caixa.
- Validar retorno D+1/banco de guias real com liquidação.
- Ajustar campos posicionais caso a Caixa retorne exigência específica do convênio.
