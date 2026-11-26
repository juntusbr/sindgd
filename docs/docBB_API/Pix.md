Visão geral do produto

Atenção: Os recursos de devolução da versão 1 da API Pix foram desativados. Os demais recursos dessa versão serão descontinuados a partir de 31/03/2026. Para assegurar a continuidade do serviço, acesse as informações no item "Migração para API Pix v2" ao final desta página e realize os ajustes necessários para concluir a migração.

Ressaltamos ainda que, a partir de junho de 2026, a Receita Federal implantará o modelo de CNPJ Alfanumérico. Não está prevista a realização de manutenção técnica na API Pix v1 para suportar essa alteração, o que reforça a necessidade de migração para a versão mais recente.
API Pix

A API Pix do BB visa automatizar processos de cobrança e conciliação de recebimentos Pix e Pix Automático.
API Pix - Recursos Recebimento

A API Pix do BB visa automatizar processos de cobrança e conciliação de recebimentos Pix em larga escala.
Público-alvo

Cliente pessoa jurídica, com chave Pix cadastrada no BB.

Os mais variados tipos de empreendimentos podem utilizar a API Pix. Desde indústria, comércio, prestação de serviço ou agronegócio, até clientes governo, nas esferas municipal, estadual ou federal, da administração direta ou indireta, que precisem receber recursos de suas vendas, serviços prestados ou demais recebimentos.

Pré requisitos para utilização da API Pix:

    Chave Pix cadastrada no BB;
    Cadastro no Portal Developers;
    Termo de adesão a API assinado;
    Certificado digital encaminhado (mTLS).

