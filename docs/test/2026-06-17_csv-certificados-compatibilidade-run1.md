# Teste — CSV SindG para Sistema de Certificados

**Data:** 17/06/2026  
**Escopo:** validar os novos formatos `contribuintes_certificados` e `escritorios_certificados` do SindG contra o padrão consumido pelo sistema externo de certificados.  
**Ambiente:** SindG local via `php -S 127.0.0.1:8898 -t public` com tenant `Teste de Homologação`.

## Resultado

Status: **aprovado com correção aplicada**.

O sistema de certificados foi analisado apenas em modo leitura. Não houve importação real nem alteração em `/var/www/shzprod/sindicato`.

## Evidências

Arquivos gerados pelo SindG:

- `/api/csv-import/export/?type=contribuintes_certificados`
- `/api/csv-import/export/?type=escritorios_certificados`
- `/api/csv-import/template/?type=contribuintes_certificados`
- `/api/csv-import/template/?type=escritorios_certificados`

Validação com leitura equivalente ao importador do sistema de certificados:

```text
template_contribuintes_certificados.csv: 19 cols | first=ATIVO
template_escritorios_certificados.csv: 15 cols | first=codigo
sindg_contribuintes_certificados.csv: 19 cols | first=ATIVO
sindg_escritorios_certificados.csv: 15 cols | first=codigo
```

Cabeçalho de contribuintes:

```csv
ATIVO,CODIGO,NOME,CGC,TELEFONE,CIDADE_NOME,ENDERECO,NUMERO,COMPLEMENTO,BAIRRO,CEP,UF,EMAIL1,EMAIL2,EMAIL3,ESCRITORIO,ESCRIT_NOME,TPEMPRESA,TPEMPRESA_DESCRICAO
```

Cabeçalho de escritórios:

```csv
codigo,nome,fantasia,email,email2,email3,endereco,bairro,cep,cidade,cidade_nome,uf,fone,fax,responsavel
```

## Correção Aplicada

Durante o teste, foi identificado que os CSVs do SindG estavam saindo com `;`, enquanto o importador atual do sistema de certificados usa vírgula em `fgetcsv`.

Correção aplicada:

- `contribuintes_certificados` e `escritorios_certificados` agora usam vírgula como delimitador;
- os templates desses dois formatos não incluem BOM UTF-8, pois o importador de empresas do sistema de certificados não remove BOM no primeiro cabeçalho;
- os demais formatos CSV do SindG permanecem no padrão existente.

## Pontos de Atenção

- O importador de empresas do sistema de certificados consome `EMAIL1` como identificador principal para cadastro direto do contribuinte/empresa. `EMAIL2` e `EMAIL3` ficam no layout compatível, mas o importador legado atual não usa esses campos para clientes.
- O importador de escritórios consome `email`, `email2` e `email3` e usa esses campos para vínculo dos usuários contadores. Essa diferença é intencional: o escritório normalmente gerencia o acesso operacional de várias empresas.
- `CODIGO`/`codigo` são chaves operacionais no sistema de certificados; no SindG eles vêm de `external_code`, com fallback para `id` quando vazio.
- A compatibilidade validada nesta entrega é CSV. Integração direta via API entre sistema de certificados e SindG fica para fase futura.

## Validações Técnicas

```bash
php -l app/Controllers/CsvImportController.php
```

Resultado: sem erros de sintaxe.
