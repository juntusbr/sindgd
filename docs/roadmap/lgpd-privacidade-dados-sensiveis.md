# LGPD, Privacidade e Dados Sensíveis

## Contexto

O SindG passou a concentrar cadastros, boletos, extratos bancários, conciliação, relatórios e mala direta. Isso cria valor operacional, mas também exige governança clara de dados pessoais, dados confidenciais e segredos técnicos.

Este roadmap registra a estratégia prévia. Ele não implementa retenção, anonimização ou telas novas nesta etapa.

## Problema Atual

- Parte dos dados é pessoal ou pode identificar pessoa natural indiretamente, especialmente MEI, autônomos, responsáveis técnicos e usuários.
- Extratos bancários podem trazer movimentações e contrapartes não ligadas a boletos.
- Relatórios e CSVs permitem extração em massa.
- Campos livres podem receber dados desnecessários se o operador não for orientado.
- Prazos de retenção ainda não estão formalizados por classe de dado.

## Proposta

Criar uma trilha de governança com quatro pilares:

1. **Classificação:** mapear campos pessoais, confidenciais, financeiros e segredos.
2. **Minimização:** coletar e exibir apenas o necessário para a finalidade.
3. **Controle:** restringir acesso, exportação e consulta por permissão e auditoria.
4. **Retenção:** definir prazos e procedimentos de descarte, bloqueio ou anonimização.

## Milestones

### 1. Inventário de Dados

- Mapear tabelas, campos, finalidade, categoria e nível de risco.
- Classificar CPF/CNPJ, contatos, extratos, logs, auditoria e segredos bancários.
- Identificar campos livres que precisam de aviso operacional.

### 2. Permissões e Exposição

- Revisar permissões de exportação em Relatórios, Arrecadação, Mala Direta e Extrato.
- Confirmar que operadores sem permissão não veem dados financeiros sensíveis além do necessário.
- Padronizar mascaramento de CPF/CNPJ em grids, relatórios e logs quando o dado completo não for necessário.
- Status inicial: `DataMasker` aplicado em logs, auditoria, payloads bancários e extrato/conciliação.
- Status adicional: Relatórios e Mala Direta mascaram documentos/contatos para usuários sem permissão de exportação; CSV de Arrecadação registra auditoria.

### 3. Logs, Auditoria e Suporte

- Garantir que exportações, consultas de extrato, conciliações e impersonação gerem trilha.
- Criar visão administrativa para auditoria de acessos sensíveis.
- Manter payloads bancários apenas mascarados em `bank_api_logs`.

### 4. Retenção e Descarte

- Definir prazos por classe: financeiro, cadastral, técnico, bancário e comunicação.
- Criar estratégia para dados de contribuintes inativos com histórico financeiro.
- Planejar anonimização/bloqueio sem quebrar obrigações legais.

### 5. Solicitações de Titulares

- Definir fluxo operacional entre sindicato e SHZ.
- Criar documentação para localizar, corrigir, bloquear comunicação ou justificar retenção.
- Avaliar necessidade de tela futura para atendimento de solicitações.

### 6. Avisos e Treinamento

- Criar avisos em campos livres para evitar dados sensíveis.
- Documentar boas práticas para operadores.
- Preparar modelo de política/aviso de privacidade por tenant.
- Status inicial: avisos adicionados nos principais campos livres e mascaramento defensivo aplicado antes da persistência em textos operacionais.

## Regras Iniciais

- Extrato bancário é dado confidencial de tesouraria e deve ficar com permissão restrita.
- Relatórios CSV e impressão em massa exigem auditoria.
- CNPJ de MEI/autônomo deve ser tratado de forma conservadora.
- Dados sensíveis estritos da LGPD não devem ser coletados intencionalmente.
- Segredos técnicos nunca devem aparecer em UI comum, CSV, PDF ou log bruto.
- Suporte SHZ deve ser rastreável e justificado.

## Critérios de Aceite

- Documento de arquitetura LGPD publicado.
- Roadmap de governança criado e linkado no README.
- Inventário de dados planejado por tabela/módulo.
- Áreas críticas identificadas: extrato, relatórios, mala direta, suporte e campos livres.
- Nenhuma promessa de conformidade jurídica final sem validação especializada.

## Artefatos Iniciais

- `docs/architecture/lgpd_privacidade_dados.md`
- `docs/architecture/lgpd_inventario_dados.md`

## Próximos Passos

1. Criar inventário de dados por tabela.
2. Revisar mascaramento de CPF/CNPJ em relatórios e extratos.
3. Planejar avisos em campos livres.
4. Planejar política de retenção para `bank_statement_entries`, `bank_api_logs` e logs semanais.
5. Validar bases legais e prazos com jurídico.
