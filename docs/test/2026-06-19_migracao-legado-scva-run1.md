# 2026-06-19 — Migração de Dados Legados SCVA (Araraquara) Run 1

## Escopo
Validação da primeira migração real de dados legados (Fase 20), do arquivo Access `SCVA.mdb` para o tenant 13 (SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA). Detalhamento completo de decisões em `docs/features/2026-06-19_migracao-legado-scva-araraquara.md`.

## Ambiente
- Projeto: SindG SHZ dev.
- Tenant: 13 (criado no dia, sem dados prévios, exceto `regimes`/`company_sizes` do provisionamento padrão).
- `mdbtools` extraído localmente via `apt-get download` (sem root) em `/tmp/mdbtools_local`.
- Migration aplicada: `085_bank_accounts_unique_with_agreement.sql`.

## Sintaxe PHP
- `php -l app/Controllers/CsvImportController.php`: OK (após correção de bug).
- `php -l tasks/convert_scva_mdb.php`, `tasks/run_csv_import.php`, `tasks/_csv_import_apply_worker.php`, `tasks/seed_scva_bank_accounts.php`, `tasks/scva_split_accountant_contacts.php`, `tasks/resolve_scva_cnae.php`: todos OK.

## Bugs reais encontrados e corrigidos (pré-existentes, não específicos desta migração)
| Bug | Onde | Impacto |
|---|---|---|
| `CsvImportController::applyMasterData('cidades', ...)` usava coluna `ibge_code`, mas a coluna real em `cities` é `code_ibge` | `app/Controllers/CsvImportController.php` | Qualquer tenant que importasse cidades via CSV teria erro SQL fatal. Corrigido (renomeado em todo o fluxo). |
| `CsvImportController::applyMasterData('regimes', ...)` usava coluna `code`, que não existe em `regimes` | idem | Mesmo efeito — import de regimes via CSV sempre falhava. Corrigido (removido o campo inexistente). |
| `bank_accounts` com `UNIQUE (tenant_id, branch_id, number, digit)` impedia 2 convênios de cobrança na mesma conta corrente (caso real: Caixa) | `app/Database/Migrations/011_master_data_banking.sql` | Bloqueava cenário bancário real e comum. Corrigido via migration `085` (chave ampliada com `agreement_code`), validado sem dependências quebradas. |

## Validações por etapa

