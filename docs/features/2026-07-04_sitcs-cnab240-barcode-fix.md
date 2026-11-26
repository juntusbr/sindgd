# Fase 28 — Fix SITCS CNAB240: Layout Completo e Erro 1001

**Data inicial:** 2026-07-04 | **Ultima revisao:** 2026-07-06

> **Atualizacao 2026-07-08:** esta hipótese foi superada pela comparação com remessa real do SCVA (`1783521020443_CB080701.REM.bin`). Para inclusão SITCS (`movimento 01`), o legado aceito usa modalidade `00` e Nosso Número zerado; o SindG não deve gerar código de barras/linha digitável localmente antes da Caixa cadastrar a guia. Ver `docs/features/2026-07-08_caixa-sitcs-legado-scva-ajuste-remessa.md`.

---

## Problema Original

Remessas SITCS subidas ao portal da Caixa chegavam com status **"entregues"** e **"lidas"** e a pre-critica retornava codigo de movimento `01` (ENTRADA CONFIRMADA). Mesmo assim, nenhum pagamento era aceito: **erro 1001 — Codigo de Barras Invalido**.

---

## Causa Raiz do Erro 1001

O metodo `segmentP()` padava `nosso_numero` para **20 chars** com zeros, colocando `00` nas posicoes 41-42 (Modalidade da Carteira / C1+C2 do NN17):

```php
// ANTES — ERRADO
$this->num((string) ($item['nosso_numero'] ?? ''), 20),   // pos 38-57 → 41-42 = '00'
```

O layout CNAB240 SITCS (spec 38.363 v002) define:

| Pos   | Tam | Campo                        | Valor correto |
|-------|-----|------------------------------|---------------|
| 38-40 |  3  | Uso Exclusivo CAIXA          | `000`         |
| 41-42 |  2  | Modalidade Carteira (C1+C2)  | `14`          |
| 43-57 | 15  | Nosso Numero — identificador | sequencial    |

A Caixa reconstroi o NN17 das posicoes 41-57 para validar o codigo de barras:
- Sistema lia C1=`0`, C2=`0` → NN17 = `00` + identificador
- Barcode gerado com C1=`1`, C2=`4` → NN17 = `14` + identificador
- Campo livre divergia → DV incompativel → erro 1001

### Por que a Pre-Critica Nao Detectava

A pre-critica e um espelho estrutural: valida o formato CNAB240 e retorna o arquivo com codigo `01`/`03`. Ela NAO recalcula matematicamente o DV do campo livre. O erro 1001 so aparece no pagamento, quando o terminal bancario recalcula o campo livre.

### O Barcode e Calculado por Nos

O arquivo retorno D+1 (Segmento T) NAO contem codigo de barras. O `CaixaSitcsBarcodeService` calcula o barcode na geracao do lote usando `'14' + identificador` como NN17. Com o fix, o CNAB tambem passa a enviar `'14'` nas posicoes 41-42 — os dois ficam sincronizados.

---

## Todas as Correcoes Aplicadas

### 1. `segmentP()` — posicoes 38-42 (fix critico, erro 1001)

```php
// DEPOIS — CORRETO
str_repeat('0', 3),                                          // 38-40: Uso Exclusivo CAIXA
'14',                                                        // 41-42: Modalidade Carteira C1+C2
$this->num((string) ($item['nosso_numero'] ?? ''), 15),      // 43-57: identificador (15 chars)
```

### 2. `segmentP()` — posicoes 58-117 (bugs secundarios de layout)

| Pos     | Campo                    | Antes             | Depois            |
|---------|--------------------------|-------------------|-------------------|
| 60      | Tipo de Documento        | `1`               | `2` (Escritural)  |
| 61      | Emissao do Boleto C009   | ausente           | `2`               |
| 62      | Entrega do Boleto C010   | ausente           | `2`               |
| 63-73   | Seu Numero (Protocolo)   | 15 chars (off)    | 11 chars          |
| 74-77   | Uso Exclusivo CAIXA      | ausente           | 4 brancos         |
| 78-85   | Data de Vencimento       | deslocado         | corrigido         |
| 86-100  | Valor do Titulo          | deslocado         | corrigido         |
| 101-105 | Ag. Cobradora            | ausente           | `00000`           |
| 106     | DV Ag. Cobradora         | ausente           | `0`               |
| 107-108 | Especie de Titulo        | deslocado 7 pos   | `99`              |
| 109     | Aceite                   | `N`               | `A`               |

