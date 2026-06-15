# Importação CSV de Cadastros (Fase 18)

## Objetivo
Permitir que o `admin_sindicato` importe em lote contribuintes, escritórios contábeis e cadastros base (cidades, CNAEs, regimes, portes) via arquivo CSV, com pré-visualização antes da aplicação e detecção de inconsistências por qualidade.

## Entrega
- Migration `046_csv_import_permission.sql` — permissão `tenant.csv.import` inserida e vinculada ao role `admin_sindicato`.
- `app/Security/Permissions.php` — constante `TENANT_CSV_IMPORT = 'tenant.csv.import'` adicionada ao catálogo.
- `app/Controllers/CsvImportController.php` — controller completo com:
  - `page()` — renderiza a view gated por `TENANT_CSV_IMPORT`.
  - `template()` — `GET /api/csv-import/template?type=X` — retorna CSV modelo com cabeçalho correto para o tipo solicitado.
  - `preview()` — `POST /api/csv-import/preview` — recebe upload multipart; normaliza encoding (UTF-8/ISO-8859-1) e BOM; detecta delimitador (`,` ou `;`); valida linhas; salva token JSON em `storage/csv_imports/{tenant_id}/`; retorna resumo + linhas anotadas.
  - `apply()` — `POST /api/csv-import/apply` — lê token; aplica batch (INSERT/UPDATE); deleta token; registra em auditoria.
- `views/pages/importacao-csv.php` — UI de dois passos: upload/seleção de tipo → preview com contadores e tabela de linhas → confirmação com checkbox opcional "inativar ausentes".
- `views/layouts/main.php` — link "Importação CSV" na sidebar, seção Utilitários, visível apenas para usuários com `TENANT_CSV_IMPORT`.
- `storage/csv_imports/.htaccess` — nega acesso HTTP direto à pasta de tokens temporários.
- Rotas registradas em `public/index.php`: `/app/importacao-csv`, `/api/csv-import/template`, `/api/csv-import/preview`, `/api/csv-import/apply`.
- Diretórios físicos criados: `public/app/importacao-csv/`, `public/api/csv-import/template/`, `public/api/csv-import/preview/`, `public/api/csv-import/apply/`.

## Fluxo de Dados

```
[Upload CSV]
     ↓ POST /api/csv-import/preview (multipart)
CsvImportController::preview()
  → normaliza encoding/BOM
  → detecta delimitador
  → mapRows() — associa colunas por nome flexível (alias map)
  → validateX() — bulk lookups (cidades, CNAEs, regimes, portes, escritórios)
              — produz action: create | update | reject
              — anota quality_flags (soft) e errors (hard)
  → summarize() — { total, to_create, to_update, rejected, warnings }
  → saveToken() — grava JSON em storage/csv_imports/{tenant_id}/{uuid}.json (TTL 1h)
  ← { token, type, summary, rows }
     ↓
[Usuário revisa preview, confirma]
     ↓ POST /api/csv-import/apply (JSON: { token, type, inactivate_absent })
CsvImportController::apply()
  → loadToken() — valida existência e TTL
  → applyX() — INSERT ou UPDATE em lote
             — inactivate_absent opcional (UPDATE status=0 WHERE cnpj NOT IN ...)
  → deleteToken()
  → auditLog()
  ← { created, updated, skipped }
```

## Tipos Suportados

| Tipo | Identificador único | Tabela alvo | Inativar ausentes |
|---|---|---|---|
| `contribuintes` | CNPJ | `companies` | Sim |
| `escritorios` | CPF/CNPJ | `accountants` | Sim |
| `cidades` | nome + UF | `cities` | Não |
| `cnaes` | código CNAE | `activities` | Não |
| `regimes` | nome | `regimes` | Não |
| `portes` | nome | `company_sizes` | Não |

## Regras
- Permissão exclusiva para `admin_sindicato` — operadores não têm acesso.
- Preview é obrigatório; não há aplicação direta sem token.
- Token expira em 1 hora; após expiração o usuário deve refazer o preview.
- Linhas com `action = reject` (erros hard) não são aplicadas; se houver qualquer linha com erro, o botão "Confirmar" fica bloqueado.
- `quality_flags` são avisos soft (city_not_found, cnae_not_found etc.) — a linha ainda pode ser aplicada, mas o campo nullable fica NULL.
- Encoding: UTF-8 com ou sem BOM; ISO-8859-1 convertido via `mb_convert_encoding()`.
- Delimitador: detectado automaticamente (`,` ou `;`) contando ocorrências na primeira linha de dados.
- Arquivos temporários ficam em `storage/csv_imports/{tenant_id}/` fora do webroot de resposta direta (`.htaccess Require all denied`).

## Atualizações posteriores
- **2026-05-11** — Validação de CNPJ migrada para `App\Support\Cnpj::validate()` (suporte ao formato alfanumérico IN RFB 2229/2024). Normalização usa `Cnpj::normalize()` no lugar de `preg_replace('/\D/', '')` — preserva letras em CNPJs 2026+. Exportação CSV adicionada (contribuintes, escritórios, cadastros base). Rotas `/api/csv-import/preview/` e `/api/csv-import/apply/` com trailing slash corrigidas. Ver `2026-05-11_cnpj-validacao-unificada.md`.
- **2026-05-21** — Alinhamento de colunas importação × exportação. Exportação de Escritórios passou a ler `accountants.email`/`accountants.phone` (campos diretos) em vez de `accountant_contacts` via JOIN — a importação já gravava nos campos diretos, então o ciclo export→reimport estava quebrado. Todos os demais tipos (contribuintes, cidades, CNAEs, regimes, portes) já estavam simétricos.

## Arquivos Principais
- `app/Controllers/CsvImportController.php`
- `app/Security/Permissions.php`
- `views/pages/importacao-csv.php`
- `views/layouts/main.php`
- `app/Database/Migrations/046_csv_import_permission.sql`
- `storage/csv_imports/.htaccess`
