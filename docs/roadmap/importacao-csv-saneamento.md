# Importação e Exportação CSV

## Status: Fase 18 — Importação entregue

## Contexto
Funcionalidade operacional permanente para manutenção de bases grandes via planilha. Distinto da Fase 20 (migração legada pontual): aqui os dados já estão no formato SindG e o fluxo é parte do dia a dia do operador.

## Entregue (Fase 18)

### Importação CSV
- Contribuintes, escritórios e cadastros base (cidades, CNAEs, regimes, portes)
- Validação por linha: CNPJ (dígitos verificadores), cidade, CNAE, regime, porte, escritório
- Pré-visualização obrigatória antes de aplicar — ação por linha: inserir / atualizar / rejeitar
- `quality_flags` para divergências soft (city_not_found, cnae_not_found etc.) — linha aplica, campo fica NULL
- Inativação de ausentes opcional e explícita (checkbox confirmado pelo usuário no preview)
- Token de sessão com TTL de 1 hora — re-upload necessário após expiração
- Detecção automática de encoding (UTF-8/ISO-8859-1) e delimitador (`,` ou `;`)
- Lote gera `audit_logs` e log técnico por tenant
- Permissão exclusiva: `tenant.csv.import` — somente `admin_sindicato`
- Feature doc: `docs/features/2026-05-08_importacao-csv.md`

## Pendente (Futuro)

### Exportação CSV
- Contribuintes (com filtros: cidade, CNAE, regime, porte, escritório, status, adimplência)
- Escritórios
- Cadastros base: cidades, CNAEs, regimes, portes
- Mesmo mecanismo de exportação auditada já usado em Relatórios e Mala Direta

## Impacto Esperado
- Manutenção de bases grandes sem acesso técnico ao banco
- Exportação para auditoria externa, sincronização com planilhas do sindicato
- Reduz erro manual em atualizações em lote
