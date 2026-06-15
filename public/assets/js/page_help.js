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
        '/app/auditoria': {
            title: 'Ajuda: Auditoria',
            tabs: [
                {
                    label: 'Objetivo',
                    sections: [
                        ['Trilha do sindicato', 'A Auditoria mostra eventos gravados para o tenant atual, como criação, edição, exclusão, geração de boletos, exportações, envios e ações administrativas.'],
                        ['Governança', 'A página existe para responder quem fez, quando fez e em qual entidade ocorreu a ação. Ela não substitui logs técnicos do servidor nem monitoramento de entrega de e-mail.'],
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
                        ['CNPJ', 'Ao digitar CNPJ numérico válido, a BrasilAPI pode sugerir identificação, capital social, endereço, telefone, e-mail, CNAE principal e porte. Esses dados são auxiliares e não substituem a validação interna do SindG.'],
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
                        ['Ativar/Inativar e Excluir', 'Inativar exige data e motivo. Ativar reabre o contribuinte. Excluir respeita bloqueios de integridade e não deve apagar histórico financeiro indevidamente.'],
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
                        ['CNPJ', 'Quando o tipo for CNPJ e o documento for válido, a consulta pode sugerir razão social, nome fantasia e endereço. Contatos do escritório continuam manuais.'],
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
                        ['Excluir', 'Exclusão só deve ser permitida quando não houver contribuintes vinculados ou dependências críticas. Caso contrário, o sistema deve orientar inativação.'],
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
                        ['Ações comuns', 'Novo abre modal limpo; Editar preserva dados não alterados; Alternar status ativa/inativa sem apagar histórico; Excluir sempre respeita dependências.'],
                        ['Registros inativos', 'Itens inativos continuam no histórico, mas não devem aparecer em novos vínculos operacionais quando isso puder gerar erro de cálculo, boleto ou validação.'],
                    ],
                },
                {
                    label: 'Base cadastral',
                    sections: [
                        ['Cidades', 'Definem a base territorial e são usadas em Contribuintes, Feriados, Relatórios e Mala Direta. Código IBGE e CEP de referência ajudam integrações e saneamento.'],
                        ['CNAEs', 'Representam atividades econômicas. Alimentam CNAE principal, CNAEs secundários, filtros gerenciais, REPIS e relatórios por atividade.'],
                        ['Regimes', 'Definem o regime/enquadramento jurídico do contribuinte e podem restringir Tipos de Contribuição.'],
                        ['Portes', 'Definem o porte do contribuinte. São usados em filtros, REPIS, CCT e tabelas de contribuição fixas por porte.'],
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
                        ['Objetivo', 'Feriados alimentam o calendário bancário usado para prorrogar vencimentos para o próximo dia útil.'],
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
                        ['Separação de responsabilidades', 'Tipos de Contribuição define o produto arrecadatório, conta bancária, enquadramento e instruções. CCT define quanto cobrar em cada exercício/versão.'],
                        ['Tabela completa', 'Uma tabela CCT completa é o conjunto de linhas com o mesmo tipo de contribuição, exercício e versão. Para tipos fixos, cada porte que deve aparecer no boleto precisa ter sua própria linha nessa mesma tabela.'],
                        ['Versão completa', 'Ao criar uma versão maior, trate a versão nova como uma tabela completa. Se faltarem portes ou faixas nessa versão, esses contribuintes podem ficar sem valor para novas emissões.'],
                    ],
                },
                {
                    label: 'Cadastro',
                    sections: [
                        ['Linha CCT', 'Cada cadastro representa uma linha da tabela. Para tipos fixos por porte, cadastre uma linha para cada porte que deve aparecer no boleto.'],
                        ['Fixo por porte', 'O campo Porte é obrigatório. O valor/parcela representa o valor daquele porte no exercício e versão informados.'],
                        ['Progressivo por capital', 'Use faixa inicial/final, alíquota, mínimo, máximo e parcela para montar a progressão por capital social.'],
                        ['Descrição impressa', 'O campo Descrição impressa da linha é o texto exibido na tabela do boleto, como a faixa de faturamento do porte.'],
                        ['Duplicidade', 'O sistema bloqueia outra linha com o mesmo tipo, exercício, versão e porte/faixa sobreposta. Para mudar valor, crie uma nova versão.'],
                    ],
                },
                {
                    label: 'Filtros',
                    sections: [
                        ['Busca e filtros', 'Use busca por tipo, porte ou descrição, além de filtros por tipo, exercício, versão, status, uso e alertas.'],
                        ['Exercício', 'O campo de exercício aceita digitação/busca para evitar listas longas.'],
                        ['Uso', 'Em uso indica linha vinculada a boletos. Livre indica linha ainda sem vínculo financeiro histórico.'],
                        ['Alertas', 'Mostra tabelas progressivas com gaps ou incompletas. A validação é consultiva nesta fase.'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Linha em uso', 'Quando uma linha já gerou boleto, ela vira histórico financeiro-jurídico. A edição e exclusão física devem ser bloqueadas.'],
                        ['Versionamento', 'Para alterar valor de uma tabela já usada, crie uma versão maior. Ao salvar uma linha de versão nova, versões menores do mesmo tipo/exercício são inativadas automaticamente e o evento fica registrado na auditoria.'],
                        ['Gaps e sobreposição', 'Gaps entre faixas geram alerta sem bloquear salvamento. Sobreposição de faixas continua sendo bloqueada.'],
                        ['Reflexo no boleto', 'Boletos já emitidos preservam a linha CCT usada na geração. Novos boletos usam a maior versão ativa do tipo/exercício. A tabela impressa usa as linhas do mesmo tipo, exercício e versão do boleto.'],
                    ],
                },
            ],
        },
        '/app/boletos': {
            title: 'Ajuda: Boletos',
            tabs: [
                {
                    label: 'Gestão',
                    sections: [
                        ['Objetivo', 'Gerar títulos, consultar status financeiro, imprimir segunda via, registrar baixa manual auditada e sincronizar com a API bancária.'],
                        ['Filtros', 'Use status, exercício, tipo de contribuição, escritório e contribuinte para limitar a lista. Escritório filtra a carteira do contador; contribuinte e escritório podem ser combinados.'],
                        ['Ações filtradas', 'Impressão em lote, envio por e-mail em lote e cancelamento em lote usam os filtros atuais da lista. Se o filtro Escritório estiver ativo, entram apenas boletos de contribuintes daquela carteira. Boletos pagos ou cancelados não entram em impressão/envio de cobrança.'],
                        ['Limite de envio', 'Envio em lote de boletos é imediato e respeita o limite configurado em Institucional > E-mail e SMTP. Para volumes maiores, refine os filtros e envie em etapas. O provedor SMTP pode impor limites próprios por hora ou dia.'],
                        ['Geração', 'Ao gerar sem contribuinte específico, entram apenas contribuintes ativos vinculados ao tipo em Gerar contribuições, respeitando o escritório selecionado quando houver. O valor vem da CCT aplicável.'],
                        ['Exercício elegível', 'No modal de geração, o campo Exercício mostra somente anos com CCT ativa para o Tipo de Contribuição escolhido. Sem CCT ativa, a geração fica bloqueada até cadastrar a tabela.'],
                        ['Diagnóstico de geração', 'Use para conferir, por tipo e exercício, quantos contribuintes associados já possuem boleto, quantos ainda estão sem boleto e quais estão sem valor CCT aplicável. A consulta não gera boletos nem altera cadastros.'],
                    ],
                },
                {
                    label: 'Ações',
                    sections: [
                        ['Imprimir / 2ª via', 'Disponível para boletos em aberto ou parciais. Recalcula encargos para a data de referência sem gravar o preview.'],
                        ['Impressão em lote', 'Os filtros definem o universo inicial, mas a impressão só usa boletos em aberto ou parciais. A opção Ordenar impressão por muda apenas a sequência do relatório, não cria filtro novo e não interfere no envio por e-mail.'],
                        ['Baixa manual', 'Persiste pagamento, multa, juros e dias de atraso com auditoria. Use apenas como exceção operacional.'],
                        ['Cancelar/Reabrir', 'Cancelamento exige justificativa e respeita status, registro bancário e remessas. Reabertura também deve ser auditada.'],
                        ['Alterar vencimento', 'Disponível para boleto aberto registrado via API. A alteração é enviada ao banco e só atualiza localmente em caso de sucesso.'],
                    ],
                },
                {
                    label: 'Banco',
                    sections: [
                        ['API bancária', 'Registro, sincronização, alteração de vencimento, Bolepix e webhooks usam provedores bancários configurados para a conta.'],
                        ['Bolepix', 'Quando a conta permite, o boleto pode trazer QR Code Pix/copia-e-cola. Pagamento Pix deve ser conciliado pelo txid/webhook quando disponível.'],
                        ['Erros amigáveis', 'Falhas de BB, Sicoob ou Caixa devem aparecer como orientação operacional, sem cURL cru, JSON do banco, token ou stack trace.'],
                    ],
                },
                {
                    label: 'E-mail',
                    sections: [
                        ['Escopo', 'O envio de boletos por e-mail usa o SMTP configurado em Institucional. O SindG registra a tentativa de envio e os erros conhecidos, mas não monitora entrega na caixa de entrada, abertura, leitura, spam ou bounce posterior.'],
                        ['Status "Enviado"', 'Significa que o e-mail foi montado, o destinatário foi resolvido, o link público foi gerado e o servidor SMTP aceitou a mensagem. Isso não garante que o destinatário recebeu, abriu ou leu o e-mail.'],
                        ['Status "Erro"', 'Indica falha na tentativa de envio, como SMTP desabilitado, credencial inválida, timeout, servidor indisponível, destinatário inválido no momento do envio ou falha interna ao gerar o link.'],
                        ['Ignorados no lote', 'Boletos sem e-mail resolvido, fora da regra do lote ou acima do limite operacional não são enviados e não viram erro. Eles aparecem como ignorados para saneamento cadastral.'],
                        ['Consolidar por escritório', 'Quando o destinatário dos boletos é o escritório, o lote pode consolidar vários boletos do mesmo escritório em um único e-mail. O e-mail traz uma tabela com um link público individual para cada boleto. Cópias para contribuinte, quando habilitadas, continuam individuais.'],
                        ['Histórico', 'Mostra data/hora, protocolo, contribuinte, destinatário mascarado, assunto, status e erro amigável quando houver. E-mails completos não devem aparecer por LGPD.'],
                    ],
                },
                {
                    label: 'CNAB',
                    sections: [
                        ['Contingência', 'A aba CNAB é fallback para bancos sem API ou quando a API estiver indisponível. Não substitui o fluxo API já homologado.'],
                        ['Remessas', 'Geram arquivo para boletos elegíveis em aberto, da mesma conta, sem nosso número e sem remessa anterior.'],
                        ['Retornos', 'Aplicam baixa segura quando o boleto é identificado. Divergências ficam para conciliação manual.'],
                        ['Instruções', 'Baixa/cancelamento bancário por arquivo não muda o boleto local até confirmação por retorno.'],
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
                        ['Filtros', 'Use exercício, tipo, status, escritório, contribuinte, cidade/base, vencimento e pagamento para investigar carteiras, inadimplência, recebimentos e desempenho por contribuição.'],
                        ['Ações com filtros', 'Filtrar, imprimir e exportar ficam junto dos filtros porque usam exatamente o recorte selecionado. Extrato bancário e conciliação possuem filtros próprios em suas abas.'],
                    ],
                },
                {
                    label: 'Abas',
                    sections: [
                        ['Por Tipo', 'Resume emitidos, pagos, vencidos, previsto, recebido e em aberto por tipo de contribuição.'],
                        ['Por Escritório', 'Mostra a carteira financeira por escritório, útil quando o sindicato opera boletos, cobranças e comunicação por contador responsável.'],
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
                        ['Gatekeeper', 'Valida elegibilidade REPIS como controle interno. O SindG não emite certificado; ele calcula apto/inapto para apoiar o sistema externo.'],
                        ['Critérios', 'A validação cruza contribuinte ativo, base territorial/econômica, porte elegível e contribuições obrigatórias pagas no exercício.'],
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
                        ['Saídas', 'Imprimir abre relatório HTML em nova aba. Exportar CSV é auditado e limitado a usuários com permissão específica. Os botões ficam na faixa “Ações com os filtros atuais” porque usam o relatório e filtros selecionados.'],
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
            title: 'Ajuda: Mala Direta',
            tabs: [
                {
                    label: 'Destinatários',
                    sections: [
                        ['Objetivo', 'Selecionar contribuintes elegíveis para comunicação física ou digital do sindicato.'],
                        ['Elegibilidade', 'Entram apenas contribuintes ativos com mala direta habilitada no cadastro. Escritórios podem ser destinatários digitais conforme a política configurada em Institucional, mas a base filtrada continua sendo a dos contribuintes.'],
                        ['Filtros principais', 'Modelo de impressão, cidade, CNAE, escritório e contribuinte ficam visíveis para segmentação rápida da Mala Direta.'],
                        ['Filtros avançados', 'Regime, porte, REPIS, exercício/tipo pago, datas de pagamento, datas de cadastro, endereço pendente e pagantes no período ficam em área retrátil para não ocupar a tela inteira.'],
                        ['Filtros acumulados', 'Todos os filtros, visíveis ou avançados, são cumulativos e valem para CSV, etiquetas e campanhas digitais.'],
                        ['Ações com filtros', 'Os botões Exportar CSV, Imprimir etiquetas e Criar campanha ficam abaixo dos filtros para reforçar que usam exatamente a segmentação atual da lista.'],
                        ['Endereço', 'Registros com endereço incompleto aparecem com pendência para saneamento, mas a geração não é bloqueada.'],
                    ],
                },
                {
                    label: 'Etiquetas',
                    sections: [
                        ['CSV', 'Exporta destinatários filtrados em UTF-8 com separador ponto e vírgula, respeitando permissão e tenant.'],
                        ['Modelos', 'Modelos de etiqueta permitem folha adesiva, envelope ou malote, com colunas, linhas, margens, fonte, remetente e texto adicional configuráveis.'],
                        ['Impressão', 'Imprimir etiquetas abre HTML em nova aba e usa o modelo selecionado/padrão do tenant.'],
                        ['Pendências', 'Endereço incompleto deve aparecer sinalizado na impressão para orientar saneamento.'],
                    ],
                },
                {
                    label: 'E-mail',
                    sections: [
                        ['Fluxo em duas etapas', 'O envio de e-mail na Mala Direta é assíncrono e segue duas etapas: (1) criar uma campanha — que seleciona um template, aplica os filtros ativos e enfileira os destinatários; (2) clicar em "Processar fila" para disparar os e-mails enfileirados em lotes de até 20 por vez.'],
                        ['Templates de e-mail', 'Templates são modelos reaproveitáveis. Eles definem assunto, estrutura visual HTML, versão texto simples e variáveis substituídas por destinatário: {mensagem}, {contribuinte}, {sindicato}, {opt_out_url}. Um template precisa estar ativo para aparecer na criação de campanha.'],
                        ['Mensagem da campanha', 'O operador não precisa editar o template a cada comunicado. Na criação da campanha, preencha "Mensagem da campanha"; esse texto único entra no ponto {mensagem} do template selecionado. Use {mensagem} uma única vez no template; se repetir, o mesmo texto será repetido.'],
                        ['HTML x texto simples', 'HTML é a versão formatada que a maioria dos clientes de e-mail exibe. Texto simples é fallback para clientes que bloqueiam HTML ou para acessibilidade. O SindG gera os envios usando os dois quando o template tiver ambos.'],
                        ['Campanhas', 'Criar uma campanha não envia nada imediatamente — apenas popula a fila. Antes de criar, o modal mostra quantos destinatários receberão e quantos serão ignorados, com listas separadas e paginadas em "Ver detalhes" e "Ver motivos". Se já existir campanha igual pendente com mesmo template, filtros e mensagem, o sistema bloqueia a duplicação.'],
                        ['"Processar fila"', 'O botão "Processar fila" na tela dispara o processamento manual. Requer SMTP configurado em Institucional com "Liberar para enviar" e "Permitir uso pela Mala Direta" marcados. Cada disparo processa até 20 itens pendentes; filas maiores devem ser processadas em etapas ou por worker.'],
                        ['Limites SMTP', 'O SindG controla o tamanho do processamento, mas o limite real de volume por hora/dia depende do provedor SMTP contratado pelo sindicato. Esses limites externos não garantem entrega em caixa postal.'],
                        ['Ignorados', 'Destinatários sem e-mail válido, com opt-out/sem consentimento ou fora da política escolhida não entram na fila. Eles aparecem como ignorados para saneamento cadastral, não como falha de envio.'],
                        ['Diferença de boletos', 'E-mails de Mala Direta são campanhas de comunicação (não transacionais). Boletos têm canal próprio — enviados individualmente ou em lote direto da tela de Boletos, sem passar pela fila da Mala Direta.'],
                        ['Destinatário', 'A preferência de destinatário das campanhas (contribuinte ou escritório de contabilidade) é configurada em Institucional → E-mail e SMTP → card "Mala Direta — Destinatário". Quando "escritório" e o escritório não tem e-mail, usa o do contribuinte como fallback. Boletos têm preferência independente.'],
                        ['Opt-out', 'Todo e-mail de campanha inclui link de descadastro. Após o clique, o endereço é marcado como opted_out e não recebe novos disparos. O e-mail fica mascarado/hash nos logs por LGPD.'],
                        ['SMTP', 'Usa a conta SMTP configurada em Institucional → E-mail e SMTP. Exige as duas flags: "Liberar para enviar" (transacional) e "Permitir uso pela Mala Direta" (campanhas em massa).'],
                    ],
                },
                {
                    label: 'Segurança',
                    sections: [
                        ['Permissões', 'Visualizar, exportar/imprimir e enviar e-mails podem ter permissões diferentes. Botões restritos devem ficar ocultos ou bloqueados.'],
                        ['LGPD', 'E-mails em logs e filas devem aparecer mascarados. Exportações precisam respeitar finalidade e autorização.'],
                        ['Limite', 'POP/IMAP/caixa de entrada não fazem parte do SindG; respostas devem ser tratadas no provedor de e-mail do sindicato.'],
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
                        ['Controle SHZ', 'CNPJ, subdomínio operacional e vigência do acesso são governança SHZ/contrato e ficam somente leitura para o sindicato.'],
                        ['Identidade visual', 'Logo do sistema, relatórios e boletos são do sindicato. Logo bancária da ficha de compensação é global SHZ por FEBRABAN.'],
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
                ['Ações', 'Detalhes abre configurações do sindicato. Acessar Painel inicia suporte/impersonate com auditoria.'],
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
