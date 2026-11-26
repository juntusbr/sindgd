# LGPD, Privacidade e Tratamento de Dados no SindG

Este documento registra a base técnica inicial para tratamento de dados pessoais, dados confidenciais e segredos operacionais no SindG.

Ele não substitui parecer jurídico. A validação final de bases legais, prazos de retenção, contratos e avisos de privacidade deve ser feita com assessoria jurídica do sindicato/SHZ.

O inventário inicial por módulo fica em `docs/architecture/lgpd_inventario_dados.md`.

## Papéis

- **Sindicato tenant:** controlador operacional dos dados usados para cadastro, arrecadação, cobrança, relatórios, REPIS, mala direta e atendimento aos contribuintes.
- **SHZ/SindG:** operador da plataforma e responsável técnico pela infraestrutura, segurança, auditoria, suporte e evolução do sistema.
- **Super admin SHZ:** perfil de suporte e administração global. Acesso deve ser restrito, justificado e auditado, especialmente em modo suporte/impersonação.
- **Bancos e provedores externos:** podem atuar como controladores independentes ou operadores, conforme contrato, convênio e finalidade. Exemplos: BB, Sicoob, Caixa, BrasilAPI, ViaCEP e provedores de feriados.

## Classificação de Dados

### Dados pessoais

Incluem dados que identificam ou podem identificar uma pessoa natural:

- nome, e-mail, telefone e função de usuários do sistema;
- CPF em usuários, responsáveis técnicos, autônomos, MEI ou contribuintes pessoa física quando aplicável;
- nome, telefone, e-mail e CRC do responsável técnico de escritórios;
- dados de contato associados a contribuintes e escritórios;
- IP, sessão, eventos de auditoria e trilhas de acesso.

### Dados de pessoa jurídica com risco de identificação pessoal

CNPJ, razão social, capital social, CNAE, endereço empresarial e dados cadastrais de empresas não são, por si só, sempre dados pessoais. Mesmo assim, o SindG deve tratá-los de forma conservadora porque podem identificar MEI, empresário individual, autônomos, responsáveis e pequenos negócios.

Regra prática: CPF/CNPJ são identificadores centrais de busca e operação; devem ter cópia rápida na UI quando necessário, mas exportação, logs e extratos devem aplicar mascaramento ou restrição por permissão.

### Dados financeiros e bancários

Incluem boletos, pagamentos, extratos, conciliações, remessas, retornos, Bolepix, valores, saldos e lançamentos bancários.

Esses dados não são automaticamente "dados pessoais sensíveis" pela LGPD, mas são dados confidenciais de alto impacto. Extratos bancários podem conter lançamentos de terceiros, documentos de contraparte, tarifas, estornos e depósitos não ligados a boletos. Por isso, devem ser tratados com permissão mais restrita que relatórios comuns.

### Dados pessoais sensíveis

O SindG não deve coletar intencionalmente dados sensíveis no sentido estrito da LGPD, como saúde, biometria, religião, filiação político-partidária, origem racial ou convicção filosófica.

Campos livres, como observações, motivos de cancelamento e justificativas de conciliação, devem orientar o operador a não inserir dados sensíveis ou desnecessários.

### Segredos técnicos

Senhas, tokens OAuth, certificados, chaves Pix sensíveis, webhook secrets, client secrets, cookies e authorization headers são segredos técnicos. Eles não devem aparecer em telas comuns, exports ou logs sem mascaramento.

## Finalidades Operacionais

O tratamento de dados no SindG deve estar vinculado a uma finalidade clara:

- cadastro e saneamento de contribuintes, escritórios e bases territoriais;
- geração, registro, impressão e baixa de boletos;
- Bolepix, retorno bancário, extrato e conciliação;
- relatórios financeiros/cadastrais e prestação de contas;
- REPIS e validações de elegibilidade;
- mala direta física e comunicação operacional;
- suporte, auditoria, segurança, prevenção a fraude e diagnóstico técnico;
- cumprimento de obrigações legais, contábeis, sindicais e contratuais.

As bases legais prováveis incluem execução de contrato, obrigação legal/regulatória, legítimo interesse e exercício regular de direitos. Campanhas digitais, marketing ou comunicações não estritamente operacionais podem exigir tratamento específico, opt-out ou consentimento, conforme avaliação jurídica.

## Controles Técnicos Já Esperados

- Isolamento por `tenant_id` em consultas e persistências.
- RBAC por feature/permissão, evitando expor módulos sem autorização.
- Auditoria em escritas, exportações e ações financeiras.
- Logs técnicos semanais com dados sensíveis mascarados.
- `bank_api_logs` com payloads mascarados para diagnóstico bancário.
- Extratos bancários e itens de conciliação retornam documentos com mascaramento conservador.
- `audit_logs` mascara segredos, documentos e contatos em `old_values`/`new_values`.
- Tokens e segredos bancários criptografados quando persistidos (`CredentialService`, AES-256-GCM autenticado; fallback automático lê credenciais legadas em AES-256-CBC até serem regravadas).
- Permissões específicas para exportação, extrato bancário, conciliação e remessas.
- Modo suporte rastreado por `audit_logs.impersonated_by`; `Session::regenerate()` roda no início/fim do impersonate e no login, prevenindo sequestro de sessão.
- Proteção CSRF por token de sessão em toda requisição não-GET autenticada (`Controller::requireUser()`).
- Acesso direto a `storage/` bloqueado pelo Apache quando configurado corretamente.

## Áreas de Maior Atenção

### Extrato bancário

O extrato puxa valores que caíram nas contas cadastradas e pode trazer movimentações não relacionadas a boletos. Isso é permitido como conferência de tesouraria quando há finalidade legítima, controle de acesso, auditoria e minimização.

Regras:

- acesso restrito a permissão específica;
- não usar extrato como substituto de retorno bancário para baixa automática sem conciliação segura;
- mascarar documentos de contraparte sempre que possível;
- registrar consultas e exportações;
- definir retenção própria para snapshots de extrato.

### Relatórios e exportações

CSV e relatórios imprimíveis podem expor grandes volumes de dados. Exportações devem exigir permissão específica e registrar filtros, volume e usuário.

Na visualização de relatórios, usuários sem permissão de exportação recebem CPF/CNPJ, e-mail e telefone mascarados. Exportação e impressão formal permanecem ações restritas e auditadas.

### Mala direta

A mala direta usa `direct_mail_enabled = 1` e contribuinte ativo. Ela é comunicação física nesta fase, sem disparo digital. Futuras campanhas por e-mail/SMS devem ter política própria de consentimento, opt-out e retenção de logs.

Na grid de Mala Direta, perfis sem permissão de exportação veem documentos e contatos mascarados. CSV e etiquetas exigem permissão específica e audit log.

### Campos livres

Observações, motivos, justificativas e mensagens internas devem evitar CPF, dados médicos, dados familiares, dados políticos ou qualquer dado sem necessidade operacional.

Os principais campos livres exibem aviso de privacidade na interface. O backend também aplica mascaramento defensivo em textos livres operacionais para reduzir exposição quando documentos ou segredos forem colados por engano.

### Suporte SHZ

Suporte deve acessar dados de tenant apenas quando necessário para atendimento, implantação, auditoria ou correção técnica. A ação deve ser rastreável.

## Retenção e Descarte

A retenção precisa ser validada juridicamente, mas a direção técnica é:

- registros financeiros, boletos, baixas e auditoria: manter pelo prazo legal/contábil aplicável;
- logs técnicos: manter prazo menor e compatível com diagnóstico e segurança;
- payloads bancários: manter mascarados e apenas pelo tempo necessário para homologação, suporte e auditoria;
- extratos bancários: definir prazo específico, pois podem conter terceiros fora da relação com contribuintes;
- dados cadastrais inativos: manter quando houver histórico financeiro/jurídico, com possibilidade de bloqueio/anotação em vez de exclusão física.

Exclusão ou anonimização não deve quebrar trilhas financeiras obrigatórias. Quando houver obrigação de retenção, responder ao titular explicando a base de preservação e limitar o uso.

## Direitos dos Titulares

Solicitações de acesso, correção, exclusão, bloqueio, portabilidade ou informação sobre tratamento devem ser encaminhadas ao sindicato controlador.

O SindG deve evoluir para permitir:

- localizar dados por CPF/CNPJ, e-mail ou nome;
- corrigir dados cadastrais com trilha de auditoria;
- bloquear comunicações não obrigatórias;
- exportar relatório de dados do titular quando juridicamente cabível;
- registrar atendimento da solicitação.

## Aviso Público por Tenant

O SindG possui aviso público de Privacidade/LGPD por sindicato em `/privacidade/{subdominio}/`, sem necessidade de login. A página usa um modelo global mantido pela SHZ e preenche automaticamente dados institucionais do tenant, como nome, CNPJ formatado, contato, site, cidade/UF e logo quando cadastrados.

O Master SHZ pode manter:

- um **modelo global**, aplicado automaticamente a todos os sindicatos;
- uma **exceção por sindicato**, usada somente quando aquele tenant tiver texto próprio validado juridicamente.

Se não houver exceção específica, o tenant herda o modelo global. Se a migration `079_privacy_notice_templates.sql` ainda não estiver aplicada, a página pública usa o modelo fixo padrão do SindG como fallback operacional.

Esse aviso:

- identifica o sindicato como controlador operacional e a SHZ/SindG como operadora da plataforma;
- descreve dados tratados, finalidades, compartilhamentos, segurança, direitos dos titulares e opt-out de comunicações digitais;
- usa o canal de atendimento `contribution_email` com fallback para `email`;
- é referenciado em templates padrão da Mala Direta pela variável `{privacy_url}`;
- usa placeholders seguros como `{tenant_name}`, `{tenant_document}`, `{tenant_city_uf}`, `{tenant_contact_email}`, `{tenant_site}`, `{privacy_url}` e `{updated_at}`;
- não substitui validação jurídica, política formal do sindicato, contrato de operador ou definição de encarregado/DPO.

Também existe fallback `/privacidade/?tenant={subdominio}` para ambientes em que o Apache não encaminha rotas dinâmicas ao front controller. Enquanto o rewrite do servidor não estiver ativo, este fallback é a URL estável para QA e comunicação pública.

Até o rewrite estar ativo em produção, links automáticos em login, e-mails de Mala Direta e opt-out devem apontar para o fallback `/privacidade/?tenant={subdominio}`.

## Incidentes de Segurança

Fluxo mínimo recomendado:

1. Identificar e conter o incidente.
2. Preservar logs e evidências sem expor segredos.
3. Avaliar dados afetados, titulares, tenants e impacto.
4. Acionar responsáveis internos da SHZ e do sindicato controlador.
5. Avaliar necessidade de comunicação à ANPD e aos titulares.
6. Corrigir causa raiz e documentar a lição aprendida.

## Gaps Planejados

- Inventário formal de campos pessoais/confidenciais por tabela, evoluindo a matriz inicial em `docs/architecture/lgpd_inventario_dados.md`.
- Política configurável de retenção e descarte.
- Mascaramento padronizado para CPF/CNPJ em todos os relatórios e extratos.
- Alertas de ajuda em campos livres para evitar dados sensíveis desnecessários.
- Painel de auditoria para exportações, consultas de extrato e suporte SHZ.
- Termos/avisos de privacidade por tenant.
- Processo documentado para solicitações de titulares.
