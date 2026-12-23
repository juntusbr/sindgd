(function () {
    const HELP = {
        '/admin/shz': {
            title: 'Ajuda: SHZ Master',
            sections: [
                ['Objetivo', 'Painel global da SHZ para governança da plataforma SindG. Ele não pertence a um sindicato específico e deve ser usado apenas por Super Admin.'],
                ['Gestão central', 'Permite acompanhar sindicatos, usuários globais, status comercial, limites contratados e integrações bancárias globais.'],
                ['Modo Suporte', 'Ao entrar em um tenant, o sistema registra contexto de suporte, exibe faixa visual e passa a navegar pelas telas operacionais daquele sindicato. Use apenas para atendimento técnico auditável.'],
                ['Separação de escopos', 'SHZ Master configura plataforma e contratos. O sindicato opera seus cadastros, boletos, relatórios e comunicação dentro do tenant.'],
            ],
        },
        '/admin/shz/sindicatos': {
            title: 'Ajuda: Sindicatos',
            tabs: [
                {
                    label: 'Lista',
                    sections: [
                        ['Objetivo', 'Cadastrar e acompanhar sindicatos/tenants da plataforma. A listagem mostra CNPJ, subdomínio, status, contrato e ações administrativas.'],
                        ['Novo Sindicato', 'Cria o tenant, define limites iniciais, módulos contratados e o primeiro Admin Sindicato. O CNPJ deve ser válido e o subdomínio deve ser único.'],
                        ['Limites iniciais', 'Limite de usuários e contribuintes em branco significa ilimitado. Valores preenchidos bloqueiam novas criações quando o consumo atingir o teto.'],
                        ['Módulos ativos', 'As features marcadas indicam o que o sindicato contratou. Elas não substituem permissões dos usuários; o usuário ainda precisa das permissões de view/manage correspondentes.'],
                    ],
                },
                {
                    label: 'Ações',
                    sections: [
                        ['Detalhes', 'Abre a ficha do sindicato, com abas Geral, Usuários, Limites & Módulos e Auditoria.'],
                        ['Modo Suporte', 'Assume temporariamente o contexto do tenant para atendimento técnico. Fora do suporte, o Master vê apenas telas globais; durante suporte, vê menus tenant conforme features contratadas.'],
                        ['Suspender', 'Bloqueia operacionalmente o sindicato quando necessário. Deve ser uma ação administrativa auditada.'],
                    ],
                },
            ],
        },
        '/admin/shz/sindicato': {
            title: 'Ajuda: Detalhes do Sindicato',
            tabs: [
                {
                    label: 'Geral',
                    sections: [
                        ['Resumo', 'Mostra nome, CNPJ, status, data de contrato, subdomínio e validade contratual. Validade em branco significa vitalício/sem vencimento comercial.'],
                        ['Ações rápidas', 'Impersonate/Modo Suporte, reset de senha do admin e suspensão são ações administrativas globais e devem gerar auditoria.'],
                    ],
                },
                {
                    label: 'Usuários',
                    sections: [
                        ['Equipe do tenant', 'Lista usuários vinculados ao sindicato. Super Admin não deve aparecer como usuário operacional do tenant.'],
                        ['Reset de senha', 'Gera senha temporária para atendimento administrativo. Deve ser usado com cautela e registrado em auditoria.'],
                        ['Permissões', 'A edição fina de permissões pertence à SHZ. Admin Sindicato cria operadores com perfil padrão e não edita permissões individuais nesta fase.'],
                    ],
                },
                {
                    label: 'Limites',
                    sections: [
                        ['Limite de usuários', 'Controla quantos usuários ativos o sindicato pode ter. Em branco significa ilimitado. Usuários com bypass SHZ podem superar limite quando necessário.'],
                        ['Limite de contribuintes', 'Controla quantos contribuintes ativos podem ser cadastrados. Em branco significa ilimitado. Contribuintes inativos não devem consumir a regra operacional.'],
                        ['Validade contratual', 'Define vencimento comercial do acesso. Em branco significa vitalício. Hoje é dado de governança; bloqueio automático global deve ser tratado como evolução separada.'],
                    ],
                },
                {
                    label: 'Módulos',
                    sections: [
                        ['O que são features', 'Features indicam módulos contratados pelo sindicato, como Contribuintes, Boletos, CCT, Relatórios e Mala Direta.'],
                        ['Cadastros Base', 'Municípios/base, CNAEs e tipos de contribuição não são vendidos separadamente. Eles pertencem a Cadastros Base e são mantidos como dependências internas.'],
                        ['Dependências', 'A tela bloqueia combinações incoerentes com toast, como Boletos sem CCT ou Contribuintes sem Cadastros Base. O backend também normaliza dependências como proteção adicional.'],
                        ['Feature x permissão', 'Feature libera o módulo para o tenant. Permissão libera uma pessoa a acessar ou executar ações dentro desse módulo. As duas camadas precisam estar coerentes.'],
                        ['Efeito prático', 'Ao desmarcar uma feature, menus e gates de módulo devem ocultar ou bloquear o recurso para todos os usuários do tenant, mesmo que algum usuário tenha permissão antiga.'],
                        ['Cuidado operacional', 'Remover módulos em produção pode esconder telas usadas pelo sindicato. Antes de desmarcar, validar impacto com suporte/contrato.'],
                    ],
                },
            ],
        },
        '/admin/shz/users': {
            title: 'Ajuda: Usuários SHZ',
            sections: [
                ['Objetivo', 'Gerenciar identidades globais da SHZ e usuários administrativos conforme escopo permitido.'],
                ['Super Admin', 'Usuários globais não pertencem a um tenant e acessam o painel SHZ. Criação exige permissão específica.'],
                ['Usuários de tenant', 'Admin e Operador Sindicato pertencem a um tenant e seguem os limites comerciais daquele sindicato.'],
                ['Segurança', 'Bloqueio, reset de senha e alteração de status devem manter auditoria. Não expor senha antiga nem dados sensíveis.'],
            ],
        },
        '/admin/shz/provider-settings': {
            title: 'Ajuda: Integrações Bancárias Globais',
            tabs: [
                {
                    label: 'Providers',
                    sections: [
                        ['Objetivo', 'Configurar o catálogo global de integrações bancárias exibidas aos tenants. Desabilitar um provider oculta a opção para todos os sindicatos.'],
                        ['Links', 'URL do portal, label e documentação servem como orientação operacional para quem configura credenciais no tenant. Campos vazios significam ausência de link.'],
                        ['Tecnologia', 'Sicoob e Banco do Brasil usam APIs REST/OAuth2. Caixa é mapeada como WebService SIGCB SOAP/XML com CNAB como contingência, não como REST/OAuth.'],
                        ['Novo provider', 'A tela não cria integração bancária do zero. Provider novo exige implementação PHP, contrato bancário, mapeamento FEBRABAN, testes e homologação.'],
                        ['Cuidado', 'Alterações aqui têm impacto global. Validar nomenclatura, links e status antes de salvar em produção.'],
                    ],
                },
                {
                    label: 'Logos',
                    sections: [
                        ['Escopo SHZ', 'Logos bancárias são globais e mantidas pela SHZ. O tenant não edita logo de banco; ele apenas configura suas contas e convênios.'],
                        ['FEBRABAN', 'A logo aplicada no boleto é resolvida pelo código FEBRABAN da conta bancária. BB usa 001, Caixa 104 e Sicoob 756.'],
                        ['Arquivo', 'Para adicionar ou trocar logo, incluir o arquivo em public/assets/img/banks/ e registrar o caminho público na tabela global de logos.'],
                        ['Fallback', 'Quando não houver SVG bundled, o boleto deve exibir texto do banco sem quebrar impressão.'],
                    ],
                },
                {
                    label: 'Certificados',
                    sections: [
                        ['Modelo padrão', 'Sem parceria global, o certificado digital é responsabilidade do sindicato/tenant e deve ser configurado na conta bancária quando o banco exigir mTLS.'],
                        ['Parceria SHZ', 'Quando houver parceria homologada com o provider, a SHZ pode cadastrar um certificado global do provider. Esse certificado é usado primeiro pelas integrações compatíveis.'],
                        ['Fallback do tenant', 'Mesmo com parceria SHZ, o certificado do sindicato continua aceito como fallback. Se o certificado global não existir, expirar ou não estiver disponível, o fluxo volta ao certificado cadastrado pelo tenant.'],
                        ['Sicoob', 'No modelo sem parceria, o Sicoob usa OAuth2 client credentials com Client ID e certificado A1 ICP-Brasil do cooperado. Com parceria, o certificado do cliente pode deixar de ser exigido conforme liberação formal do Sicoob.'],
                        ['Segurança', 'Certificados são armazenados fora do webroot e nunca devem ser baixados pela UI. O Master vê apenas status, validade e observações operacionais.'],
                    ],
                },
                {
                    label: 'Templates',
                    sections: [
                        ['Template global', 'Define a estrutura visual do boleto. Tenants escolhem templates ativos e editam identidade/textos institucionais, mas não alteram o PHP estrutural.'],
                        ['Arquivo físico', 'A chave precisa corresponder a views/boletos/templates/{chave}.php. Template sem arquivo físico deve ser rejeitado.'],
                        ['Padrão global', 'Apenas um template deve ficar marcado como padrão global. Ao marcar um novo padrão, os demais devem ser desmarcados.'],
                        ['Governança', 'Mudanças estruturais de boleto precisam ser testadas em impressão antes de liberar para tenants.'],
                    ],
                },
            ],
        },
        '/admin/shz/privacy-notices': {
            title: 'Ajuda: LGPD Global',
            tabs: [
                {
                    label: 'Modelo',
                    sections: [
                        ['Objetivo', 'Mantém o aviso público de privacidade usado por padrão em /privacidade/{subdomínio}/ e /privacidade/?tenant={subdomínio}.'],
                        ['Global primeiro', 'O modelo global é aplicado a todos os sindicatos. Ele deve conter texto institucional genérico do SindG/SHZ e placeholders para dados de cada tenant.'],
                        ['Exceção por sindicato', 'Crie exceção apenas quando um sindicato exigir texto próprio validado juridicamente. Sem exceção, o sindicato herda automaticamente o global.'],
                        ['CNPJ público', 'A página pública exibe o CNPJ institucional formatado, não dados de usuários, contribuintes, boletos, credenciais ou logs internos.'],
                    ],
                },
                {
                    label: 'Placeholders',
                    sections: [
                        ['Dados dinâmicos', 'Use {tenant_name}, {tenant_document}, {tenant_city_uf}, {tenant_contact_email}, {tenant_site}, {privacy_url} e {updated_at}.'],
                        ['Canal de atendimento', '{tenant_contact_email} usa e-mail de contribuições como prioridade e, se vazio, o e-mail institucional do sindicato.'],
                        ['Segurança', 'Scripts e atributos de evento são removidos do HTML antes de salvar/renderizar. Use apenas estrutura simples: títulos, parágrafos, listas, links e destaques.'],
                    ],
                },
                {
                    label: 'Rotas',
                    sections: [
                        ['Fallback estável', 'Enquanto o Apache não reescrever rotas bonitas para o index.php, use /privacidade/?tenant={subdomínio}.'],
                        ['Rota bonita', '/privacidade/{subdomínio}/ já existe na aplicação, mas depende da configuração de rewrite do servidor para funcionar diretamente em produção.'],
                    ],
                },
            ],
        },
        '/app/auditoria': {
            title: 'Ajuda: Auditoria',
            tabs: [
                {
                    label: 'Objetivo',
                    sections: [
                        ['Finalidade', 'Auditoria é a área de conformidade que guarda a trilha das ações relevantes do sindicato. Ela serve para comprovar quem fez, quando fez, em qual registro e por qual tipo de operação.'],
                        ['Trilha do sindicato', 'A página mostra eventos gravados para o tenant atual, como criação, edição, exclusão, geração de boletos, exportações, envios e ações administrativas.'],
                        ['Governança', 'Use esta tela para conferência, prestação de contas, suporte e apuração interna. Ela não substitui logs técnicos do servidor nem monitoramento de entrega de e-mail.'],
                        ['Escopo', 'Admin Sindicato pode consultar e exportar quando o módulo estiver contratado. Operador pode consultar quando tiver permissão de visualização, mas exportação depende de permissão própria.'],
                    ],
                },
                {
                    label: 'Filtros',
                    sections: [
                        ['Período', 'Use De/Até para reduzir a trilha a uma janela de tempo. Isso ajuda em auditorias de fechamento, suporte e conferência pós-operação.'],
                        ['Ação e Entidade', 'Ação filtra o tipo de evento, como CREATE, UPDATE, GENERATE ou REPORT_EXPORT. Entidade filtra a tabela/domínio afetado, como boletos, companies ou reports.'],
                        ['Usuário e Busca', 'Usuário restringe por responsável. Busca procura por ação, entidade, nome ou e-mail do usuário.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Dados sensíveis', 'A auditoria usa snapshots tratados pelo backend. Senhas, segredos, tokens e credenciais não devem aparecer em claro.'],
                        ['Modo Suporte', 'Quando uma ação ocorre em suporte SHZ, a coluna Suporte indica que houve impersonação ou atuação assistida.'],
                        ['Exportação', 'CSV deve ser usado apenas para auditoria formal. A exportação também grava evento AUDIT_EXPORT para manter rastreabilidade.'],
                    ],
                },
            ],
        },
        '/app/contribuintes': {
            title: 'Ajuda: Gestão de Contribuintes',
            tabs: [
                {
                    label: 'Visão geral',
                    sections: [
                        ['Objetivo da página', 'Centralizar o cadastro operacional dos contribuintes do sindicato. A listagem mostra apenas os dados essenciais; informações completas ficam em Detalhes.'],
                        ['Cadastro e edição', 'Novo Contribuinte e Editar usam o mesmo wizard. Ao editar, cidade, CNAE, porte, regime, escritório, capital, contatos e contribuições aplicáveis devem vir preenchidos e só mudam quando o operador alterar.'],
                        ['Documento principal', 'CNPJ é obrigatório, validado pelo SindG e único dentro do tenant. CNPJ zerado, inválido ou duplicado é bloqueado.'],
                        ['CNPJ alfanumérico', 'CNPJs com letras na raiz são aceitos quando tiverem 14 posições e dígitos verificadores válidos. Se a API externa ainda não suportar o formato, o preenchimento deve ser manual.'],
                    ],
                },
                {
                    label: 'Automações',
                    sections: [
                        ['CNPJ', 'Ao digitar CNPJ numérico válido, o SindG consulta primeiro a BrasilAPI e usa o CNPJJá público quando faltar algum dado essencial. O CNPJJá limita a 5 consultas por minuto por IP e pode ter até 45 dias de defasagem; a BrasilAPI não publica cota fixa e pode responder HTTP 429. As sugestões não substituem o comprovante atual da Receita.'],
                        ['CEP e cidade base', 'CEP pode preencher endereço e resolver cidade/UF. Quando a cidade é encontrada na base territorial, ela fica travada visualmente para preservar coerência, com alteração manual explícita quando necessário.'],
                        ['Cadastros ausentes', 'Se CNAE, porte ou cidade retornarem fora da base local, o sistema pergunta antes de cadastrar. Após confirmar, a lista é atualizada e o item fica selecionado sem recarregar a página.'],
                        ['Dados manuais', 'IE e NIRE continuam manuais. Campos preenchidos manualmente não devem ser sobrescritos indevidamente por uma consulta externa.'],
                    ],
                },
                {
                    label: 'Ações',
                    sections: [
                        ['Detalhes', 'Abre uma visão somente leitura com capital social, escritório, contatos, e-mails, mala direta, REPIS, CNAEs secundários, endereço, observações e dados de cancelamento quando houver.'],
                        ['Editar', 'Abre o wizard preenchido. Cancelar não salva alterações; Salvar atualiza a tabela sem recarregar a página.'],
                        ['Contribuições', 'Abre o histórico financeiro do contribuinte. A tela consulta boletos, mostra resumo e permite abrir a página de Boletos já filtrada pelo contribuinte.'],
                        ['Certificados', 'É ação informativa. Certificados pertencem a sistema externo e permanecem como item de roadmap.'],
                        ['Ativar/Inativar e Arquivar', 'Inativar exige data e motivo. Ativar reabre o contribuinte. Arquivar usa exclusão lógica e preserva histórico financeiro.'],
                    ],
                },
            ],
        },
        '/app/dashboard': {
            title: 'Ajuda: Painel de Governança',
            tabs: [
                {
                    label: 'Objetivo',
                    sections: [
                        ['Função do painel', 'O dashboard resume a saúde operacional e financeira do sindicato em um ponto de partida rápido para governança. Ele não substitui Relatórios nem Arrecadação, mas aponta tendências e volumes principais.'],
                        ['Período', 'Os filtros Ano, Mês e Semana afetam os cards financeiros e o gráfico de arrecadação. A visão anual agrupa por mês; a mensal agrupa por dia; a semanal agrupa por dia da semana.'],
                        ['Contribuintes ativos', 'É uma fotografia atual da base cadastral ativa. Esse número não muda com o filtro de período porque representa a base vigente do sindicato.'],
                    ],
                },
                {
                    label: 'Indicadores',
                    sections: [
                        ['Total arrecadado', 'Soma os valores pagos de boletos pagos ou parcialmente pagos dentro do período selecionado. Boletos cancelados não entram.'],
                        ['Contribuintes pagantes', 'Conta contribuintes distintos que tiveram ao menos um boleto pago ou parcialmente pago no período. Não é quantidade de boletos.'],
                        ['Boletos emitidos', 'Conta boletos não cancelados emitidos no período filtrado. Use esse indicador para acompanhar volume operacional de cobrança.'],
                        ['Gráfico de arrecadação', 'Mostra a distribuição da arrecadação no período escolhido, sempre usando data de pagamento e valor pago.'],
                    ],
                },
                {
                    label: 'Drilldowns',
                    sections: [
                        ['Card Contribuintes ativos', 'Ao clicar, abre uma análise de evolução cadastral e expansão territorial por cidade/base. Isso ajuda a visualizar crescimento e distribuição da base.'],
                        ['Card Contribuintes pagantes', 'Ao clicar, compara o período atual com o período anterior equivalente e separa quem continuou pagando, quem começou ou retornou e quem parou de pagar.'],
                        ['Uso gerencial', 'Esses detalhes apoiam conversa de governança: retenção de pagantes, retomada de contribuintes, perda de adimplência e expansão territorial.'],
                    ],
                },
            ],
        },
        '/app/escritorios': {
            title: 'Ajuda: Escritórios',
            tabs: [
                {
                    label: 'Visão geral',
                    sections: [
                        ['Objetivo', 'Cadastrar escritórios de contabilidade como entidades operacionais de suporte. Escritórios agrupam contribuintes, contatos e localização, mas não são usuários do SindG.'],
                        ['Cadastro e edição', 'Novo Escritório e Editar usam o mesmo modal em abas. Ao editar, identificação, localização, responsáveis e contatos devem ser preservados até o operador alterar.'],
                        ['Documento', 'CPF/CNPJ é opcional para Escritórios. Se informado, deve ser válido para o tipo selecionado. Documento duplicado gera aviso para revisão, mas não bloqueia automaticamente nesta fase.'],
                        ['CRC', 'CRC é informativo, opcional e ligado ao responsável técnico. O cadastro pode ser concluído sem CRC, evitando dados inventados para vencer validação.'],
                    ],
                },
                {
                    label: 'Automações',
                    sections: [
                        ['CNPJ', 'Quando o documento for um CNPJ válido, BrasilAPI e CNPJJá podem sugerir razão social, fantasia, endereço e o primeiro contato vazio. O CNPJJá público limita a 5 consultas por minuto por IP e pode ter até 45 dias de defasagem; valores já digitados nunca são substituídos.'],
                        ['CEP', 'CEP preenche endereço, cidade e UF quando disponível. Escritório não precisa pertencer à base territorial do sindicato para ser cadastrado.'],
                        ['Contatos', 'A aba de contatos permite registrar pessoas, e-mails, telefones, função, contato principal e status ativo. Apenas contatos ativos entram nas regras de e-mail do escritório, conforme preferência configurada em Institucional.'],
                        ['Carteira', 'Carteira é a lista de contribuintes atendidos pelo escritório. Ela é resultado dos vínculos nos contribuintes, não uma edição em massa dentro do escritório.'],
                    ],
                },
                {
                    label: 'Ações',
                    sections: [
                        ['Detalhes', 'Abre uma visão somente leitura com identificação, localização, contatos, métricas e carteira de contribuintes vinculados.'],
                        ['Editar', 'Abre o cadastro preenchido. Alterar contatos ou endereço não deve apagar a carteira de contribuintes.'],
                        ['Ativar/Inativar', 'Altera o uso operacional do escritório. Inativar não remove histórico nem desvincula contribuintes automaticamente.'],
                        ['Arquivar', 'Arquivar escritório usa exclusão lógica e só é permitido quando não houver contribuintes ativos vinculados. Caso contrário, o sistema deve orientar inativação ou transferência da carteira.'],
                    ],
                },
            ],
        },
        '/app/master-data': {
            title: 'Ajuda: Cadastros Base',
            tabs: [
                {
                    label: 'Visão geral',
                    sections: [
                        ['Objetivo', 'Manter os cadastros de referência usados pelo sindicato em Contribuintes, CCT, Boletos, Arrecadação, Relatórios e Mala Direta.'],
                        ['Abas', 'A página reúne Cidades, CNAEs, Regimes, Portes, Bancos, Agências, Contas, Feriados e Tipos de Contribuição. Use a busca de cada aba para localizar registros antes de criar duplicidades.'],
                        ['Ações comuns', 'Novo abre modal limpo; Editar preserva dados não alterados; Alternar status ativa/inativa sem apagar histórico; Inativar preserva vínculos e evita exclusão física.'],
                        ['Registros inativos', 'Itens inativos continuam no histórico, mas não devem aparecer em novos vínculos operacionais quando isso puder gerar erro de cálculo, boleto ou validação.'],
                    ],
                },
                {
                    label: 'Base cadastral',
                    sections: [
                        ['Cidades', 'Definem a base territorial e são usadas em Contribuintes, Feriados, Relatórios e Mala Direta. Código IBGE e CEP de referência ajudam integrações e saneamento.'],
                        ['CNAEs', 'Representam atividades econômicas. Alimentam CNAE principal, CNAEs secundários, filtros gerenciais, REPIS e relatórios por atividade.'],
                        ['Regimes', 'Definem o regime/enquadramento jurídico do contribuinte e podem restringir Tipos de Contribuição.'],
                        ['Portes', 'Definem o porte do contribuinte. São usados em filtros, REPIS, CCT e tabelas de contribuição fixas por porte. O campo Ordem de impressão define a sequência no boleto, por exemplo MEI, ME, EPP e DEMAIS.'],
                    ],
                },
                {
                    label: 'Bancos',
                    sections: [
                        ['Bancos', 'Guardam FEBRABAN e nome usados pelo tenant. A logo bancária é global e gerenciada pela SHZ; no tenant ela é apenas aplicada automaticamente pelo FEBRABAN.'],
                        ['Agências', 'Representam a unidade física/comercial do banco: banco, agência, dígito, nome, contato e telefone. Convênio, carteira e sequenciais não ficam aqui.'],
                        ['Contas', 'Guardam parâmetros financeiros e de integração: agência, conta, tipo, finalidade interna, convênio, carteira, variação, sequenciais, taxa, registro bancário e Bolepix.'],
                        ['Finalidade interna', 'É um rótulo operacional da conta. Não substitui Tipo de Contribuição; o vínculo arrecadatório fica em Tipos de Contribuição.'],
                        ['Registro bancário', 'A opção Registrar boletos desta conta no banco controla se a conta pode participar de registro via API ou CNAB. Se estiver desativada, a operação deve ser bloqueada com orientação amigável.'],
                        ['Conta sem uso', 'Tipo Sem uso serve para manter histórico, mas não deve aparecer em novos vínculos operacionais, Tipos de Contribuição ou remessas.'],
                        ['Bolepix', 'Só é usado quando a conta estiver habilitada, com chave Pix válida e provider bancário compatível. A segunda via só exibe QR/copia-e-cola quando o banco retornar esses dados.'],
                        ['Coerência bancária', 'API e CNAB devem casar com o FEBRABAN da conta: Sicoob com 756, BB com 001 e Caixa com 104 quando implementado.'],
                    ],
                },
                {
                    label: 'Feriados',
                    sections: [
                        ['Objetivo', 'Feriados alimentam o calendário do sindicato. A prorrogação de vencimento só usa esse calendário quando a opção da aba está ligada.'],
                        ['Prorrogar vencimento', 'A opção Prorrogar vencimento em fim de semana ou feriado fica nesta aba. Ligada, o vencimento vai para o próximo dia útil. Desligada, o vencimento permanece no dia definido, mesmo em sábado, domingo ou feriado. Boletos já emitidos não são recalculados.'],
                        ['Nacionais', 'Feriados nacionais sincronizados aparecem como somente leitura e valem para todos os municípios.'],
                        ['Municipais', 'Feriados municipais são cadastrados por cidade do tenant e valem somente para aquela cidade. Não devem afetar boletos de outras cidades.'],
                        ['Replicar ano anterior', 'Quando não houver feriados municipais no ano selecionado, o sistema pode sugerir replicar o ano anterior. Revise as datas depois, pois feriados móveis podem mudar.'],
                    ],
                },
                {
                    label: 'Contribuições',
                    sections: [
                        ['Tipos de Contribuição', 'Configuram definição, conta bancária, periodicidade, estratégia de cálculo, certificado, enquadramento, encargos e instruções bancárias.'],
                        ['CCT', 'Valores, faixas de capital, alíquotas, parcelas e vencimentos ficam no módulo CCT e Tabelas de Valores, não nesta aba.'],
                        ['Enquadramento', 'Se nenhum regime ou porte for selecionado, o tipo fica sem restrição. Novos regimes/portes ativos também passam a ser elegíveis.'],
                        ['Detalhes', 'Use Detalhes para conferir conta, restrições, encargos e tabelas CCT relacionadas antes de editar ou inativar.'],
                    ],
                },
            ],
        },
        '/app/cct': {
            title: 'Ajuda: CCT e Tabelas de Valores',
            tabs: [
                {
                    label: 'Objetivo',
                    sections: [
                        ['Função da página', 'Aqui ficam as regras de valor da arrecadação: faixas, portes, alíquotas, parcelas, vencimentos e descrições impressas no boleto.'],
                        ['Separação de responsabilidades', 'Tipos de Contribuição define o produto arrecadatório, conta bancária, enquadramento e instruções. CCT define quanto cobrar em cada exercício.'],
                        ['Tabela completa', 'Uma tabela CCT completa é o conjunto de linhas com o mesmo tipo de contribuição e exercício. Para tipos fixos, cada porte que deve aparecer no boleto precisa ter sua própria linha nessa mesma tabela. A ordem exibida no boleto vem de Cadastros Base > Portes.'],
                        ['Tabela usada na emissão', 'Alterar uma linha já usada em boleto atualiza a tabela das próximas emissões e preserva o boleto já emitido, com o valor original e a faixa da emissão.'],
                    ],
                },
                {
                    label: 'Cadastro',
                    sections: [
                        ['Linha CCT', 'Cada cadastro representa uma linha da tabela. Para tipos fixos por porte, cadastre uma linha para cada porte que deve aparecer no boleto.'],
                        ['Fixo por porte', 'O campo Porte é obrigatório. O valor/parcela representa o valor daquele porte no exercício informado.'],
                        ['Progressivo por capital', 'Use faixa inicial/final, alíquota, mínimo, máximo e parcela para montar a progressão por capital social.'],
                        ['Descrição impressa', 'O campo Descrição impressa da linha é o texto exibido na tabela do boleto, como a faixa de faturamento do porte.'],
                        ['Duplicidade', 'O sistema bloqueia faixa nova que invada outra faixa ativa do mesmo tipo, exercício e porte. A mensagem cita a outra faixa (início, fim e linha). Uma vizinha válida começa em fim + R$ 0,01. Se início e fim não mudarem, a faixa que já cruza pode ser salva, com aviso de que a fronteira continua cruzada.'],
                    ],
                },
                {
                    label: 'Filtros',
                    sections: [
                        ['Busca e filtros', 'Use busca por tipo, porte ou descrição, além de filtros por tipo, exercício, uso e alertas.'],
                        ['Exercício', 'O campo de exercício aceita digitação/busca para evitar listas longas.'],
                        ['Uso', 'Em uso indica linha vinculada a boletos. Livre indica linha ainda sem vínculo financeiro histórico.'],
                        ['Alertas', 'Mostra tabelas progressivas com gaps ou incompletas. A validação é consultiva nesta fase.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Linha em uso', 'Quando uma linha já gerou boleto, o valor emitido permanece no boleto. Salvar atualiza a tabela das próximas emissões. Excluir a linha continua bloqueado enquanto houver boleto.'],
                        ['Sobreposição', 'Gaps entre faixas geram alerta sem bloquear salvamento. Intervalo novo que cruza outra faixa ativa é recusado, e a mensagem cita a outra faixa. Início e fim iguais aos já gravados não são recusados por um cruzamento antigo.'],
                        ['Reflexo no boleto', 'Boletos já emitidos mostram a faixa e a tabela gravadas na emissão, mesmo que a tabela vigente tenha mudado. O valor cobrado continua o valor original do boleto. Novos boletos usam a tabela ativa do tipo e do exercício.'],
                    ],
                },
            ],
        },
        '/app/boletos': {
            title: 'Ajuda: Boletos e Guias',
            tabs: [
                {
                    label: 'Visão geral',
                    sections: [
                        ['Separação da tela', 'A aba Boletos Patronal concentra boletos comuns e API bancária. A aba Boletos Sindical concentra guias SITCS/GRCSU da Caixa. Essa separação evita misturar boleto comum com guia sindical.'],
                        ['Tipos de contribuição', 'No filtro de Boletos Patronal aparecem apenas tipos que não são SITCS. No filtro de Boletos Sindical aparecem apenas tipos vinculados a conta Caixa com SITCS habilitado.'],
                        ['Lotes internos', 'O filtro de lote mostra apenas lotes que ainda possuem boletos ou guias vinculados. Lotes órfãos de teste ou sem registros ativos não devem aparecer.'],
                        ['Diagnóstico de geração', 'Use para conferir, por tipo e exercício, quantos contribuintes já possuem cobrança, quantos ainda não possuem e quais estão sem valor CCT aplicável. A consulta não gera cobranças nem altera cadastros.'],
                    ],
                },
                {
                    label: 'Boletos',
                    sections: [
                        ['Geração', 'Gerar patronal cria boletos para contribuintes ativos vinculados ao tipo de contribuição, respeitando CCT ativa, exercício, vencimento, escritórios, cidades e contribuintes selecionados. No modal, use Marcar todos, Todos exceto escrita própria ou selecione escritórios manualmente; vazio inclui todas as carteiras. Em Cidades, vazio inclui todas; a lista mostra só cidades com contribuintes ativos vinculados a tipos de contribuição. Sem CCT ativa para o exercício, a geração fica bloqueada. Boleto cancelado ou removido da lista não impede nova geração na mesma faixa (exceto título ainda registrado via API). O aviso de adiamento e a marca "(ajustado)" no preview só aparecem quando Prorrogar vencimento em fim de semana ou feriado está ligada em Cadastros Base > Feriados. Desligada, a data exibida é a data informada.'],
                        ['Filtros', 'Status, exercício, tipo, contribuinte, escritório, lote interno e dia gerado afetam a lista, impressão em lote, envio por e-mail e cancelamento em lote. Em filtros avançados, DV geral filtra pelo 4º dígito da linha digitável (DV geral do código de barras). Escritório filtra a carteira do contador.'],
                        ['Segunda via', 'Disponível para boletos em aberto ou parciais. O preview recalcula encargos para a data de referência sem gravar esses valores no boleto.'],
                        ['API bancária', 'Boletos registrados via API podem sincronizar status, alterar vencimento e receber Bolepix quando a conta estiver configurada. Alteração de vencimento só atualiza localmente se o banco aceitar.'],
                        ['Sincronizar pagamentos', 'Pede ao Sicoob as liquidações do período informado (máximo de 15 dias, em janelas de 2 dias) e registra a baixa dos boletos encontrados. A mensagem permanece na tela. Erros bancários aparecem como texto operacional, sem token, stack trace ou payload bruto.'],
                    ],
                },
                {
                    label: 'Boletos Sindical',
                    sections: [
                        ['Guia sindical', 'Boletos Sindical usam template GRCSU, inclusive guias legadas. O código de barras segue a regra SIGCB Caixa, mas o visual de impressão é de guia.'],
                        ['Filtros', 'A aba Guias permite filtrar por status, tipo SITCS, exercício, lote interno, escritório, contribuinte e DV geral (4º dígito isolado da linha digitável SIGCB — não é código do beneficiário). O tipo só lista contribuições configuradas para SITCS.'],
                        ['Nosso número e código de barras', 'Boletos Sindical com nosso número e valor válido devem possuir código de barras e linha digitável. Guias legadas canceladas ou zeradas podem permanecer sem código por não serem pagáveis.'],
                        ['Homologação Caixa', 'O botão H gera amostra GRCSU com nosso número informado (não grava na Caixa). O kit DV 1–9 abre 9 páginas: o sistema busca nosso números sequenciais até cobrir cada DV geral possível no SIGCB (1 a 9; o 4º campo da linha digitável não usa 0). Use uma guia real como base; opcionalmente informe NN inicial no modal.'],
                        ['Remessas', 'Remessas geram arquivo CNAB240 para o Portal da Entidade/SITCS usando o próximo sequencial da conta Caixa selecionada. Entram apenas guias elegíveis em aberto e ainda não enviadas.'],
                        ['Confirmação SITCS', 'Após transmitir a remessa, importe o arquivo de confirmação .RET, .RET.bin ou .REM.bin para registrar aceites e rejeições de pré-crítica. Esse retorno não é o mesmo que pagamento.'],
                        ['Retorno D+1', 'No dia útil seguinte, importe o retorno de liquidação do SITCS para baixar pagamentos confirmados pela Caixa. Quando o arquivo trouxer valor bruto e líquido, o sistema mostra o valor pago pelo contribuinte, o valor do sindicato e o repasse SITCS separado de tarifa bancária. Divergências ficam para conciliação.'],
                    ],
                },
                {
                    label: 'Ações',
                    sections: [
                        ['Baixa manual', 'Registra pagamento auditado pelo operador. O modo Atualizado usa o total calculado; Sem correções / acordo quita pelo valor informado para pagamentos por chave Pix, legado ou autorização interna.'],
                        ['Desconsiderar baixa', 'Só vale para baixas manuais em boletos ou guias com status Pago ou Parcial. Pagamentos por API, retorno bancário ou conciliação são fatos bancários e não devem ser desconsiderados pela ação manual.'],
                        ['Restaurar baixa', 'Restaura uma baixa desconsiderada para o status anterior, preservando a auditoria da desconsideração e da restauração.'],
                        ['Cancelar', 'Cancela cobrança em aberto com justificativa. Para boleto API, cancelamento ou baixa bancária precisa respeitar o provedor; o sistema não deve forjar um status local incompatível com o banco.'],
                        ['Reabrir', 'Reabre cobranças canceladas somente quando isso é seguro localmente. Cobranças registradas via API não devem ser reabertas apenas no SindG.'],
                    ],
                },
                {
                    label: 'E-mail',
                    sections: [
                        ['Envio', 'O envio usa o SMTP configurado em Institucional. O SindG registra tentativa, destinatário resolvido, assunto, status e erro amigável quando houver.'],
                        ['Enviado não é lido', 'Status Enviado significa que o SMTP aceitou a mensagem. Isso não garante entrega na caixa de entrada, leitura, abertura, spam ou bounce posterior.'],
                        ['Envio filtrado', 'Usa os filtros atuais da aba Boletos. O limite por lote vem de Institucional > E-mail/SMTP; para volumes grandes, refine os filtros e envie em etapas.'],
                        ['Consolidar por escritório', 'Quando o destinatário é o escritório, o lote pode consolidar boletos do mesmo escritório em um único e-mail com links individuais. Cópias para contribuinte, quando habilitadas, continuam individuais.'],
                        ['Ignorados', 'Boletos sem e-mail resolvido, fora da regra do lote ou acima do limite operacional aparecem como ignorados para saneamento cadastral, não como erro de envio.'],
                        ['Impressão sem e-mail', 'Em Ferramentas, marque "Somente sem e-mail elegível para envio" para imprimir quem não entra no envio por e-mail (mesma política do template em Institucional). Combine com escritório e/ou cidade (ex.: escrita própria de uma cidade).'],
                        ['Filtro cidade', 'Lista apenas cidades com contribuintes ativos vinculados a tipos de contribuição. Afeta lista, envio filtrado, impressão e cancelamento em lote. Na geração de novos boletos, use o campo Cidades no modal Gerar patronal.'],
                        ['Impressão em lotes', 'O botão "Imprimir lote filtrado" abre um plano: total de boletos, lotes de até 100 com o escritório de cada recorte, botão Imprimir por lote e Marcar impresso (persiste por conjunto de filtros). Limpar marcações reinicia o controle para a mesma combinação de filtros.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Auditoria', 'Geração, baixa manual, cancelamento, desconsideração, restauração, remessa, retorno, conciliação, exportação e envio de e-mail devem manter trilha auditável.'],
                        ['Banco como fonte', 'Pagamentos confirmados por API, retorno ou conciliação bancária são fatos externos. O operador pode revisar divergências, mas não deve apagar o fato bancário com baixa manual inversa.'],
                        ['Dados sensíveis', 'Mensagens de erro, histórico de e-mail e retornos bancários devem evitar expor documentos completos, tokens, certificados, payloads bancários crus ou stack traces.'],
                        ['Permissões', 'Visualização, geração/cancelamento, baixa manual, remessa, retorno, conciliação, instruções e e-mail dependem de permissões específicas do usuário e features contratadas pelo tenant.'],
                    ],
                },
            ],
        },
        '/app/arrecadacao': {
            title: 'Ajuda: Arrecadação',
            tabs: [
                {
                    label: 'Painel',
                    sections: [
                        ['Objetivo', 'Consolidar a visão operacional da arrecadação com base nos boletos emitidos, pagos, parciais, abertos, vencidos e cancelados.'],
                        ['Leitura', 'A tela é principalmente consultiva. Geração, baixa manual, cancelamento e CNAB continuam em Boletos.'],
                        ['Cálculos', 'Cancelados ficam fora de previsto, recebido e vencido. Em aberto e vencido usam o saldo entre total devido e valor pago.'],
                        ['KPIs', 'Os cards principais mostram os indicadores mais usados no dia a dia. Indicadores complementares ficam recolhidos para consulta, como abertos/parciais, cancelados, contribuintes inadimplentes e taxa de recebimento.'],
                        ['Filtros', 'Use exercício, tipo, status, escritório, contribuinte, cidade/base, vencimento e pagamento para investigar carteiras, inadimplência, recebimentos e desempenho por contribuição. Ao abrir a tela, o exercício padrão é o ano mais recente que já tem boleto; escolha Todos para ver todos os exercícios.'],
                        ['Ações com filtros', 'Filtrar, imprimir e exportar ficam junto dos filtros porque usam exatamente o recorte selecionado. A impressão do painel inclui KPIs, por tipo, por escritório, por cidade/base, inadimplência (amostra), pagamentos e lotes recentes. Extrato bancário e conciliação possuem filtros próprios em suas abas.'],
                    ],
                },
                {
                    label: 'Abas',
                    sections: [
                        ['Por Tipo', 'Resume emitidos, pagos, vencidos, previsto, recebido e em aberto por tipo de contribuição.'],
                        ['Por Escritório', 'Mostra a carteira financeira por escritório, útil quando o sindicato opera boletos, cobranças e comunicação por contador responsável. Use Imprimir esta aba para gerar a lista completa na folha (sem paginação da tela).'],
                        ['Imprimir esta aba', 'Botão ao lado das abas: imprime só a visualização ativa (por tipo, escritório, cidade, inadimplência, lotes ou pagamentos), respeitando os filtros do painel. Balanço usa impressão própria; extrato e conciliação não possuem impressão por aba.'],
                        ['Por Cidade/Base', 'Mostra a arrecadação por cidade/base territorial para leitura de cobertura e inadimplência regional.'],
                        ['Inadimplência', 'Lista contribuintes com saldo vencido, vencimento mais antigo e valor em aberto.'],
                        ['Lotes', 'Mostra lotes gerados em Boletos, com tipo, exercício, vencimento, status, quantidade e total. Os filtros por escritório, contribuinte, cidade, status e pagamento limitam os lotes que possuem boletos correspondentes.'],
                        ['Contribuições pagas', 'Lista pagamentos efetivos e parciais, com origem, status e protocolo.'],
                    ],
                },
                {
                    label: 'Extrato',
                    sections: [
                        ['Uso', 'Extrato bancário é conferência de tesouraria. Ele consulta bancos configurados por conta e período.'],
                        ['Resultado', 'Mostra saldo atual, saldo anterior, créditos, débitos, quantidade de lançamentos e histórico de consultas.'],
                        ['Limite operacional', 'Extrato não substitui retorno, webhook ou baixa manual. Ele não deve baixar boleto sozinho fora da regra de conciliação.'],
                        ['Exportação', 'CSV do extrato exige permissão e deve respeitar tenant e mascaramento de dados sensíveis.'],
                    ],
                },
                {
                    label: 'Conciliação',
                    sections: [
                        ['Objetivo', 'Cruzar lançamentos do extrato com boletos para identificar pagamentos, taxas, estornos, depósitos diretos e itens sem vínculo.'],
                        ['Itens', 'OK indica vínculo forte. Possível vínculo, sem vínculo, taxa, estorno e depósito direto exigem conferência do operador.'],
                        ['Resolver', 'A resolução manual exige justificativa e só deve permitir boletos do mesmo tenant e conta bancária.'],
                        ['LGPD', 'Documentos e identificadores bancários devem aparecer mascarados sempre que o dado completo não for necessário para a decisão.'],
                    ],
                },
            ],
        },
        '/app/repis': {
            title: 'Ajuda: REPIS',
            tabs: [
                {
                    label: 'Objetivo',
                    sections: [
                        ['Finalidade', 'REPIS é a área de conformidade que verifica se o contribuinte atende às regras internas para regularidade/REPIS no exercício selecionado.'],
                        ['Gatekeeper', 'O SindG atua como validador de elegibilidade. Ele não emite certificado REPIS; ele calcula apto/inapto para apoiar o sistema externo responsável pela emissão.'],
                        ['Critérios', 'A validação cruza contribuinte ativo, base territorial/econômica, porte elegível, status cadastral e contribuições obrigatórias pagas no exercício.'],
                        ['Resumo', 'Cards mostram total, aptos, inaptos, não validados e overrides para leitura rápida do exercício.'],
                    ],
                },
                {
                    label: 'Operação',
                    sections: [
                        ['Exercício', 'Use o campo pesquisável de exercício para carregar o ano de análise. Validar exercício reprocessa todos os contribuintes do tenant.'],
                        ['Portes elegíveis', 'Definem quem pode ser considerado apto. Alteração dessa regra exige permissão de override e fica auditada.'],
                        ['Filtros', 'Busca, status e porte filtram a listagem sem alterar dados. Use para revisar pendências antes de validar em lote.'],
                        ['Detalhes', 'Mostra o snapshot de critérios, contribuições obrigatórias e pendências que justificam o resultado.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Permissões', 'Visualizar exige REPIS contratado e permissão de view. Validar e override exigem permissões específicas.'],
                        ['Override', 'Override manual exige justificativa objetiva, sem dados pessoais sensíveis. A decisão fica auditada para rastreabilidade jurídica.'],
                        ['LGPD', 'Documentos devem aparecer com botão de cópia e mascaramento conforme política do sistema. Justificativas devem conter somente fatos necessários.'],
                    ],
                },
            ],
        },
        '/app/relatorios': {
            title: 'Ajuda: Relatórios',
            tabs: [
                {
                    label: 'Visão geral',
                    sections: [
                        ['Objetivo', 'Centralizar consultas gerenciais e exportações financeiras e cadastrais, deixando Arrecadação como painel operacional do dia a dia.'],
                        ['Financeiro', 'Extrato, contribuições pagas, contribuições em aberto, inadimplência e resumos usam boletos como fonte de verdade.'],
                        ['Cadastral', 'Relatórios de contribuintes, escritórios e cadastros base respeitam filtros e isolamento por tenant.'],
                        ['Gerar sob demanda', 'A página não carrega o relatório automaticamente ao abrir. Escolha os filtros e clique em Gerar para evitar consultas pesadas desnecessárias. Durante consultas longas, o sistema mostra um carregamento global e bloqueia o botão até concluir.'],
                        ['Indicadores', 'A faixa de valores fica recolhida em Indicadores do relatório. Abra quando precisar conferir totais e KPIs calculados com os filtros atuais.'],
                        ['Saídas', 'Imprimir abre relatório HTML em nova aba. Exportar CSV é auditado e limitado a usuários com permissão específica. Os botões ficam na faixa “Ações com os filtros atuais” porque usam o relatório e filtros selecionados.'],
                        ['Impressão em blocos', 'Resultados com mais de 10.000 registros são divididos em blocos numerados. A ordenação e os resumos consideram o conjunto completo, não apenas o bloco aberto.'],
                        ['Valor líquido', 'Nos relatórios de pagamentos, corresponde ao valor pago pelo contribuinte menos a tarifa bancária e o repasse SITCS. Desconto e juros já estão refletidos no pagamento registrado.'],
                    ],
                },
                {
                    label: 'Filtros',
                    sections: [
                        ['Filtros principais', 'Relatório, exercício, tipo de contribuição e status ficam sempre visíveis para consultas rápidas.'],
                        ['Filtros avançados', 'Use a área retrátil para combinar vencimento, pagamento, cidade, CNAE, regime, porte, escritório, REPIS, mala direta, status cadastral, cadastro de/até e ordenações de listagem.'],
                        ['Como combinar', 'Os filtros são cumulativos: ao informar exercício, cidade e tipo, o relatório retorna apenas dados que atendam aos três critérios ao mesmo tempo.'],
                        ['Chips aplicados', 'Os chips abaixo dos filtros mostram o que está ativo antes de gerar, imprimir ou exportar.'],
                    ],
                },
                {
                    label: 'Modelos',
                    sections: [
                        ['Compatibilidade com o legado', 'A central cobre extrato financeiro, listagens, resumos por atividade/escritório/município, contribuições pagas, contribuições em aberto, inadimplência e protocolos REPIS. Etiquetas ficam em Mala Direta.'],
                        ['Listagens', 'Para os modelos do menu Listagens do legado, selecione Relatório: Contribuintes e use Modelo da listagem nos filtros avançados.'],
                        ['Resumos', 'Para os modelos do menu Resumos, selecione Resumos / Consolidação e escolha o modelo. Tipo de contribuição corresponde ao antigo resumo por tipo de arrecadação.'],
                        ['Pagas e em aberto', 'Contribuições pagas e Contribuições em aberto possuem modelos próprios: analítico, geral, dia a dia e agrupamentos quando disponíveis.'],
                        ['Quadro-resumo', 'O Extrato imprimível exibe um quadro por tipo de contribuição antes da lista analítica, facilitando a conferência rápida.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Permissões', 'Visualizar relatórios exige permissão de leitura. Exportar CSV exige permissão de exportação.'],
                        ['Tenant', 'Todos os relatórios devem filtrar pelo tenant da sessão; nunca pelo tenant informado no request.'],
                        ['Dados pessoais', 'Relatórios cadastrais podem exibir dados de contato na tela, mas exportação de e-mails/telefones deve ser restrita a usuários autorizados.'],
                        ['Auditoria', 'Impressões e exportações formais devem registrar relatório, filtros e volume quando aplicável.'],
                    ],
                },
            ],
        },
        '/app/mala-direta': {
            title: 'Ajuda: Etiquetas',
            tabs: [
                {
                    label: 'Destinatários',
                    sections: [
                        ['Objetivo', 'Selecionar contribuintes elegíveis para geração de etiquetas postais ou exportação CSV.'],
                        ['Elegibilidade', 'Entram apenas contribuintes ativos com mala direta habilitada no cadastro.'],
                        ['Destino das etiquetas', 'O filtro "Destino" define se as etiquetas usam o endereço do próprio contribuinte ou do escritório de contabilidade vinculado. No modo escritório, a lista é deduplificada por escritório — uma etiqueta por escritório, independente de quantos contribuintes ele atende.'],
                        ['Filtros principais', 'Modelo de impressão, destino, cidade, CNAE, escritório e contribuinte ficam visíveis para segmentação rápida.'],
                        ['Filtros avançados', 'Regime, porte, REPIS, exercício/tipo pago, datas de pagamento, datas de cadastro, endereço pendente e pagantes no período ficam em área retrátil.'],
                        ['Filtros acumulados', 'Todos os filtros são cumulativos e valem tanto para CSV quanto para a impressão de etiquetas.'],
                        ['Cidade e escritório', 'Cidade filtra o endereço do contribuinte (modo contribuinte) ou a cidade do escritório (modo escritório). Combine com escritório e exercício/tipo do boleto em aberto.'],
                        ['Sem e-mail patronal', 'Em filtros avançados, marque "Somente boleto em aberto sem e-mail elegível" e informe exercício/tipo — mesma regra do envio e da impressão de boletos em Boletos e Adimplência. Não exige "Emitir mala direta" no cadastro.'],
                        ['Endereço', 'Registros com endereço incompleto aparecem sinalizados. A geração não é bloqueada, mas etiquetas incompletas devem ser revisadas antes de imprimir.'],
                    ],
                },
                {
                    label: 'Etiquetas',
                    sections: [
                        ['CSV', 'Exporta destinatários filtrados em UTF-8 com separador ponto e vírgula, respeitando permissão e tenant.'],
                        ['Modelos', 'Modelos de etiqueta permitem folha adesiva, envelope ou malote, com colunas, linhas, margens, fonte, remetente e texto adicional configuráveis.'],
                        ['Impressão', 'Imprimir etiquetas abre HTML em nova aba usando o modelo selecionado (ou o padrão do tenant quando nenhum for escolhido).'],
                        ['Folha parcial Pimaco', 'Informe linha e coluna da primeira etiqueta (ex.: linha 1, coluna 2) para reaproveitar folhas já parcialmente usadas. O modelo deve ter o mesmo número de colunas/linhas do cartão (ex. Pimaco 6180: cadastre um modelo A4 2×5 com as dimensões do fabricante).'],
                        ['Modo escritório', 'No destino escritório, etiquetas sem endereço cadastrado no escritório são omitidas da impressão. O CSV inclui as colunas do escritório no lugar das do contribuinte.'],
                        ['Pendências', 'Endereço incompleto aparece sinalizado na impressão para orientar o saneamento cadastral.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Permissões', 'Visualizar e exportar/imprimir podem ter permissões diferentes. Botões restritos ficam ocultos ou bloqueados conforme o perfil do usuário.'],
                        ['LGPD', 'Exportações precisam respeitar finalidade e autorização. Documentos e e-mails aparecem mascarados para usuários sem permissão de exportação.'],
                    ],
                },
            ],
        },
        '/app/malling': {
            title: 'Ajuda: Malling',
            tabs: [
                {
                    label: 'Destinatários',
                    sections: [
                        ['Objetivo', 'Selecionar contribuintes elegíveis para campanhas de e-mail do sindicato.'],
                        ['Elegibilidade', 'Entram apenas contribuintes ativos com mala direta habilitada no cadastro.'],
                        ['Destino', 'O filtro "Destino" define se a campanha usa o e-mail do contribuinte ou do escritório de contabilidade. No modo escritório a lista é deduplificada por escritório — um e-mail por escritório, independente de quantos contribuintes ele atende.'],
                        ['Apenas com e-mail', 'O filtro "Apenas com e-mail" restringe a lista a registros que já têm e-mail cadastrado no destino selecionado, reduzindo o volume de ignorados na campanha.'],
                        ['Filtros principais', 'Destino, template de e-mail, cidade, CNAE, escritório e contribuinte ficam visíveis para segmentação rápida.'],
                        ['Filtros avançados', 'Regime, porte, REPIS, exercício/tipo pago, datas de pagamento, datas de cadastro, endereço pendente e pagantes no período ficam em área retrátil.'],
                        ['Filtros acumulados', 'Todos os filtros são cumulativos e valem para a criação da campanha e para o preview de destinatários.'],
                    ],
                },
                {
                    label: 'Campanhas',
                    sections: [
                        ['Fluxo em duas etapas', 'O envio é assíncrono: (1) criar a campanha — seleciona template, aplica os filtros ativos e enfileira os destinatários; (2) clicar em "Processar fila" para disparar em lotes de até 20 por vez.'],
                        ['Template de e-mail', 'Templates definem assunto, HTML, versão texto e variáveis por destinatário: {mensagem}, {contribuinte}, {sindicato}, {opt_out_url}. Selecionar um template no filtro pré-preenche a escolha ao abrir "Criar campanha".'],
                        ['Mensagem da campanha', 'Preencha "Mensagem da campanha" para inserir um texto variável no ponto {mensagem} do template — sem precisar editar o template a cada comunicado.'],
                        ['Preview antes de criar', 'O modal mostra quantos destinatários receberão, quantos serão ignorados e os motivos, antes de confirmar a criação.'],
                        ['Campanhas duplicadas', 'Se já existir campanha pendente com mesmo template, filtros e mensagem, o sistema bloqueia a duplicação.'],
                        ['"Processar fila"', 'Dispara o processamento manual. Cada acionamento processa até 20 itens; filas maiores exigem múltiplos disparos ou um worker agendado.'],
                        ['Ignorados', 'Destinatários sem e-mail válido, com opt-out ou fora da política configurada ficam na lista de ignorados — não são falha de envio, são pendências cadastrais.'],
                        ['Opt-out', 'Cada e-mail inclui link de descadastro. Após o clique, o endereço não recebe novas campanhas e fica registrado como hash por LGPD.'],
                    ],
                },
                {
                    label: 'Configurações',
                    sections: [
                        ['SMTP', 'O status do SMTP aparece no topo da página (ativo/inativo/malling não habilitado). Configure em Institucional → E-mail e SMTP. Exige "Liberar para enviar" e "Permitir uso pela Mala Direta" marcados.'],
                        ['Destinatário', 'A política de destinatário (contribuinte ou escritório, e-mail principal ou todos) é configurada em Institucional → E-mail e SMTP → "Mala Direta — Destinatário". Aparece resumida no topo da página de Malling.'],
                        ['Limites SMTP', 'O SindG controla o tamanho do lote, mas o limite real de volume por hora/dia depende do provedor SMTP contratado. Esses limites externos não garantem entrega em caixa postal.'],
                        ['Diferença de boletos', 'E-mails de Malling são campanhas de comunicação, não transacionais. Boletos têm canal próprio na tela de Boletos.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Permissões', 'Malling exige permissão específica. Usuários sem ela não veem o item na sidebar.'],
                        ['LGPD', 'E-mails em logs e filas aparecem mascarados. Exportações respeitam finalidade e autorização.'],
                        ['Limite', 'POP/IMAP e caixa de entrada não fazem parte do SindG; respostas devem ser tratadas no provedor de e-mail do sindicato.'],
                    ],
                },
            ],
        },
        '/app/importacao-csv': {
            title: 'Ajuda: Importação CSV',
            tabs: [
                {
                    label: 'Importação',
                    sections: [
                        ['Modelos', 'Baixe o modelo do tipo que deseja importar. Contribuintes e escritórios usam modelo completo; campos sem dado podem ficar em branco.'],
                        ['Modo saneamento', 'CNPJs inválidos ou zerados podem entrar com aviso quando forem únicos. Duplicidades e ausência total de CNPJ continuam bloqueadas para evitar conflito no banco.'],
                        ['Prévia', 'A prévia mostra inserções, atualizações, rejeições e avisos. Contribuintes novos precisam de Tipo de Contribuição no CSV ou seleção em lote.'],
                        ['Atualizações', 'Atualizações de contribuintes sem a coluna Tipos de Contribuição mantêm os vínculos já cadastrados. Seleção em lote substitui os vínculos das linhas importadas.'],
                        ['Limites', 'Cada arquivo pode ter até 10.000 linhas e 15 MB. Arquivos XLS/XLSX multiaba não são processados nesta tela.'],
                        ['Inativar ausentes', 'Use apenas quando o arquivo for a base completa daquele cadastro. Cadastros não presentes no CSV serão marcados como inativos.'],
                    ],
                },
                {
                    label: 'Exportação',
                    sections: [
                        ['Colunas', 'Selecione exatamente as colunas necessárias para baixar CSVs destinados a sistemas externos ou saneamento cadastral.'],
                        ['Presets', 'Salve combinações de colunas por tenant, como Carga completa, Sistema externo, Mala direta ou Saneamento cadastral.'],
                        ['Compatibilidade', 'Exportações acompanham os fluxos reimportáveis: contribuintes, escritórios, legado/certificados, cidades, CNAEs, tipos de contribuição e CCT.'],
                    ],
                },
            ],
        },
        '/app/institucional': {
            title: 'Ajuda: Institucional e Equipe',
            tabs: [
                {
                    label: 'Perfil',
                    sections: [
                        ['Objetivo', 'Manter dados institucionais do sindicato usados na interface, relatórios, boletos e comunicações.'],
                        ['Controle do sindicato', 'Nome, nome fantasia, IE, código sindical, endereço, contatos, site, e-mail institucional, e-mail de contribuições e logos são dados editáveis por perfil autorizado.'],
                        ['Código sindical', 'Formato XXX.YYY.ZZZ.SSSSS-S: XXX é a Central Sindical (zeros para patronal), YYY a Confederação, ZZZ a Federação e SSSSS-S o número do Sindicato com dígito verificador. O campo aplica a máscara automaticamente ao digitar.'],
                        ['Controle SHZ', 'CNPJ, subdomínio operacional e vigência do acesso são governança SHZ/contrato e ficam somente leitura para o sindicato.'],
                        ['Identidade visual', 'Logo do sistema, relatórios e boletos são do sindicato. Logo bancária da ficha de compensação é global SHZ por FEBRABAN.'],
                    ],
                },
                {
                    label: 'Portal Público',
                    sections: [
                        ['Exercício vigente', 'O ano preenchido é o único exercício exibido no portal público de boletos. Em branco, o portal mostra todos os anos.'],
                        ['Quem habilita', 'A SHZ liga ou desliga o portal e escolhe os tipos de contribuição publicados. O sindicato ajusta o ano, os e-mails e os contatos exibidos.'],
                        ['Link', 'Com o portal habilitado, a aba mostra o endereço público para copiar ou abrir.'],
                        ['Uso do portal', 'O card "Uso do portal" resume consultas por CNPJ no link público: total de buscas, CNPJs distintos, consultas com cobrança encontrada e as últimas consultas (CNPJ mascarado). Período ajustável em 7, 30 ou 90 dias.'],
                    ],
                },
                {
                    label: 'Boletos',
                    sections: [
                        ['Template global', 'O sindicato escolhe um template aprovado pela SHZ, mas não edita HTML/PHP estrutural do boleto.'],
                        ['Textos gerais', 'Cabeçalho, rodapé, cor principal e exibição de logo/código sindical/e-mail de contribuições são configurados nesta aba.'],
                        ['Textos por tipo', 'Texto antes da tabela, multa/juros, texto após a tabela e chamada das instruções são definidos por tipo de contribuição.'],
                        ['CCT', 'Valores, portes, faixas, alíquotas e vencimentos continuam em CCT e Tabelas de Valores.'],
                    ],
                },
                {
                    label: 'E-mail',
                    sections: [
                        ['SMTP por tenant', 'O SMTP configurado aqui é a conta de saída do sindicato para comunicações transacionais (boletos) e campanhas de Mala Direta digital.'],
                        ['Liberar para enviar', '"Liberar esta conta para enviar e-mail" controla todos os envios transacionais — boletos, notificações e futuros fluxos automáticos. Desabilitado = nenhum e-mail é enviado por esta conta, mesmo com credenciais corretas.'],
                        ['Mala Direta', '"Permitir uso pela Mala Direta" autoriza o módulo de campanhas em massa. Envios de boleto são transacionais e não exigem essa opção — eles dependem apenas de "Liberar para enviar".'],
                        ['Alinhamento de domínio', 'O servidor SMTP autentica envios pelo domínio do usuário SMTP. Se o endereço de envio (From) for de domínio diferente, o servidor receptor pode recusar ou mover para spam. Regra: usuário SMTP e e-mail de envio devem terminar no mesmo domínio.'],
                        ['Teste de conexão', 'Verifica as credenciais SMTP independentemente de "Liberar para enviar". Use para diagnosticar autenticação sem ativar os envios. Salve antes de testar.'],
                        ['Template de boleto', 'O card "Template de E-mail de Boleto" personaliza assunto padrão, texto introdutório, label do botão e assinatura. Use variáveis como {contribuinte}, {vencimento}, {valor} e {sindicato} — substituídas automaticamente a cada envio. No envio individual, os campos são pré-preenchidos e editáveis; no lote, o assunto é renderizado por boleto.'],
                        ['Destinatário dos boletos', 'O campo "Destinatário dos boletos por e-mail" define se os e-mails de boleto vão para o contribuinte ou para o escritório de contabilidade vinculado. Para contribuinte, a política usa email_1, email_2, email_3 ou todos os e-mails válidos do cadastro. Para escritório, a política usa o contato principal, o campo geral do cadastro ou todos os contatos válidos. Quando "escritório" está selecionado e não há e-mail elegível, o sistema usa o contribuinte como fallback.'],
                        ['Agrupar boletos ao escritório', 'Com destinatário "escritório", a opção "Agrupar boletos ao escritório" envia um link público por pacote (até 100 boletos na mesma página HTML, impressão no navegador). Acima de 100 boletos, o sistema divide em partes (assunto 1/2, 2/2). Cópia ao contribuinte continua com link individual por boleto.'],
                        ['Destinatário da Mala Direta', 'O card "Mala Direta — Destinatário" usa a mesma lógica de políticas de e-mail: contribuinte com até 3 campos fixos e escritório com contato principal, campo geral ou todos os contatos válidos. Mala Direta e boletos podem ter preferências diferentes.'],
                        ['Segurança', 'Senha SMTP fica criptografada e não deve ser retornada pela API após salvar. Campo vazio mantém a senha atual.'],
                        ['Limite', 'POP/IMAP/caixa de entrada não fazem parte do SindG; respostas ficam no provedor de e-mail do sindicato.'],
                    ],
                },
                {
                    label: 'Equipe',
                    sections: [
                        ['Usuários tenant', 'A aba Equipe gerencia usuários internos do sindicato. Usuários globais SHZ não aparecem aqui.'],
                        ['Perfis', 'Operador executa rotinas permitidas. Admin Sindicato gerencia módulos contratados conforme permissões.'],
                        ['Licenças', 'Criação e reativação respeitam limite de usuários ativos quando configurado.'],
                        ['Ações', 'Editar, ativar/inativar, bloquear e redefinir senha devem respeitar permissões e gerar auditoria.'],
                    ],
                },
            ],
        },
        '/app/users': {
            title: 'Ajuda: Equipe do Sindicato',
            sections: [
                ['Objetivo', 'Gerenciar usuários internos do sindicato, papéis, status e redefinição de senha.'],
                ['Segurança', 'Super admins não são geridos por esta tela. Usuários tenant permanecem isolados dentro do próprio tenant.'],
                ['Licenças', 'A criação respeita limite de usuários quando configurado. Limite nulo representa usuários ilimitados.'],
                ['Ações', 'Editar altera dados básicos e papel permitido. Redefinir senha gera nova senha auditada. Bloquear impede acesso do usuário.'],
            ],
        },
        '/admin/shz/sindicatos': {
            title: 'Ajuda: Sindicatos',
            sections: [
                ['Objetivo', 'Gerenciar tenants/sindicatos atendidos pela SHZ e acessar o modo suporte quando permitido.'],
                ['Isolamento', 'Usuários SHZ são globais e não pertencem a tenant. Dados operacionais continuam pertencendo ao sindicato.'],
                ['Ações', 'Detalhes abre configurações do sindicato. Modo suporte exige chamado e finalidade, pode pedir senha e 2FA novamente após 15 minutos e dura no máximo 60 minutos.'],
                ['Segurança', 'Suspensão de tenant afeta acesso operacional do sindicato, mas não bloqueia o painel SHZ.'],
            ],
        },
    };

    function normalizePath(path) {
        const clean = String(path || '/').replace(/\/+$/, '') || '/';

        if (clean.startsWith('/app/boletos/')) return '/app/boletos';
        if (clean.startsWith('/app/contribuintes/')) return '/app/contribuintes';
        if (clean.startsWith('/app/escritorios/')) return '/app/escritorios';
        if (clean.startsWith('/app/master-data/')) return '/app/master-data';
        if (clean.startsWith('/app/cct/')) return '/app/cct';
        if (clean.startsWith('/app/arrecadacao/')) return '/app/arrecadacao';
        if (clean.startsWith('/app/repis/')) return '/app/repis';
        if (clean.startsWith('/app/relatorios/')) return '/app/relatorios';
        if (clean.startsWith('/app/mala-direta/')) return '/app/mala-direta';
        if (clean.startsWith('/app/malling/')) return '/app/malling';
        if (clean.startsWith('/app/institucional/')) return '/app/institucional';
        if (clean.startsWith('/app/users/')) return '/app/users';
        if (clean === '/admin/shz/tenants') return '/admin/shz/sindicatos';
        if (clean.startsWith('/admin/shz/sindicatos/')) return '/admin/shz/sindicatos';
        if (clean.startsWith('/admin/shz/sindicato/')) return '/admin/shz/sindicato';
        if (clean.startsWith('/admin/shz/users/')) return '/admin/shz/users';
        if (clean.startsWith('/admin/shz/provider-settings/')) return '/admin/shz/provider-settings';
        if (clean.startsWith('/app/audit')) return '/app/auditoria';
        if (clean.startsWith('/app/auditoria')) return '/app/auditoria';

        return clean;
    }

    function ensureModal() {
        let modal = document.getElementById('sindgPageHelpModal');

        if (modal) {
            return modal;
        }

        document.body.insertAdjacentHTML('beforeend', `
            <div class="modal modal-blur fade" id="sindgPageHelpModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="sindgPageHelpTitle">Ajuda</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                        </div>
                        <div class="modal-body" id="sindgPageHelpBody"></div>
                    </div>
                </div>
            </div>
        `);

        return document.getElementById('sindgPageHelpModal');
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function open(help) {
        const modal = ensureModal();
        document.getElementById('sindgPageHelpTitle').textContent = help.title || 'Ajuda';
        const renderSections = (sections) => (sections || [])
            .map(([title, text]) => `
                    <div class="mb-3">
                        <div class="fw-semibold">${escapeHtml(title)}</div>
                        <div class="text-muted">${escapeHtml(text)}</div>
                    </div>
                `)
            .join('');

        if (Array.isArray(help.tabs) && help.tabs.length > 0) {
            const tabId = `sindg-help-${Date.now()}`;
            document.getElementById('sindgPageHelpBody').innerHTML = `
                <ul class="nav nav-tabs mb-3" role="tablist">
                    ${help.tabs.map((tab, index) => `
                        <li class="nav-item" role="presentation">
                            <button class="nav-link ${index === 0 ? 'active' : ''}" id="${tabId}-tab-${index}" data-bs-toggle="tab" data-bs-target="#${tabId}-pane-${index}" type="button" role="tab" aria-controls="${tabId}-pane-${index}" aria-selected="${index === 0 ? 'true' : 'false'}">${escapeHtml(tab.label)}</button>
                        </li>
                    `).join('')}
                </ul>
                <div class="tab-content">
                    ${help.tabs.map((tab, index) => `
                        <div class="tab-pane ${index === 0 ? 'active show' : ''}" id="${tabId}-pane-${index}" role="tabpanel" aria-labelledby="${tabId}-tab-${index}">
                            ${renderSections(tab.sections)}
                        </div>
                    `).join('')}
                </div>
            `;
        } else {
            document.getElementById('sindgPageHelpBody').innerHTML = renderSections(help.sections);
        }

        bootstrap.Modal.getOrCreateInstance(modal).show();
    }

    function injectButton(help) {
        if (document.querySelector('[data-sindg-page-help-button]')) {
            return;
        }

        const headerRow = document.querySelector('.page-header .row');

        if (!headerRow) {
            return;
        }

        let target = headerRow.querySelector('.col-auto.ms-auto, .col-auto:last-child');

        if (!target) {
            target = document.createElement('div');
            target.className = 'col-auto ms-auto';
            headerRow.appendChild(target);
        }

        let list = target.querySelector('.btn-list');

        if (!list) {
            list = document.createElement('div');
            list.className = 'btn-list';
            while (target.firstChild) {
                list.appendChild(target.firstChild);
            }
            target.appendChild(list);
        }

        const button = document.createElement('button');
        button.className = 'btn btn-icon';
        button.type = 'button';
        button.textContent = '?';
        button.title = 'Ajuda da página';
        button.setAttribute('aria-label', 'Ajuda da página');
        button.setAttribute('data-bs-toggle', 'tooltip');
        button.setAttribute('data-sindg-page-help-button', '1');
        button.addEventListener('click', () => open(help));
        list.prepend(button);

        if (typeof bootstrap !== 'undefined') {
            bootstrap.Tooltip.getOrCreateInstance(button);
        }
    }

    function init() {
        const key = normalizePath(window.location.pathname);
        const help = HELP[key];

        if (!help) {
            return;
        }

        injectButton(help);
    }

    window.SindGHelp = {open, init};

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
