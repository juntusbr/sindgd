# Cadastros Fundamentais e Master Data Tenant

## Fonte funcional
Este documento consolida os cadastros identificados na auditoria legada registrada em `docs/ref/Auditoria 0.1 sind Admin.md`.

A versão em PDF na mesma pasta é referência visual complementar. A fonte textual principal para campos, regras e dependências é o Markdown.

## Princípio de escopo
Todos os cadastros operacionais descritos aqui pertencem ao tenant. Usuários do sindicato gerenciam esses dados conforme RBAC. A SHZ pode apoiar em modo suporte, mas ações feitas por suporte devem manter o tenant afetado e preencher `audit_logs.impersonated_by`.

O backend não deve aceitar `tenant_id` vindo do front-end em rotas operacionais. O escopo deve ser derivado da sessão.

## Perfil institucional do sindicato

O perfil institucional do tenant (`tenants`) separa dados operacionais do sindicato e dados estruturais controlados pela SHZ:

- O sindicato, com `tenant.settings.manage`, pode editar nome institucional/fantasia, endereço, contatos, site, e-mail institucional, e-mail de contribuições, código sindical e logos de sistema, relatórios e boletos.
- A SHZ controla CNPJ legal do tenant, subdomínio, status, features/módulos, limites comerciais, vigência do acesso (`tenant_limits.subscription_expires_at`) e ajustes estruturais. Essas alterações são operações de plataforma e devem ser auditadas.
- O subdomínio é o endereço operacional do SindG, não o site público do sindicato.
- O CNPJ do sindicato identifica o beneficiário em documentos financeiros e deve aparecer em boletos/relatórios, mas sua alteração não fica no fluxo de autoatendimento do sindicato.
- `logo_boleto` tem prioridade nos boletos; se vazio, o sistema usa `logo_report` e depois `logo`.

A aba **Boletos e Textos** do Institucional guarda a carta/informativo do boleto por tenant e por tipo de contribuição. Ela cobre cabeçalho complementar, rodapé institucional, texto antes da área de valores, texto de multa/juros, texto após a tabela e a chamada operacional exibida nas instruções bancárias. As quatro instruções curtas de `contribution_types.instruction_1..4` continuam existindo, mas têm outro papel: são instruções do cedente/banco na ficha bancária, não o conteúdo institucional longo do sindicato.

A segunda via imprimível usa template A4 no padrão legado: cabeçalho institucional, tabela de valores da CCT, comprovante de entrega e ficha de compensação. A tabela impressa vem da versão ativa mais recente de `contribution_rates` para o tipo/exercício; dados bancários como linha digitável e código de barras só aparecem quando já retornados/persistidos pelo banco.

## As 12 entidades cadastrais

| Entidade | Finalidade | Status atual |
| --- | --- | --- |
| `companies` | Contribuintes, entidade central de conformidade, arrecadação e certificados. A tabela física atual permanece `companies` como detalhe interno do schema. | Evoluída (Fase 4 — 2026-04-28) |
| `accountants` | Escritórios de Contabilidade como entidades operacionais de suporte, sem login no Core. | Implementada (Fase 5 — 2026-04-29) |
| `cities` | Municípios da base territorial do sindicato. | Implementada (Fase 1 — 2026-04-28) |
| `activities` | CNAEs representados pelo sindicato. | Implementada (Fase 1 — 2026-04-28) |
| `regimes` | Regimes de apuração tributária usados em filtros fiscais e financeiros. | Implementada (Fase 1 — 2026-04-28) |
| `company_sizes` | Portes do contribuinte usados em REPIS, pisos e contribuição. | Implementada (Fase 1 — 2026-04-28) |
| `banks` | Bancos homologados para arrecadação e retorno bancário. | Implementada (Fase 2 — 2026-04-28) |
| `bank_branches` | Agências vinculadas a bancos. | Implementada (Fase 2 — 2026-04-28) |
| `bank_accounts` | Contas correntes, convênios, carteiras e parâmetros de integração bancária. | Implementada (Fase 2 — 2026-04-28; paridade legado — 2026-05-05) |
| `contribution_types` | Tipos de contribuição, como Sindical, Assistencial, Confederativa, Associativa e Reversão Patronal. | Implementada (Fase 3 — 2026-04-28) |
| `contribution_rates` | Tabelas de valores por exercício, faixa de capital social, alíquota e limites. | Implementada (Fase 3 — 2026-04-28) |
| `boletos` | Títulos financeiros que materializam adimplência por contribuinte, contribuição e exercício. | Implementada (Fase 6 — 2026-04-29) |
| Arrecadação | Camada operacional de consolidação, inadimplência, lotes, pagamentos e exportação sobre `boletos`. | Implementada (Fase 9 — 2026-04-30) |
| Relatórios | Central gerencial de relatórios financeiros e cadastrais, com exportação CSV auditada. | Implementada (Fase 16 — 2026-05-06) |
| Mala Direta | Segmentação de contribuintes para comunicação física, CSV e etiquetas imprimíveis. | Implementada (Fase 17 — 2026-05-07) |
| `repis_authorizations` | Autorizações/validações REPIS internas, sem emissão de certificado pelo SindG. | Implementada (Fase 7 — 2026-04-30) |

## Entidades e regras principais

### Contribuintes, `companies`
Contribuintes são a entidade central do sistema. A auditoria define o cadastro como validador de acesso e conformidade para certificados. A nomenclatura de produto deve ser sempre "Contribuintes"; `companies` é apenas o nome técnico legado da tabela física.

