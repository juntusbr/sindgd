# Integração SindG -> Sistema de Certificados

## Status
Futuro planejado. A estratégia atual é não alterar o sistema de certificados. O SindG deve assumir os ajustes de compatibilidade e oferecer uma superfície de consumo estável para o sistema externo.

## Contexto
O sistema de certificados é uma aplicação separada, com portal próprio, workflow de requerimentos, geração de PDF, QR Code e verificação pública. Ele usa cadastros de empresas e escritórios importados do legado para liberar requerimentos e emitir certificados.

O SindG é a nova fonte operacional de cadastro, arrecadação, boletos, adimplência e elegibilidade REPIS. Portanto, a integração correta é o sistema de certificados consumir dados do SindG, e não o SindG tentar emitir certificados.

## Decisão
- O SindG não emitirá certificados.
- O sistema de certificados não será alterado nesta etapa.
- O SindG é a fonte de cadastro, cobrança, adimplência e elegibilidade.
- O sistema de certificados é responsável por login externo, requerimentos, emissão, PDF, QR Code e verificação pública do certificado.
- O SindG preserva códigos externos para compatibilidade:
  - `companies.external_code` representa o `CODIGO`/`codigoCliente` legado do contribuinte.
  - `accountants.external_code` representa o `codigo` legado do escritório.
- Novos contribuintes e escritórios criados diretamente no SindG recebem o próximo código externo numérico disponível do tenant.
- O caminho curto é CSV compatível.
- O caminho maduro é API consultiva do SindG, versionada e auditada.

## Contratos de curto prazo: CSV

Na UI de Importação CSV, estes contratos aparecem como:
- `Contribuintes - certificados` (`type=contribuintes_certificados`);
- `Escritórios - certificados` (`type=escritorios_certificados`).

Eles são aliases explícitos dos layouts legados, criados para não exigir que o operador saiba que o sistema de certificados consome o mesmo formato histórico.

Compatibilidade técnica confirmada em 17/06/2026:

- esses aliases exportam CSV com vírgula;
- esses aliases não incluem BOM UTF-8;
- a leitura com `fgetcsv(..., ",")`, igual ao importador atual do sistema de certificados, reconhece 19 colunas para contribuintes e 15 para escritórios.

### Contribuintes
Layout compatível com exportação legada:

`ATIVO`, `CODIGO`, `NOME`, `CGC`, `TELEFONE`, `CIDADE_NOME`, `ENDERECO`, `NUMERO`, `COMPLEMENTO`, `BAIRRO`, `CEP`, `UF`, `EMAIL1`, `EMAIL2`, `EMAIL3`, `ESCRITORIO`, `ESCRIT_NOME`, `TPEMPRESA`, `TPEMPRESA_DESCRICAO`.

Observações:
- `CODIGO` deve vir de `companies.external_code`.
- `CGC` deve respeitar o documento cadastrado, com suporte a CNPJ atual e preparação para CNPJ alfanumérico no SindG.
- `ESCRITORIO` deve vir de `accountants.external_code`.
- `EMAIL1` é o e-mail operacional do contribuinte/empresa para cadastro direto no sistema de certificados.
- `EMAIL2` e `EMAIL3` permanecem no layout por compatibilidade histórica, mas o importador atual de empresas do sistema de certificados não usa esses campos como identificadores de acesso.

### Escritórios
Layout compatível com certificados:

`codigo`, `nome`, `fantasia`, `email`, `email2`, `email3`, `endereco`, `bairro`, `cep`, `cidade`, `cidade_nome`, `uf`, `fone`, `fax`, `responsavel`.

Observações:
- `codigo` deve vir de `accountants.external_code`.
- `email`, `email2` e `email3` representam contatos técnicos/operacionais do escritório.
- No sistema de certificados, esses três e-mails funcionam como identificadores de contadores autorizados a se cadastrar e acessar as empresas vinculadas ao escritório.
- Essa separação é intencional: a empresa/contribuinte possui um e-mail principal, enquanto o escritório pode ter até três responsáveis operacionais.
- O SindG trata escritórios como entidades operacionais, não usuários.

## Separação de Responsabilidades REPIS

REPIS fica dividido em duas camadas:

- **SindG:** calcula e audita elegibilidade. Usa contribuintes, porte, cidade/base, CNAE, tipos obrigatórios para certificado, boletos pagos/pendentes e bloqueios manuais para responder se o contribuinte está apto ou inapto.
- **Sistema de certificados:** recebe ou consulta a decisão, executa o fluxo documental, gera o certificado, mantém protocolo próprio, PDF, QR Code e verificação pública.

No curto prazo, a ponte é CSV cadastral. No médio prazo, o sistema de certificados deve consultar a API do SindG para validar se um contribuinte está adimplente no exercício antes de liberar ou emitir certificado.

## Caminho maduro: API SindG consumida pelo certificado

Quando a integração evoluir, o sistema de certificados deve poder consultar o SindG por API, sem acesso direto ao banco.

Endpoints candidatos:
- `GET /api/integrations/certificates/contribuintes/updated-since?since=...`
- `GET /api/integrations/certificates/escritorios/updated-since?since=...`
- `GET /api/integrations/certificates/contribuintes/{external_code}`
- `GET /api/integrations/certificates/repis/eligibility?external_code=...&year=...`
- `GET /api/integrations/certificates/repis/eligibility?document=...&year=...`
- `GET /api/integrations/certificates/changes?since=...`

Princípios:
- leitura apenas;
- autenticação por token técnico escopado ao tenant;
- paginação obrigatória;
- `updated_since` para sincronização incremental;
- auditoria de consultas;
- sem expor segredos, boletos completos ou dados bancários;
- resposta com dados mínimos necessários para o certificado.

## Dados mínimos para a API futura
- contribuinte: código externo, razão social, documento, status, contatos, endereço, cidade/UF, escritório vinculado, regime/porte/CNAE quando aplicável;
- escritório: código externo, nome/fantasia, contatos e status;
- REPIS/adimplência: apto/inapto, exercício, tipos obrigatórios pagos/pendentes, boletos em aberto resumidos e hash de autorização quando existir;
- alterações: entidade, código externo, tipo de mudança e data de atualização.

## Fora de escopo
- emitir certificado dentro do SindG;
- alterar templates, QR Code ou PDF do sistema de certificados;
- acessar banco de produção do sistema de certificados diretamente;
- criar usuário do SindG para contribuinte ou escritório;
- prometer sincronização em tempo real antes de existir API e contrato de autenticação.

## Critérios de aceite futuro
- CSV exportado pelo SindG importa no sistema de certificados sem perda dos campos críticos.
- API SindG possui documentação OpenAPI, autenticação e rate limit.
- Sistema de certificados consegue consultar contribuintes alterados desde uma data.
- Elegibilidade REPIS retornada pelo SindG bate com boletos pagos/pendentes do tenant.
- Todas as consultas externas ficam auditadas por tenant, origem e volume.
