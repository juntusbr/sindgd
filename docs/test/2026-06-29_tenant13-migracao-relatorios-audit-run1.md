# 2026-06-29 — Auditoria Tenant 13 e Filtros de Relatórios Run 1

## Escopo
Revisão completa da migração do tenant 13 (`SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA`) após as correções de cidade dos escritórios e revisão dos filtros avançados da Central de Relatórios.

## Scripts
- `tasks/audit_tenant13_migration.php --tenant=13`
- `tasks/fix_tenant13_migration_orphans.php`
- `tasks/audit_relatorios_filters_tenant13.php`

## Correção Aplicada
O contribuinte legado `23050` estava ativo no SCVA, com escritório legado `1` e flags `CKASSISTENCIAL=S`/`CKSINDICAL=S`, mas entrou no SindG sem `id_contador` e sem vínculos de contribuição.

Correção idempotente aplicada:
- `company_id=6420` vinculado ao escritório `external_code=1` (`accountant_id=21`);
- criados 2 vínculos em `company_contribution_types`: Contribuição Patronal e Contribuição Sindical.

Resultado do script:

```json
{
  "tenant_id": 13,
  "company_external_code": "23050",
  "company_id": 6420,
  "accountant_external_code": "1",
  "accountant_id": 21,
  "accountant_linked": 1,
  "contribution_links_created": 2
}
```

## Resultado da Auditoria de Migração

### Cadastros Base
- Cidades: 87/87 ativas, todas legadas.
- CNAEs/atividades: 618/618 ativas, todas legadas.
- Regimes: Simples Nacional, Indefinido e Normal.
- Portes: DEMAIS, EPP, INDEF, ME e MEI.
- Bancos/agências/contas: 3 bancos, 3 agências e 5 contas.

### Contribuições e CCT
- Tipos de contribuição: 2.
  - Contribuição Patronal: `fixed_by_size`, anual.
  - Contribuição Sindical: `progressive`, anual.
- Tabelas de valores/CCT: 135 linhas, exercícios 2010 a 2026, todas ativas.

### Escritórios
- Total: 269.
- Ativos: 229.
- Inativos: 40.
- Com cidade/UF preenchidos: 269/269.
- Cidades distintas: 40.
- Contatos: 452; escritórios com contato: 268.

### Contribuintes
- Total: 23.121.
- Ativos: 6.380.
- Inativos: 16.741.
- Com cidade: 23.121/23.121.
- Com escritório: 23.121/23.121.
- Com regime: 23.121/23.121.
- Com porte: 23.121/23.121.
- Com CNAE quando informado: sem órfãos.
- Sem documentos duplicados detectados.

### Vínculos e Boletos
- Vínculos de contribuição: 46.235.
- Contribuintes com vínculos: 23.120.
- Único contribuinte sem vínculo: `20403`, inativo no legado, `MOTIVO=DUPLICIDADE`, `CKASSISTENCIAL=N` e `CKSINDICAL=N`; portanto compatível com a fonte.
- Boletos migrados: 199.235.
- Boletos pagos: 61.076.
- Cancelados: 16.399.
- Abertos: 121.760.
- Órfãos de contribuinte/tipo: 0.

## Diferenças Conhecidas com o CSV Bruto
- Códigos brutos ausentes no SindG: `13404` e `18712`.
  - Ambos são duplicidades/inaptos no legado e foram consolidados por documento/cadastro equivalente.
- Código extra no SindG: `23787`.
  - Registro não marcado como legado (`is_legacy_import=0`), interpretado como cadastro posterior/manual, não como falha da migração.
- 11 boletos pagos legados com valor original/pago zerado.
  - Mantidos como anomalia histórica do legado; não há órfão nem quebra de vínculo.

## Filtros Avançados de Relatórios

Foi validado que os filtros não ficaram rasos após a mudança contextual.

### UI
Em `views/pages/relatorios.php`, o relatório **Escritórios** mantém:
- Status cadastro;
- Cidade do contribuinte;
- Cidade do escritório;
- CNAE;
- Regime;
- Porte;
- REPIS;
- Mala direta.

Atualização 2026-07-14:
- Em **Escritórios**, o filtro **Status cadastro** foi promovido para o topo da tela, ao lado de **Relatório**, mantendo o mesmo parâmetro `registration_status`.
- A tabela de **Escritórios** foi simplificada para remover Documento, CRC, Status CRC e Status.
- A coluna de contato passa a listar telefone principal e todos os e-mails conhecidos do escritório, combinando e-mail geral e contatos ativos.
- O filtro **REPIS** em **Escritórios** filtra os contribuintes vinculados (`companies.status_repis`), não um atributo do escritório em si. Com `REPIS = Sim`, a listagem considera escritórios com vínculos REPIS e a contagem REPIS reflete esses contribuintes filtrados.

Os chips e labels diferenciam:
- `Cidade do contribuinte`;
- `Cidade do escritório`.

### Smoke com Dados Reais

Filtro base: `ARARAQUARA/SP`.

Resultado de `tasks/audit_relatorios_filters_tenant13.php`:

- Opções de cidade de escritório: 36.
- Relatório Contribuintes por cidade/base Araraquara:
  - 3.235 linhas;
  - 0 linhas fora de Araraquara/SP.
- Relatório Escritórios por cidade do contribuinte Araraquara:
  - 158 escritórios.
- Relatório Escritórios por cidade própria Araraquara/SP:
  - 101 escritórios;
  - 0 linhas fora de Araraquara/SP.
- Relatório Escritórios combinando cidade do contribuinte + cidade do escritório + REPIS + mala direta:
  - 95 escritórios;
  - 0 linhas fora de Araraquara/SP.
- Relatórios financeiros com cidade/base + exercício 2026:
  - Extrato financeiro: 5.122 linhas;
  - Pagamentos: 594 linhas;
  - Em aberto: 4.441 linhas.

## Validações Técnicas
- `php -l tasks/audit_tenant13_migration.php`: OK.
- `php -l tasks/fix_tenant13_migration_orphans.php`: OK.
- `php -l tasks/audit_relatorios_filters_tenant13.php`: OK.
- `php -l app/Controllers/RelatoriosController.php`: OK.
- `php -l views/pages/relatorios.php`: OK.

## Conclusão
A migração do tenant 13 está operacionalmente íntegra para cadastros, escritórios, contribuintes, vínculos, CCT e boletos. A única correção real encontrada nesta revisão foi aplicada. Os filtros avançados de relatórios continuam ricos e respeitam a separação entre cidade/base do contribuinte e cidade do escritório.
