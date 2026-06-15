Visão geral do produto

A API Extratos disponibiliza extratos de contas de titularidade do próprio contratante, bem como estabelece as disposições para o processo de integração digital que garantirá a conexão aos sistemas do Banco.

Em termos gerais, a API permitirá aos clientes do Banco do Brasil acessar extratos de sua conta corrente, via aplicativo próprio, que se conectará aos sistemas do BB.

Comodidade - Com a solução, é possível conciliar as entradas e saídas do fluxo de caixa da empresa, trazendo transparência, agilidade e segurança.

Suíte completa - Agregando a solução de Extratos às soluções de pagamentos e recebimento, o BB oferece um pacote completo para o gerenciamento de fluxo de caixa da sua empresa.
Público-alvo

Todos os correntistas Pessoa Jurídica do Banco do Brasil são público-alvo da solução provida pela API Extratos, que permitirá ao cliente PJ a consulta dos lançamentos de débitos e créditos, bem como saldos parciais de sua(s) conta(s) corrente(s) do BB. Os extratos estarão disponíveis 24 horas por dia, 7 dias por semana.

Requisitos para utilização da API Extratos:

    Termo de adesão a API assinado;
    Cadastro no Portal Developers;
    Certificado digital encaminhado (mTLS).


    Recursos disponíveis - API Extratos

A API Extratos permite consultar o extrato de uma conta corrente de Pessoa Jurídica de titularidade do cliente.
Consultar o extrato de uma conta corrente
Serviço

    Envia um JSON contendo os dados necessários para solicitar o extrato de uma conta corrente.
    Retorna um JSON contendo o extrato solicitado.
    Caso a conta esteja errada, ou não tenha lançamentos no período solicitado, retorna status HTTP 404 (not found).

Endpoints
Ambiente 	URL
Homologação (sem mTLS) 	https://api.hm.bb.com.br/extratos/v1
Homologação (com mTLS) 	https://api-extratos.hm.bb.com.br/extratos/v1
Produção (com mTLS) 	https://api-extratos.bb.com.br/extratos/v1
Recurso

GET /conta-corrente/agencia/{agencia}/conta/{conta}

Header
Campo 	Valor
Authorization 	Bearer seuToken
Content-Type 	application/json
x-br-com-bb-ipa-mciteste 	Conforme descrito na massa de testes
Obs.: este atributo só deve ser utilizado no ambiente de homologação. 	
Query Params
Nº 	Campo 	Obrigatório 	Exemplo HOMOLOGAÇÃO 	Observações
1 	gw-dev-app-key 	S 	Conforme credenciamento 	Em homologação, use suaAppKeyDeHomologacao; Em produção, use suaAppKeyDeProducao.
2 	dataInicioSolicitacao 		19042023 	Data inicial do período do extrato solicitado. Formato DDMMAAAA, omitir zeros à esquerda. Caso o campo seja preenchido, o campo dataFimSolicitacao será exigido.
3 	dataFimSolicitacao 		23042023 	Data final do período do extrato solicitado. Formato DDMMAAAA, omitir zeros à esquerda. Caso seja preenchido, o campo dataInicioSolicitacao será exigido.
4 	numeroPaginaSolicitacao 		1 	Número da página solicitada. Se não for informado, assume 1.
5 	quantidadeRegistroPaginaSolicitacao 		200 	Quantidade de registros da página solicitada (pagesize). Se não for informado, assume 200. Mínimo: 50. Máximo: 200. O pagesize informado na solicitação da primeira página deverá ser mantido nos pedidos das páginas subsequentes.
Path Variable (obrigatório)
Nº 	Campo 	Exemplo HOMOLOGAÇÃO 	Observações
1 	agencia 	1505 	Número da agência, sem dígito verificador. Omitir zeros à esquerda (Ex.: 0297 >> 297).
2 	conta 	1348 	Número da conta, sem dígito verificador. Omitir zeros à esquerda (Ex.: 001213 >> 1213).
Payload de retorno
Nº 	Campo 	Exemplo para HOMOLOGAÇÃO 	Observações
1 	numeroPaginaAtual 	1 	Número da página de resposta atual.
2 	quantidadeRegistroPaginaAtual 	200 	Quantidade de registros da página de resposta atual.
3 	numeroPaginaAnterior 	0 	Número da página de resposta anterior. Assume valor zero caso a página atual seja a página 1.
4 	numeroPaginaProximo 	0 	Número da próxima página de resposta. Assume valor zero caso a página atual seja a última página de resposta do extrato solicitado.
5 	quantidadeTotalPagina 	200 	Quantidade total de páginas de resposta do extrato solicitado.
6 	quantidadeTotalRegistro 	200 	Quantidade total de registros de lançamentos do extrato solicitado.
7 	listaLancamento 		Lista de registros
7.1 	indicadorTipoLancamento 	1 	Indicador para informar o tipo do lançamento. Domínio:
			1 - lançamento contabilizado
			
			2 - lançamento futuro
			
			3 - lançamento em processamento
			
			S - saldo atual
			
			R - saldo investimento resgate automático
			
			E - lim. extra cartão utilizado
			
			A - saldo aprovisionado do dia
			
			D - saldo disponível
			
			L - limite disponível
			
			C - limite contratado
			
			U - limite utilizado
