# 2026-04-29 - Master Data Fase 5: Escritórios Operacionais

## Objetivo
Evoluir Escritórios de Contabilidade para cadastro operacional tenant-scoped, usado para agrupar contribuintes vinculados, facilitar comunicação e exibir métricas de vínculo.

Escritórios não são usuários do SindG. Contatos e e-mails cadastrados são apenas dados de comunicação.

## Entrega
- Migration `018_accountants_operational_entities.sql`.
- Evolução de `accountants` com documento, nome fantasia, CRC, status de CRC, endereço, responsável, status, notas e `updated_at`.
- Nova tabela `accountant_contacts` para contatos múltiplos.
- Novo `EscritorioController` com CRUD AJAX completo.
- Nova view `/app/escritorios/`.
- APIs canônicas `/api/escritorios/` e `/api/escritorios/status/`.
- Permissões `tenant.feature.escritorios`, `tenant.escritorios.view` e `tenant.escritorios.manage`.
- Remoção das superfícies antigas `/app/accountants/` e `/api/accountants/`.

## Regras de Segurança
- E-mail válido de contato não cria usuário.
- E-mail válido de contato não cria permissão, sessão ou flag `cl=1`.
- Payloads com `user_id`, `permission`, `role`, `cl` ou equivalente são rejeitados.
- Operador visualiza, mas não cria, edita, inativa ou exclui.
- Exclusão de escritório com contribuinte vinculado retorna `409 Conflict`.

## Auditoria
- Escritas registram `audit_logs` com `entity_type = accountants`.
- Escritas também espelham evento técnico no logger semanal em `storage/logs`.

## Rotas
- View: `/app/escritorios/`
- Listagem e detalhe: `GET /api/escritorios/`
- Criação: `POST /api/escritorios/`
- Atualização: `PUT /api/escritorios/?id={id}`
- Status: `PATCH /api/escritorios/status/?id={id}`
- Exclusão: `DELETE /api/escritorios/?id={id}`

## Observações
- A tabela física permanece `accountants` como detalhe interno, seguindo a decisão já adotada para `companies`.
- O vínculo de contribuintes continua em `companies.id_contador -> accountants.id` nesta fase.
