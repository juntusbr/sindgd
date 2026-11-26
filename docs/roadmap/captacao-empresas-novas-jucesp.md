# Captação de empresas novas via Dados Abertos JUCESP

## Contexto
O usuário (administração do sindicato) perguntou se existe uma API para buscar/capturar empresas novas abertas por período através da JUCESP — objetivo: identificar contribuintes potenciais recém-constituídos, dentro das cidades de base ativa do sindicato, para abordagem de cadastramento.

## Investigação 2026-06-24
- A JUCESP **não tem** uma API pública aberta para buscar empresas por período de abertura. As APIs reais encontradas no catálogo "Integrador SP" (`jucesp-emp-nire`, `jucesp-registros`) fazem consulta individual por NIRE ou envio de registro — nenhuma faz busca/listagem por período (ver `consulta-fiscal-ie-nire.md` para detalhe completo da investigação de APIs).
- O caminho real é **Dados Abertos SP** (`dadosabertos.sp.gov.br/organization/jucesp`): datasets **"Registro de Empresas 2025"** e **"Registro de Empresas 2026"**, descritos como "Registro de Abertura de empresas por período, localização, tipo de atividade, tipo jurídico (natureza jurídica) e enquadramento" — só em **CSV**, sem API de consulta programática.
- Confirmado na prática pelo usuário: o CSV de março/2026 já baixado tem **mais de 46.000 linhas** — volume real, exige processamento em lote, não leitura manual.

## ⚠️ Achado crítico 2026-06-24 — o CSV é dado agregado, não tem identificação de empresa
Lido o arquivo real (`REL_2026-03_PDA-CONSTITUICAO.csv`, 46.335 linhas). Estrutura confirmada:

```
PERÍODO;NATUREZA JURÍDICA;PORTE;MUNICÍPIO;BAIRRO;OPERAÇÃO;CNAE;DESC CNAE;EMPRESAS
01/03/2026;Empresário;Microempresa;SANTA ROSA DE VITERBO;JARDIM DOM BOSCO III;CONSTITUIÇÃO;7319002;Promoção de vendas;1
```

**Não existe nenhuma coluna de identificação** (sem CNPJ, sem razão social, sem nome). A coluna `EMPRESAS` é uma **contagem agregada** — quantas empresas com aquele perfil exato (período + natureza jurídica + porte + município + bairro + operação + CNAE) tiveram aquela operação registrada. O arquivo é estatística de mercado por categoria/território, não uma lista de empresas individuais.

**Isso invalida o caso de uso original** ("identificar e abordar empresas novas específicas") a partir deste dataset — não há CNPJ ou nome pra cadastrar/abordar. O que ele permite, de fato, é responder perguntas como "quantas empresas do CNAE X abriram no bairro Y em março/2026" — útil para **dashboard de tendência/mercado**, não para prospecção nominal.

A alternativa real de identificação nominal continua sendo:
1. `cdesp-empresas` (API Integrador SP, ainda bloqueada por login/credenciamento — ver seção abaixo), **se** ela retornar dados individuais (não confirmado); ou
2. A Busca Avançada manual do Jucesp Online (processo que o sindicato já faz hoje), que mostra resultados individuais na tela, mas não é automatizável sem risco (ver seção abaixo).

## Atualização 2026-06-24 — processo manual atual do sindicato (Jucesp Online Busca Avançada)
O contato do sindicato (Éssio) informou que a busca manual hoje é feita em `jucesponline.sp.gov.br/BuscaAvancada.aspx`, filtrando por atividade (ex.: "comércio varejista"), mês e cidade.

