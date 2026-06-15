# Infraestrutura de Provedores Bancários (Fase 15E)

## Objetivo
Introduzir a arquitetura provider-based que permite ao SindG operar com APIs bancárias diretas (JSON/OAuth2) ou com arquivos CNAB, resolvendo o provider transparentemente por conta bancária sem alterar o BoletoController.

## Entrega
- Interface `BankingProvider` em `app/Contracts/` com contrato unificado: `registerBoleto()`, `cancelBoleto()`, `queryBoletoStatus()`, `supportsApiRegistration()`.
- `SicoobCnabProvider` — wraps `CnabSicoob240Service/ReturnService/InstructionService`; zero regressão no fluxo CNAB existente.
- `ProviderFactory::for(array $account)` — consulta `bank_api_credentials`; retorna `ApiProvider` se credenciais ativas, senão `CnabProvider`.
- Migration `040_bank_api_credentials.sql` — tabela `bank_api_credentials` com campos criptografados, ciclo de vida de token e status.
- Migration `041_boletos_api_fields.sql` — `boletos`: colunas `bank_registration_method`, `linha_digitavel`, `codigo_barras`; `payment_source` ampliado com `bank_api`.
- Migration `042_configuracoes_api_banking_permission.sql` — permissão `tenant.configuracoes.api_banking` mapeada ao role `admin_sindicato`.
- `CredentialService` em `app/Security/` — AES-256-CBC; chave mestra via Apache `SetEnv APP_ENCRYPTION_KEY`; `maskSensitive()` para anonimizar CPF/CNPJ em logs.
- Pasta `storage/certs/` com `.htaccess` `Require all denied`; `.p12` convertido via `openssl_pkcs12_read()` em `cert.pem` + `key.pem`.
- Composer introduzido no projeto com `guzzlehttp/guzzle ^7.8`; `vendor/autoload.php` carregado em `public/index.php` com fallback SPL.
- `ConfiguracoesController` — CRUD de credenciais (UPSERT criptografado), upload de certificado, badge de expiração.
- `views/pages/configuracoes.php` — UI de integrações bancárias; campos mascarados após save; modal de upload de certificado.
- Sidebar "Configurações" ativo para `admin_sindicato` via permissão `tenant.configuracoes.api_banking`.
- Diretórios físicos Apache: `public/app/configuracoes/`, `public/api/configuracoes/banking-accounts/`, `public/api/configuracoes/banking-credentials/`, `public/api/configuracoes/banking-certificate/`.

## Complemento — Modal Unificado + Ambiente Sandbox (Fase 15 completamento)
- Migration `047_bank_api_credentials_environment.sql` — coluna `environment` em `bank_api_credentials`; migration `077_caixa_sigcb_hardening.sql` amplia o enum para `sandbox`, `testing` e `production`, atendendo o fluxo Caixa SIGCB.
- `SicoobApiProvider` e `BBApiProvider` — constantes `AUTH_URL_SANDBOX` / `API_BASE_SANDBOX`; métodos `authUrl()` / `apiBase()` lêem `credentials['environment']` para selecionar URL.
  - Sicoob sandbox: auth configurável por `SICOOB_AUTH_URL_SANDBOX`; API em `https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3/`
  - BB sandbox: `https://oauth.hm.bb.com.br/oauth/token` e `https://api.hm.bb.com.br/cobrancas/v2/`
- `ConfiguracoesController::bankingAccounts()` — adiciona `environment` e `certificate_filename` (basename do path) à resposta; `certificate_path` nunca exposto.
- `ConfiguracoesController::saveCredentials()` — aceita `environment`; `client_secret`/`webhook_secret` vazios em edição mantêm valor criptografado atual (não apagam o segredo).
- `views/pages/configuracoes.php` — modal único (credenciais + certificado + senha) com seletor Produção/Sandbox, badge Sandbox nas cards, botão "Testar Conexão" no footer do modal, seção de cert existente com "Substituir" e envio sequencial (creds → cert se arquivo selecionado).

## Regras
- Cada sindicato cadastra suas próprias chaves no portal do banco — o software não conhece nem fornece essas credenciais.
- A única variável de plataforma é `APP_ENCRYPTION_KEY` (Apache `SetEnv` no servidor; nunca no banco nem em arquivo versionado).
- `ProviderFactory` resolve o provider por conta bancária; o BoletoController não sabe qual provider está ativo.
- Contas sem credenciais API configuradas continuam usando CNAB sem nenhuma alteração de comportamento.
- Certificados `.p12` são convertidos em `cert.pem` + `key.pem` no upload — Guzzle/cURL exige caminhos distintos.
- A seção Configurações é exclusiva para `admin_sindicato`; operadores não têm acesso.
- Permissão carregada na sessão no login — requer logout/login para ativar após migration.

## Arquivos Principais
- `app/Contracts/BankingProvider.php`
- `app/Banking/ProviderFactory.php`
- `app/Banking/SicoobCnabProvider.php`
- `app/Security/CredentialService.php`
- `app/Controllers/ConfiguracoesController.php`
- `views/pages/configuracoes.php`
- `views/layouts/main.php`
- `app/Database/Migrations/040_bank_api_credentials.sql`
- `app/Database/Migrations/041_boletos_api_fields.sql`
- `app/Database/Migrations/042_configuracoes_api_banking_permission.sql`
- `public/app/configuracoes/index.php`
- `public/api/configuracoes/banking-accounts/index.php`
- `storage/certs/.htaccess`