Campos funcionais esperados:
- identificação formal: código interno, CNPJ, NIRE, razão social, nome fantasia, inscrições estadual e municipal;
- enquadramento: capital social, porte do contribuinte e regime de apuração;
- CNAEs: atividade principal e secundárias;
- contribuições aplicáveis: lista dinâmica baseada em `contribution_types`, como Sindical, Assistencial, Confederativa, Associativa e Reversão Patronal;
- status ativo/inativo e arquivamento por soft delete (`deleted_at`);
- endereço, cidade, UF derivada de `cities`, CEP, telefone, até três e-mails, data de cadastro, data/motivo de cancelamento, observações, mala direta e vínculo com escritório de contabilidade.

Regras:
- CNPJ identifica o contribuinte e será chave para integração com portal externo.
- IE e NIRE permanecem manuais nesta fase: IE depende de fontes estaduais/SEFAZ/SINTEGRA e NIRE depende de Junta Comercial, fora do escopo da consulta pública simples por CNPJ.
- Capital social alimenta o cálculo de contribuições por tabela de valores.
- Capital social deve ser exibido com máscara monetária brasileira para reduzir erro de digitação; o backend persiste decimal normalizado.
- Cidade e CNAE validam base territorial e econômica.
- Contribuinte fora da base territorial ou econômica deve receber flag de qualidade e pode ter certificado bloqueado.
- Alterações sensíveis feitas via portal não devem sobrescrever o cadastro base imediatamente. Devem gerar solicitação de alteração cadastral para aprovação.
- A criação manual no Core deve usar cidade, CNAE principal, regime e porte ativos do tenant.
- Contribuintes legados sem vínculos estruturados permanecem listáveis e recebem `quality_flags` para revisão.
- Tipos de contribuição aplicáveis são dinâmicos via `company_contribution_types`, não colunas fixas.
- Contribuinte é a entidade que deve pertencer obrigatoriamente à base territorial do sindicato. O `city_id` deve apontar para uma cidade ativa em `cities`.
- CEP no contribuinte é facilitador de preenchimento via ViaCEP, mas a validação jurídica continua sendo o `city_id` interno.
- E-mails do contribuinte são dados de comunicação; não criam usuários, sessões, permissões ou acesso externo.
- `registered_at` é a data operacional do cadastro; `created_at` é somente trilha técnica.

### Escritórios, `accountants`
Escritórios centralizam a organização de contribuintes vinculados, comunicação operacional e relatórios analíticos. Eles são entidades cadastrais do tenant, não usuários do SindG.

Campos funcionais esperados:
- documento e tipo de documento, com suporte a CNPJ, CPF ou não informado;
- razão social, nome fantasia, endereço, cidade, UF e CEP;
- responsável técnico;
- CRC opcional (`crc_number`) e situação operacional do CRC (`crc_status`);
- observações internas;
- múltiplos contatos em `accountant_contacts`, com nome, e-mail, telefone, função de contato, principal e status.

Regras:
- E-mail de contato é apenas dado cadastral e de comunicação.
- Escritório não autentica no Core, não cria sessão e não recebe permissões.
- Nenhum payload de escritório deve aceitar `user_id`, `permission`, `role`, `cl` ou equivalente.
- Vínculo com contribuinte é operacional, via `companies.id_contador -> accountants.id`.
- Documento do escritório aceita CNPJ ou CPF. CNPJ pode usar consulta auxiliar BrasilAPI; CPF recebe apenas máscara e validação local.
- Consulta por CNPJ em escritório é facilitadora de preenchimento, não fonte de verdade jurídica.
- CRC é atributo informativo do responsável técnico. O escritório pode ser cadastrado parcialmente sem CRC.
- `crc_status = unknown` é o padrão quando não houver validação ou informação completa.
- CRC não é chave única; duplicidade ou ausência não deve bloquear cadastro.
- A cidade do escritório pode estar fora da base territorial do sindicato; o enquadramento sindical depende do estabelecimento do contribuinte, não do prestador contábil.
- CEP em escritório é facilitador de preenchimento de endereço e comunicação, sem bloqueio territorial.
- Escritório inativo permanece como histórico dos contribuintes vinculados, mas não deve ser selecionado em novas vinculações.
- Escritório arquivado usa soft delete (`deleted_at`), sai de listas operacionais e é emitido como `status=0` para integrações externas.
- Exclusão física só é permitida quando não houver contribuintes vinculados; caso contrário, usar status inativo.

### Cidades, `cities`
Cidades delimitam a base territorial e a jurisdição da CCT.

Campos mínimos:
- código interno ou código IBGE;
- CEP de referência operacional;
- nome do município;
- UF;
- status.

Regras:
- O cadastro de contribuinte deve consumir cidade por seletor, não texto livre.
- O CEP de referência é auxiliar de preenchimento via ViaCEP e não representa faixa, cobertura ou limite territorial.
- Contribuinte importado com cidade fora da base deve receber flag de qualidade.
- Certificados podem ser bloqueados quando a cidade não pertencer à base territorial.

### Atividades, `activities`
Atividades representam o catálogo de CNAEs atendidos pelo sindicato.

Campos mínimos:
- código CNAE;
- descrição;
- status.

Regras:
- O cadastro de contribuinte deve validar CNAEs contra essa tabela.
- CNAE fora da base econômica deve gerar alerta de contribuinte fora da categoria.
- Emissão de certificados pode ser bloqueada para CNAE não representado.

### Regimes, `regimes`
Regimes padronizam o enquadramento tributário.

Campos mínimos:
- nome ou descrição;
- status.

Regras:
- Contribuinte deve ter regime obrigatório.
- Tipos de contribuição podem filtrar aplicabilidade por regime.
- Alterar o nome do regime deve refletir nos vínculos por ID, sem quebrar contribuintes ou regras financeiras.

### Portes, `company_sizes`
Portes classificam contribuintes para REPIS, pisos e contribuição.

Campos mínimos:
- sigla;
- nome;
- ordem de impressão;
- status.