Pesquisa confirmou que essa página **realmente tem** filtros de município, objeto social/atividade e data de abertura/dissolução — bate com o relato. Mas, tecnicamente:
- É um formulário **ASP.NET WebForms clássico** (`__doPostBack`, `__VIEWSTATE`, `__EVENTVALIDATION`), não uma URL com querystring simples — não existe um link tipo `?cidade=X&mes=Y` reutilizável.
- Automatizar essa busca exigiria simular o postback completo do formulário (capturar tokens da página e reenviar), o que é **mais frágil que uma API** — qualquer mudança no HTML/estrutura do site quebra a automação, sem aviso.
- Não foi encontrado `robots.txt` nem aviso explícito de proibição de raspagem nessa página — mas isso **não confirma que é permitido**; os termos de uso do portal (se existirem) precisam ser verificados antes de qualquer automação, já que é um portal de órgão público.

**Conclusão**: a Busca Avançada é uma alternativa real ao CSV de Dados Abertos para a busca manual pontual (e pelo visto é o que o sindicato já usa hoje), mas **não resolve o problema de automação** sem assumir o risco/fragilidade de raspagem de um formulário ASP.NET — o CSV de Dados Abertos continua sendo o caminho mais estável para qualquer automação, se a decisão for seguir adiante.

O usuário também confirmou que a Busca Avançada (e o catálogo de APIs do Integrador SP) exige **login gov.br** — bate com o que eu mesmo confirmei tentando acessar a documentação completa das APIs (ver próxima seção).

## Atualização 2026-06-24 — `cdesp-empresas`: possível busca real, mas bloqueada por login
Durante a mesma investigação apareceram duas APIs adicionais no catálogo Integrador SP:
- **`cdesp-emp-jucesp-emp-cnpj`**: consulta JUCESP usando CNPJ direto (não precisa do NIRE) — útil só para consulta individual, não resolve busca por período.
- **`cdesp-empresas`** ("CDESP-Empresas: JUCESP e CGE"): descrita como **pesquisa de empresas do Estado de SP**, combinando JUCESP + CGE. Pelo nome e pela existência de uma especificação OpenAPI (OAS 3.0) por trás, esta é a candidata mais provável a realmente suportar busca por múltiplos critérios (possivelmente período/cidade/atividade) — mas **não foi possível confirmar**: tanto a página de teste da API quanto a documentação completa exigem login na plataforma (provavelmente credencial de organização conveniada, não login pessoal gov.br comum). Confirmado de forma independente pelo usuário e por tentativa direta de acesso.

**Isso é a pendência mais importante para revisitar** se o sindicato (via seu supervisor) decidir investigar formalmente — `cdesp-empresas` pode ser uma alternativa mais robusta e estável que processar CSV manualmente, mas só dá para saber com acesso credenciado real à plataforma Integrador SP.

## Atualização 2026-06-24 — segunda fonte confirmando o mesmo padrão (Painel de Empresas, Fundação Seade)
O usuário também baixou arquivos do **Painel de Empresas da Fundação Seade** (fonte de dados abertos diferente da JUCESP, mas do mesmo ecossistema de governo de SP). Arquivos recebidos em `SCVA/`:

| Arquivo | Conteúdo |
|---|---|
| `repositorio_seade_abril.csv` (301.266 linhas) | **Estoque** de empresas ativas (não aberturas novas) por município (`cod_munibge`) × classe CNAE (`cod_classe`) × porte (`cod_porte_empresa`) × se é MEI (`opcao_mei`). Coluna `empresas_ativas` é contagem agregada. |
| `dicionario_variaveis_painel_empresas.csv` | Dicionário de dados do arquivo acima (ex.: `cod_porte`: 1=Microempresa, 3=Pequeno porte, 5=Demais). |
| `tempo_viabilidade.csv` (24.434 linhas) + `df_tempo_viabilidade.csv` | Outro indicador do Seade: tempo médio de registro/abertura de empresa em horas, por município e mês — mede burocracia, não identifica empresas. |
| `natureza_juridica.csv` | Tabela de referência: código de natureza jurídica da Receita Federal → descrição (ex.: 2046 = Sociedade Anônima Aberta). Usada para decodificar outras tabelas, não é dado de empresa em si. |

