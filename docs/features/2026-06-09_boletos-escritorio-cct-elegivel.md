# Boletos por Escritório e Exercícios CCT Elegíveis

## Objetivo

Refinar a página de Boletos para a rotina patronal, em que o sindicato frequentemente trabalha por carteira de escritório contábil. A geração, impressão, envio por e-mail e cancelamento em lote agora podem respeitar o escritório vinculado ao contribuinte.

## Entregas

- Filtro **Escritório** em `/app/boletos/`.
- `GET /api/boletos/?accountant_id={id}` filtrando por `companies.id_contador`.
- `GET /api/boletos/form-data/` retornando `accountants[]` e `contribution_type_years`.
- Modal **Gerar boletos** com campo **Escritório**.
- Campo **Exercício** da geração limitado a anos com CCT ativa para o tipo selecionado.
- Bloqueio `422` antes da criação do lote quando não houver CCT ativa para tipo/exercício.
- Impressão, e-mail e cancelamento em lote respeitando `accountant_id` quando informado.

## Regras

- Escritório é filtro operacional de carteira; `print_order` continua sendo apenas ordenação.
- Se nenhum contribuinte for selecionado na geração, o lote usa todos os contribuintes ativos elegíveis do tipo, limitados ao escritório selecionado quando houver.
- Se `company_id` e `accountant_id` forem combinados, o contribuinte precisa pertencer ao escritório.
- Impressão e envio por e-mail em lote usam os filtros atuais como universo inicial, mas só operam boletos `open` ou `partial`.
- Boletos `paid` e `cancelled` são ignorados em impressão/envio de cobrança, mesmo que apareçam na listagem filtrada.
- Sem CCT ativa não há cálculo, e portanto não há geração de boleto.

## Arquivos Principais

- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `public/assets/js/boleto_generator.js`
- `public/assets/js/page_help.js`
- `docs/api_endpoints.md`
- `docs/test/2026-05-25_roteiro-homologacao-funcionalidades.md`
- `docs/test/2026-06-08_roteiro-apresentacao-cliente.md`

## Testes Esperados

- Filtrar Boletos por Escritório, Escritório + Tipo e Escritório + Contribuinte.
- Confirmar lista vazia ao combinar escritório com contribuinte de outra carteira.
- Gerar boletos por Tipo + Exercício + Escritório sem selecionar contribuintes.
- Confirmar bloqueio amigável para Tipo sem CCT ativa.
- Confirmar que impressão, envio de e-mail e cancelamento em lote respeitam o escritório filtrado.
