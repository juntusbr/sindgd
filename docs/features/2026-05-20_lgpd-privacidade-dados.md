# LGPD, Privacidade e Tratamento de Dados

## Objetivo

Registrar a documentação prévia de LGPD e governança de dados do SindG, separando dados pessoais, dados confidenciais financeiros e segredos técnicos.

## Entrega

- Criado `App\Security\DataMasker` para mascaramento central de documentos, contatos e segredos.
- `Logger`, `AuditService`, `CredentialService` e `ApiLogger` passaram a usar mascaramento centralizado.
- Extratos e itens de conciliação em Arrecadação passaram a retornar/persistir documentos e payloads com mascaramento conservador.
- Relatórios em tela mascaram documentos e contatos para usuários sem `tenant.relatorios.export`; exportação/impressão permanece restrita e auditada.
- Mala Direta em tela mascara CNPJ, telefone e e-mail para usuários sem `tenant.mailing.export`; CSV/etiquetas permanecem restritos e auditados.
- Exportação CSV de Arrecadação agora registra `audit_logs` e mascara CNPJ no arquivo gerado.
- Campos livres críticos receberam avisos de privacidade na UI: observações, motivos, justificativas de baixa/status, conciliação e override REPIS.
- Backend passou a aplicar `DataMasker::maskText()` em textos livres operacionais antes de persistir documentos/segredos acidentalmente colados.
- Criado `docs/architecture/lgpd_privacidade_dados.md`.
- Criado `docs/architecture/lgpd_inventario_dados.md`.
- Criado `docs/roadmap/lgpd-privacidade-dados-sensiveis.md`.
- Atualizado roadmap base com a frente de governança de dados.
- Atualizado índice de features.
- Atualizado documento principal de arquitetura com ponte para a política técnica.

## Decisões

- A documentação é orientação técnica inicial, não parecer jurídico.
- Sindicato tenant é tratado como controlador operacional dos dados.
- SHZ/SindG é tratada como operador/plataforma e suporte técnico.
- Extrato bancário é dado confidencial de tesouraria, com risco elevado por poder conter terceiros não ligados a boletos.
- Dados pessoais sensíveis estritos não devem ser coletados intencionalmente.
- CPF/CNPJ de MEI, autônomo e empresário individual devem ser tratados de forma conservadora.
- Segredos bancários, tokens, certificados e webhooks devem permanecer criptografados/mascarados.
- Payload bruto bancário não deve ser salvo sem mascaramento nos logs técnicos ou nos snapshots de extrato.
- Visualização simples e exportação são tratadas como riscos diferentes: view-only recebe dado reduzido; exportação exige permissão e trilha.
- Campos livres não devem ser usados como repositório de dados pessoais sensíveis; quando um CPF/CNPJ ou segredo for colado por engano, o backend mascara.

## Próximos Passos

- Revisar mascaramento de CPF/CNPJ em relatórios e extratos.
- Planejar retenção para logs, extratos e payloads bancários.
- Criar avisos em campos livres para evitar dados sensíveis desnecessários.
- Validar bases legais, prazos e textos com assessoria jurídica.