**Confirma o mesmo padrão já encontrado no CSV da JUCESP**: todos os arquivos do Seade são agregados por município/CNAE/porte (contagem ou tempo médio), sem CNPJ nem razão social. Mais uma fonte de dados abertos do governo de SP, mais a mesma limitação — reforça que **estatística de mercado agregada é o que está disponível publicamente**; identificação nominal de empresa específica, se existir, só estaria nas APIs credenciadas (`cdesp-empresas`) ainda não confirmadas.

## Problema atual
- Não existe hoje, no SindG, nenhuma rotina de leitura/processamento desse CSV (nem faria sentido criar uma para prospecção nominal, dado o achado acima).
- O CSV é **agregado** (contagem por categoria/território), não uma lista de empresas — não tem CNPJ/razão social para cadastrar ou abordar.
- Cadência de atualização do dataset dentro do ano corrente parece ser mensal (confirmado pelo usuário: o dataset de 2026 tinha janeiro, fevereiro e março disponíveis em 24/06/2026), mas não está documentada oficialmente.

## Proposta de evolução — duas linhas possíveis, ambas pendentes de decisão

### A) Dashboard de tendência de mercado (viável com o CSV agregado como está)
- Ler o CSV mensal de Dados Abertos SP, filtrar pelas cidades de base ativa do sindicato (e opcionalmente por CNAE relevante), e exibir como indicador de mercado: "X empresas do setor abriram nas suas cidades de base em [mês]", com possível detalhamento por bairro/CNAE.
- **Não gera lista de leads** — é estatística agregada, não identificação de empresas específicas. Útil para contexto/relatório, não para abordagem comercial direta.

### B) Prospecção nominal via API estadual (depende de `cdesp-empresas` ou da Busca Avançada manual)
- Só é viável se `cdesp-empresas` (API Integrador SP) retornar dados individuais (nome/CNPJ) — ainda não confirmado, bloqueado por login/credenciamento.
- Alternativa sem automação: continuar usando a Busca Avançada manual do Jucesp Online (processo atual do sindicato), sem integração com o SindG.

### C) Prospecção nominal via base completa de CNPJ da Receita Federal (self-hosted) — investigação 2026-06-24
Pesquisa mais profunda sobre por que a BrasilAPI (já usada no SindG) não oferece busca por filtro: confirmado que o endpoint de CNPJ da BrasilAPI usa o projeto open-source **`minha-receita`** (`github.com/cuducos/minha-receita`) como fonte — que por sua vez carrega o **dump público mensal da Receita Federal** (dados abertos do CNPJ, ~60 milhões de empresas do Brasil inteiro) num banco relacional (PostgreSQL). A BrasilAPI só expõe consulta individual por CNPJ sobre essa base — nunca teve busca por filtro.

**O dado completo, porém, tem identificação real** (CNPJ, razão social, CNAE, município, UF, data de abertura, situação cadastral) — diferente dos CSVs agregados da JUCESP/Seade (linhas A/B). Confirmado via dicionário de dados oficial do projeto: o campo `data_inicio_atividade` (data de abertura, formato `AAAA-MM-DD`) existe, junto com `municipio`/`codigo_municipio_ibge` e `cnae_fiscal`/`cnae_fiscal_descricao` — exatamente os filtros necessários (período + cidade + atividade). Existem múltiplos projetos open-source (`minha-receita` e variantes como `dados_publicos_cnpj_receita_federal`, `rfb-cnpj`) que já fazem o ETL completo (baixar o dump da Receita, carregar num banco) — não seria preciso escrever um parser do zero.

A API HTTP pública deles (`minhareceita.org/{cnpj}`) continua sendo só consulta individual — a busca por filtro só existe se você roda a própria instância e consulta o banco PostgreSQL resultante diretamente via SQL.

**Custo real não é o dado (é gratuito e nacional), é a infraestrutura** — números confirmados na documentação oficial do projeto:

| Item | Tamanho/requisito |
|---|---|
| Arquivos brutos da Receita Federal (download mensal) | < 10 GB |
| Banco PostgreSQL após importação (tabelas) | ~140 GB |
| Índices | ~10 GB |
| Espaço temporário de processamento | ~20 GB |
| **Total de disco recomendado** | **~170 GB** |

- Instalação suportada via imagem Docker pronta, Docker Compose, ou compilação do código-fonte (Go).
- A própria documentação do projeto recomenda Docker Compose só para desenvolvimento — produção (volume real + atualização mensal recorrente) precisaria de banco dedicado, separado da aplicação.
- Atualização mensal necessária (a Receita publica novo dump todo mês); tempo de importação não documentado oficialmente, mas com ~60 milhões de registros não é um processo rápido (provavelmente horas).

**Fluxo de atualização confirmado**: a CLI do projeto tem 3 comandos — `download` (baixa o dump do mês, grava `last_update.txt` com a data), `transform` (processa/converte os dados) e `import` (carrega no PostgreSQL). Para atualizar, repete-se o ciclo com o dump mais novo. Importante: existe uma issue aberta no próprio projeto (`cuducos/minha-receita#132`, "Automatização da atualização do banco de dados") discutindo como automatizar esse ciclo — ou seja, **não é um cron job trivial**; mesmo os mantenedores tratam a atualização mensal como algo que exige atenção operacional, não "configura e esquece".

**Custo de hospedagem em nuvem (não precisa ser máquina própria/local)**: é viável hospedar em qualquer provedor de VPS/cloud. Achado um exemplo real de produção com escopo parecido (site brasileiro de consulta CNPJ, ~70 milhões de estabelecimentos — maior que o necessário aqui): roda num **Hetzner CCX23** (4 vCPU dedicado, 16 GB RAM, 160 GB NVMe, 20 TB tráfego) por **€29,74/mês** (≈ R$ 200/mês na época da pesquisa). Bate com a estimativa de ~170 GB de disco. Ponto de atenção: o disco da base RFB **cresce ~2-3 GB/mês**, então o plano precisaria ser redimensionado com o tempo (a maioria dos provedores permite isso sem trocar de servidor). Resumo: custo recorrente moderado (não é gasto absurdo para uma operação do porte do sindicato), mas é um custo **novo e separado** do servidor/banco operacional atual do SindG — não há como simplesmente reaproveitar a infraestrutura existente sem planejamento.

**Fonte primária confirmada** (encontrada pelo usuário, validada): o dataset oficial está catalogado em `dados.gov.br/dados/conjuntos-dados/cadastro-nacional-da-pessoa-juridica---cnpj`, com os arquivos reais hospedados em `arquivos.receitafederal.gov.br/dados/cnpj/dados_abertos_cnpj/AAAA-MM/` — confirmada estrutura de pastas por ano-mês (ex.: `2025-05/`), o que **confirma a cadência mensal de publicação desta base nacional da Receita Federal** (específica da linha C — não deve ser confundida com o dataset estadual da JUCESP usado nas linhas A/B, cuja cadência de publicação continua não confirmada oficialmente). Essa é a mesma fonte primária usada por `minha-receita`, BrasilAPI e todos os demais projetos de ETL mapeados nesta investigação.

Decisão de qual linha seguir (A, B, C ou nenhuma) depende de validação do supervisor do sindicato. A linha C é a única, das três, que combina identificação real de empresa + dado gratuito/nacional + sem depender de credenciamento bloqueado — mas exige ~170 GB de disco e um banco PostgreSQL dedicado, escala de infraestrutura bem maior que o banco operacional atual do SindG, com manutenção mensal contínua.

### C-revisada) Mesma fonte, mas filtrando só as cidades de base ativa antes de armazenar — investigação 2026-06-24
Ideia do usuário que reduz drasticamente o custo da linha C: em vez de seguir o pipeline do `minha-receita` (que importa **tudo** pro Postgres, gerando os ~140 GB), usar a mesma fonte primária (`arquivos.receitafederal.gov.br`) com um processo de ETL **próprio e mais leve**:

1. Confirmado: os arquivos grandes da Receita (`Empresas`, `Estabelecimentos`, `Sócios`) vêm divididos em **10 partes arbitrárias** (não por estado/cidade) — não é possível baixar só as cidades de interesse direto da fonte. É preciso baixar as 10 partes do `Estabelecimentos` (arquivo que tem município, CNAE e data de início de atividade), mas isso ainda é só **~10 GB compactados no total** (o download bruto mensal, antes de qualquer importação).
2. Processar cada parte localmente, linha a linha, **filtrando só as linhas cujo código de município está na lista de cidades de base ativa do sindicato** (cruzamento com `cities`/tabela de municípios já existente no SindG).
3. Descartar todo o resto (não armazenar as empresas de cidades fora da base) e carregar só o subconjunto filtrado — resultado esperado de poucos MB a baixos GB, não 140 GB.

**Isso resolve a maior parte do problema de infraestrutura da linha C original**: não precisa de banco PostgreSQL dedicado de 170 GB nem de servidor separado — o subconjunto filtrado provavelmente cabe no próprio banco operacional do SindG. O download bruto de ~10 GB/mês ainda é necessário (não dá para evitar buscar todas as 10 partes), mas é processado e descartado, não armazenado por completo.

**Esta é a opção mais viável das encontradas nesta investigação** — combina identificação real de empresa (CNPJ, razão social, CNAE, data de abertura), fonte nacional gratuita, sem depender de credenciamento bloqueado (linha B), e sem o custo de infraestrutura pesado da linha C original.

### Inspeção real de arquivos — investigação 2026-06-24
O usuário baixou amostras reais do dump de junho/2026 (`arquivos.receitafederal.gov.br/.../2026-06`) para validar o formato antes de desenhar o parser. Confirmado no arquivo de referência de CNAEs (`F.K03200$Z.D60613.CNAECSV`, 1.359 linhas):
- Formato: CSV separado por `;`, campos entre aspas duplas (ex.: `"0111301";"Cultivo de arroz"`).
- **Codificação: ISO-8859-1 (Latin-1), não UTF-8** — acentos aparecem corrompidos se lidos como UTF-8 direto (ex.: "não" vira "n�o"). O parser precisa converter a codificação antes de gravar no banco do SindG (UTF-8).
- Nomenclatura de arquivo segue convenção interna da Receita (tipo `F.K03200$Z.D60613.<TIPO>CSV`), não nomes amigáveis.

Tipos de arquivo confirmados na documentação de layout da Receita, com prioridade de inspeção sugerida antes de desenhar o parser completo:

| Arquivo | Partes | Prioridade | Por quê |
|---|---|---|---|
| `Estabelecimentos` | 10 | Alta | Tem CNPJ completo, `data_inicio_atividade`, CNAE, código de município, situação cadastral, endereço — é a peça central do filtro |
| `Empresas` | 10 | Alta | Razão social, natureza jurídica, capital social, porte — não tem município/CNAE (isso fica só no Estabelecimentos) |
| `Municípios` (referência) | 1 | Alta | Traduz o código de município do Estabelecimentos pro nome real — sem ele não dá pra filtrar por cidade |
| `Naturezas Jurídicas` (referência) | 1 | Média | Já existe versão via Seade (`natureza_juridica.csv`), vale conferir se a da RFB bate |
| `Cnaes` (referência) | 1 | Confirmada | Já inspecionado — formato/encoding validados |
| `Sócios` | 10 | Baixa | Não essencial para o objetivo atual (identificar e filtrar empresas por cidade/CNAE/data) |
| `Simples/MEI` | 1 | Baixa | Não essencial para o objetivo atual |
| `Motivos` / `Qualificações` / `Países` (referência) | 1 cada | Baixa | Pequenos, baratos de conferir, mas não bloqueiam o design do parser |