Recursos

    Cobrança Pix com a geração de QR Code dinâmico: criação do QR dinâmico com possibilidade de cadastramento de valor, pagamento parcial, vencimento, juros, multas, descontos, abatimento e prazo de expiração;
    Revisão/Alteração: permite alterar os dados da cobrança Pix gerada;
    Consultas: permite pesquisas de transações por status, período, txid e/ou end2end. Recentemente, foi incluído novo recurso para consulta com filtro por chave Pix;
    Webhook: permite o recebimento automático de mensagens quando um Pix é liquidado ou devolvido;
    Devolução (solicitação e consulta): permite a devolução do Pix ao pagador, em valor parcial ou total;
    Location: permite a "reserva" de um QR Code dinâmico (URL), para posterior geração da cobrança Pix;
    Iniciação Pix Saque e Pix Troco: exclusivo para agentes de saque para gerar cobranças Pix na modalidade saque e/ou troco (este serviço requer tratativas prévias com o BB, vide informações no menu Recursos disponíveis.
    Cobrança Pix com a geração de QR Code dinâmico em lote: criação do QR dinâmico em lote com possibilidade de cadastramento de valor, pagamento parcial, vencimento, juros, multas, descontos, abatimento e prazo de expiração.
    Consulta Pix Recebidos - Recursos BB: além dos recursos Bacen, agregamos valor ao gerenciamento na consulta dos Pix recebidos, incluindo filtros por chave Pix e por existência de contestação. Criamos uma consulta especifica dos Pix recebidos com devolução, com filtro de pesquisa considerando a data da devolução. E agora outra novidade: uma consulta específica dos Pix recebidos com contestação, com filtro de pesquisa considerando a data da contestação.

Atualmente, está disponível a segunda versão da API Pix. Mais informações sobre as versões anteriores dessa API podem ser consultadas no menu Novidades e atualizações.

Atenção: Os recursos de devolução da versão 1 da API Pix foram desativados. Os demais recursos dessa versão serão descontinuados a partir de 31/03/2026. Para assegurar a continuidade do serviço, acesse as informações no item "Migração para API Pix v2" ao final desta página e realize os ajustes necessários para concluir a migração.

Ressaltamos ainda que, a partir de junho de 2026, a Receita Federal implantará o modelo de CNPJ Alfanumérico. Não está prevista a realização de manutenção técnica na API Pix v1 para suportar essa alteração, o que reforça a necessidade de migração para a versão mais recente.

Na figura abaixo, podemos visualizar possíveis caminhos de integração dos sistemas do usuário recebedor com a API Pix.

pix1.png

Fonte e mais informações: Manual de Padrões de Iniciação do Pix - versão 2.6.3, disponível em https://www.bcb.gov.br/estabilidadefinanceira/pix, menu "Regulamentação relacionada ao Pix".
API Pix - Recursos Pix Automático

Com os recursos Pix Automático (API Pix), clientes recebedores que prestam serviço de fornecimento de energia, telefone, escolas, academias, condomínios, assinaturas, seguros entre outros podem obter a autorização (recorrência) de débito do usuário pagador e enviar agendamento de cobranças recorrentes para débito de forma automática pelo Pix.
Público-alvo

Cliente pessoa jurídica, com convênio de Pix Automático cadastrado no BB.

Pré-requisitos para utilização da API Pix - recursos Pix Automático:

    Convênio Pix Automático no BB ativo;
    Credenciais com os escopes específicos em produção (assinatura de termos de adesão);
    Certificado digital encaminhado (mTLS).

Lembre-se: a API Pix é única! Os recursos Pix Automático foram incluídos na API Pix atual. Para simplificar sua gestão, orientamos criar uma aplicação especifica para operacionalizar seus recursos.

Mais informações:

    Fluxos API Pix Automatico BB
    Bacen - Página Pix Automático
    Bacen - Guia de Implementação do Pix Automático
    Bacen - Manual de Padrões de Iniciação do Pix
    Bacen - Especificação da API Pix

Migração para API Pix v2

A versão 1 da API Pix será desativada a partir de 31/03/26, para garantir a continuidade do seu serviço se atente para os ajustes necessários para realizar a migração.

A API Pix v2 está disponível no BB desde 06/2023, quando novas integrações com a versão v1 deixaram de ser permitidas. Ela traz avanços significativos, desenvolvidos com foco na gestão, manutenção e performance. Dentre as principais funcionalidades atualmente disponíveis, destacamos:

    CobV - Cobrança com vencimento: Permite gerar cobranças com data de vencimento. Exemplo: escolas e academias que enviam mensalidades programadas via Pix, com prazo de vencimento e cálculo automático de multa e juros.
    LoteCobV - Cobranças com vencimento em lote: Geração de múltiplas cobranças com vencimento em uma única requisição. Exemplo: empresas que emitem centenas de cobranças mensais com uma só chamada à API.
    Pix Automático - Pagamentos recorrentes com autorização prévia: Permite pagamentos automáticos recorrentes via Pix, mediante consentimento antecipado do pagador. Exemplo: plataformas de assinatura, condomínios, escolas ou clubes que desejam automatizar a recorrência dos pagamentos.
    Pix Saque e Pix Troco: Permite oferecer aos cliente de juntamente com o pagamento do Pix fazer retiradas saque ou troco.

Além dessas, temos recursos negociais exclusivos do BB:

    Consulta Pix-BB - Filtro por chave: Busca de transações recebidas com base na chave Pix utilizada. Exemplo: relatórios segmentados por filial ou carteira de recebíveis organizados por chave cadastrada.
    Consulta Pix-BB - Filtro por contestações: Visualiza cobranças que estão sob análise ou questionamento por parte do pagador. Exemplo: atendimento ao cliente e auditoria interna conseguem selecionar e acompanhar casos com potencial disputa.
    Consulta Pix-BB - Devoluções: Consulta de valores que foram devolvidos, com detalhes da transação original e da solicitação. Exemplo: conciliação contábil ou gestão de reembolsos em e-commerces e marketplaces.

Atenção: Os recursos de devolução da versão 1 da API Pix foram desativados. Os demais recursos dessa versão serão descontinuados a partir de 31/03/2026. Para assegurar a continuidade do serviço, acesse as informações no item "Migração para API Pix v2" ao final desta página e realize os ajustes necessários para concluir a migração.

Ressaltamos ainda que, a partir de junho de 2026, a Receita Federal implantará o modelo de CNPJ Alfanumérico. Não está prevista a realização de manutenção técnica na API Pix v1 para suportar essa alteração, o que reforça a necessidade de migração para a versão mais recente.

Para maiores informações sobre as diferenças entre as versões da API Pix [acesse o manual]
Autenticação mútua de certificados (mTLS)
Conexão mTLS

A conexão mTLS é um tipo de comunicação segura entre dois sistemas, na qual tanto o cliente quanto o servidor se autenticam mutuamente por meio de certificados digitais. Para garantir a autenticidade, integridade e segurança na comunicação com suas APIs, o Banco do Brasil aceita certificados digitais do tipo A1, emitidos por autoridades certificadoras reconhecidas pela ICP-Brasil.
Envio de certificado via Portal Developers BB

A internalização do certificado do cliente, ocorre diretamente na área logada do Portal Developers BB, onde o desenvolvedor:

    Lista suas aplicações;
    Seleciona a aplicação desejada;
    Clica no botão enviar certificado;
    Preenche os campos incluindo o certificado digital no processo;
    Realiza o envio do certificado.

Inclusão do certificado da API Pix no seu processo

Assim como o seu certificado foi internalizado pelo Banco do Brasil na etapa anterior, para mais informações sobre a conexão mTLS com o BB verifique documentação disponível no Portal Developers.


Recursos disponíveis - Recebimento Pix QRCode

1. Cobrança Pix com a geração de QR Code Dinâmico - /cob e /cobv

Permite ao usuário recebedor gerar cobrança Pix, configurando valor, pagamento parcial, vencimento, juros, multas, descontos, abatimentos e prazo de expiração.

A cobrança Pix se subdivide em duas espécies: cobranças para pagamento imediato (/cob) e cobranças para pagamento com vencimento (/cobv).

Após a geração da cobrança Pix, o usuário recebedor pode consultar a liquidação dessa transação utilizando o código txid recebido anteriormente, chamando a funcionalidade de "verificação de recebimento".

Os possíveis estados das cobranças Pix são:

    ATIVA: a cobrança Pix foi gerada e está pronta para ser liquidada;
    CONCLUIDA: a cobrança Pix foi liquidada. Não se pode alterar e nem cancelar uma cobrança Pix com status "concluída";
    REMOVIDA_PELO_USUARIO_RECEBEDOR: a cobrança Pix foi cancelada (removida) pelo usuário recebedor;
    REMOVIDA_PELO_PSP: a cobrança Pix, por conta de algum critério, foi cancelada (removida) pelo Banco.

Observações:

    Ao ser gerada, a cobrança Pix passa a ter um código de identificação chamado txid. Esse código pode ser definido pelo usuário recebedor e, na ausência dessa informação, será definido automaticamente pelo BB. O txid funciona como uma etiqueta para as transações e será utilizado para conciliação de pagamentos.
    Ao criar uma cobrança Pix, o usuário recebedor obtém as informações para a geração da imagem do QR Code dinâmico, juntamente com sua representação em forma de Pix Copia-e-Cola. Destacamos que a geração da imagem do QR Code não é realizada pelo BB e fica a cargo de cada implementador.
    A API de Pix não gera QR Code estático. Por ser mais simples, ele pode ser gerado diretamente pelo sistema próprio do usuário recebedor ou nos demais canais do BB (BB Digital PJ e Mobile PJ).

Detalhamento do recurso:

Gerenciamento de cobrança imediata: /cob

Gerenciamento de cobrança com vencimento: /cobv
2. Revisão/Alteração - /cob e /cobv

É permitida ao usuário recebedor a alteração de qualquer campo da cobrança Pix gerada e com situação ATIVO (exceto a chave Pix), inclusive permitindo seu cancelamento (passando para a situação REMOVIDA_PELO_USUARIO_RECEBEDOR).

A documentação para a revisão e alteração das cobranças criadas é a mesma utilizada nos recursos anteriores, com campos específicos.
3. Consultas - /pix

A funcionalidade de consultas permite pesquisas de transações por status, período e/ou txid, a partir de critérios de busca.

Também é possível a consulta via end2end para os Pix já liquidados.

Há várias aplicações possíveis para esse tipo de consulta, em especial, as relativas aos processos de conciliação do usuário recebedor, onde será possível verificar eventuais divergências, considerando sempre o código txid como elemento de ligação entre os registros do BB e do usuário recebedor.

A consulta de Pix recebidos (GET /pix) traz todos os Pix recebidos no período pesquisado pelo usuário recebedor, independente da chave Pix utilizada ou do canal de geração do Pix (inclusive transferências manuais e QR Code estático).

A nova consulta de Pix recebidos BB (GET /pix-bb), além de todas as informações da consulta GET/pix, permite o filtro por chave Pix.

A consulta por período é limitada a um intervalo de 5 dias corridos, por requisição. As consultas envolvendo um período anterior a 3 meses devem considerar o mesmo mês e ano. Não há prazo para a expiração da consulta.

Observação: Para evitar duplicidade de informação, as consultas agrupadas por período desconsideram as liquidações vinculadas a API Cobrança e API Arrecadação. Essas informações são centralizadas nas respectivas APIs. É possível, porém, fazer a consulta de Pix específico, utilizando txid.

Detalhamento do recurso:

Gerenciamento de Pix recebidos e devoluções: /pix
4. Webhook - /webhook

O serviço webhook é opcional e gratuito.

Ele é um recurso que permite que o BB informe diretamente o usuário recebedor quando um Pix associado a um txid foi creditado na sua conta ou quando uma devolução (iniciada pelo usuário recebedor) é concluída. Nesse caso, a lógica do processo é invertida em relação ao funcionamento padrão da API, para garantir uma melhor performance ao processo.

O usuário recebedor deixa de fazer diversas consultas ao BB (polling) e passa a ser informado na ocorrência de uma liquidação ou de uma devolução. Somente Pix associados a um txid serão informados via webhook.

O cadastramento do serviço webhook não dispensa o desenvolvimento e implantação do recursos Gerenciamento de Pix recebidos e devoluções: /pix, que deve ser utilizada em situações específicas, para garantir uma melhor e mais completa experiência da API Pix BB.

Cadastramento do Webhook: Diferente da versão anterior da API Pix (onde o cadastramento do webhook é feito exclusivamente via Portal Developers - menu Webhook, através da atual versão da API Pix, pode-se fazer o cadastramento, alterações e exclusão do serviço de webhook diretamente via API, utilizando o recurso a seguir.

Atenção: novo cadastramento de webhook, tanto via Portal quanto via API Pix, sobrepõe o cadastramento anterior interrompendo o recebimento e eventuais serviços de geração de comprovante da integração inicial.

Detalhamento do recurso:

Gerenciamento de webhook: /webhook
5. Devolução - /pix

O usuário recebedor pode efetuar uma devolução do Pix ao pagador, em valor parcial ou total, bem como realizar consultas às devoluções efetuadas.

Os possíveis estados da devolução são:

    EM_PROCESSAMENTO: devolução solicitada, mas ainda em processamento no SPI;
    DEVOLVIDO: devolução processada pelo SPI (parcial ou total);
    NAO_REALIZADO: indica que a devolução não pode ser realizada em função de algum erro durante a liquidação, como por exemplo, saldo insuficiente.

Detalhamento do recurso:

Gerenciamento de Pix recebidos e devoluções: /pix
6. Location - /loc

É um recurso que permite ao usuário recebedor "reservar" uma URL, montando um QR Code dinâmico antes de gerar a cobrança Pix. Tipicamente, é utilizado quando o usuário recebedor precisa apresentar um QR Code dinâmico impresso. Por exemplo: distribuidoras de energia. A reserva não tem validade, ela fica ativa até o cliente excluí-la.

Detalhamento do recurso

Gerenciamento de Pix location: /loc
7. Iniciação Pix Saque / Pix Troco - cob, /cobv, /pix

Exclusivamente para agentes de saque, na geração de QR Code de Pix Saque e/ou Pix Troco.

Para utilizar essa funcionalidade, o cliente deve possuir convênio de Agente de Saque firmado com uma instituição Facilitadora de Serviço de Saque (FSS). O cliente deve entrar em contato com sua agência de relacionamento BB para negociar sua atuação como Agente de Saque ou, se possuir convênio com outro FSS, informar o respectivo ISPB para que o dado possa ser corretamente inserido nos QR Codes gerados.

Os QR Codes de Pix Saque e de Pix Troco sempre são gerados pelo Prestador de Serviço de Pagamento (PSP) recebedor, seja ele também o FSS ou não.

A documentação para o gerenciamento do Pix Saque e/ou PixTtroco é a mesma utilizada nos recursos anteriores, com campos específicos.
8. Cobrança Pix com a geração de QR Code dinâmico em lote - /lotecobv - Novo recurso!

Permite ao usuário recebedor gerar cobrança Pix, configurando valor, pagamento parcial, vencimento, juros, multas, descontos, abatimentos e prazo de expiração, em lote.

De forma similar a cobrança com vencimento, cria (ou altera) um lote de cobranças com vencimento, altera uma cobrança específica dentro do lote, consulta um lote de cobranças com vencimento e uma lista de lotes de cobranças com vencimento

Detalhamento do recurso:

Gerenciamento de cobranças com vencimento em lote: /lotecobv
9. Consulta Pix Recebidos - Recursos BB - /pix-bb e /pix-bb/devolucoes* - Novo recurso!

Permite ao usuário recebedor consultar Pix recebidos, de forma complementar ao consulta /pix e incluindo diferenciais negociais:

9.1. Consulta uma lista de Pix recebidos, incluindo filtro por chave e filtro por contestação - /pix-bb

Inclui filtro por chave e contestação e retorna além de todos os dados do Pix, o estado da contestação (se for o caso)

9.2. Consultar uma lista de Pix recebidos com devolução, considerando a data da devolução - /pix-bb/devolucoes

Consulta específica para devoluções, onde o campo início e fim da pesquisa considera a data do estado da devolução (devolvido, em processamento, não realizado, devolução MED), se houver. E diferente do filtro no GET /pix ou GET /pix-bb, que considerada a data de recebimento do Pix).

9.3. Novidade!
Consulta lista de Pix recebidos com contestação, considerando a data da contestação - /pix-bb/contestacoes

Retorna um lista de Pix recebidos que possuam contestação associada, permitindo identificar de forma estruturada as transações que estão em disputa (neste momento, apenas retornarão as contestações originadas de pagadores externos) e inclui os principais dados do Pix, além das informações específicas da contestação, como: id da infração, data, status, motivo, dentre outros.

Detalhamento do recurso:
Gerenciamento de consulta de Pix recebidos - Recursos BB - /pix-bb
Recursos disponíveis - Pix Automático

1. Recorrências (Autorizações) - /rec

Reúne endpoints para o gerenciamento de recorrências (autorizações):

/rec

1.1. Criar recorrência: POST /rec (escope: rec.write)

1.2. Revisar recorrência: PATCH /rec/{idRec} (escope: rec.write)

1.3. Consultar recorrência: GET /rec/{idRec} (escope: rec.read)

1.4. Consultar lista de recorrência: GET /rec (escope: rec.read)

Para recebimento de notificações relacionadas às atualizações das recorrências, cadastra-se no WebhookRec.
2. Solicitações Recorrências (Solicitação de confirmação de autorizações) - /solicrec (Jornada 1 - Push)

Reúne endpoints para o gerenciamento das solicitações de recorrência (autorizações - Jornada 1 - Push):

/solirec

2.1. Criar solicitação de confirmação de recorrência: POST /solicrec (escope: solicrec.write)

2.2. Revisar solicitação de confirmação de recorrência: PATCH /solicrec/{idRec} (escope: solicrec.write)

2.3. Consultar solicitação de confirmação de recorrência: GET /solicrec/{idSolicRec} (escope: solicrec.read)

Nesse primeiro momento, a única forma de consultar o status da solicitação de recorrências é através da consulta GET.
3. Location de Recorrência (Autorização) - /locrec (Jornada 2, 3 e 4 - QR Code)

Reúne endpoints para o gerenciamento dos locations de recorrências (autorizações - Jornada 2, Jornada 3 e Jornada 4):

/locrec

3.1. Criar location de recorrência: POST /locrec (escope: payloadlocationrec.write)

3.2. Consultar/recuperar uma location de recorrência: GET /locrec/{id} (escope: payloadlocationrec.read)

3.3. Consultar lista de locations de recorrência: GET /locrec (escope: payloadlocationrec.read)

3.4. Desvincular uma recorrência de uma location: DELETE /locrec/{id}/idRec (escope: payloadlocationrec.write)
4. Cobrança recorrente (Agendamentos) - /cobr

Reúne endpoints para o gerenciamento das cobranças recorrentes (agendamentos):

/cobr

4.1. Criar cobrança recorrente (txid cliente BB): PUT /cobr/{txid} (escope: cobr.write)

4.2. Criar cobrança recorrente (txid BB): POST /cobr (escope: cobr.write)

4.3. Revisar cobrança recorrente: PATCH /cobr/{txid} (escope: cobr.write)

4.4. Consultar cobrança recorrente: GET /cobr/{txid} (escope: cobr.read)

4.5. Consulta lista de cobranças recorrentes: GET /cob (escope: cobr.read)

4.6. Solicitar retentativa de cobrança recorrente: POST /cobr/{txid}/retentativa/{data} (escope: cobr.write)

Para recebimento de notificações relacionadas às atualizações das cobranças recorrentes, cadastra-se no WebhookCobr.
5. Webhook Recorrência (Autorização) - /webhookrec

Reúne endpoints para o gerenciamento de notificações de recorrência (autorizações):

/webhookrec

5.1. Configurar Webhookrec: PUT /webhookrcobr (escope: webhookcobr.write) e Callback

5.2. Consultar cadastramento Webhookrec: GET /webhookrec (escope: webhookrec.read)

5.3. Cancelar Webhookrec: DELETE /webhookrec (escope: webhookrec.write)
6. Webhook Cobrança (Agendamento) - /webhookcobr

Reúne endpoints para o gerenciamento de notificações de cobranças recorrentes (agendamentos):

/webhookcobr

6.1. Configurar WebhookCobr: PUT /webhookrcobr (escope: webhookcobr.write) e Callback

6.2. Consultar cadastramento WebhookCobr: GET /webhookcobr (escope: webhookcobr.read)

6.3. Cancelar WebhookCobr: DELETE /webhookcobr (escope: webhookcobr.write)
7. Webhook Solicitação de Recorrência (Push) - /webhooksolicrec * - Novo recurso! (Exclusivo BB)

Reúne endpoints para o gerenciamento de notificações de solicitação de recorrências (Push):

/webhooksolicrec

7.1. Configurar WebhookSolicrec: PUT /webhookrsolicrec (escope: webhookrec.write) e Callback

7.2. Consultar cadastramento WebhookSolicrec: GET /webhooksolicrec (escope: webhookrec.read)

7.3. Cancelar WebhookSolicrec: DELETE /webhooksolicrec(escope: webhookrec.write)

Especificações e Testes

Protocolos e tecnologias

###Definição da API A API Pix BB observa a documentação Bacen publicada no endereço https://github.com/bacen/pix-api, exceto pela funcionalidade cobrança Pix com vencimento em lote (/lotecobv). Para essa funcionalidade, o BB disponibiliza aos seus clientes a geração de QR Code Dinâmico via arquivo (CNAB750).
Formato

O formato de dados utilizados é o JSON4.
Protocolo

A automação do usuário recebedor interage com a API utilizando chamadas HTTPS baseadas em REST, com autenticação mútua de certificados (mTLS) em ambiente de produção.
Manual de Padrões para Iniciação do Pix

https://www.bcb.gov.br/estabilidadefinanceira/pix?modalAberto=regulamentacao_pix
Manual de Uso da Marca e Logo Pix

Somente é permitido a utilização da marca e logotipo Pix observados os padrões Bacen:

Marca: https://www.bcb.gov.br/estabilidadefinanceira/pix?modalAberto=regulamentacao_pix

Logo: logo_pix.png
Especificações e testes

Para começar

Leia atentamente a documentação na área de apoio do Portal Developers.

Mantenha aberta a especificação OpenAPIdo Pix.
Ambiente de Testes

    Para acessar o ambiente de homologação e realizar testes preliminares, sem certificado mTLS, acesse: https://api.extranet.hm.bb.com.br/pix/v2
    Para acessar o ambiente de homologação e realizar testes de conformidade completos, incluindo certificado mTLS, acesse: https://api-pix.hm.bb.com.br/pix/v2

Observação

Em caso de erro por certificado desconhecido (UNKNOWN_CERTIFICATE), existem duas possibilidades:

    O certificado público do cliente ainda não foi cadastrado no BB; neste caso, basta cadastrá-lo através da aplicação, no Portal Developers;
    O certificado público do BB não foi cadastrado no cliente; mais informações na área de apoio do Portal Developers.

Credenciais de teste

Utilize a developer_application_key, o client_id e o client_secret gerados especificamente para uso no ambiente de testes.

Após subir a aplicação para produção, lembre-se de utilizar as credenciais específicas para produção.
Especificações e Testes - Recebimento Pix QRCode

Chaves Pix para testes

Para os testes, você deverá utilizar uma das chaves abaixo:

    E-mail: hmtestes2@bb.com.br

    EVP/Aleatória: 9e881f18-cc66-4fc7-8f2c-a795dbb2bfc1

    Celular: +5511985732102

    CNPJ: 95127446000198

Observação

Considerando tratar-se de ambiente de testes onde utilizamos chaves únicas, os mesmos estão sujeitos a eventuais interferências e indisponibilidades. Para mitigar essas intercorrências, sugerimos que sejam realizados através de cenários controlados e conciliados via txid, ou seja, gerando as próprias cobranças Pix e utilizando essas cobranças geradas para testar os demais recursos como alterações, devoluções e consultas. Lembre-se de utilizar a mesma chave Pix nos diferentes testes envolvendo a mesma cobrança Pix.
Simulador de Pagamento

Para simular a liquidação dos QRCode gerados, utilize as seguintes informações (recurso exclusivo do ambiente de teste):

POST https://api.hm.bb.com.br/testes-portal-desenvolvedor/v1/boletos-pix/pagar?gw-app-key=95cad3f03fd9013a9d15005056825665

Body

{

  "pix": "{informar o conteúdo do campo textoImagemQRcode, recebido na resposta da 
  requisição da API Pix}"
}

    Content-type: application/json

