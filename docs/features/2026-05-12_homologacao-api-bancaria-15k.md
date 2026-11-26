# 2026-05-12 — Fase 15K: Homologação API Bancária

## Objetivo

Formalizar a próxima etapa do ecossistema bancário: validar ponta a ponta as APIs Sicoob e Banco do Brasil com evidências reproduzíveis, indo além de "código implementado".

## Escopo

- Conexão OAuth/token por banco.
- Registro de boletos via API.
- Consulta de status.
- Alteração de vencimento.
- Cancelamento/baixa.
- Webhooks com HMAC válido/inválido.
- Idempotência de webhook.
- Retry queue para falhas transitórias.
- Logs técnicos e `bank_api_logs` com mascaramento.
- Fluxo real pela UI de `/app/boletos/` e `/app/configuracoes/`.

## Arquivos de Referência

- `docs/roadmap/cnab-remessa-retorno-bancario.md`
- `docs/test/README.md`
- `docs/test/2026-05-12_sandbox-setup.md`
- `docs/test/2026-05-12_sandbox-api-run1.md`
- `tasks/test_banking_sandbox.php`

## Decisão

A Fase 15K não adiciona novo produto visível. Ela fecha o ciclo de confiabilidade das integrações bancárias, separando:

- bug de código;
- limitação de sandbox;
- regra operacional do banco;
- pendência de credencial/convênio real.

## Próximo Passo

Executar a matriz de homologação Sicoob x BB e registrar um novo run em `docs/test/`.
