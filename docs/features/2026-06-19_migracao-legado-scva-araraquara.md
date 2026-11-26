# 2026-06-19 - Migração de Dados Legados SCVA → Tenant 13 (Araraquara)

## Objetivo
Migrar o cadastro do sindicato real (SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA, tenant 13) a partir do arquivo Access legado `SCVA.mdb` (~305MB), seguindo a Fase 20 do roadmap. Escopo: cadastro base, escritórios, contribuintes ativos, infraestrutura bancária, tipos de contribuição/CCT e textos de boleto.

## Ferramental
- `mdbtools` extraído localmente via `apt-get download` (sem root, sem instalar no sistema) em `/tmp/mdbtools_local`.
- Tabelas brutas exportadas via `mdb-export` para `storage/imports/scva/raw/*.csv`.
- `tasks/convert_scva_mdb.php` — converte os CSVs brutos para o layout esperado pelo `CsvImportController` (`--step=cidades|cct|escritorios|companies_dataset`).
- `tasks/run_csv_import.php` + `tasks/_csv_import_apply_worker.php` — roda `CsvImportController::preview()`/`apply()` via CLI simulando sessão de suporte (sem precisar de login real), com workaround para `php://input` não ser populado por STDIN em CLI SAPI.
- `tasks/seed_scva_bank_accounts.php` — cria bancos/agências/contas via `BankInfraController`.
- `tasks/scva_split_accountant_contacts.php` — desdobra `email_2`/`email_3` em contatos adicionais (`accountant_contacts`).
- `tasks/resolve_scva_cnae.php` — resolve CNAE oficial via BrasilAPI por CNPJ, com cache resumível (`storage/imports/scva/cnae_cache.json`).

## Decisões de mapeamento

### Cidades (87)
- `CIDADES` do legado não tem UF. Resolvida cruzando com o campo `UF` real de `CONTRIBUINTES`/`ESCRITORIOS` por código de cidade (63 de 87 códigos confirmados pelos próprios dados). Os 24 códigos não referenciados por nenhum contribuinte/escritório ativo entram com UF=SP por padrão — todos confirmados manualmente como municípios paulistas reais, sem risco.
- **Importante**: as 87 cidades vêm do catálogo legado completo (usado historicamente por ativos E inativos), não só dos 6.379 contribuintes ativos migrados. Conferido depois da migração: só **20 cidades** têm contribuinte ativo; **26** só tinham contribuintes inativos no legado (atuação territorial pode ter cessado); **41** nunca foram referenciadas por nenhum contribuinte, ativo ou inativo. Adicionada coluna `cities.notes` (migration `086_cities_notes.sql`, mesmo padrão de `accountants`/`companies`) e populada nas 67 cidades sem contribuinte ativo, distinguindo os dois casos, para o sindicato revisar onde ainda há atuação real — sem alterar `status` (que controla visibilidade no seletor de cadastro).

### Regimes e Portes
- Regime "Normal" criado (faltava — só existiam "Simples Nacional" e "Indefinido" no provisionamento padrão do tenant).
- Sigla de porte do legado `INDEFINIDO` mapeada para `INDEF` (não `INDEFINIDO`) para bater com o acrônimo já cadastrado.

### Bancos, agências e contas
- Confirmado com o sindicato: usam só BB, Caixa e Sicoob — bate 100% com as 5 contas do legado (`AGENCIAS`), nenhum banco descontinuado entrou.
- **Bug de schema encontrado e corrigido**: `bank_accounts` tinha `UNIQUE (tenant_id, branch_id, number, digit)`, impedindo 2 convênios de cobrança na mesma conta corrente (caso real: Caixa com convênio `000000` e `099096` na mesma agência/conta). Migration `085_bank_accounts_unique_with_agreement.sql` ampliou a chave para incluir `agreement_code`. Confirmado seguro (nenhum código do projeto depende da chave antiga; tudo usa `bank_accounts.id`).
- `boleto_registration_enabled` precisou ser corrigido manualmente para `1` nas 5 contas (não foi passado explicitamente na criação, ficou no default incorreto de `0`).

### Tipos de Contribuição + CCT (135 linhas)
- "Contribuição Patronal" (fixed_by_size, conta Sicoob id=14) e "Contribuição Sindical" (progressive, conta Caixa "Regularização" id=16) — contas escolhidas como as vigentes hoje, conforme indicação do sindicato.
- **Achado crítico de unidade**: `ALIQUOTA` do legado está em pontos percentuais (`0.8` = 0,8%), mas `contribution_rates.aliquot` no SindG é armazenado como fração (`0.008`). Conversão `/100` aplicada — sem isso, o cálculo teria cobrado 100x o valor correto.
- **Achado de campo**: `calculateFixed()` usa `add_amount` (não `min_amount`/`max_amount`) para o valor fixo por porte — confirmado lendo `CalculationService.php` antes de gerar o CSV.
- `VLR{PORTE}2` (segunda via/valor atualizado) e porte `PREFMUN` (Prefeitura Municipal, não usado mais pelo sindicato) foram pulados, por decisão do usuário.
- `fine_percent`/`monthly_interest_percent` mantidos em `0` — o legado não tem campo numérico de multa/juros (só texto livre vago); valores reais ficam para o sindicato definir depois.

### Escritórios (269) + contatos (452)
- Mapeamento ~100% direto. `accountants.city`/`uf` são texto livre (sem FK para `cities`), então não dependem do passo de cidades.
- **Bug de schema encontrado e corrigido**: `CsvImportController` usava `ibge_code`/`code` como nomes de coluna em `applyMasterData()`, mas as colunas reais são `code_ibge` (cidades) e não existe coluna `code` em `regimes`. Corrigido nas duas constantes/chamadas — afeta qualquer tenant que tente importar cidades/regimes via CSV, não só esta migração.
- Checagem de duplicidade (não feita inicialmente, adicionada a pedido do usuário): 0 duplicados por nome/endereço; 1 duplicado por e-mail (códigos legado 126/138, nomes diferentes) — ambos mantidos como registros distintos, com nota de flag em `notes` para revisão do sindicato.
- `email_2`/`email_3` (139 e 47 registros) confirmados migrados corretamente para `accountants.email_2/email_3`, e adicionalmente desdobrados em `accountant_contacts` próprios (184 contatos extras, sem nome — fiel ao legado, que não associa nome a esses e-mails). O contato primário (1 por escritório, com nome do responsável) é criado automaticamente pelo importador; "ZZ- ESCRITA PROPRIA" (código 1, registro fictício do legado sem nenhum dado de contato) corretamente não tem contato algum.

### Contribuintes (~6.379 ativos)
- Escopo restrito a `ATIVO=S`: dos 23.122 contribuintes do legado, 16.743 inativos ficam fora desta migração (bate com o sistema de certificados, que importa 6.362).
- 45 CNPJs duplicados entre os ativos (90 linhas): mantém o registro com `CADASTRADO` mais recente com o CNPJ real; o(s) mais antigo(s) recebe(m) CNPJ placeholder sintético (`99` + código legado) + nota explícita em `notes` — nenhuma linha é descartada.
- 4 registros com CNPJ zerado (empresas novas, 2025/2026, aguardando CNPJ real da Receita): mesmo tratamento de placeholder + nota "CNPJ pendente".
- CNAE resolvido via BrasilAPI por CNPJ real (não pelo texto livre `ATIVIDADE` do legado, que é só 99,6% um prefixo truncado "471" não confiável para uso fiscal) — pré-requisito antes de gerar o CSV final, por decisão do usuário.
- `CK1`-`CK5` (5 flags binárias) — fonte primária encontrada em `docs/ref/Auditoria 0.1 sind Admin.md` (Sindical/Assistencial/Confederativa e Associativa/Reversão Patronal), mas sem tabela de valores no legado para 3 desses tipos. Decisão **adiada**, não bloqueia o restante.
- `CNAE` (coluna separada de `ATIVIDADE`), `LOTECANCELAMENTO`: sem destino, descartados (ver acima).

### Textos de boleto
- `PARAMETROS` (registro único institucional) mapeado para `tenant_boleto_settings` (configuração geral) e `contribution_type_boleto_settings` (por tipo). Referência cruzada com o tenant 9 (Teste de Homologação), onde o usuário já tinha validado visualmente o `header_note` institucional contra o legado.
- `fine_percent`/`monthly_interest_percent` mantidos fiéis ao legado (0%, sem percentual definido) — o texto "2%/1%" encontrado no tenant 9 não vinha do banco legado, então não foi reaproveitado aqui.
- Telefone/site/e-mail do tenant 13 (estavam em branco desde a criação) completados a partir de `PARAMETROS.FONE/SITE/EMAIL`.

### Vínculos de contribuição (12.755)
- `CKASSISTENCIAL`/`CKSINDICAL = S` migrados para `company_contribution_types` via tipo `vinculos_contribuicao` (9 lotes de até 1.500 linhas — limite `MAX_ROWS` do `CsvImportController`). Resultado: 6.377 vínculos de Contribuição Patronal + 6.378 de Contribuição Sindical, batendo com a quase totalidade dos 6.379 contribuintes ativos.

### Tabelas adicionais do `.mdb` avaliadas a pedido do usuário (revisão tardia)
- **`MOVIMENTACOES`** (359.800 linhas) — histórico completo de boletos/pagamentos do legado (`CONTRIBUINTE`, `EXERCICIO`, `VENCIMENTO`, `PAGAMENTO`, `VALOR`, `BAIXADO`, `NOSSONUMERO`). Confirmado fora de escopo desta migração (consistente com a decisão já registrada em `docs/roadmap/migracao-dados-legados.md`); **avaliação de uma migração futura de histórico de boletos fica para depois**, com o cadastro atual já estabilizado.
- **`XENDERECO`** (18.617 linhas) — investigado e identificado como snapshot antigo/obsoleto de `CONTRIBUINTES` (mesmos nomes, endereços iguais ou anteriores, sem contribuinte novo). Não migrado — `CONTRIBUINTES` já é a fonte atual e completa.
- **`ETIQUETA`** (2 modelos) — migrado para `mailing_label_templates` ("Modelo Padrão (legado)" e "Modelo Contribuição (legado)"), mas **sem as dimensões físicas exatas**: os campos do legado (`MS`, `ML`, `DV`, `DH`, `TF`, `AE`, `LE`, `EL`, `LP`) usam abreviações e unidades não documentadas em lugar nenhum do projeto ou do legado. Os 2 modelos entraram com as dimensões padrão A4 do SindG; o sindicato precisa revisar/ajustar as medidas reais antes de imprimir etiquetas físicas.
- **`GR_USUARIOS`** (1 linha) — não é tabela de negócio, é uma credencial de e-mail/SMTP do sistema antigo, com senha em texto puro no banco legado. **Senha não migrada por segurança.** Servidor/porta/usuário registrados como rascunho desabilitado (`enabled=0`) em `tenant_smtp_settings`, com nota explicando que o sindicato precisa inserir a senha real e ativar manualmente.
- `LOTECNAB` (2.037 linhas, lotes de remessa CNAB históricos) e as tabelas `SIS_*`/`GR_USUARIOS` restantes (script/sessão/log internos do software legado) não têm dado de negócio do sindicato — confirmadas fora de escopo, sem necessidade de revisão futura.

