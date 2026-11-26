# Caixa SIGCB SOAP/XML — Implementação e Debugging (jun/2026)

**Executor:** `tasks/test_banking_sandbox.php --account 10`  
**Provider:** `CaixaSigcbProvider` / `caixa_sigcb`  
**Arquivo principal:** `app/Banking/CaixaSigcbProvider.php`  
**Data:** 2026-06-11  
**Sessões:** 2 (contexto compactado entre elas)

---

## Contexto das Credenciais

Os dados cadastrados para `account_id=10` são **provisórios/aleatórios** e não representam credenciais reais do sindicato liberadas pela Caixa. O sindicato ainda está em tratativa com o gerente para habilitação formal do serviço WebService SIGCB.

Assim, este documento registra **smoke técnico de implementação**: montagem SOAP/XML, roteamento SIBAR, parser de respostas, tratamento de erros e integração interna do SindG. Ele **não comprova homologação bancária Caixa**, nem autorização real de convênio para emissão.

---

## Resultado Final dos Testes

| Passo | Status | Observação |
|---|---|---|
| 1. testConnection (CONSULTA dummy) | ✅ OK técnico | SOAP/SIBAR respondeu; não confirma convênio real do sindicato |
| 2. registerBoleto (INCLUI_BOLETO) | ⚠ SANDBOX-LIMIT | Erro 54 independente do hash — convênio não autorizado para INCLUI neste ambiente. Ver seção "Limitação do Ambiente" |
| 3. queryBoletoStatus (CONSULTA_BOLETO) | ⚠ SANDBOX-LIMIT | Cascata do passo 2; nosso_numero local não existe em SIGCB |
| 4. alterarVencimento (ALTERA_BOLETO) | ⚠ SANDBOX-LIMIT | Idem |
| 5. cancelBoleto (BAIXA_BOLETO) | ⚠ SANDBOX-LIMIT | Idem |

**FAIL técnico: 0 · SANDBOX-LIMIT: 4 · OK técnico: 1** — exit code 0.

---

## Reteste Pós-Hardening (2026-06-12)

Após a migration `077_caixa_sigcb_hardening.sql` e os ajustes no `CaixaSigcbProvider`, foram executados os testes abaixo.

### Validação local

| Comando | Resultado |
|---|---|
| `php -l app/Banking/CaixaSigcbProvider.php` | OK |
| `php -l app/Controllers/ConfiguracoesController.php` | OK |
| `php -l tasks/test_banking_sandbox.php` | OK |
| `php -l tasks/test_cnab_caixa_contingency.php` | OK |
| `php tasks/test_cnab_caixa_contingency.php` | OK: 22/22 |

Schema confirmado após a migration:

| Coluna | Tipo |
|---|---|
| `bank_api_credentials.environment` | `enum('sandbox','testing','production')` |
| `boletos.pix_location_id` | `varchar(500)` |

### WebService SIGCB — conta 10

Comando:

```bash
php tasks/test_banking_sandbox.php --account 10
```

Resultado:

| Passo | Status | Observação |
|---|---|---|
| 1. `testConnection` | OK técnico | SIBAR respondeu via `CONSULTA_BOLETO` dummy; não confirma convênio real do sindicato. |
| 2. `registerBoleto` | SANDBOX-LIMIT | Caixa retornou erro 54 para `INCLUI_BOLETO`; convênio `425356` segue sem autorização para registrar boleto neste ambiente `testing`. |
| 3. `queryBoletoStatus` | SANDBOX-LIMIT | O boleto local gerado no passo 2 não existe no SIGCB porque o registro foi bloqueado. |
| 4. `alterarVencimento` | SANDBOX-LIMIT | Dependente de boleto existente no SIGCB. |
| 5. `cancelBoleto` | SANDBOX-LIMIT | Dependente de boleto existente no SIGCB. |

**Total:** OK técnico 1 · SANDBOX-LIMIT 4 · FAIL técnico 0.

### Teste com `--nosso-numero`

Comando:

```bash
php tasks/test_banking_sandbox.php --account 10 --nosso-numero 14000000099876543
```

Resultado:

| Passo | Status | Observação |
|---|---|---|
| 1. `testConnection` | OK técnico | SIBAR respondeu; credencial/convênio ainda são provisórios. |
| 2. `registerBoleto` | SKIP | Registro ignorado porque `--nosso-numero` foi informado. |
| 3. `queryBoletoStatus` | FAIL operacional | Caixa retornou `(47) NOSSO NUMERO NAO CADASTRADO PARA O BENEFICIARIO`. |
| 4. `alterarVencimento` | FAIL operacional | Mesmo código 47; título não existe para o beneficiário. |
| 5. `cancelBoleto` | FAIL operacional | Mesmo código 47; título não existe para o beneficiário. |

Interpretação: o `nosso_numero` usado como exemplo não está cadastrado no beneficiário `425356`, não pertence ao convênio informado ou não está disponível no ambiente da Caixa. Como os dados atuais são provisórios, o resultado esperado é não concluir consulta/alteração/baixa real. Para validar com sucesso, é necessário obter da Caixa o código de beneficiário/CNPJ efetivos do sindicato e um `nosso_numero` real já registrado para esse beneficiário, ou liberar `INCLUI_BOLETO` para que o SindG registre um título novo no ambiente de testes.

---

## Dados Provisórios (account_id=10)

| Campo | Valor |
|---|---|
| `bank_accounts.agreement_code` | `425356` |
| `client_id_enc` (decriptado) | `425356` → padded to 7: `0425356`; valor provisório |
| `client_secret_enc` (decriptado) | `02936835000183`; valor provisório, não validado como CNPJ real liberado pela Caixa |
| `environment` | `testing` |
| Tenant | Teste de Homologação (tenant_id=9) |

> Importante: substituir estes dados pelos dados reais do sindicato assim que a Caixa liberar o serviço. Antes disso, qualquer erro de autorização, hash divergente ou título não cadastrado deve ser tratado como limitação operacional de credencial/convênio provisório.

---

## Bugs Encontrados e Corrigidos

### B01 — BK76: Namespace SOAP errado (maiúsculas vs. minúsculas)

**Sintoma:** Todos os 5 passos retornavam `BK76 ERRO NA FORMATACAO DA MENSAGEM` (erro de barramento SIBAR).

**Causa:** Os namespaces estavam em CamelCase incorreto.

| Constante | Valor ERRADO (original) | Valor CORRETO (corrigido) |
|---|---|---|
| `NS_MANUT` | `http://caixa.gov.br/sibar/ManutencaoCobrancaBancaria/Boleto/Externo` | `http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo` |
| `NS_CONSULTA` | `http://caixa.gov.br/sibar/ConsultaCobrancaBancaria/Boleto` | `http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto` |
| `NS_SIBAR` | *(não existia)* | `http://caixa.gov.br/sibar` |

**Correção:** Atualizar as constantes em `CaixaSigcbProvider.php`.

---

### B02 — BK76: Wrapper do body SOAP errado

**Sintoma:** BK76 mesmo com namespaces corretos.

**Causa:** O envelope usava `<tip:INCLUI_BOLETO>` como elemento wrapper do body, quando o correto é `<ext:SERVICO_ENTRADA>` contendo `<DADOS><INCLUI_BOLETO>...</INCLUI_BOLETO></DADOS>`.

**Correção:** Reestruturar todos os 4 builders de envelope (`buildIncluiEnvelope`, `buildBaixaEnvelope`, `buildConsultaEnvelope`, `buildAlteraEnvelope`) com a hierarquia correta:

```xml
<ext:SERVICO_ENTRADA>
  <sib:HEADER>...</sib:HEADER>
  <DADOS>
    <INCLUI_BOLETO>  <!-- ou BAIXA/ALTERA/CONSULTA -->
      ...
    </INCLUI_BOLETO>
  </DADOS>
</ext:SERVICO_ENTRADA>
```

---

### B03 — BK76: HEADER sem prefixo de namespace

**Sintoma:** BK76 persistia após B01+B02.

**Causa:** O elemento `<HEADER>` era gerado sem namespace (`<HEADER>` puro). O barramento SIBAR exige `<sib:HEADER>` com o prefixo do namespace `http://caixa.gov.br/sibar`.

**Correção:** `buildHeader()` alterado para gerar `<sib:HEADER>...</sib:HEADER>`.

---

### B04 — HTTP 500 "Operation could not be found, SOAPAction was ''"

