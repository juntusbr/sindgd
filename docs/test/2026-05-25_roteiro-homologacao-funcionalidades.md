# Roteiro de Testes e Homologação de Funcionalidades — SindG

Documento oficial para condução de QA manual, auditoria funcional e homologação assistida do SindG em ambiente de teste.

## 1. Objetivo

Validar os principais fluxos operacionais do SindG e, principalmente, confirmar que as telas de bloqueio funcionam corretamente:

- restrição por perfil de usuário;
- restrição por permissão;
- restrição por módulo não contratado;
- bloqueios operacionais por configuração ausente;
- mensagens amigáveis em falhas de banco, SMTP e APIs;
- preservação de dados sensíveis e LGPD.

Este roteiro deve ser executado por um usuário/auditor com acesso ao ambiente de homologação e registrado com evidências de tela quando possível.

## 2. Credenciais Para Ambiente de Teste

> As senhas abaixo devem ser preenchidas pela equipe responsável pelo ambiente. Não registrar senha real neste documento versionado.

| Perfil | Login | Senha | Contexto de Uso |
| --- | --- | --- | --- |
| Admin Sindicato | `adminSind@shz.test` | `Admin@test` | Acesso total aos módulos contratados do tenant. Usado para validar fluxos completos, Perfil da Entidade, configurações bancárias, emissão, relatórios e Mala Direta. |
| Operador Sindicato | `operador@shz.test` | `opr@test` | Perfil limitado para operação diária. Usado para testar travas de segurança, ausência de abas sensíveis e bloqueios por permissão. |
| SHZ Master / Super Admin | `shz@shz.test` | `shz@test` | Identidade global da SHZ, sem `tenant_id`. Usado para criar sindicatos, criar usuários de plataforma, acessar Integrações Bancárias globais, configurar providers/templates e entrar em **Modo Suporte** em tenants. |

### 2.1. Perfis e Permissões Esperadas

| Perfil | Escopo | Permissões Esperadas |
| --- | --- | --- |
| SHZ Master / Super Admin | Global SHZ | Acessa `/admin/shz/`, cria sindicatos, gerencia usuários SHZ, cria outro usuário `super_admin` quando autorizado, configura providers bancários globais, configura catálogo global de templates de boleto e usa **Modo Suporte** para assumir contexto de tenant. Não deve depender de tenant ativo. |
| Admin Sindicato | Tenant | Acessa módulos contratados do sindicato, gerencia cadastros, CCT, boletos, arrecadação, relatórios, Mala Direta, Institucional, usuários do tenant e configurações bancárias quando possuir as permissões correspondentes. |
| Operador Sindicato | Tenant | Executa rotinas operacionais permitidas. Não deve acessar dados sensíveis da entidade, credenciais bancárias, configurações SMTP, edição de perfil institucional, criação de usuários privilegiados ou módulos não contratados. |

## 3. Pré-Requisitos

- Ambiente de teste disponível em `https://sindgd.shz.com.br`.
- Tenant de teste criado e ativo.
- Usuários acima vinculados ao tenant correto.
- Navegador atualizado com cache limpo ou janela anônima.
- Massa mínima de dados:
  - pelo menos 2 contribuintes ativos;
  - pelo menos 1 escritório;
  - cidades, CNAEs, regimes e portes cadastrados;
  - pelo menos 1 tipo de contribuição ativo;
  - pelo menos 1 tabela CCT ativa para o exercício de teste;
  - pelo menos 1 conta bancária de teste quando validar boletos/API;
  - SMTP configurável quando validar Mala Direta digital.

**Atenção para tenants recém-criados:** Banco do Brasil e Sicoob podem vir pré-cadastrados em **Bancos**, mas isso não significa que o tenant já tenha agência, conta, contribuinte, tipo de contribuição, vínculo de contribuição ou CCT. Se as listas de **Tipo de Contribuição**, **Contribuinte**, **Agências** ou **Contas** estiverem vazias, o QA deve preparar a massa mínima antes dos testes de emissão. Isso é falha de pré-requisito da massa, não o bloqueio bancário esperado.

### 3.0.1. Massa Mínima Para Testar Emissão de Boletos

Antes de executar qualquer caso de teste que abra o modal **Gerar boletos**, preparar ou conferir:

1. **Cadastros Base > Cidades/CNAEs/Regimes/Portes:** pelo menos um registro ativo de cada base usada pelo contribuinte.
2. **Cadastros > Contribuintes:** pelo menos um contribuinte ativo com cidade, CNAE principal, regime e porte preenchidos.
3. **Cadastros Base > Bancos:** Banco do Brasil `001` e/ou Sicoob `756` ativos.
4. **Cadastros Base > Agências:** pelo menos uma agência ativa vinculada ao banco escolhido.
5. **Cadastros Base > Contas:** pelo menos uma conta ativa vinculada à agência, com convênio/carteira/sequenciais preenchidos conforme o teste.
6. **Cadastros Base > Tipos de Contribuição:** pelo menos um tipo ativo vinculado à conta bancária elegível.
7. **Tipos de Contribuição > Aplicar aos contribuintes elegíveis** ou cadastro do contribuinte: o contribuinte precisa estar marcado em **Gerar contribuições** para o tipo testado.
8. **CCT e Tabelas de Valores:** pelo menos uma linha ativa para o tipo, exercício, versão e porte/faixa do contribuinte.

Para o caso específico **Emissão de Boleto Sem Parâmetros Bancários**, a massa acima deve existir. O que deve faltar de propósito são as **credenciais/parâmetros bancários válidos** em **Configurações > Contas Bancárias**, para que o sistema teste o bloqueio correto.

### 3.1. Pré-Requisitos Bancários Para Sandbox e Produção

O SindG separa três camadas bancárias que o QA precisa validar em ordem:

1. **Cadastros Base > Bancos, Agências e Contas:** define a hierarquia operacional do sindicato.
2. **Configurações > Contas Bancárias:** define credenciais API, ambiente, certificado, escopos e teste de conexão por conta.
3. **Boletos/Arrecadação:** consome a conta configurada para registrar boleto, consultar extrato, conciliar ou imprimir.

Por padrão, tenants novos já devem possuir em **Cadastros Base > Bancos**:

| Banco | FEBRABAN | Observação |
| --- | --- | --- |
| Banco do Brasil | `001` | Logo global e provider API BB são governados pela SHZ. |
| Sicoob | `756` | Logo global e provider API Sicoob são governados pela SHZ. |

Mesmo com os bancos criados, o QA ainda precisa cadastrar ou conferir:

- **Agência** vinculada ao banco correto;
- **Conta** vinculada à agência correta;
- parâmetros da conta: convênio/código beneficiário, carteira, variação quando aplicável, sequenciais, Bolepix e flag **Registrar boletos desta conta no banco**;
- credenciais em **Configurações > Contas Bancárias**, escolhendo o provider compatível com o FEBRABAN.

#### 3.1.1. Sandbox Banco do Brasil

O sandbox BB exige massas e escopos específicos. Não usar dados aleatórios para extrato, porque a API pode retornar `404`, `400`, `invalid_scope` ou erro de massa inexistente.

| Produto | Banco/FEBRABAN | Agência | Conta | Convênio/Contrato | Carteira | Variação | Escopo/Observação |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Cobrança BB | `001` | `1234` | `123456-7` | `3128557` ou convênio sandbox liberado | `17` | `35` | Usar provider `bb_api`, ambiente `sandbox`, escopo de cobrança liberado no app BB. |
| Extrato BB | `001` | `452` | `123873` | não usado para boleto | não aplicável | não aplicável | Criar conta separada com `boleto_registration_enabled = 0` e `statement_oauth_scope = extrato-info`. |

Regras de QA para BB:

- Cobrança e Extrato podem exigir **contas separadas**.
- A conta de extrato BB não deve aparecer em Tipos de Contribuição nem gerar boletos.
- Alteração de vencimento BB pode ser rejeitada se o boleto tiver menos de 30 minutos de registro. Esse retorno é esperado e deve aparecer como mensagem amigável.
- Em produção, BB pode exigir app key, escopos liberados formalmente, certificado/mTLS conforme produto e credenciais reais do convênio.

#### 3.1.2. Sandbox Sicoob

| Produto | Banco/FEBRABAN | Agência | Conta | Convênio/Contrato | Carteira | Escopo/Observação |
| --- | --- | --- | --- | --- | --- | --- |
| Cobrança Sicoob | `756` | `3000` ou agência sandbox fornecida | `000001-0` ou conta sandbox fornecida | contrato sandbox real | não usa carteira no mesmo padrão BB | Usar provider `sicoob_api`, ambiente `sandbox`, `client_id` do portal e `token_type = static` com access token Bearer fornecido para sandbox. |
| Extrato Sicoob | `756` | mesma conta sandbox ou conta própria | conforme sandbox | conforme sandbox | não aplicável | Consulta de extrato pode retornar dados placeholder; isso valida contrato/persistência, não saldo real. |

Regras de QA para Sicoob:

- O provider deve ser `sicoob_api` para banco FEBRABAN `756`.
- O sandbox pode retornar payloads placeholder ou limitações conhecidas para registro; isso deve ser tratado como mensagem amigável, sem erro PHP cru.
- Em produção, Sicoob pode exigir certificado, escopos/produtos liberados, cooperativa/agência/conta/contrato reais e homologação com o banco.

#### 3.1.3. Regras Gerais de Produção

- Produção nunca deve usar dados sandbox.
- Client secret, tokens, certificados, senhas, webhook secrets e `APP_ENCRYPTION_KEY` não devem ser registrados neste roteiro.
- O provider é travado por FEBRABAN:
  - `001` usa `bb_api`;
  - `756` usa `sicoob_api`;
  - `104` usa `caixa_sigcb` apenas para boleto Caixa comum; Guias de Contribuição Sindical Urbana usam a configuração SITCS da conta Caixa.
- Erros bancários devem aparecer como mensagens operacionais amigáveis, com payload técnico apenas em logs mascarados.
- A homologação fina em produção depende de credenciais reais, convênio liberado, escopos/produtos autorizados pelo banco e, quando exigido, certificado válido.

**Nota de escopo — produção bancária:** até esta homologação, a equipe de desenvolvimento validou os fluxos BB/Sicoob no ambiente sandbox/homologação disponível. O funcionamento em produção ainda não foi testado com credenciais reais, convênio real, certificado real e liberação formal dos produtos bancários pelo banco. Portanto, a entrada em produção depende de uma etapa adicional de homologação bancária assistida, com conta/convênio reais do sindicato, escopos/produtos liberados pelo banco, certificado/mTLS quando exigido, URLs oficiais de webhook e teste real de registro, consulta, alteração, baixa/webhook e extrato.

#### 3.1.4. Como Obter Credenciais Dev/Sandbox — Banco do Brasil

**Responsável:** SHZ ou responsável técnico autorizado pelo sindicato no portal do Banco do Brasil.

**Portal público:** `https://www.bb.com.br/site/developers/`  
**Console de aplicações:** `https://app.developers.bb.com.br/`

**Passo a passo operacional:**
1. Acessar o Portal Developers BB.
2. Criar conta ou entrar com a conta de desenvolvedor já autorizada.
3. Criar uma aplicação para o ambiente de homologação/sandbox.
4. Selecionar/solicitar os produtos necessários:
   - Cobrança/Boletos;
   - Extratos, quando for testar Arrecadação > Extrato Bancário;
   - Pix/Bolepix, quando estiver no escopo do teste.
5. Conferir o ambiente criado para a aplicação. No portal BB, os dados da aplicação costumam ficar em rotas internas semelhantes a:
   - `https://app.developers.bb.com.br/#/aplicacoes/{id-da-aplicacao}/credenciais`;
   - `https://app.developers.bb.com.br/#/aplicacoes/{id-da-aplicacao}/certificado`.
6. Copiar as credenciais geradas pelo portal:
   - `client_id`;
   - `client_secret`;
   - `gw-dev-app-key`/App Key, quando fornecido separadamente;
   - escopos liberados;
   - token de registro ou identificador adicional, se o produto exigir.
7. Conferir se o app tem autorização para os escopos usados pelo SindG:
   - Cobrança: escopos de boletos/cobranças liberados no app BB;
   - Extrato: `extrato-info`.
8. Conferir no ambiente BB se há configurações adicionais de certificados, tempo de expiração, webhook/callback e produtos habilitados.
9. No SindG, acessar **Configurações > Contas Bancárias**.
10. Selecionar a conta BB correta.
11. Informar:
   - provider `bb_api`;
   - ambiente `sandbox`;
   - `client_id`;
   - `client_secret`;
   - App Key, se o portal fornecer valor separado;
   - escopo de cobrança;
   - `statement_oauth_scope = extrato-info` apenas para conta usada em extrato.
12. Clicar em **Testar conexão**.

**Checklist de preenchimento no SindG:**

| Campo no SindG | Origem | Observação de QA |
| --- | --- | --- |
| Provider | SindG | Deve ser `bb_api` para banco FEBRABAN `001`. |
| Ambiente | SindG | Usar `sandbox` para homologação e `production` apenas com convênio real liberado. |
| Client ID | Portal BB | Não registrar o valor real neste roteiro. |
| Client Secret | Portal BB | Deve ficar criptografado no SindG; não expor em prints. |
| App Key | Portal BB | Corresponde ao `gw-dev-app-key` quando o BB fornecer esse valor. |
| Escopo Cobrança | Portal BB | Deve existir no app; se faltar, o BB retorna `invalid_scope`. |
| Escopo Extrato | Portal BB | Usar `statement_oauth_scope = extrato-info` na conta de extrato. |

**Cuidados específicos do BB:**
- O sandbox BB pode exigir massas específicas. Para Extrato, usar a conta sandbox documentada: agência `452`, conta `123873`.
- A conta BB de Extrato deve ser separada da conta BB de Cobrança quando necessário.
- Erro `invalid_scope` normalmente indica que o app BB não possui autorização para o escopo configurado.
- Algumas instruções de boleto, como alteração de vencimento, podem ser recusadas se o boleto tiver sido registrado há menos de 30 minutos.
- O botão **Testar conexão** valida credencial/escopo/host. Ele não substitui teste de registro real de boleto, extrato, webhook ou Bolepix.
- Em produção, confirmar com o banco se o produto exige mTLS/certificado, app key própria, escopos adicionais ou liberação formal do convênio.

#### 3.1.5. Como Obter Credenciais Dev/Sandbox — Sicoob

**Responsável:** sindicato/cooperado com apoio da SHZ. Em produção, pode exigir autorização de responsáveis pela conta no App Sicoob ou Sicoobnet Empresarial.

**Portal:** `https://developers.sicoob.com.br/portal/`  
**Sandbox:** `https://developers.sicoob.com.br/portal/sandbox`

**Passo a passo operacional:**
1. Acessar o Portal Developers Sicoob.
2. Criar cadastro de desenvolvedor ou entrar com cadastro existente.
3. Criar uma aplicação vinculada à conta/cooperado.
4. Selecionar as APIs necessárias:
   - Cobrança/Boleto;
   - Conta Corrente/Extrato;
   - Pix/Bolepix/Webhooks, quando estiver no escopo.
5. Identificar o tipo de autenticação do ambiente:
   - **sandbox Sicoob:** a página de sandbox fornece `client_id` e `access_token` Bearer; no SindG, o Bearer entra como token estático (`token_type = static`);
   - **produção/homologação formal por cooperado:** credenciais com Client ID e certificado digital A1 ICP-Brasil vinculado ao cooperado;
   - **parceria homologada SHZ/SindG com Sicoob:** caminho futuro em roadmap; pode dispensar certificado digital do cliente, mas depende de parceria/homologação formal.
6. Confirmar com a cooperativa/gerente:
   - contrato/convênio/código beneficiário;
   - agência/cooperativa/conta corrente;
   - liberação de API de cobrança;
   - liberação de Pix/Bolepix, quando necessário.
7. No SindG, acessar **Configurações > Contas Bancárias**.
8. Selecionar a conta Sicoob correta.
9. Informar:
   - provider `sicoob_api`;
   - ambiente `sandbox`;
   - `client_id` exibido pelo sandbox Sicoob;
   - tipo de token `static`;
   - `access_token` Bearer no campo próprio de token estático;
   - certificado A1 do cooperado, quando a homologação formal seguir o modelo padrão por certificado da entidade;
   - webhook secret, quando validar webhooks.
10. Clicar em **Testar conexão**.

**Checklist de preenchimento no SindG:**

| Campo no SindG | Origem | Observação de QA |
| --- | --- | --- |
| Provider | SindG | Deve ser `sicoob_api` para banco FEBRABAN `756`. |
| Ambiente | SindG | Usar `sandbox` para testes com token estático e `production` apenas com cooperativa/conta reais liberadas. |
| Client ID | Portal sandbox Sicoob | Usar o `client_id` exibido em `https://developers.sicoob.com.br/portal/sandbox`. |
| Tipo de token | SindG | No sandbox Sicoob deve ser `static`, não OAuth2. |
| Token estático | Portal sandbox Sicoob | Colar o `access_token` Bearer de sandbox. Deve ficar criptografado no SindG; não expor em prints. |
| Client Secret | Produção/homologação formal, quando aplicável | Não é o padrão do sandbox Sicoob usado no QA; usar somente se o banco liberar esse fluxo para o ambiente. |
| Certificado | Cooperativa/Sicoob | No modelo padrão por cooperado, usar certificado A1 ICP-Brasil e-CNPJ/e-CPF vinculado ao cliente. No modelo futuro de parceiro homologado, pode não ser necessário para o tenant. |
| Webhook Secret | SindG/Sicoob | Usado para validar eventos de baixa/webhook quando o teste envolver notificação bancária. |
| Produtos liberados | Portal Sicoob/cooperativa | Cobrança, Conta Corrente/Extrato e Pix/Bolepix podem ter liberações separadas. |

**Cuidados específicos do Sicoob:**
- Para o sandbox Sicoob usado no SindG, acessar a rota `/portal/sandbox`, copiar o `client_id` e colar o `access_token` Bearer como token estático. Não configurar OAuth2 para esse fluxo.
- Para criar aplicação no portal, o Sicoob informa que é necessário possuir conta no Sicoob, selecionar APIs e gerar credencial quando o ambiente/produto exigir.
- A documentação de padrões de segurança Sicoob informa que APIs com fluxo `client_credentials` usam Client ID e certificado digital para proteção/autenticação no modelo do cooperado.
- Orientação operacional do TI Sicoob 4493: a parceria homologada SHZ/SindG não é obrigatória, mas pode dispensar certificado digital do cliente. Esse modelo não faz parte do QA atual.
- Aplicativos PJ podem exigir autorização posterior pelos responsáveis da conta.
- O sandbox pode retornar dados placeholder ou limitações próprias; o QA deve validar contrato, persistência e mensagem amigável, não saldo real.
- Bolepix/QR Code Pix pode depender de habilitação do produto Pix na cooperativa.
- O botão **Testar conexão** valida credencial/escopo/host. Ele não substitui teste de registro real de boleto, extrato, webhook ou Bolepix.

**Regra comum aos dois bancos:**
- As credenciais são criadas no portal do banco, mas são cadastradas no SindG sempre em **Configurações > Contas Bancárias**.
- A conta operacional precisa existir antes em **Cadastros Base > Bancos, Agências e Contas**.
- Cada credencial deve respeitar o FEBRABAN da conta selecionada. O SindG deve impedir `bb_api` em banco `756` e `sicoob_api` em banco `001`.
- Nunca anexar prints com `client_secret`, token, certificado, senha ou webhook secret visíveis na evidência de QA.
- Para produção, o app de desenvolvedor sozinho não basta: o banco precisa liberar convênio/conta/produtos, escopos, certificado quando aplicável e URLs oficiais de webhook.

**Referências operacionais:**
- Portal Developers BB: `https://www.bb.com.br/site/developers/`
- Console de aplicações BB: `https://app.developers.bb.com.br/`
- Portal Developers Sicoob: `https://developers.sicoob.com.br/portal/`
- Sandbox Sicoob: `https://developers.sicoob.com.br/portal/sandbox`
- Evidência interna de sandbox: `docs/test/2026-05-12_sandbox-setup.md`
- Evidência interna de extrato: `docs/test/2026-05-13_extrato-bancario-sandbox-run1.md`

## 4. Critérios Gerais de Aceite

O teste será considerado aprovado quando:

- nenhuma tela apresentar erro PHP, tela branca ou JSON técnico cru;
- bloqueios retornarem mensagem amigável, tela `403` ou card de restrição comercial;
- ações indisponíveis permanecerem ocultas ou desabilitadas;
- usuário operador não visualizar dados sensíveis sem permissão;
- operações críticas registrarem auditoria ou log técnico quando aplicável;
- a navegação não perder contexto de sidebar/aba ativa;
- não houver `window.alert()` nativo nas telas testadas.

## 5. Matriz de Registro de Execução

Use a tabela abaixo ao final de cada caso de teste.

| Campo | Valor |
| --- | --- |
| Status | `OK`, `FAIL`, `PENDING`, `SKIP` |
| Executor |  |
| Data/Hora |  |
| Navegador |  |
| Evidência | Print, vídeo, HAR ou observação |
| Observações |  |

## 6. Legenda de Permissões

Quando o roteiro citar uma permissão, manter o código técnico ajuda a equipe de desenvolvimento a localizar o bloqueio no código, mas o QA deve validar pelo nome legível e pelo comportamento esperado.

### 6.1. Plataforma SHZ

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `panel.shz.access` | Acesso ao painel SHZ | Entrada no painel global `/admin/shz/`. |
| `shz.tenants.view` | Visualizar sindicatos/tenants | Lista e detalhe de sindicatos no painel SHZ. |
| `shz.server.view` | Visualizar status do servidor | Telas técnicas de saúde/infraestrutura. |
| `shz.licenses.view` | Visualizar licenças | Consulta de licenças, planos e limites comerciais. |
| `shz.user.permissions.manage` | Gerenciar permissões no Hub SHZ | Edição fina de permissões de usuários, incluindo operadores de tenant. |

### 6.2. Usuários

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `users.view` | Visualizar usuários | Lista equipe/usuários disponíveis ao perfil. |
| `users.view.all_tenants` | Visualizar usuários de todos os tenants | Consulta global de usuários no SHZ Master. |
| `users.create` | Criar usuários | Criação de usuários no escopo permitido. |
| `users.create.super_admin` | Criar Super Admin | Criação de outro perfil global SHZ. |
| `users.create.admin_sindicato` | Criar Admin Sindicato | Criação de administrador de tenant/sindicato. |
| `users.limit.bypass` | Ignorar limite de usuários | Permite superar limite contratado de usuários. |
| `users.update` | Editar usuários | Alteração de dados cadastrais de usuário. |
| `users.status.toggle` | Ativar/Inativar usuários | Bloqueio ou reativação de conta. |
| `users.reset_password` | Redefinir senha de usuários | Ação administrativa de reset de senha. |
| `users.block` | Bloquear usuários | Bloqueio administrativo de acesso. |

### 6.3. Acesso e Features do Tenant

No SindG existem duas camadas diferentes de bloqueio:

- **Feature do tenant:** define se o sindicato contratou/tem o módulo ativo. Essa informação fica em `tenants.features`, com slugs comerciais como `empresas`, `boletos`, `master_data`, `cct`, `relatorios` e `mailing`.
- **Permissão do usuário:** define se uma pessoa pode visualizar ou executar ações dentro de um módulo ativo, com códigos como `tenant.boletos.view`, `tenant.master_data.manage` e `tenant.relatorios.export`.

**Regra de QA:** para acessar um módulo, as duas camadas precisam estar coerentes. Se a feature estiver desmarcada, o módulo deve ficar bloqueado para todos os usuários do tenant, mesmo que o Admin Sindicato tenha permissões antigas ou amplas.

**Regra de dependência:** features comerciais não devem ser vendidas em combinações incoerentes. Ao ativar Cadastros Base, o sistema também mantém dependências internas como municípios/base, CNAEs e tipos de contribuição. A interface deve bloquear combinações inválidas com toast claro; o backend mantém a normalização como proteção adicional.

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `panel.tenant.access` | Acesso ao painel do sindicato | Entrada no ambiente operacional do tenant. |
| `tenant.admin` | Administração do tenant | Perfil administrativo amplo dentro do sindicato. |
| `tenant.dashboard.view` | Visualizar dashboard | Dashboard inicial do tenant. |
| `tenant.feature.empresas` | Módulo contratado: Contribuintes | Exibição do módulo de contribuintes. |
| `tenant.feature.escritorios` | Módulo contratado: Escritórios | Exibição do módulo de escritórios contábeis. |
| Feature `master_data` | Módulo contratado: Cadastros Base | Exibição da página unificada de cadastros base. Agrupa municípios/base, CNAEs, regimes, portes, bancos, agências, contas, feriados e tipos de contribuição. |
| `tenant.feature.arrecadacao` | Módulo contratado: Arrecadação | Exibição do painel financeiro operacional. |
| `tenant.feature.boletos` | Módulo contratado: Boletos | Exibição de boletos, segunda via e fluxos bancários. |
| `tenant.feature.cct` | Módulo contratado: CCT e Tabelas | Exibição das tabelas de valores/CCT. |
| `tenant.feature.relatorios` | Módulo contratado: Relatórios | Exibição da central de relatórios. |
| `tenant.feature.mailing` | Módulo contratado: Mala Direta | Exibição de destinatários, etiquetas e campanhas. |
| `tenant.feature.repis` | Módulo contratado: REPIS | Exibição dos fluxos REPIS. |
| `tenant.feature.calculator` | Módulo contratado: Calculadora Sindical | Libera recurso quando sair do roadmap. |
| `tenant.feature.documents` | Módulo contratado: Documentos | Libera documentos/certificados quando aplicável. |
| `tenant.feature.audit` | Módulo contratado: Auditoria | Libera a página de trilha de auditoria do sindicato. |
| `tenant.audit.view` | Visualizar auditoria | Permite consultar eventos auditados do próprio sindicato. |
| `tenant.audit.export` | Exportar auditoria | Permite baixar CSV da trilha de auditoria filtrada. |

**Features internas gravadas pelo backend:** `regions`, `cnaes` e `contribution_types` são dependências técnicas de `master_data`. Elas não devem aparecer como módulos comerciais separados para contratação do sindicato.

**Dependências comerciais esperadas:**

| Feature marcada | Deve exigir |
| --- | --- |
| Contribuintes | Cadastros Base |
| Escritórios | Cadastros Base |
| CCT | Cadastros Base |
| Boletos | CCT e Cadastros Base |
| Arrecadação | Boletos |
| Mala Direta | Contribuintes e Cadastros Base |
| REPIS | Contribuintes e Cadastros Base |
| Documentos/Certificados | Contribuintes e Cadastros Base |