## Revisão pós-entrega (a pedido do usuário)

### Multa/juros — investigação aprofundada em `MOVIMENTACOES`
Reanalisado com amostra maior, separado por `CLASSE` e restrito a exercícios recentes (≥2018):
- **Contribuição Patronal (CLASSE 1)**: padrão limpo e consistente — multa fixa de **2,00%** entre 0 e 89 dias de atraso (não escala por mês; após ~90 dias cai para 0%, indicando perdão/baixa manual). Sem componente de juros mensal detectável. **Aplicado**: `fine_percent=2`, `monthly_interest_percent=0` no tenant 13.
- **Contribuição Sindical (CLASSE 2)**: 96% dos pagamentos em atraso têm 0% de juros; os poucos com taxa alta e variável (16-27%) não seguem padrão percentual — batem com o texto do próprio legado (`OBS_SINDICAL`: atraso exige nova guia recalculada, não multa simples). **Mantido em 0%/0%**, já correto.

### Tag "importado de sistema legado" — filtro estruturado
Adicionada coluna `is_legacy_import` (migration `087_legacy_import_flag.sql`) em `companies`, `accountants` e `cities`, com filtro na UI das 3 telas (Contribuintes, Escritórios, Cidades) e badge "legado" na listagem. Reutilizável para futuras migrações de outros tenants — não é específico desta migração. Todos os registros desta migração (6.379 companies, 269 accountants, 87 cities) foram marcados. Estendido também para `activities` (migration `088_activities_legacy_import.sql`, com `notes`), com o mesmo filtro na aba CNAEs.

### Preparação antecipada de CNAE para os 16.743 contribuintes inativos
A pedido do usuário, a resolução de CNAE via BrasilAPI foi adiantada para os inativos, **antes** de qualquer decisão de migrá-los de fato — só para já ter os CNAEs corretos como master data quando essa migração futura acontecer.
- 15.788 dos 16.743 inativos têm CNPJ válido; 15.365 CNPJs distintos não estavam no cache dos ativos.
- **Bug real encontrado e corrigido no script** (`tasks/resolve_scva_cnae.php`): respostas HTTP 429 (rate limit da BrasilAPI) estavam sendo cacheadas como falha permanente, perdendo o CNPJ para sempre sem nova tentativa. Corrigido para usar fila com retry (até 5 tentativas, com pausa de 5s em cada 429) e só cachear resultado definitivo (sucesso ou 404 real). 123 CNPJs afetados pelo bug foram limpos do cache e re-resolvidos com sucesso na nova execução.
- Resultado: 13.501 resolvidos com sucesso, 2 não encontrados na Receita, 0 falhas após a correção.
- **334 CNAEs novos** (não usados por nenhum contribuinte ativo já migrado) foram criados em `activities`, marcados `is_legacy_import=1` com nota explicando que só existem por causa de contribuintes inativos ainda não migrados — para não confundir o sindicato sobre CNAEs "sem uso" na base ativa atual.
- Resultado final em `activities` (tenant 13): 618 registros (284 de ativos + 334 de inativos), todos com `is_legacy_import=1`.

### Checagem de duplicidade de CNPJ nos inativos (análise, sem ação no banco)
A pedido do usuário, repetida a mesma checagem de duplicidade já feita nos ativos, agora sobre os 16.743 inativos (15.788 com CNPJ válido). Achados, **registrados aqui apenas como análise** — nada foi importado ou alterado, já que os inativos continuam fora de escopo desta migração:
- **273 CNPJs duplicados só entre inativos** (554 linhas) — mesmo padrão já visto nos ativos (empresa reaberta/renomeada ao longo dos anos, todas as ocorrências hoje inativas).
- **142 CNPJs que aparecem simultaneamente em um contribuinte ATIVO já migrado e em 1+ registro INATIVO do legado** — ou seja, 142 dos 6.379 contribuintes ativos já importados têm um "rascunho"/registro anterior cancelado no legado, com o mesmo CNPJ.
  - Em **91 casos**, o registro ativo é o mais recente (`CADASTRADO`) — a regra "mais recente vence", já usada nos ativos, resolveria certo se algum dia importarmos os inativos.
  - Em **51 casos**, existe um registro **inativo mais recente que o próprio ativo** — ou seja, a regra simples de "mais recente vence" escolheria errado nesses casos. Provável explicação: um recadastro logo após o ativo original, cancelado rapidamente (erro, duplicidade, teste), enquanto o registro ativo "antigo" continua sendo o de fato vigente. **Atenção para quando os inativos forem migrados**: esses 51 casos precisam de revisão manual, não só da regra automática.
  - Os 142 contribuintes ativos envolvidos **não precisam de nenhuma correção agora** — já estão corretos no SindG; o ponto de atenção é só para a futura migração dos inativos, para não criar registros duplicados/conflitantes para esses mesmos CNPJs.
  - **Similaridade real**: os registros duplicados não são idênticos, só compartilham o CNPJ. Nome exato bate em só 8% dos casos nos dois grupos (273 só-inativos / 142 overlap); CEP/endereço bate em 55% dos só-inativos e 36% do overlap — confirma o mesmo padrão de "empresa renomeada/reestruturada" já visto nos 45 duplicados de ativos, não duplicidade literal de linha.
  - **Flag aplicada nos 142 contribuintes ativos** (a pedido do usuário, para não inativar acidentalmente): `quality_flags` recebeu o código `legacy_inactive_duplicate` e `notes` recebeu um aviso citando o(s) código(s)/nome(s) legado(s) do registro inativo correspondente. Nos 51 casos de risco (inativo mais recente que o ativo), o texto é mais enfático ("não inativar sem confirmar"). Já visível na tela de Detalhes do contribuinte (campo Observações) sem precisar de UI nova — decisão de ação fica a cargo do sindicato.

### Senha de SMTP
Localizada em `GR_USUARIOS.SENHAEMAIL` (campo distinto de `SENHA`, que é login do sistema legado, não do e-mail) e entregue ao usuário fora deste documento por ser dado sensível — não armazenada em texto puro em nenhum artefato deste repositório.

## Migração dos 16.743 contribuintes inativos (mesma sessão, escopo ampliado a pedido do usuário)

Depois de validar a base de ativos, o usuário decidiu migrar também o histórico de inativos, para o sindicato não perder a massa cadastral construída ao longo de ~25 anos. Pontos críticos resolvidos:

### Proteção da base de ativos (requisito inegociável do usuário)
O importador do SindG casa contribuinte existente **pelo CNPJ exato**. Se um registro inativo do legado entrasse com o **CNPJ real** de um contribuinte que já está ativo, o importador trataria como "update" e poderia inativar acidentalmente o cadastro já migrado. Por isso, **nenhum registro inativo gerado usa o CNPJ real quando esse CNPJ já pertence a um ativo já migrado** — nesses casos (142 ocorrências) o inativo recebe CNPJ placeholder sintético, entrando como linha nova e separada. Validado depois da importação: `companies.status=1` continua em exatamente 6.379 (zero alteração), e os 142 ativos mantêm seus `quality_flags`/`notes` de antes intocados.

### Validade jurídica da regra de unicidade (dúvida do usuário)
Esclarecido: um CNPJ identifica uma raiz+ordem (matriz/filial) com **uma única razão social/endereço vigentes por vez** na Receita Federal — não é válido ter duas identidades simultâneas reais para o mesmo CNPJ. As duplicidades observadas são, quase certamente, um vício operacional do software legado (criar um `CODIGO` novo em vez de editar o registro quando a empresa mudava de nome/endereço), não uma falha do nosso modelo. A política de unicidade do SindG (`UNIQUE (tenant_id, cnpj)`) está correta; a estratégia de "mais recente vence + flag para revisão manual" é a forma adequada de lidar com o histórico.

### Checagem de duplicidade nos inativos (mesmo rigor aplicado nos ativos)
- **Confirmado**: nenhum CNPJ de "ausência" (zerado: `00000000000000`) contaminou a contagem de duplicados — os 737 inativos com CNPJ zerado/vazio já estavam numa categoria separada (ausência real de CNPJ), nunca agrupados como "duplicidade".
- **273 CNPJs duplicados só entre inativos** (554 linhas). Checado: só **2 grupos são 100% idênticos** em todos os campos relevantes (nome, endereço, contato, NIRE, capital, etc.) — esses tiveram a linha redundante **descartada silenciosamente** (decisão do usuário: duplicata 100% igual não precisa de flag, só descartar). Os outros 271 seguiram a mesma regra dos ativos: mais recente com CNPJ real, mais antigo(s) com placeholder + nota (distinguindo mesmo endereço = provável reabertura/reestruturação, vs. endereço diferente = possível erro de digitação a revisar).
- **142 CNPJs em overlap ativo+inativo** — tratados com a proteção acima (sempre placeholder no inativo). Adicionalmente, os **142 contribuintes ativos correspondentes** receberam `quality_flags += "legacy_inactive_duplicate"` e nota em `notes` (já visível na tela de Detalhes → Observações), com texto mais enfático ("não inativar sem confirmar") nos **51 casos onde o registro inativo é cronologicamente mais recente que o ativo** — situação em que a regra automática de "mais recente vence" teria escolhido errado, exigindo revisão humana.

### Resultado da importação de inativos
- `companies_inactive_final.json`: 16.741 registros (16.743 inativos − 2 descartados por duplicidade 100% idêntica).
  - 15.583 com CNPJ real; 1.158 com CNPJ placeholder (142 overlap-com-ativo + ~279 duplicados-só-inativos-divergentes + 737 zerados/ausentes).
- Importados em 12 lotes de até 1.500 linhas (limite `MAX_ROWS` do `CsvImportController`) — `contribuintes_inactive_part1..12.csv`, todos com `Status=0`.
- Vínculos de contribuição dos inativos: 33.478 linhas (16.740 Patronal + 16.738 Sindical), importados em 23 lotes.
- **Validação pós-importação**: 0 rejeições em todos os lotes; `companies.status=1` permanece em 6.379 (idêntico a antes); total de `companies` no tenant 13 = 23.120 (6.379 ativos + 16.741 inativos); total de vínculos = 46.233 (12.755 de ativos + 33.478 de inativos).
- CNAE dos inativos já estava pré-resolvido (etapa anterior desta mesma sessão) — não precisou rodar a API de novo durante esta importação.
- **Cobertura final de CNAE nos inativos**: 15.363 de 16.741 (91,8%) com `main_activity_id`. Investigada a lacuna de 1.378: 1.158 são CNPJ placeholder (sem CNPJ real, esperado sem CNAE); dos 220 com CNPJ real sem CNAE, 218 têm dígito verificador inválido — a BrasilAPI rejeita com HTTP 400 antes de consultar a Receita (confirmado via teste direto), são os mesmos 218 já identificados como "CNPJ presente mas inválido" na checagem original, nunca enviados à API por não passarem na validação de checksum — e 2 são CNPJ válido mas não encontrado na Receita (baixado/inexistente). Sem solução automática possível para os 218; ficam sem CNAE, fiel ao dado de origem.
- **Flag adicional nos 218** (a pedido do usuário): `quality_flags += "legacy_cnpj_invalid_no_cnae"` e nota específica em `notes` explicando o motivo exato (dígito verificador inválido, BrasilAPI rejeita com HTTP 400, corrigir manualmente se o CNPJ correto for conhecido). Complementa o `document_pending_review` genérico que já existia (do saneamento padrão de CNPJ do importador), deixando o motivo do CNAE faltante explícito na tela de Detalhes do contribuinte.

