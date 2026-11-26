# 2026-10-27 - Prospecção RF (conferência com a Receita + busca de empresas)

## Objetivo
Pedido do SINCOMERCIO Araraquara (tenant 13): conferir a base de contribuintes com a Receita Federal e encontrar empresas da categoria que ainda não estão na base, nas cidades atendidas pela CCT. **Fase 1: somente consulta** — nada é gravado em `companies`.

## Fonte de dados
- API CNPJ interna (`CNPJ_API_URL`, `CNPJ_API_KEY` no `.env`), alimentada pela base mensal de dados abertos da Receita.
- A Receita extrai e publica uma vez por mês (ex.: set/2026 extraída em 12/09, out/2026 em 10/10). Alterações lançadas na Receita depois da extração (inclusive com data retroativa) só entram na base seguinte.

## Arquivos
- `app/Services/CnpjRfApiClient.php` — cliente HTTP (batch ≤ 500, listas ≤ 20, `allPages` com páginas em paralelo).
- `app/Services/ProspeccaoRfService.php` — configurações, conferência, busca, status de prospecção, data de extração.
- `app/Controllers/ProspeccaoRfController.php` — leitura: feature `empresas` + `TENANT_FEATURE_EMPRESAS`; gravação: `TENANT_CONTRIBUINTES_MANAGE`.
- `views/pages/prospeccao_rf.php` — abas Situação Cadastral, Empresas Atualizadas, Buscar Empresas, Configurações.
- `app/Database/Migrations/133_rf_base_extracao.sql` — tabela `rf_base_extracao`.

## Rotas
- `GET /app/prospeccao-rf`
- `GET|POST /api/prospeccao-rf/settings`, `GET suggest-cities`, `GET municipios`
- `GET /api/prospeccao-rf/conferencia?offset=` (blocos de 500) e `?saved=1` (última conferência)
- `GET /api/prospeccao-rf/search` (`&export=1` para CSV)
- `POST /api/prospeccao-rf/status` (backend mantido; tela não usa mais desde 28/10)
- `GET /api/prospeccao-rf/empresa?cnpj=` → ficha completa + sócios (botão Ver)
- `GET /api/prospeccao-rf/competencia` → `competencia`, `publicado_em` (carga), `extraido_em` (Receita)

## Regras
- **Conferência:** apontamentos encerrada_na_rf, ativa_na_rf, fora_da_base, nao_encontrado, cnpj_invalido, dados_divergentes (razão social, CNAE, CEP, cidade). Última conferência fica salva em `storage/prospeccao_rf/conferencia_tenant_{id}.json` e abre junto com a página.
- **Ver divergência:** modal somente exibição (SindG × Receita).
- **Ver na Receita:** abre a consulta oficial `Cnpjreva_Solicitacao.asp?cnpj=` já com o CNPJ preenchido; o usuário resolve o captcha. Não há consulta automática ao site (captcha).
- **Busca:** sempre dentro das cidades configuradas; CNAE principal (secundário desativado: tabela vazia na API); CNAEs ilimitados (consultados em grupos de 20); até 50 mil resultados, 100 por página, cache de 30 min em `storage/prospeccao_rf/cache/`.
- **Filtros:** cidades e CNAEs em janela de seleção (Selecionadas/Todas), origem (base / novas no mês), mostrar, MEI, porte, matriz/filial, bairro, capital mínimo, datas de abertura e alteração.
- **Status de prospecção:** removido da tela em 28/10 (select e filtro). Backend e `storage/prospeccao_rf/status_tenant_{id}.json` mantidos.
- **Ver (busca):** modal somente exibição com razão social, fantasia, matriz/filial, situação/motivo, situação especial, abertura, natureza jurídica, porte, capital social, regime (MEI / Simples Nacional / Normal, com datas), CNAE principal e secundários, endereço, telefones, fax, e-mail, qualificação do responsável e sócios (`/cnpj/{cnpj}` + `/cnpj/{cnpj}/socios`). NIRE e IE não existem na base da Receita.
- **Exportação para importação:** CSV (`;`, UTF-8 com BOM, abre no Excel) no layout do template `contribuintes_completo` da Importação CSV, até 10.000 linhas (= limite da importação). Ficha de cada empresa buscada em paralelo (`CnpjRfApiClient::fichas`), ~1–2 min para 10 mil.
  - Mapeamento: Regime = Simples Nacional (Simples ou MEI) / Normal; Porte = MEI, ME, EPP, DEMAIS ou INDEF; CNAE `00.00-0-00`; Capital `1.234,56`; Cidade = nome exato do cadastro do tenant (Receita grava sem acento); IE/NIRE/Data Cadastro vazios; Observações = origem + abertura.
  - Colunas extras no fim (ignoradas pela importação): Matriz/Filial, Situação RF, Abertura, Natureza Jurídica, Descrição CNAE, CNAEs Secundários, Simples desde, MEI desde, Telefone 2, Sócios, Na base.
  - Validado em 28/10 com o `CsvCompanyImportService::validate` (sem gravar): 6.875 linhas, 100% "create", sem erros.
- **Topo da página:** "Dados extraídos em dd/mm/aaaa". Lido de `rf_base_extracao`; se a competência ainda não estiver gravada, o SindG lê o nome do arquivo em `Cnaes.zip` no repositório público da Receita (`...D61010...` = 10/10/2026), grava e exibe. Falha → mostra só a competência e registra WARNING no log.

## Fontes para NIRE e Inscrição Estadual (pesquisa 28/10)
- **IE:** webservice gratuito de consulta cadastral da SEFAZ (exige certificado digital A1 e-CNPJ); alternativa paga (Sintegra) ou consulta manual no Cadesp/SEFAZ-SP.
- **NIRE:** JUCESP sem API oficial; consulta manual (JUCESP/REDESIM) ou API paga de terceiros (Infosimples, por raspagem). MEI não tem NIRE.

## Pendências
- Corrigir/cadastrar contribuinte pela tela: não autorizado (fase 2).
- Decidir fonte de IE (precisa do certificado A1 do sindicato) e de NIRE.
- API: índice para filtro por data de abertura; carga mensal automática (hoje manual, 10–15 dias após a publicação da Receita).
