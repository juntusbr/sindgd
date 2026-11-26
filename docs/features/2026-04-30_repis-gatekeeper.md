# 2026-04-30 — Fase 7: REPIS Gatekeeper

## Objetivo
Implementar o REPIS como validador interno de elegibilidade. O SindG não emite certificado; ele informa se o contribuinte está apto ou inapto a solicitar certificado em sistema externo.

## Entregas
- Migration `021_repis_gatekeeper.sql`.
- Tabelas `repis_settings`, `repis_allowed_company_sizes` e `repis_authorizations`.
- Serviço `ComplianceService`.
- Controller `RepisController`.
- Tela operacional `/app/repis/`.
- APIs:
  - `GET /api/repis/`
  - `GET /api/repis/form-data/`
  - `POST /api/repis/settings/`
  - `POST /api/repis/validate/`
  - `POST /api/repis/validate-batch/`
  - `POST /api/repis/override/?id={id}`

## Regras
- Portes elegíveis são configuráveis por tenant.
- Sem porte configurado, o contribuinte fica inapto.
- O motor valida cadastro estruturado, base territorial/econômica e boletos pagos.
- Somente contribuições com `is_required_for_certificate = 1` entram na adimplência REPIS.
- Quando houver débito, o snapshot REPIS deve indicar o boleto relacionado, com protocolo, status, vencimento, valores e ação de impressão/segunda via quando o boleto estiver em aberto ou parcial.
- Override manual exige justificativa e auditoria.
- `authorization_hash` é interno nesta fase.

## Fora de escopo
- Emissão de certificado no SindG.
- API externa pública ou tokenizada.
- CNAB/remessa/retorno bancário.
