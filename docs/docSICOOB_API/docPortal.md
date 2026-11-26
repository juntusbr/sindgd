Padrões de segurança

As APIs do Sicoob aplicam padrões de segurança necessários para transações bancárias. Veja a seguir uma visão geral de nossos padrões de segurança.

Autorização – o OAuth 2.0

As APIs do Sicoob utilizam o padrão de autorização OAuth 2.0 client credentials para autenticação e autorização, especificado na RFC 6749. Através do padrão OAuth, o cliente não fornece seus aplicativos fora do ambiente Sicoob, de forma que os aplicativos de terceiros não terão acesso às informações de autenticação.

O fluxo de concessão de credenciais de cliente do OAuth 2.0 permite que o aplicativo use as próprias credenciais para se autenticar na API. As permissões são concedidas pelo aplicativo através da geração de um ID do cliente (Client ID) e certificado digital. Quando o aplicativo apresenta um token para acesso a uma API, esta impõe que o próprio aplicativo tenha autorização para executar uma ação, já que não há nenhum usuário envolvido na autenticação.

Protocolo HTTPS

O HTTPS é um protocolo para comunicação seguro que vem sendo amplamente utilizado na internet há muitos anos. As APIs do Sicoob utilizam o protocolo HTTPS para as comunicações de clientes e nossos serviços. Com isso, a troca de informações é segura, pois é feita por meio de criptografia de dados de ponta a ponta. Isso garante a privacidade dos dados sob um protocolo seguro.

Protocolo TLS e o mTLS (TLS mútuo)

O TLS é utilizado para as comunicações de nossas APIs promovendo a criptografia que garante a confidencialidade e integridade da conexão, e também garante autenticação quando certificados digitais são apresentados pelo cliente e/ou servidor. Algumas de nossas APIs utilizam o TLS mútuo (mTLS - da RF8705).

Certificados Digitais

As APIs do Sicoob cujo fluxo de autenticação é client credentials, utilizam certificados digitais garantindo mais proteção à comunicação, autenticação e integridade na utilização de nossos serviços. Os certificados digitais devem ser emitidos por ACs (Autorizações Certificadoras) ICP Brasil, do tipo A1 e-CNPJ ou e-CPF emitido para o cooperado, obedecendo ao padrão internacional x.509. Quando um certificado é assinado por uma autoridade de certificação confiável, quem possuir o certificado pode contar com a chave pública que ele contém para estabelecer uma comunicação segura com a outra parte. O padrão internacional x.509 provê a especificação para certificados de chave pública e proporciona uma solução de segurança mais completa, assegurando a identidade de todas as partes envolvidas em uma integração.


-----

Certificado digital
Requisitos

O fluxo de autenticação utilizado pelas APIs do Sicoob requer a utilização de certificado digital emitido por uma entidade certificadora ICP Brasil e deve ser emitido para o CNPJ do cooperado, quando PJ (Pessoa Jurídica) e para CPF do cooperado quando PF (Pessoa Física).

Para estabelecer o mTLS, o certificado digital deve ser do tipo A1 e-CPF ou e-CNPJ e conter no campo: Uso Avançado da Chave o atributo: Autenticação de Cliente (1.3.6.1.5.5.7.3.2).
Chaves

O certificado digital é formado por um par de chaves assimétricas, que inclui uma chave privada e uma chave pública. A chave pública pode ser compartilhada com qualquer parceiro e deve ser vinculada no momento da geração do aplicativo no Portal Developers, para ser realizada a configuração na ferramenta que estabelece a conexão entre o cooperado e o Sicoob. A chave privada deve ser sempre de conhecimento exclusivo do cooperado e nunca deve ser repassado para o Sicoob ou qualquer outra pessoa que não seja de confiança.

Atenção!! É importante destacar que o Sicoob não envia e-mail, SMS, mensagem ou qualquer outra forma de comunicação solicitando o envio da chave privada. Sugerimos que mantenha a chave privada armazenada de forma segura. Se o desenvolvedor ou cooperado encaminhar a sua chave privada para o Sicoob, nós iremos solicitar que seja gerado um novo par de chaves. Se isso acontecer, é provável que o cooperado tenha que pagar novamente pelo certificado junto à autoridade certificadora de sua escolha.
Responsabilidade do Cooperado quanto ao Uso de Certificados

