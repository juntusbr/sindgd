# Caixa 104: SIGCB SOAP/XML, CNAB 240 e SITCS

**Status:** SIGCB implementado tecnicamente e preservado como trilha de boleto Caixa comum; para este sindicato, a trilha prioritária Caixa 104 é **SITCS CNAB240** para Guias de Contribuição Sindical Urbana.

## Contexto

A Caixa Econômica Federal (Banco 104) não deve ser tratada como uma integração REST/JSON nos moldes de Sicoob e Banco do Brasil. O caminho oficial de cobrança online mapeado para o SindG é o **WebService SIGCB** sobre o barramento **SIBAR**, com envelopes **SOAP/XML** e transporte seguro por **SSL/HTTPS**.

Esta página consolida as decisões antes da implementação para evitar rediscutir fundamentos quando a fase avançar.

> **Adendo — revisão jun/2026:**
> O contexto original dizia "mTLS e certificado digital A1/e-CNPJ do sindicato". Essa afirmação não tem
> base no manual oficial do SIGCB (que exige apenas SSL/HTTPS) e foi removida do texto principal abaixo.
> Mantida aqui como registro histórico.

## Decisão Arquitetural

O SindG terá três trilhos Caixa, com finalidades diferentes:

| Trilha | Provider | Finalidade |
|---|---|---|
| WebService SIGCB SOAP/XML | `CaixaSigcbProvider` | Boleto Caixa comum; não é o caminho padrão das Guias SITCS |
| SITCS CNAB240 | `CaixaSitcsCnabProvider` | Guia de Contribuição Sindical Urbana; fluxo principal Caixa 104 deste sindicato |
| CNAB 240 Caixa genérico | `CaixaCnabProvider` | Fundação/fallback técnico fora do fluxo padrão SITCS |

Todos implementam o contrato bancário do SindG, mas o roteamento Caixa por CNAB usa SITCS apenas quando a conta bancária possui `caixa_sitcs_enabled = 1`.

## SITCS — Guias de Contribuição Sindical Urbana

O SITCS é um fluxo de **guias**, não boleto SIGCB. A operação é por arquivo CNAB240 transmitido manualmente pelo operador no **Conexão SITCS Caixa/Portal da Entidade**:

1. SindG gera a remessa de Guias SITCS;
2. operador transmite o arquivo no Conexão SITCS/Portal da Entidade;
3. Caixa disponibiliza LOG de pré-crítica em aproximadamente 15 minutos;
4. operador importa o LOG no SindG para registrar guias aceitas/rejeitadas;
5. rejeições são corrigidas e reenviadas;
6. após D+1, operador importa o retorno/banco de guias para confirmação/liquidação.

Decisões implementadas na Fase 29:

- layout de remessa `caixa_sitcs_cnab240`;
- header de arquivo layout `101`;
- header de lote versão `060`;
- segmentos obrigatórios `P` e `Q`;
- segmento `Y-53` apenas quando a conta permite pagamento divergente por qualquer valor ou range;
- campos SITCS ficam em `bank_accounts`: tipo de entidade sindical, código sindical de 5 dígitos e regra de pagamento divergente;
- `boletos.bank_registration_method = caixa_sitcs` identifica internamente que a cobrança é uma Guia SITCS;
- LOG de pré-crítica é importado como histórico sem baixa financeira;
- retorno D+1/banco de guias aplica baixa via `payment_source = bank_return`.

O SindG **não automatiza** o aplicativo desktop Conexão SITCS nesta fase.

## WebService SIGCB

O WebService usa XML SOAP e não OAuth2. O provider deve montar envelopes XML completos, incluindo `<HEADER>`, operação e payload específico.

Endpoints mapeados:

| Operação | Endpoint |
|---|---|
| Manutenção/inclusão/baixa | `/sibar/ManutencaoCobrancaBancaria/Boleto/Externo` |
| Consulta | `/sibar/ConsultaCobrancaBancaria/Boleto` |

Regras confirmadas pelo manual oficial (WEBSERVICE-XML-COBRANCA-BANCARIA.md, jan/2023):
- usar credencial de serviço `SGCBS02P` no campo `<USUARIO_SERVICO>`;
- toda chamada via **SSL/HTTPS**, método **POST** obrigatório;
- não usar OAuth2;
- não expor payload XML bruto ao usuário final;
- mascarar dados sensíveis em `bank_api_logs`.

