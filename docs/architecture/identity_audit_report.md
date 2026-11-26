# Identity Audit Report - SHZ vs Tenant

Data: 2026-04-28

## Resumo
O modelo separa identidades globais SHZ de identidades operacionais de sindicato. `super_admin` é global e usa `users.tenant_id = NULL`; `admin_sindicato` e `operador_sindicato` sempre pertencem a um tenant.

## Quem pode criar quem
| Ator | Rota | Pode criar | Regras |
| --- | --- | --- | --- |
| `super_admin` | `/admin/shz/api/users/` | `super_admin` | `tenant_id` sempre gravado como `NULL`; payload não define tenant. |
| `super_admin` | `/admin/shz/api/sindicatos/` | tenant + primeiro `admin_sindicato` | admin inicial recebe o `tenant_id` recém-criado. |
| `admin_sindicato` | `/api/users/` | `operador_sindicato` | sempre no próprio `tenant_id`; não cria `super_admin`. |
| `operador_sindicato` | `/api/users/` | nenhum por padrão | só cria se receber permissão explícita `users.create`, sem poder criar `super_admin`. |

## Gestão de permissões
| Ator | Target | Permissões atribuíveis |
| --- | --- | --- |
| `super_admin` | usuário tenant | permissões com `permissions.is_assignable = 1`. |
| usuário tenant com permissão de gestão | usuário do mesmo tenant | permissões atribuíveis que não tenham `scope = shz`. |
| qualquer usuário tenant | `super_admin` | bloqueado. |
| qualquer usuário tenant | usuário de outro tenant | bloqueado. |

## Catálogo técnico vs permissões atribuíveis
- `App\Security\Permissions` é o catálogo técnico de slugs usados pelo código.
- A tabela `permissions` guarda metadados operacionais:
  - `scope`: `shz`, `tenant` ou `shared`;
  - `is_assignable`: controla se aparece na interface e se pode ser salva por endpoint.
- Slugs desconhecidos ou não atribuíveis são rejeitados no backend.
- Permissões `scope = shz` não podem ser atribuídas por atores tenant.

## Actor vs Target em auditoria
- `audit_logs.user_id`: ator autenticado que executou a ação.
- `audit_logs.impersonated_by`: ID do `super_admin` quando a ação ocorre em modo suporte.
- `audit_logs.entity_type` e `audit_logs.entity_id`: alvo afetado.
- `audit_logs.tenant_id`: tenant operacional afetado, ou `NULL` para evento global SHZ.

Exemplo: quando um `super_admin` em suporte altera permissões de um usuário do sindicato, `user_id` e `impersonated_by` apontam para o Super Admin, enquanto `entity_type = users`, `entity_id = alvo` e `tenant_id = sindicato`.

## Controles aplicados
- Constraint de banco impede `super_admin` com tenant e usuário tenant sem tenant.
- `User` valida a mesma regra antes de persistir.
- Fluxos tenant rejeitam criação e promoção para `super_admin`.
- Endpoint de permissões usa metadados do banco em vez de lista hardcoded no controller.
- Seeder não reseta senhas existentes sem `SINDG_SEED_RESET_PASSWORDS=true`.

## Riscos residuais
- Credenciais de seed são adequadas apenas para desenvolvimento/homologação.
- Produção deve criar credenciais reais e controlar execução de seeders.
- Novas permissões devem receber `scope` e `is_assignable` corretos no seed/migration.
