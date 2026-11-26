# Importação e Exportação CSV

## Status: Fase 18+ — CSV completo e exportação personalizada entregue

## Contexto
Funcionalidade operacional permanente para manutenção de bases grandes via planilha. Distinto da Fase 20 (migração legada pontual): aqui os dados já estão no formato SindG e o fluxo é parte do dia a dia do operador.

## Entregue (Fase 18)

### Importação CSV
- Tipos canônicos atuais:
  - `contribuintes_completo` como **Contribuintes**
  - `contribuintes_legado` como **Contribuintes - Legado/Certificados**
  - `escritorios_completo` como **Escritórios**
  - `escritorios_legado` como **Escritórios - Legado/Certificados**
  - `cidades`
  - `cnaes`
  - `tipos_contribuicao`
  - `cct_tabelas`
- Validação por linha: CNPJ (dígitos verificadores), cidade, CNAE, regime, porte, escritório
- Pré-visualização obrigatória antes de aplicar — ação por linha: inserir / atualizar / rejeitar
- `quality_flags` para divergências soft (city_not_found, cnae_not_found etc.) — linha aplica, campo fica NULL
- Inativação de ausentes opcional e explícita (checkbox confirmado pelo usuário no preview)
- Lote limitado a 10.000 linhas e 15 MB por arquivo
- Token de sessão com TTL de 1 hora — re-upload necessário após expiração
- Detecção automática de encoding (UTF-8/ISO-8859-1) e delimitador (`,` ou `;`)
- Lote gera `audit_logs` e log técnico por tenant
- Permissão exclusiva: `tenant.csv.import` — somente `admin_sindicato`
- Feature doc: `docs/features/2026-05-08_importacao-csv.md`

## Entregue (Fase 18+ — 2026-06-16)

### Modelos completos e saneamento
- Modelo de contribuinte passou a ser completo; campos sem dado podem ficar em branco.
- Modelo de escritório passou a ser completo; campos sem dado podem ficar em branco.
- Legado/Certificados usa um único template por entidade.
- Modo saneamento aceita CNPJ inválido/zerado único com `quality_flags` e aviso de revisão posterior.
- CNPJ ausente ou duplicado no arquivo continua bloqueado para evitar colisão com a chave única do tenant.
- `contribuintes_rf`/CNPJá está desabilitado até existir suporte XLS/XLSX multiaba.
- Vínculos de contribuição não são mais importados como fluxo avulso.
- Contribuintes novos precisam de `Tipos de Contribuição` no CSV ou seleção em lote no preview.
- Atualizações de contribuintes sem `Tipos de Contribuição` mantêm os vínculos existentes.
- Seleção em lote de Tipos de Contribuição substitui/sincroniza os vínculos das linhas importadas.
- Formato legado de contribuintes aceito com cabeçalhos:
  `ATIVO`, `CODIGO`, `NOME`, `CGC`, `TELEFONE`, `CIDADE_NOME`, `ENDERECO`, `NUMERO`, `COMPLEMENTO`, `BAIRRO`, `CEP`, `UF`, `EMAIL1`, `EMAIL2`, `EMAIL3`, `ESCRITORIO`, `ESCRIT_NOME`, `TPEMPRESA`, `TPEMPRESA_DESCRICAO`.
- O mesmo contrato continua aceito via alias antigo `contribuintes_certificados`, normalizado para `contribuintes_legado`.
- `CODIGO` de contribuinte é preservado em `companies.external_code`.
- `ESCRITORIO` numérico usa `accountants.external_code` para vínculo com o escritório, com fallback por nome em `ESCRIT_NOME`.
- `TPEMPRESA` permanece como referência legada auxiliar; o enquadramento operacional do SindG usa Regime.
- Formato legado/certificados de escritórios aceito com cabeçalhos:
  `codigo`, `nome`, `fantasia`, `email`, `email2`, `email3`, `endereco`, `bairro`, `cep`, `cidade`, `cidade_nome`, `uf`, `fone`, `fax`, `responsavel`.
- O mesmo contrato continua aceito via alias antigo `escritorios_certificados`, normalizado para `escritorios_legado`.

### CCT / Tabelas
- Importação é incremental, não substituição total.
- Chave de upsert: tipo de contribuição, exercício, versão, porte e faixa.
- Linha nova cria faixa.
- Mesma chave atualiza valores.
- Linhas ausentes no CSV permanecem cadastradas.

### Exportação CSV
- Exportação acompanha a importação: só exporta fluxos reimportáveis.
- Exportação completa e legado/certificados para contribuintes.
- Exportação completa e legado/certificados para escritórios.
- Exportação de cidades, CNAEs, tipos de contribuição e CCT.
- Seleção pontual de colunas via `columns[]`.
- Presets de colunas por tenant, para usos como “Carga completa”, “Sistema externo”, “Mala direta” e “Saneamento cadastral”.

## Pendente (Futuro)

### Certificados externos
- O sistema legado de certificados consumia CSVs exportados pelo legado.
- O SindG deve manter os layouts de contribuintes e escritórios compatíveis como caminho curto, sem alterar o sistema de certificados.
- `companies.external_code` e `accountants.external_code` são a ponte de compatibilidade com `codigoCliente`/`codigo` do sistema externo.
- A evolução preferida é o sistema de certificados consumir uma API consultiva do SindG para buscar atualizações de contribuintes, escritórios e elegibilidade REPIS.
- Detalhamento: `docs/roadmap/integracao-sindg-certificados.md`.

## Impacto Esperado
- Manutenção de bases grandes sem acesso técnico ao banco
- Exportação para auditoria externa, sincronização com planilhas do sindicato
- Reduz erro manual em atualizações em lote