Observações

    Mesmo se o QR Code tiver vencimento futuro, ele será pago no dia da requisição.
    Caso não tenha sucesso na primeira tentativa, tente novamente, pois o ambiente de testes simula diversas contas e alguma delas pode estar indisponível.
    Como utilizamos um cliente único para testes, não é possível o envio por payload (webhook) para cada liquidação realizada. Alternativamente, é possível simular o recebimento do payload através da Sandbox Webhook.
    Para testes do recurso GET /pix-bb/contestacoes utilizar parâmetro de datas entre 27/06/2022 e 26/09/2024.

Especificações e Testes - Pix Automático

Informações para testes

Para os testes em homologação, deverão ser consideradas as seguintes informações:
Usuário Recebedor

    CNPJ: 95.127.446/0001-98
    Nome: RELOJOARIA DE FREITAS GARRIDO
    Agência: 551 (sem dv)
    Conta: 43814-6 (com dv)
    Convênio: 15018

    Parâmetro "Gerar e agendar os lançamentos de valor fixo automaticamente?" cadastrado como "não".

Usuários Pagadores

    Pagador PJ com autorização e saldo em conta corrente: sempre será confirmada a solicitação de recorrência (jornada 1 - solicrec) ou a recorrência (jornada 2, 3 e 4) em rotina diária (conforme abaixo descrito).

    CNPJ: 95.339.971/0001-77
    Nome: MERCADINHO DE OLIVEIRA REIS
    ISPB BB: 00000000
    Agência: 3262 (sem dv)
    Conta: 17000-3 (com dv)
    Tipo de conta: Corrente

    Pagador PJ com autorização e sem saldo em conta corrente: sempre será confirmada a solicitação de recorrência (jornada 1 - solicrec) ou a recorrência (jornada 2, 3 e 4) em rotina diária (conforme abaixo descrito). O pagador não possui saldo em conta corrente para testar retentativas.

    CNPJ: 96.151.311/0001-20
    Nome: COMPANHIA CAMARGO DORNELES
    ISPB BB: 00000000
    Agência: 1769 (sem dv)
    Conta: 10122-2 (com dv)
    Tipo de conta: Corrente

    Pagador PJ sem autorização: sempre será rejeitada a solicitação de recorrência (jornada 1 - solicrec) em rotina diária (conforme abaixo descrito). Para as jornadas 2, 3 e 4 não existe rejeição por parte do pagador.

    CNPJ: 94.863.219/0001-68
    Nome: FERRAGENS FARIA BONATTO
    ISPB BB: 00000000
    Agência: 52 (sem dv)
    Conta: 230094-x (com dv, substituir o "x" pelo zero)
    Tipo de conta: Corrente

    Pagador PF com autorização e saldo em conta corrente: sempre será confirmada a solicitação de recorrência (jornada 1 - solicrec) ou a recorrência (jornada 2, 3 e 4) em rotina diária (conforme abaixo descrito).

    CPF: 384.327.156-97
    Nome: RICARDO BONATTO PEREIRA
    ISPB BB: 00000000
    Agência: 1878 (sem dv)
    Conta: 6897-7 (com dv)
    Tipo de conta: Corrente

    Pagador PF com autorização e sem saldo em conta corrente: sempre será confirmada a solicitação de recorrência (jornada 1 - solicrec) ou a recorrência (jornada 2, 3 e 4) em rotina diária (conforme abaixo descrito). O pagador não possui saldo em conta corrente para testar retentativas.

    CPF: 138.652.398-46
    Nome: UBIRATAN NASCIMENTO CORNETTO
    ISPB BB: 00000000
    Agência: 551 (sem dv)
    Conta: 231658-7 (com dv)
    Tipo de conta: Corrente

    Pagador PF sem autorização: sempre será rejeitada a solicitação de recorrência (jornada 1 - solicrec) em rotina diária (conforme abaixo descrito). Para as jornadas 2, 3 e 4 não existe rejeição por parte do pagador.

    CPF: 633.248.948-08
    Nome: EDMILSON BEZERRA GUIACHERO
    ISPB BB: 00000000
    Agência: 4883 (sem dv)
    Conta: 600414-8 (com dv)
    Tipo de conta: Corrente

