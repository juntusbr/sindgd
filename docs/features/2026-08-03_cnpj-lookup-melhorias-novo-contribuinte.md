# 2026-08-03 — Melhorias no Lookup de CNPJ e Filtro de Boletos

**Data:** 2026-08-03  
**Status:** Entregue

## Atualização de 07/08/2026 — composição de fontes públicas

O lookup passou a consultar primeiro a BrasilAPI e a usar a API pública do CNPJJá
quando a primeira fonte falhar ou não retornar razão social, situação cadastral,
endereço, CNAE principal, capital, porte, telefone ou e-mail.

- A resposta é normalizada no navegador; campos não vazios da BrasilAPI permanecem
  como base e o CNPJJá completa somente lacunas.
- Situação cadastral, motivo, data e situação especial da BrasilAPI têm prioridade.
- E-mails, telefones, CNAEs e sócios são combinados e deduplicados. Divergências entre
  valores não vazios são exibidas ao usuário, sem substituição silenciosa.
- O resultado fica em cache apenas na memória da página e requisições simultâneas para
  o mesmo CNPJ compartilham a mesma Promise. Não há persistência ou migration.
- O modal de consulta exibe identificação, situação e motivo, contatos, endereço,
  regimes, atividades, sócios, fontes consultadas e atualização disponível.
- A composição também atende o cadastro de escritórios e pode preencher o primeiro
  contato vazio, sem sobrescrever dados digitados.

### Limitações apresentadas na interface

- CNPJJá público: 5 consultas por minuto por IP e possível defasagem de até 45 dias
  para estabelecimentos ativos.
- BrasilAPI: serviço comunitário sem cota fixa publicada, sujeito a bloqueio HTTP 429.
- As consultas são auxiliares, não alteram automaticamente o status interno e não
  substituem o comprovante atual emitido pela Receita Federal.

## Contexto

O wizard de "Novo Contribuinte" consultava a BrasilAPI ao digitar o CNPJ, mas não
exibia situação cadastral, não auto-selecionava o regime e resolvia MEI incorretamente
(BrasilAPI retorna `porte: "MICRO EMPRESA"` para ME e MEI — ambíguos). O filtro de
contribuinte na tela de Boletos também não entendia CNPJ sem máscara.

## O que foi implementado

### 1. Situação Cadastral no formulário

Hint colorido logo abaixo do campo CNPJ:

- Verde (`text-success`) quando `situacao_cadastral === 2` (ATIVA).
- Vermelho/negrito (`text-danger fw-semibold`) para qualquer outra situação.
- Toast de atenção disparado automaticamente quando a empresa não está ativa.

### 2. Auto-seleção de Regime

Callback `onFetched` em `SindGCnpjLookup.bind` lê `opcao_pelo_simples` e
`opcao_pelo_mei` da BrasilAPI e, se o campo regime estiver vazio, localiza o regime
cujo nome contenha "simples" e seleciona via `selectRegimeById()`, com
`SindGSearchableSelect.refreshAll()` para atualizar o select customizado.

Hint "Receita Federal: Simples Nacional / Não optante pelo Simples" exibido abaixo do
campo, apagado quando o usuário troca o valor manualmente.

### 3. Resolução correta de MEI vs ME

O `resolveCompanySize()` em `cnpj_lookup.js` passou a enviar `opcao_pelo_mei` no corpo
do POST para `/api/master-data/company-sizes/resolve/`. O PHP (`MasterDataController`)
passa a checar esse flag **antes** do `porte` textual, mapeando diretamente para MEI
quando `opcao_pelo_mei === true`.

### 4. Porte e Simples Nacional no modal de consulta

O modal "Consulta de CNPJ (Receita Federal)" (acesso por botão em Novo Contribuinte)
ganhou três novos campos de leitura: Porte, Simples Nacional (Sim/Não) e MEI (Sim/Não).

### 5. CNPJ sem máscara no filtro de Boletos

O select de contribuinte no filtro de boletos usa `SindGSearchableSelect`, que busca
pelo texto visível das options. As options passaram a incluir `data-search` com o CNPJ
limpo (somente dígitos), permitindo digitar `23628559000166` e encontrar o contribuinte
mesmo quando o label exibe `23.628.559/0001-66`.

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `views/pages/companies.php` | Hints de regime/porte/situação; `onFetched` callback; `selectRegimeById()`; `selectCompanySizeById()`; campos MEI/Simples no modal |
| `public/assets/js/cnpj_lookup.js` | `resolveCompanySize()` envia `opcao_pelo_mei`; `onFetched` chamado antes das resolucoes |
| `app/Controllers/MasterDataController.php` | `companySizeTerms()` e `companySizeSuggestion()` checam `opcao_pelo_mei` primeiro |
| `views/pages/boletos.php` | `fillSelect()` aceita `searchTextFactory`; 3 chamadas para contribuintes passam CNPJ sem máscara como `data-search` |

## Regras de negócio

- Se `opcao_pelo_mei === true`, o porte é sempre MEI independente do campo `porte` retornado.
- Regime só é auto-selecionado se o campo estiver vazio — nunca sobrescreve escolha manual.
- Hint de situação cadastral fica visível durante toda a edição do formulário; é apagado
  ao limpar o CNPJ.
