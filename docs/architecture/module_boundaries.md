# Fronteiras de Módulos — SindG-SHZ

Este documento define como os módulos do SindG devem evoluir dentro do monólito modular. A regra principal é simples: cada módulo deve poder mudar sua regra interna sem exigir alteração em módulos não relacionados.

## Objetivo

- Reduzir risco de regressão transversal.
- Diminuir controllers grandes e acoplados.
- Preparar o sistema para microserviços futuros sem distribuir complexidade antes da hora.
- Dar um checklist objetivo para novas features, correções e refatorações.

## Módulos e Responsabilidades

| Módulo | Responsabilidade | Não deve assumir |
| --- | --- | --- |
| SHZ Master | Tenants, usuários SHZ, suporte, providers globais, templates e governança global | Regra operacional diária do sindicato |
| Tenant Core | Dashboard, sessão tenant, feature flags, perfil institucional e configurações gerais | Regras específicas de boleto, CCT ou mala direta |
| Contribuintes e Escritórios | Cadastro operacional, vínculos, qualidade cadastral e contatos | Cálculo financeiro ou emissão bancária |
| Cadastros Base | Cidades, CNAEs, regimes, portes, feriados, bancos, agências e contas | Operações transacionais de arrecadação |
| CCT e Tabelas de Valores | Tipos de contribuição, faixas, valores, vencimentos, versionamento e regras de cálculo | Geração ou baixa de boleto |
| Boletos, Arrecadação e Bancos | Geração, segunda via, cobrança, CNAB, APIs bancárias, extrato e conciliação | Gestão cadastral ampla ou campanhas |
| Comunicação e Mala Direta | SMTP, campanhas, etiquetas, opt-out, filas e logs de envio | Cálculo de boletos ou regra REPIS |
| Relatórios | Consultas analíticas, PDF, CSV e filtros de governança | Escritas operacionais fora de exportação/log |
| Auditoria, LGPD e Segurança | Logs, trilhas, tokens, privacidade, mascaramento e permissões | Regra de negócio dos módulos consumidores |
| Integrações Externas | APIs read-only/versionadas para sistemas terceiros | Escrita em massa sem fluxo próprio e auditoria |

## Camadas Permitidas

### Controller

Responsável por:

- receber HTTP;
- verificar sessão, RBAC e feature flag;
- validar formato básico dos parâmetros;
- chamar service ou repository;
- devolver JSON, redirect ou view.

Não deve:

- concentrar SQL longo;
- calcular regra financeira complexa;
- montar payload bancário inteiro;
- fazer loops grandes de importação/exportação sem delegar para service;
- acessar diretamente módulos externos quando existir provider/service.

### Service

Responsável por:

- regra de negócio;
- orquestração de casos de uso;
- decisões de domínio;
- transações;
- chamadas a providers;
- mensagens operacionais.

### Repository ou Query Service

Responsável por:

- SQL;
- filtros;
- paginação;
- consultas agregadas;
- persistência simples.

Repositories não devem saber sobre HTML, sessão, toast, view ou request HTTP.

### Provider

Responsável por:

- comunicação com banco, SMTP, API pública ou sistema externo;
- autenticação externa;
- normalização de resposta;
- tradução inicial de erro técnico para erro de domínio quando aplicável.

Provider não deve alterar estado de negócio sem passar pelo service do módulo.

## Dependências Permitidas

- Controllers podem chamar services e query services do próprio módulo.
- Services podem chamar repositories do próprio módulo e services compartilhados bem definidos.
- Módulos podem consumir outro módulo apenas por service público, nunca copiando SQL interno.
- Views e JavaScript devem falar com endpoints, não com regras internas.
- Integrações externas devem usar tokens, escopos e logs próprios.

## Dependências a Evitar

- Controller chamando SQL de vários módulos.
- View ou JavaScript reproduzindo regra financeira.
- Módulo bancário alterando cadastro de contribuinte.
- Mala Direta decidindo elegibilidade financeira.
- Relatório fazendo baixa, cancelamento ou alteração operacional.
- SHZ Master escrevendo dados operacionais de tenant sem auditoria clara.

## Checklist para Nova Feature

Antes de implementar:

- Qual módulo é dono da feature?
- A feature exige novo endpoint ou apenas reutiliza API existente?
- Existe service para a regra de negócio ou ela ficaria presa no controller?
- A consulta precisa de repository/query service?
- A feature altera dados sensíveis ou exige auditoria?
- A feature precisa respeitar feature flag, RBAC ou modo suporte?
- Há impacto em LGPD, logs, mascaramento ou exportação?
- Existe teste/smoke mínimo do módulo afetado?

Depois de implementar:

- Rotas não relacionadas continuam funcionando.
- Controller afetado não cresceu com SQL/regra que deveria estar em service.
- Erros para usuário seguem toast/modal/mensagem amigável.
- Logs técnicos mascaram dados sensíveis.
- Documentação do roadmap/feature foi atualizada quando houver mudança funcional.

## Critério para Microserviço Futuro

Um módulo só deve ser candidato a microserviço quando:

- possuir fronteira de domínio estável;
- tiver endpoints/contratos claros;
- tiver baixa dependência direta de tabelas internas de outros módulos;
- tiver testes próprios;
- tiver necessidade real de escala, isolamento operacional ou ciclo de deploy separado.

Até lá, a meta é manter o SindG como monólito modular bem disciplinado.
