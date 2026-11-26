# Sicoob: Segurança, Certificado Digital e Parceria

## Objetivo
Registrar a decisão técnica/comercial sobre autenticação Sicoob no SindG após alinhamento com documentação de padrões de segurança Sicoob e conversa operacional com TI Sicoob 4493.

## Decisão
O caminho atual do SindG para Sicoob permanece sendo o modelo por cooperado:

- aplicação criada no Portal Developers Sicoob;
- Client ID vinculado ao cooperado;
- certificado digital A1 ICP-Brasil do sindicato/cooperado quando exigido pelo fluxo `client_credentials`;
- credenciais e certificado armazenados por tenant/conta no SindG, sempre criptografados ou fora do webroot.

## Base Técnica
A documentação de segurança Sicoob consolidada em `docs/docSICOOB_API/docPortal.md` informa que:

- as APIs usam OAuth 2.0 `client_credentials`;
- as permissões são concedidas por Client ID e certificado digital;
- algumas APIs usam mTLS;
- APIs com `client_credentials` usam certificados digitais para proteção, autenticação e integridade;
- certificados devem ser ICP-Brasil, tipo A1, e-CNPJ ou e-CPF emitido para o cooperado.
- o certificado deve ser utilizado corretamente em todas as requisições, incluindo a geração do token de autenticação e o consumo das APIs protegidas.

## Impacto Técnico Implementado
O provider Sicoob deve anexar certificado/chave privada quando configurados:

- na geração de token OAuth2;
- nas chamadas de Cobrança Bancária;
- nas chamadas de Conta Corrente/Extrato.

Sem certificado válido no modelo por cooperado, o Sicoob pode retornar erros como `400 Client certificate is missing`, `401 Unauthorized`, `403 Forbidden` ou erro de mismatch entre certificado da requisição e certificado registrado no Portal Developers.

As coleções Postman oficiais anexadas em `docs/docSICOOB_API/` também confirmaram os escopos operacionais usados como padrão:

- Cobrança Bancária V3: `boletos_inclusao boletos_consulta boletos_alteracao`;
- Conta Corrente/Extrato: SindG usa `cco_consulta` por padrão, mantendo `statement_oauth_scope` configurável se a cooperativa liberar outro escopo;
- Pix API V2: escopos próprios ficam para roadmap de Pix completo.

## Modelo Alternativo
Segundo orientação operacional do TI Sicoob 4493, o SindG/SHZ não precisa ser parceiro Sicoob para operar pelo modelo do cooperado. Porém, com parceria/homologação Sicoob, o certificado digital do cliente pode não ser necessário.

Esse modelo entra como roadmap estratégico porque reduz:

- renovação anual de certificado por sindicato;
- suporte operacional de troca de A1;
- fricção de onboarding para novos tenants.

## Fora do Escopo Atual
- Firmar parceria Sicoob em nome da SHZ.
- Migrar tenants existentes para modelo parceiro.
- Remover suporte a certificado A1 do provider Sicoob.

## Implementação no SindG
A partir da migration 078, o SHZ Master pode cadastrar certificado de parceria por provider em **Integrações Bancárias — Providers**:

- `certificate_mode = tenant`: modo padrão; cada sindicato configura seu próprio certificado quando o banco exigir mTLS.
- `certificate_mode = partner_with_tenant_fallback`: usa primeiro o certificado global de parceria SHZ; se não houver arquivo válido, o certificado cadastrado no tenant continua como fallback.
- `partner_certificate_path`, `partner_certificate_password_enc`, `partner_certificate_expires_at` e metadados de upload ficam em `provider_settings`.

Os providers de Cobrança/Extrato dos bancos suportados aplicam essa resolução antes de montar o cliente HTTP:

- Sicoob Cobrança e Sicoob Extrato: certificado usado no token OAuth2 e nas APIs protegidas quando exigido.
- Banco do Brasil Cobrança e Banco do Brasil Extrato: certificado de parceria pode substituir o certificado do tenant nos fluxos mTLS, mantendo fallback do tenant.
- Caixa SIGCB: certificado de parceria pode substituir o certificado do tenant apenas se o convênio Caixa exigir certificado de cliente/mTLS; caso contrário, o SIGCB segue com SOAP/XML e `<AUTENTICACAO>` por requisição.

Isso não remove a necessidade de Client ID, escopos, conta, convênio e produtos liberados por tenant. A liberação formal continua sendo banco a banco.

## Impacto no Produto
- UI explica que Sicoob pode operar por certificado do cooperado ou por modelo de parceiro homologado gerenciado pela SHZ.
- Produção/homologação formal de cada tenant ainda depende de liberação da cooperativa, produtos contratados e credenciais reais.
- O certificado Sicoob deve continuar sendo suportado e monitorado por expiração.
- Suporte deve orientar o cooperado a vincular somente a chave pública no Portal Developers e nunca compartilhar a chave privada com terceiros não confiáveis.