As autorizações e desautorizações das recorrências ocorrerão conforme perfil do cliente pagador através de rotinas diárias que serão realizadas todos os dias, inclusive aos finais de semana, a cada 10 minutos. Caso tenha sido enviado Solicitação de Recorrência (Jornada 1), ela quem será autorizada ou desautorizada prioritariamente e sensibilizará a recorrência (em re-implantação).

Os pagamentos dos agendamentos (ou recusas por falta de saldo) ocorrerão automaticamente, conforme data de vencimento da cobrança.

Para os testes do WebhookRec e WebhookCobr consulte o menu Webhook.
Demais orientações
Demais orientações para os testes de recorrência (autorização)

    Os testes devem ser realizados através de cenários controlados, ou seja, gerando as próprias autorizações (recorrências)
    Incluir o CNPJ/nome do cliente no campo objeto para facilitar a identificação/acompanhamento;
    Ainda não existe simulador ou recurso para testes de decodificação dos QRCode das Jornadas 2, 3 e 4;
    Observar que a dataInicialdeve considerar o tempo necessário para a execução das rotinas diárias de autorização. Por exemplo (em homologação):
        Ao configurar o parâmetro dataInicial nos testes da API, é essencial considerar o tempo necessário para a execução das rotinas automatizadas de autorização. Essas rotinas são executadas continuamente a cada 10 minutos, inclusive aos finais de semana;
        Dessa forma, se a criação da recorrência ocorrer em um dia útil, a dataInicial pode ser definida para o mesmo dia, desde que haja tempo hábil para que pelo menos uma execução da rotina automática ocorra antes da data inicial configurada. Caso a recorrência seja criada próximo ao encerramento do dia útil ou após o horário operacional, recomenda-se ajustar a dataInicial para, no mínimo, o próximo dia útil, evitando que a recorrência seja cancelada por não ter sido processada a tempo;
        Adicionalmente, os testes homologatórios têm como objetivos preparar, validar e evidenciar o comportamento esperado em ambiente de produção. Nesse contexto, é importante considerar que, em produção, as datas iniciais das recorrências devem ser compatíveis com o prazo necessário para que os clientes pagadores possam aprová-las ou rejeitá-las. Por isso, é esperado que, na maioria dos casos, a dataInicial não coincida com o mesmo dia da criação, respeitando os fluxos operacionais e os prazos necessários para autorização ou rejeição pelos pagadores.