Regras:
- Contribuinte deve ter porte obrigatório.
- Tipos de contribuição podem filtrar aplicabilidade por porte.
- A ordem de impressão controla a sequência dos portes na tabela de valores do boleto.
- Alteração de porte pode exigir reanálise de certificados REPIS do exercício corrente.
- Porte com contribuinte ou regra vinculada não deve ser excluído fisicamente.

### Bancos, `banks`
Bancos representam instituições homologadas para arrecadação.

Campos mínimos:
- nome do banco;
- código FEBRABAN;
- logo global aplicada pela SHZ na ficha bancária do boleto;
- status.

Regras:
- Retornos bancários devem usar o banco para direcionar processamento.
- Banco é raiz da hierarquia banco, agência e conta.
- A logo do banco no boleto é governança global da SHZ e vem do catálogo por código FEBRABAN (`BankProviderRegistry::defaultLogoPath()`). O tenant não edita logo em Cadastros Base; ele mantém apenas nome/FEBRABAN para sua hierarquia banco, agência e conta.

### Agências, `bank_branches`
Agências pertencem a bancos.

Campos mínimos:
- banco;
- número ou nome da agência;
- dígito;
- contato e telefone da unidade;
- status.

Regras:
- Agência deve sempre pertencer a um banco do mesmo tenant.
- Contas correntes dependem de agência.
- Agência guarda apenas dados físicos/comerciais. Convênio, carteira, variação e sequenciais não pertencem à agência.

### Contas correntes, `bank_accounts`
Contas bancárias definem destino de verbas e contrato de integração bancária.

Campos mínimos:
- agência;
- número da conta e dígito;
- convênio ou código do cedente;
- carteira, variação e sequenciais operacionais de lote/boleto;
- finalidade interna;
- tipo da conta: conta corrente, aplicações ou sem uso;
- flag de registro bancário de boletos;
- configuração Bolepix: habilitação, chave Pix, tipo da chave e expiração operacional;
- status.

Regras:
- Finalidade interna não é Tipo de Contribuição. Tipos de Contribuição continuam em Cadastros Base e apontam para uma conta por `bank_account_id`.
- Tipo de contribuição deve apontar para conta compatível.
- Conta marcada como `Sem uso` não deve aparecer em novos vínculos operacionais nem em remessas CNAB.
- Remessa CNAB exige conta ativa e flag "Registrar boletos desta conta no banco".
- Bolepix só é solicitado para boletos API quando a conta tiver "Gerar QR Code Pix" ativo; contas sem Bolepix seguem no fluxo de cobrança tradicional.
- Remessas devem agrupar boletos por conta corrente.
- Retornos bancários devem atualizar pagamentos conforme protocolo e conta.
- A separação v2.0 corrige o híbrido do legado: parâmetros de integração bancária ficam na conta contratada, permitindo múltiplas contas na mesma agência.
- Impressão de cheques é comportamento legado e não faz parte do escopo operacional atual.

### Feriados, `holidays`
Feriados alimentam o `CalendarService`, usado para calcular vencimentos efetivos em dia útil bancário.

Regras:
- Feriados nacionais são globais (`tenant_id IS NULL`) e podem ser sincronizados por fonte externa.
- Feriados municipais são cadastrados manualmente na aba Feriados de `/app/master-data/`, sempre vinculados a cidade ativa do tenant.
- A aba permite filtrar por ano, município da base, escopo e texto.
- Feriados municipais importados por API podem ser corrigidos pelo operador; ao editar, passam a registrar origem `manual_override`.
- Ao criar, editar ou excluir feriado municipal, o sistema limpa o cache do `CalendarService`.
- A geração de boletos usa a cidade do contribuinte para aplicar feriado municipal e prorrogar vencimento quando necessário.

### Tipos de contribuição, `contribution_types`
Tipos de contribuição são o molde das cobranças.

Campos mínimos:
- sigla ou código;
- descrição;
- regimes aplicáveis;
- portes aplicáveis;
- conta corrente;
- status.

Regras:
- O contribuinte só deve receber cobranças compatíveis com seu regime e porte.
- Desativar um tipo impede novos lançamentos, mas não remove lançamentos existentes.
- Tipos usados em boletos devem preservar histórico financeiro.
- A gestão operacional fica em `/app/master-data/`, aba Tipos de Contribuição.
- Escritas exigem `tenant.cct.create`; leitura exige `tenant.feature.contribution_types`.
- A conta corrente, regimes e portes devem pertencer ao mesmo tenant da sessão.
- No v2.0, Tipos de Contribuição não guardam faixas ou valores: eles configuram o molde, conta bancária, estratégia de cálculo, enquadramento e instruções de boleto.
- A aba de Tipos de Contribuição deve permitir leitura rápida dos vínculos por **Detalhes**, especialmente regimes e portes aplicáveis, para evitar que o operador precise abrir edição apenas para auditar o enquadramento.
- Em Tipos de Contribuição, ausência de seleção em regimes/portes significa **sem restrição**. Novos regimes/portes ativos passam a ser elegíveis automaticamente. Isso não cria valores de cobrança: cada porte/faixa que deve aparecer em boleto precisa ter linha correspondente em CCT (`contribution_rates`) para o exercício.
- Quando o tipo possui restrição explícita de regime/porte, novos regimes/portes cadastrados depois não devem ser incluídos automaticamente. A UI deve exibir aviso consultivo para revisar tipos restritos, evitando cobrança indevida.
- O detalhe de Tipos de Contribuição também deve exibir a cobertura CCT já cadastrada para o tipo, separando claramente "quem é elegível" de "quem já possui valor/descrição/vencimento em `contribution_rates`".
- A cobertura CCT no detalhe deve ficar em bloco retrátil, com filtro de exercício no padrão pesquisável do sistema e filtro local de status, porque a lista pode crescer muito ao longo dos anos.
- Ao criar um novo Tipo de Contribuição, o operador pode ativá-lo em massa nos contribuintes ativos elegíveis. A ação grava vínculos em `company_contribution_types`, respeitando filtros de regime e porte do tipo, mas não cria boletos nem linhas CCT.
- A aba também oferece ação em massa para aplicar/remover o tipo dos contribuintes elegíveis depois da criação, com auditoria. Boletos já gerados não são alterados por essa ação.
- Percentuais oficiais de mora ficam no tipo: `fine_percent` para multa fixa e `monthly_interest_percent` para juros mensal pro-rata. As instruções impressas no boleto são apenas texto operacional e não devem ser interpretadas como regra de cálculo.

