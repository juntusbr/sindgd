Schemas
Id da Transaçãostring
title: Id da Transação
pattern: ^[a-zA-Z0-9]{26,35}$
maxLength: 35
Identificador da transação

O campo txid determina o identificador da transação. O objetivo desse campo é ser um elemento que possibilite ao PSP do recebedor apresentar ao usuário recebedor a funcionalidade de conciliação de pagamentos.

Na pacs.008, é referenciado como TransactionIdentification <txId> ou idConciliacaoRecebedor.

Em termos de fluxo de funcionamento, o txid é lido pelo aplicativo do PSP do pagador e, depois de confirmado o pagamento, é enviado para o SPI via pacs.008. Uma pacs.008 também é enviada ao PSP do recebedor, contendo, além de todas as informações usuais do pagamento, o txid. Ao perceber um recebimento dotado de txid, o PSP do recebedor está apto a se comunicar com o usuário recebedor, informando que um pagamento específico foi liquidado.

O txid é criado exclusivamente pelo usuário recebedor e está sob sua responsabilidade. O txid, no contexto de representação de uma cobrança, é único por CPF/CNPJ do usuário recebedor. Cabe ao PSP recebedor validar essa regra na API Pix.
Id fim a fim da transaçãostring
title: Id fim a fim da transação
pattern: ^[a-zA-Z0-9]{32}$
minLength: 32
maxLength: 32

EndToEndIdentification que transita na PACS002, PACS004 e PACS008
Id da Devoluçãostring
title: Id da Devolução
pattern: ^[a-zA-Z0-9]{1,35}$

Id gerado pelo cliente para representar unicamente uma devolução.
Natureza da Devolução Solicitadastring
title: Natureza da Devolução Solicitada

Indica qual é a natureza da devolução solicitada. Uma solicitação de devolução pelo usuário recebedor pode ser relacionada a um Pix comum (com código: MD06 da pacs.004), ou a um Pix de Saque ou Troco (com códigos possíveis: MD06 e SL02 da pacs.004). Na ausência deste campo a natureza deve ser interpretada como sendo de um Pix comum (ORIGINAL). As naturezas são assim definidas:

    ORIGINAL: quando a devolução é solicitada pelo usuário recebedor e se refere a um Pix comum ou ao valor da compra em um Pix Troco (MD06);
    RETIRADA: quando a devolução é solicitada pelo usuário recebedor e se refere a um Pix Saque ou ao valor do troco em um Pix Troco (SL02). Os valores de devoluções são sempre limitados aos valores máximos a seguir:
    Pix comum: o valor da devolução é limitado ao valor do próprio Pix (a natureza nesse caso deve ser: ORIGINAL);
    Pix Saque: o valor da devolução é limitado ao valor da retirada (a natureza nesse caso deve ser: RETIRADA); e
    Pix Troco: o valor da devolução é limitado ao valor relativo à compra ou ao troco:
        Quando a devolução for referente à compra, o valor limita-se ao valor da compra (a natureza nesse caso deve ser ORIGINAL); e
        Quando a devolução for referente ao troco, o valor limita-se ao valor do troco (a natureza nesse caso deve ser RETIRADA).

Enum:
Array [ 2 ]
Natureza da Devoluçãostring
title: Natureza da Devolução

Indica qual é a natureza da devolução. Uma devolução pode ser relacionada a um Pix comum (com códigos possíveis: MD06, BE08 e FR01 da pacs.004), ou a um Pix de Saque ou Troco (com códigos possíveis: MD06 e SL02 da pacs.004). Na ausência deste campo a natureza deve ser interpretada como sendo de um Pix comum (ORIGINAL). As naturezas são assim definidas:

    ORIGINAL: quando a devolução é solicitada pelo usuário recebedor e se refere a um Pix comum ou ao valor da compra em um Pix Troco (MD06);
    RETIRADA: quando a devolução é solicitada pelo usuário recebedor e se refere a um Pix Saque ou ao valor do troco em um Pix Troco (SL02);
    MED_OPERACIONAL: quando a devolução ocorre no âmbito do MED por motivo de falha operacional e se refere a um Pix comum (BE08);
    MED_FRAUDE: quando a devolução ocorre no âmbito do MED por fundada suspeita de fraude e se refere a um Pix comum (FR01). Os valores de devoluções são sempre limitados aos valores máximos a seguir:
    Pix comum: o valor da devolução é limitado ao valor do próprio Pix (a natureza nesse caso pode ser: ORIGINAL, MED_OPERACIONAL ou MED_FRAUDE);
    Pix Saque: o valor da devolução é limitado ao valor da retirada (a natureza nesse caso deve ser: RETIRADA); e
    Pix Troco: o valor da devolução é limitado ao valor relativo à compra ou ao troco:
        Quando a devolução for referente à compra, o valor limita-se ao valor da compra (a natureza nesse caso deve ser ORIGINAL); e
        Quando a devolução for referente ao troco, o valor limita-se ao valor do troco (a natureza nesse caso deve ser RETIRADA).

Enum:
Array [ 4 ]
Id da locationinteger($int64)
title: Id da location
readOnly: true

Identificador da location a ser informada na criação da cobrança .
Revisãointeger($int32)
title: Revisão
O campo revisao

Denota a revisão da cobrança. Sempre começa em zero. Sempre varia em acréscimos de 1.

O incremento em uma cobrança deve ocorrer sempre que um objeto da cobrança em questão for alterado. O campo loc é uma exceção a esta regra.

Se em uma determinada alteração em uma cobrança, o único campo alterado for o campo loc, então esta operação não incrementa a revisão da cobrança.