Demais orientações para os testes de cobrança recorrente (agendamentos)

    Apenas após a autorização da recorrência, que o agendamento (cobrança recorrente) poderá ser enviado;

    Para maior agilidade, utilizar o período mínimo regulamentar para agendamento: envio 2 dias antes da data de liquidação .

Por exemplo (em homologação):

Recorrência criada em 03/06/2025 às 16 horas

Confirmação da autorização pelo pagador em 04/06/2025 às 10 horas

O envio do agendamento pode ser realizado no dia 04/06/2025 após 10 horas, com data de pagamento a ser definida a partir de 06/06/2025
Observação

Considerando tratar-se de ambiente de homologação onde utilizamos clientes únicos, os testes estão sujeitos a eventuais interferências e indisponibilidades.

Webhook - Recebimento Pix QRCode

Os eventos que acionam o webhook da API Pix são:

    o recebimento pelo Banco do Brasil de processamento de Pix; e
    a devolução de um Pix, iniciada pelo usuário recebedor, após a sua conclusão com sucesso.

Esse recurso permite que o BB informe diretamente o usuário recebedor quando um Pix associado a um txid for creditado na sua conta ou for devolvido.

Atenção: Somente Pix associados a um txid serão informados via Webhook.

Formato payload Pix

{
    "pix": [
        {
            "endToEndId": "E60746948202103082223A7540Db1234",
            "txid": "123234443",
            "valor": "100.00",
            "componentesValor": {
                "original": {
                    "valor": "100.00"
                }
            },
            "chave": "baaf230c-a642-546d-1254-aa16ae7c8dc6",
            "horario": "2022-07-27T14:30:47.00-03:00",
            "infoPagador": "Pedido XYZ",
            "pagador": {
                "cpf": "93492239293",
                "nome": "VICTOR LOPES DORNELES"
            }
        }
    ]
}

