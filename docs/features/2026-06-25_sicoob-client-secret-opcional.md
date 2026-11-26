# Sicoob: Client Secret deixa de ser obrigatório + Token Estático liberado em produção

## Contexto

O Sicoob informou ao sindicato que **Client Secret não é necessário** para usar a API de Cobrança Bancária — foi entregue apenas Client ID e um link para geração do Access Token. Confirmado no Postman collection oficial (`docs/docSICOOB_API/386bf6bc7598c289e2011e2f31c0d31b-API-Cobranca-Bancaria-Sicoob-V3-3.postman_collection`): o `POST` de token usa só `grant_type` + `client_id` no corpo — sem `client_secret`. A autenticação do client é feita pelo certificado mTLS da própria requisição, não por um secret estático.

O modal de credenciais bancárias (`views/pages/configuracoes.php`) e o backend (`ConfiguracoesController::saveCredentials()`) tratavam Client Secret como obrigatório pra qualquer provider OAuth2 novo, sem excecão pra Sicoob (só Caixa SIGCB e o modo "Token Estático" de sandbox já tinham tratamento especial).

Em seguida, o usuário confirmou que o Access Token pronto (estático) que o Sicoob forneceu **não é exclusivo de sandbox** — o banco também emite Bearer Token estático em produção. Até então, o sistema só permitia escolher "Token Estático" quando o ambiente da credencial era `sandbox`; em produção, o `token_type` era sempre forçado pra `oauth2`, tanto no front quanto no back.

## Mudanças

- **`app/Banking/SicoobApiProvider.php`** (`fetchAndStoreToken()`, API Cobrança Bancária): removido `client_secret` do `RequestOptions::FORM_PARAMS` do POST de autenticação — só `grant_type`, `client_id` e `scope` são enviados, como no fluxo real do banco.
- **`app/Banking/SicoobStatementProvider.php`** (`resolveToken()`, API Conta Corrente/extrato): mesmo ajuste — esse provider tinha o mesmo bug (mandava `client_secret`), encontrado depois ao levantar a lista completa de endpoints Sicoob usados no sistema. Confirmado também no Postman collection oficial da API Conta Corrente (`c13e59f30aaf6c95d7b88d8e18c7c1d7-API-Conta-Corrente-Sicoob.postman_collection`): só `grant_type` + `client_id`, sem secret.
- **`app/Controllers/ConfiguracoesController.php`** (`saveCredentials()`): a validação que exige Client Secret em credencial OAuth2 nova (`$isNew && $tokenType === 'oauth2' && $clientSecret === ''`) agora ignora `PROVIDER_SICOOB_API`. O armazenamento (`$encSecret` via `match()`) já tinha fallback pra placeholder (`encrypt($clientId)`) quando o secret vem vazio — usado pra satisfazer a coluna `NOT NULL` sem expor um secret real.
- **`views/pages/configuracoes.php`**: validação client-side (`validateWizardStep`) ganhou a mesma exceção pra Sicoob; label do campo Client Secret mostra "(opcional — não exigido pelo Sicoob)" e um hint explicativo quando o provider selecionado é Sicoob; placeholder do campo muda pra "Deixe em branco se não foi fornecido".

### Token Estático liberado em produção pra Sicoob

- **`app/Controllers/ConfiguracoesController.php`** (`saveCredentials()`): a regra que forçava `token_type = 'oauth2'` fora do sandbox (`if ($environment !== 'sandbox') { $tokenType = 'oauth2'; }`) agora vira `$allowsStaticToken = $environment === 'sandbox' || $provider === PROVIDER_SICOOB_API;` — Sicoob pode salvar `token_type = 'static'` também em produção.
- **`views/pages/configuracoes.php`**: a seção "Tipo de Autenticação" (antes rotulada "(sandbox)" e escondida fora do sandbox) agora também aparece quando o provider é Sicoob, independente do ambiente — `sandboxTokenType.classList.toggle('d-none', !allowsStatic || isCaixa)` onde `allowsStatic = isSandbox || isSicoob`. Mesmo ajuste replicado em `validateWizardStep()` (validação do Access Token obrigatório) e em `renderCredentialReview()` (label "Token estático" no resumo do wizard). Adicionado hint `#sicoobStaticHint`, visível só quando Sicoob + ambiente de produção, explicando que o token estático não é exclusivo de sandbox nesse provider.
- **Nenhuma mudança necessária em `SicoobApiProvider::resolveToken()`** — a função já decidia entre token estático e fluxo OAuth2 olhando só o campo `token_type` salvo, sem nunca checar o ambiente; o bloqueio existia inteiramente na camada de configuração (UI + validação de salvamento), não na de execução.

## Por que o secret armazenado (placeholder) não é mais enviado pra API

Mesmo quando o campo fica vazio no formulário, a coluna `client_secret_enc` no banco continua recebendo um valor (placeholder = `client_id` criptografado) só pra satisfazer a constraint `NOT NULL` da tabela `bank_api_credentials` — esse valor nunca é lido/enviado pelo `SicoobApiProvider` depois desta mudança, então não há risco de mandar um "secret" inventado pra API do banco.

## Bug encontrado e corrigido: upload de certificado `.pem` sem chave privada (qualquer provider)

Durante o troubleshooting de uma credencial Sicoob real, o usuário tinha só um `API.cer` — o certificado público e-CNPJ A1 do sindicato (`CA:FALSE`, sem nenhum bloco `PRIVATE KEY`, confirmado com `openssl x509`). Isso não é um certificado raiz ICP-Brasil pra "instalar" em lugar nenhum; é a metade pública de um par mTLS, e mTLS sempre exige certificado + chave privada juntos no handshake.

Investigando `ConfiguracoesController::uploadCertificate()`, achei dois problemas:

1. O upload já rejeitava `.cer` direto (só aceita `.pem`/`.p12`) — isso por si só não é bug, é esperado.
2. **Bug real**: pro caminho `.pem` (diferente do `.p12`, que usa `openssl_pkcs12_read` e sempre extrai certificado E chave), o código gravava o conteúdo enviado como `cert.pem` sem validar se havia uma chave privada ali dentro. Um `.pem` contendo só a chave pública (ex.: um `.cer` renomeado) passava pelo upload sem erro algum. O problema só aparecia depois, em tempo de execução: `SicoobApiProvider::withCertificateOptions()` procura um `key.pem` ao lado do `cert.pem`; como o fluxo `.pem` nunca gera esse arquivo, e o certificado sozinho não contém a chave, a requisição mTLS falhava de forma confusa (erro de TLS do cURL), sem nenhuma mensagem clara apontando a causa real.

Corrigido em `ConfiguracoesController::uploadCertificate()`: antes de gravar um `.pem`, agora valida com `openssl_x509_read()` (certificado presente) e `openssl_pkey_get_private()` (chave privada presente, usando a senha informada se houver) — rejeita com mensagem clara ("Recebemos só a chave pública? Peça o arquivo .pfx/.p12 original...") em vez de aceitar um certificado incompleto. Essa validação é genérica, vale pra qualquer provider que use esse mesmo campo de upload (BB, Sicoob, etc.), não só Sicoob.

## Verificação

- `php -l` em `SicoobApiProvider.php`, `ConfiguracoesController.php` e `configuracoes.php` — sem erros.
- `node --check` no `<script>` inline de `configuracoes.php` — sem erros, brace count balanceado.
- Não testado contra o ambiente real do Sicoob nesta sessão (sem credenciais novas disponíveis) — validar no próximo cadastro de credencial Sicoob em produção, tanto no fluxo sem Client Secret quanto no fluxo com Token Estático.