**Sintoma:** INCLUI_BOLETO, BAIXA_BOLETO e ALTERA_BOLETO retornavam HTTP 500 com mensagem do WSO2/Axis2 "Operation could not be found".

**Causa:** O endpoint de manutenção (`/ManutencaoCobrancaBancaria/Boleto/Externo`) suporta 3 operações diferentes. O barramento WSO2 usa o header HTTP `SOAPAction` para rotear. Sem ele, não sabe qual operação executar. O endpoint de consulta só tem uma operação e aceita SOAPAction vazio.

**Correção:** Adicionar parâmetro `$soapAction` em `postSoap()`. Callers:
- `registerBoleto` → `SOAPAction: INCLUI_BOLETO`
- `cancelBoleto` → `SOAPAction: BAIXA_BOLETO`
- `alterarVencimento` → `SOAPAction: ALTERA_BOLETO`
- `queryBoletoStatus` → `SOAPAction:` (vazio)

---

### B05 — HTTP 500 com body SOAP descartado

**Sintoma:** O SIBAR devolve erros de negócio (ex.: hash divergente) via HTTP 500 com body SOAP válido. Guzzle lançava `ServerException` e o body era descartado.

**Causa:** `postSoap()` não capturava `ServerException` de forma especial.

**Correção:** Capturar `ServerException`, ler o body; se não vazio, passar para `parseSoapDados()` antes de relançar.

---

### B06 — BK76 no INCLUI: JUROS_MORA sem sub-elemento

**Sintoma:** BK76 especificamente para INCLUI_BOLETO após resolver B01–B05.

**Causa:** O envelope gerava:
```xml
<JUROS_MORA><TIPO>ISENTO</TIPO></JUROS_MORA>
```
O XSD do SIGCB exige um sub-elemento `<VALOR>` ou `<PERCENTUAL>` mesmo quando o tipo é `ISENTO`.

**Correção:**
```xml
<JUROS_MORA><TIPO>ISENTO</TIPO><VALOR>0.00</VALOR></JUROS_MORA>
```

---

### B07 — BK76 no INCLUI: PAGADOR violava XSD {Choice}

**Sintoma:** BK76 persistia no INCLUI_BOLETO.

**Causa:** O schema XSD define `<PAGADOR>` como um Choice entre:
- `{CPF + NOME}`, ou  
- `{CNPJ + RAZAO_SOCIAL}`

O código gerava `<CPF>` + `<CNPJ>` + `<NOME>` + `<RAZAO_SOCIAL>` quando havia CNPJ (misturando ambas as opções).

**Correção:**
```php
$pagId = $cnpjPag !== ''
    ? "<CNPJ>{$cnpjPag}</CNPJ><RAZAO_SOCIAL>{$nome}</RAZAO_SOCIAL>"
    : "<CPF>{$cpfPag}</CPF><NOME>{$nome}</NOME>";
```

---

### B08 — parseSoapDados: regex de namespace não suportava underscore

**Sintoma:** `parseSoapDados()` falhava ao parsear respostas do SIBAR que usam prefixo `sibar_base:` (com underscore).

**Causa:** A regex original `[A-Za-z][A-Za-z0-9]*:` não incluía underscore, então `sibar_base:` não era removido.

**Correção:**
```php
$xml = preg_replace('/\s+xmlns(?::[A-Za-z_][A-Za-z0-9_]*)?="[^"]*"/', '', $rawXml) ?? $rawXml;
$xml = preg_replace('/(<\/?)[A-Za-z_][A-Za-z0-9_]*:/', '$1', $xml) ?? $xml;
```

---

### B09 — parseSoapDados: SOAP Fault sem diagnóstico

**Sintoma:** Quando o barramento retornava uma `<Fault>` SOAP, a exceção dizia apenas "Resposta da Caixa sem DADOS".

**Causa:** O código não inspecionava `faultcode`, `faultstring` e `detail` do Fault.

**Correção:** Extrair todos os campos do Fault e incluí-los na mensagem técnica:
```php
$techMsg = "SOAP element={$elName}; faultcode={$faultCod}; faultstring={$faultStr}; detail.COD={$detCod}; detail.MSG={$detMsg}";
```

---

## Investigação do Erro 54 (INCLUI_BOLETO)

### Cronologia das hipóteses testadas