O campo loc não ocasiona uma alteração na cobrança em si. Não é necessário armazenar histórico das alterações do campo loc para uma determinada cobrança. Para os outros campos da cobrança, registra-se histórico.
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
DadosComplementaresPessoa{
logradouro	string
title: Logradouro
maxLength: 200

Logradouro do usuário.
cidade	string
title: Cidade
maxLength: 200

Cidade do usuário.
uf	string
title: UF
maxLength: 2

UF do usuário.
cep	string
title: CEP
maxLength: 8

CEP do usuário.
}
DadosDevedor{
devedor	{
description:	

O objeto devedor organiza as informações sobre o devedor da cobrança.
email	string
title: Email

Email do usuário.
logradouro	string
title: Logradouro
maxLength: 200

Logradouro do usuário.
cidade	string
title: Cidade
maxLength: 200

Cidade do usuário.
uf	string
title: UF
maxLength: 2

UF do usuário.
cep	string
title: CEP
maxLength: 8

CEP do usuário.
oneOf ->	
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
}
}
DadosRecebedor{
recebedor	{
description:	

O objeto recebedor organiza as informações sobre o credor da cobrança.
logradouro*	string
title: Logradouro
maxLength: 200

Logradouro do usuário.
cidade*	string
title: Cidade
maxLength: 200

Cidade do usuário.
uf*	string
title: UF
maxLength: 2

UF do usuário.
cep*	string
title: CEP
maxLength: 8

CEP do usuário.
oneOf ->	
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
nomeFantasia	string
title: Nome fantasia
maxLength: 200

Nome fantasia.
}
}
}

