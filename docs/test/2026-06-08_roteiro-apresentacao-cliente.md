# Roteiro de Apresentação do Sistema — SindG

Documento de apoio para apresentação comercial-funcional do SindG ao cliente. O objetivo deste roteiro é conduzir a demonstração com narrativa clara, ordem lógica de telas e mensagens consistentes sobre escopo atual, segurança operacional e próximos passos.

## 1. Objetivo da Apresentação

Mostrar ao cliente que o SindG já cobre o fluxo central de gestão sindical:

- cadastro e organização da base;
- regras de contribuição e tabelas de valores;
- geração, impressão e envio de boletos;
- arrecadação, extrato e conciliação;
- relatórios gerenciais;
- mala direta;
- governança por perfil, permissões e configurações institucionais.

## 2. Tom da Demonstração

Durante a apresentação, manter três mensagens principais:

- o SindG organiza a operação em uma única plataforma;
- o sistema reduz trabalho manual e dá rastreabilidade;
- a arquitetura já foi preparada para integrações bancárias, comunicação e evolução futura.

## 3. Pré-Checklist Antes de Compartilhar a Tela

- Fazer login com o usuário `admin_sindicato` do tenant de demonstração.
- Confirmar se o tema visual está no modo desejado.
- Fechar abas desnecessárias do navegador.
- Validar rapidamente:
  - há contribuintes cadastrados;
  - há pelo menos um escritório;
  - existe ao menos um tipo de contribuição ativo;
  - existe CCT/tabela de valores ativa;
  - há boletos gerados para demonstrar;
  - há dados em Arrecadação e Relatórios;
  - SMTP está configurado se for demonstrar e-mail.
- Deixar já abertas em segundo plano:
  - `/app/dashboard/`
  - `/app/contribuintes/`
  - `/app/master-data/`
  - `/app/cct/`
  - `/app/boletos/`
  - `/app/arrecadacao/`
  - `/app/relatorios/`
  - `/app/mala-direta/`
  - `/app/institucional/`

## 4. Ordem Recomendada da Apresentação

## 4.1. Abertura

Fala sugerida:

> “A proposta do SindG é concentrar a operação sindical em um fluxo único: base cadastral, regra de cobrança, emissão, arrecadação, comunicação e governança. Vou mostrar primeiro a estrutura geral e depois o fluxo fim a fim.”

Começar pela sidebar e pela organização dos módulos.

Destacar:

- separação entre Cadastros, Financeiro, Ferramentas e Configurações;
- menus organizados por fluxo operacional;
- interface pensada para uso diário do sindicato.

## 4.2. Dashboard

Objetivo:

Apresentar visão executiva do ambiente.

Pontos para destacar:

- painel inicial para leitura rápida da operação e governança;
- filtros por ano, mês e semana que alteram cards financeiros e gráfico;
- card de Contribuintes pagantes para leitura de adimplência por contribuinte único;
- drilldowns nos cards de Contribuintes ativos e Contribuintes pagantes;
- acesso central aos módulos principais;
- base multi-tenant com contexto do sindicato logado.

Fala sugerida:

> “O dashboard é a porta de entrada operacional e gerencial. Ele permite trocar o período analisado, acompanhar arrecadação, boletos emitidos, contribuintes ativos e contribuintes pagantes, além de abrir detalhes sobre crescimento da base e comportamento de pagamento.”

## 4.3. Contribuintes

Objetivo:

Mostrar a base principal do sindicato.

Fluxo sugerido:

1. Abrir a listagem.
2. Mostrar filtros e ações.
3. Abrir um contribuinte em detalhes.
4. Abrir o modal de cadastro/edição.

Pontos para destacar:

- tabela mais enxuta, com detalhes em modal;
- busca e filtros para operação em bases grandes;
- integração com CNPJ e CEP para preenchimento assistido;
- vínculos com CNAE, cidade, escritório, regime, porte e contribuições;
- checkboxes de “Gerar contribuições” para marcar quais cobranças se aplicam ao contribuinte.

Fala sugerida:

> “Aqui fica a base econômica do sindicato. O cadastro pode ser enriquecido automaticamente por consulta externa, e o operador consegue associar o contribuinte às contribuições aplicáveis sem depender de controles paralelos.”

Se perguntarem sobre duplicidade ou documento inválido:

> “A plataforma está preparada para tratar consistência cadastral e também cenários herdados do legado, preservando governança sem travar a operação.”

## 4.4. Escritórios

Objetivo:

Mostrar a gestão dos contadores/escritórios vinculados.

Pontos para destacar:

- cadastro com documento CPF/CNPJ e máscara dinâmica;
- CRC tratado como dado informativo e opcional;
- aba de contatos;
- visualização da carteira de contribuintes vinculados;
- apoio à operação de relacionamento com contabilidades.

Fala sugerida:

> “O escritório contábil entra como ator operacional importante, porque muitas vezes ele intermedia comunicação, regularização e emissão.”

## 4.5. Cadastros Base

Objetivo:

Mostrar as bases estruturantes do sistema.

Ordem sugerida dentro da tela:

1. Cidades
2. CNAEs
3. Regimes
4. Portes
5. Bancos, Agências e Contas
6. Feriados
7. Tipos de Contribuição

Pontos para destacar:

- tudo que estrutura cálculo, elegibilidade e operação fica centralizado;
- bancos são globais, enquanto agências e contas são do tenant;
- contas já suportam registro bancário, Bolepix e finalidade interna;
- feriados nacionais e municipais alimentam a lógica de dia útil;
- tipos de contribuição amarram conta bancária, estratégia de cálculo e elegibilidade.

Fala sugerida:

> “Essa camada é importante porque impede o espalhamento de regra por planilha, anotação manual ou ajuste dentro do boleto. A regra fica centralizada.”

## 4.6. CCT e Tabelas de Valores

Objetivo:

Mostrar onde a cobrança é realmente modelada.

Pontos para destacar:

- regras por exercício, versão e status;
- estratégia de cálculo progressiva ou fixa por porte;
- definição de faixas, valores, alíquotas e vencimento padrão;
- rastreabilidade da versão usada em cada boleto.

Fala sugerida:

> “O SindG separa claramente o cadastro da regra jurídica-financeira. O valor não nasce no boleto: ele nasce aqui, na tabela.”

Se perguntarem sobre patronal vs sindical:

> “Hoje o sistema suporta as duas estratégias centrais já usadas na prática: cálculo fixo por porte e cálculo progressivo por faixa.”

## 4.7. Boletos

Objetivo:

Mostrar o fluxo operacional mais sensível.

Ordem sugerida:

1. Listagem de boletos.
2. Modal de gerar boletos.
3. Impressão/segunda via.
4. Ações por boleto.
5. Envio por e-mail.

Pontos para destacar:

- geração em lote por tipo, exercício e vencimento;
- geração, impressão e envio por carteira de escritório;
- exercício de geração limitado aos anos com CCT ativa para o tipo selecionado;
- cálculo automático com base na CCT;
- impressão em layout pronto para uso;
- segunda via pública/imprimível;
- baixa manual auditada;
- alteração de vencimento via API quando o banco permite;
- envio individual ou em lote por e-mail.

Fala sugerida:

> “Aqui a regra vira documento operacional. O operador consegue gerar, imprimir, reenviar, acompanhar e atualizar a cobrança com rastreabilidade.”

> “Quando o sindicato trabalha por escritório contábil, o operador pode filtrar a carteira do escritório e gerar, imprimir ou enviar boletos só para aqueles contribuintes. A ordenação da impressão é separada do filtro: uma coisa define quem entra, a outra define a sequência.”

> “Mesmo dentro de um filtro, o sistema evita reenvio indevido: impressão e e-mail em lote consideram apenas boletos em aberto ou parciais. Boletos já pagos ou cancelados ficam fora da ação de cobrança.”

> “O sistema também evita boleto sem base de cálculo: ao escolher o tipo de contribuição, ele só libera exercícios que tenham CCT ativa cadastrada.”

Se perguntarem sobre e-mail:

> “O SindG registra tentativa, sucesso e erro técnico de envio. Ele não promete rastreamento de entrega em caixa de entrada, porque isso depende do provedor externo.”

## 4.8. Arrecadação

Objetivo:

Mostrar conferência financeira e acompanhamento de recebimentos.

Pontos para destacar:

- visão operacional de recebidos, em aberto e inadimplência;
- extrato bancário integrado para conferência;
- conciliação assistida;
- separação entre painel operacional e relatório formal.

Fala sugerida:

> “Arrecadação é a mesa de controle da tesouraria. Aqui o sindicato enxerga o que entrou, o que está pendente e o que precisa de ação.”

Se perguntarem sobre feriados:

> “O sistema considera feriado nacional para todos os boletos e feriado municipal apenas para a cidade correspondente, tanto na definição do dia útil quanto no cálculo de mora.”

## 4.9. Relatórios

Objetivo:

Mostrar a camada gerencial.

Pontos para destacar:

- filtros por exercício, tipo, status, cidade, CNAE, escritório, porte e pagamento;
- visão financeira e cadastral;
- exportação e impressão;
- relatórios formais para apoio à gestão.