### 3. `segmentP()` — posicoes 118-240 (campos de mora/desconto e finalizacao)

Faltavam dois campos de 1 char que causavam deslocamento de 2 posicoes em toda a cauda:

| Pos     | Campo                    | Antes             | Depois            |
|---------|--------------------------|-------------------|-------------------|
| 118     | Cod Juros Mora (C018)    | `0` (ausente)     | `3` (Isento)      |
| 119-126 | Data Juros Mora          | pos errada        | corrigido         |
| 127-141 | Valor Juros Mora         | pos errada        | corrigido         |
| 142     | Cod Desconto 1 (C021)    | `0` (ausente)     | `0` (Sem Desc)    |
| 143-150 | Data Desconto 1          | pos errada        | corrigido         |
| 151-165 | Valor Desconto 1         | pos errada        | corrigido         |
| 196-220 | Uso da Empresa           | pos 194-218       | corrigido         |
| 221     | Cod Protesto             | pos 219           | corrigido         |
| 222-223 | Prazo Protesto           | pos 220-221       | corrigido         |
| 224     | Cod Baixa                | pos 222           | corrigido         |
| 225-227 | Prazo Baixa (3 chars)    | `45` (2 chars)    | `001` (3 chars)   |
| 228-229 | Codigo Moeda             | brancos           | `09`              |
| 230-239 | Uso Exclusivo CAIXA      | brancos           | 10 zeros          |
| 240     | Autorizacao pgt parcial  | pos errada        | `1`/`2` correto   |

### 4. `segmentY53()` — layout do pagamento divergente

| Campo           | Pos   | Antes    | Depois                         |
|-----------------|-------|----------|--------------------------------|
| Quantidades C094 | 22-23 | `99`    | `01`                           |
| Tipo Valor max C095 | 24 | ausente | `0` (fixo) ou `2` (range)    |
| Valor Maximo C096 | 25-39 | min   | max (ordem estava invertida)   |
| Tipo Valor min C095 | 40 | ausente | `0` (fixo) ou `2` (range)   |
| Valor Minimo C097 | 41-55 | max   | min (ordem estava invertida)   |
| Brancos finais  | 56-240 | 187 sp | 185 sp (2 chars dos TipoValor) |

### 5. `parseSegmentT()` — offsets do retorno D+1

O Segmento T do retorno D+1 tem layout diferente do Segmento P da remessa. Os offsets estavam usando referencias erradas:

| Campo            | Offset anterior | Offset correto | Spec (1-indexed) |
|------------------|-----------------|----------------|------------------|
| `protocol`       | 57, len 15      | **59, len 11** | pos 60-70        |
| `due_date`       | 73, len 8       | **74, len 8**  | pos 75-82        |
| `amount_original`| 81, len 15      | **82, len 15** | pos 83-97        |

`nosso_numero` (offset 37, len 20) permaneceu — lê pos 38-57 (Uso Exclusivo + Modalidade + NN), `digits()` absorve o desvio.

### 6. `build()` — contagem do batchTrailer

`count($lines) + 1` incluia o fileHeader na contagem, reportando 1 registro a mais no lote:

```php
// ANTES — off-by-1
$lines[] = $this->batchTrailer(count($lines) + 1, count($items), $total);

// DEPOIS — correto (fileHeader no count cancela o batchTrailer que sera adicionado)
$lines[] = $this->batchTrailer(count($lines), count($items), $total);
```

Para n=1 item sem Y53: `count($lines)` = 4 = BH(1) + segP(1) + segQ(1) + BT(1) correto.

### 7. `fileHeader` — campo C077

Campo "Versao Aplicativo CAIXA" (pos 199-202) era preenchido com `'SIND'`. E campo da Caixa, nao do beneficiario. Corrigido para brancos (mesclado com os 20 brancos do Reservado Empresa — pos 179-240 = 62 brancos).

### 8. `batchTrailer` e `fileTrailer` — campos Uso Exclusivo

`str_repeat('0', 8)` + `str_repeat(' ', 117)` nos trailers (campos "Uso Exclusivo FEBRABAN/CNAB") substituidos por brancos, conforme spec:
- batchTrailer pos 93-240: `str_repeat(' ', 148)`
- fileTrailer pos 30-240: `str_repeat(' ', 211)`