### Tabelas de valores, `contribution_rates`
Tabelas de valores são o motor de cálculo por exercício. Tecnicamente, cada registro em `contribution_rates` é uma **linha CCT**; a tabela completa é o conjunto de linhas com o mesmo tipo de contribuição, exercício e versão.

Campos mínimos:
- exercício;
- tipo de contribuição;
- valor inicial e final da faixa;
- alíquota;
- parcela adicional ou dedução;
- valor mínimo e máximo;
- versão/status.
- descrição impressa da linha, usada na tabela do boleto.

Regras:
- O cálculo deve localizar a faixa do capital social do contribuinte.
- Fórmula-base: `(capital_social * aliquota) + parcela`.
- Limites mínimo e máximo da CCT devem ser respeitados.
- Tabela já usada para gerar boleto não deve ser editada. Alterações devem criar nova versão ou valer para exercício futuro.
- A gestão operacional fica em `/app/cct/` usando `contribution_rates` como fonte correta.
- Para tipos fixos por porte, cada porte que deve aparecer na tabela impressa do boleto precisa de uma linha CCT própria dentro do mesmo tipo/exercício/versão.
- A tela `/app/cct/` agrupa linhas por tipo/exercício/versão e oferece filtros locais por busca, tipo, exercício pesquisável, versão, status, uso e alertas para facilitar manutenção de tabelas longas.
- `range_end = NULL` representa faixa sem teto.
- Faixas do mesmo tipo, exercício e versão não podem se sobrepor.
- Gaps entre faixas progressivas são detectados e exibidos como alerta consultivo em `/app/cct/`; nesta fase eles não bloqueiam salvamento nem geração.
- O endpoint antigo `/api/cct/` e a tabela antiga `cct_rules` foram removidos. Novos fluxos usam `contribution_rates`.

### Estratégias oficiais de cálculo
Nesta etapa do SindG, existem apenas duas estratégias oficiais de cálculo para Tipos de Contribuição:

| Estratégia | Uso canônico | Como a CCT deve ser preenchida |
| --- | --- | --- |
| `fixed_by_size` — Fixo por porte | Contribuições com valor fechado por porte/categoria. Exemplo legado: **Contribuição Patronal/Assistencial** por ME, EPP, DEMAIS, MEI ou autônomo. | Uma linha CCT por porte/categoria no mesmo tipo, exercício e versão. O campo principal de cobrança é `add_amount` como valor fixo do boleto. |
| `progressive` — Progressivo por capital social | Contribuições com faixas de capital social, alíquota, parcela, mínimo e máximo. Exemplo legado: **Contribuição Sindical** progressiva por capital social. | Linhas CCT por faixa de capital social. O cálculo usa `(capital_social * aliquot) + add_amount`, respeitando `min_amount` e `max_amount`. |

Não criar novas estratégias sem caso real homologado. Casos como valor único geral, cobrança avulsa, desconto por antecipação, parcelamento nativo ou percentual sobre faturamento/folha ficam como evolução futura. Valor único geral pode ser modelado hoje como `progressive` com faixa `0.00 -> sem teto`, alíquota `0` e `add_amount` fixo.

Separação legado vs v2.0:
- No legado, tipo de contribuição, conta, instruções, faixas, valores e vencimentos apareciam no mesmo fluxo.
- No v2.0, `/app/master-data/` mantém o cadastro base do tipo; `/app/cct/` mantém valores, alíquotas, parcelas, faixas, vencimentos e metadados legais.
- A sidebar deve expor CCT dentro do grupo Financeiro para reduzir confusão operacional na transição.

### Boletos, `boletos`
Boletos são a fundação de adimplência do SindG. Eles materializam cobranças geradas a partir de contribuinte, tipo de contribuição, tabela de valores e conta bancária.

Campos funcionais esperados:
- contribuinte;
- tipo de contribuição;
- tabela de valores usada;
- conta bancária de arrecadação;
- exercício;
- protocolo interno;
- vencimento efetivo em dia útil bancário;
- valor original;
- multa, juros, total devido e dias de atraso calculados na baixa;
- valor pago;
- data de pagamento;
- status.