### 6.4. Cadastros e Configurações do Tenant

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `tenant.contribuintes.view` | Visualizar contribuintes | Lista, detalhes e consulta de contribuintes. |
| `tenant.contribuintes.manage` | Gerenciar contribuintes | Criar, editar, ativar/inativar, excluir e ajustar vínculos. |
| `tenant.escritorios.view` | Visualizar escritórios | Lista, detalhes e carteira dos escritórios. |
| `tenant.escritorios.manage` | Gerenciar escritórios | Criar, editar, ativar/inativar e excluir escritórios. |
| `tenant.master_data.view` | Visualizar Cadastros Base | Acesso às abas de cidades, CNAEs, portes, bancos, contas, feriados e tipos. |
| `tenant.master_data.manage` | Gerenciar Cadastros Base | Criação/edição/exclusão nos Cadastros Base. |
| `tenant.settings.view` | Visualizar Institucional | Visualiza Perfil do Sindicato, identidade, textos e configurações institucionais. |
| `tenant.settings.manage` | Editar Institucional | Salva perfil, logos, contatos, textos de boleto, SMTP e identidade visual. |
| `tenant.configuracoes.api_banking` | Gerenciar integrações bancárias | Acesso a credenciais/API bancária, certificados e teste de conexão. |
| `tenant.csv.import` | Importação CSV | Importação de contribuintes, escritórios e cadastros base. |

### 6.5. Financeiro, CCT, Boletos e Arrecadação

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `tenant.cct.view` | Visualizar CCT e Tabelas | Consulta de tabelas de valores, versões, gaps e detalhes. |
| `tenant.cct.create` | Criar regras CCT | Criação de novas faixas/regras de contribuição. |
| `tenant.boletos.view` | Visualizar boletos | Lista de boletos, detalhes, segunda via e impressão. |
| `tenant.boletos.manage` | Gerar e cancelar boletos | Geração, cancelamento, reabertura e alteração de vencimento quando permitido. |
| `tenant.boletos.payment` | Registrar baixa manual | Baixa manual auditada de boletos. |
| `tenant.boletos.remittance` | Gerar remessa CNAB | Geração/download de remessas de registro. |
| `tenant.boletos.return` | Importar retorno CNAB | Upload/processamento de arquivos de retorno. |
| `tenant.boletos.reconcile` | Conciliar divergências CNAB | Resolução manual de divergências de retorno. |
| `tenant.boletos.instructions` | Gerar instruções CNAB | Instruções bancárias de baixa/cancelamento. |
| `tenant.boletos.email` | Enviar boletos por e-mail | Envio individual/lote de boletos com link público de segunda via. |
| `tenant.arrecadacao.view` | Visualizar arrecadação | Painel operacional de recebimentos, inadimplência e consultas. |
| `tenant.arrecadacao.bank_statement` | Consultar/exportar extrato bancário | Consulta de extratos via API bancária e exportação CSV. |
| `tenant.arrecadacao.reconcile` | Executar conciliação por extrato | Rodadas de conciliação e resolução de itens. |

### 6.6. Relatórios, Mala Direta e REPIS

| Código técnico | Nome para QA | O que libera/bloqueia |
| --- | --- | --- |
| `tenant.relatorios.view` | Visualizar relatórios | Central de relatórios financeiros e cadastrais. |
| `tenant.relatorios.export` | Exportar relatórios | Exportação CSV e impressões formais quando disponíveis. |
| `tenant.mailing.view` | Visualizar Mala Direta | Lista de destinatários elegíveis e filtros. |
| `tenant.mailing.export` | Exportar/imprimir Mala Direta | CSV, etiquetas e modelos de etiqueta. |
| `tenant.mailing.email` | Gerenciar campanhas de e-mail | Templates, fila, envio e logs de Mala Direta digital. |
| `tenant.repis.view` | Visualizar REPIS | Consulta de elegibilidade/estado REPIS. |
| `tenant.repis.validate` | Validar REPIS | Execução da validação automática. |
| `tenant.repis.override` | Override REPIS | Decisão manual auditada sobre elegibilidade. |

---

## 7. Casos de Teste

### Caso de Teste 1 — Sidebar e Navegação por Grupos

**Ator:** Admin Sindicato, Operador Sindicato e SHZ Master  
**Tipo:** Fluxo normal de navegação

**Ações:**
1. Acessar `https://sindgd.shz.com.br/login/`.
2. Fazer login com a conta Admin Sindicato.
3. Verificar a sidebar tenant.
4. Confirmar os grupos colapsáveis exibidos no ambiente:
   - Dashboard;
   - Cadastros;
   - Financeiro;
   - Conformidade, se houver módulos de conformidade;
   - Comunicação, se Mala Direta estiver contratada;
   - Configurações.
5. Clicar no grupo **Cadastros**.
6. Clicar em **Contribuintes**.
7. Fazer logout e repetir com a conta Operador Sindicato.
8. Fazer logout e repetir com a conta SHZ Master.

**Resultado Esperado:**
- Para Admin e Operador, o grupo deve expandir suavemente.
- Para Admin e Operador, o item **Contribuintes** deve aparecer como ativo quando acessado.
- Ao carregar `/app/contribuintes/`, o grupo **Cadastros** permanece expandido.
- Itens não contratados aparecem com badge **Não Contratado** e não direcionam para rota quebrada.
- O SHZ Master deve visualizar a sidebar própria do painel SHZ, com **Visão Master**, **Gestão SHZ** e **Plataforma**, sem misturar menus operacionais do tenant fora do Modo Suporte.

**Bloqueios Relacionados:**
- Se o tenant não possuir a feature de Contribuintes, o item deve aparecer bloqueado ou não aparecer, conforme regra de contrato.
- Se o Operador não possuir permissão de gestão, botões de criação/edição devem ficar ocultos ou bloqueados, mesmo quando a página aparecer no menu.

#### 1.1. Sidebar Esperada por Perfil

| Perfil | Grupos/Telas Esperadas por Padrão | Não Deve Ver por Padrão |
| --- | --- | --- |
| SHZ Master | Visão Master, Gestão SHZ, Sindicatos, Usuários SHZ, Plataforma e Integrações Bancárias globais. | Menus operacionais do tenant, salvo quando entrar em Modo Suporte. |
| Admin Sindicato | Dashboard, Cadastros, Financeiro, Conformidade, Comunicação quando contratada, Configurações, Institucional e Equipe, Contas Bancárias/API quando autorizado. | Painel SHZ, criação de Super Admin e configuração global de providers. |
| Operador Sindicato | Dashboard, Contribuintes, Escritórios, Financeiro consultivo, Boletos consultivo, Arrecadação consultiva, CCT consultiva, REPIS consultivo, Auditoria se liberada, Institucional e Equipe para equipe permitida. | Cadastros Base por padrão, Importação CSV, Configurações bancárias/API, edição institucional, SMTP, gestão de permissões finas, geração/baixa/cancelamento de boletos sem override. |

#### 1.2. Permissões Padrão do Operador Sindicato

O perfil `operador_sindicato` vem, por padrão, com permissões de acesso e consulta operacional. Ajustes finos podem existir por override da SHZ, mas não são editados pelo Admin Sindicato no painel do tenant.

| Área | Permissões Padrão | Comportamento Esperado |
| --- | --- | --- |
| Painel | `panel.tenant.access`, `tenant.dashboard.view` | Acessa o painel do tenant e o dashboard. |
| Usuários | `users.view` | Visualiza equipe quando a aba estiver disponível, mas não cria, edita, bloqueia ou redefine senha sem permissões adicionais. |
| Contribuintes | `tenant.feature.empresas`, `tenant.contribuintes.view` | Visualiza contribuintes e detalhes; ações de escrita exigem `tenant.contribuintes.manage`. |
| Escritórios | `tenant.feature.escritorios`, `tenant.escritorios.view` | Visualiza escritórios e detalhes; ações de escrita exigem `tenant.escritorios.manage`. |
| Financeiro consultivo | `tenant.feature.arrecadacao`, `tenant.arrecadacao.view`, `tenant.feature.cct`, `tenant.cct.view`, `tenant.feature.boletos`, `tenant.boletos.view` | Consulta arrecadação, CCT e boletos; geração, baixa, remessa, retorno e conciliação exigem permissões específicas. |
| Cadastros auxiliares internos | `regions`, `cnaes`, `contribution_types` em `tenants.features` | Dependências técnicas mantidas pelo backend quando Cadastros Base está ativo. Não são módulos comerciais independentes. |
| Conformidade | `tenant.feature.repis`, `tenant.repis.view`, `tenant.feature.audit` | Visualiza REPIS e auditoria quando a feature estiver ativa. Validação/override REPIS exigem permissões extras. |

**Observação:** o Operador não recebe por padrão `tenant.master_data.view`, `tenant.master_data.manage`, `tenant.settings.view`, `tenant.settings.manage`, `tenant.configuracoes.api_banking`, `tenant.boletos.manage`, `tenant.boletos.payment`, `tenant.boletos.remittance`, `tenant.boletos.return`, `tenant.boletos.reconcile`, `tenant.boletos.instructions`, `tenant.boletos.email`, `tenant.relatorios.export`, `tenant.mailing.export` ou `tenant.mailing.email`.

---

### Caso de Teste 2 — RBAC na View Institucional

**Ator:** Operador Sindicato  
**Tipo:** Tela de bloqueio por nível de acesso

**Ações:**
1. Fazer logout da conta Admin.
2. Fazer login com a conta Operador Sindicato.
3. Na sidebar, acessar **Configurações > Institucional e Equipe**.

**Resultado Esperado:**
- A página deve carregar sem erro.
- O operador deve visualizar apenas as abas permitidas pelo seu perfil.
- A aba **Perfil do Sindicato** deve estar oculta quando o usuário não possuir `tenant.settings.view`.
- A aba **E-mail e SMTP**, dados institucionais, CNPJ, subdomínio, identidade visual e configurações de boleto não devem ficar disponíveis sem permissão adequada.
- O operador não deve conseguir alterar dados sensíveis da entidade.

**Resultado Esperado — Bloqueio:**
- Se o operador tentar acessar recurso protegido por botão, o botão deve estar ausente ou desabilitado.
- Se tentar acesso direto por endpoint, deve receber `403` com mensagem amigável.

---

### Caso de Teste 3 — Acesso Direto a Configurações Bancárias Sem Permissão

**Ator:** Operador Sindicato  
**Tipo:** Tela de bloqueio por permissão restrita

**Ações:**
1. Logado como Operador, acessar diretamente:
   - `/app/configuracoes/`
2. Se a página carregar, tentar chamar a lista de contas/credenciais bancárias pela própria interface.

**Resultado Esperado:**
- O controller deve bloquear o acesso.
- O sistema deve renderizar página amigável de `403 - Acesso Negado` ou mensagem equivalente.
- O usuário não deve visualizar client id, certificados, escopos, ambiente sandbox/produção ou credenciais bancárias.

**Permissão Esperada:**
- A tela exige `tenant.configuracoes.api_banking`.

---

### Caso de Teste 4 — Bloqueio Operacional: Emissão de Boleto Sem Parâmetros Bancários

**Ator:** Admin Sindicato  
**Tipo:** Bloqueio operacional

**Pré-condição:** a massa mínima da seção **3.0.1** deve existir. Este caso não valida lista vazia de contribuinte/tipo/conta; ele valida ausência ou invalidez de credenciais/parâmetros bancários.

**Ações:**
1. Fazer login como Admin.
2. Acessar **Financeiro > Boletos**.
3. Abrir **Gerar boletos**.
4. Confirmar que os campos **Tipo de Contribuição** e **Contribuinte** possuem opções da massa de teste.
5. Tentar gerar boleto para contribuinte/tipo de contribuição cuja conta bancária não tenha credenciais válidas ou parâmetros obrigatórios.

**Resultado Esperado:**
- Se **Tipo de Contribuição** ou **Contribuinte** estiverem vazios, interromper o caso e registrar como **massa de teste incompleta**, não como erro do bloqueio bancário.
- O sistema não deve gerar tela branca, erro PHP ou JSON técnico.
- Deve exibir alerta/toast amigável indicando o motivo.
- Exemplo aceitável:
  - `Não é possível gerar o boleto. Nenhuma credencial bancária ativa encontrada para este banco. Configure os parâmetros em Configurações > Contas Bancárias.`
- O boleto não deve ser gravado como registrado no banco quando a integração falhar.
- O erro técnico detalhado deve ficar em log, não exposto ao usuário final.

---

### Caso de Teste 5 — Bloqueio Comercial: Recurso Não Contratado

**Ator:** Admin Sindicato  
**Tipo:** Feature flag / contrato

**Ações:**
1. Entrar como SHZ Master.
2. Abrir **Gestão SHZ > Sindicatos > Detalhes > Limites & Módulos** em um tenant de teste.
3. Desmarcar temporariamente uma feature não crítica, por exemplo `relatorios` ou `mailing`, e salvar.
4. Sair do Modo Suporte ou fazer logout/login no Admin Sindicato para atualizar a sessão.
5. Entrar como Admin Sindicato do tenant.
6. Verificar a sidebar.
7. Tentar acessar o módulo desmarcado pela sidebar e, se possível, por URL direta.
8. Reativar a feature no SHZ Master ao final do teste.

**Resultado Esperado:**
- Feature desmarcada deve ocultar ou exibir o módulo como **Não Contratado**.
- O link não deve navegar para uma rota inexistente.
- Acesso direto por URL/API deve retornar bloqueio amigável ou `403`, nunca carregar o módulo normalmente.
- O bloqueio deve ocorrer mesmo que o Admin Sindicato possua permissões de usuário para aquele módulo.
- O item deve demonstrar visualmente que pertence a outro pacote/plano.
- Nenhum erro `404`, `500` ou tela do Apache deve aparecer.

**Observação para QA:** este teste valida a camada comercial do tenant. Não confundir com falta de permissão individual; aqui o módulo inteiro está indisponível para o sindicato.

---

### Caso de Teste 6 — Recursos Em Breve / Roadmap

**Ator:** Admin Sindicato ou Operador Sindicato  
**Tipo:** Estado de roadmap

**Ações:**
1. Localizar links cinzas com badge **Em Breve**.
2. Clicar no link.

**Resultado Esperado:**
- O link deve estar desativado ou tratado pela classe `js-roadmap-link`.
- A interface deve informar que a funcionalidade está mapeada para entrega futura/homologação.
- A rota atual não deve quebrar.
- Auditoria não deve aparecer como **Em Breve** quando o módulo estiver contratado; deve abrir a página real em `/app/auditoria/`.

---

### Caso de Teste 7 — Cadastro de Contribuinte com CNPJ/CEP

**Ator:** Admin Sindicato  
**Tipo:** Fluxo normal com automação auxiliar, cadastro assistido e validações

#### 7.0. Permissões Por Perfil

**Ações:**
1. Acessar **Cadastros > Contribuintes** como Admin Sindicato.
2. Repetir o acesso como Operador Sindicato.
3. Se existir usuário sem `tenant.contribuintes.view`, tentar acessar `/app/contribuintes/` e `/api/contribuintes/` diretamente.

**Resultado Esperado:**
- A página não funciona igual para todos os perfis.
- Para visualizar dados, o usuário precisa de:
  - `tenant.feature.empresas`;
  - `tenant.contribuintes.view`;
  - feature contratada `empresas` no tenant.
- Para criar, editar, ativar/inativar ou excluir, o usuário precisa também de `tenant.contribuintes.manage`.
- Usuário apenas com visualização deve conseguir ver lista, detalhes e, quando permitido, histórico de contribuições, mas não deve ver CTAs de escrita como **Novo Contribuinte**, **Editar**, **Ativar/Inativar** ou **Excluir**.
- Usuário sem permissão deve receber `403` amigável ou não visualizar a entrada da sidebar.

#### 7.1. Wizard e Campos Obrigatórios

**Ações:**
1. Acessar **Cadastros > Contribuintes**.
2. Clicar em **Novo Contribuinte**.
3. Verificar as etapas do wizard:
   - Identificação;
   - Endereço e Atividade;
   - Operacional.
4. Tentar avançar sem preencher CNPJ/razão social.
5. Preencher CNPJ e razão social.
6. Avançar até a etapa final.

**Resultado Esperado:**
- O wizard deve impedir avanço quando campos obrigatórios da etapa atual estiverem inválidos.
- Campos obrigatórios devem ficar visualmente destacados.
- O sistema deve usar toast/mensagem amigável, sem `window.alert()`.
- Ao corrigir o campo, o destaque de erro deve desaparecer.

#### 7.2. Consulta CNPJ Numérico

**Ações:**
1. Informar um CNPJ numérico válido.
2. Aguardar consulta auxiliar.
3. Verificar quais campos foram preenchidos automaticamente.

**Resultado Esperado:**
- CNPJ deve aceitar máscara e validação do SindG.
- BrasilAPI pode preencher, quando disponíveis:
  - razão social;
  - nome fantasia;
  - capital social;
  - CEP;
  - logradouro;
  - número;
  - bairro;
  - complemento;
  - telefone;
  - e-mail principal;
  - CNAE principal;
  - porte.
- Dados vindos da API devem ser sugestões validadas contra a base local.
- Campos já preenchidos manualmente não devem ser sobrescritos indevidamente.
- IE e NIRE continuam manuais; não devem ser preenchidos pela BrasilAPI.

#### 7.3. CNPJ Alfanumérico

**Ações:**
1. Informar um CNPJ alfanumérico válido no formato de 14 posições.
2. Confirmar comportamento do formulário.

**Resultado Esperado:**
- CNPJ alfanumérico deve ser aceito no formato `[A-Z0-9]{12}[0-9]{2}`.
- Sistema não deve exigir BrasilAPI para esse formato.
- Deve aparecer orientação amigável informando que o preenchimento automático não está disponível.
- Operador deve conseguir preencher os dados manualmente.

#### 7.4. CNPJ Inválido

**Ações:**
1. Informar CNPJ com tamanho/formato inválido.
2. Informar CNPJ numérico com dígitos verificadores inválidos.
3. Informar CNPJ legado inválido, como `00.000.000/0000-00`.

**Resultado Esperado:**
- Sistema deve mostrar toast amigável.
- Sistema não deve chamar API externa para formato inválido.
- Salvamento deve ser bloqueado com mensagem clara.
- CNPJ com todos os caracteres iguais, como zeros, deve ser rejeitado.
- CNPJ alfanumérico deve respeitar dígitos verificadores; não basta ter 14 posições.

#### 7.4.1. Duplicidade de CNPJ

**Ações:**
1. Criar ou identificar contribuinte existente com CNPJ válido.
2. Tentar cadastrar novo contribuinte no mesmo tenant usando o mesmo CNPJ.
3. Tentar editar outro contribuinte para usar esse CNPJ já existente.

**Resultado Esperado:**
- O sistema deve bloquear duplicidade de CNPJ dentro do mesmo tenant.
- O modal deve avisar a duplicidade abaixo do campo **CNPJ** antes de o operador preencher o wizard inteiro.
- A mensagem deve ser amigável, indicando CNPJ duplicado/dados informados.
- Não deve haver tela branca, erro SQL cru ou cadastro duplicado.
- CNPJ é chave cadastral forte de Contribuinte; registros legados inválidos devem ser saneados antes de reimportação ou corrigidos manualmente.

#### 7.5. CEP, Cidade Base e Travamento Visual

**Ações:**
1. Informar CEP válido.
2. Aguardar consulta de endereço.
3. Verificar cidade retornada.
4. Tentar alterar cidade definida pelo CEP.

**Resultado Esperado:**
- CEP deve preencher logradouro, bairro, cidade/UF e demais campos retornados.
- Se a cidade existir na base territorial, o componente de cidade deve refletir a seleção.
- Cidade resolvida por CEP deve ficar travada visualmente para preservar coerência do dado.
- Alteração manual deve exigir ação explícita do operador.

**Bloqueios Relacionados:**
- CNPJ inválido deve mostrar toast amigável e não chamar API externa.
- Cidade não cadastrada deve impedir salvamento final enquanto `city_id` não for definido.

#### 7.5.1. Troca de CNPJ Durante Novo Cadastro

**Ações:**
1. Abrir **Novo Contribuinte**.
2. Informar um CNPJ válido já cadastrado ou percebido como incorreto pelo operador.
3. Aguardar autopreenchimento de CNPJ/CEP.
4. Apagar o CNPJ.
5. Informar outro CNPJ válido no mesmo modal, sem fechar/recarregar a tela.

**Resultado Esperado:**
- O sistema deve permitir nova consulta de CNPJ no mesmo formulário.
- Campos preenchidos automaticamente pelo CNPJ anterior devem ser limpos antes da nova consulta.
- A nova consulta deve preencher os dados do novo CNPJ.
- O CEP vindo do novo CNPJ deve disparar novamente a resolução de endereço/cidade.
- CNAE e porte selecionados automaticamente pelo CNPJ anterior devem ser limpos se foram definidos por automação.
- Campos preenchidos manualmente antes da consulta não devem ser apagados indevidamente.
- Não deve ser necessário fechar e abrir o modal para pesquisar outro CNPJ.

#### 7.6. Cadastro Assistido de CNAE, Porte e Cidade

**Ações:**
1. Usar CNPJ/CEP cuja resposta traga CNAE, porte ou cidade fora da base local.
2. Confirmar os modais de pergunta:
   - **Cadastrar CNAE?**
   - **Cadastrar porte?**
   - **Cadastrar cidade?**
3. Quando mais de um cadastro estiver ausente, confirmar se os modais aparecem em fila, um por vez.
4. Confirmar cada cadastro sugerido.

**Resultado Esperado:**
- O sistema deve perguntar antes de criar registros de base.
- Quando CNAE, porte e cidade estiverem ausentes ao mesmo tempo, os modais não devem se atropelar; devem aparecer em sequência.
- Ao confirmar cadastro:
  - registro deve ser criado tenant-scoped;
  - lista/select pesquisável deve atualizar sem reload;
  - item recém-criado deve ficar selecionado no formulário.
- Se o usuário cancelar, o formulário deve permanecer aberto e permitir preenchimento manual.

#### 7.7. Selects Pesquisáveis

**Ações:**
1. Testar busca nos campos:
   - Cidade da base;
   - CNAE principal;
   - CNAEs secundários;
   - Escritório.
2. Buscar por parte do nome, UF, código CNAE, descrição e nome do escritório.
3. Selecionar múltiplos CNAEs secundários.
4. Remover um CNAE secundário selecionado.

**Resultado Esperado:**
- Campos com lista grande devem permitir busca.
- CNAEs secundários devem aparecer como seleção múltipla com chips/removíveis.
- O select oculto deve continuar sincronizado para enviar payload correto.
- Edição de contribuinte deve restaurar seleções existentes.

#### 7.8. Capital Social

**Ações:**
1. Informar capital social manualmente.
2. Confirmar máscara monetária com pontos/vírgula.
3. Salvar e reabrir o contribuinte.

**Resultado Esperado:**
- Campo deve ajudar leitura do operador com máscara monetária.
- Backend deve receber valor decimal correto.
- Ao reabrir, o valor deve continuar formatado e consistente.

---

### Caso de Teste 8 — Contribuintes: Tabela, Detalhes e Ações

**Ator:** Admin Sindicato  
**Tipo:** UX de listagem, ações e vínculos operacionais

#### 8.1. Tabela Principal

**Ações:**
1. Acessar **Cadastros > Contribuintes**.
2. Verificar tabela principal.

**Resultado Esperado:**
- A tabela deve evitar rolagem horizontal em desktop comum.
- Colunas principais devem estar enxutas.
- Deve exibir:
  - Contribuinte;
  - CNPJ;
  - Cidade/UF;
  - CNAE principal;
  - Enquadramento;
  - Status;
  - Ações.
- CNPJ deve possuir botão de cópia.
- Controles da tabela devem ter espaçamento adequado.

#### 8.2. Modal Detalhes

**Ações:**
1. Clicar no botão **Detalhes**.
2. Conferir informações complementares.

**Resultado Esperado:**
- Dados completos devem aparecer em **Detalhes**.
- Modal deve exibir, quando cadastrados:
  - capital social;
  - escritório;
  - telefone;
  - e-mails;
  - data de cadastro;
  - mala direta;
  - REPIS;
  - CNAEs secundários;
  - endereço completo;
  - observações;
  - cancelamento/motivo quando aplicável.
- Abrir detalhes não deve alterar estado do contribuinte.
- CNPJ/CPF devem possuir botão de cópia também no detalhe.

#### 8.3. Botões de Ação e Tooltips

**Ações:**
1. Passar o mouse sobre todos os ícones de ação.
2. Clicar e validar cada ação:
   - Detalhes;
   - Editar;
   - Contribuições;
   - Certificados;
   - Ativar/Inativar;
   - Excluir.

**Resultado Esperado:**
- Tooltips devem explicar ações compactas.
- Botão **Detalhes** abre modal somente leitura.
- Botão **Editar** abre o wizard com dados preservados.
- Botão **Contribuições** abre histórico financeiro do contribuinte.
- A ação **Certificados** deve ser informativa/roadmap, sem transação externa.
- Botão **Ativar/Inativar** deve exigir confirmação e atualizar status sem reload.
- Botão **Excluir** deve exigir confirmação e respeitar bloqueios de integridade.
- Usuário sem permissão de escrita não deve ver ações de editar/status/excluir.

#### 8.4. Matriz de Ações da Tabela

| Ação | Permissão Esperada | Modal/Comportamento | Resultado Esperado |
| --- | --- | --- | --- |
| Detalhes | `tenant.contribuintes.view` | Abre **Detalhes do Contribuinte**. | Modal somente leitura, sem alterar estado. Deve exibir CNPJ com botão copiar. |
| Editar | `tenant.contribuintes.manage` | Abre o mesmo wizard de cadastro, preenchido com os dados atuais. | Deve preservar cidade, CNAE principal, CNAEs secundários, escritório, checkboxes de contribuição e flags operacionais. |
| Contribuições | `tenant.feature.boletos` + `tenant.boletos.view` | Abre **Contribuições do Contribuinte**. | Histórico financeiro filtrado pelo contribuinte, sem permitir baixa/cancelamento diretamente nessa tela. |
| Certificados | `tenant.contribuintes.view` | Não abre fluxo transacional; exibe toast informativo. | Deve informar que certificados pertencem a sistema externo/roadmap. |
| Ativar/Inativar | `tenant.contribuintes.manage` | Abre modal **Alterar status**. | Inativação deve pedir data e motivo; ativação deve informar que limpa cancelamento/motivo. |
| Excluir | `tenant.contribuintes.manage` | Executa exclusão via endpoint após ação do operador. | Deve exibir toast de sucesso/erro e respeitar bloqueios de integridade. Não pode falhar com tela branca. |

#### 8.5. Modal Detalhes — Comportamento Esperado

**Ações:**
1. Clicar em **Detalhes** para contribuinte ativo.
2. Repetir para contribuinte inativo/cancelado.
3. Copiar CNPJ pelo botão de cópia.
4. Fechar e reabrir o modal.

**Resultado Esperado:**
- O modal deve abrir acima da tabela, sem reload.
- Deve ser somente leitura.
- Deve mostrar status atual e, se inativo, data/motivo de cancelamento quando existirem.
- Deve exibir dados complementares removidos da tabela principal.
- Botão de cópia deve copiar apenas os dígitos do documento e exibir toast amigável.
- Fechar o modal não deve limpar filtros/paginação da tabela.

#### 8.6. Modal Editar/Novo Contribuinte — Comportamento Esperado

**Ações:**
1. Clicar em **Editar**.
2. Navegar pelas abas/etapas do wizard.
3. Alterar um campo simples.
4. Cancelar e confirmar que nada foi salvo.
5. Reabrir, alterar novamente e salvar.