### ⚠️ Achado adicional — servidor oficial é lento, existe espelho comunitário
Ao tentar baixar uma parte de `Estabelecimentos` (~72 MB), o usuário teve estimativa de **2 horas** de download e cancelou. Pesquisa confirmou que isso é um problema **conhecido e recorrente** do servidor oficial (`arquivos.receitafederal.gov.br`) — base completa passa de 85 GB, com relatos frequentes de lentidão/instabilidade, a ponto de existirem espelhos comunitários criados especificamente por causa disso:
- **Casa dos Dados** (`dados-abertos-rf-cnpj.casadosdados.com.br`) — espelho dos dados abertos da Receita servido via Cloudflare CDN, criado justamente para ser mais rápido que o servidor oficial.
- Espelhos no GitHub também existem (um deles criado porque o site oficial chegou a ter arquivos corrompidos em determinado período).

**Implicação pra Linha C-revisada**: o download mensal de ~10 GB pode não ser tão trivial quanto presumido inicialmente, se depender do servidor oficial. Vale testar o espelho Casa dos Dados antes de assumir viabilidade — se ele for consistentemente mais rápido e confiável, deveria ser a fonte de download preferida (mantendo o servidor oficial como fallback), embora seja um espelho de terceiros, não oficial — vale avaliar confiabilidade/atualização antes de depender dele em produção.

**Confirmado na prática (2026-06-24)**: o usuário testou o espelho Casa dos Dados (`dados-abertos-rf-cnpj.casadosdados.com.br/arquivos/2026-06-14/`) — download que travava em ~2h no servidor oficial **caiu para segundos** pelo espelho. Confirma que o espelho é viável e deve ser a fonte de download preferida para o desenvolvimento da Linha C-revisada.

### Layout real confirmado — arquivo `Empresas`
Inspecionado `K3241.K03200Y1.D60613.EMPRECSV` (uma das 10 partes, **4.494.860 linhas** — extrapolando, ~45 milhões de CNPJs básicos no total, consistente com a escala nacional esperada). Estrutura real (7 colunas, sem município/CNAE — confirma que isso só existe no `Estabelecimentos`):

```
"00000000";"BANCO DO BRASIL SA";"2038";"10";"120000000000,00";"05";""
```

1. CNPJ básico (8 dígitos)
2. Razão social
3. Código de natureza jurídica (ex.: `2038` = Sociedade de Economia Mista — bate com `natureza_juridica.csv` do Seade já recebido)
4. Código de qualificação do responsável
5. Capital social (formato brasileiro, vírgula decimal: `120000000000,00`)
6. Código de porte da empresa
7. Ente federativo responsável (vazio na maioria das linhas — só usado por órgãos públicos)

### Layout real confirmado — arquivo `Municípios` (referência)
Inspecionado `F.K03200$Z.D60613.MUNICCSV` — **5.572 linhas** (bate exatamente com o total de municípios do Brasil pelo IBGE), 120 KB, 2 colunas: código (4 dígitos) → nome do município (ex.: `"7097";"SAO JOSE DO RIO PRETO"`).

### Layout real confirmado — arquivo `Estabelecimentos` (peça central do filtro)
Inspecionado `K3241.K03200Y2.D60613.ESTABELE` — uma das 10 partes, **1,01 GB descompactado** (bateu com a estimativa de 1-2 GB), **4.753.435 linhas**. Estrutura real (30 colunas):

```
"41966350";"0001";"94";"1";"";"02";"20210517";"00";"";"";"20210517";"4783101";"4789001";"AVENIDA";"SYLVIO DELLA ROVERE";"650";"SALA  20";"JARDIM YOLANDA";"15061580";"SP";"7097";"17";"91449724";"";"";"";"";"SUELENMATTOS@HOTMAIL.COM.BR";"";""
```

