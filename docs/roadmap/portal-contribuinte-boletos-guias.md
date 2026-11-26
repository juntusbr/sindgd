# Portal do Contribuinte para Boletos e Guias

**Fase:** 32  
**Status:** Em implementação — configuração SHZ + portal público inicial  
**Prioridade:** Alta

## Contexto

Hoje o SindG possui segunda via/impressão de boletos dentro do sistema autenticado, voltada ao operador do sindicato. Também possui envio de boletos por e-mail com link público individual de segunda via.

Ainda falta um fluxo direto para o próprio contribuinte consultar suas cobranças sem depender do operador. Esse portal deve reduzir atendimento manual, facilitar recuperação de boletos/guias e oferecer uma experiência pública simples, por sindicato.

## Objetivo

Criar uma página pública por tenant para que o contribuinte consulte e baixe seus boletos e guias informando o CNPJ.

O portal deve ser simples, institucional e seguro:

- não exige login;
- usa identidade visual do sindicato;
- separa boletos e guias em abas;
- permite filtrar por exercício;
- lista cobranças em aberto, parciais e pagas dos tipos publicados pela SHZ;
- permite abrir/baixar segunda via quando houver link público seguro disponível;
- protege contra enumeração automatizada com desafio "não sou robô" ou mecanismo equivalente.

## Proposta de URL

Modelo preferencial:

```text
/portal/{subdominio}/boletos/
```

Fallback aceitável enquanto o rewrite/Apache não estiver totalmente confiável:

```text
/portal/boletos/?tenant={subdominio}
```

A URL deve resolver o tenant por `tenants.subdominio`, semelhante à página pública de LGPD.

## Escopo Funcional

### Configuração SHZ Master

O portal não é controlado pelo sindicato nesta primeira etapa. A SHZ Master decide por tenant:

- se o portal público está habilitado;
- se o captcha simples local está ativo;
- se o link **Privacidade e LGPD** aparece no portal;
- quais Tipos de Contribuição ativos podem aparecer publicamente.

Padrão de segurança:

- tenant sem configuração: portal desativado;
- nenhum tipo aparece publicamente sem seleção explícita;
- link de Privacidade/LGPD oculto por padrão até aprovação jurídica;
- tipos com histórico `bank_registration_method = caixa_sitcs` aparecem como **Guia Caixa**;
- demais tipos aparecem como **Boleto**.

Regra inicial do tenant 13:

- pré-selecionar apenas **Contribuição Patronal**;
- manter **Contribuição Sindical / SITCS** fora do portal público até liberação explícita da SHZ;
- o portal fica desativado até a SHZ habilitar no detalhe do sindicato.

### Consulta Inicial

Campos previstos:

- CNPJ do contribuinte;
- desafio "não sou robô" ou proteção equivalente;
- botão de consulta.

Regras:

- aceitar CNPJ com ou sem máscara;
- validar formato antes da busca;
- não revelar se o CNPJ existe antes de concluir a proteção anti-robô;
- tratar duplicidade documental como bloqueio amigável, orientando contato com o sindicato;
- não permitir consulta cross-tenant.

### Cabeçalho por Tenant

A página deve exibir:

- logo do sindicato, quando cadastrada;
- nome do sindicato;
- CNPJ mascarado;
- cidade/UF;
- canal institucional ou e-mail de contribuições;
- link para LGPD do tenant.

### Resultado da Consulta

Após localizar o contribuinte, exibir:

- razão social;
- documento mascarado;
- cidade/UF;
- escritório vinculado apenas se isso for útil ao atendimento, sem expor dados excessivos;
- filtros por exercício;
- abas separadas:
  - **Boletos**;
  - **Guias Caixa**.

As tabelas devem usar o helper padrão de tabelas/paginação do SindG, com layout responsivo.

### Aba Boletos

Lista cobranças que não sejam `bank_registration_method = caixa_sitcs`.

Colunas sugeridas:

- exercício;
- tipo de contribuição;
- vencimento;
- valor original;
- valor pago;
- saldo/valor atualizado quando em aberto;
- status amigável;
- ação.

Ações:

- abrir segunda via para boletos em aberto/parciais;
- visualizar comprovante/registro resumido para pagos, se houver necessidade futura;
- não mostrar payload bancário, credenciais, logs técnicos ou dados internos.

### Aba Guias Caixa

Lista cobranças `bank_registration_method = caixa_sitcs`.

Colunas sugeridas:

- exercício;
- tipo de contribuição;
- vencimento;
- valor;
- status da guia;
- situação de remessa/retorno quando disponível;
- ação.

Ações:

- abrir guia/segunda via quando houver arquivo/link público seguro;
- indicar quando a guia ainda depende de retorno/registro Caixa;
- nunca apresentar como "boleto SIGCB" quando for SITCS.

## Segurança e LGPD

O portal é público, então deve ter proteção específica:

- rate limit por IP e por CNPJ consultado;
- desafio anti-robô;
- logs com CNPJ mascarado;
- resposta sem dados sensíveis desnecessários;
- mensagens genéricas para falhas de localização;
- bloqueio amigável para documentos duplicados;
- isolamento rígido por tenant;
- link visível para a página de privacidade/LGPD do sindicato.
- consulta limitada aos `contribution_type_id` publicados na configuração SHZ do tenant.

O portal não deve permitir:

- alteração cadastral;
- emissão de novo boleto;
- baixa manual;
- consulta por nome;
- consulta por CPF/CNPJ parcial;
- listagem sem CNPJ;
- exposição de e-mails, telefones internos, logs, payloads bancários ou identificadores técnicos.
- exposição de boletos `cancelled` ou `voided`.

## Relação com Funcionalidades Existentes

O portal deve reutilizar:

- `boletos` como fonte financeira;
- segunda via pública segura já existente;
- template de boleto por tenant;
- identidade visual institucional;
- regras de status, multa/juros e vencimento já usadas no módulo interno;
- distinção entre boleto comum/API e Guia SITCS;
- logs/auditoria em formato adequado para acesso público.

Não deve duplicar lógica de geração, cálculo ou renderização bancária.

## Diferença Para a Segunda Via Interna

| Fluxo | Usuário | Acesso | Finalidade |
|---|---|---|---|
| Segunda via interna | Operador do sindicato | Login + permissão | Atendimento e operação diária |
| Link público individual | Destinatário do e-mail | Token público seguro | Abrir um boleto específico |
| Portal do Contribuinte | Contribuinte | CNPJ + anti-robô | Consultar histórico de boletos/guias do próprio contribuinte |

## Critérios de Aceite

- A página pública carrega sem sessão.
- Tenant ativo é resolvido por subdomínio.
- Tenant inexistente/inativo mostra 404 amigável.
- Tenant sem portal habilitado não exibe cobranças.
- CNPJ válido localiza apenas contribuinte do tenant atual.
- CNPJ duplicado retorna mensagem orientando contato com o sindicato.
- Boletos e Guias aparecem em abas separadas.
- Guias Caixa só aparecem se o tipo SITCS estiver publicado pela SHZ.
- Filtro por exercício afeta as duas abas.
- Boletos SITCS aparecem como guias, não como boletos SIGCB.
- Segunda via só é oferecida quando houver condição segura de exibição.
- Dados bancários internos e logs técnicos não aparecem.
- A página usa logo e contato institucional do tenant.
- Todos os acessos são logados com dados mascarados.
- Tenant 13 exibe somente Patronal quando o portal for habilitado.

## Test Plan

- Acessar portal de tenant ativo e confirmar cabeçalho institucional.
- Consultar CNPJ válido com boletos em aberto e pagos.
- Consultar CNPJ com Guias SITCS.
- Consultar CNPJ inexistente.
- Consultar CNPJ duplicado.
- Testar filtro por exercício.
- Confirmar que guia Caixa aparece na aba correta.
- Confirmar que boleto Sicoob/BB aparece na aba Boletos.
- Confirmar que Contribuição Sindical/SITCS do tenant 13 não aparece enquanto não estiver publicada.
- Confirmar que status pagos não oferecem ação indevida de segunda via.
- Confirmar que dados sensíveis não aparecem no HTML nem no JSON.
- Confirmar rate limit/anti-robô.
- Validar responsividade mobile/tablet.

## Fora do Escopo Inicial

- Login de contribuinte.
- Portal completo de autoatendimento.
- Alteração cadastral.
- Solicitação REPIS.
- Upload de documentos.
- Geração de novo boleto pelo contribuinte.
- Pagamento online dentro do SindG.
- Consulta por escritório.

## Próximas Decisões de Produto

Após a primeira versão, confirmar:

- se boletos pagos devem exibir apenas histórico ou também comprovante/impressão;
- se o escritório vinculado deve aparecer na tela pública;
- texto institucional padrão do portal;
- eventual reCAPTCHA/hCaptcha ou outro anti-robô externo.