Após todos os bugs de formato resolvidos, INCLUI_BOLETO continuava retornando:
```
(54) OPERACAO NAO PERMITIDA - HASH DIVERGENTE
```

Foram testadas sistematicamente as seguintes variantes de hash:

| Variante | Nosso Número | Data | Valor | CNPJ | Resultado |
|---|---|---|---|---|---|
| A — spec §4.3 (17 zeros NN + reais) | 17 zeros | 11072026 | 000000000015000 | beneficiário | erro 54 |
| B — tudo zeros | 17 zeros | 00000000 | 000000000000000 | beneficiário | erro 54 |
| C — NN local, data/valor reais | 00000000000243207 | 11072026 | 000000000015000 | beneficiário | erro 54 |
| D — NN local, zeros data/valor | 00000000000243207 | 00000000 | 000000000000000 | beneficiário | erro 54 |
| E — NN "14..." + data/valor reais | 14042535620260611 | 11072026 | 000000000015000 | beneficiário | erro 54 |
| F — NN testConnection + data/valor reais | 14000000000000001 | 11072026 | 000000000015000 | beneficiário | erro 54 |
| G — NN testConnection + zeros data/valor | 14000000000000001 | 00000000 | 000000000000000 | beneficiário | erro 54 |
| H — CNPJ zero | 17 zeros | 11072026 | 000000000015000 | 00000000000000 | erro 54 |
| I — CNPJ do pagador | 17 zeros | 11072026 | 000000000015000 | 74910037000193 | erro 54 |
| J — valor em reais inteiros | 17 zeros | 11072026 | 000000000000150 | beneficiário | erro 54 |
| K — data AAAAMMDD | 17 zeros | 20260711 | 000000000015000 | beneficiário | erro 54 |
| GARBAGE | n/a (hash `AAAA...`) | — | — | — | erro 54 |

### Achado decisivo

Para isolar se o erro 54 era de hash ou de autorização, testamos as outras operações com hash garbage:

| Operação | Hash | Resultado |
|---|---|---|
| CONSULTA_BOLETO | GARBAGE (`AAAA...`) | **(2) NOSSO NUMERO INVALIDO** — hash NÃO validada |
| CONSULTA_BOLETO | CNPJ errado (99999999999999) | **(2) NOSSO NUMERO INVALIDO** — hash NÃO validada |
| BAIXA_BOLETO | GARBAGE (`AAAA...`) | **(2) NOSSO NUMERO INVALIDO** — hash NÃO validada |
| ALTERA_BOLETO | GARBAGE (`AAAA...`) | **(47) NOSSO NUMERO NAO CADASTRADO** — hash NÃO validada |
| INCLUI_BOLETO | **qualquer valor** | **(54) OPERACAO NAO PERMITIDA - HASH DIVERGENTE** — sempre |

**Conclusão:** com os dados provisórios atuais (`caixa_sigcb` + convênio `425356`), o ambiente respondeu de forma consistente a CONSULTA/BAIXA/ALTERA e retornou erro 54 para INCLUI_BOLETO em todas as variações de hash testadas. Como os dados não são credenciais reais do sindicato liberadas pela Caixa, este achado deve ser lido como evidência de comportamento do barramento com massa provisória, não como diagnóstico definitivo do convênio real.

### Causa provável

Com dados reais, uma de duas situações deve ser investigada caso o erro persista:

1. **Convênio não autorizado para INCLUI neste modo:** A Caixa não ativou o código do beneficiário real para emissão de novos boletos no ambiente de testing.

2. **CNPJ divergente:** O CNPJ registrado na Caixa para o código do beneficiário real é diferente do informado no SindG. O SIGCB pode validar esse conjunto com mais rigor em INCLUI.

### Ação pendente

Contatar o gerente de conta Caixa para:
- obter o código de beneficiário real do sindicato;
- confirmar o CNPJ registrado na Caixa para esse código;
- solicitar habilitação do serviço WebService SIGCB;
- confirmar se o ambiente de testes permite `INCLUI_BOLETO`;
- confirmar como o SIGCB tratará CNPJ alfanumérico a partir da mudança da Receita Federal prevista para julho/2026:
  - se `<BENEFICIARIO><CNPJ>` e `<PAGADOR><CNPJ>` aceitarão letras;
  - se a tag `<AUTENTICACAO>` deve preservar letras na concatenação ou aplicar conversão específica;
  - se o CNAB 240 Caixa terá leiaute atualizado para CNPJ alfanumérico;
  - qual cronograma oficial de adequação do WebService/SIBAR.
