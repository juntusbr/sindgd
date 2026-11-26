# 2026-07-29 - Revisão CNPJ alfanumérico: algoritmo oficial ASCII menos 48

## Contexto

A revisão foi motivada pela entrada em produção do CNPJ alfanumérico em julho/2026 e pela necessidade de confirmar se o SindG aceitava o novo formato.

Segundo a documentação técnica da Receita Federal, o CNPJ continua com 14 posições:

- 12 primeiras posições alfanuméricas;
- 2 últimas posições numéricas, usadas como dígitos verificadores;
- cálculo dos dígitos verificadores em módulo 11;
- conversão de cada caractere pelo valor ASCII menos 48, por exemplo `A=17`, `B=18`, `Z=42`.

## Correções aplicadas

- `App\Support\Cnpj::validate()` passou a usar ASCII menos 48, substituindo a interpretação anterior em base-36.
- `public/assets/js/cnpj_lookup.js` foi alinhado ao mesmo cálculo.
- Buscas de contribuinte na página de Boletos deixaram de remover letras do CNPJ.
- `DataMasker::maskDocument()` passou a mascarar CNPJ alfanumérico sem descartar letras.
- A API consultiva de certificados passou a localizar contribuinte/escritório por documento alfanumérico normalizado.
- A importação CSV de escritórios passou a preservar CNPJ alfanumérico e salvar o documento formatado.
- A documentação anterior foi corrigida para remover menções a base-36.

## Validação rápida

Exemplo técnico conhecido:

- `12.ABC.345/01DE-35` deve validar.
- `12.ABC.345/01DE-34` deve falhar.

O backend foi validado com esses dois casos.

## Pendência bancária

O cadastro interno do SindG aceita CNPJ alfanumérico. A compatibilidade bancária ainda depende de confirmação por provider/layout:

- APIs BB e Sicoob devem ser confirmadas quanto à aceitação de pagador/beneficiário alfanumérico.
- Caixa SIGCB/SITCS e CNABs ainda possuem campos e layouts historicamente numéricos.
- O SindG não deve declarar emissão bancária 100% compatível com CNPJ alfanumérico até confirmação oficial de cada banco.
