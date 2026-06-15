# Diagnostico de Geracao de Boletos

## Objetivo
Adicionar em `/app/boletos/` uma consulta operacional para responder quais contribuintes associados a um Tipo de Contribuicao ainda nao possuem boleto em determinado exercicio.

## Entrega
- Novo botao **Diagnostico de geracao** na pagina de Boletos.
- Novo endpoint `GET /api/boletos/generation-diagnostics/`.
- Filtros:
  - tipo de contribuicao;
  - exercicio;
  - escritorio opcional.
- Resumo:
  - contribuintes associados ao tipo;
  - com boleto;
  - sem boleto;
  - sem valor CCT;
  - cobertura percentual;
  - valor pendente estimado.
- Tabela:
  - contribuinte;
  - CNPJ mascarado;
  - escritorio;
  - cidade/base;
  - porte;
  - situacao;
  - valor previsto;
  - motivo.

## Regras
- A consulta nao gera boletos e nao altera dados.
- A base considerada sao contribuintes ativos vinculados ao tipo em `company_contribution_types`.
- `Com boleto` significa que ja existe boleto do tenant para o mesmo tipo e exercicio.
- `Sem boleto` significa que ha CCT aplicavel, mas ainda nao existe boleto.
- `Sem valor CCT` usa o mesmo `CalculationService` da geracao para explicar ausencia de porte, capital social ou linha/faixa CCT aplicavel.
- Quando escritorio e informado, a consulta fica limitada a `companies.id_contador`.

## Arquivos
- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `public/index.php`
- `public/api/boletos/generation-diagnostics/index.php`
- `public/assets/js/page_help.js`
- `docs/api_endpoints.md`
- `docs/test/2026-05-25_roteiro-homologacao-funcionalidades.md`
