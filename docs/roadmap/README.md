# Roadmap e Dívida Técnica

Esta pasta registra o caminho de evolução do SindG-SHZ a partir da auditoria legada em
`docs/ref/Auditoria 0.1 sind Admin.md`, já adaptado às decisões arquiteturais do v2.0:

- SindG é motor de cadastro, arrecadação, conformidade e gatekeeper.
- SindG não emite certificados; certificados pertencem a sistema externo.
- Contribuintes e escritórios não são usuários do Core.
- Escritórios são entidades operacionais de suporte.
- Tipos de Contribuição configuram o molde; CCT configura faixas, valores e vencimentos.
- Baixa manual é exceção/homologação auditada; retorno bancário é o caminho maduro.

Cada item de roadmap deve descrever:
- contexto;
- problema atual;
- proposta de evolução;
- impacto esperado;
- critério de aceite.

## Roadmap Base

| Fase | Tema | Status |
| --- | --- | --- |
| 0 | Fundação SaaS: tenants, usuários, RBAC, limites, auditoria e logs | Entregue |
| 1 | Cadastros Base: cidades, CNAEs, regimes e portes | Entregue |
| 2 | Infraestrutura bancária: bancos, agências e contas | Entregue |
| 3 | Tipos de contribuição e CCT/tabelas de valores | Entregue |
| 4 | Cadastro de Contribuintes estruturado | Entregue |
| 5 | Escritórios como entidade operacional, sem login | Entregue |
| 6 | Boletos e base de adimplência | Entregue |
| 7 | REPIS Gatekeeper interno | Entregue |
| 8 | Wizard legado de Contribuintes e histórico financeiro | Entregue |
| 9 | Arrecadação operacional | Entregue |
| 10 | Help CCT, navegação e polimento legado | Entregue |
| 11 | CalendarService e infraestrutura de feriados | Entregue |
| 12 | Motor de encargos de mora: multa e juros | Entregue |
| 13 | Validação de gaps entre faixas CCT | Entregue |
| 14 | Segunda via e impressão de boletos atualizados | Entregue |
| 15 | CNAB + Ecossistema de Integração Bancária API-First | 15A–15O entregues; 15H (Caixa SIGCB) implementada — pendente homologação com a Caixa |
| 16 | Relatórios financeiros e cadastrais completos | Entregue |
| 17 | Mala direta, etiquetas e comunicação | Entregue |
| 18 | Importação CSV (contribuintes, escritórios, cadastros base) | Entregue |
| 19 | Calendário global lateral (feriados, notas, eventos) | Aberto |
| 20 | Migração de dados legados para o SindG v2.0 | Aberto |
| 24 | Módulo de auditoria do tenant (filtros, diff de snapshots, exportação) | Entregue — consulta tenant-scoped, filtros, detalhes e CSV |
| 25 | Documentação da API — OpenAPI 3.x + renderização interativa | Aberto — doc atual é tabela markdown mantida à mão |
| 21 | Integração externa de certificados | Futuro |
| 22 | Solicitações de alteração cadastral (via portal externo) | Futuro — escopo da integração externa |
| 23 | LGPD, privacidade e governança de dados | Documentado; implementação por milestones |
| 15M | Mensagens amigáveis para erros bancários BB/Sicoob | Entregue |
| 15N | Fundação Bolepix BB/Sicoob | Entregue |
| 15O | Conciliação automática por extrato bancário | Entregue |
| 15P | Painel SHZ de gerenciamento de providers bancários | Entregue |

## Próxima Ordem Sugerida

1. ~~Implementar importação CSV com saneamento e inativação por ausência.~~ ✓ Fase 18 entregue.
2. ~~Criar conta sandbox separada para BB Extratos, se quisermos retestes recorrentes sem mexer na conta BB de Cobrança.~~ ✓ Entregue com `bank_account_id=7`.
3. ~~Planejar/implementar PIX/Bolepix como boleto híbrido.~~ ✓ Fundação 15N entregue.
4. ~~Planejar/implementar conciliação automática por extrato bancário.~~ ✓ Fundação 15O entregue.
5. ~~Evoluir Mala Direta para campanhas digitais, SMTP/fila e opt-out.~~ ✓ Motor de e-mail entregue; PDF nativo, bounces por webhook/API transacional e métricas avançadas seguem futuros. POP/IMAP/caixa de entrada ficam fora do escopo permanente.
6. ~~Implementar Caixa SIGCB SOAP/XML (Fase 15H).~~ ✓ `CaixaSigcbProvider` implementado e testado em homologação (jun/2026). Pendente: autorização da Caixa para INCLUI_BOLETO no convênio de testes, depois homologação formal e virada para produção. CNAB 240 de contingência (`CaixaCnab240Provider`) ainda pendente.
7. ~~Implementar fundação de template de boleto por tenant.~~ ✓ Catálogo global SHZ + escolha por tenant entregues; novas variações seguem sob demanda.
8. ~~Implementar envio de boletos por e-mail usando o SMTP/worker já existentes.~~ ✓ Milestone 1 entregue: envio individual e em lote (filtro ativo), permissão `tenant.boletos.email`, log em `boleto_email_logs`, link da segunda via no corpo do e-mail.
9. Implementar solicitações de alteração cadastral.
10. Preparar integração consultiva com sistema externo de certificados.
11. Planejar homologação fina CNAB/API por manual, convênio real e certificado.
12. Executar milestones de LGPD: inventário de dados, mascaramento, retenção, avisos em campos livres e fluxo de titulares.
13. Mapear lacunas de log/entrypoints físicos: endpoints registrados no router que ainda podem retornar 404 direto do Apache sem passar por `Logger::write()`.
14. Criar spec OpenAPI 3.x em `docs/api/openapi.yaml` (Fase 25) e servir Scalar em `/admin/shz/api-docs/`; prerequisito para integrações externas das Fases 21 e 22.