Informações: Para mais detalhes sobre o Pix veja o manual de padrões para iniciação do Pix disponível em/https://www.bcb.gov.br/estabilidadefinanceira/pix, menu "Regulamentação relacionada ao Pix".

Envio Produção

Após os testes concluídos é hora de habilitar o Webhook em produção. O Webhook é um serviço vinculado a uma aplicação, e essa deverá estar em produção.

Caso a aplicação não esteja em produção, seguir as/orientações de envio para produção no apoio do Portal Developers.

Com aplicação em produção, para habilitar a funcionalidade Webhook será necessário cadastrar um evento. Conforme a seguir:

Cadastramento evento/url Webhook

Quando a aplicação estiver em produção, no menu webhook abrirá uma nova opção para cadastramento do evento para receber o webhook em produção. /

pix-webhook-1.png

No cadastro do evento é necessário especificar a URL que vai receber as requisições do webhook. Atualmente é permitido o uso apenas da porta padrão HTTPS (443) com a URL ou de uma das portas alternativas (3001 e 50900). Além disso no caso de PIX é necessário informar a chave PIX, e no caso do Cobrança o convênio.

Mesmo após o envio para produção as opções para teste em Sandbox continuarão disponíveis.

Cadastro evento Pix

pix-webhook-2.png

Recebendo Eventos