7.2 	dataLancamento 	19042023 	Data do lançamento no formato DDMMAAAA.
7.3 	dataMovimento 	0 	Data do movimento no formato DDMMAAAA. Informação retornada em casos de lançamentos com data retroativa.
7.4 	codigoAgenciaOrigem 	638 	Código da agência de origem do lançamento.
7.5 	numeroLote 	99015 	Número identificador do sistema de origem do lançamento no BB.
7.6 	numeroDocumento 	5.50638E+14 	Número identificador do lançamento.
7.7 	codigoHistorico 	870 	Código para identificar a categoria/natureza do lançamento no Banco do Brasil.
7.8 	textoDescricaoHistorico 	Transferência 	Texto com a informação descritiva do lançamento.
			
		recebida 	
7.9 	valorLancamento 	1079.00 	Valor monetário do lançamento expresso em Reais (BRL), com duas casas decimais.
7.10 	indicadorSinalLancamento 	"C" 	Indicador para informar o sinal do valor armazenado no campo valorLancamento. Domínio:
			
			C - crédito
			
			D - débito
			
			* - valor bloqueado
7.11 	textoInformacaoComplementar 	Cheque sem 	Texto com informações complementares acerca do lançamento.
			
		fundos - 2ª 	
		apresentação 	
7.12 	numeroCpfCnpjContrapartida 	12345678901 	Número do CPF ou CNPJ da contrapartida do lançamento.
7.13 	indicadorTipoPessoaContrapartida 	"F" 	Indicador para informar o tipo de pessoa da contrapartida do lançamento. Domínio:
			
			F - pessoa física
			
			J - pessoa jurídica
7.14 	codigoBancoContrapartida 	237 	Código de compensação (COMPE) do banco da contrapartida do lançamento.
7.15 	codigoAgenciaContrapartida 	1505 	Código da agência da contrapartida do lançamento.
7.16 	numeroContaContrapartida 	6589 	Número de conta da contrapartida do lançamento.
7.17 	textoDvContaContrapartida 	"X" 	Dígito verificador da conta da contrapartida do lançamento.
Observações

    Limite máximo para a data inicial: 5 anos a partir da data atual.
    Período máximo entre a data inicial e a data final: 31 dias.
    Quando os campos data inicial e data final não forem preenchidos, será retornado o extrato dos últimos 30 dias.
    Se um dos campos (data inicial ou data final) for preenchido, o outro será exigido.
    Acesse aqui a lista de Códigos para identificar a categoria/natureza do lançamento no Banco do Brasil (Body ou Payload de retorno - item 7.7).

    Especificações e testes
Dados fictícios para teste
x-br-com-bb-ipa-mciteste 	Agência 	Conta
26968930 	551 	5087
178961031 	1505 	1348
704950857 	452 	123873
*Para efetuar testes no ambiente de homologação, deve se incluir o campo: x-br-com-bb-ipa-mciteste no header, não devendo este ser utilizado em produção. 		
Instruções para Testes

Para início dos testes, recomendamos que você já tenha lido nossa página Primeiros Passos.

Recomendamos que você mantenha aberta a Especificação OpenAPI da API.
Valores numéricos

Campos numéricos nunca devem iniciar com 0, pois inválida o Json. Ex: o CPF 075.113.750-22, deverá ser informado como 7511375022.
Datas

Datas sempre devem estar no formato DDMMAAAA, omitindo zeros à esquerda. Ex.: 2042023, 13052023.


-----

SANDBOX

ContaCorrente
GET
/conta-corrente/agencia/{agencia}/conta/{conta}
Consultar extrato de conta corrente