> **Adendo — revisão jun/2026:**
> O roadmap original listava "usar certificado A1/e-CNPJ do sindicato em mTLS" como requisito.
> Essa exigência **não consta no manual oficial** do SIGCB — o manual especifica apenas SSL/HTTPS padrão.
> mTLS e certificado A1 foram suposição nossa, não requisito documentado. Mantida aqui como registro
> histórico; remover se a Caixa confirmar que SSL/HTTPS padrão é suficiente para o convênio do sindicato.

## Tag AUTENTICACAO

Cada requisição exige `<AUTENTICACAO>` calculada com SHA-256 e Base64. **Não há token OAuth, API key ou certificado de cliente separado** — a autenticação é inteiramente derivada dos dados do próprio boleto + CNPJ do beneficiário por requisição.

A string de entrada deve concatenar:

1. Código do Beneficiário com 7 dígitos;
2. Nosso Número com 17 dígitos;
3. vencimento no formato `DDMMAAAA`;
4. valor nominal com 15 dígitos, sem vírgula, preenchido com zeros à esquerda;
5. CNPJ do beneficiário com 14 dígitos.

O hash deve usar o SHA-256 **binário** convertido para Base64. Não usar o hexadecimal textual.
O charset da string de entrada é **ISO-8859-1** (conforme exemplo Java do manual oficial).

### Dúvida aberta — CNPJ alfanumérico

A Receita Federal anunciou que CNPJs emitidos a partir de julho/2026 poderão ter letras e números, mantendo 14 posições: 12 primeiras alfanuméricas e 2 dígitos verificadores numéricos. O SindG já trata CNPJ como texto e valida o formato alfanumérico no cadastro interno.

No SIGCB, porém, o manual atual descreve CNPJ do beneficiário e do pagador como 14 dígitos numéricos. O `CaixaSigcbProvider` ainda normaliza esses campos como dígitos no XML e na tag `<AUTENTICACAO>`, porque esse é o contrato documentado hoje.

Pergunta para homologação com o gerente/suporte Caixa:

- O WebService SIGCB aceitará CNPJ alfanumérico em `<BENEFICIARIO><CNPJ>`, `<PAGADOR><CNPJ>` e na string da tag `<AUTENTICACAO>`?
- Se sim, o cálculo de `<AUTENTICACAO>` manterá as 14 posições textuais, preservando letras, ou seguirá algum mapeamento específico?
- O CNAB 240 Caixa terá atualização de layout para CNPJ alfanumérico ou continuará numérico enquanto houver coexistência?
- Há data oficial de adequação do SIGCB/SIBAR para essa mudança?

Até a Caixa confirmar, a integração Caixa deve ser considerada homologada apenas para CNPJ numérico tradicional. Isso não afeta o cadastro interno do SindG, mas pode bloquear registro bancário Caixa para novos CNPJs alfanuméricos no futuro.

## Bolepix Caixa

O manual do WebService indica suporte a cobrança híbrida. Para Bolepix:

- enviar `TIPO = HIBRIDO` no fluxo de inclusão;
- capturar `<QRCODE>` e `<URL_QRCODE>` quando retornados;
- preencher os campos Pix já existentes em `boletos`, como `pix_qr_code`, `pix_copy_paste`, `pix_location_id` e `pix_status`.

O boleto continua sendo a entidade operacional principal do SindG; Pix é uma forma de pagamento vinculada ao boleto.

## CNAB 240 de Contingência

CNAB 240 Caixa permanece contingência permanente. Mesmo com WebService funcional, o sindicato deve ter caminho operacional por arquivo para cenários de indisponibilidade, divergência de ambiente, demanda bancária específica ou operação manual assistida.

O CNAB Caixa deve usar o manual de leiaute eletrônico e suas tabelas de ocorrência/rejeição como fonte para:

- geração de remessa;
- processamento de retorno;
- tradução de rejeições em mensagens amigáveis;
- documentação operacional de contingência.

## Código Core vs Processo Humano

Devem virar código core:

- montagem e envio SOAP/XML;
- cálculo de `<AUTENTICACAO>`;
- parser de resposta SOAP;
- provider Caixa sob contrato bancário;
- CNAB 240 Caixa;
- tradução de erros e rejeições.

Não devem virar código core nesta fase:

- instruções de Internet Banking;
- rotinas manuais de transmissão IBC;
- envio de boleto por e-mail via banco;
- promessa de webhook Caixa;
- automações de protesto/negativação.

## Artefatos de Referência

| Arquivo | Uso no SindG |
|---|---|
| `docs/docCAIXA_webservice/WEBSERVICE-XML-COBRANCA-BANCARIA.pdf` | Engenharia do `CaixaSigcbProvider`: envelopes SOAP/XML, `<HEADER>`, `<AUTENTICACAO>`, inclusão, consulta e baixa |
| `docs/docCAIXA_webservice/Manual_de_Leiaute_de_Arquivo_Eletronico_CNAB_240.pdf` | Engenharia do `CaixaCnab240Provider`: remessa, retorno, ocorrências e rejeições |
| `docs/docCAIXA_webservice/ESP_COD_BARRAS_SIGCB_COBRANCA_CAIXA.pdf` | Renderização e validação de linha digitável/código de barras SIGCB |
| `docs/docCAIXA_webservice/Cartilha_Cobranca_Bancaria_Internet_Banking.pdf` | Documentação de processo humano, não implementação core |
| `docs/docCAIXA_webservice/MANUAL_TRANSMISSAO_ARQUIVOS_COBRANCA_BANCARIA_IBC.pdf` | Treinamento/contingência operacional, não implementação core |

## Processo de Homologação e Virada para Produção

Conforme manual oficial e experiência de mercado (Tecnospeed/PlugBoleto, jun/2026):

1. **Habilitação no banco:** Solicitar ao gerente de conta a liberação do serviço **"WEBSERVICE DE COBRANÇA"** — esse é o termo exato a usar com a Caixa.
2. **Fase de testes (obrigatória):** A Caixa habilita o convênio em modo teste na agência de relacionamento. Não existe sandbox público com URL separada (diferente de BB e Sicoob). Os testes são feitos nas mesmas URLs de produção com o convênio em modo simulado.
3. **Atenção: a janela de homologação é única e não volta.** A Caixa desativa o ambiente de homologação automaticamente assim que o primeiro boleto em produção é emitido. Após isso, qualquer chamada ao ambiente de homologação retorna erro. A ordem correta é: validar tudo com mocks locais → testar no ambiente de homologação → emitir primeiro boleto real → produção permanente.
4. **Homologação visual dos boletos:** Se o sindicato renderizar o boleto por conta própria (nosso caso), é obrigatório enviar amostras físicas à Caixa para validação antes da distribuição. Sem isso a empresa assume responsabilidade pelos boletos emitidos.
5. **Virada para produção:** Somente após a Caixa validar os testes sem inconsistências, acionar a agência/suporte para alterar o status de TESTE para PRODUÇÃO. Não é possível ir a produção sem esse acionamento.
6. **Conciliação via CNAB é insubstituível:** A consulta `CONSULTA_BOLETO` do WebService retorna dados resumidos — **não disponibiliza data de pagamento nem valor pago**. Para conciliação completa (liquidação, data, valor, Pix), o retorno CNAB 240 continua sendo o único canal com dados completos. Para boleto híbrido (Bolepix), a liquidação via Pix chega consolidada no retorno diário e em intervalos de 15 minutos.

## Implementação

**jun/2026 — `CaixaSigcbProvider` implementado.**

Arquivos alterados:
- `app/Banking/CaixaSigcbProvider.php` — criado (implementa `BankingProvider`)
- `app/Banking/ProviderFactory.php` — FEBRABAN 104 agora retorna `new CaixaSigcbProvider($credentials)` (antes lançava exceção)
- `app/Banking/BankProviderRegistry.php` — adicionado `LAYOUT_CAIXA_SIGCB = 'caixa_sigcb'`

**Mapeamento de credenciais** (`bank_api_credentials`):
- `client_id_enc` → `codigo_beneficiario` (7 dígitos do convênio Caixa, criptografado)
- `client_secret_enc` → CNPJ do beneficiário/sindicato (14 dígitos, criptografado)
- `environment` → `'testing'` ou `'production'` (mesmas URLs; Caixa controla modo via convênio; migration 077 inclui `testing` no enum)
- Não usa `access_token_enc` nem `token_expires_at` (sem OAuth2)