Regras:
- Geração depende de contribuinte ativo, tipo ativo e faixa vigente em `contribution_rates`.
- O valor é calculado pelo capital social do contribuinte e pela faixa aplicável.
- Na geração, o boleto nasce sem encargos e com `total_due_amount = amount_original`.
- Na baixa manual, o sistema calcula multa fixa e juros pro-rata mensal/30 usando os percentuais do tipo de contribuição, `paid_at` como referência e o vencimento efetivo em dia útil.
- O pagamento é comparado contra `total_due_amount`; se for menor, o boleto fica `partial`.
- Segunda via é consulta/impressão, não baixa: boletos `open` e `partial` podem gerar preview atualizado e HTML imprimível com multa/juros em tempo real, mas esse cálculo não persiste nos campos financeiros do boleto.
- Bolepix é acoplado ao boleto: quando o banco retorna Pix copia-e-cola/QR, a segunda via exibe esses dados; webhook Pix pode quitar o boleto por `pix_txid` sem criar um módulo Pix independente.
- O vencimento informado na geração é passado pelo Oráculo de Datas (`CalendarService`), que prorroga finais de semana e feriados para o próximo dia útil.
- Baixa manual é permitida nesta fase como recurso operacional/homologação, sempre com justificativa e auditoria.
- Remessa CNAB 240 existe como fundação validável para Sicoob `756` e Caixa `104`: registra arquivo, itens, nosso número e sequenciais da conta; homologação fina depende de manual/convênio real de cada banco.
- Instruções bancárias CNAB 240 geram baixa/cancelamento para boletos já remetidos, mas não cancelam o boleto local até confirmação no retorno.
- Retorno bancário CNAB 240 aplica baixas seguras por nosso número/protocolo e registra divergências.
- Retorno também confirma ou rejeita instruções pendentes; confirmação altera o boleto para `cancelled` com `payment_source = bank_instruction`.
- Conciliação CNAB resolve divergências item a item: o admin pode vincular a um boleto `open`/`partial` da mesma conta e aplicar baixa auditada, ou ignorar com justificativa.
- Ferramentas de impressão e cancelamento em lote ficam em `/app/boletos/`: impressão em lote abre segundas vias por filtro e cancelamento em lote é uma operação auditada, restrita a boletos locais em aberto, sem baixa e sem registro/remessa bancária.
- Alteração de vencimento, abatimento, protesto e sustação ficam para evolução futura.
- PDF nativo, linha digitável e código de barras real pertencem à evolução bancária posterior.
- Boletos pagos ou parciais não devem ser cancelados por endpoint de status simples.
- Tipos com `is_required_for_certificate = 1` alimentarão o gatekeeper REPIS na Fase 7.
- Boletos são verdade financeira para validação de adimplência, não emissão de certificado.

### Oráculo de Datas, `holidays`
O Oráculo de Datas centraliza a regra jurídica de vencimentos bancários.

Regras:
- Sábado e domingo nunca são dias úteis.
- Feriados nacionais ficam em `holidays` com `tenant_id = NULL` e valem para todos os sindicatos.
- Feriados municipais ficam vinculados ao tenant e à cidade interna do contribuinte.
- A sincronização por API alimenta a tabela local; o cálculo operacional não depende da disponibilidade da API externa em tempo real.
- Quando uma data é prorrogada, o sistema registra log técnico semanal para facilitar auditoria.

### Importação e exportação CSV
Importação CSV é a camada assistida para manutenção em massa e migração controlada de dados cadastrais e financeiros estruturais.

Regras:
- Exige `tenant.csv.import` e sempre passa por prévia antes de aplicar alterações.
- Modelos simples preservam compatibilidade operacional; modelos completos cobrem contribuintes, escritórios, vínculos de contribuição, tipos de contribuição e CCT.
- O formato legado de contribuintes aceita `ATIVO`, `CODIGO`, `NOME`, `CGC`, `EMAIL1/2/3`, `ESCRITORIO`, `ESCRIT_NOME` e `TPEMPRESA_DESCRICAO`.
- O alias `contribuintes_certificados` usa esse mesmo layout, com nome operacional voltado ao sistema externo de certificados.
- Para certificados, `EMAIL1` é o identificador operacional do contribuinte/empresa no cadastro direto. `EMAIL2` e `EMAIL3` ficam exportáveis por compatibilidade histórica, mas não são usados pelo importador atual de empresas do sistema externo.
- `CODIGO` de contribuinte é armazenado em `companies.external_code`, separado do ID interno do SindG.
- `codigo` de escritório é armazenado em `accountants.external_code`; a coluna `ESCRITORIO` do legado usa esse código para vincular contribuinte e escritório.
- Quando um contribuinte ou escritório nasce diretamente no SindG, o sistema preenche `external_code` com o próximo código externo numérico disponível do tenant. Importações legadas preservam o código de origem.
- O formato legado/certificados de escritórios aceita `codigo`, `nome`, `fantasia`, `email`, `email2`, `email3`, `endereco`, `bairro`, `cep`, `cidade`, `cidade_nome`, `uf`, `fone`, `fax`, `responsavel`.
- O alias `escritorios_certificados` usa esse mesmo layout.
- Para certificados, `email`, `email2` e `email3` do escritório representam até três contadores/responsáveis autorizados a se cadastrar e gerenciar empresas vinculadas ao código do escritório.
- CNPJ inválido/zerado único entra em modo saneamento com `quality_flags`; CNPJ ausente ou duplicado no arquivo é bloqueado.
- Exportações podem usar colunas pontuais ou presets por tenant, para integração com planilhas e sistemas externos.
- Bancos, agências, contas e credenciais bancárias ficam fora de importação em massa por segurança operacional.
- Compatibilidade com o sistema externo de certificados fica no SindG: CSV compatível no curto prazo e API consultiva do SindG no médio prazo. O sistema de certificados não deve ser alterado nesta etapa.
- A API futura deve permitir que o certificado consulte contribuintes/escritórios atualizados e elegibilidade REPIS sem acesso direto ao banco do SindG.

### Arrecadação operacional
Arrecadação é a camada de leitura e análise financeira sobre `boletos` e `billing_batches`.

Regras:
- Não cria, baixa ou cancela boletos. Essas ações continuam em `/app/boletos/`.
- Consolida previsto, recebido, em aberto, vencido, cancelado e taxa de inadimplência.
- Permite análise por tipo de contribuição, contribuinte inadimplente, lotes gerados e pagamentos recentes.
- Exportação CSV é permitida para suporte operacional e registra log técnico.
- A aba Extrato Bancário consulta BB/Sicoob por conta e período, persiste snapshots e lançamentos para conferência de tesouraria.
- A aba Conciliação cruza lançamentos de extrato com boletos. Match forte por Pix, EndToEndId, nosso número ou protocolo pode aplicar baixa com `payment_source = bank_reconciliation`; ambiguidade exige resolução manual auditada.
- Remessa CNAB, instruções de baixa/cancelamento, retorno bancário e conciliação de divergências formam a primeira camada bancária sobre boletos; homologação fina permanece em roadmap técnico.
- Falhas das APIs BB/Sicoob são traduzidas para mensagens operacionais amigáveis. O usuário vê categoria, código bancário e próxima ação sugerida; payload técnico bruto permanece restrito aos logs de integração mascarados.