## Entregas Incrementais Recentes

- 2026-06-11: Caixa SIGCB — `CaixaSigcbProvider` implementado (INCLUI/CONSULTA/BAIXA/ALTERA via SOAP/XML); front-end de configuração atualizado para ambiente `testing` e labels Caixa-específicos; documentação completa em `docs/test/` e `docs/roadmap/caixa-sigcb-soap-cnab.md`.
- 2026-06-12: Caixa SIGCB hardening — migration 077 adiciona `environment=testing` e amplia `pix_location_id`; provider Caixa passa a usar certificado cadastrado quando houver, bloqueia pagador sem CPF/CNPJ válido, preserva URL QR Code sem truncamento e traduz erros SIBAR/SIGCB com código bancário estruturado.
- 2026-06-11: Guard de permissões do Modo Suporte para garantir que `super_admin` enxergue botões novos ligados a permissões tenant recém-criadas.
- 2026-06-11: Envio de boletos por e-mail com consolidação opcional por escritório, mantendo link público e log individual por boleto.
- 2026-06-10: Corrigido entrypoint físico de upload de logo institucional e registrada pendência de mapear rotas que escapam do log por 404 do Apache.
- 2026-06-09: Dashboard de governança com filtros por período, contribuintes pagantes e drilldowns.
- 2026-06-09: Boletos por escritório, exercícios CCT elegíveis e bloqueio de geração sem CCT ativa.
- 2026-06-09: Auditoria do tenant ativada com filtros, detalhes de snapshots e exportação CSV.
- 2026-06-09: Diagnóstico de geração de boletos para identificar contribuintes associados ao tipo/exercício que estão com boleto, sem boleto ou sem valor CCT aplicável.
- 2026-06-09: Arrecadação com governança por carteiras, filtros por escritório/contribuinte/cidade, KPIs complementares e abas por escritório/cidade.

## Itens Detalhados

- [Validação de gaps entre faixas CCT](validacao-gaps-faixas-cct.md)
- [Segunda via e impressão de boletos atualizados](segunda-via-boletos-atualizados.md)
- [Template de boleto por tenant](template-boleto-tenant.md)
- [CNAB, remessa, retorno e conciliação bancária](cnab-remessa-retorno-bancario.md)
- [Caixa SIGCB SOAP/XML e CNAB 240](caixa-sigcb-soap-cnab.md)
- [Atenção: Homologação Bancária e Produção](atencao-homologacao-bancaria-producao.md)
- [Atenção: Rotas amigáveis, `.htaccess` e 404 personalizado](atencao-rotas-amigaveis-apache.md)
- [Extrato Bancário BB/Sicoob](extrato-bancario-bb-sicoob.md)
- [Relatórios financeiros e cadastrais](relatorios-financeiros-cadastrais.md)
- [Engine de Comunicação — Mala Direta](engine-mala-direta.md)
- [Envio de boletos por e-mail](envio-boletos-email.md)
- [Importação e exportação CSV](importacao-csv-saneamento.md)
- [Migração de dados legados](migracao-dados-legados.md)
- [Solicitações de alteração cadastral — via integração externa](solicitacoes-alteracao-cadastral.md)
- [Histórico de certificados externos](historico-certificados-externo.md)
- [Consulta fiscal avançada: IE e NIRE](consulta-fiscal-ie-nire.md)
- [Logger por canal/módulo](logger-canais-modulos.md)
- [Renomeação física de `companies` para `contribuintes`](renomeacao-fisica-companies-contribuintes.md)
- [Proteção e versionamento de tabelas CCT usadas](protecao-versionamento-tabelas-cct.md)
- [Calendário global lateral](calendario-global-lateral.md)
- [Impressão de cheques do legado](impressao-cheques-legado.md)
- [LGPD, privacidade e dados sensíveis](lgpd-privacidade-dados-sensiveis.md)
- [Módulo de auditoria do tenant](modulo-auditoria-tenant.md)
- [Documentação da API — OpenAPI 3.x](documentacao-api-openapi.md)

## Decisões Diferentes do Legado

- A regra legada de e-mail de escritório ganhar acesso automático foi removida.
- REPIS no SindG valida elegibilidade, mas não emite certificado.
- Certificados ficam como integração externa futura.
- IE e NIRE seguem manuais até existir fonte fiscal confiável.
- A tabela física `companies` permanece documentada como detalhe interno enquanto a linguagem de produto é Contribuintes.