**Resultado Esperado:**
- O modal deve abrir com dados existentes preenchidos.
- Campos pesquisáveis devem refletir seleções atuais.
- Checkboxes de **Gerar contribuições** devem refletir vínculos atuais.
- Cancelar não deve persistir alterações.
- Salvar deve atualizar a tabela sem reload.
- Toast de sucesso/erro deve aparecer acima do modal.

#### 8.7. Modal Alterar Status — Ativar/Inativar

**Ações:**
1. Clicar em **Inativar** em contribuinte ativo.
2. Verificar campos do modal.
3. Informar data e motivo.
4. Salvar.
5. Clicar em **Ativar** no mesmo contribuinte.

**Resultado Esperado:**
- Para inativar, o modal deve exibir:
  - data de cancelamento;
  - motivo;
  - hint LGPD para evitar dados pessoais sensíveis desnecessários.
- Após inativar, status da tabela deve mudar sem reload.
- Para ativar, o modal deve exibir mensagem de reativação.
- Reativação deve limpar data/motivo de cancelamento quando aplicável.
- Usuário sem `tenant.contribuintes.manage` não deve acessar esse modal.

#### 8.8. Ação Excluir — Comportamento Esperado

**Ações:**
1. Clicar em **Excluir** em contribuinte de teste sem dependências críticas.
2. Repetir com contribuinte que possua boletos/histórico, se houver.

**Resultado Esperado:**
- Deve haver feedback por toast.
- Se a exclusão for permitida, a linha deve sair da tabela sem reload.
- Se houver bloqueio por integridade/histórico, o sistema deve exibir mensagem amigável.
- Não deve haver erro PHP, tela branca ou exclusão silenciosa.

#### 8.9. Ação Certificados — Comportamento Esperado

**Ações:**
1. Clicar em **Certificados**.

**Resultado Esperado:**
- Deve exibir toast informando que histórico de certificados pertence a sistema externo e está no roadmap.
- Não deve abrir rota inexistente.
- Não deve alterar estado do contribuinte.

#### 8.10. Modal Contribuições do Contribuinte

**Ações:**
1. Clicar em **Contribuições**.
2. Validar resumo/cards.
3. Aplicar filtros locais por exercício e status.
4. Clicar em **Abrir em Boletos**.
5. Quando disponível, acionar **Gerar boleto** a partir do contexto do contribuinte.

**Resultado Esperado:**
- Histórico deve carregar via boletos do contribuinte.
- Deve exibir protocolo, nosso número, tipo, exercício, emissão, vencimento, pagamento, valor, status e origem.
- Filtros locais não devem recarregar a página.
- **Abrir em Boletos** deve levar para `/app/boletos/?company_id={id}` com filtro aplicado.
- Se o modal de gerar boletos for reutilizado, o contribuinte deve vir pré-selecionado.
- Toasts de sucesso/erro devem aparecer acima do modal quando houver sobreposição de z-index.

#### 8.11. Modal Contribuições — Botões Internos

**Ações:**
1. Abrir **Contribuições**.
2. Clicar em **Abrir em Boletos**.
3. Voltar e clicar em **Gerar boleto**, se o botão estiver disponível.
4. Na tabela do histórico, clicar em imprimir/2ª via para boleto `open` ou `partial`, quando existir.
5. Repetir para boleto `paid` ou `cancelled`, quando existir.

**Resultado Esperado:**
- **Abrir em Boletos** deve navegar para `/app/boletos/?company_id={id}`.
- **Gerar boleto** deve abrir o componente/modal de geração de boleto reutilizado, com o contribuinte travado/preenchido.
- Ao gerar com sucesso, histórico do modal deve atualizar.
- Botão de impressão/2ª via deve abrir HTML imprimível apenas para boletos `open` ou `partial`.
- Boleto pago/cancelado deve exibir toast informando indisponibilidade de 2ª via atualizada.
- O modal de geração não deve ficar acima dos toasts de sucesso/erro a ponto de ocultá-los.

#### 8.12. Checkboxes “Gerar Contribuições”

**Ações:**
1. Abrir o wizard de novo contribuinte.
2. Ir até a etapa **Operacional**.
3. Verificar o bloco **Gerar contribuições**.
4. Marcar/desmarcar checkboxes em **Gerar contribuições**.
5. Salvar.
6. Reabrir o contribuinte em edição.
7. Gerar boletos em `/app/boletos/` para um tipo marcado e sem selecionar empresa específica.
8. Repetir para tipo não marcado.

**Resultado Esperado:**
- **Gerar contribuições** não gera boleto imediatamente; ele define para quais tipos de contribuição aquele contribuinte é aplicável.
- A lista é dinâmica e deve ser montada com base nos **Tipos de Contribuição ativos** em **Cadastros Base**.
- Se houver 5 tipos ativos, o wizard deve exibir 5 checkboxes.
- Se um tipo de contribuição for inativado em Cadastros Base, ele não deve aparecer como opção nova no wizard.
- Seleção deve persistir em `company_contribution_types`.
- Ao editar, checkboxes previamente marcados devem aparecer marcados.
- Ao gerar boleto sem escolher empresa específica, o sistema deve incluir apenas contribuintes ativos vinculados ao tipo selecionado.
- Contribuinte sem checkbox daquele tipo não deve entrar na geração em lote daquele tipo.
- Se uma empresa específica for selecionada na geração, ela ainda precisa ser ativa e aplicável ao tipo selecionado.
- Usuário sem `tenant.contribuintes.manage` não deve conseguir alterar esses vínculos.

#### 8.13. Edição e Preservação de Dados

**Ações:**
1. Editar contribuinte existente.
2. Alterar campo simples, como telefone ou observação.
3. Não mexer em CNAEs secundários, escritório e checkboxes.
4. Salvar e reabrir.

**Resultado Esperado:**
- Alteração simples deve persistir.
- Campos não alterados devem ser preservados.
- Relações existentes não devem ser apagadas acidentalmente.
- Auditoria/log semanal deve registrar update quando aplicável.

---

### Caso de Teste 9 — Escritórios: Cadastro, Detalhes e Ações

**Ator:** Admin Sindicato  
**Tipo:** Fluxo normal, validação suave e permissões

#### 9.0. Permissões Por Perfil

**Ações:**
1. Acessar **Cadastros > Escritórios** como Admin Sindicato.
2. Repetir o acesso como Operador Sindicato.
3. Se existir usuário sem `tenant.escritorios.view`, tentar acessar `/app/escritorios/` e `/api/escritorios/` diretamente.

**Resultado Esperado:**
- A página não funciona igual para todos os perfis.
- Para visualizar dados, o usuário precisa de:
  - `tenant.feature.escritorios`;
  - `tenant.escritorios.view`;
  - feature contratada `escritorios` no tenant.
- Para criar, editar, ativar/inativar ou excluir, o usuário precisa também de `tenant.escritorios.manage`.
- Usuário apenas com visualização deve conseguir ver lista e detalhes, mas não deve ver CTAs de escrita como **Novo Escritório**, **Editar**, **Ativar/Inativar** ou **Excluir**.
- Usuário sem permissão deve receber `403` amigável ou não visualizar a entrada da sidebar.

#### 9.1. Tabela Principal

**Ações:**
1. Acessar **Cadastros > Escritórios**.
2. Verificar tabela principal.
3. Usar busca/filtros quando disponíveis.
4. Copiar CPF/CNPJ pelo botão de cópia.

**Resultado Esperado:**
- A tabela deve evitar rolagem horizontal em desktop comum.
- Deve exibir informações essenciais do escritório, sem excesso de colunas.
- Documento CPF/CNPJ deve estar formatado e possuir botão de cópia.
- A coluna de carteira deve indicar a quantidade de contribuintes vinculados ao escritório, quando disponível.
- Botões de ação devem usar ícones com tooltips.
- Usuário sem permissão de escrita não deve ver ações de editar/status/excluir.

#### 9.2. Novo Escritório — Documento, CRC e Responsável Técnico

**Ações:**
1. Clicar em **Novo Escritório**.
2. Selecionar o tipo de documento, quando houver:
   - CPF;
   - CNPJ.
3. Preencher documento e confirmar máscara.
4. Preencher nome do escritório.
5. Preencher **Responsável Técnico**.
6. Deixar **CRC** vazio e salvar.
7. Repetir preenchendo CRC.

**Resultado Esperado:**
- CPF/CNPJ deve usar máscara compatível com o tipo selecionado.
- O tipo de documento deve facilitar busca e filtragem futura.
- CRC deve ser opcional.
- Cadastro sem CRC deve salvar normalmente.
- Quando informado, CRC deve ser normalizado:
  - `trim`;
  - uppercase;
  - caracteres seguros: letras, números, espaço, `.`, `/` e `-`.
- O sistema deve manter `crc` e `crc_number` sincronizados internamente.
- Não deve existir bloqueio por CRC duplicado.
- Campos obrigatórios devem se limitar ao necessário para cadastrar o escritório, especialmente nome.

#### 9.3. Validação Suave do CRC

**Ações:**
1. Criar escritório sem CRC.
2. Criar segundo escritório também sem CRC.
3. Criar dois escritórios com o mesmo CRC de teste.
4. Editar escritório existente e limpar CRC.

**Resultado Esperado:**
- Dois escritórios sem CRC devem ser aceitos.
- Dois escritórios com mesmo CRC devem ser aceitos, pois CRC é atributo informativo do responsável técnico.
- Limpar CRC deve gravar `NULL` internamente.
- Não deve ocorrer erro de unique key.
- Se o CRC tiver caracteres inválidos, o sistema deve limpar/normalizar ou retornar erro amigável, nunca tela branca.

#### 9.3.1. Documento Inválido e Duplicidade em Escritórios

**Ações:**
1. Criar escritório com tipo **CNPJ** e documento inválido, como `00.000.000/0000-00`.
2. Criar escritório com tipo **CPF** e CPF com 11 dígitos iguais.
3. Criar escritório válido com documento CPF/CNPJ.
4. Criar segundo escritório com o mesmo documento.

**Resultado Esperado:**
- Se o documento for informado, ele deve ser validado conforme o tipo selecionado.
- CNPJ inválido deve ser bloqueado.
- CPF com 11 dígitos iguais deve ser bloqueado.
- Documento vazio deve ser permitido quando o tipo for `unknown` ou quando o operador ainda não tiver o dado.
- Diferente de Contribuintes, Escritórios não devem ter unicidade obrigatória por documento nesta fase.
- Dois escritórios com o mesmo documento podem ser aceitos, desde que o documento seja válido, pois a chave operacional principal não é o documento.
- Quando o documento já existir em outro escritório, o modal deve exibir aviso abaixo do campo **Documento**, sem bloquear automaticamente o salvamento.
- Caso o banco recuse por alguma restrição inesperada, a mensagem deve ser amigável e sem erro SQL cru.

#### 9.4. Autopreenchimento por CNPJ

**Ações:**
1. Criar escritório com tipo de documento **CNPJ**.
2. Informar CNPJ válido.
3. Aguardar consulta externa, quando habilitada.
4. Conferir campos sugeridos.
5. Apagar o CNPJ e informar outro.

**Resultado Esperado:**
- Consulta por CNPJ deve ocorrer quando o documento for CNPJ válido.
- O sistema pode sugerir razão social, nome fantasia e endereço quando a API retornar esses dados.
- Contatos do escritório continuam manuais nesta fase; telefone/e-mail retornados pela API não devem criar contato automaticamente sem confirmação do operador.
- Campos preenchidos manualmente não devem ser sobrescritos indevidamente.
- Ao trocar CNPJ, dados autopreenchidos do CNPJ anterior devem ser limpos ou substituídos de forma coerente.
- Se a API não retornar IE, NIRE ou CRC, esses campos permanecem manuais.
- Erros da API devem aparecer por toast amigável, sem `window.alert()`.

#### 9.5. CEP, Endereço e Localização

**Ações:**
1. Preencher CEP válido.
2. Conferir endereço retornado.
3. Conferir cidade/UF.
4. Informar número e complemento manualmente.
5. Editar manualmente quando necessário.

**Resultado Esperado:**
- CEP deve preencher logradouro, bairro, cidade/UF quando disponível.
- Número do imóvel deve ser preenchido apenas se a fonte retornar esse dado; caso contrário, permanece manual.
- Cidade base deve ser coerente com o CEP, mas deve permitir ajuste manual explícito quando necessário.
- A aba/área de localização deve deixar claro quais dados são cadastrais e quais foram sugeridos por CEP/CNPJ.

#### 9.6. Contatos do Escritório

**Ações:**
1. Abrir aba/área **Contatos**.
2. Adicionar e-mail principal.
3. Adicionar telefone.
4. Tentar salvar e-mail inválido.
5. Tentar salvar telefone inválido.

**Resultado Esperado:**
- Contatos devem ser salvos vinculados ao escritório.
- E-mail inválido deve retornar validação amigável.
- Telefone inválido deve retornar validação amigável quando a regra existir.
- Contatos não devem exigir CPF/CNPJ ou CRC.
- Dados sensíveis devem seguir mascaramento quando exibidos fora de contexto operacional.

#### 9.7. Carteira de Contribuintes

**Ações:**
1. Abrir detalhes de um escritório com contribuintes vinculados.
2. Acessar aba/área **Carteira**.
3. Conferir lista de contribuintes vinculados.
4. Clicar em contribuinte da carteira, se houver ação de navegação.

**Resultado Esperado:**
- Carteira deve significar a lista de contribuintes atendidos pelo escritório.
- Deve exibir contribuinte, documento, cidade/UF, status e vínculo operacional quando disponível.
- Não deve permitir alteração em massa sem ação explícita.
- Se houver link para contribuinte, deve abrir detalhes ou navegar de forma clara.
- Escritório sem contribuintes deve exibir estado vazio amigável.

#### 9.8. Modal Detalhes do Escritório

**Ações:**
1. Clicar em **Detalhes**.
2. Conferir abas/áreas disponíveis.
3. Copiar CPF/CNPJ.
4. Fechar e reabrir.

**Resultado Esperado:**
- Modal deve ser somente leitura.
- Deve consolidar:
  - identificação;
  - responsável técnico;
  - CRC;
  - localização;
  - contatos;
  - carteira de contribuintes;
  - status.
- Botão de cópia deve copiar apenas dígitos do documento.
- Fechar o modal não deve limpar filtros ou paginação da tabela.

#### 9.9. Botões de Ação e Tooltips

| Ação | Permissão Esperada | Modal/Comportamento | Resultado Esperado |
| --- | --- | --- | --- |
| Detalhes | `tenant.escritorios.view` | Abre **Detalhes do Escritório**. | Somente leitura, com identificação, localização, contatos e carteira. |
| Editar | `tenant.escritorios.manage` | Abre wizard/modal preenchido. | Deve preservar documento, responsável técnico, CRC, endereço, contatos e vínculo com contribuintes. |
| Ativar/Inativar | `tenant.escritorios.manage` | Executa alteração de status com toast. | Deve atualizar status sem apagar histórico de vínculo. |
| Excluir | `tenant.escritorios.manage` | Executa exclusão após confirmação. | Deve bloquear exclusão quando houver contribuintes vinculados ou dependências críticas. |

#### 9.10. Edição e Preservação de Dados

**Ações:**
1. Editar escritório existente.
2. Alterar telefone ou e-mail.
3. Não alterar documento, CRC, endereço nem carteira.
4. Salvar e reabrir.

**Resultado Esperado:**
- Campo alterado deve persistir.
- Campos não alterados devem ser preservados.
- Carteira de contribuintes não deve ser apagada ao editar dados cadastrais.
- Logs/auditoria devem registrar create/update quando aplicável.

#### 9.11. Bloqueios de Permissão

**Ações:**
1. Logar como Operador Sindicato.
2. Acessar **Cadastros > Escritórios**.
3. Tentar criar, editar, excluir ou alterar status.
4. Tentar forçar endpoint de escrita via URL/API.

**Resultado Esperado:**
- Operador sem permissão deve conseguir visualizar apenas o que sua permissão permitir.
- CTAs de escrita devem ficar ocultos ou desabilitados, incluindo **Novo Escritório**, **Editar**, **Ativar/Inativar** e **Excluir**.
- Endpoint de escrita deve retornar `403`.
- Mensagem deve ser amigável, sem stack trace.

---

### Caso de Teste 10 — CCT e Tabelas de Valores

**Ator:** Admin Sindicato  
**Tipo:** Fluxo financeiro-jurídico, versionamento e bloqueio de integridade

#### 10.1. Permissões Por Perfil

**Ações:**
1. Acessar **Financeiro > CCT e Tabelas de Valores** como Admin Sindicato.
2. Repetir o acesso como Operador Sindicato.
3. Se existir usuário sem permissão de CCT, tentar acesso direto em `/app/cct/` e `/api/contribution-rates/`.

**Resultado Esperado:**
- A página exige feature/permissão de visualização de CCT.
- Usuário com visualização pode consultar tabelas e alertas.
- Usuário sem permissão deve receber `403` amigável ou não visualizar a entrada na sidebar.
- Botão **Adicionar linha CCT** e ações de escrita devem aparecer apenas para usuário com permissão de gestão/criação.

#### 10.2. Objetivo da Página e Ajuda

**Ações:**
1. Abrir a página.
2. Clicar no botão **Ajuda**.
3. Ler o conteúdo do modal.

**Resultado Esperado:**
- A ajuda deve explicar que CCT é o local de faixas, valores, alíquotas, parcelas e vencimentos.
- Deve ficar claro que **Tipos de Contribuição** define produto/regra bancária/enquadramento, enquanto **CCT** define a tabela de valores.
- O modal deve usar o mesmo padrão visual dos demais modais de ajuda, com blur, sombra e sem `window.alert()`.

#### 10.3. Tabela Principal e Filtros

**Ações:**
1. Verificar o alerta informativo no topo.
2. Usar o campo **Buscar** por tipo, porte ou descrição impressa.
3. Filtrar por:
   - Tipo;
   - Exercício;
   - Versão;
   - Status;
   - Uso;
   - Alertas.
4. Clicar em **Limpar**.

**Resultado Esperado:**
- A tabela deve exibir linhas CCT com:
  - exercício;
  - tipo;
  - versão;
  - data de decisão;
  - vencimento CCT;
  - faixa ou porte;
  - alíquota;
  - valor/parcela;
  - mínimo;
  - máximo;
  - status;
  - ações.
- A contagem de linhas deve refletir os filtros aplicados.
- Exercício deve aceitar busca/digitação sem obrigar o usuário a percorrer uma lista longa.
- O filtro **Uso** deve separar linhas **Em uso** e **Livres**.
- O filtro **Alertas** deve destacar tabelas com gaps ou incompletas.
- A tabela não deve quebrar layout nem exibir dados de outro tenant.

#### 10.4. Conceito de Tabela Completa

**Ações:**
1. Selecionar um tipo de contribuição fixo por porte.
2. Conferir todas as linhas com mesmo:
   - tipo;
   - exercício;
   - versão.
3. Confirmar se existem linhas separadas para cada porte aplicável.

**Resultado Esperado:**
- Uma “tabela CCT completa” é o conjunto de linhas com mesmo tipo, exercício e versão.
- Para tipos fixos por porte, cada porte deve ter sua própria linha.
- Exemplo: se ME, EPP, DEMAIS e MEI devem aparecer no boleto, devem existir quatro linhas CCT com o mesmo tipo/exercício/versão e portes diferentes.
- O sistema não deve afirmar “todos os portes ativos” quando a vinculação real depende das linhas CCT cadastradas.

#### 10.5. Modal Adicionar/Editar Linha CCT

**Ações:**
1. Clicar em **Adicionar linha CCT**.
2. Selecionar um tipo de contribuição.
3. Preencher exercício e versão.
4. Preencher data de decisão e vencimento padrão.
5. Informar **Descrição impressa da linha**.
6. Salvar.

**Resultado Esperado:**
- O modal deve abrir limpo para novo cadastro.
- Ao editar, dados existentes devem vir preservados.
- **Descrição impressa da linha** deve ser usada na tabela do boleto, por exemplo:
  - `(Faturamento bruto exercício anterior até 360.000,00 mil)`.
- Data de decisão e vencimento padrão devem persistir.
- Campos obrigatórios devem bloquear salvamento com mensagem amigável.

**Mapa de preenchimento por estratégia de cálculo:**

| Campo da linha CCT | Progressivo por capital social | Fixo por porte |
| --- | --- | --- |
| Tipo de contribuição | Deve estar com cálculo `progressive`. | Deve estar com cálculo `fixed_by_size`. |
| Exercício | Ano da cobrança, ex.: `2026`. | Ano da cobrança, ex.: `2026`. |
| Versão | Agrupa a tabela jurídica daquele exercício. | Agrupa a tabela jurídica daquele exercício. |
| Porte | Normalmente vazio; a faixa é por capital social. | Obrigatório; uma linha por porte que deve ser cobrado/impresso. |
| Faixa inicial | Capital social mínimo da faixa. | Não é o campo principal; pode ficar no padrão conforme UI permitir. |
| Faixa final | Capital social máximo da faixa; vazio fecha a tabela sem teto. | Não é o campo principal. |
| Alíquota | Percentual aplicado sobre o capital social quando a CCT prevê cálculo percentual. | Normalmente `0`, pois o valor vem da parcela fixa. |
| Valor/parcela | Valor fixo somado ao cálculo progressivo, quando previsto. | Valor do boleto para aquele porte. |
| Mínimo | Piso de cobrança da faixa progressiva. | Normalmente não é usado como regra principal. |
| Máximo | Teto de cobrança da faixa progressiva. | Normalmente não é usado como regra principal. |
| Descrição impressa | Texto da faixa que aparecerá na tabela do boleto. | Texto do porte/faturamento que aparecerá na tabela do boleto. |
| Vencimento padrão | Data de referência da CCT e impressão. | Data de referência da CCT e impressão. |

**Atenção:** escolher a estratégia errada no Tipo de Contribuição muda quais campos da CCT realmente entram no cálculo. Para corrigir uma regra já usada em boleto, não editar histórico: criar nova versão CCT.

**Decisão de produto validada para esta homologação:** o SindG deve manter somente duas estratégias oficiais de cálculo:

| Estratégia | Quando usar | Exemplo mapeado do legado |
| --- | --- | --- |
| Fixo por porte (`fixed_by_size`) | Quando cada porte/categoria tem valor fechado. | Contribuição Patronal/Assistencial por ME, EPP, DEMAIS, MEI ou autônomo. |
| Progressivo por capital social (`progressive`) | Quando a cobrança depende de faixa de capital social, alíquota, parcela, mínimo e máximo. | Contribuição Sindical progressiva, historicamente vinculada à Caixa Federal no legado. |

**Fora do escopo atual:** valor manual por contribuinte, desconto por antecipação, parcelamento nativo, percentual sobre faturamento/folha ou novos tipos de fórmula. O QA não deve procurar essas estratégias no modal.

#### 10.6. Tipo Fixo Por Porte

**Ações:**
1. Criar linha CCT para tipo com estratégia **fixo por porte**.
2. Confirmar que campo **Porte** fica obrigatório.
3. Selecionar um porte.
4. Informar valor/parcela.
5. Salvar.

**Resultado Esperado:**
- O sistema deve exigir porte para tipo fixo por porte.
- Faixa inicial/final, alíquota, mínimo e máximo não devem ser a base principal desse tipo.
- Valor/parcela deve representar o valor cobrado para aquele porte naquele exercício/versão.
- Se houver quatro portes na tabela impressa, o operador precisa cadastrar quatro linhas CCT correspondentes.
- Gerar boleto para contribuinte de porte não coberto deve bloquear ou pular o contribuinte com mensagem de ausência de tabela aplicável.

#### 10.7. Tipo Progressivo Por Capital

**Ações:**
1. Criar linha CCT para tipo com estratégia progressiva.
2. Preencher faixa inicial, faixa final, alíquota, parcela, mínimo e máximo conforme cenário.
3. Cadastrar uma sequência de faixas.

**Resultado Esperado:**
- O sistema deve permitir faixas por capital social.
- Sobreposição entre faixas deve ser bloqueada.
- Lacunas/gaps entre faixas devem gerar alerta consultivo, mas não bloquear salvamento nesta fase.
- Uma última faixa sem teto (`range_end` vazio) deve ser considerada fechamento da tabela.
- Contribuinte sem capital social preenchido não deve gerar boleto progressivo até o cadastro ser saneado.
- O valor calculado deve respeitar: `capital_social × alíquota + valor/parcela`, aplicando mínimo e máximo quando informados.

#### 10.8. Validação Consultiva de Gaps

**Ações:**
1. Criar tabela progressiva com lacuna entre faixas.
2. Recarregar a lista.
3. Observar badges e alerta superior.
4. Filtrar por **Alertas > Com alerta**.

**Resultado Esperado:**
- Linhas com lacuna devem exibir badge **Gaps**.
- Tabela sem faixa final aberta deve exibir alerta de **Incompleta**.
- O alerta deve informar o grupo afetado por tipo/exercício/versão.
- O operador deve conseguir salvar mesmo com gap, pois a validação é consultiva nesta fase.

#### 10.9. Proteção Jurídica de Linha Em Uso

**Ações:**
1. Identificar uma linha marcada como **Em uso**.
2. Tentar editar a linha.
3. Tentar excluir a linha.
4. Testar inativação controlada.

**Resultado Esperado:**
- Linha usada por boleto deve bloquear edição com `409` ou toast equivalente.
- Exclusão física deve ser bloqueada.
- Mensagem esperada:
  - `Linha CCT usada por boletos deve ser versionada; crie uma nova versão.`
- Inativação deve ser permitida quando prevista, preservando histórico.
- Boletos antigos continuam apontando para a regra original via `boletos.contribution_rate_id`.

#### 10.10. Correção de Descrição Impressa Sem Versionamento

**Ações:**
1. Identificar uma linha CCT marcada como **Em uso**.
2. Clicar em **Corrigir descrição impressa**.
3. Alterar somente o texto de faturamento/porte que aparece no boleto.
4. Confirmar a correção no modal.
5. Reabrir a segunda via de um boleto que usa essa linha CCT.

**Resultado Esperado:**
- O sistema deve permitir corrigir apenas `Descrição impressa da linha`, mesmo quando a linha já foi usada por boletos.
- O modal deve avisar que valores, vencimento, porte, exercício e versão não serão alterados.
- A correção deve ser tratada como saneamento textual de legado.
- Segunda via e reimpressões devem passar a mostrar a descrição corrigida.
- Valor cobrado, vencimento, tipo, porte/faixa e versão devem permanecer iguais.
- A auditoria deve registrar a ação de correção da descrição impressa.

#### 10.11. Versionamento e Inativação Automática

**Ações:**
1. Selecionar uma linha em uso.
2. Clicar em editar, quando o sistema sugerir versionamento.
3. Criar nova linha com versão maior.
4. Manter mesmo tipo/exercício e alterar valores conforme necessário.
5. Confirmar se versões menores do mesmo tipo/exercício foram inativadas automaticamente.

