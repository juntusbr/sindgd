# Migração de Dados Legados para o SindG v2.0

## Status (2026-06-19)

**Concluída — primeira migração real, tenant 13 (SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA)**, a partir do arquivo Access `SCVA.mdb` fornecido pelo sindicato. Confirma o desenho original deste documento na prática:

| Etapa | Status |
|---|---|
| Cidades (87) | ✅ Concluído |
| Regimes/Portes | ✅ Concluído (criado regime "Normal" faltante; siglas de porte ajustadas) |
| Bancos/Agências/Contas (3 bancos, 3 agências, 5 contas — só BB/Caixa/Sicoob) | ✅ Concluído |
| Tipos de Contribuição + CCT (2 tipos, 135 linhas) | ✅ Concluído |
| Escritórios (269) + contatos (452, incl. 184 desdobrados de email_2/3) | ✅ Concluído |
| Textos de boleto (institucional + por tipo de contribuição) | ✅ Concluído |
| CNAE via API de CNPJ (6.330 contribuintes, 284 CNAEs distintos) | ✅ Concluído |
| Contribuintes (6.379 ativos, deduplicados, 49 flagados) | ✅ Concluído |
| Vínculos de contribuição (12.755) | ✅ Concluído |
| Etiquetas de mala direta (2, dimensões pendentes de revisão) + rascunho SMTP | ✅ Concluído |
| Contribuintes inativos (16.741, com proteção contra inativar ativos por engano) | ✅ Concluído |
| `MOVIMENTACOES` (histórico de boletos, 359.800 linhas) | ✅ Concluído — 199.235 migrados (61.076 pagos + 16.399 cancelados + 92.659 abertos de ativos + 29.101 abertos de inativos 2019+, decidido com o sindicato); 160.565 abertos de inativos anteriores a 2019 ficaram de fora (backup do banco antigo) |

Detalhes completos, decisões de mapeamento e desvios do desenho original em `docs/features/2026-06-19_migracao-legado-scva-araraquara.md`. Evidência de validação em `docs/test/2026-06-19_migracao-legado-scva-run1.md`.

### Desvios confirmados em relação ao desenho original deste documento
- **Auditoria**: `audit_logs` não tem coluna `source` (nunca foi implementada) — a rastreabilidade real é via `action = 'CSV_IMPORT'` em `audit_logs`, já gravado automaticamente pelo `CsvImportController::apply()`. O critério de aceite abaixo ("registra `source = 'legacy_migration'`") está desatualizado; manter como referência histórica do desenho, não como verificação literal.
- **Escopo de contribuintes**: migração ficou restrita aos **ativos** (~6.379 de 23.122 totais do legado) — os inativos (~16.743) ficam fora desta rodada, não é uma migração completa de histórico de adimplência/cancelados.
- **Boletos históricos**: confirmado fora de escopo, conforme já previsto aqui.
- **Qualidade de dados**: confirmado uso de `quality_flags`/textos de aviso em `notes` para CNPJ duplicado ou pendente, sem bloquear a importação — alinhado com o desenho original ("Flags de qualidade").

## Contexto

O sindicato opera hoje com um sistema legado (bases identificadas na auditoria: Sicoob, BB, Caixa como bancos ativos; contribuintes, escritórios e histórico financeiro em banco próprio). A migração é uma operação pontual, supervisionada, executada uma única vez por tenant no momento do onboarding.

Diferente da Fase 18 (importação operacional contínua), aqui os dados partem do formato do sistema antigo — estrutura inconsistente, campos divergentes, registros duplicados e referências a bancos descontinuados — e precisam ser mapeados para o schema do SindG v2.0.

## Escopo

### Entidades a migrar
| Entidade legada | Destino SindG | Complexidade |
|---|---|---|
| Empresas / Contribuintes | `companies` | Alta — CNPJ, cidade, CNAE, regime, porte precisam cruzar com base territorial |
| Escritórios / Contadores | `accountants` + `accountant_contacts` | Média |
| Bancos ativos | `banks` (apenas códigos FEBRABAN ativos: 001, 104, 756) | Baixa |
| Agências | `bank_branches` | Baixa |
| Contas correntes | `bank_accounts` | Média — mapear campos CNAB: agreement_code, wallet_code |
| Boletos históricos | `boletos` (status `paid`/`cancelled`) | Alta — nosso_número histórico, datas, valores |
| Cidades da base territorial | `cities` | Baixa — validar code_ibge |
| CNAEs | `activities` | Baixa |
| Regimes | `regimes` | Baixa |
| Portes | `company_sizes` | Baixa |

### Fora do escopo da migração
- Bancos descontinuados (Bamerindus, Banespa, Nossa Caixa) — não migrar
- Boletos em aberto do legado — tratados caso a caso (emitir novo boleto no SindG)
- Histórico de remessas CNAB antigas — arquivar fora do sistema, não importar

## Estratégia

1. **Extração**: Script de leitura do banco legado → CSV intermediário por entidade
2. **Validação**: Cruzar cidades com `cities`, CNAEs com `activities`, validar CNPJs
3. **Pré-visualização**: Relatório de: criados, atualizados, rejeitados, pendentes de revisão manual
4. **Aplicação supervisionada**: Operador revisa pendências antes de confirmar lote final
5. **Flags de qualidade**: Contribuintes com dados fora da base recebem `quality_flag` em vez de serem bloqueados — podem ser corrigidos após migração
6. **Audit trail**: Todo registro migrado grava `audit_logs` com `source = 'legacy_migration'`

## Motor de Migração

Pode reutilizar o motor de importação CSV da Fase 18 como base, adicionando:
- Módulo de mapeamento de campos legados → campos SindG
- Tolerância a dados sujos (não rejeitar por campos opcionais ausentes)
- Relatório de conversão detalhado por entidade

## Impacto Esperado
- Onboarding de tenants sem redigitação manual da base
- Histórico financeiro preservado para REPIS e auditoria jurídica
- Base migrada entra com qualidade flags para saneamento progressivo

## Critério de Aceite
- Nenhum registro alterado sem confirmação do operador
- CNPJs duplicados são reportados e aguardam resolução manual
- Boletos históricos migrados não entram em remessa (já liquidados)
- Relatório final discrimina: criados, atualizados, rejeitados, pendentes por entidade
- `audit_logs` registra `source = 'legacy_migration'` em todos os registros criados