**Decisões de design relevantes:**
- `testConnection()` faz CONSULTA_BOLETO com nosso_numero dummy `14000000000000001`; erros de negócio SIGCB são aceitos como "conexão OK"; erros de autenticação lançam exceção.
- `alterarVencimento()` faz CONSULTA_BOLETO prévia para obter o valor registrado, necessário para o hash de ALTERA (exigência do manual SIGCB).
- Namespaces SOAP confirmados em homologação jun/2026: `http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo` (manutenção, lowercase_underscore) e `http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto` (consulta); `http://caixa.gov.br/sibar` (sibar base para `sib:HEADER`).
- Roteamento WSO2 barramento: endpoint manutenção tem 3 operações (INCLUI/BAIXA/ALTERA) e exige header HTTP `SOAPAction` com nome da operação. Consulta tem só uma operação e aceita SOAPAction vazio.
- SIBAR retorna HTTP 500 com body SOAP válido em alguns erros — `postSoap()` tenta parsear o body antes de relançar `ServerException`.
- Hash AUTENTICACAO: para CONSULTA e BAIXA, data e valor = zeros (validado em homologação). Para INCLUI, data e valor reais; nosso_numero = 17 zeros quando banco gera. SIGCB em testing env **não valida hash** para CONSULTA/BAIXA/ALTERA (aceita garbage hash), mas valida para INCLUI.
- **Limitação do ambiente testing (jun/2026):** INCLUI_BOLETO retorna erro 54 (OPERACAO NAO PERMITIDA) para o convênio 425356 independentemente do hash enviado. Provável causa: convênio não autorizado para INCLUI neste modo, ou CNPJ divergente do cadastrado na Caixa. Demais operações (CONSULTA, BAIXA, ALTERA) funcionam via `--nosso-numero` de um boleto já existente.
- `pix_copy_paste` ← `<QRCODE>` (EMV/copia-e-cola); `pix_qr_code` e `pix_location_id` recebem `<URL_QRCODE>` quando retornado, com `pix_location_id` ampliado para evitar truncamento.
- O provider consome `certificate_path`/`certificate_password_enc` quando houver certificado cadastrado, mantendo chamada sem certificado quando o convênio não exigir mTLS.
- Erros de negócio SIBAR/SIGCB passam a preservar código bancário e mensagem técnica em log, com resposta amigável estruturada para a UI.
- Registro Caixa valida CPF/CNPJ do pagador antes do XML; documentos zerados/inválidos são bloqueados antes da chamada bancária.
- Para CNPJ alfanumérico, o cadastro do SindG está preparado, mas o XML SIGCB e a `<AUTENTICACAO>` seguem numéricos até confirmação oficial da Caixa.

## Critérios de Aceite

- ✅ `CaixaSigcbProvider` implementado (registra, consulta, baixa, altera vencimento via SOAP/XML).
- ✅ Bolepix Caixa preenche campos Pix existentes quando `TIPO = HIBRIDO`.
- ✅ Logs técnicos via `ApiLogger` com dados sensíveis mascarados.
- ⏳ Convênio Caixa real disponível (código do beneficiário de 7 dígitos).
- ⏳ Caixa confirmar regra oficial do SIGCB para CNPJ alfanumérico em XML, CNAB 240 e `<AUTENTICACAO>`.
- ⏳ Fase de testes concluída sem inconsistências e aprovada pela Caixa.
- ⏳ Amostras de boleto enviadas e homologadas pela agência (se renderização própria).
- ⏳ Virada para produção solicitada e confirmada pela Caixa.
- ⏳ `CaixaCnab240Provider` mantém fallback por arquivo e processa retorno diário.

> **Adendo — revisão jun/2026:**
> O critério original listava "Credencial de serviço e certificado A1 configurados."
> Certificado A1 não é requisito documentado no manual SIGCB — removido dos critérios formais.
> A autenticação por requisição é feita pelo campo `<AUTENTICACAO>` (SHA-256 + Base64), não por certificado de cliente.