| Etapa | Resultado |
|---|---|
| Cidades | 87 criadas, 0 rejeitadas. UF resolvida via cruzamento com dados reais de `CONTRIBUINTES`/`ESCRITORIOS` (63/87 confirmados; 24 default SP, todos confirmados manualmente como municípios paulistas reais). |
| Regimes/Portes | Regime "Normal" criado; siglas de porte conferidas (`INDEF` em vez de `INDEFINIDO`). |
| Bancos/Agências/Contas | 3 bancos (2 reaproveitados do provisionamento padrão, 1 criado), 3 agências, 5 contas — todas BB/Caixa/Sicoob, fiel ao uso real informado pelo sindicato. `boleto_registration_enabled` corrigido para 1 nas 5 contas (erro de criação). |
| Tipos de Contribuição + CCT | 2 tipos criados; 135 linhas de CCT (70 Sindical progressiva + 65 Patronal fixa por porte). Conferido: `aliquot` convertido de pontos percentuais para fração (0,8 → 0,008); `add_amount` usado para valor fixo (não `min_amount`, conforme `CalculationService::calculateFixed()`). |
| Escritórios | 269 criados, 0 rejeitados. Checagem de duplicidade adicional (pós-import, a pedido do usuário): 0 por nome/endereço, 1 por e-mail (códigos 126/138, flagados em `notes`, sem descartar). `email_2`/`email_3` confirmados migrados (139/47, batendo com a fonte) e desdobrados em 184 `accountant_contacts` adicionais sem nome (fiel ao legado). Correção posterior: o MDB tinha cidade por código em `ESCRITORIOS.CIDADE`; o CSV convertido já resolvia para nome textual, mas o mapeamento de importação tratava a coluna `Cidade` de escritórios como `city_code`. Ajustado em `CsvImportCatalog` e aplicado backfill no tenant 13: 269/269 escritórios com cidade preenchida, 40 cidades distintas. |
| Textos de boleto | `tenant_boleto_settings` + `contribution_type_boleto_settings` (2 tipos) preenchidos a partir de `PARAMETROS`, com referência cruzada ao tenant 9 (já validado visualmente pelo usuário antes). `fine_percent`/`monthly_interest_percent` mantidos em 0 (legado não tem essa taxa). Telefone/site/e-mail do tenant 13 completados a partir do legado (estavam em branco). |
| CNAE via BrasilAPI | 6.330 CNPJs consultados, 6.324 com sucesso, 1 não encontrado (CNPJ baixado/inexistente na Receita), 0 falhas de rede. Rodado em background com `delay-ms=250`, cache resumível (`storage/imports/scva/cnae_cache.json`). 284 CNAEs distintos criados em `activities`. |
| Contribuintes | 6.379 ativos (de 23.122 totais do legado; 16.743 inativos fora de escopo). 6.329 com `main_activity_id` (= 6.330 CNPJs resolvidos − 1 não encontrado). 100% com `city_id`, `id_contador`, `regime_id`, `company_size_id`. 49 CNPJs placeholder (45 duplicados + 4 zerados), todos com nota de flag em `notes`, nenhum descartado. Importado em 5 lotes de até 1.500 linhas (limite `MAX_ROWS` do importador). |
| Vínculos de contribuição | 12.755 criados (6.377 Patronal + 6.378 Sindical) em 9 lotes. |
| Etiquetas de mala direta | 2 modelos criados (`mailing_label_templates`), dimensões padrão A4 — unidades do legado (`MS`/`ML`/`DV`/`DH` etc.) não documentadas, não convertidas. Sindicato deve revisar antes de imprimir. |
| SMTP | Rascunho desabilitado (`enabled=0`) em `tenant_smtp_settings` com servidor/porta/usuário do legado; senha não migrada (estava em texto puro no legado, por segurança não foi reaproveitada). |

## Tabelas do `.mdb` avaliadas e descartadas (sem dado de negócio relevante)
`LOTECNAB` (2.037 linhas, remessas CNAB históricas), `SIS_SCRIPT*`, `SIS_MODULO`, `SIS_USUARIO` (vazia), `SIS_TABELA*`, `SIS_SESSAO`, `GR_USUARIOS` (exceto SMTP, já tratado) — metadados internos do software legado, não dados do sindicato.

`XENDERECO` (18.617 linhas): confirmado como backup interno obsoleto do próprio legado, anterior a uma renumeração de `CODIGO` feita pelo próprio sistema antigo — 18.606 dos 18.617 códigos já existem em `CONTRIBUINTES` (94% com nome idêntico); os 7 "órfãos" restantes (por `CODIGO`) já existem em `CONTRIBUINTES` com o mesmo CNPJ, só sob outro `CODIGO`. Estrutura confirma a hipótese: `CANCELADO` é texto livre ("ENCERROU"/"BAIXADA") em vez de data, versão de esquema anterior à atual. Sem dado de negócio novo — descartada.

Com isso, todas as 26 tabelas do `.mdb` foram avaliadas; a única pendência real é `MOVIMENTACOES` (ver roadmap).