## REPIS — ativação na base atual e análise do histórico legado

A pedido do usuário: a tabela `CONTRIBUINTES` do legado **não tem nenhum campo de elegibilidade a REPIS** (confirmado pelos 35 cabeçalhos da tabela — nenhum campo "REPIS"). Por isso, `status_repis` tinha sido deixado em 0 para todos na importação original (campo "não inferido do legado").

- **Ativado `status_repis=1` nos 6.379 contribuintes ativos** do tenant 13 (decisão do usuário: REPIS só faz sentido para quem ainda é contribuinte ativo). Os 16.741 inativos permanecem com `status_repis=0`.
- **Nova regra de sistema** (`app/Controllers/CompanyController.php::toggleStatus()`): ao inativar um contribuinte (status→0), `status_repis` é zerado automaticamente na mesma query (`CASE WHEN :status2 = 0 THEN 0 ELSE status_repis END`). Reativar o contribuinte não restaura `status_repis` automaticamente (precisa ser ligado de novo manualmente) — decisão deliberada, evita reabilitar REPIS sem revisão humana.
- **Tabela `CERTIFICADO` do legado (8.150 registros) — análise, sem migração**: é um log de pedidos de certificado, não uma tabela de elegibilidade. `SITUACAO` mostra que 94% (`7.680`) ficaram **"Indefinido"** (pedido aberto, nunca decidido) e só **18** chegaram a "Emitido" (certificado de fato emitido); o restante (`452`) foram indeferidos (Ambiental/Empresarial/Patronal). `DTEXPEDICAO` é a data da decisão (emissão ou indeferimento), preenchida em só 5,8% das linhas. Só 2.296 dos 23.140 contribuintes (10%) têm algum pedido no histórico. Decisão do usuário: **não migrar** (SindG já calcula REPIS dinamicamente via `ComplianceService`, e a tabela é majoritariamente "morta"); os 18 "Emitido" reais ficam registrados aqui, sem estrutura nova no banco:

| Contribuinte legado | CNPJ | Exercício | Emitido em |
|---|---|---|---|
| 13781 — RUTE BAFILE SOCCAL & CIA LTDA | 67.705.442/0001-04 | 2024 | 12/06/2024 |
| 20175 — 100% RACOES PET SHOP EIRELI | 34.442.187/0001-03 | 2024 | 12/06/2024 |
| 20229 — BL COMERCIAL EIRELLI | 34.803.066/0001-31 | 2024 | 12/06/2024 |
| 2535 — GIRLENE BERGAMO CARDOSO | 03.420.099/0001-79 | 2024 | 12/06/2024 |
| 1809 — DOMINGAS ZAMBUZI DOMINGOS E CIA LTDA | 54.988.860/0001-04 | 2024 | 12/06/2024 |
| 19403 — HASHTAG COMERCIAL LTDA | 27.923.657/0001-87 | 2024 | 12/06/2024 |
| 21151 — REV COMERCIO DE UTILIDADES DOMESTICA E VESTUARIO L | 42.383.674/0001-62 | 2024 | 12/06/2024 |
| 844 — BATATA COM EQUIP SOM ACESS P/ VEICULOS LTDA ME | 00.643.960/0001-70 | 2024 | 12/06/2024 |
| 18945 — HPC PRESENTES & ACESSORIOS LTDA EPP | 25.225.124/0001-04 | 2024 | 12/06/2024 |
| 20807 — XL COMERCIAL LTDA | 40.398.954/0001-19 | 2024 | 12/06/2024 |
| 8480 — ELIO LIO DOS SANTOS LTDA | 03.649.665/0001-19 | 2024 | 12/06/2024 |
| 21452 — LUIZ ANTONIO MORALES ELETRICA | 47.129.137/0001-04 | 2024 | 22/10/2024 |
| 22024 — FFNX LTDA | 53.272.674/0001-01 | 2024 | 09/02/2024 |
| 20484 — NTA COMERCIO VAREJISTA DE DOCES LTDA | 37.643.495/0001-87 | 2024 | 16/08/2024 |
| 10609 — GAROTA FASHION COMERCIO DE SEMI JOIAS LTDA ME | 08.878.339/0001-05 | 2024 e 2023 | 22/05/2024 |
| 10535 — GONCALVES AYRES TESTES E ANALISES LTDA EPP | 07.435.386/0001-03 | 2025 | 04/11/2025 |
| 21268 — HOSPITAL DAS CADEIRAS LTDA | 23.265.818/0001-31 | 2025 | 04/11/2025 |

## MOVIMENTACOES — histórico de boletos (359.800 linhas, mesma sessão)

Última tabela do `.mdb` pendente. Cada linha é um boleto histórico (`CLASSE`=1 Patronal/2 Sindical, `CONTRIBUINTE`, `EXERCICIO`, `VALOR`, `VENCIMENTO`, `BAIXADO`, `TOTAL`, `JUROS`, `NOSSONUMERO` etc.), cobrindo 22.525 dos 23.122 contribuintes (ativos+inativos), de 1999 a 2026.

### Achados que orientaram o recorte
- `BAIXADO`: `N` (não baixado) 282.325 (78%), `S` (pago) 61.076 (17%), `C` (cancelado) 16.399 (4,5%).
- Nos boletos `N`, o campo `TOTAL` (valor de fato recebido) fica praticamente zerado mesmo somando milhões em `VALOR` — confirma que `BAIXADO=N` não significa "dívida real confirmada", é só "nunca reconciliado no sistema" (pode já ter sido pago por fora, substituído por outro boleto, etc.). Já nos pagos (`S`), `TOTAL` é confiável e bate com `VALOR`.
- Quebra temporal do bucket `N`: até 2018, é majoritariamente lixo (valor zerado, baixa% de contribuintes hoje ativos). De 2019 a 2026, é dinheiro real (R$ 33,6 milhões) com concentração crescente em contribuintes **ativos hoje** (35% em 2019 → 96% em 2026).

### Decisão final (usuário)
- **Migrar**: pagos (`S`) e cancelados (`C`) de **todos** os contribuintes (ativos+inativos) — estado financeiro definitivo, baixo risco. Não baixados (`N`) **só de contribuintes ativos hoje** — mesmo sem confirmação de que é dívida real, "se não for, cabe ao tenant corrigir, o dado veio dele" (mesma filosofia de flag aplicada à migração toda).
- **Fora do escopo**: não baixados (`N`) de contribuintes **inativos** (189.666 linhas, 52,7% do total) — maioria é lixo histórico de empresas que já encerraram, sem ninguém para revisar/corrigir no dia a dia.

### Mapeamento para `boletos`
- `company_id`: via `companies.external_code` (= `CONTRIBUINTE` do legado). 2 órfãos detectados e resolvidos: códigos `13404`→`11322` e `18712`→`18711` eram duplicatas 100% idênticas já descartadas na criação do dataset de inativos — remapeados para o código que sobreviveu, em vez de perder os boletos.
- `contribution_type_id`/`bank_account_id`: via `CLASSE` (1→Patronal id 14, 2→Sindical id 15), usando o `bank_account_id` já configurado em cada tipo.
- `protocol`: `LEGADO-{CODIGO}` — único por tenant, rastreável até a linha de origem no `.mdb`.
- `contribution_rate_id`: deixado `NULL` em todos (sem tabela de valor histórica confiável para linkar; índice único `uq_boletos_generation_guard` permite múltiplos `NULL` sem colisão).
- Pagos: `status=paid`, `amount_paid`/`total_due_amount`=`TOTAL` (ou `VALOR` se `TOTAL` zerado), `paid_at`=`PAGAMENTO`, `payment_source=bank_return`.
- Cancelados: `status=cancelled`, sem valores de pagamento.
- Abertos (só ativos): `status=open`, `payment_notes` com aviso explícito: *"ATENÇÃO (migração legado SCVA): boleto nº X nunca foi baixado no sistema legado. Pode já ter sido pago por fora — confirmar com o contribuinte antes de cobrar."*
- `created_at`/`due_date`: preservados de `EMISSAO`/`VENCIMENTO` do legado (não a data da migração).

### Resultado
170.134 boletos migrados (0 órfãos, 0 rejeições): 61.076 pagos (R$ 15,76 milhões), 16.399 cancelados (R$ 2,09 milhões), 92.659 abertos de ativos (R$ 23,64 milhões, com aviso de revisão em todos). Script: `tasks/migrate_scva_movimentacoes.php --apply` (~48s, transação em lotes de 5.000).

### Complemento decidido com o sindicato: abertos de inativos a partir de 2019
O sindicato foi consultado especificamente sobre os 189.666 boletos abertos de contribuintes inativos deixados de fora (ver troca de mensagens da sessão). Resposta deles trouxe contexto real: no sistema antigo, boleto/guia não tinha valor até a contabilidade preencher manualmente — explica por que praticamente tudo pré-2019 tem `VALOR=0` (achado já confirmado tecnicamente antes da consulta). Confirmaram também que a geração de cobrança no sistema antigo **só busca empresas ativas** (mesmo comportamento que adotamos). Pediram manter o período 2001-2019 só como backup do banco antigo (fora do sistema novo) e migrar **2019 em diante**.

- Script `tasks/migrate_scva_movimentacoes_inactive_2019.php --apply`: complementa o anterior, migrando especificamente `BAIXADO=N` de contribuintes inativos com `EXERCICIO >= 2019` (o que ficou de fora antes). Mesma lógica de resolução de empresa/remapeamento de duplicatas do script principal.
- Resultado: **29.101 boletos inseridos** (R$ 9,97 milhões em valor de face), 0 órfãos. Mesmo aviso de revisão em `payment_notes` que os abertos de ativos, citando que o histórico anterior a 2019 ficou só no backup.
- **Total final em `boletos` (tenant 13): 199.235** — 61.076 pagos + 16.399 cancelados + 121.760 abertos (92.659 de ativos + 29.101 de inativos 2019+). 0 protocolos duplicados.
- Os 160.565 abertos de inativos **anteriores a 2019** permanecem fora do sistema novo, preservados apenas no backup do `.mdb` original (`SCVA/SCVA.mdb`) e no `MOVIMENTACOES.csv` exportado em `storage/imports/scva/raw/`.