**Resultado Esperado:**
- O sistema deve induzir criação de nova versão em vez de editar histórico financeiro-jurídico.
- A nova versão deve ser usada para novas emissões, conforme regra de seleção vigente.
- Ao salvar uma versão maior, linhas ativas de versões menores do mesmo tipo/exercício devem ser inativadas automaticamente.
- A mensagem de sucesso deve informar quantas linhas de versões anteriores foram inativadas.
- A versão antiga permanece consultável e protegida, mas não deve ficar ativa para novas emissões.
- A auditoria deve registrar o evento de inativação automática das versões anteriores.
- A versão nova deve ser cadastrada como tabela completa; se faltarem portes/faixas, esses contribuintes podem ficar sem valor para novas emissões.

#### 10.12. Reflexo no Boleto

**Ações:**
1. Criar/confirmar tabela CCT fixa por porte com múltiplos portes no mesmo tipo/exercício/versão.
2. Gerar boleto para contribuinte elegível.
3. Abrir impressão/segunda via.
4. Conferir a tabela de valores impressa no topo do boleto.

**Resultado Esperado:**
- A tabela impressa deve ser montada a partir das linhas CCT do mesmo tipo/exercício/versão.
- Linhas fixas por porte devem respeitar a **Ordem de impressão** cadastrada em **Cadastros Base > Portes**, não a ordem alfabética.
- Cada porte cadastrado deve aparecer com sua descrição impressa e valor.
- O valor cobrado do contribuinte deve corresponder ao porte/faixa aplicável ao contribuinte.
- Textos institucionais vêm de **Institucional > Boletos e Textos**; valores/faixas vêm da CCT.

#### 10.13. Matriz de Ações da Página CCT

| Ação | Quem Pode Ver | Resultado Esperado |
| --- | --- | --- |
| Adicionar linha CCT | Usuário com permissão de gestão | Abre modal limpo para nova linha. |
| Editar linha livre | Usuário com permissão de gestão | Abre modal preenchido e permite salvar se não houver sobreposição inválida. |
| Editar linha em uso | Usuário com permissão de gestão | Bloqueia edição histórica e orienta criar nova versão. |
| Corrigir descrição impressa | Usuário com permissão de gestão | Permite saneamento textual sem versionar; não altera valores, vencimento ou versão. |
| Inativar/Ativar | Usuário com permissão de gestão | Alterna status sem apagar histórico. |
| Excluir linha livre | Usuário com permissão de gestão | Exige confirmação e remove apenas se não houver vínculo. |
| Excluir linha em uso | Usuário com permissão de gestão | Bloqueia com mensagem amigável. |
| Filtrar | Usuário com visualização | Atualiza lista sem reload e sem perder contexto. |

---

### Caso de Teste 11 — Boletos e Adimplência

**Ator:** Admin Sindicato  
**Tipo:** Fluxo operacional, emissão, impressão, baixa, API bancária e contingência CNAB

#### 11.1. Permissões Por Perfil

**Ações:**
1. Acessar **Financeiro > Boletos** como Admin Sindicato.
2. Repetir como Operador Sindicato.
3. Tentar acesso direto em `/app/boletos/` e `/api/boletos/` com usuário sem permissão.

**Resultado Esperado:**
- Visualização exige feature/permissão de boletos.
- Ações de emissão/cancelamento exigem `tenant.boletos.manage`.
- Baixa manual exige permissão específica de pagamento/baixa.
- Segunda via/impressão exige permissão de visualização/segunda via.
- Abas e ações CNAB devem aparecer apenas para usuários com permissões específicas:
  - `tenant.boletos.remittance`;
  - `tenant.boletos.return`;
  - `tenant.boletos.reconcile`;
  - `tenant.boletos.instructions`.
- Envio de boleto por e-mail exige `tenant.boletos.email`.
- Usuário sem permissão deve receber `403` amigável ou não visualizar a entrada/ação.

#### 11.2. Estrutura da Página

**Ações:**
1. Abrir a página.
2. Verificar o título **Boletos e Adimplência**.
3. Conferir abas disponíveis:
   - Gestão de Boletos;
   - Guias Caixa, quando houver conta Caixa SITCS/permissão.
4. Abrir o modal **Ajuda**.

**Resultado Esperado:**
- A aba **Gestão de Boletos** deve ser a rotina principal diária.
- **Guias Caixa** deve ficar separada do fluxo Sicoob/API e usar linguagem de guias SITCS.
- A ajuda deve explicar geração, baixa, 2ª via, envio por e-mail, sincronização API e Guias Caixa/SITCS.
- O modal deve usar padrão visual global, com blur/sombra e sem `window.alert()`.

#### 11.3. Filtros e Tabela Principal

**Ações:**
1. Filtrar por status.
2. Filtrar por exercício.
3. Filtrar por tipo de contribuição.
4. Filtrar por contribuinte.
5. Limpar filtros.

**Resultado Esperado:**
- A tabela deve atualizar sem reload.
- A lista deve exibir somente boletos do tenant logado.
- Colunas esperadas:
  - protocolo;
  - nosso número;
  - contribuinte/documento;
  - tipo;
  - exercício;
  - vencimento;
  - valor;
  - pago/saldo;
  - status;
  - origem;
  - ações.
- Documento do contribuinte deve usar padrão de máscara/cópia quando aplicável.
- Filtros devem preservar o contexto da página.

#### 11.4. Gerar Boletos

**Ações:**
1. Clicar em **Gerar boletos**.
2. Selecionar tipo de contribuição.
3. Selecionar exercício.
4. Escolher vencimento/forma disponível no modal.
5. Gerar boleto para contribuinte específico.
6. Gerar boletos sem selecionar contribuinte específico.

**Resultado Esperado:**
- Modal deve reutilizar o mesmo componente quando aberto a partir de Contribuintes.
- Quando aberto a partir de um contribuinte, o contribuinte deve vir pré-selecionado/travado conforme contexto.
- Ao gerar sem contribuinte específico, o sistema deve incluir somente contribuintes ativos vinculados ao tipo em **Gerar contribuições**.
- Empresas sem vínculo com o tipo não devem receber boleto.
- O sistema deve exigir CCT válida para o exercício/tipo/porte/faixa.
- Se faltar conta, CCT, cidade/calendário ou parâmetro bancário obrigatório, o sistema deve bloquear com mensagem amigável.

#### 11.5. Relação Com CCT e Tipos de Contribuição

**Ações:**
1. Gerar boleto de tipo fixo por porte.
2. Gerar boleto de tipo progressivo por capital social.
3. No modal **Gerar boletos**, selecionar um Tipo de Contribuição com CCT ativa e conferir se o campo **Exercício** mostra somente anos elegíveis.
4. Selecionar um Tipo de Contribuição sem CCT ativa.
5. Abrir a impressão/segunda via.

**Resultado Esperado:**
- Valor nominal deve vir da CCT aplicável.
- Para fixo por porte, valor deve respeitar o porte do contribuinte.
- Para progressivo, valor deve respeitar capital social/faixa.
- Multa e juros vêm dos percentuais do Tipo de Contribuição, não de texto livre.
- Textos impressos vêm de **Institucional > Boletos e Textos** e das configurações do tipo.
- Se o tipo não tiver CCT ativa para nenhum exercício, a geração deve ficar bloqueada com orientação clara para cadastrar a tabela CCT.
- O backend deve retornar `422` amigável se o usuário tentar gerar boleto para tipo/exercício sem CCT ativa.

#### 11.5.1. Filtro e Geração Por Escritório

**Ações:**
1. Abrir **Financeiro > Boletos**.
2. Aplicar filtro por **Escritório**.
3. Combinar **Escritório + Tipo de Contribuição**.
4. Combinar **Escritório + Contribuinte** usando um contribuinte que pertence ao escritório.
5. Combinar **Escritório + Contribuinte** usando um contribuinte de outro escritório.
6. Abrir **Gerar boletos**, selecionar Tipo, Exercício, Vencimento e Escritório, sem selecionar contribuintes.
7. Repetir a geração selecionando contribuintes específicos da carteira do escritório.

**Resultado Esperado:**
- A listagem deve mostrar apenas boletos de contribuintes vinculados ao escritório selecionado.
- Escritório e contribuinte podem ser combinados; se o contribuinte não pertence ao escritório, a lista deve ficar vazia.
- No modal de geração, ao selecionar escritório, a lista de contribuintes deve ser filtrada visualmente para a carteira dele.
- Se nenhum contribuinte for selecionado no modal, o sistema deve gerar para todos os contribuintes ativos elegíveis do tipo, limitados ao escritório selecionado.
- Escritório é filtro operacional; **Ordenar impressão por Escritório** muda apenas a ordem de impressão, não a carteira filtrada.

#### 11.5.2. Diagnóstico de Geração

**Ações:**
1. Abrir **Financeiro > Boletos**.
2. Clicar em **Diagnóstico de geração**.
3. Selecionar Tipo de Contribuição e Exercício.
4. Opcionalmente selecionar Escritório.
5. Carregar diagnóstico.
6. Conferir resumo e tabela de contribuintes.

**Resultado Esperado:**
- A consulta deve ser apenas consultiva; não cria lote, não gera boleto e não altera cadastro.
- Deve mostrar contadores:
  - contribuintes associados ao tipo;
  - com boleto já gerado;
  - sem boleto;
  - sem valor CCT aplicável;
  - cobertura em percentual;
  - valor pendente estimado para quem está sem boleto e tem CCT aplicável.
- A tabela deve listar contribuinte, CNPJ mascarado, escritório, cidade/base, porte, situação, valor previsto e motivo.
- Situação **Com boleto** deve aparecer quando já existe boleto para o tipo/exercício.
- Situação **Sem boleto** deve aparecer quando o contribuinte está associado ao tipo e possui valor CCT aplicável, mas ainda não tem boleto.
- Situação **Sem valor CCT** deve explicar ausência de porte, capital social ou linha/faixa CCT aplicável.
- Quando Escritório for informado, o diagnóstico deve considerar apenas contribuintes da carteira selecionada.

#### 11.6. Ações da Tabela

| Ação | Elegibilidade | Resultado Esperado |
| --- | --- | --- |
| Imprimir / 2ª via | Boletos `open` ou `partial` | Abre modal de preview e página HTML imprimível. |
| Baixa manual | Boletos não pagos/cancelados e usuário com permissão | Abre modal de baixa, calcula encargos e audita. |
| Cancelar | Boleto `open` e usuário com permissão | Em boleto API, envia cancelamento ao banco primeiro e só atualiza local após sucesso. |
| Reabrir | Boleto `cancelled` local e usuário com permissão | Permitido apenas quando não for boleto registrado via API; boleto API deve permanecer bloqueado para não divergir do banco. |
| Alterar vencimento | Boleto `open` registrado via API | Abre modal, envia alteração ao banco e atualiza local em caso de sucesso. |
| Sincronizar status | Boleto `open` ou `partial` registrado via API | Consulta banco e atualiza status quando aplicável. |
| Enviar por e-mail | Boletos `open` ou `partial`, permissão `tenant.boletos.email` e SMTP habilitado | Abre modal com destinatário, assunto e mensagem pré-preenchidos. |

#### 11.7. Segunda Via, Impressão e Download Operacional

**Ações:**
1. Selecionar boleto `open`.
2. Clicar em **Imprimir / 2ª via**.
3. Alterar data de referência.
4. Abrir a impressão.
5. Repetir com boleto `partial`, `paid` e `cancelled`.

**Resultado Esperado:**
- Boletos `open` e `partial` devem permitir segunda via.
- Preview deve recalcular multa/juros para a data de referência.
- Preview não deve persistir encargos no boleto; persistência ocorre em baixa, retorno ou webhook.
- Impressão deve abrir em página própria.
- Código de barras e linha digitável devem aparecer quando existirem dados bancários.
- Bolepix deve exibir QR Code/copia-e-cola quando disponível, inclusive quando o banco devolver apenas payload EMV texto.
- Boleto `paid` ou `cancelled` deve bloquear segunda via atualizada com toast amigável.
- A página impressa não deve exibir cabeçalho/rodapé visual do sistema.

#### 11.8. Alterar Vencimento Via API

**Ações:**
1. Selecionar boleto `open` com `bank_registration_method = api`.
2. Clicar em **Alterar vencimento**.
3. Informar data futura.
4. Confirmar.
5. Repetir em boleto CNAB, boleto pago e boleto cancelado.

**Resultado Esperado:**
- Botão deve aparecer apenas para boleto aberto registrado via API.
- Data mínima deve impedir vencimento inválido.
- Em sucesso bancário, vencimento local deve atualizar.
- Em erro bancário, vencimento local não deve mudar.
- Boletos CNAB, pagos ou cancelados não devem exibir a ação.

#### 11.9. Baixa Manual

**Ações:**
1. Selecionar boleto aberto vencido.
2. Clicar em **Baixa manual**.
3. Informar data de pagamento e valor.
4. Confirmar baixa.
5. Repetir com valor inferior ao total devido.

**Resultado Esperado:**
- Sistema deve calcular multa, juros, dias de atraso e total devido.
- Pagamento suficiente deve marcar boleto como `paid`.
- Pagamento inferior deve marcar como `partial`.
- `payment_source` deve indicar baixa manual.
- Audit log e log técnico devem registrar a baixa.
- O campo de observação não deve incentivar dados pessoais sensíveis.

#### 11.10. Cancelamento e Reabertura

**Ações:**
1. Selecionar boleto aberto.
2. Clicar em **Cancelar**.
3. Informar justificativa.
4. Confirmar.
5. Reabrir o boleto cancelado, se permitido.
6. Tentar cancelar boleto pago, parcial, registrado via API ou remetido ao banco.

**Resultado Esperado:**
- Cancelamento deve exigir justificativa.
- Boleto pago não deve ser cancelado diretamente.
- Boleto parcial deve respeitar regra de bloqueio/fluxo específico.
- Boleto registrado no banco por API ou CNAB deve impedir cancelamento local quando houver necessidade de instrução bancária.
- Reabertura deve ser auditada.

#### 11.11. Ferramentas Retráteis da Página

**Ações:**
1. Abrir o card/área retrátil de ferramentas.
2. Testar impressão em lote com filtros atuais.
3. Testar cancelamento em lote com filtros obrigatórios.
4. Aplicar filtro de **Escritório** e repetir impressão em lote.
5. Aplicar filtro de **Escritório** e repetir cancelamento em lote.
6. Testar envio de lote por e-mail com filtros atuais, incluindo escritório, quando a permissão estiver disponível.

**Resultado Esperado:**
- Ferramentas devem ficar antes da lista, para não depender de rolagem em listas longas.
- Impressão em lote deve respeitar filtros e incluir apenas boletos elegíveis `open` ou `partial`; boletos `paid` e `cancelled` devem ser ignorados.
- Cancelamento em lote deve exigir exercício, tipo de contribuição e justificativa.
- Boletos pagos, parciais, registrados por API, já remetidos ou inelegíveis devem ser ignorados com resumo amigável.
- A tela de impressão em lote deve manter visual profissional e abrir boletos em página própria.
- Envio em lote deve considerar apenas boletos `open`/`partial`, respeitar filtros ativos e exibir contagem antes do envio; boletos pagos/cancelados do mesmo filtro não devem ser reenviados.
- Impressão, cancelamento e e-mail em lote devem respeitar `accountant_id` quando o filtro de escritório estiver aplicado.

#### 11.12. Envio de Boleto por E-mail

**Ações:**
1. Configurar SMTP em **Configurações > Institucional e Equipe > E-mail e SMTP**.
2. Em **Financeiro > Boletos**, localizar boleto `open` ou `partial`.
3. Clicar na ação **Enviar por e-mail**.
4. Conferir destinatário, nome, assunto e mensagem.
5. Enviar.
6. Abrir o link público recebido em nova janela sem sessão autenticada.
7. Repetir em boleto pago/cancelado.
8. Repetir com política de e-mail configurada como **Todos os e-mails válidos**.

**Resultado Esperado:**
- Botão deve aparecer apenas para usuário com `tenant.boletos.email`.
- SMTP deve estar configurado e com **Liberar esta conta para enviar e-mail** marcado.
- Modal deve vir pré-preenchido com o template do tenant, mas permitir edição pontual antes do envio.
- Campo de destinatário pode conter mais de um e-mail separado por vírgula/ponto e vírgula, respeitando limite operacional.
- E-mail deve conter protocolo, vencimento, valor e botão/link para segunda via pública.
- Link público deve usar token, não exigir login e abrir a segunda via HTML com encargos atualizados na data do acesso.
- Token público deve expirar conforme política vigente, atualmente 60 dias.
- Token inválido ou expirado deve mostrar erro amigável, sem tela PHP/Apache crua.
- Envio deve gravar `boleto_email_logs` com e-mail mascarado.
- Status **Enviado** significa que o servidor SMTP aceitou a mensagem, não que o e-mail chegou à caixa de entrada, foi aberto, lido ou passou por anti-spam.
- O SindG não deve prometer monitoramento de entrega de e-mail; deve mostrar, no máximo, tentativas aceitas pelo SMTP e erros conhecidos.
- Envio de boleto é transacional: exige SMTP habilitado, mas não exige a flag de Mala Direta.
- Boletos pagos/cancelados não devem exibir ação de envio operacional.

#### 11.13. Envio de Boletos por E-mail em Lote

**Ações:**
1. Aplicar filtros na listagem de boletos.
2. Abrir **Enviar lote por e-mail**.
3. Conferir contagem pré-envio.
4. Conferir os cards-resumo **Boletos que serão enviados** e **Ignorados**.
5. Clicar em **Ver detalhes** para abrir a lista de boletos aptos.
6. Clicar em **Ver motivos** para abrir a lista de boletos ignorados.
7. Em boleto ignorado, clicar em **Contribuinte** para configurar e-mail do contribuinte.
8. Em boleto ignorado com escritório vinculado, clicar em **Escritório** para configurar e-mail/contato do escritório.
9. Conferir assunto e mensagem padrão.
10. Quando a preferência de destinatário estiver como **Escritório de contabilidade**, marcar **Consolidar boletos por escritório quando possível** e conferir a prévia recalculada.
11. Enviar lote.
12. Testar lote sem nenhum boleto com e-mail resolvido.

**Resultado Esperado:**
- Contagem pré-envio deve informar quantos boletos serão enviados e quantos serão ignorados.
- Modal principal deve permanecer compacto; listas grandes devem abrir em modal secundário.
- Detalhe dos aptos deve mostrar contribuinte, CNPJ mascarado, protocolo e destinatários mascarados de cada boleto.
- Detalhe dos ignorados deve mostrar contribuinte, protocolo e motivo, por exemplo ausência de e-mail válido no contribuinte/escritório.
- Detalhe dos ignorados deve oferecer ação de saneamento:
  - **Contribuinte** abre `/app/contribuintes/?edit_company_id={id}` com modal de edição aberto;
  - **Escritório** abre `/app/escritorios/?edit_accountant_id={id}` com modal de edição aberto.
- Lote deve incluir somente boletos `open`/`partial` dos filtros ativos.
- Limite operacional configurado em SMTP deve ser respeitado (`capped_at` deve refletir o valor salvo para o tenant).
- Ao atingir o limite, a UI deve orientar o operador a refinar filtros, enviar em etapas ou ajustar o limite em **E-mail e SMTP** conforme o provedor.
- Este envio é síncrono/imediato. Para volumes altos, o limite real também depende do provedor SMTP do sindicato.
- A opção **Consolidar boletos por escritório quando possível** só deve aparecer quando o destinatário configurado para boletos for **Escritório de contabilidade**.
- Com consolidação ativa, vários boletos do mesmo escritório e mesmo e-mail resolvido devem gerar um único e-mail para o escritório, contendo uma tabela com um link público individual para cada boleto.
- A consolidação reduz a quantidade de e-mails disparados, mas cada boleto deve continuar com log individual em **Histórico de e-mails**.
- Se a cópia ao contribuinte estiver habilitada, as cópias para contribuintes devem continuar individuais, mesmo quando o e-mail principal do escritório for consolidado.
- Boletos sem e-mail resolvido devem ser ignorados, não tratados como falha.
- Falha SMTP em um boleto não deve interromper todo o lote.
- Cada tentativa deve registrar log individual com status `sent` ou `failed`.
- `sent` no lote significa aceite pelo SMTP; `failed` significa erro conhecido da tentativa. Itens ignorados no preview não devem virar `failed`, pois não houve disparo.
- Resultado final deve apresentar resumo amigável.
- E-mails enviados devem usar magic link público da segunda via; o lote não deve anexar arquivo pesado nem expor diretórios internos.

#### 11.14. Destinatário do E-mail de Boleto

**Ações:**
1. Em **Institucional > E-mail e SMTP**, configurar **Destinatário dos boletos** como **Contribuinte**.
2. Enviar boleto individual e lote.
3. Alterar preferência para **Escritório de contabilidade**.
4. Repetir envio individual e lote para contribuinte com escritório vinculado.
5. Repetir para contribuinte cujo escritório não tenha e-mail.
6. Alterar **E-mails do contribuinte** para `E-mail 2`, `E-mail 3` e `Todos os e-mails válidos`.
7. Alterar **E-mails do escritório** para `Contato principal`, `E-mail geral` e `Todos os contatos válidos`.
8. Marcar **Copiar contribuinte quando enviar ao escritório** e repetir envio.

**Resultado Esperado:**
- Preferência **Contribuinte** deve usar `companies.email_1`.
- Política de contribuinte deve permitir usar `email_1`, `email_2`, `email_3` ou todos os e-mails válidos do cadastro.
- Preferência **Escritório de contabilidade** deve resolver contato principal, e-mail geral do escritório ou todos os contatos válidos conforme política.
- Quando a preferência for escritório e não houver e-mail no escritório, o sistema deve usar fallback para a política de e-mail do contribuinte.
- Quando a cópia para contribuinte estiver marcada, o envio ao escritório deve incluir também os e-mails do contribuinte selecionados pela política.
- Modal de lote deve mostrar breakdown: envios para escritório, fallback para contribuinte, sem nenhum e-mail e limite aplicado.
- Em lote, a consolidação por escritório é opcional: se marcada, envia um e-mail por endereço de escritório com vários boletos listados; se desmarcada, mantém um e-mail por boleto.
- Preferência de boleto é independente da preferência da Mala Direta.

#### 11.14.1. Histórico de E-mails de Boletos

**Ações:**
1. Em **Financeiro > Boletos**, clicar em **Histórico de e-mails** no cabeçalho da página, ao lado de **Gerar boletos**.
2. Conferir envios individuais e em lote recentes.
3. Repetir após simular falha SMTP.

**Resultado Esperado:**
- O histórico deve estar visível como ação principal da página, sem exigir que o operador abra o card retrátil de ferramentas.
- Histórico deve listar data/hora, protocolo, contribuinte, destinatário mascarado, assunto, status e erro quando houver.
- Status `sent`/Enviado deve ser lido como **aceito pelo SMTP**, sem garantia de entrega na caixa de entrada.
- Status `failed`/Erro deve indicar falha conhecida na tentativa de envio, como SMTP inválido, indisponível, timeout, destinatário inválido ou falha ao gerar link público.
- O histórico não é monitoramento de entrega, abertura, leitura, spam, bounce ou confirmação do provedor destinatário.
- Dados completos de e-mail não devem aparecer para o operador; apenas versão mascarada.
- Falhas devem ficar visíveis para saneamento/reenvio operacional.

#### 11.15. Contingência CNAB: Remessas

> Fluxo legado. No operacional atual, Sicoob é API-only e Caixa usa a aba **Guias Caixa** para SITCS.

**Ações:**
1. Abrir aba **Contingência CNAB**.
2. Selecionar conta bancária compatível.
3. Carregar boletos elegíveis.
4. Gerar remessa.
5. Baixar arquivo.
6. Abrir histórico e itens da remessa.

**Resultado Esperado:**
- Remessa deve estar disponível apenas com permissão.
- Conta deve ser ativa, compatível com FEBRABAN/provider e com registro bancário habilitado.
- Boletos elegíveis: `open`, sem nosso número, sem remessa anterior e da mesma conta.
- Geração deve gravar arquivo, itens, nosso número e sequenciais.
- Download deve gerar arquivo texto sem expor diretório físico.
- Remessa não deve baixar boleto automaticamente.

#### 11.16. Contingência CNAB: Instruções Bancárias

> Fluxo legado. Cancelamento e alteração de vencimento de boleto API devem ser enviados ao banco por API; não por instrução CNAB.

**Ações:**
1. Selecionar conta com boletos remetidos.
2. Carregar elegíveis para instrução.
3. Informar justificativa.
4. Gerar instrução de baixa/cancelamento.
5. Baixar arquivo.

**Resultado Esperado:**
- Elegíveis devem ser boletos já remetidos, com nosso número, `open` ou `partial`, sem instrução pendente.
- Boleto local deve permanecer aberto/parcial até confirmação por retorno.
- Instrução duplicada pendente deve ser bloqueada.
- Histórico deve mostrar lote, status, quantidade e arquivo.

#### 11.17. Contingência CNAB: Retornos e Conciliação

> Fluxo legado para CNAB genérico. Para Caixa SITCS, usar LOG de pré-crítica/processamento e D+1/Banco de Guias na aba **Guias Caixa**.

**Ações:**
1. Fazer upload de arquivo de retorno válido.
2. Abrir histórico de retornos.
3. Abrir itens do retorno.
4. Conferir itens aplicados, ignorados, parciais e divergentes.
5. Abrir aba/seção de conciliação.
6. Resolver divergência vinculando boleto ou ignorando com justificativa.

**Resultado Esperado:**
- Retorno deve aplicar baixa segura quando boleto for identificado sem conflito.
- Divergências não devem interromper processamento do arquivo inteiro.
- Conciliação deve exigir justificativa.
- Só boletos do mesmo tenant/conta devem aparecer como candidatos.
- Boleto pago/cancelado deve ser rejeitado para aplicação de baixa.
- Resolução deve atualizar lista e audit logs sem reload.

#### 11.18. Caixa SITCS: Guias de Contribuição Sindical Urbana

**Ações:**
1. Em **Cadastros Base > Contas**, selecionar banco Caixa `104`.
2. Habilitar a seção **Guias SITCS** e preencher tipo de entidade, código sindical de 5 dígitos e regra de pagamento divergente.
3. Em **Boletos > Guias Caixa**, gerar lote para a conta Caixa SITCS.
4. Confirmar que o arquivo gerado é transmitido manualmente pelo operador no Conexão Caixa/SM-EDI, por exemplo pela pasta operacional de remessa do ambiente Caixa.
5. Importar o **LOG/retorno real de pré-crítica SITCS** quando disponível; não usar arquivo `.RET` que seja apenas espelho da remessa.
6. Importar o retorno D+1/banco de guias quando disponível.

**Resultado Esperado:**
- Caixa 104 sem **Guias SITCS** habilitado não deve aparecer/operar como SITCS.
- Remessa SITCS deve usar linguagem de guia, não “boleto Caixa comum”.
- LOG de pré-crítica deve registrar aceites e rejeições sem aplicar baixa financeira.
- Se a Caixa não disponibilizar pré-crítica/processamento, o SindG não deve marcar a guia como aceita por inferência.
- Retorno D+1/banco de guias deve aplicar liquidação via retorno bancário.
- A ajuda da página deve deixar claro que o SindG não automatiza o Conexão SITCS nesta fase.

#### 11.19. Bolepix