Fala sugerida:

> “Enquanto Arrecadação é o painel do dia a dia, Relatórios é a camada de leitura gerencial e formal.”

## 4.10. Mala Direta

Objetivo:

Mostrar comunicação física e base segmentada.

Pontos para destacar:

- filtros por cidade, CNAE, regime, porte, escritório e REPIS;
- exportação segmentada;
- impressão de etiquetas;
- configuração institucional do motor de e-mail e templates;
- templates reutilizáveis com a variável `{mensagem}`, permitindo criar campanhas pontuais sem editar o modelo toda vez;
- logs de envio técnico mostram enfileirado, enviado ao servidor SMTP ou erro. O sistema não promete confirmação de entrega na caixa postal do destinatário.

Fala sugerida:

> “Mala Direta permite tanto a base para comunicação quanto a preparação de ações físicas e digitais do sindicato.”

## 4.11. Institucional e Equipe

Objetivo:

Mostrar governança do tenant.

Pontos para destacar:

- perfil institucional do sindicato;
- identidade da entidade;
- e-mail de contribuições;
- configurações de boleto e e-mail;
- equipe com controle por perfil/permissão.

Fala sugerida:

> “Essa área separa o que é dado institucional, o que é identidade de comunicação e o que é governança de usuários.”

## 4.12. Configurações Bancárias

Objetivo:

Mostrar que o sistema está preparado para operação com banco.

Pontos para destacar:

- credenciais por conta;
- ambiente sandbox e produção;
- compatibilidade por FEBRABAN/provider;
- teste de conexão;
- separação entre cobrança e extrato.

Fala sugerida:

> “O SindG não mistura banco e regra de negócio. A conta bancária é configurada com segurança própria, e o sistema respeita o provider correspondente ao banco.”

Se perguntarem sobre produção:

> “Sandbox e produção são tratados separadamente. Em produção, a operação depende de credenciais reais, escopos liberados e homologação com o banco.”

## 5. Encerramento da Demonstração

Fala sugerida:

> “Resumindo: o SindG organiza a base, aplica a regra de cobrança, gera o boleto, acompanha arrecadação, apoia comunicação e entrega rastreabilidade operacional. A plataforma já está preparada para crescer por módulos, mantendo o sindicato no controle do processo.”

## 6. Perguntas Sensíveis e Respostas Curtas

### 6.1. “O sistema depende de planilhas?”

Resposta sugerida:

> “Não como fonte principal. A ideia do SindG é centralizar regra, cadastro e operação na própria plataforma.”

### 6.2. “O banco faz tudo sozinho?”

Resposta sugerida:

> “O SindG integra com banco onde faz sentido, mas mantém controle operacional dentro da plataforma. Isso evita dependência de processos externos pouco auditáveis.”

### 6.3. “E se a API do banco falhar?”

Resposta sugerida:

> “Temos tratamento amigável de erro, trilha de logs e estratégia de contingência via CNAB nos cenários aplicáveis.”

### 6.4. “Como ficam permissões?”

Resposta sugerida:

> “O sistema separa contratação de módulo, perfil do usuário e permissões operacionais. Então o sindicato controla quem vê e quem altera cada área.”

### 6.5. “O sistema já envia e-mail?”

Resposta sugerida:

> “Sim, com SMTP por tenant, templates e log de disparo. O que monitoramos é sucesso técnico ou erro técnico do envio, não entrega final em caixa postal.”

## 7. Assuntos Para Não Estender Demais na Reunião

Evitar aprofundar, a menos que o cliente peça:

- detalhes internos de migration e arquitetura;
- regras finas de sandbox BB/Sicoob;
- webhooks, HMAC e estrutura de fila;
- diferença entre retorno CNAB e baixa por API;
- detalhes de homologação de produção com bancos;
- backlog futuro como Caixa, módulos ainda em evolução ou monitoramento avançado de e-mail.

## 8. Sequência Resumida de Navegação

Use esta ordem se quiser uma apresentação objetiva de 15 a 25 minutos:

1. Dashboard
2. Contribuintes
3. Escritórios
4. Cadastros Base
5. CCT e Tabelas
6. Boletos
7. Arrecadação
8. Relatórios
9. Mala Direta
10. Institucional e Equipe
11. Configurações Bancárias
12. Encerramento

## 9. Frase Final Sugerida

> “O SindG foi desenhado para sair da operação fragmentada e colocar cadastro, cobrança, arrecadação, comunicação e governança dentro de um fluxo único, com segurança e rastreabilidade.”
