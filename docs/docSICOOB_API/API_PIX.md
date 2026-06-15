API PIX

[ Base URL: https://api.sicoob.com.br/pix/api/v2 ]

A API Pix Sicoob é uma forma fácil e segura dos associados gerenciarem os seus recebimentos Pix. Ela permite criar cobranças e validar a situação do pagamento, bem como verificar os Pix recebidos.

Seguindo os padrões definidos pelo Bacen, esta API utiliza as melhores práticas de segurança e possui autenticação com TLS mútuo, como uma medida adicional de proteção.


Cob

Reúne endpoints destinados a lidar com gerenciamento de cobranças imediatas.
PUT
/cob/{txid}
Criar cobrança imediata.

Endpoint para criar uma cobrança imediata.
Parameters
Name	Description
txid *
string
(path)
	
Request body

Dados para geração da cobrança imediata.
Examples:

{
  "calendario": {
    "expiracao": 3600
  },
  "devedor": {
    "cnpj": "12345678000195",
    "nome": "Empresa de Serviços SA"
  },
  "valor": {
    "original": "37.00",
    "modalidadeAlteracao": 1
  },
  "chave": "7d9f0335-8dcc-4054-9bf9-0dbd61d36906",
  "solicitacaoPagador": "Serviço realizado.",
  "infoAdicionais": [
    {
      "nome": "Campo 1",
      "valor": "Informação Adicional1 do PSP-Recebedor"
    },
    {
      "nome": "Campo 2",
      "valor": "Informação Adicional2 do PSP-Recebedor"
    }
  ]
}

Responses
Code	Description	Links
201	

Cobrança imediata criada
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "expiracao": 3600
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cob"
  },
  "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
  "status": "ATIVA",
  "devedor": {
    "cnpj": "12345678000195",
    "nome": "Empresa de Serviços SA"
  },
  "valor": {
    "original": "37.00",
    "modalidadeAlteracao": 1
  },
  "chave": "7d9f0335-8dcc-4054-9bf9-0dbd61d36906",
  "solicitacaoPagador": "Serviço realizado.",
  "infoAdicionais": [
    {
      "nome": "Campo 1",
      "valor": "Informação Adicional1 do PSP-Recebedor"
    },
    {
      "nome": "Campo 2",
      "valor": "Informação Adicional2 do PSP-Recebedor"
    }
  ]
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobOperacaoInvalida",
  "title": "Cobrança inválida.",
  "status": 400,
  "detail": "A requisição que busca alterar ou criar uma cobrança para pagamento imediato não respeita o schema ou está semanticamente errada.",
  "violacoes": [
    {
      "razao": "O campo cob.valor.original não respeita o schema.",
      "propriedade": "cob.valor.original"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
PATCH
/cob/{txid}
Revisar cobrança imediata.

Endpoint para revisar uma cobrança imediata.
Parameters
Name	Description
txid *
string
(path)
	
Request body

Dados para geração da cobrança.
Examples:

{
  "loc": {
    "id": 7768
  },
  "devedor": {
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "valor": {
    "original": "123.45"
  },
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

Responses
Code	Description	Links
200	

Cobrança imediata revisada. A revisão deve ser incrementada em 1.
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "expiracao": 3600
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 1,
  "loc": {
    "id": 7768,
    "location": "pix.example.com/qr/b1/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cob"
  },
  "location": "pix.example.com/qr/v1/9d36b84fc70b478fb95c12729b90ca25",
  "status": "ATIVA",
  "devedor": {
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "valor": {
    "original": "123.45",
    "modalidadeAlteracao": 0
  },
  "chave": "a1f4102e-a446-4a57-bcce-6fa48899c1d1",
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobOperacaoInvalida",
  "title": "Operação inválida.",
  "status": 400,
  "detail": "A requisição que busca alterar ou criar uma cobrança para pagamento imediato não respeita o schema ou está semanticamente errada."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/cob/{txid}
Consultar cobrança imediata.

Endpoint para consultar uma cobrança através de um determinado txid.
Parameters
Name	Description
revisao
integer($int32)
(query)
	
txid *
string
(path)
	
Responses
Code	Description	Links
200	

Dados da cobrança imediata.
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "expiracao": 3600
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cob"
  },
  "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
  "status": "ATIVA",
  "devedor": {
    "cnpj": "12345678000195",
    "nome": "Empresa de Serviços SA"
  },
  "valor": {
    "original": "37.00",
    "modalidadeAlteracao": 1
  },
  "chave": "7d9f0335-8dcc-4054-9bf9-0dbd61d36906",
  "solicitacaoPagador": "Serviço realizado.",
  "infoAdicionais": [
    {
      "nome": "Campo 1",
      "valor": "Informação Adicional1 do PSP-Recebedor"
    },
    {
      "nome": "Campo 2",
      "valor": "Informação Adicional2 do PSP-Recebedor"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

POST
/cob
Criar cobrança imediata.

Endpoint para criar uma cobrança imediata, neste caso, o txid deve ser definido pelo PSP.
Parameters

No parameters
Request body

Dados para geração da cobrança imediata.
Examples:

{
  "calendario": {
    "expiracao": 3600
  },
  "devedor": {
    "cnpj": "12345678000195",
    "nome": "Empresa de Serviços SA"
  },
  "valor": {
    "original": "37.00",
    "modalidadeAlteracao": 1
  },
  "chave": "7d9f0335-8dcc-4054-9bf9-0dbd61d36906",
  "solicitacaoPagador": "Serviço realizado.",
  "infoAdicionais": [
    {
      "nome": "Campo 1",
      "valor": "Informação Adicional1 do PSP-Recebedor"
    },
    {
      "nome": "Campo 2",
      "valor": "Informação Adicional2 do PSP-Recebedor"
    }
  ]
}

Responses
Code	Description	Links
201	

Cobrança imediata criada
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "expiracao": 3600
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cob"
  },
  "location": "pix.example.com/qr/9d36b84fc70b478fb95c12729b90ca25",
  "status": "ATIVA",
  "devedor": {
    "cnpj": "12345678000195",
    "nome": "Empresa de Serviços SA"
  },
  "valor": {
    "original": "37.00",
    "modalidadeAlteracao": 1
  },
  "chave": "7d9f0335-8dcc-4054-9bf9-0dbd61d36906",
  "solicitacaoPagador": "Serviço realizado.",
  "infoAdicionais": [
    {
      "nome": "Campo 1",
      "valor": "Informação Adicional1 do PSP-Recebedor"
    },
    {
      "nome": "Campo 2",
      "valor": "Informação Adicional2 do PSP-Recebedor"
    }
  ]
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobOperacaoInvalida",
  "title": "Cobrança inválida.",
  "status": 400,
  "detail": "A requisição que busca alterar ou criar uma cobrança para pagamento imediato não respeita o schema ou está semanticamente errada.",
  "violacoes": [
    {
      "razao": "O campo cob.valor.original não respeita o schema.",
      "propriedade": "cob.valor.original"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/cob
Consultar lista de cobranças imediatas.

Endpoint para consultar cobranças imediatas através de parâmetros como início, fim, cpf, cnpj e status.
Parameters
Name	Description
inicio *
string($date-time)
(query)
	
fim *
string($date-time)
(query)
	
cpf
string
(query)
	
cnpj
string
(query)
	
locationPresente
boolean
(query)
	
status
string
(query)
	
paginacao.paginaAtual
integer($int32)
(query)
	

Default value : 0
paginacao.itensPorPagina
integer($int32)
(query)
	

Default value : 100
Responses
Code	Description	Links
200	

Lista de cobranças imediatas.
Media type
Controls Accept header.
Examples

{
  "parametros": {
    "inicio": "2020-04-01T00:00:00Z",
    "fim": "2020-04-02T10:00:00Z",
    "paginacao": {
      "paginaAtual": 0,
      "itensPorPagina": 100,
      "quantidadeDePaginas": 1,
      "quantidadeTotalDeItens": 2
    }
  },
  "cobs": [
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/cobResponse1/value"
    },
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/cobResponse2/value"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}


CobV

Reúne endpoints destinados a lidar com gerenciamento de cobranças com vencimento.
PUT
/cobv/{txid}
Criar cobrança com vencimento.

Endpoint para criar uma cobrança com vencimento.
Parameters
Name	Description
txid *
string
(path)
	
Request body

Dados para geração da cobrança com vencimento.
Examples:

{
  "calendario": {
    "dataDeVencimento": "2020-12-31",
    "validadeAposVencimento": 30
  },
  "loc": {
    "id": 789
  },
  "devedor": {
    "logradouro": "Alameda Souza, Numero 80, Bairro Braz",
    "cidade": "Recife",
    "uf": "PE",
    "cep": "70011750",
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "valor": {
    "original": "123.45",
    "multa": {
      "modalidade": "2",
      "valorPerc": "15.00"
    },
    "juros": {
      "modalidade": "2",
      "valorPerc": "2.00"
    },
    "desconto": {
      "modalidade": "1",
      "descontoDataFixa": [
        {
          "data": "2020-11-30",
          "valorPerc": "30.00"
        }
      ]
    }
  },
  "chave": "5f84a4c5-c5cb-4599-9f13-7eb4d419dacc",
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

Responses
Code	Description	Links
201	

Cobrança com vencimento criada
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "dataDeVencimento": "2020-12-31",
    "validadeAposVencimento": 30
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/c2/cobv/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cobv"
  },
  "status": "ATIVA",
  "devedor": {
    "logradouro": "Alameda Souza, Numero 80, Bairro Braz",
    "cidade": "Recife",
    "uf": "PE",
    "cep": "70011750",
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "recebedor": {
    "logradouro": "Rua 15 Numero 1200, Bairro São Luiz",
    "cidade": "São Paulo",
    "uf": "SP",
    "cep": "70800100",
    "cnpj": "56989000019533",
    "nome": "Empresa de Logística SA"
  },
  "valor": {
    "original": "123.45"
  },
  "chave": "5f84a4c5-c5cb-4599-9f13-7eb4d419dacc",
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobVOperacaoInvalida",
  "title": "Cobrança inválida.",
  "status": 400,
  "detail": "A requisição que busca alterar ou criar uma cobrança com vencimento não respeita o schema ou está semanticamente errada.",
  "violacoes": [
    {
      "razao": "O objeto cobv.devedor não respeita o schema.",
      "propriedade": "cobv.devedor"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
PATCH
/cobv/{txid}
Revisar cobrança com vencimento.

Endpoint para revisar uma cobrança com vencimento.
Parameters
Name	Description
txid *
string
(path)
	
Request body

Dados para geração da cobrança.
Examples:

{
  "loc": {
    "id": 7768
  },
  "devedor": {
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "valor": {
    "original": "123.45"
  },
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

Responses
Code	Description	Links
200	

Cobrança com vencimento revisada. A revisão deve ser incrementada em 1.
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "dataDeVencimento": "2020-12-31",
    "validadeAposVencimento": 30
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/c2/cobv/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cobv"
  },
  "status": "ATIVA",
  "devedor": {
    "logradouro": "Alameda Souza, Numero 80, Bairro Braz",
    "cidade": "Recife",
    "uf": "PE",
    "cep": "70011750",
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "recebedor": {
    "logradouro": "Rua 15 Numero 1200, Bairro São Luiz",
    "cidade": "São Paulo",
    "uf": "SP",
    "cep": "70800100",
    "cnpj": "56989000019533",
    "nome": "Empresa de Logística SA"
  },
  "valor": {
    "original": "123.45"
  },
  "chave": "5f84a4c5-c5cb-4599-9f13-7eb4d419dacc",
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobVOperacaoInvalida",
  "title": "Operação inválida.",
  "status": 400,
  "detail": "Cobrança não encontra-se mais com o status ATIVA, somente cobranças ativas podem ser revisadas."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/cobv/{txid}
Consultar cobrança com vencimento.

Endpoint para consultar uma cobrança com vencimento através de um determinado txid.
Parameters
Name	Description
revisao
integer($int32)
(query)
	
txid *
string
(path)
	
Responses
Code	Description	Links
200	

Dados da cobrança com vencimento.
Media type
Controls Accept header.
Examples

{
  "calendario": {
    "criacao": "2020-09-09T20:15:00.358Z",
    "dataDeVencimento": "2020-12-31",
    "validadeAposVencimento": 30
  },
  "txid": "7978c0c97ea847e78e8849634473c1f1",
  "revisao": 0,
  "loc": {
    "id": 789,
    "location": "pix.example.com/qr/c2/cobv/9d36b84fc70b478fb95c12729b90ca25",
    "tipoCob": "cobv"
  },
  "status": "ATIVA",
  "devedor": {
    "logradouro": "Alameda Souza, Numero 80, Bairro Braz",
    "cidade": "Recife",
    "uf": "PE",
    "cep": "70011750",
    "cpf": "12345678909",
    "nome": "Francisco da Silva"
  },
  "recebedor": {
    "logradouro": "Rua 15 Numero 1200, Bairro São Luiz",
    "cidade": "São Paulo",
    "uf": "SP",
    "cep": "70800100",
    "cnpj": "56989000019533",
    "nome": "Empresa de Logística SA"
  },
  "valor": {
    "original": "123.45"
  },
  "chave": "5f84a4c5-c5cb-4599-9f13-7eb4d419dacc",
  "solicitacaoPagador": "Cobrança dos serviços prestados."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}


Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

LoteCobV

Reúne endpoints destinados a lidar com gerenciamento de cobranças com vencimento em lote.
PUT
/lotecobv/{id}
Criar/Alterar lote de cobranças com vencimento.

Endpoint utilizado para criar ou alterar um lote de cobranças com vencimento.

Para o caso de uso de alteração de cobranças, o array a ser atribuído na requisicão deve ser composto pelas exatas requisições de criação de cobranças que constaram no array atribuído na requisição originária.

Não se pode utilizar este endpoint para alterar um lote de cobranças com vencimento agregando ou removendo cobranças já existentes dentro do conjunto de cobranças criadas na requisição originária do lote.

Em outras palavras, se originalmente criou-se um lote, por exemplo, com as cobranças [a, b e c], não se pode alterar esse conjunto de cobranças original que o lote representa para [a, b, c, d], ou para [a, b]. Por outro lado, pode-se alterar, em lote as cobranças [a, b, c], conforme originalmente constam na requisição originária do lote.

Uma solicitação de criação de cobrança com status "EM_PROCESSAMENTO" ou "NEGADA" está associada a uma cobrança não existe de fato, portanto não será listada em GET /cobv ou GET /cobv/{txid}.

Uma cobrança, uma vez criada via PUT /cobv/{txid}, não pode ser associada a um lote posteriormente.

Uma cobrança, uma vez criada via PUT /lotecobv/{id}, não pode ser associada a um novo lote posteriormente.
Parameters
Name	Description
id *
string
(path)
	
Request body

Dados para geração de lote de cobranças com vencimento.
Examples:

{
  "descricao": "Cobranças dos alunos do turno vespertino",
  "cobsv": [
    {
      "calendario": {
        "dataDeVencimento": "2020-12-31",
        "validadeAposVencimento": 30
      },
      "txid": "fb2761260e554ad593c7226beb5cb650",
      "loc": {
        "id": 789
      },
      "devedor": {
        "logradouro": "Alameda Souza, Numero 80, Bairro Braz",
        "cidade": "Recife",
        "uf": "PE",
        "cep": "70011750",
        "cpf": "08577095428",
        "nome": "João Souza"
      },
      "valor": {
        "original": "100.00"
      },
      "chave": "7c084cd4-54af-4172-a516-a7d1a12b75cc",
      "solicitacaoPagador": "Informar matrícula"
    },
    {
      "calendario": {
        "dataDeVencimento": "2020-12-31",
        "validadeAposVencimento": 30
      },
      "txid": "7978c0c97ea847e78e8849634473c1f1",
      "loc": {
        "id": 57221
      },
      "devedor": {
        "logradouro": "Rua 15, Numero 1, Bairro Campo Grande",
        "cidade": "Recife",
        "uf": "PE",
        "cep": "70055751",
        "cpf": "15311295449",
        "nome": "Manoel Silva"
      },
      "valor": {
        "original": "100.00"
      },
      "chave": "7c084cd4-54af-4172-a516-a7d1a12b75cc",
      "solicitacaoPagador": "Informar matrícula"
    }
  ]
}

Responses
Code	Description	Links
202	

Lote de cobranças com vencimento solicitado para criação.
	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/LoteCobVOperacaoInvalida",
  "title": "Lote de cobranças inválido.",
  "status": 400,
  "detail": "A requisição que busca alterar ou criar um lote de cobranças com vencimento não respeita o schema ou está semanticamente errada.",
  "violacoes": [
    {
      "razao": "O objeto loteCobV.cobsV não respeita o schema.",
      "propriedade": "loteCobV.cobsV"
    },
    {
      "razao": "O campo loteCobV.descricao não respeita o schema.",
      "propriedade": "loteCobV.descricao"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
PATCH
/lotecobv/{id}
Utilizado para revisar cobranças específicas dentro de um lote de cobranças com vencimento.

Endpoint utilizado para revisar cobranças específicas dentro de um lote de cobranças com vencimento.

A diferença deste endpoint para o endpoint PUT correlato é que este endpoint admite um array cobsv com menos solicitações de criação ou alteração de cobranças do que o array atribuído na requisição originária do lote.

Não se pode, entretanto, utilizar esse endpoint para agregar ou remover solicitações de alteração ou criação de cobranças conforme constam na requisição originária do lote.
Parameters
Name	Description
id *
string
(path)
	
Request body

Dados para geração de lote de cobranças com vencimento.
Examples:

{
  "cobsv": [
    {
      "calendario": {
        "dataDeVencimento": "2020-01-10"
      },
      "txid": "fb2761260e554ad593c7226beb5cb650",
      "valor": {
        "original": "110.00"
      }
    },
    {
      "calendario": {
        "dataDeVencimento": "2020-01-10"
      },
      "txid": "7978c0c97ea847e78e8849634473c1f1",
      "valor": {
        "original": "110.00"
      }
    }
  ]
}

Responses
Code	Description	Links
202	

Solicitação de revisão do Lote de cobranças encaminhada para processamento.
	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/CobVOperacaoInvalida",
  "title": "Operação inválida.",
  "status": 400,
  "detail": "Cobrança não encontra-se mais com o status ATIVA, somente cobranças ativas podem ser revisadas."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/lotecobv/{id}
Consultar um lote específico de cobranças com vencimento.

Endpoint para consultar um lote de cobranças com vencimento.
Parameters
Name	Description
id *
string
(path)
	
Responses
Code	Description	Links
200	

Lote de cobranças com vencimento.
Media type
Controls Accept header.
Examples

{
  "descricao": "Cobranças dos alunos do turno vespertino",
  "criacao": "2020-11-01T20:15:00.358Z",
  "cobsv": [
    {
      "criacao": "2020-11-01T20:15:00.358Z",
      "txid": "fb2761260e554ad593c7226beb5cb650",
      "status": "CRIADA"
    },
    {
      "txid": "7978c0c97ea847e78e8849634473c1f1",
      "status": "NEGADA",
      "problema": {
        "type": "https://pix.bcb.gov.br/api/v2/error/CobVOperacaoInvalida",
        "title": "Cobrança inválida.",
        "status": 400,
        "detail": "A requisição que busca alterar ou criar uma cobrança com vencimento não respeita o schema ou está semanticamente errada.",
        "violacoes": [
          {
            "razao": "O objeto cobv.devedor não respeita o schema.",
            "propriedade": "cobv.devedor"
          }
        ]
      }
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/lotecobv
Consultar lotes de cobranças com vencimento.

Endpoint para consultar lista de lotes de cobranças com vencimento.
Parameters
Name	Description
inicio *
string($date-time)
(query)
	
fim *
string($date-time)
(query)
	
paginacao.paginaAtual
integer($int32)
(query)
	

Default value : 0
paginacao.itensPorPagina
integer($int32)
(query)
	

Default value : 100
Responses
Code	Description	Links
200	

Lotes de cobranças com vencimento.
Media type
Controls Accept header.
Examples

{
  "parametros": {
    "inicio": "2020-01-01T00:00:00Z",
    "fim": "2020-12-01T23:59:59Z",
    "paginacao": {
      "paginaAtual": 0,
      "itensPorPagina": 100,
      "quantidadeDePaginas": 1,
      "quantidadeTotalDeItens": 2
    }
  },
  "lotes": [
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/loteCobVResponse1/value"
    },
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/loteCobVResponse2/value"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

Pix

reúne endpoints destinados a lidar com gerenciamento de Pix recebidos.
GET
/pix/{e2eid}
Consultar Pix.

Endpoint para consultar um Pix através de um e2eid.
Parameters
Name	Description
e2eid *
string
(path)
	
Responses
Code	Description	Links
200	

Dados do Pix efetuado.
Media type
Controls Accept header.
Examples

{
  "endToEndId": "E12345678202009091221abcdef12345",
  "txid": "cd1fe328c875481285a6f233ae41b662",
  "valor": "100.00",
  "horario": "2020-09-10T13:03:33.902Z",
  "infoPagador": "Reforma da casa",
  "devolucoes": [
    {
      "id": "000AAA111",
      "rtrId": "D12345678202009091000abcde123456",
      "valor": "11.00",
      "horario": {
        "solicitacao": "2020-09-10T13:03:33.902Z"
      },
      "status": "EM_PROCESSAMENTO"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/pix
Consultar Pix recebidos.

Endpoint para consultar Pix recebidos
Parameters
Name	Description
inicio *
string($date-time)
(query)
	
fim *
string($date-time)
(query)
	
txid
string
(query)
	
txIdPresente
boolean
(query)
	
devolucaoPresente
boolean
(query)
	
cpf
string
(query)
	
cnpj
string
(query)
	
paginacao.paginaAtual
integer($int32)
(query)
	

Default value : 0
paginacao.itensPorPagina
integer($int32)
(query)
	

Default value : 100
Responses
Code	Description	Links
200	

lista dos Pix recebidos de acordo com o critério de busca.
Media type
Controls Accept header.
Examples

{
  "parametros": {
    "inicio": "2020-04-01T00:00:00Z",
    "fim": "2020-04-01T23:59:59Z",
    "paginacao": {
      "paginaAtual": 0,
      "itensPorPagina": 100,
      "quantidadeDePaginas": 1,
      "quantidadeTotalDeItens": 2
    }
  },
  "pix": [
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/pixResponse1/value"
    },
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/pixResponse2/value"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
PUT
/pix/{e2eid}/devolucao/{id}
Solicitar devolução.

Endpoint para solicitar uma devolução através de um e2eid do Pix e do ID da devolução. O motivo que será atribuído à PACS.004 será "MD06" ou "SL02" de acordo com a aba RTReason da PACS.004 que consta no Catálogo de Mensagens do Pix a depender da natureza da devolução (Vide a descrição deste campo).
Parameters
Name	Description
e2eid *
string
(path)
	
id *
string
(path)
	
Request body

Dados para pedido de devolução.
Examples:

{
  "valor": "7.89"
}

Responses
Code	Description	Links
201	

Dados da devolução.
Media type
Controls Accept header.
Examples

{
  "id": "123456",
  "rtrId": "D12345678202009091000abcde123456",
  "valor": "7.89",
  "horario": {
    "solicitacao": "2020-09-11T15:25:59.411Z"
  },
  "status": "EM_PROCESSAMENTO"
}

	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/PixDevolucaoInvalida",
  "title": "Devolução inválida.",
  "status": 400,
  "detail": "A presente requisição de devolução não respeita o schema ou não faz sentido semanticamente."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/pix/{e2eid}/devolucao/{id}
Consultar devolução.

Endpoint para consultar uma devolução através de um End To End ID do Pix e do ID da devolução
Parameters
Name	Description
e2eid *
string
(path)
	
id *
string
(path)
	
Responses
Code	Description	Links
200	

Dados da devolução.
Media type
Controls Accept header.
Examples

{
  "id": "123456",
  "rtrId": "D12345678202009091000abcde123456",
  "valor": "7.89",
  "horario": {
    "solicitacao": "2020-09-11T15:25:59.411Z"
  },
  "status": "EM_PROCESSAMENTO"
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

Webhook

Reúne endpoints para gerenciamento de notificações por parte do PSP recebedor ao usuário recebedor.
PUT
/webhook/{chave}
Configurar o Webhook Pix.

Endpoint para configuração do serviço de notificações acerca de Pix recebidos. Somente Pix associados a um txid serão notificados.
Parameters
Callbacks
Name	Description
chave *
string
(path)
	
Request body
Examples:

{
  "webhookUrl": "https://pix.example.com/api/webhook/"
}

Responses
Code	Description	Links
200	

Webhook para notificações acerca de Pix recebidos associados a um txid.
	No links
400	

Requisição com formato inválido.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/WebhookOperacaoInvalida",
  "title": "Webhook inválido.",
  "status": 400,
  "detail": "A presente requisição busca criar um webhook sem respeitar o schema ou, ainda, com sentido semanticamente inválido."
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/webhook/{chave}
Exibir informações acerca do Webhook Pix.

Endpoint para recuperação de informações sobre o Webhook Pix.
Parameters
Name	Description
chave *
string
(path)
	
Responses
Code	Description	Links
200	

Dados do webhook.
Media type
Controls Accept header.
Examples

{
  "webhookUrl": "https://pix.example.com/api/webhook/",
  "chave": "40a0932d-1918-4eee-845d-35a2da1690dc",
  "criacao": "2020-11-11T10:15:00.358Z"
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
DELETE
/webhook/{chave}
Cancelar o webhook Pix.

Endpoint para cancelamento do webhook. Não é a única forma pela qual um webhook pode ser removido.

O PSP recebedor está livre para remover unilateralmente um webhook que esteja associado a uma chave que não pertence mais a este usuário recebedor.
Parameters
Name	Description
chave *
string
(path)
	
Responses
Code	Description	Links
204	

Webhook para notificações Pix foi cancelado.
	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
404	

Recurso solicitado não foi encontrado.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/NaoEncontrado",
  "title": "Não Encontrado",
  "status": 404,
  "detail": "Entidade não encontrada."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}

	No links
GET
/webhook
Consultar webhooks cadastrados.

Endpoint para consultar Webhooks cadastrados
Parameters
Name	Description
inicio
string($date-time)
(query)
	
fim
string($date-time)
(query)
	
paginacao.paginaAtual
integer($int32)
(query)
	

Default value : 0
paginacao.itensPorPagina
integer($int32)
(query)
	

Default value : 100
Responses
Code	Description	Links
200	

lista dos locations cadastrados de acordo com o critério de busca.
Media type
Controls Accept header.
Examples

{
  "parametros": {
    "inicio": "2020-04-01T00:00:00Z",
    "fim": "2020-04-01T23:59:59Z",
    "paginacao": {
      "paginaAtual": 0,
      "itensPorPagina": 100,
      "quantidadeDePaginas": 1,
      "quantidadeTotalDeItens": 1
    }
  },
  "webhooks": [
    {
      "$ref": "https://api.sicoob.com.br/portal-developers/v2/swaggers/api-pix#/components/examples/webhookResponse1/value"
    }
  ]
}

	No links
403	

Requisição de participante autenticado que viola alguma regra de autorização.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/AcessoNegado",
  "title": "Acesso Negado",
  "status": 403,
  "detail": "Requisição de participante autenticado que viola alguma regra de autorização."
}

	No links
503	

Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento.
Media type
Examples

{
  "type": "https://pix.bcb.gov.br/api/v2/error/ServicoIndisponivel",
  "title": "Serviço Indisponível",
  "status": 503,
  "detail": "Serviço não está disponível no momento. Serviço solicitado pode estar em manutenção ou fora da janela de funcionamento."
}