---

## Diferenciacao Pre-Critica vs Retorno D+1

O `CnabCaixaSitcs240ReturnService::parse()` diferencia os dois arquivos pelo **caractere do segmento** (pos 14 da linha):

| Segmento | Arquivo         | Metodo                    |
|----------|-----------------|---------------------------|
| `P`      | Pre-critica LOG | `parseSegmentPAsReturn()`  |
| `T`/`U`  | D+1 Banco Guias | `parseSegmentT()` / `parseSegmentU()` |

`parseSegmentPAsReturn()` usa offsets do layout da remessa Segmento P (corrigidos nesta fase).
`parseSegmentT()` usa offsets do layout do retorno Segmento T (tambem corrigidos nesta fase).

---

## Risco: Nosso Numero e Convenio Historico

**RISCO CONFIRMADO — Acao obrigatoria antes de homologar em producao.**

O agreement_code SITCS configurado e **herdado do SCVA** (sistema legado). O SCVA enviava guias SITCS a Caixa por anos usando esse mesmo convenio. O historico de boletos (`MOVIMENTACOES`, coluna `NOSSONUMERO`) foi excluido do escopo da migracao — portanto o SindG nao tem os nosso_numeros legados gravados localmente, mas a Caixa os tem registrados.

Os primeiros lotes de teste do SindG ja usaram nosso_numeros **1-4**. Se o SCVA usou os mesmos valores historicamente, a Caixa pode ja ter esses titulos registrados e rejeitar no D+1 com "Nosso Numero duplicado" — identico ao erro que ocorreu na homologacao Sicoob. A pre-critica NAO detecta esse conflito.

**Acao imediata:**

1. Acessar o banco de dados legado SCVA e executar:
   ```sql
   SELECT MAX(NOSSONUMERO) FROM MOVIMENTACOES WHERE TIPO = 'SITCS';
   -- ou se nao houver filtro de tipo:
   SELECT MAX(CAST(NOSSONUMERO AS UNSIGNED)) FROM MOVIMENTACOES;
   ```
2. Tomar o valor retornado (ex: `359800`) e definir `next_boleto_number` acima dele com folga:
   ```sql
   UPDATE bank_accounts
   SET next_boleto_number = 360000
   WHERE bank_code = '104' AND layout = 'caixa_sitcs_cnab240';
   ```
3. Renegociar com a Caixa a anulacao dos nosso_numeros 1-4 ja enviados, se aplicavel.

Enquanto o numero nao for ajustado, NAO gerar novos lotes SITCS em producao.

---

## Arquivos Alterados

| Arquivo | Metodo/Funcao | Tipo de mudanca |
|---------|--------------|-----------------|
| `app/Services/CnabCaixaSitcs240Service.php` | `segmentP()` | Layout pos 38-240 reescrito conforme spec |
| `app/Services/CnabCaixaSitcs240Service.php` | `segmentY53()` | C094 correto, Tipo Valor adicionado, ordem max/min corrigida |
| `app/Services/CnabCaixaSitcs240Service.php` | `build()` | batchTrailer: `count($lines)` (sem +1) |
| `app/Services/CnabCaixaSitcs240Service.php` | `fileHeader()` | C077 removido, pos 179-240 = 62 brancos |
| `app/Services/CnabCaixaSitcs240Service.php` | `batchTrailer()` | pos 93-240 = 148 brancos |
| `app/Services/CnabCaixaSitcs240Service.php` | `fileTrailer()` | pos 30-240 = 211 brancos |
| `app/Services/CnabCaixaSitcs240ReturnService.php` | `parseSegmentT()` | Offsets de protocol/due_date/amount_original corrigidos |
| `app/Services/CnabCaixaSitcs240ReturnService.php` | `parseSegmentPAsReturn()` | Offsets ajustados (feito em sessao anterior) |
| `app/Services/CnabCaixaSitcs240PreCriticaService.php` | `parse()` | Offset do protocolo ajustado (feito em sessao anterior) |
| `app/Controllers/BoletoController.php` | `applyReturnItem()` | Codigos `02`/`03` tratados antes do guard `paidAmount <= 0` |
| `views/pages/boletos.php` | `guiasTable` | Removido `data-sindg-paginated` (fix contagem de registros) |
| `views/pages/boletos.php` | `renderGuias()` | Botao imprimir adicionado na coluna de acoes das guias |
| `views/pages/boletos.php` | click handler `guiasTableBody` | Case `second-copy` adicionado |