Com isso, **todas as 26 tabelas do `.mdb` foram avaliadas e tratadas** (migradas, analisadas-e-descartadas, ou analisadas-e-documentadas sem migração).

## Bug real no dashboard encontrado e corrigido (afeta todos os tenants, não específico desta migração)

A pergunta do usuário ("o dashboard considera só quem era ativo na época, ou só quem é ativo hoje?") expôs um bug real em `app/Controllers/DashboardController.php::activeContributorsDrilldown()` (gráfico de "crescimento de base"):

- **Antes**: filtrava `status = 1 AND registered_at no período` — ou seja, contava só quem está ativo **hoje** e foi cadastrado naquele bucket. Um contribuinte cadastrado em 2019 mas cancelado depois nunca aparecia em nenhum período, nem no de 2019, quando de fato fazia parte da base. Resultado: todo período histórico mostraria praticamente o mesmo número (os ativos de hoje), mascarando crescimento/queda reais.
- **Depois**: ponto-no-tempo real — `COALESCE(registered_at, DATE(created_at)) <= fim_do_bucket AND (cancelled_at IS NULL OR cancelled_at > fim_do_bucket)`. Cada bucket reflete quem estava de fato ativo ao final daquele período, independente do status atual.
- Validado com os dados reais do tenant 13 (agora com histórico de 25 anos via a migração de inativos): a série passou de "6.379 fixo em todo ano" para uma curva real (6.291 em 2005 → pico de 7.932 em 2015 → 5.558 em 2023 → 6.380 em 2026, batendo com os ativos atuais).
- O outro gráfico mencionado pelo usuário ("continuaram pagando/pararam/retornaram", `payingContributorsDrilldown`) já estava correto — não depende de `companies.status`, consulta `boletos.paid_at` direto, então funciona certo independente do contribuinte estar ativo ou inativo hoje.

### Lacuna de dados descoberta durante o teste da correção
Ao validar a correção com dados reais, `cancelled_at` estava `NULL` em **todos** os 16.741 contribuintes inativos migrados — o template de CSV `contribuintes_completo` usado na migração não tem coluna de data de cancelamento, então esse campo nunca foi preenchido (apesar do legado ter `CANCELADO` 100% preenchido com data válida para os inativos). Sem isso, a correção do dashboard não teria efeito prático (todo mundo pareceria "nunca ter saído" da base). Corrigido via backfill direto (`UPDATE companies SET cancelled_at ...` casando por `external_code`): **16.740 de 16.741 atualizados** (1 com data inválida no legado, 2 não encontrados — são as duplicatas 100% idênticas já descartadas, `13404`/`18712`).

Aproveitado o mesmo backfill para `cancellation_reason` (campo `MOTIVO` do legado, texto livre, 91% preenchido, ex.: "BAIXADA", "ENCERROU", "CANCELADA", "INAPTA"): **15.290 atualizados**.

### Limitação conhecida: card "Boletos Emitidos" subestimado em anos antigos
O usuário questionou se deixar de fora os 189.666 boletos "não baixados" de contribuintes inativos afetaria as estatísticas. Verificação:
- `total_arrecadado` e `contribuintes_pagantes` (`DashboardController::paidBoletoWhere()`) exigem `status IN ('paid','partial')` — **zero impacto**, já que tudo excluído tinha `BAIXADO=N` (nunca pago) e nunca apareceria nesses cards de qualquer forma. Os boletos pagos/cancelados de inativos já estão 100% migrados (27.388 pagos de inativos, dentro dos 61.076 totais).
- `boletos_emitidos` (`DashboardController::countBoletosEmitidos()`) conta todo boleto não-cancelado por `created_at`, sem olhar pagamento — **esse sim subestima** anos históricos (2001-2019: ~8.000 a 13.000 boletos/ano excluídos, pico de 13.191 em 2017; cai para poucos milhares a partir de 2022).
- **Decisão**: não reimportar esse lote. Importar como `status=open` para corrigir essa contagem reintroduziria o problema original (190 mil "boletos abertos" fantasmas — 71% com valor zerado — poluindo toda tela operacional de boletos abertos/vencidos do sistema, não só esse card). O preço de corrigir uma contagem histórica seria pior que o problema. Pendência registrada para validação com o sindicato (ver pergunta formulada na sessão).

### Segundo bug relacionado: card "Contribuintes Ativos" não respeitava o período
O usuário notou que o card numérico do dashboard (`empresas_ativas`) não mudava ao trocar período/ano. Causa: `countActiveCompanies()` nunca recebia `$period` — era um `SELECT COUNT(*) WHERE status = 1` fixo, sempre "hoje", independente do filtro selecionado (único uso, em `stats()`). Corrigido para usar a mesma regra ponto-no-tempo do `activeContributorsDrilldown()`, avaliada no fim do período selecionado — agora o card bate exatamente com o último ponto do gráfico de crescimento (validado: 6.291 em 2005, 7.932 em 2015, 5.558 em 2023, 6.380 em 2026).

## UI/UX: regressão no padrão de tabela em companies.php (corrigida)

O usuário identificou que a adição do filtro/badge de origem legada em `companies.php` quebrou o padrão visual de tabela/paginação/ordenação usado no resto do sistema (`public/assets/js/table_pager.js` / `SindGTablePager`). Investigação confirmou: além do filtro, a tela tinha sido convertida para paginação no servidor com botões/contagem manuais, abandonando o helper — perdendo a ordenação por coluna e o visual padrão Tabler. `escritorios.php` e `master_data.php` não tinham essa regressão (helper preservado corretamente).

**Causa provável**: a migração desta sessão multiplicou os contribuintes de 6.379 para 23.120 — paginação 100% client-side (carregar todas as linhas no navegador) ficaria pesada nesse volume.

**Decisão do usuário**: manter um único helper para todas as telas, sem duplicar lógica de paginação. Solução: estendido `table_pager.js` com um modo `serverSide` opcional (mesmo componente visual — `.sindg-table-pager`, paginação Tabler, cabeçalhos ordenáveis — mas os dados vêm de um callback em vez de ler `<tr>` já no DOM):
- `init(table, {serverSide: true, onPageChange, onSortChange})` — `onPageChange(state)` e `onSortChange(state, th)` são chamados em vez da paginação/ordenação local.
- Nova API `pager.setServerData({page, per_page, total, total_pages})` — a página chama isso após receber a resposta da API, e o helper recalcula botões/contagem sem tocar no DOM da tabela (que já foi re-renderizado pela própria página).
- 100% retrocompatível: páginas que não passam `config.serverSide` continuam exatamente como antes (`escritorios.php`, `master_data.php`, etc., não tocadas).
- `companies.php` reescrita para usar o modo servidor: removida a paginação manual (botões/seletor de página customizados), `<th>` ganharam `data-sort-key`, `CompanyController::list()` ganhou suporte a `order_by`/`order_dir` com allowlist de colunas (`razao_social`, `cnpj`, `city_name`, `main_activity_code`, `status` — protegido contra SQL injection via mapa fixo, qualquer valor fora da lista cai no fallback `companies.id`).
- A tabela **não** usa o atributo `data-sindg-paginated` (que dispara auto-init no `DOMContentLoaded`) — é inicializada manualmente após o primeiro carregamento, para evitar que o auto-init configure a tabela em modo client-side antes do código da página aplicar a config de servidor.

**Bug adicional encontrado durante o teste**: os 16.741 contribuintes inativos estavam com `is_legacy_import = 0` (nunca foram marcados, apesar de vir 100% da migração) — o filtro "Origem" estava mostrando-os incorretamente como "Cadastrado no SindG". Corrigido via `UPDATE companies SET is_legacy_import=1 WHERE tenant_id=13 AND status=0`. Validado: `legacy_import=1` agora retorna 23.120 (100% dos contribuintes do tenant), `legacy_import=0` retorna 0.

### Flags visuais de CNPJ na tabela (pedido do usuário)
As flags de qualidade de CNPJ existiam só como texto livre em `notes` + `quality_flags` genéricos (`document_pending_review`, `legacy_inactive_duplicate`, `legacy_cnpj_invalid_no_cnae`), sem distinção visual na tela. O usuário pediu choque visual explícito por categoria para o operador corrigir.
- Classificados (via leitura do texto de `notes` já escrito durante a migração) em 3 categorias padronizadas, gravadas como novos códigos em `quality_flags` (mantendo os antigos, só adicionando): `cnpj_duplicate` (603 — inclui os 461 placeholders duplicados + os 142 ativos com par inativo do mesmo CNPJ), `cnpj_invalid_digit` (218 — dígito verificador inválido), `cnpj_missing` (736 — CNPJ ausente/zerado).
- UI em `companies.php`: badge vermelho (`bg-danger-lt`) ao lado do CNPJ na tabela, com tooltip Bootstrap no padrão já usado no sistema (`data-bs-toggle="tooltip"` + `initTooltips()`), texto explícito por categoria ("CNPJ duplicado: ...", "CNPJ com dígito verificador inválido: ...", "CNPJ ausente: ...").
- Validado via chamada direta à API: cada uma das 3 categorias retorna o `quality_flags` esperado no JSON.
- **Filtro por flag** adicionado: select "Flag de CNPJ" (Todos/Duplicado/Dígito inválido/Ausente) em `companies.php`. Backend usa `JSON_CONTAINS(companies.quality_flags, JSON_QUOTE(:quality_flag))` com allowlist (`cnpj_duplicate`, `cnpj_invalid_digit`, `cnpj_missing`) — valor fora da lista é ignorado, sem erro. Validado: 603/218/736 por categoria, vazio retorna 23.120, payload malicioso (`"; DROP TABLE..."`) cai no fallback seguro.

### Como saber qual registro manteve o CNPJ real, e como a flag é removida (dúvida do usuário)
- **Rastreabilidade já existia em `notes`**, só não estava visível sem abrir Detalhes. Melhorado: o tooltip do badge agora mostra o trecho específico da nota daquele registro (ex.: "duplicado do código legado 19818 (OVOS ALVORADA LTDA ME), que manteve o cadastro com o CNPJ real"), em vez de um texto genérico. Implementado via `findFlagNote()` em `companies.php`, que separa `notes` por linha (lidando com os dois formatos existentes: linha única do `CsvCompanyImportService::legacyNotes()` e blocos com `\n\n` dos scripts de flag posteriores) e retorna a linha que contém a palavra-chave da categoria.
- **Remoção da flag**: confirmado, via teste real (com rollback manual ao estado original, nada alterado de fato) que `CompanyController::update()` já zera `quality_flags` para `[]` em qualquer salvamento bem-sucedido (`databaseCompanyData()` sempre reinicia o array). Como o formulário de edição exige CNPJ com dígito verificador válido (`Cnpj::validate()`) para salvar, a flag só desaparece quando o operador efetivamente corrige o CNPJ (ou, no caso de `legacy_inactive_duplicate`/registro já com CNPJ válido, ao salvar como confirmação de revisão). Não existe nem é necessário um botão separado de "remover flag" — corrigir e salvar já resolve.