Para garantir a segurança, confiabilidade e integridade no acesso às APIs disponibilizadas, é responsabilidade do cooperado:

    Manter o certificado digital válido e atualizado em seu ambiente;
    Utilizar o certificado corretamente em todas as requisições, incluindo:
        a geração do token de autenticação;
        o consumo das APIs protegidas.

O uso de certificado vencido, inválido ou incorreto poderá resultar em falhas de autenticação e autorização, como erro 403, impedindo o acesso às APIs.

Reforçamos que a atualização do certificado deve ser realizada sempre antes da expiração, garantindo conformidade com as práticas de segurança da instituição.
Como eu exporto o certificado para gerar o aplicativo?

Para que a criação do aplicativo seja bem sucedida, deve-se inserir somente a chave pública do certificado no formato .PEM, .CRT ou .CER, caso o seu certificado esteja no formato .PFX siga o tutorial abaixo.

Este tutorial visa orientar e disponibilizar sugestões de endereços para realizar o download dos arquivos, não sendo obrigatório seguir este modelo ou se utilizar unicamente deste cenário para extração da chave pública. Esse processo é utilizado no sistema operacional Windows.

As ações abaixo descrevem o procedimento para realizar a exportação da chave pública usando a ferramenta OpenSSL. É possível utilizar essa ferramenta nos sistemas operacionais Windows, Linux, MacOs, entretanto as telas abaixo foram extraídas a partir do Windows.

1) Realize o download e a instalação do openssl.

a. Clique em https://gnuwin32.sourceforge.net/packages/openssl.htm e realize o download do arquivo zip Binaries, em seguida defina a pasta que armazenará o arquivo binário.OpenSSL

2) Faça a extração do pacote zip na pasta de sua preferência.
Extracao

3) Dentro da pasta bin, crie uma pasta chamada “cert” e adicione o certificado digital dentro dessa pasta.
PastaBin

4) Ainda dentro da pasta bin, digite “CMD” na barra de endereços.
CMD

5) Via prompt de comando digite o comando abaixo:

openssl pkcs12 -in cert\nomeCertificado.pfx -nokeys -out cert\nomeCertificado.pem

6) O arquivo ‘.pem’ gerado deverá ser vinculado durante o processo de geração dos aplicativos no Portal Developers.
Como eu sei se estou vinculando somente a chave pública?

Antes de vincular o arquivo, abra em um bloco de notas e valide se o certificado contém somente a seguinte informação:


-----BEGIN CERTIFICATE-----MIIHPjCCBSagAwIBAgIIaEshCShhC1wwDQYJKoZIhv...-----END CERTIFICATE-----

Atenção: Em alguns casos o arquivo com extensão .pem contém a chave privada que deve ser removida.

Para identificar se o certificado contém a chave privada, é necessário observar se dentro do arquivo contém a seguinte informação:


-----BEGIN RSA PRIVATE KEY-----MIIEpAIBAAKCAQEAwn4EKwte4Cheid9/WhvzZWbZqxI...-----END RSA PRIVATE KEY-----


-----

Autenticação

O fluxo de autenticação Client Credentials pode ser acessado pela URL abaixo:

Geração do token:
https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token

Você poderá visualizar o passo a passo de geração de token via Postman no vídeo disponibilizado no link a seguir. (é um video no portal)


Em seguida, após a obtenção do token válido, o consumo das APIs pode ser realizado normalmente.

Para mais informações sobre o consumo das APIs acesse o menu APIs.

-----

Autorização para Criação de Aplicativo PJ

Com o intuito de tornar a criação de aplicativos para contas empresariais mais segura, é necessário seguir um processo adicional que envolve a autorização por meio do Sicoobnet Empresarial. Isso significa que somente os responsáveis pela conta podem dar permissão para criar uma credencial que concede acesso as APIs do Sicoob.

