# 2026-05-15 — Busca automática de banco via BrasilAPI

## Objetivo

Ao preencher o código FEBRABAN no formulário de cadastro de banco, o nome
oficial da instituição é preenchido automaticamente via BrasilAPI.

## Comportamento

- O campo aceita apenas dígitos (máx. 3).
- Com 3 dígitos, uma requisição é disparada à BrasilAPI.
- **Sucesso:** o campo "Banco" é preenchido com `fullName` da instituição.
- **Banco inexistente (404):** toast `"Banco não encontrado. Preencha o nome manualmente."`
- **Erro de rede:** toast com orientação de preenchimento manual.
- O admin pode editar o nome livremente após o preenchimento automático.

## API utilizada

```
GET https://brasilapi.com.br/api/banks/v1/{code}
```

Retorna:
```json
{
  "ispb": "02038232",
  "name": "BANCO SICOOB S.A.",
  "code": 756,
  "fullName": "BANCO COOPERATIVO SICOOB S.A. - BANCO SICOOB"
}
```

- Retorna HTTP 404 com JSON descritivo para código inexistente.
- CORS aberto — requisição direta do browser sem proxy.

## Arquivos

| Arquivo | Ação |
|---------|------|
| `public/assets/js/bank_lookup.js` | **CRIADO** — biblioteca reutilizável (`window.SindGBankLookup`) |
| `views/layouts/main.php` | Adicionado `<script src="/assets/js/bank_lookup.js">` |
| `views/pages/master_data.php` | Substituído listener manual de dígitos por `SindGBankLookup.bind()` |

## API pública `window.SindGBankLookup`

```js
window.SindGBankLookup.bind({
    bankSelector: '#meu-input-febraban',
    onFetched(result) {  // { code, name, fullName, ispb, raw }
        campoNome.value = result.fullName;
    },
    onNotFound() {
        showToast('Banco não encontrado. Preencha o nome manualmente.');
    },
});
```

## Seed no provisionamento de tenant

BB e Sicoob são pré-cadastrados em todo tenant novo por serem os bancos
suportados pela integração de API bancária do SindG.
Ver [[2026-05-15_tenant-provisioning-seed]].