- após a liberação, substituir os dados provisórios no SindG e repetir este roteiro.

> O SindG já aceita CNPJ alfanumérico no cadastro interno. A pendência é exclusivamente de contrato bancário Caixa/SIGCB, porque o XML e o hash atuais foram implementados conforme manual que descreve CNPJ numérico de 14 dígitos.

---

## Estado Final do Código

### `app/Banking/CaixaSigcbProvider.php`

**Constantes confirmadas:**
```php
private const NS_SIBAR    = 'http://caixa.gov.br/sibar';
private const NS_MANUT    = 'http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo';
private const NS_CONSULTA = 'http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto';
```

**Hash AUTENTICACAO (spec §4.3):**
- String: `codBenef(7) + nossoNum(17) + DDMMAAAA(8) + valor_centavos(15) + cnpj(14)` = 61 chars
- Hash: `SHA-256 binário → Base64`, charset `ISO-8859-1`
- INCLUI: nossoNum = 17 zeros (banco gera), data e valor reais
- CONSULTA + BAIXA: data = `00000000`, valor = `000000000000000`, nossoNum = real (17 dígitos)
- ALTERA: nossoNum = real, data = novo vencimento, valor = valor atual (obtido via CONSULTA prévia)

**SOAPAction (header HTTP):**
- `INCLUI_BOLETO` → `SOAPAction: INCLUI_BOLETO`
- `BAIXA_BOLETO` → `SOAPAction: BAIXA_BOLETO`
- `ALTERA_BOLETO` → `SOAPAction: ALTERA_BOLETO`
- `CONSULTA_BOLETO` → `SOAPAction:` (vazio — endpoint tem só 1 operação)

**Estrutura SOAP confirmada (manutenção):**
```xml
<?xml version="1.0" encoding="UTF-8"?>
<soapenv:Envelope
    xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"
    xmlns:ext="http://caixa.gov.br/sibar/manutencao_cobranca_bancaria/boleto/externo"
    xmlns:sib="http://caixa.gov.br/sibar">
  <soapenv:Header/>
  <soapenv:Body>
    <ext:SERVICO_ENTRADA>
      <sib:HEADER>
        <VERSAO>3.0</VERSAO>
        <AUTENTICACAO>...</AUTENTICACAO>
        <USUARIO_SERVICO>SGCBS02P</USUARIO_SERVICO>
        <OPERACAO>INCLUI_BOLETO</OPERACAO>
        <SISTEMA_ORIGEM>SIGCB</SISTEMA_ORIGEM>
        <DATA_HORA>YYYYMMDDHHmmss</DATA_HORA>
      </sib:HEADER>
      <DADOS>
        <INCLUI_BOLETO>
          ...
        </INCLUI_BOLETO>
      </DADOS>
    </ext:SERVICO_ENTRADA>
  </soapenv:Body>
</soapenv:Envelope>
```

**Estrutura SOAP confirmada (consulta):**
```xml
<soapenv:Envelope
    xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/"
    xmlns:con="http://caixa.gov.br/sibar/consulta_cobranca_bancaria/boleto"
    xmlns:sib="http://caixa.gov.br/sibar">
  ...
  <con:SERVICO_ENTRADA>
    <sib:HEADER> ... </sib:HEADER>
    <DADOS>
      <CONSULTA_BOLETO> ... </CONSULTA_BOLETO>
    </DADOS>
  </con:SERVICO_ENTRADA>
```

**JUROS_MORA ISENTO (obrigatório sub-elemento mesmo com ISENTO):**
```xml
<JUROS_MORA><TIPO>ISENTO</TIPO><VALOR>0.00</VALOR></JUROS_MORA>
```

**PAGADOR (XSD Choice — nunca misturar CPF e CNPJ):**
```xml
<!-- CPF -->  <PAGADOR><CPF>12345678901</CPF><NOME>NOME PAGADOR</NOME></PAGADOR>
<!-- CNPJ --> <PAGADOR><CNPJ>74910037000193</CNPJ><RAZAO_SOCIAL>EMPRESA LTDA</RAZAO_SOCIAL></PAGADOR>
```