Para a criação do aplicativo siga as orientações da seção Aplicativos de Produção.

Após a conclusão do processo de criação, o aplicativo estará disponível no menu Meus Aplicativos com o status de "Pendente". Para ativar os aplicativos PJ, será necessário que os responsáveis pela conta autorizem no Sicoobnet Empresarial. Basta acessar o ícone de pesquisa, procure por "Transações Pendentes / Detalhamento" e, em seguida, por "Autorização para Uso de APIs". Insira sua senha e autorize.

O aplicativo será atualizado para o status "Ativo", e as credenciais estarão prontas para uso.

-----

Rate Limit: Limite de requisições por segundo

Para assegurar uma experiência de alta qualidade e a estabilidade dos nossos serviços, introduzimos um limite de Requisições Por Segundo (Rate Limit) nas nossas APIs. Esta nova medida visa proporcionar um acesso justo e eficiente aos nossos recursos tecnológicos, garantindo desempenho consistente e confiável para todos os usuários e parceiros.

Ao superar o limite estipulado, as requisições adicionais serão bloqueadas temporariamente, gerando um erro de código HTTP 429 - Too Many Requests que indica "Muitas Requisições" em um determinado período, isto é, por segundo. Isso é parte do nosso esforço para prevenir sobrecargas no sistema, mantendo-o rápido e acessível a todos.

Aos desenvolvedores, recomendamos a adoção de práticas eficientes de gerenciamento das requisições às APIs, como o uso de filas e estratégias de reenvio com espera, para adequar o uso ao limite e evitar possíveis interrupções.

Entendemos que algumas aplicações podem requerer um volume maior de transações. Para esses casos, caso necessite de um limite maior, o integrador pode entrar em contato diretamente com nosso suporte, solicitando o ajuste. Estamos abertos para avaliar cada situação e fornecer soluções que atendam às necessidades específicas de sua integração.

Para mais informações sobre como se adaptar ao Rate Limit e para solicitações de aumento, por favor, entre em contato através dos canais disponíveis em nossa página de suporte. Nosso time está pronto para auxiliar, oferecendo suporte técnico e orientações detalhadas para garantir a eficiência e o sucesso de suas aplicações.

A baixo a lista de APIs e seus respectivos limites de requisições por segundo.

    Cobrança Bancária:

    Endpoints de Movimentações (Solicitar, Consultar e Download).
    10 por segundo

    GET Consultar boleto.
    20 por segundo

    GET Pagadores, Emissão de segunda via, Baixa de boleto e Consulta de faixas de nosso número disponíveis.
    10 por segundo

    POST Incluir Boletos.
    5 por segundo

    PATCH Alterar dados de um boleto.
    5 por segundo

    Demais endpoints.
    20 por segundo

    Cobrança Bancária Pagamentos: 2 por segundo.
    Conta Corrente: 2 por segundo.
    Open Finance - Iniciação de Pagamento: 5 por segundo.
    Pagamentos Pix: 1 por segundo.
    Pix: 50 por segundo.
    Poupança: 2 por segundo.
    SPB Transferências: 2 por segundo.

Os limites também poderão ser encontrados nas seções das APIs dispostas nesta documentação.

Agradecemos a compreensão e a colaboração de todos os nossos parceiros e desenvolvedores, pois juntos continuamos a evoluir e fortalecer o ecossistema digital do Sicoob.

-----

Códigos de resposta HTTP
Entenda os principais códigos de retorno de nossas APIs.
Sucesso

Tipo Descrição

200 OK Requisição com Sucesso

201 Created Recurso criado

202 Accepted Iniciado com sucesso

204 No Content Registro excluído

207 Multi-Status Significa que a requisição de vários itens foi bem sucedida, porém é preciso verificar no corpo da requisição se há alguma restrição para algum item da lista
Erro na Requisição

Tipo Descrição

400 Bad Request Erro na requisição

401 Unauthorized Cabeçalho de autenticação inválido

403 Forbidden Token incorreto ou segurança violada