**Ações:**
1. Gerar boleto em conta com Bolepix habilitado.
2. Abrir detalhes/segunda via.
3. Copiar copia-e-cola Pix.
4. Simular/receber webhook de pagamento Pix, quando disponível.

**Resultado Esperado:**
- Boleto deve exibir indicador Bolepix quando QR/copia-e-cola estiverem disponíveis.
- Botão copiar deve usar toast e não `window.alert()`.
- Pagamento Pix deve localizar boleto por `pix_txid` quando disponível.
- Evento duplicado deve ser idempotente.
- Falha na geração do Pix não deve apagar boleto registrado; deve ficar clara em erro amigável/log.

#### 11.19. Erros Bancários Amigáveis

**Ações:**
1. Executar ação bancária de teste:
   - registrar boleto;
   - sincronizar status;
   - alterar vencimento;
   - gerar Bolepix;
   - cancelar/baixar quando aplicável.
2. Usar uma conta de sandbox ou credencial propositalmente inválida.

**Resultado Esperado:**
- Usuário não deve ver cURL cru, stack trace, JSON do banco, token ou payload sensível.
- Toast/card deve indicar:
  - banco;
  - operação;
  - código, se houver;
  - se é tentável novamente;
  - próxima ação sugerida.
- Logs técnicos devem manter diagnóstico mascarado.
- Nenhuma falha bancária deve deixar boleto em estado inconsistente.

#### 11.20. Matriz de Permissões da Página Boletos

| Recurso | Permissão Esperada | Comportamento Sem Permissão |
| --- | --- | --- |
| Visualizar boletos | `tenant.boletos.view` | Ocultar página ou retornar `403`. |
| Gerar/cancelar/reabrir | `tenant.boletos.manage` | Ocultar CTAs e bloquear endpoint. |
| Baixa manual | `tenant.boletos.payment` | Ocultar botão de baixa e bloquear endpoint. |
| Segunda via/impressão | `tenant.boletos.view` ou permissão específica de segunda via | Ocultar ação quando não permitido. |
| Remessa CNAB | `tenant.boletos.remittance` | Ocultar painel de remessas. |
| Retorno CNAB | `tenant.boletos.return` | Ocultar upload/histórico de retornos. |
| Conciliação CNAB | `tenant.boletos.reconcile` | Ocultar divergências/resolução. |
| Instruções CNAB | `tenant.boletos.instructions` | Ocultar painel de instruções. |
| Enviar boleto por e-mail | `tenant.boletos.email` + SMTP habilitado | Ocultar botão/modal e bloquear endpoints de envio. |

---

### Caso de Teste 12 — Boletos: Bloqueios de Estado e Segurança

**Ator:** Admin Sindicato e Operador Sindicato  
**Tipo:** Bloqueios operacionais, segurança e integridade

**Ações:**
1. Testar ações de boleto em status `open`, `partial`, `paid` e `cancelled`.
2. Tentar forçar endpoints de escrita com usuário sem permissão.
3. Tentar operar boleto de outro tenant, se houver massa controlada para isso.
4. Tentar repetir ação já aplicada, como retorno duplicado, webhook duplicado ou instrução pendente duplicada.

**Resultado Esperado:**
- Boleto de outro tenant deve retornar `404` ou bloqueio equivalente, nunca dados de outro sindicato.
- Endpoints de escrita sem permissão devem retornar `403`.
- Ações duplicadas devem ser idempotentes ou bloqueadas com mensagem clara.
- Boleto pago não deve receber baixa duplicada.
- Boleto cancelado não deve ser pago/reimpresso como segunda via atualizada.
- Logs/auditoria devem registrar alterações de estado relevantes.

---

### Caso de Teste 13 — Arrecadação

**Ator:** Admin Sindicato  
**Tipo:** Painel operacional, tesouraria, extrato, conciliação e proteção LGPD

#### 13.1. Permissões Por Perfil

**Ações:**
1. Acessar **Financeiro > Arrecadação** como Admin Sindicato.
2. Repetir como Operador Sindicato.
3. Tentar acesso direto em `/app/arrecadacao/` e endpoints `/api/arrecadacao/*` com usuário sem permissão.

**Resultado Esperado:**
- Visualização da página exige `tenant.arrecadacao.view`.
- Consulta/exportação de extrato bancário exige `tenant.arrecadacao.bank_statement`.
- Conciliação exige `tenant.arrecadacao.reconcile`.
- Usuário sem permissão deve receber `403` amigável ou não visualizar botões/abas restritas.
- Operador sem permissão bancária pode visualizar painel operacional quando autorizado, mas não deve consultar banco nem resolver conciliações.

#### 13.2. Objetivo da Página

**Ações:**
1. Abrir a página.
2. Conferir cabeçalho, filtros e cards.
3. Abrir o modal **Ajuda**.

**Resultado Esperado:**
- Arrecadação deve ser painel operacional do dia a dia.
- A página não deve substituir **Boletos** para geração, baixa manual, cancelamento ou CNAB.
- A ajuda deve explicar a diferença entre:
  - painel de arrecadação;
  - extrato bancário;
  - conciliação;
  - relatórios formais.

#### 13.3. Filtros Principais e Avançados

**Ações:**
1. Filtrar por exercício.
2. Filtrar por tipo de contribuição.
3. Filtrar por status.
4. Filtrar por escritório.
5. Filtrar por contribuinte.
6. Abrir **Filtros avançados**.
7. Filtrar por cidade/base, vencimento inicial/final e pagamento inicial/final.
8. Clicar em **Limpar**.

**Resultado Esperado:**
- Filtros devem atualizar cards e tabelas sem reload.
- Filtros avançados devem ficar recolhidos por padrão para reduzir poluição visual.
- Escritório deve limitar a leitura aos boletos de contribuintes vinculados àquele escritório.
- Contribuinte e escritório podem ser combinados; se o contribuinte não pertencer ao escritório, a lista deve ficar vazia.
- Cidade/Base deve apoiar leitura territorial, sem misturar cidades de outro tenant.
- Extrato bancário e conciliação devem manter filtros próprios dentro das respectivas abas.
- Exercício deve seguir o padrão de busca quando houver lista longa.
- Não deve haver vazamento de dados de outro tenant.

#### 13.4. Cards Operacionais

**Ações:**
1. Aplicar filtros com massa de boletos emitidos.
2. Conferir cards principais:
   - Emitidos;
   - Pagos;
   - Contribuintes pagantes;
   - Vencidos;
   - Previsto;
   - Recebido;
   - Em aberto;
   - Inadimplência.
3. Abrir **Indicadores complementares** e conferir:
   - Abertos / Parciais;
   - Contribuintes inadimplentes;
   - Cancelados;
   - Taxa de recebimento.

**Resultado Esperado:**
- Grid principal deve ficar simétrico, com 8 cards visíveis.
- Indicadores complementares devem ficar recolhidos por padrão e abrir sem reload.
- Cancelados não devem compor previsto, recebido ou vencido.
- Recebido deve considerar `amount_paid` de boletos pagos e parciais.
- Em aberto deve considerar saldo entre total devido e valor pago.
- Contribuintes pagantes deve contar contribuintes distintos com boletos pagos ou parciais e valor pago no filtro.
- Contribuintes inadimplentes deve contar contribuintes distintos com boletos abertos/parciais vencidos no filtro.
- Inadimplência deve refletir vencidos em relação ao conjunto filtrado.
- Taxa de recebimento deve refletir recebido em relação ao previsto no conjunto filtrado.
- Valores devem aparecer em moeda brasileira.

#### 13.5. Aba Por Tipo

**Ações:**
1. Abrir aba **Por Tipo**.
2. Conferir linhas agrupadas por tipo de contribuição.
3. Aplicar filtros e observar recálculo.

**Resultado Esperado:**
- Deve mostrar emitidos, pagos, vencidos, previsto, recebido e em aberto por tipo.
- Deve usar boletos como fonte de verdade.
- Deve respeitar filtros e tenant.

#### 13.6. Abas Por Escritório e Por Cidade/Base

**Ações:**
1. Abrir aba **Por Escritório**.
2. Filtrar por escritório e confirmar que a aba mostra apenas a carteira filtrada.
3. Abrir aba **Por Cidade/Base**.
4. Filtrar por cidade/base e confirmar que os totais acompanham os cards.

**Resultado Esperado:**
- Por Escritório deve mostrar contribuintes, pagantes, inadimplentes, boletos emitidos, pagos, vencidos, previsto, recebido e em aberto por contador responsável.
- Por Cidade/Base deve mostrar os mesmos indicadores por cidade do contribuinte.
- Linhas sem escritório ou sem cidade devem aparecer agrupadas como pendência operacional, sem quebrar a tela.
- Ambas as abas devem respeitar os filtros principais e avançados.

#### 13.7. Aba Inadimplência

**Ações:**
1. Abrir aba **Inadimplência**.
2. Conferir contribuintes com boletos vencidos.
3. Aplicar filtro de vencimento e status.

**Resultado Esperado:**
- Deve listar contribuinte, tipos, quantidade de boletos, vencimento mais antigo e valor vencido.
- Boletos cancelados não devem entrar.
- Pagamentos parciais devem considerar apenas saldo vencido.
- Dados de documento devem permanecer mascarados quando aplicável.

#### 13.8. Aba Lotes

**Ações:**
1. Abrir aba **Lotes**.
2. Conferir geração por tipo/exercício/vencimento.
3. Validar total de boletos e total financeiro.

**Resultado Esperado:**
- Deve mostrar lote, tipo, exercício, vencimento, status, boletos, total e usuário criador.
- Lote deve refletir geração feita em **Boletos**.
- Filtros por escritório, contribuinte, cidade, status e pagamento devem limitar lotes que possuam boletos correspondentes.
- A página é consultiva; não deve permitir alteração do lote.

#### 13.9. Aba Contribuições Pagas

**Ações:**
1. Abrir aba **Contribuições pagas**.
2. Conferir pagamento, valor pago, origem, status e protocolo.
3. Filtrar por período de pagamento.

**Resultado Esperado:**
- Deve listar pagamentos efetivos e parciais conforme filtros.
- Origem deve indicar manual, retorno, instrução/API ou outra fonte registrada.
- Não deve permitir baixa/cancelamento nesta aba.

#### 13.10. Impressão e Exportação da Arrecadação

**Ações:**
1. Aplicar filtros.
2. Clicar em **Imprimir arrecadação**.
3. Clicar em **Exportar arrecadação CSV**.
4. Repetir com usuário sem permissão de exportação, se houver separação de permissão.

**Resultado Esperado:**
- Impressão deve abrir relatório HTML em página própria.
- Relatório impresso deve seguir o mesmo conjunto de filtros da tela.
- CSV deve usar `;`, UTF-8 e respeitar tenant.
- Exportações devem ser auditadas quando aplicável.
- O usuário não deve ver cabeçalhos técnicos, stack trace ou JSON cru.

#### 13.11. Aba Extrato Bancário

**Ações:**
1. Abrir aba **Extrato Bancário**.
2. Selecionar conta bancária com API configurada.
3. Informar data inicial e final.
4. Clicar em **Consultar banco**.
5. Abrir histórico de consultas.
6. Selecionar consulta anterior.
7. Exportar CSV do extrato.

**Resultado Esperado:**
- Consulta deve exigir permissão `tenant.arrecadacao.bank_statement`.
- Contas sem API configurada ou sem permissão não devem permitir consulta.
- Consulta deve persistir snapshot e lançamentos.
- Cards do extrato devem exibir:
  - saldo atual;
  - saldo anterior;
  - créditos;
  - débitos;
  - quantidade de lançamentos.
- Lançamentos devem exibir data, tipo, descrição, documento, valor e complemento.
- Extrato não deve baixar boleto automaticamente.
- Dados sensíveis de contrapartes devem estar mascarados conforme política LGPD.

#### 13.12. Aba Conciliação

**Ações:**
1. Abrir aba **Conciliação**.
2. Selecionar conta e período.
3. Clicar em **Conciliar período**.
4. Abrir uma execução no histórico.
5. Conferir itens da conciliação.

**Resultado Esperado:**
- Conciliação deve exigir `tenant.arrecadacao.reconcile`.
- A execução deve cruzar lançamentos de extrato com boletos.
- Itens devem classificar, quando aplicável:
  - OK;
  - possível vínculo;
  - sem vínculo;
  - taxa;
  - estorno;
  - depósito direto;
  - refund/devolução.
- Matches fortes podem baixar boletos somente se a regra estiver implementada e auditada.
- Ambiguidades devem ficar pendentes de resolução manual.
- A tela deve explicar que itens “sem vínculo” podem ser depósitos, taxas, estornos ou lançamentos que não correspondem a boleto.

#### 13.13. Resolver Conciliação

**Ações:**
1. Selecionar item conciliável com status pendente.
2. Clicar em **Resolver**.
3. Selecionar ação:
   - vincular/aplicar;
   - ignorar;
   - classificar como taxa/depósito/estorno, quando disponível.
4. Informar justificativa.
5. Confirmar.

**Resultado Esperado:**
- Modal deve exigir justificativa.
- Só boletos do mesmo tenant/conta devem aparecer como candidatos.
- Boleto pago/cancelado deve ser rejeitado para baixa.
- Resolução deve atualizar item, boleto e histórico sem reload.
- Operação deve registrar auditoria/log.

#### 13.14. LGPD e Dados Sensíveis

**Ações:**
1. Conferir extrato e conciliação com lançamentos que tragam CPF/CNPJ, nome ou identificadores bancários.
2. Exportar CSV, se permitido.
3. Verificar logs quando houver erro de API bancária.

**Resultado Esperado:**
- Dados sensíveis devem aparecer mascarados quando não forem necessários para operação.
- Logs não devem registrar credenciais, token, payload bancário bruto sem máscara ou documentos completos indevidos.
- Exportação deve respeitar permissão e finalidade operacional.
- A interface deve evitar expor informações bancárias além do necessário para conciliar.

#### 13.15. Matriz de Permissões da Página Arrecadação

| Recurso | Permissão Esperada | Comportamento Sem Permissão |
| --- | --- | --- |
| Visualizar painel | `tenant.arrecadacao.view` | Ocultar página ou retornar `403`. |
| Imprimir arrecadação | `tenant.arrecadacao.view` | Ocultar/bloquear se a tela não for acessível. |
| Exportar arrecadação CSV | Permissão de exportação quando configurada | Ocultar botão ou retornar `403`. |
| Consultar extrato bancário | `tenant.arrecadacao.bank_statement` | Mostrar histórico quando permitido, mas bloquear consulta/exportação. |
| Exportar extrato bancário | `tenant.arrecadacao.bank_statement` | Botão ausente/desabilitado ou `403`. |
| Executar conciliação | `tenant.arrecadacao.reconcile` | Mostrar botão restrito/desabilitado. |
| Resolver conciliação | `tenant.arrecadacao.reconcile` | Ocultar ação Resolver e bloquear endpoint. |

---

### Caso de Teste 14 — Relatórios

**Ator:** Admin Sindicato  
**Tipo:** Consulta gerencial, modelos legados, impressão e exportação auditada

#### 14.1. Permissões Por Perfil

**Ações:**
1. Acessar **Relatórios** como Admin Sindicato.
2. Repetir como Operador Sindicato.
3. Tentar acesso direto em `/app/relatorios/` e `/api/relatorios/*` com usuário sem permissão.

**Resultado Esperado:**
- Visualização exige `tenant.relatorios.view`.
- Exportação CSV exige `tenant.relatorios.export`.
- Impressão deve respeitar a mesma permissão de visualização do relatório.
- Usuário sem visualização deve receber `403` amigável ou não visualizar a entrada.
- Usuário sem exportação não deve ver botão **Exportar CSV** ou deve receber `403` no endpoint.

#### 14.2. Objetivo da Página e Ajuda

**Ações:**
1. Abrir a página.
2. Clicar no botão **Ajuda**.
3. Conferir abas/conteúdo do modal.

**Resultado Esperado:**
- Ajuda deve explicar que **Relatórios** é área gerencial/formal.
- Deve diferenciar Relatórios de **Arrecadação**, que é painel operacional.
- Deve orientar uso de filtros principais, filtros avançados, chips, impressão e CSV.
- Deve explicar que os filtros avançados mudam conforme o relatório selecionado, evitando opções que não se aplicam ao modelo atual.
- Deve citar os modelos equivalentes ao legado:
  - Listagens;
  - Resumos;
  - Contribuições pagas;
  - Contribuições em aberto;
  - Protocolos REPIS.

#### 14.3. Filtros Principais

**Ações:**
1. Selecionar relatório.
2. Selecionar exercício.
3. Selecionar tipo de contribuição.
4. Selecionar status do boleto.
5. Clicar em **Gerar**.

**Resultado Esperado:**
- Filtros principais devem ficar visíveis apenas quando fizerem sentido para o relatório escolhido.
- Exercício deve seguir o padrão de busca quando houver lista longa.
- O resultado deve atualizar cards e tabela sem reload.
- O relatório selecionado deve direcionar a aba correta:
  - Financeiro;
  - Cadastral.

#### 14.4. Filtros Avançados e Chips Aplicados

**Ações:**
1. Abrir **Filtros avançados**.
2. Combinar filtros:
   - vencimento de/até;
   - pagamento de/até;
   - cidade;
   - CNAE;
   - regime;
   - porte;
   - escritório;
   - status cadastral;
   - REPIS;
   - mala direta;
   - cadastro de/até.
3. Conferir chips/resumo de filtros.
4. Limpar filtros.

**Resultado Esperado:**
- Filtros avançados devem ficar recolhidos por padrão.
- A lista de filtros avançados deve ser contextual: por exemplo, relatório **Escritórios** não deve exibir modelo financeiro, tipo de contribuição, vencimento ou contribuinte.
- Filtros devem ser cumulativos.
- Chips devem mostrar claramente o que está aplicado antes de imprimir/exportar.
- Limpar deve remover filtros e recalcular.
- Nenhum filtro deve quebrar a consulta ou expor outro tenant.

#### 14.5. Relatório Financeiro: Extrato Financeiro

**Ações:**
1. Selecionar **Extrato financeiro**.
2. Aplicar período e tipo de contribuição.
3. Gerar.
4. Conferir tabela e quadro-resumo.
5. Clicar em **Imprimir relatório**.

**Resultado Esperado:**
- Deve listar boletos com protocolo, nosso número, contribuinte, CNPJ, tipo, exercício, vencimento, valor original, total devido, valor pago, saldo, pagamento, origem e status.
- O relatório imprimível deve abrir em página própria.
- Quadro-resumo deve aparecer no início do relatório impresso para facilitar conferência.
- Cancelados devem ficar fora dos totais financeiros, salvo quando relatório/filtro pedir explicitamente.

#### 14.6. Contribuições Pagas

**Ações:**
1. Selecionar **Contribuições pagas**.
2. Testar modelos:
   - Analítico;
   - Geral;
   - Dia a dia;
   - Por município;
   - Por ramo de atividade;
   - Por escritório.
3. Aplicar período de pagamento.

**Resultado Esperado:**
- Deve exibir apenas boletos pagos/parciais conforme regra do relatório.
- Modelo analítico deve listar lançamentos.
- Modelos resumidos devem agrupar conforme opção selecionada.
- Valores devem bater com Arrecadação para o mesmo filtro.

#### 14.7. Contribuições Em Aberto

**Ações:**
1. Selecionar **Contribuições em aberto**.
2. Testar modelos:
   - Analítico;
   - Geral;
   - Dia a dia.
3. Aplicar vencimento de/até.

**Resultado Esperado:**
- Deve listar boletos `open` e `partial` com saldo.
- Cancelados e pagos quitados não devem entrar.
- Parcial deve considerar apenas saldo em aberto.
- Agrupamentos devem respeitar os filtros.

#### 14.8. Inadimplência

**Ações:**
1. Selecionar **Inadimplência**.
2. Aplicar vencimento até data anterior à atual.
3. Gerar relatório.

**Resultado Esperado:**
- Deve listar contribuintes com saldo vencido.
- Deve destacar vencimento mais antigo e valor vencido.
- Dados sensíveis devem respeitar máscara quando aplicável.

#### 14.9. Resumos / Consolidação

**Ações:**
1. Selecionar **Resumos / Consolidação**.
2. Testar modelos de resumo:
   - Tipo de contribuição;
   - Cidade;
   - CNAE;
   - Escritório;
   - Porte;
   - Regime;
   - Município / Atividade;
   - Município / Escritório.
3. Confirmar modelo **Tipo de contribuição** como equivalente ao legado “Resumo por Tipo de Arrecadação”.

**Resultado Esperado:**
- Modelo deve agregar previsto, recebido, em aberto e quantidade de boletos/contribuintes quando aplicável.
- Resumo por tipo de contribuição deve mostrar exercício/ano, número de empresas, líquido/previsto e recebido quando disponível no dataset.
- Agrupamentos município/atividade e município/escritório devem refletir a combinação correta.

#### 14.10. Relatórios Cadastrais

**Ações:**
1. Selecionar **Resumo cadastral**.
2. Testar modelos de resumo:
   - Geral;
   - Cidade;
   - CNAE;
   - Escritório;
   - Porte;
   - Regime;
   - Município / Atividade;
   - Município / Escritório;
   - Mês de cadastro;
   - Status cadastral.
3. Selecionar **Contribuintes**.
4. Testar **Modelo da listagem**:
   - Geral por ordem alfabética;
   - Geral por código;
   - Por atividade;
   - Por escritório;
   - Por município;
   - Município / Atividade;
   - Município / Escritório;
   - Cancelados;
   - Data de cadastro.
5. Selecionar **Escritórios**.
6. No relatório **Escritórios**, aplicar separadamente:
   - **Cidade do contribuinte** para listar escritórios que possuem carteira naquela cidade/base;
   - **Cidade do escritório** para listar escritórios cujo endereço cadastrado está naquela cidade/UF.
7. Ainda em **Escritórios**, combinar Cidade do contribuinte + Cidade do escritório e repetir com CNAE, regime, porte, REPIS e mala direta.
8. Selecionar **Cadastros Base**.

**Resultado Esperado:**
- Resumo cadastral deve mostrar quantidades de contribuintes por agrupamento, sem depender de boleto emitido.
- Listagens devem corresponder aos modelos do legado.
- Contribuintes cancelados/inativos só devem aparecer quando modelo/filtro pedir.
- Escritórios devem listar dados cadastrais sem expor senha/credenciais.
- Em **Escritórios**, o filtro **Cidade do contribuinte** deve considerar `companies.city_id` dos contribuintes vinculados e afetar a contagem da carteira.
- Em **Escritórios**, o filtro **Cidade do escritório** deve considerar `accountants.city/uf`, sem ser confundido com a cidade/base dos contribuintes.
- Exportação CSV e impressão do relatório de escritórios devem respeitar os mesmos filtros aplicados na tela.
- Cadastros Base deve resumir cidades, CNAEs, regimes, portes, bancos, agências, contas, feriados e tipos quando aplicável.

#### 14.11. Protocolos REPIS

**Ações:**
1. Selecionar **Protocolos REPIS**.
2. Aplicar filtros de exercício, contribuinte ou status quando disponíveis.
3. Gerar.

**Resultado Esperado:**
- Deve listar protocolos/solicitações REPIS conforme massa disponível.
- Deve respeitar tenant.
- Dados sensíveis devem seguir máscara LGPD.

#### 14.12. Impressão HTML

**Ações:**
1. Gerar qualquer relatório.
2. Clicar em **Imprimir relatório**.
3. Conferir página impressa.

**Resultado Esperado:**
- Impressão deve abrir `/app/relatorios/imprimir/` em nova aba.
- Cabeçalho institucional deve usar dados/logo de relatório do tenant.
- Filtros aplicados devem aparecer no relatório.
- Layout deve ser profissional, com tabela legível e sem aparência de tela bruta.
- Cabeçalho/rodapé do navegador devem ser minimizados pela orientação de impressão quando aplicável.

#### 14.13. Exportação CSV

**Ações:**
1. Gerar relatório.
2. Clicar em **Exportar CSV**.
3. Abrir arquivo gerado.
4. Repetir com usuário sem `tenant.relatorios.export`.

**Resultado Esperado:**
- CSV deve usar `;`, UTF-8 e cabeçalhos em português.
- Exportação deve respeitar filtros e tenant.
- Dados cadastrais sensíveis, como e-mails/telefones, só devem ser exportados por usuário autorizado.
- Exportação deve registrar auditoria/log.
- Usuário sem permissão não deve exportar.

#### 14.14. Matriz de Relatórios

| Relatório | Aba Esperada | Uso Principal |
| --- | --- | --- |
| Extrato financeiro | Financeiro | Listagem analítica de boletos e totais. |
| Contribuições pagas | Financeiro | Pagamentos recebidos e agrupamentos de pagas. |
| Contribuições em aberto | Financeiro | Saldos abertos/vencidos por modelo. |
| Inadimplência | Financeiro | Cobrança e acompanhamento de vencidos. |
| Resumos / Consolidação | Financeiro | Resumos por tipo, cidade, CNAE, escritório, porte e regime. |
| Resumo cadastral | Cadastral | Quantidades de contribuintes por cidade, CNAE, escritório, porte, regime, cadastro e status. |
| Contribuintes | Cadastral | Listagens cadastrais equivalentes ao legado. |
| Escritórios | Cadastral | Lista de escritórios contábeis. |
| Cadastros Base | Cadastral | Resumo de bases operacionais. |
| Protocolos REPIS | Cadastral/Conformidade | Acompanhamento de protocolos REPIS. |

---

### Caso de Teste 15 — Mala Direta

**Ator:** Admin Sindicato  
**Tipo:** Comunicação física e digital, etiquetas, CSV, fila de e-mail e LGPD

#### 15.1. Permissões Por Perfil

**Ações:**
1. Acessar **Comunicação > Mala Direta** como Admin Sindicato.
2. Repetir como Operador Sindicato.
3. Tentar acesso direto em `/app/mala-direta/` e `/api/mailing/*` com usuário sem permissão.

**Resultado Esperado:**
- Visualização exige `tenant.mailing.view`.
- Exportar CSV e imprimir etiquetas exigem `tenant.mailing.export`.
- Templates/campanhas digitais exigem permissão de e-mail da Mala Direta quando configurada, como `tenant.mailing.email`.
- Usuário sem permissão deve receber `403` amigável ou não visualizar botões restritos.
- Operador apenas com visualização pode consultar destinatários, mas não deve exportar, imprimir ou disparar campanha.

#### 15.2. Objetivo da Página e Ajuda

**Ações:**
1. Abrir a página.
2. Ler o alerta informativo do topo.
3. Abrir o modal **Ajuda**.

**Resultado Esperado:**
- Deve ficar claro que Mala Direta usa contribuintes ativos com **Emitir mala direta** marcado.
- A ajuda deve separar:
  - destinatários/filtros;
  - etiquetas e CSV;
  - modelos de etiqueta;
  - e-mail, campanhas, fila e opt-out.
- Escritórios não devem entrar como destinatários nesta fase.

#### 15.3. Filtros e Elegibilidade

**Ações:**
1. Aplicar filtros por:
   - cidade;
   - CNAE;
   - regime;
   - porte;
   - escritório;
   - REPIS;
   - data de cadastro;
   - endereço incompleto, quando disponível.