### Agrupamento de duplicados (coluna estrutural, não texto) + busca de CNPJ na Receita
O usuário identificou ruído de manutenção em depender de texto livre (`notes`) para saber qual registro manteve o CNPJ real. Solução estrutural, não um parser:
- **Migration 089** (`089_companies_cnpj_duplicate_group.sql`): nova coluna `companies.cnpj_duplicate_group VARCHAR(14) NULL` + índice `(tenant_id, cnpj_duplicate_group)`.
- **Backfill único** (script ad-hoc, não recorrente): extraiu via regex o "CNPJ real" das 461 notas de placeholders duplicados (100% das notas tinham o padrão, confirmado antes de implementar) e propagou o mesmo valor para o registro sobrevivente correspondente (461/461 encontrados, 0 órfãos) — e para os 142 ativos com `legacy_inactive_duplicate` (grupo = o próprio CNPJ). Resultado: 912 contribuintes com `cnpj_duplicate_group` preenchido, em 451 grupos distintos. Validado com amostra real: grupos de 2 a 4 membros, sobrevivente identificável por `cnpj === cnpj_duplicate_group`.
- **Backend**: quando `quality_flag=cnpj_duplicate`, `CompanyController::list()` muda de filtro por flag para `cnpj_duplicate_group IS NOT NULL` (inclui o sobrevivente mesmo sem flag), força ordenação por grupo (ignora `order_by` do usuário) com o sobrevivente sempre primeiro, e retorna tudo numa página só (912 linhas, sem paginação real necessária nesse volume).
- **Frontend**: `companies.php` injeta uma linha de cabeçalho de grupo (mesmo padrão visual `cct-group-row` já usado em CCT) sempre que `cnpj_duplicate_group` muda entre linhas consecutivas — sem nenhum parsing de texto em tempo de execução, só comparação de campo.
- **Busca de CNPJ na Receita**: `public/assets/js/cnpj_lookup.js` (já usado para autocompletar o formulário de novo contribuinte) ganhou uma função `lookup(cnpj)` reutilizável, somente leitura, sem vincular a formulário. Campo + botão "Buscar CNPJ" ao lado dos filtros, abre modal com os dados oficiais (razão social, situação cadastral, endereço, CNAE) — útil para decidir qual CNPJ é o correto antes de corrigir um registro duplicado/inválido.

### Bug encontrado pelo usuário ao testar o agrupamento: filtro de Status escondia a outra ponta do grupo
O usuário notou grupos aparecendo com só 1 linha. Causa: o filtro de Status (padrão "Ativos") continuava aplicado mesmo no modo agrupado, escondendo o lado inativo do par. Corrigido em `CompanyController::list()`: quando `quality_flag=cnpj_duplicate`, o filtro de status é ignorado de propósito (mostra ativos e inativos juntos, já que o objetivo é comparar). Validado: com `status=1` na query, total continua 912 (igual sem filtro), e o primeiro grupo passou a trazer as 2 linhas. UI: o select de Status fica desabilitado (com tooltip explicando) enquanto o filtro "Duplicado" estiver ativo, pra não sugerir um controle que não tem efeito.

**Pergunta relacionada do usuário**: por que o CNPJ real às vezes fica no contribuinte inativado? Investigado e confirmado nos dados: isso só acontece quando **todo o grupo de duplicados é de contribuintes inativos** (265 dos 451 grupos — duplicidade entre empresas que já saíram do sindicato, sem nenhum ativo envolvido). Conferido nos 140 grupos que misturam ativo+inativo: em **100% deles, sem exceção, o ativo é quem ficou com o CNPJ real** — a proteção contra alterar/sobrescrever cadastro ativo (already validada na migração de inativos) está intacta. Não é um bug.

## Filtro de "Tipo de pendência" em REPIS

Pedido do usuário: mais um filtro em "Consulta de solicitações" pra localizar contribuintes por tipo específico de pendência REPIS.

- `ComplianceService::evaluateRepis()` tem 12 códigos de pendência possíveis (`company_not_found`, `company_inactive`, `certificate_blocked`, `missing_city_id`, `missing_main_activity_id`, `missing_regime_id`, `missing_company_size_id`, `missing_capital_social`, `repis_sizes_not_configured`, `company_size_not_allowed`, `required_contributions_not_configured`, `required_boleto_not_paid`).
- `RepisController::list()` ganhou o parâmetro `pending_code` com allowlist dos 12 códigos, usando `JSON_SEARCH(pending_items, 'one', :pending_code, NULL, '$[*].code') IS NOT NULL` (testado isoladamente em SQL antes de aplicar — `pending_items` é um array JSON, `JSON_SEARCH` com esse path acha o código em qualquer posição do array).
- UI: select "Tipo de pendência" na grade de filtros (`.repis-filter-grid`, ajustada de 3 para 4 colunas), com os 12 rótulos em português. Mais de 8 opções, então já entra automaticamente no modo busca do `SindGSearchableSelect` (`autoEnhanceAll()`), sem precisar de `.enhance()` manual.
- Validado com dados reais (já existiam 6.379 `repis_authorizations` persistidos no tenant 13, de um "Validar exercício" anterior): `required_boleto_not_paid`=5.743, `missing_capital_social`=60, `missing_main_activity_id`=49, `required_contributions_not_configured`=3, `company_inactive`=0 — todos batendo exato com a contagem real via PHP. Payload malicioso (`"; DROP TABLE...`) cai no fallback seguro (allowlist ignora, sem erro).

## Configuração REPIS: portes elegíveis (estava vazio, bloqueando todo mundo)

Usuário removeu `is_required_for_certificate` da Contribuição Sindical (era facultativa no legado) e deixou só Contribuição Patronal como obrigatória pra certificado. Mas `repis_allowed_company_sizes` estava **vazio** pro tenant 13 — todo contribuinte ativo ficava bloqueado com "Nenhum porte elegível foi configurado para REPIS", mascarando qualquer pendência real.

**Investigação no SCVA, dois sinais conflitantes**:
- Histórico real de certificados emitidos (`CERTIFICADO`, 8.150 pedidos, só 18 efetivamente emitidos): só **EPP (12) e ME (6)** — nunca MEI/DEMAIS/INDEFINIDO. Mas é amostra pequena demais pra ser conclusiva (94% dos pedidos nunca foram resolvidos).
- Quem de fato paga Contribuição Patronal (tabela de valores + contribuintes ativos reais): **4 portes** — ME (4.786), EPP (1.144), DEMAIS (256), MEI (193). INDEF não tem contribuinte ativo nenhum (é só um porte "indefinido" residual do legado).

**Decisão do usuário**: liberar os 4 portes que pagam Patronal (ME, EPP, MEI, DEMAIS) — não restringir pelos 18 emitidos, amostra pouco representativa.

- Aplicado via `RepisController::settingsSave()` (mesmo endpoint da tela, não SQL direto — preserva validação e audit log).
- Validado: `repis_allowed_company_sizes` agora tem os 4 portes; **6.379 de 6.379 ativos** cobertos (nenhum contribuinte ativo usa o porte INDEF).
- Confirmado com teste real de `validateBatch()` (transação + rollback, nada persistido): antes da configuração, **0 aptos / 6.379 inaptos**, todos bloqueados por "porte não configurado". Depois: **625 aptos / 5.754 inaptos**, com pendência real e específica (ex.: "Contribuição obrigatória Contribuição Patronal sem boleto pago no exercício 2026") — o bloqueio artificial desapareceu, sobrou só a regra de negócio genuína.

## Performance real: tela de REPIS carregando 23.120 linhas de uma vez (11 MB)

Pergunta do usuário: a tela `/app/repis/` está no padrão que evita carregamento lento? Resposta: não estava. `RepisController::list()` não tinha `LIMIT`, nem filtro de `status`/`deleted_at` — carregava **todos os 23.120 contribuintes do tenant 13** (ativos+inativos) de uma vez, em modo client-side (`data-sindg-paginated`). Medido antes da correção: 23.120 linhas, **11 MB de JSON**, 394 ms só de backend (sem contar rede + render de 23 mil `<tr>` no navegador).

Usuário confirmou que REPIS não faz sentido para inativos — gatilho pra corrigir os dois pontos:
- **`RepisController::list()`**: convertido pra paginação no servidor (mesmo padrão de `companies.php`/`escritorios.php`), com filtro fixo `companies.status = 1 AND companies.deleted_at IS NULL` (sem opção de "Todos" — REPIS é só pra quem está ativo hoje). Filtros que antes eram client-side (`busca`, `status` de validação REPIS, `porte`) foram traduzidos pra SQL: `eligible`/`ineligible` → `repis_authorizations.status`; `not_validated` → `repis_authorizations.id IS NULL`; `override` → `manual_override = 1`; `pending` → `JSON_LENGTH(pending_items) > 0`.
- **Resumo (cards Total/Aptos/Inaptos/etc.)**: antes computado no JS a partir de todas as linhas carregadas; agora vem de uma query de agregação separada (`SUM(CASE WHEN...)`), sempre sobre todos os ativos do exercício (não só a página atual nem os filtros de busca/porte/status — senão os cards mudariam ao paginar, o que não faz sentido pra um resumo).
- **`RepisController::tenantCompanyIds()`** (usada por "Validar exercício" em lote): também ganhou `AND status = 1` — antes processava os 23.120, agora só os 6.379 ativos, evitando avaliação desnecessária da regra REPIS em inativos.
- Resultado medido: **24 KB de JSON, 91 ms**, total=6.379 (só ativos) — confirmado com chamada real.
- Bug evitado durante a implementação: reusar o mesmo placeholder nomeado (`:search`) duas vezes na mesma query quebra com `PDO::ATTR_EMULATE_PREPARES=false` (driver nativo MySQL) — mesmo problema já visto antes nesta sessão; corrigido usando `:search`/`:search2`.

### Helper de loading para ações longas (pedido do usuário)
`RepisController::validateBatch()` é síncrono — um loop avaliando empresa por empresa numa única requisição HTTP. Medido com teste real (transação + rollback, nada persistido): **12 segundos para os 6.379 ativos**. Não é um problema arquitetural urgente (não chega a minutos), mas precisa de feedback visual claro enquanto roda.

- Criado `public/assets/js/button_loading.js` (`window.SindGButtonLoading`, carregado globalmente em `views/layouts/main.php`) — centraliza o padrão `classList.add/remove('btn-loading')` + `disabled` já usado ad-hoc em `companies.php`/`escritorios.php`/`master_data.php`/`cct.php`/`shz_tenants.php`. API: `start(button)`/`stop(button)`/`wrap(button, action)` — `wrap` liga o loading, roda a promise, desliga no `finally`, sem precisar de try/finally manual em cada handler.
- Aplicado nos dois botões de validação REPIS: "Validar exercício" (lote) e "Validar" (por linha, na tabela).
- Não retrofitado nos outros 6 arquivos que já usam o padrão manual (fora do escopo deste pedido) — só registrado aqui como oportunidade futura de consolidação.

