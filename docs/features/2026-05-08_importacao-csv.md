# Importação CSV de Cadastros (Fase 18)

## Objetivo
Permitir que o `admin_sindicato` importe em lote contribuintes, escritórios contábeis e cadastros operacionais via arquivo CSV, com pré-visualização antes da aplicação, detecção de inconsistências por qualidade e exportação compatível para reimportação.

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
  → validateX() — bulk lookups (cidades, CNAEs, regimes, portes, escritórios, tipos de contribuição)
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

## Tipos Suportados Atuais

| Tipo | Identificador único | Tabela alvo | Inativar ausentes |
|---|---|---|---|
| `contribuintes_completo` | CNPJ | `companies` | Sim |
| `contribuintes_legado` | CNPJ | `companies` | Sim |
| `escritorios_completo` | CPF/CNPJ ou código externo | `accountants` | Sim |
| `escritorios_legado` | CPF/CNPJ ou código externo | `accountants` | Sim |
| `cidades` | nome + UF | `cities` | Não |
| `cnaes` | código CNAE | `activities` | Não |
| `tipos_contribuicao` | descrição | `contribution_types` | Não |
| `cct_tabelas` | tipo + exercício + versão + porte + faixa | `contribution_rates` | Não |

Aliases antigos aceitos pela API para compatibilidade:

| Alias antigo | Tipo atual |
|---|---|
| `contribuintes` | `contribuintes_completo` |
| `escritorios` | `escritorios_completo` |
| `contribuintes_certificados` | `contribuintes_legado` |
| `escritorios_certificados` | `escritorios_legado` |

Tipos removidos do fluxo operacional:

| Tipo removido | Comportamento atual |
|---|---|
| `contribuintes_rf` | Desabilitado até existir suporte XLS/XLSX multiaba para CNPJá/RF. |
| `vinculos_contribuicao` | Não existe como fluxo independente; vínculos são definidos na importação de contribuintes. |
| `regimes` e `portes` | Gerenciados em Cadastros Base, sem importação/exportação CSV dedicada. |

## Regras
- Permissão exclusiva para `admin_sindicato` — operadores não têm acesso.
- Preview é obrigatório; não há aplicação direta sem token.
- Token expira em 1 hora; após expiração o usuário deve refazer o preview.
- Lote de importação limitado a 10.000 linhas e 15 MB por arquivo.
- Linhas com `action = reject` (erros hard) não são aplicadas; se houver qualquer linha com erro, o botão "Confirmar" fica bloqueado.
- `quality_flags` são avisos soft (city_not_found, cnae_not_found etc.) — a linha ainda pode ser aplicada, mas o campo nullable fica NULL.
- Contribuintes novos precisam de vínculo com pelo menos um Tipo de Contribuição, via coluna `Tipos de Contribuição` no CSV ou seleção em lote no preview.
- Atualizações de contribuintes sem a coluna `Tipos de Contribuição` mantêm os vínculos já cadastrados.
- Seleção de Tipos de Contribuição em lote substitui/sincroniza os vínculos das linhas importadas.
- CCT/Tabelas é upsert incremental por tipo, exercício, versão, porte e faixa; linhas ausentes no CSV não apagam faixas existentes.
- Encoding: UTF-8 com ou sem BOM; ISO-8859-1 convertido via `mb_convert_encoding()`.
- Delimitador: detectado automaticamente (`,` ou `;`) contando ocorrências na primeira linha de dados.
- Arquivos temporários ficam em `storage/csv_imports/{tenant_id}/` fora do webroot de resposta direta (`.htaccess Require all denied`).

## Atualizações posteriores
- **2026-05-11** — Validação de CNPJ migrada para `App\Support\Cnpj::validate()` (suporte ao formato alfanumérico IN RFB 2229/2024). Normalização usa `Cnpj::normalize()` no lugar de `preg_replace('/\D/', '')` — preserva letras em CNPJs 2026+. Exportação CSV adicionada (contribuintes, escritórios, cadastros base). Rotas `/api/csv-import/preview/` e `/api/csv-import/apply/` com trailing slash corrigidas. Ver `2026-05-11_cnpj-validacao-unificada.md`.
- **2026-05-21** — Alinhamento de colunas importação × exportação. Exportação de Escritórios passou a ler `accountants.email`/`accountants.phone` (campos diretos) em vez de `accountant_contacts` via JOIN — a importação já gravava nos campos diretos, então o ciclo export→reimport estava quebrado. Todos os demais tipos (contribuintes, cidades, CNAEs, regimes, portes) já estavam simétricos.
- **2026-07-13** — Página simplificada para 8 fluxos canônicos. RF/CNPJá, vínculos avulsos, regimes e portes foram removidos da UI/exportação; aliases antigos simples/certificados seguem aceitos. Vínculo de Tipo de Contribuição passou a ser obrigatório apenas para contribuintes novos. Avisos de linhas foram limitados para não poluir a prévia.

## Arquivos Principais
- `app/Controllers/CsvImportController.php`
- `app/Security/Permissions.php`
- `views/pages/importacao-csv.php`
- `views/layouts/main.php`
- `app/Database/Migrations/046_csv_import_permission.sql`
- `storage/csv_imports/.htaccess`