Pronto! Agora o Webhook está em produção e iremos acionar a URL informada para cada ocorrência do evento.

Suporte

Ainda ficou com dúvidas ou está com algum problema? Fale com a gente por aqui.
Webhook - Pix Automático

Os recursos do Pix Automático contam com três serviços de notificação específicos:

    WebhookRec - Recorrência (autorização)
        Envia notificação em todas as atualizações da recorrência, após sua criação:

aprovada, rejeitada, expirada, cancelada

    WebhookCobr - Cobrança Recorrente (agendamento)
        Envia notificação em todas as atualizações da cobrança recorrente, após sua criação:

ativa, concluída, expirada, rejeitada, cancelada

    Envia notificação em todas as atualizações das tentativas da cobrança:

agendada, paga, cancelada, rejeitada, expirada

    WebhookSolicrec - Solicitação de Recorrência (Push)
        Envia notificação em todas as atualizações da solicitação de recorrência, após sua criação:

criada, enviada, recebida, rejeitada, aceita, expirada, cancelada

Cadastramento

O webhook é um serviço vinculado a uma aplicação e essa deverá estar em produção para ser cadastrado.

Com a aplicação em produção, o cadastramento do WebhookRec e WebhookCobr será realizado exclusivamente por meio da API, utilizando os recursos específicos listados no tópico Recursos Disponíveis.

Só é possível o cadastramento de uma URL do WebhookRec e uma URL do WebhookCobr por CNPJ.

Ainda não está disponível o cadastramento e a consulta de aplicações WebhookRec e WebhookCobr no Portal Developers.

Testes em homologação

Para simular o recebimento dos respectivos payloads (callback), pode-se utilizar o sandbox do Webhook Pix, alterando-o manualmente:

    Na área logada do Portal Developers, acesse a API Pix
    Crie ou selecione a aplicação Webhook
    Clique na aba sandbox
    Inclua a URL que receberá as notificações do WebhooRec e/ou WebhookCobr
    Cole o respectivo payload (callback) que quiser testar

Suporte

Ainda ficou com dúvidas ou está com algum problema? Acione o suporte através do menu "Ajuda".

Cob

Reúne endpoints destinados a lidar com gerenciamento de cobranças imediatas.
PATCH
/cob/{txid}
Revisar cobrança imediata - COB
GET
/cob/{txid}
Consultar cobrança imediata - COB
PUT
/cob/{txid}
Criar cobrança imediata - COB
POST
/cob
Criar cobrança imediata com txid definido pelo PSP - COB
GET
/cob
Consultar lista de cobranças imediatas - COB
CobV

