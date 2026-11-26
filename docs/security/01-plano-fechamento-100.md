# Fechamento 100% — Autenticação, identidades e acesso

## Resumo

O plano parte exclusivamente dos 49 AUTH ainda parciais no documento atual, sem reauditar o sistema. O fechamento exige:

- completar as decisões P4/P5 em cinco famílias de endpoints;
- executar e documentar I1–I18, incluindo os resíduos de I3 e I8;
- comprovar tudo em staging e novamente em produção;
- somente então deixar AUTH-001 a AUTH-120 marcados como corrigidos.

A CSP administrativa transversal continuará como projeto separado. Para este volume, somente I4 é obrigatório.

## Mudanças de produto e código

### Aprovação privilegiada compartilhada

Criar um fluxo reutilizável para:

- criação de superadmin;
- reset de outro superadmin;
- provisionamento de tenant.

Regras:

- solicitação e aprovação devem ser feitas por superadmins ativos diferentes;
- ambos precisam de senha+2FA confirmados nos últimos 15 minutos;
- aprovação expira em 4 horas;
- menos de dois aprovadores ativos causa falha fechada;
- não haverá break-glass pela aplicação;
- e-mail apenas notifica; a decisão ocorre no painel autenticado;
- payload pendente fica cifrado com `CredentialService`;
- aprovação relê requester, approver, permissões, alvo e tenant antes de executar;
- execução é transacional, idempotente e protegida contra aprovação concorrente/replay.

Adicionar permissões explícitas, não implícitas pelo papel:

- `security.operations.approve`;
- `security.alerts.receive`.

No bootstrap, todos os superadmins ativos recebem ambas. Overrides individuais poderão removê-las; mudanças incrementam `credential_version`. O rollout exige ao menos dois aprovadores ativos.

Interfaces:

- operações existentes passam a retornar `202 pending_approval`;
- `GET /admin/shz/api/security-approvals`;
- `POST /admin/shz/api/security-approvals/{id}/approve`;
- `POST /admin/shz/api/security-approvals/{id}/reject`;
- `POST /admin/shz/api/security-approvals/{id}/cancel`.

Erros padronizados:

- `403` para autoraprovação ou permissão ausente;
- `409` para alvo/tenant inativo ou operação já consumida;
- `410` para aprovação expirada;
- `503 security_approval_unavailable` quando não houver dois responsáveis.

### Política para contas e tenants inativos

Para AUTH-030, AUTH-041, AUTH-101 e AUTH-107:

- reset, convite e reemissão são negados se usuário ou tenant estiver inativo;
- reativação deve acontecer antes, por operação separada e auditada;
- o reset nunca reativa automaticamente;
- `tenant.status=1` é a elegibilidade contratual atual;
- trial, vencimento e suspensão automática permanecem fora deste volume.

### Impersonação com menor privilégio

Para AUTH-111, AUTH-112 e AUTH-115:

- início continua imediato, sem dupla aprovação;
- exige permissão explícita por conta, ticket, finalidade e step-up;
- mantém TTL absoluto de 60 minutos;
- durante suporte, a identidade real permanece separada do contexto efetivo;
- permissões efetivas passam a ser as de administrador funcional do tenant selecionado;
- todas as permissões SHZ/global e acessos a outro tenant são negados no servidor;
- sair do suporte restaura a autoridade global a partir do banco;
- início, término, expiração e falhas geram alerta aos responsáveis.

Remover a recomposição automática de `Permissions::ALL` na sessão. Permissões devem vir do banco com overrides atuais; alteração de papel/permissão incrementa a versão e invalida sessões.

### Ordem obrigatória por endpoint

Cada item termina com testes, documentação e pausa:

1. `POST /admin/shz/api/users` — aprovação compartilhada, AUTH-095/AUTH-099.
2. `POST /admin/shz/impersonate` — escopo mínimo e alertas, AUTH-111/AUTH-112/AUTH-115.
3. Família global de reset — aprovação e política de inativos, AUTH-040–AUTH-044 e AUTH-100–AUTH-104.
4. Família tenant/suporte de reset — política de inativos e aprovador `not_required_current_policy`, AUTH-030/107/110.
5. `POST /admin/shz/api/sindicatos` — aprovação antes do provisionamento, AUTH-117/AUTH-120.

Frontend e OpenAPI serão atualizados junto com cada mudança de `200/201` para `202`.

## Fechamento de infraestrutura e produção