## Revisão pós-entrega (run 2, mesma sessão)
- Multa/juros: reanalisado em `MOVIMENTACOES` com amostra maior e separação por `CLASSE`/exercício recente — Patronal recebeu `fine_percent=2`, `monthly_interest_percent=0` (padrão real e consistente em 0-89 dias de atraso); Sindical confirmado em 0%/0% (atraso lá gera nova guia, não multa simples).
- Senha SMTP localizada em `GR_USUARIOS.SENHAEMAIL` e entregue ao usuário fora deste repositório.
- Tag `is_legacy_import` implementada de fato em `companies`, `accountants`, `cities` (migration 087) e `activities` (migration 088), com filtro de UI nas 4 telas correspondentes — validado via chamada direta aos controllers (`legacy_import=1` retornando 6.379/0, `=0` retornando 0/6.379).
- CNAE dos 16.743 contribuintes inativos resolvido preventivamente (13.501 sucesso, 2 não encontrados, 0 falhas após correção de bug de rate limit no script). 334 CNAEs novos exclusivos de inativos criados e flagados em `activities`.
- REPIS: `status_repis=1` ativado nos 6.379 ativos; nova regra em `CompanyController::toggleStatus()` zera `status_repis` ao inativar. Tabela `CERTIFICADO` do legado (8.150 pedidos) analisada e não migrada (94% nunca decidido); os 18 "Emitido" reais documentados em texto na feature doc.
- `XENDERECO` (18.617 linhas) exportado e analisado: confirmado backup interno obsoleto do legado, sem dado novo — descartado.
- `MOVIMENTACOES` (359.800 linhas) migrado para `boletos`: 170.134 inseridos (61.076 pagos + 16.399 cancelados + 92.659 abertos de contribuintes ativos), 0 órfãos, 0 rejeições. Não baixados de inativos (189.666) ficaram de fora por decisão do usuário. Script: `tasks/migrate_scva_movimentacoes.php --apply`.
- **Bug real encontrado e corrigido em `app/Controllers/DashboardController.php`** (afeta todos os tenants): `activeContributorsDrilldown()` filtrava por `status = 1` (atual) em vez de ponto-no-tempo, fazendo todo período histórico mostrar o mesmo número de ativos de hoje. Corrigido para `registered_at <= fim_do_bucket AND (cancelled_at IS NULL OR cancelled_at > fim_do_bucket)`. Mesmo bug existia em `countActiveCompanies()` (card `empresas_ativas`), que nem recebia `$period` — corrigido para usar a mesma regra. Validado com dados reais do tenant 13: série passou de "6.379 fixo todo ano" para uma curva real (6.291 em 2005 → 7.932 em 2015 → 5.558 em 2023 → 6.380 em 2026).
- **Lacuna de dados descoberta ao validar o bug acima**: `cancelled_at` estava `NULL` em todos os 16.741 inativos (template de CSV usado na migração não tinha essa coluna). Backfill via `CANCELADO` do legado: 16.740/16.741 atualizados. Aproveitado para `cancellation_reason` (campo `MOTIVO`, texto livre): 15.290 atualizados.
- **Limitação conhecida, sem correção**: card `boletos_emitidos` subestima anos históricos (2001-2019) em ~8.000-13.000/ano, pois os "não baixados" de inativos (fora de escopo) também não contam como "emitidos". Verificado que `total_arrecadado`/`contribuintes_pagantes` não são afetados (exigem `status` pago, que já está 100% migrado). Decisão de não reimportar para corrigir essa contagem: o custo (190 mil boletos "abertos" fantasmas em telas operacionais) seria maior que o benefício. Pendente de validação com o sindicato.

## Pendências para o sindicato/operador revisar
- 49 contribuintes com CNPJ placeholder (`notes` explica o motivo) — corrigir/mesclar manualmente.
- 1 par de escritórios com e-mail compartilhado (códigos legado 126/138) — confirmar se são entidades distintas.
- Dimensões dos modelos de etiqueta — ajustar para o papel/etiqueta físico real.
- SMTP — inserir senha real e ativar.
- `fine_percent`/`monthly_interest_percent` dos 2 tipos de contribuição — definir taxa real (legado não tinha essa informação estruturada).
- `CK1`-`CK5` (flags do legado) — decisão de mapeamento adiada, sem efeito bloqueante.

## Interpretação
Todas as etapas: `OK`. Nenhuma rejeição (`rejeitados=0`) em nenhum lote de import. Avisos (`document_pending_review`) restritos aos 49 CNPJs placeholder, como esperado.