Reúne endpoints destinados a lidar com gerenciamento de cobranças com vencimento.
PATCH
/cobv/{txid}
Revisar cobrança com vencimento - COBV
GET
/cobv/{txid}
Consultar cobrança com vencimento - COBV
PUT
/cobv/{txid}
Criar cobrança com vencimento - COBV
GET
/cobv
Consultar lista de cobranças com vencimento - COBV
Webhook

Reúne endpoints para gerenciamento de notificações por parte do PSP recebedor ao usuário recebedor.
GET
/webhook
Consultar webhooks cadastrados - WEBHOOK
GET
/webhook/{chave}
Exibir informações acerca do Webhook Pix - WEBHOOK
DELETE
/webhook/{chave}
Cancelar o webhook Pix - WEBHOOK
PUT
/webhook/{chave}
Configurar o Webhook Pix - WEBHOOK
Loc

Reúne endpoints destinados a lidar com configuração e remoção de locations para uso dos payloads.
DELETE
/loc/{id}/txid
Desvincular uma cobrança de uma location - LOC
POST
/loc
Criar location do payload - LOC
GET
/loc
Consultar locations cadastradas - LOC
GET
/loc/{id}
Recuperar location do payload - LOC
Pix

Reúne endpoints destinados a lidar com gerenciamento de Pix recebidos.
GET
/pix
Consultar Pix recebidos - PIX
GET
/pix/{e2eid}/devolucao/{id}
Consultar devolução - PIX
PUT
/pix/{e2eid}/devolucao/{id}
Solicitar devolução - PIX
GET
/pix/{e2eid}
Consultar Pix - PIX
LoteCobV

Reúne endpoints destinados a lidar com gerenciamento de cobranças com vencimento em lote
PATCH
/lotecobv/{id}
Revisar cobranças específicas dentro de um lote de cobranças com vencimento - LOTECOBV
GET
/lotecobv/{id}
Consultar um lote específico de cobranças com vencimento - LOTECOBV
PUT
/lotecobv/{id}
Criar/Alterar lote de cobranças com vencimento - LOTECOBV
GET
/lotecobv
Consultar lotes de cobranças com vencimento - LOTECOBV
CobR

Reúne endpoints destinados a lidar com gerenciamento de cobranças associadas a uma recorrência
PATCH
/cobr/{txid}
Revisar cobrança recorrente - COBR
GET
/cobr/{txid}
Consultar cobrança recorrente - COBR
PUT
/cobr/{txid}
Criar cobrança recorrente - COBR
POST
/cobr/{txid}/retentativa/{data}
Solicitar retentativa de cobrança - COBR
POST
/cobr
Criar cobrança recorrente - COBR
GET
/cobr
Consultar lista de cobranças recorrentes - COBR
Rec

Reúne endpoints destinados a lidar com gerenciamento de recorrências
POST
/rec
Criar recorrência - REC
GET
/rec
Consultar lista de recorrências - REC
PATCH
/rec/{idRec}
Revisar recorrência - REC
GET
/rec/{idRec}
Consultar recorrência - REC
SolicRec

Reúne endpoints destinados a lidar com gerenciamento de solicitações de recorrências
POST
/solicrec
Criar solicitação de confirmação de recorrência - SOLICREC
PATCH
/solicrec/{idSolicRec}
Revisar solicitação de confirmação de recorrência - SOLICREC
GET
/solicrec/{idSolicRec}
Consultar solicitação de confirmação de recorrência - SOLICREC
LocRec

Reúne endpoints destinados a lidar com configuração e remoção de locations para uso dos payloads de recorrências
DELETE
/locrec/{id}/idRec
Desvincular uma recorrência de uma location - LOCREC
POST
/locrec
Criar location do payload - LOCREC
GET
/locrec
Consultar locations cadastradas - LOCREC
GET
/locrec/{id}
Recuperar location do payload - LOCREC
WebhookRec

Endpoints para gerenciamento de notificações de recorrências por parte do PSP recebedor ao usuário recebedor.
GET
/webhookrec
Exibir informações acerca do Webhook - WEBHOOKREC
DELETE
/webhookrec
Cancelar o Webhook - WEBHOOKREC
PUT
/webhookrec
Configurar Webhook - WEBHOOKREC
WebhookCobR

Endpoints para gerenciamento de notificações de cobranças recorrentes por parte do PSP recebedor ao usuário recebedor.
GET
/webhookcobr
Exibir informações acerca do Webhook - WEBHOOKCOBR
DELETE
/webhookcobr
Cancelar o Webhook - WEBHOOKCOBR
PUT
/webhookcobr
Configurar Webhook - WEBHOOKCOBR
Pix-BB

Consulta específica BB, similar a consulta lista Pix recebidos (GET /pix), incluindo filtro por chave Pix. Serão incluídos novos filtros futuramente.
GET
/pix-bb/devolucoes
Consultar Recebimento Pix BB - Devoluções - PIXBB
GET
/pix-bb/contestacoes
Consultar Recebimento Pix BB - Contestações - PIXBB
GET
/pix-bb
Consultar Recebimento Pix BB - PIXBB
WebhookSolicRec

Reúne endpoints para gerenciamento de notificações de solicitação de recorrências por parte do PSP recebedor ao usuário recebedor.
GET
/webhooksolicrec
Exibir informações acerca do Webhook - WEBHOOKSOLICREC
DELETE
/webhooksolicrec
Cancelar o Webhook - WEBHOOKSOLICREC
PUT
/webhooksolicrec
Configurar o Webhook - WEBHOOKSOLICREC
default
GET
/openapi
Consultar documentação openapi Pix
