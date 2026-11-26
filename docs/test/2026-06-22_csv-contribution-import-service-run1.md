# 2026-06-22 - CSV Contribution Import Service Run 1

## Objetivo

Validar a extração da importação CSV de `vinculos_contribuicao`, `tipos_contribuicao` e `cct_tabelas` do `CsvImportController` para `App\Services\CsvContributionImportService`.

Essa fatia cobre preview/validação e aplicação dos dados de contribuição, sem alterar rotas públicas, payloads da UI ou os modelos CSV.

## Arquivos

- `app/Services/CsvContributionImportService.php`
- `app/Controllers/CsvImportController.php`
- `tasks/test_csv_contribution_import_service.php`

## Comandos

```bash
php -l app/Services/CsvContributionImportService.php
php -l app/Controllers/CsvImportController.php
php -l tasks/test_csv_contribution_import_service.php
php tasks/test_csv_contribution_import_service.php --tenant 9
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test transacional com rollback confirmou:
  - tipo de contribuição novo validado como `create`;
  - tipo sem descrição rejeitado;
  - tipo sem conta bancária rejeitado;
  - aplicação de tipos cria uma linha e ignora rejeitadas;
  - tipo existente na mesma transação passa a validar como `update`;
  - vínculo válido validado como upsert;
  - vínculo com contribuinte inexistente rejeitado;
  - aplicação repetida de vínculo atualiza a linha existente;
  - CCT nova validada como `create`;
  - CCT com exercício inválido rejeitada;
  - datas de CCT normalizadas para ISO;
  - CCT existente na mesma transação passa a validar como `update`.

## Correção Encontrada

O smoke revelou que `tipos_contribuicao` aceitava `bank_account_id` vazio no preview, mas o banco exige valor para essa coluna. A validação foi ajustada para rejeitar a linha com mensagem operacional: `Conta bancária obrigatória`.

## Observações

- O teste usa transação e rollback; não deixa registros persistidos.
- O controller continua responsável por sessão, permissão, token temporário e resposta HTTP.
- Próximo corte recomendado: iniciar a extração de `escritórios` ou `contribuintes`, que exigem cuidado extra por saneamento, contatos e vínculos.