## Polimento do Cadastro de Base (Cidades e CNAEs) + bug real nos botões de status

### Filtro de Origem trocado por "tem contribuintes ativos" (Cidades e CNAEs)
Pedido do usuário: o filtro "Origem" (legado/cadastrado no SindG) saiu das abas Cidades e Atividades (CNAEs), substituído por um filtro de "Com/Sem contribuintes ativos" — mais útil operacionalmente que saber a origem do cadastro.
- `MasterDataRepository::listCities()`: adicionado `active_companies_count` por subquery (`companies.city_id`, `status=1`, `deleted_at IS NULL`). Validado: 20 cidades com ativos, 67 sem, de 87 totais.
- `MasterDataRepository::listActivities()`: mesma lógica, somando `companies.main_activity_id` + `company_activities` (CNAE secundário). Validado: 284 CNAEs com ativos, 334 sem, de 618 totais — bate exatamente com os 284 derivados de ativos + 334 exclusivos de inativos já conhecidos da migração.
- UI: select "Com contribuintes ativos"/"Sem contribuintes ativos"/"Todas" nas duas abas; contagem exibida como subtexto sob o nome da cidade/CNAE na tabela.

### Bug real encontrado pelo usuário: botões "Alterar status" e "Inativar" duplicados
O usuário notou os dois botões de ação em Cidades e perguntou a diferença — investigação confirmou que, quando o registro está ativo, os dois fazem **exatamente o mesmo UPDATE SQL** (`SET status = 0`): `MasterDataRepository::setStatus()` e `::delete()` eram idênticos nesse caminho. O tratamento de violação de FK em `destroy()` (`catch (PDOException...)`) era código morto — um `UPDATE` de coluna `status` nunca dispara violação de FK. A única diferença real: `destroy()` grava `auditLog`, `toggleStatus()` não gravava.

Afeta 9 entidades que usam o helper genérico `actionsBtns()`: cidades, atividades, regimes, portes, bancos, agências, contas, tipos de contribuição (mesmo padrão também em `ContributionRulesController`, que já tinha o `auditLog` correto). Exceção: **feriados (`HolidayController`) não tem conceito de status** — o "Inativar" lá é um `DELETE FROM holidays` real, único mecanismo de remoção, sem redundância com nada (mantido, só corrigido o rótulo de "Inativar" para "Excluir", que estava enganoso).

- **Correção**: removido o botão "Inativar" de `actionsBtns()` (9 entidades) e do template específico de Tipos de Contribuição — mantido só "Alternar status" (cobre os dois sentidos, ativar e inativar).
- **`MasterDataController::toggleStatus()`** ganhou o `auditLog('STATUS_CHANGE', ...)` que faltava, buscando o status anterior via `find()` antes do update. Validado com teste real (revertido depois): toggle de uma cidade gravou `audit_logs` com `old_values={"status":1}`/`new_values={"status":0}` corretamente.
- Modal de confirmação `#deleteModal` (agora exclusivo de feriados) teve o texto corrigido de "inativar" para "excluir", refletindo o que de fato acontece.

## Polimento da tela de Escritórios: filtro de status + flag de risco de comunicação

Pedido do usuário, motivado por uma pergunta real: se um escritório fica inativo mas ainda tem contribuintes ativos vinculados, isso afeta o envio de mala direta/e-mail pra esses contribuintes?

**Investigação da resposta**: depende do canal.
- **Mala direta**: **correção** — a investigação inicial olhou só o fluxo legado de exportação CSV/etiqueta (`MailingController::export()`/`labels()`), que de fato usa só `companies.email_1`. Mas existe um segundo fluxo, mais novo, de campanhas de e-mail (`MailingCampaignService` + `tenant_mailing_settings.email_recipient`), que **também** suporta `email_recipient='accountant'` — mesmo padrão dos boletos. Nesse modo, busca o e-mail do escritório (geral ou de contatos) sem checar `accountants.status`; só cai no fallback pro contribuinte se o escritório **não tiver e-mail nenhum cadastrado** (`MailingCampaignService::resolveMailingEmailTargets()`, linha ~238-257) — se tiver e-mail só desatualizado (escritório inativo, mas e-mail antigo ainda no cadastro), o sistema usa esse e-mail morto mesmo assim, sem fallback. Mesmo risco dos boletos, em outro lugar do código.
- **E-mail de boleto**: risco real, mas só se a política do tenant (`tenant_boleto_email_settings.email_recipient`) estiver configurada como `'accountant'` (em vez de `'company'`). Nesse caso, `BoletoEmailRepository`/`BoletoEmailRecipientService` buscam o e-mail do escritório **sem checar `accountants.status`** — um contribuinte ativo vinculado a um escritório inativo continua tendo seus boletos enviados pro contato do escritório, mesmo que esse escritório tenha encerrado/parado de atender.
- **SMTP**: configurado só por tenant (`tenant_smtp_settings`), sem relação com escritório — sem risco aí.

**Implementado em `views/pages/escritorios.php`**:
- Filtro de Status (Ativos — padrão, Inativos, Todos), client-side, mesmo padrão dos demais filtros da tela (a API já trazia `contribuintes_ativos` por escritório, sem filtro de status até então).
- Badge de alerta ("contribuintes ativos vinculados", `bg-orange-lt`) ao lado do badge de status, exibido só quando `status=0 AND contribuintes_ativos>0`, com tooltip explicando o risco específico (e-mail de boleto pro escritório, se essa for a política configurada).
- Validado com dados reais: **4 escritórios** no tenant 13 se encaixam nesse caso (18, 3, 2 e 1 contribuintes ativos respectivamente) — confirma que a flag é genuinamente necessária, não só teórica.
- **Filtro de Flags** adicionado (select com a opção "Inativo com contribuintes ativos"), mesmo conceito do filtro de `quality_flag` em `companies.php`. Quando uma flag está selecionada, o filtro de Status fica desabilitado (a flag já implica o status) — mesmo padrão usado lá. Validado: 4/4 batendo com a consulta direta ao banco.

## Revisão/reatribuição de contribuintes de escritório inativo + correção do risco de e-mail (afeta todos os tenants)

Resolvendo o risco de comunicação identificado acima — não só avisar, mas dar ferramenta de correção e parar o comportamento automaticamente arriscado.

### Correção: e-mail de escritório inativo nunca é mais usado
Gateado por `accountants.status` no ponto onde os e-mails do escritório são montados, fazendo o fallback pro contribuinte (já existente nos dois serviços) também disparar quando o escritório está inativo — sem reescrever a lógica de fallback.
- `BoletoEmailRepository::batchCandidates()`: adicionado `accountants.status AS accountant_status` ao SELECT.
- `BoletoEmailRecipientService::accountantEmails()`: retorna `[]` se `accountant_status !== 1`, acionando o fallback existente em `recipients()`. `skipReason()` ajustado pra mencionar "escritório inativo" como motivo.
- `MailingRecipientRepository::recipientRows()`: mesmo `accountants.status AS accountant_status` no SELECT.
- `MailingCampaignService::accountantEmails()`: mesmo gate, acionando o fallback existente em `resolveMailingEmailTargets()`. `missingEmailReason()` ajustado.
- Validado: com `accountant_status=1` simulado, ambos os serviços usam o e-mail do escritório (comportamento inalterado); com `accountant_status=0`, ambos caem no fallback pro contribuinte automaticamente. Confirmado também com dado real (um dos 4 escritórios identificados): `accountant_status=0` chega corretamente nas duas queries.

### Revisão/reatribuição em massa (fluxo de 3 passos desenhado com o usuário)
1. Botão "Revisar N contribuinte(s) ativo(s) vinculado(s)" (laranja, só aparece quando a flag de risco está presente) abre um modal listando os contribuintes ativos vinculados ao escritório inativo.
2. Cada linha tem um link "Editar" (abre `/app/contribuintes?edit_company_id={id}` em nova aba, mantendo o modal aberto) — o sindicato corrige individualmente quem já sabe que mudou de contador.
3. Botão "Reatribuir restantes" move em massa, pra um escritório de destino escolhido num `<select>` (não fixo no código — lista os escritórios ativos do próprio tenant, já carregados em memória pela tela).

**Backend novo** (`app/Controllers/EscritorioController.php`):
- `GET /api/escritorios/active-companies?id={accountantId}` (`activeCompanies()`, só leitura) — lista contribuintes `status=1 AND deleted_at IS NULL` vinculados.
- `POST /api/escritorios/reassign-companies?id={sourceId}` (`reassignCompanies()`, exige `TENANT_ESCRITORIOS_MANAGE`) — `UPDATE companies SET id_contador=:destino WHERE id_contador=:origem AND status=1 AND deleted_at IS NULL` (update único, sem loop, `rowCount()` pra contagem). Valida: destino obrigatório, destino ≠ origem, destino ativo e do mesmo tenant (reaproveitando `fetchOne()` do próprio controller). `auditLog` agregado (`REASSIGN_COMPANIES`, entidade `accountants`), seguindo o mesmo padrão de `ContributionRulesController::typesApplyToCompanies`.
- Rotas seguem a convenção de query string (`?id=`) já usada por todas as outras rotas de `/api/escritorios` neste controller — **não** path params `{id}` (achado durante a implementação: rotas "exact" do `Router` são chamadas sem nenhum argumento, então a closure precisa ser `fn(): mixed => ...->metodo([])`, não `fn(array $params)`).
- **Bug real em produção, encontrado pelo usuário** (404 em `https://sindgd.shz.com.br/api/escritorios/active-companies/`): registrar a rota só em `public/index.php` não basta — o vhost `sindgd.shz.com.br` está com `AllowOverride None`, então o `.htaccess` (e seu `RewriteRule . index.php`) nunca roda pra um caminho que não existe fisicamente. Toda rota nova precisa também de um diretório físico em `public/api/...` com um `index.php` mínimo (`require dirname(__DIR__, N) . '/index.php';`), igual ao padrão já usado por `public/api/escritorios/status/`. Corrigido criando `public/api/escritorios/active-companies/index.php` e `public/api/escritorios/reassign-companies/index.php`. Validado via `curl` direto no domínio: as duas rotas passaram de 404 (Apache cru) para 401 (não autenticado — confirma que chegou no front controller).
- **Ajustes de padrão visual, pedidos pelo usuário**: a tabela de contribuintes dentro do modal de revisão estava sem o helper de paginação (`SindGTablePager`) — corrigido adicionando `data-sindg-paginated` na tabela (`#reviewCompaniesTable`), suficiente porque o helper já roda em modo client-side com `MutationObserver`, sem precisar de nenhuma chamada manual extra. O `<select>` de escritório de destino também estava fora do padrão (select nativo sem busca, diferente do resto do sistema) — corrigido com `window.SindGSearchableSelect.enhance()` (mesmo componente usado em `arrecadacao.php`/`boletos.php` pros filtros de escritório/contribuinte), chamado a cada vez que o modal abre, depois de popular as opções.