### Relatórios gerenciais
Relatórios é a camada formal de consulta gerencial sobre a base cadastral e financeira. Ela complementa Arrecadação: Arrecadação é operacional; Relatórios é consulta, conferência e exportação.

Regras:
- Não altera estado de negócio.
- Exige `tenant.feature.relatorios` e `tenant.relatorios.view`.
- Exportação CSV exige `tenant.relatorios.export` e registra `REPORT_EXPORT` em `audit_logs`.
- Relatórios financeiros usam `boletos` como fonte oficial; relatórios cadastrais usam Contribuintes, Escritórios e Cadastros Base.
- Filtros por cidade, CNAE, regime, porte, escritório e tipo de contribuição usam IDs internos tenant-scoped.
- A central cobre os atalhos principais do legado: listagens de contribuintes por código/alfabética/atividade/escritório/município, resumos por atividade/escritório/município/tipo, contribuições pagas analíticas/gerais/dia a dia/município e contribuições em aberto analíticas/gerais/dia a dia.

### Mala Direta e etiquetas
Mala Direta é a camada de comunicação física sobre o Cadastro de Contribuintes. Ela usa a flag operacional `companies.direct_mail_enabled` para segmentar quem deve receber comunicações postais do sindicato.

Regras:
- O módulo fica em `/app/mala-direta/`.
- Exige `tenant.feature.mailing` e `tenant.mailing.view`.
- Exportação CSV e impressão de etiquetas exigem `tenant.mailing.export`.
- A elegibilidade é sempre `companies.status = 1` e `companies.direct_mail_enabled = 1`, filtrada pelo tenant da sessão.
- Escritórios não entram como destinatários nesta fase.
- E-mails são dados cadastrais auxiliares; o envio digital usa a fila da Mala Direta e respeita opt-out/LGPD.
- Etiquetas são HTML imprimível com modelo configurável por tenant. O padrão inicial é A4, 2 colunas por 5 linhas, mas o operador pode criar modelos para outras folhas adesivas, envelopes e malotes.
- Endereço incompleto aparece como pendência de saneamento, mas não altera o contribuinte; correção continua no Cadastro de Contribuintes.
- CSV e etiquetas registram `MAILING_EXPORT` e `MAILING_LABELS_PRINT` em `audit_logs`, além de log técnico semanal.

### SMTP institucional por tenant
SMTP é configuração institucional do sindicato, controlada em `/app/institucional/`, aba **E-mail e SMTP**. Ele representa a identidade de envio do tenant para comunicações futuras, especialmente Mala Direta digital.

Decisões:
- SMTP não é configuração global da SHZ.
- SMTP não pertence a um usuário individual do SindG.
- `tenants.contribution_email` continua sendo dado público/operacional exibível em boletos e documentos.
- `tenant_smtp_settings` guarda host, porta, criptografia, usuário e senha criptografada.
- A senha nunca é retornada pela API; o frontend recebe apenas `password_configured`.
- POP/IMAP/caixa de entrada do legado não serão implementados no SindG. O sindicato consulta respostas diretamente no provedor de e-mail; o SindG fica responsável por envio, fila, logs, auditoria e opt-out.
- A existência de SMTP configurado não dispara nada sozinha; campanhas digitais precisam ser criadas em `/app/mala-direta/` e processadas pela fila.

### Motor de e-mail da Mala Direta
O motor de envio digital usa o mesmo escopo da Mala Direta: apenas contribuintes ativos com `direct_mail_enabled = 1`, tenant da sessão e filtros aplicados pelo operador.

Decisões:
- templates de e-mail são por tenant e suportam variáveis como `{contribuinte}`, `{cnpj}`, `{cidade}`, `{sindicato}` e `{opt_out_url}`;
- criar campanha apenas renderiza e enfileira mensagens; o envio ocorre por `POST /api/mailing/process/` ou pelo worker CLI `php tasks/process_mailing_queue.php`;
- opt-out é registrado em `mailing_opt_outs` por hash de e-mail, evitando novos disparos sem expor o e-mail bruto em consultas operacionais;
- logs de disparo ficam em `mailing_email_logs`; fila e campanhas mantêm contadores de enviados, falhas e ignorados;
- falhas SMTP têm até três tentativas, com reprocessamento posterior; POP/IMAP e caixa de entrada ficam fora do escopo permanente. Bounces automáticos só devem ser reavaliados via webhook/API de provedor transacional, não por leitura de caixa postal; tracking de abertura continua evolução opcional.

### REPIS Gatekeeper, `repis_authorizations`
REPIS no SindG será um mecanismo de validação/autorização, não emissão de certificado. O certificado final pertence a sistema externo.

Campos funcionais esperados:
- ID;
- exercício;
- contribuinte e CNPJ;
- situação de elegibilidade;
- snapshot de pendências;
- hash/chave futura de validação;
- histórico de override manual auditado.

Regras:
- Nova autorização depende de contribuinte elegível e adimplência específica no exercício.
- Porte ME/EPP orienta regras de validação. Porte DEMAIS pode exigir justificativas adicionais.
- SindG responde se o contribuinte está apto/inapto para solicitar certificado em outro sistema.
- Override manual será permitido apenas com permissão específica e auditoria estrita.
- A elegibilidade por porte é configurável por tenant em `repis_allowed_company_sizes`.
- Sem porte configurado, todo contribuinte fica inapto até saneamento da regra.
- A Fase 7 não expõe API externa; `authorization_hash` é apenas identificador interno do snapshot.
- Em fase futura, o sistema externo de certificados poderá consultar API do SindG para verificar adimplência/REPIS por `external_code` ou documento antes de emitir certificado, sem acessar diretamente o banco do SindG.

