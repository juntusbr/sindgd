# Integração Sicoob via API (Fase 15F)

## Objetivo
Substituir o ciclo manual de arquivo CNAB pelo registro direto de boletos na API Sicoob (OAuth2), para contas com credenciais configuradas. Cancelamentos e pagamentos passam a operar em tempo real sem geração de arquivos.

## Entrega
- `SicoobApiProvider` — OAuth2 Client Credentials; token cacheado em `bank_api_credentials`; auto-refresh a 60s do vencimento; certificado A1 suportado quando o modelo Sicoob do cooperado exigir.
- `registerBoleto()` — `POST /cobranca-bancaria/v3/boletos`; persiste `nosso_numero`, `linha_digitavel`, `codigo_barras` no boleto; define `bank_registration_method = 'api'`.
- `cancelBoleto()` — `POST /cobranca-bancaria/v3/boletos/{nossoNumero}/baixar`; cancela diretamente sem arquivo CNAB.
- `queryBoletoStatus()` — `GET /cobranca-bancaria/v3/boletos` com filtros de conta/contrato/nosso número.
- `BoletoController::generate()` — bloco pós-commit registra via API para contas com `supportsApiRegistration()`; falhas logadas sem rollback do boleto já gravado.
- `BoletoController::generateInstruction()` — branch API: cancela boleto por boleto via `cancelBoleto()`, marca `cancelled` imediatamente, sem arquivo de instrução CNAB.
- `BoletoController::eligibleApiCancellationBoletos()` — query sem `INNER JOIN cnab_remittance_items`; filtra `bank_registration_method = 'api'`.
- `BoletoController::activeContributionTypes()` — `LEFT JOIN bank_api_credentials`; retorna `has_api_credentials` por conta para a UI.
- `WebhookController::sicoob()` — `POST /webhook/sicoob/{tenant_id}`; HMAC-SHA256 via `X-Sicoob-Hmac-SHA256`; idempotente; `codigoSituacao = 4` (Liquidado).
- Diretórios físicos Apache: `public/webhook/sicoob/`.
- `ProviderFactory` atualizado: `febraban = '756'` com credenciais → `SicoobApiProvider`; sem credenciais → `SicoobCnabProvider`.

## Regras
- Conta sem credenciais Sicoob API configuradas continua no fluxo CNAB sem alteração.
- No modelo padrão pelo Portal Developers Sicoob, o vínculo do aplicativo usa Client ID e certificado digital ICP-Brasil A1 do cooperado.
- O certificado deve ser e-CNPJ ou e-CPF emitido para o cooperado, conforme cadastro/liberação feita com a cooperativa.
- A parceria/homologação SHZ/SindG com o Sicoob é uma evolução futura: segundo orientação operacional do TI Sicoob 4493, esse modelo pode dispensar certificado digital do cliente.
- Falha no registro via API não reverte o boleto já gravado no banco — o boleto existe mas não está registrado no banco; operador deve corrigir credenciais e retentar.
- Cancelamento via API é por boleto; CNAB é por lote — os modelos não se misturam por conta.
- Webhook aplica pagamento apenas se `codigoSituacao = 4` e `valorPago > 0`.
- Idempotência: boleto já em status `paid` ou `cancelled` é ignorado silenciosamente (log INFO).
- HMAC validado contra todos os `webhook_secret_enc` ativos do tenant — suporta múltiplas contas por sindicato.
- `payment_source = "bank_api"` distingue pagamentos via webhook dos pagamentos via retorno CNAB.

## Arquivos Principais
- `app/Banking/SicoobApiProvider.php`
- `app/Banking/ProviderFactory.php`
- `app/Controllers/BoletoController.php`
- `app/Controllers/WebhookController.php`
- `public/webhook/sicoob/index.php`
- `public/index.php`
- `docs/roadmap/cnab-remessa-retorno-bancario.md`
