# Fase 8: Wizard e Saneamento do Cadastro de Contribuintes

## Objetivo
Evoluir o cadastro de Contribuintes para cobrir campos do legado e preparar dados confiáveis para arrecadação, boletos e REPIS.

## Entrega
- Migration `022_contribuintes_operational_profile.sql`.
- Novos campos em `companies`: telefone, três e-mails, CEP, endereço, número, bairro, complemento, data de cadastro, data/motivo de cancelamento, observações e mala direta.
- Wizard em `/app/contribuintes/` com três etapas: identificação, localização e operacional.
- ViaCEP no contribuinte com cidade resolvida obrigatoriamente em `cities`.
- Inativação com motivo obrigatório.
- Tipos de contribuição aplicáveis seguem dinâmicos via `company_contribution_types`.

## Decisões
- `companies` permanece o nome físico da tabela.
- `registered_at` é a data operacional; `created_at` é técnico.
- E-mails de contribuinte não criam usuário, acesso ou permissão.
- Sindical/Assistencial não viram colunas fixas; aparecem quando cadastrados como Tipos de Contribuição.