2. Conferir cards:
   - elegíveis;
   - endereço completo;
   - endereço pendente;
   - com e-mail.
3. Verificar grid de destinatários.

**Resultado Esperado:**
- Apenas contribuintes com `status = 1` e `direct_mail_enabled = 1` devem entrar.
- Contribuinte inativo ou sem mala direta marcada não deve aparecer.
- Endereço incompleto deve aparecer como pendência de saneamento, sem bloquear visualização.
- Grid deve mostrar contribuinte, CNPJ, endereço, cidade/UF, CEP, e-mail principal e status de saneamento.
- Documento/e-mail devem respeitar máscara quando aplicável.
- Filtros devem ser tenant-scoped.

#### 15.4. Exportação CSV

**Ações:**
1. Aplicar filtros.
2. Clicar em **Exportar CSV**.
3. Abrir arquivo gerado.
4. Repetir com usuário sem `tenant.mailing.export`.

**Resultado Esperado:**
- CSV deve usar `;`, UTF-8 e cabeçalhos em português.
- Deve incluir razão social, CNPJ, endereço completo, cidade, UF, CEP, telefone e e-mail principal quando autorizado.
- Registros com endereço incompleto devem ser identificáveis para saneamento.
- Exportação deve registrar auditoria/log com filtros e volume.
- Usuário sem permissão não deve exportar.

#### 15.5. Modelos de Etiqueta

**Ações:**
1. Clicar em **Modelos de etiqueta**.
2. Conferir modelos existentes.
3. Criar modelo de teste.
4. Configurar:
   - tipo: folha adesiva, envelope ou malote;
   - papel;
   - orientação;
   - fonte;
   - colunas e linhas;
   - largura/altura;
   - espaçamentos;
   - margens;
   - texto adicional;
   - remetente;
   - documento;
   - contato;
   - contribuição.
5. Salvar e definir padrão quando aplicável.

**Resultado Esperado:**
- Modelo deve aceitar padrões diferentes de folha adesiva, envelope e malote.
- O operador deve conseguir ajustar mais de duas colunas quando o papel de etiqueta exigir.
- Modelo padrão deve ser usado na próxima impressão.
- Valores inválidos de dimensão devem ser bloqueados com mensagem amigável.
- Alterações devem ser auditadas.

#### 15.6. Impressão de Etiquetas

**Ações:**
1. Aplicar filtros.
2. Selecionar/confirmar modelo.
3. Clicar em **Imprimir etiquetas**.
4. Conferir página imprimível.
5. Testar com 1, 10 e 11 destinatários.

**Resultado Esperado:**
- Impressão deve abrir HTML em nova aba.
- Layout deve respeitar modelo do tenant.
- Endereço, destinatário e remetente devem aparecer conforme configuração do modelo.
- Registros com endereço incompleto devem exibir alerta visual, sem bloquear.
- Quebra de página deve respeitar quantidade de linhas/colunas.
- A impressão não deve exibir cabeçalho/rodapé visual do sistema.
- Não deve haver vazamento de outro tenant.

#### 15.7. Configuração SMTP

**Ações:**
1. Acessar **Configurações > Institucional e Equipe > E-mail e SMTP**.
2. Configurar SMTP de teste.
3. Ajustar **Mala Direta: e-mails por processamento** e **Boletos: limite por envio em lote**.
4. Clicar em **Testar conexão**.
5. Reabrir a configuração.

**Resultado Esperado:**
- Teste SMTP deve retornar sucesso ou erro amigável.
- Senha SMTP nunca deve ser exibida novamente pela API.
- SMTP deve ser por tenant.
- Limites de envio devem ser salvos por tenant/provedor SMTP.
- Se o provedor retornar quota/rate limit/volume excedido, a mensagem deve orientar reduzir o limite em **E-mail e SMTP** e tentar novamente na janela do provedor.
- POP/IMAP/caixa de entrada não devem aparecer como função do SindG.
- SMTP não liberado para Mala Direta deve bloquear criação de campanha.

#### 15.8. Preferência de Destinatário da Mala Direta

**Ações:**
1. Acessar **Configurações > Institucional e Equipe > E-mail e SMTP**.
2. No card **Mala Direta — Destinatário**, selecionar **Contribuinte**.
3. Criar campanha de teste com poucos destinatários.
4. Alterar a preferência para **Escritório de contabilidade**.
5. Repetir campanha com contribuinte que possua escritório com e-mail.
6. Repetir com contribuinte cujo escritório não possua e-mail.
7. Testar políticas de contribuinte: e-mail 1, e-mail 2, e-mail 3 e todos.
8. Testar políticas de escritório: contato principal, e-mail geral e todos os contatos.
9. Marcar cópia para contribuinte quando o destinatário principal for escritório.

**Resultado Esperado:**
- Preferência da Mala Direta deve ser independente da preferência de boletos.
- **Contribuinte** deve usar o e-mail principal do cadastro do contribuinte.
- Política de contribuinte deve escolher qual campo de e-mail usar ou enviar para todos os e-mails válidos.
- **Escritório de contabilidade** deve usar contato principal ativo, e-mail geral do escritório ou todos os contatos válidos conforme política.
- Quando o escritório não possuir e-mail, deve ocorrer fallback para os e-mails do contribuinte conforme política.
- Quando vários contribuintes do mesmo escritório forem filtrados, a Mala Direta deve consolidar uma mensagem por e-mail de escritório, não uma mensagem repetida por contribuinte.
- Templates direcionados ao escritório podem usar `{escritorio}`, `{quantidade_contribuintes}` e `{contribuintes_lista}`.
- Cópia para contribuinte deve enfileirar também os e-mails do contribuinte quando o envio principal for para escritório.
- Opt-out deve ser gerado para o e-mail efetivamente resolvido.
- Logs e fila devem exibir e-mail mascarado.
- Filtros por **Escritório** e **Contribuinte** em Mala Direta devem segmentar a campanha antes da criação; escritório filtra a carteira inteira e contribuinte restringe para um cadastro específico.

#### 15.9. Templates de E-mail

**Ações:**
1. Acessar **Comunicação > Mala Direta**.
2. Clicar em **Templates de e-mail**.
3. Criar template com assunto, modelo visual HTML e versão texto simples.
4. Usar variáveis:
   - `{mensagem}`;
   - `{contribuinte}`;
   - `{sindicato}`;
   - `{opt_out_url}`.
5. Salvar e marcar como padrão, quando aplicável.
6. Editar e inativar template.

**Resultado Esperado:**
- Template deve validar campos obrigatórios.
- Template deve ser tratado como modelo reaproveitável, não como texto pontual de uma campanha.
- `{mensagem}` deve indicar onde o texto específico da campanha será inserido.
- `{mensagem}` deve ser usada preferencialmente uma única vez; se aparecer mais de uma vez no template, o mesmo texto da campanha será repetido em todos os pontos.
- HTML deve ser entendido como a versão formatada do e-mail; texto simples deve ser fallback para clientes que bloqueiam HTML ou para acessibilidade.
- `{opt_out_url}` deve estar disponível para descadastro.
- Template padrão deve ser usado por campanhas quando nenhum outro for escolhido.
- Inativação não deve apagar histórico de campanhas já criadas.
- Ações devem ser auditadas.

#### 15.10. Campanha Digital e Fila

**Ações:**
1. Criar campanha com poucos destinatários filtrados.
2. Selecionar um template ativo.
3. Preencher **Mensagem da campanha**, por exemplo uma comunicação sobre vencimento de convenção ou prazo de recolhimento.
4. Antes de confirmar, conferir os cards **Destinatários que receberão** e **Ignorados**.
5. Clicar em **Ver detalhes** para conferir quem será enfileirado.
6. Clicar em **Ver motivos** para conferir quem será ignorado e por quê.
7. Confirmar quantidade enfileirada.
8. Processar fila por botão ou worker disponível.
9. Abrir histórico da campanha e itens da fila.
10. Tentar criar novamente a mesma campanha com o mesmo template, filtros e mensagem antes de processar a fila.

**Resultado Esperado:**
- Campanha deve entrar em fila; criação não deve enviar tudo de forma síncrona.
- Cada acionamento manual de **Processar fila** deve respeitar o limite configurado em **E-mail e SMTP**. Filas maiores devem ser processadas em etapas ou por worker.
- O limite externo de envio por hora/dia depende do provedor SMTP do sindicato e não deve ser prometido pelo SindG.
- A mensagem preenchida na campanha deve entrar no local `{mensagem}` do template, sem exigir edição do template para cada comunicado.
- A campanha possui um único campo de mensagem; múltiplas ocorrências de `{mensagem}` no template repetem o mesmo conteúdo, não criam campos diferentes.
- Campanha igual ainda pendente deve ser bloqueada com mensagem amigável para evitar duplicidade de fila.
- Se o template antigo não possuir `{mensagem}`, o sistema deve anexar a mensagem ao final do corpo para evitar campanha vazia.
- Apenas destinatários com e-mail válido, elegíveis e sem opt-out devem entrar.
- A prévia deve mostrar os destinatários aptos em modal separado, sem ocupar o modal principal com listas longas.
- A prévia deve mostrar ignorados em modal separado com motivo claro, como ausência de e-mail válido, opt-out ou política de destinatário sem contato.
- As tabelas **Últimas campanhas**, **Ver detalhes** e **Ver motivos** devem usar paginação no padrão do sistema.
- Fila deve registrar `queued`, `sent`, `failed`, `skipped` ou status equivalente.
- E-mails exibidos em fila/log devem estar mascarados.
- Falhas SMTP devem registrar mensagem amigável e tentativa, sem revelar senha.
- Preferência de destinatário deve refletir na fila antes do envio.

#### 15.11. Opt-Out / Descadastro

**Ações:**
1. Abrir link de descadastro gerado por `{opt_out_url}`.
2. Confirmar descadastro.
3. Criar nova campanha com filtros que incluiriam o mesmo contribuinte.

**Resultado Esperado:**
- Opt-out deve registrar hash/e-mail mascarado.
- O destinatário descadastrado não deve entrar em novas campanhas.
- Descadastro deve ser idempotente.
- O sistema deve preservar prova mínima de descadastro sem expor e-mail completo indevidamente.

#### 15.12. Matriz de Permissões da Mala Direta

| Recurso | Permissão Esperada | Comportamento Sem Permissão |
| --- | --- | --- |
| Visualizar destinatários | `tenant.mailing.view` | Ocultar página ou retornar `403`. |
| Exportar CSV | `tenant.mailing.export` | Ocultar botão ou retornar `403`. |
| Imprimir etiquetas | `tenant.mailing.export` | Ocultar botão ou retornar `403`. |
| Gerenciar modelos de etiqueta | `tenant.mailing.export` ou permissão equivalente | Ocultar botão/modal ou bloquear endpoint. |
| Gerenciar templates de e-mail | `tenant.mailing.email` | Ocultar botão/modal ou bloquear endpoint. |
| Criar campanha | `tenant.mailing.email` | Ocultar botão ou bloquear com mensagem de permissão/SMTP. |
| Processar fila | Permissão de e-mail/rotina autorizada | Bloquear execução sem permissão. |

---

### Caso de Teste 17 — Institucional e Equipe

**Ator:** Admin Sindicato e Operador Sindicato  
**Tipo:** Perfil institucional, identidade visual, textos de boleto, SMTP e usuários do tenant

#### 17.1. Permissões Por Perfil

**Ações:**
1. Acessar **Configurações > Institucional e Equipe** como Admin Sindicato.
2. Repetir como Operador Sindicato.
3. Tentar acesso direto em `/app/institucional/`, `/api/settings/`, `/api/settings/profile/`, `/api/settings/boleto-template/` e `/api/settings/smtp/` com usuário sem permissão.

**Resultado Esperado:**
- Aba **Perfil do Sindicato** exige `tenant.settings.view` ou `tenant.settings.manage`.
- Escrita de perfil, identidade visual, textos de boleto e SMTP exige `tenant.settings.manage`.
- Aba **Equipe do Sindicato** exige permissão de visualização de usuários.
- Operador sem permissão institucional deve visualizar apenas abas autorizadas, normalmente **Equipe do Sindicato**.
- Dados sensíveis da entidade, SMTP e textos de boleto não devem aparecer para usuário sem permissão.
- Endpoint protegido deve retornar `403` amigável.

#### 17.2. Objetivo da Página e Ajuda

**Ações:**
1. Abrir a página.
2. Conferir abas disponíveis.
3. Abrir o modal **Ajuda**.

**Resultado Esperado:**
- A ajuda deve explicar quais dados são controlados pelo sindicato e quais são governança SHZ.
- Deve separar:
  - Perfil do Sindicato;
  - Boletos e Textos;
  - E-mail e SMTP;
  - Equipe do Sindicato.
- O modal deve seguir padrão visual global, com blur/sombra e sem `window.alert()`.

#### 17.3. Perfil do Sindicato — Identificação

**Ações:**
1. Abrir aba **Perfil do Sindicato**.
2. Conferir campos:
   - nome;
   - nome fantasia;
   - inscrição estadual;
   - código sindical;
   - CNPJ;
   - subdomínio;
   - vigência do acesso.
3. Tentar editar campos permitidos.
4. Tentar editar CNPJ, subdomínio e vigência.

**Resultado Esperado:**
- Nome, nome fantasia, IE e código sindical são editáveis por perfil autorizado.
- CNPJ deve ser somente leitura para o sindicato e controlado pela SHZ.
- Subdomínio é o endereço operacional do SindG e deve ser controlado pela SHZ.
- Vigência do acesso representa contrato/plano/trial e deve ser controlada pela SHZ.
- CGC, quando aparecer em documentos legados, deve ser tratado como nomenclatura antiga de CNPJ; no SindG usar CNPJ.

#### 17.4. Perfil do Sindicato — Endereço e Contato

**Ações:**
1. Preencher/alterar:
   - CEP;
   - logradouro;
   - número;
   - complemento;
   - bairro;
   - cidade;
   - UF;
   - telefone;
   - fax;
   - e-mail institucional;
   - e-mail de contribuições;
   - site.
2. Salvar.
3. Reabrir a página.

**Resultado Esperado:**
- Dados devem persistir.
- E-mail de contribuições deve ser usado em boletos e comunicações financeiras.
- Site deve ser tratado como site institucional, diferente do subdomínio operacional.
- Campos de contato devem validar formato básico e não aceitar valores claramente inválidos.

#### 17.5. Identidade Visual

**Ações:**
1. Enviar logo do sistema.
2. Enviar logo de relatórios.
3. Enviar logo de boletos.
4. Salvar e reabrir.
5. Conferir boleto/relatório quando aplicável.

**Resultado Esperado:**
- Logos devem aceitar apenas formatos permitidos.
- Preview deve atualizar após envio.
- Logo do sistema deve refletir na interface quando aplicável.
- Logo de relatórios deve refletir em relatórios impressos.
- Logo de boletos deve refletir no cabeçalho institucional do boleto.
- Logo bancária da ficha de compensação não é editada pelo tenant; é global SHZ por FEBRABAN.

#### 17.6. Módulos Ativos

**Ações:**
1. Conferir card/lista **Módulos Ativos**.
2. Comparar com sidebar e recursos contratados.

**Resultado Esperado:**
- Deve exibir features contratadas/ativas do tenant.
- Módulos não contratados não devem virar editáveis pelo sindicato.
- Alteração contratual deve ser governança SHZ, não edição direta do tenant.

#### 17.7. Boletos e Textos — Configuração Geral

**Ações:**
1. Abrir aba **Boletos e Textos**.
2. Selecionar template global de impressão.
3. Alterar cor principal.
4. Marcar/desmarcar:
   - logo no boleto;
   - código sindical;
   - e-mail de contribuições.
5. Editar texto institucional do cabeçalho.
6. Editar rodapé institucional.
7. Salvar.

**Resultado Esperado:**
- Templates estruturais devem vir do catálogo global da SHZ.
- Tenant pode escolher template aprovado e editar textos/identidade, mas não editar HTML/PHP estrutural.
- Cabeçalho institucional deve alimentar a parte superior do boleto.
- Rodapé institucional deve alimentar documentos quando template usar esse campo.
- Alterações devem refletir em segunda via/impressão de boleto.

#### 17.8. Boletos e Textos — Por Tipo de Contribuição

**Ações:**
1. Selecionar tipo de contribuição.
2. Editar:
   - texto antes da tabela;
   - texto de multa/juros após vencimento;
   - texto após a tabela;
   - chamada da tabela nas instruções bancárias.
3. Salvar.
4. Gerar/imprimir boleto do tipo selecionado.

**Resultado Esperado:**
- Textos por tipo devem ser usados no boleto do tipo correspondente.
- Chamada da tabela deve aceitar texto como `SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO`.
- Escritório não deve ser texto fixo configurável; deve vir automaticamente do vínculo do contribuinte.
- Valores/faixas não são editados aqui; continuam em **CCT e Tabelas de Valores**.
- Instruções curtas em Tipos de Contribuição continuam sendo instruções de cedente/banco, não substituem a carta institucional.

#### 17.9. E-mail e SMTP

**Ações:**
1. Abrir aba **E-mail e SMTP**.
2. Marcar/desmarcar:
   - liberar conta para enviar e-mail;
   - permitir uso pela Mala Direta.
3. Preencher:
   - nome da conta;
   - e-mail remetente;
   - responder para;
   - servidor SMTP;
   - porta;
   - criptografia;
   - autenticação;
   - usuário SMTP;
   - senha SMTP.
4. Salvar.
5. Clicar em **Testar conexão**.
6. Reabrir a configuração.

**Resultado Esperado:**
- SMTP deve ser por tenant.
- Teste deve retornar sucesso ou erro amigável.
- Senha SMTP nunca deve ser retornada pela API após salvar.
- Campo de senha vazio deve manter senha atual.
- Marcar remover senha deve limpar credencial salva.
- POP/IMAP/caixa de entrada não devem existir no SindG; respostas ficam no provedor de e-mail do sindicato.
- SMTP sem liberação para Mala Direta deve impedir campanhas digitais.

#### 17.10. Template de E-mail de Boleto e Destinatários

**Ações:**
1. Abrir aba **E-mail e SMTP**.
2. Localizar o card **Template de E-mail de Boleto**.
3. Preencher/alterar:
   - assunto padrão;
   - texto introdutório;
   - rótulo do botão;
   - assinatura.
4. Conferir a lista de variáveis aceitas:
   - `{contribuinte}`;
   - `{cnpj}`;
   - `{tipo_contribuicao}`;
   - `{exercicio}`;
   - `{vencimento}`;
   - `{valor}`;
   - `{protocolo}`;
   - `{sindicato}`;
   - `{link_segunda_via}`.
5. Selecionar **Destinatário dos boletos** como **Contribuinte** e salvar.
6. Selecionar **Destinatário dos boletos** como **Escritório de contabilidade** e salvar.
7. Configurar **E-mails do contribuinte**: e-mail 1, e-mail 2, e-mail 3 ou todos.
8. Configurar **E-mails do escritório**: contato principal, e-mail geral ou todos.
9. Marcar/desmarcar **Copiar contribuinte quando enviar ao escritório**.
10. No card **Mala Direta — Destinatário**, selecionar destinatário padrão e repetir as políticas.
11. Reabrir a página e conferir persistência.

**Resultado Esperado:**
- Template de boleto deve ser por tenant e usado no envio individual/lote de boletos.
- Variáveis devem ser substituídas no e-mail final; variável inexistente não deve quebrar o envio.
- Preferência **Contribuinte** deve direcionar boletos para o e-mail principal do contribuinte.
- Preferência **Contribuinte** deve respeitar a política escolhida: e-mail 1, e-mail 2, e-mail 3 ou todos.
- Preferência **Escritório de contabilidade** deve tentar contato principal/e-mail geral/todos os contatos do escritório conforme política e usar fallback para o contribuinte quando necessário.
- Cópia para contribuinte deve enviar também para os e-mails do contribuinte quando o destinatário principal for escritório.
- Preferência da Mala Direta deve ser salva separadamente da preferência de boleto.
- Alterações devem exigir `tenant.settings.manage` e registrar auditoria/log.
- Senhas SMTP, tokens e payloads sensíveis não devem aparecer nessa resposta.

#### 17.11. Equipe do Sindicato — Lista e Filtros

**Ações:**
1. Abrir aba **Equipe do Sindicato**.
2. Buscar por nome/e-mail.
3. Filtrar por perfil.
4. Conferir contagem de usuários.

**Resultado Esperado:**
- Lista deve exibir usuários do tenant logado.
- Super admins/usuários globais SHZ não devem aparecer na equipe do sindicato.
- Busca e filtro devem funcionar sem reload.
- Usuário de outro tenant não deve aparecer.

#### 17.12. Equipe do Sindicato — Criar/Editar Usuário

**Ações:**
1. Clicar em **+ Novo Usuário**.
2. Preencher nome, e-mail, senha e perfil.
3. Criar operador.
4. Criar admin sindicato, se perfil atual tiver permissão.
5. Editar usuário existente.
6. Verificar se existe editor de permissões individuais no painel do tenant.

**Resultado Esperado:**
- Criação deve respeitar limite de licenças do tenant.
- E-mail duplicado deve retornar mensagem amigável.
- Senha deve respeitar tamanho mínimo.
- Usuário sem permissão para criar admin não deve ver essa opção.
- Editar deve preservar dados não alterados.
- No painel do sindicato, permissões do operador devem seguir o perfil **Operador Sindicato** por padrão.
- Admin Sindicato não deve editar permissões finas de operadores nesta tela nesta fase.
- Ajustes finos por usuário, quando necessários, pertencem ao painel **SHZ Master > Sindicato > Usuários > Editar Permissões**, com auditoria.
- Se a SHZ aplicar override de permissão, o usuário precisa fazer novo login para a sessão receber permissões efetivas atualizadas.

#### 17.13. Equipe do Sindicato — Ações

| Ação | Resultado Esperado |
| --- | --- |
| Editar | Altera nome/e-mail/perfil permitido, com auditoria. |
| Ativar/Inativar | Alterna status, respeitando limite de usuários ativos. |
| Bloquear | Impede acesso do usuário, com auditoria. |
| Redefinir senha | Gera nova senha/fluxo definido, sem expor senha antiga. |

#### 17.14. Bloqueios Críticos

**Ações:**
1. Tentar gerenciar usuário de plataforma/global SHZ pela aba do sindicato.
2. Tentar criar usuário acima do limite contratado.
3. Tentar alterar perfil para papel não permitido.
4. Tentar acessar APIs de usuário sem permissão.

**Resultado Esperado:**
- Usuário de plataforma não pode ser gerido no painel do sindicato.
- Limite de usuários deve bloquear criação/reativação quando aplicável.
- Papel inválido deve retornar `422` amigável.
- Endpoint sem permissão deve retornar `403`.

#### 17.15. Matriz de Permissões Institucional e Equipe

| Recurso | Permissão Esperada | Comportamento Sem Permissão |
| --- | --- | --- |
| Ver Perfil do Sindicato | `tenant.settings.view` ou `tenant.settings.manage` | Ocultar aba ou retornar `403`. |
| Editar Perfil/Logos | `tenant.settings.manage` | Campos/botões de salvar ocultos ou bloqueados. |
| Editar Boletos e Textos | `tenant.settings.manage` | Aba/botão de salvar oculto ou endpoint `403`. |
| Editar SMTP/Testar conexão | `tenant.settings.manage` | Aba/botão oculto ou endpoint `403`. |
| Editar template/destinatário de e-mail | `tenant.settings.manage` | Cards/botões ocultos ou endpoint `403`. |
| Ver Equipe | Permissão de usuários | Ocultar aba ou retornar `403`. |
| Criar/editar usuários | Permissão de criação/atualização de usuários | Ocultar botão ou endpoint `403`. |
| Bloquear/redefinir senha | Permissões específicas de usuário | Ocultar ações ou endpoint `403`. |
| Editar permissões individuais de operador | SHZ Master com `shz.user.permissions.manage` | Não disponível para Admin Sindicato nesta fase. |

---

### Caso de Teste 18 — Cadastros Base: Abas, Ações e Regras Críticas

**Ator:** Admin Sindicato  
**Tipo:** Fluxo normal, dependências operacionais e permissões

#### 18.0. Permissões Por Perfil

**Ações:**
1. Acessar **Ferramentas > Cadastros Base** como Admin Sindicato.
2. Repetir o acesso como Operador Sindicato.
3. Se existir usuário sem permissão de visualização, tentar acessar `/app/master-data/` diretamente.

**Resultado Esperado:**
- A página não funciona igual para todos os perfis.
- Usuário com visualização deve conseguir consultar abas e registros.
- Usuário com permissão de gestão deve ver **+ Novo**, **Editar**, **Alternar status** e **Excluir**.
- Usuário sem gestão não deve ver botões transacionais.
- Endpoint de escrita deve retornar `403` quando acionado por usuário sem permissão.

#### 18.1. Navegação, Ajuda e Botão “+ Novo”

**Ações:**
1. Abrir o modal **Ajuda: Cadastros Base**.
2. Navegar por todas as abas:
   - Cidades;
   - CNAEs;
   - Regimes;
   - Portes;
   - Bancos;
   - Agências;
   - Contas;
   - Feriados;
   - Tipos de Contribuição.
3. Em cada aba, clicar em **+ Novo**.

**Resultado Esperado:**
- Ajuda deve explicar objetivo da página e orientar que valores/faixas ficam em **CCT e Tabelas de Valores**.
- **+ Novo** deve abrir o modal correto da aba ativa.
- Cancelar/fechar modal não deve alterar dados.
- Todas as abas devem manter busca/filtros funcionando sem recarregar a página.
- Tabelas devem usar botões compactos com tooltips.

#### 18.2. Matriz de Ações Comuns

| Ação | Abas Aplicáveis | Comportamento Esperado |
| --- | --- | --- |
| Novo | Todas as abas editáveis | Abre modal limpo da entidade selecionada. |
| Editar | Todas as abas editáveis | Abre modal preenchido e preserva dados não alterados. |
| Alternar status | Cidades, CNAEs, Regimes, Portes, Bancos, Agências, Contas e Tipos de Contribuição | Ativa/inativa sem apagar histórico. Itens inativos não devem aparecer em novos vínculos operacionais. |
| Excluir | Todas as abas editáveis, exceto quando protegido por dependência | Deve abrir confirmação e respeitar integridade. Registro usado por contribuinte, boleto, CCT, conta ou vínculo financeiro deve ser bloqueado com mensagem amigável. |
| Detalhes | Tipos de Contribuição | Abre modal somente leitura com enquadramento, conta, encargos e tabelas CCT relacionadas. |

#### 18.3. Cidades

**Ações:**
1. Abrir aba **Cidades**.
2. Buscar por município, UF, código IBGE e CEP de referência.
3. Criar cidade de teste.
4. Editar cidade.
5. Inativar cidade.
6. Tentar excluir cidade usada por contribuinte, feriado ou outra dependência.

**Resultado Esperado:**
- Cidade deve conter município, UF, código IBGE opcional e CEP de referência opcional.
- Cidade ativa deve aparecer em selects de Contribuintes e Feriados.
- Cidade inativa não deve aparecer em novos cadastros operacionais.
- Cidade em uso deve ter exclusão bloqueada.

