# Roles and Scope - SindG-SHZ Core

## Escopo oficial do Core
O SindG-SHZ Core é um sistema de **Backoffice Administrativo** e **Motor de Arrecadação**.

- Não existe login de contribuintes no Core.
- Não existe login de contadores no Core.
- Contribuintes e escritórios de contabilidade são entidades cadastrais internas para apoio operacional.
- O portal externo de certificados consome dados do Core via API, mantendo fronteiras de responsabilidade.

## Hierarquia de poder
1. **Super Admin (SHZ - God Mode)**
   - Governança global de tenants.
   - Gestão de limites, suporte e impersonate operacional.
   - Identidade global com `users.tenant_id = NULL`.
2. **Admin Sindicato**
   - Gestão administrativa do tenant.
   - Configuração de CCT, tipos de contribuição e usuários do sindicato.
3. **Operador Sindicato**
   - Operação diária do backoffice.
   - Cadastros, emissão de boletos/guias e consultas operacionais.

## Separação Core x Portal Externo de Certificados
- **Core (SindG)**:
  - Cadastros mestre.
  - Regras de arrecadação.
  - Cálculo e controle operacional financeiro.
- **Portal Externo de Certificados**:
  - Experiência de atendimento para entidades externas.
  - Fluxos de emissão e acompanhamento de certificados ao usuário final.

## Isolamento multi-tenant
- `tenant_id` é obrigatório nas tabelas operacionais do Core.
- Em `users`, `tenant_id` é obrigatório para `admin_sindicato` e `operador_sindicato`, mas deve ser `NULL` para `super_admin`.
- Toda API operacional deve aplicar `tenant_id` da sessão no backend.
- Não é permitido confiar em escopo de tenant enviado pelo front-end.
- Ações em modo suporte devem gerar auditoria com `impersonated_by` preenchido.