## Dependências críticas
- Contribuinte depende de cidade, CNAE, regime, porte e opcionalmente escritório.
- Tipo de contribuição depende de regime, porte e conta corrente.
- Tabela de valores depende de tipo de contribuição e exercício.
- Boleto depende de contribuinte, tipo de contribuição, tabela de valores e conta corrente.
- REPIS depende de contribuinte, porte, cidade/CNAE válidos e adimplência em `boletos`.
- Relatórios dependem desses cadastros para filtros por município, CNAE, escritório, porte, pagamento e inadimplência.
- Mala Direta depende de contribuintes ativos, flag de mala direta, endereço saneado e filtros cadastrais do tenant.

## Milestones

### Fase 1: Utilitários de conformidade ✅ Entregue em 2026-04-28
Implementado:
- `cities` — `app/Controllers/MasterDataController.php` + migration 010
- `activities` — idem
- `regimes` — idem
- `company_sizes` — idem

UI: `/app/master-data/` — interface unificada com nav-tabs Tabler, modais AJAX, toasts.
Permissões: `tenant.master_data.view` (view) e `tenant.master_data.manage` (write).

Objetivo: viabilizar validação territorial, econômica e fiscal do Cadastro de Contribuintes.

### Fase 2: Infraestrutura bancária ✅ Entregue em 2026-04-28
Implementado:
- `banks` — `app/Controllers/BankInfraController.php` + migration 011
- `bank_branches` — idem
- `bank_accounts` — idem

UI: `/app/master-data/` — tabs Bancos, Agências e Contas.
Permissões: `tenant.master_data.view` (view) e `tenant.master_data.manage` (write).

Objetivo: preparar emissão, remessa e retorno bancário com hierarquia financeira consistente.

### Fase 3: Regras financeiras ✅ Entregue em 2026-04-28
Implementado:
- `contribution_types` — `app/Controllers/ContributionRulesController.php` + migration 012
- `contribution_type_regimes` — vínculo N:N com regimes aplicáveis
- `contribution_type_company_sizes` — vínculo N:N com portes aplicáveis
- `contribution_rates` — tabelas de valores por exercício, faixa, versão e tipo

Objetivo: permitir cálculo automático por capital social, porte, regime, exercício e tipo de contribuição.

UI:
- `/app/master-data/`, aba Tipos de Contribuição — moldes de contribuição.
- `/app/cct/` — tabelas de valores por exercício.

Permissões:
- tipos: `tenant.feature.contribution_types` para leitura e `tenant.cct.create` para escrita.
- tabelas: `tenant.cct.view` para leitura e `tenant.cct.create` para escrita.

### Fase 4: Cadastro de Contribuintes ✅ Entregue em 2026-04-28
Implementado:
- novas colunas estruturadas em `companies` — cidade, regime, porte, CNAE principal, capital social, flags de qualidade, bloqueio de certificado e status;
- `company_activities` — CNAEs secundários;
- `company_contribution_types` — tipos de contribuição aplicáveis;
- `CompanyController` — CRUD AJAX completo;
- permissões semânticas `tenant.contribuintes.view` e `tenant.contribuintes.manage`;
- redundâncias legadas `tenant.companies.*`, `/app/companies/` e `/api/companies/*` removidas na limpeza semântica de desenvolvimento.

UI principal: `/app/contribuintes/`.
APIs principais: `/api/contribuintes/`, `/api/contribuintes/form-data/`, `/api/contribuintes/status/`.

Objetivo: transformar contribuintes em cadastro operacional validado contra base territorial, econômica e fiscal do tenant.

### Fase 5: Escritórios operacionais de suporte ✅ Entregue em 2026-04-29
Implementado:
- evolução de `accountants` com documento, nome fantasia, CRC, status de CRC, endereço, responsável, status, notas e `updated_at`;
- `accountant_contacts` para contatos múltiplos;
- `EscritorioController` — CRUD AJAX completo;
- rota canônica `/app/escritorios/`;
- APIs canônicas `/api/escritorios/` e `/api/escritorios/status/`;
- permissões `tenant.feature.escritorios`, `tenant.escritorios.view` e `tenant.escritorios.manage`;
- remoção das superfícies antigas `/app/accountants/` e `/api/accountants/`.

Objetivo: tratar escritórios como entidades operacionais de suporte para agrupamento de contribuintes, comunicação e métricas de vínculo, sem login, sessão ou permissão própria.

### Fase 6: Fundação de Boletos e Adimplência ✅ Entregue em 2026-04-29
Implementado:
- `billing_batches` — lotes de geração de boletos;
- `boletos` — títulos financeiros por contribuinte, tipo, exercício e tabela;
- `BoletoController` — listagem, geração, baixa manual e alteração de status;
- permissões `tenant.boletos.view`, `tenant.boletos.manage` e `tenant.boletos.payment`;
- UI operacional em `/app/boletos/`.

Objetivo: construir a verdade mínima de adimplência antes do REPIS.

### Fase 7: REPIS Gatekeeper ✅ Entregue em 2026-04-30
Implementado:
- `repis_settings` — exercício padrão e política futura do gatekeeper;
- `repis_allowed_company_sizes` — portes elegíveis por tenant;
- `repis_authorizations` — snapshots de elegibilidade por contribuinte e exercício;
- `ComplianceService` — motor de validação cadastral, territorial, econômica e financeira;
- `RepisController` — listagem, configuração, validação individual/lote e override auditado;
- UI operacional em `/app/repis/`;
- permissões `tenant.repis.view`, `tenant.repis.validate` e `tenant.repis.override`.

Objetivo:
- validar porte, cidade/CNAE e adimplência;
- consumir boletos pagos dos tipos marcados como obrigatórios para certificado;
- permitir override manual auditado;
- preparar resultado para sistema externo de certificados em fase futura.

