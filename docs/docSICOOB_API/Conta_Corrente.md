Conta Corrente

[ Base URL: https://api.sicoob.com.br/conta-corrente/v4 ]

# Conta Corrente API A API de Contas Correntes permite o acesso a dados de conta corrente como Saldo e Extrato.
Extrato
GET
/extrato/{mes}/{ano}
Recupera o extrato de todas as transacoes ocorridas em uma conta corrente no devido mes, ano e dia agrupado de acordo com o tipo.

Extrato bancario
Parameters
Name	Description
client_id *
string
(header)
	
mes *
integer($int32)
(path)
	

Mes de referencia para o extrato.
ano *
integer($int32)
(path)
	

Ano de referencia para o extrato.
diaInicial
integer($int32)
(query)
	

Dia inicial para o extrato.
diaFinal
integer($int32)
(query)
	

Dia final para o extrato.
agruparCNAB
boolean
(query)
	

Agrupar movimento proveniente do CNAB
numeroContaCorrente *
integer($int64)
(query)
	

Numero da conta corrente.
Responses
Response content type
Code	Description
200	

Consulta realizada com sucesso

{
  "saldoAtual": "string",
  "saldoBloqueado": "string",
  "saldoLimite": "string",
  "saldoAnterior": "string",
  "saldoBloqueioJudicial": "string",
  "saldoBloqueioJudicialAnterior": "string",
  "transacoes": [
    {
      "transactionId": "string",
      "tipo": "string",
      "valor": "string",
      "data": "string",
      "dataLote": "string",
      "descricao": "string",
      "numeroDocumento": "string",
      "cpfCnpj": "string",
      "descInfComplementar": "string"
    }
  ]
}

400	

Ocorreu um erro negocial

{
  "mensagem": "string",
  "codigo": "string"
}

500	

Erro interno de servidor

{
  "mensagem": "string",
  "codigo": "string"
}

Saldo
GET
/saldo
O recurso de Saldo retorna o valor disponivel atual, o limite de credito (cheque especial) e o saldo bloqueado de uma conta corrente.

Saldo bancario
Parameters
Name	Description
client_id *
string
(header)
	
numeroContaCorrente
integer($int64)
(query)
	

Numero da conta corrente (pessoa juridica).
Responses
Response content type
Code	Description
200	

Consulta realizada com sucesso

{
  "saldo": 0,
  "saldoLimite": 0,
  "saldoBloqueado": 0
}

400	

Ocorreu um erro negocial

{
  "mensagem": "string",
  "codigo": "string"
}

500	

Erro interno de servidor

{
  "mensagem": "string",
  "codigo": "string"
}



-----


Models
ExtratoSpuOpenBankingRestDTO{
description:	

Extrato e saldo de todas as transacoes ocorridas em uma conta corrente no devido mes, ano e dia agrupado de acordo com o tipo.
saldoAtual	string

Valor de saldo atual disponivel em conta.
saldoBloqueado	string

Valor bloqueado em conta.
saldoLimite	string

Valor do limite disponivel para utilização.
saldoAnterior	string

Valor do saldo anterior será apresentado conforme a informação do campo Mês e Ano.
saldoBloqueioJudicial	string

Valor do saldo bloqueado judicialmente conforme a informação do campo Mês e Ano.
saldoBloqueioJudicialAnterior	string

Valor do saldo bloqueado judicialmente anterior conforme a informação do campo Mês e Ano.
transacoes	[

Lista de transações realizadas referente ao período informado.
LancamentoSpuOpenBankingRestDTO{
description:	

Transacoes ocorridas em uma conta corrente no devido mes, ano e dia agrupado de acordo com o tipo.
transactionId	string

Identificador único de transação.
tipo	string

Informação do tipo de transação (Crédito ou Débito).
valor	string

Valor referente a transação realizada.
data	string

Data e hora que foi realizado a transação.
dataLote	string

Data de lançamento da transação.
descricao	string

Descrição da forma de transação utilizada.
numeroDocumento	string

Número identificador da transação.
cpfCnpj	string

Identificador (CPF ou CNPJ) da pessoa ou estabelecimento da transação.
descInfComplementar	string

Descrição complementar será apresentada conforme lançamento da transação. Para transação PIX a informação será apresentada conforme descrição informada pelo cooperado.
}]
}
LancamentoSpuOpenBankingRestDTO{
description:	

Transacoes ocorridas em uma conta corrente no devido mes, ano e dia agrupado de acordo com o tipo.
transactionId	string

Identificador único de transação.
tipo	string

Informação do tipo de transação (Crédito ou Débito).
valor	string

Valor referente a transação realizada.
data	string

Data e hora que foi realizado a transação.
dataLote	string

Data de lançamento da transação.
descricao	string

Descrição da forma de transação utilizada.
numeroDocumento	string

Número identificador da transação.
cpfCnpj	string

Identificador (CPF ou CNPJ) da pessoa ou estabelecimento da transação.
descInfComplementar	string

Descrição complementar será apresentada conforme lançamento da transação. Para transação PIX a informação será apresentada conforme descrição informada pelo cooperado.
}
Saldo{
saldo	number
saldoLimite	number
saldoBloqueado	number
}
SicoobMensagem{
mensagem	string
codigo	string
}
SicoobMensagemOpenbanking{
mensagem	string
codigo	string
dataHoraOcorrencia	string
severity	integer($int32)
}
SicoobResposta{
mensagens	[SicoobMensagem{
mensagem	string
codigo	string
}]
resultado	{
}
erro	SicoobMensagem{
mensagem	string
codigo	string
}
}
TransferenciaEntreContaDTO{
amount	number

Quantidade a ser transferida
date	string($date-time)

Data da Transferência
debtorAccount	{
issuer	string

Numero da Cooperativa de Debito
number	string

Numero da Conta Corrente de Debito
accountType	integer

Tipo de Conta de Debito
personType	integer

Tipo de Pessoa de Debito
}
creditorAccount	{
issuer	string

Numero da Cooperativa de Crédito
number	string

Numero da Conta Corrente de Crédito
accountType	integer

Tipo de Conta de Crédito
personType	integer

Tipo de Pessoa de Crédito
}
}