**Validado com teste real** (dentro de transação, `ROLLBACK` no final — nada persistiu):
- `activeCompanies` no escritório com 18 ativos vinculados (id 240): retornou `count=18`, batendo com a métrica já existente.
- `reassignCompanies` pro escritório "ZZ- ESCRITA PROPRIA" (id 21, ativo): `affected=18`; confirmado depois — origem caiu de 18 para 0 contribuintes ativos, destino subiu de 3.150 para 3.168.
- 3 casos negativos, todos retornando 422 como esperado: destino = origem; destino inativo; destino de outro tenant.
- Confirmado, em chamada separada após o rollback, que os números reais (18 na origem, 3.150 no destino) voltaram exatamente ao estado original — nada do teste persistiu.

## Soft delete em `companies` (pedido do usuário, afeta todos os tenants)

Perguntado se excluir uma duplicata removia a flag, e se o sistema tinha soft delete. Resposta: **não tinha** — `CompanyController::destroy()` fazia `DELETE FROM companies` físico, contrariando a própria regra documentada no schema ("registros com histórico financeiro devem usar soft delete"). Pior: como contribuintes duplicados já têm boletos migrados (ex.: 52 num caso testado), a exclusão física na prática **falharia** com erro de integridade (FK) na maioria dos casos.

- **Migration 090** (`090_companies_soft_delete.sql`): nova coluna `companies.deleted_at TIMESTAMP NULL` + índice `(tenant_id, deleted_at)`.
- **`destroy()` reescrito**: `UPDATE companies SET deleted_at = NOW()` em vez de `DELETE`. Audit log passou de `DELETE` para `SOFT_DELETE`.
- **Limpeza automática de flag/grupo ao excluir** (`cleanupDuplicateGroupAfterRemoval()`): ao excluir um membro de um grupo de CNPJ duplicado, recalcula quantos membros **não deletados** restam no grupo; se sobra 1 (ou 0), limpa `cnpj_duplicate_group` e remove as flags `cnpj_duplicate`/`legacy_inactive_duplicate` do remanescente — evita flag/grupo órfão sobrando no contribuinte que ficou. Validado com teste real (revertido depois, nada alterado de fato): grupo de 2 virou grupo de 0 após excluir 1, sobrevivente ficou limpo (`quality_flags=[]`, `cnpj_duplicate_group=NULL`).
- **`fetchOne()` (usado por `update()`/`toggleStatus()`/`destroy()`) e `list()` agora filtram `deleted_at IS NULL`** — um contribuinte excluído passa a responder "não encontrado" em qualquer tentativa de editar/reativar/excluir de novo, e desaparece da listagem. Validado.
- **`withinCompanyLimit()`** (limite de contribuintes do tenant) também ignora deletados. **`nextExternalCode()`** propositalmente **não** ignora deletados — o próximo código não deve colidir com o de um excluído, que ainda é referenciado em auditoria/histórico.
- **Limitação conhecida, não resolvida**: existe `UNIQUE (tenant_id, cnpj)` em `companies`. Como o soft delete mantém a linha (e o CNPJ) na tabela, um CNPJ de um contribuinte excluído continua "ocupado" — bloquearia a criação de um novo contribuinte com esse mesmo CNPJ. Na prática isso não afeta o fluxo de limpeza de duplicados (o placeholder excluído tem CNPJ sintético, nunca o real), mas é uma limitação a considerar se um dia for preciso excluir um contribuinte real para reaproveitar o CNPJ.

### Escopo NÃO coberto nesta rodada (decisão pendente com o usuário)
Mapeamento (via agente de exploração) encontrou **18 arquivos** com queries diretas em `companies` além do `CompanyController`. Pontos que hoje **não filtram nada** por status/exclusão e que portanto também vão precisar de `deleted_at IS NULL` quando o usuário confirmar prioridade: `ArrecadacaoController` (dashboard de arrecadação completo, nenhum endpoint filtra), `RepisController::list()`/`tenantCompanyIds()` (gatekeeping REPIS avaliaria contribuinte excluído), `EscritorioController` (subquery "total_contribuintes" e `portfolio()`/`linkedCompaniesCount()` — pode bloquear exclusão de escritório indevidamente), `ComplianceService::company()`, `CalculationService` (cálculo de contribuição), `BoletoLookupRepository`, `BoletoListRepository`, `BoletoEmailRepository::batchCandidates` (enviaria e-mail de cobrança pra contribuinte excluído), `CertificateIntegrationController` (API pública pra certificadora — feed incremental e lookup de duplicidade por CNPJ/external_code). Também identificados riscos de negócio em `CsvCompanyImportService`/`CsvContributionImportService` (reimportação por CNPJ pode encontrar e tentar atualizar um contribuinte excluído). Decisão de como tratar cada categoria fica para quando o usuário priorizar essa frente.

### Melhorias adicionais pedidas pelo usuário (mesma sessão)
- **Filtro de Status em `companies.php`**: select "Ativos" (padrão, `status=1`) / "Inativos" (`status=0`) / "Todos" (sem filtro) — necessário porque, com os 16.741 inativos agora na mesma tabela, a tela passou a misturar os dois por padrão. `CompanyController::list()` ganhou o parâmetro `status`. Validado: `status=1` → 6.379, `status=0` → 16.741, `status=''` → 23.120.
- **Paginação duplicada no topo da tabela**: melhoria no próprio helper `table_pager.js` (não específica desta tela) — `init()` agora cria dois containers de controle (`sindg-table-pager-top` antes da tabela, o de sempre depois), sincronizados (mesmo "Mostrar X registros", mesma contagem, mesmos botões de página). Aplica-se automaticamente a toda tabela que já usa o helper (inclusive `escritorios.php`, `master_data.php`, etc.), sem precisar alterar nada nessas telas.

### Revisão de carregamento de tabelas — CCT e Boletos
Mesmo padrão de risco já corrigido em REPIS/companies/escritórios/master_data: tabela carregada inteira no navegador, sem paginação no servidor, fica inviável com o volume real pós-migração (199.235 boletos no tenant 13).

- **CCT (`contribution_rates`)**: verificado, **sem risco** — só 135 linhas no total para o tenant. Carregamento client-side mantido como está.
- **Lista principal de boletos (`/api/boletos/`)**: já tinha paginação no servidor (`page`/`per_page`, `LIMIT/OFFSET`), só não usava o helper visual `SindGTablePager` (tinha rodapé manual com botões "Anterior"/"Próxima"). Convertido para o padrão visual padrão (`serverSide: true`), sem mudança de comportamento no backend.
- **Diagnóstico de geração de boletos** (`generationDiagnostics`, até 6.376 linhas por tipo de contribuição/exercício): o cálculo (`CalculationService::calculate()`) precisa rodar para **todos** os contribuintes mesmo, pois o resumo (associados/gerados/pendentes/valor total) é agregado sobre o total — só a **lista de linhas exibidas** foi paginada (`array_slice` depois do loop completo). Resultado real: JSON caiu de ~2,7 MB (6.376 linhas) para 21 KB (50 linhas), tempo de processamento (0,43s) inalterado pois o cálculo ainda roda por completo.
- **Elegíveis para remessa CNAB** (`remittances/eligible`): até 2.040-2.719 boletos por conta bancária. Os métodos privados que montam essa lista (`eligibleRemittanceBoletos()`) são **compartilhados com o fluxo real de geração de remessa** (que roda com `FOR UPDATE` sobre os boletos selecionados) — por isso a paginação foi implementada como parâmetros opcionais `$limit`/`$offset` (default `0` = sem teto), aplicados **apenas** na chamada da tela de listagem; a chamada da geração real continua sem nenhum limite, validado via teste direto (reflection, sem persistir nada): sem `$limit` retornou os 2.040 esperados, com `$limit=50` retornou 50.
- **Elegíveis para instrução/cancelamento CNAB** (`instructions/eligible`): mesmo padrão aplicado por consistência (`eligibleApiCancellationBoletos()`/`eligibleInstructionBoletos()`), embora hoje retorne **0 linhas** para o tenant 13 — essas consultas exigem que o boleto já tenha sido incluído numa remessa (`INNER JOIN cnab_remittance_items`) ou registrado via API bancária, e nenhuma remessa foi gerada ainda neste tenant. Como a seleção de boletos para cancelamento usa checkbox por linha (não um "selecionar tudo"), ao existir mais de uma página o usuário recebe um aviso de que a geração de instrução considera só os boletos marcados na página atual.
- **Tabelas de histórico/itens de lote** (remessas geradas, instruções geradas, retornos importados, itens de uma remessa/retorno específico, lotes de e-mail): **não convertidas** — são listas por **arquivo/lote gerado**, não por boleto individual, e hoje estão todas zeradas (nenhuma remessa/instrução/retorno processado ainda neste tenant). Crescem na ordem de dezenas por ano, não milhares; client-side seguro indefinidamente.

## União cuidadosa das duplicatas

Correção de análise em **2026-07-20/21**: o JSON `SCVA/1784550423302_decisoes_duplicatas_2026-07.json` representa somente a revisão manual do tenant (**13 grupos `merge`**, **63 `no_merge`** e **1 pendente**), não a massa total de duplicatas. A massa completa está no relatório `storage/imports/duplicates_report.json`/HTML e contém **448 grupos**, sendo **372 de alta confiança**, **76 para revisão** e **2 grupos inicialmente classificados como órfãos de marcação**.