---

## Timing do Registro na Caixa

O SITCS processa os titulos em lotes ao longo do dia. O fluxo real:

| Status portal | Significado |
|---------------|-------------|
| Entregue | Arquivo recebido pelo servidor Caixa |
| Lido | Pre-critica OK — estrutura CNAB valida |
| *(processamento interno)* | Lote executado internamente pela Caixa — titulos registrados |
| D+1 Banco de Guias disponivel | Relatorio de confirmacao (codigo `02`) |

O titulo fica disponivel para pagamento quando o **lote interno da Caixa executa** (pode ocorrer no mesmo dia em que o arquivo ficou "Lido"), nao necessariamente no proximo dia util. O D+1 e o relatorio de confirmacao (`02` = Entrada Confirmada), nao a porta de entrada do registro. Importar o D+1 e necessario para reconciliacao interna (baixa via `payment_source = bank_return`), mas o pagamento pode ja funcionar antes disso.

Sequencia pratica:
1. Enviar remessa → aguardar "Lido" (ate 15 min)
2. Tentar pagamento no mesmo dia apos processamento (pode demorar ate algumas horas apos "Lido")
3. Se ainda der erro 1001 no dia seguinte de manha: investigar barcode
4. Baixar D+1 Banco de Guias quando disponivel → importar no sistema → reconciliacao

O "Seq: 000000" no portal SITCS e o numero de sequencia da sessao EDI (atribuido pelo Conexao Caixa), nao pelo nosso CNAB. Reinicia a cada nova sessao de conexao. Nao afeta o processamento.

### Atualizacao 2026-07-07 — pre-critica ainda nao localizada

Analise dos diretorios copiados de SM-EDI/Caixa:

- A remessa `sindg_remessa_caixa_sitcs_cnab240_13_000005_20260707_221112.rem` foi enviada pelo SM-EDI em 2026-07-07 20:23:34, assunto `TCS.E1E63G.S2TCS.260707REM`, com mensagem de armazenamento no servidor.
- O log analisado nao mostrou erro de DNS nem rejeicao da Caixa nessa transmissao.
- Nao foi encontrado arquivo recebido de pre-critica/processamento em `Received`; `Headers.Idx` estava vazio no material copiado.
- Os `.RET` vistos em `SITCS/Retorno` sao identicos as remessas enviadas, portanto nao devem ser tratados como retorno real de pre-critica.
- `~visaoCNAB4204.html` mostra "Arquivo e de um servico invalido ou nao suportado" no visualizador, mas o conteudo embutido e o proprio CNAB da remessa. Esse artefato nao substitui retorno bancario.

Status atual: a geracao CNAB foi corrigida conforme layout, mas ainda falta obter da Caixa o retorno real de pre-critica/processamento. Sem esse arquivo, o SindG nao tem confirmacao bancaria de aceite/rejeicao das guias e o erro de pagamento `0009 - TITULO NAO CADASTRADO` deve ser interpretado como titulo ainda nao registrado/disponivel na base da Caixa.

---

## Como Verificar

1. Gerar nova remessa SITCS (qualquer lote com pelo menos 1 guia)
2. Inspecionar o `.rem`:
   - Pos 41-42 do Segmento P = `14`
   - Pos 118 = `3` (Cod Juros Mora)
   - Pos 142 = `0` (Cod Desconto 1)
   - Pos 228-229 = `09` (Codigo Moeda)
   - Pos 240 = `1` ou `2` (Autorizacao)
   - Cada linha = exatamente 240 bytes + CRLF
3. Enviar pelo Conexao Caixa/SM-EDI no fluxo SITCS do sindicato
4. Localizar o retorno real de pre-critica/processamento gerado pela Caixa; nao usar copia espelhada da remessa como retorno
5. Importar esse retorno no card LOG de Pre-critica quando disponivel
6. Testar pagamento apos o lote interno da Caixa processar
7. Baixar e importar D+1 Banco de Guias para reconciliacao interna
8. Confirmar ausencia dos erros `1001` e `0009` no pagamento