Fora de escopo:
- emissão de certificado dentro do SindG;
- API externa de certificados nesta fase;
- remessa/retorno CNAB antes da fundação bancária operacional estar madura.

### Fase 8: Wizard e Saneamento de Contribuintes ✅ Entregue em 2026-04-30
Implementado:
- perfil operacional completo em `companies` com telefone, três e-mails, endereço colunar, data de cadastro, cancelamento, observações e mala direta;
- wizard em `/app/contribuintes/` com etapas de identificação, localização e operação;
- ViaCEP no cadastro de contribuinte com resolução obrigatória contra `cities`;
- autocomplete de CNPJ via BrasilAPI como fonte auxiliar, com suporte ao CNPJ alfanumérico e resolução obrigatória de CNAE contra `activities`;
- inativação com motivo obrigatório e auditoria;
- contribuições aplicáveis dinâmicas via `company_contribution_types`.

Objetivo:
- cobrir campos fundamentais do legado;
- reduzir erro de cadastro com etapas;
- manter validação territorial rígida para contribuintes.
- manter validação econômica rígida: CNPJ externo pode sugerir dados, mas CNAE e cidade só são aceitos quando existem na base ativa do tenant.
- consumir porte retornado pela consulta de CNPJ apenas como sugestão. O valor precisa existir em `company_sizes`; quando não existir, o usuário com permissão de Cadastros Base pode cadastrar via fluxo assistido.
- consumir CNAE retornado pela consulta de CNPJ apenas como sugestão. O CNAE precisa existir em `activities`; quando não existir, o usuário com permissão de Cadastros Base pode cadastrar via fluxo assistido.
- consumir cidade retornada pelo CEP/CNPJ apenas como sugestão. A cidade precisa existir em `cities`; quando não existir, o usuário com permissão de Cadastros Base pode cadastrar via fluxo assistido.
- manter regime como seleção manual da base interna. Flags externas como Simples/MEI não substituem o cadastro operacional de `regimes`.
- consultar histórico de contribuições do contribuinte a partir de `boletos`, sem permitir geração, baixa ou cancelamento dentro da página de Contribuintes.
- manter Certificados como ação informativa/roadmap, pois emissão e histórico pertencem a sistema externo.

### Fase 9: Arrecadação Operacional ✅ Entregue em 2026-04-30
Implementado:
- painel real em `/app/arrecadacao/`;
- APIs de cards, valores por tipo, inadimplência, lotes, pagamentos e exportação CSV;
- cálculos baseados em `boletos`, `billing_batches`, `contribution_types` e `companies`;
- habilitação do menu quando `tenant.feature.arrecadacao` e `tenant.arrecadacao.view` estão presentes.

Objetivo:
- substituir o stub de métricas fictícias;
- dar visão operacional da arrecadação sem alterar estado financeiro;
- manter ações transacionais em `/app/boletos/`.

Fora de escopo:
- remessa CNAB;
- processamento de retorno bancário;
- conciliação automática.

### Fase 16: Central de Relatórios ✅ Entregue em 2026-05-06
Implementado:
- central nova em `/app/relatorios/`;
- permissões `tenant.feature.relatorios`, `tenant.relatorios.view` e `tenant.relatorios.export`;
- relatórios financeiros: extrato, pagamentos, contribuições em aberto, inadimplência e consolidação por tipo, cidade, CNAE, escritório, porte, regime, município/atividade ou município/escritório;
- relatórios cadastrais: contribuintes, escritórios e resumo de cadastros base;
- exportação CSV auditada.

Objetivo:
- dar ao sindicato uma visão gerencial sem precisar consultar o banco;
- separar painel operacional de Arrecadação da área formal de relatórios;
- manter PDF, Excel e relatórios salvos como evoluções futuras.

### Fase 17: Mala Direta e Etiquetas ✅ Entregue em 2026-05-07
Implementado:
- módulo `/app/mala-direta/`;
- permissões `tenant.feature.mailing`, `tenant.mailing.view` e `tenant.mailing.export`;
- listagem de destinatários baseada em contribuintes ativos com `direct_mail_enabled = 1`;
- filtros por cidade, CNAE, regime, porte, escritório, REPIS e data de cadastro;
- cards de elegíveis, endereço completo, endereço pendente e e-mail principal;
- exportação CSV com `;` e cabeçalhos em português;
- etiquetas HTML imprimíveis com modelos configuráveis por tenant;
- auditoria em exportação e impressão.

Objetivo:
- operacionalizar a flag de mala direta do legado sem criar motor de envio digital;
- permitir comunicação postal e saneamento de endereço;
- manter disparo SMTP, PDF nativo, campanhas e fila como evoluções posteriores. A configuração SMTP institucional já existe como fundação para essa evolução.

## Regras transversais
- Usar soft delete para entidades operacionais (`companies`, `accountants`) e `status=0` para cadastros base/configurações.
- Bloquear exclusão física quando houver dependência; vínculos-pivô podem ser regravados quando representam apenas seleção atual.
- Registrar escrita em `audit_logs` e espelhar em logs técnicos.
- Manter `tenant_id` em todas as tabelas operacionais.
- Não usar dados livres quando houver catálogo, especialmente cidade, CNAE, regime e porte.
- Regras financeiras que já geraram boletos são históricas: edição/exclusão física ficam bloqueadas e a correção deve ser feita por nova versão manual em CCT.
- Escritórios e contribuintes não são usuários do Core. Contatos cadastrados não geram acesso, sessão, permissão, `cl=1` ou vínculo em `users`.
- Enquanto o sistema estiver em desenvolvimento, nao manter aliases, permissoes ou telas duplicadas apenas por compatibilidade historica. A regra geral esta em `docs/architecture/dev_compatibility_policy.md`.
