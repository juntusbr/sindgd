# 2026-05-15 — Busca automática de CNAE via IBGE

## Objetivo

Ao preencher o código CNAE nos formulários do sistema, a descrição é buscada
automaticamente na API pública do IBGE, eliminando digitação manual e reduzindo
erros de nomenclatura.

## Comportamento

- O campo aceita entrada livre de dígitos; a máscara `XX.XX-X-XX` é aplicada
  automaticamente ao 7º dígito.
- Com 7 dígitos completos, uma requisição é disparada ao IBGE.
- **Sucesso:** o campo "Descrição" é preenchido automaticamente com o texto
  oficial do IBGE (em maiúsculas, conforme retornado pela API).
- **CNAE inexistente:** a API retorna HTTP 200 com array vazio `[]`; o sistema
  detecta `descricao` ausente e chama `onNotFound` → toast:
  `"CNAE não encontrado no IBGE. Preencha a descrição manualmente."`
- **Erro de rede / API indisponível:** mesmo toast acima.
- Requisições anteriores são abortadas (`AbortController`) ao digitar um novo
  código, evitando race conditions.

## API utilizada

```
GET https://servicodados.ibge.gov.br/api/v2/cnae/subclasses/{7_digitos}
```

- CORS: `Access-Control-Allow-Origin: *` — requisição direta do browser sem proxy.
- Retorna objeto único `{ id, descricao, classe, ... }`.

## Arquivos

| Arquivo | Ação |
|---------|------|
| `public/assets/js/cnae_lookup.js` | **CRIADO** — biblioteca reutilizável (`window.SindGCnaeLookup`) |
| `views/layouts/main.php` | Adicionado `<script src="/assets/js/cnae_lookup.js">` |
| `views/pages/master_data.php` | Substituída máscara manual por `SindGCnaeLookup.bind()` no modal "Nova Atividade (CNAE)" |
| `views/pages/cnaes.php` | `SindGCnaeLookup.bind()` no modal "Novo CNAE" |

## API pública `window.SindGCnaeLookup`

```js
window.SindGCnaeLookup.bind({
    cnaeSelector: '#meu-input-cnae', // seletor CSS do campo
    onFetched(result) {              // { codigo, descricao, raw }
        campoDescricao.value = result.descricao;
    },
    onNotFound() {
        showToast('CNAE não encontrado no IBGE. Preencha a descrição manualmente.');
    },
});
```

Funções auxiliares exportadas: `cleanCnae(value)`, `formatCnae(digits)`.

## Decisões técnicas

- O bind é realizado **antes** da inicialização do `bootstrap.Modal` para evitar
  que uma eventual exceção do Bootstrap impeça a anexação do listener.
- O guard `if (!descInput.value.trim())` foi removido: ao consultar o IBGE, a
  descrição é sempre sobrescrita com o valor oficial.
- **CNAE inexistente:** a API retorna `200 []` (não 404), então a detecção é feita
  verificando `!raw.descricao` após o parse do JSON.
- **Capitalização:** a descrição é convertida para sentence case
  (`charAt(0).toUpperCase() + slice(1).toLowerCase()`), normalizando o ALL CAPS
  do IBGE para "Serviços de prótese dentária".