| Item | Evidência necessária |
|---|---|
| I1 | Limite de 4 KiB antes do PHP; TLS e cookie `Secure`, `HttpOnly`, `SameSite` reais |
| I2 | CIDRs de proxy configurados, headers do cliente removidos e IP resolvido comprovado |
| I3 | Consultar todas as bases de staging/produção e provar ausência das credenciais históricas |
| I4 | CSP e anti-framing nas quatro páginas após Apache/FPM/proxy/cache |
| I5 | Access logs sem query/Referer sensível; tokens históricos removidos controladamente |
| I6 | SMTP real de homologação aceita endereço válido e rejeita entradas malformadas antes da rede |
| I7 | `Cache-Control: no-store, private` efetivo nos convites/resets publicados |
| I8 | Simular falha do storage de sessão e confirmar falha fechada mais alerta |
| I9 | Localizar leitores/exportações, remover OTP histórico e aplicar retenção/acesso |
| I10 | Validar `APP_BASE_URL`, Host/SNI, vhost de descarte e hosts divergentes |
| I11 | Alertas imediatos para criação global solicitada/aprovada/negada/executada |
| I12 | Propagação de `credential_version` e alertas dos resets de suporte |
| I13 | Revogação global em todos os nós e avisos aos demais responsáveis |
| I14 | Banco compartilhado de 2FA/rate limit e alertas agregados |
| I15 | Disparo pós-resposta da outbox, detecção de item parado e retenção dos eventos anônimos |
| I16 | Sessões antigas recusadas em todos os nós e notificação pós-troca confirmada |
| I17 | Revalidação de impersonação, coleta do buffer emergencial e detecção de início sem término |
| I18 | Permissão atual no provisionamento, entrega do convite e reconciliação tenant/evento |

Se produção tiver um único nó, o inventário deve registrar isso; staging ainda executará duas instâncias PHP isoladas compartilhando o banco para comprovar propagação.

### Monitoramento, imutabilidade e retenção

Reutilizar a outbox de autenticação para alertas enviados pelo SMTP global aos usuários ativos com `security.alerts.receive`.

Alertas imediatos:

- solicitações e decisões privilegiadas;
- criação/reset de superadmin;
- provisionamento de tenant;
- início/fim/expiração de impersonação;
- falha de auditoria ou uso do buffer emergencial;
- outbox falha ou parada por mais de 5 minutos.

Alertas agregados:

- bucket global de 2FA/recuperação atingido;
- cinco identidades distintas atacadas pelo mesmo IP em 15 minutos;
- três falhas de entrega em 10 minutos;
- três recusas privilegiadas pelo mesmo ator em 30 minutos;
- impersonação sem evento terminal após 65 minutos;
- tenant criado sem evento correspondente.

Retenção:

- eventos privilegiados: 5 anos;
- telemetria anônima, logs operacionais, outbox entregue e buffer já coletado: 180 dias;
- payload com bearer: apagado imediatamente após envio/expiração/falha final.

Eventos privilegiados serão exportados para arquivo append-only fora do webroot, com cadeia HMAC e conta de sistema dedicada. Purge e exportação usarão credencial operacional separada da aplicação e produzirão evento de manutenção.

## Testes, rollout e encerramento

### Testes de código

- requester não aprova a própria solicitação;
- segundo aprovador executa exatamente uma vez;
- aprovação expirada, repetida, concorrente ou adulterada falha;
- revogação do requester/approver antes da decisão cancela a operação;
- usuário/tenant inativo recebe `409` sem convite, token ou alteração;
- criação/reset/provisionamento só acontecem após aprovação;
- alertas não contêm senha, token, CNPJ ou e-mail completo;
- impersonação não acessa APIs SHZ nem outro tenant;
- saída restaura o contexto global atual;
- regressões completas de login, 2FA, recuperação, convites, resets, criação, provisionamento, impersonação e logout.

### Validação operacional

1. Executar cada I-item em staging com evidência redigida.
2. Fazer rollout dos aprovadores e confirmar pelo menos duas contas elegíveis.
3. Executar testes sintéticos de alertas e retenção.
4. Publicar em produção.
5. Repetir I1–I18 na cadeia real de produção.
6. Atualizar `01-plano-correcao.md` e `correcoes-aplicadas.md` por achado.
7. Marcar o volume como 100% somente quando:
   - AUTH-001 a AUTH-120 estiverem `[x]`;
   - não restar `product_pending` ou `roadmap_pending` nos eventos do escopo;
   - I1–I18 possuírem evidência de staging e produção;
   - nenhum teste manual obrigatório estiver pendente.

## Decisões consolidadas

- Conta ou tenant inativo: negar e exigir reativação separada.
- Dupla aprovação: criação/reset global e provisionamento.
- Impersonação: imediata, suporte funcional completo dentro de um tenant, sem autoridade global.
- Aprovação: painel autenticado, TTL de 4 horas, sem autoraprovação ou break-glass.
- Bootstrap: todos os superadmins ativos; mínimo de dois para operar.
- Alertas: e-mail pela outbox aos responsáveis por permissão.
- Retenção: 5 anos para eventos privilegiados e 180 dias para telemetria operacional.
- Encerramento: somente após evidência em staging e produção.
- CSP administrativa transversal: projeto separado e não bloqueia os AUTH já corrigidos; I4 permanece obrigatório.