404 Not Found O recurso solicitado não existe

405 Not Allowed Método do recurso não suportado

406 Not Accepted Tipo de mídia não permitido

415 Unsupported Media Type Payload não suportado

429 Too Many Requests Muitas solicitações
Erro no Servidor

Tipo Descrição

500 Internal Server Error Erro no gateway

503 Service Unavailable Serviço nao disponível

504 Gateway timeout Servidor não respondeu

-----

Aplicativos de produção

A criação de aplicativos de produção está automatizada no Portal Developers Sicoob, de forma que todos os cooperados podem, em poucos passos, gerar aplicativos para as APIs seguindo os requisitos descritos no item Padrão de segurança.

Para criar seus aplicativos, siga os passos abaixo:

1) Faça login no Portal Developers e acesse o menu Meus Aplicativos.

2) Acesse a opção Nova Aplicação.

3) Caso o seu cadastro esteja desatualizado há algum tempo, será exigido a atualização das informações de sua conta.

4) Faça login com dados de sua cooperativa, conta-corrente ou chave de acesso e senha do Aplicativo Sicoob Mobile Banking para confirmar a criação do aplicativo em sua conta.

5) Será enviado um código de verificação no seu APP Sicoob. Caso não tenha recebido o código, vá ao ícone de pesquisa do aplicativo Sicoob, busque por “Notificação”. Ao acessar, irá aparecer as opções de “Notificação” e “Novidades”, caso esteja habilitado, por gentileza, desabilite e habilite novamente.

6) Prossiga com o cadastro do aplicativo seguindo os passos da tela de geração da aplicação que será apresentada.

7) Após a geração, as aplicações de acesso e as URLs de produção estarão disponíveis no menu Meus Aplicativos para cada aplicativo criado.

Confira abaixo vídeos de passo a passo para a criação de aplicativos no Portal Developers do Sicoob.

Tutorial de criação de aplicação Pix com certificado digital


Tutorial de criação de aplicação Pix sem certificado digital (Integração via Software Express)

-----

Principais problemas apresentados no processo de autenticação

