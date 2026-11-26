# Import RF: external_code + Opções em Lote + Sessão + Boleto

**Data:** 2026-07-07

---

## 1. Import contribuintes — external_code (CREATE e UPDATE)

### Problema

O arquivo da Receita Federal não tem coluna "Código". Isso causava dois bugs no `CsvCompanyImportService::apply()` para qualquer tipo de contribuintes que não forneça `external_code`:

- **CREATE:** empresa inserida com `external_code = NULL`. A UI (`CompanyController`) sempre atribui um código sequencial logo após o INSERT; o import não fazia o mesmo.
- **UPDATE:** o SQL `external_code = :external_code` com parâmetro `null` sobrescrevia o código existente de empresas já cadastradas.

### Solução

**`app/Services/CsvCompanyImportService.php`**

| Ponto | Mudança |
|-------|---------|
| CREATE | Após `lastInsertId()`, se `external_code` for vazio, executa UPDATE para atribuir o próximo código sequencial (mesmo padrão de `CompanyController::nextExternalCode()`) |
| UPDATE | SQL alterado para `external_code = COALESCE(:external_code, external_code)` — preserva o valor existente quando o CSV não fornece código |
| Novo método privado | `nextExternalCode(PDO, tenantId)`: `MAX(CAST(external_code AS UNSIGNED))` + 1, filtrando apenas códigos numéricos |

---

## 2. Import contribuintes — Opções em Lote

### Funcionalidade

Na etapa de preview do importador (tipos `contribuintes*` incluindo `contribuintes_rf`), um painel "Opções em lote" aparece acima dos botões de ação com:

- **REPIS ativo para todos os importados** — toggle que força `status_repis = 1` em todas as empresas da leva
- **Tipos de Contribuição** — checkboxes carregados de `/api/contribution-types/`; quando marcados, substituem qualquer valor vindo do CSV e são aplicados a todas as empresas

Ambas as opções são opcionais; se não marcadas, o comportamento padrão (CSV ou sem atribuição) é preservado.

### Arquivos alterados

| Arquivo | Mudança |
|---------|---------|
| `views/pages/importacao-csv.php` | HTML: `#bulkImportOptions` div no card-footer do preview; JS: `loadContributionTypes()`, show/hide por tipo, coleta no body do apply; `contribuintes_rf` adicionado ao `typesWithInactivate` |
| `app/Controllers/CsvImportController.php` | `apply()`: lê `bulk_repis` (bool) e `bulk_contribution_type_ids` (int[]) do body JSON; passa ao service para tipos contribuintes |
| `app/Services/CsvCompanyImportService.php` | `apply()`: nova assinatura `(?bool $bulkRepis, ?array $bulkContributionTypeIds)`; override de `status_repis` quando bulk ativo; novo `syncContributionTypeIds()` que substitui `syncCompanyContributionTypes()` quando IDs em lote estão definidos |

---

## 3. Timeout de sessão — contorno do phpsessionclean

### Problema

O serviço `phpsessionclean` do Debian (systemd timer a cada 30 min) lê `gc_maxlifetime` diretamente do `/etc/php/8.3/fpm/php.ini` (valor: 1440 = 24 min) e apaga arquivos de sessão em `/var/lib/php/sessions` mais antigos que isso. O `ini_set('session.gc_maxlifetime', '21600')` só afeta o GC interno do processo PHP — o script externo ignora completamente.

Resultado: usuários eram desconectados após ~24-54 minutos, não 6 horas.

### Solução

**`app/Core/Session.php`**

- `session_save_path()` aponta para `storage/sessions/` do projeto em vez de `/var/lib/php/sessions`
- O `phpsessionclean` só conhece o caminho do `php.ini`; não toca o diretório customizado
- GC interno reativado: `gc_probability = 1`, `gc_divisor = 100` (1% das requisições) com `gc_maxlifetime = 21600`
- Removido o fallback para `sys_get_temp_dir()` (substituído pelo caminho fixo)
- Diretório `storage/sessions/` criado com `chmod 777` para escrita pelo `www-data`

---

## 4. Modal "Gerar boleto" — exclusão de tipos Caixa

### Problema

`SindGBoletoGenerator.open()` (chamado pelo botão "Gerar boleto" no modal de contribuições) populava o select de tipos de contribuição com `data.contribution_types` sem filtragem, exibindo também os tipos com `caixa_sitcs_enabled = 1` (exclusivos de guias SITCS).

### Solução

**`public/assets/js/boleto_generator.js`** — `open()` agora filtra antes de popular o select:

```javascript
const boletoTypes = (data.contribution_types || []).filter(
    (t) => Number(t.caixa_sitcs_enabled || 0) !== 1
);
```

Alinha com o comportamento de `openBatchModal()` em `boletos.php`, que já aplicava o mesmo filtro.

---

## Arquivos alterados

| Arquivo | Mudança |
|---------|---------|
| `app/Services/CsvCompanyImportService.php` | external_code auto-assign + COALESCE + nextExternalCode() + bulk options apply |
| `app/Controllers/CsvImportController.php` | bulk_repis + bulk_contribution_type_ids no apply() |
| `views/pages/importacao-csv.php` | UI bulk options + typesWithInactivate + RF |
| `app/Core/Session.php` | storage/sessions + gc interno |
| `public/assets/js/boleto_generator.js` | filtro caixa_sitcs_enabled |
| `storage/sessions/` | diretório criado (chmod 777) |
