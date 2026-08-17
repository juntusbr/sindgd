# 2026-08-17 — Correção de idempotência no DatabaseSeeder.php

**Data:** 2026-08-17
**Status:** Entregue

## Contexto

Durante o mapeamento de um tenant de demonstração para screenshots de marketing (`shz-marketing-demo`), foi identificado um risco latente em `app/Database/Seeds/DatabaseSeeder.php::seedTenant()`/`seedUsers()`/`seedAccountants()`: as três funções usam `INSERT ... ON DUPLICATE KEY UPDATE`, casando por `subdominio` (`sincomercio-araraquara`) e por `email` (globalmente único).

O tenant 13 (`SINDICATO DO COMERCIO VAREJISTA DE ARARAQUARA`), primeiro cliente real do sistema, ocupa exatamente esse `subdominio`. Rodar o seeder de bootstrap novamente, sem a correção, sobrescreveria `name`/`status`/`features` do tenant 13 real com os valores placeholder do seeder, e ainda anexaria contas de demonstração novas (`admin@sincomercioararaquara.test` etc., com senha conhecida) ao `tenant_id` real — mesmo que os campos de `users`/`accountants` já existentes não fossem sobrescritos, já que o upsert dessas tabelas é por `email`/`crc`, não por `tenant_id`.

## Investigação forense (antes da correção)

Confirmado, por evidência read-only, que isso era um bug latente — sem dano já ocorrido:

- Os logs semanais (`storage/logs/sindg_week_*.log`, semana 18/2026 até a atual) só registram 3 execuções de `"Seeder execution completed"`, todas em **2026-04-28/29** — quase dois meses antes de o tenant 13 ser criado (`created_at: 2026-06-18 13:20:01`). Nenhuma execução registrada desde então.
- `tenants.name` do tenant 13 é a razão social real, não o placeholder `"Sincomercio Araraquara"`; `tenants.features` inclui `documents`/`audit`, chaves que o seeder nem conhece. Se o `ON DUPLICATE KEY UPDATE` tivesse rodado depois da criação real, essas colunas teriam voltado aos valores hardcoded do seeder.
- Nenhum dos e-mails placeholder do seeder existe em `users`. Os 5 usuários reais do tenant 13 são pessoas com e-mails corporativos reais (`@sincomercioararaquara.com.br`), criados entre 24/06 e 14/08/2026.

## O que foi implementado

Em vez de corrigir célula por célula (o que ainda deixaria a brecha de "anexar contas novas a um tenant real"), foi adicionado um **early-exit no nível de `DatabaseSeeder::run()`**:

1. Logo após validar as senhas de seed e abrir a conexão, `tenantAlreadyProvisioned()` verifica se já existe uma linha em `tenants` com `subdominio = 'sincomercio-araraquara'`.
2. Se já existir, o bootstrap de dados de tenant (`seedTenant`, `seedAccountants`, `seedUsers`, `seedCompanies`, `seedTenantLimits`) é **pulado por completo** — nenhuma linha nova, nenhuma atualização, seja no tenant placeholder de dev ou num cliente real que reaproveitou o subdomínio.
3. `seedPermissions()`/`seedRolePermissions()` continuam rodando sempre, dentro da mesma transação — são upserts declarativos em tabelas globais (`permissions`/`role_permissions`), sem relação com dados de um tenant específico, seguros de repetir.
4. `seedTenant()` deixou de usar `ON DUPLICATE KEY UPDATE` (agora inatingível, já que só é chamado quando `tenantAlreadyProvisioned()` confirmou que a linha não existe) — virou um `INSERT` puro.

Resultado: a primeira execução num banco vazio continua populando tudo normalmente (comportamento de bootstrap preservado); qualquer execução seguinte, uma vez que o tenant já exista, vira um no-op total para dados de tenant.

## Teste de regressão (antes do merge)

Sem suíte PHPUnit no repositório (não há `phpunit.xml` nem diretório `tests/` — a convenção do projeto é scripts avulsos `tasks/test_*.php`), o teste de regressão mais realista disponível foi o próprio banco de dev, que já está na condição exata que expunha o bug:

1. Backup restaurável (`mysqldump --replace`, uma linha por registro) de `tenants`(id=13) + `users`(tenant_id=13) + `accountants`(tenant_id=13) — 1 + 5 + 270 linhas, batendo com a contagem ao vivo — tirado antes de qualquer execução real.
2. Snapshot SHA-256 de cada tabela antes e depois de rodar `php app/Database/Seeds/DatabaseSeeder.php` de verdade contra o dev.
3. Resultado: `Seeds executados com sucesso.` (exit 0), e os hashes pré/pós ficaram **idênticos** em `tenants`, `users` e `accountants` do tenant 13. Nenhum tenant duplicado criado; `SELECT * FROM tenants WHERE subdominio='sincomercio-araraquara'` continuou retornando só a linha 13.

O backup foi movido para `/home/ellen/backups/sindg/` (fora de `/tmp` e fora de qualquer repositório git, permissão 600), com retenção mínima de 7 dias (até 2026-08-24) antes de descarte, por conter PII real do tenant 13.

## Limitação conhecida: log de arquivo não reflete testes via CLI

Ao rodar o seeder manualmente via `php app/Database/Seeds/DatabaseSeeder.php` como usuário de shell (`ellen`), a mensagem `"Seeder de bootstrap ignorado: tenant já provisionado"` **não aparece** em `storage/logs/sindg_week_*.log`. Isso não é uma falha da correção: os arquivos de log semanais têm uma ACL que concede `rw-` apenas ao usuário `www-data` (o servidor web/PHP-FPM) e `r--` para qualquer outro usuário (confirmado via `getfacl`). `Logger::write()` roda normalmente sem lançar exceção, mas a escrita no arquivo falha silenciosamente por permissão negada quando o processo não roda como `www-data`.

**Implicação para o time**: qualquer teste manual futuro do seeder (ou de qualquer código que passe por `Logger::write()`) rodado via CLI por um usuário de shell comum não vai aparecer nos logs de arquivo — mesmo que a lógica de negócio tenha executado corretamente. Isso não é uma pendência de código a corrigir; é uma característica do ambiente (separação de permissão entre o usuário do servidor web e usuários de shell) que quem for depurar precisa saber de antemão. A verificação confiável para esse tipo de teste é o estado do banco de dados (como feito aqui via snapshot SHA-256), não o log de arquivo. Quem precisar confirmar via log deve rodar o script como `www-data` (ex.: via `sudo -u www-data php ...`) ou verificar a tabela de auditoria em banco, quando aplicável.

## Arquivo alterado

- `app/Database/Seeds/DatabaseSeeder.php`