- Criada a rotina `tasks/merge_duplicate_companies.php`, com `dry-run` por padrão e aplicação explícita via `--apply`. A rotina revalida cada grupo em transação antes de aplicar, usa o registro canônico com CNPJ real e, por padrão, bloqueia automaticamente colisões financeiras (`pago/parcial` envolvido), divergência de status canônico/placeholder e dependências ainda não tratadas. Em **2026-07-20/21** foi adicionada a opção `--collision-policy=paid-paid-only`: quando havia pagamento de um lado e boleto aberto/cancelado do outro, o pagamento foi preservado; quando havia pagamento registrado em ambos os cadastros, a união automática continuou bloqueada para conferência.
- Primeira aplicação real em **2026-07-20 22:00:30 America/Sao_Paulo**: 3 grupos aplicados (`00.005.569/0001-40`, `05.034.860/0001-60`, `32.295.428/0001-03`), com **31 boletos movidos**, **11 boletos abertos duplicados desconsiderados** e **3 placeholders arquivados**. Auditoria gravada em `audit_logs` com ação `DUPLICATE_COMPANY_MERGE`; o usuário registrado representa o executor técnico da operação, não a autoria da decisão operacional.
- Segunda aplicação real em **2026-07-20 22:23 America/Sao_Paulo**: processados os **222 grupos de alta confiança seguros**, com **1.138 boletos movidos**, **422 boletos abertos duplicados desconsiderados** e **227 placeholders arquivados**. O relatório completo ficou salvo em `storage/imports/duplicate_merge_report_high_apply_20260720.json`.
- Terceira aplicação real em **2026-07-20/21 America/Sao_Paulo**: processados mais **131 grupos de alta confiança** com `--collision-policy=paid-paid-only`, com **594 boletos movidos**, **292 boletos abertos duplicados desconsiderados** e **135 placeholders arquivados**. O relatório completo ficou salvo em `storage/imports/duplicate_merge_report_high_paid_paid_only_apply_20260720.json`.
- Revalidação pós-aplicação: dos **370 grupos `archive/high`** do relatório original, **354 já estavam tratados**, **16 continuavam em conferência por haver pagamentos em ambos os cadastros** e **0 permaneciam aplicáveis pela regra aprovada**. Somando os 2 grupos de revisão já aplicados na primeira leva, a tela de duplicatas mostrava **356 grupos já tratados**.
- Resolução pontual em **2026-07-20/21 America/Sao_Paulo** para o filtro **“2 inativas + RFB não ativa”**:
  - Mesclados 3 grupos por decisão explícita: `05.363.666/0001-28` (com inversão de canônico corrigida; sobrevivente `#13568` recebeu o CNPJ real e permaneceu inativo), `27.095.996/0001-12` e `50.513.902/0002-80`.
  - Nessa aplicação foram **11 boletos movidos**, **7 boletos redundantes desconsiderados** e **3 placeholders arquivados**. Relatório salvo em `storage/imports/duplicate_resolution_inactive_rfb_not_active_20260721_apply.json`.
  - Mantidos sem mesclagem automática 8 grupos com pagamentos registrados em ambos os cadastros: `01.811.477/0001-10`, `02.637.294/0001-92`, `03.848.143/0001-46`, `07.051.985/0001-23`, `08.235.070/0001-30`, `10.281.151/0001-19`, `53.289.039/0001-37`, `66.778.895/0001-06`. Canônico e placeholder receberam a flag `duplicate_paid_collision_no_merge` para conferência futura caso algum cadastro volte a ficar ativo.
  - A tela passou a mostrar **367 grupos já tratados** e **8 grupos de alta confiança em conferência financeira**. O filtro “2 inativas + RFB não ativa” caiu de **21** para **10 pendentes**.
  - Em seguida, os **10 pendentes** desse filtro foram registrados como `no_merge`, sem flag financeira, por decisão de saneamento cadastral. O filtro “2 inativas + RFB não ativa” ficou com **0 pendentes**.
- Resolução pontual em **2026-07-20/21 America/Sao_Paulo** para o filtro **“ativo no sistema + RFB não ativa”**:
  - Antes de aplicar, 9 CNPJs limpos foram confirmados novamente na BrasilAPI (`storage/imports/brasilapi_confirm_9_active_rfb_not_active_20260721.json`), todos com situação **BAIXADA** ou **INAPTA**.
  - Mesclados e inativados 9 grupos: `00.275.471/0001-02`, `00.953.993/0001-16`, `03.787.674/0001-76`, `07.246.506/0001-24`, `09.583.109/0001-73`, `10.753.589/0001-52`, `11.010.566/0001-10`, `20.584.400/0001-07`, `67.705.442/0001-04`.
  - Nessa aplicação foram **46 boletos movidos**, **9 placeholders arquivados** e **9 sobreviventes inativados**. A data de cancelamento usada em cada sobrevivente foi a `data_situacao_cadastral` retornada pela BrasilAPI. Relatório salvo em `storage/imports/merge_inactivate_active_rfb_not_active_clean_20260721_apply.json`.
  - A tela passou a mostrar **386 grupos já tratados**. O filtro “ativo no sistema + RFB não ativa” caiu de **38** para **29 pendentes**.
- Resolução complementar em **2026-07-21 America/Sao_Paulo** para o filtro **“ativo no sistema + RFB não ativa”**:
  - Antes de aplicar, 19 CNPJs foram confirmados novamente na BrasilAPI (`storage/imports/brasilapi_confirm_intermediate_merge_20260721.json`), todos com situação diferente de ativa.
  - Mesclados e inativados 18 grupos sem risco de canônico invertido: `00.781.539/0001-25`, `04.220.736/0001-26`, `05.514.876/0001-70`, `07.780.979/0001-07`, `08.945.316/0001-68`, `11.394.379/0001-88`, `17.042.043/0001-32`, `18.920.053/0001-96`, `19.949.121/0001-02`, `22.010.421/0001-36`, `22.282.988/0001-61`, `23.449.933/0001-66`, `38.928.172/0001-00`, `50.964.824/0001-50`, `56.449.747/0001-86`, `60.740.247/0001-76`, `65.941.874/0001-99`, `72.924.384/0001-40`.
  - O grupo `04.646.930/0001-78` foi **apenas inativado**, sem mesclagem, por divergência de identidade entre canônico e Receita. Seus placeholders também foram mantidos inativos, sem arquivamento/união.
  - Nessa aplicação foram **37 boletos movidos**, **46 boletos abertos redundantes desconsiderados**, **18 placeholders inativados e arquivados** e **19 sobreviventes inativados**. Relatório salvo em `storage/imports/merge_inactivate_intermediate_safe_20260721_apply.json`.
  - Permanecem sem mesclagem os grupos de possível canônico invertido: `02.741.785/0001-89`, `04.206.077/0001-73`, `07.112.405/0001-60`, `08.568.309/0001-94`, `66.026.220/0001-00`, `96.235.759/0001-22`. O caso `04.206.077/0001-73` ganhou atenção especial porque o CNPJ pesquisado para POSCA & POSCA (`07.985.482/0001-25`) não está cadastrado no tenant 13.
  - A tela passou a mostrar **405 grupos já tratados**. O filtro “ativo no sistema + RFB não ativa” caiu para **10 pendentes**: 6 por possível canônico invertido e 4 por colisão com pagamentos dos dois lados.
- Correção de mesclagens suspeitas em **2026-07-21 America/Sao_Paulo**:
  - A análise `storage/imports/duplicate_merged_name_risk_review_20260721.json` apontou grupos já mesclados em que o nome da Receita estava mais próximo do placeholder do que do canônico. Após revisão operacional, 10 foram considerados corretos e 3 foram revertidos/corrigidos.
  - Revertidos os grupos `07.619.741/0001-02`, `56.528.854/0001-08` e `13.721.590/0001-93` pela rotina `tasks/oneoff_reverse_suspicious_duplicate_merges_20260721.php`.
  - Resultado aplicado: **45 boletos devolvidos** aos cadastros corretos, **4 boletos restaurados** de `voided` para `open`, e **3 placeholders desarquivados**.
  - O CNPJ real ficou com o cadastro aderente à Receita: `07.619.741/0001-02` em `#16156` DEROBIO, `56.528.854/0001-08` em `#9511` ORTEGA & JANKE, e `13.721.590/0001-93` em `#16145` PREARO, MOCO & CIA. Os cadastros `#1519` LAURA, `#9510` MAZZOLA e `#16144` MURILO foram preservados com documento mascarado e flag `duplicate_merge_reverted_identity_mismatch`.
  - Não houve duplicidade de CNPJ após a correção. Relatório salvo em `storage/imports/reverse_suspicious_duplicate_merges_20260721_apply.json`.
  - Correção complementar aplicada pela rotina `tasks/oneoff_fix_duplicate_identity_review_20260721.php`: os canônicos com nome de sócio foram renomeados para a razão social da Receita em `01.103.269/0001-66`, `59.224.485/0001-40` e `04.061.774/0001-83`; os merges incertos `03.161.638/0001-00`, `00.260.088/0001-80` e `10.487.821/0001-58` foram desfeitos.
  - Resultado complementar: **3 nomes corrigidos**, **3 merges revertidos**, **7 boletos devolvidos** aos cadastros corretos e **19 boletos restaurados** de `voided` para `open`, sem erros no relatório `storage/imports/duplicate_identity_review_20260721_apply.json`.
- Os 2 grupos marcados como órfãos no relatório não devem ser limpos como simples flag residual: no SCVA existe par ativo/inativo com o mesmo CNPJ e, no banco atual, os placeholders existem fora do `cnpj_duplicate_group` (`13.527.124/0001-71`: placeholder `15716`, sem colisão financeira aparente; `68.920.891/0001-38`: placeholder `8243`, com colisão envolvendo boleto pago/status misto). Esses casos exigem tratamento separado, não limpeza automática de flags.
- Os **76 grupos de revisão** continuam fora da aplicação automática. Desses, **2 já foram aplicados por decisão explícita do tenant**, **30 são tecnicamente aplicáveis mas exigem nova decisão humana** e **44 estão bloqueados**. Não aplicar grupos `no_merge` ou de baixa confiança somente por estarem tecnicamente sem colisão.

## Pendências conhecidas
- CK1-CK5: decisão de mapeamento mantida em aberto, documentada (Sindical/Assistencial já cobertos por `CKSINDICAL`/`CKASSISTENCIAL`; os 5 numéricos cobririam Confederativa/Associativa/Reversão Patronal, sem tabela de valores no legado).
- `CERTIFICADO` (8.150 registros de histórico REPIS) fica fora desta migração.
- `MOVIMENTACOES` (histórico de boletos/pagamentos, 359.800 linhas) — avaliação de migração futura, fora desta rodada.
- Dimensões físicas dos modelos de etiqueta não foram migradas (unidades do legado não documentadas) — sindicato deve ajustar manualmente.
- SMTP do sindicato cadastrado como rascunho desabilitado — senha repassada ao usuário diretamente, falta inserir na tela e ativar.
- Enriquecimento de CNAE pode falhar para CNPJs baixados/inativos na Receita — esses contribuintes entram sem `main_activity_id`, com aviso (1 caso nesta migração: CNPJ `67541471000188`, não encontrado na Receita).

## Resultado final (contagens)
| Entidade | Quantidade |
|---|---|
| Cidades | 87 |
| Regimes (criados) | 1 ("Normal") |
| CNAEs (`activities`) | 618 (284 de ativos + 334 só de inativos, flagados) |
| Bancos | 3 (BB, Caixa, Sicoob) |
| Agências | 3 |
| Contas bancárias | 5 |
| Tipos de Contribuição | 2 |
| Linhas de CCT (`contribution_rates`) | 135 |
| Escritórios (`accountants`) | 269 |
| Contatos de escritório (`accountant_contacts`) | 452 (268 primários + 184 adicionais) |
| Contribuintes ativos (`companies`, status=1) | 6.379 (49 com CNPJ placeholder, flagados) |
| Contribuintes inativos (`companies`, status=0) | 16.741 (1.158 com CNPJ placeholder, flagados) |
| Vínculos de contribuição (ativos + inativos) | 46.233 (12.755 + 33.478) |
| Ativos flagados por ter par inativo correspondente | 142 (51 deles com aviso reforçado) |
| Modelos de etiqueta | 2 (dimensões pendentes de revisão) |
| Configuração SMTP | 1 rascunho desabilitado (sem senha) |