**Parsing da resposta — prefixos `sibar_base:` (underscore):**
```php
$xml = preg_replace('/\s+xmlns(?::[A-Za-z_][A-Za-z0-9_]*)?="[^"]*"/', '', $rawXml) ?? $rawXml;
$xml = preg_replace('/(<\/?)[A-Za-z_][A-Za-z0-9_]*:/', '$1', $xml) ?? $xml;
```
O barramento responde com `xmlns:sibar_base="..."` e prefixo `sibar_base:HEADER` (com underscore). A regex original não cobria esse caso.

---

### `tasks/test_banking_sandbox.php`

**Ajuste passo 2:** Erro 54 para `caixa_sigcb` é marcado como SANDBOX-LIMIT, não FAIL.

**Ajuste passos 3–5:** Se passo 2 foi SANDBOX-LIMIT e o erro contém "NOSSO NUMERO" ou "NAO CADASTRADO", os passos downstream também são SANDBOX-LIMIT (cascata esperada por não ter nosso_numero real).

**Sugestão para testar CONSULTA/BAIXA/ALTERA com boleto real:**
```bash
php tasks/test_banking_sandbox.php --account 10 --nosso-numero 14000000099876543
```

---

## UI Tenant — Modal de Integração Caixa

Revisão aplicada em 2026-06-12 para evitar que a Caixa seja confundida com os providers REST/OAuth:

- O modal foi reorganizado como wizard em 4 passos: Conta, Credenciais, Segurança e Revisão.
- O passo Conta mostra banco/FEBRABAN, agência/conta e provider compatível; se o provider estiver desabilitado pela SHZ, o fluxo bloqueia antes de pedir credenciais.
- O modal **Configurar Integração Bancária** exibe aviso específico para `caixa_sigcb`: WebService SOAP/XML via SIBAR, sem OAuth2 e sem sandbox REST no SindG.
- Campo `Client ID` vira **Código do Beneficiário** quando o provider é Caixa.
- Campo `Client Secret` vira **CNPJ do Beneficiário**.
- Campos de OAuth scope e webhook secret ficam ocultos para Caixa.
- Backend bloqueia salvamento de Caixa se:
  - Código do Beneficiário não tiver 7 dígitos;
  - CNPJ do Beneficiário não tiver 14 dígitos;
  - provider Caixa estiver desabilitado no SHZ Master;
  - conta selecionada não for FEBRABAN `104`.
- Certificado A1 continua disponível no mesmo modal apenas como campo condicional; o manual SIGCB consultado exige SSL/HTTPS e `<AUTENTICACAO>`, não documenta mTLS como requisito universal.
- Botão **Testar Conexão** para Caixa deve ser lido como teste de conectividade SIGCB: SIBAR respondeu, mas isso não confirma liberação de emissão (`INCLUI_BOLETO`) no convênio.

---

## Referências

| Documento | Localização |
|---|---|
| Manual WebService SIGCB | `docs/docCAIXA_webservice/WEBSERVICE-XML-COBRANCA-BANCARIA.md` |
| Roadmap Caixa SOAP/CNAB (atualizado) | `docs/roadmap/caixa-sigcb-soap-cnab.md` |
| Provider Caixa SIGCB | `app/Banking/CaixaSigcbProvider.php` |
| Script de teste | `tasks/test_banking_sandbox.php` |

### Seções do manual mais relevantes

| Seção | Linhas MD | Conteúdo |
|---|---|---|
| §4.3 AUTENTICACAO (hash) | 395–452 | Fórmula SHA-256, exemplos INCLUI e CONSULTA |
| §5.1 Header — manutenção | 471–541 | Campos obrigatórios, VERSAO, USUARIO_SERVICO |
| §5.2 INCLUI_BOLETO campos | 548–767 | JUROS_MORA, PAGADOR XSD, POS_VENCIMENTO |
| §5.6 CONSULTA_BOLETO campos | 983–1025 | VERSAO=5.2, estrutura |
| §7.1 Exemplo INCLUI request | 1559–1654 | SOAP real; `<NOSSO_NUMERO>0</NOSSO_NUMERO>` |
| §7.3 Exemplo erro 54 | 1720–1739 | HASH DIVERGENTE na resposta |
| Tabela códigos de erro | 2480–2560 | Código 0054, 0085, etc. |
