# Migração de Dados Legados para o SindG v2.0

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