| # | Campo | Exemplo |
|---|---|---|
| 1-3 | CNPJ básico / ordem (filial) / dígito verificador | `41966350` / `0001` / `94` |
| 4 | Matriz(1)/Filial(2) | `1` |
| 5 | Nome fantasia | (vazio) |
| 6-8 | Situação cadastral / data / motivo | `02` (ativa) / `20210517` / `00` |
| 9-10 | Cidade exterior / País | (vazios) |
| **11** | **Data de início de atividade (`AAAAMMDD`)** | **`20210517`** ← filtro de período |
| 12 | CNAE fiscal principal | `4783101` |
| 13 | CNAE fiscal secundária(s) | `4789001` |
| 14-19 | Logradouro/número/complemento/bairro/CEP | `AVENIDA SYLVIO DELLA ROVERE, 650, SALA 20, JARDIM YOLANDA, 15061580` |
| 20 | UF | `SP` |
| **21** | **Município (código, cruza com `Municípios.csv`)** | **`7097`** |
| 22-27 | DDDs/telefones/fax | ... |
| 28 | E-mail | `SUELENMATTOS@HOTMAIL.COM.BR` |
| 29-30 | Situação especial / data | (vazios) |

**Cruzamento validado**: código de município `7097` → `Municípios.csv` retorna `SAO JOSE DO RIO PRETO`; o CEP do exemplo (`15061580`) é de fato da região de Rio Preto — confirma que o join Estabelecimentos↔Municípios funciona como esperado.

Com isso, o layout completo necessário para o parser da Linha C-revisada está validado: filtrar `Estabelecimentos` por município (coluna 21, traduzido via `Municípios.csv`) e/ou CNAE (coluna 12) e/ou data de início de atividade (coluna 11), depois cruzar o CNPJ básico (coluna 1) com `Empresas` para trazer razão social/natureza jurídica/porte.

## Impacto esperado
- **Linha A**: dá visibilidade de mercado/tendência ao sindicato, mas não substitui prospecção manual.
- **Linha B** (se viável): permitiria identificar e abordar proativamente empresas recém-abertas na base territorial — mas depende de acesso a uma API ainda não confirmada.
- **Linha C**: mesmo resultado da linha B (identificação nominal, filtrável por cidade/CNAE/data de abertura), sem depender de credenciamento estadual — mas exige hospedar e manter uma base de dados própria, atualizada mensalmente.
- **Linha C-revisada (recomendada)**: mesmo resultado da linha C, mas sem o custo de infraestrutura pesado — só baixa e filtra, não armazena a base nacional completa. Provavelmente cabe no servidor/banco atual do SindG.

## Critério de aceite futuro
- Aprovação do supervisor sobre qual linha (A, B, C, C-revisada ou nenhuma) vale o investimento — **C-revisada é a recomendação desta investigação**, por entregar o mesmo resultado da linha B/C com custo de infraestrutura muito menor.
- Se linha B: verificar com a Prodesp/Integrador SP se o sindicato pode se credenciar como organização consumidora de `cdesp-empresas`, e se ela retorna dados individuais (nome/CNPJ) — sem isso, a linha B não tem como ser implementada via API.
- Se linha C: confirmar que o servidor atual do SindG (ou um novo, dedicado) tem ~170 GB de disco livres para o banco completo de CNPJ, decidir se roda em máquina separada do banco operacional, e definir rotina de atualização mensal (a Receita publica novo dump todo mês).
- Se linha C-revisada: definir quais cidades entram no filtro (lista de base ativa do sindicato), escrever o processo de download+filtro+import (não reaproveita o pipeline do `minha-receita`, que importa tudo — precisa ser escrito sob medida), e decidir se roda dentro do banco SindG existente ou numa tabela/schema separado.
- Se linha A: confirmar oficialmente a cadência de publicação do dataset antes de automatizar download.
- Definição de quais cidades/CNAEs entram no filtro padrão, em qualquer um dos casos.