#### 18.4. CNAEs

**Ações:**
1. Abrir aba **CNAEs**.
2. Buscar por código e descrição.
3. Criar CNAE com código e descrição.
4. Editar CNAE.
5. Inativar CNAE.
6. Tentar excluir CNAE usado em contribuinte.

**Resultado Esperado:**
- Código CNAE deve manter máscara/formato esperado.
- CNAE ativo deve aparecer em CNAE principal e secundários do contribuinte.
- CNAE inativo não deve aparecer em novos vínculos.
- CNAE em uso deve ter exclusão bloqueada.

#### 18.5. Regimes e Portes

**Ações:**
1. Abrir aba **Regimes**.
2. Criar, editar, inativar e tentar excluir regime em uso.
3. Abrir aba **Portes**.
4. Criar ou editar um porte preenchendo **Ordem de impressão**.
5. Inativar e tentar excluir porte em uso.
6. Confirmar reflexo em Contribuintes, Tipos de Contribuição, CCT e tabela impressa do boleto.

**Resultado Esperado:**
- Regimes e Portes ativos devem alimentar o enquadramento do contribuinte.
- Regimes e Portes também podem restringir Tipos de Contribuição.
- Porte participa da CCT em tipos com cálculo fixo por porte.
- A ordem de impressão do porte deve controlar a sequência da tabela no boleto; exemplo esperado: MEI, ME, EPP, DEMAIS.
- Item inativo não deve aparecer em novos vínculos.
- Item em uso deve ter exclusão bloqueada.

#### 18.6. Bancos

**Ações:**
1. Abrir aba **Bancos**.
2. Buscar por nome e código FEBRABAN.
3. Criar banco de teste com FEBRABAN de 3 dígitos.
4. Confirmar que a logo do banco é apenas exibida/derivada pelo FEBRABAN, sem edição pelo tenant.
5. Editar banco.
6. Inativar banco.
7. Tentar excluir banco com agência vinculada.

**Resultado Esperado:**
- FEBRABAN deve ser obrigatório e coerente com o banco.
- Logo bancária é configuração global da SHZ; o tenant não deve editar logo de banco em Cadastros Base.
- Boleto deve usar a logo global/fallback pelo código FEBRABAN.
- Banco inativo não deve aparecer para novas agências ou integrações operacionais.
- Banco com agência vinculada deve bloquear exclusão.
- O sistema deve evitar combinações bancárias incoerentes em fluxos de API/CNAB, como usar provider de um banco com FEBRABAN de outro.

#### 18.7. Agências

**Ações:**
1. Abrir aba **Agências**.
2. Buscar por banco, agência, nome, contato ou telefone.
3. Criar agência vinculada a banco ativo.
4. Preencher agência, dígito, nome, contato e telefone.
5. Editar agência.
6. Inativar agência.
7. Tentar excluir agência com conta vinculada.

**Resultado Esperado:**
- Agência representa unidade física/comercial do banco.
- Agência não deve armazenar convênio, carteira, variação ou sequenciais de boleto.
- Contato e telefone são dados comerciais da agência.
- Agência inativa não deve aparecer para novas contas.
- Agência com conta vinculada deve bloquear exclusão.
- Para QA bancário, criar ou conferir ao menos uma agência BB e uma agência Sicoob quando o tenant novo ainda não tiver massa bancária.

#### 18.8. Contas Bancárias

**Contexto:** contas ficam em **Cadastros Base > Contas**. A agência é unidade física/comercial; a conta é o contrato operacional/financeiro usado por Tipos de Contribuição, Boletos, API, CNAB e Bolepix.

**Perfis:** Admin Sindicato pode criar, editar, inativar e excluir quando não houver dependência. Operador sem permissão de escrita deve visualizar conforme permissão do módulo, mas não deve conseguir alterar dados financeiros ou parâmetros bancários.

**Massa mínima para QA API:** Banco do Brasil `001` e Sicoob `756` já vêm cadastrados em Bancos. O QA deve cadastrar/conferir as agências e contas correspondentes antes de configurar credenciais em **Configurações > Contas Bancárias**.

##### 18.8.1. Lista, Busca e Ações

**Ações:**
1. Abrir aba **Contas**.
2. Buscar por conta, banco, finalidade, convênio ou carteira.
3. Conferir colunas/resumo da lista:
   - banco/agência;
   - número/dígito da conta;
   - tipo;
   - finalidade interna;
   - convênio/carteira;
   - status de registro bancário;
   - Bolepix;
   - status ativo/inativo;
   - ações.
4. Conferir badges/indicadores:
   - Sem registro bancário;
   - Bolepix;
   - Sem uso;
   - status ativo/inativo.
5. Abrir **Nova Conta**.
6. Abrir **Detalhes**, quando disponível.
7. Editar conta existente.
8. Inativar conta.
9. Tentar excluir conta com vínculo operacional.

**Resultado Esperado:**
- Conta guarda parâmetros financeiros e de integração, não a agência.
- Busca deve localizar pela informação operacional útil ao usuário.
- Botões devem seguir o padrão visual do SindG: ícones compactos, tooltip e sem ações textuais longas dentro da tabela.
- Detalhes deve mostrar os dados completos sem permitir alteração acidental.
- Inativar conta deve preservar histórico.
- Conta com boletos, tipos de contribuição, remessas, retornos, API ou conciliações associadas deve ter exclusão protegida.

##### 18.8.2. Cadastro Básico da Conta

**Ações:**
1. Criar conta vinculada a agência ativa.
2. Preencher:
   - agência;
   - número da conta;
   - dígito;
   - tipo;
   - finalidade interna.
3. Testar tipos:
   - Conta corrente;
   - Aplicações;
   - Sem uso.

**Resultado Esperado:**
- Agência deve pertencer ao mesmo tenant e estar ativa.
- Número da conta deve aceitar apenas formato seguro para conta bancária.
- **Finalidade interna** não é Tipo de Contribuição; o vínculo arrecadatório fica em **Tipos de Contribuição**.
- Tipo **Conta corrente** deve ser o padrão operacional.
- Tipo **Aplicações** deve existir para paridade com legado/histórico, mas não deve ser usado indevidamente em emissão.
- Tipo **Sem uso** deve exibir aviso e não aparecer em novos vínculos operacionais.
- Trocar o tipo para **Sem uso** deve deixar claro que a conta fica preservada para histórico, mas fora de novos fluxos financeiros.
- O modal deve separar visualmente dados básicos, integração bancária, Bolepix e status, evitando misturar agência física com contrato bancário.

##### 18.8.3. Integração Bancária e Sequenciais

**Ações:**
1. Preencher:
   - convênio/código beneficiário;
   - carteira;
   - variação;
   - taxa de boleto;
   - próximo lote;
   - próximo boleto.
2. Salvar.
3. Tentar informar sequenciais `0`, negativos, texto ou vazio.
4. Editar novamente e conferir persistência.

**Resultado Esperado:**
- Convênio, carteira, variação e sequenciais pertencem à conta, não à agência.
- Convênio deve ser entendido como código cedente/beneficiário/contrato conforme nomenclatura do banco.
- Sequenciais de lote/boleto devem aceitar apenas inteiros positivos.
- Próxima remessa/instrução é usada como sequencial bancário da conta quando CNAB for aplicável.
- Próximo boleto/nosso número deve ser consumido de forma transacional em emissão/remessa/API quando aplicável.
- Taxa de boleto deve permanecer dado operacional da conta, sem substituir valores da CCT.
- Edição manual de sequenciais deve ser tratada como operação sensível: precisa salvar, auditar e não pode aceitar valor inválido.

##### 18.8.4. Registro Bancário

**Ações:**
1. Alternar **Registrar boletos desta conta no banco**.
2. Salvar conta com registro habilitado.
3. Salvar conta com registro desabilitado.
4. Tentar gerar boleto/remessa usando conta sem registro bancário habilitado.

**Resultado Esperado:**
- Conta com registro habilitado pode ser usada para registro bancário/API/CNAB quando demais parâmetros estiverem válidos.
- Conta sem registro bancário deve impedir remessa/API de registro.
- Conta sem registro bancário ainda pode existir para histórico, consulta, conferência ou uso futuro, mas não deve gerar registro bancário.
- A interface deve exibir indicação clara de **Sem registro bancário**.
- O bloqueio deve ser operacional e amigável, sem erro PHP ou JSON técnico.

##### 18.8.5. Bolepix

**Ações:**
1. Ativar Bolepix.
2. Informar tipo da chave Pix.
3. Informar chave Pix.
4. Informar expiração.
5. Salvar.
6. Tentar salvar Bolepix com chave vazia ou incompatível com o tipo.
7. Gerar boleto por conta com Bolepix habilitado.

**Resultado Esperado:**
- Bolepix só deve ser usado quando conta estiver habilitada e com chave Pix válida para o tipo informado.
- Validação de chave deve ser leve, mas impedir valores claramente inválidos.
- Boleto emitido por conta com Bolepix deve solicitar QR/copia-e-cola ao provider quando o banco suportar.
- Falha do Pix não deve apagar boleto já registrado; deve aparecer como erro amigável/log.
- Segunda via e impressão só devem exibir QR Code/copia-e-cola quando o banco retornar dados Pix válidos.
- A chave Pix é dado operacional do tenant e deve ser protegida contra exposição indevida em telas públicas.

##### 18.8.6. Segurança FEBRABAN, Provider e API

**Ações:**
1. Conferir banco/agência vinculados à conta.
2. Tentar associar integração/provider de banco diferente do FEBRABAN da conta.
3. Testar com Sicoob, BB ou Caixa quando houver dados de homologação.
4. Tentar usar conta de banco sem provider habilitado.

**Resultado Esperado:**
- O sistema deve impedir combinação incoerente, como conta FEBRABAN `756` usando provider BB.
- Sicoob deve usar provider Sicoob; BB deve usar provider BB; Caixa SIGCB deve ficar separado de Caixa SITCS.
- Credenciais bancárias ficam fora de Cadastros Base; conta guarda parâmetros do contrato bancário.
- Erros bancários devem usar mensagens amigáveis e logs mascarados.
- Logo bancária continua global da SHZ e deriva do FEBRABAN; o tenant não deve editar logo de banco nesta aba.

##### 18.8.6.1. Configurações — Integrações Bancárias

**Ações:**
1. Acessar **Configurações > Contas Bancárias** como Admin Sindicato ou SHZ Master em Modo Suporte.
2. Conferir que apenas contas ativas e operacionais aparecem para configuração API.
3. Selecionar conta Sicoob/FEBRABAN `756`.
4. Confirmar que o provider disponível/esperado é Sicoob API.
5. Selecionar conta BB/FEBRABAN `001`.
6. Confirmar que o provider disponível/esperado é Banco do Brasil API.
7. Configurar ambiente `sandbox`.
8. Informar credenciais de sandbox do banco, sem registrar segredo no roteiro.
9. Para BB Extratos, usar a conta separada de extrato e configurar `statement_oauth_scope = extrato-info`.
10. Clicar em **Testar conexão**.
11. Repetir teste com provider incompatível, escopo vazio/inválido ou credencial inválida.

**Resultado Esperado:**
- A tela deve impedir provider incompatível com o FEBRABAN.
- Teste de conexão válido deve marcar credencial como ativa.
- Falha de escopo, credencial, DNS, janela de processamento ou indisponibilidade bancária deve retornar mensagem amigável.
- O usuário não deve ver `client_secret`, token, certificado, cURL cru, stack trace ou JSON bruto do banco.
- Conta BB de Extrato deve servir para Arrecadação > Extrato Bancário, mas não para Tipos de Contribuição/Boletos.
- Conta BB de Cobrança deve servir para registro de boleto, mas não precisa ser a mesma usada para extrato.
- Logs técnicos devem ser gravados em `bank_api_logs` com dados sensíveis mascarados.

##### 18.8.7. Uso em Tipos de Contribuição e Boletos

**Ações:**
1. Criar/editar Tipo de Contribuição.
2. Conferir lista de contas disponíveis.
3. Verificar se conta `unused`, inativa ou sem registro indevido aparece.
4. Gerar boleto para tipo vinculado à conta.

**Resultado Esperado:**
- Tipos de Contribuição devem listar apenas contas operacionais elegíveis.
- Conta `unused` não deve aparecer para novos vínculos.
- Conta inativa não deve aparecer para novos vínculos.
- Boleto gerado deve herdar conta, banco, convênio, carteira, sequenciais e Bolepix conforme configuração.
- Alterar a conta vinculada a um Tipo de Contribuição só deve afetar novas emissões; boletos já emitidos preservam a conta histórica usada na geração.

##### 18.8.8. CNAB e Contingência

> Fluxo legado. Para o estado atual do produto, validar Sicoob por API e Caixa SITCS pela aba **Guias Caixa**.

**Ações:**
1. Para fluxo atual, abrir **Boletos > Guias Caixa**; validar a aba antiga de CNAB apenas em ambiente legado/controlado.
2. Selecionar conta configurada.
3. Tentar gerar remessa.
4. Tentar gerar instrução bancária.

**Resultado Esperado:**
- CNAB deve aceitar apenas conta compatível, ativa, com registro habilitado e parâmetros obrigatórios.
- Banco/FEBRABAN deve direcionar provider CNAB correto.
- Sequenciais devem incrementar apenas quando arquivo for gerado com sucesso dentro da transação.
- Conta sem uso, aplicação ou sem registro não deve gerar arquivo operacional.
- Se o banco não tiver provider CNAB implementado/testado, a UI deve informar indisponibilidade em vez de gerar arquivo parcial.

##### 18.8.9. Bloqueios e Auditoria

**Ações:**
1. Criar conta.
2. Editar conta.
3. Inativar conta.
4. Tentar excluir conta vinculada a tipo, boleto, remessa, retorno, extrato ou conciliação.
5. Verificar logs/auditoria.

**Resultado Esperado:**
- Create/update/status devem registrar auditoria/log quando aplicável.
- Exclusão de conta em uso deve ser bloqueada com mensagem amigável.
- Alteração de sequenciais deve ficar rastreável.
- Nenhuma ação deve expor credenciais bancárias, tokens ou certificados.

##### 18.8.10. Matriz de Elegibilidade

| Cenário | Deve Aparecer em Tipo de Contribuição | Deve Registrar via API/CNAB | Deve Permitir Bolepix |
| --- | --- | --- | --- |
| Conta corrente ativa, registro habilitado e provider compatível | Sim | Sim | Sim, se Bolepix ativo e válido |
| Conta corrente ativa, registro desabilitado | Conforme uso interno, mas sem registro bancário | Não | Não para registro bancário |
| Conta tipo Aplicações | Não para emissão operacional, salvo regra futura documentada | Não | Não |
| Conta tipo Sem uso | Não | Não | Não |
| Conta inativa | Não | Não | Não |
| Conta com FEBRABAN diferente do provider selecionado | Não deve ser combinada | Não | Não |

#### 18.9. Feriados

**Ações:**
1. Abrir aba **Feriados**.
2. Filtrar por ano, cidade, escopo e busca textual.
3. Confirmar que o select de cidade possui busca.
4. Criar feriado municipal para cidade da base.
5. Editar feriado municipal manual.
6. Excluir feriado municipal manual.
7. Visualizar feriado nacional.
8. Testar banner **Replicar ano anterior**, quando aparecer.

**Resultado Esperado:**
- Feriados nacionais devem aparecer como somente leitura.
- Feriados municipais devem ser tenant-scoped e editáveis quando manuais.
- Feriado municipal deve valer somente para a cidade selecionada; não pode afetar boletos de outras cidades.
- Após criar/editar/excluir feriado, o calendário de cálculo deve refletir a alteração.
- Replicação do ano anterior deve copiar feriados municipais faltantes e pedir revisão das datas.
- Filtros devem funcionar sem reload e sem `window.alert()`.

#### 18.10. Tipos de Contribuição

**Ações:**
1. Abrir aba **Tipos de Contribuição**.
2. Confirmar alerta de ajuda apontando valores/faixas para **CCT**.
3. Buscar por descrição, conta, regime ou porte.
4. Clicar em **Detalhes**.
5. Criar tipo de contribuição.
6. Passar pelas etapas do modal:
   - Básico & Financeiro;
   - Enquadramento;
   - Boleto.
7. Na etapa **Enquadramento**, marcar a opção **Ativar este tipo nos contribuintes elegíveis ao salvar** em um teste controlado.
8. Editar tipo existente.
9. Usar a ação **Aplicar aos contribuintes elegíveis** na tabela.
10. Usar a ação **Remover dos contribuintes** em massa, validando confirmação.
11. Alternar status.
12. Tentar excluir tipo em uso.
13. Clicar em **Ir para CCT** no detalhe.

**Resultado Esperado:**
- Tipos de Contribuição devem configurar definição, conta bancária, periodicidade, estratégia de cálculo, certificado, enquadramento, encargos e instruções bancárias.
- Valores, faixas, alíquotas, parcelas e vencimentos não devem ser editados aqui; ficam em **CCT**.
- Quando regimes/portes não forem selecionados, significa sem restrição; novos regimes/portes ativos também ficam elegíveis.
- A opção **Ativar este tipo nos contribuintes elegíveis ao salvar** deve criar vínculos em `company_contribution_types` para contribuintes ativos que respeitam os filtros de regime/porte.
- A ação **Aplicar aos contribuintes elegíveis** deve ativar o tipo em massa sem criar boletos automaticamente.
- A ação **Remover dos contribuintes** deve desativar o vínculo futuro sem alterar boletos já gerados.
- Ações em massa devem usar modal de confirmação, toast com contagem de afetados, auditoria e log técnico.
- Detalhes deve mostrar conta, restrições, encargos e tabelas CCT relacionadas.
- A lista **Valores CCT cadastrados** no detalhe deve ficar recolhida por padrão; o filtro de exercício deve seguir o padrão de select com busca e o filtro de status deve permitir separar ativas/inativas.
- Ao criar novo regime ou porte, tipos sem restrição passam a incluí-lo automaticamente; tipos com restrição explícita devem exigir revisão manual e exibir aviso consultivo.
- Percentuais de multa e juros devem ser usados para cálculo de encargos; instruções de boleto são texto operacional.
- Tipo inativo não deve aparecer como nova opção de geração/vínculo.
- Tipo em uso por boleto/CCT deve ter exclusão protegida.

---

### Caso de Teste 19 — Importação CSV e LGPD

**Ator:** Admin Sindicato  
**Tipo:** Fluxo assistido e proteção de dados

#### 19.1. Importação Assistida

**Ações:**
1. Acessar **Cadastros > Importação CSV**.
2. Baixar modelos simples, completos, **Contribuintes - legado** e **Escritórios - legado/certificados**.
3. Clicar em **Ver colunas esperadas** e conferir se o helper mostra os cabeçalhos aceitos.
4. Validar upload de arquivo de teste.
5. Confirmar preview/saneamento antes de aplicar.
6. Verificar mensagens de erro para colunas ausentes ou dados inválidos.

**Resultado Esperado:**
- Importação deve exigir confirmação antes de alterar base.
- Erros devem apontar linha/coluna quando possível.
- CPF/CNPJ/e-mail/telefone devem ser tratados conforme política LGPD.
- Dados de outro tenant não devem ser acessíveis.
- O preview deve separar criados, atualizados, rejeitados e pendências/avisos de saneamento.
- O formato legado de contribuintes deve aceitar colunas `ATIVO`, `CODIGO`, `NOME`, `CGC`, `EMAIL1`, `EMAIL2`, `EMAIL3`, `ESCRITORIO`, `ESCRIT_NOME` e `TPEMPRESA_DESCRICAO`.
- `CODIGO` do contribuinte deve ser preservado em coluna própria, não em observações.
- `ESCRITORIO` deve vincular pelo código legado do escritório quando existir.
- O formato legado/certificados de escritórios deve aceitar `codigo`, `nome`, `fantasia`, `email`, `email2`, `email3`, `endereco`, `bairro`, `cep`, `cidade`, `cidade_nome`, `uf`, `fone`, `fax`, `responsavel`.

#### 19.2. Migração Legado — CNPJ Zerado, Inválido ou Duplicado

**Contexto:**
Algumas bases legadas podem conter contribuintes com CNPJ `00.000.000/0000-00`, documentos inválidos ou CNPJs duplicados. Esses registros devem ser tratados como pendência de saneamento, não como cadastro válido.

**Ações:**
1. Preparar CSV de teste com:
   - contribuinte com CNPJ `00.000.000/0000-00`;
   - contribuinte com CNPJ inválido;
   - dois contribuintes com o mesmo CNPJ válido;
   - contribuinte com CNPJ válido já existente na base.
2. Enviar o arquivo para preview.
3. Conferir classificação de cada linha.
4. Tentar aplicar a importação.

**Resultado Esperado:**
- CNPJ zerado ou com dígito verificador incorreto, quando único, deve entrar em modo saneamento com aviso e `quality_flags`.
- CNPJ duplicado dentro do mesmo tenant não deve criar dois contribuintes ativos.
- CNPJ já existente deve ser tratado como atualização do contribuinte existente, quando o fluxo de importação estiver nesse modo.
- Linhas com erro crítico, como CNPJ ausente ou duplicado no arquivo, devem permanecer fora da tabela oficial `companies`.
- O sistema deve orientar saneamento manual, por exemplo:
  - confirmar se o registro era empresa sem CNPJ;
  - corrigir o CNPJ real;
  - transformar o registro em pessoa física/escritório quando for o caso;
  - mesclar duplicidades quando forem a mesma empresa.
- Nenhum registro deve ser importado com CNPJ falso gerado apenas para “vencer” validação.
- O relatório de preview deve permitir que o auditor entregue a lista de pendências ao sindicato antes da virada de base.

**Observação de Homologação:**
O SindG usa CNPJ como identificador forte do contribuinte. Ocorrências legadas como `00.000.000/0000-00` normalmente indicam dado ausente, cadastro provisório ou erro operacional do usuário no sistema antigo. A migração deve preservar a rastreabilidade por `quality_flags` e observações, sem tratar esse valor como documento saneado.

#### 19.3. Exportação CSV Personalizada

**Ações:**
1. Acessar **Cadastros > Importação CSV**.
2. Na área **Exportar Dados**, selecionar **Contribuintes - completo**.
3. Marcar apenas algumas colunas, como `Contribuinte`, `CNPJ`, `Email Principal` e `Escritório`.
4. Baixar CSV.
5. Salvar um preset chamado `Sistema externo QA`.
6. Selecionar o preset e baixar novamente.

**Resultado Esperado:**
- O CSV deve conter somente as colunas marcadas.
- O preset deve aparecer no select de presets do mesmo tipo.
- O preset deve ser tenant-scoped; outro tenant não deve visualizá-lo.
- A exportação padrão continua funcionando quando nenhum preset/coluna é escolhido.

#### 19.4. REPIS Gatekeeper

**Ator:** Admin Sindicato e Operador com permissões específicas  
**Tipo:** Conformidade, validação e bloqueio por permissão

**Permissões Envolvidas:**
- `tenant.feature.repis` — Módulo REPIS contratado.
- `tenant.repis.view` — Visualizar painel REPIS.
- `tenant.repis.validate` — Validar contribuinte ou exercício.
- `tenant.repis.override` — Alterar decisão manualmente com justificativa.

**Ações:**
1. Acessar **Ferramentas/Conformidade > REPIS Gatekeeper** com Admin Sindicato.
2. Conferir cards de resumo:
   - Total;
   - Aptos;
   - Inaptos;
   - Não validados;
   - Overrides.
3. Usar o campo pesquisável **Exercício** e carregar outro ano disponível.
4. Configurar **Portes elegíveis** e salvar regra com usuário que possua `tenant.repis.override`.
5. Usar filtros de busca, status e porte.
6. Abrir **Detalhes** de um contribuinte.
7. Validar um contribuinte individual.
8. Validar o exercício inteiro.
9. Aplicar **Override REPIS** em uma autorização já existente, preenchendo status e justificativa.
10. Tentar aplicar override com justificativa vazia.
11. Entrar com Operador que possua apenas `tenant.repis.view`.
12. Conferir que o Operador visualiza lista/detalhes, mas não consegue validar, salvar regra ou aplicar override.
13. Desativar a feature REPIS em ambiente controlado e tentar acesso por URL direta `/app/repis/`.

**Resultado Esperado:**
- A página deve respeitar feature flag e permissões; URL direta sem feature/permissão deve retornar bloqueio `403`.
- Cards devem refletir o exercício carregado.
- **Não validados** significa que ainda não existe snapshot REPIS salvo para o contribuinte naquele exercício. Após validar individualmente ou usar **Validar exercício**, o status deve passar para **Apto** ou **Inapto** conforme as regras.
- O botão **Validar exercício** executa a validação em lote para todos os contribuintes do exercício selecionado; o operador não deve precisar validar empresa por empresa em bases grandes.
- A primeira seção da tela é de **Regra e exercício REPIS**; ela define o exercício avaliado e os portes elegíveis. A segunda seção é de **Consulta de solicitações**; ela apenas filtra a lista por CNPJ, status e porte.
- Filtros não alteram dados, apenas a visualização.
- Detalhes devem mostrar snapshot de critérios, contribuições obrigatórias e pendências.
- Quando uma contribuição obrigatória estiver em débito, o detalhe deve apontar o boleto relacionado com protocolo, status, vencimento, valor, valor pago e ação operacional.
- Boletos `open` ou `partial` devem oferecer botão direto para impressão/segunda via, permitindo ao sindicato encaminhar o boleto ao contribuinte sem fazer nova busca.
- Validação individual e em lote devem registrar auditoria e log técnico.
- Override exige justificativa, muda status para apto/inapto por override e registra auditoria.
- Justificativas devem orientar uso de fatos operacionais e não dados pessoais sensíveis.
- Operador consultivo não deve ver botões de validação, salvar regra ou override.
- Ações devem usar ícones/tooltips, toasts e nenhum `window.alert()`.

---

### Caso de Teste 20 — SHZ Master: Providers e Templates Globais

**Ator:** SHZ Master  
**Tipo:** Administração global

**Permissões Envolvidas:**
- `panel.shz.access` — Acessar painel SHZ e configurações globais da plataforma.

**Ações:**
1. Logar como SHZ Master.
2. Acessar painel SHZ.
3. Confirmar que a sidebar SHZ exibe os grupos:
   - Gestão SHZ;
   - Plataforma.
4. Abrir **Plataforma > Integrações Bancárias**.
5. Verificar se a tela carrega sem erro `404` ou `500`.
6. Validar a seção **Providers disponíveis**:
   - listar Sicoob, Banco do Brasil e Caixa quando cadastrados;
   - exibir status habilitado/desabilitado;
   - exibir link do portal, label do link e documentação;
   - abrir modal **Editar Provider** pelo botão de ação.
7. No modal **Editar Provider**, alterar em ambiente controlado:
   - status habilitado/desabilitado;
   - URL do portal;
   - label do link;
   - URL de documentação.
8. Confirmar que provider inválido não pode ser salvo por payload manual.
9. Confirmar que não existe criação livre de provider bancário por UI: provider novo exige implementação PHP, mapeamento FEBRABAN e homologação.
10. Validar a seção **Logos globais por FEBRABAN**:
   - confirmar FEBRABAN `001`, `756` e `104`;
   - confirmar que BB e Sicoob exibem SVG quando disponível;
   - confirmar que Caixa pode aparecer como “Sem SVG — exibe texto” enquanto não houver logo bundled;
   - confirmar que tenant não possui botão para editar logo bancária.
