# 2026-04-29 — Fase 6: Fundação de Boletos e Adimplência

## Objetivo
Criar a base financeira mínima para que o REPIS futuro consiga validar adimplência. O SindG não emite certificado; ele passa a manter boletos e baixas auditadas que serão consumidos pelo gatekeeper REPIS na Fase 7.

## Entregas
- Migration `020_billing_compliance_foundation.sql`.
- Tabelas `billing_batches` e `boletos`.
- Controller `BoletoController`.
- Tela operacional `/app/boletos/`.
- APIs:
  - `GET /api/boletos/`
  - `GET /api/boletos/form-data/`
  - `POST /api/boletos/generate/`
  - `PATCH /api/boletos/payment/?id={id}`
  - `PATCH /api/boletos/status/?id={id}`

## Regras
- Geração depende de contribuinte ativo, tipo de contribuição ativo, tabela de valores ativa e conta bancária ativa.
- O valor do boleto vem de `capital_social` aplicado à faixa de `contribution_rates`.
- Baixa manual exige data, valor e justificativa.
- Escritas geram `audit_logs` e espelho no log técnico semanal.
- `contribution_types.is_required_for_certificate` marca obrigações que serão verificadas pelo REPIS Gatekeeper.

## Fora de escopo
- Emissão de certificado no SindG.
- API externa de certificados.
- Remessa/retorno CNAB.
