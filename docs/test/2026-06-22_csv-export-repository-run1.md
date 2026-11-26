# 2026-06-22 - CSV Export Repository Run 1

## Objetivo

Validar o corte da Fase 28C que moveu parte da exportação CSV do `CsvImportController` para `App\Repositories\CsvExportRepository`.

Nesta rodada, o repositório cobre toda a leitura de exportação CSV usada pela página:

- exportação básica de `contribuintes`;
- exportação completa de `contribuintes`;
- exportação legado/certificados de `contribuintes`;
- exportação básica de `escritórios`;
- exportação completa de `escritórios`;
- exportação legado/certificados de `escritórios`;
- cadastros base: `cidades`, `cnaes`, `regimes`, `portes`;
- `vínculos de contribuição`;
- `tipos de contribuição`;
- `CCT / tabelas de valores`.

## Comandos

```bash
php -l app/Controllers/CsvImportController.php
php -l app/Repositories/CsvExportRepository.php
php -l tasks/test_csv_export_repository.php
php tasks/test_csv_export_repository.php --tenant 9
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test somente leitura confirmou:
  - cabeçalhos preservados para `contribuintes` básico e `escritórios` básico;
  - cabeçalhos preservados para `contribuintes` completo e `escritórios` completo;
  - cabeçalhos preservados para `contribuintes` e `escritórios` em formato legado/certificados;
  - cabeçalhos preservados para `cidades`, `cnaes`, `regimes` e `portes`;
  - cabeçalhos preservados para vínculos de contribuição, tipos de contribuição e CCT/tabelas;
  - retorno em array para linhas exportadas;
  - filtro `status=1` sem erro;
  - tipo inválido gera `InvalidArgumentException`.

## Correção Encontrada

O primeiro smoke apontou warning em `regimes` quando o campo `code` não estava presente na linha retornada. O exportador foi ajustado para usar fallback vazio, evitando ruído e mantendo o CSV compatível.

## Observações

- Nenhuma rota pública foi alterada.
- O controller continua responsável por autenticação, permissão, headers HTTP e resposta CSV.
- A leitura de exportação dos cadastros base, contribuintes, escritórios, vínculos, tipos de contribuição e CCT/tabelas passa a ficar isolada em repositório.
- Próximo corte recomendado no CSV: prévia/aplicação de importação e modo saneamento, sem alterar contrato da UI.