11. Usar **Nova logo** em ambiente controlado:
    - cadastrar FEBRABAN com 3 dígitos;
    - informar nome do banco;
    - informar caminho existente em `/assets/img/banks/` ou deixar vazio para fallback textual;
    - confirmar rejeição de caminho inexistente ou fora de `/assets/img/banks/`.
12. Validar a seção **Templates globais de boleto**:
    - listar template, arquivo, status, padrão e ações;
    - clicar em **Novo template**;
    - informar chave de template que possua arquivo físico em `views/boletos/templates/{chave}.php`;
    - abrir modal **Editar Template de Boleto**;
    - editar nome/descrição/status;
    - marcar um template como padrão global em ambiente controlado;
    - confirmar que apenas um template fica como padrão global.
13. Confirmar que o endpoint `/admin/shz/api/boleto-templates` retorna JSON válido.
14. Confirmar que o endpoint `/admin/shz/api/provider-settings` retorna JSON válido.
15. Confirmar que o endpoint `/admin/shz/api/bank-logos` retorna JSON válido.
16. Validar nomenclatura dos providers:
   - Sicoob API;
   - Banco do Brasil API;
   - Caixa WebService SIGCB;
   - Caixa Guias SITCS CNAB240 quando exibido no contexto de conta/remessa, não como REST/OAuth.
17. Tentar acessar `/admin/shz/provider-settings/` com usuário `admin_sindicato` ou `operador_sindicato`.

**Resultado Esperado:**
- A sidebar SHZ deve estar no mesmo padrão visual da sidebar tenant.
- A tela **Integrações Bancárias — Providers** deve carregar providers, logos globais por FEBRABAN e templates globais.
- Providers globais devem refletir tecnologia real: Caixa não deve ser descrita como REST/OAuth quando o trilho é SIGCB SOAP/XML; Guias SITCS devem aparecer como fluxo CNAB/manual da conta Caixa.
- Desabilitar provider deve ocultar a opção para tenants, sem apagar contas ou credenciais já existentes.
- Links externos devem abrir em nova aba com `rel="noopener"`.
- URLs vazias devem ser aceitas como ausência de link, não como erro.
- Provider inválido deve retornar `422` amigável.
- Provider novo não deve ser tratado como simples cadastro: sem código implementado, o sistema não deve prometer operação bancária.
- Logos bancárias são globais, versionadas pela SHZ e cadastradas por FEBRABAN; tenant não edita logo bancária.
- Logo com caminho inexistente ou fora de `/assets/img/banks/` deve retornar erro amigável.
- Templates globais devem ser controlados pela SHZ.
- Tenant apenas escolhe template aprovado, sem editar HTML/PHP de boleto.
- Template marcado como padrão global deve desmarcar os demais.
- Template sem arquivo físico em `views/boletos/templates/{chave}.php` deve ser rejeitado com mensagem amigável.
- Erro `404` em `/admin/shz/api/boleto-templates` ou `/admin/shz/api/provider-settings` reprova este caso.
- Usuário sem perfil SHZ deve receber bloqueio `403` ao forçar URL direta.
- Alterações devem gerar auditoria e usar toast, sem `window.alert()`.

---

### Caso de Teste 21 — SHZ Master: Criação de Sindicato

**Ator:** SHZ Master  
**Tipo:** Fluxo administrativo global

**Ações:**
1. Logar como SHZ Master.
2. Acessar **Gestão SHZ > Sindicatos**.
3. Conferir os cards de resumo:
   - Total de Sindicatos;
   - Ativos;
   - Suspensos;
   - Em Suporte.
4. Usar o campo **Buscar sindicato** por nome, CNPJ e subdomínio.
5. Usar o filtro de status **Todos / Ativos / Suspensos**.
6. Conferir os botões de ação por linha:
   - **Detalhes**;
   - **Acessar painel / Modo Suporte**.
7. Clicar em **Novo Sindicato**.
8. Preencher:
   - nome do sindicato;
   - CNPJ;
   - subdomínio;
   - limites de usuários/contribuintes, deixando em branco quando o contrato for ilimitado;
   - administrador inicial do sindicato;
   - módulos ativos.
9. Apagar o CNPJ e informar outro CNPJ válido antes de salvar.
10. Salvar.

**Resultado Esperado:**
- A listagem deve ser tenant-global da SHZ, não limitada a um sindicato.
- Cards, busca e filtro devem atualizar a visualização sem reload total.
- Botão **Detalhes** deve abrir a página do sindicato selecionado.
- Botão **Acessar painel** deve iniciar Modo Suporte com banner claro no topo.
- CNPJ válido deve acionar consulta BrasilAPI e sugerir nome oficial quando disponível.
- Ao trocar o CNPJ antes de salvar, o sistema deve limpar sugestão anterior e consultar o novo documento.
- Sindicato deve ser criado como tenant separado.
- Admin inicial deve ser criado com perfil `admin_sindicato`.
- Módulos marcados devem aparecer como features do tenant.
- Limite de usuários em branco deve ser tratado como **usuários ilimitados**.
- Limite de contribuintes em branco deve ser tratado como **contribuintes ilimitados**.
- CNPJ/subdomínio duplicados ou inválidos devem gerar mensagem amigável.
- A criação deve registrar auditoria/log técnico.

**Configurações padrão ao criar tenant novo:**

| Área | Padrão esperado |
|---|---|
| Status do sindicato | Criado como **ativo**. |
| Validade contratual | `NULL`, exibida como **Vitalício** até a SHZ definir vencimento. |
| Limite de usuários | Campo inicia com `10`; se ficar em branco, persiste como ilimitado. |
| Limite de contribuintes | Campo inicia com `100`; se ficar em branco, persiste como ilimitado. |
| Admin inicial | Criado ativo com perfil `admin_sindicato`, vinculado ao novo `tenant_id`. |
| Features marcadas por padrão | Contribuintes, Escritórios, Cadastros Base, Mala Direta, Arrecadação, Boletos, Relatórios e CCT. |
| Dependências internas padrão | Ao salvar, Cadastros Base grava também `regions`, `cnaes` e `contribution_types` para manter municípios/base, CNAEs e tipos disponíveis. |
| Feature REPIS | Desmarcada por padrão, deve ser contratada/ativada explicitamente. |
| Features Documentos/Auditoria | Desmarcadas por padrão, devem ser contratadas/ativadas explicitamente quando o módulo estiver em uso. |
| Regimes iniciais | `Simples Nacional` e `Indefinido`. |
| Portes iniciais | `MEI`, `ME`, `EPP`, `DEMAIS` e `INDEF`. |
| Bancos iniciais | Banco do Brasil `001` e Sicoob `756`, com logo global derivada do FEBRABAN. |

**Validações negativas obrigatórias:**
1. Tentar criar sindicato com CNPJ inválido.
2. Tentar criar sindicato com CNPJ já existente.
3. Tentar criar sindicato com subdomínio já existente.
4. Tentar criar sindicato com e-mail de admin já existente.
5. Tentar salvar sem nome, CNPJ, subdomínio, admin ou senha inicial.
6. Tentar marcar **Boletos** e desmarcar **CCT**.
7. Tentar marcar **Contribuintes** e desmarcar **Cadastros Base**.
8. Tentar marcar **Arrecadação** e desmarcar **Boletos**.

**Resultado Esperado das Validações Negativas:**
- O sistema deve retornar mensagem amigável, sem tela branca e sem erro PHP cru.
- Nenhum tenant parcial deve ficar criado quando a transação falhar.
- CNPJ, subdomínio e e-mail duplicados devem ser recusados.
- Senha inicial deve respeitar mínimo configurado no formulário.
- Combinação inválida de módulos deve ser bloqueada antes do salvamento com toast informando a dependência faltante.

#### 21.1. Criação de Sindicato — Módulos Ativos e Primeiro Login

**Ator:** SHZ Master e Admin Sindicato criado  
**Tipo:** Validação pós-criação

**Ações:**
1. Após criar o sindicato, entrar em **Detalhes**.
2. Abrir **Limites & Módulos**.
3. Confirmar que os módulos selecionados no modal aparecem marcados.
4. Confirmar que municípios/base, CNAEs e tipos de contribuição não aparecem como produtos separados; eles pertencem a **Cadastros Base**.
5. Sair do SHZ Master ou abrir janela separada.
6. Logar com o Admin Sindicato recém-criado.
7. Verificar sidebar do tenant.
8. Tentar acessar uma feature não marcada na criação, se houver.

**Resultado Esperado:**
- O Admin Sindicato deve acessar apenas módulos cuja feature esteja ativa e cuja permissão exista no perfil.
- Módulos dependentes não devem quebrar por falta de Cadastros Base; a UI deve bloquear combinações inválidas e o backend deve normalizar dependências como camada de segurança.
- Feature desmarcada deve ficar bloqueada na sidebar e também por URL direta.
- A sessão do usuário deve refletir as features atuais; se a SHZ mudar features depois, o usuário pode precisar fazer logout/login ou sair do Modo Suporte para atualizar o contexto.

#### 21.2. Detalhes do Sindicato — Limites & Módulos

**Ator:** SHZ Master  
**Tipo:** Governança comercial e técnica do tenant

**Ações:**
1. Abrir um sindicato existente em **Gestão SHZ > Sindicatos > Detalhes**.
2. Acessar a aba **Limites & Módulos**.
3. Validar os campos:
   - limite de usuários;
   - limite de contribuintes;
   - validade contratual;
   - módulos/features.
4. Limpar o limite de usuários e salvar.
5. Limpar o limite de contribuintes e salvar.
6. Limpar a validade contratual e salvar.
7. Desmarcar temporariamente uma feature não crítica em ambiente de teste e salvar.
8. Recarregar a página e conferir persistência.

**Resultado Esperado:**
- Limite de usuários vazio deve persistir como ilimitado.
- Limite de contribuintes vazio deve persistir como ilimitado.
- Validade contratual vazia deve aparecer como **Vitalício** ou equivalente.
- Features devem aparecer com nome legível, não apenas slug técnico.
- Feature marcada libera o módulo para o tenant; permissão de usuário continua sendo camada separada.
- Feature desmarcada deve ocultar/bloquear o módulo para o tenant, mesmo se algum usuário possuir permissão antiga.
- Alterações devem gerar auditoria.

#### 21.3. Detalhes do Sindicato — Geral, Usuários e Auditoria

**Ator:** SHZ Master  
**Tipo:** Manutenção administrativa

**Ações:**
1. Abrir **Gestão SHZ > Sindicatos > Detalhes**.
2. Na aba **Geral**, conferir nome, CNPJ, subdomínio, status, data de contrato e validade.
3. Editar temporariamente um campo seguro, como subdomínio de teste ou validade contratual, e salvar.
4. Testar validação de CNPJ inválido ou subdomínio duplicado em ambiente controlado.
5. Na aba **Usuários**, listar usuários do sindicato.
6. Usar ações de usuário quando disponíveis:
   - resetar senha;
   - editar permissões;
   - alterar status, quando existir.
7. Na aba **Auditoria**, conferir eventos recentes do sindicato.

**Resultado Esperado:**
- Aba **Geral** deve carregar dados do tenant sem erro.
- Aba **Geral** deve permitir edição controlada pela SHZ de nome, CNPJ, subdomínio, status e validade contratual.
- CNPJ inválido, CNPJ duplicado ou subdomínio duplicado devem retornar mensagem amigável, sem tela branca.
- Alterações gerais devem atualizar a página sem reload total e gerar auditoria.
- Usuários globais `super_admin` não devem aparecer como usuários do sindicato.
- Edição fina de permissões deve exigir `shz.user.permissions.manage`.
- Auditoria deve listar eventos tenant-scoped e não expor dados de outro sindicato.
- Ações devem usar botões com ícones/tooltips no padrão atual.

---

### Caso de Teste 22 — SHZ Master: Usuários SHZ

**Ator:** SHZ Master  
**Tipo:** Gestão de identidade global

**Permissões Envolvidas:**
- `users.view` — Visualizar usuários.
- `users.create` — Criar usuários.
- `users.create.super_admin` — Criar usuário global Super Admin.
- `users.update` — Editar dados básicos.
- `users.status.toggle` — Ativar/inativar usuário.
- `users.block` — Bloquear usuário.
- `users.reset_password` — Redefinir senha.

**Ações:**
1. Logar como SHZ Master.
2. Acessar **Gestão SHZ > Usuários SHZ**.
3. Confirmar que a tabela lista apenas usuários globais SHZ.
4. Usar a busca rápida por nome/e-mail.
5. Usar o filtro de perfil e confirmar que `Super Admin` é o perfil esperado nesta tela.
6. Clicar em **Novo Usuário**.
7. Confirmar que o modal não pede sindicato/tenant.
8. Confirmar que o perfil disponível é `Super Admin`.
9. Criar usuário de teste com nome, e-mail válido e senha com pelo menos 8 caracteres, se permitido pelo ambiente.
10. Testar validações do modal:
    - nome vazio;
    - e-mail vazio ou inválido;
    - senha curta;
    - e-mail já cadastrado.
11. Editar o usuário criado e confirmar que a senha não aparece no modal de edição.
12. Alterar temporariamente nome/e-mail e salvar.
13. Acionar **Redefinir senha** e conferir se a senha temporária aparece em modal próprio, apenas uma vez.
14. Acionar **Ativar/Inativar** pelo switch de status.
15. Acionar **Bloquear** e confirmar que o status fica inativo.
16. Tentar alterar status ou bloquear o próprio usuário logado, se houver botão/endpoint disponível em ambiente controlado.
17. Entrar em **Configurações > Institucional > Equipe** no painel de um sindicato e confirmar que usuários `super_admin` não aparecem ali.
18. Tentar acessar `/admin/shz/users/` com usuário `admin_sindicato` ou `operador_sindicato`.

**Resultado Esperado:**
- Usuário `super_admin` deve ter `tenant_id = NULL`.
- A tela **Usuários SHZ** deve ser exclusiva do painel SHZ; não deve misturar usuários de sindicatos.
- Usuários `super_admin` não devem aparecer na gestão de usuários do tenant.
- O modal de criação não deve permitir criar `admin_sindicato` ou `operador_sindicato`; esses perfis pertencem à gestão do sindicato.
- E-mail duplicado deve retornar mensagem amigável, sem tela branca ou erro bruto do banco.
- Reset de senha deve gerar senha temporária nova e não revelar senha antiga.
- Bloqueio/status devem impedir auto-bloqueio ou auto-inativação quando aplicável.
- Usuário sem perfil SHZ deve receber bloqueio `403` ao forçar URL direta.
- Criação/edição/bloqueio/status/reset devem respeitar permissões `users.*`.
- Ações críticas devem registrar auditoria.
- Ações em tabela devem usar ícones/tooltips no padrão visual atual, sem `window.alert()`.

---

### Caso de Teste 23 — SHZ Master: Modo Suporte

**Ator:** SHZ Master  
**Tipo:** Suporte assistido e auditoria

**Permissões Envolvidas:**
- `panel.shz.access` — Acessar painel SHZ e iniciar/encerrar suporte.
- Permissões tenant continuam condicionadas às features do sindicato em suporte.

**O que o Master vê fora do suporte:**
- Sidebar própria do **SHZ Master**, com grupos de gestão global.
- Páginas administrativas globais:
  - Visão Master;
  - Sindicatos;
  - Usuários SHZ;
  - Integrações Bancárias globais;
  - Detalhes do sindicato.
- Não deve ver menus operacionais do tenant fora do Modo Suporte.

**O que o Master vê durante o suporte:**
- Banner fixo no topo: **MODO SUPORTE: Acessando dados de {nome do sindicato}**.
- Botão **Sair do Suporte** sempre visível no banner.
- Sidebar/contexto operacional do tenant, respeitando as features contratadas do sindicato.
- Menus globais do SHZ Master devem ficar ocultos durante o suporte, para não misturar gestão global com operação assistida.
- Dados do tenant selecionado, nunca dados de outro sindicato.
- Identidade global preservada para auditoria: o usuário continua sendo `super_admin`, mas com `tenant_id` contextual temporário.

**Ações:**
1. Logar como SHZ Master.
2. Acessar **Gestão SHZ > Sindicatos**.
3. Conferir que a sidebar SHZ mostra apenas menus globais.
4. Abrir detalhes de um sindicato ativo.
5. Acionar **Acessar painel / Modo Suporte**.
6. Confirmar redirecionamento para `/app/dashboard/`.
7. Confirmar banner **MODO SUPORTE** no topo com nome do sindicato.
8. Confirmar que a sidebar não mostra **Visão Master**, **Gestão SHZ** ou **Plataforma** durante o suporte.
9. Navegar em telas tenant permitidas, por exemplo:
   - Dashboard;
   - Contribuintes;
   - Boletos;
   - Institucional.
10. Abrir o grupo **Configurações** e confirmar que **Contas Bancárias** aparece para suporte técnico, mesmo que o tenant não edite permissões desse item para operadores.
11. Confirmar que menus de features desativadas do sindicato não aparecem ou retornam bloqueio `403` ao forçar URL direta.
12. Tentar acessar dados de outro tenant por URL/API manipulada.
13. Executar uma ação não destrutiva auditável em ambiente controlado, como abrir detalhes ou salvar dado reversível.
14. Conferir em Auditoria que o evento registra suporte/impersonação.
15. Clicar em **Sair do Suporte**.
16. Confirmar retorno para `/admin/shz/`.
17. Confirmar que a sidebar volta para o padrão SHZ Master.
18. Tentar iniciar suporte em sindicato suspenso/inativo.
19. Tentar iniciar ou encerrar suporte com usuário `admin_sindicato` ou `operador_sindicato`.

**Resultado Esperado:**
- O topo deve indicar visualmente que o usuário está em Modo Suporte.
- O Super Admin deve operar no contexto do tenant sem perder identidade global.
- O contexto do tenant deve carregar `tenant_id`, `tenant_name` e features do sindicato selecionado.
- Menus e gates devem respeitar as features do tenant em suporte.
- A sidebar durante suporte deve ser a sidebar operacional do tenant; menus globais SHZ só voltam depois de sair do suporte.
- **Contas Bancárias** deve ficar disponível ao SHZ Master em suporte para diagnóstico/homologação, com segredos mascarados e ações auditadas.
- Acesso direto a feature desativada deve retornar `403`, mesmo em suporte.
- Sindicato suspenso/inativo não deve permitir entrada em suporte.
- Usuários que não são SHZ Master não devem iniciar nem encerrar suporte.
- A saída do suporte deve retornar ao painel SHZ.
- Ações durante suporte devem registrar `impersonated_by` ou trilha equivalente em auditoria.
- Eventos esperados incluem `IMPERSONATE_START` e `IMPERSONATE_STOP`.
- Auditoria deve permitir identificar quem entrou, qual tenant foi acessado e quando saiu.
- Modo Suporte não deve revelar segredos criptografados, como senhas SMTP, client secrets ou certificados.
- Ao sair do suporte, a sessão não deve continuar com `tenant_id` do sindicato.
- Não deve haver `window.alert()`; falhas devem aparecer com tela/toast amigável.

---

### Caso de Teste 24 — Auditoria de Erros 403/404/500

**Ator:** Admin Sindicato, Operador Sindicato e SHZ Master  
**Tipo:** Resiliência e mensagens amigáveis

**Ações:**
1. Acessar uma rota sem permissão.
2. Acessar uma rota inexistente do tenant, por exemplo `/app/rota-inexistente/`.
3. Acessar uma rota inexistente do painel SHZ, por exemplo `/admin/shz/rota-inexistente/`.
4. Acessar uma rota API inexistente, por exemplo `/api/rota-inexistente/`.
5. Forçar erro operacional conhecido em API bancária ou SMTP inválido.
6. No painel SHZ, validar endpoint administrativo inexistente ou sem permissão.

**Resultado Esperado:**
- `403` deve exibir acesso negado amigável.
- `404` web deve exibir página personalizada do SindG, com opção de voltar ao painel/login.
- `404` API deve retornar JSON controlado com `success=false` e mensagem `Rota não encontrada.`
- Nenhum `404` deve vazar path físico, stack trace, versão do Apache ou tela `Not Found` genérica do servidor.
- `500` deve exibir mensagem genérica:
  - `Erro interno. O suporte técnico já recebeu o diagnóstico.`
- Log técnico semanal deve registrar diagnóstico sem expor segredo.

---

### Caso de Teste 25 — Auditoria do Tenant

**Ator:** Admin Sindicato e Operador Sindicato  
**Tipo:** Governança, rastreabilidade e exportação

**Pré-condições:**
- Feature **Auditoria** ativa para o sindicato.
- Existirem eventos recentes, como criação/edição de contribuinte, geração de boleto, exportação de relatório ou envio de e-mail.

**Ações:**
1. Acessar **Conformidade > Auditoria** ou `/app/auditoria/`.
2. Filtrar por período.
3. Filtrar por **Ação**, **Entidade** e **Usuário**.
4. Usar o campo **Busca** com nome/e-mail de usuário ou parte da ação.
5. Abrir **Detalhes** de um evento.
6. Exportar CSV com filtros aplicados.
7. Repetir com Operador Sindicato.

**Resultado Esperado:**
- A página deve carregar eventos apenas do tenant atual.
- Filtros devem atualizar a tabela sem reload.
- Detalhes devem exibir snapshots **Antes** e **Depois** quando existirem.
- Dados sensíveis, como senhas, tokens, client secrets e certificados, não devem aparecer em claro.
- Exportação CSV exige `tenant.audit.export`; quando exportada, deve registrar evento `AUDIT_EXPORT`.
- Operador com apenas visualização não deve exportar se não tiver permissão.
- A coluna **Suporte** deve indicar atuação via Modo Suporte quando houver `impersonated_by`.
- Sem `window.alert()` e sem JSON bruto exposto ao usuário.

---

### Caso de Teste 26 — Portal Público de Boletos por Tenant

**Ator:** SHZ Master e contribuinte externo  
**Tipo:** Portal público, segurança e publicação por Tipo de Contribuição

**Pré-condições:**
- Tenant ativo com `subdominio` cadastrado.
- Existirem boletos/guias gerados para um contribuinte com CNPJ válido.
- No tenant 13, a SHZ deve publicar somente **Contribuição Patronal**; **Contribuição Sindical / Guias SITCS** deve permanecer oculta até liberação explícita.

**Ações SHZ Master:**
1. Acessar **SHZ Master > Sindicatos > Detalhes > Portal Público**.
2. Localizar a configuração **Portal público de boletos**.
3. Confirmar se o portal está habilitado ou desabilitado.
4. Confirmar que **Proteção anti-bot** permite usar padrão global, nenhum, captcha simples ou um provider externo cadastrado pela SHZ.
5. Confirmar que **Exibir Privacidade/LGPD** está desligado enquanto não houver aprovação jurídica.
6. Marcar apenas os Tipos de Contribuição que podem aparecer publicamente.
7. Salvar e confirmar toast de sucesso.
8. Copiar e abrir o link público exibido na tela.

**Ações SHZ Master — Anti-bot global:**
1. Acessar **SHZ Master > Plataforma > Segurança anti-bot**.
2. Confirmar que o provedor padrão inicial é **Captcha simples**.
3. Cadastrar um provider externo reCAPTCHA Enterprise ou Turnstile com nome operacional, site key, credencial backend, hostnames permitidos, status e modo de falha.
4. Para reCAPTCHA Enterprise, preencher também Project ID, ação esperada `public_boleto_search` e score mínimo.
5. Confirmar que é possível manter mais de um provider cadastrado e escolher um deles como padrão global.
6. Selecionar um provider sem credencial válida e confirmar que o portal não quebra; deve usar fallback simples ou orientar configuração.
4. Confirmar que secret key não é exibida novamente após salvar.

**Ações Admin Sindicato:**
1. Acessar **Configurações > Institucional > Perfil do Sindicato**.
2. Conferir a seção **Portal público**.
3. Se habilitado pela SHZ, copiar e abrir o link.
4. Se desabilitado, confirmar a mensagem “Portal público ainda não habilitado pela SHZ.”

**Ações no Portal Público:**
1. Acessar `/portal/{subdominio}/boletos/` ou fallback `/portal/boletos/?tenant={subdominio}`.
2. Informar CNPJ válido e resolver o captcha.
3. Filtrar por exercício.
4. Conferir abas **Boletos** e **Guias Caixa**.
5. Abrir segunda via de boleto em aberto/parcial.
6. Consultar CNPJ inválido, inexistente e duplicado.

**Resultado Esperado:**
- Portal desabilitado não exibe cobranças.
- Apenas tipos publicados pela SHZ aparecem na consulta.
- Provedor anti-bot do tenant respeita o padrão global quando configurado como **Usar padrão global SHZ**.
- Link **Privacidade e LGPD** não deve aparecer enquanto a opção estiver desligada no SHZ Master.
- Tenant 13 exibe Patronal quando publicado e não exibe Sindical/SITCS enquanto não liberado.
- `caixa_sitcs` aparece como **Guia Caixa**; demais métodos aparecem como **Boleto**.
- Boletos pagos aparecem como histórico, sem botão de segunda via.
- Boletos abertos/parciais exibem link público seguro de segunda via.
- CNPJ inválido, inexistente e duplicado retornam mensagens amigáveis.
- Nenhuma resposta expõe e-mail, telefone interno, IDs técnicos, credenciais, payload bancário ou logs.

## 7. Checklist Final de Homologação

| Item | OK | Observação |
| --- | --- | --- |
| Login Admin e Operador validados |  |  |
| Login SHZ Master / Super Admin validado |  |  |
| Sidebar com grupos e active state validada |  |  |
| Sidebar SHZ com Gestão SHZ e Plataforma validada |  |  |
| RBAC Institucional validado |  |  |
| Configurações bancárias bloqueadas para operador |  |  |
| Integrações Bancárias SHZ carregam providers e templates globais |  |  |
| Endpoint `/admin/shz/api/boleto-templates/` sem 404 |  |  |
| Criação de sindicato pelo SHZ Master validada |  |  |
| Criação de usuário `super_admin` validada ou justificada como SKIP |  |  |
| Modo Suporte e saída do suporte validados |  |  |
| Recursos não contratados bloqueados |  |  |
| Itens em breve não quebram rota |  |  |
| Contribuintes com CNPJ/CEP validados |  |  |
| CCT protege regra usada por boleto |  |  |
| Boletos imprimem corretamente |  |  |
| Erros bancários aparecem amigáveis |  |  |
| Relatórios filtram e imprimem |  |  |
| Mala Direta física validada |  |  |
| Mala Direta digital validada |  |  |
| Portal público de boletos validado |  |  |
| Opt-out/LGPD validado |  |  |
| Logs/auditoria sem dados sensíveis |  |  |

## 8. Resultado da Homologação

| Campo | Preenchimento |
| --- | --- |
| Ambiente |  |
| Versão/Data |  |
| Responsável QA |  |
| Responsável Negócio |  |
| Status Final | `Aprovado`, `Aprovado com ressalvas`, `Reprovado` |
| Ressalvas |  |
| Próximas Ações |  |