Confira os problemas conhecidos que podem ocorrer durante a fase de integração com as APIs do Sicoob. Esta seção é uma base de conhecimento resumida para auxiliar o cooperado na identificação de possíveis situações durante a utilização das APIs do Sicoob.
Problemas gerais:
Problema apresentado 	Detalhe da inconsistência 	O que devo fazer?
Erro ao obter os metadados do cooperado 	Ocorre devido a expiração do tempo de criação de aplicativo no portal Developers 	É necessário recomeçar a criação do aplicativo.
Não recebimento do código de verificação 	Ocorre ao tentar criar um aplicativo no portal Developers 	Caso não tenha recebido o código de verificação no seu APP Sicoob, no ícone de pesquisa do aplicativo Sicoob, busque por “Notificação”. Ao acessar, irá aparecer as opções de “Movimentações” e “Novidades”, para habilitar ou desabilitar, caso esteja habilitado, por gentileza, desabilite e habilite novamente. Em seguida, refaça o processo de criação de aplicativo. IMPORTANTE: As notificações do aplicativo, dentro das configurações do celular, devem estar ativas. Caso o erro persista, entre em contato com nosso suporte, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob.
Erro 404 	Erro ocasionado por utilizar URL incorreta 	Verifique o endpoint que está sendo utilizado.
Erro 400 - Client certificate is missing 	Relacionado a falta de certificado, certificado incorreto ou bloqueio de acesso 	Verifique se o certificado foi adequadamente configurado para a solicitação e se ele coincide com o que foi registrado durante a criação do aplicativo no Portal Developers. Se a configuração estiver correta, entre em contato com nosso suporte para verificarmos o seu acesso, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob.
Erro 401 - Unauthorized 	Relacionado ao certificado, falta de escopo, expiração de Token ou bloqueio de acesso 	Certifique-se que o certificado usado na requisição corresponda àquele registrado durante a criação do aplicativo no Portal Developers. Verifique também se o Token foi emitido dentro de um intervalo de 5 minutos e inclui o escopo apropriado para o endpoint em questão. Se todas essas condições estiverem atendidas, entre em contato com nosso suporte para verificarmos o seu acesso, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob.
Client certificates for mutual TLS in the API request does not match the registered certificate 	Relacionado ao certificado do cooperado, pode ser que o certificado seja inválido ou não tenha sido informado corretamente como chave privada e chave pública na requisição 	Confirme se o certificado utilizado na requisição é o mesmo que foi inserido na criação de aplicativo no Portal Developers. Outro ponto a ser verificado é que no momento da requisição à API, no código fonte ou via POSTMAN devem ser informado as duas chaves corretamente: pública e privada. Verifique se a chave pública está sendo informada no arquivo CRT file (no formato .pem ou .cer) e se a chave privada está sendo informado no arquivo KEY file (.key) correspondente à chave privada.
ECONNRESET 	Ocorre ao tentar consumir a API 	Entre em contato com nosso suporte, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob, para ser direcionado a um dos nossos operadores. Informe o client ID e o cURL da requisição para a análise.
API Pix:
Problema apresentado 	Detalhe da inconsistência 	O que devo fazer?
Negada ZU ou Negada A 	Erro genérico ocorrido na transação da Software Express 	Para relatar o erro, entre em contato com o seu integrador. A empresa será responsável por entrar em contato com o suporte da Software Express para avaliar os logs de erros ocorridos na transação. Caso seja necessário, a Software Express entrará em contato com o PSP e fornecerá todas as evidências para análise do erro. É importante ressaltar que o Sicoob não tem controle dos logs da transação com a Software Express. Por esse motivo, é necessário envolver o parceiro de integração inicialmente.
Chave não validada por falha de comunicação com PSP 	Ocorre quando o cooperado está tentando fazer o cadastro da credencial no ambiente da Software Express 	É necessário refazer a operação, excluir o cadastro realizado no ambiente da Software Express e realizar um novo cadastro.
Erro na validação das credenciais com o PSP 	Ocorre quando o cooperado está tentando fazer o cadastro da credencial no ambiente da Software Express 	Entre em contato com nosso suporte, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob, para ser direcionado a um dos nossos operadores. Informe o client ID, CNPJ e chave PIX para análise.
"O campo cob.chave corresponde a uma conta que não pertence a este usuário recebedor" 	Ocorre ao tentar criar uma cobrança PIX 	Certifique-se que a chave PIX utilizada está vinculada a conta-corrente do seu client ID. Caso esteja correta entre em contato com o nosso suporte, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob, para ser direcionado a um dos nossos operadores. Informe o client id, CNPJ e chave PIX para análise.
O Merchant Name do brcode está sendo gerado com o nome incorreto 	Ocorre quando uma cobrança PIX é criada com o nome do sócio ou representante da empresa ao invés do nome empresarial 	Para a alteração entre em contato com o nosso suporte, envie #API para o nosso número WhatsApp (61) 4000-1111 ou para a Alice no APP Sicoob, para ser direcionado a um dos nossos operadores. Informe o client ID e o CNPJ. Salientamos que a alteração será efetiva somente para as novas cobranças geradas.
API Cobrança Bancária:
Problema apresentado 	Detalhe da inconsistência 	O que devo fazer?
"Beneficiário não habilitado para utilizar o Pix." 	Ocorre ao tentar emitir um boleto com QR Code 	Para habilitar a funcionalidade do boleto híbrido é necessário que o cooperado entre em contato com a sua cooperativa e solicite a habilitação em seu cadastro.
"Associado não possui cadastro de Beneficiário." 	Cooperado não possui contrato de cobrança com a cooperativa 	É necessário que o cooperado entre em contato com a sua cooperativa e solicite o cadastro do contrato de cobrança.
"O número do contrato deve ser o mesmo número do cliente." 	Ocorre na tentativa de inclusão de boleto 	O número do contrato é igual ao código do cliente/cedente do portal de atendimentos da cooperativa, você pode obter esse código com o seu gerente de contas.