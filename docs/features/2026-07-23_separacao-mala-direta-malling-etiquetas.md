# Separação da Mala Direta em Etiquetas e Malling

**Data:** 2026-07-23

## Motivação

A página `/app/mala-direta/` acumulava dois domínios distintos em um único arquivo de ~1.645 linhas:
- **Etiquetas físicas / CSV** — filtro de destinatários, impressão de etiquetas, exportação CSV, modelos de etiqueta
- **Malling digital** — templates de e-mail, criação de campanhas, fila de envio

A mistura tornava a manutenção difícil e gerava permissões cruzadas desnecessárias (um usuário com permissão só de impressão via todo o código de e-mail). A separação isola responsabilidades e simplifica cada página.

## O que mudou

### Etiquetas — `/app/mala-direta/`

- Título da página alterado de "Mala Direta" para "Etiquetas"
- Removidos: botão "Templates de e-mail", modais de campanha e e-mail, todo o JS de e-mail
- Mantidos: filtros, tabela de destinatários, modal de modelos de etiqueta, botões "Imprimir etiquetas" e "Exportar CSV"
- **Novo filtro "Destino das etiquetas"** com opções "Contribuinte" (padrão) e "Escritório" (ver seção abaixo)
- Permissão: `tenant.mailing.export` (inalterada)

### Malling — `/app/malling/` (nova página)

- Título: "Malling"
- Filtros idênticos à página de Etiquetas, sem "Modelo de impressão" e "Destino das etiquetas"
- Botões de ação: "Filtrar", "Limpar", "Criar campanha"
- Modais: Templates de e-mail, Criar campanha, Detalhes da campanha, Fila da campanha, Prévia do template
- Permissão: `tenant.mailing.email`

### Sidebar em "Comunicação"

- "Etiquetas" → `/app/mala-direta/` (visível com feature `mailing`)
- "Malling" → `/app/malling/` (visível com feature `mailing` **e** permissão `tenant.mailing.email`)
- Quando feature não contratada: item desabilitado "Mala Direta" com badge "Não Contratado" (inalterado)

## Novo filtro: Destino das etiquetas

Ao selecionar "Escritório" no filtro "Destino das etiquetas", etiquetas e CSV passam a usar o endereço do escritório contábil (tabela `accountants`) em vez do endereço do contribuinte. Adicionalmente:

- **Deduplicação:** uma etiqueta/linha por escritório — contribuintes com o mesmo escritório geram apenas uma saída
- **Exclusão:** contribuintes sem escritório vinculado são omitidos do resultado
- **Cabeçalho CSV diferente:** `Escritório, CNPJ, Logradouro, Número, Complemento, Bairro, Cidade, UF, CEP`
- **Nome do arquivo CSV:** `escritorios_*.csv` em vez de `mala_direta_*.csv`
- **Título da janela de impressão:** "Etiquetas de Escritórios"

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `views/pages/mala_direta.php` | Remove seção de e-mail/campanhas; título "Etiquetas"; filtro "Destino" |
| `views/pages/malling.php` | Criado — página de campanhas de e-mail |
| `public/app/malling/index.php` | Criado — entry point Apache |
| `app/Controllers/MailingController.php` | `mailingIndex()`; modo escritório em `labels()` e `export()`; `deduplicateByAccountant()`; `cardsForDestination()` |
| `app/Repositories/MailingRecipientRepository.php` | 8 colunas de endereço do escritório no SELECT; `accountant_address_line`, `accountant_city_line`, `accountant_address_complete` em `normalizeRecipient()` |
| `app/Services/MailingLabelHtmlRenderer.php` | Parâmetro `$destination` para alternar entre campos de contribuinte e escritório |
| `public/index.php` | Rota GET `/app/malling` |
| `views/layouts/main.php` | `$isComunicacao` atualizado; dois itens na sidebar |

## Dados adicionados ao SELECT de mailing

Para suportar o modo escritório, as seguintes colunas da tabela `accountants` foram adicionadas à query principal de `MailingRecipientRepository`:

```sql
accountants.document AS accountant_document,
accountants.address  AS accountant_address,
accountants.number   AS accountant_number,
accountants.complement AS accountant_complement,
accountants.district AS accountant_district,
accountants.city     AS accountant_city,
accountants.uf       AS accountant_uf,
accountants.zip_code AS accountant_zip_code,
```

E os campos normalizados computados em `normalizeRecipient()`:
- `accountant_address_line` — logradouro + número
- `accountant_city_line` — cidade/UF
- `accountant_address_complete` — booleano, requer `accountant_address`, `accountant_district`, `accountant_zip_code`, `accountant_city`
