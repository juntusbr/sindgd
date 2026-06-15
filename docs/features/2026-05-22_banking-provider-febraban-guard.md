# Guardrail FEBRABAN para Providers Bancarios

## Objetivo

Impedir que uma conta bancária seja configurada com provider incompatível com o banco FEBRABAN vinculado. A regra evita erros perigosos como conta Sicoob usando credencial Banco do Brasil, ou conta BB tentando operar com provider Sicoob.

## Matriz atual

| FEBRABAN | Provider permitido | Observação |
|---|---|---|
| `001` | `bb_api` | Banco do Brasil API. |
| `104` | `caixa_sigcb` | Caixa SIGCB SOAP/XML mapeado; CNAB Caixa já tem fundação de contingência por arquivo. |
| `756` | `sicoob_api` | Sicoob API; CNAB Sicoob permanece como contingência. |

## Implementação

- `App\Banking\BankProviderRegistry` centraliza códigos FEBRABAN, providers, labels, layouts CNAB/API, suporte CNAB, nome bancário para CNAB, dígito visual do boleto e logos padrão.
- `views/pages/configuracoes.php` já filtra visualmente os providers disponíveis conforme o FEBRABAN da conta.
- `ConfiguracoesController::saveCredentials()` agora valida a mesma matriz no backend antes de salvar.
- `ProviderFactory` valida credenciais persistidas antes de instanciar `BBApiProvider` ou `SicoobApiProvider`.
- `ProviderFactory::forCnab()` separa explicitamente a contingência por arquivo da resolução API.
- `/app/boletos/` exibe remessa/retorno CNAB apenas para contas com provider CNAB suportado nesta fase.
- Providers desabilitados pela SHZ em `provider_settings` não podem ser salvos pelo tenant.

## Remoção de hardcodes

Após a entrada de Caixa CNAB, os literais de banco usados por código de aplicação foram movidos para o registry. Migrations e documentos históricos podem manter valores literais porque são evidência ou definição de dados versionada, mas controller, factory, serviços CNAB/API e views devem consumir o registry.

## Decisão técnica

CNAB 240 não será tratado como integração universal. Cada banco terá provider próprio porque layouts, ocorrências, rejeições, convênios e homologação variam. Hoje os providers CNAB com fundação testada internamente são Sicoob `756` e Caixa `104`. Banco do Brasil CNAB segue fora do escopo até demanda/homologação própria.

Uma conta Sicoob com credenciais API pode continuar usando a contingência Sicoob CNAB quando necessário, porque `ProviderFactory::forCnab()` resolve sempre o provider de arquivo pela matriz FEBRABAN, sem reaproveitar o provider API.

## Validação

- `php -l app/Controllers/ConfiguracoesController.php`
- `php -l app/Banking/BankProviderRegistry.php`
- `php -l app/Banking/ProviderFactory.php`
- `php -l app/Banking/StatementProviderFactory.php`
- `php -l app/Controllers/BoletoController.php`
- `php -l views/pages/boletos.php`
- `php tasks/test_cnab_contingency.php` - resultado 23/23 OK.
- `php tasks/test_cnab_caixa_contingency.php` - resultado 22/22 OK.
