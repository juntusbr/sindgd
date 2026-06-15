# Logger por Canal/Módulo

## Status
Planejado.

## Contexto
O sistema já possui logs técnicos semanais em `storage/logs/sindg_week_{W}_{Y}.log`.

Esse arquivo único registra:
- payloads operacionais sanitizados;
- login e logout;
- respostas `4xx` e `5xx`;
- eventos técnicos de controllers;
- espelho simplificado dos eventos gravados em `audit_logs`.

## Problema atual
O arquivo semanal centralizado facilita reconstruir a linha do tempo completa de uma operação, mas pode ficar denso conforme novos módulos entram em produção.

Para investigação específica de um módulo, como regras financeiras, usuários, contribuintes ou master data, pode ser útil separar os logs técnicos por canal sem perder o log geral.

Também existem falhas que podem acontecer **antes** do PHP/Router do SindG executar. Exemplo: quando o Apache recebe uma URL sem rewrite funcional e não existe `public/.../index.php` físico para aquele endpoint, o servidor responde `404 Not Found` diretamente. Nesse cenário a aplicação não chega a chamar `Logger::write()`, portanto o erro não aparece em `storage/logs`.

## Mapeamento de lacunas de log
Criar uma varredura recorrente para identificar:

- endpoints registrados em `public/index.php` sem entrypoint físico equivalente em `public/`;
- chamadas de upload/form-data que dependem de rota física por causa do `.htaccess` ainda incompleto;
- respostas `404` geradas pelo Apache antes do front controller;
- controllers que respondem erro operacional sem `Logger::write()` quando o diagnóstico técnico é necessário;
- APIs com `catch` genérico que retornam toast amigável, mas não registram contexto suficiente no log semanal.

Correção imediata já aplicada: `POST /api/settings/profile-logo/` ganhou entrypoint físico em `public/api/settings/profile-logo/index.php`.

## Proposta
Evoluir `App\Core\Logger::write()` para aceitar um canal opcional:

```php
Logger::write(
    'Tabela de valores criada',
    'INFO',
    ['id' => $id, 'tenant_id' => $tenantId],
    'contribution_rules'
);
```

Formato proposto de arquivos:

```text
storage/logs/sindg_week_18_2026.log
storage/logs/contribution_rules_week_18_2026.log
storage/logs/users_week_18_2026.log
storage/logs/master_data_week_18_2026.log
storage/logs/auth_week_18_2026.log
```

## Regras
- Manter o log semanal geral como fonte consolidada.
- Gravar log por canal apenas quando o canal for informado.
- Sanitizar payloads com a mesma regra atual.
- Usar `try/catch` silencioso para nunca derrubar login, API ou renderização.
- Validar o nome do canal por whitelist ou slug seguro para evitar path traversal.
- Preservar rotação semanal.

## Canais candidatos
- `auth`
- `users`
- `master_data`
- `banking`
- `contribution_rules`
- `contribuintes`
- `cct_legacy`
- `audit`

## Critério de aceite
- `Logger::write()` continua compatível com chamadas atuais.
- Chamadas com canal gravam no arquivo geral e no arquivo do canal.
- Arquivos usam rotação semanal.
- Teste com payload contendo `password`, `token` e `secret` confirma mascaramento nos dois arquivos.
- Falha de permissão em `storage/logs` não quebra a aplicação.
- Checklist de rotas físicas confirma que endpoints críticos de `/app/*` e `/api/*` chegam ao PHP mesmo sem rewrite completo.
- Falhas de upload, SMTP, integrações bancárias e rotas inexistentes conhecidas têm saída em log semanal quando passam pelo SindG.

## Prioridade sugerida
Média.

Vale implementar quando o volume de logs técnicos começar a dificultar investigação manual em homologação ou produção.