Webhook{
webhookUrl*	string($uri)
example: https://pix.example.com/api/webhook/
maxLength: 200
}
Webhook{
webhookUrl*	string($uri)
example: https://pix.example.com/api/webhook/
chave*	string
title: Chave DICT do recebedor
maxLength: 77
Formato do campo chave

    O campo chave determina a chave Pix registrada no DICT que será utilizada para a cobrança. Essa chave será lida pelo aplicativo do PSP do pagador para consulta ao DICT, que retornará a informação que identificará o recebedor da cobrança.
    Os tipos de chave podem ser: telefone, e-mail, cpf/cnpj ou EVP.
    O formato das chaves pode ser encontrado na seção "Formatação das chaves do DICT no BR Code" do Manual de Padrões para iniciação do Pix.

criacao*	string($date-time)
title: Data de Criação
readOnly: true

Data e hora em que o webhook foi cadastrado. Respeita RFC 3339.
}
Expiração{
expiracao	integer($int32)
title: Tempo de vida da cobrança, especificado em segundos.
example: 3600
default: 86400
minimum: 1

Tempo de vida da cobrança, especificado em segundos a partir da data de criação (Calendario.criacao)
}
Data de Vencimento{
dataDeVencimento*	string($date)
title: Data de vencimento da cobrança
example: 2020-04-01

Trata-se de uma data, no formato YYYY-MM-DD, segundo ISO 8601. É a data de vencimento da cobrança. A cobrança pode ser honrada até esse dia, inclusive, em qualquer horário do dia.
validadeAposVencimento	integer($int32)
title: Validade após vencimento
default: 30

Trata-se da quantidade de dias corridos após calendario.dataDeVencimento, em que a cobrança poderá ser paga.

Aplica-se este campo sobre o vencimento original da cobrança acrescentando-se o número de dias corridos nos quais a cobrança ainda poderá ser paga, após vencida. Este valor não se sobrepõe à possibilidade de pagamento em data posterior ao vencimento original por força de lei. Nesse sentido, um vencimento determinado para um dia não útil deverá ser acatado no primeiro dia útil subsequente mesmo que exceda o número de dias definido neste campo.

Para ilustrar o funcionamento, seguem alguns exemplos:

Exemplo A:

dataDeVencimento: 2020-10-20, terça-feira.
validadeAposVencimento: 4

Tenta-se pagar no dia 2020-10-23, sexta: aceito.
Tenta-se pagar no dia 2020-10-24, sábado: aceito.
Tenta-se pagar no dia 2020-10-25, domingo: negado.

Exemplo B:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 0

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo C:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 1

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo D:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 3

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo E:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 4

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: aceito.
Tenta-se pagar no dia 2020-12-30, quarta: negado.

}
Apresentação{
apresentacao*	string($date-time)
title: Timestamp de apresentação do QR Code

Timestamp que indica o momento em que o payload JSON que representa a cobrança foi recuperado. Ou seja, idealmente, é o momento em que o usuário realizou a captura do QR Code para verificar os dados de pagamento. Respeita o formato definido na RFC 3339.
}
Criação{
criacao*	string($date-time)
title: Data de Criação

Timestamp que indica o momento em que foi criada a cobrança. Respeita o formato definido na RFC 3339.
}
Valor da cobrança com vencimento{
description:	

Valores monetários.
original	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
multa	Multa aplicada{
description:	

Multa aplicada à cobrança
modalidade*	integer($int32)
title: Modalidade da multa
minimum: 1
maximum: 2
Modalidade da multa, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Valor da multa absoluta
pattern: ^\d{1,10}\.\d{2}$

Multa do documento em valor absoluto ou percentual, conforme "valor.multa.modalidade".
}
juros	Juro aplicado{
description:	

Juro aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 8
title: Modalidade de juros
Modalidade de juros, conforme tabela de domínios.
Descrição	Domínio
Valor (dias corridos)	1
Percentual ao dia (dias corridos)	2
Percentual ao mês (dias corridos)	3
Percentual ao ano (dias corridos)	4
Valor (dias úteis)	5
Percentual ao dia (dias úteis)	6
Percentual ao mês (dias úteis)	7
Percentual ao ano (dias úteis)	8
valorPerc*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$
}
abatimento	Abatimento aplicado{
description:	

Abatimento aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 2
title: Modalidade de abatimentos
Modalidade de abatimentos, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
desconto	Descontos aplicados{
description:	

Descontos aplicados à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 6
title: Modalidade de descontos
Modalidade de desconto, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo até a[s] data[s] informada[s]	1
Percentual até a data informada	2
Valor por antecipação dia corrido	3
Valor por antecipação dia útil	4
Percentual por antecipação dia corrido	5
Percentual por antecipação dia útil	6
oneOf ->	
{
descontoDataFixa	Lista de Descontos[
title: Lista de Descontos
minItems: 1
maxItems: 3
uniqueItems: true

Descontos absolutos aplicados à cobrança.
{
data*	string($date)
title: Data limite para o desconto absoluto da cobrança
example: 2020-04-01

Descontos por pagamento antecipado, com data fixa. Matriz com até três elementos, sendo que cada elemento é composto por um par "data e valorPerc", para estabelecer descontos percentuais ou absolutos, até aquela data de pagamento. Trata-se de uma data, no formato YYYY-MM-DD, segundo ISO 8601. A data de desconto obrigatoriamente deverá ser menor que a data de vencimento da cobrança.
valorPerc*	string
title: Valor do desconto absoluto
pattern: ^\d{1,10}\.\d{2}$

Desconto em valor absoluto ou percentual por dia, útil ou corrido, conforme valor.desconto.modalidade
}]
}
{
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
}
}
Valor da cobrança imediata{
description:	

valores monetários referentes à cobrança.
original	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
title: Modalidade de alteração

Trata-se de um campo que determina se o valor final do documento pode ser alterado pelo pagador. Na ausência desse campo, assume-se que não se pode alterar o valor do documento de cobrança, ou seja, assume-se o valor 0. Se o campo estiver presente e com valor 1, então está determinado que o valor final da cobrança pode ter seu valor alterado pelo pagador.
retirada	Informações de retirada{
description:	

É uma estrutura opcional relacionada ao conceito de recebimento de numerário. Apenas um agrupamento por vez é permitido, quando há saque não há troco e vice-versa. Quando uma cobrança imediata tem uma estrutura de retirada ela deixa de ser considerada Pix comum e passa à categoria de Pix Saque ou Pix Troco. Para que o preenchimento do objeto retirada seja considerado válido as seguintes regras se aplicam:

    os campos modalidadeAgente e prestadorDoServicoDeSaque são de preenchimento obrigatório;
    quando o saque estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor igual a 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento).
    quando o troco estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor maior que 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento). IMPORTANTE: Quando usados o saque ou troco não será permitida a alteração do valor.original recebido. Na presença de saque ou troco o recebimento do campo valor.modalidadeAlteracao com valor 1 (um) é considerado erro.

Exemplos válidos:

Considerando os campos da estrutura valor e o predicado 'presente' cujo resultado é verdade quando a estrutura apontada é encontrada temos:

    uma cobrança com valor fixo (condições: valor.original > 0 && valor.modalidadeAlteração = 0 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00"
    },
    ...

    uma cobrança com valor alterável (condições: valor.original >= 0.00 && modalidadeAlteração = 1 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00",
      "modalidadeAlteracao": 1
    },

    saque com valor fixo (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor > 0 && valor.retirada.saque.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor alterável (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor >= 0 && valor.retirada.saque.modalidadeAlteracao = 1)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco fixo (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor > 0 && valor.retirada.troco.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco alterável (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor >= 0 && valor.retirada.troco.modalidadeAlteracao = 1)

    ...
      "valor": {
        "original": "10.00",
        "retirada": {
          "troco": {
            "valor": "0.00",
            "modalidadeAlteracao": 1,
            "modalidadeAgente": "AGTEC",
            "prestadorDoServicoDeSaque": "12345678"
          }
        }
      },
    ...

Exemplos inválidos:

Abaixo alguns exemplos que não são válidos. Convém observar que esta listagem não tem pretensão de ser completa, sendo tão somente uma referência para alguns erros possíveis.

    saque sem modalidadeAgente e prestadorDoServicoDeSaque

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00"
        }
      }
    },
    ...

    cobrança com saque e troco juntos (não pode ter os dois ao mesmo tempo)

    ...
    "valor": {
      "original": "100.00",
      "retirada": {
        "saque": {
          "valor": "50.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        },
        "troco": {
          "valor": "30.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original maior que 0.00 (zero) (saque requer valor.original = 0.00)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original igual a 0.00 (zero) (para haver troco tem que haver valor.original > 0.00)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original alterável (não se pode alterar o valor.original na presença do saque)

    ...
    "valor": {
      "original": "0.00",
      "modalidadeAlteracao": 1,
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original alterável (não se pode alterar o valor.original na presença do troco)

    ...
    "valor": {
      "original": "0.01",
      "modalidadeAlteracao": 1,
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGTOT",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

oneOf ->	
{
saque	Saque{
description:	

Informações relacionadas ao saque
valor*	string
title: Valor do saque
pattern: \d{1,10}\.\d{2}

Valor do saque efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do saque

Modalidade de alteração de valor do saque. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
AGPSS	Agente Facilitador de Serviço de Saque (ATENÇÃO: no mapeamento para o campo 'modalidadeAgente', da pacs.008, esse valor deve ser substituído por AGFSS)
Enum:
Array [ 3 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
{
troco	Troco{
description:	

Informações relacionadas ao troco
valor*	string
title: Valor do troco
pattern: \d{1,10}\.\d{2}

Valor do troco efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do troco

Modalidade de alteração de valor do troco. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
Enum:
Array [ 2 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
}
}

Valor da cobrança imediata retornada pelo payload{
description:	

Todos os campos que indicam valores monetários obedecem ao pattern \d{1,10}.\d{2}. O separador decimal é o caractere ponto. Não é aplicável utilizar separador de milhar. Exemplos de valores aderentes ao padrão: “1.00”, “123.99”, “123456789.23
original*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
title: Modalidade de alteração

Trata-se de um campo que determina se o valor final do documento pode ser alterado pelo pagador. Na ausência desse campo, assume-se que não se pode alterar o valor do documento de cobrança, ou seja, assume-se o valor 0. Se o campo estiver presente e com valor 1, então está determinado que o valor final da cobrança pode ter seu valor alterado pelo pagador.
retirada	Informações de retirada{
description:	

É uma estrutura opcional relacionada ao conceito de recebimento de numerário. Apenas um agrupamento por vez é permitido, quando há saque não há troco e vice-versa. Quando uma cobrança imediata tem uma estrutura de retirada ela deixa de ser considerada Pix comum e passa à categoria de Pix Saque ou Pix Troco. Para que o preenchimento do objeto retirada seja considerado válido as seguintes regras se aplicam:

    os campos modalidadeAgente e prestadorDoServicoDeSaque são de preenchimento obrigatório;
    quando o saque estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor igual a 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento).
    quando o troco estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor maior que 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento). IMPORTANTE: Quando usados o saque ou troco não será permitida a alteração do valor.original recebido. Na presença de saque ou troco o recebimento do campo valor.modalidadeAlteracao com valor 1 (um) é considerado erro.

Exemplos válidos:

Considerando os campos da estrutura valor e o predicado 'presente' cujo resultado é verdade quando a estrutura apontada é encontrada temos:

    uma cobrança com valor fixo (condições: valor.original > 0 && valor.modalidadeAlteração = 0 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00"
    },
    ...

    uma cobrança com valor alterável (condições: valor.original >= 0.00 && modalidadeAlteração = 1 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00",
      "modalidadeAlteracao": 1
    },

    saque com valor fixo (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor > 0 && valor.retirada.saque.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor alterável (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor >= 0 && valor.retirada.saque.modalidadeAlteracao = 1)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco fixo (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor > 0 && valor.retirada.troco.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco alterável (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor >= 0 && valor.retirada.troco.modalidadeAlteracao = 1)

    ...
      "valor": {
        "original": "10.00",
        "retirada": {
          "troco": {
            "valor": "0.00",
            "modalidadeAlteracao": 1,
            "modalidadeAgente": "AGTEC",
            "prestadorDoServicoDeSaque": "12345678"
          }
        }
      },
    ...

Exemplos inválidos:

Abaixo alguns exemplos que não são válidos. Convém observar que esta listagem não tem pretensão de ser completa, sendo tão somente uma referência para alguns erros possíveis.

    saque sem modalidadeAgente e prestadorDoServicoDeSaque

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00"
        }
      }
    },
    ...

    cobrança com saque e troco juntos (não pode ter os dois ao mesmo tempo)

    ...
    "valor": {
      "original": "100.00",
      "retirada": {
        "saque": {
          "valor": "50.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        },
        "troco": {
          "valor": "30.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original maior que 0.00 (zero) (saque requer valor.original = 0.00)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original igual a 0.00 (zero) (para haver troco tem que haver valor.original > 0.00)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original alterável (não se pode alterar o valor.original na presença do saque)

    ...
    "valor": {
      "original": "0.00",
      "modalidadeAlteracao": 1,
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original alterável (não se pode alterar o valor.original na presença do troco)

    ...
    "valor": {
      "original": "0.01",
      "modalidadeAlteracao": 1,
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGTOT",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

oneOf ->	
{
saque	Saque{
description:	

Informações relacionadas ao saque
valor*	string
title: Valor do saque
pattern: ^\d{1,10}\.\d{2}$

Valor do saque efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do saque

Modalidade de alteração de valor do saque. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
AGPSS	Agente Facilitador de Serviço de Saque (ATENÇÃO: no mapeamento para o campo 'modalidadeAgente', da pacs.008, esse valor deve ser substituído por AGFSS)
Enum:
Array [ 3 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
{
troco	Troco{
description:	

Informações relacionadas ao troco
valor*	string
title: Valor do troco
pattern: ^\d{1,10}\.\d{2}$

Valor do troco efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do troco

Modalidade de alteração de valor do troco. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
Enum:
Array [ 2 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
}
}
Valor da cobrança com vencimento calculada retornada pelo payload{
description:	

Todos os campos que indicam valores monetários obedecem ao formato do ID 54 da especificação EMV/BR Code para QR Codes. O separador decimal é o caractere ponto. Não é aplicável utilizar separador de milhar. Exemplos de valores aderentes ao padrão: “1.00”, “123.99”, “123456789.23
original	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
multa	string
title: Multa aplicada
pattern: ^\d{1,10}\.\d{2}$

Multa aplicada à cobrança
juros	string
title: Juro aplicado
pattern: ^\d{1,10}\.\d{2}$

Juro aplicado à cobrança
abatimento	string
title: Abatimento aplicado
pattern: ^\d{1,10}\.\d{2}$

Abatimento aplicado à cobrança
desconto	string
title: Desconto aplicado
pattern: ^\d{1,10}\.\d{2}$

Descontos aplicados à cobrança
final*	string
title: Valor final
pattern: ^\d{1,10}\.\d{2}$

Valor final da cobrança.
}
Cobrança Base{
description:	

Atributos comuns a todas entidades de Cobrança
chave	string
title: Chave DICT do recebedor
maxLength: 77
Formato do campo chave

    O campo chave determina a chave Pix registrada no DICT que será utilizada para a cobrança. Essa chave será lida pelo aplicativo do PSP do pagador para consulta ao DICT, que retornará a informação que identificará o recebedor da cobrança.
    Os tipos de chave podem ser: telefone, e-mail, cpf/cnpj ou EVP.
    O formato das chaves pode ser encontrado na seção "Formatação das chaves do DICT no BR Code" do Manual de Padrões para iniciação do Pix.

solicitacaoPagador	string
title: Solicitação ao pagador
maxLength: 140

O campo solicitacaoPagador, opcional, determina um texto a ser apresentado ao pagador para que ele possa digitar uma informação correlata, em formato livre, a ser enviada ao recebedor. Esse texto será preenchido, na pacs.008, pelo PSP do pagador, no campo RemittanceInformation . O tamanho do campo na pacs.008 está limitado a 140 caracteres.
infoAdicionais	Informações adicionais[
title: Informações adicionais
maximum: 50

Cada respectiva informação adicional contida na lista (nome e valor) deve ser apresentada ao pagador.
{
nome*	string
title: Nome
maxLength: 50

Nome do campo.
valor*	string
title: Valor
maxLength: 200

Dados do campo.
}]
}
Cobrança imediata solicitada{
description:	

Dados enviados para criação ou alteração da cobrança imediata via API Pix
calendario*	Calendário{
description:	

Os campos aninhados sob o identificador calendário organizam informações a respeito de controle de tempo da cobrança.
expiracao	integer($int32)
title: Tempo de vida da cobrança, especificado em segundos.
example: 3600
default: 86400
minimum: 1

Tempo de vida da cobrança, especificado em segundos a partir da data de criação (Calendario.criacao)
}
devedor	{
description:	

Os campos aninhados sob o objeto devedor são opcionais e identificam o devedor, ou seja, a pessoa ou a instituição a quem a cobrança está endereçada. Não identifica, necessariamente, quem irá efetivamente realizar o pagamento. Um CPF pode ser o devedor de uma cobrança, mas pode acontecer de outro CPF realizar, efetivamente, o pagamento do documento. Não é permitido que o campo devedor.cpf e campo devedor.cnpj estejam preenchidos ao mesmo tempo. Se o campo devedor.cnpj está preenchido, então o campo devedor.cpf não pode estar preenchido, e vice-versa. Se o campo devedor.nome está preenchido, então deve existir ou um devedor.cpf ou um campo devedor.cnpj preenchido.
oneOf ->	
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
}
loc	{
id*	number

O identificador do location a ser usado
}
valor*	Valor da cobrança imediata{
description:	

valores monetários referentes à cobrança.
original*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
title: Modalidade de alteração

Trata-se de um campo que determina se o valor final do documento pode ser alterado pelo pagador. Na ausência desse campo, assume-se que não se pode alterar o valor do documento de cobrança, ou seja, assume-se o valor 0. Se o campo estiver presente e com valor 1, então está determinado que o valor final da cobrança pode ter seu valor alterado pelo pagador.
retirada	Informações de retirada{
description:	

É uma estrutura opcional relacionada ao conceito de recebimento de numerário. Apenas um agrupamento por vez é permitido, quando há saque não há troco e vice-versa. Quando uma cobrança imediata tem uma estrutura de retirada ela deixa de ser considerada Pix comum e passa à categoria de Pix Saque ou Pix Troco. Para que o preenchimento do objeto retirada seja considerado válido as seguintes regras se aplicam:

    os campos modalidadeAgente e prestadorDoServicoDeSaque são de preenchimento obrigatório;
    quando o saque estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor igual a 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento).
    quando o troco estiver presente a cobrança deve respeitar as seguintes condições:
        O campo valor.original deve ser preenchido com valor maior que 0.00 (zero);
        O campo valor.modalidadeAlteracao deve possuir o valor 0 (zero) explicitamente, ou implicitamente (pelo não preenchimento). IMPORTANTE: Quando usados o saque ou troco não será permitida a alteração do valor.original recebido. Na presença de saque ou troco o recebimento do campo valor.modalidadeAlteracao com valor 1 (um) é considerado erro.

Exemplos válidos:

Considerando os campos da estrutura valor e o predicado 'presente' cujo resultado é verdade quando a estrutura apontada é encontrada temos:

    uma cobrança com valor fixo (condições: valor.original > 0 && valor.modalidadeAlteração = 0 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00"
    },
    ...

    uma cobrança com valor alterável (condições: valor.original >= 0.00 && modalidadeAlteração = 1 && !presente(valor.retirada))

    ...
    "valor": {
      "original": "10.00",
      "modalidadeAlteracao": 1
    },

    saque com valor fixo (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor > 0 && valor.retirada.saque.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor alterável (condições: valor.original = 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.saque) && valor.retirada.saque.valor >= 0 && valor.retirada.saque.modalidadeAlteracao = 1)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco fixo (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor > 0 && valor.retirada.troco.modalidadeAlteracao = 0)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    cobrança com troco alterável (condições: valor.original > 0.00 && valor.modalidadeAlteração = 0 && presente(valor.retirada.troco) && valor.retirada.troco.valor >= 0 && valor.retirada.troco.modalidadeAlteracao = 1)

    ...
      "valor": {
        "original": "10.00",
        "retirada": {
          "troco": {
            "valor": "0.00",
            "modalidadeAlteracao": 1,
            "modalidadeAgente": "AGTEC",
            "prestadorDoServicoDeSaque": "12345678"
          }
        }
      },
    ...

Exemplos inválidos:

Abaixo alguns exemplos que não são válidos. Convém observar que esta listagem não tem pretensão de ser completa, sendo tão somente uma referência para alguns erros possíveis.

    saque sem modalidadeAgente e prestadorDoServicoDeSaque

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "saque": {
          "valor": "5.00"
        }
      }
    },
    ...

    cobrança com saque e troco juntos (não pode ter os dois ao mesmo tempo)

    ...
    "valor": {
      "original": "100.00",
      "retirada": {
        "saque": {
          "valor": "50.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        },
        "troco": {
          "valor": "30.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original maior que 0.00 (zero) (saque requer valor.original = 0.00)

    ...
    "valor": {
      "original": "10.00",
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original igual a 0.00 (zero) (para haver troco tem que haver valor.original > 0.00)

    ...
    "valor": {
      "original": "0.00",
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAgente": "AGTEC",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    saque com valor.original alterável (não se pode alterar o valor.original na presença do saque)

    ...
    "valor": {
      "original": "0.00",
      "modalidadeAlteracao": 1,
      "retirada": {
        "saque": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGPSS",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

    troco com valor.original alterável (não se pode alterar o valor.original na presença do troco)

    ...
    "valor": {
      "original": "0.01",
      "modalidadeAlteracao": 1,
      "retirada": {
        "troco": {
          "valor": "5.00",
          "modalidadeAlteracao": 1,
          "modalidadeAgente": "AGTOT",
          "prestadorDoServicoDeSaque": "12345678"
        }
      }
    },
    ...

oneOf ->	
{
saque	Saque{
description:	

Informações relacionadas ao saque
valor*	string
title: Valor do saque
pattern: \d{1,10}\.\d{2}

Valor do saque efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do saque

Modalidade de alteração de valor do saque. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
AGPSS	Agente Facilitador de Serviço de Saque (ATENÇÃO: no mapeamento para o campo 'modalidadeAgente', da pacs.008, esse valor deve ser substituído por AGFSS)
Enum:
Array [ 3 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
{
troco	Troco{
description:	

Informações relacionadas ao troco
valor*	string
title: Valor do troco
pattern: \d{1,10}\.\d{2}

Valor do troco efetuado
modalidadeAlteracao	integer($int32)
minimum: 0
maximum: 1
default: 0
title: Modalidade de alteração do troco

Modalidade de alteração de valor do troco. Quando não preenchido o valor assumido é o 0 (zero).
modalidadeAgente*	string
title: Modalidade do Agente
Modalidade do Agente
SIGLA	Descrição
AGTEC	Agente Estabelecimento Comercial
AGTOT	Agente Outra Espécie de Pessoa Jurídica ou Correspondente no País
Enum:
Array [ 2 ]
prestadorDoServicoDeSaque*	string
title: Facilitador de Serviço de Saque
pattern: \d{8}

ISPB do Facilitador de Serviço de Saque
}
}
}
}
chave*	string
title: Chave DICT do recebedor
maxLength: 77
Formato do campo chave

    O campo chave determina a chave Pix registrada no DICT que será utilizada para a cobrança. Essa chave será lida pelo aplicativo do PSP do pagador para consulta ao DICT, que retornará a informação que identificará o recebedor da cobrança.
    Os tipos de chave podem ser: telefone, e-mail, cpf/cnpj ou EVP.
    O formato das chaves pode ser encontrado na seção "Formatação das chaves do DICT no BR Code" do Manual de Padrões para iniciação do Pix.

solicitacaoPagador	string
title: Solicitação ao pagador
maxLength: 140

O campo solicitacaoPagador, opcional, determina um texto a ser apresentado ao pagador para que ele possa digitar uma informação correlata, em formato livre, a ser enviada ao recebedor. Esse texto será preenchido, na pacs.008, pelo PSP do pagador, no campo RemittanceInformation . O tamanho do campo na pacs.008 está limitado a 140 caracteres.
infoAdicionais	Informações adicionais[
title: Informações adicionais
maximum: 50

Cada respectiva informação adicional contida na lista (nome e valor) deve ser apresentada ao pagador.
{
nome*	string
title: Nome
maxLength: 50

Nome do campo.
valor*	string
title: Valor
maxLength: 200

Dados do campo.
}]
}

Cobrança com vencimento solicitada{
description:	

Dados enviados para criação ou alteração da cobrança com vencimento via API Pix
calendario*	Calendário{
description:	

Os campos aninhados sob o identificador calendário organizam informações a respeito de controle de tempo da cobrança.
dataDeVencimento*	string($date)
title: Data de vencimento da cobrança
example: 2020-04-01

Trata-se de uma data, no formato YYYY-MM-DD, segundo ISO 8601. É a data de vencimento da cobrança. A cobrança pode ser honrada até esse dia, inclusive, em qualquer horário do dia.
validadeAposVencimento	integer($int32)
title: Validade após vencimento
default: 30

Trata-se da quantidade de dias corridos após calendario.dataDeVencimento, em que a cobrança poderá ser paga.

Aplica-se este campo sobre o vencimento original da cobrança acrescentando-se o número de dias corridos nos quais a cobrança ainda poderá ser paga, após vencida. Este valor não se sobrepõe à possibilidade de pagamento em data posterior ao vencimento original por força de lei. Nesse sentido, um vencimento determinado para um dia não útil deverá ser acatado no primeiro dia útil subsequente mesmo que exceda o número de dias definido neste campo.

Para ilustrar o funcionamento, seguem alguns exemplos:

Exemplo A:

dataDeVencimento: 2020-10-20, terça-feira.
validadeAposVencimento: 4

Tenta-se pagar no dia 2020-10-23, sexta: aceito.
Tenta-se pagar no dia 2020-10-24, sábado: aceito.
Tenta-se pagar no dia 2020-10-25, domingo: negado.

Exemplo B:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 0

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo C:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 1

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo D:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 3

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: negado.

Exemplo E:

dataDeVencimento: 2020-12-25, sexta-feira, feriado.
validadeAposVencimento: 4

Tenta-se pagar no dia 2020-12-25, sexta: aceito.
Tenta-se pagar no dia 2020-12-26, sábado: aceito.
Tenta-se pagar no dia 2020-12-27, domingo: aceito.
Tenta-se pagar no dia 2020-12-28, segunda: aceito.
Tenta-se pagar no dia 2020-12-29, terça: aceito.
Tenta-se pagar no dia 2020-12-30, quarta: negado.

}
devedor*	{
devedor	{
description:	

O objeto devedor organiza as informações sobre o devedor da cobrança.
email	string
title: Email

Email do usuário.
logradouro	string
title: Logradouro
maxLength: 200

Logradouro do usuário.
cidade	string
title: Cidade
maxLength: 200

Cidade do usuário.
uf	string
title: UF
maxLength: 2

UF do usuário.
cep	string
title: CEP
maxLength: 8

CEP do usuário.
oneOf ->	
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
}
}
loc	{
id*	number

O identificador do location a ser usado
}
valor*	Valor da cobrança com vencimento{
description:	

Valores monetários.
original*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
multa	Multa aplicada{
description:	

Multa aplicada à cobrança
modalidade*	integer($int32)
title: Modalidade da multa
minimum: 1
maximum: 2
Modalidade da multa, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Valor da multa absoluta
pattern: ^\d{1,10}\.\d{2}$

Multa do documento em valor absoluto ou percentual, conforme "valor.multa.modalidade".
}
juros	Juro aplicado{
description:	

Juro aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 8
title: Modalidade de juros
Modalidade de juros, conforme tabela de domínios.
Descrição	Domínio
Valor (dias corridos)	1
Percentual ao dia (dias corridos)	2
Percentual ao mês (dias corridos)	3
Percentual ao ano (dias corridos)	4
Valor (dias úteis)	5
Percentual ao dia (dias úteis)	6
Percentual ao mês (dias úteis)	7
Percentual ao ano (dias úteis)	8
valorPerc*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$
}
abatimento	Abatimento aplicado{
description:	

Abatimento aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 2
title: Modalidade de abatimentos
Modalidade de abatimentos, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
desconto	Descontos aplicados{
description:	

Descontos aplicados à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 6
title: Modalidade de descontos
Modalidade de desconto, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo até a[s] data[s] informada[s]	1
Percentual até a data informada	2
Valor por antecipação dia corrido	3
Valor por antecipação dia útil	4
Percentual por antecipação dia corrido	5
Percentual por antecipação dia útil	6
oneOf ->	
{
descontoDataFixa	Lista de Descontos[
title: Lista de Descontos
minItems: 1
maxItems: 3
uniqueItems: true

Descontos absolutos aplicados à cobrança.
{
data*	string($date)
title: Data limite para o desconto absoluto da cobrança
example: 2020-04-01

Descontos por pagamento antecipado, com data fixa. Matriz com até três elementos, sendo que cada elemento é composto por um par "data e valorPerc", para estabelecer descontos percentuais ou absolutos, até aquela data de pagamento. Trata-se de uma data, no formato YYYY-MM-DD, segundo ISO 8601. A data de desconto obrigatoriamente deverá ser menor que a data de vencimento da cobrança.
valorPerc*	string
title: Valor do desconto absoluto
pattern: ^\d{1,10}\.\d{2}$

Desconto em valor absoluto ou percentual por dia, útil ou corrido, conforme valor.desconto.modalidade
}]
}
{
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
}
}
chave*	string
title: Chave DICT do recebedor
maxLength: 77
Formato do campo chave

    O campo chave determina a chave Pix registrada no DICT que será utilizada para a cobrança. Essa chave será lida pelo aplicativo do PSP do pagador para consulta ao DICT, que retornará a informação que identificará o recebedor da cobrança.
    Os tipos de chave podem ser: telefone, e-mail, cpf/cnpj ou EVP.
    O formato das chaves pode ser encontrado na seção "Formatação das chaves do DICT no BR Code" do Manual de Padrões para iniciação do Pix.

solicitacaoPagador	string
title: Solicitação ao pagador
maxLength: 140

O campo solicitacaoPagador, opcional, determina um texto a ser apresentado ao pagador para que ele possa digitar uma informação correlata, em formato livre, a ser enviada ao recebedor. Esse texto será preenchido, na pacs.008, pelo PSP do pagador, no campo RemittanceInformation . O tamanho do campo na pacs.008 está limitado a 140 caracteres.
infoAdicionais	Informações adicionais[
title: Informações adicionais
maximum: 50

Cada respectiva informação adicional contida na lista (nome e valor) deve ser apresentada ao pagador.
{
nome*	string
title: Nome
maxLength: 50

Nome do campo.
valor*	string
title: Valor
maxLength: 200

Dados do campo.
}]
}
Cobrança imediata revisada{
description:	

Dados enviados para revisão da cobrança imediata via API Pix
calendario	Calendário{
description:	

Os campos aninhados sob o identificador calendário organizam informações a respeito de controle de tempo da cobrança.
expiracao	integer($int32)
title: Tempo de vida da cobrança, especificado em segundos.
example: 3600
default: 86400
minimum: 1

Tempo de vida da cobrança, especificado em segundos a partir da data de criação (Calendario.criacao)
}
devedor	{
description:	

Os campos aninhados sob o objeto devedor são opcionais e identificam o devedor, ou seja, a pessoa ou a instituição a quem a cobrança está endereçada. Não identifica, necessariamente, quem irá efetivamente realizar o pagamento. Um CPF pode ser o devedor de uma cobrança, mas pode acontecer de outro CPF realizar, efetivamente, o pagamento do documento. Não é permitido que o campo devedor.cpf e campo devedor.cnpj estejam preenchidos ao mesmo tempo. Se o campo devedor.cnpj está preenchido, então o campo devedor.cpf não pode estar preenchido, e vice-versa. Se o campo devedor.nome está preenchido, então deve existir ou um devedor.cpf ou um campo devedor.cnpj preenchido.
oneOf ->	
Pessoa Física{
cpf*	CpfPatternstring
pattern: ^[0-9]{11}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
Pessoa Jurídica{
cnpj*	CnpjPatternstring
pattern: ^[0-9A-Z]{14}$
example: 10987654321
nome*	string
title: Nome
maxLength: 200

Nome do usuário.
}
}
loc	{
id	number

O identificador do location
}
status	string
title: Status da CobrançaEnum:
Array [ 1 ]
valor	Valor da cobrança com vencimento{
description:	

Valores monetários.
original*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$

Valor original da cobrança.
multa	Multa aplicada{
description:	

Multa aplicada à cobrança
modalidade*	integer($int32)
title: Modalidade da multa
minimum: 1
maximum: 2
Modalidade da multa, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Valor da multa absoluta
pattern: ^\d{1,10}\.\d{2}$

Multa do documento em valor absoluto ou percentual, conforme "valor.multa.modalidade".
}
juros	Juro aplicado{
description:	

Juro aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 8
title: Modalidade de juros
Modalidade de juros, conforme tabela de domínios.
Descrição	Domínio
Valor (dias corridos)	1
Percentual ao dia (dias corridos)	2
Percentual ao mês (dias corridos)	3
Percentual ao ano (dias corridos)	4
Valor (dias úteis)	5
Percentual ao dia (dias úteis)	6
Percentual ao mês (dias úteis)	7
Percentual ao ano (dias úteis)	8
valorPerc*	string
title: Valor
pattern: ^\d{1,10}\.\d{2}$
}
abatimento	Abatimento aplicado{
description:	

Abatimento aplicado à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 2
title: Modalidade de abatimentos
Modalidade de abatimentos, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo	1
Percentual	2
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
desconto	Descontos aplicados{
description:	

Descontos aplicados à cobrança
modalidade*	integer($int32)
minimum: 1
maximum: 6
title: Modalidade de descontos
Modalidade de desconto, conforme tabela de domínios.
Descrição	Domínio
Valor Fixo até a[s] data[s] informada[s]	1
Percentual até a data informada	2
Valor por antecipação dia corrido	3
Valor por antecipação dia útil	4
Percentual por antecipação dia corrido	5
Percentual por antecipação dia útil	6
oneOf ->	
{
descontoDataFixa	Lista de Descontos[
title: Lista de Descontos
minItems: 1
maxItems: 3
uniqueItems: true

Descontos absolutos aplicados à cobrança.
{
data*	string($date)
title: Data limite para o desconto absoluto da cobrança
example: 2020-04-01

Descontos por pagamento antecipado, com data fixa. Matriz com até três elementos, sendo que cada elemento é composto por um par "data e valorPerc", para estabelecer descontos percentuais ou absolutos, até aquela data de pagamento. Trata-se de uma data, no formato YYYY-MM-DD, segundo ISO 8601. A data de desconto obrigatoriamente deverá ser menor que a data de vencimento da cobrança.
valorPerc*	string
title: Valor do desconto absoluto
pattern: ^\d{1,10}\.\d{2}$

Desconto em valor absoluto ou percentual por dia, útil ou corrido, conforme valor.desconto.modalidade
}]
}
{
valorPerc*	string
title: Abatimentos
pattern: ^\d{1,10}\.\d{2}$

Abatimentos ou outras deduções aplicadas ao documento, em valor absoluto ou percentual do valor original do documento.
}
}
}
chave	string
title: Chave DICT do recebedor
maxLength: 77
Formato do campo chave

    O campo chave determina a chave Pix registrada no DICT que será utilizada para a cobrança. Essa chave será lida pelo aplicativo do PSP do pagador para consulta ao DICT, que retornará a informação que identificará o recebedor da cobrança.
    Os tipos de chave podem ser: telefone, e-mail, cpf/cnpj ou EVP.
    O formato das chaves pode ser encontrado na seção "Formatação das chaves do DICT no BR Code" do Manual de Padrões para iniciação do Pix.

solicitacaoPagador	string
title: Solicitação ao pagador
maxLength: 140

O campo solicitacaoPagador, opcional, determina um texto a ser apresentado ao pagador para que ele possa digitar uma informação correlata, em formato livre, a ser enviada ao recebedor. Esse texto será preenchido, na pacs.008, pelo PSP do pagador, no campo RemittanceInformation . O tamanho do campo na pacs.008 está limitado a 140 caracteres.
infoAdicionais	Informações adicionais[
title: Informações adicionais
maximum: 50

Cada respectiva informação adicional contida na lista (nome e valor) deve ser apresentada ao pagador.
{
nome*	string
title: Nome
maxLength: 50

Nome do campo.
valor*	string
title: Valor
maxLength: 200

Dados do campo.
}]
}


continua... (solicitar ao humano descrição dos abaixo caso necessidade)

Cobrança com vencimento revisada
Cobrança imediata gerada
Cobrança com vencimento gerada
Lote de cobranças com vencimento gerado
Cobrança com vencimento completa
Cobrança imediata completa
Lote de solicitações de alteração ou criação de cobranças com vencimento
Lotes de solicitações de cobranças com vencimento
Payload JSON da cobrança com vencimento
Payload JSON da cobrança imediata
Location do Payload
Location do Payload Solicitada
Location do Payload Completa
Location do Payload
Parâmetros de Consulta de Cobrança
Parâmetros de consulta de lotes de cobrança com vencimento.
Cobranças com vencimento consultadas
Cobranças imediatas consultadas
Pix
Devolução
DevolucaoSolicitada
Parâmetros de consulta de locations
Locations Consultadas
Parâmetros de Consulta Pix
Parâmetros de Consulta de Webhooks
Pix Consultados
Webhooks Consultados
Paginação
Violações
Problema
Data de início
Data de fim
Pessoa Jurídica
Error
Cobrança Recorrente Solicitada
ID Recorrência
CpfCnpjPattern
CpfPattern
CnpjPattern
IspbPattern
Cobrança Recorrente Base
DadosBancariosRecebedor
DadosDevedorRecorrencia
Histórico de Tentativas da Cobrança Recorrente
Detalhamento do encerramento da cobrança recorrente.
Cobrança Recorrente Gerada
ID Recorrência
Status da Cobrança Recorrente
Location do Payload Completa
Parâmetros de Consulta de Cobrança Recorrente
Cobrança Recorrente Gerada
Parâmetros de Consulta de Recorrências
Histórico de status.
Recorrência Gerada
Recorrência Base
Pessoa Física
Pessoa Jurídica
Status da Recorrência
Configuração da Recorrência
Histórico de atualização da recorrência.
Detalhamento do encerramento da recorrência.
Dados relacionados à confirmação da ativação da recorrência.
Jornada de ativação
Recorrência Solicitada
Solicitação de Recorrência Completa
Id da Solicitação de recorrência
Solicitação de Recorrência Base
Status da Solicitação de Recorrência
Histórico de Status da Solicitação de Recorrência
Payload da Recorrência
Parâmetros de Consulta de Solicitação de Recorrência
DadosBancarios
Dados de autorização de uma recorrência
Solicitação de Recorrência
Solicitação de Recorrência